<?php
/**
 * Template variables.
 *
 * Titles and descriptions imported from Yoast are not plain strings — they are
 * templates full of `%%title%%`-style placeholders, and 17 809 of them sit in
 * one of our own databases. Printing those literally would be a visible
 * regression on every page, so the replacer is part of the import, not a nicety.
 *
 * Our own shorter `%title%` form is accepted too, because that is what this
 * plugin's settings screen used before the import existed.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Replaces %%variables%% in a title or description template.
 */
class Lynbro_SEO_Vars {

	/**
	 * Expand a template against the current request.
	 *
	 * @param string                   $template Template text.
	 * @param Lynbro_SEO_Context|null  $context  Request context; current one when null.
	 * @return string
	 */
	public static function replace( $template, $context = null ) {
		$template = (string) $template;
		if ( '' === $template || false === strpos( $template, '%' ) ) {
			return self::decode( $template );
		}

		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$values = self::values( $context );

		/**
		 * Filter the variable table used to expand titles and descriptions.
		 *
		 * @param array<string,string>    $values  Variable name (without %%) => value.
		 * @param Lynbro_SEO_Context      $context The request being rendered.
		 */
		$values = apply_filters( 'lynbro_seo_template_vars', $values, $context );

		$out = preg_replace_callback(
			'/%%([a-z0-9_\-]+)%%|%([a-z0-9_\-]+)%/i',
			static function ( $m ) use ( $values ) {
				$name = strtolower( '' !== $m[1] ? $m[1] : ( isset( $m[2] ) ? $m[2] : '' ) );
				return isset( $values[ $name ] ) ? $values[ $name ] : '';
			},
			$template
		);

		return self::decode( self::tidy( (string) $out, $values['sep'] ) );
	}

	/**
	 * A title for a post that has none: the first words of its text, else the
	 * post type's name and the id. Never "Untitled".
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function untitled( $post ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) ) );
		if ( '' !== $text ) {
			return wp_trim_words( $text, 8, '…' );
		}
		$type = get_post_type_object( $post->post_type );
		$name = $type ? (string) $type->labels->singular_name : (string) $post->post_type;
		return $name . ' ' . $post->ID;
	}

	/**
	 * Turn HTML entities back into characters.
	 *
	 * `wptexturize()` — which runs inside `get_the_title()` — returns curly
	 * quotes and dashes as numeric entities. A title tag is not HTML content,
	 * so printing "&#8211;" there is simply printing the wrong characters, and
	 * `esc_attr()` will not fix it: it leaves existing entities alone.
	 *
	 * @param string $text Text possibly containing entities.
	 * @return string
	 */
	public static function decode( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Collapse the gaps an empty variable leaves behind.
	 *
	 * "%%title%% %%sep%% %%page%%" on an unpaged view must not render as
	 * "About us -" with a dangling separator.
	 *
	 * @param string $text Expanded template.
	 * @param string $sep  Separator character in use.
	 * @return string
	 */
	private static function tidy( $text, $sep ) {
		$quoted = preg_quote( $sep, '/' );
		$text   = preg_replace( '/\s+/u', ' ', $text );
		// Repeated separators with nothing between them.
		$text = preg_replace( '/(?:\s' . $quoted . '\s*){2,}/u', ' ' . $sep . ' ', (string) $text );
		// A separator at either end.
		$text = preg_replace( '/^(?:\s*' . $quoted . '\s*)+|(?:\s*' . $quoted . '\s*)+$/u', '', (string) $text );
		return trim( (string) $text );
	}

	/**
	 * Every variable we understand, resolved for one request.
	 *
	 * @param Lynbro_SEO_Context $context Request context.
	 * @return array<string,string>
	 */
	private static function values( $context ) {
		$settings = Lynbro_SEO_Settings::all();
		$sep      = '' !== (string) $settings['sep'] ? (string) $settings['sep'] : '-';

		$values = array(
			'sep'              => $sep,
			'sitename'         => Lynbro_SEO_Settings::bloginfo( 'name' ),
			'sitedesc'         => Lynbro_SEO_Settings::bloginfo( 'description' ),
			'currentyear'      => gmdate( 'Y' ),
			'currentmonth'     => gmdate( 'F' ),
			'currentdate'      => gmdate( get_option( 'date_format' ) ),
			'page'             => '',
			'pagenumber'       => $context->paged > 1 ? (string) $context->paged : '',
			'pagetotal'        => '',
			'title'            => '',
			'excerpt'          => '',
			'excerpt_only'     => '',
			'date'             => '',
			'modified'         => '',
			'id'               => '',
			'author'           => '',
			'category'         => '',
			'primary_category' => '',
			'tag'              => '',
			'term_title'       => '',
			'term_description' => '',
			'archive_title'    => '',
			'searchphrase'     => '',
			'pt_single'        => '',
			'pt_plural'        => '',
			'name'             => '',
			'user_description' => '',
			'caption'          => '',
		);

		if ( $context->paged > 1 ) {
			/* translators: %d: page number in a paginated archive or post. */
			$values['page'] = sprintf( __( 'Page %d', 'lynbro-seo-schema' ), $context->paged );
		}

		$post = $context->post;
		if ( $post instanceof WP_Post ) {
			// The raw title, not get_the_title(): `wptexturize` is hooked to
			// `the_title` and turns " - " into " – ". That is right for prose
			// on the page and wrong for a <title> tag, and it would have
			// silently rewritten the title of every page we migrated.
			$values['title']    = wp_strip_all_tags( (string) $post->post_title );
			if ( '' === trim( $values['title'] ) ) {
				// A type without a title field (or a post saved without one) would
				// otherwise share the bare site name with every other such post.
				$values['title'] = self::untitled( $post );
			}
			$values['id']       = (string) $post->ID;
			$values['date']     = (string) get_the_date( '', $post );
			$values['modified'] = (string) get_the_modified_date( '', $post );
			$values['name']     = (string) get_the_author_meta( 'display_name', (int) $post->post_author );
			$values['author']   = $values['name'];
			$values['caption']  = wp_strip_all_tags( (string) $post->post_excerpt );

			$excerpt                = self::excerpt( $post );
			$values['excerpt']      = $excerpt;
			$values['excerpt_only'] = wp_strip_all_tags( (string) $post->post_excerpt );

			$type_object = get_post_type_object( $post->post_type );
			if ( $type_object ) {
				$values['pt_single'] = (string) $type_object->labels->singular_name;
				$values['pt_plural'] = (string) $type_object->labels->name;
			}

			$values['category']         = self::term_list( $post, 'category' );
			$values['primary_category'] = self::primary_term( $post, 'category' );
			$values['tag']              = self::term_list( $post, 'post_tag' );
		}

		if ( $context->term instanceof WP_Term ) {
			$values['title']            = (string) $context->term->name;
			$values['term_title']       = (string) $context->term->name;
			$values['term_description'] = wp_strip_all_tags( (string) $context->term->description );
			$values['archive_title']    = (string) $context->term->name;
			$taxonomy                   = get_taxonomy( $context->term->taxonomy );
			if ( $taxonomy ) {
				$values['pt_single'] = (string) $taxonomy->labels->singular_name;
				$values['pt_plural'] = (string) $taxonomy->labels->name;
			}
		}

		if ( $context->author instanceof WP_User ) {
			$values['title']            = (string) $context->author->display_name;
			$values['name']             = (string) $context->author->display_name;
			$values['author']           = $values['name'];
			$values['archive_title']    = $values['name'];
			$values['user_description'] = wp_strip_all_tags( (string) $context->author->description );
		}

		if ( 'search' === $context->type ) {
			$values['searchphrase'] = (string) get_search_query();
			$values['title']        = $values['searchphrase'];
		}

		if ( 'post_type_archive' === $context->type && $context->post_type ) {
			$type_object = get_post_type_object( $context->post_type );
			if ( $type_object ) {
				$values['title']         = (string) $type_object->labels->name;
				$values['archive_title'] = (string) $type_object->labels->name;
				$values['pt_single']     = (string) $type_object->labels->singular_name;
				$values['pt_plural']     = (string) $type_object->labels->name;
			}
		}

		if ( 'date' === $context->type ) {
			$values['title']         = $context->date_label;
			$values['archive_title'] = $context->date_label;
			$values['date']          = $context->date_label;
		}

		if ( ! $post instanceof WP_Post && ( 'home' === $context->type || 'front' === $context->type ) ) {
			// A blog listing with no page behind it (no static front page, no
			// posts page) has no object to take a title from; its name is the
			// honest answer. A posts page has its own title ("Blog").
			$values['title'] = Lynbro_SEO_Settings::bloginfo( 'name' );
		}

		return $values;
	}

	/**
	 * A description-length excerpt for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function excerpt( $post ) {
		if ( '' !== trim( (string) $post->post_excerpt ) ) {
			return wp_strip_all_tags( (string) $post->post_excerpt );
		}
		$content = (string) $post->post_content;
		$content = strip_shortcodes( $content );
		$content = excerpt_remove_blocks( $content );
		$content = wp_strip_all_tags( $content );
		$content = preg_replace( '/\s+/u', ' ', $content );
		return trim( wp_html_excerpt( (string) $content, 155, '…' ) );
	}

	/**
	 * Comma-separated term names for a post.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $taxonomy Taxonomy name.
	 * @return string
	 */
	private static function term_list( $post, $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return '';
		}
		return implode( ', ', wp_list_pluck( $terms, 'name' ) );
	}

	/**
	 * The primary term, honouring Yoast's own marker when the site still has it.
	 *
	 * Reading `_yoast_wpseo_primary_<tax>` is deliberate: after the import the
	 * meta is still there, and it is the only record of a choice the owner made
	 * by hand. Falling back to the first term would quietly change titles.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $taxonomy Taxonomy name.
	 * @return string
	 */
	private static function primary_term( $post, $taxonomy ) {
		$primary = get_post_meta( $post->ID, '_lynbro_seo_primary_' . $taxonomy, true );
		if ( ! $primary ) {
			$primary = get_post_meta( $post->ID, '_yoast_wpseo_primary_' . $taxonomy, true );
		}
		if ( $primary ) {
			$term = get_term( (int) $primary, $taxonomy );
			if ( $term instanceof WP_Term ) {
				return (string) $term->name;
			}
		}
		$terms = taxonomy_exists( $taxonomy ) ? get_the_terms( $post, $taxonomy ) : array();
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$first = reset( $terms );
			return (string) $first->name;
		}
		return '';
	}
}
