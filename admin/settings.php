<?php
/**
 * The screens.
 *
 * Five tabs, each answering one question: is it working, what is this site,
 * what stays out of Google, how do I move off Yoast, and what should I fix.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Show and clear the message left by the last action.
 *
 * Kept in a per-user transient rather than a redirect query string: the report
 * is a structure, not a word, and query strings are shareable in a way that a
 * "your data was changed" message should not be.
 *
 * @return void
 */
function lynbro_seo_flash() {
	$key   = 'lynbro_seo_flash_' . get_current_user_id();
	$flash = get_transient( $key );
	if ( ! is_array( $flash ) ) {
		return;
	}
	delete_transient( $key );

	printf(
		'<div class="notice notice-%s inline"><p>%s</p></div>',
		esc_attr( isset( $flash['type'] ) ? $flash['type'] : 'info' ),
		esc_html( isset( $flash['message'] ) ? $flash['message'] : '' )
	);

	if ( ! empty( $flash['detail'] ) && is_array( $flash['detail'] ) ) {
		echo '<div class="lynbro-seo-report"><table class="widefat striped"><tbody>';
		foreach ( $flash['detail'] as $label => $value ) {
			printf(
				'<tr><th scope="row">%s</th><td>%s</td></tr>',
				esc_html( (string) $label ),
				esc_html( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) )
			);
		}
		echo '</tbody></table></div>';
	}
}

/**
 * Remember a message for the next page load.
 *
 * @param string              $type    notice type: success, warning, error, info.
 * @param string              $message One sentence.
 * @param array<string,mixed> $detail  Optional table of numbers.
 * @return void
 */
function lynbro_seo_set_flash( $type, $message, $detail = array() ) {
	set_transient(
		'lynbro_seo_flash_' . get_current_user_id(),
		array(
			'type'    => $type,
			'message' => $message,
			'detail'  => $detail,
		),
		5 * MINUTE_IN_SECONDS
	);
}

/* -------------------------------------------------------------------------
 * Overview
 * ---------------------------------------------------------------------- */

/**
 * The first screen: does it work, and what is missing.
 *
 * @return void
 */
function lynbro_seo_render_overview() {
	lynbro_seo_require_caps();

	$settings = Lynbro_SEO_Settings::all();
	$counts   = Lynbro_SEO_Import_Yoast::count_all();

	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'SEO', 'lynbro-seo-schema' ) );
	lynbro_seo_tabs( 'lynbro-seo' );
	lynbro_seo_render_guard_notices();
	lynbro_seo_flash();
	lynbro_seo_status_line();

	if ( ! empty( $counts['yoast_present'] ) ) {
		printf(
			'<div class="notice notice-info inline"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of meta rows found. */
					_n( 'Yoast SEO data found on this site: %d row.', 'Yoast SEO data found on this site: %d rows.', (int) $counts['meta_rows'], 'lynbro-seo-schema' ),
					(int) $counts['meta_rows']
				)
			),
			esc_url( admin_url( 'admin.php?page=lynbro-seo-import' ) ),
			esc_html__( 'Import it', 'lynbro-seo-schema' )
		);
	}

	$checks = array(
		array(
			'label' => __( 'Publisher named', 'lynbro-seo-schema' ),
			'ok'    => '' !== trim( (string) $settings['org_name'] ),
			'hint'  => __( 'Without it, search engines see pages with no owner.', 'lynbro-seo-schema' ),
		),
		array(
			'label' => __( 'Logo set', 'lynbro-seo-schema' ),
			'ok'    => '' !== trim( (string) $settings['org_logo'] ) || (int) $settings['org_logo_id'] > 0,
			'hint'  => __( 'The logo is what appears beside the site in results.', 'lynbro-seo-schema' ),
		),
		array(
			'label' => __( 'Front page description', 'lynbro-seo-schema' ),
			'ok'    => '' !== trim( (string) $settings['site_desc'] ) || '' !== trim( (string) get_bloginfo( 'description' ) ),
			'hint'  => __( 'Otherwise the snippet is whatever Google picks.', 'lynbro-seo-schema' ),
		),
		array(
			'label' => __( 'Share image', 'lynbro-seo-schema' ),
			'ok'    => '' !== trim( (string) $settings['default_og'] ) || (int) $settings['default_og_id'] > 0,
			'hint'  => __( 'Used when a page without a featured image is shared.', 'lynbro-seo-schema' ),
		),
		array(
			'label' => __( 'Indexing rules set', 'lynbro-seo-schema' ),
			'ok'    => is_array( $settings['noindex'] ) && ! empty( $settings['noindex'] ),
			'hint'  => __( 'Author and date archives usually duplicate the blog.', 'lynbro-seo-schema' ),
		),
	);

	echo '<h2>' . esc_html__( 'Status', 'lynbro-seo-schema' ) . '</h2>';
	echo '<table class="widefat striped"><tbody>';
	foreach ( $checks as $check ) {
		printf(
			'<tr><td style="width:2em">%s</td><th scope="row">%s</th><td>%s</td></tr>',
			$check['ok'] ? '&#10003;' : '&#8212;',
			esc_html( $check['label'] ),
			esc_html( $check['ok'] ? '' : $check['hint'] )
		);
	}
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'What this site publishes', 'lynbro-seo-schema' ) . '</h2>';
	echo '<p>';
	printf(
		'<a href="%s" target="_blank" rel="noopener">%s</a> · ',
		esc_url( home_url( '/sitemap.xml' ) ),
		esc_html__( 'sitemap.xml', 'lynbro-seo-schema' )
	);
	printf(
		'<a href="%s" target="_blank" rel="noopener">%s</a>',
		esc_url( home_url( '/robots.txt' ) ),
		esc_html__( 'robots.txt', 'lynbro-seo-schema' )
	);
	if ( ! empty( $settings['llms_enabled'] ) ) {
		printf(
			' · <a href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( home_url( '/llms.txt' ) ),
			esc_html__( 'llms.txt', 'lynbro-seo-schema' )
		);
	}
	echo '</p>';

	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

/**
 * Identity, sharing, templates, llms.txt.
 *
 * @return void
 */
function lynbro_seo_render_settings() {
	lynbro_seo_require_caps();
	$s = Lynbro_SEO_Settings::all();

	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'SEO settings', 'lynbro-seo-schema' ) );
	lynbro_seo_tabs( 'lynbro-seo-settings' );
	lynbro_seo_flash();
	settings_errors( 'lynbro_seo' );

	echo '<form method="post" action="options.php">';
	settings_fields( 'lynbro_seo' );

	echo '<h2>' . esc_html__( 'Who publishes this site', 'lynbro-seo-schema' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';

	lynbro_seo_field_select(
		'org_kind',
		__( 'This site belongs to', 'lynbro-seo-schema' ),
		array(
			'company' => __( 'An organisation', 'lynbro-seo-schema' ),
			'person'  => __( 'A person', 'lynbro-seo-schema' ),
		),
		(string) $s['org_kind'],
		__( 'Decides whether the schema graph describes an Organization or a Person.', 'lynbro-seo-schema' )
	);
	lynbro_seo_field_text( 'org_name', __( 'Name', 'lynbro-seo-schema' ), (string) $s['org_name'], __( 'Falls back to the site title when empty.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'org_alt_name', __( 'Also known as', 'lynbro-seo-schema' ), (string) $s['org_alt_name'], __( 'A second name the business trades under. Published as alternateName.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'org_url', __( 'Company website', 'lynbro-seo-schema' ), (string) $s['org_url'], __( 'Leave empty when this site is the company site. On a site that belongs to a larger company site (a subsite, a product site), give the company address: the schema then names that one company instead of a new one.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'org_logo', __( 'Logo URL', 'lynbro-seo-schema' ), (string) $s['org_logo'], __( 'Square or wide, at least 112px on the shorter side.', 'lynbro-seo-schema' ), 'url' );

	$local_types = array( '' => __( 'Not a physical business', 'lynbro-seo-schema' ) );
	foreach ( Lynbro_SEO_Settings::local_types() as $type ) {
		$local_types[ $type ] = $type;
	}
	lynbro_seo_field_select( 'org_local_type', __( 'Local business type', 'lynbro-seo-schema' ), $local_types, (string) $s['org_local_type'], __( 'Adds the local-business type alongside Organization, which is what makes address and opening hours eligible for local results.', 'lynbro-seo-schema' ) );

	lynbro_seo_field_text( 'org_phone', __( 'Phone', 'lynbro-seo-schema' ), (string) $s['org_phone'] );
	lynbro_seo_field_text( 'org_email', __( 'Email', 'lynbro-seo-schema' ), (string) $s['org_email'], '', 'email' );
	lynbro_seo_field_text( 'org_cvr', __( 'CVR', 'lynbro-seo-schema' ), (string) $s['org_cvr'], __( 'Danish company registration number. Published as a VAT identifier.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'address_street', __( 'Street', 'lynbro-seo-schema' ), (string) $s['address_street'] );
	lynbro_seo_field_text( 'address_postal', __( 'Postal code', 'lynbro-seo-schema' ), (string) $s['address_postal'] );
	lynbro_seo_field_text( 'address_city', __( 'City', 'lynbro-seo-schema' ), (string) $s['address_city'] );
	lynbro_seo_field_text( 'address_country', __( 'Country code', 'lynbro-seo-schema' ), (string) $s['address_country'] );
	lynbro_seo_field_text( 'geo_lat', __( 'Latitude', 'lynbro-seo-schema' ), (string) $s['geo_lat'] );
	lynbro_seo_field_text( 'geo_lng', __( 'Longitude', 'lynbro-seo-schema' ), (string) $s['geo_lng'] );
	lynbro_seo_field_textarea( 'hours', __( 'Opening hours', 'lynbro-seo-schema' ), (string) $s['hours'], __( 'One rule per line, for example: Tue-Fri 10:00-18:00', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'price_range', __( 'Price range', 'lynbro-seo-schema' ), (string) $s['price_range'], __( 'For example $$ — leave empty if it does not apply.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_textarea( 'social', __( 'Social profiles', 'lynbro-seo-schema' ), implode( "\n", is_array( $s['social'] ) ? $s['social'] : array() ), __( 'One URL per line. Published as sameAs so search engines can connect the profiles to this site.', 'lynbro-seo-schema' ) );

	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'Titles and sharing', 'lynbro-seo-schema' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';
	lynbro_seo_field_text( 'sep', __( 'Title separator', 'lynbro-seo-schema' ), (string) $s['sep'] );
	lynbro_seo_field_text( 'crumb_sep', __( 'Breadcrumb separator', 'lynbro-seo-schema' ), (string) $s['crumb_sep'] );
	lynbro_seo_field_text( 'site_name', __( 'Site name in structured data', 'lynbro-seo-schema' ), (string) $s['site_name'], __( 'Leave empty to use the WordPress site title.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'site_title_tpl', __( 'Default title template', 'lynbro-seo-schema' ), (string) $s['site_title_tpl'], __( 'Variables: %%title%%, %%sitename%%, %%sep%%, %%page%%, %%excerpt%%, %%category%%, %%currentyear%%.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_textarea( 'site_desc', __( 'Front page description', 'lynbro-seo-schema' ), (string) $s['site_desc'] );
	lynbro_seo_field_text( 'default_og', __( 'Default share image URL', 'lynbro-seo-schema' ), (string) $s['default_og'], '', 'url' );
	lynbro_seo_field_text( 'twitter_handle', __( 'X / Twitter handle', 'lynbro-seo-schema' ), (string) $s['twitter_handle'] );
	echo '</tbody></table>';

	echo '<h2 id="verification">' . esc_html__( 'Webmaster verification', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s <a href="%s">%s</a></p>',
		esc_html__( 'Codes and files for Google, Bing, Yandex, Meta, Pinterest and any other console now have their own screen:', 'lynbro-seo-schema' ),
		esc_url( admin_url( 'admin.php?page=lynbro-seo-verification' ) ),
		esc_html__( 'SEO → Verification', 'lynbro-seo-schema' )
	);

	echo '<h2>' . esc_html__( 'llms.txt', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'A plain-text summary of the site at /llms.txt, for assistants that read rather than crawl. Off by default: a file at the root of your domain is a decision, not a default.', 'lynbro-seo-schema' )
	);
	echo '<table class="form-table" role="presentation"><tbody>';
	printf( '<input type="hidden" name="%s[_present_llms_enabled]" value="1" />', esc_attr( LYNBRO_SEO_OPTION ) );
	lynbro_seo_field_checkbox( 'llms_enabled', __( 'llms.txt', 'lynbro-seo-schema' ), (bool) $s['llms_enabled'], __( 'Publish it at /llms.txt', 'lynbro-seo-schema' ) );
	printf( '<input type="hidden" name="%s[_present_llms_full_enabled]" value="1" />', esc_attr( LYNBRO_SEO_OPTION ) );
	lynbro_seo_field_checkbox( 'llms_full_enabled', __( 'llms-full.txt', 'lynbro-seo-schema' ), (bool) $s['llms_full_enabled'], __( 'Also publish the text of these pages at /llms-full.txt', 'lynbro-seo-schema' ) );
	lynbro_seo_field_textarea( 'llms_intro', __( 'Opening paragraph', 'lynbro-seo-schema' ), (string) $s['llms_intro'], __( 'Falls back to the front page description.', 'lynbro-seo-schema' ) );

	echo '<tr><th scope="row">' . esc_html__( 'Include', 'lynbro-seo-schema' ) . '</th><td>';
	$chosen = is_array( $s['llms_types'] ) ? $s['llms_types'] : array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
		if ( 'attachment' === $type->name ) {
			continue;
		}
		printf(
			'<label style="display:block"><input type="checkbox" name="%s[llms_types][]" value="%s" %s /> %s</label>',
			esc_attr( LYNBRO_SEO_OPTION ),
			esc_attr( $type->name ),
			checked( in_array( $type->name, $chosen, true ), true, false ),
			esc_html( $type->labels->name )
		);
	}
	echo '</td></tr>';
	echo '</tbody></table>';

	submit_button();
	echo '</form>';

	if ( function_exists( 'lynbro_render_tools_section' ) ) {
		lynbro_render_tools_section( array( LYNBRO_SEO_OPTION ), 'lynbro-seo-settings' );
	}

	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Indexing
 * ---------------------------------------------------------------------- */

/**
 * Which URLs stay out of search results.
 *
 * @return void
 */
function lynbro_seo_render_indexing() {
	lynbro_seo_require_caps();

	$rules    = Lynbro_SEO_Settings::get( 'noindex', array() );
	$rules    = is_array( $rules ) ? $rules : array();
	$disabled = Lynbro_SEO_Settings::get( 'disable', array() );
	$disabled = is_array( $disabled ) ? $disabled : array();
	$groups   = Lynbro_SEO_Robots::available_rules();

	$labels = array(
		'content'            => __( 'Content types', 'lynbro-seo-schema' ),
		'post_type_archives' => __( 'Content archives', 'lynbro-seo-schema' ),
		'taxonomies'         => __( 'Taxonomies', 'lynbro-seo-schema' ),
		'special'            => __( 'Everything else', 'lynbro-seo-schema' ),
	);

	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'SEO indexing', 'lynbro-seo-schema' ) );
	lynbro_seo_tabs( 'lynbro-seo-indexing' );
	lynbro_seo_flash();

	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Ticked means: keep out of search results. The list is built from this site, so the post types and taxonomies your theme and plugins created are all here.', 'lynbro-seo-schema' )
	);

	echo '<form method="post" action="options.php">';
	settings_fields( 'lynbro_seo' );
	printf( '<input type="hidden" name="%s[_present_noindex]" value="1" />', esc_attr( LYNBRO_SEO_OPTION ) );

	foreach ( $groups as $group => $items ) {
		if ( empty( $items ) ) {
			continue;
		}
		printf( '<h2>%s</h2>', esc_html( isset( $labels[ $group ] ) ? $labels[ $group ] : $group ) );
		echo '<table class="widefat striped"><tbody>';
		foreach ( $items as $key => $label ) {
			printf(
				'<tr><td style="width:3em"><input type="checkbox" name="%s[noindex][%s]" value="1" %s /></td><th scope="row">%s</th><td><code>%s</code></td></tr>',
				esc_attr( LYNBRO_SEO_OPTION ),
				esc_attr( $key ),
				checked( ! empty( $rules[ $key ] ), true, false ),
				esc_html( $label ),
				esc_html( $key )
			);
		}
		echo '</tbody></table>';
	}

	echo '<h2>' . esc_html__( 'Archives to switch off entirely', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Stronger than noindex: the archive stops existing and redirects to the front page. This is what Yoast calls "disable", and it is what all seven of our own sites had turned on for author and date archives.', 'lynbro-seo-schema' )
	);
	echo '<table class="widefat striped"><tbody>';
	$switches = array(
		'author'      => __( 'Author archives', 'lynbro-seo-schema' ),
		'date'        => __( 'Date archives', 'lynbro-seo-schema' ),
		'post_format' => __( 'Post format archives', 'lynbro-seo-schema' ),
		'attachment'  => __( 'Attachment pages', 'lynbro-seo-schema' ),
	);
	foreach ( $switches as $key => $label ) {
		printf(
			'<tr><td style="width:3em"><input type="checkbox" name="%s[disable][%s]" value="1" %s /></td><th scope="row">%s</th></tr>',
			esc_attr( LYNBRO_SEO_OPTION ),
			esc_attr( $key ),
			checked( ! empty( $disabled[ $key ] ), true, false ),
			esc_html( $label )
		);
	}
	echo '</tbody></table>';

	if ( defined( 'WPSEO_VERSION' ) ) {
		echo '<h2>' . esc_html__( 'Yoast SEO is also active', 'lynbro-seo-schema' ) . '</h2>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Lynbro SEO stays silent while Yoast SEO is active. On a network where Yoast is active for every site, choose here which one leads on this site: with the box ticked, Lynbro writes the title, meta tags, schema and sitemap here, and Yoast prints nothing on this site\'s pages. Yoast\'s data and its other sites are untouched; untick to give the site back to Yoast. Import Yoast\'s data first (Import tab).', 'lynbro-seo-schema' )
		);
		printf( '<input type="hidden" name="%s[_present_lead_over_yoast]" value="1" />', esc_attr( LYNBRO_SEO_OPTION ) );
		printf(
			'<p><label><input type="checkbox" name="%1$s[lead_over_yoast]" value="1" %2$s /> %3$s</label></p>',
			esc_attr( LYNBRO_SEO_OPTION ),
			checked( (bool) Lynbro_SEO_Settings::get( 'lead_over_yoast' ), true, false ),
			esc_html__( 'Lynbro SEO leads on this site', 'lynbro-seo-schema' )
		);
	}

	echo '<h2>' . esc_html__( 'Tell search engines at once (IndexNow)', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'When a page is published or updated, send its address to IndexNow, which passes it on to Bing, Yandex, Seznam, Naver and the other engines that take part (Google does not). Off by default: it is a request to an outside service — see External Services in the readme. Only a public site in production sends anything.', 'lynbro-seo-schema' )
	);
	printf( '<input type="hidden" name="%s[_present_indexnow_enabled]" value="1" />', esc_attr( LYNBRO_SEO_OPTION ) );
	printf(
		'<p><label><input type="checkbox" name="%1$s[indexnow_enabled]" value="1" %2$s /> %3$s</label></p>',
		esc_attr( LYNBRO_SEO_OPTION ),
		checked( (bool) Lynbro_SEO_Settings::get( 'indexnow_enabled' ), true, false ),
		esc_html__( 'Send new and updated pages to IndexNow', 'lynbro-seo-schema' )
	);
	$last = get_option( Lynbro_SEO_IndexNow::LAST_OPTION, array() );
	if ( is_array( $last ) && ! empty( $last['at'] ) ) {
		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: page address, 3: HTTP status or error message. */
					__( 'Last sent %1$s: %2$s — answer %3$s.', 'lynbro-seo-schema' ),
					wp_date( 'Y-m-d H:i', (int) $last['at'] ),
					(string) $last['url'],
					'' !== (string) $last['err'] ? (string) $last['err'] : (string) $last['code']
				)
			)
		);
	}

	submit_button();
	echo '</form>';
	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Small field helpers
 * ---------------------------------------------------------------------- */

/**
 * A text-ish input bound to one setting.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 * @param string $value Current value.
 * @param string $help  Description under the field.
 * @param string $type  HTML input type.
 * @return void
 */
function lynbro_seo_field_text( $key, $label, $value, $help = '', $type = 'text' ) {
	printf(
		'<tr><th scope="row"><label for="lynbro-seo-%1$s">%2$s</label></th><td><input type="%5$s" id="lynbro-seo-%1$s" name="%3$s[%1$s]" value="%4$s" class="regular-text" />',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( LYNBRO_SEO_OPTION ),
		esc_attr( $value ),
		esc_attr( $type )
	);
	if ( '' !== $help ) {
		printf( '<p class="description">%s</p>', esc_html( $help ) );
	}
	echo '</td></tr>';
}

/**
 * A textarea bound to one setting.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 * @param string $value Current value.
 * @param string $help  Description under the field.
 * @return void
 */
function lynbro_seo_field_textarea( $key, $label, $value, $help = '' ) {
	printf(
		'<tr><th scope="row"><label for="lynbro-seo-%1$s">%2$s</label></th><td><textarea id="lynbro-seo-%1$s" name="%3$s[%1$s]" rows="4" class="large-text">%4$s</textarea>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( LYNBRO_SEO_OPTION ),
		esc_textarea( $value )
	);
	if ( '' !== $help ) {
		printf( '<p class="description">%s</p>', esc_html( $help ) );
	}
	echo '</td></tr>';
}

/**
 * A select bound to one setting.
 *
 * @param string               $key     Setting key.
 * @param string               $label   Label.
 * @param array<string,string> $choices value => label.
 * @param string               $current Current value.
 * @param string               $help    Description.
 * @return void
 */
function lynbro_seo_field_select( $key, $label, $choices, $current, $help = '' ) {
	printf(
		'<tr><th scope="row"><label for="lynbro-seo-%1$s">%2$s</label></th><td><select id="lynbro-seo-%1$s" name="%3$s[%1$s]">',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( LYNBRO_SEO_OPTION )
	);
	foreach ( $choices as $value => $text ) {
		printf(
			'<option value="%s" %s>%s</option>',
			esc_attr( (string) $value ),
			selected( (string) $value, $current, false ),
			esc_html( (string) $text )
		);
	}
	echo '</select>';
	if ( '' !== $help ) {
		printf( '<p class="description">%s</p>', esc_html( $help ) );
	}
	echo '</td></tr>';
}

/**
 * A checkbox bound to one setting.
 *
 * @param string $key     Setting key.
 * @param string $label   Label.
 * @param bool   $checked Current state.
 * @return void
 */
function lynbro_seo_field_checkbox( $key, $label, $checked, $box_label = '' ) {
	printf(
		'<tr><th scope="row">%2$s</th><td><label><input type="checkbox" name="%3$s[%1$s]" value="1" %4$s /> %5$s</label></td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( LYNBRO_SEO_OPTION ),
		checked( $checked, true, false ),
		esc_html( '' !== $box_label ? $box_label : $label )
	);
}

/**
 * SEO → Verification: every console's code or file in one visible place.
 * Posts to options.php like the settings screen; the sanitiser merges with the
 * stored settings, so only these fields change.
 */
function lynbro_seo_render_verification() {
	lynbro_seo_require_caps();
	$s = Lynbro_SEO_Settings::all();
	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'Verification', 'lynbro-seo-schema' ) );
	lynbro_seo_tabs( 'lynbro-seo-verification' );
	lynbro_seo_flash();
	settings_errors( 'lynbro_seo' );
	if ( isset( $_GET['settings-updated'] ) && ! get_settings_errors( 'lynbro_seo' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Saved. The tags and files are live now — run the check in the console.', 'lynbro-seo-schema' ) );
	}
	echo '<form method="post" action="options.php">';
	settings_fields( 'lynbro_seo' );
	echo '<h2 id="verification">' . esc_html__( 'Webmaster verification', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Prove to search engines and ad platforms that this site is yours. Paste either the code or the whole meta tag the console shows you — both work. The tags are printed in the head of every page.', 'lynbro-seo-schema' )
	);
	echo '<table class="form-table" role="presentation"><tbody>';
	lynbro_seo_field_text( 'verify_google', __( 'Google Search Console', 'lynbro-seo-schema' ), (string) $s['verify_google'], __( 'HTML tag method: google-site-verification.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'verify_google_file', __( 'Google HTML file name', 'lynbro-seo-schema' ), (string) $s['verify_google_file'], __( 'Optional, for the HTML file method — for example google1234abcd.html. The file is answered at the root of the site; nothing is uploaded.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'verify_google_file_body', __( 'Google HTML file contents', 'lynbro-seo-schema' ), (string) $s['verify_google_file_body'], __( 'The one line inside the file Google gave you. Leave empty to use the standard line built from the file name.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'verify_bing', __( 'Bing Webmaster Tools', 'lynbro-seo-schema' ), (string) $s['verify_bing'], __( 'Meta tag method: msvalidate.01.', 'lynbro-seo-schema' ) );

	$bing_codes = '' !== (string) $s['verify_bing_xml'] ? explode( ',', (string) $s['verify_bing_xml'] ) : array();
	lynbro_seo_field_textarea( 'verify_bing_xml', __( 'BingSiteAuth.xml', 'lynbro-seo-schema' ), $bing_codes ? implode( "\n", $bing_codes ) : '', __( 'Optional, for the XML file method. Paste the whole file or just the code inside <user>; it is answered at /BingSiteAuth.xml.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'verify_yandex', __( 'Yandex Webmaster', 'lynbro-seo-schema' ), (string) $s['verify_yandex'], __( 'Meta tag method: yandex-verification.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'verify_facebook', __( 'Meta (Facebook) domain verification', 'lynbro-seo-schema' ), (string) $s['verify_facebook'], __( 'From Business Settings → Brand safety → Domains: facebook-domain-verification.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_text( 'verify_pinterest', __( 'Pinterest', 'lynbro-seo-schema' ), (string) $s['verify_pinterest'], __( 'From Settings → Claimed accounts: p:domain_verify.', 'lynbro-seo-schema' ) );
	echo '</tbody></table>';

	$custom_meta      = is_array( $s['verify_custom_meta'] ) ? $s['verify_custom_meta'] : array();
	$custom_meta_text = '';
	foreach ( $custom_meta as $name => $code ) {
		$custom_meta_text .= '<meta name="' . $name . '" content="' . $code . '" />' . "\n";
	}
	$custom_files      = is_array( $s['verify_custom_files'] ) ? $s['verify_custom_files'] : array();
	$custom_files_text = '';
	foreach ( $custom_files as $name => $file_body ) {
		$custom_files_text .= $name . ' | ' . $file_body . "\n";
	}
	echo '<h2>' . esc_html__( 'Any other console', 'lynbro-seo-schema' ) . '</h2>';
	printf( '<p class="description">%s</p>', esc_html__( 'For a service without its own field above — Ahrefs, Apple, Seznam, Naver, Baidu, an ad platform. Only the name and the code are kept from what you paste, so nothing here can run as script.', 'lynbro-seo-schema' ) );
	echo '<table class="form-table" role="presentation"><tbody>';
	lynbro_seo_field_textarea( 'verify_custom_meta', __( 'Extra verification meta tags', 'lynbro-seo-schema' ), $custom_meta_text, __( 'One per line: paste the whole <meta name="…" content="…"> tag the console shows you, or "name code". Up to 20.', 'lynbro-seo-schema' ) );
	lynbro_seo_field_textarea( 'verify_custom_files', __( 'Extra verification files', 'lynbro-seo-schema' ), $custom_files_text, __( 'One per line: file-name.html | the one line inside the file. .html or .txt only; the file is answered at the root of the site, nothing is uploaded. Up to 10.', 'lynbro-seo-schema' ) );
	echo '</tbody></table>';
	$files = array();
	foreach ( $custom_files as $name => $file_body ) {
		$files[] = home_url( '/' . $name );
	}
	if ( '' !== (string) $s['verify_google_file'] ) {
		$files[] = home_url( '/' . $s['verify_google_file'] );
	}
	if ( '' !== (string) $s['verify_bing_xml'] ) {
		$files[] = home_url( '/BingSiteAuth.xml' );
	}
	if ( $files ) {
		echo '<p class="description">' . esc_html__( 'Answered right now:', 'lynbro-seo-schema' );
		foreach ( $files as $url ) {
			printf( ' <a href="%1$s" target="_blank" rel="noopener"><code>%2$s</code></a>', esc_url( $url ), esc_html( $url ) );
		}
		echo '</p>';
	}

	submit_button();
	echo '</form></div>';
}
