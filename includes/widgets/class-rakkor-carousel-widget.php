<?php
/**
 * Rakkor Carousel / Automatic Banner Widget.
 *
 * Modular architecture:
 * - Registers widget defaults, strict sanitization (min 3 slides, no upper limit),
 *   semantic HTML rendering, and conditional asset loading (core + ONLY the
 *   effect CSS/JS actually used on the page).
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_Carousel_Widget {

	const WIDGET_TYPE = 'carousel';

	/**
	 * Allowed transition effects mapped to their modular effect family.
	 */
	const EFFECTS_MAP = array(
		'classic-left'   => 'classic',
		'classic-right'  => 'classic',
		'classic-up'     => 'classic',
		'classic-down'   => 'classic',
		'diagonal-tl-br' => 'diagonal',
		'diagonal-br-tl' => 'diagonal',
		'crashzoom-in'   => 'crashzoom',
		'crashzoom-out'  => 'crashzoom',
	);

	/**
	 * Default slide template.
	 *
	 * @return array
	 */
	public static function get_default_slide() {
		return array(
			'url'          => '',
			'attachmentId' => 0,
			'alt'          => '',
			'link'         => '',
			'target'       => '_self',
		);
	}

	/**
	 * Sanitize carousel widget content (enforces minimum 3 slides, no upper limit).
	 *
	 * @param array $raw Raw content array.
	 * @return array
	 */
	public static function sanitize_content( array $raw ) {
		$slides = array();
		if ( ! empty( $raw['slides'] ) && is_array( $raw['slides'] ) ) {
			foreach ( $raw['slides'] as $slide ) {
				if ( ! is_array( $slide ) ) {
					continue;
				}
				$target   = isset( $slide['target'] ) && in_array( $slide['target'], array( '_self', '_blank' ), true ) ? $slide['target'] : '_self';
				$slides[] = array(
					'url'          => esc_url_raw( $slide['url'] ?? '' ),
					'attachmentId' => isset( $slide['attachmentId'] ) ? absint( $slide['attachmentId'] ) : 0,
					'alt'          => sanitize_text_field( $slide['alt'] ?? '' ),
					'link'         => esc_url_raw( $slide['link'] ?? '' ),
					'target'       => $target,
				);
			}
		}

		// Guarantee a minimum of 3 slides, without any upper limit.
		while ( count( $slides ) < 3 ) {
			$slides[] = self::get_default_slide();
		}

		$effect = isset( $raw['effect'] ) && isset( self::EFFECTS_MAP[ $raw['effect'] ] )
			? $raw['effect']
			: 'classic-left';

		$delay = isset( $raw['delay'] ) ? (int) $raw['delay'] : 5;
		$delay = max( 1, min( 60, $delay ) );

		$speed = isset( $raw['speed'] ) ? (int) $raw['speed'] : 650;
		$speed = max( 150, min( 3000, $speed ) );

		$fade_enabled  = ! empty( $raw['fadeEnabled'] );
		$fade_duration = isset( $raw['fadeDuration'] ) ? (int) $raw['fadeDuration'] : 500;
		$fade_duration = max( 100, min( 3000, $fade_duration ) );

		return array(
			'slides'        => $slides,
			'heightDesktop' => self::sanitize_height( $raw['heightDesktop'] ?? '460px', '460px' ),
			'heightTablet'  => self::sanitize_height( $raw['heightTablet'] ?? '360px', '360px' ),
			'heightMobile'  => self::sanitize_height( $raw['heightMobile'] ?? '260px', '260px' ),
			'delay'         => $delay,
			'speed'         => $speed,
			'effect'        => $effect,
			'fadeEnabled'   => $fade_enabled,
			'fadeDuration'  => $fade_duration,
		);
	}

	/**
	 * Validate height unit strictly (px, vh, or %).
	 *
	 * @param mixed  $val      Raw height.
	 * @param string $fallback Fallback height.
	 * @return string
	 */
	private static function sanitize_height( $val, $fallback ) {
		$val = trim( (string) $val );
		if ( preg_match( '/^\d+(\.\d+)?(px|vh|%)$/', $val ) ) {
			return $val;
		}
		return $fallback;
	}

	/**
	 * Enqueue core + ONLY the effect CSS/JS required by the given carousel widget.
	 * Can be called during rendering (WP prints late-enqueued assets cleanly in footer)
	 * or proactively from wp_enqueue_scripts.
	 *
	 * @param string $effect       Full effect key (e.g. 'crashzoom-in').
	 * @param bool   $fade_enabled Whether crossfade is enabled.
	 */
	public static function enqueue_assets_for_effect( $effect, $fade_enabled = false ) {
		wp_enqueue_style(
			'rakkor-carousel-core',
			RAKKOR_PLUGIN_URL . 'assets/css/carousel-core.css',
			array( 'rakkor-frontend' ),
			RAKKOR_VERSION
		);

		wp_enqueue_script(
			'rakkor-carousel-core',
			RAKKOR_PLUGIN_URL . 'assets/js/carousel-core.js',
			array(),
			RAKKOR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$family = self::EFFECTS_MAP[ $effect ] ?? 'classic';
		self::enqueue_effect_module( $family );

		if ( $fade_enabled ) {
			self::enqueue_effect_module( 'fade' );
		}
	}

	/**
	 * Enqueue a single modular effect CSS + JS pair.
	 *
	 * @param string $family Effect family slug (classic, diagonal, crashzoom, fade).
	 */
	private static function enqueue_effect_module( $family ) {
		$allowed = array( 'classic', 'diagonal', 'crashzoom', 'fade' );
		if ( ! in_array( $family, $allowed, true ) ) {
			return;
		}

		wp_enqueue_style(
			'rakkor-carousel-effect-' . $family,
			RAKKOR_PLUGIN_URL . 'assets/css/effects/' . $family . '.css',
			array( 'rakkor-carousel-core' ),
			RAKKOR_VERSION
		);

		wp_enqueue_script(
			'rakkor-carousel-effect-' . $family,
			RAKKOR_PLUGIN_URL . 'assets/js/effects/' . $family . '.js',
			array( 'rakkor-carousel-core' ),
			RAKKOR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Scan a sanitized layout and enqueue only the carousel assets actually used.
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
						$c = $w['content'] ?? array();
						self::enqueue_assets_for_effect(
							$c['effect'] ?? 'classic-left',
							! empty( $c['fadeEnabled'] )
						);
					}
				}
			}
		}
	}

	/**
	 * Render semantic HTML for the carousel widget.
	 *
	 * @param array $widget Sanitized widget array.
	 * @return string
	 */
	public static function render( array $widget ) {
		$c      = self::sanitize_content( $widget['content'] ?? array() );
		$slides = $c['slides'];

		// Ensure assets are enqueued even if rendered via Rakkor_Renderer::render_post().
		if ( function_exists( 'wp_enqueue_style' ) ) {
			self::enqueue_assets_for_effect( $c['effect'], $c['fadeEnabled'] );
		}

		$css_vars = sprintf(
			'--rakkor-height-desktop:%s;--rakkor-height-tablet:%s;--rakkor-height-mobile:%s;--rakkor-height:%s;--rakkor-speed:%dms;--rakkor-fade-duration:%dms;',
			$c['heightDesktop'],
			$c['heightTablet'],
			$c['heightMobile'],
			$c['heightDesktop'],
			(int) $c['speed'],
			(int) $c['fadeDuration']
		);

		$classes = 'rk-carousel' . ( $c['fadeEnabled'] ? ' is-fade-enabled' : '' );

		$out  = '<div class="' . esc_attr( $classes ) . '"';
		$out .= ' data-rakkor-carousel="1"';
		$out .= ' data-effect="' . esc_attr( $c['effect'] ) . '"';
		$out .= ' data-delay="' . absint( $c['delay'] ) . '"';
		$out .= ' data-speed="' . absint( $c['speed'] ) . '"';
		$out .= ' data-fade="' . ( $c['fadeEnabled'] ? '1' : '0' ) . '"';
		$out .= ' data-fade-duration="' . absint( $c['fadeDuration'] ) . '"';
		$out .= ' style="' . esc_attr( $css_vars ) . '"';
		$out .= ' role="region" aria-roledescription="carousel" aria-label="' . esc_attr__( 'Carrousel de bannières', 'rakkor' ) . '">';

		// Slides viewport.
		$out .= '<div class="rk-carousel__track">';
		foreach ( $slides as $index => $slide ) {
			$is_active = ( 0 === $index );
			$s_class   = 'rk-carousel__slide' . ( $is_active ? ' is-active' : '' );
			$out      .= '<div class="' . esc_attr( $s_class ) . '" data-slide-index="' . absint( $index ) . '" aria-hidden="' . ( $is_active ? 'false' : 'true' ) . '">';

			$has_link = ! empty( $slide['link'] );
			if ( $has_link ) {
				$rel  = ( '_blank' === $slide['target'] ) ? ' rel="noopener noreferrer"' : '';
				$out .= '<a class="rk-carousel__link" href="' . esc_url( $slide['link'] ) . '" target="' . esc_attr( $slide['target'] ) . '"' . $rel . '>';
			}

			if ( ! empty( $slide['url'] ) ) {
				$out .= sprintf(
					'<img class="rk-carousel__img" src="%s" alt="%s" loading="%s" draggable="false" />',
					esc_url( $slide['url'] ),
					esc_attr( $slide['alt'] ),
					$is_active ? 'eager' : 'lazy'
				);
			} else {
				$out .= '<div class="rk-carousel__placeholder" aria-hidden="true"><span>' . sprintf( esc_html__( 'Diapositive %d', 'rakkor' ), absint( $index + 1 ) ) . '</span></div>';
			}

			if ( $has_link ) {
				$out .= '</a>';
			}

			$out .= '</div>';
		}
		$out .= '</div>';

		// Prev / Next round translucent buttons with minimalist triangle icons.
		$out .= '<button type="button" class="rk-carousel__nav rk-carousel__nav--prev" data-rk-prev aria-label="' . esc_attr__( 'Diapositive précédente', 'rakkor' ) . '">';
		$out .= '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><polygon points="11,2 4,8 11,14" fill="currentColor"/></svg>';
		$out .= '</button>';

		$out .= '<button type="button" class="rk-carousel__nav rk-carousel__nav--next" data-rk-next aria-label="' . esc_attr__( 'Diapositive suivante', 'rakkor' ) . '">';
		$out .= '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><polygon points="5,2 12,8 5,14" fill="currentColor"/></svg>';
		$out .= '</button>';

		// Bottom dot pagination.
		$out .= '<div class="rk-carousel__dots" role="tablist" aria-label="' . esc_attr__( 'Pagination du carrousel', 'rakkor' ) . '">';
		foreach ( $slides as $index => $slide ) {
			$is_active = ( 0 === $index );
			$out      .= sprintf(
				'<button type="button" class="rk-carousel__dot%s" data-rk-dot="%d" role="tab" aria-selected="%s" aria-label="%s"></button>',
				$is_active ? ' is-active' : '',
				absint( $index ),
				$is_active ? 'true' : 'false',
				esc_attr( sprintf( __( 'Aller à la diapositive %d', 'rakkor' ), $index + 1 ) )
			);
		}
		$out .= '</div>';

		$out .= '</div>';
		return $out;
	}
}
