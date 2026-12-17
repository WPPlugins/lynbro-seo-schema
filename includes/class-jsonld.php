<?php
/**
 * Prints the schema graph.
 *
 * Deliberately thin: everything worth arguing about lives in
 * `Lynbro_SEO_Schema`, which is testable without WordPress. This file only
 * decides where the script tag goes and how it is encoded.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The JSON-LD script tag.
 */
class Lynbro_SEO_JsonLd {

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output' ), 5 );
	}

	/**
	 * Print one `@graph` for the whole page.
	 *
	 * @return void
	 */
	public function output() {
		$graph = Lynbro_SEO_Schema::graph();
		if ( empty( $graph ) ) {
			return;
		}

		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		$json = wp_json_encode( $payload, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return;
		}

		echo "\n<script type=\"application/ld+json\" class=\"lynbro-seo-schema\">";
		// JSON_HEX_TAG turns every "<" and ">" into < / >, so a
		// "</script>" breakout is impossible and the payload is safe as-is.
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "</script>\n";
	}
}
