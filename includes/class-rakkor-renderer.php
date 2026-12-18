<?php
/**
 * Lightweight PHP frontend renderer for Rakkor layouts (zero frontend JS).
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_Renderer {

	/**
	 * Register frontend hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_styles' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
	}

	/**
	 * Check if Rakkor is enabled for a given post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_enabled( $post_id ) {
		return '1' === (string) get_post_meta( $post_id, RAKKOR_META_ENABLED, true );
	}

	/**
	 * Enqueue minimal CSS only on pages built with Rakkor (zero JS).
	 */
	public static function enqueue_frontend_styles() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( $post_id && self::is_enabled( $post_id ) ) {
			wp_enqueue_style(
				'rakkor-frontend',
				RAKKOR_PLUGIN_URL . 'assets/css/frontend.css',
				array(),
				RAKKOR_VERSION
			);
		}
	}

	/**
	 * Render Rakkor layout instead of raw post content when enabled.
	 *
	 * @param string $content Original post content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = get_the_ID();
		if ( ! $post_id || ! self::is_enabled( $post_id ) ) {
			return $content;
		}

		$raw = get_post_meta( $post_id, RAKKOR_META_LAYOUT, true );
		if ( empty( $raw ) ) {
			return $content;
		}

		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$layout  = Rakkor_Sanitizer::sanitize_layout( $decoded );

		if ( empty( $layout['sections'] ) ) {
			return $content;
		}

		return self::render_layout( $layout );
	}

	/**
	 * Convert a sanitized Rakkor layout array into semantic HTML.
	 *
	 * @param array $layout Sanitized layout.
	 * @return string
	 */
	public static function render_layout( array $layout ) {
		$html = '<div class="rakkor-root">';
		foreach ( $layout['sections'] as $section ) {
			$html .= self::render_section( $section );
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Render a section and its columns.
	 *
	 * @param array $sec Section array.
	 * @return string
	 */
	private static function render_section( array $sec ) {
		$s   = $sec['style'];
		$adv = $sec['advanced'];

		$classes = array( 'rk-section' );
		if ( ! empty( $s['gradientBorder'] ) ) {
			$classes[] = 'has-gradient-border';
		}
		if ( ! empty( $adv['hideOnMobile'] ) ) {
			$classes[] = 'rk-hide-mobile';
		}
		if ( ! empty( $adv['cssClass'] ) ) {
			$classes[] = $adv['cssClass'];
		}

		$inline = sprintf(
			'padding:%s;margin:%s;background-color:%s;border-radius:%s;',
			$s['padding'],
			$s['margin'],
			$s['backgroundColor'],
			$s['borderRadius']
		);

		$id_attr = ! empty( $adv['cssId'] ) ? ' id="' . esc_attr( $adv['cssId'] ) . '"' : '';

		$out  = '<section' . $id_attr . ' class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $inline ) . '">';
		$out .= '<div class="rk-columns rk-columns--' . absint( $sec['columnsCount'] ) . '">';

		foreach ( $sec['columns'] as $col ) {
			$out .= '<div class="rk-column">';
			foreach ( $col['widgets'] as $widget ) {
				$out .= self::render_widget( $widget );
			}
			$out .= '</div>';
		}

		$out .= '</div></section>';
		return $out;
	}

	/**
	 * Render an individual widget safely.
	 *
	 * @param array $w Widget array.
	 * @return string
	 */
	private static function render_widget( array $w ) {
		$type = $w['type'];
		$c    = $w['content'];
		$s    = $w['style'];
		$adv  = $w['advanced'];

		$classes = array( 'rk-widget', 'rk-widget--' . $type );
		if ( ! empty( $s['gradientBorder'] ) && 'button' !== $type ) {
			$classes[] = 'has-gradient-border';
		}
		if ( ! empty( $adv['cssClass'] ) ) {
			$classes[] = $adv['cssClass'];
		}

		$wrap_inline = ( 'button' === $type )
			? sprintf( 'margin:%s;text-align:%s;', $s['margin'], $c['align'] ?? 'left' )
			: sprintf(
				'padding:%s;margin:%s;background-color:%s;border-radius:%s;',
				$s['padding'],
				$s['margin'],
				$s['backgroundColor'],
				$s['borderRadius']
			);

		$id_attr = ! empty( $adv['cssId'] ) ? ' id="' . esc_attr( $adv['cssId'] ) . '"' : '';
		$inner   = '';

		switch ( $type ) {
			case 'heading':
				$tag   = in_array( $c['tag'], Rakkor_Sanitizer::ALLOWED_TAGS, true ) ? $c['tag'] : 'h2';
				$style = sprintf(
					'margin:0;text-align:%s;color:%s;font-size:%s;line-height:1.2;',
					$c['align'],
					$s['color'] ?? '#FFFFFF',
					$s['fontSize'] ?? '30px'
				);
				$inner = sprintf( '<%1$s style="%2$s">%3$s</%1$s>', $tag, esc_attr( $style ), esc_html( $c['text'] ) );
				break;

			case 'text':
				$style = sprintf(
					'text-align:%s;color:%s;font-size:%s;line-height:1.65;',
					$c['align'],
					$s['color'] ?? '#E2E8F0',
					$s['fontSize'] ?? '16px'
				);
				$inner = '<div class="rk-richtext" style="' . esc_attr( $style ) . '">' . wp_kses_post( $c['html'] ) . '</div>';
				break;

			case 'image':
				if ( ! empty( $c['url'] ) ) {
					$img_style = sprintf(
						'width:%s;max-width:100%%;height:auto;border-radius:%s;display:block;margin:0 auto;',
						$c['width'],
						$s['borderRadius']
					);
					$inner = sprintf(
						'<img src="%s" alt="%s" loading="lazy" style="%s" />',
						esc_url( $c['url'] ),
						esc_attr( $c['alt'] ),
						esc_attr( $img_style )
					);
				}
				break;

			case 'button':
				$btn_classes = 'rk-btn-widget' . ( ! empty( $s['gradientBorder'] ) ? ' has-gradient-border' : '' );
				$btn_style   = sprintf(
					'color:%s;background-color:%s;border-radius:%s;padding:%s;',
					$s['color'] ?? '#FFFFFF',
					$s['backgroundColor'] ?? '#F97316',
					$s['borderRadius'] ?? '9999px',
					$s['padding'] ?? '12px 26px'
				);
				$rel_attr = ( '_blank' === $c['target'] ) ? ' rel="noopener noreferrer"' : '';
				$inner    = sprintf(
					'<a href="%s" target="%s"%s class="%s" style="%s">%s</a>',
					esc_url( $c['url'] ),
					esc_attr( $c['target'] ),
					$rel_attr,
					esc_attr( $btn_classes ),
					esc_attr( $btn_style ),
					esc_html( $c['text'] )
				);
				break;

			case 'spacer':
				$sp_style = sprintf( 'height:%s;display:flex;align-items:center;', $c['height'] );
				$hr       = ! empty( $c['showDivider'] )
					? '<hr style="' . esc_attr( 'width:100%;border:none;border-top:2px solid ' . $c['dividerColor'] . ';margin:0;' ) . '" />'
					: '';
				$inner    = '<div style="' . esc_attr( $sp_style ) . '">' . $hr . '</div>';
				break;
		}

		return '<div' . $id_attr . ' class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $wrap_inline ) . '">' . $inner . '</div>';
	}
}
