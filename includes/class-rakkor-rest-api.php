<?php
/**
 * REST API endpoints for saving and loading Rakkor JSON layouts.
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_REST_API {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register /rakkor/v1/layout/(?P<id>\d+) endpoints.
	 */
	public static function register_routes() {
		register_rest_route(
			'rakkor/v1',
			'/layout/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_layout' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'save_layout' ),
					'permission_callback' => array( __CLASS__, 'check_permissions' ),
				),
			)
		);
	}

	/**
	 * Verify user capability and valid post target.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function check_permissions( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
		if ( ! $post_id || ! get_post( $post_id ) ) {
			return new WP_Error( 'rakkor_invalid_post', __( 'Contenu introuvable.', 'rakkor' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rakkor_forbidden_post', __( 'Vous ne pouvez pas modifier ce contenu.', 'rakkor' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Return saved Rakkor layout (or auto-imported content) for a post.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function get_layout( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
		$post    = get_post( $post_id );
		$layout  = Rakkor_Admin::get_layout_for_editor( $post );
		$enabled = '1' === (string) get_post_meta( $post_id, RAKKOR_META_ENABLED, true );

		return rest_ensure_response(
			array(
				'postId'     => $post_id,
				'postTitle'  => $post->post_title,
				'postStatus' => $post->post_status,
				'viewUrl'    => get_permalink( $post_id ),
				'enabled'    => $enabled,
				'layout'     => $layout,
			)
		);
	}

	/**
	 * Validate, sanitize and persist Rakkor layout JSON, post title, and publish status.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_layout( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
		$post    = get_post( $post_id );
		$params  = $request->get_json_params();

		if ( ! is_array( $params ) || ! isset( $params['layout'] ) ) {
			return new WP_Error( 'rakkor_bad_payload', __( 'Données JSON manquantes.', 'rakkor' ), array( 'status' => 400 ) );
		}

		$clean_layout = Rakkor_Sanitizer::sanitize_layout( $params['layout'] );
		$enabled      = isset( $params['enabled'] ) ? ( $params['enabled'] ? '1' : '0' ) : '1';

		$encoded = wp_json_encode( $clean_layout );
		if ( false === $encoded ) {
			return new WP_Error( 'rakkor_encode_error', __( 'Erreur lors de l’encodage JSON.', 'rakkor' ), array( 'status' => 500 ) );
		}

		// Update post title / status if provided (or promote auto-draft to draft).
		$post_update = array( 'ID' => $post_id );
		$needs_post  = false;

		if ( isset( $params['title'] ) && is_string( $params['title'] ) ) {
			$new_title = sanitize_text_field( $params['title'] );
			if ( '' !== $new_title && $new_title !== $post->post_title ) {
				$post_update['post_title'] = $new_title;
				$needs_post                = true;
			}
		}

		if ( isset( $params['status'] ) && in_array( $params['status'], array( 'draft', 'publish' ), true ) ) {
			$target_status = $params['status'];
			$pub_cap       = ( 'page' === $post->post_type ) ? 'publish_pages' : 'publish_posts';
			if ( 'publish' === $target_status && ! current_user_can( $pub_cap ) ) {
				$target_status = 'pending';
			}
			if ( $target_status !== $post->post_status ) {
				$post_update['post_status'] = $target_status;
				$needs_post                 = true;
			}
		} elseif ( 'auto-draft' === $post->post_status ) {
			$post_update['post_status'] = 'draft';
			$needs_post                 = true;
		}

		if ( $needs_post ) {
			wp_update_post( $post_update );
			$post = get_post( $post_id );
		}

		// wp_slash prevents WordPress update_post_meta from stripping JSON backslashes.
		update_post_meta( $post_id, RAKKOR_META_LAYOUT, wp_slash( $encoded ) );
		update_post_meta( $post_id, RAKKOR_META_ENABLED, $enabled );

		return rest_ensure_response(
			array(
				'saved'      => true,
				'postId'     => $post_id,
				'postTitle'  => $post->post_title,
				'postStatus' => $post->post_status,
				'viewUrl'    => get_permalink( $post_id ),
				'enabled'    => '1' === $enabled,
				'layout'     => $clean_layout,
			)
		);
	}
}
