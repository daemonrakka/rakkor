<?php
/**
 * Imports existing WordPress / Gutenberg post content into a Rakkor JSON layout.
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_Importer {

	/**
	 * Build an initial Rakkor layout from an existing WP_Post's content.
	 *
	 * @param WP_Post $post WordPress post object.
	 * @return array Sanitized Rakkor layout.
	 */
	public static function from_post( WP_Post $post ) {
		$raw_content = trim( (string) $post->post_content );
		if ( '' === $raw_content ) {
			return Rakkor_Sanitizer::get_empty_layout();
		}

		$widgets = array();

		if ( function_exists( 'has_blocks' ) && has_blocks( $raw_content ) && function_exists( 'parse_blocks' ) ) {
			$blocks = parse_blocks( $raw_content );
			foreach ( $blocks as $block ) {
				self::collect_block_widgets( $block, $widgets );
			}
		}

		// Fallback for Classic Editor / raw HTML content.
		if ( empty( $widgets ) ) {
			$html = function_exists( 'wpautop' ) ? wpautop( $raw_content ) : $raw_content;
			$widgets[] = self::make_text_widget( $html );
		}

		$layout = array(
			'version'  => RAKKOR_VERSION,
			'sections' => array(
				array(
					'id'           => 'sec_imported_1',
					'columnsCount' => 1,
					'style'        => array(
						'padding'         => '32px',
						'margin'          => '0px 0px 24px 0px',
						'backgroundColor' => 'rgba(16, 11, 34, 0.58)',
						'borderRadius'    => '22px',
						'gradientBorder'  => true,
					),
					'advanced'     => array(
						'cssId'        => '',
						'cssClass'     => '',
						'hideOnMobile' => false,
					),
					'columns'      => array(
						array(
							'id'      => 'col_imported_1',
							'widgets' => $widgets,
						),
					),
				),
			),
		);

		return Rakkor_Sanitizer::sanitize_layout( $layout );
	}

	/**
	 * Recursively convert Gutenberg blocks into Rakkor MVP widgets.
	 *
	 * @param array $block   Parsed Gutenberg block.
	 * @param array $widgets Output widget list (by reference).
	 */
	private static function collect_block_widgets( array $block, array &$widgets ) {
		$name       = $block['blockName'] ?? '';
		$inner_html = trim( (string) ( $block['innerHTML'] ?? '' ) );
		$attrs      = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		// Recurse into container blocks (columns, group, buttons, etc.).
		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $child ) {
				if ( is_array( $child ) ) {
					self::collect_block_widgets( $child, $widgets );
				}
			}
			return;
		}

		if ( '' === $name && '' === $inner_html ) {
			return;
		}

		$heading_sizes = array(
			'h1' => '42px',
			'h2' => '32px',
			'h3' => '24px',
			'h4' => '20px',
			'h5' => '18px',
			'h6' => '16px',
		);

		switch ( $name ) {
			case 'core/heading':
				$level = isset( $attrs['level'] ) ? max( 1, min( 6, (int) $attrs['level'] ) ) : 2;
				$tag   = 'h' . $level;
				$align = $attrs['textAlign'] ?? 'left';
				$text  = trim( wp_strip_all_tags( $inner_html ) );
				if ( '' !== $text ) {
					$widgets[] = array(
						'type'     => 'heading',
						'content'  => array(
							'text'  => $text,
							'tag'   => $tag,
							'align' => $align,
						),
						'style'    => array(
							'color'           => '#FFFFFF',
							'fontSize'        => $heading_sizes[ $tag ] ?? '32px',
							'padding'         => '0px',
							'margin'          => '0px 0px 10px 0px',
							'backgroundColor' => 'transparent',
							'borderRadius'    => '0px',
							'gradientBorder'  => false,
						),
						'advanced' => array( 'cssId' => '', 'cssClass' => '' ),
					);
				}
				break;

			case 'core/image':
				$url = '';
				$alt = '';
				if ( preg_match( '/src=["\']([^"\']+)["\']/', $inner_html, $m ) ) {
					$url = $m[1];
				}
				if ( preg_match( '/alt=["\']([^"\']*)["\']/', $inner_html, $m ) ) {
					$alt = $m[1];
				}
				if ( '' !== $url ) {
					$widgets[] = array(
						'type'     => 'image',
						'content'  => array(
							'url'          => $url,
							'attachmentId' => isset( $attrs['id'] ) ? absint( $attrs['id'] ) : 0,
							'alt'          => $alt,
							'width'        => '100%',
						),
						'style'    => array(
							'borderRadius'    => '14px',
							'padding'         => '0px',
							'margin'          => '0px 0px 14px 0px',
							'backgroundColor' => 'transparent',
							'gradientBorder'  => false,
						),
						'advanced' => array( 'cssId' => '', 'cssClass' => '' ),
					);
				}
				break;

			case 'core/button':
				$url  = '#';
				$text = trim( wp_strip_all_tags( $inner_html ) );
				if ( preg_match( '/href=["\']([^"\']+)["\']/', $inner_html, $m ) ) {
					$url = $m[1];
				}
				if ( '' !== $text ) {
					$widgets[] = array(
						'type'     => 'button',
						'content'  => array(
							'text'   => $text,
							'url'    => $url,
							'target' => '_self',
							'align'  => 'left',
						),
						'style'    => array(
							'color'           => '#FFFFFF',
							'backgroundColor' => '#F97316',
							'borderRadius'    => '9999px',
							'gradientBorder'  => true,
							'padding'         => '12px 24px',
							'margin'          => '8px 0px',
						),
						'advanced' => array( 'cssId' => '', 'cssClass' => '' ),
					);
				}
				break;

			case 'core/separator':
			case 'core/spacer':
				$height = isset( $attrs['height'] ) ? (string) $attrs['height'] : '24px';
				$widgets[] = array(
					'type'     => 'spacer',
					'content'  => array(
						'height'       => $height,
						'showDivider'  => ( 'core/separator' === $name ),
						'dividerColor' => '#F97316',
					),
					'style'    => array(
						'padding'         => '0px',
						'margin'          => '6px 0px',
						'backgroundColor' => 'transparent',
						'borderRadius'    => '0px',
						'gradientBorder'  => false,
					),
					'advanced' => array( 'cssId' => '', 'cssClass' => '' ),
				);
				break;

			default:
				$rendered = function_exists( 'render_block' ) ? trim( (string) render_block( $block ) ) : $inner_html;
				if ( '' !== trim( wp_strip_all_tags( $rendered ) ) ) {
					$widgets[] = self::make_text_widget( $rendered, $attrs['align'] ?? 'left' );
				}
				break;
		}
	}

	/**
	 * Helper to build a Rakkor text widget.
	 *
	 * @param string $html  HTML content.
	 * @param string $align Text alignment.
	 * @return array
	 */
	private static function make_text_widget( $html, $align = 'left' ) {
		return array(
			'type'     => 'text',
			'content'  => array(
				'html'  => $html,
				'align' => $align,
			),
			'style'    => array(
				'color'           => '#E2E8F0',
				'fontSize'        => '16px',
				'padding'         => '0px',
				'margin'          => '0px 0px 12px 0px',
				'backgroundColor' => 'transparent',
				'borderRadius'    => '0px',
				'gradientBorder'  => false,
			),
			'advanced' => array( 'cssId' => '', 'cssClass' => '' ),
		);
	}
}
