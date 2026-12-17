<?php
/**
 * Settings: defaults, reading, sanitising.
 *
 * One option row (`lynbro_seo_settings`) holds everything site-wide. Keeping the
 * shape in a single class matters more here than in most plugins: the Yoast
 * importer writes the same array, and a key that only exists in the form would
 * be silently dropped on the next save.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide settings.
 */
class Lynbro_SEO_Settings {

	/**
	 * Cached settings for this request.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $cache = null;

	/**
	 * Local-business subtypes we offer. A site is either a plain Organization
	 * or one of these — the list is short on purpose: schema.org has hundreds
	 * and a dropdown of hundreds helps nobody.
	 *
	 * @return array<int,string>
	 */
	public static function local_types() {
		return array(
			'LocalBusiness',
			'BeautySalon',
			'HairSalon',
			'DaySpa',
			'HealthAndBeautyBusiness',
			'Store',
			'Restaurant',
			'ProfessionalService',
			'HomeAndConstructionBusiness',
			'AutomotiveBusiness',
			'MedicalBusiness',
			'SportsActivityLocation',
		);
	}

	/**
	 * Everything the plugin reads, with the value it uses when unset.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			// Titles and descriptions.
			'sep'                     => '-',
			'crumb_sep'               => '»',
			'site_name'               => '',
			'site_title_tpl'          => '%%title%% %%sep%% %%sitename%%',
			'site_desc'               => '',
			'templates'               => array(),

			// Sharing.
			'default_og'              => '',
			'default_og_id'           => 0,
			'default_og_langs'        => array(), // Language code (da, en, uk, or a locale) => image URL; the default image is the fallback.
			'twitter_handle'          => '',

			// Who publishes this site.
			'org_kind'                => 'company',
			'org_name'                => '',
			'org_alt_name'            => '',
			'org_url'                 => '', // The publisher's own site; '' = this site. A network sets it once (best-choice.dk).
			'org_logo'                => '',
			'org_logo_id'             => 0,
			'org_person_id'           => 0,
			'org_local_type'          => '',
			'org_phone'               => '',
			'org_email'               => '',
			'org_cvr'                 => '',
			'address_street'          => '',
			'address_postal'          => '',
			'address_city'            => '',
			'address_country'         => 'DK',
			'geo_lat'                 => '',
			'geo_lng'                 => '',
			'hours'                   => '',
			'price_range'             => '',
			'social'                  => array(),

			// What search engines may index.
			'noindex'                 => array(),
			'disable'                 => array(),
			'indexnow_enabled'        => 0,
			'lead_over_yoast'         => 0, // Write the head here although Yoast is (network-)active; Yoast's front end is silenced on this site.

			// llms.txt.
			'llms_enabled'            => 0,
			'llms_intro'              => '',
			'llms_types'              => array( 'page', 'post' ),
			'llms_limit'              => 200,
			'llms_full_enabled'       => 1, // /llms-full.txt next to /llms.txt (only while llms.txt itself is on).

			// Webmaster verification (codes only; files are served from these).
			'verify_google'           => '',
			'verify_google_file'      => '',
			'verify_google_file_body' => '',
			'verify_bing'             => '',
			'verify_bing_xml'         => '',
			'verify_yandex'           => '',
			'verify_facebook'         => '',
			'verify_pinterest'        => '',
			// Any other console: extra meta tags (name => content) and root files (file name => contents).
			'verify_custom_meta'      => array(),
			'verify_custom_files'     => array(),

			// AI assistant (site owner's own key, off until switched on).
			'ai_enabled'              => 0,
		);
	}

	/**
	 * All settings, defaults filled in.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored  = get_option( LYNBRO_SEO_OPTION, array() );
			$stored  = self::upgrade( is_array( $stored ) ? $stored : array() );
			$network = self::network_defaults();
			// A site's own value wins; an empty one ('' or no items) falls back to the network's.
			foreach ( $network as $key => $value ) {
				if ( isset( $stored[ $key ] ) && ( '' === $stored[ $key ] || array() === $stored[ $key ] ) ) {
					unset( $stored[ $key ] );
				}
			}
			self::$cache = array_merge( self::defaults(), $network, $stored );
		}
		return self::$cache;
	}

	/**
	 * Settings the whole network shares unless a site sets its own.
	 *
	 * A network of many small sites run by one company (best-choice.dk: ~60
	 * direction subsites) has one publisher — name, CVR, logo, e-mail, social
	 * profiles — and should not have to type it sixty times. Stored as the
	 * network option `lynbro_seo_network_defaults`, written by
	 * `wp lynbro-seo network-set` (or the filter). Only known keys are used.
	 *
	 * @return array<string,mixed>
	 */
	public static function network_defaults() {
		if ( ! is_multisite() ) {
			return array();
		}
		$network = get_site_option( 'lynbro_seo_network_defaults', array() );
		$network = is_array( $network ) ? array_intersect_key( $network, self::defaults() ) : array();

		/**
		 * Filter the network-wide defaults (multisite).
		 *
		 * @param array<string,mixed> $network Key => value, same keys as the site settings.
		 */
		return (array) apply_filters( 'lynbro_seo_network_defaults', $network );
	}

	/**
	 * Clean one value for the network defaults by the type of its default.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value (arrays may come as JSON).
	 * @return mixed|null Null for an unknown key.
	 */
	public static function clean_network_value( $key, $value ) {
		$defaults = self::defaults();
		if ( ! array_key_exists( $key, $defaults ) ) {
			return null;
		}
		$type = gettype( $defaults[ $key ] );
		if ( 'integer' === $type ) {
			return (int) $value;
		}
		if ( 'array' === $type ) {
			$value = is_string( $value ) ? json_decode( $value, true ) : $value;
			return is_array( $value ) ? map_deep( $value, 'sanitize_text_field' ) : array();
		}
		if ( in_array( $key, array( 'org_logo', 'default_og', 'org_url' ), true ) ) {
			return esc_url_raw( (string) $value );
		}
		if ( 'org_email' === $key ) {
			return sanitize_email( (string) $value );
		}
		return sanitize_textarea_field( (string) $value );
	}

	/**
	 * Read settings saved by earlier versions under their old names.
	 *
	 * Before 1.0 (August 2026) the publisher was stored as business_name,
	 * business_type, business_phone, business_email and business_cvr. Nothing
	 * read those keys afterwards, so a site updated from then would silently
	 * lose its company name, type, phone, e-mail and CVR from the schema. Done at
	 * read time and never written back, so it is safe to run on every request
	 * and the next save of the settings screen stores the new names.
	 *
	 * @param array<string,mixed> $stored Stored settings.
	 * @return array<string,mixed>
	 */
	public static function upgrade( array $stored ) {
		$renamed = array(
			'business_name'  => 'org_name',
			'business_type'  => 'org_local_type',
			'business_phone' => 'org_phone',
			'business_email' => 'org_email',
			'business_cvr'   => 'org_cvr',
		);
		foreach ( $renamed as $old => $new ) {
			if ( isset( $stored[ $old ] ) && '' !== (string) $stored[ $old ] && ( ! isset( $stored[ $new ] ) || '' === (string) $stored[ $new ] ) ) {
				$stored[ $new ] = $stored[ $old ];
			}
		}
		if ( isset( $stored['org_local_type'] ) && '' !== (string) $stored['org_local_type'] && ! in_array( $stored['org_local_type'], self::local_types(), true ) ) {
			// The old field took any schema.org type; the list is shorter now.
			$stored['org_local_type'] = 'LocalBusiness';
		}
		// The OpenAI key and model of versions before 1.7.0 are never read again.
		unset( $stored['ai_api_key'], $stored['ai_model'] );
		return $stored;
	}

	/**
	 * The site title or tagline as plain text, for machine output.
	 *
	 * WordPress stores `blogname` and `blogdescription` HTML-escaped
	 * (`sanitize_option()` runs `esc_html()`), so `get_bloginfo( 'name' )`
	 * returns "Lindberg &amp; Partners". JSON-LD, llms.txt and AI prompts are
	 * not HTML: the entity must be turned back into "&" before the value is
	 * encoded for its real destination, or it ships as literal "&amp;".
	 *
	 * @param string $show 'name' or 'description'.
	 * @return string
	 */
	public static function bloginfo( $show = 'name' ) {
		return wp_specialchars_decode( (string) get_bloginfo( $show ), ENT_QUOTES );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Setting name.
	 * @param mixed  $default Returned when the key is absent.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( ! array_key_exists( $key, $all ) ) {
			return $default;
		}
		return $all[ $key ];
	}

	/**
	 * Forget the cached copy — used after a programmatic save (the importer).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Write settings, merging over what is already stored.
	 *
	 * @param array<string,mixed> $changes Keys to change.
	 * @return void
	 */
	public static function update( array $changes ) {
		$stored = get_option( LYNBRO_SEO_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		update_option( LYNBRO_SEO_OPTION, array_merge( $stored, $changes ) );
		self::flush();
	}

	/**
	 * Sanitise a submitted settings array.
	 *
	 * Only keys present in the input are written: the settings screen is split
	 * across tabs, so a partial POST must not blank the tabs that were not on
	 * screen. That is why this merges onto the stored value instead of building
	 * a fresh array (which is how the previous version lost the whole business
	 * section every time someone saved the sharing tab).
	 *
	 * @param mixed $input Raw $_POST slice.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ) {
		$stored = get_option( LYNBRO_SEO_OPTION, array() );
		$out    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );

		if ( ! is_array( $input ) ) {
			return $out;
		}

		$text = array(
			'sep',
			'crumb_sep',
			'site_name',
			'org_alt_name',
			'site_title_tpl',
			'org_name',
			'org_phone',
			'org_cvr',
			'org_local_type',
			'address_street',
			'address_postal',
			'address_city',
			'address_country',
			'geo_lat',
			'geo_lng',
			'twitter_handle',
			'price_range',
		);
		foreach ( $text as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( wp_unslash( $input[ $key ] ) );
			}
		}

		foreach ( array( 'site_desc', 'hours', 'llms_intro' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_textarea_field( wp_unslash( $input[ $key ] ) );
			}
		}

		foreach ( array( 'default_og', 'org_logo', 'org_url' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = esc_url_raw( wp_unslash( $input[ $key ] ) );
			}
		}

		foreach ( array( 'default_og_id', 'org_logo_id', 'org_person_id', 'llms_limit' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = absint( $input[ $key ] );
			}
		}

		if ( isset( $input['org_email'] ) ) {
			$out['org_email'] = sanitize_email( wp_unslash( $input['org_email'] ) );
		}

		if ( isset( $input['org_kind'] ) ) {
			$kind            = sanitize_key( wp_unslash( $input['org_kind'] ) );
			$out['org_kind'] = in_array( $kind, array( 'company', 'person' ), true ) ? $kind : 'company';
		}

		if ( '' !== $out['org_local_type'] && ! in_array( $out['org_local_type'], self::local_types(), true ) ) {
			$out['org_local_type'] = '';
		}

		// Checkboxes only arrive when ticked, so an explicit marker field says
		// "this tab was on screen" and lets an unticked box mean zero.
		$flags = array( 'llms_enabled', 'llms_full_enabled', 'ai_enabled', 'indexnow_enabled', 'lead_over_yoast' );
		foreach ( $flags as $flag ) {
			if ( isset( $input[ '_present_' . $flag ] ) ) {
				$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
			}
		}

		if ( isset( $input['default_og_langs'] ) && is_array( $input['default_og_langs'] ) ) {
			$out['default_og_langs'] = array();
			foreach ( $input['default_og_langs'] as $code => $url ) {
				$code = strtolower( preg_replace( '/[^A-Za-z_\-]/', '', (string) $code ) );
				if ( '' !== $code ) {
					$out['default_og_langs'][ $code ] = esc_url_raw( (string) $url );
				}
			}
		}

		if ( isset( $input['social'] ) ) {
			$out['social'] = self::sanitize_urls( $input['social'] );
		}

		if ( isset( $input['llms_types'] ) && is_array( $input['llms_types'] ) ) {
			$out['llms_types'] = array_values( array_map( 'sanitize_key', $input['llms_types'] ) );
		}

		if ( isset( $input['_present_noindex'] ) ) {
			$disable       = isset( $input['disable'] ) && is_array( $input['disable'] ) ? $input['disable'] : array();
			$clean_disable = array();
			foreach ( array( 'author', 'date', 'post_format', 'attachment' ) as $flag ) {
				if ( ! empty( $disable[ $flag ] ) ) {
					$clean_disable[ $flag ] = 1;
				}
			}
			$out['disable'] = $clean_disable;

			$rules = isset( $input['noindex'] ) && is_array( $input['noindex'] ) ? $input['noindex'] : array();
			$clean = array();
			foreach ( $rules as $key => $value ) {
				if ( empty( $value ) ) {
					continue;
				}
				$clean[ self::clean_rule_key( $key ) ] = 1;
			}
			unset( $clean[''] );
			$out['noindex'] = $clean;
		}

		if ( isset( $input['templates'] ) && is_array( $input['templates'] ) ) {
			$templates = isset( $out['templates'] ) && is_array( $out['templates'] ) ? $out['templates'] : array();
			foreach ( $input['templates'] as $key => $pair ) {
				if ( ! is_array( $pair ) ) {
					continue;
				}
				$key = self::clean_rule_key( $key );
				if ( '' === $key ) {
					continue;
				}
				$templates[ $key ] = array(
					'title' => isset( $pair['title'] ) ? sanitize_text_field( wp_unslash( $pair['title'] ) ) : '',
					'desc'  => isset( $pair['desc'] ) ? sanitize_textarea_field( wp_unslash( $pair['desc'] ) ) : '',
				);
			}
			$out['templates'] = $templates;
		}

		// Verification codes: a bare code or a whole pasted <meta> tag.
		foreach ( array_keys( Lynbro_SEO_Verification::services() ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = Lynbro_SEO_Verification::extract_code( wp_unslash( $input[ $key ] ) );
			}
		}

		if ( isset( $input['verify_custom_meta'] ) ) {
			$out['verify_custom_meta'] = Lynbro_SEO_Verification::clean_custom_meta( wp_unslash( $input['verify_custom_meta'] ) );
		}
		if ( isset( $input['verify_custom_files'] ) ) {
			$out['verify_custom_files'] = Lynbro_SEO_Verification::clean_custom_files( wp_unslash( $input['verify_custom_files'] ) );
		}

		if ( isset( $input['verify_google_file'] ) ) {
			$raw  = sanitize_text_field( wp_unslash( $input['verify_google_file'] ) );
			$file = Lynbro_SEO_Verification::clean_google_file( $raw );
			if ( '' !== $raw && '' === $file ) {
				// Keep what worked before rather than switch verification off.
				self::error(
					'verify_google_file',
					__( 'That is not a Google verification file name. It looks like google1234abcd.html — the previous value was kept.', 'lynbro-seo-schema' )
				);
			} else {
				$out['verify_google_file'] = $file;
			}
		}

		if ( isset( $input['verify_google_file_body'] ) ) {
			$out['verify_google_file_body'] = Lynbro_SEO_Verification::clean_google_body( wp_unslash( $input['verify_google_file_body'] ) );
		}

		if ( isset( $input['verify_bing_xml'] ) ) {
			$raw   = trim( (string) wp_unslash( $input['verify_bing_xml'] ) );
			$codes = Lynbro_SEO_Verification::clean_bing_codes( $raw );
			if ( '' !== $raw && '' === $codes ) {
				self::error(
					'verify_bing_xml',
					__( 'No user code was found in the BingSiteAuth.xml you pasted — the previous value was kept.', 'lynbro-seo-schema' )
				);
			} else {
				$out['verify_bing_xml'] = $codes;
			}
		}

		// Versions before 1.7.0 stored an OpenAI key and model here; the
		// assistant now uses the provider connected under Settings → Connectors.
		unset( $out['ai_api_key'], $out['ai_model'] );

		self::flush();

		return $out;
	}

	/**
	 * Report a rejected value on the settings screen.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return void
	 */
	private static function error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( 'lynbro_seo', $code, $message );
		}
	}

	/**
	 * Rule and template keys are our own vocabulary (`tax:product_cat`), so the
	 * separator has to survive `sanitize_key()`, which would eat the colon.
	 *
	 * @param string $key Raw key.
	 * @return string
	 */
	public static function clean_rule_key( $key ) {
		$key = strtolower( (string) $key );
		$key = preg_replace( '/[^a-z0-9_\-:]/', '', $key );
		return (string) $key;
	}

	/**
	 * A newline-separated textarea or an array of URLs, in either direction.
	 *
	 * Casting an array to string yields the literal "Array" — that was the
	 * source of the `"sameAs": ["http://Array"]` output we shipped once.
	 *
	 * @param mixed $raw Textarea contents or array.
	 * @return array<int,string>
	 */
	public static function sanitize_urls( $raw ) {
		$lines = is_array( $raw ) ? $raw : explode( "\n", (string) wp_unslash( $raw ) );
		$out   = array();
		foreach ( $lines as $line ) {
			$url = esc_url_raw( trim( (string) $line ) );
			if ( '' !== $url && filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$out[] = $url;
			}
		}
		return array_values( array_unique( $out ) );
	}
}

// Polylang and WPML translate the texts of the settings per language (wpml-config.xml).
// When the language is only known after the settings were first read — Polylang set
// to take the language from the content, WPML switching mid-request — the cached copy
// would keep the first language for the whole page.
add_action( 'pll_language_defined', array( 'Lynbro_SEO_Settings', 'flush' ) );
add_action( 'wpml_language_has_switched', array( 'Lynbro_SEO_Settings', 'flush' ) );
