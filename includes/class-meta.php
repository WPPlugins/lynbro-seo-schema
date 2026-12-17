<?php
/**
 * Everything that goes in <head>: title, description, canonical, robots,
 * OpenGraph and Twitter cards.
 *
 * Resolution is always the same three steps — what the owner typed on this one
 * object, then the template for this kind of object, then a sensible fallback.
 * Yoast works the same way, which is what makes an import possible at all: the
 * 17 809 rows on one of our sites are step one, and the templates in
 * `wpseo_titles` are step two.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The <head> output.
 */
class Lynbro_SEO_Meta {

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );
		add_action( 'wp_head', array( $this, 'output' ), 2 );

		// WordPress prints its own canonical; ours knows about the overrides.
		remove_action( 'wp_head', 'rel_canonical' );
	}

	/**
	 * Replace the document title.
	 *
	 * @param string $title Title so far.
	 * @return string
	 */
	public function filter_title( $title ) {
		$ours = self::title_for();
		// Core prints what pre_get_document_title returns as it is, so it has to
		// be escaped here ("Fliser & klinker" → &amp;; existing entities kept).
		return '' !== $ours ? esc_html( $ours ) : $title;
	}

	/**
	 * Feed our decision into core's robots filter as well, so a theme or plugin
	 * reading `wp_robots` sees the same answer as the tag we print.
	 *
	 * @param array<string,mixed> $robots Core's directives.
	 * @return array<string,mixed>
	 */
	public function filter_robots( $robots ) {
		$directives = explode( ', ', Lynbro_SEO_Robots::directives() );
		$out        = array();
		foreach ( $directives as $directive ) {
			if ( false !== strpos( $directive, ':' ) ) {
				list( $key, $value ) = explode( ':', $directive, 2 );
				$out[ $key ]         = $value;
				continue;
			}
			$out[ $directive ] = true;
		}
		unset( $robots );
		return $out;
	}

	/**
	 * Print the head block.
	 *
	 * @return void
	 */
	public function output() {
		$context   = Lynbro_SEO_Context::current();
		$title     = self::title_for( $context );
		$desc      = self::description_for( $context );
		$canonical = self::canonical_for( $context );
		$image     = self::image_for( $context );
		$settings  = Lynbro_SEO_Settings::all();

		/**
		 * Whether to mark the head block with an HTML comment. Off by default: a
		 * plugin name and version in every page's source is a footprint for
		 * scrapers and vulnerability scanners and tells search engines nothing.
		 *
		 * @param bool $sign True prints <!-- Lynbro SEO Schema --> … <!-- /Lynbro SEO Schema -->.
		 */
		$sign = (bool) apply_filters( 'lynbro_seo_signature', false );
		if ( $sign ) {
			echo "\n<!-- Lynbro SEO Schema -->\n";
		}

		if ( '' !== $desc ) {
			printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $desc ) );
		}
		if ( '' !== $canonical ) {
			printf( "<link rel=\"canonical\" href=\"%s\" />\n", esc_url( $canonical ) );
		}

		// OpenGraph.
		printf( "<meta property=\"og:type\" content=\"%s\" />\n", esc_attr( self::og_type( $context ) ) );
		printf( "<meta property=\"og:title\" content=\"%s\" />\n", esc_attr( self::social_title( $context, $title ) ) );
		$og_desc = self::social_description( $context, $desc );
		if ( '' !== $og_desc ) {
			printf( "<meta property=\"og:description\" content=\"%s\" />\n", esc_attr( $og_desc ) );
		}
		if ( '' !== $canonical ) {
			printf( "<meta property=\"og:url\" content=\"%s\" />\n", esc_url( $canonical ) );
		}
		printf( "<meta property=\"og:site_name\" content=\"%s\" />\n", esc_attr( Lynbro_SEO_Settings::bloginfo( 'name' ) ) );
		$og_locale = self::og_locale( self::page_locale() );
		printf( "<meta property=\"og:locale\" content=\"%s\" />\n", esc_attr( $og_locale ) );
		foreach ( self::og_locale_alternates( $og_locale, $context ) as $alternate ) {
			printf( "<meta property=\"og:locale:alternate\" content=\"%s\" />\n", esc_attr( $alternate ) );
		}
		if ( '' !== $image ) {
			printf( "<meta property=\"og:image\" content=\"%s\" />\n", esc_url( $image ) );
		}
		if ( 'singular' === $context->type && $context->post instanceof WP_Post && 'post' === $context->post_type ) {
			printf( "<meta property=\"article:published_time\" content=\"%s\" />\n", esc_attr( mysql2date( 'c', $context->post->post_date_gmt, false ) ) );
			printf( "<meta property=\"article:modified_time\" content=\"%s\" />\n", esc_attr( mysql2date( 'c', $context->post->post_modified_gmt, false ) ) );
		}

		// Twitter.
		echo "<meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
		printf( "<meta name=\"twitter:title\" content=\"%s\" />\n", esc_attr( self::social_title( $context, $title ) ) );
		if ( '' !== $og_desc ) {
			printf( "<meta name=\"twitter:description\" content=\"%s\" />\n", esc_attr( $og_desc ) );
		}
		if ( '' !== $image ) {
			printf( "<meta name=\"twitter:image\" content=\"%s\" />\n", esc_url( $image ) );
		}
		if ( '' !== (string) $settings['twitter_handle'] ) {
			printf( "<meta name=\"twitter:site\" content=\"@%s\" />\n", esc_attr( ltrim( (string) $settings['twitter_handle'], '@' ) ) );
		}

		// Webmaster verification, built and escaped in the verification class.
		echo Lynbro_SEO_Verification::meta_markup( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( $sign ) {
			echo "<!-- /Lynbro SEO Schema -->\n";
		}
	}

	/* ---------------------------------------------------------------------
	 * Resolution
	 * ------------------------------------------------------------------ */

	/**
	 * The title for a request.
	 *
	 * @param Lynbro_SEO_Context|null $context Request.
	 * @return string
	 */
	public static function title_for( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$custom = self::object_value( $context, 'title' );
		if ( '' !== $custom ) {
			return Lynbro_SEO_Vars::replace( $custom, $context );
		}

		$template = self::template( $context, 'title' );
		if ( '' === $template ) {
			$template = (string) Lynbro_SEO_Settings::get( 'site_title_tpl', '%%title%% %%sep%% %%sitename%%' );
		}

		$title = Lynbro_SEO_Vars::replace( $template, $context );

		/**
		 * Filter the resolved title.
		 *
		 * @param string             $title   Resolved title.
		 * @param Lynbro_SEO_Context $context The request.
		 */
		return (string) apply_filters( 'lynbro_seo_title', $title, $context );
	}

	/**
	 * The meta description for a request.
	 *
	 * @param Lynbro_SEO_Context|null $context Request.
	 * @return string
	 */
	public static function description_for( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$desc = self::object_value( $context, 'desc' );

		if ( '' === $desc ) {
			$desc = self::template( $context, 'desc' );
		}

		if ( '' === $desc && ( 'front' === $context->type || 'home' === $context->type ) ) {
			// The front page may use the sentence the owner wrote about the
			// site — but only that one, never the tagline and never an
			// auto-summary. An invented meta description is the same first
			// paragraph Google would have taken anyway, except that it freezes
			// a bad snippet in place; where nothing is set, nothing is printed,
			// and the Overview screen says so.
			$desc = (string) Lynbro_SEO_Settings::get( 'site_desc', '' );
		}

		$desc = Lynbro_SEO_Vars::replace( $desc, $context );

		/**
		 * Filter the resolved meta description.
		 *
		 * @param string             $desc    Resolved description.
		 * @param Lynbro_SEO_Context $context The request.
		 */
		return (string) apply_filters( 'lynbro_seo_description', $desc, $context );
	}

	/**
	 * A summary of the page for a share preview.
	 *
	 * Social cards are the opposite case to the meta description: a link with
	 * no text under it looks broken, and nobody else is going to fill it in.
	 * So here we do summarise from the page.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return string
	 */
	private static function auto_summary( $context ) {
		if ( 'singular' === $context->type || 'front' === $context->type ) {
			// The excerpt, never the raw body: an FSE theme renders the page
			// from a template, so the post's own content is often a stub.
			$summary = Lynbro_SEO_Vars::replace( '%%excerpt%%', $context );
			if ( '' !== $summary ) {
				return $summary;
			}
		}

		if ( 'term' === $context->type && $context->term instanceof WP_Term ) {
			$term_desc = wp_strip_all_tags( (string) $context->term->description );
			if ( '' !== $term_desc ) {
				return trim( wp_html_excerpt( $term_desc, 155, '…' ) );
			}
		}

		if ( 'author' === $context->type && $context->author instanceof WP_User ) {
			$bio = wp_strip_all_tags( (string) $context->author->description );
			if ( '' !== $bio ) {
				return trim( wp_html_excerpt( $bio, 155, '…' ) );
			}
		}

		return '';
	}

	/**
	 * WordPress locales without a region (uk, ja, el …) → the ll_CC form
	 * OpenGraph requires; anything else keeps its region, '-' becomes '_'.
	 */
	const OG_REGIONS = array(
		'ar' => 'ar_AR',
		'az' => 'az_AZ',
		'ca' => 'ca_ES',
		'cs' => 'cs_CZ',
		'cy' => 'cy_GB',
		'da' => 'da_DK',
		'de' => 'de_DE',
		'el' => 'el_GR',
		'en' => 'en_US',
		'es' => 'es_ES',
		'et' => 'et_EE',
		'eu' => 'eu_ES',
		'fi' => 'fi_FI',
		'fr' => 'fr_FR',
		'gl' => 'gl_ES',
		'he' => 'he_IL',
		'hr' => 'hr_HR',
		'hu' => 'hu_HU',
		'hy' => 'hy_AM',
		'is' => 'is_IS',
		'it' => 'it_IT',
		'ja' => 'ja_JP',
		'ka' => 'ka_GE',
		'kk' => 'kk_KZ',
		'km' => 'km_KH',
		'ko' => 'ko_KR',
		'lt' => 'lt_LT',
		'lv' => 'lv_LV',
		'nb' => 'nb_NO',
		'nl' => 'nl_NL',
		'nn' => 'nn_NO',
		'pl' => 'pl_PL',
		'pt' => 'pt_PT',
		'ro' => 'ro_RO',
		'ru' => 'ru_RU',
		'sk' => 'sk_SK',
		'sl' => 'sl_SI',
		'sq' => 'sq_AL',
		'sr' => 'sr_RS',
		'sv' => 'sv_SE',
		'th' => 'th_TH',
		'tr' => 'tr_TR',
		'uk' => 'uk_UA',
		'vi' => 'vi_VN',
		'zh' => 'zh_CN',
	);

	/**
	 * The language of the page being viewed, as a WordPress locale or a BCP 47 tag.
	 *
	 * The site locale, unless a per-page language is set (lynbro-page-lang:
	 * post meta _lynbro_page_lang or its lynbro_page_lang filter), e.g. Danish
	 * legal pages on an English site.
	 *
	 * @since 1.6.6
	 * @return string da_DK, da-DK, uk …
	 */
	public static function page_locale() {
		$locale = (string) get_locale();
		if ( function_exists( 'lynbro_page_lang_current' ) ) {
			$page = (string) lynbro_page_lang_current();
			if ( '' !== $page ) {
				$locale = $page;
			}
		}
		/**
		 * Filter the language of the page being viewed.
		 *
		 * @param string $locale WordPress locale or BCP 47 tag.
		 */
		return (string) apply_filters( 'lynbro_seo_page_locale', $locale );
	}

	/**
	 * A WordPress locale or hreflang as an OpenGraph locale (ll_CC).
	 *
	 * @param string $locale uk, da_DK, de_DE_formal, en-GB …
	 * @return string
	 */
	public static function og_locale( $locale ) {
		$parts = explode( '_', str_replace( '-', '_', (string) $locale ) );
		$lang  = strtolower( $parts[0] );
		if ( isset( $parts[1] ) && preg_match( '/^[a-z]{2}$/i', $parts[1] ) ) {
			return $lang . '_' . strtoupper( $parts[1] );
		}
		$og = self::OG_REGIONS[ $lang ] ?? $lang;
		/**
		 * Filter the og:locale value.
		 *
		 * @param string $og     ll_CC.
		 * @param string $locale The WordPress locale it came from.
		 */
		return (string) apply_filters( 'lynbro_seo_og_locale', $og, $locale );
	}

	/**
	 * The page's other languages as og:locale:alternate values.
	 *
	 * With the request's context: only the languages this page really exists in, the same set as its hreflang
	 * links. A post without a translation, or the front of a one-language blog whose /da/ and /uk/ roots redirect to
	 * it (blog.best-choice.dk, 04.12), claims none. Without a context: every language of the site.
	 *
	 * @param string                  $current The page's og:locale.
	 * @param Lynbro_SEO_Context|null $context Request, or null for the site's languages.
	 * @return array<int,string>
	 */
	public static function og_locale_alternates( $current, $context = null ) {
		$out = array();
		if ( ! class_exists( 'Lynbro_SEO_Sitemap' ) ) {
			return $out;
		}
		$codes = array();
		if ( null === $context ) {
			foreach ( Lynbro_SEO_Sitemap::languages() as $language ) {
				$codes[] = isset( $language['hreflang'] ) ? (string) $language['hreflang'] : '';
			}
		} else {
			$object = null;
			if ( 'front' === $context->type ) {
				$object = 'home';
			} elseif ( in_array( $context->type, array( 'singular', 'home' ), true ) && $context->post instanceof WP_Post ) {
				$object = $context->post;
			} elseif ( 'term' === $context->type && $context->term instanceof WP_Term ) {
				$object = $context->term;
			}
			$codes = null === $object ? array() : array_keys( Lynbro_SEO_Sitemap::alternates( $object ) );
		}
		foreach ( $codes as $hreflang ) {
			$hreflang = (string) $hreflang;
			if ( '' === $hreflang || 'x-default' === $hreflang ) {
				continue;
			}
			$og = self::og_locale( $hreflang );
			if ( $og !== $current && ! in_array( $og, $out, true ) ) {
				$out[] = $og;
			}
		}
		return $out;
	}

	/**
	 * The canonical URL for a request.
	 *
	 * @param Lynbro_SEO_Context|null $context Request.
	 * @return string
	 */
	public static function canonical_for( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$override = self::object_value( $context, 'canonical' );
		if ( '' !== $override ) {
			return $override;
		}

		$url = '';
		switch ( $context->type ) {
			case 'front':
				// A static front page in another language (Polylang, WPML) has its
				// own address; its permalink is home_url('/') only for the page_on_front itself.
				$url = $context->post instanceof WP_Post && 'page' === get_option( 'show_on_front' )
					? (string) get_permalink( $context->post )
					: '';
				$url = '' !== $url ? $url : home_url( '/' );
				break;
			case 'home':
				$page_for_posts = (int) get_option( 'page_for_posts' );
				$url            = $page_for_posts ? (string) get_permalink( $page_for_posts ) : home_url( '/' );
				break;
			case 'singular':
				$url = $context->post instanceof WP_Post ? (string) get_permalink( $context->post ) : '';
				break;
			case 'term':
				if ( $context->term instanceof WP_Term ) {
					$link = get_term_link( $context->term );
					$url  = is_wp_error( $link ) ? '' : (string) $link;
				}
				break;
			case 'author':
				$url = $context->author instanceof WP_User ? (string) get_author_posts_url( (int) $context->author->ID ) : '';
				break;
			case 'post_type_archive':
				$url = (string) get_post_type_archive_link( $context->post_type );
				break;
		}

		if ( '' !== $url && $context->paged > 1 ) {
			$url = 'singular' === $context->type
				? trailingslashit( $url ) . $context->paged . '/'
				: (string) get_pagenum_link( $context->paged, false );
		}

		/**
		 * Filter the canonical URL.
		 *
		 * @param string             $url     Canonical URL, '' when none.
		 * @param Lynbro_SEO_Context $context The request.
		 */
		return (string) apply_filters( 'lynbro_seo_canonical', $url, $context );
	}

	/**
	 * The share image for a request.
	 *
	 * @param Lynbro_SEO_Context|null $context Request.
	 * @return string
	 */
	public static function image_for( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$custom = self::object_value( $context, 'og_image' );
		if ( '' !== $custom ) {
			return $custom;
		}

		if ( $context->post instanceof WP_Post && has_post_thumbnail( $context->post ) ) {
			return (string) get_the_post_thumbnail_url( $context->post, 'full' );
		}

		$settings = Lynbro_SEO_Settings::all();
		// A sharing image per language (the card says the site's name in the
		// visitor's language). The language comes from the multilingual plugin
		// through the locale; the default image is the fallback.
		$by_lang = is_array( $settings['default_og_langs'] ?? null ) ? $settings['default_og_langs'] : array();
		if ( $by_lang ) {
			$locale = strtolower( (string) determine_locale() );
			foreach ( array( $locale, strtok( $locale, '_' ) ) as $code ) {
				if ( isset( $by_lang[ $code ] ) && '' !== (string) $by_lang[ $code ] ) {
					return (string) $by_lang[ $code ];
				}
			}
		}
		if ( '' !== (string) $settings['default_og'] ) {
			return (string) $settings['default_og'];
		}
		if ( (int) $settings['default_og_id'] ) {
			return (string) wp_get_attachment_image_url( (int) $settings['default_og_id'], 'full' );
		}

		/**
		 * The sharing image when nothing else gives one: no image on the post or
		 * term, no featured image, and no default set on the settings screen. A
		 * theme can supply a card per site and language here (its own file, so the
		 * address follows the host it is served from).
		 *
		 * @since 1.6.5
		 *
		 * @param string             $url     Image URL ('' = none).
		 * @param Lynbro_SEO_Context $context The request.
		 * @param string             $lang    Current language code (da, en, uk, …).
		 */
		$fallback = apply_filters( 'lynbro_seo_default_image', '', $context, self::current_lang() );
		return is_string( $fallback ) ? esc_url_raw( $fallback ) : '';
	}

	/**
	 * The page's language code: the shared Lynbro language (lynbro-core), else the locale.
	 *
	 * @return string
	 */
	private static function current_lang() {
		if ( function_exists( 'lynbro_core_current_language' ) ) {
			$lang = (string) lynbro_core_current_language();
			if ( '' !== $lang ) {
				return strtolower( $lang );
			}
		}
		return strtolower( (string) strtok( (string) determine_locale(), '_' ) );
	}

	/**
	 * `og:type` for a request.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return string
	 */
	private static function og_type( $context ) {
		if ( 'singular' === $context->type && 'post' === $context->post_type ) {
			return 'article';
		}
		if ( 'author' === $context->type ) {
			return 'profile';
		}
		return 'website';
	}

	/**
	 * Social title: the OG override if there is one, else the page title.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @param string             $title   Resolved page title.
	 * @return string
	 */
	private static function social_title( $context, $title ) {
		$custom = self::object_value( $context, 'og_title' );
		return '' !== $custom ? Lynbro_SEO_Vars::replace( $custom, $context ) : $title;
	}

	/**
	 * Social description: the OG override if there is one, else the meta one.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @param string             $desc    Resolved meta description.
	 * @return string
	 */
	private static function social_description( $context, $desc ) {
		$custom = self::object_value( $context, 'og_desc' );
		if ( '' !== $custom ) {
			return Lynbro_SEO_Vars::replace( $custom, $context );
		}
		if ( '' !== $desc ) {
			return $desc;
		}
		return Lynbro_SEO_Vars::replace( self::auto_summary( $context ), $context );
	}

	/**
	 * A value the owner typed on this one post, term or author.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @param string             $field   Field suffix, e.g. `title`.
	 * @return string
	 */
	private static function object_value( $context, $field ) {
		$key = '_lynbro_seo_' . $field;

		if ( $context->post instanceof WP_Post ) {
			$value = get_post_meta( $context->post->ID, $key, true );
			return is_string( $value ) ? trim( $value ) : '';
		}
		if ( $context->term instanceof WP_Term ) {
			$value = get_term_meta( $context->term->term_id, $key, true );
			return is_string( $value ) ? trim( $value ) : '';
		}
		if ( $context->author instanceof WP_User ) {
			$value = get_user_meta( (int) $context->author->ID, $key, true );
			return is_string( $value ) ? trim( $value ) : '';
		}

		return '';
	}

	/**
	 * The template for this kind of object.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @param string             $field   `title` or `desc`.
	 * @return string
	 */
	private static function template( $context, $field ) {
		$templates = Lynbro_SEO_Settings::get( 'templates', array() );
		if ( ! is_array( $templates ) ) {
			return '';
		}
		$key = $context->rule_key();
		if ( '' === $key || empty( $templates[ $key ][ $field ] ) ) {
			return '';
		}
		return (string) $templates[ $key ][ $field ];
	}
}
