<?php
/**
 * SHN_Admin_UI — menu, settings page, PRG routes, backup (Bible §3–§8, §11).
 *
 * One page, submenu «Αποστολή» of the shared "Noxpress" menu (admin_menu
 * priority 90), slug shn-settings, with tabs:
 *  - free      free-shipping bar: mode, threshold source, zones, places,
 *              look, texts
 *  - delivery  delivery time: mode, product-page zone, transit days per
 *              method, preparation, cut-off, working days, holidays, look,
 *              texts; "add Greek public holidays"
 *  - parcels   carts in several packages (1.1.0): partner signals, parcel
 *              names, notice, partner rate labels, order list, product hint
 *  - rules     shipping rules (1.5.0): partner products, flat fee, large
 *              fee, tax, categories that count toward free shipping
 *  - tracking  tracking numbers (1.6.0): mode, carriers and their tracking
 *              pages, carrier per shipping method, BOX NOW, warning, note,
 *              My account, texts
 *  - courier   «Courier (Excel)» (1.7.0): mode, carrier, cash on delivery,
 *              comments; when on, the open orders to export as .xlsx and
 *              the voucher numbers back (file or pasted rows)
 *  - courier_api «Courier (API)» (1.8.0): mode, carrier, address of the
 *              courier's web service (manage_options), plain-http
 *              confirmation, live and test codes and passwords (sealed,
 *              never shown), defaults; «check connection»
 *  - preview   what a cart of X in zone Y shows; the estimate of a product
 *              with today's dates (read-only GET)
 *  - tools     settings export / import, shortcodes and blocks
 *
 * Every state change: POST on admin_init, slug + nonce + capability,
 * strict validation (SHN_Settings::sanitize), PRG with the message in the
 * transient shn_aui_msg_{uid}. Export: privileged GET (slug + nonce +
 * capability).
 */

defined( 'ABSPATH' ) || exit;

final class SHN_Admin_UI {

	const CAP         = 'manage_woocommerce';
	const SLUG_MENU   = 'noxpress';
	const SLUG        = 'shn-settings';
	const NONCE       = 'shn_admin';
	const NONCE_FIELD = 'shn_nonce';
	const NONCE_BAK   = 'shn_backup';
	const MAX_IMPORT  = 262144;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 90 );
		add_action( 'admin_init', array( __CLASS__, 'route' ) );
		add_action( 'admin_init', array( __CLASS__, 'route_export' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SHN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Tab slug => label msgid. */
	private static function tabs(): array {
		return array(
			'free'     => __( 'Δωρεάν αποστολή', 'shipping-notes' ),
			'delivery' => __( 'Χρόνος παράδοσης', 'shipping-notes' ),
			'parcels'  => __( 'Δέματα', 'shipping-notes' ),
			'rules'    => __( 'Κανόνες αποστολής', 'shipping-notes' ),
			'tracking' => __( 'Παρακολούθηση', 'shipping-notes' ),
			'courier'  => __( 'Courier (Excel)', 'shipping-notes' ),
			'courier_api' => __( 'Courier (API)', 'shipping-notes' ),
			'preview'  => __( 'Προεπισκόπηση', 'shipping-notes' ),
			'tools'    => __( 'Εργαλεία', 'shipping-notes' ),
		);
	}

	/* =====================================================================
	 * Menu + assets
	 * =================================================================== */

	public static function admin_menu(): void {
		// The shared top-level "Noxpress" is created by Noxpress Core
		// (priority 5, Bible §16): a submenu only here.
		add_submenu_page(
			self::SLUG_MENU,
			__( 'Shipping Notes', 'shipping-notes' ),
			__( 'Αποστολή', 'shipping-notes' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Ρυθμίσεις', 'shipping-notes' ) . '</a>'
		);
		return $links;
	}

	private static function current_page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	}

	/** A sanitized GET parameter (read-only routing). */
	private static function q( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : '';
	}

	private static function current_tab(): string {
		$tab = sanitize_key( self::q( 'tab' ) );
		return isset( self::tabs()[ $tab ] ) ? $tab : 'free';
	}

	public static function assets(): void {
		if ( self::SLUG !== self::current_page() ) {
			return;
		}
		wp_enqueue_style( 'shn-admin', SHN_URL . 'assets/admin.css', array(), SHN_VERSION );
		if ( 'preview' === self::current_tab() ) {
			wp_enqueue_style( 'shn-front', SHN_URL . 'assets/front.css', array(), SHN_VERSION );
		}
	}

	/* =====================================================================
	 * Page
	 * =================================================================== */

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'shipping-notes' ) );
		}
		$tab = self::current_tab();
		?>
		<div class="wrap shn-wrap">
			<h1><?php esc_html_e( 'Shipping Notes', 'shipping-notes' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Δύο μηνύματα για τον πελάτη: πόσα απομένουν για δωρεάν αποστολή, και σε πόσες εργάσιμες φτάνει ένα προϊόν.', 'shipping-notes' ); ?></p>

			<?php self::print_notices( self::take_msgs() ); ?>

			<nav class="nav-tab-wrapper shn-tabs">
				<?php
				foreach ( self::tabs() as $slug => $label ) {
					printf(
						'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
						esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $slug ) ),
						$slug === $tab ? ' nav-tab-active' : '',
						esc_html( $label )
					);
				}
				?>
			</nav>

			<?php
			switch ( $tab ) {
				case 'delivery':
					self::render_delivery();
					break;
				case 'parcels':
					self::render_parcels();
					break;
				case 'rules':
					self::render_rules();
					break;
				case 'tracking':
					self::render_tracking();
					break;
				case 'courier':
					self::render_courier();
					break;
				case 'courier_api':
					self::render_courier_api();
					break;
				case 'preview':
					self::render_preview();
					break;
				case 'tools':
					self::render_tools();
					break;
				default:
					self::render_free();
			}
			self::footer();
			?>
		</div>
		<?php
	}

	/** Mode radios (off / test / live). */
	private static function mode_field( string $name, string $value ): void {
		$opts = array(
			'off'  => __( 'Ανενεργό', 'shipping-notes' ),
			'test' => __( 'Λειτουργία δοκιμής: φαίνεται μόνο στους διαχειριστές του καταστήματος', 'shipping-notes' ),
			'live' => __( 'Ενεργό για όλους', 'shipping-notes' ),
		);
		foreach ( $opts as $k => $label ) {
			echo '<label class="shn-check"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $k ) . '" ' . checked( $value, $k, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Έκτακτη απενεργοποίηση χωρίς πρόσβαση στο admin: πρόσθεσε στο wp-config.php τη γραμμή', 'shipping-notes' ) . ' <code>define( \'SHN_DISABLE\', true );</code></p>';
	}

	private static function checkbox( string $name, bool $on, string $label ): void {
		echo '<label class="shn-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	/** Language of the visitor texts (shared by both tabs). */
	private static function lang_field( string $value ): void {
		echo '<p class="shn-field"><span>' . esc_html__( 'Γλώσσα κειμένων', 'shipping-notes' ) . '</span><select name="shn_lang">';
		foreach ( array(
			'auto' => __( 'Αυτόματα (γλώσσα του site)', 'shipping-notes' ),
			'el'   => __( 'Ελληνικά', 'shipping-notes' ),
			'en'   => __( 'English', 'shipping-notes' ),
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $value, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Table of { el, en } visitor texts.
	 *
	 * @param array $rows Text key => label.
	 */
	private static function texts_table( array $s, array $rows ): void {
		echo '<table class="widefat striped shn-table shn-texts"><thead><tr><th>' . esc_html__( 'Κείμενο', 'shipping-notes' ) . '</th><th>' . esc_html__( 'Ελληνικά', 'shipping-notes' ) . '</th><th>' . esc_html__( 'English', 'shipping-notes' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $key => $label ) {
			$len = SHN_Settings::TEXTS[ $key ];
			echo '<tr><td>' . esc_html( $label ) . '</td>';
			foreach ( array( 'el', 'en' ) as $l ) {
				echo '<td><input type="text" name="shn_t[' . esc_attr( $key ) . '][' . esc_attr( $l ) . ']" value="' . esc_attr( $s[ $key ][ $l ] ) . '" maxlength="' . (int) $len . '" /></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description shn-mt-8">' . esc_html__( 'Κενό ελληνικό κείμενο = το αρχικό. Κενό αγγλικό = δείχνει το ελληνικό.', 'shipping-notes' ) . '</p>';
	}

	/** One-line summary of a zone's free_shipping methods in WooCommerce. */
	private static function zone_free_summary( $zone ): string {
		$parts = array();
		foreach ( $zone->get_shipping_methods( false ) as $m ) {
			if ( ! $m instanceof WC_Shipping_Free_Shipping ) {
				continue;
			}
			$req = (string) $m->requires;
			switch ( $req ) {
				case 'min_amount':
					$t = sprintf( /* translators: %s: amount */ __( 'από %s', 'shipping-notes' ), wp_strip_all_tags( wc_price( (float) $m->min_amount ) ) );
					break;
				case 'either':
					$t = sprintf( /* translators: %s: amount */ __( 'από %s ή με κουπόνι', 'shipping-notes' ), wp_strip_all_tags( wc_price( (float) $m->min_amount ) ) );
					break;
				case 'both':
					$t = sprintf( /* translators: %s: amount */ __( 'από %s και με κουπόνι', 'shipping-notes' ), wp_strip_all_tags( wc_price( (float) $m->min_amount ) ) );
					break;
				case 'coupon':
					$t = __( 'μόνο με κουπόνι', 'shipping-notes' );
					break;
				default:
					$t = __( 'πάντα δωρεάν', 'shipping-notes' );
			}
			if ( 'yes' === $m->ignore_discounts && in_array( $req, array( 'min_amount', 'either', 'both' ), true ) ) {
				$t .= ' · ' . __( 'πριν από τις εκπτώσεις κουπονιών', 'shipping-notes' );
			}
			if ( 'yes' !== $m->enabled ) {
				$t .= ' · ' . __( 'ανενεργή', 'shipping-notes' );
			}
			$parts[] = $t;
		}
		return $parts ? implode( '; ', $parts ) : '—';
	}

	private static function zone_name( $zone ): string {
		return 0 === (int) $zone->get_id() ? __( 'Περιοχές που δεν καλύπτονται από άλλες ζώνες', 'shipping-notes' ) : (string) $zone->get_zone_name();
	}

	/* ---------------------------------------------------------------------
	 * Tab: free shipping
	 * ------------------------------------------------------------------- */

	private static function render_free(): void {
		$s     = SHN_Settings::get();
		$zones = SHN_Threshold::zones();
		?>
		<form method="post">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_free" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone"><?php self::mode_field( 'shn_fs_mode', $s['fs_mode'] ); ?></div>

			<h2 class="shn-h2"><?php esc_html_e( 'Όριο δωρεάν αποστολής', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<label class="shn-check"><input type="radio" name="shn_fs_source" value="auto" <?php checked( $s['fs_source'], 'auto' ); ?> /> <?php esc_html_e( 'Αυτόματα από τις ζώνες αποστολής του WooCommerce (μέθοδος «Δωρεάν αποστολή», ελάχιστο ποσό)', 'shipping-notes' ); ?></label>
				<label class="shn-check"><input type="radio" name="shn_fs_source" value="zones" <?php checked( $s['fs_source'], 'zones' ); ?> /> <?php esc_html_e( 'Αυτόματα, με δικό μου ποσό για τις ζώνες χωρίς «Δωρεάν αποστολή»', 'shipping-notes' ); ?></label>
				<label class="shn-check"><input type="radio" name="shn_fs_source" value="fixed" <?php checked( $s['fs_source'], 'fixed' ); ?> /> <?php esc_html_e( 'Σταθερό ποσό για όλο το site:', 'shipping-notes' ); ?>
					<input type="text" class="shn-num" name="shn_fs_fixed" value="<?php echo esc_attr( $s['fs_fixed'] > 0 ? wc_format_localized_price( (string) $s['fs_fixed'] ) : '' ); ?>" inputmode="decimal" /> <?php echo esc_html( get_woocommerce_currency_symbol() ); ?></label>
				<p class="description"><?php esc_html_e( 'Το ποσό που μετράει υπολογίζεται όπως στο WooCommerce: με ή χωρίς ΦΠΑ όπως δείχνει τις τιμές το καλάθι, μετά τις εκπτώσεις κουπονιών (εκτός αν η μέθοδος λέει «πριν από τις εκπτώσεις»). Με δικό σου ποσό, το μήνυμα μπορεί να διαφωνεί με το πραγματικό κόστος στο ταμείο.', 'shipping-notes' ); ?></p>

				<table class="widefat striped shn-table shn-mt-8">
					<thead><tr>
						<th><?php esc_html_e( 'Ζώνη', 'shipping-notes' ); ?></th>
						<th><?php esc_html_e( 'Δωρεάν αποστολή στο WooCommerce', 'shipping-notes' ); ?></th>
						<th><?php esc_html_e( 'Δικό μου ποσό', 'shipping-notes' ); ?></th>
						<th><?php esc_html_e( 'Ισχύει τώρα', 'shipping-notes' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( $zones as $zid => $zone ) {
						$rule = SHN_Threshold::rule( $zone );
						$now  = null === $rule ? __( 'τίποτα (δεν εμφανίζεται)', 'shipping-notes' ) : ( $rule['threshold'] > 0 ? wp_strip_all_tags( wc_price( $rule['threshold'] ) ) : __( 'μόνο «κερδίσατε»', 'shipping-notes' ) );
						$warn = false;
						if ( null !== $rule && 'auto' !== $s['fs_source'] ) {
							foreach ( $zone->get_shipping_methods( true ) as $m ) {
								if ( $m instanceof WC_Shipping_Free_Shipping && (float) $m->min_amount > 0 && abs( (float) $m->min_amount - $rule['threshold'] ) > 0.001 ) {
									$warn = true;
								}
							}
						}
						echo '<tr><td class="shn-zone-name"><a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . (int) $zid ) ) . '">' . esc_html( self::zone_name( $zone ) ) . '</a></td>';
						echo '<td>' . esc_html( self::zone_free_summary( $zone ) ) . '</td>';
						echo '<td><input type="text" class="shn-num" name="shn_fs_zones[' . (int) $zid . ']" value="' . esc_attr( isset( $s['fs_zones'][ $zid ] ) ? wc_format_localized_price( (string) $s['fs_zones'][ $zid ] ) : '' ) . '" inputmode="decimal" /></td>';
						echo '<td' . ( $warn ? ' class="shn-warn"' : '' ) . '>' . esc_html( $now ) . ( $warn ? ' · ' . esc_html__( 'διαφέρει από το WooCommerce', 'shipping-notes' ) : '' ) . '</td></tr>';
					}
					?>
					</tbody>
				</table>
				<p class="description shn-mt-8"><?php esc_html_e( 'Το «Δικό μου ποσό» ισχύει μόνο με την επιλογή «με δικό μου ποσό» και μόνο σε ζώνες χωρίς ενεργή «Δωρεάν αποστολή». Με «μόνο με κουπόνι» δεν υπάρχει ποσό· με «ποσό και κουπόνι» η μπάρα φαίνεται μόλις μπει το κουπόνι.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Πού εμφανίζεται', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<label class="shn-check"><input type="checkbox" name="shn_fs_cart" value="1" <?php checked( $s['fs_cart'] ); ?> /> <?php esc_html_e( 'Καλάθι (κλασικό)', 'shipping-notes' ); ?>
					<select name="shn_fs_cart_pos">
						<option value="totals" <?php selected( $s['fs_cart_pos'], 'totals' ); ?>><?php esc_html_e( 'πάνω από τα σύνολα', 'shipping-notes' ); ?></option>
						<option value="table" <?php selected( $s['fs_cart_pos'], 'table' ); ?>><?php esc_html_e( 'πάνω από τα προϊόντα', 'shipping-notes' ); ?></option>
					</select>
				</label>
				<?php
				self::checkbox( 'shn_fs_minicart', $s['fs_minicart'], __( 'Mini-cart (widget και καλάθι στο header του θέματος)', 'shipping-notes' ) );
				self::checkbox( 'shn_fs_checkout', $s['fs_checkout'], __( 'Ταμείο (κλασικό)', 'shipping-notes' ) );
				self::checkbox( 'shn_fs_block_cart', $s['fs_block_cart'], __( 'Μπλοκ «Καλάθι»', 'shipping-notes' ) );
				self::checkbox( 'shn_fs_block_checkout', $s['fs_block_checkout'], __( 'Μπλοκ «Ταμείο»', 'shipping-notes' ) );
				self::checkbox( 'shn_fs_product', $s['fs_product'], __( 'Σελίδα προϊόντος: μια γραμμή κάτω από το κουμπί «Προσθήκη στο καλάθι», π.χ. «Με αυτό στο καλάθι η αποστολή είναι δωρεάν.»', 'shipping-notes' ) );
				?>
				<p class="description"><?php esc_html_e( 'Η γραμμή φαίνεται πάντα: λογαριάζει το καλάθι του επισκέπτη μαζί με το προϊόν (για προϊόν με παραλλαγές, τη χαμηλότερη τιμή του). Δεν φαίνεται σε ψηφιακά προϊόντα.', 'shipping-notes' ); ?></p>
				<p class="description"><?php esc_html_e( 'Οπουδήποτε αλλού: το shortcode [nox_free_shipping] ή το μπλοκ «Δωρεάν αποστολή (Shipping Notes)». Στο μπλοκ Mini-Cart των block themes, βάλε το μπλοκ μας στο template part «Mini-Cart» από τον Site Editor.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Εμφάνιση', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::checkbox( 'shn_fs_bar', $s['fs_bar'], __( 'Μπάρα προόδου κάτω από το κείμενο', 'shipping-notes' ) );
				self::checkbox( 'shn_fs_show_empty', $s['fs_show_empty'], __( 'Μήνυμα και με άδειο καλάθι', 'shipping-notes' ) );
				self::checkbox( 'shn_fs_show_won', $s['fs_show_won'], __( 'Μήνυμα όταν κερδίζει δωρεάν αποστολή', 'shipping-notes' ) );
				?>
				<p class="shn-field"><span><?php esc_html_e( 'Χρώμα μπάρας', 'shipping-notes' ); ?></span>
					<input type="text" class="shn-color" name="shn_fs_color" value="<?php echo esc_attr( $s['fs_color'] ); ?>" placeholder="#6d4aff" maxlength="7" />
					<span class="shn-hint"><?php esc_html_e( 'Κενό = το χρώμα του κειμένου του θέματος.', 'shipping-notes' ); ?></span>
				</p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Προτάσεις προϊόντων', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php self::checkbox( 'shn_fs_sg', $s['fs_sg'], __( 'Προτάσεις κάτω από τη μπάρα όσο λείπει ποσό (μόνο στο καλάθι)', 'shipping-notes' ) ); ?>
				<p class="shn-field"><span><?php esc_html_e( 'IDs προϊόντων', 'shipping-notes' ); ?></span>
					<input type="text" name="shn_fs_sg_ids" value="<?php echo esc_attr( implode( ', ', $s['fs_sg_ids'] ) ); ?>" placeholder="85761, 84834, 79437" class="regular-text" />
					<span class="shn-hint"><?php esc_html_e( 'Χωρισμένα με κόμμα, με τη σειρά που προτιμάς (έως 20). Πρώτα δείχνονται όσα καλύπτουν το ποσό που λείπει, από το φθηνότερο. Παραλείπονται όσα είναι ήδη στο καλάθι ή εξαντλημένα.', 'shipping-notes' ); ?></span>
				</p>
				<p class="shn-field"><span><?php esc_html_e( 'Πόσες προτάσεις', 'shipping-notes' ); ?></span>
					<input type="number" name="shn_fs_sg_max" value="<?php echo (int) $s['fs_sg_max']; ?>" min="1" max="6" step="1" class="small-text" />
				</p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Κείμενα', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::lang_field( $s['lang'] );
				self::texts_table(
					$s,
					array(
						'fs_t_empty' => __( 'Άδειο καλάθι', 'shipping-notes' ),
						'fs_t_left'  => __( 'Απομένει ποσό', 'shipping-notes' ),
						'fs_t_won'      => __( 'Κερδίσατε', 'shipping-notes' ),
						'fs_t_sg_title' => __( 'Τίτλος προτάσεων', 'shipping-notes' ),
						'fs_t_sg_add'   => __( 'Κουμπί προσθήκης', 'shipping-notes' ),
						'fs_t_p_left'   => __( 'Σελίδα προϊόντος: απομένει ποσό', 'shipping-notes' ),
						'fs_t_p_won'    => __( 'Σελίδα προϊόντος: δωρεάν', 'shipping-notes' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Placeholders: {threshold} όριο, {remaining} ποσό που απομένει, {total} ποσό που μετράει, {percent} ποσοστό. Στη σελίδα προϊόντος και {price} η τιμή του προϊόντος.', 'shipping-notes' ); ?></p>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: delivery time
	 * ------------------------------------------------------------------- */

	/** Short weekday names in the admin language, ISO keys 1 (Mon) – 7 (Sun). */
	private static function weekdays(): array {
		return array(
			1 => __( 'Δευ', 'shipping-notes' ),
			2 => __( 'Τρί', 'shipping-notes' ),
			3 => __( 'Τετ', 'shipping-notes' ),
			4 => __( 'Πέμ', 'shipping-notes' ),
			5 => __( 'Παρ', 'shipping-notes' ),
			6 => __( 'Σάβ', 'shipping-notes' ),
			7 => __( 'Κυρ', 'shipping-notes' ),
		);
	}

	/** "Τρί 13/10" in the store timezone, weekday in the admin language. */
	private static function short_date( DateTimeInterface $d, string $fmt = 'j/n' ): string {
		$days = self::weekdays();
		$ts   = $d->getTimestamp();
		return $days[ (int) wp_date( 'N', $ts, wp_timezone() ) ] . ' ' . wp_date( $fmt, $ts, wp_timezone() );
	}

	private static function render_delivery(): void {
		$s     = SHN_Settings::get();
		$zones = SHN_Threshold::zones();
		$base  = SHN_Threshold::base_zone();
		$days  = self::weekdays();
		?>
		<form method="post">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_delivery" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone"><?php self::mode_field( 'shn_dl_mode', $s['dl_mode'] ); ?></div>

			<h2 class="shn-h2"><?php esc_html_e( 'Χρόνος μεταφοράς ανά μέθοδο αποστολής', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="shn-field"><span><?php esc_html_e( 'Ζώνη στη σελίδα προϊόντος', 'shipping-notes' ); ?></span>
					<select name="shn_dl_zone">
						<option value="-1" <?php selected( $s['dl_zone'], -1 ); ?>><?php echo esc_html( sprintf( /* translators: %s: zone name */ __( 'Η ζώνη της διεύθυνσης του καταστήματος (%s)', 'shipping-notes' ), self::zone_name( $base ) ) ); ?></option>
						<?php
						foreach ( $zones as $zid => $zone ) {
							echo '<option value="' . (int) $zid . '" ' . selected( $s['dl_zone'], (int) $zid, false ) . '>' . esc_html( self::zone_name( $zone ) ) . '</option>';
						}
						?>
					</select>
				</p>
				<p class="description"><?php esc_html_e( 'Μία ζώνη για όλους τους επισκέπτες, ώστε η page cache να δείχνει πάντα σωστό κείμενο.', 'shipping-notes' ); ?></p>

				<table class="widefat striped shn-table shn-mt-8">
					<thead><tr>
						<th><?php esc_html_e( 'Ζώνη', 'shipping-notes' ); ?></th>
						<th><?php esc_html_e( 'Μέθοδος', 'shipping-notes' ); ?></th>
						<th><?php esc_html_e( 'Εργάσιμες (από – έως)', 'shipping-notes' ); ?></th>
						<th><?php esc_html_e( 'Παραδίδει Σάββατο', 'shipping-notes' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					$any = false;
					foreach ( $zones as $zid => $zone ) {
						foreach ( $zone->get_shipping_methods( false ) as $m ) {
							$any = true;
							$iid = (int) $m->get_instance_id();
							$cfg = $s['dl_methods'][ $iid ] ?? null;
							echo '<tr><td class="shn-zone-name">' . esc_html( self::zone_name( $zone ) ) . '</td>';
							echo '<td>' . esc_html( wp_strip_all_tags( (string) $m->get_title() ) ) . ( 'yes' !== $m->enabled ? ' <span class="shn-muted">(' . esc_html__( 'ανενεργή', 'shipping-notes' ) . ')</span>' : '' ) . '</td>';
							echo '<td class="shn-days"><input type="number" min="0" max="' . (int) SHN_Settings::MAX_DAYS . '" name="shn_m[' . $iid . '][min]" value="' . esc_attr( null === $cfg ? '' : (string) $cfg['min'] ) . '" aria-label="' . esc_attr__( 'Από', 'shipping-notes' ) . '" /> – ';
							echo '<input type="number" min="0" max="' . (int) SHN_Settings::MAX_DAYS . '" name="shn_m[' . $iid . '][max]" value="' . esc_attr( null === $cfg ? '' : (string) $cfg['max'] ) . '" aria-label="' . esc_attr__( 'Έως', 'shipping-notes' ) . '" /></td>';
							echo '<td><input type="checkbox" name="shn_m[' . $iid . '][sat]" value="1" ' . checked( null !== $cfg && $cfg['sat'], true, false ) . ' /></td></tr>';
						}
					}
					if ( ! $any ) {
						echo '<tr><td colspan="4" class="shn-empty">' . esc_html__( 'Δεν υπάρχουν μέθοδοι αποστολής. Πρόσθεσέ τες στο WooCommerce → Ρυθμίσεις → Αποστολή.', 'shipping-notes' ) . '</td></tr>';
					}
					?>
					</tbody>
				</table>
				<p class="description shn-mt-8"><?php esc_html_e( 'Εργάσιμες από την αποστολή του δέματος ως την παράδοση. Μέθοδος χωρίς ημέρες δεν μπαίνει στον υπολογισμό (π.χ. παραλαβή από το κατάστημα).', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Χρόνος προετοιμασίας', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="shn-field shn-days"><span><?php esc_html_e( 'Κατάστημα (εργάσιμες)', 'shipping-notes' ); ?></span>
					<input type="number" min="0" max="<?php echo (int) SHN_Settings::MAX_DAYS; ?>" name="shn_dl_prep_min" value="<?php echo (int) $s['dl_prep_min']; ?>" aria-label="<?php esc_attr_e( 'Από', 'shipping-notes' ); ?>" /> –
					<input type="number" min="0" max="<?php echo (int) SHN_Settings::MAX_DAYS; ?>" name="shn_dl_prep_max" value="<?php echo (int) $s['dl_prep_max']; ?>" aria-label="<?php esc_attr_e( 'Έως', 'shipping-notes' ); ?>" />
				</p>
				<p class="shn-field shn-days"><span><label><input type="checkbox" name="shn_dl_bo" value="1" <?php checked( $s['dl_bo'] ); ?> /> <?php esc_html_e( 'Προϊόντα σε backorder', 'shipping-notes' ); ?></label></span>
					<input type="number" min="0" max="<?php echo (int) SHN_Settings::MAX_DAYS; ?>" name="shn_dl_bo_min" value="<?php echo (int) $s['dl_bo_min']; ?>" aria-label="<?php esc_attr_e( 'Από', 'shipping-notes' ); ?>" /> –
					<input type="number" min="0" max="<?php echo (int) SHN_Settings::MAX_DAYS; ?>" name="shn_dl_bo_max" value="<?php echo (int) $s['dl_bo_max']; ?>" aria-label="<?php esc_attr_e( 'Έως', 'shipping-notes' ); ?>" />
				</p>
				<p class="description"><?php esc_html_e( 'Εργάσιμες μέχρι να φύγει το δέμα. Ισχύει η πιο συγκεκριμένη τιμή: προϊόν (καρτέλα «Αποστολή»), μετά κατηγορία (η πιο αργή από τις κατηγορίες του), μετά κατάστημα.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Ημερολόγιο', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="shn-field"><span><?php esc_html_e( 'Ώρα cut-off', 'shipping-notes' ); ?></span>
					<input type="time" class="shn-time" name="shn_dl_cutoff" value="<?php echo esc_attr( $s['dl_cutoff'] ); ?>" />
					<span class="shn-hint"><?php echo esc_html( sprintf( /* translators: %s: time zone */ __( 'Ζώνη ώρας του site: %s. Κενό = χωρίς cut-off.', 'shipping-notes' ), wp_timezone_string() ) ); ?></span>
				</p>
				<p class="shn-field"><span><?php esc_html_e( 'Εργάσιμες αποστολής', 'shipping-notes' ); ?></span>
					<?php
					foreach ( $days as $n => $label ) {
						echo '<label class="shn-inline"><input type="checkbox" name="shn_dl_workdays[]" value="' . (int) $n . '" ' . checked( in_array( $n, $s['dl_workdays'], true ), true, false ) . ' /> ' . esc_html( $label ) . '</label> ';
					}
					?>
				</p>
				<label class="shn-label" for="shn_dl_holidays"><?php esc_html_e( 'Αργίες', 'shipping-notes' ); ?></label>
				<textarea id="shn_dl_holidays" class="shn-holidays" name="shn_dl_holidays"><?php echo esc_textarea( implode( "\n", $s['dl_holidays'] ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Μία ανά γραμμή: ΜΜ-ΗΗ για κάθε χρόνο (π.χ. 12-25) ή ΕΕΕΕ-ΜΜ-ΗΗ για μία φορά (π.χ. 2027-04-30). Δεκτό και ΗΗ/ΜΜ ή ΗΗ/ΜΜ/ΕΕΕΕ. Οι περασμένες ημερομηνίες σβήνονται στην αποθήκευση. Οι αργίες ισχύουν και για την αποστολή και για την παράδοση.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Εμφάνιση', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<label class="shn-check"><input type="radio" name="shn_dl_format" value="range" <?php checked( $s['dl_format'], 'range' ); ?> /> <?php esc_html_e( 'Ένα εύρος, από τη γρηγορότερη ως την πιο αργή μέθοδο', 'shipping-notes' ); ?></label>
				<label class="shn-check"><input type="radio" name="shn_dl_format" value="list" <?php checked( $s['dl_format'], 'list' ); ?> /> <?php esc_html_e( 'Λίστα ανά μέθοδο', 'shipping-notes' ); ?></label>
				<p class="shn-field"><span><?php esc_html_e( 'Θέση στη σελίδα προϊόντος', 'shipping-notes' ); ?></span>
					<select name="shn_dl_position">
						<option value="price" <?php selected( $s['dl_position'], 'price' ); ?>><?php esc_html_e( 'Κάτω από την τιμή', 'shipping-notes' ); ?></option>
						<option value="cart" <?php selected( $s['dl_position'], 'cart' ); ?>><?php esc_html_e( 'Κάτω από το κουμπί καλαθιού', 'shipping-notes' ); ?></option>
						<option value="none" <?php selected( $s['dl_position'], 'none' ); ?>><?php esc_html_e( 'Μόνο με shortcode ή μπλοκ', 'shipping-notes' ); ?></option>
					</select>
				</p>
				<?php
				self::checkbox( 'shn_dl_dates', $s['dl_dates'], __( 'Ημερομηνίες αντί για εργάσιμες (π.χ. «Τρί 13/10 – Πέμ 15/10»)', 'shipping-notes' ) );
				self::checkbox( 'shn_dl_cutoff_line', $s['dl_cutoff_line'], __( 'Γραμμή «Παραγγείλτε μέσα σε…» πριν από το cut-off', 'shipping-notes' ) );
				?>
				<p class="description"><?php esc_html_e( 'Οι ημερομηνίες και η αντίστροφη μέτρηση υπολογίζονται στον browser του επισκέπτη με την ώρα του καταστήματος, ώστε να είναι σωστές και σε σελίδες από page cache. Χωρίς JavaScript μένει το κείμενο σε εργάσιμες. Οι προπαραγγελίες δείχνουν πάντα την ημερομηνία κυκλοφορίας. Shortcode: [nox_delivery] ή [nox_delivery id="123"]· μπλοκ «Χρόνος παράδοσης (Shipping Notes)».', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Κείμενα', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::lang_field( $s['lang'] );
				self::texts_table(
					$s,
					array(
						'dl_t_est'        => __( 'Εύρος', 'shipping-notes' ),
						'dl_t_title'      => __( 'Τίτλος λίστας', 'shipping-notes' ),
						'dl_t_item'       => __( 'Γραμμή λίστας', 'shipping-notes' ),
						'dl_t_one'        => __( 'Μονάδα: μία μέρα', 'shipping-notes' ),
						'dl_t_many'       => __( 'Μονάδα: πολλές μέρες', 'shipping-notes' ),
						'dl_t_dates'      => __( 'Εύρος με ημερομηνίες', 'shipping-notes' ),
						'dl_t_item_dates' => __( 'Γραμμή λίστας με ημερομηνίες', 'shipping-notes' ),
						'dl_t_cutoff'     => __( 'Γραμμή cut-off', 'shipping-notes' ),
						'dl_t_preorder'   => __( 'Προπαραγγελία', 'shipping-notes' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Placeholders: {days} π.χ. «1–3 εργάσιμες», {method} μέθοδος, {dates} ημερομηνίες, {hours} {minutes} {cutoff} για το cut-off, {available} ημερομηνία κυκλοφορίας.', 'shipping-notes' ); ?></p>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>

		<h2 class="shn-h2"><?php esc_html_e( 'Ελληνικές αργίες', 'shipping-notes' ); ?></h2>
		<form method="post" class="shn-inline-form">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="greek_holidays" />
			<button type="submit" class="button"><?php esc_html_e( 'Προσθήκη ελληνικών αργιών', 'shipping-notes' ); ?></button>
		</form>
		<p class="description shn-mt-8"><?php esc_html_e( 'Προσθέτει στη λίστα τις σταθερές αργίες και τις κινητές του Πάσχα (Καθαρά Δευτέρα, Μεγάλη Παρασκευή, Δευτέρα του Πάσχα, Αγίου Πνεύματος) για φέτος και του χρόνου. Υπολογίζονται εδώ, χωρίς σύνδεση σε άλλο site.', 'shipping-notes' ); ?></p>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: preview (read-only GET)
	 * ------------------------------------------------------------------- */

	private static function render_preview(): void {
		$zones   = SHN_Threshold::zones();
		$zid     = self::q( 'zone' );
		$zid     = ctype_digit( $zid ) && isset( $zones[ (int) $zid ] ) ? (int) $zid : (int) SHN_Threshold::base_zone()->get_id();
		$amt_raw = self::q( 'amount' );
		$amount  = SHN_Settings::amount( $amt_raw );
		$pid     = absint( self::q( 'product' ) );
		?>
		<h2 class="shn-h2"><?php esc_html_e( 'Δωρεάν αποστολή', 'shipping-notes' ); ?></h2>
		<div class="shn-zone">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<input type="hidden" name="tab" value="preview" />
				<input type="hidden" name="product" value="<?php echo (int) $pid; ?>" />
				<p class="shn-field"><span><?php esc_html_e( 'Ποσό που μετράει', 'shipping-notes' ); ?></span>
					<input type="text" class="shn-num" name="amount" value="<?php echo esc_attr( $amt_raw ); ?>" inputmode="decimal" /> <?php echo esc_html( get_woocommerce_currency_symbol() ); ?>
				</p>
				<p class="shn-field"><span><?php esc_html_e( 'Ζώνη', 'shipping-notes' ); ?></span>
					<select name="zone">
						<?php
						foreach ( $zones as $id => $zone ) {
							echo '<option value="' . (int) $id . '" ' . selected( $zid, (int) $id, false ) . '>' . esc_html( self::zone_name( $zone ) ) . '</option>';
						}
						?>
					</select>
					<button type="submit" class="button"><?php esc_html_e( 'Προεπισκόπηση', 'shipping-notes' ); ?></button>
				</p>
			</form>
			<?php
			$rule = SHN_Threshold::rule( $zones[ $zid ] );
			if ( null === $rule ) {
				echo '<p class="shn-muted">' . esc_html__( 'Σε αυτή τη ζώνη δεν εμφανίζεται τίποτα: δεν υπάρχει όριο δωρεάν αποστολής.', 'shipping-notes' ) . '</p>';
			} else {
				if ( $amount <= 0 ) {
					$st = SHN_Threshold::state( $rule['threshold'] > 0 ? 'empty' : 'won', $rule['threshold'], 0.0 );
				} else {
					$st = SHN_Threshold::state( $amount >= $rule['threshold'] ? 'won' : 'left', $rule['threshold'], $amount );
				}
				$html = SHN_Front::fs_html( $st );
				echo '' !== $html
					? '<div class="shn-preview">' . $html . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in fs_html().
					: '<p class="shn-muted">' . esc_html__( 'Αυτό το μήνυμα είναι κλειστό στις ρυθμίσεις.', 'shipping-notes' ) . '</p>';
				echo '<p class="description shn-mt-8">' . esc_html__( 'Ποσό 0 = άδειο καλάθι. Τα κουπόνια δωρεάν αποστολής και τα φίλτρα άλλων plugins φαίνονται μόνο σε πραγματικό καλάθι.', 'shipping-notes' ) . '</p>';
			}
			?>
		</div>

		<h2 class="shn-h2"><?php esc_html_e( 'Χρόνος παράδοσης', 'shipping-notes' ); ?></h2>
		<div class="shn-zone">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<input type="hidden" name="tab" value="preview" />
				<input type="hidden" name="amount" value="<?php echo esc_attr( $amt_raw ); ?>" />
				<input type="hidden" name="zone" value="<?php echo (int) $zid; ?>" />
				<p class="shn-field"><span><?php esc_html_e( 'ID προϊόντος', 'shipping-notes' ); ?></span>
					<input type="number" class="shn-num" name="product" min="1" value="<?php echo $pid ? (int) $pid : ''; ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Προεπισκόπηση', 'shipping-notes' ); ?></button>
				</p>
			</form>
			<?php
			$product = $pid ? wc_get_product( $pid ) : null;
			if ( $pid && ! $product instanceof WC_Product ) {
				echo '<p class="shn-warn">' . esc_html__( 'Δεν βρέθηκε προϊόν με αυτό το ID.', 'shipping-notes' ) . '</p>';
			} elseif ( $product instanceof WC_Product ) {
				$est = SHN_Delivery::for_product( $product );
				if ( null === $est ) {
					echo '<p class="shn-muted">' . esc_html__( 'Για αυτό το προϊόν δεν εμφανίζεται χρόνος παράδοσης (ψηφιακό, εξωτερικό, εξαντλημένο, χωρίς ρυθμισμένη μέθοδο ή χωρίς εργάσιμες).', 'shipping-notes' ) . '</p>';
				} else {
					echo '<div class="shn-preview">' . SHN_Delivery::render( $product ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in render().
					self::preview_dates( $est );
				}
			}
			?>
		</div>
		<?php
	}

	/** Today's dates per method, computed on the server (SHN_Calendar). */
	private static function preview_dates( array $est ): void {
		$s     = SHN_Settings::get();
		$now   = SHN_Calendar::now();
		$from  = '' !== $est['from'] ? new DateTimeImmutable( $est['from'] . ' 00:00:00', wp_timezone() ) : null;
		$start = SHN_Calendar::start( $from && $from > $now ? $from : $now, $from && $from > $now ? '' : $s['dl_cutoff'], $s['dl_workdays'], $s['dl_holidays'] );
		echo '<table class="widefat striped shn-table shn-mt-8"><thead><tr><th>' . esc_html__( 'Μέθοδος', 'shipping-notes' ) . '</th><th>' . esc_html__( 'Προετοιμασία', 'shipping-notes' ) . '</th><th>' . esc_html__( 'Μεταφορά', 'shipping-notes' ) . '</th><th>' . esc_html__( 'Παράδοση για παραγγελία τώρα', 'shipping-notes' ) . '</th></tr></thead><tbody>';
		foreach ( $est['lines'] as $l ) {
			$w = $start ? SHN_Calendar::window( $start, $l, $s['dl_workdays'], $s['dl_holidays'] ) : null;
			echo '<tr><td>' . esc_html( $l['method'] ) . '</td><td>' . (int) $l['pmin'] . '–' . (int) $l['pmax'] . '</td><td>' . (int) $l['tmin'] . '–' . (int) $l['tmax'] . ( $l['sat'] ? ' · ' . esc_html__( 'Σάββατο', 'shipping-notes' ) : '' ) . '</td>';
			echo '<td>' . ( $w ? esc_html( self::short_date( $w[0] ) . ' – ' . self::short_date( $w[1] ) ) : '—' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description shn-mt-8">' . esc_html( sprintf( /* translators: %s: date and time */ __( 'Ώρα καταστήματος τώρα: %s.', 'shipping-notes' ), self::short_date( SHN_Calendar::now(), 'j/n/Y H:i' ) ) ) . '</p>';
	}

	/* ---------------------------------------------------------------------
	 * Tab: parcels
	 * ------------------------------------------------------------------- */

	private static function render_parcels(): void {
		$s       = SHN_Settings::get();
		$classes = array();
		foreach ( (array) WC()->shipping()->get_shipping_classes() as $term ) {
			if ( is_object( $term ) && isset( $term->slug, $term->name ) ) {
				$classes[ (string) $term->slug ] = (string) $term->name;
			}
		}
		$map = $s['mx_map'];
		$blank = min( 3, max( 0, SHN_Settings::MAX_MAP - count( $map ) ) );
		for ( $i = 0; $i < $blank; $i++ ) {
			$map[] = array(
				'from' => '',
				'el'   => '',
				'en'   => '',
			);
		}
		?>
		<p class="description shn-mt-8"><?php esc_html_e( 'Όταν ένα plugin, π.χ. της Printful, χωρίζει το καλάθι σε δέμα του συνεργάτη και δέμα του καταστήματος, το WooCommerce δείχνει δύο «Αποστολές» με δύο χρεώσεις χωρίς εξήγηση. Εδώ δίνεις όνομα στα δέματα, ένα μήνυμα που εξηγεί τις δύο χρεώσεις, ελληνικές ετικέτες για τις τιμές του συνεργάτη και τη λίστα των δεμάτων στην παραγγελία.', 'shipping-notes' ); ?></p>
		<form method="post">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_parcels" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone"><?php self::mode_field( 'shn_mx_mode', $s['mx_mode'] ); ?></div>

			<h2 class="shn-h2"><?php esc_html_e( 'Δέματα του συνεργάτη', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php self::checkbox( 'shn_mx_printful', $s['mx_printful'], __( 'Το δέμα που φτιάχνει το plugin της Printful', 'shipping-notes' ) ); ?>
				<p class="description"><?php esc_html_e( 'Και δέματα με προϊόντα από αυτές τις κλάσεις αποστολής. Οι ίδιες κλάσεις δείχνουν ποια προϊόντα παίρνουν την ένδειξη στη σελίδα προϊόντος.', 'shipping-notes' ); ?></p>
				<?php
				if ( ! $classes ) {
					echo '<p class="shn-warn">' . esc_html__( 'Το κατάστημα δεν έχει κλάσεις αποστολής.', 'shipping-notes' ) . '</p>';
				}
				foreach ( $classes as $slug => $name ) {
					echo '<label class="shn-check"><input type="checkbox" name="shn_mx_classes[]" value="' . esc_attr( $slug ) . '" ' . checked( in_array( $slug, $s['mx_classes'], true ), true, false ) . ' /> ' . esc_html( $name ) . ' <code>' . esc_html( $slug ) . '</code></label>';
				}
				foreach ( $s['mx_classes'] as $slug ) {
					if ( ! isset( $classes[ $slug ] ) ) {
						echo '<input type="hidden" name="shn_mx_classes[]" value="' . esc_attr( $slug ) . '" />';
						/* translators: %s: shipping class slug */
						echo '<p class="shn-warn">' . esc_html( sprintf( __( 'Η κλάση αποστολής «%s» δεν υπάρχει πια.', 'shipping-notes' ), $slug ) ) . '</p>';
					}
				}
				?>
				<p class="shn-mt-8"><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&section=classes' ) ); ?>"><?php esc_html_e( 'Κλάσεις αποστολής του WooCommerce', 'shipping-notes' ); ?></a></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Τι εμφανίζεται', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::checkbox( 'shn_mx_names', $s['mx_names'], __( 'Ονόματα δεμάτων στο καλάθι και στο ταμείο («Δέμα 1 · …»), όταν υπάρχουν πάνω από ένα δέματα', 'shipping-notes' ) );
				self::checkbox( 'shn_mx_notice', $s['mx_notice'], __( 'Μήνυμα «δύο δέματα» πάνω από τις γραμμές αποστολής, όταν δέμα του συνεργάτη και δέμα του καταστήματος έρχονται μαζί', 'shipping-notes' ) );
				?>
				<p class="shn-field"><span><?php esc_html_e( 'Χρώμα αριστερού περιγράμματος', 'shipping-notes' ); ?></span>
					<input type="text" class="shn-color" name="shn_mx_color" value="<?php echo esc_attr( $s['mx_color'] ); ?>" placeholder="#dd183b" maxlength="7" />
					<span class="shn-hint"><?php esc_html_e( 'Κενό = το χρώμα του κειμένου του θέματος.', 'shipping-notes' ); ?></span>
				</p>
				<?php
				self::checkbox( 'shn_mx_labels', $s['mx_labels'], __( 'Ετικέτες των τιμών του συνεργάτη στη γλώσσα του επισκέπτη (πίνακας παρακάτω)', 'shipping-notes' ) );
				self::checkbox( 'shn_mx_dates', $s['mx_dates'], __( 'Ημερομηνίες στα ελληνικά («Oct 20–22» → «20–22 Οκτ»)', 'shipping-notes' ) );
				self::checkbox( 'shn_mx_order', $s['mx_order'], __( 'Λίστα δεμάτων στη σελίδα ευχαριστώ, στο My account και στα emails του πελάτη', 'shipping-notes' ) );
				self::checkbox( 'shn_mx_hint', $s['mx_hint'], __( 'Ένδειξη κάτω από την τιμή στα προϊόντα του συνεργάτη (με τις κλάσεις αποστολής)', 'shipping-notes' ) );
				?>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Ετικέτες των τιμών του συνεργάτη', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<table class="widefat striped shn-table shn-texts"><thead><tr><th><?php esc_html_e( 'Κείμενο του συνεργάτη', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'Ελληνικά', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'English', 'shipping-notes' ); ?></th></tr></thead><tbody>
				<?php foreach ( $map as $i => $row ) : ?>
					<tr>
						<td><input type="text" name="shn_mx_map[<?php echo (int) $i; ?>][from]" value="<?php echo esc_attr( $row['from'] ); ?>" maxlength="60" placeholder="Flat Rate" /></td>
						<td><input type="text" name="shn_mx_map[<?php echo (int) $i; ?>][el]" value="<?php echo esc_attr( $row['el'] ); ?>" maxlength="100" /></td>
						<td><input type="text" name="shn_mx_map[<?php echo (int) $i; ?>][en]" value="<?php echo esc_attr( $row['en'] ); ?>" maxlength="100" /></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
				<p class="description shn-mt-8"><?php esc_html_e( 'Ολόκληρες λέξεις, χωρίς διάκριση πεζών και κεφαλαίων. Κενή στήλη = η ετικέτα μένει όπως τη στέλνει ο συνεργάτης. Αλλάζει μόνο ό,τι βλέπει ο πελάτης: η παραγγελία κρατά την ετικέτα του συνεργάτη, για να τη διαβάζει σωστά όταν παίρνει την παραγγελία. Για να αδειάσει μια γραμμή, σβήσε το πρώτο πεδίο.', 'shipping-notes' ); ?></p>
				<table class="widefat striped shn-table shn-mt-8"><thead><tr><th><?php esc_html_e( 'Παράδειγμα', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'Ελληνικά', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'English', 'shipping-notes' ); ?></th></tr></thead><tbody>
				<?php foreach ( array( 'Flat Rate (Estimated delivery: Oct 20–22)', 'Express (Estimated delivery: Oct 30–Nov 2)' ) as $sample ) : ?>
					<tr><td><?php echo esc_html( $sample ); ?></td><td><?php echo esc_html( SHN_Parcels::translate( $sample, 'el' ) ); ?></td><td><?php echo esc_html( SHN_Parcels::translate( $sample, 'en' ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Κείμενα', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::lang_field( $s['lang'] );
				self::texts_table(
					$s,
					array(
						'mx_t_partner' => __( 'Δέμα του συνεργάτη', 'shipping-notes' ),
						'mx_t_own'     => __( 'Δέμα του καταστήματος', 'shipping-notes' ),
						'mx_t_notice'  => __( 'Μήνυμα «δύο δέματα»', 'shipping-notes' ),
						'mx_t_order'   => __( 'Τίτλος στην παραγγελία', 'shipping-notes' ),
						'mx_t_hint'    => __( 'Ένδειξη στη σελίδα προϊόντος', 'shipping-notes' ),
						'mx_t_eta'     => __( '«Estimated delivery» στις ετικέτες', 'shipping-notes' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Placeholders: {n} αριθμός δέματος, {count} πλήθος δεμάτων.', 'shipping-notes' ); ?></p>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: rules (1.5.0)
	 * ------------------------------------------------------------------- */

	/** Shipping classes of the store: slug => name. */
	private static function shipping_classes(): array {
		$classes = array();
		foreach ( (array) WC()->shipping()->get_shipping_classes() as $term ) {
			if ( is_object( $term ) && isset( $term->slug, $term->name ) ) {
				$classes[ (string) $term->slug ] = (string) $term->name;
			}
		}
		return $classes;
	}

	/** Checkboxes of shipping classes, with chosen classes that no longer exist kept. */
	private static function class_boxes( string $name, array $classes, array $chosen ): void {
		if ( ! $classes ) {
			echo '<p class="shn-warn">' . esc_html__( 'Το κατάστημα δεν έχει κλάσεις αποστολής.', 'shipping-notes' ) . '</p>';
		}
		foreach ( $classes as $slug => $label ) {
			echo '<label class="shn-check"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $slug ) . '" ' . checked( in_array( $slug, $chosen, true ), true, false ) . ' /> ' . esc_html( $label ) . ' <code>' . esc_html( $slug ) . '</code></label>';
		}
		foreach ( $chosen as $slug ) {
			if ( ! isset( $classes[ $slug ] ) ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $slug ) . '" />';
				/* translators: %s: shipping class slug */
				echo '<p class="shn-warn">' . esc_html( sprintf( __( 'Η κλάση αποστολής «%s» δεν υπάρχει πια.', 'shipping-notes' ), $slug ) ) . '</p>';
			}
		}
	}

	private static function render_rules(): void {
		$s       = SHN_Settings::get();
		$classes = self::shipping_classes();
		$terms   = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'parent'     => 0,
				'orderby'    => 'name',
			)
		);
		$terms   = is_array( $terms ) ? $terms : array();
		?>
		<p class="description shn-mt-8"><?php esc_html_e( 'Δύο κανόνες που το WooCommerce δεν κάνει μόνο του: τα προϊόντα κατά παραγγελία (π.χ. Printful) πληρώνουν πάντα μια σταθερή χρέωση αποστολής ανά παραγγελία, και για τη δωρεάν αποστολή μετράνε μόνο τα προϊόντα που διαλέγεις. Ισχύουν στο καλάθι, στο ταμείο και στην παραγγελία, και η μπάρα «δωρεάν αποστολή» μετρά με τον ίδιο τρόπο.', 'shipping-notes' ); ?></p>
		<form method="post">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_rules" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php self::mode_field( 'shn_sr_mode', $s['sr_mode'] ); ?>
				<p class="description"><?php esc_html_e( 'Σε δοκιμή οι κανόνες ισχύουν μόνο για τους διαχειριστές του καταστήματος: οι πελάτες πληρώνουν ό,τι πριν.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Προϊόντα κατά παραγγελία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="description"><?php esc_html_e( 'Τα προϊόντα αυτών των κλάσεων αποστολής, και κάθε προϊόν του δέματος της Printful (ρύθμιση στην καρτέλα «Δέματα»).', 'shipping-notes' ); ?></p>
				<?php self::class_boxes( 'shn_sr_classes', $classes, $s['sr_classes'] ); ?>
				<p class="shn-mt-8"><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&section=classes' ) ); ?>"><?php esc_html_e( 'Κλάσεις αποστολής του WooCommerce', 'shipping-notes' ); ?></a></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Χρέωση αποστολής', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="shn-field"><span><?php esc_html_e( 'Χρέωση ανά παραγγελία', 'shipping-notes' ); ?></span>
					<input type="text" name="shn_sr_fee" value="<?php echo esc_attr( $s['sr_fee'] > 0 ? wc_format_localized_price( (string) $s['sr_fee'] ) : '' ); ?>" size="8" /> <?php echo esc_html( get_woocommerce_currency_symbol() ); ?>
					<span class="shn-hint"><?php esc_html_e( 'Ίδια όσα τεμάχια κι αν έχει η παραγγελία. Κενό = οι τιμές του συνεργάτη, όπως τις στέλνει.', 'shipping-notes' ); ?></span>
				</p>
				<p class="shn-field"><span><?php esc_html_e( 'Χρέωση με μεγάλο προϊόν', 'shipping-notes' ); ?></span>
					<input type="text" name="shn_sr_fee_large" value="<?php echo esc_attr( $s['sr_fee_large'] > 0 ? wc_format_localized_price( (string) $s['sr_fee_large'] ) : '' ); ?>" size="8" /> <?php echo esc_html( get_woocommerce_currency_symbol() ); ?>
					<span class="shn-hint"><?php esc_html_e( 'Όταν το καλάθι έχει προϊόν από τις κλάσεις παρακάτω (π.χ. σακίδιο). Κενό = η απλή χρέωση.', 'shipping-notes' ); ?></span>
				</p>
				<?php self::class_boxes( 'shn_sr_large_classes', $classes, $s['sr_large_classes'] ); ?>
				<p class="shn-field shn-mt-8"><span><?php esc_html_e( 'Φόρος', 'shipping-notes' ); ?></span>
					<select name="shn_sr_tax">
						<option value="incl" <?php selected( $s['sr_tax'], 'incl' ); ?>><?php esc_html_e( 'η χρέωση περιλαμβάνει τον φόρο αποστολής', 'shipping-notes' ); ?></option>
						<option value="none" <?php selected( $s['sr_tax'], 'none' ); ?>><?php esc_html_e( 'χωρίς φόρο', 'shipping-notes' ); ?></option>
					</select>
				</p>
				<p class="description"><?php esc_html_e( 'Η χρέωση μπαίνει στη φθηνότερη τιμή του συνεργάτη, που κρατά το αναγνωριστικό της: ο συνεργάτης διαβάζει την παραγγελία όπως πριν. Αν το καλάθι δεν χωριστεί σε δέματα (π.χ. ο συνεργάτης δεν απαντά), η χρέωση προστίθεται σε κάθε τρόπο αποστολής.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Τι μετράει για τη δωρεάν αποστολή', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="description"><?php esc_html_e( 'Τα προϊόντα κατά παραγγελία και τα ψηφιακά (εικονικά ή για λήψη) δεν μετράνε ποτέ. Αν διαλέξεις κατηγορίες, μετράνε μόνο τα προϊόντα τους (και των υποκατηγοριών τους). Καμία επιλογή = μετράνε όλα τα υπόλοιπα.', 'shipping-notes' ); ?></p>
				<?php
				foreach ( $terms as $term ) {
					if ( ! $term instanceof WP_Term ) {
						continue;
					}
					/* translators: %d: number of products */
					$count = sprintf( __( 'προϊόντα: %d', 'shipping-notes' ), (int) $term->count );
					echo '<label class="shn-check"><input type="checkbox" name="shn_sr_cats[]" value="' . (int) $term->term_id . '" ' . checked( in_array( (int) $term->term_id, $s['sr_cats'], true ), true, false ) . ' /> ' . esc_html( $term->name ) . ' <span class="shn-hint">' . esc_html( $count ) . '</span></label>';
				}
				foreach ( $s['sr_cats'] as $id ) {
					$term = get_term( $id, 'product_cat' );
					if ( ! $term instanceof WP_Term ) {
						/* translators: %d: category id */
						echo '<p class="shn-warn">' . esc_html( sprintf( __( 'Η κατηγορία #%d δεν υπάρχει πια.', 'shipping-notes' ), $id ) ) . '</p>';
					} elseif ( 0 !== (int) $term->parent ) {
						echo '<input type="hidden" name="shn_sr_cats[]" value="' . (int) $id . '" />';
						/* translators: %s: category name */
						echo '<p class="description">' . esc_html( sprintf( __( 'Και η υποκατηγορία «%s».', 'shipping-notes' ), $term->name ) ) . '</p>';
					}
				}
				?>
				<p class="description shn-mt-8"><?php esc_html_e( 'Για όρια «δωρεάν πάνω από Χ» μεταφορικών εταιρειών (π.χ. BOX NOW): όταν τα προϊόντα που μετράνε δεν φτάνουν το ποσό, η μέθοδος παίρνει πίσω το κόστος της. Η «Δωρεάν αποστολή» του WooCommerce με ελάχιστο ποσό κρύβεται με τον ίδιο κανόνα.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Κείμενα', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::lang_field( $s['lang'] );
				self::texts_table(
					$s,
					array(
						'sr_t_label'     => __( 'Όνομα της χρέωσης (καλάθι, ταμείο, παραγγελία)', 'shipping-notes' ),
						'sr_t_p_partner' => __( 'Σελίδα προϊόντος κατά παραγγελία', 'shipping-notes' ),
						'sr_t_p_none'    => __( 'Σελίδα προϊόντος που δεν μετράει', 'shipping-notes' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Placeholder: {fee} η χρέωση. Οι γραμμές της σελίδας προϊόντος εμφανίζονται στη θέση της γραμμής «δωρεάν αποστολή» (καρτέλα «Δωρεάν αποστολή»), όταν είναι ενεργή.', 'shipping-notes' ); ?></p>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: tracking
	 * ------------------------------------------------------------------- */

	/** Shipping method types (method_id => title) used in the zones, plus the mapped ones. */
	private static function method_types(): array {
		$out   = array();
		$zones = class_exists( 'WC_Shipping_Zones' ) ? WC_Shipping_Zones::get_zones() : array();
		$list  = array();
		foreach ( $zones as $z ) {
			foreach ( (array) ( $z['shipping_methods'] ?? array() ) as $m ) {
				$list[] = $m;
			}
		}
		if ( class_exists( 'WC_Shipping_Zone' ) ) {
			$rest = new WC_Shipping_Zone( 0 );
			foreach ( $rest->get_shipping_methods() as $m ) {
				$list[] = $m;
			}
		}
		foreach ( $list as $m ) {
			if ( $m instanceof WC_Shipping_Method && ! isset( $out[ $m->id ] ) ) {
				$out[ (string) $m->id ] = (string) $m->get_method_title();
			}
		}
		foreach ( array_keys( SHN_Settings::get()['tr_methods'] ) as $id ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $id;
			}
		}
		return $out;
	}

	private static function render_tracking(): void {
		$s        = SHN_Settings::get();
		$carriers = $s['tr_carriers'];
		$rows     = array_merge(
			$carriers,
			array_fill(
				0,
				max( 0, min( 2, SHN_Settings::MAX_CARRIERS - count( $carriers ) ) ),
				array(
					'id'   => '',
					'name' => '',
					'url'  => '',
				)
			)
		);
		?>
		<p class="description shn-mt-8"><?php esc_html_e( 'Ο αριθμός και ο σύνδεσμος παρακολούθησης φτάνουν στον πελάτη με το email «Ολοκληρωμένη παραγγελία» και φαίνονται στον λογαριασμό του. Τους αριθμούς του BOX NOW τους παίρνει μόνο του από το voucher· για τις άλλες μεταφορικές τους γράφεις στο πλαίσιο «Αριθμός αποστολής» της παραγγελίας, πριν την ολοκληρώσεις.', 'shipping-notes' ); ?></p>
		<form method="post">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_tracking" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php self::mode_field( 'shn_tr_mode', $s['tr_mode'] ); ?>
				<p class="description"><?php esc_html_e( 'Σε δοκιμή το μπλοκ μπαίνει μόνο σε παραγγελίες πελατών που είναι διαχειριστές του καταστήματος. Το πλαίσιο στην παραγγελία, οι προειδοποιήσεις και η επανάληψη του email δουλεύουν και στη δοκιμή.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Μεταφορικές', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<table class="widefat striped shn-table shn-texts"><thead><tr><th><?php esc_html_e( 'Κωδικός', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'Όνομα', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'Σελίδα παρακολούθησης', 'shipping-notes' ); ?></th></tr></thead><tbody>
				<?php
				foreach ( $rows as $i => $c ) {
					echo '<tr><td><input type="text" name="shn_tr_carriers[' . (int) $i . '][id]" value="' . esc_attr( $c['id'] ) . '" maxlength="40" size="10" /></td>';
					echo '<td><input type="text" name="shn_tr_carriers[' . (int) $i . '][name]" value="' . esc_attr( $c['name'] ) . '" maxlength="60" /></td>';
					echo '<td><input type="url" name="shn_tr_carriers[' . (int) $i . '][url]" value="' . esc_attr( $c['url'] ) . '" maxlength="300" placeholder="https://" /></td></tr>';
				}
				?>
				</tbody></table>
				<p class="description shn-mt-8"><?php esc_html_e( 'Μόνο https. Το {number} στη διεύθυνση γίνεται ο αριθμός αποστολής, ώστε το κουμπί να ανοίγει κατευθείαν το δέμα. Χωρίς {number} το κουμπί ανοίγει τη σελίδα και ο πελάτης γράφει εκεί τον αριθμό. Ο κωδικός «boxnow» είναι αυτός που παίρνει τους αριθμούς του BOX NOW. Σβήσε όνομα και διεύθυνση για να βγάλεις μια μεταφορική.', 'shipping-notes' ); ?></p>
				<?php self::checkbox( 'shn_tr_boxnow', $s['tr_boxnow'], __( 'Αριθμοί BOX NOW αυτόματα από το voucher του plugin BOX NOW Delivery', 'shipping-notes' ) ); ?>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Μεταφορική ανά τρόπο αποστολής', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="description"><?php esc_html_e( 'Ποια μεταφορική στέλνει τις παραγγελίες κάθε τρόπου αποστολής. Χωρίς μεταφορική (π.χ. παραλαβή από το κατάστημα) η παραγγελία δεν περιμένει αριθμό. Τα δέματα του συνεργάτη παραγωγής (π.χ. Printful) δεν μετράνε: εκείνος στέλνει δικό του email.', 'shipping-notes' ); ?></p>
				<table class="widefat striped shn-table shn-mt-8"><tbody>
				<?php
				foreach ( self::method_types() as $id => $title ) {
					$cur = $s['tr_methods'][ $id ] ?? '';
					echo '<tr><td>' . esc_html( $title ) . ' <code>' . esc_html( $id ) . '</code></td><td><select name="shn_tr_methods[' . esc_attr( $id ) . ']"><option value="">' . esc_html__( '— χωρίς μεταφορική —', 'shipping-notes' ) . '</option>';
					foreach ( $carriers as $c ) {
						echo '<option value="' . esc_attr( $c['id'] ) . '" ' . selected( $cur, $c['id'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
					}
					echo '</select></td></tr>';
				}
				?>
				</tbody></table>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Παραγγελία και πελάτης', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::checkbox( 'shn_tr_warn', $s['tr_warn'], __( 'Προειδοποίηση και σημείωση όταν ολοκληρώνεται παραγγελία με μεταφορική χωρίς αριθμό αποστολής', 'shipping-notes' ) );
				self::checkbox( 'shn_tr_note', $s['tr_note'], __( 'Σημείωση στην παραγγελία όταν σταλεί το email με τον αριθμό', 'shipping-notes' ) );
				self::checkbox( 'shn_tr_account', $s['tr_account'], __( 'Ο αριθμός και στον λογαριασμό του πελάτη (Ο λογαριασμός μου → παραγγελία)', 'shipping-notes' ) );
				?>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Κείμενα', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<?php
				self::lang_field( $s['lang'] );
				self::texts_table(
					$s,
					array(
						'tr_t_title'  => __( 'Τίτλος', 'shipping-notes' ),
						'tr_t_line'   => __( 'Γραμμή αριθμού', 'shipping-notes' ),
						'tr_t_button' => __( 'Κουμπί', 'shipping-notes' ),
						'tr_t_copy'   => __( 'Οδηγία όταν η σελίδα δεν δέχεται τον αριθμό', 'shipping-notes' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Placeholders: {carrier} το όνομα της μεταφορικής, {number} ο αριθμός αποστολής.', 'shipping-notes' ); ?></p>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: courier (Excel)
	 * ------------------------------------------------------------------- */

	/** Payment gateway id => title. */
	private static function gateways(): array {
		$out = array();
		$pg  = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		foreach ( is_array( $pg ) ? $pg : array() as $id => $gw ) {
			$out[ (string) $id ] = is_object( $gw ) && method_exists( $gw, 'get_title' ) ? wp_strip_all_tags( (string) $gw->get_title() ) : (string) $id;
		}
		return $out;
	}

	private static function render_courier(): void {
		$s  = SHN_Settings::get();
		$on = 'on' === $s['cx_mode'] && class_exists( 'SHN_Courier_Export' );
		?>
		<p class="description shn-mt-8"><?php esc_html_e( 'Για μεταφορικές με πρόγραμμα στον υπολογιστή που εισάγει αποστολές από Excel (π.χ. AllOver: ΣΥ.ΔΕ.ΤΑ. → Εισαγωγή από Excel). Κατεβάζεις τις παραγγελίες σε αρχείο, το περνάς στο πρόγραμμα και φέρνεις πίσω τους αριθμούς των vouchers, που φτάνουν στον πελάτη με το email «Ολοκληρωμένη παραγγελία».', 'shipping-notes' ); ?></p>
		<form method="post">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_courier" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<label class="shn-check"><input type="radio" name="shn_cx_mode" value="off" <?php checked( $s['cx_mode'], 'off' ); ?> /> <?php esc_html_e( 'Ανενεργό', 'shipping-notes' ); ?></label>
				<label class="shn-check"><input type="radio" name="shn_cx_mode" value="on" <?php checked( $s['cx_mode'], 'on' ); ?> /> <?php esc_html_e( 'Ενεργό (εργαλείο του διαχειριστή, ο επισκέπτης δεν βλέπει τίποτα)', 'shipping-notes' ); ?></label>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Μεταφορική', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<select name="shn_cx_carrier"><option value=""><?php esc_html_e( '— διάλεξε —', 'shipping-notes' ); ?></option>
				<?php
				foreach ( $s['tr_carriers'] as $c ) {
					echo '<option value="' . esc_attr( $c['id'] ) . '" ' . selected( $s['cx_carrier'], $c['id'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
				}
				?>
				</select>
				<p class="description"><?php esc_html_e( 'Εξάγονται οι παραγγελίες που ο τρόπος αποστολής τους πάει σε αυτή τη μεταφορική (καρτέλα «Παρακολούθηση» → Μεταφορική ανά τρόπο αποστολής). Οι αριθμοί που φέρνεις πίσω γράφονται με αυτή τη μεταφορική.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Στήλες του αρχείου', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p><?php echo esc_html( implode( ' · ', array_map( static function ( $h, $i ) { return chr( 65 + $i ) . ' ' . $h; }, array( 'Επωνυμία', 'Διεύθυνση', 'Περιοχή', 'Τ.Κ.', 'Κινητό', 'Τηλέφωνο', 'Email', 'Reference No', 'Αντικαταβολή', 'Σχόλια' ), range( 0, 9 ) ) ) ); ?></p>
				<p class="description"><?php esc_html_e( 'Η πρώτη γραμμή έχει επικεφαλίδες. Στο Reference No μπαίνει ο αριθμός της παραγγελίας: με αυτόν ξαναβρίσκονται οι αριθμοί των vouchers. Όρισε μία φορά αυτές τις στήλες στο πρότυπο Excel του προγράμματος της μεταφορικής.', 'shipping-notes' ); ?></p>
				<p><strong><?php esc_html_e( 'Αντικαταβολή για τους τρόπους πληρωμής', 'shipping-notes' ); ?></strong></p>
				<?php
				foreach ( self::gateways() as $id => $title ) {
					echo '<label class="shn-check"><input type="checkbox" name="shn_cx_cod[]" value="' . esc_attr( $id ) . '" ' . checked( in_array( $id, $s['cx_cod'], true ), true, false ) . ' /> ' . esc_html( $title ) . ' <code>' . esc_html( $id ) . '</code></label>';
				}
				self::checkbox( 'shn_cx_note', $s['cx_note'], __( 'Η σημείωση του πελάτη στη στήλη «Σχόλια»', 'shipping-notes' ) );
				?>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>
		<?php
		if ( ! $on ) {
			return;
		}
		$carrier = SHN_Courier_Export::carrier();
		if ( null === $carrier ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Διάλεξε μεταφορική για να δεις τις παραγγελίες.', 'shipping-notes' ) . '</p></div>';
			return;
		}
		$orders = SHN_Courier_Export::candidates();
		?>
		<h2 class="shn-h2"><?php echo esc_html( sprintf( /* translators: %s: carrier name */ __( 'Παραγγελίες για %s', 'shipping-notes' ), $carrier['name'] ) ); ?></h2>
		<div class="shn-zone">
			<?php if ( ! $orders ) : ?>
				<p><?php esc_html_e( 'Καμία ανοιχτή παραγγελία (σε επεξεργασία ή σε αναμονή) γι’ αυτή τη μεταφορική.', 'shipping-notes' ); ?></p>
			<?php else : ?>
			<form method="post">
				<?php self::nonce_field(); ?>
				<input type="hidden" name="shn_action" value="cx_export" />
				<table class="widefat striped shn-table"><thead><tr><th></th><th><?php esc_html_e( 'Παραγγελία', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'Παραλήπτης', 'shipping-notes' ); ?></th><th><?php esc_html_e( 'Κατάσταση', 'shipping-notes' ); ?></th></tr></thead><tbody>
				<?php
				foreach ( $orders as $o ) {
					$row  = SHN_Courier_Export::row( $o );
					$when = (int) $o->get_meta( SHN_Courier_Export::META );
					$ok   = ! $row['missing'];
					echo '<tr><td><input type="checkbox" name="shn_cx_ids[]" value="' . (int) $o->get_id() . '" ' . checked( $ok && ! $when, true, false ) . ' ' . disabled( $ok, false, false ) . ' aria-label="#' . esc_attr( (string) $o->get_order_number() ) . '" /></td>';
					echo '<td><a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( (string) $o->get_order_number() ) . '</a></td>';
					echo '<td>' . esc_html( trim( $row['cells'][0] . ' · ' . $row['cells'][2], ' ·' ) ) . '</td><td>';
					if ( ! $ok ) {
						/* translators: %s: missing fields */
						echo '<span class="shn-warn">' . esc_html( sprintf( __( 'Λείπει: %s', 'shipping-notes' ), implode( ', ', $row['missing'] ) ) ) . '</span>';
					} elseif ( $when ) {
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'Εξήχθη %s', 'shipping-notes' ), wp_date( 'j/n H:i', $when ) ) );
					} else {
						esc_html_e( 'Έτοιμη', 'shipping-notes' );
					}
					echo '</td></tr>';
				}
				?>
				</tbody></table>
				<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Λήψη αρχείου Excel', 'shipping-notes' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Τσεκαρισμένες είναι όσες δεν έχουν εξαχθεί ακόμα. Το ίδιο κάνει και η μαζική ενέργεια στη λίστα παραγγελιών.', 'shipping-notes' ); ?></p>
			</form>
			<?php endif; ?>
		</div>

		<h2 class="shn-h2"><?php esc_html_e( 'Αριθμοί vouchers', 'shipping-notes' ); ?></h2>
		<div class="shn-zone">
			<form method="post" enctype="multipart/form-data">
				<?php self::nonce_field(); ?>
				<input type="hidden" name="shn_action" value="cx_numbers" />
				<p><input type="file" name="shn_cx_file" accept=".xlsx,.csv,.txt" /></p>
				<p><label for="shn-cx-paste"><?php esc_html_e( 'ή επικόλλησε γραμμές (από το Excel ή το πρόγραμμα)', 'shipping-notes' ); ?></label><br />
				<textarea id="shn-cx-paste" name="shn_cx_paste" rows="6" class="large-text code"></textarea></p>
				<?php self::checkbox( 'shn_cx_complete', false, __( 'Σημείωσε τις παραγγελίες «Ολοκληρωμένη» (φεύγει το email με τον αριθμό)', 'shipping-notes' ) ); ?>
				<p class="description"><?php esc_html_e( 'Κάθε γραμμή χρειάζεται τον αριθμό παραγγελίας (Reference No) και τον αριθμό του voucher. Ταιριάζουν μόνο παραγγελίες που εξήχθησαν τους τελευταίους 4 μήνες. Αριθμός που υπάρχει ήδη δεν αλλάζει. Αρχεία .xls: άνοιξέ τα και αποθήκευσέ τα ως .xlsx, ή αντέγραψε τις γραμμές.', 'shipping-notes' ); ?></p>
				<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Πέρασε τους αριθμούς', 'shipping-notes' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: courier (API), 1.8.0
	 * ------------------------------------------------------------------- */

	/** Loads the module's classes for an admin action while it is off. */
	private static function ca_load(): void {
		require_once SHN_PATH . 'includes/class-allover-pel.php';
		require_once SHN_PATH . 'includes/class-courier-api.php';
	}

	/**
	 * Deletes a sealed password when the address or the codes it was typed
	 * for change (Bible §11 «Κωδικοί δεμένοι με το host»).
	 */
	private static function ca_forget( array $old, array $new ): void {
		foreach ( array( 'live', 'test' ) as $set ) {
			$changed = $old['ca_endpoint'] !== $new['ca_endpoint'];
			foreach ( array( 'pel', 'user' ) as $f ) {
				$changed = $changed || $old[ 'ca_' . $set . '_' . $f ] !== $new[ 'ca_' . $set . '_' . $f ];
			}
			if ( $changed ) {
				delete_option( 'shn_ca_secret_' . $set );
			}
		}
	}

	private static function render_courier_api(): void {
		self::ca_load();
		$s     = SHN_Settings::get();
		$fixed = SHN_Courier_Api::endpoint_fixed();
		$admin = current_user_can( 'manage_options' );
		$state = array(
			'constant'          => __( 'από το wp-config.php', 'shipping-notes' ),
			'stored'            => __( 'αποθηκευμένο ✓', 'shipping-notes' ),
			'none'              => __( 'δεν έχει οριστεί', 'shipping-notes' ),
			'unreadable'        => __( 'δεν διαβάζεται (άλλαξαν τα salts): γράψ’ το ξανά', 'shipping-notes' ),
			'other'             => __( 'για άλλη διεύθυνση ή κωδικούς: γράψ’ το ξανά', 'shipping-notes' ),
			'constant_endpoint' => __( 'από το wp-config.php, αλλά μόνο για τη βασική διεύθυνση ή το SHN_CA_ENDPOINT', 'shipping-notes' ),
		);
		?>
		<p class="description shn-mt-8"><?php esc_html_e( 'Vouchers κατευθείαν από την παραγγελία, μέσω της υπηρεσίας (web service) της μεταφορικής, χωρίς Excel. Στην παραγγελία: «Δημιουργία voucher», ετικέτα PDF, κατάσταση αποστολής και ακύρωση. Ο αριθμός μπαίνει στην παρακολούθηση και φτάνει στον πελάτη με το email «Ολοκληρωμένη παραγγελία». Πρώτη μεταφορική: AllOver (υπηρεσία PEL).', 'shipping-notes' ); ?></p>
		<form method="post" autocomplete="off">
			<?php self::nonce_field(); ?>
			<input type="hidden" name="shn_action" value="save_courier_api" />

			<h2 class="shn-h2"><?php esc_html_e( 'Λειτουργία', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<label class="shn-check"><input type="radio" name="shn_ca_mode" value="off" <?php checked( $s['ca_mode'], 'off' ); ?> /> <?php esc_html_e( 'Ανενεργό', 'shipping-notes' ); ?></label>
				<label class="shn-check"><input type="radio" name="shn_ca_mode" value="test" <?php checked( $s['ca_mode'], 'test' ); ?> /> <?php esc_html_e( 'Δοκιμή: κωδικοί δοκιμής (π.χ. demo χρήστης της μεταφορικής), ο αριθμός μένει μόνο στην παραγγελία', 'shipping-notes' ); ?></label>
				<label class="shn-check"><input type="radio" name="shn_ca_mode" value="live" <?php checked( $s['ca_mode'], 'live' ); ?> /> <?php esc_html_e( 'Live: πραγματικά vouchers (χρεώνονται), ο αριθμός φτάνει στον πελάτη', 'shipping-notes' ); ?></label>
				<p class="description"><?php esc_html_e( 'Εργαλείο του διαχειριστή: ο επισκέπτης δεν βλέπει τίποτα και καμία σελίδα του site δεν καλεί τη μεταφορική.', 'shipping-notes' ); ?></p>
			</div>

			<h2 class="shn-h2"><?php esc_html_e( 'Μεταφορική', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<select name="shn_ca_carrier"><option value=""><?php esc_html_e( '— διάλεξε —', 'shipping-notes' ); ?></option>
				<?php
				foreach ( $s['tr_carriers'] as $c ) {
					echo '<option value="' . esc_attr( $c['id'] ) . '" ' . selected( $s['ca_carrier'], $c['id'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
				}
				?>
				</select>
				<p class="description"><?php esc_html_e( 'Το κουτί εμφανίζεται στις παραγγελίες που ο τρόπος αποστολής τους πάει σε αυτή τη μεταφορική (καρτέλα «Παρακολούθηση»). Υπηρεσία: AllOver (PEL).', 'shipping-notes' ); ?></p>
				<p class="shn-field"><span><?php esc_html_e( 'Διεύθυνση υπηρεσίας', 'shipping-notes' ); ?></span>
					<input type="text" class="regular-text code" name="shn_ca_endpoint" value="<?php echo esc_attr( SHN_Courier_Api::endpoint() ); ?>" <?php disabled( $fixed || ! $admin ); ?> /></p>
				<p class="description"><?php echo esc_html( $fixed ? __( 'Ορίζεται στο wp-config.php (SHN_CA_ENDPOINT).', 'shipping-notes' ) : __( 'Κενό = η βασική της AllOver. Αλλάζει μόνο από διαχειριστή του site· η αλλαγή σβήνει τα αποθηκευμένα συνθηματικά.', 'shipping-notes' ) ); ?></p>
				<?php if ( SHN_Courier_Api::is_plain_http() ) : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'Η διεύθυνση είναι http:// χωρίς κρυπτογράφηση: ο κωδικός χρήστη, το συνθηματικό και τα στοιχεία των πελατών (όνομα, διεύθυνση, τηλέφωνο) περνούν ανοιχτά στο internet. Ρώτα τη μεταφορική για διεύθυνση https:// και γράψε την εδώ.', 'shipping-notes' ); ?></p></div>
					<?php self::checkbox( 'shn_ca_http_ok', $s['ca_http_ok'], __( 'Το ξέρω· επιτρέπεται το live με http://', 'shipping-notes' ) ); ?>
				<?php endif; ?>
			</div>

			<?php
			foreach ( array(
				'live' => __( 'Κωδικοί live', 'shipping-notes' ),
				'test' => __( 'Κωδικοί δοκιμής', 'shipping-notes' ),
			) as $set => $title ) {
				$st = SHN_Courier_Api::secret_state( $set );
				echo '<h2 class="shn-h2">' . esc_html( $title ) . '</h2><div class="shn-zone">';
				echo '<p class="shn-field"><span>' . esc_html__( 'Κωδικός πελάτη', 'shipping-notes' ) . '</span><input type="text" class="code" name="shn_ca_' . esc_attr( $set ) . '_pel" value="' . esc_attr( $s[ 'ca_' . $set . '_pel' ] ) . '" maxlength="40" /></p>';
				echo '<p class="shn-field"><span>' . esc_html__( 'Κωδικός διεύθυνσης αποστολέα', 'shipping-notes' ) . '</span><input type="text" class="code" name="shn_ca_' . esc_attr( $set ) . '_sub" value="' . esc_attr( $s[ 'ca_' . $set . '_sub' ] ) . '" maxlength="40" /></p>';
				echo '<p class="shn-field"><span>' . esc_html__( 'Κωδικός χρήστη', 'shipping-notes' ) . '</span><input type="text" class="code" inputmode="numeric" name="shn_ca_' . esc_attr( $set ) . '_user" value="' . esc_attr( $s[ 'ca_' . $set . '_user' ] ) . '" maxlength="20" /></p>';
				if ( SHN_Courier_Api::from_constant( $set ) ) {
					echo '<p class="shn-field"><span>' . esc_html__( 'Συνθηματικό', 'shipping-notes' ) . '</span>' . esc_html( $state[ $st ] ?? '' ) . ' <code>' . esc_html( SHN_Courier_Api::PASS_CONST[ $set ] ) . '</code></p>';
				} else {
					echo '<p class="shn-field"><span>' . esc_html__( 'Συνθηματικό', 'shipping-notes' ) . '</span><input type="password" name="shn_ca_' . esc_attr( $set ) . '_pass" value="" autocomplete="new-password" /> <em>' . esc_html( $state[ $st ] ?? '' ) . '</em></p>';
					echo '<p class="description">' . esc_html__( 'Κενό = μένει το τωρινό. Δεν εμφανίζεται ποτέ ξανά. Ή όρισέ το στο wp-config.php:', 'shipping-notes' ) . ' <code>define( \'' . esc_html( SHN_Courier_Api::PASS_CONST[ $set ] ) . '\', \'…\' );</code></p>';
					self::checkbox( 'shn_ca_' . $set . '_forget', false, __( 'Διαγραφή του αποθηκευμένου συνθηματικού', 'shipping-notes' ) );
				}
				echo '</div>';
			}
			if ( ! SHN_Courier_Api::can_seal() ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Το wp-config.php δεν έχει δικά του salts (ή λείπει το OpenSSL): το συνθηματικό δεν αποθηκεύεται στη βάση. Όρισέ το ως σταθερά στο wp-config.php.', 'shipping-notes' ) . '</p></div>';
			}
			?>

			<h2 class="shn-h2"><?php esc_html_e( 'Προεπιλογές αποστολής', 'shipping-notes' ); ?></h2>
			<div class="shn-zone">
				<p class="shn-field"><span><?php esc_html_e( 'Δέματα', 'shipping-notes' ); ?></span><input type="number" min="1" max="99" step="1" name="shn_ca_pieces" value="<?php echo (int) $s['ca_pieces']; ?>" style="width:5em" /></p>
				<p class="shn-field"><span><?php esc_html_e( 'Βάρος (kg)', 'shipping-notes' ); ?></span><input type="text" inputmode="decimal" name="shn_ca_weight" value="<?php echo esc_attr( wc_format_localized_decimal( $s['ca_weight'] ) ); ?>" style="width:6em" /></p>
				<?php self::checkbox( 'shn_ca_weight_products', $s['ca_weight_products'], __( 'Βάρος από τα προϊόντα της παραγγελίας, όταν έχουν (αλλιώς το παραπάνω)', 'shipping-notes' ) ); ?>
				<p class="shn-field"><span><?php esc_html_e( 'Κωδικοί επιβαρύνσεων', 'shipping-notes' ); ?></span>
				<?php
				foreach ( array( 0, 1, 2 ) as $i ) {
					echo '<input type="number" min="0" max="999" step="1" name="shn_ca_sur[]" value="' . (int) $s['ca_sur'][ $i ] . '" style="width:5em" /> ';
				}
				?>
				</p>
				<p class="description"><?php esc_html_e( 'Τους δίνει η μεταφορική (0 = κανένας).', 'shipping-notes' ); ?></p>
				<p><strong><?php esc_html_e( 'Αντικαταβολή για τους τρόπους πληρωμής', 'shipping-notes' ); ?></strong></p>
				<?php
				foreach ( self::gateways() as $id => $title ) {
					echo '<label class="shn-check"><input type="checkbox" name="shn_ca_cod[]" value="' . esc_attr( $id ) . '" ' . checked( in_array( $id, $s['ca_cod'], true ), true, false ) . ' /> ' . esc_html( $title ) . ' <code>' . esc_html( $id ) . '</code></label>';
				}
				self::checkbox( 'shn_ca_note', $s['ca_note'], __( 'Η σημείωση του πελάτη στα σχόλια του voucher (μετά τον αριθμό παραγγελίας)', 'shipping-notes' ) );
				self::checkbox( 'shn_ca_complete', $s['ca_complete'], __( 'Live: η παραγγελία γίνεται «Ολοκληρωμένη» μόλις φτιαχτεί το voucher (φεύγει το email με τον αριθμό)', 'shipping-notes' ) );
				?>
			</div>

			<p class="shn-submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Αποθήκευση ρυθμίσεων', 'shipping-notes' ); ?></button></p>
		</form>

		<h2 class="shn-h2"><?php esc_html_e( 'Έλεγχος σύνδεσης', 'shipping-notes' ); ?></h2>
		<div class="shn-zone">
			<form method="post">
				<?php self::nonce_field(); ?>
				<input type="hidden" name="shn_action" value="ca_ping" />
				<p class="description"><?php esc_html_e( 'Ρωτά την υπηρεσία για έναν αριθμό που δεν υπάρχει (ιχνηλάτηση, χωρίς κωδικούς): δείχνει μόνο αν η διεύθυνση απαντά. Δεν φτιάχνει τίποτα.', 'shipping-notes' ); ?></p>
				<p class="shn-submit"><button type="submit" class="button"><?php esc_html_e( 'Έλεγχος σύνδεσης', 'shipping-notes' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tab: tools
	 * ------------------------------------------------------------------- */

	private static function render_tools(): void {
		?>
		<h2 class="shn-h2"><?php esc_html_e( 'Backup ρυθμίσεων', 'shipping-notes' ); ?></h2>
		<div class="shn-zone">
			<form method="post" enctype="multipart/form-data" class="shn-inline-form">
				<?php wp_nonce_field( self::NONCE_BAK, 'shn_backup_nonce' ); ?>
				<input type="file" name="shn_import_file" accept=".json,application/json" />
				<button type="submit" name="shn_import" value="1" class="button"><?php esc_html_e( 'Εισαγωγή ρυθμίσεων (JSON)', 'shipping-notes' ); ?></button>
			</form>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=tools&shn_export=1' ), self::NONCE_BAK ) ); ?>"><?php esc_html_e( 'Εξαγωγή ρυθμίσεων (JSON)', 'shipping-notes' ); ?></a>
			<p class="description shn-mt-8"><?php esc_html_e( 'Οι ρυθμίσεις των μεθόδων και των ζωνών δείχνουν σε IDs του WooCommerce: σε άλλο site ίσως χρειαστεί να τις ξαναδείς. Οι τιμές προϊόντων και κατηγοριών δεν μπαίνουν στο backup.', 'shipping-notes' ); ?></p>
		</div>

		<h2 class="shn-h2"><?php esc_html_e( 'Shortcodes και μπλοκ', 'shipping-notes' ); ?></h2>
		<div class="shn-zone">
			<table class="widefat striped shn-table">
				<tbody>
					<tr><td><code>[nox_free_shipping]</code></td><td><?php esc_html_e( 'Το μήνυμα δωρεάν αποστολής για το καλάθι του επισκέπτη, οπουδήποτε. Ανανεώνεται μαζί με το καλάθι.', 'shipping-notes' ); ?></td></tr>
					<tr><td><code>[nox_delivery]</code> · <code>[nox_delivery id="123"]</code></td><td><?php esc_html_e( 'Ο χρόνος παράδοσης του τρέχοντος ή ενός συγκεκριμένου προϊόντος.', 'shipping-notes' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Μπλοκ', 'shipping-notes' ); ?></td><td><?php esc_html_e( '«Δωρεάν αποστολή (Shipping Notes)» και «Χρόνος παράδοσης (Shipping Notes)», στην ομάδα WooCommerce του editor.', 'shipping-notes' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Φίλτρα', 'shipping-notes' ); ?></td><td><code>shn_text</code> · <code>shn_threshold</code> · <code>shn_available_from</code> · <code>shn_partner_package</code> · <code>shn_partner_rate</code> · <code>shn_partner_product</code> · <code>shn_tracking_numbers</code> · <code>shn_tracking_url</code></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/* =====================================================================
	 * POST routes (admin_init, PRG)
	 * =================================================================== */

	private static function nonce_field(): void {
		wp_nonce_field( self::NONCE, self::NONCE_FIELD );
	}

	public static function route(): void {
		if ( self::SLUG !== self::current_page() ) {
			return;
		}

		// Import (own nonce, multipart form).
		if ( isset( $_POST['shn_import'] ) ) {
			if ( ! isset( $_POST['shn_backup_nonce'] )
				|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['shn_backup_nonce'] ) ), self::NONCE_BAK )
				|| ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'shipping-notes' ) );
			}
			self::redirect( 'tools', self::do_import() );
		}

		if ( ! isset( $_POST[ self::NONCE_FIELD ], $_POST['shn_action'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) || ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'shipping-notes' ) );
		}

		switch ( sanitize_key( wp_unslash( $_POST['shn_action'] ) ) ) {
			case 'save_free':
				self::redirect( 'free', self::do_save_free() );
				break;
			case 'save_delivery':
				self::redirect( 'delivery', self::do_save_delivery() );
				break;
			case 'greek_holidays':
				self::redirect( 'delivery', self::do_greek_holidays() );
				break;
			case 'save_parcels':
				self::redirect( 'parcels', self::do_save_parcels() );
				break;
			case 'save_rules':
				self::redirect( 'rules', self::do_save_rules() );
				break;
			case 'save_tracking':
				self::redirect( 'tracking', self::do_save_tracking() );
				break;
			case 'save_courier':
				self::redirect( 'courier', self::do_save_courier() );
				break;
			case 'cx_export':
				self::redirect( 'courier', self::do_cx_export() );
				break;
			case 'cx_numbers':
				self::redirect( 'courier', self::do_cx_numbers() );
				break;
			case 'save_courier_api':
				self::redirect( 'courier_api', self::do_save_courier_api() );
				break;
			case 'ca_ping':
				self::redirect( 'courier_api', self::do_ca_ping() );
				break;
			default:
				self::redirect( 'free', array( self::msg( 'error', __( 'Άγνωστη ενέργεια.', 'shipping-notes' ) ) ) );
		}
	}

	private static function msg( string $type, string $text ): array {
		return array(
			'type' => $type,
			'text' => $text,
		);
	}

	private static function redirect( string $tab, array $msgs ): void {
		set_transient( 'shn_aui_msg_' . get_current_user_id(), $msgs, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $tab ) );
		exit;
	}

	/** A posted scalar, unslashed (callers sanitize). */
	private static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in route().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
	}

	/** A posted array, unslashed (sanitized by SHN_Settings::sanitize()). */
	private static function post_array( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified in route(), sanitized by SHN_Settings::sanitize().
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
	}

	/** Posted texts of the given keys merged into $raw. */
	private static function posted_texts( array $raw, array $keys ): array {
		$t = self::post_array( 'shn_t' );
		foreach ( $keys as $k ) {
			if ( isset( $t[ $k ] ) && is_array( $t[ $k ] ) ) {
				$raw[ $k ] = array(
					'el' => isset( $t[ $k ]['el'] ) && is_string( $t[ $k ]['el'] ) ? $t[ $k ]['el'] : '',
					'en' => isset( $t[ $k ]['en'] ) && is_string( $t[ $k ]['en'] ) ? $t[ $k ]['en'] : '',
				);
			}
		}
		return $raw;
	}

	private static function do_save_free(): array {
		$raw              = SHN_Settings::get();
		$raw['lang']      = sanitize_key( self::post( 'shn_lang' ) );
		$raw['fs_mode']   = sanitize_key( self::post( 'shn_fs_mode' ) );
		$raw['fs_source'] = sanitize_key( self::post( 'shn_fs_source' ) );
		$raw['fs_fixed']  = self::local_amount( self::post( 'shn_fs_fixed' ) );
		$raw['fs_zones']  = array();
		foreach ( self::post_array( 'shn_fs_zones' ) as $zid => $v ) {
			$raw['fs_zones'][ $zid ] = is_string( $v ) ? self::local_amount( $v ) : 0;
		}
		$raw['fs_cart_pos'] = sanitize_key( self::post( 'shn_fs_cart_pos' ) );
		foreach ( array( 'fs_cart', 'fs_minicart', 'fs_checkout', 'fs_block_cart', 'fs_block_checkout', 'fs_bar', 'fs_show_empty', 'fs_show_won', 'fs_sg', 'fs_product' ) as $k ) {
			$raw[ $k ] = '1' === self::post( 'shn_' . $k );
		}
		$raw['fs_color']  = self::post( 'shn_fs_color' );
		$raw['fs_sg_ids'] = array_filter( array_map( 'trim', explode( ',', self::post( 'shn_fs_sg_ids' ) ) ), 'strlen' );
		$raw['fs_sg_max'] = self::post( 'shn_fs_sg_max' );
		$raw              = self::posted_texts( $raw, array( 'fs_t_empty', 'fs_t_left', 'fs_t_won', 'fs_t_sg_title', 'fs_t_sg_add', 'fs_t_p_left', 'fs_t_p_won' ) );

		SHN_Settings::save( $raw );
		$s    = SHN_Settings::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );
		if ( 'fixed' === $s['fs_source'] && $s['fs_fixed'] <= 0 ) {
			$msgs[] = self::msg( 'warning', __( 'Διάλεξες σταθερό ποσό χωρίς ποσό: το μήνυμα δεν εμφανίζεται.', 'shipping-notes' ) );
		}
		if ( '' !== trim( self::post( 'shn_fs_color' ) ) && '' === $s['fs_color'] ) {
			$msgs[] = self::msg( 'warning', __( 'Το χρώμα θέλει μορφή #rrggbb: αγνοήθηκε.', 'shipping-notes' ) );
		}
		if ( 'off' !== $s['fs_mode'] && 'auto' === $s['fs_source'] ) {
			$any = false;
			foreach ( SHN_Threshold::zones() as $zone ) {
				if ( null !== SHN_Threshold::rule( $zone ) ) {
					$any = true;
					break;
				}
			}
			if ( ! $any ) {
				$msgs[] = self::msg( 'warning', __( 'Καμία ζώνη δεν έχει ενεργή «Δωρεάν αποστολή» με ελάχιστο ποσό: το μήνυμα δεν θα εμφανιστεί πουθενά.', 'shipping-notes' ) );
			}
		}
		return $msgs;
	}

	/**
	 * Amount typed by a person: with the store's separators ("1.234,50" in a
	 * Greek store), or with a lone comma as the decimal mark ("99,50").
	 */
	private static function local_amount( string $v ): float {
		$v = trim( $v );
		if ( '' === $v ) {
			return 0.0;
		}
		if ( false !== strpos( $v, ',' ) && false === strpos( $v, '.' ) && 1 === substr_count( $v, ',' ) ) {
			return SHN_Settings::amount( str_replace( ',', '.', $v ) );
		}
		return SHN_Settings::amount( wc_format_decimal( $v ) );
	}

	private static function do_save_delivery(): array {
		$raw                   = SHN_Settings::get();
		$raw['lang']           = sanitize_key( self::post( 'shn_lang' ) );
		$raw['dl_mode']        = sanitize_key( self::post( 'shn_dl_mode' ) );
		$raw['dl_zone']        = (int) self::post( 'shn_dl_zone' );
		$raw['dl_methods']     = self::post_array( 'shn_m' );
		$raw['dl_prep_min']    = self::post( 'shn_dl_prep_min' );
		$raw['dl_prep_max']    = self::post( 'shn_dl_prep_max' );
		$raw['dl_bo']          = '1' === self::post( 'shn_dl_bo' );
		$raw['dl_bo_min']      = self::post( 'shn_dl_bo_min' );
		$raw['dl_bo_max']      = self::post( 'shn_dl_bo_max' );
		$raw['dl_cutoff']      = self::post( 'shn_dl_cutoff' );
		$raw['dl_workdays']    = self::post_array( 'shn_dl_workdays' );
		$raw['dl_holidays']    = self::post( 'shn_dl_holidays' );
		$raw['dl_format']      = sanitize_key( self::post( 'shn_dl_format' ) );
		$raw['dl_position']    = sanitize_key( self::post( 'shn_dl_position' ) );
		$raw['dl_dates']       = '1' === self::post( 'shn_dl_dates' );
		$raw['dl_cutoff_line'] = '1' === self::post( 'shn_dl_cutoff_line' );
		$raw                   = self::posted_texts( $raw, array( 'dl_t_est', 'dl_t_item', 'dl_t_title', 'dl_t_one', 'dl_t_many', 'dl_t_dates', 'dl_t_item_dates', 'dl_t_cutoff', 'dl_t_preorder' ) );

		SHN_Settings::save( $raw );
		$s    = SHN_Settings::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );

		$typed = trim( self::post( 'shn_dl_cutoff' ) );
		if ( '' !== $typed && ( ! preg_match( '/^(\d{1,2})[:.](\d{2})(?::\d{2})?$/', $typed, $tm ) || (int) $tm[1] > 23 || (int) $tm[2] > 59 ) ) {
			$msgs[] = self::msg( 'warning', __( 'Η ώρα cut-off θέλει μορφή ΩΩ:ΛΛ: κρατήθηκε η προηγούμενη.', 'shipping-notes' ) );
		}
		$lines = array_filter( preg_split( '/[\s,;]+/', self::post( 'shn_dl_holidays' ) ) );
		if ( count( $lines ) > count( $s['dl_holidays'] ) ) {
			$msgs[] = self::msg( 'warning', __( 'Κάποιες αργίες ήταν άκυρες, διπλές ή περασμένες και αγνοήθηκαν.', 'shipping-notes' ) );
		}
		if ( ! $s['dl_workdays'] ) {
			$msgs[] = self::msg( 'warning', __( 'Δεν υπάρχει καμία εργάσιμη: ο χρόνος παράδοσης δεν εμφανίζεται.', 'shipping-notes' ) );
		}
		if ( 'off' !== $s['dl_mode'] && ! SHN_Delivery::methods() ) {
			$msgs[] = self::msg( 'warning', __( 'Η ζώνη της σελίδας προϊόντος δεν έχει μέθοδο με ημέρες μεταφοράς: ο χρόνος παράδοσης δεν εμφανίζεται.', 'shipping-notes' ) );
		}
		return $msgs;
	}

	private static function do_save_parcels(): array {
		$raw            = SHN_Settings::get();
		$raw['lang']    = sanitize_key( self::post( 'shn_lang' ) );
		$raw['mx_mode'] = sanitize_key( self::post( 'shn_mx_mode' ) );
		foreach ( array( 'mx_printful', 'mx_names', 'mx_notice', 'mx_labels', 'mx_dates', 'mx_order', 'mx_hint' ) as $k ) {
			$raw[ $k ] = '1' === self::post( 'shn_' . $k );
		}
		$raw['mx_classes'] = self::post_array( 'shn_mx_classes' );
		$raw['mx_color']   = self::post( 'shn_mx_color' );
		$raw['mx_map']     = array_values( self::post_array( 'shn_mx_map' ) );
		$raw               = self::posted_texts( $raw, array( 'mx_t_partner', 'mx_t_own', 'mx_t_notice', 'mx_t_order', 'mx_t_hint', 'mx_t_eta' ) );

		SHN_Settings::save( $raw );
		$s    = SHN_Settings::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );
		if ( '' !== trim( self::post( 'shn_mx_color' ) ) && '' === $s['mx_color'] ) {
			$msgs[] = self::msg( 'warning', __( 'Το χρώμα θέλει μορφή #rrggbb: αγνοήθηκε.', 'shipping-notes' ) );
		}
		if ( 'off' !== $s['mx_mode'] && ! $s['mx_printful'] && ! $s['mx_classes'] ) {
			$msgs[] = self::msg( 'warning', __( 'Δεν διάλεξες ούτε τα δέματα της Printful ούτε κλάση αποστολής: κανένα δέμα δεν θεωρείται του συνεργάτη.', 'shipping-notes' ) );
		}
		if ( 'off' !== $s['mx_mode'] && $s['mx_hint'] && ! $s['mx_classes'] ) {
			$msgs[] = self::msg( 'warning', __( 'Η ένδειξη στη σελίδα προϊόντος θέλει κλάση αποστολής: δεν εμφανίζεται.', 'shipping-notes' ) );
		}
		return $msgs;
	}

	private static function do_save_rules(): array {
		$raw                     = SHN_Settings::get();
		$raw['lang']             = sanitize_key( self::post( 'shn_lang' ) );
		$raw['sr_mode']          = sanitize_key( self::post( 'shn_sr_mode' ) );
		$raw['sr_tax']           = sanitize_key( self::post( 'shn_sr_tax' ) );
		$raw['sr_fee']           = self::local_amount( self::post( 'shn_sr_fee' ) );
		$raw['sr_fee_large']     = self::local_amount( self::post( 'shn_sr_fee_large' ) );
		$raw['sr_classes']       = self::post_array( 'shn_sr_classes' );
		$raw['sr_large_classes'] = self::post_array( 'shn_sr_large_classes' );
		$raw['sr_cats']          = self::post_array( 'shn_sr_cats' );
		$raw                     = self::posted_texts( $raw, array( 'sr_t_label', 'sr_t_p_partner', 'sr_t_p_none' ) );

		SHN_Settings::save( $raw );
		$s    = SHN_Settings::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );
		if ( 'off' !== $s['sr_mode'] && ! $s['sr_classes'] && ! $s['mx_printful'] ) {
			$msgs[] = self::msg( 'warning', __( 'Δεν διάλεξες κλάση αποστολής και το δέμα της Printful είναι κλειστό στα «Δέματα»: κανένα προϊόν δεν θεωρείται κατά παραγγελία.', 'shipping-notes' ) );
		}
		if ( 'off' !== $s['sr_mode'] && $s['sr_large_classes'] && $s['sr_fee_large'] <= 0 ) {
			$msgs[] = self::msg( 'warning', __( 'Διάλεξες κλάσεις για μεγάλα προϊόντα χωρίς χρέωση: ισχύει η απλή χρέωση.', 'shipping-notes' ) );
		}
		return $msgs;
	}

	private static function do_save_tracking(): array {
		$raw            = SHN_Settings::get();
		$raw['lang']    = sanitize_key( self::post( 'shn_lang' ) );
		$raw['tr_mode'] = sanitize_key( self::post( 'shn_tr_mode' ) );
		foreach ( array( 'tr_boxnow', 'tr_warn', 'tr_note', 'tr_account' ) as $k ) {
			$raw[ $k ] = '1' === self::post( 'shn_' . $k );
		}
		$posted             = array_values( self::post_array( 'shn_tr_carriers' ) );
		$raw['tr_carriers'] = $posted;
		$methods            = array();
		foreach ( self::post_array( 'shn_tr_methods' ) as $method => $carrier ) {
			if ( is_string( $carrier ) && '' !== $carrier ) {
				$methods[ (string) $method ] = $carrier;
			}
		}
		$raw['tr_methods'] = $methods;
		$raw               = self::posted_texts( $raw, array( 'tr_t_title', 'tr_t_line', 'tr_t_button', 'tr_t_copy' ) );

		SHN_Settings::save( $raw );
		$s    = SHN_Settings::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );
		$kept = 0;
		foreach ( $posted as $row ) {
			if ( is_array( $row ) && ( '' !== trim( (string) ( $row['name'] ?? '' ) ) || '' !== trim( (string) ( $row['url'] ?? '' ) ) ) ) {
				++$kept;
			}
		}
		if ( $kept > count( $s['tr_carriers'] ) ) {
			$msgs[] = self::msg( 'warning', __( 'Κάποια μεταφορική δεν αποθηκεύτηκε: θέλει όνομα και διεύθυνση https.', 'shipping-notes' ) );
		}
		if ( 'off' !== $s['tr_mode'] && ! $s['tr_methods'] ) {
			$msgs[] = self::msg( 'warning', __( 'Κανένας τρόπος αποστολής δεν έχει μεταφορική: μόνο οι αριθμοί που γράφεις στην παραγγελία φτάνουν στον πελάτη.', 'shipping-notes' ) );
		}
		return $msgs;
	}

	private static function do_save_courier(): array {
		$raw               = SHN_Settings::get();
		$raw['cx_mode']    = sanitize_key( self::post( 'shn_cx_mode' ) );
		$raw['cx_carrier'] = sanitize_key( self::post( 'shn_cx_carrier' ) );
		$raw['cx_cod']     = array_values( array_filter( self::post_array( 'shn_cx_cod' ), 'is_string' ) );
		$raw['cx_note']    = '1' === self::post( 'shn_cx_note' );
		SHN_Settings::save( $raw );
		$s    = SHN_Settings::get();
		$msgs = array( self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );
		if ( 'on' === $s['cx_mode'] && '' === $s['cx_carrier'] ) {
			$msgs[] = self::msg( 'warning', __( 'Διάλεξε μεταφορική για να δεις τις παραγγελίες.', 'shipping-notes' ) );
		} elseif ( 'on' === $s['cx_mode'] && ! in_array( $s['cx_carrier'], $s['tr_methods'], true ) ) {
			$msgs[] = self::msg( 'warning', __( 'Κανένας τρόπος αποστολής δεν πάει σε αυτή τη μεταφορική (καρτέλα «Παρακολούθηση»): η λίστα θα είναι άδεια.', 'shipping-notes' ) );
		}
		return $msgs;
	}

	private static function do_save_courier_api(): array {
		self::ca_load();
		$old  = SHN_Settings::get();
		$raw  = $old;
		$msgs = array();
		$raw['ca_mode']    = sanitize_key( self::post( 'shn_ca_mode' ) );
		$raw['ca_carrier'] = sanitize_key( self::post( 'shn_ca_carrier' ) );
		if ( ! SHN_Courier_Api::endpoint_fixed() && current_user_can( 'manage_options' ) ) {
			$e = trim( self::post( 'shn_ca_endpoint' ) );
			if ( '' === $e || SHN_Allover_Pel::ENDPOINT === $e ) {
				$raw['ca_endpoint'] = '';
			} elseif ( '' !== SHN_Settings::endpoint( $e ) ) {
				$raw['ca_endpoint'] = SHN_Settings::endpoint( $e );
			} else {
				$msgs[] = self::msg( 'error', __( 'Η διεύθυνση της υπηρεσίας δεν είναι έγκυρη (http:// ή https://, χωρίς χρήστη ή παραμέτρους): κράτησα την παλιά.', 'shipping-notes' ) );
			}
		}
		$raw['ca_http_ok'] = '1' === self::post( 'shn_ca_http_ok' );
		foreach ( array( 'live', 'test' ) as $set ) {
			foreach ( array( 'pel', 'sub', 'user' ) as $f ) {
				$raw[ 'ca_' . $set . '_' . $f ] = trim( self::post( 'shn_ca_' . $set . '_' . $f ) );
			}
		}
		$raw['ca_pieces']          = self::post( 'shn_ca_pieces' );
		$raw['ca_weight']          = self::local_amount( self::post( 'shn_ca_weight' ) );
		$raw['ca_weight_products'] = '1' === self::post( 'shn_ca_weight_products' );
		$raw['ca_sur']             = array_values( array_filter( self::post_array( 'shn_ca_sur' ), 'is_scalar' ) );
		$raw['ca_cod']             = array_values( array_filter( self::post_array( 'shn_ca_cod' ), 'is_string' ) );
		$raw['ca_note']            = '1' === self::post( 'shn_ca_note' );
		$raw['ca_complete']        = '1' === self::post( 'shn_ca_complete' );
		SHN_Settings::save( $raw );
		$s = SHN_Settings::get();
		foreach ( array( 'live', 'test' ) as $set ) {
			foreach ( array( 'pel', 'sub', 'user' ) as $f ) {
				$k = 'ca_' . $set . '_' . $f;
				if ( '' !== $raw[ $k ] && '' === $s[ $k ] ) {
					$msgs[] = self::msg( 'error', 'user' === $f ? __( 'Ο κωδικός χρήστη δέχεται μόνο ψηφία.', 'shipping-notes' ) : __( 'Οι κωδικοί δέχονται μόνο γράμματα, ψηφία, - και _.', 'shipping-notes' ) );
				}
			}
		}
		self::ca_forget( $old, $s );
		foreach ( array( 'live', 'test' ) as $set ) {
			if ( SHN_Courier_Api::from_constant( $set ) ) {
				continue;
			}
			if ( '1' === self::post( 'shn_ca_' . $set . '_forget' ) ) {
				SHN_Courier_Api::delete_secret( $set );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified in route(); a password is kept byte for byte.
			$pass = isset( $_POST[ 'shn_ca_' . $set . '_pass' ] ) && is_string( $_POST[ 'shn_ca_' . $set . '_pass' ] ) ? (string) wp_unslash( $_POST[ 'shn_ca_' . $set . '_pass' ] ) : '';
			if ( '' === $pass ) {
				continue;
			}
			if ( strlen( $pass ) > 200 || preg_match( '/[\x00-\x1F\x7F]/', $pass ) ) {
				$msgs[] = self::msg( 'error', __( 'Το συνθηματικό δεν αποθηκεύτηκε (μη έγκυροι χαρακτήρες ή πάνω από 200).', 'shipping-notes' ) );
			} elseif ( ! SHN_Courier_Api::put_secret( $set, $pass ) ) {
				$msgs[] = self::msg( 'error', __( 'Το συνθηματικό δεν αποθηκεύτηκε: χρειάζονται salts στο wp-config.php και OpenSSL. Όρισέ το ως σταθερά στο wp-config.php.', 'shipping-notes' ) );
			}
		}
		array_unshift( $msgs, self::msg( 'success', __( 'Οι ρυθμίσεις αποθηκεύτηκαν.', 'shipping-notes' ) ) );
		if ( 'off' !== $s['ca_mode'] && '' === $s['ca_carrier'] ) {
			$msgs[] = self::msg( 'warning', __( 'Διάλεξε μεταφορική: χωρίς αυτήν το κουτί δεν εμφανίζεται στις παραγγελίες.', 'shipping-notes' ) );
		} elseif ( 'off' !== $s['ca_mode'] && ! in_array( $s['ca_carrier'], $s['tr_methods'], true ) ) {
			$msgs[] = self::msg( 'warning', __( 'Κανένας τρόπος αποστολής δεν πάει σε αυτή τη μεταφορική (καρτέλα «Παρακολούθηση»): το κουτί δεν θα εμφανίζεται.', 'shipping-notes' ) );
		}
		if ( 'live' === $s['ca_mode'] && SHN_Courier_Api::is_plain_http() && ! $s['ca_http_ok'] ) {
			$msgs[] = self::msg( 'warning', __( 'Live με http://: τα vouchers δεν θα φτιάχνονται ώσπου να το επιβεβαιώσεις ή να μπει διεύθυνση https://.', 'shipping-notes' ) );
		}
		if ( 'live' === $s['ca_mode'] && is_wp_error( SHN_Courier_Api::auth( 'live' ) ) && ! ( SHN_Courier_Api::is_plain_http() && ! $s['ca_http_ok'] ) ) {
			$msgs[] = self::msg( 'warning', __( 'Live:', 'shipping-notes' ) . ' ' . SHN_Courier_Api::auth( 'live' )->get_error_message() );
		}
		if ( 'test' === $s['ca_mode'] && is_wp_error( SHN_Courier_Api::auth( 'test' ) ) ) {
			$msgs[] = self::msg( 'warning', __( 'Δοκιμή:', 'shipping-notes' ) . ' ' . SHN_Courier_Api::auth( 'test' )->get_error_message() );
		}
		return $msgs;
	}

	/** Asks the courier's tracking for a number that does not exist. */
	private static function do_ca_ping(): array {
		self::ca_load();
		$r = SHN_Allover_Pel::track( SHN_Courier_Api::endpoint(), '0000000000' );
		if ( $r['answered'] ) {
			return array( self::msg( 'success', __( 'Η υπηρεσία της μεταφορικής απαντά.', 'shipping-notes' ) ) );
		}
		return array( self::msg( 'error', $r['error'] ) );
	}

	/** Streams the .xlsx of the ticked orders, or returns why there is none. */
	private static function do_cx_export(): array {
		if ( ! class_exists( 'SHN_Courier_Export' ) ) {
			return array( self::msg( 'error', __( 'Το Courier (Excel) είναι ανενεργό.', 'shipping-notes' ) ) );
		}
		$orders = array();
		foreach ( array_slice( self::post_array( 'shn_cx_ids' ), 0, SHN_Courier_Export::MAX_ORDERS ) as $id ) {
			$o = is_scalar( $id ) ? wc_get_order( absint( $id ) ) : false;
			if ( $o instanceof WC_Order && ! $o instanceof WC_Order_Refund ) {
				$orders[] = $o;
			}
		}
		if ( ! $orders ) {
			return array( self::msg( 'warning', __( 'Δεν διάλεξες παραγγελία.', 'shipping-notes' ) ) );
		}
		$built = SHN_Courier_Export::build( $orders );
		if ( '' === $built['bytes'] ) {
			return array( self::msg( 'error', __( 'Καμία από τις παραγγελίες δεν μπορεί να εξαχθεί: δες τι λείπει στη λίστα.', 'shipping-notes' ) ) );
		}
		SHN_Courier_Export::send( $built );
		return array();
	}

	/** Reads the uploaded file or pasted rows and adds the voucher numbers. */
	private static function do_cx_numbers(): array {
		if ( ! class_exists( 'SHN_Courier_Export' ) ) {
			return array( self::msg( 'error', __( 'Το Courier (Excel) είναι ανενεργό.', 'shipping-notes' ) ) );
		}
		$rows = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified in route(); tmp path from PHP; parsed as data.
		$err  = isset( $_FILES['shn_cx_file']['error'] ) ? (int) $_FILES['shn_cx_file']['error'] : UPLOAD_ERR_NO_FILE;
		$size = isset( $_FILES['shn_cx_file']['size'] ) ? (int) $_FILES['shn_cx_file']['size'] : 0;
		if ( UPLOAD_ERR_NO_FILE !== $err ) {
			if ( UPLOAD_ERR_OK !== $err || $size <= 0 || $size > SHN_Courier_Export::MAX_UPLOAD || empty( $_FILES['shn_cx_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['shn_cx_file']['tmp_name'] ) ) {
				return array( self::msg( 'error', __( 'Το αρχείο δεν ανέβηκε (έως 2 MB, .xlsx ή .csv).', 'shipping-notes' ) ) );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded tmp file.
			$bytes = (string) file_get_contents( $_FILES['shn_cx_file']['tmp_name'] );
			if ( 0 === strpos( $bytes, "PK\x03\x04" ) ) {
				$rows = SHN_Courier_Export::read_xlsx( $bytes );
			} elseif ( 0 === strpos( $bytes, "\xD0\xCF\x11\xE0" ) ) {
				return array( self::msg( 'error', __( 'Αρχείο .xls: άνοιξέ το και αποθήκευσέ το ως .xlsx, ή αντέγραψε τις γραμμές.', 'shipping-notes' ) ) );
			} else {
				$rows = SHN_Courier_Export::parse_text( $bytes );
			}
		}
		// phpcs:enable
		$paste = self::post( 'shn_cx_paste' );
		if ( '' !== trim( $paste ) ) {
			$rows = array_merge( $rows, SHN_Courier_Export::parse_text( mb_substr( $paste, 0, 200000 ) ) );
		}
		if ( ! $rows ) {
			return array( self::msg( 'warning', __( 'Δεν βρέθηκαν γραμμές: ανέβασε αρχείο ή επικόλλησε γραμμές.', 'shipping-notes' ) ) );
		}
		$res  = SHN_Courier_Export::apply( $rows, '1' === self::post( 'shn_cx_complete' ) );
		$msgs = array();
		if ( $res['added'] ) {
			$list = array();
			foreach ( $res['added'] as $order => $number ) {
				$list[] = $order . ' → ' . $number;
			}
			/* translators: %s: orders and numbers */
			$msgs[] = self::msg( 'success', sprintf( __( 'Πέρασαν αριθμοί σε: %s', 'shipping-notes' ), implode( ', ', $list ) ) );
		}
		if ( $res['already'] ) {
			/* translators: %s: orders */
			$msgs[] = self::msg( 'info', sprintf( __( 'Είχαν ήδη τον αριθμό: %s', 'shipping-notes' ), implode( ', ', $res['already'] ) ) );
		}
		if ( $res['conflict'] ) {
			/* translators: %s: orders */
			$msgs[] = self::msg( 'warning', sprintf( __( 'Έχουν ήδη άλλον αριθμό αυτής της μεταφορικής και δεν άλλαξαν: %s', 'shipping-notes' ), implode( ', ', $res['conflict'] ) ) );
		}
		if ( $res['unknown'] ) {
			/* translators: %d: rows */
			$msgs[] = self::msg( 'info', sprintf( __( 'Γραμμές χωρίς παραγγελία που εξήχθη ή χωρίς αριθμό voucher: %d', 'shipping-notes' ), (int) $res['unknown'] ) );
		}
		if ( ! $res['added'] && ! $res['already'] && ! $res['conflict'] ) {
			$msgs[] = self::msg( 'warning', __( 'Κανένας αριθμός δεν ταίριαξε με παραγγελία που εξήχθη.', 'shipping-notes' ) );
		}
		return $msgs;
	}

	private static function do_greek_holidays(): array {
		$s    = SHN_Settings::get();
		$year = (int) wp_date( 'Y' );
		$add  = array_merge( SHN_Calendar::greek_holidays( $year ), SHN_Calendar::greek_holidays( $year + 1 ) );
		$old  = count( $s['dl_holidays'] );

		$s['dl_holidays'] = array_merge( $s['dl_holidays'], $add );
		SHN_Settings::save( $s );
		$new = count( SHN_Settings::get()['dl_holidays'] ) - $old;
		return array(
			self::msg(
				'success',
				sprintf( /* translators: %d: number of dates */ __( 'Προστέθηκαν %d αργίες.', 'shipping-notes' ), max( 0, $new ) )
			),
		);
	}

	/* =====================================================================
	 * Backup (export GET / import POST)
	 * =================================================================== */

	public static function route_export(): void {
		if ( self::SLUG !== self::current_page() || '' === self::q( 'shn_export' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( self::q( '_wpnonce' ), self::NONCE_BAK ) || ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Δεν έχεις δικαίωμα πρόσβασης σε αυτή τη σελίδα.', 'shipping-notes' ) );
		}
		$state = array(
			'plugin'  => 'shipping-notes',
			'version' => SHN_VERSION,
			'options' => array(
				SHN_Settings::OPT => SHN_Settings::get(),
			),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="shipping-notes-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON attachment.
		exit;
	}

	/**
	 * Strict import: the blob must be an object; it goes through
	 * SHN_Settings::sanitize() (the same validation as the forms). An invalid
	 * file leaves the current settings untouched and says so.
	 */
	private static function do_import(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified in route(); tmp path from PHP.
		$err  = isset( $_FILES['shn_import_file']['error'] ) ? (int) $_FILES['shn_import_file']['error'] : UPLOAD_ERR_NO_FILE;
		$size = isset( $_FILES['shn_import_file']['size'] ) ? (int) $_FILES['shn_import_file']['size'] : 0;
		if ( $size > self::MAX_IMPORT ) {
			return array( self::msg( 'error', __( 'Το αρχείο είναι πολύ μεγάλο.', 'shipping-notes' ) ) );
		}
		if ( UPLOAD_ERR_OK !== $err || $size <= 0 || empty( $_FILES['shn_import_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['shn_import_file']['tmp_name'] ) ) {
			return array( self::msg( 'error', __( 'Δεν επιλέχθηκε αρχείο JSON.', 'shipping-notes' ) ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded tmp file.
		$state = json_decode( (string) file_get_contents( $_FILES['shn_import_file']['tmp_name'] ), true );
		// phpcs:enable
		if ( ! is_array( $state ) ) {
			return array( self::msg( 'error', __( 'Το αρχείο δεν είναι έγκυρο JSON.', 'shipping-notes' ) ) );
		}
		$blob = isset( $state['options'][ SHN_Settings::OPT ] ) ? $state['options'][ SHN_Settings::OPT ] : null;
		if ( is_string( $blob ) ) {
			$blob = json_decode( $blob, true );
		}
		if ( ! is_array( $blob ) ) {
			return array( self::msg( 'error', __( 'Μη έγκυρο αρχείο backup (λείπουν οι ρυθμίσεις του Shipping Notes).', 'shipping-notes' ) ) );
		}
		$old = SHN_Settings::get();
		// Bible §11: the courier address (where passwords go) changes only
		// with manage_options, also through an import.
		if ( ! current_user_can( 'manage_options' ) ) {
			$blob['ca_endpoint'] = $old['ca_endpoint'];
		}
		SHN_Settings::save( $blob );
		self::ca_forget( $old, SHN_Settings::get() );
		return array( self::msg( 'success', __( 'Η εισαγωγή ολοκληρώθηκε.', 'shipping-notes' ) ) );
	}

	/* =====================================================================
	 * Notices
	 * =================================================================== */

	private static function take_msgs(): array {
		$raw = get_transient( 'shn_aui_msg_' . get_current_user_id() );
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			delete_transient( 'shn_aui_msg_' . get_current_user_id() );
			return $raw;
		}
		return array();
	}

	private static function print_notices( array $notices ): void {
		foreach ( $notices as $n ) {
			if ( ! is_array( $n ) || ! isset( $n['type'], $n['text'] ) ) {
				continue;
			}
			$type = in_array( $n['type'], array( 'success', 'warning', 'error', 'info' ), true ) ? $n['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible inline"><p>' . esc_html( (string) $n['text'] ) . '</p></div>';
		}
	}

	/* =====================================================================
	 * Footer (Bible §7 — identical pattern)
	 * =================================================================== */

	private static function footer(): void {
		?>
		<p class="shn-footer">
			<?php
			printf(
				/* translators: %s: author name */
				esc_html__( 'Made with ❤ by %s', 'shipping-notes' ),
				'<a href="https://koulaxizis.gr" target="_blank" rel="noopener noreferrer">Christos Koulaxizis</a>'
			);
			?>
			<span class="shn-muted"> · </span>
			<a href="https://glarolykoi.net" target="_blank" rel="noopener noreferrer">glarolykoi.net</a>
			<span class="shn-muted"> · </span>
			<?php esc_html_e( 'More plugins at', 'shipping-notes' ); ?>
			<a href="https://noxpress.tech" target="_blank" rel="noopener noreferrer">noxpress.tech</a>
		</p>
		<p class="shn-footer-cta">
			<a class="shn-kofi" href="https://noxpress.tech/support/" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( '♡ Στήριξε το Noxpress', 'shipping-notes' ); ?>
			</a>
			<a class="shn-footer-dash" href="<?php echo esc_url( admin_url( 'admin.php?page=noxpress' ) ); ?>">
				<?php esc_html_e( 'Noxpress Dashboard', 'shipping-notes' ); ?>
			</a>
		</p>
		<?php
	}
}
