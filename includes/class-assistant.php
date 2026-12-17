<?php
/**
 * The assistant: looks at the site, proposes a configuration, explains every
 * line of it, applies what the owner accepts, and can take it all back.
 *
 * The shape is deliberate. "An AI that configures the plugin for you" is only
 * a good idea if it cannot silently decide anything: promise 5 of the suite is
 * that every automatic decision is explained and reversible. So the assistant
 * never writes on its own — it produces proposals with reasons, the owner ticks
 * the ones they want, and an undo journal records what was replaced.
 *
 * It also works without a key. The structural half — which archives are
 * duplicates, which builder post types have no business in Google, whether the
 * organisation is described at all — is arithmetic, not language, and asking a
 * model to do arithmetic costs money for a worse answer.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Proposals, their reasons, and the undo journal.
 */
class Lynbro_SEO_Assistant {

	/**
	 * Where pending proposals live.
	 */
	const PROPOSALS_OPTION = 'lynbro_seo_proposals';

	/**
	 * Where applied proposals are recorded, so they can be undone.
	 */
	const JOURNAL_OPTION = 'lynbro_seo_assistant_journal';

	/**
	 * Post types a page builder creates that are never search results.
	 *
	 * Every one of these was found on our own sites; the list is a starting
	 * suggestion, never an automatic action.
	 *
	 * @var array<int,string>
	 */
	private static $builder_types = array( 'elementor_library', 'e-landing-page', 'porto_builder', 'blocks', 'reviews', 'wpforms', 'brizy_template', 'fusion_template', 'ct_template', 'jet-engine', 'wp_block' );

	/* ---------------------------------------------------------------------
	 * Look
	 * ------------------------------------------------------------------ */

	/**
	 * Everything worth proposing, without calling anything external.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function inspect() {
		$settings  = Lynbro_SEO_Settings::all();
		$proposals = array();

		// 1. Who publishes this site. Used on 7 of our 7 sites and the single
		// most common thing to be missing.
		if ( '' === trim( (string) $settings['org_name'] ) ) {
			$proposals[] = self::proposal(
				'setting:org_name',
				'',
				Lynbro_SEO_Settings::bloginfo( 'name' ),
				__( 'Nothing identifies the publisher, so search engines see pages with no owner. The site title is the safe first answer.', 'lynbro-seo-schema' ),
				'organization'
			);
		}

		if ( '' === trim( (string) $settings['org_logo'] ) && ! (int) $settings['org_logo_id'] ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id ) {
				$proposals[] = self::proposal(
					'setting:org_logo_id',
					'',
					(string) $logo_id,
					__( 'The theme already has a site logo. Naming it in the Organization data is what puts a logo next to the site in search results.', 'lynbro-seo-schema' ),
					'organization'
				);
			}
		}

		if ( '' === trim( (string) $settings['site_desc'] ) && '' === trim( (string) get_bloginfo( 'description' ) ) ) {
			$proposals[] = self::proposal(
				'setting:site_desc',
				'',
				'',
				__( 'The front page has no description of its own and the tagline is empty, so the snippet is whatever Google picks from the page.', 'lynbro-seo-schema' ),
				'content',
				true
			);
		}

		// 2. Archives that are duplicates of something else.
		$rules = is_array( $settings['noindex'] ) ? $settings['noindex'] : array();

		if ( empty( $rules['author'] ) && count_users()['total_users'] <= 1 ) {
			$proposals[] = self::proposal(
				'rule:author',
				'',
				'1',
				__( 'One author writes everything here, so the author archive repeats the blog page word for word.', 'lynbro-seo-schema' ),
				'indexing'
			);
		}

		if ( empty( $rules['date'] ) ) {
			$proposals[] = self::proposal(
				'rule:date',
				'',
				'1',
				__( 'Date archives list the same posts again, ordered by month. They compete with the posts themselves.', 'lynbro-seo-schema' ),
				'indexing'
			);
		}

		if ( taxonomy_exists( 'post_format' ) && empty( $rules['tax:post_format'] ) ) {
			$proposals[] = self::proposal(
				'rule:tax:post_format',
				'',
				'1',
				__( 'The post-format archive is a theme detail, not a page anyone searches for.', 'lynbro-seo-schema' ),
				'indexing'
			);
		}

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( ! in_array( $type->name, self::$builder_types, true ) ) {
				continue;
			}
			if ( ! empty( $rules[ 'post_type:' . $type->name ] ) ) {
				continue;
			}
			$proposals[] = self::proposal(
				'rule:post_type:' . $type->name,
				'',
				'1',
				sprintf(
					/* translators: %s: post type name, e.g. elementor_library. */
					__( '“%s” holds building blocks for the page builder. Those URLs render without a theme and should not be indexed.', 'lynbro-seo-schema' ),
					$type->name
				),
				'indexing'
			);
		}

		// 3. Pages with no description, which is where a model actually helps.
		$missing = self::posts_missing_description( 50 );
		if ( $missing ) {
			$proposals[] = self::proposal(
				'scan:descriptions',
				'',
				(string) count( $missing ),
				sprintf(
					/* translators: %d: number of published pages. */
					_n(
						'%d published page has no description of its own, so its snippet is guesswork.',
						'%d published pages have no description of their own, so their snippets are guesswork.',
						count( $missing ),
						'lynbro-seo-schema'
					),
					count( $missing )
				),
				'content',
				true
			);
		}

		return $proposals;
	}

	/**
	 * Published posts with no description from any source.
	 *
	 * @param int $limit How many to return.
	 * @return array<int,int> Post ids.
	 */
	public static function posts_missing_description( $limit = 50 ) {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, self::$builder_types, true ) || 'attachment' === $type->name ) {
				continue;
			}
			if ( Lynbro_SEO_Robots::post_type_excluded( $type->name ) ) {
				continue;
			}
			$types[] = $type->name;
		}
		if ( ! $types ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => (int) $limit,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => '_lynbro_seo_desc',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_lynbro_seo_desc',
						'value'   => '',
						'compare' => '=',
					),
				),
			)
		);

		$out = array();
		foreach ( (array) $posts as $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			if ( '' !== trim( (string) $post->post_excerpt ) ) {
				continue;
			}
			$out[] = (int) $post_id;
		}

		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Ask
	 * ------------------------------------------------------------------ */

	/**
	 * Have the model write descriptions for pages that have none.
	 *
	 * One request per batch of pages, not one per page: the cost of this
	 * feature should be a number the owner can predict before pressing the
	 * button, and it is shown to them beforehand.
	 *
	 * @param array<int,int> $post_ids Posts to describe.
	 * @return array<int,array<string,mixed>>|WP_Error Proposals.
	 */
	public static function draft_descriptions( $post_ids ) {
		$post_ids = array_slice( array_map( 'intval', (array) $post_ids ), 0, 20 );
		if ( empty( $post_ids ) ) {
			return array();
		}

		$pages = array();
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$body    = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
			$body    = preg_replace( '/\s+/u', ' ', $body );
			$pages[] = array(
				'id'      => $post_id,
				'title'   => get_the_title( $post ),
				'url'     => (string) get_permalink( $post ),
				'excerpt' => trim( mb_substr( (string) $body, 0, 1200 ) ),
			);
		}

		if ( empty( $pages ) ) {
			return array();
		}

		$locale = get_locale();
		$system = 'You write meta descriptions for a website. For each page, write one sentence of 120-155 characters that says what the visitor will find there. '
			. 'Write in the language of the page content. Never invent facts, prices, opening hours or claims that are not in the text you are given. '
			. 'No quotation marks, no ellipsis, no brand slogans. '
			. 'Answer as JSON: {"descriptions":[{"id":123,"text":"..."}]}';

		$user = 'Site language: ' . $locale . "\n"
			. 'Site name: ' . Lynbro_SEO_Settings::bloginfo( 'name' ) . "\n\n"
			. 'Pages:' . "\n" . wp_json_encode( $pages );

		$answer = Lynbro_SEO_AI::ask_json( $system, $user, array( 'max_tokens' => 2000 ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$items = isset( $answer['descriptions'] ) && is_array( $answer['descriptions'] ) ? $answer['descriptions'] : array();
		$out   = array();

		foreach ( $items as $item ) {
			$post_id = isset( $item['id'] ) ? (int) $item['id'] : 0;
			$text    = isset( $item['text'] ) ? sanitize_text_field( (string) $item['text'] ) : '';
			if ( ! $post_id || '' === $text || ! in_array( $post_id, $post_ids, true ) ) {
				continue;
			}
			$out[] = self::proposal(
				'post:' . $post_id . ':_lynbro_seo_desc',
				(string) get_post_meta( $post_id, '_lynbro_seo_desc', true ),
				$text,
				sprintf(
					/* translators: %s: page title. */
					__( 'Written from the text of “%s”, which had no description.', 'lynbro-seo-schema' ),
					get_the_title( $post_id )
				),
				'content'
			);
		}

		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Apply, and undo
	 * ------------------------------------------------------------------ */

	/**
	 * One proposal, in the shape everything else expects.
	 *
	 * @param string $target  What it changes.
	 * @param string $from    Current value.
	 * @param string $to      Proposed value.
	 * @param string $reason  Why — shown to the owner, always.
	 * @param string $group   Grouping for the screen.
	 * @param bool   $needs_ai Whether acting on it requires the model.
	 * @return array<string,mixed>
	 */
	private static function proposal( $target, $from, $to, $reason, $group, $needs_ai = false ) {
		return array(
			'target'   => $target,
			'from'     => $from,
			'to'       => $to,
			'reason'   => $reason,
			'group'    => $group,
			'needs_ai' => (bool) $needs_ai,
		);
	}

	/**
	 * Keep proposals for the screen to render.
	 *
	 * @param array<int,array<string,mixed>> $proposals Proposals.
	 * @return void
	 */
	public static function store( $proposals ) {
		update_option(
			self::PROPOSALS_OPTION,
			array(
				'created' => time(),
				'items'   => array_values( $proposals ),
			),
			false
		);
	}

	/**
	 * What is waiting to be decided.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function pending() {
		$stored = get_option( self::PROPOSALS_OPTION, array() );
		if ( ! is_array( $stored ) || empty( $stored['items'] ) || ! is_array( $stored['items'] ) ) {
			return array();
		}
		return $stored['items'];
	}

	/**
	 * Apply the chosen proposals.
	 *
	 * @param array<int,string> $targets Targets the owner ticked.
	 * @return array<string,mixed> Report.
	 */
	public static function apply( $targets ) {
		$targets  = array_map( 'strval', (array) $targets );
		$pending  = self::pending();
		$journal  = get_option( self::JOURNAL_OPTION, array() );
		$journal  = is_array( $journal ) ? $journal : array();
		$applied  = 0;
		$settings = array();
		$rules    = Lynbro_SEO_Settings::get( 'noindex', array() );
		$rules    = is_array( $rules ) ? $rules : array();

		foreach ( $pending as $proposal ) {
			$target = (string) $proposal['target'];
			if ( ! in_array( $target, $targets, true ) ) {
				continue;
			}
			if ( 0 === strpos( $target, 'scan:' ) ) {
				continue;
			}

			$parts = explode( ':', $target );

			if ( 'setting' === $parts[0] && isset( $parts[1] ) ) {
				$key              = Lynbro_SEO_Settings::clean_rule_key( $parts[1] );
				$journal[]        = array(
					'target' => $target,
					'from'   => (string) $proposal['from'],
					'time'   => time(),
				);
				$settings[ $key ] = in_array( $key, array( 'org_logo_id', 'default_og_id' ), true ) ? (int) $proposal['to'] : (string) $proposal['to'];
				++$applied;
				continue;
			}

			if ( 'rule' === $parts[0] ) {
				$key           = implode( ':', array_slice( $parts, 1 ) );
				$journal[]     = array(
					'target' => $target,
					'from'   => '',
					'time'   => time(),
				);
				$rules[ $key ] = 1;
				++$applied;
				continue;
			}

			if ( 'post' === $parts[0] && isset( $parts[1], $parts[2] ) ) {
				$post_id = (int) $parts[1];
				$field   = '_lynbro_seo_' . preg_replace( '/^_lynbro_seo_/', '', $parts[2] );
				if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
					continue;
				}
				$journal[] = array(
					'target' => $target,
					'from'   => (string) get_post_meta( $post_id, $field, true ),
					'time'   => time(),
				);
				update_post_meta( $post_id, $field, sanitize_text_field( (string) $proposal['to'] ) );
				++$applied;
			}
		}

		if ( $settings ) {
			Lynbro_SEO_Settings::update( $settings );
		}
		if ( $applied ) {
			Lynbro_SEO_Settings::update( array( 'noindex' => $rules ) );
			update_option( self::JOURNAL_OPTION, $journal, false );
		}

		// Whatever was not chosen is a decision too — clear the list rather
		// than nagging with it again on the next page load.
		delete_option( self::PROPOSALS_OPTION );

		return array( 'applied' => $applied );
	}

	/**
	 * Undo everything the assistant ever applied.
	 *
	 * @return array<string,mixed> Report.
	 */
	public static function revert() {
		$journal = get_option( self::JOURNAL_OPTION, array() );
		if ( ! is_array( $journal ) ) {
			return array( 'reverted' => 0 );
		}

		$settings = array();
		$rules    = Lynbro_SEO_Settings::get( 'noindex', array() );
		$rules    = is_array( $rules ) ? $rules : array();
		$count    = 0;

		// Newest first, so an option changed twice lands on its oldest value.
		foreach ( array_reverse( $journal ) as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['target'] ) ) {
				continue;
			}
			$parts = explode( ':', (string) $entry['target'] );

			if ( 'setting' === $parts[0] && isset( $parts[1] ) ) {
				$settings[ Lynbro_SEO_Settings::clean_rule_key( $parts[1] ) ] = (string) $entry['from'];
				++$count;
				continue;
			}
			if ( 'rule' === $parts[0] ) {
				unset( $rules[ implode( ':', array_slice( $parts, 1 ) ) ] );
				++$count;
				continue;
			}
			if ( 'post' === $parts[0] && isset( $parts[1], $parts[2] ) ) {
				$post_id = (int) $parts[1];
				$field   = '_lynbro_seo_' . preg_replace( '/^_lynbro_seo_/', '', $parts[2] );
				if ( '' === (string) $entry['from'] ) {
					delete_post_meta( $post_id, $field );
				} else {
					update_post_meta( $post_id, $field, (string) $entry['from'] );
				}
				++$count;
			}
		}

		if ( $settings ) {
			Lynbro_SEO_Settings::update( $settings );
		}
		Lynbro_SEO_Settings::update( array( 'noindex' => $rules ) );
		delete_option( self::JOURNAL_OPTION );

		return array( 'reverted' => $count );
	}
}
