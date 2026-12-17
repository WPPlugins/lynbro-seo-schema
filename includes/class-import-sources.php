<?php
/**
 * Migration from Rank Math, All in One SEO, SEOPress and The SEO Framework.
 *
 * "It removed my meta tags" is the review every SEO plugin dreads, and it is
 * what happens when a switch loses the titles and descriptions people wrote by
 * hand. Yoast has its own, older importer (class-import-yoast.php); this one
 * covers the next four by installs, with the same drill: count read-only, show
 * real rows as "before → after", import two, import the rest in batches, undo.
 *
 * Like the Yoast importer it never writes to the other plugin's rows. It only
 * writes our own `_lynbro_seo_*` keys, never over a value already there (that
 * was typed in our own box), and journals every write so Undo puts each post
 * and term back exactly as it was.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the other plugins' per-post and per-term data and writes ours.
 */
class Lynbro_SEO_Import_Sources {

	/**
	 * Undo journal and the last run of every source.
	 */
	const STATE_OPTION = 'lynbro_seo_import_sources_state';

	/**
	 * The plugins we import from.
	 *
	 * @return array<string,string> Source id => name.
	 */
	public static function sources() {
		return array(
			'rankmath' => 'Rank Math',
			'aioseo'   => 'All in One SEO',
			'seopress' => 'SEOPress',
			'tsf'      => 'The SEO Framework',
		);
	}

	/**
	 * Post meta of a source: theirs => ours. AIOSEO keeps its data in its own
	 * table, so it has columns here instead of meta keys.
	 *
	 * @param string $source Source id.
	 * @return array<string,string>
	 */
	public static function field_map( $source ) {
		switch ( $source ) {
			case 'rankmath':
				return array(
					'rank_math_title'                => '_lynbro_seo_title',
					'rank_math_description'          => '_lynbro_seo_desc',
					'rank_math_focus_keyword'        => '_lynbro_seo_focus_kw',
					'rank_math_canonical_url'        => '_lynbro_seo_canonical',
					'rank_math_facebook_title'       => '_lynbro_seo_og_title',
					'rank_math_facebook_description' => '_lynbro_seo_og_desc',
					'rank_math_facebook_image'       => '_lynbro_seo_og_image',
					'rank_math_robots'               => '_lynbro_seo_noindex',
				);
			case 'seopress':
				return array(
					'_seopress_titles_title'       => '_lynbro_seo_title',
					'_seopress_titles_desc'        => '_lynbro_seo_desc',
					'_seopress_analysis_target_kw' => '_lynbro_seo_focus_kw',
					'_seopress_robots_canonical'   => '_lynbro_seo_canonical',
					'_seopress_social_fb_title'    => '_lynbro_seo_og_title',
					'_seopress_social_fb_desc'     => '_lynbro_seo_og_desc',
					'_seopress_social_fb_img'      => '_lynbro_seo_og_image',
					'_seopress_robots_index'       => '_lynbro_seo_noindex',
					'_seopress_robots_follow'      => '_lynbro_seo_nofollow',
				);
			case 'tsf':
				return array(
					'_genesis_title'          => '_lynbro_seo_title',
					'_genesis_description'    => '_lynbro_seo_desc',
					'_genesis_canonical_uri'  => '_lynbro_seo_canonical',
					'_open_graph_title'       => '_lynbro_seo_og_title',
					'_open_graph_description' => '_lynbro_seo_og_desc',
					'_social_image_url'       => '_lynbro_seo_og_image',
					'_genesis_noindex'        => '_lynbro_seo_noindex',
					'_genesis_nofollow'       => '_lynbro_seo_nofollow',
				);
			case 'aioseo':
				return array(
					'title'               => '_lynbro_seo_title',
					'description'         => '_lynbro_seo_desc',
					'keyphrases'          => '_lynbro_seo_focus_kw',
					'canonical_url'       => '_lynbro_seo_canonical',
					'og_title'            => '_lynbro_seo_og_title',
					'og_description'      => '_lynbro_seo_og_desc',
					'og_image_custom_url' => '_lynbro_seo_og_image',
					'robots_noindex'      => '_lynbro_seo_noindex',
					'robots_nofollow'     => '_lynbro_seo_nofollow',
				);
		}
		return array();
	}

	/**
	 * Their template variables, as ours. Longest first, so `#post_title` is not
	 * eaten by a shorter token.
	 *
	 * @param string $source Source id.
	 * @return array<string,string>
	 */
	private static function variables( $source ) {
		switch ( $source ) {
			case 'rankmath':
				// Rank Math writes %var%, which our templates read as they are;
				// only the names that differ need a new name.
				return array(
					'%seo_title%'       => '%%title%%',
					'%seo_description%' => '%%excerpt%%',
					'%term%'            => '%%term_title%%',
					'%post_author%'     => '%%name%%',
					'%currentyear%'     => '%%currentyear%%',
				);
			case 'seopress':
				return array(
					'%%_category_title%%'   => '%%term_title%%',
					'%%current_pagination%%' => '%%page%%',
					'%%post_excerpt%%'      => '%%excerpt%%',
					'%%post_author%%'       => '%%name%%',
					'%%post_title%%'        => '%%title%%',
					'%%sitetitle%%'         => '%%sitename%%',
					'%%tag_title%%'         => '%%term_title%%',
					'%%tagline%%'           => '%%sitedesc%%',
				);
			case 'aioseo':
				return array(
					'#taxonomy_title' => '%%term_title%%',
					'#separator_sa'   => '%%sep%%',
					'#current_year'   => '%%currentyear%%',
					'#post_excerpt'   => '%%excerpt%%',
					'#author_name'    => '%%name%%',
					'#page_number'    => '%%page%%',
					'#post_title'     => '%%title%%',
					'#site_title'     => '%%sitename%%',
					'#tagline'        => '%%sitedesc%%',
				);
		}
		return array();
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * Whether AIOSEO's per-post table exists (AIOSEO ran on this site once).
	 *
	 * @return bool
	 */
	private static function aioseo_table() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, once per screen.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'aioseo_posts' ) ) );
		return $wpdb->prefix . 'aioseo_posts' === $found;
	}

	/**
	 * What one source has, read-only.
	 *
	 * @param string $source Source id.
	 * @return array<string,int> posts, terms.
	 */
	public static function count( $source ) {
		global $wpdb;

		$out = array(
			'posts' => 0,
			'terms' => 0,
		);

		if ( 'aioseo' === $source ) {
			if ( self::aioseo_table() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AIOSEO's own table ($wpdb->prefix and a fixed name), checked to exist; read on an admin screen.
				$out['posts'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aioseo_posts` WHERE COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(canonical_url,'') <> '' OR COALESCE(og_title,'') <> '' OR robots_noindex = 1 OR robots_nofollow = 1" );
			}
			return $out;
		}

		$keys = array_keys( self::field_map( $source ) );
		if ( ! $keys ) {
			return $out;
		}
		// Only "%s" placeholders are interpolated, one per key of our own constant list.
		$in = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$out['posts'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta} WHERE meta_key IN ( {$in} ) AND meta_value <> ''", $keys ) );
		$term_keys    = 'tsf' === $source ? array( 'autodescription-term-settings' ) : $keys;
		$in           = implode( ', ', array_fill( 0, count( $term_keys ), '%s' ) );
		$out['terms'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT term_id ) FROM {$wpdb->termmeta} WHERE meta_key IN ( {$in} ) AND meta_value <> ''", $term_keys ) );
		// phpcs:enable

		return $out;
	}

	/**
	 * Sources that have something to import on this site.
	 *
	 * @return array<string,array<string,int>> Source id => counts.
	 */
	public static function present() {
		$out = array();
		foreach ( array_keys( self::sources() ) as $source ) {
			$count = self::count( $source );
			if ( $count['posts'] > 0 || $count['terms'] > 0 ) {
				$out[ $source ] = $count;
			}
		}
		return $out;
	}

	/**
	 * Post ids with data from a source, in id order.
	 *
	 * @param string $source   Source id.
	 * @param int    $after_id Start after this id.
	 * @param int    $limit    How many.
	 * @return array<int,int>
	 */
	public static function post_ids( $source, $after_id = 0, $limit = 200 ) {
		global $wpdb;

		if ( 'aioseo' === $source ) {
			if ( ! self::aioseo_table() ) {
				return array();
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see count().
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM `{$wpdb->prefix}aioseo_posts` WHERE post_id > %d ORDER BY post_id ASC LIMIT %d", (int) $after_id, (int) $limit ) );
			return array_map( 'intval', (array) $ids );
		}

		$keys = array_keys( self::field_map( $source ) );
		if ( ! $keys ) {
			return array();
		}
		$in = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( {$in} ) AND meta_value <> '' AND post_id > %d ORDER BY post_id ASC LIMIT %d",
				array_merge( $keys, array( (int) $after_id, (int) $limit ) )
			)
		);
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The raw values a source holds for one post: their field => value.
	 *
	 * @param string $source  Source id.
	 * @param int    $post_id Post.
	 * @return array<string,mixed>
	 */
	private static function raw_post( $source, $post_id ) {
		global $wpdb;

		if ( 'aioseo' === $source ) {
			if ( ! self::aioseo_table() ) {
				return array();
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see count().
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}aioseo_posts` WHERE post_id = %d LIMIT 1", (int) $post_id ), ARRAY_A );
			return is_array( $row ) ? $row : array();
		}

		$out = array();
		foreach ( array_keys( self::field_map( $source ) ) as $key ) {
			$out[ $key ] = get_post_meta( (int) $post_id, $key, true );
		}
		return $out;
	}

	/**
	 * Translate one of their values into ours.
	 *
	 * @param string $source Source id.
	 * @param string $theirs Their field.
	 * @param mixed  $value  Their value.
	 * @param array  $raw    Every value of the object, for fields that depend on another one.
	 * @return array<string,string> Our field => value (none when the value means "no opinion").
	 */
	public static function translate( $source, $theirs, $value, $raw = array() ) {
		$map  = self::field_map( $source );
		$ours = isset( $map[ $theirs ] ) ? $map[ $theirs ] : '';
		if ( '' === $ours ) {
			return array();
		}

		// Robots: every plugin says it its own way.
		if ( 'rank_math_robots' === $theirs ) {
			$list = is_array( $value ) ? $value : (array) maybe_unserialize( (string) $value );
			$out  = array();
			if ( in_array( 'noindex', $list, true ) ) {
				$out['_lynbro_seo_noindex'] = '1';
			}
			if ( in_array( 'nofollow', $list, true ) ) {
				$out['_lynbro_seo_nofollow'] = '1';
			}
			return $out;
		}
		if ( in_array( $theirs, array( '_seopress_robots_index', '_seopress_robots_follow' ), true ) ) {
			return 'yes' === (string) $value ? array( $ours => '1' ) : array();
		}
		if ( in_array( $theirs, array( '_genesis_noindex', '_genesis_nofollow' ), true ) ) {
			// 1 = on, -1 = "index anyway", 0 = site default.
			return '1' === (string) $value ? array( $ours => '1' ) : array();
		}
		if ( in_array( $theirs, array( 'robots_noindex', 'robots_nofollow' ), true ) ) {
			// AIOSEO only honours the per-post switches when "use default" is off.
			$default = isset( $raw['robots_default'] ) ? (string) $raw['robots_default'] : '1';
			return ( '1' === (string) $value && '0' === $default ) ? array( $ours => '1' ) : array();
		}

		if ( ! is_scalar( $value ) ) {
			return array();
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return array();
		}

		if ( '_lynbro_seo_focus_kw' === $ours ) {
			if ( 'keyphrases' === $theirs ) {
				$data  = json_decode( $value, true );
				$value = is_array( $data ) && isset( $data['focus']['keyphrase'] ) ? (string) $data['focus']['keyphrase'] : '';
			} else {
				// Rank Math and SEOPress keep several, comma separated; the first is the main one.
				$parts = explode( ',', $value );
				$value = trim( (string) $parts[0] );
			}
			return '' === $value ? array() : array( $ours => $value );
		}

		if ( in_array( $ours, array( '_lynbro_seo_title', '_lynbro_seo_desc', '_lynbro_seo_og_title', '_lynbro_seo_og_desc' ), true ) ) {
			$value = strtr( $value, self::variables( $source ) );
		}

		return array( $ours => $value );
	}

	/**
	 * What would change on one post.
	 *
	 * @param string $source    Source id.
	 * @param int    $post_id   Post.
	 * @param bool   $overwrite Replace values already there.
	 * @return array<int,array<string,string>> field, from, to, action (write|skip_existing).
	 */
	public static function plan_post( $source, $post_id, $overwrite = false ) {
		$raw     = self::raw_post( $source, $post_id );
		$changes = array();
		foreach ( $raw as $theirs => $value ) {
			foreach ( self::translate( $source, (string) $theirs, $value, $raw ) as $field => $new ) {
				$current = get_post_meta( (int) $post_id, $field, true );
				$current = is_scalar( $current ) ? (string) $current : '';
				if ( $current === $new ) {
					continue;
				}
				$changes[] = array(
					'field'  => $field,
					'from'   => $current,
					'to'     => $new,
					'action' => ( '' === $current || $overwrite ) ? 'write' : 'skip_existing',
				);
			}
		}
		return $changes;
	}

	/**
	 * Their values for one term, as ours.
	 *
	 * @param string $source  Source id.
	 * @param int    $term_id Term.
	 * @return array<string,string>
	 */
	private static function term_values( $source, $term_id ) {
		if ( 'tsf' === $source ) {
			$data = get_term_meta( (int) $term_id, 'autodescription-term-settings', true );
			$data = is_array( $data ) ? $data : array();
			$out  = array();
			if ( ! empty( $data['doctitle'] ) ) {
				$out['_lynbro_seo_title'] = (string) $data['doctitle'];
			}
			if ( ! empty( $data['description'] ) ) {
				$out['_lynbro_seo_desc'] = (string) $data['description'];
			}
			if ( isset( $data['noindex'] ) && '1' === (string) $data['noindex'] ) {
				$out['_lynbro_seo_noindex'] = '1';
			}
			return $out;
		}

		$out = array();
		foreach ( array_keys( self::field_map( $source ) ) as $theirs ) {
			$value = get_term_meta( (int) $term_id, $theirs, true );
			foreach ( self::translate( $source, $theirs, $value ) as $field => $new ) {
				// Terms carry a title, a description and noindex in our box; nothing else.
				if ( in_array( $field, array( '_lynbro_seo_title', '_lynbro_seo_desc', '_lynbro_seo_noindex' ), true ) ) {
					$out[ $field ] = $new;
				}
			}
		}
		return $out;
	}

	/**
	 * Term ids with data from a source.
	 *
	 * @param string $source Source id.
	 * @return array<int,int>
	 */
	private static function term_ids( $source ) {
		global $wpdb;
		if ( 'aioseo' === $source ) {
			return array(); // AIOSEO keeps term SEO in its Pro version only.
		}
		$keys = 'tsf' === $source ? array( 'autodescription-term-settings' ) : array_keys( self::field_map( $source ) );
		$in   = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- see count().
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ( {$in} ) AND meta_value <> '' ORDER BY term_id ASC", $keys ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Five real rows of a source, as "before → after".
	 *
	 * @param string $source Source id.
	 * @param int    $limit  How many posts.
	 * @return array<int,array<string,mixed>>
	 */
	public static function samples( $source, $limit = 5 ) {
		$out = array();
		foreach ( self::post_ids( $source, 0, max( 1, (int) $limit ) ) as $post_id ) {
			$changes = self::plan_post( $source, $post_id );
			if ( $changes ) {
				$out[] = array(
					'post_id' => $post_id,
					'title'   => get_the_title( $post_id ),
					'changes' => $changes,
				);
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Writing
	 * ------------------------------------------------------------------ */

	/**
	 * Import from one source.
	 *
	 * @param string              $source Source id.
	 * @param array<string,mixed> $args   mode (dry|pilot|run), limit (pilot), batch, overwrite.
	 * @return array<string,mixed> Report.
	 */
	public static function run( $source, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'mode'      => 'dry',
				'limit'     => 2,
				'batch'     => 200,
				'overwrite' => false,
			)
		);

		$dry    = 'dry' === $args['mode'];
		$limit  = 'pilot' === $args['mode'] ? max( 1, (int) $args['limit'] ) : 0;
		$report = array(
			'source'         => $source,
			'mode'           => (string) $args['mode'],
			'posts_seen'     => 0,
			'posts_changed'  => 0,
			'fields_written' => 0,
			'fields_skipped' => 0,
			'terms_changed'  => 0,
			'examples'       => array(),
		);
		if ( ! isset( self::sources()[ $source ] ) ) {
			return $report;
		}

		$journal = array(
			'posts' => array(),
			'terms' => array(),
		);
		$after   = 0;
		$batch   = max( 1, (int) $args['batch'] );

		while ( true ) {
			$take = $limit > 0 ? min( $batch, $limit - $report['posts_seen'] ) : $batch;
			if ( $take < 1 ) {
				break;
			}
			$ids = self::post_ids( $source, $after, $take );
			if ( ! $ids ) {
				break;
			}
			foreach ( $ids as $post_id ) {
				$after = max( $after, $post_id );
				++$report['posts_seen'];
				$changes = self::plan_post( $source, $post_id, (bool) $args['overwrite'] );
				$wrote   = false;
				foreach ( $changes as $change ) {
					if ( 'write' !== $change['action'] ) {
						++$report['fields_skipped'];
						continue;
					}
					if ( ! $dry ) {
						update_post_meta( $post_id, $change['field'], $change['to'] );
						$journal['posts'][ $post_id ][ $change['field'] ] = '' === $change['from'] ? null : $change['from'];
					}
					++$report['fields_written'];
					$wrote = true;
				}
				if ( $wrote ) {
					++$report['posts_changed'];
					if ( count( $report['examples'] ) < 5 ) {
						$report['examples'][] = array(
							'post_id' => $post_id,
							'title'   => get_the_title( $post_id ),
							'changes' => $changes,
						);
					}
				}
			}
			if ( $limit > 0 && $report['posts_seen'] >= $limit ) {
				break;
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		// Terms are few; a pilot leaves them for the full run.
		if ( 'pilot' !== $args['mode'] ) {
			foreach ( self::term_ids( $source ) as $term_id ) {
				$changed = false;
				foreach ( self::term_values( $source, $term_id ) as $field => $new ) {
					$current = (string) get_term_meta( $term_id, $field, true );
					if ( $current === $new || ( '' !== $current && ! $args['overwrite'] ) ) {
						continue;
					}
					if ( ! $dry ) {
						update_term_meta( $term_id, $field, $new );
						$journal['terms'][ $term_id ][ $field ] = '' === $current ? null : $current;
					}
					$changed = true;
				}
				if ( $changed ) {
					++$report['terms_changed'];
				}
			}
		}

		if ( ! $dry ) {
			self::remember( $source, $report, $journal );
		}
		return $report;
	}

	/**
	 * Keep the undo journal (the oldest value of every field wins, so two runs
	 * still undo to the state before the first).
	 *
	 * @param string              $source  Source id.
	 * @param array<string,mixed> $report  Run report.
	 * @param array<string,array> $journal posts/terms => id => field => previous value.
	 * @return void
	 */
	private static function remember( $source, $report, $journal ) {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		foreach ( array( 'posts', 'terms' ) as $kind ) {
			foreach ( $journal[ $kind ] as $id => $fields ) {
				foreach ( $fields as $field => $was ) {
					if ( ! isset( $state['journal'][ $kind ][ $id ] ) || ! array_key_exists( $field, $state['journal'][ $kind ][ $id ] ) ) {
						$state['journal'][ $kind ][ $id ][ $field ] = $was;
					}
				}
			}
		}
		$state['runs'][ $source ] = array(
			'mode'           => $report['mode'],
			'finished'       => time(),
			'posts_changed'  => $report['posts_changed'],
			'fields_written' => $report['fields_written'],
			'terms_changed'  => $report['terms_changed'],
		);
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Undo every import from these four sources.
	 *
	 * @return array<string,int> fields_restored, fields_deleted.
	 */
	public static function rollback() {
		$state  = get_option( self::STATE_OPTION, array() );
		$report = array(
			'fields_restored' => 0,
			'fields_deleted'  => 0,
		);
		$all    = is_array( $state ) && isset( $state['journal'] ) && is_array( $state['journal'] ) ? $state['journal'] : array();
		foreach ( array( 'posts', 'terms' ) as $kind ) {
			foreach ( isset( $all[ $kind ] ) ? (array) $all[ $kind ] : array() as $id => $fields ) {
				foreach ( (array) $fields as $field => $was ) {
					if ( null === $was || '' === $was ) {
						'posts' === $kind ? delete_post_meta( (int) $id, (string) $field ) : delete_term_meta( (int) $id, (string) $field );
						++$report['fields_deleted'];
					} else {
						'posts' === $kind ? update_post_meta( (int) $id, (string) $field, $was ) : update_term_meta( (int) $id, (string) $field, $was );
						++$report['fields_restored'];
					}
				}
			}
		}
		delete_option( self::STATE_OPTION );
		return $report;
	}

	/**
	 * The last run of each source, for the screen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function runs() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) && isset( $state['runs'] ) && is_array( $state['runs'] ) ? $state['runs'] : array();
	}
}
