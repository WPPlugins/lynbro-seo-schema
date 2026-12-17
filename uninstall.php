<?php
/**
 * Uninstall Lynbro SEO.
 *
 * Removes what the plugin created. Per-object overrides stay: they are the
 * owner's own words about their own pages, and a plugin that deletes 17 809
 * hand-written descriptions on the way out is a plugin nobody tries twice.
 * The Tools screen has an explicit "remove everything" for those.
 *
 * @package LynbroSeo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lynbro_seo_settings' );
delete_option( 'lynbro_seo_import_backup' );
delete_option( 'lynbro_seo_import_state' );
delete_option( 'lynbro_seo_proposals' );
delete_option( 'lynbro_seo_assistant_journal' );
delete_option( 'lynbro_seo_indexnow_key' );
delete_option( 'lynbro_seo_indexnow_last' );
delete_option( 'lynbro_seo_settings_backup' );
delete_option( 'lynbro_seo_settings_restored' );
delete_option( 'lynbro_seo_import_sources_state' );
wp_clear_scheduled_hook( 'lynbro_seo_indexnow_ping' );
