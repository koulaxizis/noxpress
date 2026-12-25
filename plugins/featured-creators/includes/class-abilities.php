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
 *  featured-creators/details-list (1.5.0) the «Στοιχεία» fields of the
 *                                creators: roles text («Ιδιότητες»), sort
 *                                name and gender (the article of the
 *                                product tab title), with which of them
 *                                are empty. Read only.
 *  featured-creators/details-set (1.5.0) sets those three fields on one
 *                                creator, validated like the edit screen.
 *                                A filled field is never replaced unless
 *                                overwrite is true; dry_run reports what
 *                                would change and writes nothing.
 *
 * Permission: edit_post on that creator (pages capability: editors,
 * administrators, shop managers), like the REST meta since 1.1.0;
 * details-list needs the post type's edit_posts (edit_pages) and lists
 * only the creators the user may edit.
 * Registered only on WordPress 6.9+, where the Abilities API exists.
 */

defined( 'ABSPATH' ) || exit;

final class CRT_Abilities {

	const CAT = 'noxpress';

	const MAX_ADD = 50;

	/** details-list page size. */
	const PER_PAGE = 100;

	/** details-set fields: input name => meta key. */
	const DETAILS = array(
		'roles_text' => CRT_CPT::M_ROLES_TEXT,
		'sort_name'  => CRT_CPT::M_SORT,
		'gender'     => CRT_CPT::M_GENDER,
	);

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
		wp_register_ability(
			'featured-creators/details-list',
			array(
				'label'               => 'Featured Creators: details of the creators',
				'description'         => 'The «Στοιχεία» fields of the creator pages the user may edit: roles_text («Ιδιότητες», e.g. "Poet, musician"; empty = the roles with products, shown as roles_auto), sort_name (index order; empty = the name as written) and gender (m = «Ο», f = «Η», empty = no article in the product tab title), plus "empty", the names of the fields not filled in. Without creator_ids: every creator that is not in the trash, by name, 100 a page; only_empty keeps those with at least one empty field. Changes nothing.',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'creator_ids' => array(
							'type'        => 'array',
							'minItems'    => 1,
							'maxItems'    => self::PER_PAGE,
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'description' => 'Only these creators. Ids that are not creators, or that the user may not edit, come back in "missing".',
						),
						'status'      => array(
							'type'        => 'string',
							'enum'        => array( 'any', 'publish', 'draft', 'pending', 'private', 'future' ),
							'default'     => 'any',
							'description' => 'Post status filter (without creator_ids).',
						),
						'only_empty'  => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'details_list' ),
				'permission_callback' => array( __CLASS__, 'allowed_list' ),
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
			'featured-creators/details-set',
			array(
				'label'               => 'Featured Creators: set the details of a creator',
				'description'         => 'Sets roles_text («Ιδιότητες», up to 160 characters, plain text), sort_name (up to 120, plain text) and / or gender (m, f, or empty for no article) on one creator page, validated like the edit screen. Only the fields given change. A field that is already filled keeps its value unless overwrite is true (an empty value then clears it). dry_run true writes nothing and reports the same result. Returns, per field, before, after and the action: set, cleared, unchanged or kept (filled, no overwrite).',
				'category'            => self::CAT,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'creator_id' => $id_schema,
						'roles_text' => array(
							'type'      => 'string',
							'maxLength' => 160,
						),
						'sort_name'  => array(
							'type'      => 'string',
							'maxLength' => 120,
						),
						'gender'     => array(
							'type' => 'string',
							'enum' => array_merge( CRT_CPT::GENDERS, array( '' ) ),
						),
						'overwrite'  => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Replace (or clear) fields that are already filled.',
						),
						'dry_run'    => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Report what would change; write nothing.',
						),
					),
					'required'             => array( 'creator_id' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'details_set' ),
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

	/** details-list: the post type's edit_posts (pages: edit_pages). */
	public static function allowed_list( $in = null ): bool {
		$pto = get_post_type_object( CRT_CPT::PT );
		return $pto && current_user_can( $pto->cap->edit_posts );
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
		$out['skipped'] = $skipped;
		$out['invalid'] = max( 0, $invalid );
		$out['total']   = count( $old ) + count( $added );
		return $out;
	}

	/* =====================================================================
	 * Details (1.5.0): roles text, sort name, gender
	 * =================================================================== */

	/** The three fields as stored (validated), '' when empty. */
	private static function details( int $id ): array {
		return array(
			'roles_text' => trim( (string) get_post_meta( $id, CRT_CPT::M_ROLES_TEXT, true ) ),
			'sort_name'  => trim( (string) get_post_meta( $id, CRT_CPT::M_SORT, true ) ),
			'gender'     => CRT_CPT::gender( $id ),
		);
	}

	private static function details_row( int $id ): array {
		$d   = self::details( $id );
		$out = self::summary( $id ) + $d;

		$out['roles_auto'] = CRT_Front::roles_line_auto( $id );
		$out['empty']      = array_keys(
			array_filter(
				$d,
				static function ( $v ) {
					return '' === $v;
				}
			)
		);
		return $out;
	}

	public static function details_list( $in = null ) {
		$in         = is_array( $in ) ? $in : array();
		$only_empty = ! empty( $in['only_empty'] );
		$missing    = array();

		if ( isset( $in['creator_ids'] ) && is_array( $in['creator_ids'] ) ) {
			$ids = array();
			foreach ( array_slice( $in['creator_ids'], 0, self::PER_PAGE ) as $raw ) {
				$id = (int) $raw;
				$p  = $id > 0 ? get_post( $id ) : null;
				if ( $p instanceof WP_Post && CRT_CPT::PT === $p->post_type && 'trash' !== $p->post_status && current_user_can( 'edit_post', $id ) ) {
					$ids[ $id ] = $id;
				} else {
					$missing[] = $id;
				}
			}
			$ids   = array_values( $ids );
			$total = count( $ids );
			$pages = 1;
			$page  = 1;
		} else {
			$statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );
			$status   = isset( $in['status'] ) && in_array( $in['status'], $statuses, true ) ? $in['status'] : $statuses;
			$page     = isset( $in['page'] ) ? max( 1, (int) $in['page'] ) : 1;
			$q        = new WP_Query(
				array(
					'post_type'              => CRT_CPT::PT,
					'post_status'            => $status,
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
			$ids = array();
			foreach ( array_map( 'intval', (array) $q->posts ) as $id ) {
				if ( ! current_user_can( 'edit_post', $id ) ) {
					continue;
				}
				if ( $only_empty && ! in_array( '', self::details( $id ), true ) ) {
					continue;
				}
				$ids[] = $id;
			}
			$total = count( $ids );
			$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
			$ids   = array_slice( $ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		}

		$rows = array();
		foreach ( $ids as $id ) {
			$row = self::details_row( $id );
			if ( $only_empty && ! $row['empty'] ) {
				continue;
			}
			$rows[] = $row;
		}

		return array(
			'creators' => $rows,
			'total'    => $total,
			'page'     => $page,
			'pages'    => $pages,
			'missing'  => $missing,
		);
	}

	/** A field value validated like the edit screen and the REST meta. */
	private static function clean_detail( string $field, $v ): string {
		switch ( $field ) {
			case 'roles_text':
				return trim( CRT_CPT::rest_text_160( $v ) );
			case 'sort_name':
				return trim( CRT_CPT::rest_text_120( $v ) );
			default:
				return CRT_CPT::rest_gender( $v );
		}
	}

	public static function details_set( $in = null ) {
		$id = self::creator_id( $in );
		if ( ! $id ) {
			return new WP_Error( 'crt_no_creator', 'No creator with this id.' );
		}
		$given = array_intersect_key( (array) $in, self::DETAILS );
		if ( ! $given ) {
			return new WP_Error( 'crt_no_fields', 'Give at least one of roles_text, sort_name, gender.' );
		}
		foreach ( $given as $field => $v ) {
			if ( ! is_string( $v ) ) {
				return new WP_Error( 'crt_bad_field', sprintf( '%s must be a string.', $field ) );
			}
			if ( 'gender' === $field && '' !== $v && ! in_array( $v, CRT_CPT::GENDERS, true ) ) {
				return new WP_Error( 'crt_bad_field', 'gender must be m, f or empty.' );
			}
		}
		$overwrite = ! empty( $in['overwrite'] );
		$dry       = ! empty( $in['dry_run'] );
		$before    = self::details( $id );

		$fields  = array();
		$changes = array();
		foreach ( self::DETAILS as $field => $key ) {
			if ( ! array_key_exists( $field, $given ) ) {
				continue;
			}
			$old = $before[ $field ];
			$new = self::clean_detail( $field, $given[ $field ] );
			if ( $new === $old ) {
				$action = 'unchanged';
			} elseif ( '' !== $old && ! $overwrite ) {
				$action = 'kept';
			} else {
				$action            = '' === $new ? 'cleared' : 'set';
				$changes[ $field ] = $new;
			}
			$fields[ $field ] = array(
				'before' => $old,
				'after'  => 'kept' === $action ? $old : $new,
				'action' => $action,
			);
		}

		if ( $changes && ! $dry ) {
			foreach ( $changes as $field => $new ) {
				$key = self::DETAILS[ $field ];
				if ( '' === $new ) {
					delete_post_meta( $id, $key );
				} else {
					update_post_meta( $id, $key, wp_slash( $new ) );
				}
			}
			// The creator page, its products (tab title, box) and the index follow.
			CRT_Match::purge_creator( $id );
			/**
			 * The details of a creator changed through details-set.
			 *
			 * @param int                  $creator_id
			 * @param array<string,string> $changes field => new value ('' = cleared).
			 */
			do_action( 'crt_details_changed', $id, $changes );
		}

		$out            = self::summary( $id );
		$out['dry_run'] = $dry;
		$out['changed'] = (bool) $changes;
		$out['fields']  = $fields;
		$out['details'] = $dry ? array_merge( $before, $changes ) : self::details( $id );
		return $out;
	}
}
