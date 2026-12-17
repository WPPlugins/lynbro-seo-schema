<?php
/**
 * IndexNow: tell Bing, Yandex, Seznam, Naver and the other IndexNow engines
 * the moment a page is published or changed, instead of waiting for a crawl.
 *
 * "New articles are not being indexed" is a standing complaint about SEO
 * plugins. A sitemap is a list a crawler reads when it decides to; IndexNow is
 * the push. It is off until the owner switches it on, because it is a request
 * to an outside service (disclosed in the readme): one POST per published or
 * updated URL to api.indexnow.org with the site host, the URL and this site's
 * key. The key is proven by a text file this plugin serves at /<key>.txt.
 *
 * The ping runs from WP-Cron a few seconds after the save, so the editor never
 * waits on it, and the same URL is sent at most once every ten minutes.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow pings.
 */
class Lynbro_SEO_IndexNow {

	/**
	 * Where the key is kept.
	 */
	const KEY_OPTION = 'lynbro_seo_indexnow_key';

	/**
	 * The last answer, for the Indexing screen.
	 */
	const LAST_OPTION = 'lynbro_seo_indexnow_last';

	/**
	 * Cron hook of the ping.
	 */
	const HOOK = 'lynbro_seo_indexnow_ping';

	/**
	 * The shared IndexNow endpoint (it forwards to every participating engine).
	 */
	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'parse_request', array( $this, 'maybe_serve_key' ), 0 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( self::HOOK, array( __CLASS__, 'ping' ) );
	}

	/**
	 * Switched on, on a public production site?
	 *
	 * Staging and local copies stay quiet, so a clone of the live site cannot
	 * announce its own URLs to the search engines.
	 *
	 * @return bool
	 */
	public static function active() {
		return (bool) Lynbro_SEO_Settings::get( 'indexnow_enabled' )
			&& '1' === (string) get_option( 'blog_public' )
			&& 'production' === wp_get_environment_type();
	}

	/**
	 * This site's key, made on first use.
	 *
	 * @return string 32 hex characters.
	 */
	public static function key() {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY_OPTION, $key, true );
		}
		return $key;
	}

	/**
	 * Answer /<key>.txt with the key, which is how IndexNow checks ownership.
	 *
	 * @param WP $wp Current request.
	 * @return void
	 */
	public function maybe_serve_key( $wp ) {
		if ( ! Lynbro_SEO_Settings::get( 'indexnow_enabled' ) ) {
			return;
		}
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' === $key || $key . '.txt' !== (string) $wp->request ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * A post went public or a public post was saved again: queue a ping.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public function on_status( $new_status, $old_status, $post ) {
		unset( $old_status );
		if ( 'publish' !== $new_status || ! $post instanceof WP_Post || ! self::active() ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || '' !== (string) $post->post_password ) {
			return;
		}
		if ( ! in_array( $post->post_type, Lynbro_SEO_Sitemap::included_types(), true ) ) {
			return;
		}
		if ( get_post_meta( $post->ID, Lynbro_SEO_Robots::META_NOINDEX, true ) ) {
			return;
		}
		if ( get_transient( 'lynbro_seo_indexnow_' . $post->ID ) ) {
			return;
		}
		set_transient( 'lynbro_seo_indexnow_' . $post->ID, 1, 10 * MINUTE_IN_SECONDS );
		if ( ! wp_next_scheduled( self::HOOK, array( (int) $post->ID ) ) ) {
			wp_schedule_single_event( time() + 10, self::HOOK, array( (int) $post->ID ) );
		}
	}

	/**
	 * Send one URL.
	 *
	 * @param int $post_id Post.
	 * @return int|WP_Error HTTP status, or the transport error.
	 */
	public static function ping( $post_id ) {
		if ( ! self::active() || 'publish' !== get_post_status( (int) $post_id ) ) {
			return 0;
		}
		$url  = (string) get_permalink( (int) $post_id );
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$key  = self::key();

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => home_url( '/' . $key . '.txt' ),
						'urlList'     => array( $url ),
					)
				),
			)
		);

		$code = is_wp_error( $response ) ? $response : (int) wp_remote_retrieve_response_code( $response );
		update_option(
			self::LAST_OPTION,
			array(
				'at'   => time(),
				'url'  => $url,
				'code' => is_wp_error( $code ) ? 0 : $code,
				'err'  => is_wp_error( $code ) ? $code->get_error_message() : '',
			),
			false
		);
		return $code;
	}
}
