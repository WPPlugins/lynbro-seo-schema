<?php
/**
 * What is being rendered right now, resolved once.
 *
 * Every other class used to ask WordPress the same eight `is_*()` questions in
 * a slightly different order, which is how the old version ended up emitting
 * a post's description on a category archive. One object, resolved once per
 * request, is also what makes the whole thing testable without WordPress.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * A normalised description of the current request.
 */
class Lynbro_SEO_Context {

	/**
	 * One of: front, home, singular, term, author, date, search, notfound,
	 * post_type_archive, other.
	 *
	 * @var string
	 */
	public $type = 'other';

	/**
	 * The post being shown, when there is one.
	 *
	 * @var WP_Post|null
	 */
	public $post = null;

	/**
	 * The term being shown, when there is one.
	 *
	 * @var WP_Term|null
	 */
	public $term = null;

	/**
	 * The author being shown, when there is one.
	 *
	 * @var WP_User|null
	 */
	public $author = null;

	/**
	 * Post type of the singular post or of the post type archive.
	 *
	 * @var string
	 */
	public $post_type = '';

	/**
	 * Human-readable label of a date archive.
	 *
	 * @var string
	 */
	public $date_label = '';

	/**
	 * Page number, 1 when unpaged.
	 *
	 * @var int
	 */
	public $paged = 1;

	/**
	 * Memoised current context.
	 *
	 * @var Lynbro_SEO_Context|null
	 */
	private static $current = null;

	/**
	 * Resolve (and remember) the context for this request.
	 *
	 * @return Lynbro_SEO_Context
	 */
	public static function current() {
		if ( null === self::$current ) {
			self::$current = self::resolve();
		}
		return self::$current;
	}

	/**
	 * Drop the memo — tests and `switch_to_blog()` need it.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$current = null;
	}

	/**
	 * Ask WordPress what this request is, once.
	 *
	 * @return Lynbro_SEO_Context
	 */
	private static function resolve() {
		$ctx = new self();

		$paged      = (int) get_query_var( 'paged' );
		$page       = (int) get_query_var( 'page' );
		$ctx->paged = max( 1, $paged, $page );

		if ( is_404() ) {
			$ctx->type = 'notfound';
			return $ctx;
		}
		if ( is_search() ) {
			$ctx->type = 'search';
			return $ctx;
		}
		if ( is_front_page() ) {
			$ctx->type = 'front';
			$front     = get_queried_object();
			if ( $front instanceof WP_Post ) {
				$ctx->post      = $front;
				$ctx->post_type = $front->post_type;
			}
			return $ctx;
		}
		if ( is_home() ) {
			$ctx->type = 'home';
			$blog      = get_queried_object();
			if ( $blog instanceof WP_Post ) {
				// The posts page: titled like any page ("Blog - Site"), as Yoast does.
				// Without the type the template key was "post_type:" and the
				// title fell back to the site name (andrii.dk /uk/blog/, 19.11).
				$ctx->post      = $blog;
				$ctx->post_type = $blog->post_type;
			}
			return $ctx;
		}
		if ( is_singular() ) {
			$ctx->type = 'singular';
			$post      = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$ctx->post      = $post;
				$ctx->post_type = $post->post_type;
			}
			return $ctx;
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$ctx->type = 'term';
			$term      = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$ctx->term = $term;
			}
			return $ctx;
		}
		if ( is_author() ) {
			$ctx->type = 'author';
			$user      = get_queried_object();
			if ( $user instanceof WP_User ) {
				$ctx->author = $user;
			}
			return $ctx;
		}
		if ( is_post_type_archive() ) {
			$ctx->type      = 'post_type_archive';
			$type           = get_query_var( 'post_type' );
			$ctx->post_type = is_array( $type ) ? (string) reset( $type ) : (string) $type;
			return $ctx;
		}
		if ( is_date() ) {
			$ctx->type       = 'date';
			$ctx->date_label = self::date_label();
			return $ctx;
		}

		return $ctx;
	}

	/**
	 * "March 2026", "2026" or a full date, matching what is being queried.
	 *
	 * @return string
	 */
	private static function date_label() {
		if ( is_day() ) {
			return (string) get_the_date();
		}
		if ( is_month() ) {
			return (string) single_month_title( ' ', false );
		}
		return (string) get_query_var( 'year' );
	}

	/**
	 * The settings key that describes this request, e.g. `post_type:page`.
	 *
	 * Both the noindex rules and the title templates are keyed by it, so the
	 * two features can never drift apart into two vocabularies.
	 *
	 * @return string
	 */
	public function rule_key() {
		switch ( $this->type ) {
			case 'front':
			case 'home':
				// A static front page is still a page, and Yoast applies the
				// page template to it — checked against a live site, where
				// assuming otherwise rewrote the title of the most important
				// URL on the domain. The "home" template belongs to the case
				// where the front page IS the blog listing and has no post.
				return $this->post instanceof WP_Post ? 'post_type:' . $this->post_type : 'home';
			case 'singular':
				return 'post_type:' . $this->post_type;
			case 'term':
				return $this->term instanceof WP_Term ? 'tax:' . $this->term->taxonomy : '';
			case 'author':
				return 'author';
			case 'date':
				return 'date';
			case 'search':
				return 'search';
			case 'notfound':
				return 'notfound';
			case 'post_type_archive':
				return 'ptarchive:' . $this->post_type;
		}
		return '';
	}
}
