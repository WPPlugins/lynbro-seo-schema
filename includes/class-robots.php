<?php
/**
 * Which URLs search engines may index.
 *
 * Measured on our own seven sites, this is the one Yoast feature every single
 * one of them uses, and never in the abstract: author archives off, date
 * archives off, `post_format` off, plus whatever page-builder post types the
 * theme invented (`elementor_library`, `porto_builder`, `e-landing-page`).
 * So the rules are a plain list of keys, and anything the site actually has
 * can be ticked — including types and taxonomies we have never heard of.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The noindex decision, in one place.
 */
class Lynbro_SEO_Robots {

	/**
	 * Post meta that turns one URL off.
	 */
	const META_NOINDEX = '_lynbro_seo_noindex';

	/**
	 * Post types that are never worth offering in the UI: WordPress's own
	 * plumbing, which is not public anyway.
	 *
	 * @var array<int,string>
	 */
	private static $skip_types = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' );

	/**
	 * Every rule this site can express, as key => human label.
	 *
	 * Built from the live site rather than from a fixed list, because the whole
	 * point is the types the theme invented.
	 *
	 * @return array<string,array<string,string>> Group label => (key => label).
	 */
	public static function available_rules() {
		$groups = array();

		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, self::$skip_types, true ) ) {
				continue;
			}
			$types[ 'post_type:' . $type->name ] = $type->labels->name . ' (' . $type->name . ')';
		}
		$groups['content'] = $types;

		$archives = array();
		foreach ( get_post_types(
			array(
				'public'      => true,
				'has_archive' => true,
			),
			'objects'
		) as $type ) {
			if ( in_array( $type->name, self::$skip_types, true ) ) {
				continue;
			}
			$archives[ 'ptarchive:' . $type->name ] = $type->labels->name . ' (' . $type->name . ')';
		}
		$groups['post_type_archives'] = $archives;

		$taxes = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$taxes[ 'tax:' . $tax->name ] = $tax->labels->name . ' (' . $tax->name . ')';
		}
		$groups['taxonomies'] = $taxes;

		$groups['special'] = array(
			'author'   => __( 'Author archives', 'lynbro-seo-schema' ),
			'date'     => __( 'Date archives', 'lynbro-seo-schema' ),
			'search'   => __( 'Search results', 'lynbro-seo-schema' ),
			'notfound' => __( '404 pages', 'lynbro-seo-schema' ),
			'paged'    => __( 'Page 2 and beyond of any archive', 'lynbro-seo-schema' ),
		);

		return $groups;
	}

	/**
	 * Should this request be kept out of the index?
	 *
	 * @param Lynbro_SEO_Context|null $context Request; the current one when null.
	 * @return bool
	 */
	public static function is_noindex( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$reason = self::reason( $context );

		/**
		 * Filter the final indexing decision.
		 *
		 * @param bool                $noindex Whether to emit noindex.
		 * @param string              $reason  Machine-readable reason, '' when indexable.
		 * @param Lynbro_SEO_Context  $context The request.
		 */
		return (bool) apply_filters( 'lynbro_seo_noindex', '' !== $reason, $reason, $context );
	}

	/**
	 * Why this URL is (or is not) excluded — machine-readable, so it can be
	 * shown on screen without freezing a translated sentence into the answer.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return string Empty when the URL is indexable.
	 */
	public static function reason( $context ) {
		// The site's own privacy switch outranks everything we might think.
		if ( ! get_option( 'blog_public' ) ) {
			return 'site_private';
		}

		if ( 'notfound' === $context->type ) {
			return 'notfound';
		}

		if ( $context->post instanceof WP_Post ) {
			if ( get_post_meta( $context->post->ID, self::META_NOINDEX, true ) ) {
				return 'post_meta';
			}
			if ( 'publish' !== $context->post->post_status && ! is_preview() ) {
				return 'not_published';
			}
			if ( ! empty( $context->post->post_password ) ) {
				return 'password_protected';
			}
			// Yoast's "index anyway" (robots-noindex = 2): the owner said this
			// one URL beats the rule for its type. Honour it, or the import
			// silently hides pages that were deliberately visible.
			if ( get_post_meta( $context->post->ID, '_lynbro_seo_index', true ) ) {
				return '';
			}
		}

		$rules = Lynbro_SEO_Settings::get( 'noindex', array() );
		$rules = is_array( $rules ) ? $rules : array();

		if ( $context->paged > 1 && ! empty( $rules['paged'] ) ) {
			return 'paged';
		}

		$key = $context->rule_key();
		if ( '' !== $key && ! empty( $rules[ $key ] ) ) {
			return 'rule:' . $key;
		}

		// Search results are noise in an index whatever the owner ticked, but
		// only say so when they have not deliberately allowed them.
		if ( 'search' === $context->type && ! isset( $rules['search'] ) ) {
			return 'search_default';
		}

		return '';
	}

	/**
	 * The `robots` meta content for this request.
	 *
	 * @param Lynbro_SEO_Context|null $context Request.
	 * @return string
	 */
	public static function directives( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		if ( self::is_noindex( $context ) ) {
			$parts = array( 'noindex', 'follow' );
		} else {
			$parts = array( 'index', 'follow', 'max-image-preview:large', 'max-snippet:-1', 'max-video-preview:-1' );
		}

		if ( $context->post instanceof WP_Post && get_post_meta( $context->post->ID, '_lynbro_seo_nofollow', true ) ) {
			$parts   = array_values( array_diff( $parts, array( 'follow' ) ) );
			$parts[] = 'nofollow';
		}

		/**
		 * Filter the robots directives before they are printed.
		 *
		 * @param array<int,string>  $parts   Directive list.
		 * @param Lynbro_SEO_Context $context The request.
		 */
		$parts = (array) apply_filters( 'lynbro_seo_robots', $parts, $context );

		return implode( ', ', array_unique( array_filter( array_map( 'strval', $parts ) ) ) );
	}

	/**
	 * Is this post type excluded wholesale? Used by the sitemap, which cannot
	 * build a context per candidate URL without querying the world.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function post_type_excluded( $post_type ) {
		$rules = Lynbro_SEO_Settings::get( 'noindex', array() );
		return is_array( $rules ) && ! empty( $rules[ 'post_type:' . $post_type ] );
	}

	/**
	 * Is this taxonomy excluded wholesale?
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	public static function taxonomy_excluded( $taxonomy ) {
		$rules = Lynbro_SEO_Settings::get( 'noindex', array() );
		return is_array( $rules ) && ! empty( $rules[ 'tax:' . $taxonomy ] );
	}
}
