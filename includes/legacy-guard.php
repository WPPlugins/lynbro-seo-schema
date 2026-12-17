<?php
/**
 * Guard against the previous "Lynbro SEO" plugin erasing our settings.
 *
 * Before it was renamed, this plugin lived in `wp-content/plugins/lynbro-seo/`.
 * That copy stores its settings in the same option, `lynbro_seo_settings`, and
 * its uninstall.php deletes it (per-post titles and descriptions stay — it never
 * touched those). Deleting the old plugin with the Delete link on the Plugins
 * screen would therefore reset every site-wide SEO setting of this plugin:
 * title templates, Organization, noindex rules, verification codes.
 *
 * The guard:
 * - keeps a copy of the settings in `lynbro_seo_settings_backup` (not autoloaded),
 *   refreshed on every save;
 * - puts the settings back the moment another plugin's uninstall deletes them,
 *   and on the next admin page load if they disappeared some other way while
 *   this plugin is active;
 * - while the old folder is still on disk, shows a warning under the old
 *   plugin's row on the Plugins screen and on this plugin's own screen.
 *
 * Our own uninstall.php runs with this plugin inactive, so nothing here stops
 * the owner from removing our data on purpose.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

define( 'LYNBRO_SEO_BACKUP_OPTION', 'lynbro_seo_settings_backup' );
define( 'LYNBRO_SEO_RESTORED_OPTION', 'lynbro_seo_settings_restored' );
define( 'LYNBRO_SEO_LEGACY_PLUGIN', 'lynbro-seo/lynbro-seo.php' );

/**
 * Copy the current settings into the backup option.
 *
 * @return void
 */
function lynbro_seo_backup_settings() {
	$current = get_option( LYNBRO_SEO_OPTION, null );
	if ( ! is_array( $current ) || ! $current ) {
		return;
	}
	if ( get_option( LYNBRO_SEO_BACKUP_OPTION, null ) === $current ) {
		return;
	}
	update_option( LYNBRO_SEO_BACKUP_OPTION, $current, false );
}
add_action( 'add_option_' . LYNBRO_SEO_OPTION, 'lynbro_seo_backup_settings', 20, 0 );
add_action( 'update_option_' . LYNBRO_SEO_OPTION, 'lynbro_seo_backup_settings', 20, 0 );

/**
 * Put the settings back from the backup when they are gone.
 *
 * @param string $why Short reason kept in the plugin state ("uninstall:<plugin>" or "missing").
 * @return bool True when something was restored.
 */
function lynbro_seo_restore_settings( $why ) {
	$backup = get_option( LYNBRO_SEO_BACKUP_OPTION, null );
	if ( ! is_array( $backup ) || ! $backup ) {
		return false;
	}
	if ( false !== get_option( LYNBRO_SEO_OPTION, false ) ) {
		return false;
	}
	// The backup is already sanitized: store it as it is, past the settings sanitizer.
	$as_is = static function () use ( $backup ) {
		return $backup;
	};
	add_filter( 'sanitize_option_' . LYNBRO_SEO_OPTION, $as_is, PHP_INT_MAX );
	add_option( LYNBRO_SEO_OPTION, $backup );
	remove_filter( 'sanitize_option_' . LYNBRO_SEO_OPTION, $as_is, PHP_INT_MAX );
	if ( class_exists( 'Lynbro_SEO_Settings' ) ) {
		Lynbro_SEO_Settings::flush();
	}
	// Kept apart from the settings: the old uninstall deletes those.
	update_option(
		LYNBRO_SEO_RESTORED_OPTION,
		array(
			'at'  => time(),
			'why' => substr( (string) $why, 0, 120 ),
		),
		false
	);
	return true;
}

/**
 * Another plugin's uninstall.php just deleted our settings: restore them at once,
 * so titles, schema and noindex rules stay as they were even before anyone opens wp-admin again.
 *
 * @param string $option Deleted option name.
 * @return void
 */
function lynbro_seo_on_deleted_option( $option ) {
	if ( LYNBRO_SEO_OPTION !== $option || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		return;
	}
	$uninstalling = (string) WP_UNINSTALL_PLUGIN;
	if ( plugin_basename( LYNBRO_SEO_FILE ) === $uninstalling ) {
		return;
	}
	lynbro_seo_restore_settings( 'uninstall:' . $uninstalling );
}
add_action( 'deleted_option', 'lynbro_seo_on_deleted_option' );

/**
 * On every admin load: seed the backup, or restore the settings if they vanished
 * while this plugin was active.
 *
 * @return void
 */
function lynbro_seo_guard_admin_init() {
	if ( false === get_option( LYNBRO_SEO_OPTION, false ) ) {
		lynbro_seo_restore_settings( 'missing' );
		return;
	}
	if ( false === get_option( LYNBRO_SEO_BACKUP_OPTION, false ) ) {
		lynbro_seo_backup_settings();
	}
}
add_action( 'admin_init', 'lynbro_seo_guard_admin_init', 5 );

/**
 * Whether the previous "Lynbro SEO" plugin folder is still on disk.
 *
 * @return bool
 */
function lynbro_seo_legacy_installed() {
	return file_exists( trailingslashit( WP_PLUGIN_DIR ) . LYNBRO_SEO_LEGACY_PLUGIN );
}

/**
 * The warning text about the old plugin.
 *
 * @return string
 */
function lynbro_seo_legacy_warning_text() {
	return sprintf(
		/* translators: %s: folder name, wp-content/plugins/lynbro-seo */
		__( 'This is the previous version of Lynbro SEO. Lynbro SEO Schema has replaced it and uses the same settings and the same per-page titles and descriptions. Remove the folder %s with your host\'s file manager, FTP or SSH rather than with Delete here: its uninstall erases the shared settings. Lynbro SEO Schema keeps a backup and puts them back if that happens.', 'lynbro-seo-schema' ),
		'wp-content/plugins/lynbro-seo'
	);
}

/**
 * Warning row under the old plugin on the Plugins screen.
 *
 * @param string $file        Plugin basename of the row.
 * @param array  $plugin_data Plugin header data (unused).
 * @return void
 */
function lynbro_seo_legacy_plugin_row( $file, $plugin_data = array() ) {
	unset( $plugin_data );
	if ( LYNBRO_SEO_LEGACY_PLUGIN !== $file || ! lynbro_seo_legacy_installed() || ! current_user_can( 'delete_plugins' ) ) {
		return;
	}
	$columns = 3;
	if ( function_exists( 'get_column_headers' ) ) {
		$screen = get_current_screen();
		if ( $screen ) {
			$columns = max( 3, count( get_column_headers( $screen ) ) );
		}
	}
	printf(
		'<tr class="plugin-update-tr lynbro-seo-legacy-row"><td colspan="%1$d" class="plugin-update colspanchange"><div class="notice inline notice-warning notice-alt"><p>%2$s</p></div></td></tr>',
		(int) $columns,
		esc_html( lynbro_seo_legacy_warning_text() )
	);
}
add_action( 'after_plugin_row_' . LYNBRO_SEO_LEGACY_PLUGIN, 'lynbro_seo_legacy_plugin_row', 10, 2 );

/**
 * Notices on this plugin's own screen: old folder still present, settings restored.
 *
 * @return void
 */
function lynbro_seo_render_guard_notices() {
	if ( lynbro_seo_legacy_installed() ) {
		printf( '<div class="notice notice-warning inline lynbro-seo-notice"><p>%s</p></div>', esc_html( lynbro_seo_legacy_warning_text() ) );
	}
	$restored = get_option( LYNBRO_SEO_RESTORED_OPTION, array() );
	if ( is_array( $restored ) && ! empty( $restored['at'] ) && time() - (int) $restored['at'] < 14 * DAY_IN_SECONDS ) {
		printf(
			'<div class="notice notice-info inline lynbro-seo-notice"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: date and time */
					__( 'Your SEO settings were deleted by another plugin on %s and have been restored from the backup. Nothing for you to do.', 'lynbro-seo-schema' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $restored['at'] )
				)
			)
		);
	}
}
