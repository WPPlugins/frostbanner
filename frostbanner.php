<?php
/**
 * Plugin Name:       FrostBanner – Cookie Consent Banner
 * Plugin URI:        https://frostbanner.com
 * Description:       Adds the FrostBanner cookie consent banner to your site. Blocks trackers until visitors agree, sends Google Consent Mode v2 signals and keeps a consent log.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            automate-ai.pt
 * Author URI:        https://automate-ai.pt
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       frostbanner
 *
 * @package FrostBanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FROSTBANNER_VERSION', '1.0.0' );
define( 'FROSTBANNER_OPTION', 'frostbanner_site_id' );
define( 'FROSTBANNER_SCRIPT_URL', 'https://app.frostbanner.com/v1/fb.js' );
define( 'FROSTBANNER_CONSENT_URL', 'https://app.frostbanner.com/v1/consent' );
define( 'FROSTBANNER_DASHBOARD_URL', 'https://app.frostbanner.com/app/' );

/**
 * Returns the saved site ID, or an empty string when the banner is not set up.
 *
 * @return string
 */
function frostbanner_get_site_id() {
	$site_id = get_option( FROSTBANNER_OPTION, '' );
	return is_string( $site_id ) ? $site_id : '';
}

/**
 * Keeps only the characters a FrostBanner site ID can contain.
 *
 * @param mixed $value Raw value from the settings form.
 * @return string
 */
function frostbanner_sanitize_site_id( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = trim( $value );
	$clean = preg_replace( '/[^A-Za-z0-9_-]/', '', $value );
	$clean = substr( (string) $clean, 0, 64 );

	if ( '' !== $value && $clean !== $value ) {
		add_settings_error(
			FROSTBANNER_OPTION,
			'frostbanner_site_id_chars',
			__( 'The site ID can contain only letters, numbers, "-" and "_". Please copy it again from the FrostBanner dashboard.', 'frostbanner' )
		);
	}

	return $clean;
}

/**
 * Loads the banner on the public site.
 *
 * Nothing is loaded and no request is made to FrostBanner until the site owner
 * has registered with the service and saved a site ID.
 */
function frostbanner_enqueue_banner() {
	$site_id = frostbanner_get_site_id();
	if ( '' === $site_id ) {
		return;
	}

	// Version is null on purpose: the service keeps the file up to date.
	wp_register_script( 'frostbanner', FROSTBANNER_SCRIPT_URL, array(), null, array( 'in_footer' => false ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_add_inline_script(
		'frostbanner',
		'window.frostBannerConfig = Object.assign({}, window.frostBannerConfig || {}, ' . wp_json_encode(
			array(
				'site'     => $site_id,
				'endpoint' => FROSTBANNER_CONSENT_URL,
			)
		) . ');',
		'before'
	);
	wp_enqueue_script( 'frostbanner' );
}
// Priority 1: the banner has to load before analytics and marketing scripts.
add_action( 'wp_enqueue_scripts', 'frostbanner_enqueue_banner', 1 );

/**
 * Adds data-site to the script tag, so the widget can also read the ID from the tag itself.
 *
 * @param array $attributes Script tag attributes.
 * @return array
 */
function frostbanner_script_attributes( $attributes ) {
	if ( isset( $attributes['id'] ) && 'frostbanner-js' === $attributes['id'] ) {
		$attributes['data-site'] = frostbanner_get_site_id();
	}
	return $attributes;
}
add_filter( 'wp_script_attributes', 'frostbanner_script_attributes' );

/**
 * Shortcode [frostbanner_settings]: a link that reopens the cookie preferences.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function frostbanner_settings_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'label' => __( 'Cookie settings', 'frostbanner' ),
		),
		$atts,
		'frostbanner_settings'
	);

	return sprintf(
		'<a href="#" class="frostbanner-settings-link" onclick="if(window.FrostBanner){window.FrostBanner.open();}return false;">%s</a>',
		esc_html( $atts['label'] )
	);
}
add_shortcode( 'frostbanner_settings', 'frostbanner_settings_shortcode' );

/**
 * Registers the setting.
 */
function frostbanner_register_settings() {
	register_setting(
		'frostbanner',
		FROSTBANNER_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'frostbanner_sanitize_site_id',
			'default'           => '',
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'frostbanner_register_settings' );

/**
 * Adds Settings → FrostBanner.
 */
function frostbanner_add_settings_page() {
	add_options_page(
		__( 'FrostBanner', 'frostbanner' ),
		__( 'FrostBanner', 'frostbanner' ),
		'manage_options',
		'frostbanner',
		'frostbanner_render_settings_page'
	);
}
add_action( 'admin_menu', 'frostbanner_add_settings_page' );

/**
 * Renders the settings page.
 */
function frostbanner_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$site_id = frostbanner_get_site_id();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'FrostBanner', 'frostbanner' ); ?></h1>

		<p>
			<?php esc_html_e( 'FrostBanner is an external service. To use this plugin you need a FrostBanner account (a free plan is available).', 'frostbanner' ); ?>
		</p>
		<ol>
			<li>
				<?php
				printf(
					/* translators: %s: link to the FrostBanner dashboard */
					esc_html__( 'Sign up at %s and add this website.', 'frostbanner' ),
					'<a href="' . esc_url( FROSTBANNER_DASHBOARD_URL ) . '" target="_blank" rel="noopener noreferrer">app.frostbanner.com</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Copy the site ID from the Install tab and paste it below.', 'frostbanner' ); ?></li>
			<li><?php esc_html_e( 'Choose the style, texts and categories in the FrostBanner dashboard. Changes appear on your site without changing this plugin.', 'frostbanner' ); ?></li>
		</ol>

		<p>
			<?php
			printf(
				/* translators: 1: Terms of Service link, 2: Privacy Policy link */
				esc_html__( 'When a site ID is saved, your visitors load the banner from app.frostbanner.com and their consent choices are sent to the FrostBanner consent log. See the %1$s and the %2$s.', 'frostbanner' ),
				'<a href="' . esc_url( 'https://frostbanner.com/terms/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'frostbanner' ) . '</a>',
				'<a href="' . esc_url( 'https://frostbanner.com/privacy/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'frostbanner' ) . '</a>'
			);
			?>
		</p>

		<form action="options.php" method="post">
			<?php settings_fields( 'frostbanner' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="frostbanner_site_id"><?php esc_html_e( 'Site ID', 'frostbanner' ); ?></label>
					</th>
					<td>
						<input type="text" id="frostbanner_site_id" name="<?php echo esc_attr( FROSTBANNER_OPTION ); ?>" value="<?php echo esc_attr( $site_id ); ?>" class="regular-text code" maxlength="64" autocomplete="off" spellcheck="false" />
						<p class="description"><?php esc_html_e( 'Leave empty to turn the banner off.', 'frostbanner' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<?php if ( '' !== $site_id ) : ?>
			<h2><?php esc_html_e( 'Status', 'frostbanner' ); ?></h2>
			<p><?php esc_html_e( 'The banner is active on your public pages.', 'frostbanner' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Good to know', 'frostbanner' ); ?></h2>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'If you already added the FrostBanner script by hand (for example in your theme or a code snippet plugin), remove it, otherwise the banner is loaded twice.', 'frostbanner' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Add a "Cookie settings" link to your footer or policy page with the shortcode %s.', 'frostbanner' ),
					'<code>[frostbanner_settings]</code>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'To block a script until consent, change its type to text/plain and add data-category="analytics" (or marketing, functional).', 'frostbanner' ); ?></li>
		</ul>
	</div>
	<?php
}

/**
 * Adds a Settings link on the Plugins screen.
 *
 * @param array $links Plugin action links.
 * @return array
 */
function frostbanner_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=frostbanner' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'frostbanner' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'frostbanner_action_links' );

/**
 * Reminds the administrator to finish the setup.
 */
function frostbanner_setup_notice() {
	if ( '' !== frostbanner_get_site_id() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
		return;
	}
	printf(
		'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
		esc_html__( 'FrostBanner is installed but not set up yet.', 'frostbanner' ),
		esc_url( admin_url( 'options-general.php?page=frostbanner' ) ),
		esc_html__( 'Add your site ID', 'frostbanner' )
	);
}
add_action( 'admin_notices', 'frostbanner_setup_notice' );
