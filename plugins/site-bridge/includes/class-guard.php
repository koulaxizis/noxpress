<?php
/**
 * SBR_Guard — what keeps the tools safe.
 *
 *  - SQL: one read-only statement, no comments, no secret names in string
 *    literals, no locking or file functions, a row cap and a time limit.
 *  - Secrets: values under secret-looking names (passwords, tokens, API
 *    and private keys, salts, session tokens, application passwords) are
 *    replaced with "***" in every result and in the audit log.
 *  - Personal data: e-mail, phone, address, post code and IP values are
 *    masked when the site's "mask personal data" setting is on.
 *  - Paths: file tools stay inside wp-content (uploads only through
 *    upload_read); configuration, keys, databases, backups and .git are
 *    never served.
 *  - REST routes and options a tool may not write (users, plugins, themes,
 *    core URLs, roles, this plugin's own state).
 *  - IP lists (CIDR).
 */

defined( 'ABSPATH' ) || exit;

final class SBR_Guard {

	const MASK = '***';

	/** Names whose values are never shown. */
	const SECRET_RE = '/(passw|secret|token|api_?key|private_?key|consumer_?key|access_?key|auth_?key|license_?key|activation_?key|signing_?key|_salt$|^salt$|^sbr_keys$|application_passwords|session_tokens|(^|[._-])pass([._-]|$)|pwd|pswd|passphrase|bearer|cloudflare_?key|(^|[._-])pw$|[.-]key$|(^|[._-])(ftp|smtp|cdn|aws|s3|azure|rscf|gcs|r2)[._-]?(key|pass)|g_url_details_response|^(secure_auth|logged_in|nonce)_key$|(^|_)nl_key$|hmac|credential|signature|transaction_?key|merchant_?key|working_?key|webhook_?key|(^|_)order_key$|^_(site_)?transient_(timeout_)?sbr_|encrypt|decrypt|crypt_?key|cipher|totp|(^|[._-])otp([._-]|$)|otp_?(secret|key|seed)|(^|[._-])(2fa|mfa)|jwt|master_?key|priv_?key|privkey|passcode|passkey|(db|user|smtp|mail|ftp|admin|root|wifi)_?pass$|(^|[._-])(app|client|mail|smtp|server|shared|secret|cookie|security|enc|hash|sign)_?key$)/i';

	/** Names whose values are personal data (masked when the setting is on). */
	const PII_RE = '/(e-?mail|phone|mobile|address_?[12]|_address$|^address$|ip_?address|remote_?addr|^ip$|_ip$|postcode|post_code|zip_?code|address_index)/i';

	/** Tables no query may read. */
	const BLOCKED_TABLES = array( 'woocommerce_api_keys', 'woocommerce_payment_tokens', 'woocommerce_payment_tokenmeta', 'sbr_grants', 'sbr_log' );

	/** Columns no query may name (SELECT * still works: they come back masked). */
	const BLOCKED_COLUMNS = array( 'user_pass', 'user_activation_key' );

	/* =====================================================================
	 * SQL
	 * =================================================================== */

	/**
	 * Validates a read-only query and returns array( 'sql' => final SQL,
	 * 'kind' => select|show|describe|explain ) or array( 'error' => text ).
	 */
	public static function sql( string $sql, int $max_rows ): array {
		global $wpdb;
		$sql = trim( $sql );
		$sql = rtrim( $sql, " \t\r\n;" );
		if ( '' === $sql ) {
			return array( 'error' => 'Empty query.' );
		}
		if ( strlen( $sql ) > 20000 ) {
			return array( 'error' => 'The query is too long (20000 characters at most).' );
		}
		if ( false !== strpos( $sql, "\0" ) ) {
			return array( 'error' => 'The query contains a NUL byte.' );
		}

		// Split string literals out; everything outside them is checked.
		$literals = array();
		$idents   = array();
		$bare     = self::strip_literals( $sql, $literals, $idents );
		if ( null === $bare ) {
			return array( 'error' => 'Unbalanced quotes.' );
		}
		// 1.17.0: names only in ASCII. The server folds some other letters
		// to ASCII ones, so a name with one would reach a personal or
		// secret column that the checks below do not see by that name.
		if ( preg_match( '/[\x80-\xFF]/', $bare . implode( '', $idents ) ) ) {
			return array( 'error' => 'Table and column names may use only ASCII letters, digits, _ and $.' );
		}
		if ( preg_match( '/;|--|#|\/\*|\*\//', $bare ) ) {
			return array( 'error' => 'One statement only, without comments or semicolons.' );
		}
		if ( ! preg_match( '/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', $bare, $m ) ) {
			return array( 'error' => 'Only SELECT, SHOW, DESCRIBE, EXPLAIN and WITH … SELECT are allowed.' );
		}
		$kind = strtolower( $m[1] );
		$kind = 'desc' === $kind ? 'describe' : ( 'with' === $kind ? 'select' : $kind );
		// 1.13.11: only the SHOW forms that describe tables (no grants, other
		// connections' statements or server logs).
		if ( 'show' === $kind && ! preg_match( '/^\s*SHOW\s+(?:FULL\s+)?(?:TABLES|COLUMNS|FIELDS|INDEX|INDEXES|KEYS|TABLE\s+STATUS)\b/i', $bare ) ) {
			return array( 'error' => 'SHOW is limited to TABLES, COLUMNS, INDEX and TABLE STATUS.' );
		}
		if ( preg_match( '/\b(?:PROCESSLIST|INNODB_TRX|INNODB_LOCKS|INNODB_LOCK_WAITS|USER_PRIVILEGES)\b/i', $bare ) || preg_match( '/\bFOR\s+CONNECTION\b/i', $bare ) ) {
			return array( 'error' => 'Other connections and privileges are never readable.' );
		}

		$words = 'INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME|GRANT|REVOKE|SET|HANDLER|LOAD|CALL|DO|EXECUTE|PREPARE|DEALLOCATE|LOCK|UNLOCK|INTO|OUTFILE|DUMPFILE|LOAD_FILE|SLEEP|BENCHMARK|GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS|IS_FREE_LOCK|IS_USED_LOCK|MASTER_POS_WAIT|SOURCE_POS_WAIT|WAIT_FOR_EXECUTED_GTID_SET|SYS_EXEC|SYS_EVAL|SHUTDOWN|KILL|FLUSH|RESET|PURGE|OPTIMIZE|REPAIR|ANALYZE|CHECKSUM|INSTALL|UNINSTALL|SHARE';
		if ( preg_match( '/\b(' . $words . ')\b/i', $bare, $w ) ) {
			return array( 'error' => 'Not allowed in a read-only query: ' . strtoupper( $w[1] ) . '.' );
		}
		if ( preg_match( '/\bFOR\s+UPDATE\b/i', $bare ) ) {
			return array( 'error' => 'Not allowed in a read-only query: FOR UPDATE.' );
		}
		foreach ( self::BLOCKED_COLUMNS as $col ) {
			if ( preg_match( '/\b' . $col . '\b/i', $bare ) ) {
				return array( 'error' => 'This column is never readable: ' . $col . '.' );
			}
		}
		foreach ( self::BLOCKED_TABLES as $t ) {
			// 1.13.9: any table whose name ends with it (other prefixes,
			// subsites, other installs in the same database).
			if ( preg_match( '/' . $t . '(?![A-Za-z0-9_$])/i', $bare ) ) {
				return array( 'error' => 'This table is never readable: ' . $t . '.' );
			}
		}
		foreach ( $literals as $lit ) {
			// 1.16.1: also as the server compares it (trailing spaces and
			// accents do not count), so 'nonce_salt ' names nonce_salt too.
			$plain = rtrim( function_exists( 'remove_accents' ) ? remove_accents( $lit ) : $lit );
			if ( preg_match( self::SECRET_RE, $lit ) || preg_match( self::SECRET_RE, $plain ) ) {
				return array( 'error' => 'The query names a secret (' . $lit . '): its value is never readable.' );
			}
			// 1.17.0: with personal data masked, no pattern or fragment of
			// stored data (%, quotes, : ; { }) that names a personal key:
			// a LIKE on a serialized session or a JSON cell could read a
			// masked value one letter at a time. A plain key name
			// (meta_key = '_billing_phone') is still fine.
			if ( SBR_Settings::v( 'pii_mask' ) && preg_match( '/[%"\'{}:;\\\\]/', $lit ) && ( preg_match( self::PII_RE, $lit ) || preg_match( self::PII_RE, $plain ) ) ) {
				return array( 'error' => 'With personal data masked, the query may not name a personal field in quoted text (' . $lit . '). Filter by ids instead.' );
			}
		}
		// 1.13.9: columns and tables with secret names are not named either
		// (an alias would hide them from the masking); SELECT * still
		// shows them masked.
		if ( preg_match_all( '/[A-Za-z_$][A-Za-z0-9_$]*/', $bare . ' ' . implode( ' ', $idents ), $ids ) ) {
			foreach ( array_unique( $ids[0] ) as $id ) {
				if ( preg_match( self::SECRET_RE, $id ) ) {
					return array( 'error' => 'The query names a column or table with a secret name (' . $id . '): use SELECT * to see that it is there, masked.' );
				}
			}
		}
		// 1.12.1: values are masked by the column names that come back, so
		// nothing may rename columns behind our back: no set operations
		// (UNION / INTERSECT / EXCEPT) and no column lists on a CTE or a
		// derived table ("WITH t(a, b) AS", "(SELECT …) AS t(a, b)").
		if ( preg_match( '/\b(UNION|INTERSECT|EXCEPT)\b/i', $bare, $w ) ) {
			return array( 'error' => 'Not allowed in a read-only query: ' . strtoupper( $w[1] ) . '. Run the SELECTs one by one.' );
		}
		if ( preg_match( '/\)\s*AS\s*\(/i', $bare ) || preg_match( '/\bWITH\s+(?:RECURSIVE\s+)?[A-Za-z0-9_$]+\s*\(/i', $bare ) || preg_match( '/\)\s*(?:AS\s+)?(?!(?:AND|OR|NOT|XOR|IN|IS|LIKE|REGEXP|RLIKE|BETWEEN|ON|USING|WHEN|THEN|ELSE|END|DIV|MOD|OVER|ESCAPE|COLLATE|SOUNDS|MEMBER|JOIN|LEFT|RIGHT|INNER|OUTER|CROSS|STRAIGHT_JOIN|NATURAL|WHERE|GROUP|ORDER|HAVING|LIMIT|OFFSET|WINDOW|SELECT|FROM|ASC|DESC|ANY|ALL|SOME|EXISTS|CASE|INTERVAL|BINARY|NULL|WITH|ROLLUP|PARTITION|ROWS|RANGE|LATERAL)\b)[A-Za-z_$][A-Za-z0-9_$]*\s*\(/i', $bare ) ) {
			return array( 'error' => 'Column lists on a CTE or a derived table are not allowed: give the columns their names inside the SELECT.' );
		}
		if ( preg_match( '/\b(mysql|performance_schema|sys)\s*\./i', $bare ) ) {
			return array( 'error' => 'The server\'s own schemas (mysql, performance_schema, sys) are never readable.' );
		}
		// 1.16.1: SHOW only with LIKE (SHOW … WHERE gets no time limit on
		// MySQL), and EXPLAIN / DESCRIBE of one plain SELECT.
		if ( 'show' === $kind && preg_match( '/\bWHERE\b/i', $bare ) ) {
			return array( 'error' => 'SHOW takes LIKE \'pattern\' only, not WHERE: use SELECT on information_schema for more.' );
		}
		if ( ( 'explain' === $kind || 'describe' === $kind ) && preg_match_all( '/\bSELECT\b/i', $bare ) > 1 ) {
			return array( 'error' => 'EXPLAIN and DESCRIBE take one SELECT without subqueries.' );
		}
		// 1.16.1: the TABLE statement is SELECT * by another name.
		if ( 'show' !== $kind && preg_match( '/\bTABLE\b/i', $bare ) ) {
			return array( 'error' => 'Not allowed in a read-only query: TABLE. Use SELECT with the columns you need.' );
		}
		$lists = self::select_lists( $bare );
		if ( '' !== $lists ) {
			return array( 'error' => $lists );
		}
		$pairs = self::value_pairs( $bare );
		if ( '' !== $pairs ) {
			return array( 'error' => $pairs );
		}
		$uses = self::value_uses( $bare );
		if ( '' !== $uses ) {
			return array( 'error' => $uses );
		}
		$names = self::output_names( $bare );
		if ( '' !== $names ) {
			return array( 'error' => $names );
		}
		// 1.13.12: DESC / DESCRIBE with a statement is EXPLAIN, so it gets the check too.
		if ( 'show' !== $kind && ( 'describe' !== $kind || preg_match( '/\b(SELECT|TABLE|WITH)\b/i', $bare ) ) ) {
			$pii_uses = self::pii_uses( $bare );
			if ( '' !== $pii_uses ) {
				return array( 'error' => $pii_uses );
			}
		}

		if ( 'select' === $kind ) {
			$sql = self::cap_limit( $sql, $bare, $max_rows );
		}
		return array(
			'sql'  => $sql,
			'kind' => $kind,
		);
	}

	/**
	 * Values are masked by the name that comes back next to them
	 * (option_name / meta_key), so that name must be the real one. When a
	 * query reads option_value or meta_value: one SELECT only (no UNION,
	 * WITH, subquery or derived table), the four columns only as plain
	 * columns under their own name, and a name and its value from the same
	 * table. Returns the refusal, or ''.
	 */
	private static function value_pairs( string $bare ): string {
		if ( ! preg_match( '/\b(option_value|meta_value)\b/i', $bare ) ) {
			return '';
		}
		$why = 'Reading option_value or meta_value needs a single plain SELECT (no UNION, WITH, subquery or derived table), with option_name / meta_key as plain columns of the same table. Filter with JOIN and WHERE instead.';
		if ( preg_match_all( '/\bSELECT\b/i', $bare ) > 1 || preg_match( '/\b(UNION|WITH)\b/i', $bare ) ) {
			return $why;
		}
		$items = self::outer_items( $bare );
		$quals = array();
		$star  = false;
		$named = false;
		foreach ( $items as $item ) {
			if ( preg_match( '/^(?:[A-Za-z0-9_$]+\s*\.\s*)?\*$/', $item ) ) {
				$star = true;
				continue;
			}
			$plain = preg_match( '/^(?:([A-Za-z0-9_$]+)\s*\.\s*)?(option_name|option_value|meta_key|meta_value)(?:\s+(?:AS\s+)?([A-Za-z0-9_$]+))?$/i', $item, $m );
			$out   = '';
			if ( preg_match( '/(?:\bAS\s+|\s)([A-Za-z0-9_$]+)$/i', $item, $a ) ) {
				$out = strtolower( $a[1] );
			} elseif ( preg_match( '/(?:^|\.)\s*([A-Za-z0-9_$]+)$/', $item, $a ) ) {
				$out = strtolower( $a[1] );
			}
			$reads = (bool) preg_match( '/\b(option_value|meta_value)\b/i', $item );
			if ( ! in_array( $out, array( 'option_name', 'option_value', 'meta_key', 'meta_value' ), true ) ) {
				// 1.12.1: a value under another name (alias, function) is refused,
				// so no output name can hide it from the masking.
				if ( $reads ) {
					return $why;
				}
				continue;
			}
			if ( ! $plain || ( isset( $m[3] ) && '' !== $m[3] && strtolower( $m[3] ) !== strtolower( $m[2] ) ) ) {
				return $why;
			}
			$named = true;
			// 1.13.9: aliases compared as written ("A" and "a" are two tables).
			$quals[ $out ] = (string) $m[1];
		}
		if ( $star && $named ) {
			return $why;
		}
		foreach ( array( 'option_name' => 'option_value', 'meta_key' => 'meta_value' ) as $n => $v ) {
			if ( isset( $quals[ $n ], $quals[ $v ] ) && $quals[ $n ] !== $quals[ $v ] ) {
				return $why;
			}
		}
		return '';
	}

	/**
	 * 1.13.9: where option_value / meta_value may appear. Masking works on
	 * what comes back, so the values may not steer the query either: in
	 * the select list only as plain columns (value_pairs()), elsewhere only
	 * as an exact comparison with quoted text ("meta_value = '…'", "<>",
	 * "IN ('…', …)", "IS NULL"). No LIKE, ranges, functions, joins on the
	 * value, sorting or grouping by it; with a meta or options table, no
	 * sorting or grouping by column number either. Returns the refusal, or ''.
	 */
	private static function value_uses( string $bare ): string {
		// 1.16.1: column numbers point at columns the checks never see by
		// name (a personal column, or one behind *), so they are refused on
		// every table.
		if ( preg_match_all( '/\b(?:ORDER|GROUP|PARTITION)\s+BY\b/i', $bare, $mm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $mm[0] as $hit ) {
				foreach ( self::clause_items( $bare, $hit[1] + strlen( $hit[0] ) ) as $item ) {
					if ( preg_match( '/^[0-9]+(\s+(ASC|DESC))?$/i', $item ) ) {
						return 'Sort and group by column names or aliases, not by column numbers.';
					}
				}
			}
		}
		if ( ! preg_match_all( '/(?:[A-Za-z0-9_$]+\s*\.\s*)?\b(?:option_value|meta_value)\b/i', $bare, $mm, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}
		$why = 'option_value and meta_value can be read in the select list, and compared only exactly with quoted text (= \'…\', <> \'…\', IN (\'…\'), IS NULL). LIKE, ranges, functions, joins, sorting or grouping on them are refused, since their masking would not hold; filter by meta_key / option_name and ids instead.';
		list( $from, $to ) = self::outer_range( $bare );
		$guesses = 0;
		$need    = array();
		foreach ( $mm[0] as $hit ) {
			$at = $hit[1];
			if ( $at >= $from && $at < $to ) {
				continue; // The select list: value_pairs() checked it.
			}
			if ( ! self::exact_use( $bare, $at, strlen( $hit[0] ) ) ) {
				return $why;
			}
			$n = self::guesses( $bare, $at, strlen( $hit[0] ) );
			if ( $n > 0 ) {
				$guesses += $n;
				preg_match( '/^(?:([A-Za-z0-9_$]+)\s*\.\s*)?(option_value|meta_value)$/i', (string) preg_replace( '/\s+/', '', $hit[0] ), $c );
				$need[] = array( (string) ( $c[1] ?? '' ), 'option_value' === strtolower( (string) ( $c[2] ?? '' ) ) ? 'option_name' : 'meta_key' );
			}
		}
		if ( ! $need ) {
			return '';
		}
		// 1.16.1: a comparison with a value tells whether a guess was right,
		// even when the value comes back masked. So the same query must keep
		// to named, non-secret rows: its WHERE pins option_name / meta_key of
		// that table exactly (= '…' or IN ('…')), with no OR, NOT, CASE or
		// IF that could step around the pin, and with 10 values at most.
		$pin = 'Comparing option_value or meta_value needs the WHERE of the same query to name the rows exactly, with option_name / meta_key = \'…\' or IN (\'…\') of that table, without OR, NOT, CASE or IF, and with 10 values at most.';
		if ( $guesses > 10 ) {
			return $pin;
		}
		$scan = (string) preg_replace( array( '/\bIS\s+NOT\s+NULL\b/i', '/!=/' ), array( 'IS NULL', '<>' ), $bare );
		if ( preg_match( '/\b(?:OR|XOR|NOT|CASE|IF|IFNULL|COALESCE|NULLIF|ELT|FIELD)\b|\|\||!/i', $scan ) ) {
			return $pin;
		}
		if ( ! preg_match( '/\bWHERE\b/i', $bare, $w, PREG_OFFSET_CAPTURE ) ) {
			return $pin;
		}
		$where = $w[0][1];
		$end   = preg_match( '/\b(?:GROUP|HAVING|ORDER|LIMIT|WINDOW)\b/i', $bare, $e, PREG_OFFSET_CAPTURE, $where ) ? $e[0][1] : strlen( $bare );
		foreach ( $need as $n ) {
			list( $qual, $name ) = $n;
			$found = false;
			if ( preg_match_all( '/(?:([A-Za-z0-9_$]+)\s*\.\s*)?\b' . $name . '\b/i', $bare, $pp, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $pp[0] as $k => $p ) {
					$pq = isset( $pp[1][ $k ] ) && -1 !== $pp[1][ $k ][1] ? (string) $pp[1][ $k ][0] : '';
					if ( $p[1] > $where && $p[1] < $end && ( '' === $pq || '' === $qual || $pq === $qual ) && self::exact_use( $bare, $p[1], strlen( $p[0] ) ) && self::guesses( $bare, $p[1], strlen( $p[0] ) ) > 0 ) {
						$found = true;
					}
				}
			}
			if ( ! $found ) {
				return $pin;
			}
		}
		return '';
	}

	/** 1.16.1: how many quoted values the exact comparison at $at tries (IS NULL: none). */
	private static function guesses( string $bare, int $at, int $len ): int {
		$after = substr( $bare, $at + $len );
		if ( preg_match( "/^\s+(?:NOT\s+)?IN\s*\(((?:\s*''\s*,?)*)\)/i", $after, $in ) ) {
			return substr_count( $in[1], "''" );
		}
		if ( preg_match( '/^\s+IS\s+(?:NOT\s+)?NULL\b/i', $after ) ) {
			return 0;
		}
		return 1;
	}

	/**
	 * Whether the column at $at (length $len) in $bare is only compared
	 * exactly with quoted text: "= '…'", "<> '…'", "IN ('…', …)", "IS NULL".
	 */
	private static function exact_use( string $bare, int $at, int $len ): bool {
		$after  = substr( $bare, $at + $len );
		$before = substr( $bare, 0, $at );
		$ok     = preg_match( "/^\s*(?:=|<>|!=|<=>)\s*''(?!\s*(?:[-+*\/%|&^]|COLLATE\b|\|\||'))/i", $after )
			|| preg_match( "/^\s+(?:NOT\s+)?IN\s*\(\s*''(?:\s*,\s*'')*\s*\)/i", $after )
			|| preg_match( '/^\s+IS\s+(?:NOT\s+)?NULL\b/i', $after );
		$ok     = $ok || ( preg_match( "/''\s*(?:=|<>|!=|<=>)\s*$/", $before ) && preg_match( '/^\s*(?:$|\)|AND\b|OR\b|XOR\b|LIMIT\b|ORDER\b|GROUP\b|HAVING\b)/i', $after ) );
		// Nothing may work on the value before the comparison.
		return $ok && ! preg_match( '/(?:[-+*\/%|&^~!]|\b(?:CAST|CONVERT|INTERVAL)|\|\|)\s*$/i', $before );
	}

	/**
	 * 1.13.11: with personal data masked, a personal column may steer the
	 * query only as an exact comparison with quoted text (as option_value
	 * and meta_value): no functions, LIKE, ranges, joins, sorting or
	 * grouping on it, since the rows that come back would tell its value.
	 * Table names and qualifiers are not columns. Returns the refusal, or ''.
	 */
	private static function pii_uses( string $bare ): string {
		global $wpdb;
		if ( ! SBR_Settings::v( 'pii_mask' ) || ! preg_match_all( '/[A-Za-z_$][A-Za-z0-9_$]*/', $bare, $mm, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}
		// 1.13.12: only the first select list (what comes back) is left to
		// output_names(); a select list inside a subquery can steer the
		// query, so its personal columns get the exact-comparison rule too.
		$lists = array();
		if ( preg_match( '/\bSELECT\b(\s+(?:DISTINCT|ALL|DISTINCTROW|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b)*/i', $bare, $ss, PREG_OFFSET_CAPTURE ) ) {
			$from    = $ss[0][1] + strlen( $ss[0][0] );
			$lists[] = array( $from, self::list_end( $bare, $from ) );
		}
		$tables = null;
		$count  = array();
		foreach ( $mm[0] as $hit ) {
			list( $id, $at ) = $hit;
			// 1.17.0: WooCommerce sessions hold the customer (address, phone)
			// as serialized data, so that column only as exact comparisons too.
			if ( ! self::is_pii( $id ) && 'session_value' !== strtolower( $id ) ) {
				continue;
			}
			if ( $at > 0 && preg_match( '/[A-Za-z0-9_$]/', $bare[ $at - 1 ] ) ) {
				continue; // Part of a longer word (not a token start).
			}
			$in_list = false;
			foreach ( $lists as $r ) {
				$in_list = $in_list || ( $at >= $r[0] && $at < $r[1] );
			}
			if ( $in_list ) {
				continue; // output_names() checked the select lists.
			}
			if ( preg_match( '/^\s*\./', substr( $bare, $at + strlen( $id ), 8 ) ) ) {
				continue; // A qualifier (table or alias), not a column.
			}
			if ( null === $tables ) {
				$tables = array_map( 'strtolower', (array) $wpdb->get_col( 'SHOW TABLES' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			}
			if ( in_array( strtolower( $id ), $tables, true ) ) {
				continue;
			}
			if ( ! self::exact_use( $bare, $at, strlen( $id ) ) ) {
				return 'Personal data (' . $id . ') can be read in the select list, and compared only exactly with quoted text (= \'…\', IN (\'…\'), IS NULL), so that it stays masked. Filter by ids instead.';
			}
			// 1.13.12: at most 10 values in one IN list; 1.16.1: and in the
			// whole query (IN lists and = / <> together), so OR chains cannot
			// try more guesses either.
			$lc            = strtolower( $id );
			$count[ $lc ]  = ( $count[ $lc ] ?? 0 ) + self::guesses( $bare, $at, strlen( $id ) );
			if ( $count[ $lc ] > 10 ) {
				return 'Personal data (' . $id . ') may be compared with at most 10 values in one query.';
			}
		}
		return '';
	}

	/** Where the select list that starts at $i ends (its FROM, closing parenthesis, or the end). */
	private static function list_end( string $bare, int $i ): int {
		$len   = strlen( $bare );
		$depth = 0;
		for ( ; $i < $len; $i++ ) {
			$ch = $bare[ $i ];
			if ( 0 === $depth && ( ')' === $ch || ( preg_match( '/\G(FROM|UNION|WHERE|LIMIT|INTO)\b/i', $bare, $k, 0, $i ) && ! preg_match( '/[A-Za-z0-9_$]/', $bare[ $i - 1 ] ) ) ) ) {
				return $i;
			}
			if ( '(' === $ch ) {
				++$depth;
			} elseif ( ')' === $ch ) {
				--$depth;
			}
		}
		return $len;
	}

	/**
	 * 1.13.10: masking reads the names that come back, so in every select
	 * list (subqueries included) an output named option_name, meta_key,
	 * option_value or meta_value is that plain column, and (personal data
	 * masked) a column with a personal name comes back under a personal
	 * name, never renamed or inside an expression. Returns the refusal, or ''.
	 */
	private static function output_names( string $bare ): string {
		if ( ! preg_match_all( '/\bSELECT\b(\s+(?:DISTINCT|ALL|DISTINCTROW|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b)*/i', $bare, $mm, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}
		$pii   = (bool) SBR_Settings::v( 'pii_mask' );
		$names = array( 'option_name', 'option_value', 'meta_key', 'meta_value' );
		foreach ( $mm[0] as $hit ) {
			foreach ( self::list_items( $bare, $hit[1] + strlen( $hit[0] ) ) as $item ) {
				if ( preg_match( '/^(?:[A-Za-z0-9_$]+\s*\.\s*)?\*$/', $item ) ) {
					continue;
				}
				$out = '';
				if ( preg_match( '/(?:\bAS\s+|\s)([A-Za-z0-9_$]+)$/i', $item, $a ) ) {
					$out = strtolower( $a[1] );
				} elseif ( preg_match( '/(?:^|\.)\s*([A-Za-z0-9_$]+)$/', $item, $a ) ) {
					$out = strtolower( $a[1] );
				}
				$plain = preg_match( '/^(?:[A-Za-z0-9_$]+\s*\.\s*)?([A-Za-z0-9_$]+)(?:\s+(?:AS\s+)?([A-Za-z0-9_$]+))?$/i', $item, $m );
				$col   = $plain ? strtolower( $m[1] ) : '';
				if ( in_array( $out, $names, true ) && ( ! $plain || $col !== $out ) ) {
					return 'A column named ' . $out . ' must be that column itself: other values may not come back under that name.';
				}
				if ( $pii && preg_match_all( '/[A-Za-z_$][A-Za-z0-9_$]*/', $item, $ids ) ) {
					foreach ( $ids[0] as $id ) {
						if ( self::is_pii( $id ) && ! ( $plain && $col === strtolower( $id ) && self::is_pii( $out ) ) ) {
							return 'Personal data (' . $id . ') comes back only as a plain column under a personal name, so that it stays masked.';
						}
					}
				}
			}
		}
		return '';
	}

	/** 1.16.1: functions a select list may use: they keep values in the form the masking reads. */
	const SAFE_FUNCS = array( 'COUNT', 'SUM', 'AVG', 'MIN', 'MAX', 'LENGTH', 'CHAR_LENGTH', 'CHARACTER_LENGTH', 'OCTET_LENGTH', 'ROUND', 'FLOOR', 'CEIL', 'CEILING', 'ABS', 'SIGN', 'TRUNCATE', 'MOD', 'DATE', 'TIME', 'YEAR', 'MONTH', 'DAY', 'DAYOFMONTH', 'DAYOFWEEK', 'DAYOFYEAR', 'WEEK', 'WEEKDAY', 'YEARWEEK', 'QUARTER', 'HOUR', 'MINUTE', 'SECOND', 'DATE_FORMAT', 'TIME_FORMAT', 'UNIX_TIMESTAMP', 'FROM_UNIXTIME', 'NOW', 'CURDATE', 'CURTIME', 'CURRENT_DATE', 'CURRENT_TIMESTAMP', 'UTC_TIMESTAMP', 'UTC_DATE', 'DATEDIFF', 'TIMESTAMPDIFF', 'DATE_ADD', 'DATE_SUB', 'ADDDATE', 'SUBDATE', 'LAST_DAY', 'STR_TO_DATE', 'COALESCE', 'IFNULL', 'NULLIF', 'IF', 'GREATEST', 'LEAST', 'CAST', 'ROW_NUMBER', 'RANK', 'DENSE_RANK', 'OVER', 'IN', 'EXISTS', 'AND', 'OR', 'XOR', 'NOT', 'WHEN', 'THEN', 'ELSE', 'CASE', 'ANY', 'ALL', 'SOME', 'LIKE', 'INTERVAL', 'BETWEEN', 'IS', 'DISTINCT' );

	/**
	 * 1.16.1: what every select list (subqueries included) may hold.
	 *  - No quoted text in place of a column name: a quoted alias could
	 *    pose as option_name or meta_key and unmask the value next to it.
	 *  - No "*" inside a subquery or derived table (EXISTS aside): a whole
	 *    row compared with a guessed one tells its hidden values.
	 *  - Only functions that keep values in the form the masking reads.
	 *    HEX, CONCAT, SUBSTRING, REPLACE and the like would hand back
	 *    e-mails, phones and keys in a form no mask recognises; so would
	 *    JSON paths (->) and ||. 1.17.0: also LOWER / UPPER, TRIM,
	 *    GROUP_CONCAT and CAST to text, which change or cut serialized
	 *    data so that it no longer decodes for the key-based masks.
	 * Returns the refusal, or ''.
	 */
	private static function select_lists( string $bare ): string {
		if ( ! preg_match_all( '/\bSELECT\b(\s+(?:DISTINCT|ALL|DISTINCTROW|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b)*/i', $bare, $mm, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}
		foreach ( $mm[0] as $hit ) {
			$before = substr( $bare, 0, $hit[1] );
			$depth  = substr_count( $before, '(' ) - substr_count( $before, ')' );
			$exists = (bool) preg_match( '/\bEXISTS\s*\(\s*$/i', $before );
			foreach ( self::list_items( $bare, $hit[1] + strlen( $hit[0] ) ) as $item ) {
				if ( preg_match( '/^(?:[A-Za-z0-9_$]+\s*\.\s*)?\*$/', $item ) ) {
					if ( $depth > 0 && ! $exists ) {
						return 'SELECT * is allowed only in the outer query (and in EXISTS): name the columns of a subquery or derived table.';
					}
					continue;
				}
				if ( preg_match( "/\bAS\s*''$/i", $item ) || ( preg_match( "/^(.*\S)\s+''$/s", $item, $q ) && ! preg_match( '/(?:[=<>!,(+\-*\/%|&^~]|\b(?:LIKE|ESCAPE|REGEXP|RLIKE|AND|OR|XOR|NOT|IS|IN|BETWEEN|THEN|ELSE|WHEN|BINARY|COLLATE|SOUNDS|INTERVAL|USING|DISTINCT|ALL|SELECT))$/i', $q[1] ) ) ) {
					return 'A column name may not be quoted text: give names without quotes or in `backticks`.';
				}
				if ( false !== strpos( $item, '->' ) || false !== strpos( $item, '||' ) || preg_match( '/\bSEPARATOR\b/i', $item ) ) {
					return 'JSON paths (->), || and GROUP_CONCAT … SEPARATOR are not allowed in a select list: select the column itself.';
				}
				// 1.17.0: CAST only to numbers and dates; a cast to text can
				// cut a value short, so the masks would not know it.
				if ( preg_match_all( '/\bCAST\s*\((?:[^()]|\([^()]*\))*?\bAS\s+([A-Za-z]+)/i', $item, $casts ) && array_diff( array_map( 'strtoupper', $casts[1] ), array( 'SIGNED', 'UNSIGNED', 'DECIMAL', 'DATE', 'DATETIME', 'TIME', 'INTEGER', 'INT', 'DOUBLE', 'FLOAT', 'REAL', 'YEAR' ) ) ) {
					return 'CAST is allowed only to numbers and dates (SIGNED, UNSIGNED, DECIMAL, DATE, DATETIME, TIME).';
				}
				// DECIMAL(m, n) is a type, not a function.
				$scan = (string) preg_replace( '/\bAS\s+[A-Za-z]+\s*\(/i', 'AS [', $item );
				if ( preg_match_all( '/([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $scan, $fn ) ) {
					foreach ( $fn[1] as $f ) {
						if ( ! in_array( strtoupper( $f ), self::SAFE_FUNCS, true ) ) {
							return 'Not allowed in a select list: ' . strtoupper( $f ) . '(). Select the column itself; counts, sums, dates, rounding, COALESCE, IF and CAST to numbers or dates are allowed.';
						}
					}
				}
			}
		}
		return '';
	}

	/** The top-level items of a select list that starts at $i (up to its FROM or closing parenthesis). */
	private static function list_items( string $bare, int $i ): array {
		$len   = strlen( $bare );
		$depth = 0;
		$cur   = '';
		$items = array();
		for ( ; $i < $len; $i++ ) {
			$ch = $bare[ $i ];
			if ( 0 === $depth && ( ')' === $ch || ( preg_match( '/\G(FROM|UNION|WHERE|LIMIT|INTO)\b/i', $bare, $k, 0, $i ) && ! preg_match( '/[A-Za-z0-9_$]/', $bare[ $i - 1 ] ) ) ) ) {
				break;
			}
			if ( '(' === $ch ) {
				++$depth;
			} elseif ( ')' === $ch ) {
				--$depth;
			} elseif ( ',' === $ch && 0 === $depth ) {
				$items[] = trim( $cur );
				$cur     = '';
				continue;
			}
			$cur .= $ch;
		}
		$items[] = trim( $cur );
		return array_values( array_filter( $items, 'strlen' ) );
	}

	/** The top-level items of an ORDER / GROUP / PARTITION BY list that starts at $i. */
	private static function clause_items( string $bare, int $i ): array {
		$len   = strlen( $bare );
		$depth = 0;
		$cur   = '';
		$items = array();
		for ( ; $i < $len; $i++ ) {
			$ch = $bare[ $i ];
			if ( 0 === $depth && ( ')' === $ch || preg_match( '/\G(LIMIT|HAVING|WINDOW|ORDER|GROUP|ROWS|RANGE|UNION|FOR)\b/i', $bare, $k, 0, $i ) && ! preg_match( '/[A-Za-z0-9_$]/', $bare[ $i - 1 ] ) ) ) {
				break;
			}
			if ( '(' === $ch ) {
				++$depth;
			} elseif ( ')' === $ch ) {
				--$depth;
			} elseif ( ',' === $ch && 0 === $depth ) {
				$items[] = trim( $cur );
				$cur     = '';
				continue;
			}
			$cur .= $ch;
		}
		$items[] = trim( $cur );
		return $items;
	}

	/** Byte range [from, to) of the outer select list in $bare (0, 0 when none). */
	private static function outer_range( string $bare ): array {
		if ( ! preg_match( '/\bSELECT\b(\s+(?:DISTINCT|ALL|DISTINCTROW|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b)*/i', $bare, $m, PREG_OFFSET_CAPTURE ) ) {
			return array( 0, 0 );
		}
		$len   = strlen( $bare );
		$depth = 0;
		$from  = $m[0][1] + strlen( $m[0][0] );
		for ( $i = $from; $i < $len; $i++ ) {
			$ch = $bare[ $i ];
			if ( 0 === $depth && preg_match( '/\GFROM\b/i', $bare, $f, 0, $i ) && ( 0 === $i || ! preg_match( '/[A-Za-z0-9_$]/', $bare[ $i - 1 ] ) ) ) {
				return array( $from, $i );
			}
			if ( '(' === $ch ) {
				++$depth;
			} elseif ( ')' === $ch ) {
				--$depth;
			}
		}
		return array( $from, $len );
	}

	/** Items of the outer select list (top-level commas, up to the top-level FROM). */
	private static function outer_items( string $bare ): array {
		if ( ! preg_match( '/\bSELECT\b(\s+(?:DISTINCT|ALL|DISTINCTROW|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\b)*/i', $bare, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$len   = strlen( $bare );
		$depth = 0;
		$cur   = '';
		$items = array();
		for ( $i = $m[0][1] + strlen( $m[0][0] ); $i < $len; $i++ ) {
			$ch = $bare[ $i ];
			if ( 0 === $depth && preg_match( '/\GFROM\b/i', $bare, $f, 0, $i ) && ( 0 === $i || ! preg_match( '/[A-Za-z0-9_$]/', $bare[ $i - 1 ] ) ) ) {
				break;
			}
			if ( '(' === $ch ) {
				++$depth;
			} elseif ( ')' === $ch ) {
				--$depth;
			} elseif ( ',' === $ch && 0 === $depth ) {
				$items[] = trim( $cur );
				$cur     = '';
				continue;
			}
			$cur .= $ch;
		}
		$items[] = trim( $cur );
		return array_values( array_filter( $items, 'strlen' ) );
	}

	/**
	 * Replaces quoted literals ('…', "…") and back-quoted identifiers with
	 * placeholders. $literals receives the text of the quoted literals.
	 * Returns null on unbalanced quotes.
	 */
	private static function strip_literals( string $sql, array &$literals, array &$idents = array() ): ?string {
		$out = '';
		$len = strlen( $sql );
		$i   = 0;
		while ( $i < $len ) {
			$ch = $sql[ $i ];
			if ( "'" === $ch || '"' === $ch || '`' === $ch ) {
				$q   = $ch;
				$j   = $i + 1;
				$buf = '';
				$end = false;
				while ( $j < $len ) {
					$c = $sql[ $j ];
					if ( '\\' === $c && '`' !== $q && $j + 1 < $len ) {
						$buf .= $sql[ $j + 1 ];
						$j   += 2;
						continue;
					}
					if ( $c === $q ) {
						if ( $j + 1 < $len && $sql[ $j + 1 ] === $q ) {
							$buf .= $q;
							$j   += 2;
							continue;
						}
						$end = true;
						break;
					}
					$buf .= $c;
					++$j;
				}
				if ( ! $end ) {
					return null;
				}
				if ( '`' === $q ) {
					// An identifier: keep its name visible to the checks.
					// 1.13.9: a name with other characters gets a name of
					// its own, so it never equals another alias.
					$idents[] = $buf;
					if ( preg_match( '/^[A-Za-z0-9_$]+$/', $buf ) ) {
						$out .= ' ' . $buf . ' ';
					} else {
						$out .= ' bq' . count( $literals ) . '_' . md5( $buf ) . ' ';
					}
				} else {
					$literals[] = $buf;
					$out       .= " '' ";
				}
				$i = $j + 1;
				continue;
			}
			$out .= $ch;
			++$i;
		}
		return $out;
	}

	/** Appends LIMIT, or lowers a final LIMIT, so at most $max + 1 rows come back. */
	private static function cap_limit( string $sql, string $bare, int $max ): string {
		$cap = $max + 1;
		if ( preg_match( '/\bLIMIT\s+(\d+)\s*(,\s*(\d+))?\s*(OFFSET\s+\d+\s*)?$/i', $sql, $m, PREG_OFFSET_CAPTURE ) && preg_match( '/\bLIMIT\s+\d+\s*(,\s*\d+)?\s*(OFFSET\s+\d+\s*)?$/i', $bare ) ) {
			if ( isset( $m[3] ) && '' !== $m[3][0] ) {
				// LIMIT offset, count.
				$count = (int) $m[3][0];
				if ( $count > $cap ) {
					return substr( $sql, 0, $m[0][1] ) . 'LIMIT ' . (int) $m[1][0] . ', ' . $cap;
				}
				return $sql;
			}
			$count = (int) $m[1][0];
			if ( $count > $cap ) {
				$tail = isset( $m[4] ) ? ' ' . trim( $m[4][0] ) : '';
				return substr( $sql, 0, $m[0][1] ) . 'LIMIT ' . $cap . $tail;
			}
			return $sql;
		}
		return $sql . ' LIMIT ' . $cap;
	}

	/**
	 * Cleans the rows of a query result: blocked columns, secret and
	 * personal-data values, serialized meta / option values (decoded,
	 * cleaned, returned as arrays).
	 */
	public static function clean_rows( array $rows, string $sql, array $origin = array() ): array {
		if ( ! $rows ) {
			return $rows;
		}
		$pii       = (bool) SBR_Settings::v( 'pii_mask' );
		// 1.13.12: column names are compared without case (the server
		// returns them as the query wrote them).
		$cols      = array_map( 'strtolower', array_map( 'strval', array_keys( (array) $rows[0] ) ) );
		// Any meta table (postmeta, usermeta, wc_orders_meta, order_itemmeta…)
		// or options: a value is judged by its key, so it needs the key.
		$sensitive = (bool) preg_match( '/(meta|options)\b/i', $sql );
		$blind     = array();
		foreach ( array( 'option_value' => 'option_name', 'meta_value' => 'meta_key' ) as $val => $name ) {
			if ( $sensitive && in_array( $val, $cols, true ) && ! in_array( $name, $cols, true ) ) {
				$blind[ $val ] = $name;
			}
			// 1.16.1: when the server says where each column comes from
			// ($origin: lowercased name => array( column, table alias )), a
			// value is judged by its name only when both are those very
			// columns of one table; anything else under these names is masked.
			if ( isset( $origin[ $val ] ) || isset( $origin[ $name ] ) ) {
				$ov = $origin[ $val ] ?? null;
				$on = $origin[ $name ] ?? null;
				$fake_v = null !== $ov && $ov[0] !== $val;
				$fake_n = null !== $on && $on[0] !== $name;
				if ( $fake_v || $fake_n || ( null !== $ov && null !== $on && $ov[1] !== $on[1] ) ) {
					$blind[ $val ] = $name;
					if ( $fake_n ) {
						$blind[ $name ] = $name;
					}
				}
			}
		}
		// The value read under another name (alias, CONCAT, SUBSTR…): every
		// column except plain ids and keys is hidden.
		$hidden = false;
		foreach ( array( 'option_value', 'meta_value' ) as $val ) {
			if ( preg_match( '/\b' . $val . '\b/i', self::select_list( $sql ) ) && ! in_array( $val, $cols, true ) ) {
				$hidden = true;
			}
		}
		$pair_name = '';
		foreach ( self::PAIR_NAMES as $pn ) {
			if ( in_array( $pn, $cols, true ) ) {
				$pair_name = $pn;
				break;
			}
		}
		$out = array();
		foreach ( $rows as $row ) {
			$row  = (array) $row;
			$low  = array_change_key_case( $row, CASE_LOWER );
			$name = '';
			if ( isset( $low['option_name'] ) ) {
				$name = (string) $low['option_name'];
			} elseif ( isset( $low['meta_key'] ) ) {
				$name = (string) $low['meta_key'];
			}
			foreach ( $row as $col => $v ) {
				$lc = strtolower( (string) $col );
				if ( in_array( $lc, self::BLOCKED_COLUMNS, true ) || self::is_secret( (string) $col ) ) {
					$row[ $col ] = null === $v ? null : self::MASK;
					continue;
				}
				if ( $hidden && ! preg_match( '/^(id|[a-z_]*_id|meta_key|option_name|autoload)$/', $lc ) ) {
					$row[ $col ] = null === $v ? null : self::MASK . ' (select meta_value / option_value by its own name, with meta_key / option_name)';
					continue;
				}
				if ( isset( $blind[ $lc ] ) ) {
					$row[ $col ] = self::MASK . ' (select ' . $blind[ $lc ] . ' too to see this value)';
					continue;
				}
				// 1.13.9: a value is judged by its own name column only.
				if ( 'option_value' === $lc || 'meta_value' === $lc ) {
					$own  = 'option_value' === $lc ? 'option_name' : 'meta_key';
					$name = isset( $low[ $own ] ) ? (string) $low[ $own ] : '';
				}
				if ( ( 'option_value' === $lc || 'meta_value' === $lc ) && '' !== $name ) {
					if ( self::is_secret( $name ) ) {
						$row[ $col ] = null === $v ? null : self::MASK;
						continue;
					}
					if ( $pii && self::is_pii( $name ) ) {
						$row[ $col ] = self::mask_value( $name, $v );
						continue;
					}
				}
				// 1.17.0: any other {name, value} row (settings or form tables
				// of other plugins) is judged by its name column too.
				if ( '' !== $pair_name && in_array( $lc, self::PAIR_VALUES, true ) && null !== $v && '' !== $v ) {
					$pn = (string) ( $low[ $pair_name ] ?? '' );
					if ( self::is_secret( $pn ) ) {
						$row[ $col ] = self::MASK;
						continue;
					}
					if ( $pii && self::is_pii( $pn ) ) {
						$row[ $col ] = self::mask_value( $pn, $v );
						continue;
					}
				}
				if ( is_string( $v ) && is_serialized( $v ) ) {
					$data = @unserialize( trim( $v ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- no objects.
					if ( false !== $data || 'b:0;' === trim( $v ) ) {
						$row[ $col ] = self::clean_tree( $data );
						continue;
					}
				}
				// 1.17.0: serialized data or JSON that no longer decodes (cut
				// short or changed) cannot be cleaned by its keys: hidden.
				if ( is_string( $v ) && self::broken_structure( $v ) ) {
					$row[ $col ] = self::MASK . ' (stored data that does not decode)';
					continue;
				}
				if ( $pii && self::is_pii( (string) $col ) ) {
					$row[ $col ] = self::mask_value( (string) $col, $v );
				} elseif ( is_string( $v ) ) {
					// E-mails, phones and keys under any column name; 1.16.1:
					// JSON cells cleaned by their keys, and key = value text.
					$row[ $col ] = self::clean_string( $v );
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/** 1.17.0: name columns of {name, value} rows, in order of preference. */
	const PAIR_NAMES = array( 'option_name', 'meta_key', 'name', 'key', 'setting_name', 'setting_key', 'setting', 'option', 'field', 'field_name', 'meta_name' );

	/** 1.17.0: value columns judged by the name column of their row. */
	const PAIR_VALUES = array( 'value', 'val', 'setting_value', 'field_value', 'data', 'meta_value', 'option_value' );

	/**
	 * 1.17.0: true for text that holds serialized data or JSON that does not
	 * decode (a cut or changed copy), whose keys the masks cannot read.
	 */
	public static function broken_structure( string $v ): bool {
		$t = trim( $v );
		if ( '' === $t ) {
			return false;
		}
		if ( preg_match( '/(?:^|[^A-Za-z0-9])[aOC]:\d+:[{"]|s:\d+:"|^[aOsCidbN]:[\d;:]/i', $t ) ) {
			return true;
		}
		if ( ( '{' === $t[0] || '[' === $t[0] ) && preg_match( '/"[^"]*"\s*:/', $t ) ) {
			json_decode( $t );
			return JSON_ERROR_NONE !== json_last_error();
		}
		return false;
	}

	/** The part of a SELECT between SELECT and its first FROM (whole SQL otherwise). */
	private static function select_list( string $sql ): string {
		if ( preg_match( '/\bselect\b(.*?)\bfrom\b/is', $sql, $m ) ) {
			return $m[1];
		}
		return $sql;
	}

	/* =====================================================================
	 * Secrets and personal data in any structure
	 * =================================================================== */

	/** 1.17.0: a name as the database compares it: trimmed, no accents, lower case. */
	public static function plain_name( string $name ): string {
		$n = function_exists( 'remove_accents' ) ? remove_accents( $name ) : $name;
		return strtolower( trim( $n ) );
	}

	public static function is_secret( string $name ): bool {
		return (bool) preg_match( self::SECRET_RE, $name );
	}

	public static function is_pii( string $name ): bool {
		return (bool) preg_match( self::PII_RE, $name );
	}

	/**
	 * Recursively replaces secret values and (setting on) masks personal
	 * data, by key name. Meta entries {key, value} are judged by their key.
	 */
	public static function clean_tree( $data, int $depth = 0 ) {
		if ( $depth > 40 ) {
			return self::MASK;
		}
		if ( is_object( $data ) ) {
			$data = get_object_vars( $data );
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$pii = (bool) SBR_Settings::v( 'pii_mask' );
		// 1.16.1: {name, value} pairs (option_set arguments, settings
		// lists) are judged by their name, as {key, value} meta entries.
		// 1.17.0: also {id, value} (WooCommerce settings), and a value of
		// type password whatever its name.
		$paired = false;
		foreach ( array( 'key', 'name', 'id', 'option_key' ) as $label ) {
			if ( isset( $data[ $label ] ) && is_string( $data[ $label ] ) && array_key_exists( 'value', $data ) ) {
				$paired = true;
				$lname  = self::plain_name( $data[ $label ] );
				$secret = self::is_secret( $lname ) || ( isset( $data['type'] ) && 'password' === $data['type'] );
				foreach ( array( 'value', 'default', 'placeholder' ) as $vk ) {
					if ( ! array_key_exists( $vk, $data ) || ( 'value' !== $vk && ! $secret ) ) {
						continue;
					}
					if ( $secret ) {
						$data[ $vk ] = ( null === $data[ $vk ] || '' === $data[ $vk ] || false === $data[ $vk ] ) ? $data[ $vk ] : self::MASK;
					} elseif ( $pii && self::is_pii( $lname ) ) {
						$data[ $vk ] = self::mask_value( $lname, $data[ $vk ] );
					}
				}
			}
		}
		foreach ( $data as $k => $v ) {
			// 1.17.0: keys as the database compares them (trimmed, without
			// accents or case), so a variant name cannot pass the checks.
			$pk = is_string( $k ) ? self::plain_name( $k ) : '';
			if ( is_string( $k ) && 'key' === $pk && ! $paired && is_string( $v ) && '' !== $v ) {
				$data[ $k ] = self::MASK; // A bare key entry: a licence or API key.
			} elseif ( is_string( $k ) && 'key' !== $pk && ( self::is_secret( $k ) || self::is_secret( $pk ) ) ) {
				$data[ $k ] = ( null === $v || '' === $v || false === $v ) ? $v : self::MASK;
			} elseif ( is_string( $k ) && $pii && 'key' !== $pk && ( self::is_pii( $k ) || self::is_pii( $pk ) ) ) {
				$data[ $k ] = self::mask_value( $k, $v );
			} elseif ( is_array( $v ) || is_object( $v ) ) {
				$data[ $k ] = self::clean_tree( $v, $depth + 1 );
			} elseif ( is_string( $v ) ) {
				$data[ $k ] = self::clean_string( $v, $depth );
			} elseif ( $pii && ( is_int( $v ) || is_float( $v ) ) && self::mask_text( (string) $v ) !== (string) $v ) {
				$data[ $k ] = self::mask_text( (string) $v ); // 1.16.1: a phone stored as a number.
			}
		}
		return $data;
	}

	/**
	 * 1.13.11: a string leaf. Serialized data inside it (a session that
	 * holds a serialized customer) is decoded and cleaned too; free text
	 * gets the value-based masks (known key formats, and with personal data
	 * masked: e-mails, phone numbers, IPv4 addresses).
	 */
	public static function clean_string( string $v, int $depth = 0 ) {
		if ( $depth > 40 ) {
			return self::MASK;
		}
		if ( is_serialized( $v ) ) {
			$data = @unserialize( trim( $v ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- no objects.
			if ( is_array( $data ) ) {
				return self::clean_tree( $data, $depth + 1 );
			}
		}
		$json = self::clean_json( $v, $depth );
		if ( null !== $json ) {
			return $json;
		}
		return self::mask_text( self::mask_tokens( self::secret_words( $v ) ? self::mask_secrets_text( $v ) : $v ) );
	}

	/**
	 * 1.16.1: JSON text (an object or a list) cleaned like any structure,
	 * and given back as the JSON of the cleaned structure, never as the
	 * raw text (which can hold keys json_decode dropped, such as an earlier
	 * duplicate). Null when $v is not JSON.
	 */
	public static function clean_json( string $v, int $depth = 0 ): ?string {
		$t = ltrim( $v );
		if ( '' === $t || ( '{' !== $t[0] && '[' !== $t[0] ) ) {
			return null;
		}
		$data = json_decode( $v, true, 64 );
		if ( ! is_array( $data ) ) {
			return null;
		}
		return (string) wp_json_encode( self::clean_tree( $data, $depth + 1 ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/** 1.16.1: whether a text holds a word that a secret's name could hold (a cheap test before mask_secrets_text). */
	private static function secret_words( string $v ): bool {
		return (bool) preg_match( '/pass|secret|token|key|pwd|pswd|salt|bearer|credential|hmac|signature/i', $v );
	}

	/**
	 * 1.13.11: values that are keys by their form, whatever their name:
	 * Stripe, AWS, GitHub, Slack, Google, SendGrid, Anthropic / OpenAI style
	 * keys, JSON web tokens and PEM private keys.
	 */
	public static function mask_tokens( string $text ): string {
		if ( ! preg_match( '/sk_|rk_|AKIA|ASIA|gh[pousr]_|github_pat_|xox|AIza|SG\.|sk-|eyJ|PRIVATE KEY|c[ks]_[0-9a-f]/', $text ) ) {
			return $text;
		}
		// 1.16.1: the key body is hidden line by line, so line numbers stay.
		$text = (string) preg_replace_callback(
			'/-----BEGIN ([A-Z ]*)PRIVATE KEY-----(.*?)(?:-----END \1PRIVATE KEY-----|$)/s',
			static function ( $m ) {
				return '-----BEGIN ' . $m[1] . 'PRIVATE KEY----- ' . self::MASK . str_repeat( "\n", substr_count( $m[2], "\n" ) ) . ' -----END ' . $m[1] . 'PRIVATE KEY-----';
			},
			$text
		);
		return (string) preg_replace(
			'/\b(?:(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{8,}|c[ks]_[0-9a-f]{40}|(?:AKIA|ASIA)[0-9A-Z]{16}|gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|xox[abposr]-[A-Za-z0-9-]{10,}|AIza[0-9A-Za-z_\-]{35}|SG\.[A-Za-z0-9_\-]{16,}\.[A-Za-z0-9_\-]{16,}|sk-(?:ant-|proj-)?[A-Za-z0-9_\-]{20,}|eyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,})/',
			self::MASK,
			$text
		);
	}

	/** Masks a personal value according to its name. */
	public static function mask_value( string $name, $v ) {
		if ( null === $v || '' === $v || false === $v ) {
			return $v;
		}
		if ( is_array( $v ) || is_object( $v ) ) {
			$out = array();
			foreach ( (array) $v as $k => $x ) {
				$out[ $k ] = self::mask_value( is_string( $k ) ? $k : $name, $x );
			}
			return $out;
		}
		$s = (string) $v;
		// 1.13.11: one address only; longer text with an address in it (an
		// address index) gets the general mask below.
		if ( ( preg_match( '/e-?mail/i', $name ) || false !== strpos( $s, '@' ) ) && ! preg_match( '/\s/', trim( $s ) ) ) {
			return self::mask_email( $s );
		}
		if ( preg_match( '/ip|addr$/i', $name ) && false !== filter_var( $s, FILTER_VALIDATE_IP ) ) {
			return self::mask_ip( $s );
		}
		if ( preg_match( '/phone|mobile/i', $name ) ) {
			$digits = preg_replace( '/\D/', '', $s );
			return str_repeat( '*', max( 0, strlen( $digits ) - 2 ) ) . substr( $digits, -2 );
		}
		$first = function_exists( 'mb_substr' ) ? mb_substr( $s, 0, 2 ) : substr( $s, 0, 2 );
		return $first . self::MASK;
	}

	public static function mask_email( string $e ): string {
		$at = strrpos( $e, '@' );
		if ( false === $at ) {
			return self::MASK;
		}
		$user   = substr( $e, 0, $at );
		$domain = substr( $e, $at + 1 );
		$dot    = strrpos( $domain, '.' );
		$tld    = false === $dot ? '' : substr( $domain, $dot );
		return substr( $user, 0, 1 ) . '***@' . substr( $domain, 0, 1 ) . '***' . $tld;
	}

	public static function mask_ip( string $ip ): string {
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$p = explode( '.', $ip );
			return $p[0] . '.' . $p[1] . '.*.*';
		}
		$p = explode( ':', $ip );
		return $p[0] . ':' . ( $p[1] ?? '' ) . ':*';
	}

	/**
	 * Masks personal data inside free text (logs, pages, values under any
	 * name): e-mail addresses, and from 1.13.11 phone numbers (international
	 * form, Greek mobiles and landlines) and IPv4 addresses.
	 */
	public static function mask_text( string $text ): string {
		if ( ! SBR_Settings::v( 'pii_mask' ) ) {
			return $text;
		}
		if ( false !== strpos( $text, '@' ) ) {
			$text = (string) preg_replace_callback(
				'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
				static function ( $m ) {
					return self::mask_email( $m[0] );
				},
				$text
			);
		}
		$text = (string) preg_replace_callback(
			'/(?<![\w.+])(?:\+|00)[1-9][0-9][0-9 \-().]{6,16}[0-9](?![\w])|(?<![\w.\-+])(?:69[0-9]{8}|2[1-8][0-9]{8})(?![\w.\-])/',
			static function ( $m ) {
				$digits = (string) preg_replace( '/\D/', '', $m[0] );
				return strlen( $digits ) < 10 ? $m[0] : str_repeat( '*', strlen( $digits ) - 2 ) . substr( $digits, -2 );
			},
			$text
		);
		return (string) preg_replace_callback(
			'/(?<![\w.])(?:[0-9]{1,3}\.){3}[0-9]{1,3}(?![\w.])/',
			static function ( $m ) {
				return false !== filter_var( $m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? self::mask_ip( $m[0] ) : $m[0];
			},
			$text
		);
	}

	/** 1.13.11: a log or text file as a caller may see it (secrets, keys and personal data masked). */
	public static function mask_file_text( string $text ): string {
		return self::mask_text( self::mask_tokens( self::mask_secrets_text( $text ) ) );
	}

	/**
	 * 1.13.11: a database error as a caller may see it. Quoted parts that
	 * are not in the query, or are not common words of server messages, and
	 * any text after an unpaired quote become ***, so a value the server
	 * quotes back never shows, even when it holds quotes itself.
	 */
	public static function db_error( string $err, string $asked ): string {
		$known = array( 'field list', 'where clause', 'on clause', 'order clause', 'group statement', 'having clause', 'from clause', 'IN/ALL/ANY subquery', 'PRIMARY' );
		$err   = str_replace( array( "doesn't", "can't", "isn't" ), array( 'does not', 'cannot', 'is not' ), $err );
		$first = strcspn( $err, '\'"`' );
		$out   = substr( $err, 0, $first );
		$rest  = substr( $err, $first );
		if ( '' === $rest ) {
			return self::mask_text( $out );
		}
		preg_match_all( '/\'[^\']*\'|"[^"]*"|`[^`]*`|[^\'"`]+|[\'"`]/', $rest, $parts );
		foreach ( $parts[0] as $part ) {
			$q = $part[0];
			if ( ( "'" === $q || '"' === $q || '`' === $q ) && strlen( $part ) >= 2 && substr( $part, -1 ) === $q ) {
				$in  = substr( $part, 1, -1 );
				$out .= ( '' === $in || in_array( $in, $known, true ) || false !== strpos( $asked, $in ) ) ? $part : $q . self::MASK . $q;
			} elseif ( preg_match( '/^[\s,.;:()]*(?:(?:in|at|line|near|for|key|of|to|and|table|column|row|is|not|does|exist|the|a|unknown|ambiguous|function|[0-9]+)[\s,.;:()]*)*$/i', $part ) ) {
				$out .= $part;
			} else {
				$out .= ' ' . self::MASK;
				break;
			}
		}
		return self::mask_text( $out );
	}

	/** Arguments for the audit log: secrets out, long strings cut. */
	/** 1.16.1: at most $max bytes of $v, cut on a UTF-8 character boundary. */
	public static function cut( string $v, int $max ): string {
		if ( strlen( $v ) <= $max ) {
			return $v;
		}
		return ( function_exists( 'mb_strcut' ) ? mb_strcut( $v, 0, $max, 'UTF-8' ) : (string) wp_check_invalid_utf8( substr( $v, 0, $max ), true ) ) . '…';
	}

	public static function redact_args( array $args, int $depth = 0, int $max = 1000 ): array {
		// 1.16.1: a {name, value} or {key, value} pair (option_set) by its name.
		foreach ( array( 'name', 'key' ) as $label ) {
			if ( isset( $args[ $label ] ) && is_string( $args[ $label ] ) && array_key_exists( 'value', $args ) && self::is_secret( $args[ $label ] ) ) {
				$args['value'] = self::MASK;
			}
		}
		foreach ( $args as $k => $v ) {
			if ( is_string( $k ) && self::is_secret( $k ) ) {
				$args[ $k ] = self::MASK;
			} elseif ( is_array( $v ) ) {
				$args[ $k ] = $depth > 8 ? self::MASK : self::redact_args( $v, $depth + 1, $max );
			} elseif ( is_string( $v ) && strlen( $v ) > $max ) {
				$args[ $k ] = self::cut( $v, $max );
			}
		}
		return $args;
	}

	/* =====================================================================
	 * Paths
	 * =================================================================== */

	/** File names never served by the file tools. */
	private static function blocked_name( string $base ): bool {
		return (bool) preg_match( '/^(wp-config.*|\.env.*|\.htaccess|\.htpasswd|\.user\.ini|php\.ini|auth\.json|id_rsa.*|id_ed25519.*)$|\.(sql|sql\.gz|sqlite\d?|db|key|pem|p12|pfx|crt|kdbx|wpress|daf|zip|tar|tgz|gz|bz2|xz|7z|rar|jpa|bak|old|orig|save|swp|env|npmrc|netrc|pgpass)$|~$/i', $base );
	}

	/** Folder names never entered (any level). */
	private static function blocked_dir( string $seg ): bool {
		return (bool) preg_match( '/^(\.git|\.svn|blogs\.dir|database|updraft|ai1wm-backups|backups?-dup.*|wpvividbackups|backwpup.*|backup.*|wp-staging.*|.*-backups?|noxpress-data-migrator-.*|nm-stage-.*)$/i', $seg );
	}

	/**
	 * Resolves a path inside $root (realpath) and returns the absolute
	 * path, or a WP_Error. $rel is relative to $root. $first_blocked lists
	 * first-level folders refused under this root.
	 */
	public static function path_in( string $root, string $rel, array $first_blocked = array(), bool $must_exist = true ) {
		$root_real = realpath( $root );
		if ( false === $root_real ) {
			return new WP_Error( 'sbr_path', 'The base folder does not exist.' );
		}
		$rel = str_replace( '\\', '/', $rel );
		if ( false !== strpos( $rel, "\0" ) ) {
			return new WP_Error( 'sbr_path', 'Invalid path.' );
		}
		$rel  = ltrim( $rel, '/' );
		$segs = array_values( array_filter( explode( '/', $rel ), 'strlen' ) );
		foreach ( $segs as $i => $seg ) {
			if ( '..' === $seg || '.' === $seg ) {
				return new WP_Error( 'sbr_path', 'Relative segments (. and ..) are not allowed.' );
			}
			if ( 0 === $i && in_array( strtolower( $seg ), $first_blocked, true ) ) {
				return new WP_Error( 'sbr_path', 'This folder is not readable with this tool.' );
			}
			if ( self::blocked_dir( $seg ) && $i < count( $segs ) - 1 ) {
				return new WP_Error( 'sbr_path', 'This folder is never readable (configuration, database, backups or version control).' );
			}
		}
		$path = $root_real . ( $segs ? '/' . implode( '/', $segs ) : '' );
		$real = realpath( $path );
		if ( false === $real ) {
			return $must_exist ? new WP_Error( 'sbr_path', 'Not found.' ) : $path;
		}
		if ( $real !== $root_real && 0 !== strpos( $real, $root_real . DIRECTORY_SEPARATOR ) ) {
			return new WP_Error( 'sbr_path', 'The path leaves the allowed folder.' );
		}
		$base = basename( $real );
		if ( is_file( $real ) && self::blocked_name( $base ) ) {
			return new WP_Error( 'sbr_path', 'This file is never readable (configuration, keys, databases or backups).' );
		}
		if ( is_dir( $real ) && $real !== $root_real && self::blocked_dir( $base ) ) {
			return new WP_Error( 'sbr_path', 'This folder is never readable (configuration, database, backups or version control).' );
		}
		return $real;
	}

	/** Whether a directory entry is listed by the file tools. */
	public static function listable( string $name, bool $is_dir ): bool {
		return $is_dir ? ! self::blocked_dir( $name ) : ! self::blocked_name( $name );
	}

	/* =====================================================================
	 * REST routes and options
	 * =================================================================== */

	/** Why a REST call is refused, or '' when allowed. */
	public static function blocked_route( string $route, string $method ): string {
		$route = '/' . ltrim( strtolower( $route ), '/' );
		if ( preg_match( '#^/(site-bridge|batch)(/|$)#', $route ) ) {
			return 'This route is not reachable through Site Bridge.';
		}
		// 1.17.0: a batch route runs many creates, updates and deletions
		// (forced) as one call, which neither the checks on the body nor
		// a window's scope (no deletions, writes per opening) can count.
		if ( preg_match( '#/batch(/|$)#', $route ) ) {
			return 'Batch routes are not reachable through Site Bridge: send one call per item.';
		}
		if ( preg_match( '#^/wp-abilities(/|$)#', $route ) ) {
			return 'Use abilities_list and ability_run for abilities.';
		}
		if ( false !== strpos( $route, 'application-passwords' ) ) {
			return 'Application passwords are never reachable through Site Bridge.';
		}
		// 1.13.11: routes that make the site fetch an address of the caller's
		// choosing (link previews, oEmbed proxy) or render blocks server side.
		if ( preg_match( '#(url-details|oembed/[^/]+/proxy|block-renderer)#', $route ) ) {
			return 'Routes that make the site fetch other addresses are not reachable through Site Bridge.';
		}
		// 1.16.1: routes that print their own body and end the request (an
		// export download), or that write on a GET (the navigation
		// fallback creates a menu), so their answer would skip the masking.
		if ( preg_match( '#^/wp-block-editor/v1/(export|navigation-fallback)(/|$)#', $route ) ) {
			return 'This route sends its own download or writes on a read, so it is not reachable through Site Bridge.';
		}
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			if ( preg_match( '#^/wp/v2/(users|plugins|themes|settings|global-styles|font-families|font-collections)(/|$)#', $route ) ) {
				return 'Users, plugins, themes and site settings do not change through rest_write: use the plugin tools or option_set.';
			}
			// 1.14.0: widgets and sidebars only when the owner ticks
			// «Widgets» in Access; the layout of the theme stays out.
			if ( preg_match( '#^/wp/v2/(widgets|sidebars|widget-types)(/|$)#', $route ) ) {
				return self::blocked_widget_route( $route );
			}
			// 1.13.8: writes reach only content and shop routes (allowlist).
			// Routes of other plugins can change users, plugins or settings
			// as the run-as administrator, so they stay out unless the site
			// adds them with the sbr_rest_write_routes filter.
			if ( ! self::write_route_allowed( $route ) ) {
				return 'rest_write reaches only content (posts, pages, media, terms, comments, menus) and shop routes (products, orders, coupons). Other routes, such as customers or plugin installers, are refused.';
			}
		}
		return '';
	}

	/** 1.13.8: whether rest_write may change this (lowercased) route. */
	/**
	 * 1.14.0: why a write to a widget route is refused, or '' when allowed.
	 * One widget (/wp/v2/widgets, /wp/v2/widgets/<id>) or one sidebar
	 * (/wp/v2/sidebars/<id>) per call; widget types are never written.
	 */
	public static function blocked_widget_route( string $route ): string {
		if ( ! SBR_Settings::v( 'widgets' ) ) {
			return 'Widgets and sidebars change through rest_write only when the site\'s owner ticks «Widgets» in Site Bridge → Access.';
		}
		$route = untrailingslashit( $route );
		if ( 1 === preg_match( '#^/wp/v2/widgets(/[a-z0-9_\-]+)?$#', $route ) || 1 === preg_match( '#^/wp/v2/sidebars/[a-z0-9_\-]+$#', $route ) ) {
			return '';
		}
		return 'rest_write reaches one widget (/wp/v2/widgets, /wp/v2/widgets/<id>) or one sidebar (/wp/v2/sidebars/<id>) at a time.';
	}

	/**
	 * 1.14.0: why the body of a widget write is refused, or ''.
	 * - A widget is written from its raw instance only: an "encoded"
	 *   instance is a serialized PHP array no filter can see into.
	 * - A value that still holds a mask (***) came from a masked answer;
	 *   writing it back would replace the real e-mail, phone or secret.
	 * - HTML gets the same filter as an author's content.
	 */
	public static function blocked_widget_body( array $body ): string {
		if ( isset( $body['instance'] ) && is_array( $body['instance'] ) && ( array_key_exists( 'encoded', $body['instance'] ) || array_key_exists( 'hash', $body['instance'] ) ) ) {
			return 'Write a widget with instance.raw only; an encoded instance is refused.';
		}
		if ( self::holds_mask( $body ) ) {
			return 'The body holds a masked value (***). Masked answers hide real e-mails, phones and secrets, so writing one back would replace them: write the widget without the masked part, or change it on the site.';
		}
		if ( null !== self::unfiltered_string( $body ) ) {
			return 'The widget holds HTML that an author could not save, so it changes only on the site.';
		}
		return '';
	}

	/**
	 * 1.14.0: puts back the real e-mails, phones and IPv4 addresses of $old
	 * where $new still holds their masked form, so a caller that saw a
	 * masked answer can change the rest of a text without losing them.
	 * A mask shared by two different values stays masked (and is refused).
	 */
	public static function unmask_from( string $new, string $old ): string {
		if ( '' === $old || '' === $new ) {
			return $new;
		}
		$patterns = array(
			'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
			'/(?<![\w.+])(?:\+|00)[1-9][0-9][0-9 \-().]{6,16}[0-9](?![\w])|(?<![\w.\-+])(?:69[0-9]{8}|2[1-8][0-9]{8})(?![\w.\-])/',
			'/(?<![\w.])(?:[0-9]{1,3}\.){3}[0-9]{1,3}(?![\w.])/',
		);
		$map = array();
		foreach ( $patterns as $re ) {
			if ( ! preg_match_all( $re, $old, $m ) ) {
				continue;
			}
			foreach ( array_unique( $m[0] ) as $real ) {
				$masked = self::mask_text( $real );
				if ( $masked === $real ) {
					continue;
				}
				$map[ $masked ] = ( isset( $map[ $masked ] ) && $map[ $masked ] !== $real ) ? false : $real;
			}
		}
		$map = array_filter( $map, 'is_string' );
		uksort(
			$map,
			static function ( $a, $b ) {
				return strlen( (string) $b ) - strlen( (string) $a );
			}
		);
		if ( ! $map ) {
			return $new;
		}
		$out = strtr( $new, $map );
		// 1.16.1: a real value put back where the masking would no longer
		// see it (digits or letters stuck to it) would show unmasked in the
		// next answer, so such a text keeps its masked form and is refused.
		$seen = self::mask_text( $out );
		foreach ( $map as $real ) {
			if ( false !== strpos( $seen, $real ) ) {
				return $new;
			}
		}
		return $out;
	}

	/** 1.14.0: true when a string anywhere in $data holds a mask (*** or a masked IPv4). */
	public static function holds_mask( $data, int $depth = 0 ): bool {
		if ( $depth > 40 ) {
			return true;
		}
		if ( is_object( $data ) ) {
			$data = get_object_vars( $data );
		}
		if ( is_string( $data ) ) {
			return false !== strpos( $data, self::MASK ) || 1 === preg_match( '/(?<![\w.])[0-9]{1,3}\.[0-9]{1,3}\.\*\.\*/', $data );
		}
		if ( is_array( $data ) ) {
			foreach ( $data as $k => $v ) {
				if ( ( is_string( $k ) && false !== strpos( $k, self::MASK ) ) || self::holds_mask( $v, $depth + 1 ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function write_route_allowed( string $route ): bool {
		$route = untrailingslashit( $route );
		if ( false !== strpos( $route, '//' ) || false !== strpos( $route, '..' ) || 1 !== preg_match( '#^[a-z0-9/_\-.]+$#', $route ) ) {
			return false;
		}
		$bases = array( 'media', 'comments' );
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $pt ) {
			$bases[] = is_string( $pt->rest_base ) && '' !== $pt->rest_base ? $pt->rest_base : $pt->name;
		}
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $tx ) {
			$bases[] = is_string( $tx->rest_base ) && '' !== $tx->rest_base ? $tx->rest_base : $tx->name;
		}
		// 1.17.0: block-theme templates and template parts change the
		// layout of every page, like global styles, so they stay out too.
		$bases = array_diff( array_unique( array_map( 'strtolower', $bases ) ), array( 'users', 'plugins', 'themes', 'settings', 'global-styles', 'font-families', 'templates', 'template-parts' ) );
		$quote = static function ( $b ) {
			return preg_quote( (string) $b, '#' );
		};
		$rules = array(
			'#^/wp/v2/(' . implode( '|', array_map( $quote, $bases ) ) . ')(/[0-9]+(/(autosaves|revisions)(/[0-9]+)?)?)?$#',
			// 1.17.0: the shop routes one by one (no batch, no order
			// actions that mail the order to an address of the caller's).
			'#^/wc/v[1-3]/(products|orders|coupons)(/[0-9]+)?$#',
			'#^/wc/v[1-3]/products/[0-9]+/variations(/[0-9]+)?$#',
			'#^/wc/v[1-3]/products/(categories|tags|attributes|shipping_classes|reviews|brands)(/[0-9]+)?$#',
			'#^/wc/v[1-3]/products/attributes/[0-9]+/terms(/[0-9]+)?$#',
			'#^/wc/v[1-3]/orders/[0-9]+/(notes|refunds)(/[0-9]+)?$#',
		);
		$extra = (array) apply_filters( 'sbr_rest_write_routes', array() );
		foreach ( array_merge( $rules, $extra ) as $re ) {
			if ( is_string( $re ) && '' !== $re && 1 === @preg_match( $re, $route ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad pattern from the filter just does not match.
				return true;
			}
		}
		return false;
	}

	/**
	 * 1.17.0: why a write to an existing order is refused because it
	 * changes where WooCommerce sends the order's e-mails, or ''. Only
	 * while personal data is masked: the connection must not be able to
	 * mail itself what it cannot read.
	 */
	public static function blocked_order_mail( string $path, string $method, array $part ): string {
		if ( 'DELETE' === $method || ! SBR_Settings::v( 'pii_mask' ) || 1 !== preg_match( '#^/wc/v[1-3]/orders/([0-9]+)/?$#', $path, $m ) ) {
			return '';
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $m[1] ) : null;
		$now   = array(
			'billing'  => $order && is_callable( array( $order, 'get_billing_email' ) ) ? (string) $order->get_billing_email() : '',
			'shipping' => '',
		);
		foreach ( array( 'billing', 'shipping' ) as $k ) {
			$new = null;
			if ( isset( $part[ $k ] ) && is_array( $part[ $k ] ) && array_key_exists( 'email', $part[ $k ] ) ) {
				$new = $part[ $k ]['email'];
			} elseif ( array_key_exists( $k . '_email', $part ) ) {
				$new = $part[ $k . '_email' ];
			}
			if ( null !== $new && ( ! is_string( $new ) || strtolower( trim( $new ) ) !== strtolower( $now[ $k ] ) ) ) {
				return 'While personal data is masked, the e-mail address of an existing order does not change through Site Bridge (WooCommerce would mail the order, with the customer\'s address, to the new address). Change it in WP admin.';
			}
		}
		return '';
	}

	/**
	 * 1.17.0: why stored content is refused because the site would later
	 * fetch an address that is not public (RSS and embed blocks, a URL on
	 * its own line for oEmbed, links for pingbacks), or ''. Later fetches
	 * run outside the call, where only_public() is not hooked. A name that
	 * does not resolve is let through (that fetch fails anyway); at most
	 * 50 hosts are looked up.
	 */
	public static function blocked_fetch_targets( array $part ): string {
		$text = array();
		foreach ( array( 'content', 'excerpt' ) as $k ) {
			$v = $part[ $k ] ?? null;
			if ( is_array( $v ) ) {
				$v = $v['raw'] ?? null;
			}
			if ( is_string( $v ) && '' !== $v ) {
				$text[] = $v;
			}
		}
		if ( ! $text ) {
			return '';
		}
		$text = implode( "\n", $text );
		preg_match_all( '#https?://[^\s"\'<>\\\\]+#i', $text, $m );
		// An address inside a block's JSON may have escaped slashes.
		preg_match_all( '#https?:\\\\/\\\\/[^\s"\'<>]+#i', $text, $m2 );
		$hosts = array();
		foreach ( array_merge( $m[0], str_replace( '\\/', '/', $m2[0] ) ) as $url ) {
			$h = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
			if ( '' !== $h ) {
				$hosts[ $h ] = true;
			}
		}
		$own = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		unset( $hosts[ $own ] );
		if ( count( $hosts ) > 50 ) {
			return 'This content links to more than 50 hosts; send it in smaller parts.';
		}
		foreach ( array_keys( $hosts ) as $h ) {
			$ips = filter_var( $h, FILTER_VALIDATE_IP ) ? array( $h ) : gethostbynamel( $h );
			$v6  = filter_var( $h, FILTER_VALIDATE_IP ) || ! function_exists( 'dns_get_record' ) ? false : @dns_get_record( $h, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed lookup is just no answer.
			$ips = is_array( $ips ) ? $ips : array();
			foreach ( is_array( $v6 ) ? $v6 : array() as $rec ) {
				if ( isset( $rec['ipv6'] ) ) {
					$ips[] = (string) $rec['ipv6'];
				}
			}
			foreach ( $ips as $ip ) {
				if ( ! Noxpress_Safe::public_ip( (string) $ip ) ) {
					return sprintf( 'This content points to %s, which is not a public address. The site would fetch it later (feeds, embeds, pingbacks), so it is not stored through Site Bridge.', $h );
				}
			}
		}
		return '';
	}

	/** Options no tool writes. */
	/**
	 * 1.12.1: the option name a tool may use, or '' when it is refused.
	 * WordPress trims the name and MySQL compares it without case or
	 * accents, so a name is accepted only in plain ASCII without spaces or
	 * control characters, and only exactly as it is stored when it exists:
	 * the name that is checked is always the name that is read or written.
	 */
	public static function option_name( string $name ): string {
		global $wpdb;
		if ( '' === $name || strlen( $name ) > 191 || ! preg_match( '/^[\x21-\x7E]+$/', $name ) ) {
			return '';
		}
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null !== $stored && (string) $stored !== $name ) {
			return '';
		}
		return $name;
	}

	public static function blocked_option( string $name ): string {
		global $wpdb;
		$name = strtolower( $name );
		// 1.13.8: the roles option in lowercase too (a table prefix may have
		// capitals), any *user_roles name, and the upload folders that the
		// file tools are confined to.
		if ( 'user_roles' === substr( $name, -10 ) ) {
			return 'Roles do not change through Site Bridge.';
		}
		$core = array( 'siteurl', 'home', 'admin_email', 'new_admin_email', 'adminhash', 'users_can_register', 'default_role', strtolower( $wpdb->prefix . 'user_roles' ), 'upload_path', 'upload_url_path', 'uploads_use_yearmonth_folders', 'active_plugins', 'active_sitewide_plugins', 'recently_activated', 'uninstall_plugins', 'template', 'stylesheet', 'cron', 'db_version', 'initial_db_version', 'auto_update_plugins', 'auto_update_themes', 'auto_update_core_dev', 'auto_update_core_minor', 'auto_update_core_major', 'ping_sites', 'enable_xmlrpc', 'default_pingback_flag' );
		if ( in_array( $name, $core, true ) ) {
			return 'This core option does not change through Site Bridge.';
		}
		if ( 0 === strpos( $name, 'sbr_' ) || 0 === strpos( $name, 'noxpress_' ) || 0 === strpos( $name, '_transient_' ) || 0 === strpos( $name, '_site_transient_' ) ) {
			return 'This option belongs to Site Bridge, Noxpress Core or the transient cache.';
		}
		if ( self::is_secret( $name ) ) {
			return 'Options with secrets do not change through Site Bridge.';
		}
		// 1.13.9: widgets and theme settings print on every page, and shop
		// settings hold payment credentials and e-mail recipients.
		if ( 'sidebars_widgets' === $name || 0 === strpos( $name, 'widget_' ) || 0 === strpos( $name, 'theme_mods_' ) || 'woocommerce_bacs_accounts' === $name || preg_match( '/^woocommerce_.+_settings$/', $name ) ) {
			return 'Widgets, theme settings and WooCommerce payment or e-mail settings do not change through option_set: change them on the site.';
		}
		// 1.13.2: settings that say where a stored password is sent. Other
		// plugins add theirs with the sbr_credential_options filter.
		$cred = (array) apply_filters( 'sbr_credential_options', array( 'mailserver_url', 'mailserver_port', 'mailserver_login', 'bkf_settings', 'bkf_pass_for', 'tfi_settings', 'mrl_settings', 'mrl_const_pin' ) );
		if ( in_array( $name, array_map( 'strtolower', array_map( 'strval', $cred ) ), true ) ) {
			return 'This option decides where a stored password is sent, so it changes only on the site.';
		}
		// 1.13.11: the settings of the suite's plugins change in their own
		// screens, where their checks run (login keys, HTML printed on every
		// page, security settings). A site can open one with the
		// sbr_option_set_allowed filter.
		$open = array_map( 'strtolower', array_map( 'strval', (array) apply_filters( 'sbr_option_set_allowed', array() ) ) );
		if ( ! in_array( $name, $open, true ) && preg_match( '/^(' . implode( '|', self::SUITE_PREFIXES ) . ')_/', $name ) ) {
			return 'Settings of Noxpress plugins change in their own screens on the site, not through option_set.';
		}
		return '';
	}

	/** 1.13.11: option prefixes of the suite's plugins. */
	const SUITE_PREFIXES = array( 'acl', 'bis', 'bkf', 'bpv', 'brc', 'cke', 'crt', 'dsr', 'ebd', 'evt', 'ewd', 'fpg', 'frm', 'gfc', 'glp', 'hic', 'hms', 'ivd', 'lgd', 'lim', 'lop', 'lvs', 'mgl', 'mmd', 'mrl', 'nm', 'nox', 'orc', 'pbn', 'pbq', 'pfd', 'pfm', 'pkp', 'pl', 'por', 'ptb', 'rdr', 'rs', 'sf', 'shf', 'shn', 'sp', 'ssg', 'tfi', 'tp', 'tra', 'vlg', 'vpk', 'wsh' );

	/**
	 * 1.13.11: the first string in a value (any depth) that holds HTML an
	 * author without unfiltered_html could not save, or null.
	 */
	public static function unfiltered_string( $data, int $depth = 0 ): ?string {
		if ( $depth > 40 ) {
			return '';
		}
		if ( is_object( $data ) ) {
			$data = get_object_vars( $data );
		}
		if ( is_string( $data ) ) {
			if ( false === strpos( $data, '<' ) ) {
				return null;
			}
			// 1.13.12: a numeric reference without its ';' is read by
			// browsers but escaped by kses, so it is refused outright.
			if ( preg_match( '/&#(?:[xX][0-9a-fA-F]+|[0-9]+)(?![0-9a-fA-F;])/', $data ) ) {
				return $data;
			}
			return wp_kses_post( $data ) !== wp_kses_normalize_entities( $data ) ? $data : null;
		}
		if ( is_array( $data ) ) {
			foreach ( $data as $k => $v ) {
				if ( ( is_string( $k ) && null !== self::unfiltered_string( $k, $depth + 1 ) ) ) {
					return $k;
				}
				$hit = self::unfiltered_string( $v, $depth + 1 );
				if ( null !== $hit ) {
					return $hit;
				}
			}
		}
		return null;
	}

	/**
	 * 1.13.11: why the meta entries of a rest_write body are refused, or ''.
	 * Protected keys (leading underscore) and keys of the suite's plugins
	 * belong to their plugins, which check them on their own screens; other
	 * values get the same HTML filter as an author's content.
	 */
	public static function blocked_meta_deep( $data, int $depth = 0 ): string {
		if ( $depth > 20 ) {
			return 'The request is nested too deeply.';
		}
		if ( ! is_array( $data ) ) {
			return '';
		}
		$why = self::blocked_meta( $data );
		if ( '' !== $why ) {
			return $why;
		}
		foreach ( $data as $v ) {
			if ( is_array( $v ) ) {
				$why = self::blocked_meta_deep( $v, $depth + 1 );
				if ( '' !== $why ) {
					return $why;
				}
			}
		}
		return '';
	}

	public static function blocked_meta( array $body ): string {
		foreach ( array( 'meta_data', 'meta' ) as $field ) {
			if ( ! isset( $body[ $field ] ) ) {
				continue;
			}
			$entries = array();
			foreach ( (array) $body[ $field ] as $k => $e ) {
				if ( 'meta_data' === $field ) {
					$entries[] = array( is_array( $e ) && isset( $e['key'] ) ? (string) $e['key'] : '', is_array( $e ) && array_key_exists( 'value', $e ) ? $e['value'] : null );
				} else {
					$entries[] = array( (string) $k, $e );
				}
			}
			foreach ( $entries as $entry ) {
				$key = strtolower( trim( $entry[0] ) );
				if ( '' === $key || '_' === $key[0] || preg_match( '/^(' . implode( '|', self::SUITE_PREFIXES ) . ')_/', $key ) || self::is_secret( $key ) ) {
					return 'Protected meta keys (leading underscore), keys of Noxpress plugins and keys with secret names do not change through rest_write.';
				}
				if ( null !== self::unfiltered_string( $entry[1] ) ) {
					return 'A meta value holds HTML that an author could not save, so it does not change through rest_write.';
				}
			}
		}
		return '';
	}

	/**
	 * 1.16.1: why the downloadable files of a shop write are refused, or ''.
	 * WooCommerce serves a product's downloads[].file to buyers, so a file
	 * is accepted only as an address of this site inside the uploads
	 * folder that names an existing file the file tools could serve (no
	 * keys, backups or configuration). Checked at any depth (variations,
	 * batch items).
	 */
	public static function blocked_downloads( $data, int $depth = 0 ): string {
		if ( $depth > 20 ) {
			return 'The request is nested too deeply.';
		}
		if ( ! is_array( $data ) ) {
			return '';
		}
		if ( isset( $data['downloads'] ) ) {
			foreach ( (array) $data['downloads'] as $d ) {
				if ( is_array( $d ) && array_key_exists( 'file', $d ) && ! self::download_ok( (string) ( is_scalar( $d['file'] ) ? $d['file'] : '' ) ) ) {
					return 'A downloadable file must be an address of this site inside the uploads folder, of a file that exists there: upload it to the media library first.';
				}
			}
		}
		foreach ( $data as $v ) {
			if ( is_array( $v ) ) {
				$why = self::blocked_downloads( $v, $depth + 1 );
				if ( '' !== $why ) {
					return $why;
				}
			}
		}
		return '';
	}

	/** 1.16.1: whether $url is a file of this site's uploads folder that the file tools could serve. */
	private static function download_ok( string $url ): bool {
		$up   = wp_upload_dir( null, false );
		$base = wp_parse_url( (string) $up['baseurl'] );
		$u    = wp_parse_url( $url );
		if ( ! is_array( $u ) || ! is_array( $base ) || isset( $u['user'] ) || isset( $u['pass'] ) || isset( $u['query'] ) || false !== strpos( $url, '\\' ) ) {
			return false;
		}
		if ( ! in_array( strtolower( (string) ( $u['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || strtolower( (string) ( $u['host'] ?? '' ) ) !== strtolower( (string) ( $base['host'] ?? '' ) ) || ( $u['port'] ?? null ) !== ( $base['port'] ?? null ) ) {
			return false;
		}
		$prefix = rtrim( (string) ( $base['path'] ?? '' ), '/' ) . '/';
		$path   = rawurldecode( (string) ( $u['path'] ?? '' ) );
		if ( 0 !== strpos( $path, $prefix ) ) {
			return false;
		}
		$file = self::path_in( (string) $up['basedir'], substr( $path, strlen( $prefix ) ) );
		return ! is_wp_error( $file ) && is_file( $file ) && ! preg_match( '/\.(php[0-9]?|phtml|phar|log|ini)$/i', $file );
	}

	/**
	 * 1.16.1: why the ids of a widget write are refused, or ''. WordPress
	 * acts on the widget a body or query "id" names, while the backup and
	 * the unmasking follow the route, so both must name the same one.
	 *
	 * @param string $path  Lowercased route (no query string).
	 * @param array  $parts Body, query and the route's query string.
	 */
	public static function blocked_widget_ids( string $path, string $method, array $parts ): string {
		$path = untrailingslashit( $path );
		$id   = preg_match( '#^/wp/v2/(?:widgets|sidebars)/([a-z0-9_\-]+)$#', $path, $m ) ? $m[1] : '';
		$base = preg_match( '#^/wp/v2/widgets/([a-z0-9_\-]+)-[0-9]+$#', $path, $b ) ? $b[1] : '';
		foreach ( $parts as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			if ( array_key_exists( 'id', $part ) && ( '' === $id || strtolower( (string) ( is_scalar( $part['id'] ) ? $part['id'] : '' ) ) !== $id ) ) {
				return '' === $id ? 'A new widget takes id_base only: WordPress gives it its id.' : 'The widget or sidebar is named by the route only: leave "id" out of the body and query, or give the same one.';
			}
			if ( 0 === strpos( $path, '/wp/v2/widgets/' ) && array_key_exists( 'id_base', $part ) && strtolower( (string) ( is_scalar( $part['id_base'] ) ? $part['id_base'] : '' ) ) !== $base ) {
				return 'The type of an existing widget (id_base) cannot change.';
			}
		}
		unset( $method );
		return '';
	}

	/**
	 * 1.13.10: hides values with secret names in a text file, line by line:
	 * "key": "…", 'key' => '…', $config['key'] = '…', define( 'KEY', '…' ),
	 * $key = '…' and KEY=… lines (.env style). 1.13.11: lines of any length,
	 * const KEY = '…', ->key = '…', serialized s:3:"key";s:5:"…";, YAML
	 * "key: value", and a value on the line after its key.
	 */
	public static function mask_secrets_text( string $text ): string {
		$lines   = preg_split( '/(\r\n|\r|\n)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$v       = '(?:"(?:[^"\\\\]++|\\\\.)*+"|\'(?:[^\'\\\\]++|\\\\.)*+\')';
		$pending = false;
		$quote   = static function ( string $q ): string {
			return $q[0] . self::MASK . $q[0];
		};
		foreach ( (array) $lines as $i => $line ) {
			if ( 0 !== $i % 2 || '' === $line ) {
				continue;
			}
			if ( $pending ) {
				// The value of a key that ended the previous line.
				$pending = false;
				if ( preg_match( '/^\s*(' . $v . ')/', $line, $m ) && strlen( $m[1] ) > 2 ) {
					$line = (string) preg_replace( '/' . preg_quote( $m[1], '/' ) . '/', $quote( $m[1] ), $line, 1 );
				} elseif ( preg_match( '/^(\s*)(\S.*)$/', $line, $m ) && ! preg_match( '/^[\[{(]/', $m[2] ) ) {
					$line = $m[1] . self::MASK;
				}
			}
			$line = (string) preg_replace_callback(
				'/(["\'])([^"\'\r\n]{1,200})\1(\s*(?:=>|:|,|\]\s*=)\s*)(' . $v . ')/',
				static function ( $m ) use ( $quote ) {
					return self::is_secret( $m[2] ) && strlen( $m[4] ) > 2 ? $m[1] . $m[2] . $m[1] . $m[3] . $quote( $m[4] ) : $m[0];
				},
				$line
			);
			$line = (string) preg_replace_callback(
				'/((?:\$|->|::\$?|\bconst\s+)([A-Za-z_][A-Za-z0-9_]*))(\s*=\s*)(' . $v . ')/',
				static function ( $m ) use ( $quote ) {
					return self::is_secret( $m[2] ) && strlen( $m[4] ) > 2 ? $m[1] . $m[3] . $quote( $m[4] ) : $m[0];
				},
				$line
			);
			$line = (string) preg_replace_callback(
				'/(s:[0-9]+:"([^"]{1,200})";s:[0-9]+:")((?:[^"]|"(?!;))*+)(";)/',
				static function ( $m ) {
					return self::is_secret( $m[2] ) && '' !== $m[3] ? $m[1] . self::MASK . $m[4] : $m[0];
				},
				$line
			);
			$line = (string) preg_replace_callback(
				'/^(\s*(?:export\s+)?)([A-Za-z_][A-Za-z0-9_.\-]*)(\s*=\s*)(\S.*)$/',
				static function ( $m ) {
					return self::is_secret( $m[2] ) ? $m[1] . $m[2] . $m[3] . self::MASK : $m[0];
				},
				$line
			);
			$line = (string) preg_replace_callback(
				'/^(\s*-?\s*["\']?)([A-Za-z_][A-Za-z0-9_.\-]*)(["\']?\s*:[ \t]+)([^\s#].*)$/',
				static function ( $m ) {
					return self::is_secret( $m[2] ) && ! preg_match( '/^(?:[\[{(]|(["\'])\*\*\*\1)/', $m[4] ) ? $m[1] . $m[2] . $m[3] . self::MASK : $m[0];
				},
				$line
			);
			// 1.16.1: print_r output ("[key] => value", "[key:protected] => …").
			$line = (string) preg_replace_callback(
				'/^(\s*\[)([^\]\r\n:]{1,200})((?::[A-Za-z_:\\\\]+)?\]\s*=>[ \t]*)(\S.*)$/',
				static function ( $m ) {
					return self::is_secret( $m[2] ) && ! preg_match( '/^(?:Array|stdClass Object|[A-Za-z_\\\\]+ Object)\s*$/', $m[4] ) ? $m[1] . $m[2] . $m[3] . self::MASK : $m[0];
				},
				$line
			);
			// 1.16.1: key=value pairs anywhere in a line (query strings,
			// logged requests, "key=value; other=…").
			$line = (string) preg_replace_callback(
				'/(^|[?&;,\s(])([A-Za-z_][A-Za-z0-9_.\-\[\]]{0,100})=([^&\s;,)\'"]+)/',
				static function ( $m ) {
					return self::is_secret( $m[2] ) && self::MASK !== $m[3] ? $m[1] . $m[2] . '=' . self::MASK : $m[0];
				},
				$line
			);
			// A secret key whose value starts on the next line (1.16.1: also
			// var_dump's ["key"]=> and print_r's [key] => Array).
			if ( ! preg_match( '/^\s*case\b/i', $line ) && preg_match( '/(?:["\']([^"\'\r\n]{1,200})["\']\s*(?:=>|:|,)|(?:\$|->|\bconst\s+)([A-Za-z_][A-Za-z0-9_]*)\s*=|^\s*([A-Za-z_][A-Za-z0-9_.\-]*)\s*[:=]|\[\s*"([^"\r\n]{1,200})"(?::[^\]\r\n]*)?\]\s*=>)\s*$/', $line, $m ) ) {
				$key     = (string) current( array_filter( array_slice( $m, 1 ), static function ( $s ): bool { return '' !== $s; } ) );
				$pending = self::is_secret( $key );
			}
			$lines[ $i ] = $line;
		}
		return self::mask_xml( implode( '', (array) $lines ) );
	}

	/**
	 * 1.16.1: secrets in XML: the text of an element with a secret name
	 * (<password>…</password>, <ns:ApiKey>…</ns:ApiKey>, CDATA too), the
	 * value of an attribute with a secret name, and the value attribute of
	 * an element whose name / key attribute is secret (<env name="DB_PASSWORD"
	 * value="…"/>, <add key="ApiKey" value="…"/>). Line breaks stay.
	 */
	private static function mask_xml( string $text ): string {
		if ( false === strpos( $text, '<' ) || ! self::secret_words( $text ) ) {
			return $text;
		}
		$text = (string) preg_replace_callback(
			'/<((?:[A-Za-z_][\w.\-]*:)?([A-Za-z_][\w.\-]*))(\s[^<>]*)?>((?:[^<]++|<!\[CDATA\[.*?\]\]>)*+)<\/\1\s*>/s',
			static function ( $m ) {
				if ( ! self::is_secret( $m[2] ) || '' === trim( $m[4] ) ) {
					return $m[0];
				}
				return '<' . $m[1] . $m[3] . '>' . self::MASK . str_repeat( "\n", substr_count( $m[4], "\n" ) ) . '</' . $m[1] . '>';
			},
			$text
		);
		return (string) preg_replace_callback(
			'/<[A-Za-z_][^<>]*>/',
			static function ( $t ) {
				$tag    = $t[0];
				$secret = (bool) preg_match( '/\s(?:name|key|id)\s*=\s*(["\'])([^"\']*)\1/i', $tag, $n ) && self::is_secret( $n[2] );
				return (string) preg_replace_callback(
					'/(\s((?:[\w.\-]+:)?([A-Za-z_][\w.\-]*))\s*=\s*)(["\'])([^"\']*)\4/',
					static function ( $a ) use ( $secret ) {
						$hide = '' !== $a[5] && ( self::is_secret( $a[3] ) || ( $secret && 'value' === strtolower( $a[3] ) ) );
						return $hide ? $a[1] . $a[4] . self::MASK . $a[4] : $a[0];
					},
					$tag
				);
			},
			$text
		);
	}

	/** 1.13.9: true when a value holds a key with a secret name, at any depth. */
	public static function has_secret_key( $data, int $depth = 0 ): bool {
		if ( $depth > 40 ) {
			return true;
		}
		if ( is_object( $data ) ) {
			$data = get_object_vars( $data );
		}
		if ( ! is_array( $data ) ) {
			return false;
		}
		if ( isset( $data['key'] ) && is_string( $data['key'] ) && self::is_secret( $data['key'] ) ) {
			return true;
		}
		foreach ( $data as $k => $v ) {
			if ( ( is_string( $k ) && self::is_secret( $k ) ) || self::has_secret_key( $v, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/* =====================================================================
	 * IP lists
	 * =================================================================== */

	public static function valid_cidr( string $c ): bool {
		$parts = explode( '/', $c, 2 );
		$ip    = $parts[0];
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( ! isset( $parts[1] ) ) {
			return true;
		}
		$max = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? 32 : 128;
		return ctype_digit( $parts[1] ) && (int) $parts[1] <= $max;
	}

	/** Whether $ip is in one of the CIDR lines (empty list = allowed). */
	public static function ip_allowed( string $ip, array $list ): bool {
		if ( ! $list ) {
			return true;
		}
		$bin = '' === $ip ? false : inet_pton( $ip );
		if ( false === $bin ) {
			return false;
		}
		foreach ( $list as $c ) {
			$parts = explode( '/', $c, 2 );
			$net   = inet_pton( $parts[0] );
			if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
			$bytes = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( substr( $net, 0, $bytes ) !== substr( $bin, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
			if ( ( $net[ $bytes ] & $mask ) === ( $bin[ $bytes ] & $mask ) ) {
				return true;
			}
		}
		return false;
	}
}
