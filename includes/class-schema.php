<?php
/**
 * The schema graph, and the seam the rest of the suite plugs into.
 *
 * This is the part no standalone SEO plugin can copy. Yoast cannot describe a
 * Danish address it has never validated, an opening-hours table it does not
 * own, or a rating it did not fetch — not because it is unable, but because it
 * has no such neighbours. We do: Reviews Cache knows the rating, Danadresse
 * knows the address is real, Soge Lookup knows the CVR. So the graph is not a
 * fixed list of nodes; it is a registry other plugins write into.
 *
 * The contract is the FILTER, never this class. Nothing else in the suite may
 * call `Lynbro_SEO_Schema::` directly or vendor a copy of it: that is exactly
 * the trap Action Scheduler set for WooCommerce, where a registry class arrived
 * from whichever copy loaded first and a newly added method fatal-errored on
 * sites that also had an older sibling. A filter has no such failure mode —
 * absent, it simply does nothing.
 *
 *     add_filter( 'lynbro_seo_schema_graph', function ( $graph, $context ) {
 *         $graph[] = array(
 *             '@type'  => 'AggregateRating',
 *             '@id'    => home_url( '/#rating' ),
 *             'itemReviewed' => array( '@id' => lynbro_seo_publisher_id() ),
 *             'ratingValue'  => 4.8,
 *             'reviewCount'  => 213,
 *         );
 *         return $graph;
 *     }, 10, 2 );
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the JSON-LD graph for one request.
 */
class Lynbro_SEO_Schema {

	/**
	 * Build the whole graph.
	 *
	 * @param Lynbro_SEO_Context|null $context Request; the current one when null.
	 * @return array<int,array<string,mixed>>
	 */
	public static function graph( $context = null ) {
		if ( null === $context ) {
			$context = Lynbro_SEO_Context::current();
		}

		$graph = array();

		// The logo is its own node rather than an object nested inside the
		// organisation, so that `logo` and `image` can both point at one
		// identity instead of describing the same file twice.
		$logo = self::logo_node();
		if ( $logo ) {
			$graph[] = $logo;
		}

		$publisher = self::publisher();
		if ( $publisher ) {
			$graph[] = $publisher;
		}

		$graph[] = self::website();

		$image = self::primary_image( $context );
		if ( $image ) {
			$graph[] = $image;
		}

		$page = self::web_page( $context );
		if ( $page ) {
			$graph[] = $page;
		}

		$crumbs = self::breadcrumbs( $context );
		if ( $crumbs ) {
			$graph[] = $crumbs;
		}

		if ( 'singular' === $context->type && $context->post instanceof WP_Post && 'post' === $context->post_type ) {
			$article = self::article( $context->post );
			if ( $article ) {
				$graph[] = $article;
			}
		}

		$faq = self::faq( $context, $page );
		if ( $faq ) {
			$graph[] = $faq;
		}

		$howto = self::howto( $context, $page );
		if ( $howto ) {
			$graph[] = $howto;
		}

		$service = self::service( $context, $page );
		if ( $service ) {
			$graph[] = $service;
		}

		/**
		 * Add nodes to the JSON-LD graph.
		 *
		 * This is the suite's extension point: every Lynbro plugin that knows
		 * something schema.org can express appends its node here. Link to the
		 * publisher with `lynbro_seo_publisher_id()` rather than repeating the
		 * organisation, so Google sees one entity and not five.
		 *
		 * @param array<int,array<string,mixed>> $graph   Nodes so far.
		 * @param Lynbro_SEO_Context             $context The request being rendered.
		 */
		$graph = (array) apply_filters( 'lynbro_seo_schema_graph', $graph, $context );

		$clean = array();
		foreach ( $graph as $node ) {
			$node = self::prune( $node );
			if ( is_array( $node ) && ! empty( $node ) && isset( $node['@type'] ) ) {
				$clean[] = $node;
			}
		}

		return array_values( $clean );
	}

	/**
	 * The `@id` everything else points at: this site's publisher.
	 *
	 * @return string
	 */
	public static function publisher_id() {
		$kind = Lynbro_SEO_Settings::get( 'org_kind', 'company' );
		return self::publisher_url() . ( 'person' === $kind ? '#person' : '#organization' );
	}

	/**
	 * The publisher's own address: the setting `org_url` when given, else this site.
	 *
	 * On a network of sites run by one company (best-choice.dk and its direction
	 * subsites) every site names the same publisher. With `org_url` set once as a
	 * network default, they all point at one entity — https://best-choice.dk/#organization
	 * — instead of describing sixty companies that happen to share a CVR.
	 *
	 * @return string With a trailing slash.
	 */
	public static function publisher_url() {
		$url = (string) Lynbro_SEO_Settings::get( 'org_url', '' );
		return trailingslashit( '' !== $url ? $url : home_url( '/' ) );
	}

	/**
	 * The Organization (or Person) behind the site.
	 *
	 * Used on 7 of our 7 sites, and the one node the plugin was missing.
	 * `logo` is emitted both as an ImageObject node and as `image`, which is
	 * what Google's own documentation asks for and what its Rich Results test
	 * looks for.
	 *
	 * @return array<string,mixed>
	 */
	public static function publisher() {
		$settings = Lynbro_SEO_Settings::all();
		$kind     = 'person' === $settings['org_kind'] ? 'person' : 'company';
		$name     = '' !== trim( (string) $settings['org_name'] ) ? $settings['org_name'] : Lynbro_SEO_Settings::bloginfo( 'name' );

		if ( 'person' === $kind ) {
			$node = array(
				'@type' => 'Person',
				'@id'   => self::publisher_id(),
				'name'  => $name,
				'url'   => self::publisher_url(),
			);
		} else {
			$type = array( 'Organization' );
			if ( '' !== (string) $settings['org_local_type'] ) {
				$type[] = (string) $settings['org_local_type'];
			}
			$node = array(
				// A single string when generic; ["Organization","BeautySalon"]
				// when the owner picked a local type, so the page is both a
				// valid Organization and eligible for local results.
				'@type' => count( $type ) > 1 ? $type : 'Organization',
				'@id'   => self::publisher_id(),
				'name'  => $name,
				'url'   => self::publisher_url(),
			);
		}

		if ( '' !== (string) $settings['org_alt_name'] ) {
			$node['alternateName'] = $settings['org_alt_name'];
		}

		$logo = self::logo_node();
		if ( $logo ) {
			$node['logo']  = array( '@id' => $logo['@id'] );
			$node['image'] = array( '@id' => $logo['@id'] );
		}

		if ( '' !== (string) $settings['org_phone'] ) {
			$node['telephone'] = $settings['org_phone'];
		}
		if ( '' !== (string) $settings['org_email'] ) {
			$node['email'] = $settings['org_email'];
		}
		if ( '' !== (string) $settings['org_cvr'] ) {
			// Danish CVR is a VAT id; schema.org has a field for exactly this.
			$node['vatID']      = $settings['org_cvr'];
			$node['taxID']      = $settings['org_cvr'];
			$node['identifier'] = array(
				'@type'      => 'PropertyValue',
				'propertyID' => 'CVR',
				'value'      => $settings['org_cvr'],
			);
		}

		$address = self::address_node();
		if ( $address ) {
			$node['address'] = $address;
		}

		$geo = self::geo_node();
		if ( $geo ) {
			$node['geo'] = $geo;
		}

		$hours = self::opening_hours( (string) $settings['hours'] );
		if ( $hours ) {
			$node['openingHoursSpecification'] = $hours;
		}

		if ( '' !== (string) $settings['price_range'] ) {
			$node['priceRange'] = $settings['price_range'];
		}

		$social = is_array( $settings['social'] ) ? array_values( $settings['social'] ) : array();
		if ( $social ) {
			$node['sameAs'] = $social;
		}

		/**
		 * Filter the publisher node before it enters the graph.
		 *
		 * @param array<string,mixed> $node The Organization or Person.
		 */
		return (array) apply_filters( 'lynbro_seo_publisher_node', $node );
	}

	/**
	 * The logo as its own ImageObject, with dimensions when we know them.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function logo_node() {
		$settings = Lynbro_SEO_Settings::all();
		$url      = (string) $settings['org_logo'];
		$id       = (int) $settings['org_logo_id'];

		if ( '' === $url && $id ) {
			$url = (string) wp_get_attachment_image_url( $id, 'full' );
		}
		if ( '' === $url ) {
			return null;
		}

		$node = array(
			'@type'      => 'ImageObject',
			'@id'        => self::publisher_url() . '#logo',
			'url'        => $url,
			'contentUrl' => $url,
		);

		if ( $id ) {
			$meta = wp_get_attachment_metadata( $id );
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$node['width']  = (int) $meta['width'];
				$node['height'] = (int) $meta['height'];
			}
			$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
			if ( $alt ) {
				$node['caption'] = (string) $alt;
			}
		}

		return $node;
	}

	/**
	 * PostalAddress, when enough of it is filled in to be worth emitting.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function address_node() {
		$settings = Lynbro_SEO_Settings::all();
		$address  = array_filter(
			array(
				'streetAddress'   => (string) $settings['address_street'],
				'postalCode'      => (string) $settings['address_postal'],
				'addressLocality' => (string) $settings['address_city'],
				'addressCountry'  => (string) $settings['address_country'],
			),
			static function ( $v ) {
				return '' !== $v;
			}
		);

		// Country alone is a default, not an address.
		if ( count( $address ) < 2 ) {
			return null;
		}

		return array_merge( array( '@type' => 'PostalAddress' ), $address );
	}

	/**
	 * GeoCoordinates, when both halves are present and plausible.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function geo_node() {
		$settings = Lynbro_SEO_Settings::all();
		$lat      = (string) $settings['geo_lat'];
		$lng      = (string) $settings['geo_lng'];

		if ( '' === $lat || '' === $lng || ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}

		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return null;
		}

		return array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => $lat,
			'longitude' => $lng,
		);
	}

	/**
	 * The site itself, with the search action when search is not switched off.
	 *
	 * @return array<string,mixed>
	 */
	private static function website() {
		$locale = str_replace( '_', '-', get_locale() );

		$node = array(
			'@type'       => 'WebSite',
			'@id'         => home_url( '/#website' ),
			'url'         => home_url( '/' ),
			'name'        => '' !== (string) Lynbro_SEO_Settings::get( 'site_name', '' )
				? (string) Lynbro_SEO_Settings::get( 'site_name' )
				: Lynbro_SEO_Settings::bloginfo( 'name' ),
			'description' => Lynbro_SEO_Settings::bloginfo( 'description' ),
			'inLanguage'  => $locale,
			'publisher'   => array( '@id' => self::publisher_id() ),
		);

		$node['potentialAction'] = array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => home_url( '/?s={search_term_string}' ),
			),
			'query-input' => 'required name=search_term_string',
		);

		return $node;
	}

	/**
	 * The page being viewed.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return array<string,mixed>|null
	 */
	private static function web_page( $context ) {
		$url = Lynbro_SEO_Meta::canonical_for( $context );
		if ( '' === $url ) {
			return null;
		}

		$node = array(
			'@type'      => self::page_type( $context ),
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => Lynbro_SEO_Meta::title_for( $context ),
			'isPartOf'   => array( '@id' => home_url( '/#website' ) ),
			'inLanguage' => str_replace( '_', '-', Lynbro_SEO_Meta::page_locale() ),
		);

		$description = Lynbro_SEO_Meta::description_for( $context );
		if ( '' !== $description ) {
			$node['description'] = $description;
		}

		if ( $context->post instanceof WP_Post ) {
			$node['datePublished'] = mysql2date( 'c', $context->post->post_date_gmt, false );
			$node['dateModified']  = mysql2date( 'c', $context->post->post_modified_gmt, false );
		}

		if ( 'front' === $context->type ) {
			$node['about'] = array( '@id' => self::publisher_id() );
		}

		$image = self::primary_image( $context );
		if ( $image ) {
			$node['primaryImageOfPage'] = array( '@id' => $image['@id'] );
			$node['image']              = array( '@id' => $image['@id'] );
		}

		return $node;
	}

	/**
	 * Does this markup insert a pattern or a reusable block by reference?
	 *
	 * @param string $html Block markup.
	 * @return bool
	 */
	private static function has_block_reference( $html ) {
		return false !== strpos( $html, '<!-- wp:pattern ' ) || false !== strpos( $html, '<!-- wp:block ' );
	}

	/**
	 * Render the referenced patterns and reusable blocks of some block markup.
	 *
	 * Only the reference blocks themselves are rendered (recursively, as core
	 * does), not the page around them — a form or a query elsewhere on the page
	 * is not run a second time for the schema.
	 *
	 * @param string $html Block markup.
	 * @return string The same markup with every reference replaced by its blocks' HTML.
	 */
	private static function render_references( $html ) {
		static $depth = 0;
		if ( $depth > 3 || ! function_exists( 'parse_blocks' ) || ! function_exists( 'render_block' ) ) {
			return $html;
		}
		++$depth;
		$out = '';
		foreach ( parse_blocks( $html ) as $block ) {
			if ( in_array( $block['blockName'], array( 'core/pattern', 'core/block' ), true ) ) {
				$out .= render_block( $block );
			} elseif ( ! empty( $block['innerBlocks'] ) ) {
				$out .= self::render_references( serialize_block( $block ) );
			} else {
				$out .= (string) $block['innerHTML'];
			}
		}
		--$depth;
		return $out;
	}

	/**
	 * FAQPage built from the questions already visible on the page.
	 *
	 * Reads every `<details class="lynbro-faq-item"><summary>Q</summary>A</details>`
	 * in the post content and, on block themes, in the current template —
	 * block themes render the template before `wp_head`, but its raw markup is
	 * still in `$_wp_current_template_content`. Only what a visitor can read is
	 * described, which is what Google's structured-data policy asks for.
	 *
	 * @param Lynbro_SEO_Context        $context Request.
	 * @param array<string,mixed>|null $page    The WebPage node, if any.
	 * @return array<string,mixed>|null
	 */
	private static function faq( $context, $page ) {
		if ( ! $page || ! in_array( $context->type, array( 'front', 'singular' ), true ) ) {
			return null;
		}

		$sources = array();
		if ( isset( $GLOBALS['_wp_current_template_content'] ) && is_string( $GLOBALS['_wp_current_template_content'] ) ) {
			$sources[] = $GLOBALS['_wp_current_template_content'];
		}
		if ( $context->post instanceof WP_Post ) {
			$sources[] = (string) $context->post->post_content;
		}

		$items = array();
		foreach ( $sources as $html ) {
			// A pattern or reusable block inserted by reference (<!-- wp:pattern
			// {"slug":"lynbro-direction/faq"} /-->, <!-- wp:block {"ref":12} /-->)
			// carries its questions only once rendered.
			if ( false === strpos( $html, 'lynbro-faq-item' ) && self::has_block_reference( $html ) ) {
				$html = self::render_references( $html );
			}
			if ( false === strpos( $html, 'lynbro-faq-item' ) ) {
				continue;
			}
			preg_match_all( '#<details[^>]*class="[^"]*\blynbro-faq-item\b[^"]*"[^>]*>\s*<summary[^>]*>(.*?)</summary>(.*?)</details>#is', $html, $rows, PREG_SET_ORDER );
			foreach ( $rows as $row ) {
				$question = trim( html_entity_decode( wp_strip_all_tags( $row[1] ), ENT_QUOTES, 'UTF-8' ) );
				$answer   = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $row[2] ), ENT_QUOTES, 'UTF-8' ) ) );
				if ( '' !== $question && '' !== $answer ) {
					$items[ $question ] = $answer;
				}
			}
		}

		/**
		 * Questions and answers for the page's FAQPage node.
		 *
		 * @param array<string,string> $items   Question => answer, as found on the page.
		 * @param Lynbro_SEO_Context   $context The request being rendered.
		 */
		$items = (array) apply_filters( 'lynbro_seo_faq_items', $items, $context );
		if ( empty( $items ) ) {
			return null;
		}

		$questions = array();
		foreach ( array_slice( $items, 0, 30, true ) as $question => $answer ) {
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => (string) $question,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => (string) $answer,
				),
			);
		}

		return array(
			'@type'      => 'FAQPage',
			'@id'        => $page['url'] . '#faq',
			'isPartOf'   => array( '@id' => $page['@id'] ),
			'inLanguage' => $page['inLanguage'],
			'mainEntity' => $questions,
		);
	}

	/**
	 * The page's raw markup to read visible content from: the current block
	 * template and the post content, with patterns/reusable blocks inserted by
	 * reference rendered when they may hold what is looked for.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @param string             $needle  Marker the content must contain.
	 * @return string[]
	 */
	private static function sources_with( $context, $needle ) {
		$sources = array();
		if ( isset( $GLOBALS['_wp_current_template_content'] ) && is_string( $GLOBALS['_wp_current_template_content'] ) ) {
			$sources[] = $GLOBALS['_wp_current_template_content'];
		}
		if ( $context->post instanceof WP_Post ) {
			$sources[] = (string) $context->post->post_content;
		}
		$out = array();
		foreach ( $sources as $html ) {
			if ( false === strpos( $html, $needle ) && self::has_block_reference( $html ) ) {
				$html = self::render_references( $html );
			}
			if ( false !== strpos( $html, $needle ) ) {
				$out[] = $html;
			}
		}
		return $out;
	}

	/**
	 * Plain text of a piece of markup.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function text( $html ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * HowTo built from the first visible step list on the page
	 * (`<ol class="is-style-steps">`, as the Lynbro themes and direction kit write
	 * steps), with at least three steps. Its name is the nearest h2 above the list,
	 * or the page title; a step's name is its bold lead (or its first sentence).
	 *
	 * @param Lynbro_SEO_Context        $context Request.
	 * @param array<string,mixed>|null $page    The WebPage node, if any.
	 * @return array<string,mixed>|null
	 */
	private static function howto( $context, $page ) {
		if ( ! $page || ! in_array( $context->type, array( 'front', 'singular' ), true ) ) {
			return null;
		}
		$name  = '';
		$steps = array();
		foreach ( self::sources_with( $context, 'is-style-steps' ) as $html ) {
			if ( ! preg_match( '#<ol[^>]*class="[^"]*\bis-style-steps\b[^"]*"[^>]*>(.*?)</ol>#is', $html, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			preg_match_all( '#<li[^>]*>(.*?)</li>#is', $m[1][0], $items );
			$found = array();
			foreach ( $items[1] as $li ) {
				$lead = '';
				if ( preg_match( '#^\s*<strong[^>]*>(.*?)</strong>(.*)$#is', $li, $parts ) ) {
					$lead = self::text( $parts[1] );
					$text = self::text( $parts[2] );
				} else {
					$text = self::text( $li );
					$lead = preg_match( '/^(.{3,120}?[.!?])\s/u', $text . ' ', $first ) ? trim( $first[1] ) : $text;
				}
				if ( '' === $text ) {
					$text = $lead;
				}
				if ( '' !== $lead ) {
					$found[] = array(
						'name' => $lead,
						'text' => $text,
					);
				}
			}
			if ( count( $found ) < 3 ) {
				continue;
			}
			$before = substr( $html, 0, (int) $m[0][1] );
			if ( preg_match_all( '#<h2[^>]*>(.*?)</h2>#is', $before, $heads ) && $heads[1] ) {
				$name = self::text( end( $heads[1] ) );
			}
			$steps = $found;
			break;
		}

		/**
		 * Steps for the page's HowTo node (each: name, text).
		 *
		 * @param array<int,array{name:string,text:string}> $steps   As found on the page.
		 * @param Lynbro_SEO_Context                        $context The request being rendered.
		 */
		$steps = (array) apply_filters( 'lynbro_seo_howto_steps', $steps, $context );
		if ( count( $steps ) < 3 ) {
			return null;
		}

		$out = array();
		foreach ( array_values( array_slice( $steps, 0, 30 ) ) as $i => $step ) {
			$out[] = array(
				'@type'    => 'HowToStep',
				'position' => $i + 1,
				'name'     => (string) ( $step['name'] ?? '' ),
				'text'     => (string) ( $step['text'] ?? '' ),
			);
		}
		return array(
			'@type'      => 'HowTo',
			'@id'        => $page['url'] . '#howto',
			'name'       => '' !== $name ? $name : (string) ( $page['name'] ?? '' ),
			'isPartOf'   => array( '@id' => $page['@id'] ),
			'inLanguage' => $page['inLanguage'],
			'step'       => $out,
		);
	}

	/**
	 * The amount in a localised price text: "1.995" and "45,27" (da), "1,995" and
	 * "45.27" (en), "1 995" and "45,27" (uk, a space between thousands).
	 *
	 * @param string $text Price text.
	 * @param string $lang Page language (da|en|uk|…).
	 * @return float|null
	 */
	public static function price_amount( $text, $lang = 'da' ) {
		$text = str_replace( array( "\u{00A0}", "\u{202F}", "\u{2009}" ), ' ', (string) $text );
		if ( ! preg_match( '/\d{1,3}(?:[ .,]\d{3})+(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?/u', $text, $m ) ) {
			return null;
		}
		$n = str_replace( ' ', '', $m[0] );
		$dot   = strrpos( $n, '.' );
		$comma = strrpos( $n, ',' );
		if ( false !== $dot && false !== $comma ) {
			$dec = max( $dot, $comma );
			$n   = str_replace( array( '.', ',' ), '', substr( $n, 0, $dec ) ) . '.' . substr( $n, $dec + 1 );
		} elseif ( false !== $dot || false !== $comma ) {
			$sep   = false !== $dot ? '.' : ',';
			$after = strlen( $n ) - (int) strrpos( $n, $sep ) - 1;
			// Three digits after the only separator: thousands, except a dot in
			// English ("1.995" is not written there) — and a comma in English is thousands.
			$is_thousands = 3 === $after && ! ( 'en' === $lang && '.' === $sep ) || ( 'en' === $lang && ',' === $sep && 3 === $after );
			$n            = $is_thousands ? str_replace( $sep, '', $n ) : str_replace( $sep, '.', str_replace( '.' === $sep ? ',' : '.', '', $n ) );
		}
		return is_numeric( $n ) ? (float) $n : null;
	}

	/**
	 * A price as schema.org reads it, from a visible price text such as
	 * "fra 3.995 kr. ekskl. moms", "45,27 kr. ekskl. moms pr. bruger/md.",
	 * "from 1,995 DKK excl. VAT per month" or "від 1 995 кр.".
	 *
	 * @param string     $text   Price text.
	 * @param string     $lang   Page language.
	 * @param float|null $amount Amount given by the markup (data-price-dkk), if any.
	 * @return array<string,mixed>|null UnitPriceSpecification, or null when no amount is found.
	 */
	public static function price_spec( $text, $lang = 'da', $amount = null ) {
		$text   = trim( (string) $text );
		$amount = null !== $amount ? (float) $amount : self::price_amount( $text, $lang );
		if ( null === $amount ) {
			return null;
		}
		$spec = array(
			'@type'         => 'UnitPriceSpecification',
			'priceCurrency' => 'DKK',
		);
		$from = (bool) preg_match( '/^\s*(fra|from|від|ab)\b/iu', $text );
		$spec[ $from ? 'minPrice' : 'price' ] = $amount;
		if ( preg_match( '/(ekskl|excl|без\s+ПДВ)/iu', $text ) ) {
			$spec['valueAddedTaxIncluded'] = false;
		} elseif ( preg_match( '/(inkl|incl|з\s+ПДВ)/iu', $text ) ) {
			$spec['valueAddedTaxIncluded'] = true;
		}
		if ( preg_match( '#((?:pr\.|per|за)\s+\S.*|/\s*(?:md|måned|mdr|år|time|month|year|hour|міс)\b.*)$#iu', $text, $unit ) ) {
			$spec['unitText'] = trim( $unit[1] );
		}
		return $spec;
	}

	/**
	 * Packages on a page: the cards in `#pakker` (or, without that section, the
	 * cards that carry a `.lbd-price`). A card with a price proposal that is not
	 * approved yet ("Prisforslag", class is-style-meta) is listed without a price.
	 *
	 * @param string $html Markup.
	 * @return array<int,array{name:string,price:string,amount:float|null}>
	 */
	public static function packages( $html ) {
		$html  = (string) $html;
		$start = strpos( $html, 'id="pakker"' );
		if ( false !== $start ) {
			$end  = strpos( $html, '</section>', $start );
			$html = substr( $html, $start, false === $end ? null : $end - $start );
		} elseif ( false === strpos( $html, 'lbd-price' ) ) {
			return array();
		}
		$chunks = preg_split( '#(?=<div[^>]*class="[^"]*\bis-style-card\b)#i', $html );
		$out    = array();
		foreach ( array_slice( (array) $chunks, 1 ) as $card ) {
			if ( ! preg_match( '#<h3[^>]*>(.*?)</h3>#is', $card, $h ) ) {
				continue;
			}
			$name   = self::text( $h[1] );
			$price  = '';
			$amount = null;
			// The kit marks a price that is not approved yet with an is-style-meta note.
			$open = false !== stripos( $card, 'is-style-meta' );
			if ( ! $open && preg_match( '#<([a-z]+)([^>]*class="[^"]*\blbd-price\b[^"]*"[^>]*)>(.*?)</\1>#is', $card, $p ) ) {
				$price = self::text( $p[3] );
				// On the price element or inside it (the kit puts it on an inner span,
				// since a paragraph block keeps only its inner markup).
				if ( preg_match( '#data-price-dkk="([0-9.]+)"#', $p[2] . $p[3], $d ) ) {
					$amount = (float) $d[1];
				}
			}
			if ( '' !== $name ) {
				$out[] = array(
					'name'   => $name,
					'price'  => $price,
					'amount' => $amount,
				);
			}
		}
		return $out;
	}

	/**
	 * Service: the front page of a subsite in a network (each direction site is one
	 * service), and any page with a `#pakker` section. Provider = the publisher;
	 * packages become an OfferCatalog, with prices only where approved.
	 *
	 * @param Lynbro_SEO_Context        $context Request.
	 * @param array<string,mixed>|null $page    The WebPage node, if any.
	 * @return array<string,mixed>|null
	 */
	private static function service( $context, $page ) {
		if ( ! $page || ! in_array( $context->type, array( 'front', 'singular' ), true ) ) {
			return null;
		}
		$sources   = self::sources_with( $context, 'id="pakker"' );
		$subsite   = 'front' === $context->type && is_multisite() && ! is_main_site();
		if ( ! $subsite && ! $sources ) {
			return null;
		}

		$packages = array();
		foreach ( $sources ? $sources : self::sources_with( $context, 'lbd-price' ) as $html ) {
			$packages = array_merge( $packages, self::packages( $html ) );
		}

		$langs = array();
		if ( function_exists( 'lynbro_translate_languages' ) ) {
			$langs = array_keys( (array) lynbro_translate_languages() );
		}
		if ( ! $langs ) {
			$langs = array( substr( (string) get_locale(), 0, 2 ) );
		}

		$lang = function_exists( 'lynbro_translate_current_language' ) ? (string) lynbro_translate_current_language() : '';
		if ( '' === $lang ) {
			$lang = substr( (string) get_locale(), 0, 2 );
		}

		$name    = Lynbro_SEO_Settings::bloginfo( 'name' );
		$tagline = Lynbro_SEO_Settings::bloginfo( 'description' );
		$node    = array(
			'@type'             => 'Service',
			'@id'               => home_url( '/' ) . '#service',
			'name'              => $name,
			'serviceType'       => '' !== $tagline ? $tagline : $name,
			'description'       => $tagline,
			'url'               => home_url( '/' ),
			'areaServed'        => array(
				'@type' => 'Country',
				'name'  => 'Denmark',
			),
			'availableLanguage' => array_values( $langs ),
		);
		if ( self::publisher() ) {
			$node['provider'] = array( '@id' => self::publisher_id() );
		}
		if ( $packages ) {
			$offers = array();
			foreach ( $packages as $package ) {
				$offer = array(
					'@type'       => 'Offer',
					'itemOffered' => array(
						'@type' => 'Service',
						'name'  => $package['name'],
					),
				);
				$spec = '' !== $package['price'] ? self::price_spec( $package['price'], $lang, $package['amount'] ?? null ) : null;
				if ( $spec ) {
					$offer['priceSpecification'] = $spec;
					$offer['priceCurrency']      = 'DKK';
					if ( isset( $spec['price'] ) ) {
						$offer['price'] = $spec['price'];
					}
				}
				$offers[] = $offer;
			}
			$node['hasOfferCatalog'] = array(
				'@type'           => 'OfferCatalog',
				'name'            => $name,
				'itemListElement' => $offers,
			);
		}

		/**
		 * The Service node (return null to leave it out on this site or page).
		 *
		 * @param array<string,mixed>|null $node    Node.
		 * @param Lynbro_SEO_Context       $context The request being rendered.
		 */
		$node = apply_filters( 'lynbro_seo_service_node', $node, $context );
		return is_array( $node ) ? $node : null;
	}

	/**
	 * The page's featured image, as a node other nodes can point at.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return array<string,mixed>|null
	 */
	private static function primary_image( $context ) {
		if ( ! $context->post instanceof WP_Post || ! has_post_thumbnail( $context->post ) ) {
			return null;
		}

		$url = (string) get_the_post_thumbnail_url( $context->post, 'full' );
		if ( '' === $url ) {
			return null;
		}

		$node = array(
			'@type'      => 'ImageObject',
			'@id'        => Lynbro_SEO_Meta::canonical_for( $context ) . '#primaryimage',
			'url'        => $url,
			'contentUrl' => $url,
		);

		$attachment_id = (int) get_post_thumbnail_id( $context->post );
		if ( $attachment_id ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$node['width']  = (int) $meta['width'];
				$node['height'] = (int) $meta['height'];
			}
			$alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
			if ( $alt ) {
				$node['caption'] = (string) $alt;
			}
		}

		return $node;
	}

	/**
	 * Which flavour of WebPage this request is.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return string
	 */
	private static function page_type( $context ) {
		switch ( $context->type ) {
			case 'search':
				return 'SearchResultsPage';
			case 'term':
			case 'author':
			case 'date':
			case 'home':
			case 'post_type_archive':
				return 'CollectionPage';
			case 'singular':
				// Plain WebPage for every singular URL. Yoast's per-type schema
				// setting defaults to WebPage too, and the sites being migrated
				// all had it that way; inventing ItemPage here would change
				// their markup for no gain.
				return 'WebPage';
		}
		return 'WebPage';
	}

	/**
	 * BreadcrumbList — used on 7 of our 7 sites, so it is never optional.
	 *
	 * @param Lynbro_SEO_Context $context Request.
	 * @return array<string,mixed>|null
	 */
	private static function breadcrumbs( $context ) {
		$trail = Lynbro_SEO_Breadcrumbs::trail( $context );
		if ( count( $trail ) < 2 ) {
			return null;
		}

		$items    = array();
		$position = 1;
		foreach ( $trail as $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $position,
				'name'     => $crumb['name'],
			);
			// The last crumb is the current page: schema.org asks for no `item`
			// on it, because it would point at itself.
			if ( '' !== $crumb['url'] && $position < count( $trail ) ) {
				$item['item'] = $crumb['url'];
			}
			$items[] = $item;
			++$position;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => Lynbro_SEO_Meta::canonical_for( $context ) . '#breadcrumb',
			'itemListElement' => $items,
		);
	}

	/**
	 * Article, for blog posts.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>|null
	 */
	private static function article( $post ) {
		$url = (string) get_permalink( $post );

		$node = array(
			'@type'            => 'Article',
			'@id'              => $url . '#article',
			'headline'         => get_the_title( $post ),
			'datePublished'    => mysql2date( 'c', $post->post_date_gmt, false ),
			'dateModified'     => mysql2date( 'c', $post->post_modified_gmt, false ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'isPartOf'         => array( '@id' => $url . '#webpage' ),
			'publisher'        => array( '@id' => self::publisher_id() ),
			'author'           => array(
				'@type' => 'Person',
				'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'url'   => get_author_posts_url( (int) $post->post_author ),
			),
		);

		if ( has_post_thumbnail( $post ) ) {
			$node['image'] = (string) get_the_post_thumbnail_url( $post, 'full' );
		}

		$terms = get_the_terms( $post, 'category' );
		if ( is_array( $terms ) && $terms ) {
			$node['articleSection'] = implode( ', ', wp_list_pluck( $terms, 'name' ) );
		}

		return $node;
	}

	/**
	 * Opening hours, one rule per line: "Tue-Sat 10:00-18:00".
	 *
	 * @param string $raw Textarea contents.
	 * @return array<int,array<string,mixed>>
	 */
	public static function opening_hours( $raw ) {
		$days  = array(
			'mon' => 'Monday',
			'tue' => 'Tuesday',
			'wed' => 'Wednesday',
			'thu' => 'Thursday',
			'fri' => 'Friday',
			'sat' => 'Saturday',
			'sun' => 'Sunday',
		);
		$order = array_values( $days );
		$rules = array();

		foreach ( preg_split( '/\r?\n/', trim( (string) $raw ) ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^([A-Za-z,\-]+)\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $line, $m ) ) {
				continue;
			}

			$named = array();
			foreach ( explode( ',', strtolower( $m[1] ) ) as $part ) {
				$part = trim( $part );
				if ( false !== strpos( $part, '-' ) ) {
					$pair = array_map( 'trim', explode( '-', $part, 2 ) );
					$from = isset( $days[ $pair[0] ] ) ? array_search( $days[ $pair[0] ], $order, true ) : false;
					$to   = isset( $days[ $pair[1] ] ) ? array_search( $days[ $pair[1] ], $order, true ) : false;
					if ( false !== $from && false !== $to && $from <= $to ) {
						for ( $i = $from; $i <= $to; $i++ ) {
							$named[] = $order[ $i ];
						}
					}
				} elseif ( isset( $days[ $part ] ) ) {
					$named[] = $days[ $part ];
				}
			}

			if ( ! $named ) {
				continue;
			}

			$rules[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_values( array_unique( $named ) ),
				'opens'     => $m[2],
				'closes'    => $m[3],
			);
		}

		return $rules;
	}

	/**
	 * Drop empty branches so the output has no `"telephone": ""` noise.
	 *
	 * @param mixed $value Node or leaf.
	 * @return mixed
	 */
	private static function prune( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$out = array();
		foreach ( $value as $key => $item ) {
			$item = self::prune( $item );
			if ( null === $item || '' === $item || array() === $item ) {
				continue;
			}
			$out[ $key ] = $item;
		}
		return $out;
	}
}

/**
 * The `@id` of this site's publisher, for other plugins to point at.
 *
 * A function, not a class method, on purpose: a plugin that calls it can guard
 * with `function_exists()` and keep working when Lynbro SEO is not installed.
 *
 * @return string
 */
function lynbro_seo_publisher_id() {
	return Lynbro_SEO_Schema::publisher_id();
}
