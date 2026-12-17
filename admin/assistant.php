<?php
/**
 * The assistant screen.
 *
 * Two halves. The first works with no key and no network: it looks at the site
 * and lists what is missing, with the reason next to each line. The second uses
 * the AI provider the owner connected under Settings → Connectors (WordPress
 * 7.0+) to write descriptions for pages that have none.
 *
 * Nothing here changes anything until a box is ticked and Apply is pressed, and
 * everything applied can be undone in one click. That is not caution for its
 * own sake — an assistant that quietly edits 50 pages is indistinguishable from
 * a bug until the traffic drops.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render the assistant.
 *
 * @return void
 */
function lynbro_seo_render_assistant() {
	lynbro_seo_require_caps();

	$settings = Lynbro_SEO_Settings::all();
	$pending  = Lynbro_SEO_Assistant::pending();
	$journal  = get_option( Lynbro_SEO_Assistant::JOURNAL_OPTION, array() );
	$has_undo = is_array( $journal ) && ! empty( $journal );

	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'SEO assistant', 'lynbro-seo-schema' ) );
	lynbro_seo_tabs( 'lynbro-seo-assistant' );
	lynbro_seo_flash();

	printf(
		'<p class="description">%s</p>',
		esc_html__( 'The assistant proposes, you decide. Every proposal says why it is being made, and everything you accept can be undone.', 'lynbro-seo-schema' )
	);

	echo '<p>';
	lynbro_seo_assistant_button( 'inspect', __( 'Look at this site', 'lynbro-seo-schema' ), 'primary' );
	if ( $has_undo ) {
		lynbro_seo_assistant_button( 'revert', __( 'Undo everything the assistant did', 'lynbro-seo-schema' ), 'delete', true );
	}
	echo '</p>';

	if ( $pending ) {
		lynbro_seo_render_proposals( $pending );
	}

	echo '<h2>' . esc_html__( 'Descriptions written for you', 'lynbro-seo-schema' ) . '</h2>';

	$missing = Lynbro_SEO_Assistant::posts_missing_description( 20 );

	if ( ! Lynbro_SEO_AI::ready() ) {
		printf(
			'<p>%s</p>',
			esc_html__( 'This part uses an AI provider you connect yourself under Settings → Connectors (WordPress 7.0 or newer), and it is off until you switch it on below. The plugin stores no AI key, and nothing is sent to Lynbro.', 'lynbro-seo-schema' )
		);
	} elseif ( empty( $missing ) ) {
		printf(
			'<p>%s</p>',
			esc_html__( 'Every published page already has a description. Nothing to write.', 'lynbro-seo-schema' )
		);
	} else {
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: number of pages, 2: number of requests. */
					_n(
						'%1$d page has no description. Writing them costs %2$d request to your connected AI provider, billed to your own account.',
						'%1$d pages have no description. Writing them costs %2$d request to your connected AI provider, billed to your own account.',
						count( $missing ),
						'lynbro-seo-schema'
					),
					count( $missing ),
					1
				)
			)
		);
		lynbro_seo_assistant_button( 'draft', __( 'Write drafts for these pages', 'lynbro-seo-schema' ), 'secondary' );
	}

	echo '<h2>' . esc_html__( 'Connection', 'lynbro-seo-schema' ) . '</h2>';
	if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
		printf(
			'<p>%s</p>',
			esc_html__( 'Writing descriptions needs WordPress 7.0 or newer, which lets you connect an AI provider under Settings → Connectors. Everything else in the plugin works without it.', 'lynbro-seo-schema' )
		);
	} elseif ( ! Lynbro_SEO_AI::core_available() ) {
		printf( '<p>%s</p>', esc_html__( 'AI is switched off on this site.', 'lynbro-seo-schema' ) );
	} elseif ( Lynbro_SEO_AI::provider_ready() ) {
		printf( '<p>%s</p>', esc_html__( 'An AI provider that can write text is connected.', 'lynbro-seo-schema' ) );
	} else {
		printf(
			'<p>%s <a href="%s">%s</a></p>',
			esc_html__( 'No AI provider is connected yet.', 'lynbro-seo-schema' ),
			esc_url( admin_url( 'options-connectors.php' ) ),
			esc_html__( 'Open Settings → Connectors', 'lynbro-seo-schema' )
		);
	}

	echo '<form method="post" action="options.php">';
	settings_fields( 'lynbro_seo' );
	printf( '<input type="hidden" name="%s[_present_ai_enabled]" value="1" />', esc_attr( LYNBRO_SEO_OPTION ) );
	echo '<table class="form-table" role="presentation"><tbody>';
	lynbro_seo_field_checkbox( 'ai_enabled', __( 'AI assistant', 'lynbro-seo-schema' ), (bool) $settings['ai_enabled'], __( 'Let the assistant write descriptions with the AI provider connected under Settings → Connectors', 'lynbro-seo-schema' ) );
	echo '</tbody></table>';
	submit_button( __( 'Save', 'lynbro-seo-schema' ) );
	echo '</form>';

	if ( Lynbro_SEO_AI::core_available() ) {
		lynbro_seo_assistant_button( 'test', __( 'Check connection', 'lynbro-seo-schema' ), 'secondary' );
	}

	echo '</div>';
}

/**
 * The proposal table, with a checkbox per line.
 *
 * @param array<int,array<string,mixed>> $proposals Proposals.
 * @return void
 */
function lynbro_seo_render_proposals( $proposals ) {
	printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'lynbro_seo_assistant', 'lynbro_seo_assistant_nonce' );
	echo '<input type="hidden" name="action" value="lynbro_seo_assistant" />';
	echo '<input type="hidden" name="step" value="apply" />';

	printf( '<h2>%s</h2>', esc_html__( 'Proposals', 'lynbro-seo-schema' ) );
	echo '<table class="widefat striped"><thead><tr>';
	printf(
		'<th style="width:3em"></th><th>%s</th><th>%s</th><th>%s</th>',
		esc_html__( 'Change', 'lynbro-seo-schema' ),
		esc_html__( 'Why', 'lynbro-seo-schema' ),
		esc_html__( 'Now', 'lynbro-seo-schema' )
	);
	echo '</tr></thead><tbody>';

	foreach ( $proposals as $proposal ) {
		$actionable = 0 !== strpos( (string) $proposal['target'], 'scan:' );

		echo '<tr>';
		if ( $actionable ) {
			printf(
				'<td><input type="checkbox" name="targets[]" value="%s" checked /></td>',
				esc_attr( (string) $proposal['target'] )
			);
		} else {
			echo '<td>&#8212;</td>';
		}
		printf(
			'<td><strong>%s</strong><br /><code>%s</code></td><td>%s</td><td>%s</td>',
			esc_html( lynbro_seo_proposal_label( $proposal ) ),
			esc_html( (string) $proposal['target'] ),
			esc_html( (string) $proposal['reason'] ),
			esc_html( '' === $proposal['from'] ? __( 'not set', 'lynbro-seo-schema' ) : (string) $proposal['from'] )
		);
		echo '</tr>';
	}

	echo '</tbody></table>';
	submit_button( __( 'Apply the ticked proposals', 'lynbro-seo-schema' ) );
	echo '</form>';
}

/**
 * A human label for one proposal.
 *
 * @param array<string,mixed> $proposal Proposal.
 * @return string
 */
function lynbro_seo_proposal_label( $proposal ) {
	$target = (string) $proposal['target'];
	$parts  = explode( ':', $target );

	if ( 'rule' === $parts[0] ) {
		return sprintf(
			/* translators: %s: the thing to be kept out of search results. */
			__( 'Keep out of search results: %s', 'lynbro-seo-schema' ),
			implode( ':', array_slice( $parts, 1 ) )
		);
	}
	if ( 'setting' === $parts[0] ) {
		return sprintf(
			/* translators: 1: setting name, 2: proposed value. */
			__( 'Set %1$s to “%2$s”', 'lynbro-seo-schema' ),
			isset( $parts[1] ) ? $parts[1] : '',
			(string) $proposal['to']
		);
	}
	if ( 'post' === $parts[0] && isset( $parts[1] ) ) {
		return sprintf(
			/* translators: 1: page title, 2: proposed description. */
			__( 'Describe “%1$s” as: %2$s', 'lynbro-seo-schema' ),
			get_the_title( (int) $parts[1] ),
			(string) $proposal['to']
		);
	}

	return $target;
}

/**
 * One assistant action button.
 *
 * @param string $action  Step name.
 * @param string $label   Button label.
 * @param string $variant primary, secondary or delete.
 * @param bool   $confirm Ask first.
 * @return void
 */
function lynbro_seo_assistant_button( $action, $label, $variant = 'secondary', $confirm = false ) {
	$classes = array(
		'primary'   => 'button button-primary',
		'secondary' => 'button',
		'delete'    => 'button button-link-delete',
	);

	printf( '<form method="post" action="%s" style="display:inline-block;margin-right:.5em">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'lynbro_seo_assistant', 'lynbro_seo_assistant_nonce' );
	echo '<input type="hidden" name="action" value="lynbro_seo_assistant" />';
	printf( '<input type="hidden" name="step" value="%s" />', esc_attr( $action ) );
	printf(
		'<button type="submit" class="%s"%s>%s</button>',
		esc_attr( isset( $classes[ $variant ] ) ? $classes[ $variant ] : 'button' ),
		$confirm ? ' data-lynbro-confirm="1"' : '',
		esc_html( $label )
	);
	echo '</form>';
}

/**
 * Handle an assistant action.
 *
 * @return void
 */
function lynbro_seo_handle_assistant() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to use the SEO assistant.', 'lynbro-seo-schema' ) );
	}
	check_admin_referer( 'lynbro_seo_assistant', 'lynbro_seo_assistant_nonce' );

	$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';

	switch ( $step ) {
		case 'inspect':
			$proposals = Lynbro_SEO_Assistant::inspect();
			Lynbro_SEO_Assistant::store( $proposals );
			lynbro_seo_set_flash(
				'info',
				$proposals
					? __( 'Here is what the site looks like from a search engine\'s side.', 'lynbro-seo-schema' )
					: __( 'Nothing to propose — the settings that matter are already filled in.', 'lynbro-seo-schema' )
			);
			break;

		case 'draft':
			$missing = Lynbro_SEO_Assistant::posts_missing_description( 20 );
			$drafts  = Lynbro_SEO_Assistant::draft_descriptions( $missing );
			if ( is_wp_error( $drafts ) ) {
				lynbro_seo_set_flash( 'error', $drafts->get_error_message() );
				break;
			}
			Lynbro_SEO_Assistant::store( $drafts );
			lynbro_seo_set_flash(
				'success',
				sprintf(
					/* translators: %d: number of drafts. */
					_n( '%d description drafted. Nothing has been saved yet.', '%d descriptions drafted. Nothing has been saved yet.', count( $drafts ), 'lynbro-seo-schema' ),
					count( $drafts )
				)
			);
			break;

		case 'apply':
			$targets = isset( $_POST['targets'] ) && is_array( $_POST['targets'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['targets'] ) )
				: array();
			$report  = Lynbro_SEO_Assistant::apply( $targets );
			lynbro_seo_set_flash(
				'success',
				sprintf(
					/* translators: %d: number of changes applied. */
					_n( '%d change applied. You can undo it from this screen.', '%d changes applied. You can undo them from this screen.', (int) $report['applied'], 'lynbro-seo-schema' ),
					(int) $report['applied']
				)
			);
			break;

		case 'revert':
			$report = Lynbro_SEO_Assistant::revert();
			lynbro_seo_set_flash(
				'success',
				sprintf(
					/* translators: %d: number of changes undone. */
					_n( '%d change undone.', '%d changes undone.', (int) $report['reverted'], 'lynbro-seo-schema' ),
					(int) $report['reverted']
				)
			);
			break;

		case 'test':
			$result = Lynbro_SEO_AI::test();
			if ( is_wp_error( $result ) ) {
				lynbro_seo_set_flash( 'error', $result->get_error_message() );
				break;
			}
			lynbro_seo_set_flash( 'success', __( 'An AI provider that can write text is connected.', 'lynbro-seo-schema' ) );
			break;

		default:
			lynbro_seo_set_flash( 'error', __( 'Unknown step.', 'lynbro-seo-schema' ) );
	}

	wp_safe_redirect( admin_url( 'admin.php?page=lynbro-seo-assistant' ) );
	exit;
}
add_action( 'admin_post_lynbro_seo_assistant', 'lynbro_seo_handle_assistant' );
