<?php
/**
 * Enqueue block editor assets (Gutenberg sidebar).
 *
 * @package EditorialWorkflowManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues editor scripts and localizes checklist data.
 */
class EDIWORMAN_Editor_Assets {

	/**
	 * Register editor enqueue hook.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue the sidebar JavaScript and pass checklist data to it.
	 *
	 * @return void
	 */
	public function enqueue() {
		global $post;

		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || empty( $screen->post_type ) || 'post' !== $screen->base ) {
			return;
		}

		$post_type = sanitize_key( $screen->post_type );
		if (
			! $post_type ||
			! post_type_exists( $post_type ) ||
			! post_type_supports( $post_type, 'editor' ) ||
			! use_block_editor_for_post_type( $post_type )
		) {
			return;
		}

		wp_enqueue_script(
			'ediworman-decorative-image',
			EDIWORMAN_URL . 'assets/js/ediworman-decorative-image.js',
			array( 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			EDIWORMAN_VERSION,
			true
		);
		wp_set_script_translations( 'ediworman-decorative-image', 'editorial-workflow-manager', EDIWORMAN_PATH . 'languages' );

		wp_enqueue_script(
			'ediworman-rule-api',
			EDIWORMAN_URL . 'assets/js/rule-api.js',
			array(),
			EDIWORMAN_VERSION,
			true
		);

		$template_id   = null;
		$items         = array();
		$template_mode = 'legacy';
		$automatic_data = array(
			'rules'             => array(),
			'taxonomyRestBases' => array(),
			'taxonomyRestFields' => array(),
			'editorScripts'     => array(),
		);
		$template_data = EDIWORMAN_Readiness::get_template_data_for_post_type( $post_type );
		$unavailable_rules = array();

		if ( null !== $template_data ) {
			$template_id    = $template_data['template_id'];
			$template_mode  = $template_data['template_mode'];
			$items          = $template_data['items'];
			$automatic_data = EDIWORMAN_Automatic_Requirements::get_editor_data( $template_id, $post_type );
			$unavailable_rules = EDIWORMAN_Automatic_Requirements::get_unavailable_custom_rule_ids( $template_data['automatic_requirements'] );
		}

		$editor_script_dependencies = array();
		if ( ! empty( $items ) ) {
			wp_enqueue_script( 'ediworman-review-version', EDIWORMAN_URL . 'assets/js/ediworman-review-version.js', array(), EDIWORMAN_VERSION, true );
			$editor_script_dependencies[] = 'ediworman-review-version';
		}
		$rule_keys = array_column( $automatic_data['rules'], 'key' );
		$image_alt_enabled = in_array( EDIWORMAN_Automatic_Requirements::IMAGE_ALT_TEXT, $rule_keys, true );
		if ( $image_alt_enabled ) {
			wp_enqueue_script( 'ediworman-image-alt', EDIWORMAN_URL . 'assets/js/ediworman-image-alt.js', array( 'wp-block-serialization-default-parser' ), EDIWORMAN_VERSION, true );
			$editor_script_dependencies[] = 'ediworman-image-alt';
		}
		$internal_links_enabled = in_array( EDIWORMAN_Automatic_Requirements::MINIMUM_INTERNAL_LINK_COUNT, $rule_keys, true );
		if ( $internal_links_enabled ) {
			wp_enqueue_script( 'ediworman-internal-links', EDIWORMAN_URL . 'assets/js/ediworman-internal-links.js', array(), EDIWORMAN_VERSION, true );
			$editor_script_dependencies[] = 'ediworman-internal-links';
		}
		foreach ( $automatic_data['editorScripts'] as $editor_script ) {
			if ( wp_script_is( $editor_script, 'registered' ) ) {
				wp_enqueue_script( $editor_script );
				$editor_script_dependencies[] = $editor_script;
			}
		}

		wp_enqueue_script(
			'ediworman-sidebar',
			EDIWORMAN_URL . 'assets/js/sidebar.js',
			array_merge(
				array(
					'ediworman-rule-api',
					'wp-plugins',
					'wp-edit-post',
					'wp-element',
					'wp-i18n',
					'wp-components',
					'wp-data',
					'wp-core-data',
					'wp-blocks',
					'wp-api-fetch',
				),
				$editor_script_dependencies
			),
			EDIWORMAN_VERSION,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'ediworman-sidebar', 'editorial-workflow-manager', EDIWORMAN_PATH . 'languages' );
		}

		wp_enqueue_style(
			'ediworman-sidebar',
			EDIWORMAN_URL . 'assets/css/sidebar.css',
			array(),
			EDIWORMAN_VERSION
		);

		$post_id       = $post instanceof WP_Post ? absint( $post->ID ) : 0;
		$permalink     = $internal_links_enabled ? EDIWORMAN_Internal_Links::get_post_url( $post_id ) : false;
		$saved_results = $post_id > 0 ? EDIWORMAN_Automatic_Requirements::evaluate_post( $post_id ) : array();

		wp_localize_script(
			'ediworman-sidebar',
			'EDIWORMAN_CHECKLIST_DATA',
			array(
				'templateId'   => $template_id,
				'unavailableChecksMessage' => EDIWORMAN_Automatic_Requirements::get_unavailable_custom_checks_message( $unavailable_rules ),
				'imageAltContext' => $image_alt_enabled ? array(
					'lightboxDefault' => EDIWORMAN_Image_Alt::is_lightbox_enabled_by_default(),
				) : null,
				'internalLinkContext' => $internal_links_enabled ? array(
					'homeUrl' => home_url( '/' ),
					'postUrl' => $permalink ? $permalink : home_url( '/' ),
					'entities' => EDIWORMAN_Internal_Links::get_entities(),
				) : null,
				'postType'     => $post_type,
				'templateMode' => $template_mode,
				'items'        => $items,
				'manualReview' => ! empty( $items ) && $post_id > 0 ? EDIWORMAN_Manual_Review::get_state( $post, $template_data ) : null,
				'postRestPath' => ! empty( $items ) && $post_id > 0 ? rest_get_route_for_post( $post ) : '',
				'automaticRequirements' => $automatic_data['rules'],
				'wordCountEntities'     => array_intersect( array_column( $automatic_data['rules'], 'key' ), array( EDIWORMAN_Automatic_Requirements::MINIMUM_WORD_COUNT, EDIWORMAN_Automatic_Requirements::MAXIMUM_WORD_COUNT ) ) ? EDIWORMAN_Automatic_Requirements::get_word_count_entities() : array(),
				'taxonomyRestBases'     => $automatic_data['taxonomyRestBases'],
				'taxonomyRestFields'    => $automatic_data['taxonomyRestFields'],
				'savedAutomaticResults' => $saved_results,
				'ruleResultSchemaVersion' => EDIWORMAN_Rule_Registry::RESULT_SCHEMA_VERSION,
				'ruleResultsRestPath'   => $post_id > 0 ? '/editorial-workflow-manager/v1/posts/' . $post_id . '/rules' : '',
				'ruleMessages'          => array(
					'saveToRefresh'  => __( 'Saved result. Save the post to refresh this requirement.', 'editorial-workflow-manager' ),
					'evaluationError' => __( 'This requirement could not be evaluated. Contact a site administrator.', 'editorial-workflow-manager' ),
				),
				'feedback'     => EDIWORMAN_Feedback::get_editor_data(),
				'publicationPolicy' => array(
					'mode'            => EDIWORMAN_Settings::get_publication_mode( $post_type ),
					'missingTemplate' => null === $template_data,
					'scheduledHeld'   => $post_id > 0 && ! empty( ( EDIWORMAN_Publication_Policy::get_blocked_details( $post_id ) ?? array() )['scheduled'] ),
				),
			)
		);

		if ( ! $template_id || ! $this->is_editor_tour_request() || EDIWORMAN_Onboarding::has_user_dismissed_editor_tour() ) {
			return;
		}

		wp_enqueue_style(
			'ediworman-sidebar-tour',
			EDIWORMAN_URL . 'assets/css/sidebar-tour.css',
			array(),
			EDIWORMAN_VERSION
		);

		wp_enqueue_script(
			'ediworman-sidebar-tour',
			EDIWORMAN_URL . 'assets/js/sidebar-tour.js',
			array(
				'ediworman-sidebar',
				'wp-plugins',
				'wp-edit-post',
				'wp-element',
				'wp-i18n',
				'wp-components',
				'wp-data',
			),
			EDIWORMAN_VERSION,
			true
		);

		wp_localize_script(
			'ediworman-sidebar-tour',
			'EDIWORMAN_EDITOR_TOUR_DATA',
			EDIWORMAN_Onboarding::get_editor_tour_script_data()
		);
	}

	/**
	 * Return whether the current request explicitly asks for the onboarding tour.
	 *
	 * @return bool
	 */
	private function is_editor_tour_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query arg that controls whether tour assets load.
		$tour_flag = isset( $_GET['ediworman_tour'] )
			? sanitize_text_field(
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query arg that controls whether tour assets load.
				wp_unslash( $_GET['ediworman_tour'] )
			)
			: '';

		return '1' === $tour_flag;
	}
}
