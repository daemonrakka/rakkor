<?php
/**
 * Recursive JSON layout sanitizer for Rakkor.
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_Sanitizer {

	const ALLOWED_WIDGETS = array( 'heading', 'text', 'image', 'button', 'spacer', 'posts_grid' );
	const ALLOWED_TAGS    = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );
	const ALLOWED_ALIGNS  = array( 'left', 'center', 'right' );
	const ALLOWED_TARGETS = array( '_self', '_blank' );

	/**
	 * Return core + add-on registered widget types.
	 *
	 * @return array
	 */
	public static function get_allowed_widgets() {
		$widgets = self::ALLOWED_WIDGETS;
		if ( function_exists( 'apply_filters' ) ) {
			$widgets = apply_filters( 'rakkor_allowed_widgets', $widgets );
		}
		return is_array( $widgets ) ? $widgets : self::ALLOWED_WIDGETS;
	}

	/**
	 * Sanitize a full Rakkor layout array.
	 *
	 * @param mixed $raw Raw layout array.
	 * @return array
	 */
	public static function sanitize_layout( $raw ) {
		if ( ! is_array( $raw ) ) {
			return self::get_empty_layout();
		}

		$sections = array();
		if ( ! empty( $raw['sections'] ) && is_array( $raw['sections'] ) ) {
			foreach ( $raw['sections'] as $section ) {
				if ( is_array( $section ) ) {
					$sections[] = self::sanitize_section( $section );
				}
			}
		}

		return array(
			'version'  => RAKKOR_VERSION,
			'sections' => $sections,
		);
	}

	/**
	 * Return a clean empty layout structure.
	 *
	 * @return array
	 */
	public static function get_empty_layout() {
		return array(
			'version'  => RAKKOR_VERSION,
			'sections' => array(),
		);
	}

	/**
	 * Sanitize a single section.
	 *
	 * @param array $sec Section data.
	 * @return array
	 */
	private static function sanitize_section( array $sec ) {
		$cols_count = isset( $sec['columnsCount'] ) ? (int) $sec['columnsCount'] : 1;
		$cols_count = max( 1, min( 3, $cols_count ) );

		$columns = array();
		if ( ! empty( $sec['columns'] ) && is_array( $sec['columns'] ) ) {
			foreach ( array_slice( $sec['columns'], 0, $cols_count ) as $col ) {
				if ( is_array( $col ) ) {
					$columns[] = self::sanitize_column( $col );
				}
			}
		}

		while ( count( $columns ) < $cols_count ) {
			$columns[] = array(
				'id'      => 'col_' . wp_generate_password( 6, false ),
				'widgets' => array(),
			);
		}

		$adv = isset( $sec['advanced'] ) && is_array( $sec['advanced'] ) ? $sec['advanced'] : array();

		return array(
			'id'           => self::sanitize_id( $sec['id'] ?? '', 'sec' ),
			'columnsCount' => $cols_count,
			'style'        => self::sanitize_style( $sec['style'] ?? array(), true ),
			'advanced'     => array(
				'cssId'        => self::sanitize_css_id( $adv['cssId'] ?? '' ),
				'cssClass'     => self::sanitize_css_classes( $adv['cssClass'] ?? '' ),
				'hideOnMobile' => ! empty( $adv['hideOnMobile'] ),
			),
			'columns'      => $columns,
		);
	}

	/**
	 * Sanitize a single column.
	 *
	 * @param array $col Column data.
	 * @return array
	 */
	private static function sanitize_column( array $col ) {
		$widgets = array();
		if ( ! empty( $col['widgets'] ) && is_array( $col['widgets'] ) ) {
			foreach ( $col['widgets'] as $widget ) {
				if ( is_array( $widget ) ) {
					$sanitized = self::sanitize_widget( $widget );
					if ( null !== $sanitized ) {
						$widgets[] = $sanitized;
					}
				}
			}
		}

		return array(
			'id'      => self::sanitize_id( $col['id'] ?? '', 'col' ),
			'widgets' => $widgets,
		);
	}

	/**
	 * Sanitize a single widget.
	 *
	 * @param array $w Widget data.
	 * @return array|null
	 */
	private static function sanitize_widget( array $w ) {
		$type = isset( $w['type'] ) ? sanitize_key( $w['type'] ) : '';
		if ( ! in_array( $type, self::get_allowed_widgets(), true ) ) {
			return null;
		}

		$c   = isset( $w['content'] ) && is_array( $w['content'] ) ? $w['content'] : array();
		$adv = isset( $w['advanced'] ) && is_array( $w['advanced'] ) ? $w['advanced'] : array();

		$content = array();
		switch ( $type ) {
			case 'heading':
				$tag     = isset( $c['tag'] ) && in_array( $c['tag'], self::ALLOWED_TAGS, true ) ? $c['tag'] : 'h2';
				$align   = isset( $c['align'] ) && in_array( $c['align'], self::ALLOWED_ALIGNS, true ) ? $c['align'] : 'left';
				$content = array(
					'text'  => sanitize_text_field( $c['text'] ?? 'Titre' ),
					'tag'   => $tag,
					'align' => $align,
				);
				break;

			case 'text':
				$align   = isset( $c['align'] ) && in_array( $c['align'], self::ALLOWED_ALIGNS, true ) ? $c['align'] : 'left';
				$content = array(
					'html'  => wp_kses_post( $c['html'] ?? '' ),
					'align' => $align,
				);
				break;

			case 'image':
				$content = array(
					'url'          => esc_url_raw( $c['url'] ?? '' ),
					'attachmentId' => isset( $c['attachmentId'] ) ? absint( $c['attachmentId'] ) : 0,
					'alt'          => sanitize_text_field( $c['alt'] ?? '' ),
					'width'        => self::sanitize_css_length( $c['width'] ?? '100%', '100%' ),
				);
				break;

			case 'button':
				$target  = isset( $c['target'] ) && in_array( $c['target'], self::ALLOWED_TARGETS, true ) ? $c['target'] : '_self';
				$align   = isset( $c['align'] ) && in_array( $c['align'], self::ALLOWED_ALIGNS, true ) ? $c['align'] : 'left';
				$content = array(
					'text'   => sanitize_text_field( $c['text'] ?? 'Bouton' ),
					'url'    => esc_url_raw( $c['url'] ?? '#' ),
					'target' => $target,
					'align'  => $align,
				);
				break;

			case 'spacer':
				$content = array(
					'height'       => self::sanitize_css_length( $c['height'] ?? '24px', '24px' ),
					'showDivider'  => ! empty( $c['showDivider'] ),
					'dividerColor' => self::sanitize_css_color( $c['dividerColor'] ?? '#F97316', '#F97316' ),
				);
				break;

			case 'posts_grid':
				$content = array(
					'count'    => max( 1, min( 12, absint( $c['count'] ?? 3 ) ) ),
					'category' => sanitize_title( $c['category'] ?? '' ),
					'columns'  => max( 1, min( 3, absint( $c['columns'] ?? 3 ) ) ),
				);
				break;

			default:
				$content = function_exists( 'apply_filters' )
					? apply_filters( 'rakkor_sanitize_widget_content', array(), $type, $c )
					: array();
				if ( ! is_array( $content ) ) {
					$content = array();
				}
				break;
		}

		return array(
			'id'       => self::sanitize_id( $w['id'] ?? '', 'w' ),
			'type'     => $type,
			'content'  => $content,
			'style'    => self::sanitize_style( $w['style'] ?? array(), false ),
			'advanced' => array(
				'cssId'    => self::sanitize_css_id( $adv['cssId'] ?? '' ),
				'cssClass' => self::sanitize_css_classes( $adv['cssClass'] ?? '' ),
			),
		);
	}

	/**
	 * Sanitize style properties safely against CSS injection.
	 *
	 * @param mixed $style Raw style array.
	 * @param bool  $is_section Whether this is a section style.
	 * @return array
	 */
	private static function sanitize_style( $style, $is_section = false ) {
		if ( ! is_array( $style ) ) {
			$style = array();
		}

		$clean = array(
			'padding'         => self::sanitize_css_spacing( $style['padding'] ?? ( $is_section ? '28px' : '0px' ), $is_section ? '28px' : '0px' ),
			'margin'          => self::sanitize_css_spacing( $style['margin'] ?? ( $is_section ? '0px 0px 24px 0px' : '0px' ), '0px' ),
			'backgroundColor' => self::sanitize_css_color( $style['backgroundColor'] ?? ( $is_section ? 'rgba(16, 11, 34, 0.58)' : 'transparent' ), 'transparent' ),
			'borderRadius'    => self::sanitize_css_length( $style['borderRadius'] ?? ( $is_section ? '22px' : '0px' ), '0px' ),
			'gradientBorder'  => ! empty( $style['gradientBorder'] ),
		);

		if ( isset( $style['color'] ) ) {
			$clean['color'] = self::sanitize_css_color( $style['color'], '#FFFFFF' );
		}
		if ( isset( $style['fontSize'] ) ) {
			$clean['fontSize'] = self::sanitize_css_length( $style['fontSize'], '16px' );
		}

		return $clean;
	}

	/**
	 * Sanitize internal element ID.
	 */
	private static function sanitize_id( $val, $prefix ) {
		$clean = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $val );
		return '' !== $clean ? $clean : $prefix . '_' . wp_generate_password( 6, false );
	}

	/**
	 * Sanitize HTML id attribute.
	 */
	private static function sanitize_css_id( $val ) {
		return preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $val );
	}

	/**
	 * Sanitize space-separated CSS class list.
	 */
	private static function sanitize_css_classes( $val ) {
		$parts = preg_split( '/\s+/', trim( (string) $val ) );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$clean = array_filter( array_map( 'sanitize_html_class', $parts ) );
		return implode( ' ', $clean );
	}

	/**
	 * Validate a CSS color (hex, rgb/rgba, or transparent).
	 */
	public static function sanitize_css_color( $val, $fallback = 'transparent' ) {
		$val = trim( (string) $val );
		if ( 'transparent' === strtolower( $val ) ) {
			return 'transparent';
		}
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $val ) ) {
			return $val;
		}
		if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(\s*,\s*(0|1|0?\.\d+))?\s*\)$/', $val ) ) {
			return $val;
		}
		return $fallback;
	}

	/**
	 * Validate a single CSS length value (px, %, rem, em, vw, vh, auto).
	 */
	public static function sanitize_css_length( $val, $fallback = '0px' ) {
		$val = trim( (string) $val );
		if ( 'auto' === strtolower( $val ) ) {
			return 'auto';
		}
		if ( preg_match( '/^-?\d+(\.\d+)?(px|%|rem|em|vw|vh)?$/', $val ) ) {
			return $val;
		}
		return $fallback;
	}

	/**
	 * Validate a 1-to-4 value CSS spacing shorthand (padding / margin).
	 */
	public static function sanitize_css_spacing( $val, $fallback = '0px' ) {
		$val = trim( (string) $val );
		if ( '' === $val ) {
			return $fallback;
		}
		$parts = preg_split( '/\s+/', $val );
		if ( ! is_array( $parts ) || count( $parts ) > 4 ) {
			return $fallback;
		}
		foreach ( $parts as $p ) {
			if ( ! preg_match( '/^(-?\d+(\.\d+)?(px|%|rem|em)?|auto)$/', $p ) ) {
				return $fallback;
			}
		}
		return implode( ' ', $parts );
	}
}
