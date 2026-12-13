<?php
/**
 * Ties manual checkmarks to the content and template reviewed.
 *
 * @package EditorialWorkflowManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version and save manual checklist reviews.
 */
final class EDIWORMAN_Manual_Review {

	const META_KEY = '_ediworman_manual_review';
	const FALLBACK_META = '_ediworman_manual_review_baseline';
	const RECOVERY_META = '_ediworman_manual_review_baseline_recovery';
	const REST_FIELD = 'ediworman_manual_review';
	const LEGACY_MARKS = '_ediworman_checked_items';
	const V2_MARKS = '_ediworman_checked_item_ids';
	const CLAIM_PREFIX = 'ediworman_manual_review_claim_';

	/**
	 * Old versions to use if baseline storage fails during this request.
	 *
	 * @var array<int,array>
	 */
	private static $unsaved_baselines = array();

	/**
	 * Register parent-post and core REST hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'pre_post_update', array( __CLASS__, 'capture_previous_review' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_field' ) );
		add_action( 'deleted_post', array( __CLASS__, 'remove_claim' ) );
	}

	/**
	 * Use the ordinary authenticated core REST post save for editor review intents.
	 *
	 * @return void
	 */
	public static function register_rest_field() {
		$post_types = array_diff( get_post_types( array( 'show_in_rest' => true ) ), array( 'attachment', 'ediworman_template', 'revision' ) );
		register_rest_field(
			array_values( $post_types ),
			self::REST_FIELD,
			array(
				'get_callback'    => array( __CLASS__, 'read_rest_state' ),
				'update_callback' => array( __CLASS__, 'save_rest_review' ),
				'schema'          => array(
					'type'                 => 'object',
					'context'              => array( 'edit' ),
					'additionalProperties' => false,
					'properties'           => array(
						'template' => array( 'type' => 'integer', 'minimum' => 0 ),
						'version'  => array( 'type' => 'string', 'pattern' => '^(?:v1:[a-f0-9]{64})?$' ),
						'base'     => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$|^$' ),
						'items'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'current'  => array( 'type' => 'boolean' ),
						'action'   => array( 'type' => 'string', 'enum' => array( '', 'edit', 'reset' ) ),
					),
				),
			)
		);
	}

	/**
	 * Return the review state for a post the current user can edit.
	 *
	 * @param array $post_data Core REST response fields.
	 * @return array|null
	 */
	public static function read_rest_state( $post_data ) {
		$post_id = absint( $post_data['id'] ?? 0 );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}

		$post     = get_post( $post_id );
		$template = $post ? EDIWORMAN_Readiness::get_template_data_for_post_type( $post->post_type ) : null;
		return $template ? self::get_state( $post, $template ) : null;
	}

	/**
	 * Preserve the reviewed version before changing a post that has older checkmarks.
	 *
	 * @param int   $post_id Parent post ID.
	 * @param array $data    Final unslashed WordPress post fields.
	 * @return void
	 */
	public static function capture_previous_review( $post_id, $data ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! EDIWORMAN_Readiness::is_cacheable_post_type( $data['post_type'] ?? '' ) ) {
			return;
		}
		$before = get_post( $post_id );
		if ( ! $before ) {
			return;
		}

		$legacy = self::get_marks( $post_id, 'legacy' );
		$v2     = self::get_marks( $post_id, 'v2' );
		if ( empty( $legacy ) && empty( $v2 ) ) {
			return;
		}
		if ( self::get_baseline( $post_id ) ) {
			return;
		}

		$previous_version = self::version( (array) $before );
		if ( self::version( $data ) !== $previous_version ) {
			// Old marks can outlive a temporarily cleared mapping.
			$baseline = array( 'version' => $previous_version, 'legacy' => $legacy, 'v2' => $v2 );
			$encoded = wp_slash( $baseline );
			if (
				! add_post_meta( $post_id, self::FALLBACK_META, $encoded, true ) &&
				! self::get_baseline( $post_id ) &&
				! add_post_meta( $post_id, self::RECOVERY_META, $encoded, true ) &&
				! self::get_baseline( $post_id )
			) {
				self::$unsaved_baselines[ $post_id ] = $baseline;

				// Fail closed if WordPress could not persist the version for these marks.
				delete_post_meta( $post_id, self::LEGACY_MARKS );
				delete_post_meta( $post_id, self::V2_MARKS );
			}
		}
	}

	/**
	 * Get visible marks and the saved review version without updating either.
	 *
	 * @param WP_Post $post     Saved post.
	 * @param array   $template Normalized mapped template.
	 * @return array
	 */
	public static function get_state( $post, $template ) {
		$items   = self::get_active_marks( $post->ID, $template );
		$record  = self::get_effective_record( $post->ID, $template );
		if ( ! $record && ! empty( $items ) ) {
			$record = self::make_record( $template, self::version( (array) $post ), $items );
		}

		return array(
			'template' => $template['template_id'],
			'version'  => $record['version'] ?? '',
			'base'     => $record ? hash( 'sha256', wp_json_encode( $record ) ) : '',
			'items'    => $items,
			'current'  => ! $record || self::marks_match( $items, $record, $template ),
			'action'   => '',
		);
	}

	/**
	 * Determine which manual marks are stale for server-side readiness.
	 *
	 * @param WP_Post $post     Saved post.
	 * @param array   $template Normalized mapped template.
	 * @return array{items:array,stale:bool}
	 */
	public static function get_readiness_state( $post, $template ) {
		$items  = self::get_active_marks( $post->ID, $template );
		$record = empty( $items ) ? null : self::get_effective_record( $post->ID, $template );
		$stale  = $record && ( ! self::marks_match( $items, $record, $template ) || self::version( (array) $post ) !== $record['version'] );
		return array( 'items' => array_fill_keys( $items, true ), 'stale' => $stale );
	}

	/**
	 * Save a manual review only for the final saved content and the active template.
	 *
	 * The core REST controller handles authentication and runs this before the
	 * existing rest_after_insert publication gate.
	 *
	 * @param array           $intent Review submitted with the editor save.
	 * @param WP_Post         $post   Saved core post.
	 * @param string          $field  REST field name.
	 * @param WP_REST_Request $request Authenticated REST request.
	 * @return true|WP_Error
	 */
	public static function save_rest_review( $intent, $post, $field, $request ) {
		unset( $field );
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'ediworman_review_forbidden', __( 'You cannot recheck this post.', 'editorial-workflow-manager' ), array( 'status' => 403 ) );
		}
		if ( preg_match( '~/(?:autosaves|revisions)(?:/|$)~', $request->get_route() ) || wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return true;
		}
		if ( ! is_array( $intent ) || ! in_array( $intent['action'] ?? '', array( 'edit', 'reset' ), true ) ) {
			return true;
		}

		$post_id = $post->ID;
		$claim   = self::acquire_claim( $post_id );
		if ( ! $claim ) {
			return self::save_conflict( $post_id );
		}
		try {
			return self::commit_review( $post_id, $intent );
		} finally {
			self::release_claim( $post_id, $claim );
		}
	}

	/**
	 * Apply one editor's marks and save their checkpoint under a short claim.
	 *
	 * @param int   $post_id Content post ID.
	 * @param array $intent  Validated editor request.
	 * @return true|WP_Error
	 */
	private static function commit_review( $post_id, $intent ) {
		// A second request may have loaded these caches before it acquired the claim.
		$flushed = wp_cache_flush_runtime();
		if ( ! $flushed ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
			wp_cache_delete( EDIWORMAN_Settings::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		$post     = get_post( $post_id );
		if ( ! $flushed && $post ) {
			$template_id = EDIWORMAN_Settings::get_template_for_post_type( $post->post_type );
			if ( $template_id ) {
				wp_cache_delete( $template_id, 'posts' );
				wp_cache_delete( $template_id, 'post_meta' );
			}
		}
		$template = $post ? EDIWORMAN_Readiness::get_template_data_for_post_type( $post->post_type ) : null;
		if ( empty( $template['items'] ) || ( $intent['template'] ?? null ) !== $template['template_id'] || ! is_array( $intent['items'] ?? null ) ) {
			return self::save_conflict( $post_id );
		}

		$state   = self::get_state( $post, $template );
		$version = self::version( (array) $post );
		$allowed = self::get_template_keys( $template );
		$items   = array_values( array_unique( $intent['items'], SORT_STRING ) );
		$reset   = 'reset' === $intent['action'];
		if (
			( $intent['base'] ?? null ) !== $state['base'] ||
			( ( ! $reset || ! empty( $items ) ) && ( $intent['version'] ?? null ) !== $version ) ||
			array_diff( $items, $allowed ) ||
			( ! $reset && ! empty( $state['items'] ) && ( ! $state['current'] || $version !== $state['version'] ) )
		) {
			return self::save_conflict( $post_id );
		}

		$old_record = self::get_record( $post_id, $template );
		$record     = self::make_record( $template, $version, $items );
		if ( $record !== $old_record ) {
			$saved = $old_record
				? update_post_meta( $post_id, self::META_KEY, wp_slash( $record ), $old_record )
				: add_post_meta( $post_id, self::META_KEY, wp_slash( $record ) );
			if ( ! $saved ) {
				return self::save_conflict( $post_id );
			}
		}

		$mode       = $template['template_mode'];
		$meta_key   = self::get_marks_key( $mode );
		$marks      = array_merge( array_diff( self::get_marks( $post_id, $mode ), $allowed ), $record['items'] );
		// The existing legacy meta sanitizer unslashes labels in addition to the Metadata API.
		$encoded_marks = self::LEGACY_MARKS === $meta_key ? wp_slash( wp_slash( array_values( $marks ) ) ) : wp_slash( array_values( $marks ) );
		update_post_meta( $post_id, $meta_key, $encoded_marks );
		// A regular post save does not claim the review lock. Refetch the post it may have changed.
		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );
		$after = get_post( $post_id );
		EDIWORMAN_Readiness::refresh_cache_for_post( $post_id );
		if ( ! $after || self::version( (array) $after ) !== $version || self::get_active_marks( $post_id, $template ) !== $record['items'] ) {
			return self::save_conflict( $post_id );
		}

		return true;
	}

	/**
	 * Reserve the review commit without overwriting an active editor's claim.
	 *
	 * @param int $post_id Content post ID.
	 * @return string
	 */
	private static function acquire_claim( $post_id ) {
		global $wpdb;
		$name  = self::CLAIM_PREFIX . $post_id;
		$now   = time();
		$owner = ( $now + 5 * MINUTE_IN_SECONDS ) . ':' . wp_generate_uuid4();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %s", $name, $now . ':' ) );
		$saved = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $owner ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return 1 === $saved ? $owner : '';
	}

	/**
	 * Release this request's claim only.
	 *
	 * @param int    $post_id Content post ID.
	 * @param string $owner   Claim owner.
	 * @return void
	 */
	private static function release_claim( $post_id, $owner ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic owner-matched release of an uncached claim.
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::CLAIM_PREFIX . $post_id, 'option_value' => $owner ) );
	}

	/**
	 * Remove a claim if its content post is permanently deleted.
	 *
	 * @param int $post_id Content post ID.
	 * @return void
	 */
	public static function remove_claim( $post_id ) {
		delete_option( self::CLAIM_PREFIX . absint( $post_id ) );
	}

	/**
	 * Hash the three raw editorial fields with consistent line endings and UTF-8.
	 *
	 * @param array $data Raw WordPress post fields.
	 * @return string
	 */
	public static function version( $data ) {
		$fields = array();
		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $key ) {
			$fields[] = str_replace( array( "\r\n", "\r" ), "\n", $data[ $key ] ?? '' );
		}
		$fields[1] = self::normalize_block_comments( $fields[1] );
		return 'v1:' . hash( 'sha256', wp_json_encode( $fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS ) );
	}

	/**
	 * Ignore formatting changes Gutenberg makes while serializing block delimiters.
	 *
	 * @param string $body Stored body markup.
	 * @return string
	 */
	private static function normalize_block_comments( $body ) {
		$normalized = preg_replace_callback(
			'~<!--[ \t\r\n]+(/?wp:[a-z][a-z0-9_-]*(?:/[a-z][a-z0-9_-]*)?)[ \t\r\n]+(?:(\{(?:(?!-->)[\s\S])*?\})[ \t\r\n]+)?(/?)-->~',
			static function ( $parts ) {
				$attrs = $parts[2];
				if ( '' !== $attrs ) {
					if ( ! is_object( json_decode( $attrs ) ) ) {
						return $parts[0];
					}
					$attrs = preg_replace_callback( '/("(?:\\\\.|[^"\\\\])*")|[ \t\r\n]+/', static function ( $token ) {
						return $token[1] ?? '';
					}, $attrs );
				}
				if ( '{}' === $attrs || ( 'wp:paragraph' === $parts[1] && '{"dropCap":false}' === $attrs ) ) {
					$attrs = '';
				}
				return '<!-- ' . $parts[1] . ' ' . ( '' === $attrs ? '' : $attrs . ' ' ) . $parts[3] . '-->';
			},
			$body
		);
		return $normalized ?? $body;
	}

	/**
	 * Get the latest review belonging to this template and item format.
	 *
	 * @param int   $post_id  Content post ID.
	 * @param array $template Normalized mapped template.
	 * @return array|null
	 */
	private static function get_record( $post_id, $template ) {
		foreach ( array_reverse( get_post_meta( $post_id, self::META_KEY, false ) ) as $record ) {
			if ( is_array( $record ) && ( $record['template'] ?? null ) === $template['template_id'] && ( $record['format'] ?? null ) === $template['template_mode'] && is_string( $record['version'] ?? null ) && is_array( $record['items'] ?? null ) ) {
				return $record;
			}
		}
		return null;
	}

	/**
	 * Read a template's review, including the version before legacy marks first changed.
	 *
	 * @param int   $post_id Content post ID.
	 * @param array $template Normalized mapped template.
	 * @return array|null
	 */
	private static function get_effective_record( $post_id, $template ) {
		$record = self::get_record( $post_id, $template );
		if ( $record ) {
			return $record;
		}

		$baseline = self::get_baseline( $post_id );
		$marks    = $baseline[ $template['template_mode'] ] ?? array();
		if ( ! empty( $marks ) ) {
			$items = array_values( array_unique( array_intersect( $marks, self::get_template_keys( $template ) ) ) );
			return self::make_record( $template, $baseline['version'], $items );
		}
		return null;
	}

	/**
	 * Load the original content version for older checkmarks.
	 *
	 * @param int $post_id Content post ID.
	 * @return array
	 */
	private static function get_baseline( $post_id ) {
		$baseline = self::$unsaved_baselines[ $post_id ] ?? get_post_meta( $post_id, self::FALLBACK_META, true );
		if ( ! is_array( $baseline ) ) {
			$baseline = get_post_meta( $post_id, self::RECOVERY_META, true );
		}
		return is_array( $baseline ) ? $baseline : array();
	}

	/**
	 * Build a deterministic checkpoint and checked-item set.
	 *
	 * @param array    $template Normalized mapped template.
	 * @param string   $version  Reviewed content version.
	 * @param string[] $items    Active marked items.
	 * @return array
	 */
	private static function make_record( $template, $version, $items ) {
		sort( $items, SORT_STRING );
		return array( 'template' => $template['template_id'], 'format' => $template['template_mode'], 'version' => $version, 'items' => $items );
	}

	/**
	 * Get checked items for the active template in stable order.
	 *
	 * @param int   $post_id  Content post ID.
	 * @param array $template Normalized mapped template.
	 * @return string[]
	 */
	private static function get_active_marks( $post_id, $template ) {
		$items = array_values( array_unique( array_intersect( self::get_marks( $post_id, $template['template_mode'] ), self::get_template_keys( $template ) ) ) );
		sort( $items, SORT_STRING );
		return $items;
	}

	/**
	 * Return all marks of the active format, including any from older mappings.
	 *
	 * @param int   $post_id  Content post ID.
	 * @param string $mode Template item format.
	 * @return string[]
	 */
	private static function get_marks( $post_id, $mode ) {
		$key = self::get_marks_key( $mode );
		$raw = get_post_meta( $post_id, $key, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$items = array_map( 'strval', array_filter( $raw, 'is_scalar' ) );
		return array_map( self::V2_MARKS === $key ? 'strtolower' : 'sanitize_text_field', $items );
	}

	/**
	 * Return current template item identities.
	 *
	 * @param array $template Normalized mapped template.
	 * @return string[]
	 */
	private static function get_template_keys( $template ) {
		return array_column( $template['items'], 'v2' === $template['template_mode'] ? 'id' : 'label' );
	}

	/**
	 * Verify that the checked values agree with the checkpoint for current items.
	 *
	 * @param array $items    Active saved marks.
	 * @param array $record   Saved checkpoint.
	 * @param array $template Normalized mapped template.
	 * @return bool
	 */
	private static function marks_match( $items, $record, $template ) {
		return array_values( array_intersect( $record['items'], self::get_template_keys( $template ) ) ) === $items;
	}

	/**
	 * Select the existing checkbox meta for the template format.
	 *
	 * @param string $mode Template item format.
	 * @return string
	 */
	private static function get_marks_key( $mode ) {
		return 'v2' === $mode ? self::V2_MARKS : self::LEGACY_MARKS;
	}

	/**
	 * Explain that a submitted review could not be tied to the saved post.
	 *
	 * @param int $post_id Saved content post ID.
	 * @return WP_Error
	 */
	private static function save_conflict( $post_id ) {
		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );
		return new WP_Error(
			'ediworman_review_conflict',
			__( 'The manual review could not be saved for this version. Check the saved post and review its checklist before trying again.', 'editorial-workflow-manager' ),
			array(
				'status'      => 409,
				'post_id'     => $post_id,
				'post_status' => get_post_status( $post_id ),
				'review'      => self::read_rest_state( array( 'id' => $post_id ) ),
			)
		);
	}
}
