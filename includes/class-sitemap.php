<?php
/**
 * sitemap.xml — an index plus one file per chunk.
 *
 * The single flat file the previous version produced was fine until it met a
 * real catalogue: one of our sites has 17 809 SEO meta rows, and a sitemap that
 * builds every URL in one request is a timeout waiting for a slow morning. So
 * `/sitemap.xml` is an index, and the URLs live in `/sitemap-post-1.xml` and
 * friends, a thousand at a time.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The sitemap.
 */
class Lynbro_SEO_Sitemap {

	/**
	 * URLs per chunk.
	 */
	const PER_PAGE = 1000;

	/**
	 * Up to this many posts of a type in one language are checked one by one
	 * before a chunk goes into the index (front pages and noindex do not count).
	 */
	const FEW = 20;

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'add_rewrite' ) );
		add_action( 'init', array( $this, 'repair_rewrite' ), 99 );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 1 );
		add_filter( 'redirect_canonical', array( $this, 'keep_the_url_as_asked' ), 10, 1 );
	}

	/**
	 * Route the index and the chunks.
	 *
	 * @return void
	 */
	public function add_rewrite() {
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?lynbro_sitemap=index', 'top' );
		// One chunk per language on a multilingual site: sitemap-page-1-da.xml.
		add_rewrite_rule( '^sitemap-([a-z0-9_\-]+)-(\d+)-([a-z]{2,3}(?:-[a-z0-9]{2,8})?)\.xml$', 'index.php?lynbro_sitemap=$matches[1]&lynbro_sitemap_page=$matches[2]&lynbro_sitemap_lang=$matches[3]', 'top' );
		add_rewrite_rule( '^sitemap-([a-z0-9_\-]+)-(\d+)\.xml$', 'index.php?lynbro_sitemap=$matches[1]&lynbro_sitemap_page=$matches[2]', 'top' );
		// The address search engines already know from the previous plugin.
		// Only ever claimed when no other SEO plugin is active, because the
		// whole front end stays switched off while one is.
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?lynbro_sitemap=moved', 'top' );
	}

	/**
	 * Put our routes back when the stored rules lost them.
	 *
	 * Rules are only saved when something flushes them. Deactivating another SEO
	 * plugin flushes them in a request where that plugin is still loaded — and
	 * while it is, this class is not constructed (see lynbro_seo_boot()), so the
	 * saved rules come out without /sitemap.xml, which then 301s to the core
	 * sitemap until someone saves Permalinks. Found by switching off All in One
	 * SEO on the test stand. One cheap array lookup per request; a flush only
	 * when the route is really missing, at most once an hour.
	 *
	 * @return void
	 */
	public function repair_rewrite() {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || isset( $rules['^sitemap\\.xml$'] ) || '' === (string) get_option( 'permalink_structure' ) ) {
			return;
		}
		if ( get_transient( 'lynbro_seo_rewrite_repaired' ) ) {
			return;
		}
		set_transient( 'lynbro_seo_rewrite_repaired', 1, HOUR_IN_SECONDS );
		flush_rewrite_rules( false );
	}

	/**
	 * Make the query vars readable.
	 *
	 * @param array<int,string> $vars Registered vars.
	 * @return array<int,string>
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'lynbro_sitemap';
		$vars[] = 'lynbro_sitemap_page';
		$vars[] = 'lynbro_sitemap_lang';
		return $vars;
	}

	/**
	 * Stop core from adding a trailing slash to our virtual .xml routes.
	 *
	 * `redirect_canonical()` sees /sitemap.xml as a URL that ought to end in a
	 * slash, sends a 301 to /sitemap.xml/, and the sitemap serves an empty body
	 * from then on. This is the same shape as the Login Guard lesson: when we
	 * define a URL, core is still willing to have an opinion about it.
	 *
	 * @param string|false $redirect_url Where core wants to send the visitor.
	 * @return string|false
	 */
	public function keep_the_url_as_asked( $redirect_url ) {
		if ( '' !== (string) get_query_var( 'lynbro_sitemap' ) ) {
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Render whichever sitemap was asked for.
	 *
	 * @return void
	 */
	public function maybe_render() {
		$what = (string) get_query_var( 'lynbro_sitemap' );
		if ( '' === $what ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		if ( 'moved' === $what ) {
			wp_safe_redirect( home_url( '/sitemap.xml' ), 301, 'Lynbro SEO' );
			exit;
		}

		if ( 'index' === $what ) {
			$this->render_index();
			exit;
		}

		$page = max( 1, (int) get_query_var( 'lynbro_sitemap_page' ) );
		$lang = (string) get_query_var( 'lynbro_sitemap_lang' );
		if ( '' !== $lang && ! isset( self::languages()[ $lang ] ) ) {
			$lang = '__none__'; // A language the site does not have: an empty, valid urlset.
		}
		$this->render_chunk( $what, $page, $lang );
		exit;
	}

	/**
	 * Post types worth listing.
	 *
	 * @return array<int,string>
	 */
	public static function included_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			if ( Lynbro_SEO_Robots::post_type_excluded( $type ) ) {
				continue;
			}
			$types[] = $type;
		}

		/**
		 * Filter the post types listed in the sitemap.
		 *
		 * @param array<int,string> $types Post type names.
		 */
		return (array) apply_filters( 'lynbro_seo_sitemap_post_types', $types );
	}

	/**
	 * Taxonomies worth listing: public ones, minus post formats and any the
	 * indexing rules keep out of search.
	 *
	 * @return array<int,string>
	 */
	public static function included_taxonomies() {
		$taxes = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
			if ( 'post_format' === $tax || Lynbro_SEO_Robots::taxonomy_excluded( $tax ) ) {
				continue;
			}
			$taxes[] = $tax;
		}

		/**
		 * Filter the taxonomies listed in the sitemap.
		 *
		 * @param array<int,string> $taxes Taxonomy names.
		 */
		return (array) apply_filters( 'lynbro_seo_sitemap_taxonomies', $taxes );
	}

	/**
	 * How many published, indexable posts of a type there are.
	 *
	 * @param string $type Post type.
	 * @return int
	 */
	private static function count_type( $type ) {
		$counts = wp_count_posts( $type );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * The site's languages, from whichever multilingual plugin provides them.
	 *
	 * The contract is a filter, never a class (as for the schema graph): Lynbro
	 * Translate answers it; with nothing answering, the site has one language
	 * and the sitemap is exactly what it always was.
	 *
	 * @return array<string,array<string,mixed>> Slug => { hreflang, home, default }.
	 */
	public static function languages() {
		/**
		 * The site's languages for the sitemap and llms.txt.
		 *
		 * @param array<string,array<string,mixed>> $languages Slug => { hreflang: string, home: string, default: bool }.
		 */
		$languages = (array) apply_filters( 'lynbro_seo_languages', array() );
		return count( $languages ) > 1 ? $languages : array();
	}

	/**
	 * The language versions of a post, term or the front page.
	 *
	 * @param WP_Post|WP_Term|string $object The object, or 'home'.
	 * @return array<string,string> hreflang => URL, x-default included when known.
	 */
	public static function alternates( $object ) {
		/**
		 * The hreflang alternates of an object in the sitemap.
		 *
		 * @param array<string,string>   $alternates hreflang => URL.
		 * @param WP_Post|WP_Term|string $object     Post, term or 'home'.
		 */
		$alternates = (array) apply_filters( 'lynbro_seo_alternates', array(), $object );
		return count( $alternates ) > 1 ? $alternates : array();
	}

	/**
	 * Published, indexable posts of a type in one language.
	 *
	 * @param string $type Post type.
	 * @param string $lang Language slug.
	 * @return int
	 */
	private static function count_type_in( $type, $lang ) {
		$query = new WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'lang'           => $lang,
				'posts_per_page' => self::FEW,
				'fields'         => 'ids',
				'has_password'   => false,
			)
		);
		$total = (int) $query->found_posts;
		if ( $total > count( $query->posts ) ) {
			return $total;
		}
		// A handful: count only what the chunk would list. A language whose only
		// page is its front page (listed with the first type) otherwise gets an
		// empty page chunk in the index, which Search Console reports as an error.
		$homes = self::front_page_urls();
		$count = 0;
		foreach ( $query->posts as $id ) {
			if ( get_post_meta( $id, Lynbro_SEO_Robots::META_NOINDEX, true ) ) {
				continue;
			}
			if ( in_array( untrailingslashit( (string) get_permalink( $id ) ), $homes, true ) ) {
				continue;
			}
			++$count;
		}
		return $count;
	}

	/**
	 * Front page addresses: the site's and every language root, without a trailing slash.
	 *
	 * @return string[]
	 */

	/**
	 * W3C datetime (UTC) for a MySQL GMT value. The GMT column carries no zone,
	 * so formatting it with the site zone would put the stamp off by the site offset.
	 *
	 * @param string $gmt MySQL datetime in GMT.
	 * @return string
	 */
	public static function lastmod( $gmt ) {
		$ts = '' === $gmt || '0000-00-00 00:00:00' === $gmt ? false : strtotime( $gmt . ' UTC' );
		return false === $ts ? '' : gmdate( 'c', $ts );
	}

	/**
	 * Last-modified stamp of the home page: the static front page when one is
	 * set, otherwise the newest published post.
	 *
	 * @return string
	 */
	private static function home_lastmod() {
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front > 0 ) {
			$page = get_post( $front );
			if ( $page && '' !== $page->post_modified_gmt ) {
				return self::lastmod( (string) $page->post_modified_gmt );
			}
		}
		return self::lastmod( (string) get_lastpostmodified( 'gmt', 'post' ) );
	}

	private static function front_page_urls() {
		$urls = array( untrailingslashit( home_url( '/' ) ) );
		foreach ( self::languages() as $language ) {
			if ( isset( $language['home'] ) ) {
				$urls[] = untrailingslashit( (string) $language['home'] );
			}
		}
		return $urls;
	}

	/**
	 * Print the xhtml:link alternates of one URL.
	 *
	 * @param array<string,string> $alternates hreflang => URL.
	 * @return void
	 */
	private static function print_alternates( $alternates ) {
		foreach ( $alternates as $hreflang => $url ) {
			echo '<xhtml:link rel="alternate" hreflang="' . esc_attr( $hreflang ) . '" href="' . esc_url( $url ) . '"/>';
		}
	}

	/**
	 * The index of chunks.
	 *
	 * @return void
	 */
	private function render_index() {
		$entries   = array();
		$languages = self::languages();

		if ( $languages ) {
			$entries = $this->language_index_entries( $languages );
		}

		foreach ( $languages ? array() : self::included_types() as $type ) {
			$total = self::count_type( $type );
			if ( $total < 1 ) {
				continue;
			}
			// The newest change of the type, so a crawler can skip chunks that did not move.
			$lastmod = (string) get_lastpostmodified( 'gmt', $type );
			$pages   = (int) ceil( $total / self::PER_PAGE );
			for ( $page = 1; $page <= $pages; $page++ ) {
				$entries[] = array( home_url( '/sitemap-' . $type . '-' . $page . '.xml' ), $lastmod );
			}
		}

		foreach ( $languages ? array() : self::included_taxonomies() as $tax ) {
			$total = (int) wp_count_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
				)
			);
			if ( $total < 1 ) {
				continue;
			}
			$pages = (int) ceil( $total / self::PER_PAGE );
			for ( $page = 1; $page <= $pages; $page++ ) {
				$entries[] = array( home_url( '/sitemap-tax-' . $tax . '-' . $page . '.xml' ), '' );
			}
		}

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $entries as $entry ) {
			echo '  <sitemap><loc>' . esc_url( $entry[0] ) . '</loc>';
			if ( '' !== $entry[1] ) {
				echo '<lastmod>' . esc_html( self::lastmod( (string) $entry[1] ) ) . '</lastmod>';
			}
			echo '</sitemap>' . "\n";
		}
		echo '</sitemapindex>' . "\n";
	}

	/**
	 * Index entries on a multilingual site: every type and taxonomy, per language.
	 *
	 * One file per language lets Search Console report each language on its own
	 * (best-choice.dk: da for Denmark, en for everybody, uk for Ukrainians).
	 *
	 * @param array<string,array<string,mixed>> $languages Site languages.
	 * @return array<int,array{0:string,1:string}>
	 */
	private function language_index_entries( $languages ) {
		$entries = array();
		foreach ( array_keys( $languages ) as $lang ) {
			$root_ok = ! isset( $languages[ $lang ]['home_indexable'] ) || false !== $languages[ $lang ]['home_indexable'];
			foreach ( self::included_types() as $type ) {
				$total = self::count_type_in( $type, $lang );
				// The first type's first chunk also carries the language's front page.
				if ( $total < 1 && ( ! $root_ok || ( self::included_types()[0] ?? '' ) !== $type ) ) {
					continue;
				}
				$lastmod = (string) get_lastpostmodified( 'gmt', $type );
				$pages   = max( 1, (int) ceil( $total / self::PER_PAGE ) );
				for ( $page = 1; $page <= $pages; $page++ ) {
					$entries[] = array( home_url( '/sitemap-' . $type . '-' . $page . '-' . $lang . '.xml' ), $lastmod );
				}
			}
			foreach ( self::included_taxonomies() as $tax ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $tax,
						'hide_empty' => true,
						'fields'     => 'count',
						'lang'       => $lang,
					)
				);
				$total = is_numeric( $terms ) ? (int) $terms : 0;
				$pages = (int) ceil( $total / self::PER_PAGE );
				for ( $page = 1; $page <= $pages; $page++ ) {
					$entries[] = array( home_url( '/sitemap-tax-' . $tax . '-' . $page . '-' . $lang . '.xml' ), '' );
				}
			}
		}
		return $entries;
	}

	/**
	 * One chunk of URLs.
	 *
	 * @param string $type Post type.
	 * @param int    $page 1-based chunk number.
	 * @param string $lang Language slug on a multilingual site, '' otherwise.
	 * @return void
	 */
	private function render_chunk( $type, $page, $lang = '' ) {
		if ( 0 === strpos( $type, 'tax-' ) ) {
			$this->render_terms( substr( $type, 4 ), $page, $lang );
			return;
		}

		$multilingual = '' !== $lang;

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' . ( $multilingual ? ' xmlns:xhtml="http://www.w3.org/1999/xhtml"' : '' ) . '>' . "\n";

		if ( ! in_array( $type, self::included_types(), true ) || '__none__' === $lang ) {
			echo '</urlset>' . "\n";
			return;
		}

		// Every language's front page is listed once, as the front page, at the
		// top of the first type's first chunk. A static front page (and its
		// translations, whose addresses are the language roots) would otherwise
		// come back as an ordinary page in another file.
		$printed = self::front_page_urls();

		// The front page belongs at the top of the first chunk of the first type.
		// A language whose root only redirects (Lynbro Translate: a blog kept in
		// one language, /da/ → /) lists its pages but not that root.
		$languages = self::languages();
		$root_ok   = ! $multilingual || ! isset( $languages[ $lang ]['home_indexable'] ) || false !== $languages[ $lang ]['home_indexable'];
		if ( 1 === $page && $root_ok && ( self::included_types()[0] ?? '' ) === $type ) {
			$home      = $multilingual && isset( $languages[ $lang ]['home'] ) ? (string) $languages[ $lang ]['home'] : home_url( '/' );
			echo '  <url><loc>' . esc_url( $home ) . '</loc>';
			$home_mod = self::home_lastmod();
			if ( '' !== $home_mod ) {
				echo '<lastmod>' . esc_html( $home_mod ) . '</lastmod>';
			}
			if ( $multilingual ) {
				self::print_alternates( self::alternates( 'home' ) );
			}
			echo '</url>' . "\n";
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => 'publish',
			'posts_per_page' => self::PER_PAGE,
			'offset'         => ( $page - 1 ) * self::PER_PAGE,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'has_password'   => false,
		);
		if ( $multilingual ) {
			$args['lang']             = $lang;
			$args['suppress_filters'] = false;
		} else {
			// Polylang narrows every query to the default language unless told
			// otherwise; '' = all languages (ignored without Polylang).
			$args['lang'] = '';
		}
		$posts = get_posts( $args );

		// Featured images: one query for all of them instead of one per post.
		$thumbs = array();
		foreach ( $posts as $post ) {
			$thumb = (int) get_post_thumbnail_id( $post );
			if ( $thumb > 0 ) {
				$thumbs[ $post->ID ] = $thumb;
			}
		}
		if ( $thumbs ) {
			_prime_post_caches( array_values( array_unique( $thumbs ) ), false, true );
		}

		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, Lynbro_SEO_Robots::META_NOINDEX, true ) ) {
				continue;
			}
			$loc = (string) get_permalink( $post );
			if ( in_array( untrailingslashit( $loc ), $printed, true ) ) {
				continue; // A front page: listed as the front page already.
			}
			echo '  <url>';
			echo '<loc>' . esc_url( $loc ) . '</loc>';
			echo '<lastmod>' . esc_html( self::lastmod( (string) $post->post_modified_gmt ) ) . '</lastmod>';
			if ( isset( $thumbs[ $post->ID ] ) ) {
				$image = (string) wp_get_attachment_image_url( $thumbs[ $post->ID ], 'full' );
				if ( '' !== $image ) {
					echo '<image:image><image:loc>' . esc_url( $image ) . '</image:loc></image:image>';
				}
			}
			if ( $multilingual ) {
				self::print_alternates( self::alternates( $post ) );
			}
			echo '</url>' . "\n";
		}

		echo '</urlset>' . "\n";
	}

	/**
	 * One chunk of category, tag or custom taxonomy archives.
	 *
	 * Empty terms are left out (an archive with nothing in it is a thin page),
	 * and so is every term the owner marked noindex in its edit screen.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $page     1-based chunk number.
	 * @param string $lang     Language slug on a multilingual site, '' otherwise.
	 * @return void
	 */
	private function render_terms( $taxonomy, $page, $lang = '' ) {
		$multilingual = '' !== $lang;
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $multilingual ? ' xmlns:xhtml="http://www.w3.org/1999/xhtml"' : '' ) . '>' . "\n";

		if ( in_array( $taxonomy, self::included_taxonomies(), true ) && '__none__' !== $lang ) {
			$args = array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => self::PER_PAGE,
				'offset'     => ( $page - 1 ) * self::PER_PAGE,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			);
			$args['lang'] = $multilingual ? $lang : '';
			$terms        = get_terms( $args );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( get_term_meta( $term->term_id, Lynbro_SEO_Robots::META_NOINDEX, true ) ) {
					continue;
				}
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				echo '  <url><loc>' . esc_url( $link ) . '</loc>';
				if ( $multilingual ) {
					self::print_alternates( self::alternates( $term ) );
				}
				echo '</url>' . "\n";
			}
		}

		echo '</urlset>' . "\n";
	}
}
