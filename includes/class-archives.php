<?php
/**
 * Archives that are switched off rather than merely hidden.
 *
 * Yoast's "disable author archives" does not add a noindex — it removes the
 * archive. On a one-author site that archive is a duplicate of the blog, and
 * all seven of our sites had it off, so noindex alone would have been a quiet
 * downgrade of what the owner had configured.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirects the archives the owner turned off.
 */
class Lynbro_SEO_Archives {

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 5 );
	}

	/**
	 * Send a disabled archive home.
	 *
	 * Runs at priority 5, ahead of core's `wp_redirect_admin_locations` and
	 * ahead of the canonical redirect, so the two never fight over the same
	 * request — a lesson from Login Guard, where core kept helpfully
	 * redirecting to the very URL the plugin had just moved.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		$disabled = Lynbro_SEO_Settings::get( 'disable', array() );
		if ( ! is_array( $disabled ) || empty( $disabled ) ) {
			return;
		}

		$target = '';

		if ( ! empty( $disabled['author'] ) && is_author() ) {
			$target = home_url( '/' );
		} elseif ( ! empty( $disabled['date'] ) && is_date() ) {
			$target = home_url( '/' );
		} elseif ( ! empty( $disabled['post_format'] ) && is_tax( 'post_format' ) ) {
			$target = home_url( '/' );
		} elseif ( ! empty( $disabled['attachment'] ) && is_attachment() ) {
			$parent = (int) get_queried_object_id();
			$post   = get_post( $parent );
			// An attachment page is a dead end; the file, or the post it was
			// attached to, is what the visitor actually wanted.
			if ( $post instanceof WP_Post && $post->post_parent ) {
				$target = (string) get_permalink( $post->post_parent );
			} elseif ( $post instanceof WP_Post ) {
				$target = (string) wp_get_attachment_url( $post->ID );
			}
		}

		if ( '' === $target ) {
			return;
		}

		wp_safe_redirect( $target, 301, 'Lynbro SEO' );
		exit;
	}
}
