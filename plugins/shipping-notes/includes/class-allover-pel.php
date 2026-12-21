<?php
/**
 * SHN_Allover_Pel — driver of the module «Courier (API)» (1.8.0) for the
 * AllOver courier's «PEL» web service (SOAP 1.1, document/literal, one
 * READ operation per service; WSDL 2021-04):
 *
 *  CREATESIDETA02  new voucher (ΣΥ.ΔΕ.ΤΑ.) with a sender address code
 *                  → ag_vg, child_vg[] for parcels 2..n
 *  PRINTSIDETA     label PDF, A4 (base64)
 *  PRINTSIDETAA6   label PDF, A6 (base64)
 *  DELETESIDETA    cancels a voucher
 *  TTSIDETA        tracking (no credentials)
 *
 * Every service answers st_flag (0 = done, > 0 = refused) and st_title
 * (the reason). The element order of each request follows its WSDL
 * sequence. The field names of PRINT / DELETE are those of the WSDL
 * (user_code, user_pass, pel_code, vg_code), not the a_* names of the
 * Word document.
 *
 * No ext-soap: the envelope is written here, every value escaped, and
 * sent with Noxpress_Safe::public_get() (public address only, no
 * redirects, Bible §11 / §20); the answer is read with DOMDocument
 * without network access and refused when it declares a DTD or is not
 * UTF-8 / ASCII (a DTD in UTF-16 would pass a byte search). The
 * password never appears in an error, a log or a return value.
 *
 * A driver is a plain class with create(), label(), cancel(), track();
 * another courier's web service is another driver with the same methods.
 */

defined( 'ABSPATH' ) || exit;

final class SHN_Allover_Pel {

	const ID   = 'allover';
	const NAME = 'AllOver (PEL)';

	/** Default endpoint of the WSDL 2021-04 (plain HTTP: see the settings warning). */
	const ENDPOINT = 'http://46.165.246.154:9003';

	/** Seconds per call (Bible §20: at most 15). */
	const TIMEOUT = 15;

	/** Largest answer (a label PDF in base64). */
	const MAX_BYTES = 8388608;

	/** Field limits of the service (characters / digits). */
	const LEN_TITLE   = 50;
	const LEN_ADDRESS = 50;
	const LEN_AREA    = 40;
	const LEN_REMARKS = 300;

	/**
	 * Creates a voucher.
	 *
	 * @param array $auth { endpoint, pel, sub, user, pass }.
	 * @param array $s    { title, address, area, tk, phone1, phone2, pieces,
	 *                    weight, remarks, cod (amount, 0 = none), sur [3] }.
	 * @return array { ok, sent (bool: the service answered), vg, children[], error }
	 */
	public static function create( array $auth, array $s ): array {
		$cod    = (float) $s['cod'];
		$fields = array(
			'a_pel_code'     => (string) $auth['pel'],
			'a_pel_sub_code' => (string) $auth['sub'],
			'a_user_code'    => (string) $auth['user'],
			'a_user_pass'    => (string) $auth['pass'],
			'a_rec_title'    => (string) $s['title'],
			'a_rec_address'  => (string) $s['address'],
			'a_rec_area'     => (string) $s['area'],
			'a_rec_tk'       => (string) $s['tk'],
			'a_rec_thl_1'    => '' !== (string) $s['phone1'] ? (string) $s['phone1'] : '0',
			'a_rec_thl_2'    => '' !== (string) $s['phone2'] ? (string) $s['phone2'] : '0',
			'a_rec_temaxia'  => (string) max( 1, (int) $s['pieces'] ),
			'a_rec_baros'    => number_format( max( 0.001, (float) $s['weight'] ), 3, '.', '' ),
			'a_rec_sxolia'   => (string) $s['remarks'],
			'a_cod_flag'     => $cod > 0 ? '1' : '0',
			'a_cod_poso'     => number_format( max( 0, $cod ), 2, '.', '' ),
			'a_cod_date'     => '0',
			'a_sur_1'        => (string) (int) ( $s['sur'][0] ?? 0 ),
			'a_sur_2'        => (string) (int) ( $s['sur'][1] ?? 0 ),
			'a_sur_3'        => (string) (int) ( $s['sur'][2] ?? 0 ),
		);
		$r      = self::call( $auth['endpoint'], 'CREATESIDETA02', $fields );
		$out    = array(
			'ok'       => false,
			'sent'     => $r['answered'],
			'vg'       => '',
			'children' => array(),
			'error'    => $r['error'],
		);
		if ( ! $r['ok'] ) {
			return $out;
		}
		$vg = self::number( $r['values']['ag_vg'][0] ?? '' );
		if ( '' === $vg ) {
			$out['error'] = __( 'Η AllOver δεν έδωσε αριθμό voucher.', 'shipping-notes' );
			return $out;
		}
		$out['ok'] = true;
		$out['vg'] = $vg;
		foreach ( array_slice( $r['values']['child_vg'] ?? array(), 0, 99 ) as $c ) {
			$c = self::number( $c );
			if ( '' !== $c && $c !== $vg && ! in_array( $c, $out['children'], true ) ) {
				$out['children'][] = $c;
			}
		}
		return $out;
	}

	/**
	 * The label PDF of a voucher.
	 *
	 * @param string $size 'a6' | 'a4'.
	 * @return array { ok, pdf (bytes), error }
	 */
	public static function label( array $auth, string $vg, string $size ): array {
		$r   = self::call(
			$auth['endpoint'],
			'a4' === $size ? 'PRINTSIDETA' : 'PRINTSIDETAA6',
			array(
				'user_code' => (string) $auth['user'],
				'user_pass' => (string) $auth['pass'],
				'pel_code'  => (string) $auth['pel'],
				'vg_code'   => $vg,
			)
		);
		$out = array(
			'ok'    => false,
			'pdf'   => '',
			'error' => $r['error'],
		);
		if ( ! $r['ok'] ) {
			return $out;
		}
		$b64 = (string) preg_replace( '/\s+/', '', (string) ( $r['values']['b64_string'][0] ?? '' ) );
		$pdf = '' !== $b64 ? base64_decode( $b64, true ) : false;
		if ( false === $pdf || 0 !== strpos( $pdf, '%PDF-' ) ) {
			$out['error'] = __( 'Η AllOver δεν έδωσε PDF ετικέτας.', 'shipping-notes' );
			return $out;
		}
		$out['ok']  = true;
		$out['pdf'] = $pdf;
		return $out;
	}

	/**
	 * Cancels a voucher.
	 *
	 * @return array { ok, sent, error }
	 */
	public static function cancel( array $auth, string $vg ): array {
		$r = self::call(
			$auth['endpoint'],
			'DELETESIDETA',
			array(
				'user_code' => (string) $auth['user'],
				'user_pass' => (string) $auth['pass'],
				'pel_code'  => (string) $auth['pel'],
				'vg_code'   => $vg,
			)
		);
		return array(
			'ok'    => $r['ok'],
			'sent'  => $r['answered'],
			'error' => $r['error'],
		);
	}

	/**
	 * Tracking of a voucher (no credentials).
	 *
	 * @return array { ok, answered, delivered { date, time, name } | null,
	 *               events [ { date, time, station, code, status, remarks } ], error }
	 */
	public static function track( string $endpoint, string $vg ): array {
		$r   = self::call( $endpoint, 'TTSIDETA', array( 'tt_code' => $vg ) );
		$out = array(
			'ok'        => $r['ok'],
			'answered'  => $r['answered'],
			'delivered' => null,
			'events'    => array(),
			'error'     => $r['error'],
		);
		if ( ! $r['ok'] ) {
			return $out;
		}
		$pod_date = self::text( $r['values']['pod_date'][0] ?? '', 10 );
		if ( '' !== $pod_date ) {
			$out['delivered'] = array(
				'date' => $pod_date,
				'time' => self::text( $r['values']['pod_time'][0] ?? '', 5 ),
				'name' => self::text( $r['values']['pod_name'][0] ?? '', 150 ),
			);
		}
		foreach ( array_slice( $r['records'], 0, 50 ) as $rec ) {
			$out['events'][] = array(
				'date'    => self::text( $rec['tt_date'] ?? '', 10 ),
				'time'    => self::text( $rec['tt_time'] ?? '', 5 ),
				'station' => self::text( $rec['tt_station_title'] ?? '', 30 ),
				'code'    => self::text( $rec['tt_status_code'] ?? '', 4 ),
				'status'  => self::text( $rec['tt_status_title'] ?? '', 150 ),
				'remarks' => self::text( $rec['tt_remarks'] ?? '', 50 ),
			);
		}
		return $out;
	}

	/* =====================================================================
	 * Transport
	 * =================================================================== */

	/** The SOAP envelope of a READ call: fields in the WSDL's order, escaped. */
	public static function envelope( string $service, array $fields ): string {
		$ns  = '/' . $service;
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tns="' . self::esc( $ns ) . '">'
			. '<soapenv:Header/><soapenv:Body><tns:READ>';
		foreach ( $fields as $name => $value ) {
			$xml .= '<tns:' . $name . '>' . self::esc( (string) $value ) . '</tns:' . $name . '>';
		}
		return $xml . '</tns:READ></soapenv:Body></soapenv:Envelope>';
	}

	/**
	 * One call. answered = the service gave a SOAP answer (st_flag or a
	 * fault), so a refused create made nothing; false = transport problem,
	 * the outcome of a create is unknown.
	 *
	 * @return array { ok, answered, values ( name => [ text… ] ), records ( [ name => text ] ), error }
	 */
	public static function call( string $endpoint, string $service, array $fields ): array {
		$out = array(
			'ok'       => false,
			'answered' => false,
			'values'   => array(),
			'records'  => array(),
			'error'    => '',
		);
		if ( ! class_exists( 'DOMDocument' ) ) {
			$out['error'] = __( 'Λείπει η επέκταση DOM της PHP.', 'shipping-notes' );
			return $out;
		}
		$port  = (int) wp_parse_url( $endpoint, PHP_URL_PORT );
		$ports = static function ( $allowed ) use ( $port ) {
			$allowed = is_array( $allowed ) ? $allowed : array();
			if ( $port > 0 && ! in_array( $port, $allowed, true ) ) {
				$allowed[] = $port;
			}
			return $allowed;
		};
		// WordPress's safe requests allow only ports 80, 443 and 8080: add
		// the endpoint's own port for this call only.
		add_filter( 'http_allowed_safe_ports', $ports );
		try {
			$r = Noxpress_Safe::public_get(
				$endpoint,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES,
					'headers'             => array(
						'Content-Type' => 'text/xml; charset=utf-8',
						'SOAPAction'   => '""',
					),
					'body'                => self::envelope( $service, $fields ),
					'user-agent'          => 'Shipping-Notes/' . ( defined( 'SHN_VERSION' ) ? SHN_VERSION : '1' ),
				),
				'POST'
			);
		} finally {
			remove_filter( 'http_allowed_safe_ports', $ports );
		}
		if ( is_wp_error( $r ) ) {
			/* translators: %s: transport error */
			$out['error'] = sprintf( __( 'Η AllOver δεν απάντησε (%s).', 'shipping-notes' ), self::text( $r->get_error_message(), 150 ) );
			return $out;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$body = (string) wp_remote_retrieve_body( $r );
		$doc  = self::parse( $body );
		if ( null === $doc ) {
			/* translators: %d: HTTP status code */
			$out['error'] = sprintf( __( 'Η AllOver έδωσε απάντηση που δεν διαβάζεται (HTTP %d).', 'shipping-notes' ), $code );
			return $out;
		}
		$fault = self::find( $doc, 'faultstring' );
		if ( $fault ) {
			$out['answered'] = true;
			/* translators: %s: SOAP fault text */
			$out['error'] = sprintf( __( 'Η AllOver απέρριψε το αίτημα: %s', 'shipping-notes' ), self::text( $fault[0]->textContent, 200 ) );
			return $out;
		}
		$flag = self::find( $doc, 'st_flag' );
		if ( ! $flag ) {
			/* translators: %d: HTTP status code */
			$out['error'] = sprintf( __( 'Η AllOver έδωσε απάντηση που δεν διαβάζεται (HTTP %d).', 'shipping-notes' ), $code );
			return $out;
		}
		$out['answered'] = true;
		$st              = trim( (string) $flag[0]->textContent );
		if ( ! preg_match( '/^\d{1,3}$/', $st ) || 0 !== (int) $st ) {
			$title = self::find( $doc, 'st_title' );
			$why   = $title ? self::text( $title[0]->textContent, 200 ) : '';
			/* translators: 1: status code, 2: reason */
			$out['error'] = sprintf( __( 'Η AllOver απέρριψε το αίτημα (κωδικός %1$s): %2$s', 'shipping-notes' ), self::text( $st, 4 ), '' !== $why ? $why : '—' );
			return $out;
		}
		foreach ( array( 'ag_vg', 'child_vg', 'b64_string', 'pod_date', 'pod_time', 'pod_name' ) as $name ) {
			foreach ( self::find( $doc, $name ) as $el ) {
				$out['values'][ $name ][] = (string) $el->textContent;
			}
		}
		foreach ( self::find( $doc, 'tt_rec' ) as $rec ) {
			$row = array();
			foreach ( $rec->childNodes as $c ) {
				if ( XML_ELEMENT_NODE === $c->nodeType ) {
					$row[ (string) $c->localName ] = (string) $c->textContent;
				}
			}
			$out['records'][] = $row;
		}
		$out['ok'] = true;
		return $out;
	}

	/** A SOAP answer as a DOM, or null (empty, not XML, or with a DTD). */
	public static function parse( string $body ): ?DOMDocument {
		// NUL bytes = UTF-16/32, where the DTD check below would see nothing.
		if ( '' === trim( $body ) || false !== strpos( $body, "\0" ) || false !== stripos( $body, '<!DOCTYPE' ) || false !== stripos( $body, '<!ENTITY' ) ) {
			return null;
		}
		$doc = new DOMDocument();
		// A broken answer is reported by the caller, not as PHP warnings.
		$ok = @$doc->loadXML( $body, LIBXML_NONET | LIBXML_COMPACT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- parse errors are handled (null).
		return $ok && null === $doc->doctype ? $doc : null;
	}

	/**
	 * Elements of a local name in any namespace or none (the service's
	 * answers may or may not qualify them).
	 *
	 * @return DOMElement[]
	 */
	private static function find( DOMDocument $doc, string $name ): array {
		$xp  = new DOMXPath( $doc );
		$res = preg_match( '/^[a-z_0-9]+$/', $name ) ? $xp->query( '//*[local-name()="' . $name . '"]' ) : false;
		$out = array();
		foreach ( false === $res ? array() : $res as $el ) {
			if ( $el instanceof DOMElement ) {
				$out[] = $el;
			}
		}
		return $out;
	}

	/** A voucher number: letters and digits, at most 20. */
	public static function number( $v ): string {
		$v = strtoupper( trim( (string) $v ) );
		return preg_match( '/^[A-Z0-9]{1,20}$/', $v ) ? $v : '';
	}

	/** Plain text of an answer, one line, cut. */
	private static function text( $v, int $len ): string {
		$v = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $v ) ) );
		return mb_substr( $v, 0, $len );
	}

	/** XML text escape (also strips characters XML 1.0 cannot carry). */
	private static function esc( string $v ): string {
		$v = function_exists( 'wp_check_invalid_utf8' ) ? wp_check_invalid_utf8( $v, true ) : $v;
		$v = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v );
		return htmlspecialchars( $v, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
