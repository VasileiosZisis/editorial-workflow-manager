<?php
/**
 * Run with wp eval-file tests/manual-review-integration.php allow-local-fixtures.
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
function ediworman_manual_expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

$ediworman_previous_settings = get_option( EDIWORMAN_Settings::OPTION_NAME, null );
$ediworman_previous_user = get_current_user_id();
$ediworman_created = array();
$ediworman_author  = 0;
$ediworman_mails = array();
$ediworman_mail_hook = static function ( $result, $mail ) use ( &$ediworman_mails ) {
	$ediworman_mails[] = $mail;
	return true;
};
add_filter( 'pre_wp_mail', $ediworman_mail_hook, PHP_INT_MAX, 2 );

$ediworman_insert = static function ( $fields ) use ( &$ediworman_created ) {
	$id = wp_insert_post( wp_slash( $fields ), true );
	ediworman_manual_expect( is_int( $id ) && $id > 0, 'Fixture creation failed.' );
	$ediworman_created[] = $id;
	return $id;
};
$ediworman_rest = static function ( $post_id, $fields = array(), $method = 'POST', $suffix = '' ) {
	$request = new WP_REST_Request( $method, '/wp/v2/posts/' . $post_id . $suffix );
	$request->set_body_params( $fields );
	return rest_do_request( $request );
};
$ediworman_state = static function ( $post_id ) {
	return EDIWORMAN_Manual_Review::get_state( get_post( $post_id ), EDIWORMAN_Readiness::get_template_data_for_post_type( 'post' ) );
};
$ediworman_intent = static function ( $post_id, $state, $action, $marks, $fields = array() ) {
	$post_fields = $fields + (array) get_post( $post_id );
	return array(
		'template' => $state['template'],
		'base'     => $state['base'],
		'save_base' => $state['save_base'],
		'action'   => $action,
		'version'  => EDIWORMAN_Manual_Review::version( $post_fields ),
		'items'    => $marks,
	);
};
$ediworman_readiness = static function ( $post_id ) {
	return EDIWORMAN_Readiness::evaluate_readiness_for_post( $post_id )['readiness'];
};

try {
	global $wpdb;
	$ediworman_admin_ids = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	ediworman_manual_expect( ! empty( $ediworman_admin_ids ), 'A local administrator is required.' );
	$ediworman_admin = (int) $ediworman_admin_ids[0];
	wp_set_current_user( $ediworman_admin );
	$ediworman_required_one = wp_generate_uuid4();
	$ediworman_required_two = wp_generate_uuid4();
	$ediworman_optional = wp_generate_uuid4();
	$ediworman_template = $ediworman_insert( array( 'post_type' => 'ediworman_template', 'post_title' => 'Manual version fixture', 'post_status' => 'publish' ) );
	update_post_meta(
		$ediworman_template,
		'_ediworman_items_v2',
		array(
			array( 'id' => $ediworman_required_one, 'label' => 'Verify sources', 'required' => true ),
			array( 'id' => $ediworman_required_two, 'label' => 'Check figures', 'required' => true ),
			array( 'id' => $ediworman_optional, 'label' => 'Add reading', 'required' => false ),
		)
	);
	$ediworman_required = array( $ediworman_required_one, $ediworman_required_two );
	$ediworman_settings = array(
		'post_type_templates' => array( 'post' => $ediworman_template ),
		'publication_modes'   => array( 'post' => 'block' ),
		'scheduled_hold_alerts' => array( 'enabled' => true, 'email' => 'manual-review-fixture@example.test' ),
	);
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_settings );
	$ediworman_post = $ediworman_insert( array(
		'post_author'  => $ediworman_admin,
		'post_title'   => 'Original title',
		'post_content' => '<!-- wp:paragraph --><p>Original article.</p><!-- /wp:paragraph -->',
		'post_excerpt' => 'Original excerpt',
		'post_status'  => 'draft',
		'meta_input'   => array( EDIWORMAN_Manual_Review::V2_MARKS => array_merge( $ediworman_required, array( $ediworman_optional ) ) ),
	) );
	$ediworman_old = $ediworman_state( $ediworman_post );
	ediworman_manual_expect( 'ready' === $ediworman_readiness( $ediworman_post ), 'Existing manual checkmarks lost readiness.' );
	wp_update_post( array( 'ID' => $ediworman_post, 'comment_status' => 'closed', 'post_name' => 'manual-review-fixture' ) );
	EDIWORMAN_Readiness::refresh_cache_for_post( $ediworman_post );
	ediworman_manual_expect( $ediworman_old === $ediworman_state( $ediworman_post ) && ! metadata_exists( 'post', $ediworman_post, EDIWORMAN_Manual_Review::META_KEY ), 'An unrelated save or recalculation changed the review baseline.' );
	wp_update_post( array( 'ID' => $ediworman_post, 'post_title' => 'Changed title' ) );
	$ediworman_stale = $ediworman_state( $ediworman_post );
	ediworman_manual_expect( $ediworman_old['base'] === $ediworman_stale['base'] && $ediworman_old['save_base'] !== $ediworman_stale['save_base'] && 'incomplete' === $ediworman_readiness( $ediworman_post ), 'The first content edit did not leave the original marks visible and stale.' );
	ediworman_manual_expect( str_contains( implode( ' ', EDIWORMAN_Readiness::get_missing_required_item_labels( $ediworman_post ) ), 'Verify sources needs rechecking' ), 'Stale required guidance was missing.' );
	wp_update_post( array( 'ID' => $ediworman_post, 'post_title' => 'Original title' ) );
	ediworman_manual_expect( 'ready' === $ediworman_readiness( $ediworman_post ), 'Returning to the reviewed version did not restore readiness.' );

	$ediworman_body = '<!-- wp:paragraph --><p>Revised article with <a href="/reference">a source</a>.</p><!-- /wp:paragraph -->';
	$ediworman_failed = $ediworman_rest( $ediworman_post, array( 'content' => $ediworman_body, 'status' => 'publish' ) );
	ediworman_manual_expect( 409 === $ediworman_failed->get_status() && 'draft' === get_post_status( $ediworman_post ) && get_post_field( 'post_content', $ediworman_post ) === $ediworman_body, 'Block did not hold and preserve a revised article.' );
	$ediworman_wrong = $ediworman_intent( $ediworman_post, $ediworman_old, 'edit', $ediworman_required );
	$ediworman_failed = $ediworman_rest( $ediworman_post, array( EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_wrong, 'status' => 'publish' ) );
	ediworman_manual_expect( 409 === $ediworman_failed->get_status() && 'ediworman_review_conflict' === $ediworman_failed->get_data()['code'] && 'incomplete' === $ediworman_readiness( $ediworman_post ), 'An ordinary mark change certified an old batch.' );
	$ediworman_excerpt = 'Revised excerpt with Unicode 🌱';
	$ediworman_older_snapshot = get_post( $ediworman_post );
	$ediworman_new_intent = $ediworman_intent( $ediworman_post, $ediworman_state( $ediworman_post ), 'reset', $ediworman_required, array( 'post_excerpt' => $ediworman_excerpt ) );
	$ediworman_published = $ediworman_rest( $ediworman_post, array( EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_new_intent, 'excerpt' => $ediworman_excerpt, 'status' => 'publish' ) );
	ediworman_manual_expect( 200 === $ediworman_published->get_status() && 'publish' === get_post_status( $ediworman_post ), 'A content edit, request to recheck, and checked requirements could not publish together: ' . wp_json_encode( $ediworman_published->get_data() ) );
	ediworman_manual_expect( 'ready' === $ediworman_readiness( $ediworman_post ) && ! in_array( $ediworman_optional, get_post_meta( $ediworman_post, EDIWORMAN_Manual_Review::V2_MARKS, true ), true ), 'Reset kept the previous optional mark or missed a required one.' );
	$ediworman_saved_post = get_post( $ediworman_post, ARRAY_A );
	$ediworman_saved_review = $ediworman_state( $ediworman_post );
	// Authorization may already have loaded an old snapshot in a worker that was waiting to save.
	wp_cache_set( $ediworman_post, $ediworman_older_snapshot, 'posts' );
	$ediworman_conflict = $ediworman_rest(
		$ediworman_post,
		array(
			'title'   => 'Older tab title',
			'content' => 'Older tab body',
			'excerpt' => 'Older tab excerpt',
			'status'  => 'draft',
			EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_new_intent,
		)
	);
	wp_cache_delete( $ediworman_post, 'posts' );
	ediworman_manual_expect( get_post( $ediworman_post, ARRAY_A ) === $ediworman_saved_post && 'ready' === $ediworman_readiness( $ediworman_post ), 'A rejected older tab changed saved content, status, or readiness.' );
	ediworman_manual_expect( 409 === $ediworman_conflict->get_status() && 'not_started' === $ediworman_conflict->get_data()['data']['post_write'] && $ediworman_saved_review === $ediworman_state( $ediworman_post ), 'An older tab overwrote the latest review or lacked recovery data.' );
	$ediworman_changed = $ediworman_rest( $ediworman_post, array( 'excerpt' => 'A later update to an already published post' ) );
	ediworman_manual_expect( 200 === $ediworman_changed->get_status() && 'publish' === get_post_status( $ediworman_post ) && 'incomplete' === $ediworman_readiness( $ediworman_post ), 'An existing published post was blocked or falsely remained ready.' );
	wp_set_current_user( 0 );
	$ediworman_public = $ediworman_rest( $ediworman_post, array(), 'GET' );
	ediworman_manual_expect( ! array_key_exists( EDIWORMAN_Manual_Review::REST_FIELD, $ediworman_public->get_data() ), 'The editor-only review state appeared publicly.' );
	ediworman_manual_expect( 401 === $ediworman_rest( $ediworman_post, array( EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_new_intent ) )->get_status(), 'An anonymous user could submit a review.' );
	wp_set_current_user( $ediworman_admin );

	$ediworman_overlap = $ediworman_insert( array( 'post_author' => $ediworman_admin, 'post_title' => 'Concurrent first review', 'post_status' => 'draft' ) );
	$ediworman_initial_review = $ediworman_state( $ediworman_overlap );
	$ediworman_other_result = null;
	$ediworman_nested = static function ( $result, $post_id, $key ) use ( $ediworman_overlap, $ediworman_initial_review, $ediworman_required_two, $ediworman_rest, $ediworman_intent, &$ediworman_nested, &$ediworman_other_result ) {
		if ( EDIWORMAN_Manual_Review::META_KEY === $key && $post_id === $ediworman_overlap ) {
			remove_filter( 'add_post_metadata', $ediworman_nested, 10 );
			$intent = $ediworman_intent( $post_id, $ediworman_initial_review, 'edit', array( $ediworman_required_two ) );
			$ediworman_other_result = $ediworman_rest( $post_id, array( EDIWORMAN_Manual_Review::REST_FIELD => $intent ) );
		}
		return $result;
	};
	add_filter( 'add_post_metadata', $ediworman_nested, 10, 3 );
	$ediworman_winning_review = $ediworman_intent( $ediworman_overlap, $ediworman_initial_review, 'edit', array( $ediworman_required_one ) );
	$ediworman_winning_save = $ediworman_rest( $ediworman_overlap, array( EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_winning_review ) );
	remove_filter( 'add_post_metadata', $ediworman_nested, 10 );
	ediworman_manual_expect( 200 === $ediworman_winning_save->get_status() && $ediworman_other_result && 409 === $ediworman_other_result->get_status() && array( $ediworman_required_one ) === $ediworman_state( $ediworman_overlap )['items'], 'Overlapping first saves did not serialize their marks.' );

	$ediworman_nested_content = static function ( $result, $post_id, $key ) use ( $ediworman_overlap, &$ediworman_nested_content ) {
		if ( EDIWORMAN_Manual_Review::V2_MARKS === $key && $post_id === $ediworman_overlap ) {
			remove_filter( 'update_post_metadata', $ediworman_nested_content, 10 );
			$before = get_post( $post_id );
			wp_update_post( array( 'ID' => $post_id, 'post_title' => 'Concurrent content edit' ) );
			// Restore the old worker's request-local snapshot while keeping the database edit.
			wp_cache_set( $post_id, $before, 'posts' );
		}
		return $result;
	};
	add_filter( 'update_post_metadata', $ediworman_nested_content, 10, 3 );
	$ediworman_overtaken_review = $ediworman_intent( $ediworman_overlap, $ediworman_state( $ediworman_overlap ), 'edit', $ediworman_required );
	$ediworman_overtaken_save = $ediworman_rest( $ediworman_overlap, array( EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_overtaken_review, 'status' => 'publish' ) );
	remove_filter( 'update_post_metadata', $ediworman_nested_content, 10 );
	ediworman_manual_expect( 422 === $ediworman_overtaken_save->get_status() && 'saved' === $ediworman_overtaken_save->get_data()['data']['post_write'] && 'draft' === get_post_status( $ediworman_overlap ) && 'Concurrent content edit' === get_post_field( 'post_title', $ediworman_overlap ) && 'incomplete' === $ediworman_readiness( $ediworman_overlap ), 'A concurrent content edit was published with a superseded review.' );

	$ediworman_no_mapping = $ediworman_insert( array( 'post_title' => 'Previously mapped article', 'post_status' => 'draft', 'meta_input' => array( EDIWORMAN_Manual_Review::V2_MARKS => $ediworman_required ) ) );
	$ediworman_unmapped_settings = $ediworman_settings;
	$ediworman_unmapped_settings['post_type_templates'] = array();
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_unmapped_settings );
	wp_update_post( array( 'ID' => $ediworman_no_mapping, 'post_title' => 'Edited without a template' ) );
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_settings );
	ediworman_manual_expect( 'incomplete' === $ediworman_readiness( $ediworman_no_mapping ), 'Restoring the mapping certified marks from before an unmapped content edit.' );

	$ediworman_backup_baseline = $ediworman_insert( array( 'post_title' => 'Baseline persistence fixture', 'post_status' => 'draft', 'meta_input' => array( EDIWORMAN_Manual_Review::V2_MARKS => $ediworman_required ) ) );
	$ediworman_fail_baseline = static function ( $result, $post_id, $key ) use ( $ediworman_backup_baseline ) {
		return EDIWORMAN_Manual_Review::FALLBACK_META === $key && $post_id === $ediworman_backup_baseline ? false : $result;
	};
	add_filter( 'add_post_metadata', $ediworman_fail_baseline, 10, 3 );
	wp_update_post( array( 'ID' => $ediworman_backup_baseline, 'post_content' => 'Edit with a failed first checkpoint write', 'post_status' => 'publish' ), true );
	remove_filter( 'add_post_metadata', $ediworman_fail_baseline, 10 );
	ediworman_manual_expect( 'draft' === get_post_status( $ediworman_backup_baseline ) && 'incomplete' === $ediworman_readiness( $ediworman_backup_baseline ) && metadata_exists( 'post', $ediworman_backup_baseline, EDIWORMAN_Manual_Review::RECOVERY_META ), 'A failed baseline write let old marks authorize changed content.' );

	$ediworman_unreviewed = $ediworman_insert( array( 'post_author' => $ediworman_admin, 'post_title' => 'First manual review', 'post_status' => 'draft' ) );
	$ediworman_raw_marks = $ediworman_rest( $ediworman_unreviewed, array( 'meta' => array( EDIWORMAN_Manual_Review::V2_MARKS => $ediworman_required ), 'status' => 'publish' ) );
	ediworman_manual_expect( 409 === $ediworman_raw_marks->get_status() && 'not_started' === $ediworman_raw_marks->get_data()['data']['post_write'] && 'draft' === get_post_status( $ediworman_unreviewed ), 'A direct REST marks write bypassed the reviewed publication flow.' );
	$ediworman_first_intent = $ediworman_intent( $ediworman_unreviewed, $ediworman_state( $ediworman_unreviewed ), 'edit', $ediworman_required, array( 'post_content' => 'New text' ) );
	$ediworman_first_save = $ediworman_rest( $ediworman_unreviewed, array( 'content' => 'New text', EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_first_intent ) );
	ediworman_manual_expect( 200 === $ediworman_first_save->get_status() && 'ready' === $ediworman_readiness( $ediworman_unreviewed ), 'Could not check new content together with the first manual save.' );
	wp_save_post_revision( $ediworman_unreviewed );
	$ediworman_reviewed_revisions = wp_get_post_revisions( $ediworman_unreviewed );
	$ediworman_reviewed_revision = 0;
	foreach ( $ediworman_reviewed_revisions as $revision ) {
		if ( 'New text' === $revision->post_content ) {
			$ediworman_reviewed_revision = (int) $revision->ID;
			break;
		}
	}
	$ediworman_autosave = $ediworman_rest( $ediworman_unreviewed, array( 'content' => 'Revised by autosave' ), 'POST', '/autosaves' );
	ediworman_manual_expect( $ediworman_autosave->get_status() < 300 && 'Revised by autosave' === get_post_field( 'post_content', $ediworman_unreviewed ) && 'incomplete' === $ediworman_readiness( $ediworman_unreviewed ), 'A parent-changing autosave carried forward a review.' );
	ediworman_manual_expect( ( $ediworman_autosave->get_data()[ EDIWORMAN_Manual_Review::REST_FIELD ]['save_base'] ?? '' ) === $ediworman_state( $ediworman_unreviewed )['save_base'], 'Parent autosave did not return the saved post token.' );
	$ediworman_lose_claim = static function ( $prepared ) use ( $wpdb, $ediworman_unreviewed ) {
		$name = 'ediworman:' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix . '|' . get_current_blog_id() . '|' . $ediworman_unreviewed ), 0, 54 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Simulate losing only this fixture's database claim before core writes.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		return $prepared;
	};
	add_filter( 'rest_pre_insert_post', $ediworman_lose_claim );
	try {
		foreach ( array( '', '/autosaves' ) as $ediworman_suffix ) {
			$ediworman_interrupted = $ediworman_rest( $ediworman_unreviewed, array( 'content' => 'Interrupted save must not write this' ), 'POST', $ediworman_suffix );
			ediworman_manual_expect( 503 === $ediworman_interrupted->get_status() && 'Revised by autosave' === get_post_field( 'post_content', $ediworman_unreviewed ), 'Core wrote parent content after losing the database claim.' );
		}
	} finally {
		remove_filter( 'rest_pre_insert_post', $ediworman_lose_claim );
	}
	ediworman_manual_expect( $ediworman_reviewed_revision > 0 && wp_restore_post_revision( $ediworman_reviewed_revision ) && 'ready' === $ediworman_readiness( $ediworman_unreviewed ), 'Restoring the reviewed revision did not restore readiness.' );
	$ediworman_saved_state = $ediworman_state( $ediworman_post );
	$ediworman_draft_revision = $ediworman_rest( $ediworman_post, array( 'content' => 'Only an autosave revision' ), 'POST', '/autosaves' );
	$ediworman_draft_revision = absint( $ediworman_draft_revision->get_data()['id'] ?? 0 );
	ediworman_manual_expect( wp_is_post_autosave( $ediworman_draft_revision ) === $ediworman_post && get_post_field( 'post_content', $ediworman_post ) === $ediworman_body && $ediworman_state( $ediworman_post ) === $ediworman_saved_state, 'A revision-only autosave changed the reviewed parent.' );

	$ediworman_future = $ediworman_insert( array(
		'post_title'   => 'Checked scheduled post',
		'post_status'  => 'future',
		'post_date'    => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
		'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
		'meta_input'   => array( EDIWORMAN_Manual_Review::V2_MARKS => $ediworman_required ),
	) );
	ediworman_manual_expect( 'future' === get_post_status( $ediworman_future ), 'Existing checkmarks unexpectedly prevented scheduling.' );
	$ediworman_settings['publication_modes']['post'] = 'advisory';
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_settings );
	wp_update_post( array( 'ID' => $ediworman_future, 'post_title' => 'Revised scheduled title' ) );
	ediworman_manual_expect( 'future' === get_post_status( $ediworman_future ) && 'incomplete' === $ediworman_readiness( $ediworman_future ), 'Advisory held an update or failed to flag stale checks.' );
	$ediworman_settings['publication_modes']['post'] = 'block';
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_settings );
	$ediworman_due = gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS );
	// Move only this fixture's scheduled date into the past without firing save hooks early.
	$wpdb->update( $wpdb->posts, array( 'post_date' => $ediworman_due, 'post_date_gmt' => $ediworman_due ), array( 'ID' => $ediworman_future ) );
	clean_post_cache( $ediworman_future );
	do_action( 'publish_future_post', $ediworman_future );
	ediworman_manual_expect( 'draft' === get_post_status( $ediworman_future ) && 1 === count( $ediworman_mails ) && str_contains( $ediworman_mails[0]['message'], 'Verify sources needs rechecking' ), 'The due post was not held with a scheduled alert explaining the stale item.' );

	$ediworman_create_title = 'Reviewed REST creation';
	$ediworman_create = new WP_REST_Request( 'POST', '/wp/v2/posts' );
	$ediworman_create->set_body_params(
		array(
			'title'   => $ediworman_create_title,
			'status'  => 'publish',
			EDIWORMAN_Manual_Review::REST_FIELD => array(
				'template' => $ediworman_template,
				'base'     => '',
				'version'  => EDIWORMAN_Manual_Review::version( array( 'post_title' => $ediworman_create_title ) ),
				'items'    => $ediworman_required,
				'action'   => 'edit',
			),
		)
	);
	$ediworman_create_result = rest_do_request( $ediworman_create );
	$ediworman_created_id    = absint( $ediworman_create_result->get_data()['id'] ?? $ediworman_create_result->get_data()['data']['post_id'] ?? 0 );
	if ( $ediworman_created_id ) {
		$ediworman_created[] = $ediworman_created_id;
	}
	ediworman_manual_expect( 201 === $ediworman_create_result->get_status() && 'publish' === get_post_status( $ediworman_created_id ) && 'ready' === $ediworman_readiness( $ediworman_created_id ), 'A new REST post did not acquire its claim and finalize a valid review.' );

	$ediworman_author = wp_insert_user( array( 'user_login' => 'ediworman-qa-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
	ediworman_manual_expect( is_int( $ediworman_author ), 'Failed to create a local Author fixture.' );
	wp_set_current_user( $ediworman_author );
	register_block_type( 'ediworman-qa/custom', array( 'attributes' => array( 'label' => array( 'type' => 'string' ) ) ) );
	$ediworman_custom = $ediworman_insert( array( 'post_author' => $ediworman_author, 'post_title' => 'Custom block sanitization', 'post_status' => 'draft' ) );
	$ediworman_markup = '<!-- wp:ediworman-qa/custom {"label":"Check"} --><p>Safe <marquee>review text</marquee></p><!-- /wp:ediworman-qa/custom -->';
	$ediworman_raw = $ediworman_intent( $ediworman_custom, $ediworman_state( $ediworman_custom ), 'edit', $ediworman_required, array( 'post_content' => $ediworman_markup ) );
	$ediworman_sanitized = $ediworman_rest( $ediworman_custom, array( 'content' => $ediworman_markup, 'status' => 'publish', EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_raw ) );
	$ediworman_stored = get_post_field( 'post_content', $ediworman_custom );
	$ediworman_block  = parse_blocks( $ediworman_stored )[0];
	ediworman_manual_expect(
		422 === $ediworman_sanitized->get_status() && 'saved' === $ediworman_sanitized->get_data()['data']['post_write'] &&
		'draft' === get_post_status( $ediworman_custom ) && 'ediworman-qa/custom' === $ediworman_block['blockName'] &&
		'Check' === $ediworman_block['attrs']['label'] && false === strpos( $ediworman_stored, '<marquee' ) && 'incomplete' === $ediworman_readiness( $ediworman_custom ),
		'Server sanitization did not preserve the custom block in an unreviewed draft.'
	);
	$ediworman_stored_review = $ediworman_intent( $ediworman_custom, $ediworman_state( $ediworman_custom ), 'reset', $ediworman_required );
	ediworman_manual_expect( 200 === $ediworman_rest( $ediworman_custom, array( 'status' => 'publish', EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_stored_review ) )->get_status(), 'An Author could not publish after reviewing the stored custom block.' );
	unregister_block_type( 'ediworman-qa/custom' );
	wp_set_current_user( $ediworman_admin );

	$ediworman_legacy = $ediworman_insert( array( 'post_type' => 'ediworman_template', 'post_title' => 'Manual legacy fixture', 'post_status' => 'publish' ) );
	update_post_meta( $ediworman_legacy, '_ediworman_items', array( 'Verify claims' ) );
	$ediworman_settings['post_type_templates']['post'] = $ediworman_legacy;
	update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_settings );
	$ediworman_legacy_post = $ediworman_insert( array( 'post_status' => 'draft', 'post_title' => 'Legacy article', 'meta_input' => array( EDIWORMAN_Manual_Review::LEGACY_MARKS => array( 'Verify claims' ) ) ) );
	wp_update_post( array( 'ID' => $ediworman_legacy_post, 'post_excerpt' => 'Revised legacy excerpt', 'post_status' => 'private' ), true );
	ediworman_manual_expect( 'draft' === get_post_status( $ediworman_legacy_post ) && 'incomplete' === $ediworman_readiness( $ediworman_legacy_post ), 'Programmatic first private publication certified stale legacy marks.' );
	$ediworman_legacy_reset = $ediworman_intent( $ediworman_legacy_post, $ediworman_state( $ediworman_legacy_post ), 'reset', array( 'Verify claims' ) );
	ediworman_manual_expect( 200 === $ediworman_rest( $ediworman_legacy_post, array( EDIWORMAN_Manual_Review::REST_FIELD => $ediworman_legacy_reset, 'status' => 'private' ) )->get_status() && 'private' === get_post_status( $ediworman_legacy_post ), 'A confirmed legacy review could not publish privately.' );
	wp_update_post( array( 'ID' => $ediworman_legacy_post, 'post_title' => 'Legacy private edit' ) );
	ediworman_manual_expect( 'private' === get_post_status( $ediworman_legacy_post ) && 'incomplete' === $ediworman_readiness( $ediworman_legacy_post ), 'Private content could not stay editable with stale marks.' );

	WP_CLI::success( 'Manual reconfirmation, saved versions, REST, autosaves, scheduled alerts, and legacy/V2 behavior passed.' );
} finally {
	remove_filter( 'pre_wp_mail', $ediworman_mail_hook, PHP_INT_MAX );
	foreach ( array_reverse( $ediworman_created ) as $ediworman_id ) {
		wp_delete_post( $ediworman_id, true );
	}
	if ( is_int( $ediworman_author ) && $ediworman_author > 0 ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $ediworman_author );
	}
	if ( null === $ediworman_previous_settings ) {
		delete_option( EDIWORMAN_Settings::OPTION_NAME );
	} else {
		update_option( EDIWORMAN_Settings::OPTION_NAME, $ediworman_previous_settings );
	}
	wp_set_current_user( $ediworman_previous_user );
}
