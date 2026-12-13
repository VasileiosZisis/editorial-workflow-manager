<?php
/**
 * Plugin uninstall handler.
 *
 * Runs when the plugin is deleted from WordPress.
 *
 * @package EditorialWorkflowManager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete plugin data for the current site.
 *
 * Note: uninstall.php is loaded without loading the plugin bootstrap file,
 * so do not rely on plugin constants/classes here.
 *
 * @return void
 */
function ediworman_uninstall_cleanup_site() {
	global $wpdb;

	// Events retain staging keys even when transients live in an external cache.
	foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
		foreach ( $hooks['ediworman_template_import_cleanup'] ?? array() as $event ) {
			$args = $event['args'];
			if ( is_array( $args ) && 2 === count( $args ) && is_string( $args[0] ) && preg_match( '/^ediworman_import_[0-9]+_[0-9]+_[a-zA-Z0-9]{48}$/D', $args[0] ) && is_string( $args[1] ) && hash_equals( 'ediworman_import_claim_' . hash( 'sha256', $args[0] ), $args[1] ) ) {
				delete_transient( $args[0] );
				delete_option( $args[1] );
			}
			wp_unschedule_event( $timestamp, 'ediworman_template_import_cleanup', $args );
		}
	}
	delete_option( 'ediworman_import_title_claim' );

	// User options are stored under the current site's database prefix.
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'ediworman_publication_announcement_dismissed', '', true );

	// Delete settings.
	delete_option( 'ediworman_settings' );
	delete_option( 'ediworman_quickstart_pending_version' );
	delete_option( 'ediworman_readiness_cache_version' );
	delete_option( 'ediworman_rule_registry_fingerprint' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Discover private non-autoloaded alert claims for Options API cleanup.
	$alert_claims = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ediworman_scheduled_hold_alert_' ) . '%' ) );
	foreach ( $alert_claims as $alert_claim ) {
		delete_option( $alert_claim );
	}

	// Remove post meta stored on edited content.
	delete_post_meta_by_key( '_ediworman_checked_items' );
	delete_post_meta_by_key( '_ediworman_checked_item_ids' );
	delete_post_meta_by_key( '_ediworman_manual_review' );
	delete_post_meta_by_key( '_ediworman_manual_review_baseline' );
	delete_post_meta_by_key( '_ediworman_manual_review_baseline_recovery' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove non-autoloaded private claims left by interrupted saves.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ediworman_manual_review_claim_' ) . '%' ) );
	delete_post_meta_by_key( '_ediworman_last_editor' );
	delete_post_meta_by_key( '_ediworman_publication_blocked' );
	delete_post_meta_by_key( '_ediworman_required_total_cache' );
	delete_post_meta_by_key( '_ediworman_required_done_cache' );
	delete_post_meta_by_key( '_ediworman_readiness_cache' );
	delete_post_meta_by_key( '_ediworman_failed_requirements_cache' );

	// Remove onboarding dismissal flags.
	delete_metadata( 'user', 0, 'ediworman_quickstart_dismissed_version', '', true );
	delete_metadata( 'user', 0, 'ediworman_editor_tour_dismissed_version', '', true );
	delete_metadata( 'user', 0, 'ediworman_review_completed_post_ids', '', true );
	delete_metadata( 'user', 0, 'ediworman_review_prompt_snoozed_until', '', true );
	delete_metadata( 'user', 0, 'ediworman_review_prompt_closed', '', true );

	// Remove checklist template item meta (in case templates are left behind).
	delete_post_meta_by_key( '_ediworman_items' );
	delete_post_meta_by_key( '_ediworman_items_v2' );
	delete_post_meta_by_key( '_ediworman_automatic_requirements' );

	// Delete checklist templates CPT posts.
	$limit = 100;

	do {
		$template_ids = get_posts(
			array(
				'post_type'      => 'ediworman_template',
				'post_status'    => 'any',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		foreach ( $template_ids as $template_id ) {
			wp_delete_post( (int) $template_id, true );
		}
	} while ( ! empty( $template_ids ) );
}

/**
 * Run uninstall for single-site or multisite.
 *
 * @return void
 */
function ediworman_uninstall() {
	if ( is_multisite() ) {
		$ediworman_site_ids = get_sites(
			array(
				'fields' => 'ids',
			)
		);

		foreach ( $ediworman_site_ids as $ediworman_site_id ) {
			switch_to_blog( (int) $ediworman_site_id );
			ediworman_uninstall_cleanup_site();
			restore_current_blog();
		}

		// In case anything was stored at network level in the future.
		delete_site_option( 'ediworman_settings' );
		return;
	}

	ediworman_uninstall_cleanup_site();
}

ediworman_uninstall();
