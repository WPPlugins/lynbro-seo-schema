<?php
/**
 * Migration from Yoast SEO.
 *
 * Without this the switch is not a switch, it is a data loss: one of our own
 * sites carries 17 809 Yoast meta rows. So this file is written to the
 * bulk-operations drill and not to convenience — count first, back up, show
 * "before → after" on real rows, do two, do fifty, then do the rest in batches,
 * and be able to undo all of it.
 *
 * It never writes to Yoast's own rows. Everything it produces lives under our
 * own `_lynbro_seo_*` keys, which is what makes the undo cheap and what lets a
 * cautious owner run both plugins side by side for a day before switching.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads Yoast's data and writes ours.
 */
class Lynbro_SEO_Import_Yoast {

	/**
	 * Where the pre-import snapshot is kept.
	 */
	const BACKUP_OPTION = 'lynbro_seo_import_backup';

	/**
	 * Where progress and the undo journal are kept.
	 */
	const STATE_OPTION = 'lynbro_seo_import_state';

	/**
	 * Post meta we know how to translate: theirs => ours.
	 *
	 * @return array<string,string>
	 */
	public static function post_meta_map() {
		return array(
			'_yoast_wpseo_title'                 => '_lynbro_seo_title',
			'_yoast_wpseo_metadesc'              => '_lynbro_seo_desc',
			'_yoast_wpseo_focuskw'               => '_lynbro_seo_focus_kw',
			'_yoast_wpseo_canonical'             => '_lynbro_seo_canonical',
			'_yoast_wpseo_opengraph-title'       => '_lynbro_seo_og_title',
			'_yoast_wpseo_opengraph-description' => '_lynbro_seo_og_desc',
			'_yoast_wpseo_opengraph-image'       => '_lynbro_seo_og_image',
			'_yoast_wpseo_meta-robots-noindex'   => '_lynbro_seo_noindex',
			'_yoast_wpseo_meta-robots-nofollow'  => '_lynbro_seo_nofollow',
		);
	}

	/**
	 * Yoast's separator tokens, as characters.
	 *
	 * @return array<string,string>
	 */
	private static function separators() {
		return array(
			'sc-dash'    => '-',
			'sc-ndash'   => '–',
			'sc-mdash'   => '—',
			'sc-colon'   => ':',
			'sc-middot'  => '·',
			'sc-bull'    => '•',
			'sc-star'    => '*',
			'sc-smallgt' => '›',
			'sc-arrow'   => '→',
			'sc-pipe'    => '|',
			'sc-tilde'   => '~',
			'sc-laquo'   => '«',
			'sc-raquo'   => '»',
			'sc-lt'      => '<',
			'sc-gt'      => '>',
		);
	}

	/* ---------------------------------------------------------------------
	 * Step 1 — count, read-only
	 * ------------------------------------------------------------------ */

	/**
	 * What is there to import, without touching anything.
	 *
	 * @return array<string,mixed>
	 */
	public static function count_all() {
		global $wpdb;

		$keys = array_keys( self::post_meta_map() );

		// The only thing interpolated is a run of "%s" built from the length of
		// our own constant key list; every value still goes through prepare().
		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key IN ( {$placeholders} ) AND meta_value <> '' GROUP BY meta_key",
				$keys
			),
			ARRAY_A
		);
		$posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta} WHERE meta_key IN ( {$placeholders} ) AND meta_value <> ''",
				$keys
			)
		);
		// phpcs:enable

		$by_key = array();
		foreach ( (array) $rows as $row ) {
			$by_key[ (string) $row['meta_key'] ] = (int) $row['n'];
		}

		$titles = get_option( 'wpseo_titles', array() );
		$social = get_option( 'wpseo_social', array() );
		$terms  = get_option( 'wpseo_taxonomy_meta', array() );

		$term_count = 0;
		if ( is_array( $terms ) ) {
			foreach ( $terms as $per_tax ) {
				if ( is_array( $per_tax ) ) {
					$term_count += count( $per_tax );
				}
			}
		}

		return array(
			'yoast_present' => ( is_array( $titles ) && $titles ) || ( is_array( $social ) && $social ) || $posts > 0,
			'meta_rows'     => array_sum( $by_key ),
			'meta_by_key'   => $by_key,
			'posts'         => $posts,
			'terms'         => $term_count,
			'has_titles'    => is_array( $titles ) && ! empty( $titles ),
			'has_social'    => is_array( $social ) && ! empty( $social ),
		);
	}

	/**
	 * Five real rows, shown as "before → after".
	 *
	 * @param int $limit How many samples.
	 * @return array<int,array<string,mixed>>
	 */
	public static function samples( $limit = 5 ) {
		$ids     = self::post_ids( 0, max( 1, (int) $limit ) );
		$samples = array();

		foreach ( $ids as $post_id ) {
			$changes = self::plan_post( (int) $post_id, false );
			if ( empty( $changes ) ) {
				continue;
			}
			$samples[] = array(
				'post_id' => (int) $post_id,
				'title'   => get_the_title( (int) $post_id ),
				'changes' => $changes,
			);
		}

		return $samples;
	}

	/* ---------------------------------------------------------------------
	 * Step 2 — back up
	 * ------------------------------------------------------------------ */

	/**
	 * Snapshot everything the import can change.
	 *
	 * Cheap on purpose: our settings row, plus a copy of what we read from
	 * Yoast so the report can be re-checked later. Per-post values are recorded
	 * in the journal as they are overwritten, which is the only case where the
	 * old value is not simply "absent".
	 *
	 * @return array<string,mixed> The snapshot, for display.
	 */
	public static function backup() {
		$backup = array(
			'created'       => time(),
			'plugin'        => LYNBRO_SEO_VERSION,
			'settings'      => get_option( LYNBRO_SEO_OPTION, array() ),
			'wpseo_titles'  => get_option( 'wpseo_titles', array() ),
			'wpseo_social'  => get_option( 'wpseo_social', array() ),
			'wpseo_taxmeta' => get_option( 'wpseo_taxonomy_meta', array() ),
			'counts'        => self::count_all(),
		);

		update_option( self::BACKUP_OPTION, $backup, false );

		return $backup;
	}

	/**
	 * Is there a usable snapshot, and does it look whole?
	 *
	 * A backup nobody checked is not a backup.
	 *
	 * @return array<string,mixed>
	 */
	public static function verify_backup() {
		$backup = get_option( self::BACKUP_OPTION, array() );

		if ( ! is_array( $backup ) || empty( $backup['created'] ) ) {
			return array(
				'ok'     => false,
				'reason' => 'missing',
			);
		}
		if ( ! array_key_exists( 'settings', $backup ) || ! array_key_exists( 'wpseo_titles', $backup ) ) {
			return array(
				'ok'     => false,
				'reason' => 'incomplete',
			);
		}

		return array(
			'ok'      => true,
			'created' => (int) $backup['created'],
			'bytes'   => strlen( (string) maybe_serialize( $backup ) ),
			'counts'  => isset( $backup['counts'] ) ? $backup['counts'] : array(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Step 3 — settings
	 * ------------------------------------------------------------------ */

	/**
	 * Translate `wpseo_titles`, `wpseo_social` and the verification codes in
	 * `wpseo` into our settings array.
	 *
	 * @return array<string,mixed> Keys we would write.
	 */
	public static function plan_settings() {
		$titles = get_option( 'wpseo_titles', array() );
		$social = get_option( 'wpseo_social', array() );
		$titles = is_array( $titles ) ? $titles : array();
		$social = is_array( $social ) ? $social : array();

		$out = array();

		// Who publishes the site — used on 7 of our 7 sites.
		if ( ! empty( $titles['company_or_person'] ) ) {
			$out['org_kind'] = 'person' === $titles['company_or_person'] ? 'person' : 'company';
		}
		if ( ! empty( $titles['company_name'] ) ) {
			$out['org_name'] = (string) $titles['company_name'];
		}
		if ( ! empty( $titles['company_alternate_name'] ) ) {
			$out['org_alt_name'] = (string) $titles['company_alternate_name'];
		}
		if ( ! empty( $titles['website_name'] ) ) {
			$out['site_name'] = (string) $titles['website_name'];
		}
		if ( ! empty( $titles['breadcrumbs-sep'] ) ) {
			// Yoast keeps a separate separator for the trail, and the sites we
			// are migrating use a different character there than in titles.
			$out['crumb_sep'] = (string) $titles['breadcrumbs-sep'];
		}
		if ( ! empty( $titles['company_logo'] ) ) {
			$out['org_logo'] = (string) $titles['company_logo'];
		}
		if ( ! empty( $titles['company_logo_id'] ) ) {
			$out['org_logo_id'] = (int) $titles['company_logo_id'];
		}
		if ( ! empty( $titles['company_or_person_user_id'] ) ) {
			$out['org_person_id'] = (int) $titles['company_or_person_user_id'];
		}
		if ( empty( $out['org_logo'] ) && ! empty( $titles['person_logo'] ) ) {
			$out['org_logo'] = (string) $titles['person_logo'];
		}

		// Separator token -> character.
		if ( ! empty( $titles['separator'] ) ) {
			$map = self::separators();
			$key = (string) $titles['separator'];
			if ( isset( $map[ $key ] ) ) {
				$out['sep'] = $map[ $key ];
			}
		}

		// Title / description templates, keyed the way we key everything else.
		$templates = array();
		foreach ( $titles as $key => $value ) {
			$value = is_string( $value ) ? trim( $value ) : '';
			if ( '' === $value ) {
				continue;
			}

			$field = null;
			if ( 0 === strpos( $key, 'title-' ) ) {
				$field = 'title';
				$rest  = substr( $key, 6 );
			} elseif ( 0 === strpos( $key, 'metadesc-' ) ) {
				$field = 'desc';
				$rest  = substr( $key, 9 );
			}
			if ( null === $field ) {
				continue;
			}

			$rule = self::rule_key_from_yoast( (string) $rest );
			if ( '' === $rule ) {
				continue;
			}

			if ( ! isset( $templates[ $rule ] ) ) {
				$templates[ $rule ] = array(
					'title' => '',
					'desc'  => '',
				);
			}
			$templates[ $rule ][ $field ] = $value;
		}
		if ( $templates ) {
			$out['templates'] = $templates;
		}

		// What must stay out of the index.
		$noindex = array();
		foreach ( $titles as $key => $value ) {
			if ( 0 !== strpos( $key, 'noindex-' ) || empty( $value ) ) {
				continue;
			}
			$rule = self::rule_key_from_yoast( substr( $key, 8 ) );
			if ( '' !== $rule ) {
				$noindex[ $rule ] = 1;
			}
		}
		// Yoast's "disable" removes an archive entirely. We can only promise
		// what we implement, so it becomes noindex here and, separately, an
		// archive that is actually switched off.
		$disable = array();
		foreach ( array(
			'author'      => 'author',
			'date'        => 'date',
			'post_format' => 'tax:post_format',
			'attachment'  => 'post_type:attachment',
		) as $flag => $rule ) {
			if ( ! empty( $titles[ 'disable-' . $flag ] ) ) {
				$noindex[ $rule ] = 1;
				$disable[ $flag ] = 1;
			}
		}
		if ( $noindex ) {
			$out['noindex'] = $noindex;
		}
		if ( $disable ) {
			$out['disable'] = $disable;
		}

		// Social profiles -> sameAs.
		$urls = array();
		foreach ( array( 'facebook_site', 'instagram_url', 'linkedin_url', 'myspace_url', 'pinterest_url', 'youtube_url', 'wikipedia_url', 'tiktok_url', 'soundcloud_url', 'mastodon_url' ) as $field ) {
			if ( ! empty( $social[ $field ] ) ) {
				$urls[] = (string) $social[ $field ];
			}
		}
		if ( ! empty( $social['other_social_urls'] ) && is_array( $social['other_social_urls'] ) ) {
			foreach ( $social['other_social_urls'] as $extra ) {
				$urls[] = (string) $extra;
			}
		}
		if ( $urls ) {
			$out['social'] = Lynbro_SEO_Settings::sanitize_urls( $urls );
		}

		if ( ! empty( $social['twitter_site'] ) ) {
			$out['twitter_handle'] = ltrim( (string) $social['twitter_site'], '@' );
		}
		if ( ! empty( $social['og_default_image'] ) ) {
			$out['default_og'] = (string) $social['og_default_image'];
		}
		if ( ! empty( $social['og_default_image_id'] ) ) {
			$out['default_og_id'] = (int) $social['og_default_image_id'];
		}
		if ( empty( $out['default_og'] ) && ! empty( $social['og_frontpage_image'] ) ) {
			$out['default_og'] = (string) $social['og_frontpage_image'];
		}

		// Webmaster verification codes live in the main `wpseo` option. Losing
		// them on the way off Yoast would quietly un-verify the site.
		$general = get_option( 'wpseo', array() );
		$general = is_array( $general ) ? $general : array();
		$verify  = array(
			'googleverify'    => 'verify_google',
			'msverify'        => 'verify_bing',
			'yandexverify'    => 'verify_yandex',
			'pinterestverify' => 'verify_pinterest',
		);
		foreach ( $verify as $theirs => $ours ) {
			if ( ! empty( $general[ $theirs ] ) ) {
				$code = Lynbro_SEO_Verification::extract_code( (string) $general[ $theirs ] );
				if ( '' !== $code ) {
					$out[ $ours ] = $code;
				}
			}
		}

		return $out;
	}

	/**
	 * Turn a Yoast option suffix into one of our rule keys.
	 *
	 * @param string $rest Whatever followed `title-` / `noindex-`.
	 * @return string Empty when we have no equivalent.
	 */
	private static function rule_key_from_yoast( $rest ) {
		$rest = (string) $rest;

		switch ( $rest ) {
			case 'home-wpseo':
				return 'home';
			case 'author-wpseo':
				return 'author';
			case 'archive-wpseo':
				return 'date';
			case 'search-wpseo':
				return 'search';
			case '404-wpseo':
				return 'notfound';
		}

		if ( 0 === strpos( $rest, 'tax-' ) ) {
			return 'tax:' . substr( $rest, 4 );
		}
		if ( 0 === strpos( $rest, 'ptarchive-' ) ) {
			return 'ptarchive:' . substr( $rest, 10 );
		}
		if ( '' === $rest || false !== strpos( $rest, '-wpseo' ) ) {
			return '';
		}

		return 'post_type:' . $rest;
	}

	/* ---------------------------------------------------------------------
	 * Step 4 — the rows
	 * ------------------------------------------------------------------ */

	/**
	 * Post ids that have something to import, from a cursor.
	 *
	 * @param int $after_id Return ids greater than this.
	 * @param int $limit    How many.
	 * @return array<int,int>
	 */
	public static function post_ids( $after_id = 0, $limit = 200 ) {
		global $wpdb;

		$keys = array_keys( self::post_meta_map() );

		// See count_all(): placeholders only, values still prepared.
		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		$args = array_merge( $keys, array( (int) $after_id, (int) $limit ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
				 WHERE meta_key IN ( {$placeholders} ) AND meta_value <> '' AND post_id > %d
				 ORDER BY post_id ASC LIMIT %d",
				$args
			)
		);
		// phpcs:enable

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * What would change on one post.
	 *
	 * @param int  $post_id   Post.
	 * @param bool $overwrite Replace values we have already written.
	 * @return array<int,array<string,string>> One entry per field.
	 */
	public static function plan_post( $post_id, $overwrite = false ) {
		$changes = array();

		foreach ( self::post_meta_map() as $theirs => $ours ) {
			$value = get_post_meta( $post_id, $theirs, true );
			if ( ! is_scalar( $value ) || '' === (string) $value ) {
				continue;
			}
			$value = (string) $value;

			$new = self::translate_meta( $theirs, $value );
			if ( null === $new ) {
				continue;
			}

			$current = get_post_meta( $post_id, $ours, true );
			$current = is_scalar( $current ) ? (string) $current : '';

			if ( $current === $new ) {
				continue;
			}
			if ( '' !== $current && ! $overwrite ) {
				// Something is already there — almost certainly typed by the
				// owner in our own meta box. Leave it alone and say so.
				$changes[] = array(
					'field'  => $ours,
					'from'   => $current,
					'to'     => $new,
					'action' => 'skip_existing',
				);
				continue;
			}

			$changes[] = array(
				'field'  => $ours,
				'from'   => $current,
				'to'     => $new,
				'action' => 'write',
			);
		}

		// "Index anyway" is a second target from the same Yoast key, so it does
		// not fit the one-to-one map above.
		if ( '2' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			$current = (string) get_post_meta( $post_id, '_lynbro_seo_index', true );
			if ( '1' !== $current ) {
				$changes[] = array(
					'field'  => '_lynbro_seo_index',
					'from'   => $current,
					'to'     => '1',
					'action' => 'write',
				);
			}
		}

		// Primary terms: the taxonomy list is per site, so it is discovered
		// rather than mapped.
		foreach ( self::primary_term_keys( $post_id ) as $theirs => $ours ) {
			$value = get_post_meta( $post_id, $theirs, true );
			if ( '' === (string) $value ) {
				continue;
			}
			$current = (string) get_post_meta( $post_id, $ours, true );
			if ( $current === (string) $value ) {
				continue;
			}
			$changes[] = array(
				'field'  => $ours,
				'from'   => $current,
				'to'     => (string) $value,
				'action' => ( '' === $current || $overwrite ) ? 'write' : 'skip_existing',
			);
		}

		return $changes;
	}

	/**
	 * `_yoast_wpseo_primary_<tax>` keys present on a post.
	 *
	 * @param int $post_id Post.
	 * @return array<string,string>
	 */
	private static function primary_term_keys( $post_id ) {
		$out  = array();
		$meta = get_post_meta( $post_id );
		if ( ! is_array( $meta ) ) {
			return $out;
		}
		foreach ( array_keys( $meta ) as $key ) {
			if ( 0 === strpos( (string) $key, '_yoast_wpseo_primary_' ) ) {
				$out[ $key ] = '_lynbro_seo_primary_' . substr( (string) $key, 21 );
			}
		}
		return $out;
	}

	/**
	 * Convert one Yoast value into ours.
	 *
	 * @param string $key   Yoast meta key.
	 * @param string $value Yoast value.
	 * @return string|null Null when the value means "no opinion".
	 */
	public static function translate_meta( $key, $value ) {
		if ( '_yoast_wpseo_meta-robots-noindex' === $key ) {
			// 1 = noindex, 2 = index anyway, 0/'' = follow the site rules.
			if ( '1' === $value ) {
				return '1';
			}
			return null;
		}
		if ( '_yoast_wpseo_meta-robots-nofollow' === $key ) {
			return '1' === $value ? '1' : null;
		}
		return $value;
	}

	/* ---------------------------------------------------------------------
	 * Step 5 — run it
	 * ------------------------------------------------------------------ */

	/**
	 * Import.
	 *
	 * @param array<string,mixed> $args {
	 *     @type string $mode      'dry', 'pilot' or 'run'.
	 *     @type int    $limit     Objects to touch in pilot mode.
	 *     @type int    $batch     Objects per batch in run mode.
	 *     @type bool   $overwrite Replace values we already wrote.
	 *     @type bool   $settings  Import the settings as well.
	 * }
	 * @return array<string,mixed> Report.
	 */
	public static function run( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'mode'      => 'dry',
				'limit'     => 2,
				'batch'     => 200,
				'overwrite' => false,
				'settings'  => true,
			)
		);

		$dry   = 'dry' === $args['mode'];
		$limit = 'pilot' === $args['mode'] ? max( 1, (int) $args['limit'] ) : 0;

		$report = array(
			'mode'           => (string) $args['mode'],
			'started'        => time(),
			'posts_seen'     => 0,
			'posts_changed'  => 0,
			'fields_written' => 0,
			'fields_skipped' => 0,
			'terms_changed'  => 0,
			'settings_keys'  => array(),
			'examples'       => array(),
			'touched'        => array(),
			'errors'         => array(),
		);

		if ( ! $dry ) {
			$check = self::verify_backup();
			if ( empty( $check['ok'] ) ) {
				self::backup();
			}
		}

		// Settings first: they are one row, and having them in place makes the
		// post rows meaningful when someone spot-checks mid-run.
		if ( $args['settings'] ) {
			$plan                    = self::plan_settings();
			$report['settings_keys'] = array_keys( $plan );
			if ( ! $dry && $plan ) {
				Lynbro_SEO_Settings::update( $plan );
			}
		}

		$after   = 0;
		$batch   = max( 1, (int) $args['batch'] );
		$journal = array();

		while ( true ) {
			$take = $limit > 0 ? min( $batch, $limit - $report['posts_seen'] ) : $batch;
			if ( $take < 1 ) {
				break;
			}

			$ids = self::post_ids( $after, $take );
			if ( empty( $ids ) ) {
				break;
			}

			foreach ( $ids as $post_id ) {
				$after = max( $after, (int) $post_id );
				++$report['posts_seen'];

				$changes = self::plan_post( (int) $post_id, (bool) $args['overwrite'] );
				if ( empty( $changes ) ) {
					continue;
				}

				$wrote = false;
				foreach ( $changes as $change ) {
					if ( 'write' !== $change['action'] ) {
						++$report['fields_skipped'];
						continue;
					}
					if ( ! $dry ) {
						update_post_meta( (int) $post_id, $change['field'], $change['to'] );
						if ( '' !== $change['from'] ) {
							$journal[ (int) $post_id ][ $change['field'] ] = $change['from'];
						} else {
							$journal[ (int) $post_id ][ $change['field'] ] = null;
						}
					}
					++$report['fields_written'];
					$wrote = true;
				}

				if ( $wrote ) {
					++$report['posts_changed'];
					if ( count( $report['examples'] ) < 5 ) {
						$report['examples'][] = array(
							'post_id' => (int) $post_id,
							'title'   => get_the_title( (int) $post_id ),
							'changes' => $changes,
						);
					}
				}
			}

			if ( $limit > 0 && $report['posts_seen'] >= $limit ) {
				break;
			}

			// Long runs on a shared host: let the object cache go before the
			// memory does. 17 809 rows is where this stops being theoretical.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		$report['terms_changed'] = self::import_terms( $dry );

		if ( ! $dry ) {
			$report['touched'] = array_keys( $journal );
			self::remember_run( $report, $journal );
		}

		$report['finished'] = time();

		return $report;
	}

	/**
	 * Term settings, from Yoast's single option row.
	 *
	 * @param bool $dry Do not write.
	 * @return int Terms changed.
	 */
	private static function import_terms( $dry ) {
		$data = get_option( 'wpseo_taxonomy_meta', array() );
		if ( ! is_array( $data ) ) {
			return 0;
		}

		$map = array(
			'wpseo_title'     => '_lynbro_seo_title',
			'wpseo_desc'      => '_lynbro_seo_desc',
			'wpseo_canonical' => '_lynbro_seo_canonical',
			'wpseo_focuskw'   => '_lynbro_seo_focus_kw',
		);

		$changed = 0;
		foreach ( $data as $taxonomy => $terms ) {
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term_id => $fields ) {
				if ( ! is_array( $fields ) ) {
					continue;
				}
				$term_id = (int) $term_id;
				$touched = false;

				foreach ( $map as $theirs => $ours ) {
					if ( empty( $fields[ $theirs ] ) ) {
						continue;
					}
					$current = get_term_meta( $term_id, $ours, true );
					if ( '' !== (string) $current ) {
						continue;
					}
					if ( ! $dry ) {
						update_term_meta( $term_id, $ours, (string) $fields[ $theirs ] );
					}
					$touched = true;
				}

				if ( isset( $fields['wpseo_noindex'] ) && 'noindex' === $fields['wpseo_noindex'] ) {
					if ( ! (string) get_term_meta( $term_id, '_lynbro_seo_noindex', true ) ) {
						if ( ! $dry ) {
							update_term_meta( $term_id, '_lynbro_seo_noindex', '1' );
						}
						$touched = true;
					}
				}

				if ( $touched ) {
					++$changed;
				}
			}
			unset( $taxonomy );
		}

		return $changed;
	}

	/**
	 * Record what a run did, so it can be undone and so the screen can show it.
	 *
	 * @param array<string,mixed>             $report  Run report.
	 * @param array<int,array<string,?string>> $journal Post id => field => previous value.
	 * @return void
	 */
	private static function remember_run( $report, $journal ) {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		$previous = isset( $state['journal'] ) && is_array( $state['journal'] ) ? $state['journal'] : array();
		foreach ( $journal as $post_id => $fields ) {
			foreach ( $fields as $field => $was ) {
				// Keep the OLDEST value: two runs must still undo to the state
				// before the first one.
				if ( ! isset( $previous[ $post_id ][ $field ] ) ) {
					$previous[ $post_id ][ $field ] = $was;
				}
			}
		}

		$state['last_run'] = array(
			'mode'           => $report['mode'],
			'finished'       => time(),
			'posts_changed'  => $report['posts_changed'],
			'fields_written' => $report['fields_written'],
			'terms_changed'  => $report['terms_changed'],
		);
		$state['journal']  = $previous;

		update_option( self::STATE_OPTION, $state, false );
	}

	/* ---------------------------------------------------------------------
	 * Step 6 — undo
	 * ------------------------------------------------------------------ */

	/**
	 * Put everything back.
	 *
	 * @return array<string,mixed> Report.
	 */
	public static function rollback() {
		$state  = get_option( self::STATE_OPTION, array() );
		$backup = get_option( self::BACKUP_OPTION, array() );

		$report = array(
			'fields_restored' => 0,
			'fields_deleted'  => 0,
			'settings'        => false,
		);

		if ( is_array( $state ) && ! empty( $state['journal'] ) && is_array( $state['journal'] ) ) {
			foreach ( $state['journal'] as $post_id => $fields ) {
				if ( ! is_array( $fields ) ) {
					continue;
				}
				foreach ( $fields as $field => $was ) {
					if ( null === $was || '' === $was ) {
						delete_post_meta( (int) $post_id, (string) $field );
						++$report['fields_deleted'];
						continue;
					}
					update_post_meta( (int) $post_id, (string) $field, $was );
					++$report['fields_restored'];
				}
			}
		}

		if ( is_array( $backup ) && array_key_exists( 'settings', $backup ) ) {
			update_option( LYNBRO_SEO_OPTION, $backup['settings'] );
			Lynbro_SEO_Settings::flush();
			$report['settings'] = true;
		}

		delete_option( self::STATE_OPTION );

		return $report;
	}

	/**
	 * Step 7 — check afterwards, with a different question than the one the
	 * import answered: how many posts now have our title, versus theirs.
	 *
	 * @return array<string,int>
	 */
	public static function verify() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$theirs     = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
				'_yoast_wpseo_title'
			)
		);
		$ours       = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
				'_lynbro_seo_title'
			)
		);
		$their_desc = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
				'_yoast_wpseo_metadesc'
			)
		);
		$our_desc   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
				'_lynbro_seo_desc'
			)
		);
		// phpcs:enable

		return array(
			'yoast_titles'  => $theirs,
			'lynbro_titles' => $ours,
			'yoast_descs'   => $their_desc,
			'lynbro_descs'  => $our_desc,
		);
	}
}
