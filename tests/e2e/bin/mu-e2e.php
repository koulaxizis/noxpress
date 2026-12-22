<?php
/**
 * Plugin Name: Noxpress e2e (test only)
 * Description: Lives only in the throwaway e2e test site, never in a plugin zip.
 * No e-mail leaves the test site: wp_mail() reports success without sending,
 * after any plugin of the suite (e.g. Mail Relay) has had its say.
 */
add_filter(
	'pre_wp_mail',
	static function ( $result ) {
		return null === $result ? true : $result;
	},
	PHP_INT_MAX
);

// wordpress.org is never reached from the test shop: the plugin and theme update
// checks get an empty answer instead of a failed request, so they stay quiet.
// Every other request (e.g. the Hub's GitHub requests) stays blocked by
// WP_HTTP_BLOCK_EXTERNAL; what that makes WordPress log is in the baseline.
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( 'api.wordpress.org' !== $host || ! preg_match( '#/(plugins|themes)/update-check/#', $path ) ) {
			return $pre;
		}
		$body = '{"plugins":[],"themes":[],"translations":[],"no_update":[]}';
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
