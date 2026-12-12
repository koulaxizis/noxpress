<?php
/**
 * FPG_Lcp — the main image of a product page shows at once (1.1.0,
 * setting lcp_product).
 *
 * WooCommerce prints the product gallery with an inline opacity:0 that
 * only its gallery script (wc-single-product, flexslider) lifts. On a
 * slow phone the largest picture of the page therefore waits for every
 * script before it, and the Largest Contentful Paint with it (14–15 s on
 * glarolykoi.net, December 2026). This class:
 *
 *  - preloads the main image with the srcset and sizes WooCommerce uses,
 *    at high priority, so it downloads while the CSS and scripts do;
 *  - shows the gallery at once (opacity 1);
 *  - with the slider on, keeps the other gallery images hidden until the
 *    slider has wrapped them, so they never stack under the main image
 *    for a moment (layout shift);
 *  - 1.1.1: with the slider on, gives its viewport the main image's shape
 *    until the slider sets its height. While it starts, flexslider widens
 *    the strip (600%) one frame before it sizes the slides, so the first
 *    image is drawn several screens tall and the page below jumps (CLS
 *    0.62 → 0.09 on a book page, December 2026).
 *
 * Front end only, product pages only, never for feeds, REST or AJAX; any
 * error leaves the page as WooCommerce prints it.
 */

defined( 'ABSPATH' ) || exit;

final class FPG_Lcp {

	public static function init(): void {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
	}

	public static function head(): void {
		try {
			if ( ! self::on() ) {
				return;
			}
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_image_id' ) ) {
				return;
			}
			$id = (int) $product->get_image_id();
			echo self::tags( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_url / esc_attr.
		} catch ( \Throwable $e ) {
			return;
		}
	}

	private static function on(): bool {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() ) {
			return false;
		}
		if ( ! FPG_Settings::get()['lcp_product'] ) {
			return false;
		}
		return function_exists( 'is_product' ) && is_product();
	}

	/** The preload link and the small style ('' without an image). */
	public static function tags( int $id ): string {
		if ( $id <= 0 ) {
			return '';
		}
		$size = apply_filters( 'woocommerce_gallery_image_size', 'woocommerce_single' );
		$src  = wp_get_attachment_image_src( $id, $size );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return '';
		}
		$srcset = wp_get_attachment_image_srcset( $id, $size );
		$sizes  = wp_get_attachment_image_sizes( $id, $size );
		$out    = '<link rel="preload" as="image" href="' . esc_url( (string) $src[0] ) . '"';
		if ( is_string( $srcset ) && '' !== $srcset ) {
			$out .= ' imagesrcset="' . esc_attr( $srcset ) . '"';
			if ( is_string( $sizes ) && '' !== $sizes ) {
				$out .= ' imagesizes="' . esc_attr( $sizes ) . '"';
			}
		}
		$out .= ' fetchpriority="high" id="fpg-lcp">' . "\n";

		$css = '.woocommerce-product-gallery{opacity:1!important}';
		if ( current_theme_supports( 'wc-product-gallery-slider' ) ) {
			$css .= '.woocommerce-product-gallery:not(:has(.flex-viewport)) .woocommerce-product-gallery__image:nth-child(n+2){display:none}';
			$w    = isset( $src[1] ) ? (int) $src[1] : 0;
			$h    = isset( $src[2] ) ? (int) $src[2] : 0;
			if ( $w > 0 && $h > 0 ) {
				$css .= '.woocommerce-product-gallery .flex-viewport:not([style*="height"]){aspect-ratio:' . $w . '/' . $h . '}';
			}
		}
		return $out . '<style id="fpg-lcp-css">' . $css . '</style>' . "\n";
	}
}
