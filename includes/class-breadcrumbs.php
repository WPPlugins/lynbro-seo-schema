<?php
/**
 * Breadcrumbs — the one thing all seven of our sites switched on in Yoast.
 *
 * Two consumers, one trail: the JSON-LD graph and the theme. Themes that were
 * built against Yoast call `yoast_breadcrumb()` in a template file, so a
 * drop-in `lynbro_seo_breadcrumb()` is what makes swapping the plugin out a
 * matter of one line rather than a theme edit — and a shortcode covers the
 * page builders, where the trail is placed in a widget.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and renders the breadcrumb trail.
 */
class Lynbro_SEO_Breadcrumbs {

	/**
	 * Register the shortcode.
	 *
	 * @return void
	 */
	public function __construct() {
		add_shortcode( 'lynbro_breadcrumb', array( $this, 'shortcode' ) );
	}

	/**
	 * Render for a shortcode.
	 *
	 * @param array<string,mixed> $atts Shortcode attributes (unused).
	 * @return string
	 */
	public function shortcode( $atts = array() ) {
		unset( $atts );
		return self::render( false );
	}

	/**
	 * The trail as data: a list of `name` / `url` pairs, current page last.
	 *
	 * @param Lynbro_SEO_Context|null $context Request; the current one when null.
	 * @return array<int,array<string,string>>
	 */
	public static function trail( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$trail = array(
			array(
				'name' => __( 'Home', 'lynbro-seo-schema' ),
				'url'  => home_url( '/' ),
			),
		);

		switch ( $context->type ) {
			case 'front':
				$trail = array();
				break;

			case 'home':
				$page_for_posts = (int) get_option( 'page_for_posts' );
				if ( $page_for_posts ) {
					$trail[] = array(
						'name' => (string) get_the_title( $page_for_posts ),
						'url'  => (string) get_permalink( $page_for_posts ),
					);
				}
				break;

			case 'singular':
				$trail = array_merge( $trail, self::singular_trail( $context->post ) );
				break;

			case 'term':
				$trail = array_merge( $trail, self::term_trail( $context->term ) );
				break;

			case 'author':
				if ( $context->author instanceof WP_User ) {
					$trail[] = array(
						'name' => (string) $context->author->display_name,
						'url'  => (string) get_author_posts_url( (int) $context->author->ID ),
					);
				}
				break;

			case 'date':
				$trail[] = array(
					'name' => $context->date_label,
					'url'  => '',
				);
				break;

			case 'search':
				$trail[] = array(
					/* translators: %s: the phrase that was searched for. */
					'name' => sprintf( __( 'Search for “%s”', 'lynbro-seo-schema' ), get_search_query() ),
					'url'  => '',
				);
				break;

			case 'notfound':
				$trail[] = array(
					'name' => __( 'Page not found', 'lynbro-seo-schema' ),
					'url'  => '',
				);
				break;

			case 'post_type_archive':
				$type = get_post_type_object( $context->post_type );
				if ( $type ) {
					$trail[] = array(
						'name' => (string) $type->labels->name,
						'url'  => (string) get_post_type_archive_link( $context->post_type ),
					);
				}
				break;
		}

		/**
		 * Filter the breadcrumb trail.
		 *
		 * @param array<int,array<string,string>> $trail   Crumbs, current page last.
		 * @param Lynbro_SEO_Context              $context The request.
		 */
		return (array) apply_filters( 'lynbro_seo_breadcrumb_trail', $trail, $context );
	}

	/**
	 * Ancestors, then the post itself.
	 *
	 * @param WP_Post|null $post Post.
	 * @return array<int,array<string,string>>
	 */
	private static function singular_trail( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		$crumbs = array();

		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$crumbs[] = array(
					'name' => (string) get_the_title( $ancestor_id ),
					'url'  => (string) get_permalink( $ancestor_id ),
				);
			}
		} else {
			$archive = get_post_type_archive_link( $post->post_type );
			if ( $archive && 'post' !== $post->post_type ) {
				$type     = get_post_type_object( $post->post_type );
				$crumbs[] = array(
					'name' => $type ? (string) $type->labels->name : $post->post_type,
					'url'  => (string) $archive,
				);
			}
			$term = self::primary_term_of( $post );
			if ( $term instanceof WP_Term ) {
				$crumbs = array_merge( $crumbs, self::term_trail( $term ) );
			}
		}

		$crumbs[] = array(
			'name' => (string) get_the_title( $post ),
			'url'  => (string) get_permalink( $post ),
		);

		return $crumbs;
	}

	/**
	 * A term and its parents.
	 *
	 * @param WP_Term|null $term Term.
	 * @return array<int,array<string,string>>
	 */
	private static function term_trail( $term ) {
		if ( ! $term instanceof WP_Term ) {
			return array();
		}

		$chain  = array( $term );
		$parent = (int) $term->parent;
		$guard  = 0;
		while ( $parent && $guard < 10 ) {
			$ancestor = get_term( $parent, $term->taxonomy );
			if ( ! $ancestor instanceof WP_Term ) {
				break;
			}
			array_unshift( $chain, $ancestor );
			$parent = (int) $ancestor->parent;
			++$guard;
		}

		$crumbs = array();
		foreach ( $chain as $item ) {
			$link     = get_term_link( $item );
			$crumbs[] = array(
				'name' => (string) $item->name,
				'url'  => is_wp_error( $link ) ? '' : (string) $link,
			);
		}

		return $crumbs;
	}

	/**
	 * Which term to put in the trail for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return WP_Term|null
	 */
	private static function primary_term_of( $post ) {
		$taxonomies = get_object_taxonomies( $post->post_type, 'objects' );
		foreach ( $taxonomies as $taxonomy ) {
			if ( ! $taxonomy->public || ! $taxonomy->hierarchical ) {
				continue;
			}
			$primary = get_post_meta( $post->ID, '_lynbro_seo_primary_' . $taxonomy->name, true );
			if ( ! $primary ) {
				$primary = get_post_meta( $post->ID, '_yoast_wpseo_primary_' . $taxonomy->name, true );
			}
			if ( $primary ) {
				$term = get_term( (int) $primary, $taxonomy->name );
				if ( $term instanceof WP_Term ) {
					return $term;
				}
			}
			$terms = get_the_terms( $post, $taxonomy->name );
			if ( is_array( $terms ) && $terms ) {
				return reset( $terms );
			}
		}
		return null;
	}

	/**
	 * The trail as HTML.
	 *
	 * @param bool $echo Print instead of returning.
	 * @return string
	 */
	public static function render( $echo = false ) {
		$trail = self::trail();
		if ( count( $trail ) < 2 ) {
			if ( $echo ) {
				return '';
			}
			return '';
		}

		$sep   = (string) Lynbro_SEO_Settings::get( 'crumb_sep', '»' );
		$last  = count( $trail ) - 1;
		$parts = array();

		foreach ( array_values( $trail ) as $index => $crumb ) {
			if ( $index === $last || '' === $crumb['url'] ) {
				$parts[] = '<span class="lynbro-breadcrumb-current" aria-current="page">' . esc_html( $crumb['name'] ) . '</span>';
				continue;
			}
			$parts[] = '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
		}

		$html = '<nav class="lynbro-breadcrumb" aria-label="' . esc_attr__( 'Breadcrumb', 'lynbro-seo-schema' ) . '">'
			. implode( ' <span class="lynbro-breadcrumb-sep" aria-hidden="true">' . esc_html( $sep ) . '</span> ', $parts )
			. '</nav>';

		if ( $echo ) {
			// Assembled above from escaped parts only.
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return '';
		}

		return $html;
	}
}

/**
 * Print the breadcrumb trail from a theme template.
 *
 * The shape mirrors `yoast_breadcrumb()` so a theme that already calls that can
 * be pointed here with a one-line change.
 *
 * @param string $before Markup printed before the trail.
 * @param string $after  Markup printed after the trail.
 * @param bool   $echo   Print instead of returning.
 * @return string
 */
function lynbro_seo_breadcrumb( $before = '', $after = '', $echo = true ) {
	$html = Lynbro_SEO_Breadcrumbs::render( false );
	if ( '' === $html ) {
		return '';
	}
	$html = $before . $html . $after;

	if ( $echo ) {
		// $before/$after come from the theme; the trail itself is escaped.
		echo wp_kses_post( $html );
		return '';
	}

	return $html;
}
