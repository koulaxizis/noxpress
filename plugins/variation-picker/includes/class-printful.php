<?php
/**
 * VPK_Printful — a clear size guide button for products that carry a
 * Printful size guide (the "Printful Integration for WooCommerce" plugin).
 *
 * Printful stores its guide in the product meta pf_advanced_size_chart
 * (JSON with availableSizes and modelMeasurements or productMeasurements)
 * and shows only a small text link before the single variation, which
 * opens its own modal (window.Printful_Product_Size_Guide.onSizeGuideClick).
 * This class adds, without changing any Printful file or data:
 *
 *  1. A button (ruler icon, outline in the accent colour) and a short note
 *     right after the variations table. It is printed hidden; front.js
 *     shows it, and hides Printful's own link, only once Printful's script
 *     is on the page, so without JavaScript or without Printful the visitor
 *     keeps Printful's link as before. The click calls Printful's modal.
 *  2. Greek texts for Printful's modal (gettext_printful, exact msgids
 *     only, front end only, visitor language Greek).
 *  3. A line under the short description linking to a page chosen in the
 *     settings (e.g. a page with every size chart), shown only while that
 *     page is published.
 *
 * A product with its own Variation Picker guide keeps that guide: the
 * button and the line are not added there. Everything follows the mode
 * (off / test / live) and VPK_DISABLE like the rest of the front end.
 */

defined( 'ABSPATH' ) || exit;

final class VPK_Printful {

	/** Printful's product meta key. */
	const META = 'pf_advanced_size_chart';

	/** Greek for Printful's modal texts (msgid => Greek). */
	const GREEK = array(
		'Measure yourself'     => 'Πώς να μετρήσετε',
		'Product measurements' => 'Διαστάσεις ρούχου',
		'Size'                 => 'Μέγεθος',
		'Inches'               => 'Ίντσες',
		'Centimeters'          => 'Εκατοστά',
	);

	/** @var array product id => bool (valid Printful guide), per request. */
	private static $valid = array();

	public static function init(): void {
		add_action( 'woocommerce_after_variations_table', array( __CLASS__, 'button' ), 20 );
		add_filter( 'woocommerce_short_description', array( __CLASS__, 'line' ), 20 );
		// Block themes show the short description with the Post Excerpt block.
		add_filter( 'render_block_core/post-excerpt', array( __CLASS__, 'line_block' ), 20, 3 );
		add_filter( 'gettext_printful', array( __CLASS__, 'greek' ), 10, 2 );
	}

	/**
	 * True when the product has a Printful size guide that Printful itself
	 * would show (same validity rule as Printful_Size_Guide).
	 *
	 * @param int $pid Product id.
	 */
	public static function has_guide( int $pid ): bool {
		if ( $pid <= 0 ) {
			return false;
		}
		if ( isset( self::$valid[ $pid ] ) ) {
			return self::$valid[ $pid ];
		}
		$raw  = get_post_meta( $pid, self::META, true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		$ok   = is_array( $data )
			&& ! empty( $data['availableSizes'] )
			&& ( ! empty( $data['modelMeasurements'] ) || ! empty( $data['productMeasurements'] ) );

		self::$valid[ $pid ] = $ok;
		return $ok;
	}

	/**
	 * The current product when it qualifies for the Printful additions.
	 */
	private static function product(): ?WC_Product {
		if ( ! VPK_Front::active() ) {
			return null;
		}
		global $product;
		$p = $product instanceof WC_Product ? $product : null;
		if ( null === $p && function_exists( 'is_product' ) && is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			$p = $p instanceof WC_Product ? $p : null;
		}
		if ( null === $p || ! self::has_guide( (int) $p->get_id() ) ) {
			return null;
		}
		// A product with its own Variation Picker guide keeps that one.
		if ( null !== VPK_Guide::for_product( $p ) ) {
			return null;
		}
		return $p;
	}

	/** woocommerce_after_variations_table: the button and the note. */
	public static function button(): void {
		try {
			$pf = VPK_Settings::get()['pf'];
			if ( ! $pf['button'] ) {
				return;
			}
			$p = self::product();
			if ( null === $p || ! $p->is_type( 'variable' ) ) {
				return;
			}
			VPK_Front::assets();
			$style = '' !== $pf['color'] ? ' style="--vpk-pfc:' . esc_attr( $pf['color'] ) . '"' : '';
			$note  = $pf['note'] ? VPK_Settings::text( 't_pf_note' ) : '';

			echo '<div class="vpk-root vpk-pf" data-vpk-pf hidden' . $style . '>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				. '<button type="button" class="vpk-pf-btn" aria-haspopup="dialog">'
				. self::icon()
				. '<span>' . esc_html( VPK_Settings::text( 't_guide' ) ) . '</span></button>'
				. ( '' !== $note ? '<p class="vpk-pf-note">' . esc_html( $note ) . '</p>' : '' )
				. '</div>';
		} catch ( \Throwable $e ) {
			VPK_Front::fail();
		}
	}

	/**
	 * woocommerce_short_description: the line to the size guide page.
	 *
	 * @param mixed $html Short description.
	 * @return mixed
	 */
	public static function line( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}
		// Only in the main product summary, not in other loops or widgets.
		if ( ! function_exists( 'is_product' ) || ! is_product() || ( ! in_the_loop() && ! doing_action( 'woocommerce_single_product_summary' ) ) ) {
			return $html;
		}
		return $html . self::line_html();
	}

	/**
	 * render_block_core/post-excerpt: the same line under the excerpt of
	 * the product itself in a block theme's single product template.
	 *
	 * @param mixed $html     Block output.
	 * @param mixed $block    Parsed block.
	 * @param mixed $instance WP_Block.
	 * @return mixed
	 */
	public static function line_block( $html, $block = null, $instance = null ) {
		if ( ! is_string( $html ) || '' === $html || ! function_exists( 'is_product' ) || ! is_product() ) {
			return $html;
		}
		$pid = $instance instanceof WP_Block && isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : 0;
		if ( $pid !== (int) get_queried_object_id() ) {
			return $html;
		}
		return $html . self::line_html();
	}

	/** The line itself, or '' (no page, page not published, no Printful guide). */
	private static function line_html(): string {
		try {
			$pf   = VPK_Settings::get()['pf'];
			$page = (int) $pf['page'];
			if ( $page <= 0 || 'publish' !== get_post_status( $page ) || 'page' !== get_post_type( $page ) ) {
				return '';
			}
			$p = self::product();
			if ( null === $p || (int) $p->get_id() !== (int) get_queried_object_id() ) {
				return '';
			}
			$url = get_permalink( $page );
			if ( ! $url ) {
				return '';
			}
			VPK_Front::assets();
			$style = '' !== $pf['color'] ? ' style="--vpk-pfc:' . esc_attr( $pf['color'] ) . '"' : '';
			return '<p class="vpk-root vpk-pf-line"' . $style . '>' . self::icon()
				. '<a href="' . esc_url( $url ) . '">' . esc_html( VPK_Settings::text( 't_pf_line' ) ) . '</a></p>';
		} catch ( \Throwable $e ) {
			VPK_Front::fail();
			return '';
		}
	}

	/**
	 * gettext_printful: Greek for Printful's modal texts.
	 *
	 * @param mixed $translation Translated text.
	 * @param mixed $text        Original msgid.
	 * @return mixed
	 */
	public static function greek( $translation, $text ) {
		if ( ! is_string( $text ) || ! isset( self::GREEK[ $text ] ) || $translation !== $text ) {
			// Unknown text, or Printful already has a translation: leave it.
			return $translation;
		}
		if ( ! did_action( 'init' ) || is_admin() || ! VPK_Settings::get()['pf']['greek'] || 'el' !== VPK_Settings::lang() || ! VPK_Front::active() ) {
			return $translation;
		}
		return self::GREEK[ $text ];
	}

	/** The ruler icon. */
	private static function icon(): string {
		return '<svg class="vpk-pf-icon" viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false"><path d="M2 6.5h16v7H2z" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M5 6.5v3M8 6.5v2M11 6.5v3M14 6.5v2" stroke="currentColor" stroke-width="1.5"/></svg>';
	}
}
