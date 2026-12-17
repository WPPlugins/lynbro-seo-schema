<?php
/**
 * Transport for the optional AI assistant.
 *
 * Runs on the WordPress AI Client (WordPress 7.0+): the site owner connects an
 * AI provider once under Settings → Connectors (OpenAI, Google, Anthropic or
 * any provider plugin), and this class asks core to run the prompt through it.
 * The plugin stores no API key, never talks to a provider directly and never
 * routes anything through Lynbro.
 *
 * Deliberately its own class rather than the suite's shared `Lynbro_AI`: that
 * one is vendored into several plugins behind a plain `class_exists()` guard,
 * so whichever plugin loads first would decide the code. This class cannot
 * collide with anything.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin adapter over wp_ai_client_prompt().
 */
class Lynbro_SEO_AI {

	/**
	 * Seconds to wait for a reply.
	 */
	const TIMEOUT = 90;

	/**
	 * Transient that remembers whether a connected provider can write text.
	 */
	const READY_TRANSIENT = 'lynbro_seo_ai_ready';

	/**
	 * Whether this WordPress has the AI Client and AI is allowed on it.
	 *
	 * @return bool
	 */
	public static function core_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}
		return function_exists( 'wp_supports_ai' ) ? (bool) wp_supports_ai() : true;
	}

	/**
	 * Whether a connected provider can generate text.
	 *
	 * Asking core can list the provider's models over HTTP, so the answer is
	 * kept for an hour (ten minutes while nothing is connected) and refreshed
	 * by "Check connection".
	 *
	 * @param bool $refresh Ignore the stored answer.
	 * @return bool
	 */
	public static function provider_ready( $refresh = false ) {
		if ( ! self::core_available() ) {
			return false;
		}
		$stored = $refresh ? false : get_transient( self::READY_TRANSIENT );
		if ( 'yes' === $stored || 'no' === $stored ) {
			return 'yes' === $stored;
		}
		$ready = true === wp_ai_client_prompt( 'ping' )->is_supported_for_text_generation();
		set_transient( self::READY_TRANSIENT, $ready ? 'yes' : 'no', $ready ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		return $ready;
	}

	/**
	 * Is the assistant switched on and usable?
	 *
	 * @return bool
	 */
	public static function ready() {
		return (bool) Lynbro_SEO_Settings::get( 'ai_enabled' ) && self::provider_ready();
	}

	/**
	 * Ask for a JSON answer.
	 *
	 * @param string              $system System instruction.
	 * @param string              $user   The request.
	 * @param array<string,mixed> $args   Optional: max_tokens.
	 * @return array<string,mixed>|WP_Error Decoded JSON object, or an error.
	 */
	public static function ask_json( $system, $user, $args = array() ) {
		if ( ! (bool) Lynbro_SEO_Settings::get( 'ai_enabled' ) ) {
			return new WP_Error( 'lynbro_seo_ai_off', __( 'The assistant is switched off.', 'lynbro-seo-schema' ) );
		}
		if ( ! self::core_available() ) {
			return self::no_core_error();
		}

		$args = wp_parse_args( $args, array( 'max_tokens' => 2000 ) );

		$builder = wp_ai_client_prompt( (string) $user )
			->using_system_instruction( (string) $system )
			->using_max_tokens( (int) $args['max_tokens'] )
			->as_json_response();

		if ( true !== $builder->is_supported_for_text_generation() ) {
			return self::no_provider_error();
		}

		$filter = static function () {
			return (float) self::TIMEOUT;
		};
		add_filter( 'wp_ai_client_default_request_timeout', $filter );
		try {
			$text = $builder->generate_text();
		} finally {
			remove_filter( 'wp_ai_client_default_request_timeout', $filter );
		}

		if ( is_wp_error( $text ) ) {
			if ( 'prompt_prevented' === $text->get_error_code() ) {
				return new WP_Error( 'lynbro_seo_ai_prevented', __( 'AI is switched off on this site.', 'lynbro-seo-schema' ) );
			}
			return $text;
		}

		$text = trim( (string) $text );
		if ( '' === $text ) {
			return new WP_Error( 'lynbro_seo_ai_empty', __( 'The model returned an empty answer.', 'lynbro-seo-schema' ) );
		}

		// Some models wrap JSON in a Markdown fence even when asked not to.
		$text   = preg_replace( '/^```(?:json)?\s*|\s*```$/', '', $text );
		$parsed = json_decode( (string) $text, true );
		if ( ! is_array( $parsed ) ) {
			return new WP_Error( 'lynbro_seo_ai_json', __( 'The model did not return valid JSON.', 'lynbro-seo-schema' ) );
		}

		return $parsed;
	}

	/**
	 * Can a connected provider write text? Makes no billable call.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		if ( ! self::core_available() ) {
			return self::no_core_error();
		}
		if ( ! self::provider_ready( true ) ) {
			return self::no_provider_error();
		}
		return true;
	}

	/**
	 * Error when this WordPress has no AI Client (older than 7.0) or AI is off.
	 *
	 * @return WP_Error
	 */
	private static function no_core_error() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error(
				'lynbro_seo_ai_no_core',
				__( 'The assistant needs WordPress 7.0 or newer, which lets you connect an AI provider under Settings → Connectors. Everything else in the plugin works without it.', 'lynbro-seo-schema' )
			);
		}
		return new WP_Error( 'lynbro_seo_ai_prevented', __( 'AI is switched off on this site.', 'lynbro-seo-schema' ) );
	}

	/**
	 * Error when no connected provider can write text.
	 *
	 * @return WP_Error
	 */
	private static function no_provider_error() {
		return new WP_Error(
			'lynbro_seo_ai_no_provider',
			__( 'No AI provider that can write text is connected yet. Open Settings → Connectors, connect one (for example OpenAI, Google or Anthropic) and try again.', 'lynbro-seo-schema' )
		);
	}

	/**
	 * Remove the OpenAI key and model that versions before 1.7.0 stored in the
	 * plugin settings. The assistant now uses the provider connected under
	 * Settings → Connectors.
	 *
	 * @return void
	 */
	public static function drop_legacy_key() {
		$stored = get_option( LYNBRO_SEO_OPTION );
		if ( ! is_array( $stored ) || ! array_intersect( array( 'ai_api_key', 'ai_model' ), array_keys( $stored ) ) ) {
			return;
		}
		unset( $stored['ai_api_key'], $stored['ai_model'] );
		update_option( LYNBRO_SEO_OPTION, $stored );
		Lynbro_SEO_Settings::flush();
	}
}
// Priority 1: before register_setting() adds the sanitize callback.
add_action( 'admin_init', array( 'Lynbro_SEO_AI', 'drop_legacy_key' ), 1 );
