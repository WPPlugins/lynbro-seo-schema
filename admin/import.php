<?php
/**
 * The migration screen, and the actions behind it.
 *
 * The buttons are the drill, in order, and none of them is skippable by
 * accident: count, back up, dry run, pilot, full run, verify, undo. On the site
 * this was written for that is 17 809 rows, which is why the order matters more
 * than the convenience of one big "Import" button.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render the import screen.
 *
 * @return void
 */
function lynbro_seo_render_import() {
	lynbro_seo_require_caps();

	$counts = Lynbro_SEO_Import_Yoast::count_all();
	$backup = Lynbro_SEO_Import_Yoast::verify_backup();
	$state  = get_option( Lynbro_SEO_Import_Yoast::STATE_OPTION, array() );

	$others = Lynbro_SEO_Import_Sources::present();

	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'Import SEO data', 'lynbro-seo-schema' ) );
	lynbro_seo_tabs( 'lynbro-seo-import' );
	lynbro_seo_flash();

	if ( $others ) {
		lynbro_seo_render_import_sources( $others );
	}

	if ( empty( $counts['yoast_present'] ) ) {
		if ( ! $others ) {
			printf(
				'<div class="notice notice-info inline"><p>%s</p></div>',
				esc_html__( 'No data from Yoast SEO, Rank Math, All in One SEO, SEOPress or The SEO Framework was found on this site, so there is nothing to import.', 'lynbro-seo-schema' )
			);
		}
		echo '</div>';
		return;
	}

	printf( '<h2 class="title">%s</h2>', esc_html__( 'From Yoast SEO', 'lynbro-seo-schema' ) );

	echo '<h2>' . esc_html__( '1. What is there', 'lynbro-seo-schema' ) . '</h2>';
	echo '<table class="widefat striped"><tbody>';
	printf(
		'<tr><th scope="row">%s</th><td>%s</td></tr>',
		esc_html__( 'Posts and pages with their own SEO data', 'lynbro-seo-schema' ),
		esc_html( number_format_i18n( (int) $counts['posts'] ) )
	);
	printf(
		'<tr><th scope="row">%s</th><td>%s</td></tr>',
		esc_html__( 'Meta rows in total', 'lynbro-seo-schema' ),
		esc_html( number_format_i18n( (int) $counts['meta_rows'] ) )
	);
	foreach ( (array) $counts['meta_by_key'] as $key => $number ) {
		printf(
			'<tr><td><code>%s</code></td><td>%s</td></tr>',
			esc_html( (string) $key ),
			esc_html( number_format_i18n( (int) $number ) )
		);
	}
	printf(
		'<tr><th scope="row">%s</th><td>%s</td></tr>',
		esc_html__( 'Terms with their own SEO data', 'lynbro-seo-schema' ),
		esc_html( number_format_i18n( (int) $counts['terms'] ) )
	);
	printf(
		'<tr><th scope="row">%s</th><td>%s</td></tr>',
		esc_html__( 'Site settings (titles, indexing, social)', 'lynbro-seo-schema' ),
		esc_html( $counts['has_titles'] || $counts['has_social'] ? __( 'found', 'lynbro-seo-schema' ) : __( 'none', 'lynbro-seo-schema' ) )
	);
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( '2. Backup', 'lynbro-seo-schema' ) . '</h2>';
	if ( ! empty( $backup['ok'] ) ) {
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: size in kilobytes. */
					__( 'Snapshot taken %1$s, %2$s KB — checked and readable.', 'lynbro-seo-schema' ),
					wp_date( 'Y-m-d H:i', (int) $backup['created'] ),
					number_format_i18n( round( (int) $backup['bytes'] / 1024, 1 ), 1 )
				)
			)
		);
	} else {
		printf(
			'<p>%s</p>',
			esc_html__( 'No snapshot yet. The import takes one automatically, but taking it yourself first means you can check it before anything changes.', 'lynbro-seo-schema' )
		);
	}
	lynbro_seo_import_button( 'backup', __( 'Take a snapshot', 'lynbro-seo-schema' ), 'secondary' );

	echo '<h2>' . esc_html__( '3. Dry run', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Reads everything, writes nothing, and shows the first five rows as "before → after".', 'lynbro-seo-schema' )
	);
	lynbro_seo_import_button( 'dry', __( 'Show me what would change', 'lynbro-seo-schema' ), 'secondary' );

	$samples = Lynbro_SEO_Import_Yoast::samples( 5 );
	if ( $samples ) {
		echo '<table class="widefat striped"><thead><tr>';
		printf( '<th>%s</th><th>%s</th><th>%s</th><th>%s</th>', esc_html__( 'Page', 'lynbro-seo-schema' ), esc_html__( 'Field', 'lynbro-seo-schema' ), esc_html__( 'Now', 'lynbro-seo-schema' ), esc_html__( 'After import', 'lynbro-seo-schema' ) );
		echo '</tr></thead><tbody>';
		foreach ( $samples as $sample ) {
			foreach ( $sample['changes'] as $change ) {
				printf(
					'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
					esc_html( (string) $sample['title'] ),
					esc_html( lynbro_seo_import_field_label( (string) $change['field'] ) ),
					esc_html( '' === $change['from'] ? '—' : (string) $change['from'] ),
					esc_html( 'skip_existing' === $change['action'] ? __( '(kept as it is)', 'lynbro-seo-schema' ) : (string) $change['to'] )
				);
			}
		}
		echo '</tbody></table>';
	}

	echo '<h2>' . esc_html__( '4. Pilot', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Imports two posts for real, so you can open them and check the result before the rest follows.', 'lynbro-seo-schema' )
	);
	lynbro_seo_import_button( 'pilot', __( 'Import two posts', 'lynbro-seo-schema' ), 'secondary' );

	echo '<h2>' . esc_html__( '5. Import everything', 'lynbro-seo-schema' ) . '</h2>';
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Runs in batches and can be repeated safely: anything already imported is left alone, and anything you typed yourself is never overwritten.', 'lynbro-seo-schema' )
	);
	lynbro_seo_import_button( 'run', __( 'Import all of it', 'lynbro-seo-schema' ), 'primary' );

	echo '<h2>' . esc_html__( '6. Check afterwards', 'lynbro-seo-schema' ) . '</h2>';
	lynbro_seo_import_button( 'verify', __( 'Count both sides', 'lynbro-seo-schema' ), 'secondary' );

	echo '<h2>' . esc_html__( 'Undo', 'lynbro-seo-schema' ) . '</h2>';
	if ( ! empty( $state['last_run'] ) ) {
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: number of posts. */
					__( 'Last run %1$s changed %2$s posts. Undo puts every one of them back.', 'lynbro-seo-schema' ),
					wp_date( 'Y-m-d H:i', (int) $state['last_run']['finished'] ),
					number_format_i18n( (int) $state['last_run']['posts_changed'] )
				)
			)
		);
	}
	lynbro_seo_import_button( 'rollback', __( 'Undo the import', 'lynbro-seo-schema' ), 'delete', true );

	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Yoast\'s own data is never modified or deleted by any of this. If you change your mind, its rows are exactly where they were.', 'lynbro-seo-schema' )
	);

	echo '</div>';
}

/**
 * The section for Rank Math, All in One SEO, SEOPress and The SEO Framework.
 *
 * @param array<string,array<string,int>> $present Source id => counts.
 * @return void
 */
function lynbro_seo_render_import_sources( $present ) {
	$names = Lynbro_SEO_Import_Sources::sources();
	$runs  = Lynbro_SEO_Import_Sources::runs();

	foreach ( $present as $source => $count ) {
		printf(
			'<h2 class="title">%s</h2>',
			esc_html(
				sprintf(
					/* translators: %s: name of another SEO plugin, e.g. Rank Math. */
					__( 'From %s', 'lynbro-seo-schema' ),
					$names[ $source ]
				)
			)
		);
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: "3 posts and pages", 2: "2 categories or tags". */
					__( '%1$s and %2$s have their own titles, descriptions or indexing rules there.', 'lynbro-seo-schema' ),
					sprintf(
						/* translators: %s: number of posts and pages. */
						_n( '%s post or page', '%s posts and pages', (int) $count['posts'], 'lynbro-seo-schema' ),
						number_format_i18n( (int) $count['posts'] )
					),
					sprintf(
						/* translators: %s: number of categories and tags. */
						_n( '%s category or tag', '%s categories or tags', (int) $count['terms'], 'lynbro-seo-schema' ),
						number_format_i18n( (int) $count['terms'] )
					)
				)
			)
		);

		$samples = Lynbro_SEO_Import_Sources::samples( $source, 5 );
		if ( $samples ) {
			echo '<table class="widefat striped"><thead><tr>';
			printf( '<th>%s</th><th>%s</th><th>%s</th><th>%s</th>', esc_html__( 'Page', 'lynbro-seo-schema' ), esc_html__( 'Field', 'lynbro-seo-schema' ), esc_html__( 'Now', 'lynbro-seo-schema' ), esc_html__( 'After import', 'lynbro-seo-schema' ) );
			echo '</tr></thead><tbody>';
			foreach ( $samples as $sample ) {
				foreach ( $sample['changes'] as $change ) {
					printf(
						'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
						esc_html( (string) $sample['title'] ),
						esc_html( lynbro_seo_import_field_label( (string) $change['field'] ) ),
						esc_html( '' === $change['from'] ? '–' : (string) $change['from'] ),
						esc_html( 'skip_existing' === $change['action'] ? __( '(kept as it is)', 'lynbro-seo-schema' ) : (string) $change['to'] )
					);
				}
			}
			echo '</tbody></table>';
		}

		echo '<p>';
		lynbro_seo_import_button( 'dry', __( 'Show me what would change', 'lynbro-seo-schema' ), 'secondary', false, $source );
		lynbro_seo_import_button( 'pilot', __( 'Import two posts', 'lynbro-seo-schema' ), 'secondary', false, $source );
		lynbro_seo_import_button( 'run', __( 'Import all of it', 'lynbro-seo-schema' ), 'primary', false, $source );
		echo '</p>';
		if ( isset( $runs[ $source ] ) ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: date and time, 2: number of posts. */
						_n( 'Last run %1$s changed %2$s post.', 'Last run %1$s changed %2$s posts.', (int) $runs[ $source ]['posts_changed'], 'lynbro-seo-schema' ),
						wp_date( 'Y-m-d H:i', (int) $runs[ $source ]['finished'] ),
						number_format_i18n( (int) $runs[ $source ]['posts_changed'] )
					)
				)
			);
		}
	}

	if ( $runs ) {
		lynbro_seo_import_button( 'rollback', __( 'Undo these imports', 'lynbro-seo-schema' ), 'delete', true, 'others' );
	}
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'The other plugin\'s own data is never modified or deleted. Values you typed in this plugin\'s boxes are never overwritten.', 'lynbro-seo-schema' )
	);
}

/**
 * A field of ours, as the owner knows it from the editor box.
 *
 * @param string $field Our meta key.
 * @return string
 */
function lynbro_seo_import_field_label( $field ) {
	$labels = array(
		'_lynbro_seo_title'     => __( 'SEO title', 'lynbro-seo-schema' ),
		'_lynbro_seo_desc'      => __( 'Meta description', 'lynbro-seo-schema' ),
		'_lynbro_seo_focus_kw'  => __( 'Focus keyword', 'lynbro-seo-schema' ),
		'_lynbro_seo_canonical' => __( 'Canonical URL', 'lynbro-seo-schema' ),
		'_lynbro_seo_og_title'  => __( 'Social title', 'lynbro-seo-schema' ),
		'_lynbro_seo_og_desc'   => __( 'Social description', 'lynbro-seo-schema' ),
		'_lynbro_seo_og_image'  => __( 'Social image', 'lynbro-seo-schema' ),
		'_lynbro_seo_noindex'   => __( 'Hide from search engines (noindex)', 'lynbro-seo-schema' ),
		'_lynbro_seo_nofollow'  => __( 'Do not follow links (nofollow)', 'lynbro-seo-schema' ),
		'_lynbro_seo_index'     => __( 'Index even if the rules say no', 'lynbro-seo-schema' ),
	);
	if ( isset( $labels[ $field ] ) ) {
		return $labels[ $field ];
	}
	if ( 0 === strpos( $field, '_lynbro_seo_primary_' ) ) {
		return __( 'Primary term', 'lynbro-seo-schema' );
	}
	return $field;
}

/**
 * One action button, as its own tiny form.
 *
 * @param string $action  Action name.
 * @param string $label   Button label.
 * @param string $variant primary, secondary or delete.
 * @param bool   $confirm Ask first.
 * @param string $source  Another plugin to import from (Lynbro_SEO_Import_Sources), or '' for Yoast.
 * @return void
 */
function lynbro_seo_import_button( $action, $label, $variant = 'secondary', $confirm = false, $source = '' ) {
	$classes = array(
		'primary'   => 'button button-primary',
		'secondary' => 'button',
		'delete'    => 'button button-link-delete',
	);

	printf( '<form method="post" action="%s" style="display:inline-block;margin-right:.5em">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'lynbro_seo_import', 'lynbro_seo_import_nonce' );
	printf( '<input type="hidden" name="action" value="lynbro_seo_import" />' );
	printf( '<input type="hidden" name="step" value="%s" />', esc_attr( $action ) );
	if ( '' !== $source ) {
		printf( '<input type="hidden" name="source" value="%s" />', esc_attr( $source ) );
	}
	printf(
		'<button type="submit" class="%s"%s>%s</button>',
		esc_attr( isset( $classes[ $variant ] ) ? $classes[ $variant ] : 'button' ),
		$confirm ? ' data-lynbro-confirm="1"' : '',
		esc_html( $label )
	);
	echo '</form>';
}

/**
 * Run whichever step was asked for.
 *
 * @return void
 */
function lynbro_seo_handle_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to import SEO data.', 'lynbro-seo-schema' ) );
	}
	check_admin_referer( 'lynbro_seo_import', 'lynbro_seo_import_nonce' );

	$step   = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
	$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';

	if ( '' !== $source ) {
		lynbro_seo_handle_import_source( $source, $step );
		wp_safe_redirect( admin_url( 'admin.php?page=lynbro-seo-import' ) );
		exit;
	}

	switch ( $step ) {
		case 'backup':
			Lynbro_SEO_Import_Yoast::backup();
			$check = Lynbro_SEO_Import_Yoast::verify_backup();
			if ( empty( $check['ok'] ) ) {
				lynbro_seo_set_flash( 'error', __( 'The snapshot could not be written. Nothing else was done.', 'lynbro-seo-schema' ) );
				break;
			}
			lynbro_seo_set_flash(
				'success',
				__( 'Snapshot taken and checked.', 'lynbro-seo-schema' ),
				array( __( 'Size, KB', 'lynbro-seo-schema' ) => number_format_i18n( round( (int) $check['bytes'] / 1024, 1 ), 1 ) )
			);
			break;

		case 'dry':
			$report = Lynbro_SEO_Import_Yoast::run( array( 'mode' => 'dry' ) );
			lynbro_seo_set_flash( 'info', __( 'Dry run finished. Nothing was written.', 'lynbro-seo-schema' ), lynbro_seo_import_summary( $report ) );
			break;

		case 'pilot':
			$report = Lynbro_SEO_Import_Yoast::run(
				array(
					'mode'  => 'pilot',
					'limit' => 2,
				)
			);
			lynbro_seo_set_flash( 'success', __( 'Two posts imported. Open them and check before running the rest.', 'lynbro-seo-schema' ), lynbro_seo_import_summary( $report ) );
			break;

		case 'run':
			$report = Lynbro_SEO_Import_Yoast::run( array( 'mode' => 'run' ) );
			lynbro_seo_set_flash( 'success', __( 'Import finished.', 'lynbro-seo-schema' ), lynbro_seo_import_summary( $report ) );
			break;

		case 'verify':
			$numbers = Lynbro_SEO_Import_Yoast::verify();
			lynbro_seo_set_flash(
				'info',
				__( 'Counted from the database, both sides.', 'lynbro-seo-schema' ),
				array(
					__( 'Yoast titles', 'lynbro-seo-schema' )  => number_format_i18n( $numbers['yoast_titles'] ),
					__( 'Lynbro titles', 'lynbro-seo-schema' ) => number_format_i18n( $numbers['lynbro_titles'] ),
					__( 'Yoast descriptions', 'lynbro-seo-schema' ) => number_format_i18n( $numbers['yoast_descs'] ),
					__( 'Lynbro descriptions', 'lynbro-seo-schema' ) => number_format_i18n( $numbers['lynbro_descs'] ),
				)
			);
			break;

		case 'rollback':
			$report = Lynbro_SEO_Import_Yoast::rollback();
			lynbro_seo_set_flash(
				'success',
				__( 'Import undone.', 'lynbro-seo-schema' ),
				array(
					__( 'Values removed', 'lynbro-seo-schema' )  => number_format_i18n( (int) $report['fields_deleted'] ),
					__( 'Values restored', 'lynbro-seo-schema' ) => number_format_i18n( (int) $report['fields_restored'] ),
				)
			);
			break;

		default:
			lynbro_seo_set_flash( 'error', __( 'Unknown step.', 'lynbro-seo-schema' ) );
	}

	wp_safe_redirect( admin_url( 'admin.php?page=lynbro-seo-import' ) );
	exit;
}
add_action( 'admin_post_lynbro_seo_import', 'lynbro_seo_handle_import' );

/**
 * A step for one of the other plugins (Rank Math, AIOSEO, SEOPress, TSF).
 *
 * @param string $source Source id, or "others" for the shared undo.
 * @param string $step   dry, pilot, run or rollback.
 * @return void
 */
function lynbro_seo_handle_import_source( $source, $step ) {
	if ( 'rollback' === $step ) {
		$report = Lynbro_SEO_Import_Sources::rollback();
		lynbro_seo_set_flash(
			'success',
			__( 'Import undone.', 'lynbro-seo-schema' ),
			array(
				__( 'Values removed', 'lynbro-seo-schema' )  => number_format_i18n( (int) $report['fields_deleted'] ),
				__( 'Values restored', 'lynbro-seo-schema' ) => number_format_i18n( (int) $report['fields_restored'] ),
			)
		);
		return;
	}
	if ( ! isset( Lynbro_SEO_Import_Sources::sources()[ $source ] ) || ! in_array( $step, array( 'dry', 'pilot', 'run' ), true ) ) {
		lynbro_seo_set_flash( 'error', __( 'Unknown step.', 'lynbro-seo-schema' ) );
		return;
	}
	$report = Lynbro_SEO_Import_Sources::run(
		$source,
		array(
			'mode'  => $step,
			'limit' => 2,
		)
	);
	$report['settings_keys'] = array();
	$messages                = array(
		'dry'   => array( 'info', __( 'Dry run finished. Nothing was written.', 'lynbro-seo-schema' ) ),
		'pilot' => array( 'success', __( 'Two posts imported. Open them and check before running the rest.', 'lynbro-seo-schema' ) ),
		'run'   => array( 'success', __( 'Import finished.', 'lynbro-seo-schema' ) ),
	);
	lynbro_seo_set_flash( $messages[ $step ][0], $messages[ $step ][1], lynbro_seo_import_summary( $report ) );
}

/**
 * Turn a run report into the table the flash message shows.
 *
 * @param array<string,mixed> $report Report from the importer.
 * @return array<string,string>
 */
function lynbro_seo_import_summary( $report ) {
	$rows = array(
		__( 'Posts looked at', 'lynbro-seo-schema' )   => number_format_i18n( (int) $report['posts_seen'] ),
		__( 'Posts changed', 'lynbro-seo-schema' )     => number_format_i18n( (int) $report['posts_changed'] ),
		__( 'Values written', 'lynbro-seo-schema' )    => number_format_i18n( (int) $report['fields_written'] ),
		__( 'Left as they were', 'lynbro-seo-schema' ) => number_format_i18n( (int) $report['fields_skipped'] ),
		__( 'Terms changed', 'lynbro-seo-schema' )     => number_format_i18n( (int) $report['terms_changed'] ),
		__( 'Settings imported', 'lynbro-seo-schema' ) => implode( ', ', (array) $report['settings_keys'] ),
	);
	if ( empty( $report['settings_keys'] ) ) {
		unset( $rows[ __( 'Settings imported', 'lynbro-seo-schema' ) ] );
	}
	return $rows;
}
