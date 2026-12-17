<?php
/**
 * Admin pages and the tab strip they share.
 *
 * One visible entry in the shared Lynbro menu; everything else is a hidden page
 * reached from the tabs, which is the suite rule — a dozen plugins with three
 * entries each is a list, not a menu.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register our screens.
 *
 * @return void
 */
function lynbro_seo_admin_menu() {
	$pages = array(
		'lynbro-seo'              => array( __( 'SEO', 'lynbro-seo-schema' ), 'lynbro_seo_render_overview', false ),
		'lynbro-seo-settings'     => array( __( 'SEO settings', 'lynbro-seo-schema' ), 'lynbro_seo_render_settings', true ),
		'lynbro-seo-verification' => array( __( 'Verification', 'lynbro-seo-schema' ), 'lynbro_seo_render_verification', false ),
		'lynbro-seo-indexing'     => array( __( 'SEO indexing', 'lynbro-seo-schema' ), 'lynbro_seo_render_indexing', true ),
		'lynbro-seo-import'       => array( __( 'SEO import', 'lynbro-seo-schema' ), 'lynbro_seo_render_import', true ),
		'lynbro-seo-assistant'    => array( __( 'SEO assistant', 'lynbro-seo-schema' ), 'lynbro_seo_render_assistant', true ),
	);

	foreach ( $pages as $slug => $spec ) {
		Lynbro_Admin_Menu::add(
			array(
				'slug'       => $slug,
				'page_title' => $spec[0],
				'menu_title' => $spec[0],
				'capability' => 'manage_options',
				'callback'   => $spec[1],
				'hidden'     => $spec[2],
			)
		);
	}
}
add_action( 'admin_menu', 'lynbro_seo_admin_menu', 20 );

/**
 * The tab strip.
 *
 * @param string $current Slug of the page being shown.
 * @return void
 */
function lynbro_seo_tabs( $current ) {
	$tabs = array(
		'lynbro-seo'              => __( 'Overview', 'lynbro-seo-schema' ),
		'lynbro-seo-settings'     => __( 'Settings', 'lynbro-seo-schema' ),
		'lynbro-seo-verification' => __( 'Verification', 'lynbro-seo-schema' ),
		'lynbro-seo-indexing'     => __( 'Indexing', 'lynbro-seo-schema' ),
		'lynbro-seo-import'       => __( 'Import', 'lynbro-seo-schema' ),
		'lynbro-seo-assistant'    => __( 'Assistant', 'lynbro-seo-schema' ),
	);

	echo '<nav class="nav-tab-wrapper lynbro-tabs">';
	foreach ( $tabs as $slug => $label ) {
		printf(
			'<a href="%s" class="nav-tab%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . $slug ) ),
			$slug === $current ? ' nav-tab-active' : '',
			esc_html( $label )
		);
	}
	echo '</nav>';
}

/**
 * Refuse to render a screen to someone who may not see it.
 *
 * @return void
 */
function lynbro_seo_require_caps() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage SEO settings.', 'lynbro-seo-schema' ) );
	}
}

/**
 * A short line reporting whether the plugin is actually doing anything.
 *
 * @return void
 */
function lynbro_seo_status_line() {
	$conflict = lynbro_seo_conflicting_plugin();

	if ( '' !== $conflict ) {
		printf(
			'<div class="notice notice-warning inline"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: name of the other SEO plugin. */
					__( '%s is active, so Lynbro SEO is not writing anything to the front end. That is deliberate: two SEO plugins in one page produce duplicate tags. Import your settings first, check them, then deactivate the other plugin.', 'lynbro-seo-schema' ),
					$conflict
				)
			)
		);
		return;
	}

	printf(
		'<div class="notice notice-success inline"><p>%s</p></div>',
		esc_html__( 'Lynbro SEO is handling titles, meta tags, breadcrumbs, schema and the sitemap on this site.', 'lynbro-seo-schema' )
	);
}
