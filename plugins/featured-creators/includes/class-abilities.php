<?php
/**
 * CRT_Abilities — Featured Creators in the WordPress Abilities API, for an AI
 * or a remote tool that runs abilities (e.g. Site Bridge's ability_run).
 *
 *  featured-creators/press-list  a creator's press items (newest first),
 *                                name, status and URL. Read only.
 *  featured-creators/press-add   adds press items (reviews, interviews,
 *                                videos) to one creator. Append only: an
 *                                item whose URL the creator already has is
 *                                skipped, nothing is removed or reordered,
 *                                and every item goes through the same
 *                                validation as the edit screen
 *                                (CRT_CPT::sanitize_press). Up to 50 items
 *                                per call; the list keeps its 200 cap.
 *
 * Permission: edit_post on that creator (pages capability: editors,
 * administrators, shop managers), like the REST meta since 1.1.0.
 * Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class CRT_Abilities {

	const CAT = 'noxpress';

	const MAX_ADD = 50;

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
		$id_schema = array(
			'type'    => 'integer',
			'minimum' => 1,
			'description' => 'The creator post id (nox_creator).',
		);
		wp_register_ability(
			'featured-creators/press-list',
			array(
				'label'               => 'Featured Creators: press of a creator',
				'description'         => 'One creator page: id, name, status, URL and its press items (type interview / video / review, date Y-m-d or empty, outlet, title, url), newest first. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'creator_id' => $id_schema ),
					'required'             => array( 'creator_id' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'press_list' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => false,
				),
			)
		);
		wp_register_ability(
			'featured-creators/press-add',
			array(
				'label'               => 'Featured Creators: add press items to a creator',
				'description'         => 'Adds up to 50 press items (reviews, interviews, videos) to one creator page. Append only: items whose URL the page already has are skipped, existing items are never changed, removed or reordered. Each item is validated like the edit screen (type interview / video / review, date Y-m-d or empty, outlet up to 120 characters, title up to 200, http(s) url). Returns how many were added and skipped.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'creator_id' => $id_schema,
						'items'      => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => self::MAX_ADD,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'type'   => array(
										'type' => 'string',
										'enum' => CRT_CPT::PRESS_TYPES,
									),
									'date'   => array( 'type' => 'string' ),
									'outlet' => array( 'type' => 'string' ),
									'title'  => array( 'type' => 'string' ),
									'url'    => array( 'type' => 'string' ),
								),
								'required'             => array( 'url' ),
								'additionalProperties' => false,
							),
						),
					),
					'required'             => array( 'creator_id', 'items' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'press_add' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => false,
				),
			)
		);
	}

	/** A nox_creator id from the input, or 0. */
	private static function creator_id( $in ): int {
		$id = is_array( $in ) && isset( $in['creator_id'] ) ? (int) $in['creator_id'] : 0;
		$p  = $id > 0 ? get_post( $id ) : null;
		return $p instanceof WP_Post && CRT_CPT::PT === $p->post_type ? $id : 0;
	}

	public static function allowed( $in = null ): bool {
		$id = self::creator_id( $in );
		return $id > 0 && current_user_can( 'edit_post', $id );
	}

	private static function summary( int $id ): array {
		return array(
			'creator_id' => $id,
			'name'       => (string) get_the_title( $id ),
			'status'     => (string) get_post_status( $id ),
			'url'        => (string) get_permalink( $id ),
		);
	}

	public static function press_list( $in = null ) {
		$id = self::creator_id( $in );
		if ( ! $id ) {
			return new WP_Error( 'crt_no_creator', 'No creator with this id.' );
		}
		$out          = self::summary( $id );
		$out['press'] = CRT_CPT::press( $id );
		return $out;
	}

	/** Comparable form of a URL: no scheme, no www., no trailing slash. */
	private static function url_key( string $url ): string {
		$u = strtolower( preg_replace( '#^https?://(www\.)?#i', '', trim( $url ) ) );
		return rtrim( $u, '/' );
	}

	public static function press_add( $in = null ) {
		$id = self::creator_id( $in );
		if ( ! $id ) {
			return new WP_Error( 'crt_no_creator', 'No creator with this id.' );
		}
		$raw = isset( $in['items'] ) && is_array( $in['items'] ) ? array_slice( $in['items'], 0, self::MAX_ADD ) : array();
		// image is not accepted from outside: attachments are picked on the edit screen.
		foreach ( $raw as $k => $row ) {
			if ( is_array( $row ) ) {
				unset( $raw[ $k ]['image'] );
			}
		}
		$new = CRT_CPT::sanitize_press( array_values( $raw ) );

		// The stored list as it is (not re-sorted), validated once more.
		$old  = CRT_CPT::sanitize_press( CRT_CPT::json_meta( $id, CRT_CPT::M_PRESS ) );
		$seen = array();
		foreach ( $old as $o ) {
			if ( '' !== $o['url'] ) {
				$seen[ self::url_key( $o['url'] ) ] = true;
			}
		}

		$added   = array();
		$skipped = array();
		foreach ( $new as $n ) {
			$key = self::url_key( $n['url'] );
			if ( '' === $n['url'] || isset( $seen[ $key ] ) ) {
				$skipped[] = $n['url'];
				continue;
			}
			$seen[ $key ] = true;
			$added[]      = $n;
		}
		$invalid = count( $raw ) - count( $new );

		$room = 200 - count( $old );
		if ( count( $added ) > $room ) {
			foreach ( array_slice( $added, max( 0, $room ) ) as $n ) {
				$skipped[] = $n['url'];
			}
			$added = array_slice( $added, 0, max( 0, $room ) );
		}

		if ( $added ) {
			CRT_CPT::set_json_meta( $id, CRT_CPT::M_PRESS, array_merge( $old, $added ) );
			// The page cache of the creator and of its products follows the post.
			clean_post_cache( $id );
			do_action( 'crt_press_added', $id, $added );
		}

		$out            = self::summary( $id );
		$out['added']   = count( $added );
		$out['skipped'] = array_values( $skipped );
		$out['invalid'] = max( 0, $invalid );
		$out['total']   = count( $old ) + count( $added );
		return $out;
	}
}
