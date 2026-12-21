<?php
/**
 * PBN_Fixed — bundles and the fixed book price (1.3.0, Bible §14
 * «Ενιαία τιμή βιβλίου»).
 *
 * Product Bundles never depends on the plugin that knows the rule: it asks
 * the filters noxpress_book_price_floor( null, $product ) and
 * noxpress_book_price_info( null, $product ) (Product Formats 1.6.0+).
 * Without an answer nothing here does anything.
 *
 *  - Warning on the bundle's edit screen when a book in it gets a share of
 *    the bundle price below its floor (the cheapest choices, as the price
 *    the shop shows). The cart safety net of Product Formats then sells
 *    that book at the floor, so the bundle costs more in the cart than on
 *    its page: lower the discount.
 *  - noxpress_book_price_offers: the same bundles, for the list «Προσφορές
 *    που αγγίζουν βιβλία σε ενιαία τιμή».
 *  - noxpress_attention_items (orOS Πίνακας): a bundle with a discount
 *    whose books have all left the window, at least one in the last 30
 *    days: «Πακέτο χωρίς όριο ενιαίας τιμής: …» (fyi).
 * Read only: nothing is written, on any request.
 */

defined( 'ABSPATH' ) || exit;

final class PBN_Fixed {

	const ENDED_DAYS = 30;
	const MAX_SCAN   = 500;

	public static function init(): void {
		add_filter( 'noxpress_book_price_offers', array( __CLASS__, 'offers' ), 20 );
		add_filter( 'noxpress_attention_items', array( __CLASS__, 'attention' ), 20, 2 );
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/** True when a plugin answers the fixed book price filters. */
	public static function available(): bool {
		return has_filter( 'noxpress_book_price_floor' ) !== false;
	}

	/**
	 * Books of a bundle whose share is below their floor.
	 *
	 * @param WC_Product $bundle Bundle.
	 * @return array [ { id, name, unit, floor } ]
	 */
	public static function problems( WC_Product $bundle ): array {
		if ( ! self::available() ) {
			return array();
		}
		$out = array();
		try {
			$q = PBN_Bundle::quote( $bundle );
			if ( empty( $q['ok'] ) ) {
				return array();
			}
			foreach ( $q['rows'] as $r ) {
				if ( ! $r['product'] instanceof WC_Product ) {
					continue;
				}
				$floor = apply_filters( 'noxpress_book_price_floor', null, $r['product'] );
				if ( is_numeric( $floor ) && (float) $r['unit'] < (float) $floor - 0.004 ) {
					$out[] = array(
						'id'    => (int) $r['product']->get_id(),
						'name'  => $r['product']->get_name(),
						'unit'  => (float) $r['unit'],
						'floor' => (float) $floor,
					);
				}
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		return $out;
	}

	/** One line about the problems of a bundle. */
	public static function text( array $problems ): string {
		$parts = array();
		foreach ( array_slice( $problems, 0, 5 ) as $p ) {
			$parts[] = sprintf(
				/* translators: 1: book, 2: its share of the bundle price, 3: floor */
				__( '%1$s: %2$s αντί για τουλάχιστον %3$s', 'product-bundles' ),
				$p['name'],
				wp_strip_all_tags( wc_price( $p['unit'] ) ),
				wp_strip_all_tags( wc_price( $p['floor'] ) )
			);
		}
		return implode( '; ', $parts ) . ( count( $problems ) > 5 ? ' …' : '' );
	}

	public static function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$b  = $id ? wc_get_product( $id ) : null;
		if ( ! $b instanceof PBN_Product ) {
			return;
		}
		$probs = self::problems( $b );
		if ( ! $probs ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Ενιαία τιμή βιβλίου:', 'product-bundles' ) . '</strong> '
			. esc_html__( 'η έκπτωση του πακέτου ρίχνει βιβλία κάτω από το όριο. Στο καλάθι πωλούνται στο όριο, άρα το πακέτο κοστίζει εκεί περισσότερο από όσο δείχνει η σελίδα του. Μείωσε την έκπτωση.', 'product-bundles' )
			. ' ' . esc_html( self::text( $probs ) ) . '</p></div>';
	}

	/**
	 * noxpress_book_price_offers.
	 *
	 * @param mixed $rows Rows so far.
	 * @return mixed
	 */
	public static function offers( $rows ) {
		if ( ! is_array( $rows ) || ! self::available() ) {
			return $rows;
		}
		foreach ( PBN_Bundle::bundle_ids( 0, self::MAX_SCAN ) as $id ) {
			$b = wc_get_product( $id );
			if ( ! $b instanceof PBN_Product || 'publish' !== $b->get_status() ) {
				continue;
			}
			$probs = self::problems( $b );
			if ( $probs ) {
				$rows[] = array(
					'source' => 'Product Bundles',
					'title'  => $b->get_name(),
					'why'    => self::text( $probs ),
					'link'   => (string) get_edit_post_link( $id, 'raw' ),
				);
			}
		}
		return $rows;
	}

	/**
	 * noxpress_attention_items: bundles whose books are all free again.
	 *
	 * @param mixed  $items Items so far.
	 * @param string $lang  'el' | 'en'.
	 * @return mixed
	 */
	public static function attention( $items, $lang = 'el' ) {
		if ( ! is_array( $items ) || ! has_filter( 'noxpress_book_price_info' ) ) {
			return $items;
		}
		try {
			$today = wp_date( 'Y-m-d' );
			$from  = gmdate( 'Y-m-d', (int) strtotime( $today . ' -' . self::ENDED_DAYS . ' days' ) );
			foreach ( PBN_Bundle::bundle_ids( 0, self::MAX_SCAN ) as $id ) {
				$b = wc_get_product( $id );
				if ( ! $b instanceof PBN_Product || 'publish' !== $b->get_status() ) {
					continue;
				}
				$disc = (float) $b->get_meta( PBN_Bundle::META_DISC, true, 'edit' );
				if ( $disc <= 0 ) {
					continue;
				}
				$books  = 0;
				$active = false;
				$ended  = '';
				foreach ( PBN_Bundle::rows( $b ) as $row ) {
					$p    = PBN_Bundle::resolve( $row, null );
					$p    = $p ? $p : PBN_Bundle::product( (int) $row['p'] );
					$info = $p ? apply_filters( 'noxpress_book_price_info', null, $p ) : null;
					if ( ! is_array( $info ) || empty( $info['book'] ) ) {
						continue;
					}
					++$books;
					if ( ! empty( $info['active'] ) ) {
						$active = true;
						break;
					}
					foreach ( array( (string) ( $info['ends'] ?? '' ), (string) ( $info['reprint_ends'] ?? '' ) ) as $end ) {
						if ( '' !== $end && $end > $from && $end <= $today && $end > $ended ) {
							$ended = $end;
						}
					}
				}
				if ( $books && ! $active && '' !== $ended ) {
					$en      = 'en' === $lang;
					$items[] = array(
						'id'     => 'pbn-fixed-free-' . $id . '-' . str_replace( '-', '', $ended ),
						'title'  => ( $en ? 'Bundle no longer limited by the fixed book price: ' : 'Πακέτο χωρίς όριο ενιαίας τιμής: ' ) . $b->get_name(),
						'level'  => 'fyi',
						'due'    => $ended,
						'source' => 'Product Bundles',
						'area'   => 'shop',
						'link'   => (string) get_edit_post_link( $id, 'raw' ),
						'why'    => $en ? 'Every book in it has left the fixed price window: a larger discount is allowed.' : 'Όλα τα βιβλία του βγήκαν από την ενιαία τιμή: επιτρέπεται μεγαλύτερη έκπτωση.',
					);
				}
			}
		} catch ( \Throwable $e ) {
			return $items;
		}
		return $items;
	}
}
