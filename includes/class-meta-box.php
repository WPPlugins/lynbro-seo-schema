<?php
/**
 * Per-object overrides: the box on a post, and the fields on a term.
 *
 * The fields match what the Yoast importer writes, so a migrated site's editor
 * finds their own words where they left them rather than an empty form.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The editor-side fields.
 */
class Lynbro_SEO_Meta_Box {

	/**
	 * Fields shown on a post, key suffix => label.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function fields() {
		return array(
			'title'     => array(
				'label' => __( 'SEO title', 'lynbro-seo-schema' ),
				'help'  => __( 'Replaces the browser title for this URL. Around 50–60 characters. Variables such as %%title%% and %%sitename%% work here.', 'lynbro-seo-schema' ),
				'type'  => 'text',
			),
			'desc'      => array(
				'label' => __( 'Meta description', 'lynbro-seo-schema' ),
				'help'  => __( 'Used as the search snippet and for link previews. Around 120–155 characters.', 'lynbro-seo-schema' ),
				'type'  => 'textarea',
			),
			'focus_kw'  => array(
				'label' => __( 'Focus keyphrase', 'lynbro-seo-schema' ),
				'help'  => __( 'Kept for your own notes and imported from Yoast. The plugin does not grade your writing.', 'lynbro-seo-schema' ),
				'type'  => 'text',
			),
			'canonical' => array(
				'label' => __( 'Canonical URL', 'lynbro-seo-schema' ),
				'help'  => __( 'Only when this page duplicates another one. Leave empty otherwise.', 'lynbro-seo-schema' ),
				'type'  => 'url',
			),
			'og_title'  => array(
				'label' => __( 'Social title', 'lynbro-seo-schema' ),
				'help'  => __( 'Shown when the page is shared. Falls back to the SEO title.', 'lynbro-seo-schema' ),
				'type'  => 'text',
			),
			'og_desc'   => array(
				'label' => __( 'Social description', 'lynbro-seo-schema' ),
				'help'  => __( 'Shown when the page is shared. Falls back to the meta description.', 'lynbro-seo-schema' ),
				'type'  => 'textarea',
			),
			'og_image'  => array(
				'label' => __( 'Social image URL', 'lynbro-seo-schema' ),
				'help'  => __( 'Falls back to the featured image, then to the site-wide default.', 'lynbro-seo-schema' ),
				'type'  => 'url',
			),
		);
	}

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'init', array( $this, 'register_meta' ) );

		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'term_fields' ), 10, 1 );
			add_action( 'edited_' . $taxonomy, array( $this, 'save_term' ), 10, 1 );
		}
	}

	/**
	 * Add the box to every public post type.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			add_meta_box(
				'lynbro-seo',
				__( 'SEO — Lynbro', 'lynbro-seo-schema' ),
				array( $this, 'render' ),
				$type,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Expose the fields to the block editor and the REST API.
	 *
	 * @return void
	 */
	public function register_meta() {
		$keys   = array_keys( self::fields() );
		$keys[] = 'noindex';
		$keys[] = 'nofollow';

		foreach ( $keys as $field ) {
			register_post_meta(
				'',
				'_lynbro_seo_' . $field,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
						unset( $allowed, $meta_key );
						return current_user_can( 'edit_post', (int) $post_id );
					},
				)
			);
		}
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Post being edited.
	 * @return void
	 */
	public function render( $post ) {
		wp_nonce_field( 'lynbro_seo_save', 'lynbro_seo_nonce' );

		$preview = Lynbro_SEO_Vars::replace(
			(string) get_post_meta( $post->ID, '_lynbro_seo_title', true )
		);

		echo '<table class="form-table" role="presentation">';

		foreach ( self::fields() as $field => $spec ) {
			$value = (string) get_post_meta( $post->ID, '_lynbro_seo_' . $field, true );
			printf(
				'<tr><th scope="row"><label for="lynbro-seo-%1$s">%2$s</label></th><td>',
				esc_attr( $field ),
				esc_html( $spec['label'] )
			);

			if ( 'textarea' === $spec['type'] ) {
				printf(
					'<textarea id="lynbro-seo-%1$s" name="lynbro_seo[%1$s]" rows="3" class="large-text">%2$s</textarea>',
					esc_attr( $field ),
					esc_textarea( $value )
				);
			} else {
				printf(
					'<input type="%3$s" id="lynbro-seo-%1$s" name="lynbro_seo[%1$s]" value="%2$s" class="large-text" />',
					esc_attr( $field ),
					esc_attr( $value ),
					'url' === $spec['type'] ? 'url' : 'text'
				);
			}

			printf( '<p class="description">%s</p></td></tr>', esc_html( $spec['help'] ) );
		}

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="lynbro_seo[noindex]" value="1" %2$s /> %3$s</label><br /><label><input type="checkbox" name="lynbro_seo[nofollow]" value="1" %4$s /> %5$s</label></td></tr>',
			esc_html__( 'Search engines', 'lynbro-seo-schema' ),
			checked( (bool) get_post_meta( $post->ID, '_lynbro_seo_noindex', true ), true, false ),
			esc_html__( 'Keep this page out of search results (noindex)', 'lynbro-seo-schema' ),
			checked( (bool) get_post_meta( $post->ID, '_lynbro_seo_nofollow', true ), true, false ),
			esc_html__( 'Do not follow links from this page (nofollow)', 'lynbro-seo-schema' )
		);

		echo '</table>';

		if ( '' !== $preview ) {
			printf(
				'<p class="description"><strong>%s</strong> %s</p>',
				esc_html__( 'Title as it will render:', 'lynbro-seo-schema' ),
				esc_html( $preview )
			);
		}
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function save( $post_id, $post ) {
		unset( $post );

		if ( ! isset( $_POST['lynbro_seo_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lynbro_seo_nonce'] ) ), 'lynbro_seo_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Sanitised twice on purpose: once here so nothing raw is ever held, and
		// again per field below, because a URL and a paragraph do not want the
		// same treatment.
		$input = isset( $_POST['lynbro_seo'] ) && is_array( $_POST['lynbro_seo'] )
			? map_deep( wp_unslash( $_POST['lynbro_seo'] ), 'sanitize_textarea_field' )
			: array();

		foreach ( self::fields() as $field => $spec ) {
			$raw = isset( $input[ $field ] ) ? $input[ $field ] : '';
			if ( 'url' === $spec['type'] ) {
				$value = esc_url_raw( (string) $raw );
			} elseif ( 'textarea' === $spec['type'] ) {
				$value = sanitize_textarea_field( (string) $raw );
			} else {
				$value = sanitize_text_field( (string) $raw );
			}
			self::write( $post_id, '_lynbro_seo_' . $field, $value );
		}

		self::write( $post_id, '_lynbro_seo_noindex', empty( $input['noindex'] ) ? '' : '1' );
		self::write( $post_id, '_lynbro_seo_nofollow', empty( $input['nofollow'] ) ? '' : '1' );
	}

	/**
	 * The same three fields on a taxonomy term.
	 *
	 * @param WP_Term $term Term being edited.
	 * @return void
	 */
	public function term_fields( $term ) {
		if ( ! $term instanceof WP_Term ) {
			return;
		}
		wp_nonce_field( 'lynbro_seo_term', 'lynbro_seo_term_nonce' );

		$title   = (string) get_term_meta( $term->term_id, '_lynbro_seo_title', true );
		$desc    = (string) get_term_meta( $term->term_id, '_lynbro_seo_desc', true );
		$noindex = (bool) get_term_meta( $term->term_id, '_lynbro_seo_noindex', true );

		printf(
			'<tr class="form-field"><th scope="row"><label for="lynbro-seo-term-title">%1$s</label></th><td><input type="text" id="lynbro-seo-term-title" name="lynbro_seo_term[title]" value="%2$s" class="large-text" /></td></tr>',
			esc_html__( 'SEO title', 'lynbro-seo-schema' ),
			esc_attr( $title )
		);
		printf(
			'<tr class="form-field"><th scope="row"><label for="lynbro-seo-term-desc">%1$s</label></th><td><textarea id="lynbro-seo-term-desc" name="lynbro_seo_term[desc]" rows="3" class="large-text">%2$s</textarea></td></tr>',
			esc_html__( 'Meta description', 'lynbro-seo-schema' ),
			esc_textarea( $desc )
		);
		printf(
			'<tr class="form-field"><th scope="row">%1$s</th><td><label><input type="checkbox" name="lynbro_seo_term[noindex]" value="1" %2$s /> %3$s</label></td></tr>',
			esc_html__( 'Search engines', 'lynbro-seo-schema' ),
			checked( $noindex, true, false ),
			esc_html__( 'Keep this archive out of search results', 'lynbro-seo-schema' )
		);
	}

	/**
	 * Save the term fields.
	 *
	 * @param int $term_id Term id.
	 * @return void
	 */
	public function save_term( $term_id ) {
		if ( ! isset( $_POST['lynbro_seo_term_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lynbro_seo_term_nonce'] ) ), 'lynbro_seo_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		$input = isset( $_POST['lynbro_seo_term'] ) && is_array( $_POST['lynbro_seo_term'] )
			? map_deep( wp_unslash( $_POST['lynbro_seo_term'] ), 'sanitize_textarea_field' )
			: array();

		$pairs = array(
			'_lynbro_seo_title'   => isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '',
			'_lynbro_seo_desc'    => isset( $input['desc'] ) ? sanitize_textarea_field( (string) $input['desc'] ) : '',
			'_lynbro_seo_noindex' => empty( $input['noindex'] ) ? '' : '1',
		);

		foreach ( $pairs as $key => $value ) {
			if ( '' === $value ) {
				delete_term_meta( $term_id, $key );
				continue;
			}
			update_term_meta( $term_id, $key, $value );
		}
	}

	/**
	 * Write or clear one post meta value.
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Meta key.
	 * @param string $value   Value; empty deletes.
	 * @return void
	 */
	private static function write( $post_id, $key, $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, $value );
	}
}
