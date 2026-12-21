<?php
/**
 * PFM_Fixed_Admin — admin side of the fixed book price (1.6.0).
 *
 *  - Tab «Ενιαία τιμή» of Product Formats: settings, the books in the
 *    window, books without a date, the offers that touch books in the
 *    window, the books whose limit ended in the last 30 days.
 *  - Product «Μορφές» tab: release month and reprint month (YYYY-MM),
 *    with the computed end of the window beside them.
 *  - Warning after saving a product whose sale price is below the floor.
 *  - Products list: column «Ενιαία τιμή» and filter «Σε ενιαία τιμή».
 *  - Notice on the products list when a limit ended in the last 30 days.
 *
 * Every write: nonce + capability (PFM_Admin_UI::route() for the tab,
 * the product nonce of PFM_Product_Tab and edit_post for the fields).
 */

defined( 'ABSPATH' ) || exit;

final class PFM_Fixed_Admin {

	const WARN   = 'pfm_fixed_warn_';
	const FILTER = 'pfm_fixed';

	public static function init(): void {
		add_action( 'pfm_product_tab_after', array( __CLASS__, 'fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_fields' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		if ( PFM_Fixed_Price::enabled() ) {
			add_filter( 'manage_edit-product_columns', array( __CLASS__, 'column' ), 30 );
			add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column_value' ), 30, 2 );
			add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_select' ), 30 );
			add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		}
	}

	/* =====================================================================
	 * Product fields
	 * =================================================================== */

	/** @param int $pid Product id. */
	public static function fields( $pid ): void {
		$pid = (int) $pid;
		$p   = $pid ? wc_get_product( $pid ) : null;
		$rel = $p ? PFM_Fixed_Price::month( $p->get_meta( PFM_Fixed_Price::META_RELEASE, true, 'edit' ) ) : '';
		$rep = $p ? PFM_Fixed_Price::month( $p->get_meta( PFM_Fixed_Price::META_REPRINT, true, 'edit' ) ) : '';
		?>
		<div class="options_group pfm-fixed-fields">
			<p class="form-field">
				<label for="pfm_release"><?php esc_html_e( 'Μήνας κυκλοφορίας', 'product-formats' ); ?></label>
				<input type="month" class="short" id="pfm_release" name="pfm_release" value="<?php echo esc_attr( $rel ); ?>" placeholder="YYYY-MM" pattern="\d{4}-\d{2}" />
				<span class="description"><?php esc_html_e( 'Για την ενιαία τιμή βιβλίου. Κενό: από τις προπαραγγελίες ή το «Έτος έκδοσης».', 'product-formats' ); ?></span>
			</p>
			<p class="form-field">
				<label for="pfm_reprint"><?php esc_html_e( 'Ανατύπωση από', 'product-formats' ); ?></label>
				<input type="month" class="short" id="pfm_reprint" name="pfm_reprint" value="<?php echo esc_attr( $rep ); ?>" placeholder="YYYY-MM" pattern="\d{4}-\d{2}" />
			</p>
			<?php if ( $p && PFM_Fixed_Price::enabled() ) : ?>
				<p class="form-field">
					<label><?php esc_html_e( 'Ενιαία τιμή', 'product-formats' ); ?></label>
					<span><?php echo esc_html( self::state_text( PFM_Fixed_Price::info( $p ) ) ); ?></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** @param mixed $product Product being saved. */
	public static function save_fields( $product ): void {
		if ( ! $product instanceof WC_Product
			|| ! isset( $_POST[ PFM_Product_Tab::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ PFM_Product_Tab::NONCE_FIELD ] ) ), PFM_Product_Tab::NONCE )
			|| ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		foreach ( array(
			'pfm_release' => PFM_Fixed_Price::META_RELEASE,
			'pfm_reprint' => PFM_Fixed_Price::META_REPRINT,
		) as $field => $key ) {
			if ( ! isset( $_POST[ $field ] ) ) {
				continue;
			}
			$v = PFM_Fixed_Price::month( sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) );
			if ( '' === $v ) {
				$product->delete_meta_data( $key );
			} else {
				$product->update_meta_data( $key, $v );
			}
		}
		PFM_Fixed_Price::forget();

		if ( ! PFM_Fixed_Price::enabled() ) {
			return;
		}
		$items = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
		foreach ( $items as $v ) {
			$i    = PFM_Fixed_Price::info( $v );
			$sale = (string) $v->get_sale_price( 'edit' );
			if ( $v === $product && '' !== (string) ( $_POST['_sale_price'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared as a number only.
				$sale = wc_format_decimal( wc_clean( wp_unslash( (string) $_POST['_sale_price'] ) ) );
			}
			if ( null !== $i['floor'] && '' !== $sale && is_numeric( $sale ) && (float) $sale < $i['floor'] - 0.00001 ) {
				set_transient(
					self::WARN . get_current_user_id(),
					sprintf(
						/* translators: 1: sale price, 2: floor, 3: date */
						__( 'Ενιαία τιμή βιβλίου: η τιμή προσφοράς %1$s είναι κάτω από το όριο %2$s έως %3$s.', 'product-formats' ),
						wp_strip_all_tags( wc_price( (float) $sale ) ),
						wp_strip_all_tags( wc_price( (float) $i['floor'] ) ),
						$i['until']
					) . ' ' . ( PFM_Fixed_Price::get()['net'] ? __( 'Το δίχτυ ασφαλείας την κρατά στο όριο στο κατάστημα.', 'product-formats' ) : __( 'Το δίχτυ ασφαλείας είναι κλειστό: διόρθωσέ την.', 'product-formats' ) ),
					120
				);
				break;
			}
		}
	}

	/** One line: the state of a product today. */
	public static function state_text( array $i ): string {
		if ( ! $i['book'] ) {
			return __( 'Δεν μετρά ως βιβλίο.', 'product-formats' );
		}
		if ( '' === $i['release'] && '' === $i['reprint'] ) {
			return __( 'Χωρίς ημερομηνία: χωρίς όριο.', 'product-formats' );
		}
		if ( $i['active'] ) {
			return sprintf(
				/* translators: 1: largest discount in %, 2: last day */
				__( 'Έως −%1$d%% μέχρι %2$s.', 'product-formats' ),
				(int) $i['max_pct'],
				$i['until']
			) . ( null !== $i['floor'] ? ' ' . sprintf(
				/* translators: %s: floor price */
				__( 'Όριο: %s.', 'product-formats' ),
				wp_strip_all_tags( wc_price( (float) $i['floor'] ) )
			) : '' );
		}
		/* translators: %s: date */
		return sprintf( __( 'Ελεύθερη τιμή από %s.', 'product-formats' ), '' !== $i['reprint_ends'] && $i['reprint_ends'] > $i['ends'] ? $i['reprint_ends'] : $i['ends'] );
	}

	/* =====================================================================
	 * Notices
	 * =================================================================== */

	public static function notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$key  = self::WARN . get_current_user_id();
		$warn = get_transient( $key );
		if ( is_string( $warn ) && '' !== $warn ) {
			delete_transient( $key );
			echo '<div class="notice notice-warning"><p>' . esc_html( $warn ) . '</p></div>';
		}
		if ( ! PFM_Fixed_Price::enabled() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}
		$ended = PFM_Fixed_Price::recently_ended();
		if ( ! $ended ) {
			return;
		}
		$names = array_slice( wp_list_pluck( $ended, 'title' ), 0, 5 );
		echo '<div class="notice notice-info"><p>'
			. esc_html(
				sprintf(
					/* translators: 1: number of books, 2: titles */
					__( 'Έληξε η ενιαία τιμή σε βιβλία (%1$d), μπορεί πλέον μεγαλύτερη έκπτωση: %2$s', 'product-formats' ),
					count( $ended ),
					implode( ', ', $names ) . ( count( $ended ) > 5 ? ' …' : '' )
				)
			)
			. ' <a href="' . esc_url( admin_url( 'admin.php?page=' . PFM_Admin_UI::SLUG_MAIN . '&tab=fixed' ) ) . '">' . esc_html__( 'Λεπτομέρειες', 'product-formats' ) . '</a></p></div>';
	}

	/* =====================================================================
	 * Products list
	 * =================================================================== */

	/** @param mixed $cols Columns. */
	public static function column( $cols ): array {
		$cols                = is_array( $cols ) ? $cols : array();
		$cols['pfm_fixed']   = __( 'Ενιαία τιμή', 'product-formats' );
		return $cols;
	}

	/**
	 * @param mixed $col Column.
	 * @param mixed $id  Product id.
	 */
	public static function column_value( $col, $id ): void {
		if ( 'pfm_fixed' !== $col ) {
			return;
		}
		$idx = PFM_Fixed_Price::index();
		$r   = $idx[ (int) $id ] ?? null;
		if ( null === $r ) {
			echo '<span aria-hidden="true">–</span>';
			return;
		}
		if ( $r['active'] ) {
			/* translators: 1: largest discount in %, 2: last day */
			echo esc_html( sprintf( __( '−%1$d%% έως %2$s', 'product-formats' ), (int) $r['max_pct'], $r['until'] ) );
			if ( $r['below'] ) {
				echo '<br><span class="pfm-fixed-below">' . esc_html__( 'προσφορά κάτω από το όριο', 'product-formats' ) . '</span>';
			}
		} elseif ( '' === $r['release'] && '' === $r['reprint'] ) {
			echo '<span class="description">' . esc_html__( 'χωρίς ημερομηνία', 'product-formats' ) . '</span>';
		} else {
			echo '<span class="description">' . esc_html__( 'ελεύθερη', 'product-formats' ) . '</span>';
		}
	}

	/** @param mixed $post_type Post type of the list. */
	public static function filter_select( $post_type = '' ): void {
		if ( 'product' !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter, read only.
		$cur  = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		$opts = array(
			''       => __( 'Ενιαία τιμή: όλα', 'product-formats' ),
			'window' => __( 'Σε ενιαία τιμή', 'product-formats' ),
			'nodate' => __( 'Βιβλία χωρίς ημερομηνία', 'product-formats' ),
			'below'  => __( 'Προσφορά κάτω από το όριο', 'product-formats' ),
		);
		echo '<select name="' . esc_attr( self::FILTER ) . '">';
		foreach ( $opts as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
	}

	/** @param mixed $q Query. */
	public static function filter_query( $q ): void {
		if ( ! $q instanceof WP_Query || ! $q->is_main_query() || ! is_admin() || 'product' !== $q->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter, read only.
		$f = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		if ( ! in_array( $f, array( 'window', 'nodate', 'below' ), true ) ) {
			return;
		}
		$ids = array();
		foreach ( PFM_Fixed_Price::index() as $r ) {
			if ( ( 'window' === $f && $r['active'] ) || ( 'nodate' === $f && '' === $r['release'] && '' === $r['reprint'] ) || ( 'below' === $f && $r['active'] && $r['below'] ) ) {
				$ids[] = (int) $r['id'];
			}
		}
		$q->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/* =====================================================================
	 * Tab «Ενιαία τιμή»
	 * =================================================================== */

	/** @return array Messages. */
	public static function handle( string $action ): array {
		if ( 'save_fixed' !== $action ) {
			return array( self::msg( 'error', __( 'Άγνωστη ενέργεια.', 'product-formats' ) ) );
		}
		$was = PFM_Fixed_Price::get();
		PFM_Fixed_Price::save(
			array(
				'enabled'        => '1' === self::post( 'pfm_fx_enabled' ),
				'net'            => '1' === self::post( 'pfm_fx_net' ),
				'max_pct'        => self::post( 'pfm_fx_max_pct' ),
				'months'         => self::post( 'pfm_fx_months' ),
				'reprint_pct'    => self::post( 'pfm_fx_reprint_pct' ),
				'reprint_months' => self::post( 'pfm_fx_reprint_months' ),
				'year_jan'       => '1' === self::post( 'pfm_fx_year_jan' ),
				'mode'           => self::post( 'pfm_fx_mode' ),
				'formats'        => array_values( array_intersect( array_map( 'strval', self::post_array( 'pfm_fx_formats' ) ), array_keys( PFM_Settings::enabled_formats() ) ) ),
				'book_cats'      => self::post_array( 'pfm_fx_book_cats' ),
				'exclude_cats'   => self::post_array( 'pfm_fx_exclude_cats' ),
				'free_copies'    => '1' === self::post( 'pfm_fx_free_copies' ),
			)
		);
		Noxpress_Core::purge_page_cache();
		$now  = PFM_Fixed_Price::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις της ενιαίας τιμής αποθηκεύτηκαν.', 'product-formats' ) ) );
		if ( $now['enabled'] && 'cats' === $now['mode'] && ! $now['book_cats'] ) {
			$msgs[] = self::msg( 'warning', __( 'Διάλεξε τις κατηγορίες βιβλίων: χωρίς αυτές κανένα προϊόν δεν μετρά ως βιβλίο.', 'product-formats' ) );
		}
		if ( $now['enabled'] && ! $was['enabled'] ) {
			$msgs[] = self::msg( 'info', __( 'Η ενιαία τιμή είναι ενεργή. Δες παρακάτω τα βιβλία χωρίς ημερομηνία και τις προσφορές που τα αγγίζουν.', 'product-formats' ) );
		}
		return $msgs;
	}

	private static function msg( string $type, string $text ): array {
		return array(
			'type' => $type,
			'text' => $text,
		);
	}

	private static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in PFM_Admin_UI::route().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	private static function post_array( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified in PFM_Admin_UI::route(), sanitized by PFM_Fixed_Price::sanitize().
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
	}

	/** Checkbox list of product categories. */
	private static function cats( string $name, array $checked ): void {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => 500,
			)
		);
		echo '<div class="pfm-fixed-cats">';
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . (int) $t->term_id . '"' . checked( in_array( (int) $t->term_id, $checked, true ), true, false ) . '> ' . esc_html( $t->name ) . '</label> ';
		}
		echo '</div>';
	}

	private static function source_label( string $src ): string {
		$l = array(
			'field'    => __( 'πεδίο', 'product-formats' ),
			'preorder' => __( 'προπαραγγελία', 'product-formats' ),
			'year'     => __( 'έτος (Ιανουάριος)', 'product-formats' ),
			'feed'     => __( 'κατάλογος (Book Feed)', 'product-formats' ),
		);
		return $l[ $src ] ?? '';
	}

	public static function render( callable $nonce_field ): void {
		$s    = PFM_Fixed_Price::get();
		$base = admin_url( 'admin.php?page=' . PFM_Admin_UI::SLUG_MAIN . '&tab=fixed' );
		?>
		<h2 class="pfm-h2"><?php esc_html_e( 'Ενιαία τιμή βιβλίου', 'product-formats' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Ένα βιβλίο δεν πωλείται κάτω από ένα ποσοστό της τιμής του εκδότη (κανονική τιμή) για ορισμένους μήνες από τον μήνα κυκλοφορίας. Προεπιλογή: Ελλάδα, ν. 4549/2018 (έως −10% για 18 μήνες, ανατύπωση έως −20% για 12 μήνες). Ο έλεγχος βοηθά, δεν είναι νομική συμβουλή.', 'product-formats' ); ?></p>
		<form method="post" action="<?php echo esc_url( $base ); ?>" class="pfm-zone">
			<?php $nonce_field(); ?>
			<input type="hidden" name="pfm_action" value="save_fixed">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Κατάσταση', 'product-formats' ); ?></th>
					<td>
						<p><label><input type="checkbox" name="pfm_fx_enabled" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Ενεργή ενιαία τιμή (στήλη, φίλτρο, προειδοποιήσεις, σήματα στον Πίνακα του orOS)', 'product-formats' ); ?></label></p>
						<p><label><input type="checkbox" name="pfm_fx_net" value="1" <?php checked( $s['net'] ); ?>> <?php esc_html_e( 'Δίχτυ ασφαλείας: στο κατάστημα και στο καλάθι η τιμή ενός βιβλίου στο παράθυρο δεν πέφτει κάτω από το όριο (προσφορές, πακέτα, κανόνες έκπτωσης, κουπόνια)', 'product-formats' ); ?></label></p>
						<p class="description"><?php esc_html_e( 'Εκτός ορίου: λογαριασμοί χονδρικής (Trade Accounts), δωροκάρτες (είναι πληρωμή), όσα δεν είναι βιβλία μέσα σε πακέτο, παραγγελίες που φτιάχνεις με το χέρι.', 'product-formats' ); ?></p>
						<p><label><input type="checkbox" name="pfm_fx_free_copies" value="1" <?php checked( $s['free_copies'] ); ?>> <?php esc_html_e( 'Κουπόνι 100% (δωρεάν αντίτυπα) μένει ολόκληρο', 'product-formats' ); ?></label></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Κανόνας', 'product-formats' ); ?></th>
					<td>
						<p>
							<?php esc_html_e( 'Μέγιστη έκπτωση', 'product-formats' ); ?>
							<input type="number" min="0" max="90" step="1" class="small-text" name="pfm_fx_max_pct" value="<?php echo (int) $s['max_pct']; ?>">%
							<?php esc_html_e( 'για', 'product-formats' ); ?>
							<input type="number" min="1" max="120" step="1" class="small-text" name="pfm_fx_months" value="<?php echo (int) $s['months']; ?>">
							<?php esc_html_e( 'μήνες από τον μήνα κυκλοφορίας', 'product-formats' ); ?>
						</p>
						<p>
							<?php esc_html_e( 'Ανατύπωση: μέγιστη έκπτωση', 'product-formats' ); ?>
							<input type="number" min="0" max="90" step="1" class="small-text" name="pfm_fx_reprint_pct" value="<?php echo (int) $s['reprint_pct']; ?>">%
							<?php esc_html_e( 'για', 'product-formats' ); ?>
							<input type="number" min="0" max="120" step="1" class="small-text" name="pfm_fx_reprint_months" value="<?php echo (int) $s['reprint_months']; ?>">
							<?php esc_html_e( 'μήνες (0 = χωρίς κανόνα ανατύπωσης)', 'product-formats' ); ?>
						</p>
						<p><label><input type="checkbox" name="pfm_fx_year_jan" value="1" <?php checked( $s['year_jan'] ); ?>> <?php esc_html_e( 'Χωρίς μήνα, μόνο με «Έτος έκδοσης»: μετρά από τον Ιανουάριο του έτους', 'product-formats' ); ?></label></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ποια είναι βιβλία', 'product-formats' ); ?></th>
					<td>
						<p><label><input type="radio" name="pfm_fx_mode" value="auto" <?php checked( $s['mode'], 'auto' ); ?>> <?php esc_html_e( 'Όσα έχουν ISBN-13 (πεδίο GTIN) ή μία από τις μορφές:', 'product-formats' ); ?></label>
							<?php foreach ( PFM_Settings::enabled_formats() as $key => $f ) : ?>
								<label class="pfm-book-row"><input type="checkbox" name="pfm_fx_formats[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $s['formats'], true ) ); ?>> <?php echo esc_html( PFM_Settings::label( $key ) ); ?></label>
							<?php endforeach; ?>
						</p>
						<p><label><input type="radio" name="pfm_fx_mode" value="cats" <?php checked( $s['mode'], 'cats' ); ?>> <?php esc_html_e( 'Όσα είναι σε αυτές τις κατηγορίες (και στις υποκατηγορίες τους):', 'product-formats' ); ?></label></p>
						<?php self::cats( 'pfm_fx_book_cats', $s['book_cats'] ); ?>
						<p><strong><?php esc_html_e( 'Εκτός (π.χ. περιοδικά):', 'product-formats' ); ?></strong></p>
						<?php self::cats( 'pfm_fx_exclude_cats', $s['exclude_cats'] ); ?>
					</td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση', 'product-formats' ); ?></button></p>
		</form>
		<?php
		if ( ! $s['enabled'] ) {
			return;
		}
		$idx    = PFM_Fixed_Price::index();
		$active = array_filter(
			$idx,
			static function ( $r ) {
				return $r['active'];
			}
		);
		uasort(
			$active,
			static function ( $a, $b ) {
				return strcmp( $a['until'], $b['until'] );
			}
		);
		$nodate = array_filter(
			$idx,
			static function ( $r ) {
				return '' === $r['release'] && '' === $r['reprint'];
			}
		);
		$offers = PFM_Fixed_Price::offers();
		$ended  = PFM_Fixed_Price::recently_ended();
		?>
		<h2 class="pfm-h2"><?php esc_html_e( 'Προσφορές που αγγίζουν βιβλία σε ενιαία τιμή', 'product-formats' ); ?></h2>
		<?php if ( ! $offers ) : ?>
			<p><?php esc_html_e( 'Καμία.', 'product-formats' ); ?></p>
		<?php else : ?>
			<table class="widefat striped pfm-table">
				<thead><tr><th><?php esc_html_e( 'Από', 'product-formats' ); ?></th><th><?php esc_html_e( 'Τι', 'product-formats' ); ?></th><th><?php esc_html_e( 'Γιατί', 'product-formats' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $offers as $o ) : ?>
					<tr>
						<td><?php echo esc_html( $o['source'] ); ?></td>
						<td><?php echo '' !== $o['link'] ? '<a href="' . esc_url( $o['link'] ) . '">' . esc_html( $o['title'] ) . '</a>' : esc_html( $o['title'] ); ?></td>
						<td><?php echo esc_html( $o['why'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $ended ) : ?>
			<h2 class="pfm-h2"><?php esc_html_e( 'Έληξε η ενιαία τιμή (τελευταίες 30 ημέρες)', 'product-formats' ); ?></h2>
			<ul>
				<?php foreach ( $ended as $r ) : ?>
					<li><a href="<?php echo esc_url( (string) get_edit_post_link( $r['id'] ) ); ?>"><?php echo esc_html( $r['title'] ); ?></a> · <?php echo esc_html( $r['ended'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<h2 class="pfm-h2">
			<?php
			/* translators: %d: number of books */
			echo esc_html( sprintf( __( 'Βιβλία σε ενιαία τιμή σήμερα (%d)', 'product-formats' ), count( $active ) ) );
			?>
		</h2>
		<?php self::books_table( array_slice( $active, 0, 300, true ), true ); ?>

		<h2 class="pfm-h2">
			<?php
			/* translators: %d: number of books */
			echo esc_html( sprintf( __( 'Βιβλία χωρίς ημερομηνία (%d)', 'product-formats' ), count( $nodate ) ) );
			?>
		</h2>
		<p class="description"><?php esc_html_e( 'Χωρίς μήνα κυκλοφορίας, προπαραγγελία ή έτος έκδοσης, το βιβλίο δεν περιορίζεται. Συμπλήρωσε τον μήνα στην καρτέλα «Μορφές» του προϊόντος ή μαζικά με το ability product-formats/fixed-price-set.', 'product-formats' ); ?></p>
		<?php self::books_table( array_slice( $nodate, 0, 300, true ), false ); ?>
		<?php
	}

	private static function books_table( array $rows, bool $limits ): void {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Κανένα.', 'product-formats' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped pfm-table">
			<thead><tr>
				<th><?php esc_html_e( 'Βιβλίο', 'product-formats' ); ?></th>
				<th>ISBN</th>
				<?php if ( $limits ) : ?>
					<th><?php esc_html_e( 'Κυκλοφορία', 'product-formats' ); ?></th>
					<th><?php esc_html_e( 'Όριο', 'product-formats' ); ?></th>
					<th><?php esc_html_e( 'Έως', 'product-formats' ); ?></th>
				<?php endif; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $r ) : ?>
				<tr>
					<td>
						<a href="<?php echo esc_url( (string) get_edit_post_link( $r['id'] ) ); ?>"><?php echo esc_html( $r['title'] ); ?></a>
						<?php if ( $limits && $r['below'] ) : ?>
							<br><span class="pfm-fixed-below"><?php esc_html_e( 'προσφορά κάτω από το όριο', 'product-formats' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $r['isbn'] ); ?></td>
					<?php if ( $limits ) : ?>
						<td><?php echo esc_html( 'reprint' === $r['kind'] ? $r['reprint'] . ' · ' . __( 'ανατύπωση', 'product-formats' ) : $r['release'] . ' · ' . self::source_label( $r['source'] ) ); ?></td>
						<td><?php echo esc_html( '−' . (int) $r['max_pct'] . '%' . ( null !== $r['floor'] ? ' · ' . wp_strip_all_tags( wc_price( (float) $r['floor'] ) ) : '' ) ); ?></td>
						<td><?php echo esc_html( $r['until'] ); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
