<?php
/**
 * Run with wp eval-file tests/failed-requirements-integration.php allow-local-fixtures.
 *
 * @package EditorialWorkflowManager
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( 'allow-local-fixtures', $args, true ) || ! preg_match( '/(?:\.local|\.test)$|^localhost$/D', wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit( 1 );
}

/**
 * Check an integration expectation.
 *
 * @param bool   $condition Expected condition.
 * @param string $message   Failure description.
 * @throws RuntimeException If the expectation fails.
 */
function ediworman_queue_expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

$ediworman_saved_settings = get_option( EDIWORMAN_Settings::OPTION_NAME, null );
$ediworman_saved_fingerprint = get_option( EDIWORMAN_Rule_Registry::FINGERPRINT_OPTION, null );
$ediworman_saved_user = get_current_user_id();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve the CLI fixture's simulated request.
$ediworman_saved_get = $_GET;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve the CLI fixture's simulated request.
$ediworman_saved_request = $_REQUEST;
$ediworman_type = 'ediworman_queue_qa';
$ediworman_created = array();
$ediworman_user_id = 0;
$ediworman_author_id = 0;
$ediworman_manager = new EDIWORMAN_Manager_Visibility();

$ediworman_insert = static function ( $data ) use ( &$ediworman_created ) {
	$id = wp_insert_post( wp_slash( $data ), true );
	ediworman_queue_expect( is_int( $id ) && $id > 0, 'Fixture creation failed.' );
	$ediworman_created[] = $id;
	return $id;
};
$ediworman_capture = static function ( $render ) {
	ob_start();
	try {
		$render();
		return ob_get_contents();
	} finally {
		ob_end_clean();
	}
};
$ediworman_list = static function ( $key, $args = array(), $readiness = '' ) use ( $ediworman_type ) {
	global $pagenow, $wp_the_query, $wp_query;

	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate the native wp-admin post list in the CLI fixture.
	$pagenow = 'edit.php';
	set_current_screen( 'edit-' . $ediworman_type );
	$_GET[ EDIWORMAN_Manager_Visibility::FAILURE_QUERY_ARG ] = $key;
	$_GET[ EDIWORMAN_Manager_Visibility::FILTER_QUERY_ARG ] = $readiness;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
	$wp_the_query = new WP_Query();
	$wp_query     = $wp_the_query;
	// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	$wp_query->query( $args + array( 'post_type' => $ediworman_type, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
	return $wp_query;
};
$ediworman_dashboard = static function () use ( $ediworman_manager, $ediworman_capture ) {
	set_current_screen( 'dashboard' );
	return $ediworman_capture( array( $ediworman_manager, 'render_dashboard_widget' ) );
};

try {
	$ediworman_admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	ediworman_queue_expect( ! empty( $ediworman_admin ), 'A local administrator is required.' );
	$ediworman_admin = (int) $ediworman_admin[0];
	wp_set_current_user( $ediworman_admin );
	$ediworman_user_id = wp_insert_user( array( 'user_login' => 'ediworman-queue-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
	$ediworman_author_id = wp_insert_user( array( 'user_login' => 'ediworman-author-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
	ediworman_queue_expect( is_int( $ediworman_user_id ) && is_int( $ediworman_author_id ), 'Fixture users could not be created.' );
	get_userdata( $ediworman_user_id )->add_cap( 'edit_others_posts' );
	register_post_type( $ediworman_type, array( 'label' => 'Queue fixtures', 'public' => true, 'map_meta_cap' => true, 'supports' => array( 'title', 'editor', 'excerpt' ) ) );

	$ediworman_evaluations = 0;
	$ediworman_custom_check = array(
		'api_version' => 1,
		'label' => 'Check the review date',
		'evaluate_callback' => static function ( $post_id ) use ( &$ediworman_evaluations ) {
			++$ediworman_evaluations;
			return array( 'status' => get_post_meta( $post_id, '_ediworman_fixture_review', true ) ? 'pass' : 'fail' );
		},
		'dependencies' => array( 'post_meta' => array( '_ediworman_fixture_review' ) ),
	);
	ediworman_queue_expect( true === ediworman_register_rule( 'queue/review', $ediworman_custom_check ), 'Custom rule registration failed.' );
	$ediworman_error_check = array(
		'api_version'       => 1,
		'label'             => 'Evaluator error check',
		'evaluate_callback' => static function () {
			throw new RuntimeException( 'Expected fixture error' );
		},
	);
	ediworman_queue_expect( true === ediworman_register_rule( 'queue/error', $ediworman_error_check ), 'Error rule registration failed.' );
	ediworman_queue_expect( true === ediworman_register_rule( 'queue/inapplicable', $ediworman_custom_check + array( 'post_types' => array( 'post' ) ) ), 'Post-type-only rule registration failed.' );

	$ediworman_template = $ediworman_insert( array( 'post_type' => 'ediworman_template', 'post_status' => 'publish', 'post_title' => 'Failure queue template' ) );
	$ediworman_item_1 = wp_generate_uuid4();
	$ediworman_item_2 = wp_generate_uuid4();
	$ediworman_item_3 = wp_generate_uuid4();
	$ediworman_items = array(
		array( 'id' => $ediworman_item_1, 'label' => 'Verify sources', 'required' => true ),
		array( 'id' => $ediworman_item_2, 'label' => 'Verify sources', 'required' => true ),
		array( 'id' => $ediworman_item_3, 'label' => 'Optional reminder', 'required' => false ),
	);
	$ediworman_config = array_fill_keys( array( 'excerpt', 'queue/review', 'queue/error', 'queue/inapplicable', 'queue/missing' ), array( 'enabled' => true ) );
	update_post_meta( $ediworman_template, '_ediworman_items_v2', $ediworman_items );
	update_post_meta( $ediworman_template, EDIWORMAN_Automatic_Requirements::META_KEY, $ediworman_config );
	$ediworman_mapping = array( 'post_type_templates' => array( $ediworman_type => $ediworman_template ) );
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_mapping );
	EDIWORMAN_Rule_Registry::maybe_invalidate_registry_cache();

	$ediworman_post = array( 'post_type' => $ediworman_type, 'post_status' => 'draft', 'post_title' => 'Queue draft with excerpt missing' );
	$ediworman_draft = $ediworman_insert( $ediworman_post );
	update_post_meta( $ediworman_draft, '_ediworman_checked_item_ids', array( $ediworman_item_2 ) );
	$ediworman_old = $ediworman_insert( array( 'post_title' => 'Queue older post' ) + $ediworman_post );
	$ediworman_private_own = $ediworman_insert( array( 'post_author' => $ediworman_user_id, 'post_status' => 'private', 'post_title' => 'Own private post' ) + $ediworman_post );
	$ediworman_private_other = $ediworman_insert( array( 'post_author' => $ediworman_author_id, 'post_status' => 'private', 'post_title' => 'Other private post' ) + $ediworman_post );
	$ediworman_ready = $ediworman_insert( array( 'post_excerpt' => 'Ready excerpt', 'post_title' => 'Queue checked items' ) + $ediworman_post );
	update_post_meta( $ediworman_ready, '_ediworman_checked_item_ids', array( $ediworman_item_1, $ediworman_item_2 ) );
	update_post_meta( $ediworman_ready, '_ediworman_fixture_review', 'checked' );
	delete_post_meta( $ediworman_old, EDIWORMAN_Readiness::FAILURE_CACHE_META );
	ediworman_queue_expect( 'incomplete' === EDIWORMAN_Readiness::get_readiness_for_post( $ediworman_old )['readiness'] && ! metadata_exists( 'post', $ediworman_old, EDIWORMAN_Readiness::FAILURE_CACHE_META ), 'An older overall readiness cache lost its status or falsely indicated failure coverage.' );

	$ediworman_options = EDIWORMAN_Readiness::get_failure_filter_options( $ediworman_type );
	$ediworman_auto = array_flip( $ediworman_options['automatic'] );
	$ediworman_manual = array_flip( $ediworman_options['manual'] );
	ediworman_queue_expect( 3 === count( $ediworman_auto ) && isset( $ediworman_auto['Excerpt present'], $ediworman_auto['Check the review date'], $ediworman_auto['Evaluator error check'] ), 'Disabled, unavailable, or type-inapplicable rule appeared, or an active rule was missing.' );
	ediworman_queue_expect( 2 === count( $ediworman_manual ) && isset( $ediworman_manual['Verify sources (item 1)'], $ediworman_manual['Verify sources (item 2)'] ), 'Optional or duplicate manual options were classified incorrectly.' );
	$ediworman_excerpt_key = $ediworman_auto['Excerpt present'];
	$ediworman_first_key = $ediworman_manual['Verify sources (item 1)'];
	$ediworman_second_key = $ediworman_manual['Verify sources (item 2)'];
	$ediworman_before = $ediworman_evaluations;

	$ediworman_html = $ediworman_dashboard();
	ediworman_queue_expect( str_contains( $ediworman_html, 'Excerpt present · 3 posts' ) && str_contains( $ediworman_html, 'Verify sources (item 1) · 3 posts' ) && str_contains( $ediworman_html, 'Verify sources (item 2) · 2 posts' ), 'Linked counts did not match saved failures.' );
	ediworman_queue_expect( str_contains( $ediworman_html, 'for 1 post in the All view' ) && str_contains( $ediworman_html, '1 configured check is unavailable' ), 'Coverage or provider advisory was missing.' );
	ediworman_queue_expect( str_contains( $ediworman_html, 'ediworman_failed_requirement=' . $ediworman_excerpt_key ), 'The dashboard was missing the filtered link.' );

	$ediworman_pending = add_post_meta( $ediworman_draft, EDIWORMAN_Readiness::FAILURE_CACHE_META, EDIWORMAN_Readiness::FAILURE_CACHE_PENDING );
	ediworman_queue_expect( str_contains( $ediworman_dashboard(), 'Excerpt present · 2 posts' ) && 2 === $ediworman_list( $ediworman_excerpt_key )->found_posts, 'A covered older snapshot shadowed a recalculation in progress.' );
	delete_metadata_by_mid( 'post', $ediworman_pending );

	$ediworman_query = $ediworman_list( $ediworman_excerpt_key, array( 'posts_per_page' => 1 ) );
	ediworman_queue_expect( array( $ediworman_draft ) === $ediworman_query->posts && 3 === (int) $ediworman_query->found_posts && 3 === (int) $ediworman_query->max_num_pages, 'Filtered pagination or result count was incorrect.' );
	ediworman_queue_expect( array( $ediworman_draft ) === $ediworman_list( $ediworman_excerpt_key, array( 'post_status' => 'draft', 'perm' => 'readable' ), 'incomplete' )->posts, 'The failure filter did not combine with the post status and readiness filters.' );
	ediworman_queue_expect( array( $ediworman_private_own, $ediworman_private_other ) === $ediworman_list( $ediworman_second_key )->posts, 'Distinct manual items matched the same checked state.' );
	ediworman_queue_expect( array( $ediworman_draft ) === $ediworman_list( $ediworman_first_key, array( 's' => 'excerpt missing', 'post_status' => 'draft', 'perm' => 'readable' ), 'incomplete' )->posts, 'Search, status, readiness, and failure filters did not compose.' );
	ediworman_queue_expect( array( $ediworman_ready ) === $ediworman_list( $ediworman_auto['Evaluator error check'], array( 's' => 'checked items' ) )->posts, 'The registered evaluator error did not participate in failure results.' );
	ediworman_queue_expect( $ediworman_before === $ediworman_evaluations, 'Counts or filters reran the rule evaluator.' );
	ediworman_queue_expect( empty( $ediworman_list( array( $ediworman_excerpt_key ) )->posts ), 'Malformed filter input matched posts.' );
	$ediworman_html = $ediworman_capture( array( $ediworman_manager, 'render_failure_filter_notice' ) );
	ediworman_queue_expect( str_contains( $ediworman_html, 'Clear the failed requirement filter' ), 'An invalid filter did not show recovery guidance.' );

	wp_set_current_user( $ediworman_user_id );
	$ediworman_html = $ediworman_dashboard();
	ediworman_queue_expect( str_contains( $ediworman_html, 'Excerpt present · 2 posts' ) && array( $ediworman_draft, $ediworman_private_own ) === $ediworman_list( $ediworman_excerpt_key )->posts, 'Private post visibility differs between the dashboard and the list.' );
	wp_set_current_user( $ediworman_admin );

	$_REQUEST['_wpnonce'] = wp_create_nonce( 'bulk-posts' );
	$ediworman_manager->handle_bulk_action( 'edit.php', EDIWORMAN_Manager_Visibility::BULK_ACTION, array( $ediworman_old ), $ediworman_type );
	unset( $_REQUEST['_wpnonce'] );
	ediworman_queue_expect( 4 === (int) $ediworman_list( $ediworman_excerpt_key )->found_posts, 'Selected recalculation failed to index the older post.' );
	update_post_meta( $ediworman_draft, '_ediworman_checked_item_ids', array( $ediworman_item_1, $ediworman_item_2 ) );
	ediworman_queue_expect( ! in_array( $ediworman_draft, $ediworman_list( $ediworman_first_key )->posts, true ), 'Checklist save kept a stale manual failure.' );
	wp_update_post( array( 'ID' => $ediworman_draft, 'post_excerpt' => 'A saved excerpt' ) );
	ediworman_queue_expect( ! in_array( $ediworman_draft, $ediworman_list( $ediworman_excerpt_key )->posts, true ), 'Content save kept a stale automatic failure.' );
	ediworman_queue_expect( in_array( $ediworman_draft, $ediworman_list( $ediworman_first_key )->posts, true ), 'A manual check made stale by a saved edit did not return to the queue.' );

	$ediworman_config['queue/error']['enabled'] = false;
	update_post_meta( $ediworman_template, EDIWORMAN_Automatic_Requirements::META_KEY, $ediworman_config );
	EDIWORMAN_Readiness::refresh_cache_for_post( $ediworman_ready );
	ediworman_queue_expect( EDIWORMAN_Readiness::FAILURE_CACHE_PREFIX === get_post_meta( $ediworman_ready, EDIWORMAN_Readiness::FAILURE_CACHE_META, true ), 'A post with zero failures lacks a calculated marker.' );
	ediworman_queue_expect( empty( $ediworman_list( $ediworman_auto['Evaluator error check'] )->posts ), 'A disabled requirement remained available through an old link.' );

	ediworman_queue_expect( true === ediworman_register_rule( 'queue/missing', $ediworman_custom_check ), 'Returning provider registration failed.' );
	EDIWORMAN_Rule_Registry::maybe_invalidate_registry_cache();
	ediworman_queue_expect( ! metadata_exists( 'post', $ediworman_ready, EDIWORMAN_Readiness::FAILURE_CACHE_META ), 'Provider registration did not invalidate saved failure coverage.' );
	EDIWORMAN_Readiness::refresh_cache_for_post( $ediworman_old );
	$ediworman_returning = array_keys( EDIWORMAN_Readiness::get_failure_filter_options( $ediworman_type )['automatic'], 'Check the review date', true );
	ediworman_queue_expect( 2 === count( $ediworman_returning ) && array( $ediworman_old ) === $ediworman_list( $ediworman_returning[1] )->posts, 'Reactivated custom rule did not return to the queue after recalculation.' );

	$ediworman_legacy = $ediworman_insert( array( 'post_type' => 'ediworman_template', 'post_status' => 'publish', 'post_title' => 'Legacy failure queue template' ) );
	update_post_meta( $ediworman_legacy, '_ediworman_items', array( 'Reviewed by editor', 'Reviewed by editor' ) );
	$ediworman_mapping['post_type_templates'][ $ediworman_type ] = $ediworman_legacy;
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_mapping );
	$ediworman_legacy_options = EDIWORMAN_Readiness::get_failure_filter_options( $ediworman_type )['manual'];
	ediworman_queue_expect( 1 === count( $ediworman_legacy_options ) && empty( $ediworman_list( $ediworman_first_key )->posts ), 'Remap was not reflected in filter keys or duplicate legacy labels were split.' );
	$ediworman_legacy_key = array_key_first( $ediworman_legacy_options );
	EDIWORMAN_Readiness::refresh_cache_for_post( $ediworman_draft );
	ediworman_queue_expect( array( $ediworman_draft ) === $ediworman_list( $ediworman_legacy_key )->posts, 'Duplicate legacy items counted the same post twice.' );
	update_post_meta( $ediworman_draft, '_ediworman_checked_items', array( 'Reviewed by editor' ) );
	ediworman_queue_expect( empty( $ediworman_list( $ediworman_legacy_key )->posts ), 'Legacy checked state did not clear the matching failure.' );

	update_post_meta( $ediworman_legacy, '_ediworman_items', array() );
	update_post_meta( $ediworman_legacy, EDIWORMAN_Automatic_Requirements::META_KEY, array( 'excerpt' => array( 'enabled' => true ) ) );
	$ediworman_race = $ediworman_insert( array( 'post_title' => 'Concurrent readiness fixture', 'post_excerpt' => 'Originally present' ) + $ediworman_post );
	foreach ( array( 'update_post_metadata', 'updated_post_meta' ) as $ediworman_hook ) {
		$ediworman_newer_refresh = static function ( $result, $post_id, $key, $value ) use ( $ediworman_race, $ediworman_hook, &$ediworman_newer_refresh ) {
			if ( $ediworman_race === (int) $post_id && EDIWORMAN_Readiness::READINESS_CACHE_META === $key && 'incomplete' === $value ) {
				remove_filter( $ediworman_hook, $ediworman_newer_refresh, 10 );
				wp_update_post( array( 'ID' => $post_id, 'post_excerpt' => 'Saved by the newer request' ) );
			}
			return $result;
		};
		add_filter( $ediworman_hook, $ediworman_newer_refresh, 10, 4 );
		wp_update_post( array( 'ID' => $ediworman_race, 'post_excerpt' => '' ) );
		remove_filter( $ediworman_hook, $ediworman_newer_refresh, 10 );
		ediworman_queue_expect( 'Saved by the newer request' === get_post_field( 'post_excerpt', $ediworman_race ) && 'ready' === EDIWORMAN_Readiness::get_readiness_for_post( $ediworman_race )['readiness'], 'The concurrent refresh left the older readiness status.' );
		ediworman_queue_expect( array( EDIWORMAN_Readiness::FAILURE_CACHE_PREFIX ) === get_post_meta( $ediworman_race, EDIWORMAN_Readiness::FAILURE_CACHE_META, false ), 'An older refresh overwrote the latest failure snapshot or left a superseded copy.' );
	}

	$ediworman_stale_template = wp_cache_get( $ediworman_legacy, 'post_meta' );
	$ediworman_newer_template = static function ( $result, $post_id, $key, $value ) use ( $ediworman_race, $ediworman_legacy, $ediworman_stale_template, &$ediworman_newer_template ) {
		if ( $ediworman_race === (int) $post_id && EDIWORMAN_Readiness::READINESS_CACHE_META === $key && 'incomplete' === $value ) {
			remove_filter( 'update_post_metadata', $ediworman_newer_template, 10 );
			update_post_meta( $ediworman_legacy, EDIWORMAN_Automatic_Requirements::META_KEY, array( 'excerpt' => array( 'enabled' => false ) ) );
			EDIWORMAN_Readiness::refresh_cache_for_post( $ediworman_race );
			// Simulate the older worker's local cache after the newer worker commits.
			wp_cache_set( $ediworman_legacy, $ediworman_stale_template, 'post_meta' );
		}
		return $result;
	};
	add_filter( 'update_post_metadata', $ediworman_newer_template, 10, 4 );
	wp_update_post( array( 'ID' => $ediworman_race, 'post_excerpt' => '' ) );
	remove_filter( 'update_post_metadata', $ediworman_newer_template, 10 );
	ediworman_queue_expect( '' === get_post_field( 'post_excerpt', $ediworman_race ) && 'ready' === EDIWORMAN_Readiness::get_readiness_for_post( $ediworman_race )['readiness'], 'A contended refresh reused stale template configuration.' );
	ediworman_queue_expect( array( EDIWORMAN_Readiness::FAILURE_CACHE_PREFIX ) === get_post_meta( $ediworman_race, EDIWORMAN_Readiness::FAILURE_CACHE_META, false ), 'A stale template generated a false failure.' );

	WP_CLI::success( 'Failed requirement options, exact counts, scoped list filters, coverage, invalidation, and legacy/V2 behavior passed.' );
} finally {
	foreach ( array_reverse( $ediworman_created ) as $ediworman_id ) {
		wp_delete_post( $ediworman_id, true );
	}
	foreach ( array( $ediworman_user_id, $ediworman_author_id ) as $ediworman_id ) {
		if ( is_int( $ediworman_id ) && $ediworman_id > 0 ) {
			wp_delete_user( $ediworman_id );
		}
	}
	if ( null === $ediworman_saved_settings ) {
		delete_option( EDIWORMAN_Settings::OPTION_NAME );
	} else {
		update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_saved_settings );
	}
	if ( null === $ediworman_saved_fingerprint ) {
		delete_option( EDIWORMAN_Rule_Registry::FINGERPRINT_OPTION );
	} else {
		update_option( EDIWORMAN_Rule_Registry::FINGERPRINT_OPTION, $ediworman_saved_fingerprint );
	}
	$_GET = $ediworman_saved_get;
	$_REQUEST = $ediworman_saved_request;
	wp_set_current_user( $ediworman_saved_user );
	unregister_post_type( $ediworman_type );
}
