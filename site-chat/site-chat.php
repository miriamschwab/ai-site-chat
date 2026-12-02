<?php
/**
 * Plugin Name:       AI Site Chat
 * Plugin URI:        https://miriamschwab.me/plugins/site-chat
 * Description:       Adds an AI-powered floating chat widget to your site. Visitors can ask questions and get answers based on your published content, powered by Claude.
 * Version:           2.10.2
 * Author:            Miriam Schwab
 * Author URI:        https://miriamschwab.me
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       site-chat
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 *
 * @package Site_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SITE_CHAT_VERSION', '2.10.2' );
define( 'SITE_CHAT_MAX_CONTEXT_CHARS', 200000 );
define( 'SITE_CHAT_MAX_POST_CONTENT_CHARS', 1500 );
define( 'SITE_CHAT_MAX_FIELD_CHARS', 500 );
// Characters, not bytes: the input's maxlength counts characters, and so must the server.
define( 'SITE_CHAT_MAX_QUESTION_CHARS', 500 );

require_once plugin_dir_path( __FILE__ ) . 'includes/abilities.php';

// ---------------------------------------------------------------------------
// Activation / deactivation
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, 'site_chat_activate' );
register_deactivation_hook( __FILE__, 'site_chat_deactivate' );

/**
 * Clear the cached content context when the plugin is deactivated.
 *
 * @return void
 */
function site_chat_deactivate() {
	delete_transient( 'site_chat_context_cache' );
}

/**
 * Create the conversation log table on activation.
 *
 * @return void
 */
function site_chat_activate() {
	global $wpdb;
	$table   = $wpdb->prefix . 'site_chat_log';
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		question text NOT NULL,
		answer text NOT NULL,
		ip_hash varchar(32) NOT NULL DEFAULT '',
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id)
	) {$charset};";
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

// ---------------------------------------------------------------------------
// i18n
// ---------------------------------------------------------------------------

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'site-chat', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

// ---------------------------------------------------------------------------
// Settings
// ---------------------------------------------------------------------------

add_action(
	'admin_menu',
	function () {
		add_options_page(
			__( 'AI Site Chat', 'site-chat' ),
			__( 'AI Site Chat', 'site-chat' ),
			'manage_options',
			'site-chat',
			'site_chat_settings_page'
		);
		add_options_page(
			__( 'AI Site Chat — Chat Log', 'site-chat' ),
			__( 'AI Site Chat Log', 'site-chat' ),
			'manage_options',
			'site-chat-log',
			'site_chat_log_page'
		);
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=site-chat' ) ) . '">' . esc_html__( 'Settings', 'site-chat' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
);

add_filter(
	'plugin_row_meta',
	function ( $links, $file ) {
		if ( plugin_basename( __FILE__ ) !== $file ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( 'https://miriamschwab.me/plugins/site-chat' ) . '" target="_blank">' . esc_html__( 'Visit plugin site', 'site-chat' ) . '</a>';
		return $links;
	},
	10,
	2
);

// Ensure DB table exists — runs dbDelta once per version bump, covers installs that
// bypassed the activation hook (e.g. manual file replacement during updates).
add_action(
	'admin_init',
	function () {
		if ( get_option( 'site_chat_db_version' ) !== SITE_CHAT_VERSION ) {
			site_chat_activate();
			update_option( 'site_chat_db_version', SITE_CHAT_VERSION );
		}
	}
);

add_action(
	'admin_init',
	function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'AI Site Chat',
			wp_kses_post(
				sprintf(
				/* translators: %s: link to Anthropic privacy policy */
					__( 'When a visitor submits a question via the AI Site Chat widget, the question and the AI-generated answer may be stored in your site\'s database if the "Log conversations" setting is enabled. Logs are visible only to site administrators and are never shared with third parties. The visitor\'s IP address is stored only as a one-way hash (MD5) for rate-limiting purposes. Questions and site content are sent to the Anthropic API to generate answers; see %s for details.', 'site-chat' ),
					'<a href="https://www.anthropic.com/privacy" target="_blank" rel="noopener">Anthropic\'s privacy policy</a>'
				)
			)
		);
	}
);

/**
 * The widget's editable text settings, mapped to their maximum length in characters.
 *
 * @return array<string, int>
 */
function site_chat_widget_text_options() {
	return array(
		'site_chat_toggle_label' => 60,
		'site_chat_header_text'  => 60,
		'site_chat_welcome_text' => 200,
	);
}

/**
 * Sanitize one widget text setting: plain text, trimmed, capped at its maximum length.
 *
 * @param mixed  $val    Raw value.
 * @param string $option Option name, a key of site_chat_widget_text_options().
 * @return string
 */
function site_chat_sanitize_widget_text( $val, $option ) {
	$limits = site_chat_widget_text_options();
	$max    = isset( $limits[ $option ] ) ? $limits[ $option ] : 60;
	return trim( mb_substr( sanitize_text_field( is_scalar( $val ) ? (string) $val : '' ), 0, $max ) );
}

/**
 * Default, translatable text for a widget text setting.
 *
 * @param string $option Option name.
 * @return string
 */
function site_chat_widget_text_default( $option ) {
	switch ( $option ) {
		case 'site_chat_toggle_label':
			return __( 'Ask about this site', 'site-chat' );
		case 'site_chat_header_text':
			return __( '// ask me anything', 'site-chat' );
		case 'site_chat_welcome_text':
			return __( 'Ask me anything about this site', 'site-chat' );
	}
	return '';
}

/**
 * Text the widget shows for a setting: the stored value, or the translated default when empty.
 *
 * Keeping the default out of the database means an untouched site keeps following its translation.
 *
 * @param string $option Option name.
 * @return string
 */
function site_chat_widget_text( $option ) {
	$stored = trim( (string) get_option( $option, '' ) );
	return '' !== $stored ? $stored : site_chat_widget_text_default( $option );
}

add_action(
	'admin_init',
	function () {
		foreach ( array_keys( site_chat_widget_text_options() ) as $site_chat_text_option ) {
			register_setting(
				'site_chat',
				$site_chat_text_option,
				array(
					'sanitize_callback' => function ( $val ) use ( $site_chat_text_option ) {
						return site_chat_sanitize_widget_text( $val, $site_chat_text_option );
					},
				)
			);
		}
		register_setting(
			'site_chat',
			'site_chat_api_key',
			array(
				'sanitize_callback' => function ( $val ) {
					return mb_substr( sanitize_text_field( $val ), 0, 200 );
				},
			)
		);
		register_setting(
			'site_chat',
			'site_chat_enabled',
			array(
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);
		register_setting(
			'site_chat',
			'site_chat_rate_limit',
			array(
				'sanitize_callback' => 'absint',
			)
		);
		register_setting(
			'site_chat',
			'site_chat_custom_instructions',
			array(
				'sanitize_callback' => function ( $val ) {
					return mb_substr( sanitize_textarea_field( $val ), 0, 2000 );
				},
			)
		);
		register_setting(
			'site_chat',
			'site_chat_post_types',
			array(
				'sanitize_callback' => function ( $val ) {
					if ( ! is_array( $val ) ) {
						return array();
					}
					return array_values( array_map( 'sanitize_key', $val ) );
				},
			)
		);
		register_setting(
			'site_chat',
			'site_chat_post_type_limits',
			array(
				'sanitize_callback' => 'site_chat_sanitize_post_type_limits',
			)
		);
		register_setting(
			'site_chat',
			'site_chat_excluded_fields',
			array(
				'sanitize_callback' => function ( $val ) {
					return mb_substr( sanitize_textarea_field( $val ), 0, 2000 );
				},
			)
		);
		register_setting(
			'site_chat',
			'site_chat_log_enabled',
			array(
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);
		register_setting(
			'site_chat',
			'site_chat_contact_url',
			array(
				'sanitize_callback' => function ( $val ) {
					return esc_url_raw( mb_substr( $val, 0, 500 ) );
				},
			)
		);
		register_setting(
			'site_chat',
			'site_chat_newsletter_url',
			array(
				'sanitize_callback' => function ( $val ) {
					return esc_url_raw( mb_substr( $val, 0, 500 ) );
				},
			)
		);
	}
);

/**
 * Sanitize the per-post-type content length map.
 *
 * @param mixed $val Raw option value: post type slug => character limit.
 * @return array<string, int> Sanitized map.
 */
function site_chat_sanitize_post_type_limits( $val ) {
	if ( ! is_array( $val ) ) {
		return array();
	}
	$out = array();
	foreach ( $val as $slug => $limit ) {
		$slug  = sanitize_key( $slug );
		$limit = absint( $limit );
		if ( '' === $slug || 0 === $limit ) {
			continue;
		}
		$out[ $slug ] = min( $limit, SITE_CHAT_MAX_CONTEXT_CHARS );
	}
	return $out;
}

/**
 * Maximum characters of content one post of a given type may contribute.
 *
 * Short-form types (changelogs, release notes, link roundups) can be capped well
 * below the global default so they do not crowd out long-form content.
 *
 * @param string $post_type Post type slug.
 * @return int Character limit, always at least 1.
 */
function site_chat_post_content_limit( $post_type ) {
	$limits = get_option( 'site_chat_post_type_limits', array() );
	$limit  = SITE_CHAT_MAX_POST_CONTENT_CHARS;

	if ( is_array( $limits ) && ! empty( $limits[ $post_type ] ) ) {
		$limit = (int) $limits[ $post_type ];
	}

	/**
	 * Filters the per-post content character limit used when building the context index.
	 *
	 * @param int    $limit     Character limit for this post type.
	 * @param string $post_type Post type slug.
	 */
	$limit = (int) apply_filters( 'site_chat_context_post_content_limit', $limit, $post_type );

	return max( 1, $limit );
}

/**
 * Custom field names excluded from the context index.
 *
 * Names are matched case-insensitively and may use `*` as a wildcard, so
 * `media_*` and `*_eyebrow` both work. Presentation-only fields (layout widths,
 * embed markup, link labels, machine-format dates) cost context budget without
 * telling the model anything it can use.
 *
 * @return string[] Patterns to exclude.
 */
function site_chat_excluded_fields() {
	$raw  = (string) get_option( 'site_chat_excluded_fields', '' );
	$list = preg_split( '/[\r\n,]+/', $raw );
	$list = is_array( $list ) ? array_map( 'trim', $list ) : array();

	/**
	 * Filters the custom field name patterns excluded from the context index.
	 *
	 * @param string[] $list Patterns, which may contain `*` wildcards.
	 */
	$list = apply_filters( 'site_chat_excluded_fields', $list );

	$list = array_filter( (array) $list, 'is_string' );
	$list = array_filter(
		array_map( 'trim', $list ),
		function ( $pattern ) {
			return '' !== $pattern;
		}
	);

	return array_values( array_unique( $list ) );
}

/**
 * Whether a custom field name matches any exclusion pattern.
 *
 * @param string   $field_key Field name.
 * @param string[] $excluded  Patterns from site_chat_excluded_fields().
 * @return bool True when the field should be skipped.
 */
function site_chat_is_field_excluded( $field_key, array $excluded ) {
	foreach ( $excluded as $pattern ) {
		$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/i';
		if ( preg_match( $regex, $field_key ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Normalize a custom field value for the context index.
 *
 * Strips markup (including the contents of script and style blocks, so embed
 * code cannot leak into the prompt as text), collapses whitespace, and caps the
 * length so one field cannot dominate a record.
 *
 * @param mixed  $value     Raw field value.
 * @param string $field_key Field name, passed to the length filter.
 * @param string $post_type Post type slug, passed to the length filter.
 * @return string Cleaned value, possibly empty.
 */
function site_chat_clean_field_value( $value, $field_key, $post_type ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}

	$value = wp_strip_all_tags( (string) $value );
	$value = trim( preg_replace( '/\s+/', ' ', $value ) );

	/**
	 * Filters the maximum characters a single custom field may contribute.
	 *
	 * @param int    $limit     Character limit. 0 disables the cap.
	 * @param string $field_key Field name.
	 * @param string $post_type Post type slug.
	 */
	$limit = (int) apply_filters( 'site_chat_max_field_chars', SITE_CHAT_MAX_FIELD_CHARS, $field_key, $post_type );

	if ( $limit > 0 ) {
		$value = mb_substr( $value, 0, $limit );
	}

	return $value;
}

/**
 * Post type slugs that are never useful as chat context.
 * Used to build the default selection — users can override via the settings page.
 */
function site_chat_excluded_by_default() {
	return array(
		'attachment',
		'elementor_library',
		'e-floating-buttons',
		'e-landing-page',
		'acf-taxonomy',
		'acf-post-type',
		'acf-field-group',
		'acf-field',
		'angie_snippet',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_navigation',
		'wp_font_face',
		'wp_font_family',
	);
}

/**
 * Returns the post types that should be indexed, respecting the saved setting.
 * On first use (no saved value), returns all show_ui types minus known non-content types.
 */
function site_chat_active_post_types() {
	$saved = get_option( 'site_chat_post_types', null );
	if ( null !== $saved ) {
		return (array) $saved;
	}
	$all = array_merge(
		array( 'post', 'page' ),
		get_post_types(
			array(
				'show_ui'  => true,
				'_builtin' => false,
			),
			'names'
		)
	);
	return array_values( array_diff( $all, site_chat_excluded_by_default() ) );
}

/**
 * Render the AI Site Chat settings page.
 *
 * @return void
 */
function site_chat_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'AI Site Chat', 'site-chat' ); ?></h1>
		<p>
			<?php esc_html_e( 'Adds a floating AI chat widget that answers visitor questions based on your published content.', 'site-chat' ); ?>
			<?php printf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=site-chat-log' ) ), esc_html__( 'View Chat Log →', 'site-chat' ) ); ?>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'site_chat' ); ?>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable chat widget', 'site-chat' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="site_chat_enabled" value="1"
								<?php checked( 1, get_option( 'site_chat_enabled', 1 ) ); ?> />
							<?php esc_html_e( 'Show chat widget on the frontend', 'site-chat' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Anthropic API Key', 'site-chat' ); ?></th>
					<td>
						<input type="password" name="site_chat_api_key"
							value="<?php echo esc_attr( get_option( 'site_chat_api_key', '' ) ); ?>"
							class="regular-text" autocomplete="off" />
						<p class="description">
							<?php
							printf(
								/* translators: %s: URL to Anthropic console */
								esc_html__( 'Your Anthropic API key. Get one at %s.', 'site-chat' ),
								'<a href="https://console.anthropic.com" target="_blank" rel="noopener">console.anthropic.com</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Rate Limit', 'site-chat' ); ?></th>
					<td>
						<input type="number" name="site_chat_rate_limit"
							value="<?php echo absint( get_option( 'site_chat_rate_limit', 10 ) ); ?>"
							min="1" max="200" style="width:80px" />
						<label> <?php esc_html_e( 'requests per IP per hour', 'site-chat' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content to Index', 'site-chat' ); ?></th>
					<td>
						<?php
						$all_types = array_merge(
							array( 'post', 'page' ),
							get_post_types(
								array(
									'show_ui'  => true,
									'_builtin' => false,
								),
								'names'
							)
						);
						$all_types = array_values( array_diff( $all_types, array( 'attachment' ) ) );
						$active    = site_chat_active_post_types();
						foreach ( $all_types as $slug ) {
							$obj   = get_post_type_object( $slug );
							$label = $obj ? $obj->labels->name : $slug;
							?>
							<label style="display:block;margin-bottom:4px;">
								<input type="checkbox"
									name="site_chat_post_types[]"
									value="<?php echo esc_attr( $slug ); ?>"
									<?php checked( in_array( $slug, $active, true ) ); ?> />
								<?php echo esc_html( $label ); ?>
								<span style="color:#888;font-size:12px;">(<?php echo esc_html( $slug ); ?>)</span>
								<input type="number" min="1" step="1"
									name="site_chat_post_type_limits[<?php echo esc_attr( $slug ); ?>]"
									value="<?php echo absint( site_chat_post_content_limit( $slug ) ); ?>"
									style="width:90px;margin-left:8px;" />
								<span style="color:#888;font-size:12px;"><?php esc_html_e( 'chars max', 'site-chat' ); ?></span>
							</label>
							<?php
						}
						?>
						<p class="description"><?php esc_html_e( 'Choose which post types the AI can draw on when answering questions. Uncheck framework types like Elementor templates or ACF configuration — they consume context budget without adding useful content.', 'site-chat' ); ?></p>
						<p class="description">
							<?php
							printf(
								/* translators: %s: default per-post character limit */
								esc_html__( 'The character box next to each type caps how much of one item\'s content is indexed (default %s). Lower it for short-form types like changelog or release-note entries, so long-form content keeps more of the budget.', 'site-chat' ),
								esc_html( number_format( SITE_CHAT_MAX_POST_CONTENT_CHARS ) )
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Excluded Custom Fields', 'site-chat' ); ?></th>
					<td>
						<textarea name="site_chat_excluded_fields" class="large-text code" rows="4"
							placeholder="media_embed&#10;*_eyebrow&#10;text_width"
							><?php echo esc_textarea( get_option( 'site_chat_excluded_fields', '' ) ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'Optional. Custom field names to leave out of the index, one per line. Matching ignores case and accepts * as a wildcard, so media_* and *_eyebrow both work.', 'site-chat' ); ?>
						</p>
						<p class="description">
							<?php
							printf(
								/* translators: %s: per-field character limit */
								esc_html__( 'Use this for fields that cost context without adding meaning: embed markup, link labels like "watch" or "listen", layout settings, and machine-format dates that sit next to a readable one. Markup is stripped from every field that is indexed, and each one is capped at %s characters.', 'site-chat' ),
								esc_html( number_format( SITE_CHAT_MAX_FIELD_CHARS ) )
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Custom Instructions', 'site-chat' ); ?></th>
					<td>
						<textarea name="site_chat_custom_instructions" class="large-text" rows="4"
							><?php echo esc_textarea( get_option( 'site_chat_custom_instructions', '' ) ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'Optional. Additional instructions for the AI — tone, persona, topics to emphasize, or anything it should know beyond the site content. Added to the end of the system prompt.', 'site-chat' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Log conversations', 'site-chat' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="site_chat_log_enabled" value="1"
								<?php checked( 1, get_option( 'site_chat_log_enabled', 1 ) ); ?> />
							<?php esc_html_e( 'Save visitor questions and AI answers to the chat log', 'site-chat' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Logs are stored in your database and visible only to admins. Disable if you prefer not to store visitor questions.', 'site-chat' ); ?>
							<a href="<?php echo esc_url( admin_url( 'options-general.php?page=site-chat-log' ) ); ?>"><?php esc_html_e( 'View Chat Log →', 'site-chat' ); ?></a>
						</p>
					</td>
				</tr>
				<?php
				$site_chat_text_fields = array(
					'site_chat_toggle_label' => array(
						'label' => __( 'Chat button text', 'site-chat' ),
						'help'  => __( 'The label on the button that opens the chat. It is also the button\'s name for screen readers. On narrow screens only the icon shows.', 'site-chat' ),
					),
					'site_chat_header_text'  => array(
						'label' => __( 'Chat header text', 'site-chat' ),
						'help'  => __( 'The text at the top of the open chat panel.', 'site-chat' ),
					),
					'site_chat_welcome_text' => array(
						'label' => __( 'Welcome message', 'site-chat' ),
						'help'  => __( 'The first message visitors see when they open the chat.', 'site-chat' ),
					),
				);
				$site_chat_text_limits = site_chat_widget_text_options();
				foreach ( $site_chat_text_fields as $site_chat_option => $site_chat_field ) :
					?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $site_chat_option ); ?>"><?php echo esc_html( $site_chat_field['label'] ); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr( $site_chat_option ); ?>" name="<?php echo esc_attr( $site_chat_option ); ?>"
							value="<?php echo esc_attr( get_option( $site_chat_option, '' ) ); ?>"
							placeholder="<?php echo esc_attr( site_chat_widget_text_default( $site_chat_option ) ); ?>"
							maxlength="<?php echo absint( $site_chat_text_limits[ $site_chat_option ] ); ?>"
							class="regular-text" />
						<p class="description">
							<?php echo esc_html( $site_chat_field['help'] ); ?>
							<?php esc_html_e( 'Leave empty to use the default shown in the box.', 'site-chat' ); ?>
						</p>
					</td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Follow-up: Contact URL', 'site-chat' ); ?></th>
					<td>
						<input type="url" name="site_chat_contact_url"
							value="<?php echo esc_attr( get_option( 'site_chat_contact_url', '' ) ); ?>"
							class="regular-text" placeholder="https://example.com/contact/" />
						<p class="description"><?php esc_html_e( 'Optional. When a visitor says they\'re done chatting, a "Contact us" button will appear linking here.', 'site-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Follow-up: Newsletter URL', 'site-chat' ); ?></th>
					<td>
						<input type="url" name="site_chat_newsletter_url"
							value="<?php echo esc_attr( get_option( 'site_chat_newsletter_url', '' ) ); ?>"
							class="regular-text" placeholder="https://example.com/newsletter/" />
						<p class="description"><?php esc_html_e( 'Optional. When a visitor says they\'re done chatting, a "Subscribe to newsletter" button will appear linking here.', 'site-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Abilities API', 'site-chat' ); ?></th>
					<td>
						<p><?php esc_html_e( 'AI agents can read settings and chat logs, and update settings, via the WordPress Abilities API. Requires WordPress 6.9+.', 'site-chat' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<hr />
		<h2><?php esc_html_e( 'Debug: Content Index', 'site-chat' ); ?></h2>
		<p><?php esc_html_e( 'Shows the exact content being sent to the AI as context. Use this to verify your posts and custom fields are being indexed correctly.', 'site-chat' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'site_chat_debug', 'site_chat_debug_nonce' ); ?>
			<input type="hidden" name="site_chat_action" value="debug_context" />
			<?php submit_button( __( 'View Content Index', 'site-chat' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
		if (
			isset( $_POST['site_chat_action'] ) &&
			'debug_context' === $_POST['site_chat_action'] &&
			isset( $_POST['site_chat_debug_nonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['site_chat_debug_nonce'] ) ), 'site_chat_debug' )
		) {
			$context    = site_chat_get_context();
			$char_count = mb_strlen( $context );
			$post_types = site_chat_active_post_types();
			echo '<p><strong>';
			printf(
				/* translators: 1: character count, 2: limit */
				esc_html__( 'Context size: %1$s characters (limit: %2$s)', 'site-chat' ),
				esc_html( number_format( $char_count ) ),
				esc_html( number_format( SITE_CHAT_MAX_CONTEXT_CHARS ) )
			);
			echo '</strong></p>';
			echo '<p>' . esc_html__( 'Post types being indexed: ', 'site-chat' ) . '<code>' . esc_html( implode( ', ', $post_types ) ) . '</code></p>';

			// Breakdown of where the characters actually go, so a post type or a
			// single oversized record that is crowding out the budget is visible
			// without reading the whole index.
			$stats = site_chat_get_context_stats( 5 );

			echo '<table class="widefat striped" style="max-width:760px;margin-bottom:16px;"><thead><tr>';
			echo '<th>' . esc_html__( 'Post type', 'site-chat' ) . '</th>';
			echo '<th>' . esc_html__( 'Items', 'site-chat' ) . '</th>';
			echo '<th>' . esc_html__( 'Characters', 'site-chat' ) . '</th>';
			echo '<th>' . esc_html__( 'Share', 'site-chat' ) . '</th>';
			echo '<th>' . esc_html__( 'Average', 'site-chat' ) . '</th>';
			echo '<th>' . esc_html__( 'Limit', 'site-chat' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $stats['by_post_type'] as $row ) {
				echo '<tr>';
				echo '<td>' . esc_html( $row['label'] ) . ' <span style="color:#888;">(' . esc_html( $row['post_type'] ) . ')</span></td>';
				echo '<td>' . absint( $row['items'] ) . '</td>';
				echo '<td>' . esc_html( number_format( $row['chars'] ) ) . '</td>';
				echo '<td>' . esc_html( number_format( $row['percent_of_total'], 1 ) ) . '%</td>';
				echo '<td>' . esc_html( number_format( $row['average_chars'] ) ) . '</td>';
				echo '<td>' . esc_html( number_format( $row['limit'] ) ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';

			if ( ! empty( $stats['largest_records'] ) ) {
				echo '<p><strong>' . esc_html__( 'Largest individual records', 'site-chat' ) . '</strong></p><ol style="margin-bottom:16px;">';
				foreach ( $stats['largest_records'] as $record ) {
					printf(
						'<li>%1$s <span style="color:#888;">(%2$s)</span> — %3$s</li>',
						esc_html( $record['title'] ),
						esc_html( $record['post_type'] ),
						esc_html(
							sprintf(
								/* translators: %s: character count */
								__( '%s characters', 'site-chat' ),
								number_format( $record['chars'] )
							)
						)
					);
				}
				echo '</ol>';
			}

			echo '<textarea readonly style="width:100%;height:400px;font-family:monospace;font-size:12px;">' . esc_textarea( $context ) . '</textarea>';
		}
		?>
		<hr />
		<h2><?php esc_html_e( 'Third-Party Service Disclosure', 'site-chat' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %s: link to Anthropic privacy policy */
				esc_html__( 'When a visitor asks a question, this plugin sends your site\'s published content and the visitor\'s question to the Anthropic API. By activating AI Site Chat you agree to %s.', 'site-chat' ),
				'<a href="https://www.anthropic.com/privacy" target="_blank" rel="noopener">' . esc_html__( "Anthropic's privacy policy", 'site-chat' ) . '</a>'
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * HTML allowed in rendered chat log entries.
 *
 * @return array<string, array<string, array<mixed>>> wp_kses allowlist.
 */
function site_chat_log_allowed_html() {
	return array(
		'p'          => array( 'class' => array() ),
		'strong'     => array(),
		'em'         => array(),
		'code'       => array(),
		'a'          => array(
			'href'   => array(),
			'target' => array(),
			'rel'    => array(),
		),
		'ul'         => array(),
		'ol'         => array( 'start' => array() ),
		'li'         => array(),
		'blockquote' => array(),
		'hr'         => array(),
	);
}

/**
 * Build a safe link, or fall back to the label alone if the URL is rejected.
 *
 * @param string $url        Raw URL from the logged text.
 * @param string $label_html Already-escaped link text.
 * @return string HTML.
 */
function site_chat_log_link( $url, $label_html ) {
	$safe = esc_url( $url );
	if ( '' === $safe ) {
		return $label_html;
	}
	return '<a href="' . $safe . '" target="_blank" rel="noopener noreferrer">' . $label_html . '</a>';
}

/**
 * Render inline Markdown to escaped HTML: **bold**, `code`, [text](url), *italic*, bare URLs.
 *
 * Mirrors renderInline() in the chat widget, so the log shows answers the way visitors
 * saw them. Every text run is passed through esc_html() and every URL through esc_url()
 * as it is emitted, so the returned HTML carries no unescaped input.
 *
 * @param string $text  Raw Markdown fragment.
 * @param int    $depth Recursion guard for nested formatting.
 * @return string HTML.
 */
function site_chat_log_markdown_inline( $text, $depth = 0 ) {
	$text = (string) $text;

	if ( $depth > 6 ) {
		return esc_html( $text );
	}

	$pattern = '#\*\*([\s\S]+?)\*\*|`([^`]+?)`|\[([^\]]+)\]\((https?://[^)\s]+)\)|\*([^\s*][^*\n]*?[^\s*]|[^\s*])\*|(https?://\S+)#u';
	$found   = preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

	// Malformed UTF-8 makes preg bail; fall back to plain escaped text.
	if ( false === $found || ! $found ) {
		return esc_html( $text );
	}

	$out  = '';
	$last = 0;

	foreach ( $matches as $m ) {
		$offset = $m[0][1];
		if ( $offset > $last ) {
			$out .= esc_html( substr( $text, $last, $offset - $last ) );
		}

		if ( isset( $m[1] ) && -1 !== $m[1][1] ) {
			$out .= '<strong>' . site_chat_log_markdown_inline( $m[1][0], $depth + 1 ) . '</strong>';
		} elseif ( isset( $m[2] ) && -1 !== $m[2][1] ) {
			$out .= '<code>' . esc_html( $m[2][0] ) . '</code>';
		} elseif ( isset( $m[3] ) && -1 !== $m[3][1] ) {
			$out .= site_chat_log_link( $m[4][0], site_chat_log_markdown_inline( $m[3][0], $depth + 1 ) );
		} elseif ( isset( $m[5] ) && -1 !== $m[5][1] ) {
			$out .= '<em>' . site_chat_log_markdown_inline( $m[5][0], $depth + 1 ) . '</em>';
		} elseif ( isset( $m[6] ) && -1 !== $m[6][1] ) {
			// Trailing punctuation belongs to the sentence, not the URL.
			$url   = preg_replace( '/[.,;:!?)"\']+$/', '', $m[6][0] );
			$out  .= site_chat_log_link( $url, esc_html( $url ) );
			$trail = substr( $m[6][0], strlen( $url ) );
			if ( '' !== $trail ) {
				$out .= esc_html( $trail );
			}
		}

		$last = $offset + strlen( $m[0][0] );
	}

	if ( $last < strlen( $text ) ) {
		$out .= esc_html( substr( $text, $last ) );
	}

	return $out;
}

/**
 * Close open list levels, down to a given indent (or all of them).
 *
 * List items are emitted with their <li> left open so a nested list can be written
 * inside it; closing a level therefore closes the item first.
 *
 * @param string $out    HTML being built, by reference.
 * @param array  $stack  Open lists, each array( 'indent' => int, 'type' => string ), outermost first.
 * @param int    $indent Close levels deeper than this; -1 closes all.
 * @return void
 */
function site_chat_log_close_lists( &$out, &$stack, $indent = -1 ) {
	$top = end( $stack );
	while ( $top && ( $indent < 0 || $indent < $top['indent'] ) ) {
		array_pop( $stack );
		$out .= '</li></' . $top['type'] . '>';
		$top  = end( $stack );
	}
}

/**
 * Render Markdown blocks to escaped HTML: headings, lists (nestable), blockquotes,
 * horizontal rules, paragraphs, and inline formatting.
 *
 * Mirrors renderMarkdown() in the chat widget. The result still goes through wp_kses()
 * at the point of output as a final gate.
 *
 * @param string $text Raw logged text.
 * @return string HTML.
 */
function site_chat_log_markdown( $text ) {
	$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
	if ( ! $lines ) {
		return '';
	}

	$out   = '';
	$stack = array();

	foreach ( $lines as $line ) {
		$trimmed = ltrim( $line );
		$indent  = strlen( $line ) - strlen( $trimmed );
		$body    = rtrim( $trimmed );

		if ( '' === $body ) {
			site_chat_log_close_lists( $out, $stack );
			continue;
		}

		if ( preg_match( '/^([-*_])\1{2,}\s*$/', $body ) ) {
			site_chat_log_close_lists( $out, $stack );
			$out .= '<hr />';
			continue;
		}

		if ( preg_match( '/^(#{1,6})\s+(.*)$/', $body, $heading ) ) {
			site_chat_log_close_lists( $out, $stack );
			$class = 1 === strlen( $heading[1] ) ? 'sc-log-h1' : 'sc-log-h2';
			$out  .= '<p class="' . $class . '">' . site_chat_log_markdown_inline( $heading[2] ) . '</p>';
			continue;
		}

		$is_bullet  = preg_match( '/^[-*+]\s+(.*)$/', $body, $bullet );
		$is_ordered = preg_match( '/^(\d+)[.)]\s+(.*)$/', $body, $ordered );

		if ( $is_bullet || $is_ordered ) {
			$type    = $is_ordered ? 'ol' : 'ul';
			$content = site_chat_log_markdown_inline( $is_ordered ? $ordered[2] : $bullet[1] );

			site_chat_log_close_lists( $out, $stack, $indent );
			$top = end( $stack );

			if ( $top && $indent === $top['indent'] ) {
				// Same level: another item in this list, or a switch to the other list type.
				if ( $top['type'] === $type ) {
					$out .= '</li><li>' . $content;
					continue;
				}
				array_pop( $stack );
				$out .= '</li></' . $top['type'] . '>';
			}

			$start   = $is_ordered ? (int) $ordered[1] : 1;
			$attr    = ( 'ol' === $type && $start > 1 ) ? ' start="' . absint( $start ) . '"' : '';
			$out    .= '<' . $type . $attr . '><li>' . $content;
			$stack[] = array(
				'indent' => $indent,
				'type'   => $type,
			);
			continue;
		}

		site_chat_log_close_lists( $out, $stack );

		if ( preg_match( '/^>\s?(.*)$/', $body, $quote ) ) {
			$out .= '<blockquote>' . site_chat_log_markdown_inline( $quote[1] ) . '</blockquote>';
		} else {
			$out .= '<p>' . site_chat_log_markdown_inline( $body ) . '</p>';
		}
	}

	site_chat_log_close_lists( $out, $stack );

	return $out;
}

/**
 * Strip Markdown syntax down to readable plain text, for the collapsed preview.
 *
 * @param string $text Raw logged text.
 * @return string Plain text, whitespace collapsed to a single line.
 */
function site_chat_log_plain_text( $text ) {
	$text = (string) $text;

	// Note the '#' delimiters: these patterns contain unescaped forward slashes.
	$steps = array(
		'#\[([^\]]+)\]\((?:https?://[^)\s]+)\)#u'         => '$1',  // Links: keep the label.
		'#^\s*([-*_])\1{2,}\s*$#mu'                       => '',    // Horizontal rules.
		'#^\s*(?:\#{1,6}\s+|[-*+]\s+|\d+[.)]\s+|>\s?)#mu' => '',   // Block markers.
	);

	foreach ( $steps as $pattern => $replacement ) {
		$result = preg_replace( $pattern, $replacement, $text );
		if ( null !== $result ) {
			$text = $result;
		}
	}

	// Bold markers go before italics, so '**bold**' is not mistaken for an italic run.
	$text = str_replace( array( '**', '`' ), '', $text );

	$italics = preg_replace( '#\*([^\s*][^*\n]*?[^\s*]|[^\s*])\*#u', '$1', $text );
	if ( null !== $italics ) {
		$text = $italics;
	}

	$flat = preg_replace( '/\s+/u', ' ', $text );

	return trim( null === $flat ? $text : $flat );
}

/**
 * Render one chat log cell: a short preview that expands to the full text.
 *
 * Logged questions and answers can run to several thousand characters, so each
 * cell collapses to a plain-text preview and reveals the complete text through
 * a <details> toggle — the whole conversation stays readable without turning
 * every table row into a wall of text. No JavaScript involved.
 *
 * The expanded text is rendered from Markdown the same way the chat widget renders
 * it, so the log reads as visitors saw it rather than as raw syntax.
 *
 * @param string $text  The logged question or answer.
 * @param int    $limit Preview length, in characters.
 * @return void
 */
function site_chat_log_text_cell( $text, $limit = 300 ) {
	$text  = (string) $text;
	$plain = site_chat_log_plain_text( $text );

	// Short, single-line entries read fine in full — no toggle needed.
	if ( mb_strlen( $plain ) <= $limit && false === mb_strpos( trim( $text ), "\n" ) ) {
		echo '<div class="sc-log-text">';
		echo wp_kses( site_chat_log_markdown( $text ), site_chat_log_allowed_html() );
		echo '</div>';
		return;
	}

	$preview  = mb_substr( $plain, 0, $limit );
	$ellipsis = mb_strlen( $plain ) > $limit ? '…' : '';
	?>
	<details class="sc-log-entry">
		<summary>
			<span class="sc-log-preview"><?php echo esc_html( $preview . $ellipsis ); ?></span>
			<span class="sc-log-toggle sc-log-toggle-show"><?php esc_html_e( 'Show full text', 'site-chat' ); ?></span>
			<span class="sc-log-toggle sc-log-toggle-hide"><?php esc_html_e( 'Hide full text', 'site-chat' ); ?></span>
		</summary>
		<div class="sc-log-text">
			<?php echo wp_kses( site_chat_log_markdown( $text ), site_chat_log_allowed_html() ); ?>
		</div>
	</details>
	<?php
}

/**
 * Render the chat log admin page, with pagination.
 *
 * @return void
 */
function site_chat_log_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$table    = $wpdb->prefix . 'site_chat_log';
	$per_page = 50;
	$page     = max( 1, isset( $_GET['logpage'] ) ? absint( $_GET['logpage'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
	$offset   = ( $page - 1 ) * $per_page;
	// $table is a trusted, prefixed table name (not user input); it cannot be passed as a prepared placeholder.
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'AI Site Chat — Chat Log', 'site-chat' ); ?></h1>
		<style>
			.sc-log-date { width: 140px; white-space: nowrap; }
			.widefat .sc-log-answer { font-size: 12px; }
			.widefat td { vertical-align: top; }
			.sc-log-text { word-break: break-word; }
			.sc-log-text p, .sc-log-text ul, .sc-log-text ol, .sc-log-text blockquote { margin: 0 0 .7em; }
			.sc-log-text > *:last-child { margin-bottom: 0; }
			.sc-log-text ul, .sc-log-text ol { padding-left: 1.6em; }
			.sc-log-text ul { list-style: disc; }
			.sc-log-text ol { list-style: decimal; }
			.sc-log-text li { margin: 0 0 .2em; }
			.sc-log-text li > ul, .sc-log-text li > ol { margin: .2em 0 0; }
			.sc-log-text code { background: #f0f0f1; padding: 1px 4px; border-radius: 3px; font-size: .92em; }
			.sc-log-text blockquote { padding-left: .8em; border-left: 3px solid #c3c4c7; color: #50575e; }
			.sc-log-text hr { border: 0; border-top: 1px solid #dcdcde; margin: .9em 0; }
			.sc-log-text .sc-log-h1 { font-size: 1.2em; font-weight: 600; }
			.sc-log-text .sc-log-h2 { font-weight: 600; }
			.sc-log-entry > summary { cursor: pointer; list-style: none; }
			.sc-log-entry > summary::-webkit-details-marker { display: none; }
			.sc-log-preview { display: block; word-break: break-word; }
			.sc-log-entry[open] .sc-log-preview { display: none; }
			.sc-log-toggle { display: inline-block; margin-top: 4px; color: #2271b1; font-size: 12px; }
			.sc-log-entry .sc-log-toggle-hide { display: none; }
			.sc-log-entry[open] .sc-log-toggle-show { display: none; }
			.sc-log-entry[open] .sc-log-toggle-hide { display: inline-block; }
			.sc-log-toggle-show::after { content: " \25be"; }
			.sc-log-toggle-hide::after { content: " \25b4"; }
			.sc-log-toggle:hover { text-decoration: underline; }
		</style>
		<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=site-chat' ) ); ?>"><?php esc_html_e( '← Settings', 'site-chat' ); ?></a></p>
		<?php if ( ! $rows ) : ?>
			<p><?php esc_html_e( 'No conversations logged yet.', 'site-chat' ); ?></p>
		<?php else : ?>
			<p>
				<?php
				/* translators: %d: number of conversations logged. */
				printf( esc_html__( '%d conversations logged.', 'site-chat' ), absint( $total ) );
				?>
			</p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th class="sc-log-date"><?php esc_html_e( 'Date', 'site-chat' ); ?></th>
						<th style="width:30%"><?php esc_html_e( 'Question', 'site-chat' ); ?></th>
						<th><?php esc_html_e( 'Answer', 'site-chat' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td class="sc-log-date"><?php echo esc_html( $row->created_at ); ?></td>
						<td><?php site_chat_log_text_cell( $row->question ); ?></td>
						<td class="sc-log-answer"><?php site_chat_log_text_cell( $row->answer ); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$total_pages = ceil( $total / $per_page );
			if ( $total_pages > 1 ) {
				echo '<div style="margin-top:12px">';
				for ( $i = 1; $i <= $total_pages; $i++ ) {
					$url = add_query_arg(
						array(
							'page'    => 'site-chat-log',
							'logpage' => $i,
						),
						admin_url( 'options-general.php' )
					);
					if ( $i === $page ) {
						echo '<strong style="margin-right:6px">' . absint( $i ) . '</strong>';
					} else {
						echo '<a href="' . esc_url( $url ) . '" style="margin-right:6px">' . absint( $i ) . '</a>';
					}
				}
				echo '</div>';
			}
			?>
		<?php endif; ?>
	</div>
	<?php
}

// ---------------------------------------------------------------------------
// Content gathering
// ---------------------------------------------------------------------------

/**
 * Recursively extracts plain text from Elementor's _elementor_data JSON.
 * Elementor stores page content as JSON in post meta rather than post_content,
 * so post_content is often empty for Elementor-built pages.
 *
 * @param int $post_id Post ID to read `_elementor_data` from.
 * @return string Extracted plain text, or an empty string when there is no Elementor data.
 */
function site_chat_extract_elementor_text( $post_id ) {
	$raw = get_post_meta( $post_id, '_elementor_data', true );
	if ( ! $raw ) {
		return '';
	}
	$elements = json_decode( $raw, true );
	if ( ! is_array( $elements ) ) {
		return '';
	}
	$text = site_chat_walk_elementor( $elements );
	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

/**
 * Recursively collect visible text from a tree of Elementor elements.
 *
 * @param array<int, array<string, mixed>> $elements Elementor element nodes.
 * @return string Concatenated plain text from the element tree.
 */
function site_chat_walk_elementor( array $elements ) {
	// Common Elementor widget settings keys that contain visible text.
	$text_keys = array( 'editor', 'title', 'description', 'caption', 'text', 'html', 'content', 'heading' );
	$text      = '';
	foreach ( $elements as $el ) {
		if ( ! empty( $el['settings'] ) && is_array( $el['settings'] ) ) {
			foreach ( $text_keys as $key ) {
				if ( ! empty( $el['settings'][ $key ] ) && is_string( $el['settings'][ $key ] ) ) {
					$text .= ' ' . wp_strip_all_tags( $el['settings'][ $key ] );
				}
			}
		}
		if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
			$text .= site_chat_walk_elementor( $el['elements'] );
		}
	}
	return $text;
}

/**
 * Build the individual records that make up the content index.
 *
 * Kept separate from site_chat_get_context() so the stats reporter measures the
 * same records the AI actually receives, rather than a second implementation
 * that could drift away from it.
 *
 * @return array<int, array{post_type: string, label: string, title: string, chars: int, text: string}>
 */
function site_chat_build_context_records() {
	$records         = array();
	$post_types      = site_chat_active_post_types();
	$excluded_fields = site_chat_excluded_fields();

	foreach ( $post_types as $type ) {
		$type_obj   = get_post_type_object( $type );
		$type_label = $type_obj ? $type_obj->labels->singular_name : $type;

		/**
		 * Filters the maximum posts fetched per post type when building the AI context index.
		 * Set to a lower number on large sites to prevent memory exhaustion or timeouts.
		 * Default -1 fetches all published posts of that type.
		 *
		 * @param int    $limit     Posts per page. -1 for all.
		 * @param string $post_type The post type being queried.
		 */
		$per_type_limit = (int) apply_filters( 'site_chat_context_posts_limit', -1, $type );

		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'posts_per_page'   => $per_type_limit,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);

		if ( empty( $posts ) ) {
			continue;
		}

		foreach ( $posts as $post ) {
			$entry = '[' . $type_label . '] ' . $post->post_title;

			if ( 'post' === $type ) {
				$entry .= ' (' . get_the_date( 'F j, Y', $post ) . ')';
			}

			$entry .= "\n";

			$permalink = get_permalink( $post->ID );
			if ( $permalink ) {
				$entry .= 'URL: ' . $permalink . "\n";
			}

			$content = wp_strip_all_tags( $post->post_content );
			$content = trim( preg_replace( '/\s+/', ' ', $content ) );

			// Elementor stores content as JSON in post meta rather than post_content.
			// Use the Elementor-extracted text when it is richer than post_content.
			$elementor_text = site_chat_extract_elementor_text( $post->ID );
			if ( strlen( $elementor_text ) > strlen( $content ) ) {
				$content = $elementor_text;
			}

			// Cap per-post content so no single post consumes the entire context budget.
			// The limit is per post type, so short-form types can be capped lower.
			$content = mb_substr( $content, 0, site_chat_post_content_limit( $type ) );

			if ( $content ) {
				$entry .= 'Content: ' . $content . "\n";
			}

			if ( $post->post_excerpt ) {
				$entry .= 'Excerpt: ' . trim( $post->post_excerpt ) . "\n";
			}

			if ( 'post' === $type ) {
				$cats = get_the_category( $post->ID );
				if ( $cats ) {
					$entry .= 'Categories: ' . implode( ', ', wp_list_pluck( $cats, 'name' ) ) . "\n";
				}
				$tags = get_the_tags( $post->ID );
				if ( $tags ) {
					$entry .= 'Tags: ' . implode( ', ', wp_list_pluck( $tags, 'name' ) ) . "\n";
				}
			}

			// ACF fields — include strings and flat arrays (e.g. multi-select, checkbox).
			if ( function_exists( 'get_fields' ) ) {
				$acf_fields = get_fields( $post->ID );
				if ( $acf_fields && is_array( $acf_fields ) ) {
					foreach ( $acf_fields as $field_key => $field_value ) {
						if ( site_chat_is_field_excluded( $field_key, $excluded_fields ) ) {
							continue;
						}

						$field_label = ucwords( str_replace( array( '_', '-' ), ' ', $field_key ) );

						if ( is_string( $field_value ) && '' !== $field_value ) {
							$clean = site_chat_clean_field_value( $field_value, $field_key, $type );
							if ( '' !== $clean ) {
								$entry .= $field_label . ': ' . $clean . "\n";
							}
						} elseif ( is_array( $field_value ) && ! empty( $field_value ) ) {
							// Flat array of scalars (checkbox, multi-select, etc.).
							$flat = array_filter( $field_value, 'is_scalar' );
							if ( count( $flat ) === count( $field_value ) ) {
								$clean = array_filter(
									array_map(
										function ( $item ) use ( $field_key, $type ) {
											return site_chat_clean_field_value( $item, $field_key, $type );
										},
										$flat
									),
									function ( $item ) {
										return '' !== $item;
									}
								);
								if ( ! empty( $clean ) ) {
									$entry .= $field_label . ': ' . implode( ', ', $clean ) . "\n";
								}
							}
						}
					}
				}
			}

			$records[] = array(
				'post_type' => $type,
				'label'     => $type_label,
				'title'     => $post->post_title,
				'chars'     => mb_strlen( $entry ),
				'text'      => $entry,
			);
		}
	}

	return $records;
}

/**
 * Build (and cache) the plain-text content index sent to the AI as context.
 *
 * @return string Concatenated site content, capped at SITE_CHAT_MAX_CONTEXT_CHARS.
 */
function site_chat_get_context() {
	$cached = get_transient( 'site_chat_context_cache' );
	if ( false !== $cached ) {
		return $cached;
	}

	$records = site_chat_build_context_records();
	$context = implode( "\n---\n", wp_list_pluck( $records, 'text' ) );

	// Safety cap: prevent oversized payloads if content grows significantly.
	$context = mb_substr( $context, 0, SITE_CHAT_MAX_CONTEXT_CHARS );

	set_transient( 'site_chat_context_cache', $context, 12 * HOUR_IN_SECONDS );

	return $context;
}

/**
 * Measure the content index: total size, per-post-type breakdown, largest records.
 *
 * Rebuilds the index from the database rather than reading the cached string, so
 * the figures are current. That is a query per indexed post type plus meta reads,
 * so this is for admin screens and scheduled reporting, not per-request use.
 *
 * @param int $largest How many of the biggest individual records to return.
 * @return array{
 *     total_chars: int,
 *     cap_chars: int,
 *     percent_of_cap: float,
 *     truncated: bool,
 *     record_count: int,
 *     average_record_chars: int,
 *     by_post_type: array<int, array{post_type: string, label: string, items: int, chars: int, percent_of_total: float, average_chars: int, limit: int}>,
 *     largest_records: array<int, array{post_type: string, title: string, chars: int}>
 * }
 */
function site_chat_get_context_stats( $largest = 10 ) {
	$records = site_chat_build_context_records();

	// Measured the same way site_chat_get_context() assembles it, so the total
	// matches the string that is actually sent, separators included.
	$assembled   = implode( "\n---\n", wp_list_pluck( $records, 'text' ) );
	$total_chars = mb_strlen( $assembled );

	$by_type = array();
	foreach ( $records as $record ) {
		$type = $record['post_type'];
		if ( ! isset( $by_type[ $type ] ) ) {
			$by_type[ $type ] = array(
				'post_type' => $type,
				'label'     => $record['label'],
				'items'     => 0,
				'chars'     => 0,
			);
		}
		++$by_type[ $type ]['items'];
		$by_type[ $type ]['chars'] += $record['chars'];
	}

	foreach ( $by_type as $type => $row ) {
		$by_type[ $type ]['percent_of_total'] = $total_chars > 0 ? round( $row['chars'] / $total_chars * 100, 1 ) : 0.0;
		$by_type[ $type ]['average_chars']    = (int) round( $row['chars'] / $row['items'] );
		$by_type[ $type ]['limit']            = site_chat_post_content_limit( $type );
	}

	usort(
		$by_type,
		function ( $a, $b ) {
			return $b['chars'] <=> $a['chars'];
		}
	);

	$biggest = $records;
	usort(
		$biggest,
		function ( $a, $b ) {
			return $b['chars'] <=> $a['chars'];
		}
	);
	$biggest = array_slice( $biggest, 0, max( 0, (int) $largest ) );

	$largest_records = array();
	foreach ( $biggest as $record ) {
		$largest_records[] = array(
			'post_type' => $record['post_type'],
			'title'     => $record['title'],
			'chars'     => $record['chars'],
		);
	}

	$count = count( $records );

	return array(
		'total_chars'          => $total_chars,
		'cap_chars'            => SITE_CHAT_MAX_CONTEXT_CHARS,
		'percent_of_cap'       => round( $total_chars / SITE_CHAT_MAX_CONTEXT_CHARS * 100, 1 ),
		'truncated'            => $total_chars > SITE_CHAT_MAX_CONTEXT_CHARS,
		'record_count'         => $count,
		'average_record_chars' => $count > 0 ? (int) round( $total_chars / $count ) : 0,
		'by_post_type'         => $by_type,
		'largest_records'      => $largest_records,
	);
}

// Clear context cache whenever a post is saved so new content appears immediately.
add_action(
	'save_post',
	function ( $post_id ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		delete_transient( 'site_chat_context_cache' );
	}
);

// Clear the context cache when a setting that changes what gets indexed is saved.
// Without this, a new limit or exclusion has no visible effect until the 12-hour
// transient expires, which reads as the setting not working.
foreach ( array( 'site_chat_post_types', 'site_chat_post_type_limits', 'site_chat_excluded_fields' ) as $site_chat_indexed_option ) {
	add_action(
		'update_option_' . $site_chat_indexed_option,
		function () {
			delete_transient( 'site_chat_context_cache' );
		}
	);
	add_action(
		'add_option_' . $site_chat_indexed_option,
		function () {
			delete_transient( 'site_chat_context_cache' );
		}
	);
}
unset( $site_chat_indexed_option );

// ---------------------------------------------------------------------------
// REST endpoint
// ---------------------------------------------------------------------------

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'site-chat/v1',
			'/ask',
			array(
				'methods'             => 'POST',
				'callback'            => 'site_chat_handle_ask',
				'permission_callback' => '__return_true',
				'args'                => array(
					'question' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $val ) {
							// Length is checked in the handler, so a visitor gets a readable
							// message rather than "Invalid parameter(s): question".
							return is_string( $val ) && '' !== trim( $val );
						},
					),
				),
			)
		);
	}
);

/**
 * Trim an answer that stopped at max_tokens back to its last complete line.
 *
 * The final line is unfinished by definition (it can end mid-link), so it is
 * dropped. If what is left then ends on a line introducing more content (ending
 * in a colon), that goes too, since what it introduced is gone.
 *
 * @param string $answer The answer text as returned, already trimmed.
 * @return string The kept text, or '' if nothing complete remains.
 */
function site_chat_trim_cut_answer( $answer ) {
	$lines = explode( "\n", (string) $answer );
	array_pop( $lines );

	$kept = rtrim( implode( "\n", $lines ) );

	if ( '' !== $kept && ':' === mb_substr( $kept, -1 ) ) {
		$lines = explode( "\n", $kept );
		array_pop( $lines );
		$kept = rtrim( implode( "\n", $lines ) );
	}

	return $kept;
}

/**
 * Handle a chat question from the public REST endpoint.
 *
 * @param WP_REST_Request $request REST request carrying the visitor's question.
 * @return WP_REST_Response|WP_Error REST response with the AI answer, or an error.
 */
function site_chat_handle_ask( WP_REST_Request $request ) {

	// No nonce check: this is a public, read-only, unauthenticated endpoint, so a nonce
	// provides no CSRF protection (there is no privileged action or session to forge). A
	// nonce also cannot survive full-page CDN caching — it is baked into HTML the edge holds
	// for days, but WordPress nonces expire in 12-24h, which produced spurious "Invalid
	// request" errors. The IP rate limiter below is the primary abuse defence.
	if ( ! get_option( 'site_chat_enabled', 1 ) ) {
		return new WP_Error( 'disabled', __( 'Chat is currently disabled.', 'site-chat' ), array( 'status' => 503 ) );
	}

	// Checked before the rate limiter, so an over-long question does not use up a request.
	if ( mb_strlen( (string) $request->get_param( 'question' ) ) > SITE_CHAT_MAX_QUESTION_CHARS ) {
		return new WP_Error(
			'question_too_long',
			sprintf(
				/* translators: %d: maximum number of characters in a question. */
				__( 'Your question is too long. Please keep it under %d characters.', 'site-chat' ),
				SITE_CHAT_MAX_QUESTION_CHARS
			),
			array( 'status' => 400 )
		);
	}

	$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	$rate_key = 'site_chat_rl_' . md5( $ip );
	$limit    = max( 1, (int) get_option( 'site_chat_rate_limit', 10 ) );
	$count    = (int) get_transient( $rate_key );

	if ( $count >= $limit ) {
		// Alert admin once per IP per rate-limit period.
		$alert_key = 'site_chat_rl_alerted_' . md5( $ip );
		if ( ! get_transient( $alert_key ) ) {
			set_transient( $alert_key, 1, HOUR_IN_SECONDS );
			wp_mail(
				get_option( 'admin_email' ),
				sprintf( '[%s] AI Site Chat: rate limit reached', get_bloginfo( 'name' ) ),
				sprintf( "The AI Site Chat rate limit was reached on %s.\n\nLimit: %d requests/hour\nIP hash: %s", home_url(), $limit, md5( $ip ) )
			);
		}
		return new WP_Error( 'rate_limited', __( 'Too many requests. Please try again later.', 'site-chat' ), array( 'status' => 429 ) );
	}

	set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );

	$api_key = get_option( 'site_chat_api_key', '' );
	if ( ! $api_key ) {
		return new WP_Error( 'misconfigured', __( 'Chat is not configured yet.', 'site-chat' ), array( 'status' => 503 ) );
	}

	$question  = $request->get_param( 'question' );
	$context   = site_chat_get_context();
	$site_name = get_bloginfo( 'name' );
	$site_desc = get_bloginfo( 'description' );
	$custom    = (string) get_option( 'site_chat_custom_instructions', '' );

	$system = sprintf( 'You are a helpful assistant for the website "%s".', $site_name );

	if ( $site_desc ) {
		$system .= ' ' . sprintf( 'The site is described as: %s.', $site_desc );
	}

	// Read on every request, in the site's timezone, so a cached page can never make it stale.
	// English month and weekday names on purpose: this is an instruction to the model, not visitor-facing text.
	$now     = new DateTimeImmutable( 'now', wp_timezone() );
	$system .= ' ' . sprintf(
		'Today\'s date is %1$s (%2$s, site timezone %3$s).'
		. ' Use it to tell past from future: anything dated before today has already happened, and anything dated after today is upcoming.'
		. ' Never describe a past date as upcoming, and when a visitor asks what is coming up, only mention dates from today onward.',
		$now->format( 'l, F j, Y' ),
		$now->format( 'Y-m-d' ),
		wp_timezone_string()
	);

	$system .= ' Answer questions about the site and its content.'
		. ' Be conversational, concise, and direct.'
		. ' You may use Markdown formatting, but keep it light: bold, bullet lists and links only.'
		. ' Do not use headings, tables, or code blocks — answers appear in a narrow chat bubble.'
		. ' Do not wrap a link in bold.'
		. ' If a question asks for everything on a broad topic, pick the most relevant items (no more than about six), give each one short sentence and its link, and say there is more on the site. Do not try to cover every item.'
		. ' Only answer based on the site content provided below.'
		. ' If a question is not covered by the site content, say so briefly.'
		. ' Never make things up.'
		. ' When linking to content, always use the exact URL listed for that specific post or page in the site index below, formatted as a Markdown link [title](URL).'
		. ' Never link to a general section or archive page when the specific post URL is available.'
		. ' Never link to external sites.'
		. ' Answer in the language the visitor wrote in.'
		. ' Always end your response with one closing sentence on its own line asking whether you can help with anything else, in that same language. In English, use exactly: "Can I help you with anything else?"';

	if ( $custom ) {
		$system .= "\n\n" . $custom;
	}

	$system .= "\n\nSITE CONTENT:\n\n" . $context;

	$response = wp_remote_post(
		'https://api.anthropic.com/v1/messages',
		array(
			'timeout' => 60,
			'headers' => array(
				'Content-Type'      => 'application/json',
				'x-api-key'         => $api_key,
				'anthropic-version' => '2023-06-01',
			),
			'body'    => wp_json_encode(
				array(
					'model'         => 'claude-haiku-5-5',
					// Thinking and the answer share this cap. 2048 cut a long Italian
					// answer off mid-link (log id 150, 2026-11-02). Output is billed per
					// token generated, so the headroom costs nothing unless it is used.
					'max_tokens'    => 8192,
					'output_config' => array( 'effort' => 'high' ),
					'system'        => $system,
					'messages'      => array(
						array(
							'role'    => 'user',
							'content' => $question,
						),
					),
				)
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'upstream_error', __( 'Could not reach AI service.', 'site-chat' ), array( 'status' => 502 ) );
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( ! empty( $body['error'] ) ) {
		return new WP_Error( 'upstream_error', __( 'AI service returned an error.', 'site-chat' ), array( 'status' => 502 ) );
	}

	if ( isset( $body['stop_reason'] ) && 'refusal' === $body['stop_reason'] ) {
		return new WP_Error( 'declined', __( 'Sorry, I can\'t answer that one. Try asking about something on the site.', 'site-chat' ), array( 'status' => 422 ) );
	}

	// The model thinks before answering, so the reply can open with one or more
	// thinking blocks. Collect the text blocks by type — never by position.
	$answer = '';

	if ( ! empty( $body['content'] ) && is_array( $body['content'] ) ) {
		foreach ( $body['content'] as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$answer .= $block['text'];
			}
		}
	}

	$answer = trim( $answer );

	// The reply ran out of tokens part-way. Never show a cut-off answer as if it
	// were complete: drop the unfinished tail and say why.
	if ( isset( $body['stop_reason'] ) && 'max_tokens' === $body['stop_reason'] ) {
		$usage = isset( $body['usage'] ) && is_array( $body['usage'] ) ? $body['usage'] : array();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Rare operational signal for the site owner; no user data is logged.
		error_log(
			sprintf(
				'AI Site Chat: answer stopped at max_tokens (output_tokens=%d, thinking_tokens=%d, answer_chars=%d).',
				isset( $usage['output_tokens'] ) ? (int) $usage['output_tokens'] : 0,
				isset( $usage['output_tokens_details']['thinking_tokens'] ) ? (int) $usage['output_tokens_details']['thinking_tokens'] : 0,
				mb_strlen( $answer )
			)
		);

		$note   = __( 'Sorry, the answer is too long for the context of this chat. Can you try asking your question in a more focused way?', 'site-chat' );
		$kept   = site_chat_trim_cut_answer( $answer );
		$answer = '' === $kept ? $note : $kept . "\n\n" . $note;
	}

	if ( '' === $answer ) {
		return new WP_Error( 'upstream_error', __( 'Unexpected response from AI service.', 'site-chat' ), array( 'status' => 502 ) );
	}

	if ( get_option( 'site_chat_log_enabled', 1 ) ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'site_chat_log',
			array(
				'question'   => mb_substr( $question, 0, 2000 ),
				'answer'     => mb_substr( $answer, 0, 10000 ),
				'ip_hash'    => md5( $ip ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
	}

	return rest_ensure_response( array( 'answer' => $answer ) );
}

// ---------------------------------------------------------------------------
// Frontend widget — inline output via wp_footer (bypasses CDN asset caching)
// ---------------------------------------------------------------------------

add_action(
	'wp_footer',
	function () {
		if ( ! get_option( 'site_chat_enabled', 1 ) ) {
			return;
		}

		$rest_url         = esc_url( rest_url( 'site-chat/v1/ask' ) );
		$welcome_text     = site_chat_widget_text( 'site_chat_welcome_text' );
		$contact_url      = esc_js( get_option( 'site_chat_contact_url', '' ) );
		$newsletter_url   = esc_js( get_option( 'site_chat_newsletter_url', '' ) );
		$label_contact    = esc_js( __( 'Contact us', 'site-chat' ) );
		$label_newsletter = esc_js( __( 'Subscribe to newsletter', 'site-chat' ) );
		// One string for the launcher's visible label and its accessible name (WCAG 2.5.3 Label in Name).
		// The aria-label stays because the span is display:none at <=420px; open/closed is on aria-expanded.
		// Both read this one value, so a custom label from settings keeps them identical too.
		$toggle_label = site_chat_widget_text( 'site_chat_toggle_label' );
		$header_text  = site_chat_widget_text( 'site_chat_header_text' );
		?>

<div id="sc-widget" role="complementary" aria-label="<?php esc_attr_e( 'Chat with this site', 'site-chat' ); ?>">

	<button id="sc-toggle" aria-label="<?php echo esc_attr( $toggle_label ); ?>" aria-expanded="false" aria-controls="sc-panel">
		<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
		<span id="sc-toggle-label"><?php echo esc_html( $toggle_label ); ?></span>
	</button>

	<dialog id="sc-panel" aria-label="<?php esc_attr_e( 'Site chat', 'site-chat' ); ?>">
		<div id="sc-header">
			<span><?php echo esc_html( $header_text ); ?></span>
			<button id="sc-close" aria-label="<?php esc_attr_e( 'Close chat', 'site-chat' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>
			</button>
		</div>
		<div id="sc-messages" role="log" aria-live="polite" aria-label="<?php esc_attr_e( 'Chat messages', 'site-chat' ); ?>"></div>
		<div id="sc-input-row">
			<input id="sc-input" type="text"
				placeholder="<?php esc_attr_e( 'Ask a question...', 'site-chat' ); ?>"
				maxlength="<?php echo (int) SITE_CHAT_MAX_QUESTION_CHARS; ?>"
				aria-label="<?php esc_attr_e( 'Your question', 'site-chat' ); ?>"
				autocomplete="off" />
			<button id="sc-send" aria-label="<?php esc_attr_e( 'Send question', 'site-chat' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><line x1="22" y1="2" x2="11" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polygon points="22 2 15 22 11 13 2 9 22 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>
			</button>
		</div>
	</dialog>

</div>

<style>
#sc-widget {
	position: fixed;
	bottom: 24px;
	right: 24px;
	z-index: 9990;
	font-family: 'IBM Plex Mono', monospace;
	font-size: 13px;
	line-height: 1.5;
}

/* ---- Toggle button ---- */
#sc-toggle {
	display: flex;
	align-items: center;
	gap: 9px;
	background: #0A0A0A;
	color: #FAFAF8;
	border: none;
	border-radius: 40px;
	padding: 11px 18px 11px 14px;
	cursor: pointer;
	font-family: 'IBM Plex Mono', monospace;
	font-size: 12px;
	letter-spacing: 0.02em;
	box-shadow: 0 4px 20px rgba(0,0,0,0.2);
	transition: background 0.18s, transform 0.12s;
	white-space: nowrap;
}
#sc-toggle:hover  { background: #B52B00; transform: translateY(-1px); }
#sc-toggle:focus-visible { outline: 2px solid #B52B00; outline-offset: 2px; }

[data-theme="dark"] #sc-toggle              { background: #F0F0EE; color: #0A0A0A; }
[data-theme="dark"] #sc-toggle:hover        { background: #FF8C5A; color: #0A0A0A; }
@media (prefers-color-scheme: dark) {
	#sc-toggle     { background: #F0F0EE; color: #0A0A0A; }
	#sc-toggle:hover { background: #FF8C5A; color: #0A0A0A; }
}

/* ---- Panel ---- */
/* A native <dialog>, opened non-modally with show(). The first six lines reset the browser's
dialog defaults (centring margin, padding, inset, max sizes, text colour) so bottom/right still
position it. */
#sc-panel {
	margin: 0;
	padding: 0;
	inset: auto;
	color: inherit;
	max-width: none;
	max-height: none;
	position: absolute;
	bottom: calc(100% + 10px);
	right: 0;
	width: 340px;
	background: #FAFAF8;
	border: 1px solid rgba(0,0,0,0.1);
	border-radius: 12px;
	box-shadow: 0 10px 48px rgba(0,0,0,0.14);
	display: flex;
	flex-direction: column;
	overflow: hidden;
}
/* display:flex above beats the browser's closed-dialog rule, so hide it here. */
#sc-panel:not([open]) { display: none; }

[data-theme="dark"] #sc-panel {
	background: #242424;
	border-color: rgba(255,255,255,0.18);
	box-shadow: 0 10px 48px rgba(0,0,0,0.5);
}
@media (prefers-color-scheme: dark) {
	#sc-panel {
		background: #242424;
		border-color: rgba(255,255,255,0.18);
		box-shadow: 0 10px 48px rgba(0,0,0,0.5);
	}
}

/* ---- Header ---- */
#sc-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 13px 14px;
	border-bottom: 1px solid rgba(0,0,0,0.08);
	font-size: 11px;
	letter-spacing: 0.06em;
	color: #B52B00;
}
[data-theme="dark"] #sc-header {
	border-color: rgba(255,255,255,0.08);
	color: #FF8C5A;
}
@media (prefers-color-scheme: dark) {
	#sc-header {
		border-color: rgba(255,255,255,0.08);
		color: #FF8C5A;
	}
}
#sc-close {
	background: none;
	border: none;
	cursor: pointer;
	color: inherit;
	padding: 2px;
	opacity: 0.6;
	transition: opacity 0.15s;
	line-height: 0;
}
#sc-close:hover       { opacity: 1; }
#sc-close:focus-visible { outline: 2px solid #B52B00; outline-offset: 2px; border-radius: 2px; }

/* ---- Messages ---- */
#sc-messages {
	padding: 14px;
	min-height: 160px;
	max-height: 280px;
	overflow-y: auto;
	display: flex;
	flex-direction: column;
	gap: 10px;
	scroll-behavior: smooth;
}
.sc-welcome {
	font-size: 12px;
	color: #0A0A0A;
	opacity: 0.4;
	text-align: center;
	padding: 16px 0 6px;
}
[data-theme="dark"] .sc-welcome { color: #FAFAF8; }
@media (prefers-color-scheme: dark) { .sc-welcome { color: #FAFAF8; } }

.sc-msg {
	max-width: 90%;
	padding: 9px 12px;
	border-radius: 8px;
	font-size: 13px;
	line-height: 1.55;
	word-wrap: break-word;
}
.sc-user {
	background: #0A0A0A;
	color: #FAFAF8;
	align-self: flex-end;
	border-bottom-right-radius: 2px;
}
[data-theme="dark"] .sc-user { background: #EBEBEB; color: #0A0A0A; }
@media (prefers-color-scheme: dark) { .sc-user { background: #EBEBEB; color: #0A0A0A; } }

.sc-ai {
	background: rgba(0,0,0,0.05);
	color: #0A0A0A;
	align-self: flex-start;
	border-bottom-left-radius: 2px;
}
[data-theme="dark"] .sc-ai { background: rgba(255,255,255,0.08); color: #F0F0EE; }
@media (prefers-color-scheme: dark) { .sc-ai { background: rgba(255,255,255,0.08); color: #F0F0EE; } }

/* break-word, not break-all: long bare URLs still wrap, but readable link labels
	("Elementor Day @ WCEU") are no longer split mid-word. */
.sc-ai a { color: #B52B00; text-decoration: underline; overflow-wrap: break-word; }
.sc-ai a:hover { text-decoration: none; }
[data-theme="dark"] .sc-ai a { color: #FF8C5A; }
@media (prefers-color-scheme: dark) { .sc-ai a { color: #FF8C5A; } }
.sc-ai p { margin: 0 0 6px; }
.sc-ai p:last-child { margin-bottom: 0; }
.sc-ai ul, .sc-ai ol { margin: 4px 0 6px 18px; padding: 0; }
.sc-ai ul ul, .sc-ai ul ol, .sc-ai ol ul, .sc-ai ol ol { margin: 2px 0 2px 16px; }
.sc-ai li { margin-bottom: 2px; }
.sc-ai strong { font-weight: 600; }
.sc-ai em { font-style: italic; }

.sc-ai .sc-h1, .sc-ai .sc-h2 { margin: 10px 0 4px; font-weight: 700; line-height: 1.35; }
.sc-ai .sc-h1 { font-size: 15px; }
.sc-ai .sc-h2 { font-size: 14px; }
.sc-ai > .sc-h1:first-child, .sc-ai > .sc-h2:first-child { margin-top: 0; }

.sc-ai code {
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 0.92em;
	background: rgba(0,0,0,0.07);
	padding: 1px 4px;
	border-radius: 3px;
}
[data-theme="dark"] .sc-ai code { background: rgba(255,255,255,0.14); }
@media (prefers-color-scheme: dark) { .sc-ai code { background: rgba(255,255,255,0.14); } }

.sc-ai hr { border: 0; border-top: 1px solid rgba(0,0,0,0.12); margin: 8px 0; }
[data-theme="dark"] .sc-ai hr { border-top-color: rgba(255,255,255,0.18); }
@media (prefers-color-scheme: dark) { .sc-ai hr { border-top-color: rgba(255,255,255,0.18); } }

.sc-ai .sc-quote { padding-left: 8px; border-left: 2px solid rgba(0,0,0,0.15); opacity: 0.9; }
[data-theme="dark"] .sc-ai .sc-quote { border-left-color: rgba(255,255,255,0.2); }
@media (prefers-color-scheme: dark) { .sc-ai .sc-quote { border-left-color: rgba(255,255,255,0.2); } }

.sc-error {
	background: rgba(181,43,0,0.08);
	color: #B52B00;
	align-self: flex-start;
	border-bottom-left-radius: 2px;
	font-size: 12px;
}
[data-theme="dark"] .sc-error { background: rgba(255,140,90,0.1); color: #FF8C5A; }
@media (prefers-color-scheme: dark) { .sc-error { background: rgba(255,140,90,0.1); color: #FF8C5A; } }

/* ---- Typing indicator ---- */
.sc-typing {
	display: flex;
	gap: 4px;
	align-items: center;
	padding: 10px 12px;
	background: rgba(0,0,0,0.05);
	border-radius: 8px;
	border-bottom-left-radius: 2px;
	align-self: flex-start;
}
[data-theme="dark"] .sc-typing { background: rgba(255,255,255,0.08); }
@media (prefers-color-scheme: dark) { .sc-typing { background: rgba(255,255,255,0.08); } }
.sc-typing span {
	width: 5px;
	height: 5px;
	border-radius: 50%;
	background: #0A0A0A;
	opacity: 0.3;
	animation: sc-bounce 1s ease-in-out infinite;
}
[data-theme="dark"] .sc-typing span { background: #FAFAF8; }
@media (prefers-color-scheme: dark) { .sc-typing span { background: #FAFAF8; } }
.sc-typing span:nth-child(2) { animation-delay: 0.16s; }
.sc-typing span:nth-child(3) { animation-delay: 0.32s; }
@keyframes sc-bounce {
	0%, 80%, 100% { transform: translateY(0); opacity: 0.3; }
	40%           { transform: translateY(-5px); opacity: 0.8; }
}

/* ---- Input row ---- */
#sc-input-row {
	display: flex;
	gap: 8px;
	padding: 11px 14px;
	border-top: 1px solid rgba(0,0,0,0.08);
}
[data-theme="dark"] #sc-input-row { border-color: rgba(255,255,255,0.08); }
@media (prefers-color-scheme: dark) { #sc-input-row { border-color: rgba(255,255,255,0.08); } }

#sc-input {
	flex: 1;
	background: rgba(0,0,0,0.04);
	border: 1px solid rgba(0,0,0,0.12);
	border-radius: 6px;
	padding: 8px 10px;
	font-family: 'IBM Plex Mono', monospace;
	font-size: 12px;
	color: #0A0A0A;
	outline: none;
	transition: border-color 0.15s;
}
#sc-input::placeholder      { opacity: 0.45; }
#sc-input:focus             { border-color: #B52B00; }
[data-theme="dark"] #sc-input {
	background: rgba(255,255,255,0.06);
	border-color: rgba(255,255,255,0.12);
	color: #F0F0EE;
}
[data-theme="dark"] #sc-input:focus { border-color: #FF8C5A; }
@media (prefers-color-scheme: dark) {
	#sc-input {
		background: rgba(255,255,255,0.06);
		border-color: rgba(255,255,255,0.12);
		color: #F0F0EE;
	}
	#sc-input:focus { border-color: #FF8C5A; }
}

#sc-send {
	background: #0A0A0A;
	color: #FAFAF8;
	border: none;
	border-radius: 6px;
	padding: 8px 11px;
	cursor: pointer;
	line-height: 0;
	transition: background 0.15s;
	flex-shrink: 0;
}
#sc-send:hover           { background: #B52B00; }
#sc-send:disabled        { opacity: 0.35; cursor: default; }
#sc-send:focus-visible   { outline: 2px solid #B52B00; outline-offset: 2px; }
[data-theme="dark"] #sc-send       { background: #F0F0EE; color: #0A0A0A; }
[data-theme="dark"] #sc-send:hover { background: #FF8C5A; }
@media (prefers-color-scheme: dark) {
	#sc-send       { background: #F0F0EE; color: #0A0A0A; }
	#sc-send:hover { background: #FF8C5A; }
}

/* ---- Follow-up buttons ---- */
.sc-followup { display:flex; gap:6px; flex-wrap:wrap; padding:2px 0 4px; }
.sc-followup-btn {
	background: rgba(0,0,0,0.06); color: #0A0A0A; border: none; border-radius: 20px;
	padding: 5px 12px; font-family: 'IBM Plex Mono', monospace; font-size: 11px;
	cursor: pointer; transition: background 0.15s;
}
.sc-followup-btn:hover { background: #0A0A0A; color: #FAFAF8; }
[data-theme="dark"] .sc-followup-btn { background: rgba(255,255,255,0.1); color: #F0F0EE; }
[data-theme="dark"] .sc-followup-btn:hover { background: #F0F0EE; color: #0A0A0A; }
@media (prefers-color-scheme: dark) {
	.sc-followup-btn { background: rgba(255,255,255,0.1); color: #F0F0EE; }
	.sc-followup-btn:hover { background: #F0F0EE; color: #0A0A0A; }
}
.sc-cta-btn {
	display:inline-block; background: #B52B00; color: #FAFAF8; text-decoration: none;
	border-radius: 20px; padding: 5px 12px; font-family: 'IBM Plex Mono', monospace;
	font-size: 11px; transition: background 0.15s;
}
.sc-cta-btn:hover { background: #8f2000; color: #FAFAF8; text-decoration: none; }
[data-theme="dark"] .sc-cta-btn { background: #FF8C5A; color: #0A0A0A; }
[data-theme="dark"] .sc-cta-btn:hover { background: #e07040; color: #0A0A0A; }
@media (prefers-color-scheme: dark) {
	.sc-cta-btn { background: #FF8C5A; color: #0A0A0A; }
	.sc-cta-btn:hover { background: #e07040; color: #0A0A0A; }
}

/* ---- Mobile ---- */
@media (max-width: 420px) {
	#sc-widget          { right: 14px; bottom: 14px; }
	#sc-panel           { width: calc(100vw - 28px); }
	#sc-toggle-label    { display: none; }
	#sc-toggle          { padding: 12px; border-radius: 50%; }
}
</style>

<script>
(function () {
	var widget      = document.getElementById('sc-widget');
	var toggle      = document.getElementById('sc-toggle');
	var panel       = document.getElementById('sc-panel');
	var closeBtn    = document.getElementById('sc-close');
	var input       = document.getElementById('sc-input');
	var sendBtn     = document.getElementById('sc-send');
	var messages    = document.getElementById('sc-messages');
	var welcomeText = '<?php echo esc_js( $welcome_text ); ?>';

	var isLoading = false;
	var welcomed  = false;

	// The panel is a non-modal <dialog>: show() keeps the page usable. A non-modal dialog gets
	// no browser Escape or light dismiss, so the handlers at the bottom do both.
	// Whether it is open is read from the dialog itself (panel.open), never from a copy, so the
	// toggle, Escape and outside-click handlers can't act on stale state.
	function openPanel() {
		if ( panel.open ) return;
		panel.show();
		toggle.setAttribute('aria-expanded', 'true');
		if ( ! welcomed ) {
			welcomed = true;
			var el = document.createElement('div');
			el.className = 'sc-welcome';
			el.textContent = welcomeText;
			messages.appendChild(el);
		}
		// show() moves focus to the dialog's first focusable element (the close button) at once.
		// Move it on to the input in the same task: a delayed focus left the close button focused
		// long enough for the rest of the Enter key press that opened the panel to close it again.
		input.focus();
	}

	// Runs once per close, whichever comes first: closePanel() straight away, or the dialog's
	// close event, which also covers a close from anywhere else (another script calling close()).
	// The event is queued and can arrive late, even after the panel was reopened, hence the guards.
	function syncClosed() {
		if ( panel.open || toggle.getAttribute('aria-expanded') === 'false' ) return;
		toggle.setAttribute('aria-expanded', 'false');
		toggle.focus();
	}

	function closePanel() {
		if ( ! panel.open ) return;
		panel.close();
		syncClosed();
	}

	panel.addEventListener('close', syncClosed);

	// Renders inline Markdown: **bold**, *italic*, `code`, [text](url), bare https:// URLs.
	// Bold, italic and link text are rendered recursively, so nested formatting such as
	// **[label](url)** produces a real link rather than literal Markdown.
	function renderInline(el, text) {
		var pattern = /\*\*([\s\S]+?)\*\*|`([^`]+?)`|\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)|\*([^\s*][^*\n]*?[^\s*]|[^\s*])\*|(https?:\/\/[^\s]+)/g;
		var last = 0, match;
		while ( (match = pattern.exec(text)) !== null ) {
			if (match.index > last) el.appendChild(document.createTextNode(text.slice(last, match.index)));
			if (match[1] !== undefined) {
				var strong = document.createElement('strong');
				renderInline(strong, match[1]);
				el.appendChild(strong);
			} else if (match[2] !== undefined) {
				var code = document.createElement('code');
				code.textContent = match[2];
				el.appendChild(code);
			} else if (match[3] !== undefined) {
				var a = document.createElement('a');
				a.href = match[4];
				renderInline(a, match[3]);
				a.target = '_blank'; a.rel = 'noopener noreferrer';
				el.appendChild(a);
			} else if (match[5] !== undefined) {
				var em = document.createElement('em');
				renderInline(em, match[5]);
				el.appendChild(em);
			} else {
				var url = match[6].replace(/[.,;:!?)"']+$/, '');
				var a2 = document.createElement('a');
				a2.href = url; a2.textContent = url;
				a2.target = '_blank'; a2.rel = 'noopener noreferrer';
				el.appendChild(a2);
				var trail = match[6].slice(url.length);
				if (trail) el.appendChild(document.createTextNode(trail));
			}
			last = match.index + match[0].length;
		}
		if (last < text.length) el.appendChild(document.createTextNode(text.slice(last)));
	}

	// Returns the list element a new item at this indent/type belongs in, opening
	// or closing nested lists as needed. `stack` tracks the open lists, outermost first.
	function listFor(el, stack, indent, type, start) {
		while (stack.length && indent < stack[stack.length - 1].indent) stack.pop();
		var top = stack.length ? stack[stack.length - 1] : null;
		if (top && indent === top.indent) {
			if (top.type === type) return top.el;
			stack.pop();
			top = stack.length ? stack[stack.length - 1] : null;
		}
		var listEl = document.createElement(type);
		if (type === 'ol' && start > 1) listEl.setAttribute('start', start);
		if (top && top.el.lastChild) {
			top.el.lastChild.appendChild(listEl);
		} else {
			el.appendChild(listEl);
		}
		stack.push({ indent: indent, el: listEl, type: type });
		return listEl;
	}

	// Renders Markdown blocks: headings, bullet and numbered lists (nestable),
	// blockquotes, horizontal rules, paragraphs, and inline formatting.
	function renderMarkdown(el, text) {
		var lines = text.split('\n');
		var stack = [];
		for (var i = 0; i < lines.length; i++) {
			var line = lines[i];
			var indent = line.length - line.replace(/^\s+/, '').length;
			var body = line.slice(indent);

			if (body === '') { stack = []; continue; }

			if (/^([-*_])\1{2,}\s*$/.test(body)) {
				stack = [];
				el.appendChild(document.createElement('hr'));
				continue;
			}

			var heading = /^(#{1,6})\s+(.*)$/.exec(body);
			if (heading) {
				stack = [];
				var h = document.createElement('p');
				h.className = 1 === heading[1].length ? 'sc-h1' : 'sc-h2';
				renderInline(h, heading[2]);
				el.appendChild(h);
				continue;
			}

			var bullet = /^[-*+]\s+(.*)$/.exec(body);
			var ordered = /^(\d+)[.)]\s+(.*)$/.exec(body);
			if (bullet || ordered) {
				var list = ordered
					? listFor(el, stack, indent, 'ol', parseInt(ordered[1], 10))
					: listFor(el, stack, indent, 'ul', 1);
				var li = document.createElement('li');
				renderInline(li, ordered ? ordered[2] : bullet[1]);
				list.appendChild(li);
				continue;
			}

			stack = [];
			var quote = /^>\s?(.*)$/.exec(body);
			var p = document.createElement('p');
			if (quote) p.className = 'sc-quote';
			renderInline(p, quote ? quote[1] : body);
			el.appendChild(p);
		}
	}

	var contactUrl      = '<?php echo esc_js( $contact_url ); ?>';
	var newsletterUrl   = '<?php echo esc_js( $newsletter_url ); ?>';
	var labelContact    = '<?php echo esc_js( $label_contact ); ?>';
	var labelNewsletter = '<?php echo esc_js( $label_newsletter ); ?>';

	function addMsg(text, type) {
		var el = document.createElement('div');
		el.className = 'sc-msg sc-' + type;
		if (type === 'ai') {
			renderMarkdown(el, text);
		} else {
			el.textContent = text;
		}
		messages.appendChild(el);
		if (type === 'user') {
			messages.scrollTop = messages.scrollHeight;
		} else {
			requestAnimationFrame(function() {
				messages.scrollTop = el.offsetTop - messages.offsetTop;
			});
		}
		return el;
	}

	function showFollowUp() {
		var wrap = document.createElement('div');
		wrap.className = 'sc-followup';

		var yesBtn = document.createElement('button');
		yesBtn.className = 'sc-followup-btn';
		yesBtn.textContent = '<?php echo esc_js( __( 'Yes please', 'site-chat' ) ); ?>';

		var noBtn = document.createElement('button');
		noBtn.className = 'sc-followup-btn';
		noBtn.textContent = '<?php echo esc_js( __( 'No, thanks', 'site-chat' ) ); ?>';

		yesBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			wrap.remove();
			addMsg('<?php echo esc_js( __( 'Sure! What else would you like to know?', 'site-chat' ) ); ?>', 'ai');
			input.focus();
		});

		noBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			wrap.innerHTML = '';
			if (contactUrl) {
				var a = document.createElement('a');
				a.href = contactUrl; a.textContent = labelContact;
				a.className = 'sc-cta-btn'; a.target = '_blank'; a.rel = 'noopener noreferrer';
				wrap.appendChild(a);
			}
			if (newsletterUrl) {
				var b = document.createElement('a');
				b.href = newsletterUrl; b.textContent = labelNewsletter;
				b.className = 'sc-cta-btn'; b.target = '_blank'; b.rel = 'noopener noreferrer';
				wrap.appendChild(b);
			}
			if ( ! contactUrl && ! newsletterUrl) {
				wrap.remove();
			}
			messages.scrollTop = messages.scrollHeight;
		});

		wrap.appendChild(yesBtn);
		wrap.appendChild(noBtn);
		messages.appendChild(wrap);
		messages.scrollTop = messages.scrollHeight;
	}

	function showTyping() {
		var el = document.createElement('div');
		el.className = 'sc-typing';
		el.id = 'sc-typing';
		el.innerHTML = '<span></span><span></span><span></span>';
		messages.appendChild(el);
		messages.scrollTop = messages.scrollHeight;
	}

	function removeTyping() {
		var el = document.getElementById('sc-typing');
		if (el) el.remove();
	}

	function send() {
		var q = input.value.trim();
		if ( ! q || isLoading) return;

		isLoading = true;
		sendBtn.disabled = true;
		input.value = '';

		addMsg(q, 'user');
		showTyping();

		fetch('<?php echo esc_js( $rest_url ); ?>', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ question: q })
		})
		// A reply that isn't JSON means the site answered with a page instead
		// (maintenance mode during an update, a host timeout or error page),
		// not that the visitor's connection failed. Tell those two apart.
		.then(function (res) {
			return res.json().then(
				function (d) { return { ok: res.ok, data: d || {} }; },
				function () { return { ok: false, unreadable: true, data: {} }; }
			);
		})
		.then(function (r) {
			removeTyping();
			if (r.ok && r.data.answer) {
				addMsg(r.data.answer, 'ai');
				showFollowUp();
			} else if (r.unreadable) {
				addMsg('<?php echo esc_js( __( 'The site couldn\'t answer just now. It may be updating or busy. Please try again in a moment.', 'site-chat' ) ); ?>', 'error');
			} else {
				addMsg(r.data.message || '<?php echo esc_js( __( 'Something went wrong. Please try again.', 'site-chat' ) ); ?>', 'error');
			}
		})
		.catch(function () {
			removeTyping();
			addMsg('<?php echo esc_js( __( 'Couldn\'t connect to the site. Check your internet connection and try again.', 'site-chat' ) ); ?>', 'error');
		})
		.finally(function () {
			isLoading = false;
			sendBtn.disabled = false;
			input.focus();
		});
	}

	toggle.addEventListener('click', function () { panel.open ? closePanel() : openPanel(); });
	closeBtn.addEventListener('click', closePanel);
	sendBtn.addEventListener('click', send);
	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter' && ! e.shiftKey) { e.preventDefault(); send(); }
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && panel.open) closePanel();
	});
	document.addEventListener('click', function (e) {
		if (panel.open && ! widget.contains(e.target)) closePanel();
	});
})();
</script>

		<?php
	}
);
