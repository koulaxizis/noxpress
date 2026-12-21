<?php
/**
 * SP_Data — Ο «pulse engine»: όλα τα μεγέθη του Store Pulse.
 *
 * Πηγές:
 *  - Παραγγελίες: WooCommerce Order API (HPOS-compatible, wc_get_orders)
 *    με timezone-correct όρια (ίδιο pattern με RS_Reports v1.3.1 #7:
 *    local-day 00:00:00–23:59:59 → UTC πριν το query).
 *  - Χρήματα: ΜΟΝΟ μέσω RS_Reports::run() / RS_Beneficiaries /
 *    RS_Ledger::sum() — το Store Pulse ΔΕΝ ξαναϋπολογίζει ποσοστά,
 *    ΦΠΑ ή μεταφορικά (τα RS reports βασίζονται σε line items, οπότε
 *    το shipping δεν μπαίνει ποτέ στα ποσά).
 *
 * «Εξυπηρετημένες» = status completed, με ημερομηνία ΟΛΟΚΛΗΡΩΣΗΣ
 * (date_completed) μέσα στην περίοδο. To query φιλτράρει με
 * date_created σε lookback παράθυρο (90 ημέρες πριν την έναρξη
 * της περιόδου) — δικό μας guard για παραγγελίες που ολοκληρώθηκαν
 * πολύ μετά τη δημιουργία τους.
 *
 * «Επιστροφές» = shop_order_refund objects με date_created στην
 * περίοδο (άρθρωση + ποσό).
 *
 * «Ακυρωμένες» = status cancelled, με date_modified στην περίοδο
 * (approximation της στιγμής ακύρωσης — το Woo δεν κρατά ειδικό
 * «cancelled_at»). Lookback 180 ημερών στο date_created ως pruning.
 *
 * Caching: κάθε section σε transient (5'), key = section + args +
 * rs_cache_version + sp_cache_version. Το rs_cache_version μπαίνει
 * στο key ώστε οι αλλαγές του Revenue Splitter (splits/ΦΠΑ/ledger)
 * να μην σερβίρουν stale money cards — μηδενικά ghost νούμερα.
 * Το sp_cache_version γίνεται bump στο rs_invalidate_cache (RS) και
 * στο noxpress_products_changed (Smart Formatter).
 *
 * Κλιμάκωση: όπου χρειάζεται μόνο πλήθος, το query ζητά μόνο το
 * σύνολο (paginate + limit 1)· όπου χρειάζονται δεδομένα ανά
 * εγγραφή, διαβάζουμε σε σελίδες (BATCH) — ποτέ limit -1.
 */

defined( 'ABSPATH' ) || exit;

final class SP_Data {

	const CACHE_TTL = 300; // 5 λεπτά — ίδιο ρυθμό με το RS.

	/** Statuses που θεωρούμε «σε εκκρεμότητα». */
	const PENDING_STATUSES = array( 'wc-pending', 'wc-processing', 'wc-on-hold' );

	/** Εκκρεμείς > 7 ημέρες (από τη δημιουργία τους). */
	const PENDING_OLD_DAYS = 7;

	/** Lookup lookback: πόσες ημέρες πριν το start του range ψάχνουμε */
	/** παραγγελίες που δημιουργήθηκαν (για date_completed filter). */
	const LOOKBACK_COMPLETED = '90 days';

	/** Lookback για cancelled (prune του date_created). */
	const LOOKBACK_CANCELLED = '180 days';

	/** Έγκυρα presets ρυθμίσεων (labels στο SP_Admin/SP_Lang). */
	const PRESETS = array( 'today', 'yesterday', '7d', '15d', 'month', 'this_month', 'year' );

	/** Μέγεθος σελίδας για τα paginated queries (orders/products). */
	const BATCH = 200;

	/** Μέγιστο πλήθος γραμμών στις λίστες στοκ (τα counts είναι πλήρη). */
	const STOCK_LIST_CAP = 50;

	/** 1.10.0: most days daily() returns (about three months). */
	const DAILY_MAX = 92;

	public static function init(): void {
		/*
		 * Οποιαδήποτε αλλαγή στο Revenue Splitter (καταμερισμός, ΦΠΑ,
		 * ledger, έναρξη καταγραφής) invalidates ΚΑΙ τα money cards
		 * εδώ: το rs_invalidate_cache κάνει bump το δικό μας
		 * sp_cache_version. Ακόμα κι αν ξεχάσουμε κάτι, το TTL (5')
		 * είναι το fail-safe.
		 */
		add_action( 'rs_invalidate_cache', array( __CLASS__, 'flush' ) );

		/*
		 * Smart Formatter: μετά από apply/restore που αλλάζει προϊόντα
		 * στέλνει noxpress_products_changed( array $product_ids ).
		 * Τα ids δεν χρειάζονται — το cache μας είναι ανά section.
		 */
		add_action( 'noxpress_products_changed', array( __CLASS__, 'flush' ), 10, 0 );
	}

	/**
	 * Bump του δικού μας cache generation. uniqid (more entropy) ώστε
	 * δύο invalidations μέσα στο ίδιο δευτερόλεπτο να μην «συμπέσουν»
	 * (με time() η δεύτερη αλλαγή δεν άλλαζε το key → stale για 5').
	 */
	public static function flush(): void {
		update_option( 'sp_cache_version', uniqid( '', true ) );
	}

	/**
	 * Πλήθος παραγγελιών που ταιριάζουν στα $args — μόνο το σύνολο,
	 * χωρίς φόρτωση των objects (paginate → ->total).
	 */
	private static function count_orders( array $args ): int {

		$args['limit']    = 1;
		$args['paginate'] = true;
		$args['return']   = 'ids';

		$res = wc_get_orders( $args );

		return ( is_object( $res ) && isset( $res->total ) ) ? (int) $res->total : 0;
	}

	/**
	 * Διάσχιση παραγγελιών σε σελίδες των BATCH — το $callback
	 * καλείται ανά object. Σταθερή σειρά (ID ASC) ώστε η σελιδοποίηση
	 * να μη χάνει/διπλομετρά εγγραφές.
	 */
	private static function each_order( array $args, callable $callback ): void {

		$args['limit']    = self::BATCH;
		$args['paginate'] = false;
		$args['orderby']  = 'ID';
		$args['order']    = 'ASC';

		$page = 1;

		do {
			$args['page'] = $page;
			$batch        = wc_get_orders( $args );

			if ( ! is_array( $batch ) ) {
				break;
			}

			foreach ( $batch as $order ) {
				$callback( $order );
			}

			$page++;
		} while ( count( $batch ) === self::BATCH );
	}

	/* =====================================================================
	 * Περίοδοι
	 * =================================================================== */

	/**
	 * Το [start, end] (Y-m-d, τοπικές ημέρες) ενός preset.
	 *
	 *  - 'today'    : μόνο σήμερα.
	 *  - 'yesterday': μόνο χθες.
	 *  - '7d'       : σήμερα + 6 προηγούμενες.
	 *  - '15d'      : σήμερα + 14 προηγούμενες.
	 *  - 'month'    : rolling 30 ημέρες (σήμερα + 29).
	 *
	 * @return array{0:string,1:string}|null null σε άγνωστο preset.
	 */
	public static function period_range( string $preset ): ?array {

		if ( ! in_array( $preset, self::PRESETS, true ) ) {
			return null;
		}

		$now = new DateTimeImmutable( 'now', wp_timezone() );

		switch ( $preset ) {
			case 'today':
				$s = $now->format( 'Y-m-d' );
				$e = $s;
				break;
			case 'yesterday':
				$y = $now->modify( '-1 day' );
				$s = $y->format( 'Y-m-d' );
				$e = $s;
				break;
			case '7d':
				$s = $now->modify( '-6 days' )->format( 'Y-m-d' );
				$e = $now->format( 'Y-m-d' );
				break;
			case '15d':
				$s = $now->modify( '-14 days' )->format( 'Y-m-d' );
				$e = $now->format( 'Y-m-d' );
				break;
			case 'this_month':
				// 1.8.4: από την 1η του τρέχοντος μήνα έως σήμερα.
				$s = $now->format( 'Y-m-01' );
				$e = $now->format( 'Y-m-d' );
				break;
			case 'year':
				// 1.8.4: τρέχον έτος (01/01 → σήμερα), ίδιο με το «Τρέχον έτος» του Revenue Splitter.
				$s = $now->format( 'Y-01-01' );
				$e = $now->format( 'Y-m-d' );
				break;
			case 'month':
			default:
				$s = $now->modify( '-29 days' )->format( 'Y-m-d' );
				$e = $now->format( 'Y-m-d' );
				break;
		}

		return array( $s, $e );
	}

	/* =====================================================================
	 * Caching helper
	 * =================================================================== */

	/**
	 * Cached producer. Transient key = section + args + generation
	 * markers. Η τιμή είναι πάντα array (canonical, για το transient).
	 *
	 * @param string   $key      Σταθερό, ήδη-sanitized section key.
	 * @param callable $producer () => array.
	 * @return array
	 */
	public static function cached( string $key, callable $producer ): array {

		$gen = 'rs' . (string) get_option( 'rs_cache_version', '0' )
			. '|sp' . (string) get_option( 'sp_cache_version', '0' )
			. '|' . SP_VERSION; // A new version never reads figures counted by the old one.

		$tk = 'sp_' . md5( $key . '|' . $gen );
		$hit = get_transient( $tk );

		if ( is_array( $hit ) ) {
			return $hit;
		}

		$value = $producer();
		if ( ! is_array( $value ) ) {
			$value = array(); // Defensive — ποτέ poisoning του cache.
		}

		set_transient( $tk, $value, self::CACHE_TTL );

		return $value;
	}

	/**
	 * Local-day [start, end] → 'from_ts...to_ts' για το date_created του
	 * wc_get_orders (ίδιο fix με το RS_Reports v1.3.1 #7, χωρίς το οποίο
	 * οι μεσονύκτιες παραγγελίες πήγαιναν σε λάθος μέρα).
	 *
	 * 1.6.0: timestamps αντί για strings 'Y-m-d H:i:s...': αυτά το
	 * WooCommerce τα συγκρίνει μόνο κατά ημέρα, οπότε το εύρος έπιανε
	 * και τις ώρες γύρω από τα μεσάνυχτα UTC (Bible §1.3).
	 */
	private static function utc_created_range( string $start, string $end ): string {

		try {
			$tz = wp_timezone();

			$from = new DateTimeImmutable( $start . ' 00:00:00', $tz );
			$to   = new DateTimeImmutable( $end . ' 23:59:59', $tz );

			return $from->getTimestamp() . '...' . $to->getTimestamp();
		} catch ( Exception $e ) {
			/*
			 * Defensive fallback — ποτέ fatal από άκυρα date inputs.
			 * (Το input έχει περάσει ήδη από validated 'Y-m-d', οπότε
			 * σε πρακτική χρήση είναι unreachable — ο last resort
			 * μας είναι τα plain local timestamps.)
			 */
			return $start . ' 00:00:00...' . $end . ' 23:59:59';
		}
	}

	/**
	 * Refunds of one order per product line (original item id), as
	 * positive numbers: qty, amount (incl. tax) and tax.
	 *
	 * Same model as RS_Reports::collect_refunds() (Revenue Splitter
	 * 1.7.0): itemized refund lines count against their own line; the
	 * rest of a refund that has no lines (amount only, e.g. a gateway
	 * refund) is spread over the lines in proportion to what is still
	 * unrefunded, against the order total minus the itemized part, so
	 * the share of shipping and fees never lands on products. Quantities
	 * come only from itemized lines. Amounts are rounded to the shop's
	 * decimals per line, as the order shows them.
	 *
	 * @return array<int,array{qty:int,amount:float,tax:float}>
	 */
	public static function line_refunds( WC_Order $order ): array {

		$dp             = wc_get_price_decimals();
		$out            = array();
		$unassigned     = 0.0;
		$itemized_total = 0.0;

		foreach ( $order->get_refunds() as $refund ) {
			/** @var WC_Order_Refund $refund */

			$itemized = 0.0;

			foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $ref_item ) {

				$amount    = round( abs( (float) $ref_item->get_total() + (float) $ref_item->get_total_tax() ), $dp );
				$itemized += $amount;

				if ( ! $ref_item instanceof WC_Order_Item_Product ) {
					continue;
				}

				$orig = (int) $ref_item->get_meta( '_refunded_item_id' );
				if ( $orig <= 0 ) {
					continue;
				}

				if ( ! isset( $out[ $orig ] ) ) {
					$out[ $orig ] = array(
						'qty'    => 0,
						'amount' => 0.0,
						'tax'    => 0.0,
					);
				}

				$out[ $orig ]['qty']    += abs( (int) $ref_item->get_quantity() );
				$out[ $orig ]['amount'] += $amount;
				$out[ $orig ]['tax']    += abs( (float) $ref_item->get_total_tax() );
			}

			$itemized_total += $itemized;

			$rest = abs( (float) $refund->get_amount() ) - $itemized;
			if ( $rest > 0.005 ) {
				$unassigned += $rest;
			}
		}

		if ( $unassigned > 0.005 ) {

			$remaining = (float) $order->get_total() - $itemized_total;

			if ( $remaining > 0.005 ) {
				$ratio = min( 1.0, $unassigned / $remaining );

				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}

					$tax   = (float) $item->get_total_tax();
					$gross = round( (float) $item->get_total() + $tax, $dp );
					$done  = $out[ $item_id ] ?? array(
						'qty'    => 0,
						'amount' => 0.0,
						'tax'    => 0.0,
					);

					$left = max( 0.0, $gross - $done['amount'] );
					if ( $left <= 0.0 ) {
						continue;
					}

					$done['amount'] += $left * $ratio;
					$done['tax']    += max( 0.0, $tax - $done['tax'] ) * $ratio;
					$out[ $item_id ] = $done;
				}
			}
		}

		return $out;
	}

	/**
	 * A line that is stored value (a gift card), not a product sale. The
	 * plugin that sells it answers the suite filter (Bible §6).
	 */
	public static function is_stored_value( $item ): bool {
		return $item instanceof WC_Order_Item && (bool) apply_filters( 'noxpress_is_stored_value_item', false, $item );
	}

	/* =====================================================================
	 * Sections
	 * =================================================================== */

	/**
	 * Εκκρεμείς: count + πόσες είναι «παλιές» (creation > 7 ημέρες).
	 *
	 * @return array{count:int,old:int}
	 */
	public static function pending(): array {

		return self::cached(
			'pending',
			static function (): array {

				$base = array(
					'status' => self::PENDING_STATUSES,
					'type'   => 'shop_order',
				);

				$cut = ( new DateTimeImmutable( 'now', wp_timezone() ) )
					->modify( '-' . self::PENDING_OLD_DAYS . ' days' );

				$count = self::count_orders( $base );
				$old   = ( $count > 0 )
					? self::count_orders( $base + array( 'date_created' => '<=' . $cut->getTimestamp() ) )
					: 0;

				return array(
					'count' => $count,
					'old'   => $old,
				);
			}
		);
	}

	/**
	 * Εξυπηρετημένες παραγγελίες περιόδου (date_completed-based) + ό,τι
	 * παράγεται «δωρεάν» από το ίδιο dataset: πελάτες, gross, AOV,
	 * και per-product aggregation (qty/gross) για top sellers.
	 *
	 * Refunds αφαιρούνται από το gross (get_total_refunded), ώστε το
	 * νούμερο να είναι αυτό που τελικά πληρώθηκε στην περίοδο.
	 *
	 * 1.6.0: the per-product figures (top sellers) subtract refunds per
	 * line (line_refunds()), quantities included, the same way as the
	 * sales export (SP_Sales), so both show the same numbers.
	 *
	 * @return array{count:int,gross:float,customers:int,aov:float,products:array<int,array{id:int,title:string,qty:int,gross:float}>}
	 */
	public static function completed( string $start, string $end ): array {

		return self::cached(
			'completed|' . $start . '|' . $end,
			static function () use ( $start, $end ): array {

				try {
					$tz = wp_timezone();

					$local_from = new DateTimeImmutable( $start . ' 00:00:00', $tz );
					$local_to   = new DateTimeImmutable( $end . ' 23:59:59', $tz );

					$created_from = $local_from
						->modify( '-' . self::LOOKBACK_COMPLETED )
						->format( 'Y-m-d' );
				} catch ( Exception $e ) {
					// Δεν θα φτάσουμε ποτέ εδώ με validated dates —
					// defensive: δεν γίνεται fatal, απλώς κενό dataset.
					return array(
						'count'     => 0,
						'gross'     => 0.0,
						'customers' => 0,
						'aov'       => 0.0,
						'products'  => array(),
					);
				}

				$count     = 0;
				$gross     = 0.0;
				$customers = array();
				$per_prod  = array();

				$from_ts = $local_from->getTimestamp();
				$to_ts   = $local_to->getTimestamp();

				$visit = static function ( $order ) use ( $from_ts, $to_ts, &$count, &$gross, &$customers, &$per_prod ): void {

					if ( ! $order instanceof WC_Order ) {
						return;
					}

					$dc = $order->get_date_completed();

					/*
					 * Το φιλτράρισμα γίνεται σε PHP-level πάνω στο
					 * LOCAL date_completed — datastore-agnostic και
					 * πάντα σωστό (ίδια πειθαρχία με το per-item
					 * filtering του RS_Reports v1.1.2).
					 */
					if ( ! $dc instanceof WC_DateTime ) {
						return;
					}

					$ts = $dc->getTimestamp();
					if ( $ts < $from_ts || $ts > $to_ts ) {
						return;
					}

					$count++;

					/*
					 * Gross παραγγελίας = line items ΜΟΝΟ (item total +
					 * item tax) — μεταφορικά/fees ΔΕΝ μετρώνται, ίδια βάση
					 * με το Revenue Splitter και με το per-product gross
					 * παρακάτω. Από το αποτέλεσμα αφαιρείται το refunded.
					 */
					/*
					 * Stored value (a gift card, noxpress_is_stored_value_item)
					 * is money the shop owes, not a sale: its lines and their
					 * refunds stay out, and an order of only such lines is not
					 * counted. The products bought with a card count as usual.
					 */
					$line_refunds      = self::line_refunds( $order );
					$order_items_gross = 0.0;
					$stored_refunded   = 0.0;
					$sales_lines       = 0;
					foreach ( $order->get_items() as $item_id => $item ) {
						/** @var WC_Order_Item_Product $item */
						if ( ! $item instanceof WC_Order_Item_Product ) {
							continue;
						}
						if ( self::is_stored_value( $item ) ) {
							$stored_refunded += (float) ( $line_refunds[ $item_id ]['amount'] ?? 0.0 );
							continue;
						}
						++$sales_lines;
						$order_items_gross += (float) $item->get_total() + (float) $item->get_total_tax();
					}
					if ( 0 === $sales_lines ) {
						--$count;
						return;
					}

					$refunded = max( 0.0, (float) $order->get_total_refunded() - $stored_refunded );
					$paid     = $order_items_gross - $refunded;
					$gross   += $paid;

					$cid = (int) $order->get_customer_id();
					if ( $cid > 0 ) {
						$customers[ 'u' . $cid ] = true;
					} else {
						$email = strtolower( trim( (string) $order->get_billing_email() ) );
						if ( '' !== $email ) {
							$customers[ 'e' . $email ] = true;
						}
					}

					foreach ( $order->get_items() as $item_id => $item ) {
						/** @var WC_Order_Item_Product $item */

						if ( ! $item instanceof WC_Order_Item_Product || self::is_stored_value( $item ) ) {
							continue;
						}

						$pid = (int) $item->get_product_id();
						$qty = (int) $item->get_quantity();

						// Trade Accounts «Είσπραξη ποσού»: a _tra_part line may pay
						// a part of a copy (0 copies): money, no units.
						if ( $pid <= 0 || ( $qty <= 0 && '1' !== (string) $item->get_meta( '_tra_part' ) ) ) {
							continue;
						}
						$qty = max( 0, $qty );

						$ref  = $line_refunds[ $item_id ] ?? array( 'qty' => 0, 'amount' => 0.0 );
						$qty -= (int) $ref['qty'];
						$line = round( (float) $item->get_total() + (float) $item->get_total_tax(), wc_get_price_decimals() ) - (float) $ref['amount'];

						if ( ! isset( $per_prod[ $pid ] ) ) {
							$per_prod[ $pid ] = array(
								'id'    => $pid,
								'title' => '',
								'qty'   => 0,
								'gross' => 0.0,
							);
						}

						$per_prod[ $pid ]['qty']   += $qty;
						$per_prod[ $pid ]['gross'] += $line;
					}
				};

				self::each_order(
					array(
						'status'       => array( 'wc-completed' ),
						'type'         => 'shop_order',
						'date_created' => self::utc_created_range( $created_from, $end ),
					),
					$visit
				);

				// Top sellers (by qty, gross tiebreaker) — capped 10.
				usort(
					$per_prod,
					static function ( $a, $b ) {
						if ( $b['qty'] === $a['qty'] ) {
							return $b['gross'] <=> $a['gross'];
						}
						return $b['qty'] <=> $a['qty'];
					}
				);

				// Fully refunded products drop out of the list.
				$per_prod = array_filter(
					$per_prod,
					static function ( $row ) {
						return $row['qty'] > 0 || $row['gross'] > 0.004;
					}
				);

				$products = array();
				foreach ( array_slice( $per_prod, 0, 10, true ) as $row ) {
					$title = get_the_title( $row['id'] );
					$row['title'] = $title ? (string) $title : '#' . $row['id'];
					$row['gross'] = round( $row['gross'], 2 );
					$products[] = $row;
				}

				return array(
					'count'     => $count,
					'gross'     => round( $gross, 2 ),
					'customers' => count( $customers ),
					'aov'       => $count > 0 ? round( $gross / $count, 2 ) : 0.0,
					'products'  => $products,
				);
			}
		);
	}

	/**
	 * 1.10.0: completed sales per local day for the last $days days
	 * (today included), oldest first, every day present (zero days too).
	 * Same rules as completed(): the day of date_completed, line items
	 * only (no shipping or fees), refunds subtracted, stored value (gift
	 * cards) left out. Totals only: no customer data.
	 *
	 * @return array<int,array{d:string,o:int,g:float}>
	 */
	public static function daily( int $days ): array {

		$days = max( 1, min( self::DAILY_MAX, $days ) );

		try {
			$tz    = wp_timezone();
			$today = new DateTimeImmutable( 'today', $tz );
			$first = $today->modify( '-' . ( $days - 1 ) . ' days' );
		} catch ( Exception $e ) {
			return array();
		}

		$start = $first->format( 'Y-m-d' );
		$end   = $today->format( 'Y-m-d' );

		return self::cached(
			'daily|' . $start . '|' . $end,
			static function () use ( $first, $today, $days, $end, $tz ): array {

				$rows = array();
				for ( $i = 0; $i < $days; $i++ ) {
					$d          = $first->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
					$rows[ $d ] = array(
						'd' => $d,
						'o' => 0,
						'g' => 0.0,
					);
				}

				$from_ts      = $first->getTimestamp();
				$to_ts        = $today->setTime( 23, 59, 59 )->getTimestamp();
				$created_from = $first->modify( '-' . self::LOOKBACK_COMPLETED )->format( 'Y-m-d' );

				$visit = static function ( $order ) use ( $from_ts, $to_ts, $tz, &$rows ): void {
					if ( ! $order instanceof WC_Order ) {
						return;
					}
					$dc = $order->get_date_completed();
					if ( ! $dc instanceof WC_DateTime ) {
						return;
					}
					$ts = $dc->getTimestamp();
					if ( $ts < $from_ts || $ts > $to_ts ) {
						return;
					}
					$day = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'Y-m-d' );
					if ( ! isset( $rows[ $day ] ) ) {
						return;
					}

					$line_refunds    = self::line_refunds( $order );
					$items_gross     = 0.0;
					$stored_refunded = 0.0;
					$sales_lines     = 0;
					foreach ( $order->get_items() as $item_id => $item ) {
						if ( ! $item instanceof WC_Order_Item_Product ) {
							continue;
						}
						if ( self::is_stored_value( $item ) ) {
							$stored_refunded += (float) ( $line_refunds[ $item_id ]['amount'] ?? 0.0 );
							continue;
						}
						++$sales_lines;
						$items_gross += (float) $item->get_total() + (float) $item->get_total_tax();
					}
					if ( 0 === $sales_lines ) {
						return;
					}
					$refunded = max( 0.0, (float) $order->get_total_refunded() - $stored_refunded );

					++$rows[ $day ]['o'];
					$rows[ $day ]['g'] += $items_gross - $refunded;
				};

				self::each_order(
					array(
						'status'       => array( 'wc-completed' ),
						'type'         => 'shop_order',
						'date_created' => self::utc_created_range( $created_from, $end ),
					),
					$visit
				);

				foreach ( $rows as $d => $row ) {
					$rows[ $d ]['g'] = round( $row['g'], 2 );
				}
				return array_values( $rows );
			}
		);
	}

	/**
	 * 1.11.0: the shop's active coupons, most used first (all-time usage
	 * count), at most $limit, with their use and discount in completed
	 * orders of this month (from the 1st) and this year (from 1 January).
	 *
	 * Active = published, not past its expiry date, and with uses left
	 * when it has a usage limit. discount = what the coupon took off the
	 * order lines, incl. VAT. Email restrictions and the customers who
	 * used a coupon are never read into the answer.
	 *
	 * @return array{rows:array<int,array>}
	 */
	public static function coupons( int $limit ): array {

		$limit = max( 1, min( 50, $limit ) );

		try {
			$tz    = wp_timezone();
			$today = new DateTimeImmutable( 'today', $tz );
		} catch ( Exception $e ) {
			return array( 'rows' => array() );
		}
		$year_from  = $today->format( 'Y-01-01' );
		$month_from = $today->format( 'Y-m-01' );
		$end        = $today->format( 'Y-m-d' );

		return self::cached(
			'coupons|' . $limit . '|' . $end,
			static function () use ( $limit, $tz, $year_from, $month_from, $end ): array {

				$y_ts = ( new DateTimeImmutable( $year_from . ' 00:00:00', $tz ) )->getTimestamp();
				$m_ts = ( new DateTimeImmutable( $month_from . ' 00:00:00', $tz ) )->getTimestamp();
				$e_ts = ( new DateTimeImmutable( $end . ' 23:59:59', $tz ) )->getTimestamp();

				// Use and discount per code in completed orders of this year.
				$used  = array();
				$visit = static function ( $order ) use ( $y_ts, $m_ts, $e_ts, &$used ): void {
					if ( ! $order instanceof WC_Order ) {
						return;
					}
					$dc = $order->get_date_completed();
					if ( ! $dc instanceof WC_DateTime ) {
						return;
					}
					$ts = $dc->getTimestamp();
					if ( $ts < $y_ts || $ts > $e_ts ) {
						return;
					}
					$seen = array();
					foreach ( $order->get_items( 'coupon' ) as $ci ) {
						if ( ! $ci instanceof WC_Order_Item_Coupon ) {
							continue;
						}
						$code = wc_format_coupon_code( (string) $ci->get_code() );
						if ( '' === $code ) {
							continue;
						}
						if ( ! isset( $used[ $code ] ) ) {
							$used[ $code ] = array(
								'ym' => 0,
								'yy' => 0,
								'dm' => 0.0,
								'dy' => 0.0,
							);
						}
						$d = (float) $ci->get_discount() + (float) $ci->get_discount_tax();
						if ( ! isset( $seen[ $code ] ) ) {
							$seen[ $code ] = true;
							++$used[ $code ]['yy'];
							if ( $ts >= $m_ts ) {
								++$used[ $code ]['ym'];
							}
						}
						$used[ $code ]['dy'] += $d;
						if ( $ts >= $m_ts ) {
							$used[ $code ]['dm'] += $d;
						}
					}
				};

				$created_from = ( new DateTimeImmutable( $year_from, $tz ) )->modify( '-' . self::LOOKBACK_COMPLETED )->format( 'Y-m-d' );
				self::each_order(
					array(
						'status'       => array( 'wc-completed' ),
						'type'         => 'shop_order',
						'date_created' => self::utc_created_range( $created_from, $end ),
					),
					$visit
				);

				// Active coupons, most used first.
				$rows = array();
				$now  = time();
				$page = 1;
				do {
					$ids = get_posts(
						array(
							'post_type'        => 'shop_coupon',
							'post_status'      => 'publish',
							'fields'           => 'ids',
							'posts_per_page'   => 100,
							'paged'            => $page,
							'meta_key'         => 'usage_count', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- WooCommerce's own usage counter, the order the list needs.
							'orderby'          => array(
								'meta_value_num' => 'DESC',
								'ID'             => 'DESC',
							),
							'no_found_rows'    => true,
							'suppress_filters' => true,
						)
					);
					foreach ( $ids as $id ) {
						$c = new WC_Coupon( (int) $id );
						if ( ! $c->get_id() ) {
							continue;
						}
						$exp = $c->get_date_expires();
						if ( $exp instanceof WC_DateTime && $exp->getTimestamp() < $now ) {
							continue;
						}
						$all  = (int) $c->get_usage_count();
						$lim  = (int) $c->get_usage_limit();
						$left = $lim > 0 ? max( 0, $lim - $all ) : null;
						if ( 0 === $left ) {
							continue;
						}
						$code   = wc_format_coupon_code( (string) $c->get_code() );
						$u      = $used[ $code ] ?? array(
							'ym' => 0,
							'yy' => 0,
							'dm' => 0.0,
							'dy' => 0.0,
						);
						$rows[] = array(
							'code'     => $code,
							'type'     => sanitize_key( (string) $c->get_discount_type() ),
							'amount'   => (float) $c->get_amount(),
							'uses'     => array(
								'month' => (int) $u['ym'],
								'year'  => (int) $u['yy'],
								'all'   => $all,
							),
							'discount' => array(
								'month' => round( (float) $u['dm'], 2 ),
								'year'  => round( (float) $u['dy'], 2 ),
							),
							'limit'    => $lim > 0 ? $lim : null,
							'left'     => $left,
							'expires'  => $exp instanceof WC_DateTime ? $exp->date_i18n( 'Y-m-d' ) : null,
						);
						if ( count( $rows ) >= $limit ) {
							break 2;
						}
					}
					++$page;
				} while ( count( $ids ) === 100 && $page <= 50 );

				return array( 'rows' => $rows );
			}
		);
	}

	/**
	 * Επιστροφές περιόδου: πλήθος refund objects + συνολικό ποσό.
	 *
	 * @return array{count:int,amount:float}
	 */
	public static function refunds( string $start, string $end ): array {

		return self::cached(
			'refunds|' . $start . '|' . $end,
			static function () use ( $start, $end ): array {

				$count  = 0;
				$amount = 0.0;

				self::each_order(
					array(
						'type'         => 'shop_order_refund',
						'status'       => 'any',
						'date_created' => self::utc_created_range( $start, $end ),
					),
					static function ( $refund ) use ( &$count, &$amount ): void {
						/** @var WC_Order_Refund $refund */
						$count++;
						$amount += abs( (float) $refund->get_total() );
					}
				);

				return array(
					'count'  => $count,
					'amount' => round( $amount, 2 ),
				);
			}
		);
	}

	/**
	 * Ακυρωμένες περιόδου (date_modified-based, με 180ήμερο pruning
	 * στο date_created — η ακύρωση δεν έχει δικό της timestamp στο Woo).
	 *
	 * @return array{count:int}
	 */
	public static function cancelled( string $start, string $end ): array {

		return self::cached(
			'cancelled|' . $start . '|' . $end,
			static function () use ( $start, $end ): array {

				try {
					$tz = wp_timezone();

					$local_from = new DateTimeImmutable( $start . ' 00:00:00', $tz );
					$local_to   = new DateTimeImmutable( $end . ' 23:59:59', $tz );

					$created_from = $local_from
						->modify( '-' . self::LOOKBACK_CANCELLED )
						->format( 'Y-m-d' );
				} catch ( Exception $e ) {
					return array( 'count' => 0 );
				}

				/*
				 * Μόνο πλήθος: το date_modified φιλτράρεται στο ίδιο το
				 * query (timestamps = UTC, χωρίς ασάφεια ζώνης) — ίδιο
				 * αποτέλεσμα με το παλιό PHP-level φιλτράρισμα, χωρίς
				 * φόρτωση objects.
				 */
				$count = self::count_orders(
					array(
						'status'        => array( 'wc-cancelled' ),
						'type'          => 'shop_order',
						'date_created'  => self::utc_created_range( $created_from, $end ),
						'date_modified' => $local_from->getTimestamp() . '...' . $local_to->getTimestamp(),
					)
				);

				return array( 'count' => $count );
			}
		);
	}

	/**
	 * Στοκ: low (0 < qty <= threshold) + out (qty <= 0 ή stock_status
	 * 'outofstock' χωρίς manage_stock).
	 *
	 * Μονάδα μέτρησης = ό,τι κρατά πραγματικά απόθεμα:
	 *  - simple/external/grouped κ.λπ.: το ίδιο το προϊόν.
	 *  - variable με manage_stock στο parent: το parent (οι variations
	 *    του με manage_stock = 'parent' ΔΕΝ ξαναμετρώνται).
	 *  - variable χωρίς manage_stock στο parent: ΜΟΝΟ οι variations του
	 *    (με δικό τους στοκ ή δικό τους stock_status) — το parent δεν
	 *    μετρά, ώστε να μην υπάρχει διπλομέτρηση.
	 * Variations με μη δημοσιευμένο parent αγνοούνται.
	 *
	 * Τα counts είναι ΠΛΗΡΗ σύνολα· μόνο οι λίστες κόβονται στα
	 * STOCK_LIST_CAP. Τα products διαβάζονται σε σελίδες των BATCH.
	 *
	 * @return array{low:array{count:int,items:array<int,array{id:int,title:string,stock:int}>},out:array{count:int,items:array<int,array{id:int,title:string,stock:int}>}}
	 */
	public static function stock( int $threshold ): array {

		return self::cached(
			'stock|' . max( 0, $threshold ),
			static function () use ( $threshold ): array {

				$low = array( 'count' => 0, 'items' => array() );
				$out = array( 'count' => 0, 'items' => array() );

				// Όλοι οι τύποι προϊόντων + variations (wc_get_products
				// χωρίς 'type' επιστρέφει μόνο post_type product).
				$types = array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) );

				$parent_published = array();
				$page             = 1;

				do {
					$products = wc_get_products(
						array(
							'type'     => $types,
							'status'   => 'publish',
							'limit'    => self::BATCH,
							'page'     => $page,
							'orderby'  => 'ID',
							'order'    => 'ASC',
							'paginate' => false,
						)
					);

					if ( ! is_array( $products ) ) {
						break;
					}

					foreach ( $products as $product ) {

						if ( ! $product instanceof WC_Product ) {
							continue;
						}

						$pid     = (int) $product->get_id();
						$link_id = $pid;
						$manage  = $product->get_manage_stock();

						if ( $product instanceof WC_Product_Variation ) {

							// Το στοκ ανήκει στο parent → μετριέται εκεί.
							if ( 'parent' === $manage ) {
								continue;
							}

							$parent_id = (int) $product->get_parent_id();

							if ( ! isset( $parent_published[ $parent_id ] ) ) {
								$parent_published[ $parent_id ] = ( 'publish' === get_post_status( $parent_id ) );
							}
							if ( ! $parent_published[ $parent_id ] ) {
								continue;
							}

							// Τίτλος parent + attributes· link στο parent
							// (οι variations δεν έχουν δική τους σελίδα επεξεργασίας).
							$link_id = $parent_id;
							$title   = (string) get_the_title( $parent_id );
							$attr    = (string) $product->get_attribute_summary(); // π.χ. "Χρώμα: κόκκινο"
							if ( '' !== $attr ) {
								$title .= ' — ' . $attr;
							}
						} else {

							// Variable χωρίς δικό του στοκ: μετρούν οι variations.
							if ( $product->is_type( 'variable' ) && true !== $manage ) {
								continue;
							}

							$title = (string) get_the_title( $pid );
						}

						if ( '' === trim( $title ) ) {
							$title = '#' . $pid;
						}

						if ( true === $manage ) {
							$qty = (int) $product->get_stock_quantity();

							if ( $qty <= 0 ) {
								$out['count']++;
								if ( count( $out['items'] ) < self::STOCK_LIST_CAP ) {
									$out['items'][] = array( 'id' => $link_id, 'title' => $title, 'stock' => $qty );
								}
							} elseif ( $qty <= $threshold ) {
								// Όλα τα low κρατιούνται για σωστό sort πριν το cap.
								$low['count']++;
								$low['items'][] = array( 'id' => $link_id, 'title' => $title, 'stock' => $qty );
							}
							continue;
						}

						// Χωρίς manage_stock: μόνο το stock_status έχει νόημα.
						if ( 'outofstock' === $product->get_stock_status() ) {
							$out['count']++;
							if ( count( $out['items'] ) < self::STOCK_LIST_CAP ) {
								$out['items'][] = array( 'id' => $link_id, 'title' => $title, 'stock' => 0 );
							}
						}
					}

					$page++;
				} while ( count( $products ) === self::BATCH );

				// Sorting: low κατά stock ASC, out όπως έχει.
				usort(
					$low['items'],
					static function ( $a, $b ) {
						return $a['stock'] <=> $b['stock'];
					}
				);

				// Cap λίστας — το panel δεν χρειάζεται τεράστιες λίστες.
				// Τα counts ΜΕΝΟΥΝ τα πραγματικά σύνολα.
				$low['items'] = array_slice( $low['items'], 0, self::STOCK_LIST_CAP );

				return array(
					'low' => $low,
					'out' => $out,
				);
			}
		);
	}

	/**
	 * 1.8.5: what the RS ledger adds to a balance in [start, end]: other
	 * income − deductions («Κράτηση», RS 1.17.0) − payments. RS 1.17.0+
	 * has RS_Ledger::net(); an older RS has no deductions, so income −
	 * payments is the same thing there.
	 */
	private static function ledger_net( string $who, string $start, string $end ): float {
		if ( is_callable( array( 'RS_Ledger', 'net' ) ) ) {
			return (float) RS_Ledger::net( $who, $start, $end );
		}
		return (float) RS_Ledger::sum( $who, $start, $end, 'income' ) - (float) RS_Ledger::sum( $who, $start, $end, 'payment' );
	}

	/**
	 * Money cards — ΜΟΝΟ μέσω του Revenue Splitter.
	 *
	 * Επιστρέφει null όταν το RS δεν είναι ενεργό (caller δείχνει
	 * placeholder), αλλιώς:
	 *  - publisher_known: false όταν ο configured εκδότης δεν είναι
	 *    γνωστός δικαιούχος (κενό όνομα = δεν έχει επιλεγεί).
	 *  - share: το μερίδιο του εκδότη από πωλήσεις περιόδου.
	 *  - net: share + ledger income − κρατήσεις − payments του εκδότη (περίοδος).
	 *  - others: κάθε μη-εκδότης δικαιούχος → share + owed (= share
	 *    + ledger income − κρατήσεις − payments περιόδου, ledger_net()).
	 *  - others_sum: Σ share των υπολοίπων (μόνο πωλήσεις).
	 *  - others_owed_sum (1.8.4): Σ owed των υπολοίπων — ίδια σημασιολογία
	 *    με το «net» του εκδότη (share + ledger), αυτό δείχνουν οι κάρτες
	 *    «Οφειλές προς άλλους».
	 *
	 * @return array|null
	 */
	public static function money( string $start, string $end, string $publisher ): ?array {

		if ( ! sp_rs_active() ) {
			return null;
		}

		$publisher = trim( $publisher );

		return self::cached(
			'money|' . $start . '|' . $end . '|' . md5( $publisher ),
			static function () use ( $start, $end, $publisher ): array {

				$report = RS_Reports::run(
					array(
						'date_start' => $start,
						'date_end'   => $end,
					)
				);

				$shares = array();
				$rows   = ( is_array( $report ) && isset( $report['beneficiaries'] ) && is_array( $report['beneficiaries'] ) )
					? $report['beneficiaries']
					: array();
				foreach ( $rows as $b ) {
					$shares[ (string) $b['name'] ] = (float) $b['amount'];
				}

				$known = ( '' !== $publisher )
					&& in_array( $publisher, RS_Beneficiaries::collect_names(), true );

				// ---- Εκδότης ----
				$pub_share = $shares[ $publisher ] ?? 0.0;
				$pub_net   = $known ? round( $pub_share + self::ledger_net( $publisher, $start, $end ), 2 ) : 0.0;

				// ---- Οι υπόλοιποι ----
				$others     = array();
				$others_sum = 0.0;
				$owed_sum   = 0.0;

				foreach ( $shares as $name => $share ) {
					if ( $name === $publisher ) {
						continue;
					}

					$owed = round( $share + self::ledger_net( $name, $start, $end ), 2 );

					$others_sum += $share;
					$owed_sum   += $owed;

					$others[] = array(
						'name'  => (string) $name,
						'share' => round( $share, 2 ),
						'owed'  => $owed,
					);
				}

				usort(
					$others,
					static function ( $a, $b ) {
						return $b['owed'] <=> $a['owed'];
					}
				);

				return array(
					'publisher_known' => $known,
					'share'           => round( $pub_share, 2 ),
					'net'             => $pub_net,
					'others'          => $others,
					'others_sum'      => round( $others_sum, 2 ),
					'others_owed_sum' => round( $owed_sum, 2 ),
				);
			}
		);
	}

	/* =====================================================================
	 * Helpers (φίλοι των admin renders — Parts 4/5)
	 * =================================================================== */

	/**
	 * Το stored preset ενός setting, με fallback σε default όταν το
	 * option είναι άγνωστο/σπασμένο (validate-then-serve — ποτέ fatal).
	 */
	public static function safe_preset( string $option_key, string $default ): string {

		$v = trim( (string) get_option( $option_key, $default ) );

		if ( ! in_array( $v, self::PRESETS, true ) ) {
			return $default;
		}

		return $v;
	}

	/** Το stored threshold (>= 0), με fallback 5. */
	public static function safe_threshold(): int {

		$v = get_option( 'sp_low_stock_threshold', '5' );

		if ( ! is_numeric( $v ) || (float) $v < 0 ) {
			return 5;
		}

		return (int) round( (float) $v );
	}

	/** Το stored όνομα εκδότη (sanitize_text_field, '' αν κενό). */
	public static function safe_publisher(): string {

		$v = get_option( 'sp_publisher', '' );

		return is_string( $v ) ? trim( sanitize_text_field( $v ) ) : '';
	}

	/** Τα stored quick-view cards (whitelist, default = όλα). */
	public static function safe_quick_cards(): array {

		$allowed = array( 'pending', 'old_pending', 'completed', 'low', 'out', 'publisher', 'others' );

		$v = get_option( 'sp_quick_cards', $allowed );

		// Λάθος τύπος (corrupted option) → default. Κενό array =
		// συνειδητή επιλογή «καμία κάρτα» → μένει κενό (το widget
		// κρύβεται από το SP_Admin::register_widget()).
		if ( ! is_array( $v ) ) {
			return $allowed;
		}

		return array_values( array_intersect( $allowed, array_map( 'strval', $v ) ) );
	}
}