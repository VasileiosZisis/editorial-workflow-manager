<?php
/**
 * Serializes core REST writes to articles with manual checklists.
 *
 * @package EditorialWorkflowManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps one database connection's claim from preflight through the core save.
 */
final class EDIWORMAN_REST_Write_Guard {

	/**
	 * Claims and creation contexts keyed by exact REST request.
	 *
	 * @var array<string,array>
	 */
	private static $contexts = array();

	/**
	 * Register the authorized dispatch and cleanup hooks.
	 */
	public static function register_hooks() {
		add_filter( 'rest_dispatch_request', array( __CLASS__, 'dispatch' ), PHP_INT_MAX, 4 );
		add_filter( 'wp_insert_post_empty_content', array( __CLASS__, 'abort_unprotected_insert' ), PHP_INT_MAX, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_creation_hooks' ) );
		add_action( 'shutdown', array( __CLASS__, 'shutdown_cleanup' ) );
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'show_database_notice' ) );
		}
	}

	/**
	 * Warn administrators on settings, the Dashboard and affected editorial screens.
	 */
	public static function show_database_notice() {
		if ( ! current_user_can( 'manage_options' ) || self::uses_standard_database() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$is_settings = 'settings_page_ediworman-settings' === $screen->id;
		if ( ! $is_settings ) {
			$post_types = array();
			if ( 'dashboard' === $screen->id ) {
				$post_types = get_post_types( array( 'show_in_rest' => true ) );
			} elseif ( in_array( $screen->base, array( 'post', 'edit' ), true ) && ! empty( get_post_type_object( $screen->post_type )->show_in_rest ) ) {
				$post_types = array( $screen->post_type );
			}
			$affected = false;
			foreach ( $post_types as $post_type ) {
				$template = EDIWORMAN_Readiness::get_template_data_for_post_type( $post_type );
				$controller = get_post_type_object( $post_type )->rest_controller_class ?? '';
				if ( ! empty( $template['items'] ) && ( ! $controller || is_a( $controller, WP_REST_Posts_Controller::class, true ) ) ) {
					$affected = true;
					break;
				}
			}
			if ( ! $affected ) {
				return;
			}
		}
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'Editorial Workflow Manager cannot protect manual checklist saves on this database configuration.', 'editorial-workflow-manager' ); ?></strong></p>
			<p><?php esc_html_e( 'Block editor and standard WordPress REST saves for content types assigned a manual checklist will fail in both Advisory and Block mode. A custom database connection can put the save lock on a different connection from the post write.', 'editorial-workflow-manager' ); ?></p>
			<p><?php esc_html_e( 'Ask your host or database administrator whether you can return to the standard WordPress database connection. If your editorial policy allows, assign an automatic-only checklist template to the affected content types while the database setup stays in place.', 'editorial-workflow-manager' ); ?></p>
			<p><?php esc_html_e( 'After changing the database setup or template assignment, have editors preserve their unsaved work and reload any open editors.', 'editorial-workflow-manager' ); ?></p>
			<?php if ( ! $is_settings ) : ?>
				<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=ediworman-settings' ) ); ?>"><?php esc_html_e( 'Review editorial workflow settings', 'editorial-workflow-manager' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Claim newly allocated post IDs before core writes terms and metadata.
	 */
	public static function register_creation_hooks() {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
			add_action( 'rest_insert_' . $post_type, array( __CLASS__, 'claim_created_post' ), -PHP_INT_MAX, 3 );
		}
	}

	/**
	 * Run the matched core callback under a claim after core permission checks.
	 *
	 * @param mixed           $result  Earlier dispatch result.
	 * @param WP_REST_Request $request Authorized request.
	 * @param string          $route   Matched route pattern.
	 * @param array           $handler Matched handler.
	 * @return mixed
	 */
	public static function dispatch( $result, $request, $route, $handler ) {
		unset( $route );
		$callback = $handler['callback'] ?? null;
		if ( null !== $result || ! is_array( $callback ) || ! is_user_logged_in() ) {
			return $result;
		}
		list( $controller, $method ) = $callback;
		$autosave = $controller instanceof WP_REST_Autosaves_Controller && 'create_item' === $method;
		$creating = ! $autosave && 'create_item' === $method;
		if ( ! $autosave && ( ! $controller instanceof WP_REST_Posts_Controller || ! in_array( $method, array( 'create_item', 'update_item' ), true ) ) ) {
			return $result;
		}

		$post_id = $creating ? 0 : (int) $request->get_param( 'id' );
		if ( ! $creating && ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) ) {
			return $result;
		}

		$post      = $post_id ? self::fresh_post( $post_id ) : null;
		$post_type = $creating ? self::get_creation_type( $controller ) : ( $post->post_type ?? '' );
		if ( ! $post_type || in_array( $post_type, array( 'attachment', 'ediworman_template', 'revision' ), true ) ) {
			return $result;
		}
		$intent = $request->get_param( EDIWORMAN_Manual_Review::REST_FIELD );
		if ( ! isset( $intent['save_base'] ) && ! EDIWORMAN_Manual_Review::has_review_action( $intent ) && empty( self::fresh_template( $post_type )['items'] ) ) {
			return $result;
		}
		if ( $autosave && ! self::can_autosave_parent( $post ) ) {
			return $result;
		}

		$error = self::check_backend( $post_id );
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		$key = spl_object_hash( $request );
		if ( isset( self::$contexts[ $key ] ) ) {
			return self::claim_error( $post_id, true );
		}
		self::$contexts[ $key ] = array(
			'site' => get_current_blog_id(),
			'id'   => $post_id,
			'type' => $post_type,
			'request' => $request,
		);
		try {
			if ( $post_id ) {
				$error = self::acquire( $key, $post_id );
				if ( is_wp_error( $error ) ) {
					return $error;
				}
				$post = self::fresh_post( $post_id );
				if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
					return new WP_Error( 'ediworman_review_forbidden', __( 'You can no longer edit this post.', 'editorial-workflow-manager' ), array( 'status' => 403 ) );
				}
			}
			$template = self::fresh_template( $post_type );
			$error    = EDIWORMAN_Manual_Review::validate_submission( $intent, $post, $template, $request, $autosave );
			if ( is_wp_error( $error ) ) {
				return $error;
			}
			if ( $post_id && ! self::assert_claim( $request, $post_id ) ) {
				return self::unavailable( $post_id );
			}
			self::$contexts[ $key ]['template'] = self::manual_template( $template );

			$response = call_user_func( $callback, $request );
			if ( isset( self::$contexts[ $key ]['error'] ) ) {
				return self::$contexts[ $key ]['error'];
			}
			$saved_id = self::$contexts[ $key ]['id'];
			if ( $saved_id && ! is_wp_error( $response ) && ! self::assert_claim( $request, $saved_id ) ) {
				return self::late_error( $saved_id );
			}
			if ( $autosave && $response instanceof WP_REST_Response ) {
				$data = $response->get_data();
				if ( isset( $data['id'] ) && $post_id === (int) $data['id'] && self::assert_claim( $request, $post_id ) ) {
					$data[ EDIWORMAN_Manual_Review::REST_FIELD ] = EDIWORMAN_Manual_Review::read_rest_state( array( 'id' => $post_id ) );
					$response->set_data( $data );
				}
			}
			return rest_ensure_response( $response );
		} finally {
			self::release( $key );
		}
	}

	/**
	 * Claim a newly inserted post while it is still in the core create callback.
	 *
	 * @param WP_Post         $post     Created post.
	 * @param WP_REST_Request $request  Exact core request.
	 * @param bool            $creating Whether this was creation.
	 */
	public static function claim_created_post( $post, $request, $creating ) {
		$key = spl_object_hash( $request );
		if ( $creating && isset( self::$contexts[ $key ] ) && ! self::$contexts[ $key ]['id'] && $post->post_type === self::$contexts[ $key ]['type'] ) {
			$error = self::acquire( $key, $post->ID );
			if ( is_wp_error( $error ) ) {
				self::$contexts[ $key ]['error'] = self::late_error( $post->ID );
			}
		}
	}

	/**
	 * Fail the core parent write if its connection disappeared after dispatch.
	 *
	 * The core autosave controller does not propagate errors from post preparation.
	 * This filter runs inside both ordinary core saves and parent-changing autosaves.
	 *
	 * @param bool  $is_empty Whether core plans to abort this write.
	 * @param array $postarr Prepared WordPress post input.
	 * @return bool
	 */
	public static function abort_unprotected_insert( $is_empty, $postarr ) {
		$post_id = absint( $postarr['ID'] ?? 0 );
		if ( $post_id && ! $is_empty ) {
			foreach ( self::$contexts as $key => $context ) {
				if ( $post_id === $context['id'] && get_current_blog_id() === $context['site'] && ! self::assert_claim( $context['request'], $post_id ) ) {
					self::$contexts[ $key ]['error'] = self::late_error( $post_id );
					return true;
				}
			}
		}
		return $is_empty;
	}

	/**
	 * Whether a controller is being executed under the guard.
	 *
	 * @param WP_REST_Request $request Exact core request.
	 * @return bool
	 */
	public static function has_context( $request ) {
		return isset( self::$contexts[ spl_object_hash( $request ) ] );
	}

	/**
	 * Check whether manual definitions changed during core persistence.
	 *
	 * @param WP_REST_Request $request  Exact core request.
	 * @param array|null      $template Current mapped template.
	 * @return bool
	 */
	public static function template_matches( $request, $template ) {
		return ( self::$contexts[ spl_object_hash( $request ) ]['template'] ?? null ) === self::manual_template( $template );
	}

	/**
	 * Keep only the template fields relevant to the submitted review.
	 *
	 * @param array|null $template Mapped template.
	 * @return array|null
	 */
	private static function manual_template( $template ) {
		return $template ? array_intersect_key( $template, array_flip( array( 'template_id', 'template_mode', 'items' ) ) ) : null;
	}

	/**
	 * Check the claim still belongs to this request and writer connection.
	 *
	 * @param WP_REST_Request $request Exact core request.
	 * @param int             $post_id Parent post ID.
	 * @return bool
	 */
	public static function assert_claim( $request, $post_id ) {
		global $wpdb;
		$context = self::$contexts[ spl_object_hash( $request ) ] ?? array();
		if ( empty( $context['name'] ) || $context['id'] !== $post_id || get_current_blog_id() !== $context['site'] ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the live database session, never the object cache.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT CONNECTION_ID() = %d AND IS_USED_LOCK(%s) = CONNECTION_ID()', $context['connection'], $context['name'] ) );
	}

	/**
	 * Reload the post after authorization or a competing write.
	 *
	 * @param int $post_id Parent post ID.
	 * @return WP_Post|null
	 */
	public static function fresh_post( $post_id ) {
		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );
		return get_post( $post_id );
	}

	/**
	 * Reload the mapping and manual definitions from the current site.
	 *
	 * @param string $post_type Parent post type.
	 * @return array|null
	 */
	public static function fresh_template( $post_type ) {
		wp_cache_delete( EDIWORMAN_Settings::OPTION_NAME, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$settings    = get_option( EDIWORMAN_Settings::OPTION_NAME, array() );
		$template_id = absint( $settings['post_type_templates'][ $post_type ] ?? 0 );
		if ( $template_id ) {
			self::fresh_post( $template_id );
		}
		return EDIWORMAN_Readiness::get_template_data_for_post_type( $post_type );
	}

	/**
	 * Report lost protection after WordPress may have written the post.
	 *
	 * @param int $post_id Parent post ID.
	 * @return WP_Error
	 */
	public static function late_error( $post_id ) {
		return new WP_Error(
			'ediworman_save_unavailable',
			__( 'The save could not be verified. Preserve your edits and check the saved post before trying again.', 'editorial-workflow-manager' ),
			array( 'status' => 503, 'post_id' => $post_id, 'post_write' => 'uncertain', 'review_applied' => null )
		);
	}

	/**
	 * Report lost protection before core has started the post write.
	 *
	 * @param int $post_id Parent post ID.
	 * @return WP_Error
	 */
	public static function unavailable( $post_id ) {
		return self::claim_error( $post_id, false );
	}

	/**
	 * Release any claims remaining after interrupted PHP execution.
	 */
	public static function shutdown_cleanup() {
		foreach ( array_keys( self::$contexts ) as $key ) {
			self::release( $key );
		}
	}

	/**
	 * Match a create handler to its registered controller instance.
	 *
	 * @param WP_REST_Posts_Controller $controller Matched controller.
	 * @return string
	 */
	private static function get_creation_type( $controller ) {
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			if ( $controller === $type->get_rest_controller() ) {
				return $type->name;
			}
		}
		return '';
	}

	/**
	 * Catch autosaves that could write the parent if its editor lock changes.
	 *
	 * @param WP_Post $post Parent post.
	 * @return bool
	 */
	private static function can_autosave_parent( $post ) {
		return in_array( $post->post_status, array( 'draft', 'auto-draft' ), true ) && get_current_user_id() === (int) $post->post_author;
	}

	/**
	 * Reserve an immediate, connection-scoped mutex with no time-based takeover.
	 *
	 * @param string $key     Request identity.
	 * @param int    $post_id Parent post ID.
	 * @return WP_Error|null
	 */
	private static function acquire( $key, $post_id ) {
		global $wpdb;
		$site = get_current_blog_id();
		$name = 'ediworman:' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix . '|' . $site . '|' . $post_id ), 0, 54 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Acquire a MySQL/MariaDB mutex and record the owning connection in one statement.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT CONNECTION_ID() AS connection_id, GET_LOCK(%s, 0) AS acquired', $name ), ARRAY_A );
		if ( '1' !== (string) ( $row['acquired'] ?? '' ) ) {
			return self::claim_error( $post_id, isset( $row['acquired'] ) && '0' === (string) $row['acquired'] );
		}
		self::$contexts[ $key ]['id']         = $post_id;
		self::$contexts[ $key ]['name']       = $name;
		self::$contexts[ $key ]['connection'] = (int) $row['connection_id'];
		return null;
	}

	/**
	 * Reject unsupported connections or nested claims before core can write.
	 *
	 * @param int $post_id Parent post ID, or zero on creation.
	 * @return WP_Error|null
	 */
	private static function check_backend( $post_id ) {
		if ( ! self::uses_standard_database() ) {
			return self::claim_error( $post_id, false );
		}
		// Older MySQL releases allow only one named lock per connection.
		if ( self::$contexts ) {
			return self::claim_error( $post_id, true );
		}
		return null;
	}

	/**
	 * Detect configurations where the guard cannot verify writer-lock ownership.
	 *
	 * @return bool
	 */
	private static function uses_standard_database() {
		global $wpdb;
		// A database drop-in may route lock probes to a different connection than writes.
		return 'wpdb' === get_class( $wpdb ) && ! file_exists( WP_CONTENT_DIR . '/db.php' );
	}

	/**
	 * Release only this request's claim on the owning connection.
	 *
	 * @param string $key Request identity.
	 */
	private static function release( $key ) {
		global $wpdb;
		$context = self::$contexts[ $key ] ?? array();
		unset( self::$contexts[ $key ] );
		if ( ! empty( $context['name'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uncached, owner-checked release on the original connection.
			$wpdb->get_var( $wpdb->prepare( 'SELECT IF(CONNECTION_ID() = %d, RELEASE_LOCK(%s), NULL)', $context['connection'], $context['name'] ) );
		}
	}

	/**
	 * Distinguish an occupied claim from a database that could not protect a save.
	 *
	 * @param int  $post_id Parent post ID.
	 * @param bool $busy    Whether another save owns the claim.
	 * @return WP_Error
	 */
	private static function claim_error( $post_id, $busy ) {
		return new WP_Error(
			$busy ? 'ediworman_save_in_progress' : 'ediworman_save_unavailable',
			$busy ? __( 'Another save is in progress. Your changes are still in the editor.', 'editorial-workflow-manager' )
				: __( 'The post could not be protected for saving. Your changes are still in the editor.', 'editorial-workflow-manager' ),
			array( 'status' => $busy ? 409 : 503, 'post_id' => $post_id, 'post_write' => 'not_started', 'review_applied' => false )
		);
	}
}
