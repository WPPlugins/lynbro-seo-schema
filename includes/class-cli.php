<?php
/**
 * WP-CLI: settings per site and per network, the Yoast import, the state.
 *
 * For networks of many small sites (best-choice.dk: ~60 subsites, one
 * publisher). Set the company once for the network, switch llms.txt on per
 * site, import Yoast on the sites that had it:
 *
 *   wp lynbro-seo network-set org_name "Best Choice"
 *   wp lynbro-seo network-set org_cvr 44079844
 *   wp --url=byg.best-choice.dk lynbro-seo set llms_enabled 1
 *   wp --url=andrii.dk lynbro-seo import-yoast --dry-run
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Lynbro SEO Schema on the command line.
 */
class Lynbro_SEO_CLI {

	/**
	 * Set one setting on this site.
	 *
	 * Arrays (social, noindex, llms_types …) are given as JSON. An empty value
	 * on a network subsite falls back to the network default.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Setting key, as in `wp lynbro-seo get`.
	 *
	 * <value>
	 * : New value.
	 *
	 * @param array<int,string> $args Positional.
	 * @return void
	 */
	public function set( $args ) {
		list( $key, $value ) = $args;
		$clean               = Lynbro_SEO_Settings::clean_network_value( $key, $value );
		if ( null === $clean ) {
			WP_CLI::error( "Unknown setting '$key'." );
		}
		Lynbro_SEO_Settings::update( array( $key => $clean ) );
		if ( in_array( $key, array( 'llms_enabled', 'llms_full_enabled' ), true ) ) {
			flush_rewrite_rules( false );
		}
		WP_CLI::success( "$key = " . wp_json_encode( Lynbro_SEO_Settings::get( $key ) ) );
	}

	/**
	 * Show this site's settings (effective values, network defaults applied).
	 *
	 * ## OPTIONS
	 *
	 * [<key>]
	 * : One key only.
	 *
	 * @param array<int,string> $args Positional.
	 * @return void
	 */
	public function get( $args ) {
		$all = Lynbro_SEO_Settings::all();
		unset( $all['ai_api_key'], $all['ai_model'] );
		if ( isset( $args[0] ) ) {
			if ( ! array_key_exists( $args[0], $all ) ) {
				WP_CLI::error( "Unknown setting '{$args[0]}'." );
			}
			WP_CLI::line( (string) wp_json_encode( $all[ $args[0] ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI::line( (string) wp_json_encode( $all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Set a network default (multisite): every site without its own value uses it.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Setting key.
	 *
	 * [<value>]
	 * : New value; leave out with --delete.
	 *
	 * [--delete]
	 * : Remove the network default.
	 *
	 * @subcommand network-set
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Named.
	 * @return void
	 */
	public function network_set( $args, $assoc ) {
		if ( ! is_multisite() ) {
			WP_CLI::error( 'Not a multisite network.' );
		}
		$key     = $args[0];
		$network = get_site_option( 'lynbro_seo_network_defaults', array() );
		$network = is_array( $network ) ? $network : array();
		if ( isset( $assoc['delete'] ) ) {
			unset( $network[ $key ] );
		} else {
			if ( ! isset( $args[1] ) ) {
				WP_CLI::error( 'A value is required (or --delete).' );
			}
			$clean = Lynbro_SEO_Settings::clean_network_value( $key, $args[1] );
			if ( null === $clean ) {
				WP_CLI::error( "Unknown setting '$key'." );
			}
			$network[ $key ] = $clean;
		}
		update_site_option( 'lynbro_seo_network_defaults', $network );
		Lynbro_SEO_Settings::flush();
		WP_CLI::success( 'Network defaults: ' . wp_json_encode( $network, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Show the network defaults.
	 *
	 * @subcommand network-get
	 * @return void
	 */
	public function network_get() {
		WP_CLI::line( (string) wp_json_encode( Lynbro_SEO_Settings::network_defaults(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Import Yoast SEO's titles, descriptions, robots and settings on this site.
	 *
	 * Backs up first, never changes Yoast's own data, never overwrites a value
	 * Lynbro already has. Undo with --rollback.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Count and show examples; write nothing.
	 *
	 * [--pilot=<n>]
	 * : Import only n posts, then stop (check them, then run without it).
	 *
	 * [--rollback]
	 * : Undo the last import.
	 *
	 * @subcommand import-yoast
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Named.
	 * @return void
	 */
	public function import_yoast( $args, $assoc ) {
		if ( isset( $assoc['rollback'] ) ) {
			$result = Lynbro_SEO_Import_Yoast::rollback();
			WP_CLI::success( 'Rolled back: ' . wp_json_encode( $result ) );
			return;
		}
		$count = Lynbro_SEO_Import_Yoast::count_all();
		WP_CLI::log( 'Yoast data: ' . wp_json_encode( $count ) );

		$mode   = isset( $assoc['dry-run'] ) ? 'dry' : ( isset( $assoc['pilot'] ) ? 'pilot' : 'run' );
		$report = Lynbro_SEO_Import_Yoast::run(
			array(
				'mode'  => $mode,
				'limit' => isset( $assoc['pilot'] ) ? max( 1, (int) $assoc['pilot'] ) : 2,
			)
		);
		foreach ( (array) $report['errors'] as $error ) {
			WP_CLI::warning( is_string( $error ) ? $error : (string) wp_json_encode( $error ) );
		}
		unset( $report['touched'] );
		WP_CLI::log( (string) wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		if ( 'dry' !== $mode ) {
			WP_CLI::log( 'Check: ' . wp_json_encode( Lynbro_SEO_Import_Yoast::verify() ) );
		}
		WP_CLI::success( 'dry' === $mode ? 'Dry run: nothing written.' : 'Imported (' . $mode . ').' );
	}

	/**
	 * What this site serves: who owns the head, sitemap, llms.txt, languages.
	 *
	 * @return void
	 */
	public function status() {
		$conflict  = lynbro_seo_conflicting_plugin();
		$languages = Lynbro_SEO_Sitemap::languages();
		$rows      = array(
			array(
				'what'  => 'front end',
				'value' => '' !== $conflict ? 'silent — ' . $conflict . ' is active' : 'on',
			),
			array(
				'what'  => 'sitemap',
				'value' => home_url( '/sitemap.xml' ) . ( $languages ? ' (per language: ' . implode( ', ', array_keys( $languages ) ) . ')' : '' ),
			),
			array(
				'what'  => 'llms.txt',
				'value' => Lynbro_SEO_Settings::get( 'llms_enabled' ) ? home_url( '/llms.txt' ) . ( Lynbro_SEO_Settings::get( 'llms_full_enabled' ) ? ' + /llms-full.txt' : '' ) : 'off',
			),
			array(
				'what'  => 'publisher',
				'value' => trim( Lynbro_SEO_Settings::get( 'org_name' ) . ' ' . ( Lynbro_SEO_Settings::get( 'org_cvr' ) ? 'CVR ' . Lynbro_SEO_Settings::get( 'org_cvr' ) : '' ) ),
			),
			array(
				'what'  => 'indexing',
				'value' => get_option( 'blog_public' ) ? 'public' : 'discouraged (blog_public=0)',
			),
			array(
				'what'  => 'IndexNow',
				'value' => Lynbro_SEO_Settings::get( 'indexnow_enabled' ) ? 'on' : 'off',
			),
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'what', 'value' ) );
	}
}

WP_CLI::add_command( 'lynbro-seo', 'Lynbro_SEO_CLI' );
