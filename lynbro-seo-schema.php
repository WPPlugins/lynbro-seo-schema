<?php
/**
 * Plugin Name: Lynbro SEO Schema
 * Plugin URI:  https://plugins.lynbro.dk/lynbro-seo-schema
 * Description: Titles, meta descriptions, OpenGraph, canonical URLs, breadcrumbs, indexing rules, sitemap and a full schema.org graph — plus webmaster verification, a one-click import from Yoast SEO and an optional llms.txt. Everything free, nothing gated.
 * Version:     1.7.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      LynBro ApS
 * Author URI:  https://lynbro.dk
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lynbro-seo-schema
 * Domain Path: /languages
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

define( 'LYNBRO_SEO_VERSION', '1.7.0' );
define( 'LYNBRO_SEO_FILE', __FILE__ );
define( 'LYNBRO_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'LYNBRO_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'LYNBRO_SEO_OPTION', 'lynbro_seo_settings' );

require_once LYNBRO_SEO_DIR . 'includes/lynbro-core/lynbro-shell.php';
require_once LYNBRO_SEO_DIR . 'includes/class-settings.php';
require_once LYNBRO_SEO_DIR . 'includes/legacy-guard.php';
require_once LYNBRO_SEO_DIR . 'includes/yoast-takeover.php';
require_once LYNBRO_SEO_DIR . 'includes/class-context.php';
require_once LYNBRO_SEO_DIR . 'includes/class-vars.php';
require_once LYNBRO_SEO_DIR . 'includes/class-robots.php';
require_once LYNBRO_SEO_DIR . 'includes/class-breadcrumbs.php';
require_once LYNBRO_SEO_DIR . 'includes/class-meta.php';
require_once LYNBRO_SEO_DIR . 'includes/class-verification.php';
require_once LYNBRO_SEO_DIR . 'includes/class-schema.php';
require_once LYNBRO_SEO_DIR . 'includes/class-jsonld.php';
require_once LYNBRO_SEO_DIR . 'includes/class-sitemap.php';
require_once LYNBRO_SEO_DIR . 'includes/class-indexnow.php';
require_once LYNBRO_SEO_DIR . 'includes/class-llms-txt.php';
require_once LYNBRO_SEO_DIR . 'includes/class-archives.php';
require_once LYNBRO_SEO_DIR . 'includes/class-meta-box.php';
require_once LYNBRO_SEO_DIR . 'includes/class-import-yoast.php';
require_once LYNBRO_SEO_DIR . 'includes/class-import-sources.php';
require_once LYNBRO_SEO_DIR . 'includes/class-ai.php';
require_once LYNBRO_SEO_DIR . 'includes/class-assistant.php';
require_once LYNBRO_SEO_DIR . 'includes/class-cli.php';

if ( is_admin() ) {
	require_once LYNBRO_SEO_DIR . 'admin/menu.php';
	require_once LYNBRO_SEO_DIR . 'admin/settings.php';
	require_once LYNBRO_SEO_DIR . 'admin/import.php';
	require_once LYNBRO_SEO_DIR . 'admin/assistant.php';
}

/**
 * Start the plugin.
 *
 * Nothing runs while another SEO plugin owns the head: two plugins printing a
 * canonical is worse than either of them alone, and during a migration both are
 * briefly active on purpose. The admin side still loads, because that is where
 * the import lives.
 *
 * @return void
 */
function lynbro_seo_boot() {
	new Lynbro_SEO_Meta_Box();

	// The verification files answer even while another SEO plugin owns the
	// head: a file at the root cannot collide with anything that plugin prints,
	// and verification should not lapse halfway through a migration.
	new Lynbro_SEO_Verification();

	if ( lynbro_seo_conflicting_plugin() ) {
		return;
	}

	new Lynbro_SEO_Meta();
	new Lynbro_SEO_JsonLd();
	new Lynbro_SEO_Breadcrumbs();
	new Lynbro_SEO_Sitemap();
	new Lynbro_SEO_IndexNow();
	new Lynbro_SEO_Llms_Txt();
	new Lynbro_SEO_Archives();
}
add_action( 'plugins_loaded', 'lynbro_seo_boot' );

/**
 * Another SEO plugin that also writes the head, if one is active.
 *
 * @return string Its name, or '' when we are alone.
 */
function lynbro_seo_conflicting_plugin() {
	$known = array(
		'WPSEO_VERSION'             => 'Yoast SEO',
		'RANK_MATH_VERSION'         => 'Rank Math',
		'AIOSEO_VERSION'            => 'All in One SEO',
		'SEOPRESS_VERSION'          => 'SEOPress',
		'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
	);

	foreach ( $known as $constant => $name ) {
		if ( 'WPSEO_VERSION' === $constant && function_exists( 'lynbro_seo_leads_over_yoast' ) && lynbro_seo_leads_over_yoast() ) {
			continue; // This site's owner chose Lynbro to lead; Yoast is silenced here (includes/yoast-takeover.php).
		}
		if ( defined( $constant ) ) {
			return $name;
		}
	}

	return '';
}

/**
 * Front-end output is off while another SEO plugin is active, so say why on our
 * own screen — never as an admin notice anywhere else.
 *
 * @return void
 */
function lynbro_seo_register_settings() {
	register_setting(
		'lynbro_seo',
		LYNBRO_SEO_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => array( 'Lynbro_SEO_Settings', 'sanitize' ),
			'default'           => Lynbro_SEO_Settings::defaults(),
			'show_in_rest'      => false,
		)
	);

	if ( function_exists( 'lynbro_tools_register_keys' ) ) {
		lynbro_tools_register_keys( 'lynbro-seo-settings', array( LYNBRO_SEO_OPTION ) );
	}
}
add_action( 'admin_init', 'lynbro_seo_register_settings' );

/**
 * Store an (empty) settings row, autoloaded, if there is none yet.
 *
 * Until the owner saves the settings screen the row does not exist, and
 * WordPress asks the database for it again on every page view — the one query
 * this plugin added to a page. With the row in the autoload set, none.
 * The defaults still come from Lynbro_SEO_Settings::defaults().
 *
 * @return void
 */
function lynbro_seo_seed_settings() {
	if ( false === get_option( LYNBRO_SEO_OPTION, false ) ) {
		add_option( LYNBRO_SEO_OPTION, array(), '', true );
	}
}
add_action( 'admin_init', 'lynbro_seo_seed_settings', 20 );

// Our sitemap replaces the one core ships, so core's must go.
add_filter( 'wp_sitemaps_enabled', '__return_false' );

/**
 * Point robots.txt at our sitemap index.
 *
 * @param string $output robots.txt so far.
 * @return string
 */
function lynbro_seo_robots_txt( $output ) {
	if ( lynbro_seo_conflicting_plugin() ) {
		return $output;
	}
	return $output . "\nSitemap: " . esc_url_raw( home_url( '/sitemap.xml' ) ) . "\n";
}
add_filter( 'robots_txt', 'lynbro_seo_robots_txt', 10, 1 );

/**
 * Flush rewrites once, on activation, so /sitemap.xml answers immediately.
 *
 * @return void
 */
function lynbro_seo_activate( $network_wide = false ) {
	if ( $network_wide && is_multisite() ) {
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $blog_id ) {
			switch_to_blog( $blog_id );
			lynbro_seo_activate_site();
			restore_current_blog();
		}
		return;
	}
	lynbro_seo_activate_site();
}
register_activation_hook( __FILE__, 'lynbro_seo_activate' );

/**
 * Per-site activation: settings row and routes.
 *
 * @return void
 */
function lynbro_seo_activate_site() {
	lynbro_seo_seed_settings();
	( new Lynbro_SEO_Sitemap() )->add_rewrite();
	( new Lynbro_SEO_Llms_Txt() )->add_rewrite();
	// Inside a network activation (switch_to_blog) only network-active plugins
	// are loaded, so building the rules here drops every route of the site's
	// own plugins — andrii.dk lost all its Polylang language routes for 35 min
	// (best-choice.dk, 19.11). Deleting the stored rules makes WordPress build
	// them on the site's next request, with all of its plugins loaded.
	if ( is_multisite() && ms_is_switched() ) {
		delete_option( 'rewrite_rules' );
	} else {
		flush_rewrite_rules();
	}
}

/**
 * A new site on a network where we are network-active gets the same setup.
 *
 * @param WP_Site|int $site New site.
 * @return void
 */
function lynbro_seo_on_new_site( $site ) {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
		return;
	}
	switch_to_blog( is_object( $site ) ? (int) $site->blog_id : (int) $site );
	lynbro_seo_activate_site();
	restore_current_blog();
}
add_action( 'wp_initialize_site', 'lynbro_seo_on_new_site', 20 );

// Settings are cached per request; a request that visits another site
// (switch_to_blog) must read that site's, not carry the first one's along.
add_action( 'switch_blog', array( 'Lynbro_SEO_Settings', 'flush' ) );

/**
 * Leave no routes behind.
 *
 * @return void
 */
function lynbro_seo_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'lynbro_seo_deactivate' );
