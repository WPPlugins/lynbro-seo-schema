<?php
/**
 * Webmaster verification: the meta tags and root files that prove to Google,
 * Bing, Yandex, Meta and Pinterest that this site is yours.
 *
 * Every console offers two ways to verify — a meta tag in the front page head
 * or a file at the root of the domain — and people paste whichever the console
 * showed them first. So each field takes either the bare code or the whole
 * `<meta ...>` tag, and the files are served from the settings rather than
 * uploaded over FTP.
 *
 * The files are answered on `parse_request`, before WordPress looks for a post,
 * by comparing the request path itself. No rewrite rule is involved, so nothing
 * needs flushing and the answer is the same with or without pretty permalinks —
 * as long as the web server hands the request to WordPress at all, which it
 * does for any path that is not a real file.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verification tags and files.
 */
class Lynbro_SEO_Verification {

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'parse_request', array( $this, 'maybe_serve' ), 0 );
	}

	/**
	 * The meta-tag services: setting key => meta name and label.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function services() {
		return array(
			'verify_google'    => array(
				'name'  => 'google-site-verification',
				'label' => 'Google Search Console',
			),
			'verify_bing'      => array(
				'name'  => 'msvalidate.01',
				'label' => 'Bing Webmaster Tools',
			),
			'verify_yandex'    => array(
				'name'  => 'yandex-verification',
				'label' => 'Yandex Webmaster',
			),
			'verify_facebook'  => array(
				'name'  => 'facebook-domain-verification',
				'label' => 'Meta (Facebook) domain verification',
			),
			'verify_pinterest' => array(
				'name'  => 'p:domain_verify',
				'label' => 'Pinterest',
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * Input
	 * ------------------------------------------------------------------ */

	/**
	 * The code out of whatever was pasted: a bare code, or a whole meta tag.
	 *
	 * Codes are base64-ish tokens, hex strings or plain words, so anything
	 * outside that alphabet is dropped — which also means nothing that reaches
	 * the attribute can carry markup.
	 *
	 * @param string $raw Pasted value.
	 * @return string
	 */
	public static function extract_code( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		if ( false !== stripos( $raw, '<meta' ) || false !== stripos( $raw, 'content=' ) ) {
			if ( preg_match( '/content\s*=\s*(["\'])(.*?)\1/is', $raw, $match ) ) {
				$raw = $match[2];
			} elseif ( preg_match( '/content\s*=\s*([^\s"\'>\/]+)/i', $raw, $match ) ) {
				$raw = $match[1];
			} else {
				return '';
			}
		}

		$code = preg_replace( '/[^A-Za-z0-9_\-.=:+\/]/', '', html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) );
		return substr( (string) $code, 0, 200 );
	}

	/**
	 * Extra verification meta tags for consoles that have no field of their own
	 * (Ahrefs, Apple, Seznam, Naver, Baidu, a new ad platform…). One per line:
	 * the whole <meta> tag the console shows, or "name content".
	 * Only the name and the code survive, through the same strict alphabet as
	 * the codes above, so nothing pasted here can become markup or script.
	 *
	 * @param string $raw Textarea value.
	 * @return array<string,string> name => content.
	 */
	public static function clean_custom_meta( $raw ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$name = '';
			if ( preg_match( '/(?:name|property)\s*=\s*(["\'])(.*?)\1/i', $line, $m ) ) {
				$name = $m[2];
				$code = self::extract_code( $line );
			} else {
				$parts = preg_split( '/\s+/', $line, 2 );
				$name  = $parts[0];
				$code  = isset( $parts[1] ) ? self::extract_code( $parts[1] ) : '';
			}
			$name = substr( preg_replace( '/[^A-Za-z0-9_\-.:]/', '', (string) $name ), 0, 80 );
			if ( '' === $name || '' === $code || in_array( strtolower( $name ), array( 'viewport', 'robots', 'description', 'charset', 'referrer', 'generator' ), true ) ) {
				continue;
			}
			$out[ $name ] = $code;
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Extra verification files answered at the site root. One per line:
	 * "file-name.html | the one line inside it". Only .html and .txt
	 * names made of plain characters (.html or .txt), never a name WordPress or the server
	 * already uses, and the body is sent as escaped text. XML files have their own
	 * field (BingSiteAuth.xml) because their markup must survive.
	 *
	 * @param string $raw Textarea value.
	 * @return array<string,string> file name => body.
	 */
	public static function clean_custom_files( $raw ) {
		$reserved = array( 'robots.txt', 'sitemap.xml', 'llms.txt', 'llms-full.txt', 'index.html', 'readme.html', 'license.txt', 'xmlrpc.php', 'wp-login.php', 'bingsiteauth.xml', 'ads.txt', 'app-ads.txt', 'security.txt' );
		$out      = array();
		foreach ( preg_split( '/\R/', (string) $raw ) as $line ) {
			if ( false === strpos( $line, '|' ) ) {
				continue;
			}
			list( $name, $body ) = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_\-.]{0,99}\.(?:html|txt)$/', $name ) || in_array( strtolower( $name ), $reserved, true ) || 0 === strpos( strtolower( $name ), 'sitemap' ) ) {
				continue;
			}
			$body = substr( sanitize_text_field( $body ), 0, 500 );
			if ( '' === $body ) {
				continue;
			}
			$out[ $name ] = $body;
			if ( count( $out ) >= 10 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Whether a Google HTML-file name is one Google would issue.
	 *
	 * Strict on purpose: the name is a path at the root of the domain, so it
	 * must never be able to shadow anything else.
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function is_valid_google_file( $name ) {
		return (bool) preg_match( '/^google[a-z0-9]+\.html$/', (string) $name );
	}

	/**
	 * Normalise a pasted Google file name: a full URL or a path is reduced to
	 * its last segment. Returns '' when the result is not a valid name.
	 *
	 * @param string $raw Pasted value.
	 * @return string
	 */
	public static function clean_google_file( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		if ( '' === $raw ) {
			return '';
		}
		$raw  = (string) preg_replace( '/[?#].*$/', '', $raw );
		$name = basename( str_replace( '\\', '/', $raw ) );
		return self::is_valid_google_file( $name ) ? $name : '';
	}

	/**
	 * The one line a Google verification file contains.
	 *
	 * @param string $raw Pasted file contents.
	 * @return string
	 */
	public static function clean_google_body( $raw ) {
		$body = trim( preg_replace( '/[\r\n\t]+/', ' ', wp_strip_all_tags( (string) $raw ) ) );
		return substr( $body, 0, 500 );
	}

	/**
	 * The user codes out of a pasted BingSiteAuth.xml (or a bare code).
	 *
	 * We keep the codes, not the XML: the file is rebuilt from them on every
	 * request, so the stored value can never carry markup of its own.
	 *
	 * @param string $raw Pasted file contents or code.
	 * @return string Codes, comma-separated.
	 */
	public static function clean_bing_codes( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		$codes = array();
		if ( preg_match_all( '#<user>\s*([^<]*?)\s*</user>#i', $raw, $matches ) ) {
			$codes = $matches[1];
		} elseif ( false === strpos( $raw, '<' ) ) {
			$codes = preg_split( '/[\s,]+/', $raw );
		}

		$clean = array();
		foreach ( (array) $codes as $code ) {
			$code = preg_replace( '/[^A-Za-z0-9]/', '', (string) $code );
			if ( '' !== $code ) {
				$clean[] = substr( $code, 0, 64 );
			}
		}
		return implode( ',', array_values( array_unique( $clean ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Output
	 * ------------------------------------------------------------------ */

	/**
	 * The verification meta tags, ready to print. Printed on every front-end
	 * page by Lynbro_SEO_Meta::output(): the consoles only look at the front
	 * page, and printing them everywhere costs nothing and survives a changed
	 * front page.
	 *
	 * @param array<string,mixed>|null $settings Settings, or null for the stored ones.
	 * @return string
	 */
	public static function meta_markup( $settings = null ) {
		if ( null === $settings ) {
			$settings = Lynbro_SEO_Settings::all();
		}

		$out = '';
		foreach ( self::services() as $key => $service ) {
			$code = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
			if ( '' === $code ) {
				continue;
			}
			$out .= sprintf(
				"<meta name=\"%s\" content=\"%s\" />\n",
				esc_attr( $service['name'] ),
				esc_attr( $code )
			);
		}
		$custom = isset( $settings['verify_custom_meta'] ) && is_array( $settings['verify_custom_meta'] ) ? $settings['verify_custom_meta'] : array();
		foreach ( $custom as $name => $code ) {
			$out .= sprintf( "<meta name=\"%s\" content=\"%s\" />\n", esc_attr( (string) $name ), esc_attr( (string) $code ) );
		}
		return $out;
	}

	/**
	 * What to answer for a request path, if it is one of our files.
	 *
	 * Exact match only: `/googleabc.html` answers, `/googleabc.html/`,
	 * `/sub/googleabc.html` and `/GOOGLEABC.html` do not.
	 *
	 * @param string                   $path     Request path relative to the site root, with a leading slash.
	 * @param array<string,mixed>|null $settings Settings, or null for the stored ones.
	 * @return array{type:string,body:string}|null
	 */
	public static function response_for( $path, $settings = null ) {
		if ( null === $settings ) {
			$settings = Lynbro_SEO_Settings::all();
		}
		$path = (string) $path;

		$file = isset( $settings['verify_google_file'] ) ? (string) $settings['verify_google_file'] : '';
		if ( '' !== $file && self::is_valid_google_file( $file ) && '/' . $file === $path ) {
			$body = isset( $settings['verify_google_file_body'] ) ? (string) $settings['verify_google_file_body'] : '';
			if ( '' === $body ) {
				$body = 'google-site-verification: ' . $file;
			}
			return array(
				'type' => 'text/html; charset=utf-8',
				'body' => esc_html( $body ),
			);
		}

		$bing = isset( $settings['verify_bing_xml'] ) ? (string) $settings['verify_bing_xml'] : '';
		if ( '' !== $bing && '/BingSiteAuth.xml' === $path ) {
			$xml = '<?xml version="1.0"?>' . "\n<users>\n";
			foreach ( explode( ',', $bing ) as $code ) {
				$xml .= "\t<user>" . esc_html( $code ) . "</user>\n";
			}
			$xml .= "</users>\n";
			return array(
				'type' => 'application/xml; charset=utf-8',
				'body' => $xml,
			);
		}

		$custom = isset( $settings['verify_custom_files'] ) && is_array( $settings['verify_custom_files'] ) ? $settings['verify_custom_files'] : array();
		foreach ( $custom as $name => $body ) {
			if ( '/' . $name === $path ) {
				$ext = strtolower( (string) pathinfo( (string) $name, PATHINFO_EXTENSION ) );
				return array(
					'type' => ( 'txt' === $ext ? 'text/plain' : 'text/html' ) . '; charset=utf-8',
					'body' => esc_html( (string) $body ),
				);
			}
		}

		return null;
	}

	/**
	 * The request path relative to the site root: the home URL's own path is
	 * taken off, so a site living in /blog/ answers /blog/googleabc.html.
	 *
	 * @param string $request_uri Raw REQUEST_URI.
	 * @return string
	 */
	public static function relative_path( $request_uri ) {
		$path = (string) wp_parse_url( (string) $request_uri, PHP_URL_PATH );
		$path = rawurldecode( $path );
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base = '/' . trim( $base, '/' );
		if ( '/' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return '' === $path ? '/' : $path;
	}

	/**
	 * Answer the request if it asks for one of our files.
	 *
	 * @return void
	 */
	public function maybe_serve() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		// Only compared against our own stored file names, never echoed.
		$uri      = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$response = self::response_for( self::relative_path( $uri ) );
		if ( null === $response ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: ' . $response['type'] );
		// Escaped (or built from sanitised codes) in response_for().
		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
