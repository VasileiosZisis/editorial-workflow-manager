<?php
/**
 * Run with wp eval-file tests/manual-review-concurrency-integration.php allow-local-fixtures http://localhost:port http://localhost:other-port.
 * Both HTTP workers must serve the same disposable WordPress install and database.
 *
 * @package EditorialWorkflowManager
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- cURL multi keeps one HTTP worker active during an independent request.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'allow-local-fixtures' !== ( $args[0] ?? null ) || 'local' !== wp_get_environment_type() || ! extension_loaded( 'curl' ) ) {
	exit( 1 );
}

/**
 * Assert a test invariant and run fixture cleanup on failures.
 *
 * @param bool   $condition Assertion outcome.
 * @param string $message   Failure description.
 * @throws RuntimeException On test failure.
 */
function ediworman_concurrency_expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

$ediworman_origins = array_slice( $args, 1 );
$ediworman_host    = wp_parse_url( home_url(), PHP_URL_HOST );
ediworman_concurrency_expect( 'localhost' === $ediworman_host && 2 === count( array_unique( $ediworman_origins ) ), 'Two independent localhost workers are required.' );
foreach ( $ediworman_origins as $ediworman_origin ) {
	ediworman_concurrency_expect( 1 === preg_match( '~^http://localhost:[0-9]+$~D', $ediworman_origin ), 'Expected a loopback HTTP origin.' );
}

$ediworman_admin    = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
$ediworman_settings = get_option( EDIWORMAN_Settings::OPTION_NAME );
$ediworman_session  = WP_Session_Tokens::get_instance( $ediworman_admin );
$ediworman_expiry   = time() + 300;
$ediworman_token    = $ediworman_session->create( $ediworman_expiry );
$ediworman_cookie   = wp_generate_auth_cookie( $ediworman_admin, $ediworman_expiry, 'logged_in', $ediworman_token );
$ediworman_previous_cookie = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;
$_COOKIE[ LOGGED_IN_COOKIE ] = $ediworman_cookie;
wp_set_current_user( $ediworman_admin );
$ediworman_headers = array( 'Content-Type: application/json', 'X-WP-Nonce: ' . wp_create_nonce( 'wp_rest' ) );
$ediworman_paths   = array();
$ediworman_ids     = array();
$ediworman_run     = wp_generate_password( 16, false, false );
$ediworman_barrier = trailingslashit( get_temp_dir() ) . 'ediworman-concurrency-' . $ediworman_run;
$ediworman_fixture = trailingslashit( WPMU_PLUGIN_DIR ) . 'ediworman-concurrency-' . $ediworman_run . '.php';

$ediworman_insert = static function ( $fields ) use ( &$ediworman_ids ) {
	$id = wp_insert_post( wp_slash( $fields ), true );
	ediworman_concurrency_expect( is_int( $id ) && $id > 0, 'Could not create fixture post.' );
	$ediworman_ids[] = $id;
	return $id;
};
$ediworman_request = static function ( $worker, $id, $data, $phase = '', $suffix = '' ) use ( $ediworman_origins, $ediworman_headers, $ediworman_cookie, $ediworman_run ) {
	$route = '/wp/v2/posts/' . $id . $suffix;
	$curl  = curl_init( $ediworman_origins[ $worker ] . '/index.php?rest_route=' . rawurlencode( $route ) );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_HTTPHEADER     => array_merge( $ediworman_headers, $phase ? array( 'X-Ediworman-QA: ' . $ediworman_run . ':' . $phase ) : array() ),
			CURLOPT_COOKIE         => LOGGED_IN_COOKIE . '=' . $ediworman_cookie,
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => wp_json_encode( $data ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 25,
		)
	);
	return $curl;
};
$ediworman_result = static function ( $curl, $body ) {
	$result = json_decode( (string) $body, true );
	ediworman_concurrency_expect( is_array( $result ), 'Expected a JSON REST response from the independent worker.' );
	return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), $result );
};
$ediworman_send = static function ( $worker, $id, $data, $suffix = '' ) use ( $ediworman_request, $ediworman_result ) {
	$curl = $ediworman_request( $worker, $id, $data, '', $suffix );
	return $ediworman_result( $curl, curl_exec( $curl ) );
};
$ediworman_snapshot = static function ( $id ) {
	wp_cache_delete( $id, 'posts' );
	wp_cache_delete( $id, 'post_meta' );
	wp_cache_delete( $id, 'category_relationships' );
	return array( get_post( $id, ARRAY_A ), get_post_meta( $id ), wp_get_post_categories( $id ) );
};

try {
	ediworman_concurrency_expect( wp_mkdir_p( WPMU_PLUGIN_DIR ) && wp_mkdir_p( $ediworman_barrier ), 'Could not prepare the disposable fixture directories.' );
	$ediworman_code = <<<'PHP'
<?php
if ( 'local' !== wp_get_environment_type() || 'localhost' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	return;
}
$ediworman_qa_wait = static function ( $phase ) {
	if ( ( $_SERVER['HTTP_X_EDIWORMAN_QA'] ?? '' ) !== 'QA_RUN:' . $phase ) {
		return;
	}
	$base = QA_DIRECTORY . DIRECTORY_SEPARATOR . $phase;
	file_put_contents( $base . '.ready', 'ready' );
	$deadline = microtime( true ) + 20;
	while ( microtime( true ) < $deadline ) {
		clearstatcache( true, $base . '.release' );
		if ( is_file( $base . '.release' ) ) {
			return;
		}
		usleep( 20000 );
	}
	throw new RuntimeException( 'Timed out waiting for the QA worker.' );
};
add_filter( 'rest_pre_insert_post', static function ( $prepared ) use ( $ediworman_qa_wait ) {
	$ediworman_qa_wait( 'before' );
	if ( ( $_SERVER['HTTP_X_EDIWORMAN_QA'] ?? '' ) === 'QA_RUN:error' ) {
		return new WP_Error( 'ediworman_qa_abort', 'QA interrupted the controller before saving.', array( 'status' => 400 ) );
	}
	return $prepared;
}, 10 );
add_action( 'rest_after_insert_post', static function () use ( $ediworman_qa_wait ) {
	$ediworman_qa_wait( 'promotion' );
}, PHP_INT_MAX - 1 );
add_action( 'init', static function () {
	register_post_meta( 'post', 'ediworman_qa_rest_value', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
} );
PHP;
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Serialize a local path as a PHP string literal in the test fixture.
	$ediworman_code = str_replace( array( 'QA_RUN', 'QA_DIRECTORY' ), array( $ediworman_run, var_export( $ediworman_barrier, true ) ), $ediworman_code );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Disposable localhost-only fixture loaded by the two PHP workers.
	ediworman_concurrency_expect( false !== file_put_contents( $ediworman_fixture, $ediworman_code ), 'Could not write the worker barrier.' );

	$ediworman_template = $ediworman_insert( array( 'post_type' => 'ediworman_template', 'post_title' => 'Concurrency QA template', 'post_status' => 'publish' ) );
	$ediworman_item     = wp_generate_uuid4();
	update_post_meta( $ediworman_template, '_ediworman_items_v2', array( array( 'id' => $ediworman_item, 'label' => 'Check QA sources', 'required' => true ) ) );
	update_option( EDIWORMAN_Settings::OPTION_NAME, array( 'post_type_templates' => array( 'post' => $ediworman_template ), 'publication_modes' => array( 'post' => 'block' ) ) );
	$ediworman_post  = $ediworman_insert( array( 'post_author' => $ediworman_admin, 'post_title' => 'Initial content', 'post_status' => 'draft' ) );
	$ediworman_other = $ediworman_insert( array( 'post_author' => $ediworman_admin, 'post_title' => 'Independent content', 'post_status' => 'draft' ) );
	$ediworman_image = $ediworman_insert( array( 'post_type' => 'attachment', 'post_title' => 'QA image', 'post_status' => 'inherit', 'post_mime_type' => 'image/png' ) );
	$ediworman_term  = wp_insert_term( 'Concurrency QA ' . $ediworman_run, 'category' );
	ediworman_concurrency_expect( ! is_wp_error( $ediworman_term ), 'Could not create QA category.' );

	$ediworman_intent = static function ( $id, $title ) use ( $ediworman_template, $ediworman_item ) {
		$post  = EDIWORMAN_REST_Write_Guard::fresh_post( $id );
		$state = EDIWORMAN_Manual_Review::read_rest_state( array( 'id' => $id ) );
		return array(
			'template'  => $ediworman_template,
			'base'      => $state['base'],
			'save_base' => $state['save_base'],
			'version'   => EDIWORMAN_Manual_Review::version( array( 'post_title' => $title ) + (array) $post ),
			'items'     => array( $ediworman_item ),
			'action'    => 'reset',
		);
	};
	$ediworman_field = EDIWORMAN_Manual_Review::REST_FIELD;
	foreach ( array( 'before', 'promotion' ) as $ediworman_phase ) {
		$ediworman_title = 'Winning ' . $ediworman_phase;
		$ediworman_winner = $ediworman_intent( $ediworman_post, $ediworman_title );
		$ediworman_stale  = $ediworman_intent( $ediworman_post, 'Losing title' );
		$ediworman_payload = array( 'title' => $ediworman_title, $ediworman_field => $ediworman_winner );
		if ( 'promotion' === $ediworman_phase ) {
			$ediworman_payload['status'] = 'publish';
		}
		$ediworman_multi = curl_multi_init();
		$ediworman_curl  = $ediworman_request( 0, $ediworman_post, $ediworman_payload, $ediworman_phase );
		$ediworman_ready = $ediworman_barrier . DIRECTORY_SEPARATOR . $ediworman_phase . '.ready';
		$ediworman_release = $ediworman_barrier . DIRECTORY_SEPARATOR . $ediworman_phase . '.release';
		$ediworman_paths = array_merge( $ediworman_paths, array( $ediworman_ready, $ediworman_release ) );
		curl_multi_add_handle( $ediworman_multi, $ediworman_curl );
		try {
			$ediworman_deadline = microtime( true ) + 10;
			do {
				curl_multi_exec( $ediworman_multi, $ediworman_running );
				clearstatcache( true, $ediworman_ready );
				usleep( 20000 );
			} while ( $ediworman_running && ! is_file( $ediworman_ready ) && microtime( true ) < $ediworman_deadline );
			ediworman_concurrency_expect( is_file( $ediworman_ready ), 'The first HTTP worker did not reach the barrier under its claim.' );
			$ediworman_before = $ediworman_snapshot( $ediworman_post );
			ediworman_concurrency_expect( 'draft' === $ediworman_before[0]['post_status'], 'Post published before finalization.' );
			foreach ( array( '', '/autosaves' ) as $ediworman_suffix ) {
				list( $ediworman_status, $ediworman_error ) = $ediworman_send( 1, $ediworman_post, array( 'title' => 'Contending content-only save' ), $ediworman_suffix );
				ediworman_concurrency_expect( 409 === $ediworman_status && 'ediworman_save_in_progress' === $ediworman_error['code'], 'Competing content-only save or parent autosave entered the controller.' );
			}
			list( $ediworman_status, $ediworman_error ) = $ediworman_send( 1, $ediworman_other, array( 'id' => $ediworman_post, 'title' => 'Competing effective ID' ) );
			ediworman_concurrency_expect( 409 === $ediworman_status && 'ediworman_save_in_progress' === $ediworman_error['code'], 'The guard did not claim the same effective ID used by core.' );
			list( $ediworman_status ) = $ediworman_send( 1, $ediworman_other, array( 'title' => 'Other post remains writable' ) );
			ediworman_concurrency_expect( 200 === $ediworman_status && $ediworman_before === $ediworman_snapshot( $ediworman_post ), 'A separate post could not save concurrently or the contended post changed.' );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Release the localhost worker fixture barrier.
			file_put_contents( $ediworman_release, 'release' );
			do {
				curl_multi_exec( $ediworman_multi, $ediworman_running );
				if ( $ediworman_running ) {
					curl_multi_select( $ediworman_multi, 0.1 );
				}
			} while ( $ediworman_running );
			curl_multi_remove_handle( $ediworman_multi, $ediworman_curl );
		}
		list( $ediworman_status, $ediworman_saved ) = $ediworman_result( $ediworman_curl, curl_multi_getcontent( $ediworman_curl ) );
		ediworman_concurrency_expect( 200 === $ediworman_status && ( 'promotion' === $ediworman_phase ? 'publish' : 'draft' ) === $ediworman_saved['status'], 'The owner could not finish its save and publication.' );
		$ediworman_before = $ediworman_snapshot( $ediworman_post );
		$ediworman_changes = array(
			'title'          => 'Losing title',
			'content'        => 'Losing body',
			'excerpt'        => 'Losing excerpt',
			'status'         => 'publish',
			'categories'     => array( (int) $ediworman_term['term_id'] ),
			'featured_media' => $ediworman_image,
			'meta'           => array( 'ediworman_qa_rest_value' => 'Rejection must not write this value.' ),
			$ediworman_field  => $ediworman_stale,
		);
		list( $ediworman_status, $ediworman_error ) = $ediworman_send( 1, $ediworman_post, $ediworman_changes );
		ediworman_concurrency_expect( 409 === $ediworman_status && 'ediworman_review_conflict' === $ediworman_error['code'] && 'not_started' === $ediworman_error['data']['post_write'] && $ediworman_before === $ediworman_snapshot( $ediworman_post ), 'A completed save did not protect newer content, status, terms, media, metadata, or readiness against a stale token.' );
		unset( $ediworman_changes[ $ediworman_field ]['save_base'] );
		list( $ediworman_status, $ediworman_error ) = $ediworman_send( 1, $ediworman_post, $ediworman_changes );
		ediworman_concurrency_expect( 409 === $ediworman_status && 'not_started' === $ediworman_error['data']['post_write'] && $ediworman_before === $ediworman_snapshot( $ediworman_post ), 'A request from the old editor changed the post.' );
	}

	$ediworman_curl = $ediworman_request( 0, $ediworman_other, array( 'title' => 'Aborted request' ), 'error' );
	list( $ediworman_status ) = $ediworman_result( $ediworman_curl, curl_exec( $ediworman_curl ) );
	ediworman_concurrency_expect( 400 === $ediworman_status, 'Expected a controller error under its claim.' );
	list( $ediworman_status ) = $ediworman_send( 1, $ediworman_other, array( 'title' => 'Save after abort' ) );
	ediworman_concurrency_expect( 200 === $ediworman_status, 'A failed controller left the post claimed.' );
	WP_CLI::success( 'Independent REST workers passed early rejection, per-post contention, autosave, publication finalization, and cleanup.' );
} finally {
	if ( isset( $ediworman_term['term_id'] ) ) {
		wp_delete_term( $ediworman_term['term_id'], 'category' );
	}
	foreach ( array_reverse( $ediworman_ids ) as $ediworman_id ) {
		wp_delete_post( $ediworman_id, true );
	}
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_settings );
	$ediworman_session->destroy( $ediworman_token );
	if ( null === $ediworman_previous_cookie ) {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	} else {
		$_COOKIE[ LOGGED_IN_COOKIE ] = $ediworman_previous_cookie;
	}
	foreach ( array_merge( $ediworman_paths, array( $ediworman_fixture ) ) as $ediworman_path ) {
		wp_delete_file( $ediworman_path );
	}
}
