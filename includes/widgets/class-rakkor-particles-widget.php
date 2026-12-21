<?php
/**
 * Rakkor Christmas & Snow Particles Widget.
 *
 * Uses the deduplicated shared handle "shared-particles-engine" so it never
 * double-loads if Lynxhub Theme (or another module) already registered/enqueued it.
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_Particles_Widget {

	const WIDGET_TYPE   = 'particles';
	const SCRIPT_HANDLE = 'shared-particles-engine';
	const ALLOWED_TYPES = array( 'snowflake', 'santa_hat', 'gift', 'emoji' );

	/**
	 * Sanitize particles widget configuration.
	 *
	 * @param array $raw Raw content array.
	 * @return array
	 */
	public static function sanitize_content( array $raw ) {
		$type = isset( $raw['type'] ) && in_array( $raw['type'], self::ALLOWED_TYPES, true )
			? $raw['type']
			: 'snowflake';

		$density  = isset( $raw['density'] ) ? max( 10, min( 150, absint( $raw['density'] ) ) ) : 50;
		$speed    = isset( $raw['speed'] ) && is_numeric( $raw['speed'] ) ? max( 0.3, min( 5.0, (float) $raw['speed'] ) ) : 1.5;
		$size_min = isset( $raw['sizeMin'] ) ? max( 8, min( 48, absint( $raw['sizeMin'] ) ) ) : 12;
		$size_max = isset( $raw['sizeMax'] ) ? max( $size_min, min( 64, absint( $raw['sizeMax'] ) ) ) : 26;
		$wind     = isset( $raw['wind'] ) && is_numeric( $raw['wind'] ) ? max( 0.0, min( 3.0, (float) $raw['wind'] ) ) : 0.8;
		$opacity  = isset( $raw['opacity'] ) && is_numeric( $raw['opacity'] ) ? max( 0.1, min( 1.0, (float) $raw['opacity'] ) ) : 0.85;

		return array(
			'enabled'    => isset( $raw['enabled'] ) ? (bool) $raw['enabled'] : true,
			'type'       => $type,
			'emojis'     => sanitize_text_field( $raw['emojis'] ?? '❄️, 🎄, ⭐, ⛄, 🔔, 🍬' ),
			'density'    => $density,
			'speed'      => round( $speed, 2 ),
			'sizeMin'    => $size_min,
			'sizeMax'    => $size_max,
			'wind'       => round( $wind, 2 ),
			'opacity'    => round( $opacity, 2 ),
			'fullscreen' => ! empty( $raw['fullscreen'] ),
		);
	}

	/**
	 * Register and enqueue the shared particles engine with strict WordPress deduplication.
	 */
	public static function enqueue_engine() {
		if ( ! function_exists( 'wp_script_is' ) ) {
			return;
		}

		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				RAKKOR_PLUGIN_URL . 'assets/js/particles-engine.js',
				array(),
				RAKKOR_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}

		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) ) {
			wp_enqueue_script( self::SCRIPT_HANDLE );
		}
	}

	/**
	 * Scan a sanitized layout and enqueue the shared engine ONLY if an enabled particles widget exists.
	 *
	 * @param array $layout Sanitized Rakkor layout.
	 */
	public static function enqueue_for_layout( array $layout ) {
		if ( empty( $layout['sections'] ) || ! is_array( $layout['sections'] ) ) {
			return;
		}
		foreach ( $layout['sections'] as $section ) {
			if ( empty( $section['columns'] ) || ! is_array( $section['columns'] ) ) {
				continue;
			}
			foreach ( $section['columns'] as $col ) {
				if ( empty( $col['widgets'] ) || ! is_array( $col['widgets'] ) ) {
					continue;
				}
				foreach ( $col['widgets'] as $w ) {
					if ( isset( $w['type'] ) && self::WIDGET_TYPE === $w['type'] ) {
						$c = self::sanitize_content( $w['content'] ?? array() );
						if ( $c['enabled'] ) {
							self::enqueue_engine();
							return;
						}
					}
				}
			}
		}
	}

	/**
	 * Render the lightweight particles mount host (engine auto-initializes it on DOMContentLoaded).
	 *
	 * @param array $widget Sanitized widget array.
	 * @return string
	 */
	public static function render( array $widget ) {
		$c = self::sanitize_content( $widget['content'] ?? array() );
		if ( ! $c['enabled'] ) {
			return '';
		}

		self::enqueue_engine();

		$config = array(
			'enabled' => true,
			'mode'    => $c['fullscreen'] ? 'fixed' : 'container',
			'type'    => $c['type'],
			'emojis'  => $c['emojis'],
			'density' => $c['density'],
			'speed'   => $c['speed'],
			'sizeMin' => $c['sizeMin'],
			'sizeMax' => $c['sizeMax'],
			'wind'    => $c['wind'],
			'opacity' => $c['opacity'],
			'zIndex'  => 9999,
		);

		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $config ) : json_encode( $config );

		return sprintf(
			'<div class="rk-particles-host" data-rakkor-particles="%s" aria-hidden="true"></div>',
			esc_attr( (string) $json )
		);
	}
}
