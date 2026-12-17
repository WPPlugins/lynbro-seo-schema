<?php
/**
 * Lead on this site while Yoast SEO is still active on the network.
 *
 * On a multisite where Yoast is network-active (best-choice.dk: ~60 subsites),
 * it cannot be switched off for one site, and the plan is to move site by site
 * — import, compare, lead — rather than all at once. With the setting
 * `lead_over_yoast` on a site, Lynbro SEO Schema writes the head, the schema
 * and the sitemap there, and Yoast's front end is silenced on that site only:
 * its presenters, JSON-LD, XML sitemaps and the title/robots/head callbacks of
 * its own classes. Yoast's admin, its data and every other site are untouched,
 * so switching the setting off gives Yoast the site back as it was.
 *
 * One <title>, one canonical, one JSON-LD graph, one sitemap: the suite rule
 * that two SEO plugins never both print (plugins CLAUDE.md §7).
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is Lynbro SEO set to lead over an active Yoast on this site?
 *
 * @return bool
 */
function lynbro_seo_leads_over_yoast() {
	return defined( 'WPSEO_VERSION' ) && (bool) Lynbro_SEO_Settings::get( 'lead_over_yoast', 0 );
}

/**
 * Silence Yoast's front end on this site.
 *
 * @return void
 */
function lynbro_seo_silence_yoast() {
	if ( ! lynbro_seo_leads_over_yoast() || is_admin() ) {
		return;
	}
	add_filter( 'wpseo_frontend_presenters', '__return_empty_array', 999 );
	add_filter( 'wpseo_json_ld_output', '__return_false', 999 );
	add_filter( 'wpseo_debug_markers', '__return_false', 999 );
	// Yoast's XML sitemaps (sitemap_index.xml and its redirect from /sitemap.xml).
	add_filter(
		'option_wpseo',
		static function ( $value ) {
			if ( is_array( $value ) ) {
				$value['enable_xml_sitemap'] = false;
			}
			return $value;
		},
		999
	);
	lynbro_seo_unhook_yoast_sitemaps();
	add_action( 'wp', 'lynbro_seo_remove_yoast_callbacks', 0 );
	add_action( 'template_redirect', 'lynbro_seo_remove_yoast_callbacks', 0 );
	add_action( 'template_redirect', 'lynbro_seo_redirect_yoast_sitemaps', 0 );
}
add_action( 'plugins_loaded', 'lynbro_seo_silence_yoast', 20 );

/**
 * Yoast decides about its sitemaps in wpseo_init (plugins_loaded 14), from an
 * options cache it may have primed even earlier — the option_wpseo filter
 * above comes too late for that, so /sitemap_index.xml and page-sitemap.xml
 * kept being served by Yoast. Take the router object's own callbacks off the
 * hooks instead (we run at 20, before after_setup_theme, query_vars and
 * pre_get_posts).
 *
 * @return void
 */
function lynbro_seo_unhook_yoast_sitemaps() {
	$sitemaps = $GLOBALS['wpseo_sitemaps'] ?? null;
	if ( ! is_object( $sitemaps ) ) {
		return;
	}
	remove_action( 'after_setup_theme', array( $sitemaps, 'init_sitemaps_providers' ) );
	remove_action( 'after_setup_theme', array( $sitemaps, 'reduce_query_load' ), 99 );
	remove_action( 'pre_get_posts', array( $sitemaps, 'redirect' ), 1 );
	remove_action( 'wpseo_hit_sitemap_index', array( $sitemaps, 'hit_sitemap_index' ) );
	$router = isset( $sitemaps->router ) && is_object( $sitemaps->router ) ? $sitemaps->router : null;
	if ( $router ) {
		remove_action( 'yoast_add_dynamic_rewrite_rules', array( $router, 'add_rewrite_rules' ) );
		remove_filter( 'query_vars', array( $router, 'add_query_vars' ) );
		remove_filter( 'redirect_canonical', array( $router, 'redirect_canonical' ) );
		remove_action( 'template_redirect', array( $router, 'template_redirect' ), 0 );
	}
}

/**
 * Yoast's sitemap addresses the search engines already know → our sitemap.
 * The stored rewrite rules may still route them until the next flush; without
 * Yoast's router they would fall through to the front page with a 200.
 *
 * @return void
 */
function lynbro_seo_redirect_yoast_sitemaps() {
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
	if ( lynbro_seo_is_yoast_sitemap_path( $path ) ) {
		wp_safe_redirect( home_url( '/sitemap.xml' ), 301, 'Lynbro SEO' );
		exit;
	}
}

/**
 * Is this one of Yoast's sitemap paths (sitemap_index.xml, page-sitemap.xml,
 * post-sitemap2.xml, main-sitemap.xsl)?
 *
 * @param string $path Request path.
 * @return bool
 */
function lynbro_seo_is_yoast_sitemap_path( $path ) {
	return (bool) preg_match( '~/(sitemap_index\.xml|[^/]+?-sitemap[0-9]*\.xml|main-sitemap\.xsl)$~', (string) $path );
}

/**
 * Take Yoast's own callbacks off the hooks that write the page head.
 *
 * Only callbacks of Yoast's classes on these hooks: the title, wp_title, the
 * head, robots. Nothing of anyone else.
 *
 * @return void
 */
function lynbro_seo_remove_yoast_callbacks() {
	global $wp_filter;
	foreach ( array( 'pre_get_document_title', 'wp_title', 'wp_head', 'wp_robots', 'wpseo_head', 'robots_txt' ) as $hook ) {
		if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof WP_Hook ) {
			continue;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$owner    = is_array( $function ) && is_object( $function[0] ) ? get_class( $function[0] ) : ( is_array( $function ) ? (string) $function[0] : '' );
				if ( '' !== $owner && ( 0 === strpos( $owner, 'Yoast\\WP\\SEO\\' ) || 0 === strpos( $owner, 'WPSEO_' ) ) ) {
					remove_filter( $hook, $function, $priority );
				}
			}
		}
	}
}
