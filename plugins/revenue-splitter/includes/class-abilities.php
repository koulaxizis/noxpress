<?php
/**
 * RS_Abilities — Revenue Splitter in the WordPress Abilities API (1.10.0).
 *
 * What the Reports, Ledger and Settings screens show, and the monthly
 * report emails, for an AI or a remote tool that runs abilities (e.g.
 * Site Bridge's ability_run), with the same capability (RS_Admin_UI::CAP)
 * and the same code paths:
 *
 *  revenue-splitter/report           the sales report of a period (read)
 *  revenue-splitter/balances         lifetime sales, other income,
 *                                    deductions, payments and what is owed, per beneficiary (read)
 *  revenue-splitter/monthly-status   who gets the monthly report, and
 *                                    whether last month's went out (read)
 *  revenue-splitter/monthly-preview  one beneficiary's monthly report, as
 *                                    figures (read)
 *  revenue-splitter/send-test        a test email to the site's admin address
 *  revenue-splitter/monthly-send     last month's reports, now (destructive:
 *                                    emails leave the site)
 *  revenue-splitter/ledger-add       other income, deductions or payments, several at
 *                                    once, validated as the Ledger form,
 *                                    all-or-nothing, with a dry run (1.13.0)
 *  revenue-splitter/ledger-delete    ledger entries by id, to undo an add
 *                                    (destructive, 1.13.0)
 *  revenue-splitter/contracts        the creators' contracts orOS sent, with
 *                                    today's state (read, 1.14.0)
 *  revenue-splitter/downloads        downloads of each creator's digital
 *                                    files (read, 1.16.0)
 *  revenue-splitter/copies-list      the copies register (read, 1.19.0)
 *  revenue-splitter/copies-add       a copies movement, with a dry run
 *                                    (1.19.0)
 *  revenue-splitter/copies-undo      undo a movement (destructive, 1.19.0)
 *  revenue-splitter/order-exclude    an order, or some of its lines,
 *                                    «Εκτός ποσοστών» (or back), with a
 *                                    dry run (1.23.0, RS_Exclude)
 *  revenue-splitter/split-get        a product's split and where it comes
 *                                    from (read, 1.26.0)
 *  revenue-splitter/split-set        set or remove a product's own split,
 *                                    validated as the product box, with a
 *                                    dry run (1.26.0)
 *  revenue-splitter/rate-overrides   the «Υπολογισμός με άλλο συντελεστή %»
 *                                    settings (read, 1.27.1)
 *  revenue-splitter/rate-override-set  set or remove one beneficiary's
 *                                    setting, validated as the Settings
 *                                    form, with a dry run (1.27.1)
 *  revenue-splitter/documents        the beneficiaries' documents, without
 *                                    the files (read, 1.28.0)
 *  revenue-splitter/document-add     add one document from an https url or
 *                                    base64, optional e-mail, with a dry
 *                                    run (1.28.0, RS_Documents)
 *  revenue-splitter/portal-access    who can reach the Author Portal: how
 *                                    many beneficiaries have an address on
 *                                    file, a key, the monthly report, and
 *                                    the names without an address (read,
 *                                    1.29.0)
 *  revenue-splitter/mailout-*        «RS Αποστολή»: preview, status (read),
 *                                    draft, test, schedule, control (1.30.0,
 *                                    registered by RS_Mailout)
 *  revenue-splitter/guide-get|set    the portal guide PDF (1.30.0, RS_Mailout)
 *  revenue-splitter/feedback-list    the portal ratings: summary and answers
 *                                    with names (read, 1.32.0, RS_Feedback)
 *  revenue-splitter/details-status   who has creator details and which
 *                                    payment method, never a value (read,
 *                                    1.31.0, registered by RS_Details)
 *  revenue-splitter/details-import-key|details-import
 *                                    sealed one-off import of creator
 *                                    details: values only as ciphertext in,
 *                                    field keys out (write, 1.33.0, RS_Details)
 *
 * Nothing here returns an email address or a portal key. Ledger notes are
 * returned only by ledger-add, for the entries the caller just gave.
 * Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class RS_Abilities {

	const CAT = 'noxpress';

	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/** The shared "noxpress" category, once for every Noxpress plugin. */
	public static function category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CAT ) ) {
			return;
		}
		wp_register_ability_category(
			self::CAT,
			array(
				'label'       => 'Noxpress',
				'description' => 'Operations of the Noxpress plugins.',
			)
		);
	}

	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$none = array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
			'default'              => array(),
		);
		$date = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$name = array(
			'type'        => 'string',
			'description' => 'A beneficiary\'s name, as in the products\' splits.',
		);
		$defs = array(
			'report'          => array(
				'label'       => 'Revenue Splitter: sales report',
				'description' => 'The report of the Reports screen for a period (local dates, inclusive; default the last 30 days; clamped to the sales start date): totals (gross, VAT, net), order count, each beneficiary\'s share, channels, warnings and, unless products is false, the products with their splits. Optional product_ids (at most 100). Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'date_start'  => $date,
						'date_end'    => $date,
						'product_ids' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'maxItems' => 100,
						),
						'products'    => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'report' ),
			),
			'balances'        => array(
				'label'       => 'Revenue Splitter: balances',
				'description' => 'Per beneficiary, all time: sales share, other income, deductions (ledger deductions plus the withholding of a «Υπολογισμός με άλλο συντελεστή %» setting, which is also given alone as withholding with withholding_reason) and payments from the ledger, and what remains payable (as "wp rs balance"). Optional name for one beneficiary. Reports are cached for 5 minutes. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'name' => $name ),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'balances' ),
			),
			'contracts'       => array(
				'label'       => 'Revenue Splitter: contracts',
				'description' => 'The creators\' contracts the orOS CRM last sent (title, format print/ebook, signing and end date, renewals), with the state shown today (on, soon = 90 days or fewer, ended, ended_by_agreement) and the days left, plus when the list came. Optional ben for one beneficiary. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'ben' => $name ),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'contracts' ),
			),
			'monthly-status'  => array(
				'label'       => 'Revenue Splitter: monthly report status',
				'description' => 'The beneficiaries who chose the monthly report (and whether each has an email; the addresses are not shown), the month the next report covers and whether it was already sent. Changes nothing.',
				'input'       => $none,
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'monthly_status' ),
			),
			'monthly-preview' => array(
				'label'       => 'Revenue Splitter: preview a monthly report',
				'description' => 'The figures of one beneficiary\'s monthly report: the month\'s share, the remaining payable balance and the products (title, quantity, percent, share). month is YYYY-MM (default last month). Nothing is sent.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'  => $name,
						'month' => array(
							'type'    => 'string',
							'pattern' => '^\d{4}-\d{2}$',
						),
					),
					'required'             => array( 'name' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'monthly_preview' ),
			),
			'send-test'       => array(
				'label'       => 'Revenue Splitter: send a test email',
				'description' => 'Sends the Settings screen\'s test email to the site\'s admin address, through the same path as the monthly reports. Reports whether WordPress accepted it.',
				'input'       => $none,
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'send_test' ),
			),
			'monthly-send'    => array(
				'label'       => 'Revenue Splitter: send the monthly reports',
				'description' => 'Sends last month\'s report now to every beneficiary who chose it, as the daily check does on the 1st. Once a month is sent it is not sent again unless resend is true. With name, sends that one beneficiary\'s report only (to the email on file) and the monthly run is left as it is. Emails cannot be taken back: check revenue-splitter/monthly-status and monthly-preview first.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'   => $name,
						'resend' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( false, true, false ),
				'run'         => array( __CLASS__, 'monthly_send' ),
			),
			'ledger-add'      => array(
				'label'       => 'Revenue Splitter: add ledger entries',
				'description' => 'Adds other income (type income; negative amounts are corrections), deductions (type expense: money kept from what the beneficiary is owed, e.g. their share in a production; always positive, subtracted from the balance; optional product_id of the product it is for; never a channel) or payments (type payment; always positive) to the Ledger, as the Ledger form does: date YYYY-MM-DD, a known beneficiary, a non-zero amount and a required note; channel optional, from the Settings list. At most 100 entries; all-or-nothing (one invalid entry and nothing is written). An entry equal to an existing one (type, date, beneficiary, amount, note) is refused unless allow_duplicates. dry_run validates and shows what would be added without writing. Returns the new entries with their ids (for ledger-delete).',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'entries'          => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 100,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'type'        => array(
										'type' => 'string',
										'enum' => array( 'income', 'payment', 'expense' ),
									),
									'date'        => $date,
									'beneficiary' => array( 'type' => 'string' ),
									'amount'      => array( 'type' => 'number' ),
									'note'        => array( 'type' => 'string' ),
									'channel'     => array( 'type' => 'string' ),
									'product_id'  => array(
										'type'    => 'integer',
										'minimum' => 0,
									),
								),
								'required'             => array( 'type', 'date', 'beneficiary', 'amount', 'note' ),
								'additionalProperties' => false,
							),
						),
						'dry_run'          => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'allow_duplicates' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'entries' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( __CLASS__, 'ledger_add' ),
			),
			'ledger-delete'   => array(
				'label'       => 'Revenue Splitter: delete ledger entries',
				'description' => 'Deletes Ledger entries by id (the ids ledger-add returned), as the Ledger screen\'s delete button does. At most 100 ids. Reports which ids were deleted and which were not found. Cannot be undone, except by adding the entries again.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'ids' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 100,
							'items'    => array( 'type' => 'integer' ),
						),
					),
					'required'             => array( 'ids' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, true, true ),
				'run'         => array( __CLASS__, 'ledger_delete' ),
			),
			'statements-list'   => array(
				'label'       => 'Revenue Splitter: statements of a month',
				'description' => 'The creator statements of one month (YYYY-MM, default last month): per beneficiary the number, opening balance, sales share, other income, deductions, withholding (of a «Υπολογισμός με άλλο συντελεστή %» setting, subtracted on its own line), payments, closing balance, warnings (vat, qty, negative, no_email), whether it is the December settlement, the status (draft, sent, skipped, failed), when it was sent and the ledger id of a settlement payment. Emails are not shown. Also the settings (enabled, mode review/auto, excluded) and the months that have statements. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'month' => array(
							'type'    => 'string',
							'pattern' => '^\d{4}-\d{2}$',
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'statements_list' ),
			),
			'downloads'         => array(
				'label'       => 'Revenue Splitter: downloads of creators\' digital files',
				'description' => 'Per beneficiary (or one, with name) and title: downloads of the digital files in the period (local dates, inclusive; default the last 30 days) and in total, how many orders gave the file (in the period and in total) and the last download (GMT). The titles are those whose own split names the beneficiary, plus, with Featured Creators, those of the linked creator page in an author role. Downloads by shop staff do not count. Numbers only: no buyer data. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'       => $name,
						'date_start' => $date,
						'date_end'   => $date,
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( 'RS_Profile', 'ability_downloads' ),
			),
			'copies-list'       => array(
				'label'       => 'Revenue Splitter: copies register',
				'description' => 'The movements of the copies register («RS Αντίτυπα», 1.19.0): copies that left or came back to the warehouse without an e-shop sale or consignment (types promo, review, legal, author_free, author_buy, damaged, return), newest first, with recipient (and whether it is media/press, a body or a private person), beneficiary, unit price and payment mode of author purchases, the stock change made and the linked Ledger deduction. Filters: product_id, ben, type, date_start, date_end, include_undone. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_id'     => array( 'type' => 'integer' ),
						'ben'            => $name,
						'type'           => array(
							'type' => 'string',
							'enum' => array_keys( RS_Copies::types() ),
						),
						'date_start'     => $date,
						'date_end'       => $date,
						'include_undone' => array( 'type' => 'boolean' ),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( 'RS_Copies', 'ability_list' ),
			),
			'copies-add'        => array(
				'label'       => 'Revenue Splitter: record a copies movement',
				'description' => 'Records copies that leave the warehouse without an e-shop sale or consignment (or come back: type return), as the «RS Αντίτυπα» form does. No order is made. When the product manages stock, the stock changes (undo puts it back). author_free and author_buy need ben (the author); author_buy needs unit_price (VAT included) and payment: offset (a Ledger «Κράτηση» of price × copies for the beneficiary) or separate (no balance change). Warns when the author has an e-shop order of the same title in the last 30 days. recipient_kind media (press) or body (e.g. the National Library for legal deposit) shows the recipient\'s name to the creator; private shows «ιδιώτης». dry_run = true only shows what would happen.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'date'           => $date,
						'product_id'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'qty'            => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => RS_Copies::QTY_MAX,
						),
						'type'           => array(
							'type' => 'string',
							'enum' => array_keys( RS_Copies::types() ),
						),
						'recipient'      => array(
							'type'      => 'string',
							'maxLength' => RS_Copies::RCPT_MAX,
						),
						'recipient_kind' => array(
							'type' => 'string',
							'enum' => array( 'media', 'body', 'private' ),
						),
						'ben'            => $name,
						'unit_price'     => array( 'type' => 'string' ),
						'payment'        => array(
							'type' => 'string',
							'enum' => array( 'offset', 'separate' ),
						),
						'note'           => array(
							'type'      => 'string',
							'maxLength' => RS_Copies::NOTE_MAX,
						),
						'dry_run'        => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'product_id', 'qty', 'type' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, false ),
				'run'         => array( 'RS_Copies', 'ability_add' ),
			),
			'copies-undo'       => array(
				'label'       => 'Revenue Splitter: undo a copies movement',
				'description' => 'Undoes a movement of the copies register by id: the stock goes back by the change it made and its Ledger deduction (offset author purchase) is deleted; the movement stays, marked undone.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, true, true ),
				'run'         => array( 'RS_Copies', 'ability_undo' ),
			),
			'order-exclude'     => array(
				'label'       => 'Revenue Splitter: order out of the split',
				'description' => 'Marks a WooCommerce order, or some of its product lines, «Εκτός ποσοστών»: those lines are credited to no beneficiary (reports, balances, statements, portal) and are listed in the report\'s «excluded» block instead; WooCommerce moves the stock as for any order. all = true for the whole order, else line_ids (order item ids). reason: author_buyout, internal, gift_shipped or other; note optional. For author_buyout with ben (the author, as in the splits) every flagged line becomes, while the order is processing or completed, one «Αγορά από τον συγγραφέα» movement of the copies register linked to the order, payment separate and no second stock change; cancelling, refunding or un-flagging undoes it once. exclude = false removes the flag (of line_ids, or of the whole order). Idempotent. Writes an order note and the RS log. dry_run = true only shows the lines before/after and the movements it would add or undo.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'order_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'exclude'  => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'all'      => array( 'type' => 'boolean' ),
						'line_ids' => array(
							'type'     => 'array',
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'maxItems' => 200,
						),
						'reason'   => array(
							'type' => 'string',
							'enum' => array( 'author_buyout', 'internal', 'gift_shipped', 'other' ),
						),
						'note'     => array(
							'type'      => 'string',
							'maxLength' => RS_Exclude::NOTE_MAX,
						),
						'ben'      => $name,
						'dry_run'  => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'order_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( 'RS_Exclude', 'ability' ),
			),
			'statement-preview' => array(
				'label'       => 'Revenue Splitter: one statement',
				'description' => 'One beneficiary\'s statement of a month as stored (the figures that would be sent), with every title row and Ledger line, and the subject of its email. Nothing is sent. Make statements first from Noxpress → RS Statements.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'  => $name,
						'month' => array(
							'type'    => 'string',
							'pattern' => '^\d{4}-\d{2}$',
						),
					),
					'required'             => array( 'name', 'month' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'statement_preview' ),
			),
			'split-get'         => array(
				'label'       => 'Revenue Splitter: a product\'s split',
				'description' => 'The split a product\'s sales follow: its own split (source «product»), else the default split of RS Settings (source «default»), else nobody set yet (source «none»). Rows { name, percent }. Products only, not variations (a variation follows its product). Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'product_id' ),
					'additionalProperties' => false,
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'split_get' ),
			),
			'split-set'         => array(
				'label'       => 'Revenue Splitter: set a product\'s split',
				'description' => 'Sets a product\'s own split, as the «Revenue Splitter» box of the product screen does: rows { name, percent }, percents above 0, summing to 100 (±0.05), no name twice, no «|» in a name. Names must be beneficiaries RS already knows (default split or another product), unless allow_new is true. split = [] removes the product\'s own split, so it follows the default split again. Products only, not variations. Needs the right to edit that product. Idempotent. Affects reports, balances and statements from now on for every past and future sale of the product, as the product box does. dry_run = true only checks and shows before/after.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'product_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'split'      => array(
							'type'     => 'array',
							'maxItems' => 20,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'name'    => array(
										'type'      => 'string',
										'minLength' => 1,
										'maxLength' => 190,
									),
									'percent' => array( 'type' => 'number' ),
								),
								'required'             => array( 'name', 'percent' ),
								'additionalProperties' => false,
							),
						),
						'allow_new'  => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'dry_run'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'product_id', 'split' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'split_set' ),
			),
			'rate-overrides'    => array(
				'label'       => 'Revenue Splitter: «Υπολογισμός με άλλο συντελεστή %» settings',
				'description' => 'Every beneficiary with a «Υπολογισμός με άλλο συντελεστή %» setting (RS Settings): name, rate, from (start date, by the order date), reason (empty = the default reason), and the label and reason the creator sees. With this setting a share is kept back as «Κράτηση εκδότριας» = share at the product VAT − share at the rate, from that date, when the rate is above the product VAT. Changes nothing.',
				'input'       => $none,
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'rate_overrides' ),
			),
			'rate-override-set' => array(
				'label'       => 'Revenue Splitter: set a «Υπολογισμός με άλλο συντελεστή %» setting',
				'description' => 'Sets or removes one beneficiary\'s «Υπολογισμός με άλλο συντελεστή %» setting, as the Settings form does: name of a beneficiary RS already knows, rate a percent above 0 and at most 100 (null removes the setting), from the start date YYYY-MM-DD (needed for a new setting; omitted keeps the current one), reason the text the creator sees (omitted keeps the current one, "" = the default reason, at most 300 characters). Affects reports, balances, the portal and statements not yet sent, for sales from that date. Statements already sent are never changed. Idempotent. dry_run = true only checks and shows before/after.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'name'    => $name,
						'rate'    => array( 'type' => array( 'number', 'null' ) ),
						'from'    => $date,
						'reason'  => array(
							'type'      => 'string',
							'maxLength' => 300,
						),
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'name', 'rate' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'rate_override_set' ),
			),
			'documents'         => array(
				'label'       => 'Revenue Splitter: beneficiaries\' documents',
				'description' => 'The documents uploaded for beneficiaries (RS Έγγραφα; shown to each one in «Τα έγγραφά σου» of the Author Portal): id, beneficiary, type (titlos = τίτλος κτήσης, apodeixi = payment receipt, other), date, amount, label, kind (pdf/jpg/png), size, sha256, added, notify, mailed (ISO time of the real e-mail, empty = none yet) and mailed_via (doc or summary). Optional beneficiary for one person. Also test_mode, pending (documents waiting for their real e-mail) and summaries (beneficiary → time of the summary e-mail). Never the files or their paths. Changes nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array( 'beneficiary' => $name ),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'documents' ),
			),
			'portal-access'     => array(
				'label'       => 'Revenue Splitter: who can reach the Author Portal',
				'description' => 'For the Author Portal sign-in (1.29.0): the number of beneficiaries, how many have an e-mail address on file (only they can ask for a key or a one-time login link, and only they get document e-mails), how many already have a portal key and how many get the monthly report, plus the names of those without an address (an address must be added in Revenue Splitter → Settings before they can sign in on their own). Never an address or a key. Changes nothing.',
				'input'       => $none,
				'ann'         => array( true, false, true ),
				'run'         => array( __CLASS__, 'portal_access' ),
			),
			'document-add'      => array(
				'label'       => 'Revenue Splitter: add a beneficiary\'s document',
				'description' => 'Adds one document for a beneficiary, as the «RS Έγγραφα» form does: beneficiary (exact name as in the splits), type titlos (τίτλος κτήσης) | apodeixi (payment receipt) | other, date YYYY-MM-DD, optional amount (number, ≥ 0) and label (title the creator sees, at most 200 characters), and the file as exactly one of url (https only, a public address, e.g. a short-lived Dropbox link; the site fetches it, at most 10 MB) or content_base64 (at most 2 MB). PDF, JPG or PNG, recognised by their first bytes. The file goes to a private folder and is served only to that beneficiary in the portal. notify = true sends the beneficiary one e-mail with a one-time 72-hour login link (in test mode only to the test address; the real one stays pending); default false, as for past documents, which get one summary e-mail from the admin screen. The same file for the same beneficiary is refused as a duplicate (error data has its id). dry_run = true checks everything (also fetches the url) and writes and sends nothing.',
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'beneficiary'    => $name,
						'type'           => array(
							'type' => 'string',
							'enum' => array( 'titlos', 'apodeixi', 'other' ),
						),
						'date'           => $date,
						'amount'         => array( 'type' => array( 'number', 'string', 'null' ) ),
						'label'          => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
						'url'            => array(
							'type'      => 'string',
							'maxLength' => 4000,
						),
						'content_base64' => array( 'type' => 'string' ),
						'notify'         => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'dry_run'        => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'beneficiary', 'type', 'date' ),
					'additionalProperties' => false,
				),
				'ann'         => array( false, false, true ),
				'run'         => array( __CLASS__, 'document_add' ),
			),
		);
		foreach ( $defs as $id => $d ) {
			wp_register_ability(
				'revenue-splitter/' . $id,
				array(
					'label'               => $d['label'],
					'description'         => $d['description'],
					'category'            => self::CAT,
					'input_schema'        => $d['input'],
					'execute_callback'    => $d['run'],
					'permission_callback' => array( __CLASS__, 'allowed' ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'    => $d['ann'][0],
							'destructive' => $d['ann'][1],
							'idempotent'  => $d['ann'][2],
						),
						'show_in_rest' => false,
					),
				)
			);
		}
	}

	public static function allowed(): bool {
		return current_user_can( RS_Admin_UI::CAP );
	}

	/* ---------------------------------------------------------------------
	 * Read
	 * ------------------------------------------------------------------- */

	public static function report( $in = null ) {
		$in   = is_array( $in ) ? $in : array();
		$args = array();
		foreach ( array( 'date_start', 'date_end' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				if ( ! self::is_date( $in[ $k ] ) ) {
					return new WP_Error( 'rs_date', 'Dates are YYYY-MM-DD.' );
				}
				$args[ $k ] = $in[ $k ];
			}
		}
		if ( isset( $args['date_start'], $args['date_end'] ) && $args['date_start'] > $args['date_end'] ) {
			return new WP_Error( 'rs_date', 'date_start is after date_end.' );
		}
		if ( ! empty( $in['product_ids'] ) && is_array( $in['product_ids'] ) ) {
			$args['product_ids'] = array_slice( array_values( array_filter( array_map( 'absint', $in['product_ids'] ) ) ), 0, 100 );
		}
		$r = RS_Reports::run( $args );
		if ( isset( $in['products'] ) && false === $in['products'] ) {
			unset( $r['products'] );
		}
		$r['sales_since'] = RS_Reports::sales_since();
		return $r;
	}

	public static function contracts( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$ben = isset( $in['ben'] ) ? trim( (string) $in['ben'] ) : '';
		$out = RS_Contracts::export( $ben );
		$now = RS_Contracts::today();
		foreach ( $out['contracts'] as $i => $c ) {
			$out['contracts'][ $i ]['status']    = RS_Contracts::status( $c, $now );
			$out['contracts'][ $i ]['days_left'] = RS_Contracts::days_left( $c, $now );
		}
		return $out;
	}

	public static function balances( $in = null ) {
		$in   = is_array( $in ) ? $in : array();
		$only = '';
		if ( isset( $in['name'] ) ) {
			$only = self::name( $in );
			if ( is_wp_error( $only ) ) {
				return $only;
			}
		}
		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$sales = RS_Reports::lifetime_beneficiaries();
		$names = '' !== $only ? array( $only ) : array_values( array_unique( array_merge( RS_Beneficiaries::collect_names(), array_keys( $sales ) ) ) );
		$out   = array();
		foreach ( $names as $n ) {
			$n      = (string) $n;
			$s      = (float) ( $sales[ $n ] ?? 0.0 );
			$income = RS_Ledger::sum( $n, '2000-01-01', $today, 'income', true );
			$out[]  = array(
				'name'       => $n,
				'sales'      => round( $s, 2 ),
				'income'     => round( $income, 2 ),
				// 1.27.0: deductions include a rate override's withholding,
				// also given on its own with its reason.
				'deductions' => RS_Ledger::deductions( $n, '2000-01-01', $today ),
				'withholding' => RS_Rate_Override::withheld( $n, '2000-01-01', $today ),
				'withholding_reason' => RS_Rate_Override::reason( $n ),
				'payments'   => RS_Ledger::sum( $n, '2000-01-01', $today, 'payment' ),
				'remaining'  => round( $s + RS_Ledger::net( $n, '2000-01-01', $today ), 2 ),
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['remaining'] <=> $a['remaining'];
			}
		);
		return array(
			'sales_since'   => RS_Reports::sales_since(),
			'beneficiaries' => $out,
		);
	}

	public static function monthly_status( $in = null ): array {
		$prev       = new DateTimeImmutable( 'first day of previous month', wp_timezone() );
		$last       = (string) get_option( RS_Emails::OPT_LAST_RUN, '' );
		$recipients = array();
		foreach ( array_keys( RS_Emails::get_report_map() ) as $n ) {
			$recipients[] = array(
				'name'      => (string) $n,
				'has_email' => '' !== RS_Emails::get_email( (string) $n ),
			);
		}
		$next = wp_next_scheduled( RS_Emails::CRON_HOOK );
		return array(
			'month'      => $prev->format( 'Y-m' ),
			'sent'       => $last === $prev->format( 'Y-m' ),
			'last_sent'  => $last,
			'next_check' => $next ? gmdate( 'c', (int) $next ) : null,
			'recipients' => $recipients,
		);
	}

	/**
	 * 1.29.0: counts for the portal sign-in. Field names avoid the word
	 * «email», which remote tools may mask as a secret.
	 */
	public static function portal_access( $in = null ): array {
		$names      = class_exists( 'RS_Beneficiaries' ) ? RS_Beneficiaries::collect_names() : array();
		$reachable  = 0;
		$with_key   = 0;
		$monthly    = 0;
		$no_address = array();
		foreach ( $names as $n ) {
			$n = (string) $n;
			if ( '' !== RS_Emails::get_email( $n ) ) {
				++$reachable;
			} else {
				$no_address[] = $n;
			}
			if ( RS_Portal::has_key( $n ) ) {
				++$with_key;
			}
			if ( RS_Emails::is_opted_in( $n ) ) {
				++$monthly;
			}
		}
		return array(
			'beneficiaries'         => count( $names ),
			'with_address'          => $reachable,
			'without_address'       => count( $no_address ),
			'with_key'              => $with_key,
			'monthly_report'        => $monthly,
			'names_without_address' => $no_address,
		);
	}

	public static function monthly_preview( $in = null ) {
		$who = self::name( $in );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$month = is_array( $in ) && isset( $in['month'] ) ? (string) $in['month'] : '';
		if ( '' === $month ) {
			$m = new DateTimeImmutable( 'first day of previous month', wp_timezone() );
		} else {
			$m = preg_match( '/^\d{4}-\d{2}$/', $month ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01', wp_timezone() ) : false;
			if ( ! $m || $m->format( 'Y-m' ) !== $month ) {
				return new WP_Error( 'rs_month', 'month is YYYY-MM.' );
			}
		}
		$data = RS_Emails::monthly_data( $who, $m->format( 'Y-m-01' ), $m->format( 'Y-m-t' ) );
		return array(
			'name'      => $who,
			'month'     => $m->format( 'Y-m' ),
			'opted_in'  => RS_Emails::is_opted_in( $who ),
			'has_email' => '' !== RS_Emails::get_email( $who ),
			'share'     => $data['share'],
			'withholding' => $data['withholding'], // 1.27.0.
			'deductions'  => $data['deductions'],
			'remaining' => $data['remaining'],
			'products'  => $data['rows'],
		);
	}

	public static function statements_list( $in = null ) {
		$month = is_array( $in ) && isset( $in['month'] ) ? (string) $in['month'] : ( new DateTimeImmutable( 'first day of previous month', wp_timezone() ) )->format( 'Y-m' );
		if ( ! RS_Statements::is_month( $month ) ) {
			return new WP_Error( 'rs_month', 'month is YYYY-MM.' );
		}
		$set = RS_Statements::settings();
		$out = array();
		foreach ( RS_Statements::month_all( $month ) as $st ) {
			$out[] = array(
				'name'       => (string) $st['ben'],
				'number'     => (string) $st['number'],
				'opening'    => (float) $st['opening'],
				'share'      => (float) $st['share'],
				'income'     => (float) $st['income'],
				'deductions' => (float) ( $st['deductions'] ?? 0 ),
				'withholding' => (float) ( $st['withholding'] ?? 0 ), // 1.27.0.
				'payments'   => (float) $st['payments'],
				'closing'    => (float) $st['closing'],
				'flags'      => array_values( (array) $st['flags'] ),
				'settlement' => ! empty( $st['settlement'] ),
				'status'     => (string) $st['status'],
				'sent_at'    => (string) $st['sent_at'],
				'paid_entry' => (int) $st['paid_entry'],
			);
		}
		return array(
			'month'      => $month,
			'settings'   => array(
				'enabled'   => $set['enabled'],
				'mode'      => $set['mode'],
				'exclude'   => $set['exclude'],
				'qty_limit' => $set['qty_limit'],
			),
			'months'     => RS_Statements::months(),
			'statements' => $out,
		);
	}

	public static function statement_preview( $in = null ) {
		$in    = is_array( $in ) ? $in : array();
		$who   = isset( $in['name'] ) && is_string( $in['name'] ) ? trim( $in['name'] ) : '';
		$month = isset( $in['month'] ) ? (string) $in['month'] : '';
		if ( ! RS_Statements::is_month( $month ) ) {
			return new WP_Error( 'rs_month', 'month is YYYY-MM.' );
		}
		$st = RS_Statements::get( $month, $who );
		if ( null === $st ) {
			return new WP_Error( 'rs_statement', 'No statement for this beneficiary and month.' );
		}
		unset( $st['sent_to'] );
		$st['title'] = RS_Statements::title( $st );
		return $st;
	}

	/* ---------------------------------------------------------------------
	 * Write
	 * ------------------------------------------------------------------- */

	public static function send_test( $in = null ): array {
		return array( 'sent' => RS_Emails::send_test( (string) get_option( 'admin_email', '' ) ) );
	}

	public static function monthly_send( $in = null ) {
		$in     = is_array( $in ) ? $in : array();
		$resend = ! empty( $in['resend'] );
		$only   = '';
		if ( isset( $in['name'] ) ) {
			$only = self::name( $in );
			if ( is_wp_error( $only ) ) {
				return $only;
			}
		}
		$r = RS_Emails::send_monthly( $resend, $only );
		if ( '' === $only && $r['already'] && ! $resend ) {
			$r['reason'] = 'Already sent for this month; pass resend to send it again.';
		}
		return $r;
	}

	public static function ledger_add( $in = null ) {
		$in      = is_array( $in ) ? $in : array();
		$entries = isset( $in['entries'] ) && is_array( $in['entries'] ) ? $in['entries'] : array();
		if ( empty( $entries ) || count( $entries ) > 100 ) {
			return new WP_Error( 'rs_entries', 'Give 1 to 100 entries.' );
		}
		$dry = ! empty( $in['dry_run'] );
		$r   = RS_Ledger::add_many( $entries, $dry, ! empty( $in['allow_duplicates'] ) );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'rs_ledger', 'Nothing was written. ' . implode( ' ', $r['errors'] ), array( 'errors' => $r['errors'] ) );
		}
		return array(
			'dry_run' => $dry,
			'added'   => $dry ? 0 : count( $r['entries'] ),
			'entries' => $r['entries'],
		);
	}

	public static function ledger_delete( $in = null ) {
		$in  = is_array( $in ) ? $in : array();
		$ids = isset( $in['ids'] ) && is_array( $in['ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $in['ids'] ) ) ) ) : array();
		if ( empty( $ids ) || count( $ids ) > 100 ) {
			return new WP_Error( 'rs_ids', 'Give 1 to 100 entry ids.' );
		}
		$deleted   = array();
		$not_found = array();
		foreach ( $ids as $id ) {
			if ( RS_Ledger::delete( $id ) ) {
				$deleted[] = $id;
			} else {
				$not_found[] = $id;
			}
		}
		return array(
			'deleted'   => $deleted,
			'not_found' => $not_found,
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	private static function is_date( $v ): bool {
		if ( ! is_string( $v ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/* ---------------------------------------------------------------------
	 * A product's split (1.26.0)
	 * ------------------------------------------------------------------- */

	/** A product (not a variation) the current user may edit, from the input, or WP_Error. */
	private static function split_product( $in ) {
		$id = is_array( $in ) && isset( $in['product_id'] ) ? absint( $in['product_id'] ) : 0;
		$p  = $id ? wc_get_product( $id ) : null;
		if ( ! $p || 'product' !== get_post_type( $id ) ) {
			return new WP_Error( 'rs_product', 'No such product (a variation follows its product: give the product).' );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'rs_forbidden', 'You cannot edit this product.' );
		}
		return $p;
	}

	/** The split a product follows now, with its source. */
	private static function split_state( int $id ): array {
		if ( RS_Beneficiaries::has_override( $id ) ) {
			$source = 'product';
		} else {
			$d      = RS_Beneficiaries::get_defaults();
			$source = is_array( $d ) && ! empty( $d ) ? 'default' : 'none';
		}
		$rows = array();
		if ( 'none' !== $source ) {
			foreach ( RS_Beneficiaries::get_map( $id ) as $r ) {
				$rows[] = array(
					'name'    => (string) $r['name'],
					'percent' => (float) $r['percent'],
				);
			}
		}
		return array(
			'source' => $source,
			'split'  => $rows,
		);
	}

	/** 1.27.1: one setting as the abilities return it. */
	private static function rate_row( string $n, ?array $st ): ?array {
		if ( null === $st ) {
			return null;
		}
		return array(
			'name'         => $n,
			'rate'         => (float) $st['rate'],
			'from'         => $st['from'],
			'reason'       => $st['reason'],
			'shown_label'  => RS_Rate_Override::label( $n, true ),
			'shown_reason' => RS_Rate_Override::reason( $n, true ),
		);
	}

	public static function rate_overrides( $in = null ) {
		$rows = array();
		foreach ( RS_Rate_Override::all() as $n => $st ) {
			$rows[] = self::rate_row( (string) $n, $st );
		}
		return array( 'settings' => $rows );
	}

	public static function rate_override_set( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		if ( ! isset( $in['name'] ) || ! is_string( $in['name'] ) || ! array_key_exists( 'rate', $in ) ) {
			return new WP_Error( 'rs_rate_override', 'name and rate are needed (rate null removes the setting).' );
		}
		$n = sanitize_text_field( $in['name'] );
		if ( '' === $n || ! in_array( $n, RS_Beneficiaries::collect_names(), true ) ) {
			return new WP_Error( 'rs_name', 'Unknown beneficiary: ' . $n . '. Use the name as in the products\' splits.' );
		}
		$rate = null;
		if ( null !== $in['rate'] ) {
			if ( ! is_numeric( $in['rate'] ) ) {
				return new WP_Error( 'rs_rate_override', 'rate is a number, or null to remove the setting.' );
			}
			$rate = (float) $in['rate'];
		}
		$from   = isset( $in['from'] ) && is_string( $in['from'] ) ? $in['from'] : '';
		$reason = isset( $in['reason'] ) && is_string( $in['reason'] ) ? $in['reason'] : null;
		$dry    = ! empty( $in['dry_run'] );
		$r      = RS_Rate_Override::set_one( $n, $rate, $from, $reason, $dry );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array(
			'name'    => $n,
			'before'  => null === $r['before'] ? null : array(
				'rate'   => (float) $r['before']['rate'],
				'from'   => $r['before']['from'],
				'reason' => $r['before']['reason'],
			),
			'after'   => $dry
				? ( null === $r['after'] ? null : array(
					'rate'   => (float) $r['after']['rate'],
					'from'   => $r['after']['from'],
					'reason' => $r['after']['reason'],
				) )
				: self::rate_row( $n, RS_Rate_Override::get( $n ) ),
			'changed' => $r['changed'],
		);
		if ( $dry ) {
			$out['dry_run'] = true;
		}
		return $out;
	}

	public static function documents( $in = null ) {
		$in   = is_array( $in ) ? $in : array();
		$only = isset( $in['beneficiary'] ) && is_string( $in['beneficiary'] ) ? trim( $in['beneficiary'] ) : '';
		$rows = array();
		foreach ( RS_Documents::all() as $d ) {
			if ( '' === $only || (string) $d['ben'] === $only ) {
				$rows[] = RS_Documents::public_row( $d );
			}
		}
		$sums = array();
		foreach ( array_unique( array_column( $rows, 'beneficiary' ) ) as $b ) {
			$t = RS_Documents::summary_sent( (string) $b );
			if ( '' !== $t ) {
				$sums[ (string) $b ] = $t;
			}
		}
		return array(
			'documents' => $rows,
			'test_mode' => RS_Documents::settings()['test'],
			'pending'   => RS_Documents::pending(),
			'summaries' => (object) $sums,
		);
	}

	public static function document_add( $in = null ) {
		$in    = is_array( $in ) ? $in : array();
		$bytes = RS_Documents::bytes_from( $in );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		return RS_Documents::add(
			array(
				'beneficiary' => isset( $in['beneficiary'] ) ? sanitize_text_field( (string) $in['beneficiary'] ) : '',
				'type'        => isset( $in['type'] ) ? (string) $in['type'] : '',
				'date'        => isset( $in['date'] ) ? (string) $in['date'] : '',
				'amount'      => $in['amount'] ?? null,
				'label'       => isset( $in['label'] ) ? (string) $in['label'] : '',
				'notify'      => ! empty( $in['notify'] ),
			),
			$bytes,
			! empty( $in['dry_run'] ),
			'ability:' . get_current_user_id()
		);
	}

	public static function split_get( $in = null ) {
		$p = self::split_product( $in );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		return array_merge(
			array(
				'product_id' => $p->get_id(),
				'title'      => $p->get_name(),
			),
			self::split_state( $p->get_id() )
		);
	}

	public static function split_set( $in = null ) {
		$in = is_array( $in ) ? $in : array();
		$p  = self::split_product( $in );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$id   = $p->get_id();
		$rows = isset( $in['split'] ) && is_array( $in['split'] ) ? array_values( $in['split'] ) : null;
		if ( null === $rows || count( $rows ) > 20 ) {
			return new WP_Error( 'rs_split', 'split is a list of at most 20 rows { name, percent }.' );
		}
		$known = RS_Beneficiaries::collect_names();
		$seen  = array();
		$list  = array();
		$new   = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) || ! isset( $r['name'], $r['percent'] ) || ! is_string( $r['name'] ) || ! is_numeric( $r['percent'] ) ) {
				return new WP_Error( 'rs_split', 'Each row is { name, percent }.' );
			}
			$n = sanitize_text_field( $r['name'] );
			if ( '' === $n || $n !== trim( $r['name'] ) ) {
				return new WP_Error( 'rs_split', 'A name is empty or holds characters that cannot be stored: ' . $n );
			}
			$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $n, 'UTF-8' ) : strtolower( $n );
			if ( isset( $seen[ $k ] ) ) {
				return new WP_Error( 'rs_split', 'A name is given twice: ' . $n );
			}
			$seen[ $k ] = true;
			if ( ! in_array( $n, $known, true ) ) {
				$new[] = $n;
			}
			$list[] = array(
				'name'    => $n,
				'percent' => (float) $r['percent'],
			);
		}
		if ( $new && empty( $in['allow_new'] ) ) {
			return new WP_Error( 'rs_name', 'Unknown beneficiary: ' . implode( ', ', $new ) . '. Check the spelling, or pass allow_new = true for a new beneficiary.' );
		}
		if ( $list && null === RS_Beneficiaries::sanitize_list( $list ) ) {
			return new WP_Error( 'rs_split', 'Invalid split: percents must be above 0 and sum to 100, and a name cannot hold «|».' );
		}
		$before = self::split_state( $id );
		$out    = array(
			'product_id' => $id,
			'title'      => $p->get_name(),
			'before'     => $before,
			'new_names'  => $new,
		);
		if ( ! empty( $in['dry_run'] ) ) {
			$out['dry_run'] = true;
			$out['after']   = $list
				? array(
					'source' => 'product',
					'split'  => RS_Beneficiaries::sanitize_list( $list ),
				)
				: self::split_state_without_override();
			return $out;
		}
		if ( null === RS_Beneficiaries::set_override( $id, $list ) ) {
			return new WP_Error( 'rs_split', 'Invalid split.' );
		}
		$out['after']   = self::split_state( $id );
		$out['changed'] = $out['after'] !== $before;
		return $out;
	}

	/** What a product follows once its own split is removed (dry run of split = []). */
	private static function split_state_without_override(): array {
		$d = RS_Beneficiaries::get_defaults();
		if ( ! is_array( $d ) || empty( $d ) ) {
			return array(
				'source' => 'none',
				'split'  => array(),
			);
		}
		$clean = RS_Beneficiaries::sanitize_list( $d );
		return array(
			'source' => 'default',
			'split'  => is_array( $clean ) ? $clean : array(),
		);
	}

	/** A known beneficiary's name from the input, or WP_Error. */
	private static function name( $in ) {
		$n = is_array( $in ) && isset( $in['name'] ) && is_string( $in['name'] ) ? trim( $in['name'] ) : '';
		if ( '' === $n || ! in_array( $n, RS_Beneficiaries::collect_names(), true ) ) {
			return new WP_Error( 'rs_name', 'Unknown beneficiary.' );
		}
		return $n;
	}
}
