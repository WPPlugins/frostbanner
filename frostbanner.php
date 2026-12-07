<?php
/**
 * Plugin Name:       FrostBanner – Cookie Banner & Cookie Consent for GDPR, Google Consent Mode v2
 * Plugin URI:        https://frostbanner.com
 * Description:       Adds the FrostBanner cookie consent banner to your site. Blocks trackers until visitors agree, sends Google Consent Mode v2 signals and keeps a consent log.
 * Version:           1.1.2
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

define( 'FROSTBANNER_VERSION', '1.1.2' );
define( 'FROSTBANNER_ACTIVE_SINCE', 'frostbanner_active_since' );
define( 'FROSTBANNER_REVIEW_META', 'frostbanner_review' );
define( 'FROSTBANNER_REVIEW_AFTER', 14 * DAY_IN_SECONDS );
define( 'FROSTBANNER_REVIEW_SNOOZE', 30 * DAY_IN_SECONDS );
define( 'FROSTBANNER_REVIEW_URL', 'https://wordpress.org/support/plugin/frostbanner/reviews/#new-post' );
define( 'FROSTBANNER_OPTION', 'frostbanner_site_id' );
define( 'FROSTBANNER_SCRIPT_URL', 'https://app.frostbanner.com/v1/fb.js' );
define( 'FROSTBANNER_CONSENT_URL', 'https://app.frostbanner.com/v1/consent' );
define( 'FROSTBANNER_DASHBOARD_URL', 'https://app.frostbanner.com/app/' );
define( 'FROSTBANNER_CONNECT_TTL', 30 * MINUTE_IN_SECONDS );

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
 * Host name of this site, as the FrostBanner service expects it (no "www.").
 *
 * @return string
 */
function frostbanner_site_host() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$host = is_string( $host ) ? strtolower( $host ) : '';
	return preg_replace( '/^www\./', '', $host );
}

/**
 * Transient key for the connect request of the current user.
 *
 * @return string
 */
function frostbanner_connect_key() {
	return 'frostbanner_connect_' . get_current_user_id();
}

/**
 * Starts "Connect to FrostBanner": opens the FrostBanner dashboard, which creates the site
 * (or finds it) and sends the site ID back to frostbanner_connected().
 * Runs only when an administrator clicks the button.
 */
function frostbanner_connect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'frostbanner' ), 403 );
	}
	check_admin_referer( 'frostbanner_connect' );

	$state = wp_generate_password( 32, false, false );
	set_transient( frostbanner_connect_key(), $state, FROSTBANNER_CONNECT_TTL );

	$url = add_query_arg(
		array(
			'connect' => 'wp',
			'domain'  => rawurlencode( frostbanner_site_host() ),
			'return'  => rawurlencode( admin_url( 'admin-post.php?action=frostbanner_connected' ) ),
			'state'   => $state,
		),
		FROSTBANNER_DASHBOARD_URL
	);
	wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the FrostBanner dashboard is an external, fixed URL.
	exit;
}
add_action( 'admin_post_frostbanner_connect', 'frostbanner_connect' );

/**
 * Receives the site ID from the FrostBanner dashboard and saves it.
 */
function frostbanner_connected() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'frostbanner' ), 403 );
	}
	$back     = admin_url( 'options-general.php?page=frostbanner' );
	$expected = get_transient( frostbanner_connect_key() );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- protected by the one-time state value below.
	$state = isset( $_GET['fb_state'] ) ? sanitize_text_field( wp_unslash( $_GET['fb_state'] ) ) : '';
	$site  = isset( $_GET['fb_site'] ) ? sanitize_text_field( wp_unslash( $_GET['fb_site'] ) ) : '';
	$error = isset( $_GET['fb_error'] ) ? sanitize_key( wp_unslash( $_GET['fb_error'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( ! is_string( $expected ) || '' === $state || ! hash_equals( $expected, $state ) ) {
		wp_safe_redirect( add_query_arg( 'frostbanner', 'expired', $back ) );
		exit;
	}
	delete_transient( frostbanner_connect_key() );

	if ( '' !== $error ) {
		wp_safe_redirect( add_query_arg( 'frostbanner', 'cancelled', $back ) );
		exit;
	}
	if ( ! preg_match( '/^[a-z0-9-]{3,64}$/', $site ) ) {
		wp_safe_redirect( add_query_arg( 'frostbanner', 'failed', $back ) );
		exit;
	}
	update_option( FROSTBANNER_OPTION, $site );
	wp_safe_redirect( add_query_arg( 'frostbanner', 'connected', $back ) );
	exit;
}
add_action( 'admin_post_frostbanner_connected', 'frostbanner_connected' );

/**
 * Renders the settings page.
 */
function frostbanner_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$site_id     = frostbanner_get_site_id();
	$connect_url = wp_nonce_url( admin_url( 'admin-post.php?action=frostbanner_connect' ), 'frostbanner_connect' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$result   = isset( $_GET['frostbanner'] ) ? sanitize_key( wp_unslash( $_GET['frostbanner'] ) ) : '';
	$messages = array(
		'connected' => array( 'success', __( 'Connected. The banner is now on your site. Change its style and texts in the FrostBanner dashboard.', 'frostbanner' ) ),
		'cancelled' => array( 'warning', __( 'Connection cancelled. Nothing was changed.', 'frostbanner' ) ),
		'expired'   => array( 'error', __( 'The connection request expired or was already used. Please click "Connect to FrostBanner" again.', 'frostbanner' ) ),
		'failed'    => array( 'error', __( 'FrostBanner did not return a valid site ID. Please try again or enter the site ID by hand.', 'frostbanner' ) ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'FrostBanner', 'frostbanner' ); ?></h1>

		<?php if ( isset( $messages[ $result ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $messages[ $result ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $result ][1] ); ?></p></div>
		<?php endif; ?>

		<?php if ( '' === $site_id ) : ?>
			<div class="card" style="max-width:640px">
				<h2><?php esc_html_e( 'Connect your site', 'frostbanner' ); ?></h2>
				<p><?php esc_html_e( 'FrostBanner is an external service with a free plan. Click the button and sign in with Google, GitHub or your email. Your site is connected automatically: it is added to your account, or the existing one is used if you added it before.', 'frostbanner' ); ?></p>
				<p><a class="button button-primary button-hero" href="<?php echo esc_url( $connect_url ); ?>"><?php esc_html_e( 'Connect to FrostBanner', 'frostbanner' ); ?></a></p>
				<p class="description">
					<?php
					printf(
						/* translators: %s: this site's domain */
						esc_html__( 'Opens app.frostbanner.com and sends it this site\'s domain (%s) and the address to return to.', 'frostbanner' ),
						'<code>' . esc_html( frostbanner_site_host() ) . '</code>'
					);
					?>
				</p>
			</div>
		<?php else : ?>
			<h2><?php esc_html_e( 'Status', 'frostbanner' ); ?></h2>
			<p><?php esc_html_e( 'The banner is active on your public pages.', 'frostbanner' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( FROSTBANNER_DASHBOARD_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Customise the banner', 'frostbanner' ); ?></a></p>
			<p class="description"><?php esc_html_e( 'Style, texts, categories and language are changed in the FrostBanner dashboard. After you publish there, your site updates automatically.', 'frostbanner' ); ?></p>
		<?php endif; ?>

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

		<h2><?php echo '' === $site_id ? esc_html__( 'Or enter a site ID by hand', 'frostbanner' ) : esc_html__( 'Site ID', 'frostbanner' ); ?></h2>
		<form action="options.php" method="post">
			<?php settings_fields( 'frostbanner' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="frostbanner_site_id"><?php esc_html_e( 'Site ID', 'frostbanner' ); ?></label>
					</th>
					<td>
						<input type="text" id="frostbanner_site_id" name="<?php echo esc_attr( FROSTBANNER_OPTION ); ?>" value="<?php echo esc_attr( $site_id ); ?>" class="regular-text code" maxlength="64" autocomplete="off" spellcheck="false" />
						<p class="description"><?php esc_html_e( 'Found in the Install tab of the FrostBanner dashboard. Leave empty to turn the banner off.', 'frostbanner' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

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
		esc_html__( 'Connect your site', 'frostbanner' )
	);
}
add_action( 'admin_notices', 'frostbanner_setup_notice' );

/**
 * Remembers when the banner became active on this site, for the review reminder.
 */
function frostbanner_mark_active_since() {
	if ( '' !== frostbanner_get_site_id() && ! get_option( FROSTBANNER_ACTIVE_SINCE ) ) {
		update_option( FROSTBANNER_ACTIVE_SINCE, time(), false );
	}
}
add_action( 'admin_init', 'frostbanner_mark_active_since' );

/**
 * Whether the review reminder should be shown to the current user now.
 *
 * @return bool
 */
function frostbanner_should_ask_review() {
	if ( '' === frostbanner_get_site_id() || ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$since = (int) get_option( FROSTBANNER_ACTIVE_SINCE, 0 );
	if ( ! $since || time() - $since < FROSTBANNER_REVIEW_AFTER ) {
		return false;
	}
	$state = get_user_meta( get_current_user_id(), FROSTBANNER_REVIEW_META, true );
	if ( 'done' === $state ) {
		return false;
	}
	if ( is_numeric( $state ) && time() < (int) $state ) {
		return false;
	}
	return true;
}

/**
 * Asks, once the banner has worked for two weeks, for a review on WordPress.org.
 * Shown only on the Dashboard, Plugins and FrostBanner screens, to administrators.
 * "Maybe later" hides it for 30 days, the other two buttons for good.
 */
function frostbanner_review_notice() {
	if ( ! frostbanner_should_ask_review() ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard', 'settings_page_frostbanner' ), true ) ) {
		return;
	}
	$link = function ( $answer ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=frostbanner_review&answer=' . $answer ), 'frostbanner_review' );
	};
	?>
	<div class="notice notice-info">
		<p><strong><?php esc_html_e( 'FrostBanner has been protecting your visitors\' privacy for two weeks.', 'frostbanner' ); ?></strong>
		<?php esc_html_e( 'If it works well for you, a short review on WordPress.org would help a lot. It helps other site owners find a simple cookie banner.', 'frostbanner' ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( $link( 'review' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'frostbanner' ); ?></a>
			<a class="button" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'frostbanner' ); ?></a>
			<a href="<?php echo esc_url( $link( 'never' ) ); ?>" style="margin-left:8px"><?php esc_html_e( 'Don\'t ask again', 'frostbanner' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'frostbanner_review_notice' );

/**
 * Handles the review reminder buttons.
 */
function frostbanner_review_answer() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'frostbanner' ), 403 );
	}
	check_admin_referer( 'frostbanner_review' );
	$answer = isset( $_GET['answer'] ) ? sanitize_key( wp_unslash( $_GET['answer'] ) ) : '';
	$value  = 'later' === $answer ? time() + FROSTBANNER_REVIEW_SNOOZE : 'done';
	update_user_meta( get_current_user_id(), FROSTBANNER_REVIEW_META, $value );

	if ( 'review' === $answer ) {
		wp_redirect( FROSTBANNER_REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed WordPress.org address.
		exit;
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
add_action( 'admin_post_frostbanner_review', 'frostbanner_review_answer' );
