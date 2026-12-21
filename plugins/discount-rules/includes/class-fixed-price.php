<?php
/**
 * DSR_Fixed — discount rules and the fixed book price (1.3.0, Bible §14
 * «Ενιαία τιμή βιβλίου»).
 *
 * The calculation itself (DSR_Engine::book_floor) keeps every book in its
 * window at its floor, like a category limit. This class only tells the
 * shop which rules would give more on such books, so a banner does not
 * promise a discount the cart will not give:
 *  - noxpress_book_price_offers: one row per rule that is on now or
 *    scheduled and covers books limited today with a larger discount
 *    (or «X for Y», tiers, a cart rule);
 *  - a warning above the rules page with the same count.
 * It asks noxpress_book_price_window for the ids (Product Formats 1.6.0+);
 * without an answer it does nothing. Read only.
 */

defined( 'ABSPATH' ) || exit;

final class DSR_Fixed {

	const SAMPLE = 3;
	const PAGE   = 'dsr-rules';

	public static function init(): void {
		add_filter( 'noxpress_book_price_offers', array( __CLASS__, 'offers' ), 30 );
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/** Catalog ids of the books limited today, or array(). */
	private static function window(): array {
		$ids = apply_filters( 'noxpress_book_price_window', array() );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Whether a rule may give a book more than its floor allows.
	 *
	 * @param array      $r     Rule.
	 * @param WC_Product $p     Product or variation.
	 * @param float      $floor Floor.
	 */
	private static function exceeds( array $r, WC_Product $p, float $floor ): bool {
		$reg = (float) $p->get_regular_price( 'edit' );
		if ( $reg <= 0 ) {
			return false;
		}
		$max = max( 0.0, $reg - $floor );
		switch ( $r['type'] ) {
			case 'xy':
				return true;
			case 'tiers':
				foreach ( $r['tiers'] as $t ) {
					if ( $reg - DSR_Engine::tier_price( $reg, $t ) > $max + 0.004 ) {
						return true;
					}
				}
				return false;
			case 'cart':
				return true;
			default:
				$off = 'percent' === $r['kind'] ? $reg * min( 100.0, (float) $r['amount'] ) / 100 : (float) $r['amount'];
				return $off > $max + 0.004;
		}
	}

	/**
	 * Rules that touch books limited today.
	 *
	 * @return array [ { rule, books: int, sample: string[] } ]
	 */
	public static function touching(): array {
		$ids = self::window();
		if ( ! $ids ) {
			return array();
		}
		$out = array();
		foreach ( DSR_Rules::all() as $r ) {
			if ( ! in_array( DSR_Rules::status( $r ), array( 'active', 'scheduled' ), true ) ) {
				continue;
			}
			$n      = 0;
			$sample = array();
			foreach ( $ids as $id ) {
				$p = wc_get_product( $id );
				if ( ! $p instanceof WC_Product ) {
					continue;
				}
				$items = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
				foreach ( $items as $v ) {
					$floor = DSR_Engine::book_floor( $v );
					if ( null !== $floor && DSR_Engine::in_scope( $r, $v ) && self::exceeds( $r, $v, $floor ) ) {
						++$n;
						if ( count( $sample ) < self::SAMPLE ) {
							$sample[] = $p->get_name();
						}
						break;
					}
				}
			}
			if ( $n ) {
				$out[] = array(
					'rule'   => $r,
					'books'  => $n,
					'sample' => $sample,
				);
			}
		}
		return $out;
	}

	/** One line about a touching rule. */
	private static function why( array $t ): string {
		return sprintf(
			/* translators: 1: number of books, 2: some titles */
			__( 'Δίνει σε %1$d βιβλία σε ενιαία τιμή περισσότερη έκπτωση από όση επιτρέπεται (π.χ. %2$s). Στο καλάθι και στη σελίδα κόβεται στο όριο.', 'discount-rules' ),
			$t['books'],
			implode( ', ', $t['sample'] )
		);
	}

	/**
	 * noxpress_book_price_offers.
	 *
	 * @param mixed $rows Rows so far.
	 * @return mixed
	 */
	public static function offers( $rows ) {
		if ( ! is_array( $rows ) ) {
			return $rows;
		}
		try {
			foreach ( self::touching() as $t ) {
				$rows[] = array(
					'source' => 'Discount Rules',
					'title'  => '' !== $t['rule']['name'] ? $t['rule']['name'] : '#' . (int) $t['rule']['id'],
					'why'    => self::why( $t ),
					'link'   => admin_url( 'admin.php?page=' . self::PAGE . '&tab=edit&rule=' . (int) $t['rule']['id'] ),
				);
			}
		} catch ( \Throwable $e ) {
			return $rows;
		}
		return $rows;
	}

	public static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE !== $page || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		try {
			$list = self::touching();
		} catch ( \Throwable $e ) {
			return;
		}
		if ( ! $list ) {
			return;
		}
		$names = array();
		foreach ( $list as $t ) {
			$names[] = '' !== $t['rule']['name'] ? $t['rule']['name'] : '#' . (int) $t['rule']['id'];
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Ενιαία τιμή βιβλίου:', 'discount-rules' ) . '</strong> '
			. esc_html(
				sprintf(
					/* translators: %s: rule names */
					__( 'αυτοί οι κανόνες αγγίζουν βιβλία σε ενιαία τιμή και κόβονται στο όριο: %s.', 'discount-rules' ),
					implode( ', ', $names )
				)
			) . '</p></div>';
	}
}
