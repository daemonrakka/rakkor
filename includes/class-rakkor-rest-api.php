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

		if ( ! current_user_can( 'edit_pages' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rakkor_forbidden', __( 'Permissions insuffisantes.', 'rakkor' ), array( 'status' => 403 ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rakkor_forbidden_post', __( 'Vous ne pouvez pas modifier ce contenu.', 'rakkor' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Return saved Rakkor layout for a post.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function get_layout( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
		$raw     = get_post_meta( $post_id, RAKKOR_META_LAYOUT, true );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		$layout  = Rakkor_Sanitizer::sanitize_layout( $decoded );
		$enabled = '1' === (string) get_post_meta( $post_id, RAKKOR_META_ENABLED, true );

		return rest_ensure_response(
			array(
				'postId'  => $post_id,
				'enabled' => $enabled,
				'layout'  => $layout,
			)
		);
	}

	/**
	 * Validate, sanitize and persist Rakkor layout JSON into post meta.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_layout( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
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

		// wp_slash prevents WordPress update_post_meta from stripping JSON backslashes.
		update_post_meta( $post_id, RAKKOR_META_LAYOUT, wp_slash( $encoded ) );
		update_post_meta( $post_id, RAKKOR_META_ENABLED, $enabled );

		return rest_ensure_response(
			array(
				'saved'   => true,
				'postId'  => $post_id,
				'enabled' => '1' === $enabled,
				'layout'  => $clean_layout,
			)
		);
	}
}
