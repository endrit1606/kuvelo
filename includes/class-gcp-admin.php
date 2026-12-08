<?php
/**
 * Admin settings page and tools.
 *
 * @package OncePop
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class GCP_Admin {

	const SLUG  = 'oncepop';
	const GROUP = 'gcp_group';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_gcp_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_post_gcp_clear_cache', array( __CLASS__, 'handle_clear_cache' ) );
		add_action( 'admin_post_gcp_test_ip', array( __CLASS__, 'handle_test_ip' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GCP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'oncepop' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Menu entry under Settings.
	 */
	public static function menu() {
		add_options_page(
			__( 'OncePop', 'oncepop' ),
			__( 'OncePop', 'oncepop' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			GCP_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'GCP_Settings', 'sanitize' ),
				'show_in_rest'      => false,
				'default'           => GCP_Settings::defaults(),
			)
		);
	}

	/**
	 * Admin assets (only on our page).
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'gcp-admin', GCP_URL . 'assets/css/gcp-admin.css', array(), GCP_VERSION );
		wp_enqueue_script( 'gcp-admin', GCP_URL . 'assets/js/gcp-admin.js', array( 'jquery' ), GCP_VERSION, true );
		wp_localize_script(
			'gcp-admin',
			'GCP_ADMIN',
			array(
				'chooseImage' => __( 'Choose popup image', 'oncepop' ),
				'useImage'    => __( 'Use this image', 'oncepop' ),
				'copied'      => __( 'Copied!', 'oncepop' ),
				'noneChosen'  => __( 'No countries selected', 'oncepop' ),
				'previewWait' => __( 'Loading preview…', 'oncepop' ),
				'previewNo'   => __( 'Popup would NOT be shown', 'oncepop' ),
				'previewYes'  => __( 'Popup shown', 'oncepop' ),
				'previewErr'  => __( 'Preview failed. Save the settings and choose an image first.', 'oncepop' ),
			)
		);
		// Popup script in manual mode, used for the live preview button.
		wp_enqueue_script( 'gcp-popup-preview', GCP_Frontend::script_url(), array(), GCP_VERSION, true );
		wp_add_inline_script(
			'gcp-popup-preview',
			'window.GCP_CONFIG=' . wp_json_encode(
				array(
					'api'    => GCP_Frontend::api_base(),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'manual' => true,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Common guard for admin-post handlers.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'oncepop' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * "Show again to everyone".
	 */
	public static function handle_reset() {
		self::guard( 'gcp_reset' );
		GCP_Settings::bump_version();
		wp_safe_redirect( self::page_url( array( 'gcp_msg' => 'reset' ) ) );
		exit;
	}

	/**
	 * Clear geo cache.
	 */
	public static function handle_clear_cache() {
		self::guard( 'gcp_clear_cache' );
		GCP_Geo::clear_cache();
		wp_safe_redirect( self::page_url( array( 'gcp_msg' => 'cache' ) ) );
		exit;
	}

	/**
	 * Test an IP address lookup.
	 */
	public static function handle_test_ip() {
		self::guard( 'gcp_test_ip' );
		$s = GCP_Settings::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in self::guard() via check_admin_referer().
		$raw    = isset( $_POST['gcp_ip'] ) ? sanitize_text_field( wp_unslash( $_POST['gcp_ip'] ) ) : '';
		$ip     = GCP_Geo::normalize_ip( $raw );
		$result = array( 'ip' => $raw );
		if ( '' === $ip ) {
			$result['error'] = __( 'Invalid IP address.', 'oncepop' );
		} else {
			$source            = '';
			$country           = GCP_Geo::lookup( $ip, $s, $source );
			$result['ip']      = $ip;
			$result['country'] = $country;
			$result['source']  = $source;
			$result['allowed'] = GCP_Geo::allowed( $country, $s );
		}
		set_transient( 'gcp_test_' . get_current_user_id(), $result, 120 );
		wp_safe_redirect( self::page_url( array( 'gcp_msg' => 'tested' ) ) );
		exit;
	}

	/**
	 * Small helper for checkbox rows.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param array  $s     Settings.
	 */
	private static function checkbox( $key, $label, $s ) {
		printf(
			'<label class="gcp-check"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
			esc_attr( GCP_OPTION ),
			esc_attr( $key ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		return GCP_OPTION . '[' . $key . ']';
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = GCP_Settings::get();
		$countries = gcp_countries();
		$img       = $s['image_id'] ? wp_get_attachment_image_url( $s['image_id'], 'medium' ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		$msg     = isset( $_GET['gcp_msg'] ) ? sanitize_key( wp_unslash( $_GET['gcp_msg'] ) ) : '';
		$test    = get_transient( 'gcp_test_' . get_current_user_id() );
		$client  = GCP_Geo::client( $s );
		$preview = add_query_arg( 'gcp_preview', '1', home_url( '/' ) );
		?>
		<div class="wrap gcp-wrap">
			<h1><?php esc_html_e( 'OncePop', 'oncepop' ); ?></h1>

			<?php if ( 'reset' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Done. Every visitor will see the popup again (once).', 'oncepop' ); ?></p></div>
			<?php elseif ( 'cache' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Country cache cleared.', 'oncepop' ); ?></p></div>
			<?php endif; ?>
			<?php settings_errors(); ?>

			<div class="gcp-status <?php echo $s['enabled'] && $s['image_id'] ? 'is-on' : 'is-off'; ?>">
				<strong><?php echo $s['enabled'] && $s['image_id'] ? esc_html__( 'Popup is ON', 'oncepop' ) : esc_html__( 'Popup is OFF', 'oncepop' ); ?></strong>
				<?php if ( $s['enabled'] && ! $s['image_id'] ) : ?>
					<span><?php esc_html_e( '— choose an image to activate it.', 'oncepop' ); ?></span>
				<?php endif; ?>
				<span class="gcp-muted"><?php echo esc_html( sprintf( /* translators: %d: campaign version */ __( 'Campaign #%d', 'oncepop' ), (int) $s['version'] ) ); ?></span>
			</div>

			<form method="post" action="options.php" class="gcp-form">
				<?php settings_fields( self::GROUP ); ?>

				<div class="gcp-card">
					<h2><?php esc_html_e( 'Popup', 'oncepop' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Status', 'oncepop' ); ?></th>
							<td>
								<label class="gcp-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::name( 'enabled' ) ); ?>" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
									<span class="gcp-slider" aria-hidden="true"></span>
									<span class="gcp-switch-label"><?php esc_html_e( 'ON — show the popup (stays active until you turn it OFF)', 'oncepop' ); ?></span>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Image', 'oncepop' ); ?></th>
							<td>
								<input type="hidden" id="gcp-image-id" name="<?php echo esc_attr( self::name( 'image_id' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['image_id'] ); ?>">
								<div id="gcp-image-preview" class="gcp-image-preview<?php echo $img ? ' has-image' : ''; ?>">
									<?php if ( $img ) : ?>
										<img src="<?php echo esc_url( $img ); ?>" alt="">
									<?php endif; ?>
								</div>
								<p>
									<button type="button" class="button button-primary" id="gcp-image-choose"><?php esc_html_e( 'Choose image', 'oncepop' ); ?></button>
									<button type="button" class="button" id="gcp-image-remove" <?php echo $img ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'oncepop' ); ?></button>
								</p>
								<p class="description"><?php esc_html_e( 'E.g. a "You earned a coupon code" graphic. Recommended: 1080px wide, JPG/PNG/WebP.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-alt"><?php esc_html_e( 'Image description (alt)', 'oncepop' ); ?></label></th>
							<td><input type="text" id="gcp-alt" class="regular-text" maxlength="200" name="<?php echo esc_attr( self::name( 'image_alt' ) ); ?>" value="<?php echo esc_attr( $s['image_alt'] ); ?>" placeholder="<?php esc_attr_e( 'You earned a 10% coupon code', 'oncepop' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-link"><?php esc_html_e( 'Link when image is clicked', 'oncepop' ); ?></label></th>
							<td>
								<input type="url" id="gcp-link" class="regular-text" maxlength="2000" name="<?php echo esc_attr( self::name( 'link_url' ) ); ?>" value="<?php echo esc_attr( $s['link_url'] ); ?>" placeholder="https://">
								<p><?php self::checkbox( 'link_new_tab', __( 'Open in a new tab', 'oncepop' ), $s ); ?></p>
								<p class="description"><?php esc_html_e( 'Optional. Leave empty for no link.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-code"><?php esc_html_e( 'Coupon code (text)', 'oncepop' ); ?></label></th>
							<td>
								<input type="text" id="gcp-code" class="regular-text" maxlength="64" name="<?php echo esc_attr( self::name( 'coupon_code' ) ); ?>" value="<?php echo esc_attr( $s['coupon_code'] ); ?>" placeholder="WELCOME10">
								<p class="description"><?php esc_html_e( 'Optional. If filled, it is shown under the image with a "Copy" button. Leave empty if the code is already in the image.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Texts', 'oncepop' ); ?></th>
							<td class="gcp-grid">
								<label><?php esc_html_e( 'Coupon label', 'oncepop' ); ?><input type="text" maxlength="120" name="<?php echo esc_attr( self::name( 'coupon_label' ) ); ?>" value="<?php echo esc_attr( $s['coupon_label'] ); ?>"></label>
								<label><?php esc_html_e( 'Copy button', 'oncepop' ); ?><input type="text" maxlength="40" name="<?php echo esc_attr( self::name( 'copy_text' ) ); ?>" value="<?php echo esc_attr( $s['copy_text'] ); ?>"></label>
								<label><?php esc_html_e( 'After copying', 'oncepop' ); ?><input type="text" maxlength="40" name="<?php echo esc_attr( self::name( 'copied_text' ) ); ?>" value="<?php echo esc_attr( $s['copied_text'] ); ?>"></label>
								<label><?php esc_html_e( 'Close (X) label for screen readers', 'oncepop' ); ?><input type="text" maxlength="40" name="<?php echo esc_attr( self::name( 'close_label' ) ); ?>" value="<?php echo esc_attr( $s['close_label'] ); ?>"></label>
							</td>
						</tr>
					</table>
				</div>

				<div class="gcp-card">
					<h2><?php esc_html_e( 'Countries (by visitor IP)', 'oncepop' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Rule', 'oncepop' ); ?></th>
							<td>
								<label class="gcp-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="exclude" <?php checked( $s['mode'], 'exclude' ); ?>> <?php esc_html_e( 'Show in ALL countries EXCEPT the selected ones', 'oncepop' ); ?></label><br>
								<label class="gcp-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="include" <?php checked( $s['mode'], 'include' ); ?>> <?php esc_html_e( 'Show ONLY in the selected countries', 'oncepop' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Selected countries', 'oncepop' ); ?></th>
							<td>
								<div id="gcp-chips" class="gcp-chips" aria-live="polite"></div>
								<input type="search" id="gcp-country-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search country…', 'oncepop' ); ?>" autocomplete="off">
								<div class="gcp-countries" id="gcp-countries">
									<?php foreach ( $countries as $code => $name ) : ?>
										<label data-name="<?php echo esc_attr( strtolower( $name . ' ' . $code ) ); ?>">
											<input type="checkbox" name="<?php echo esc_attr( self::name( 'countries' ) ); ?>[]" value="<?php echo esc_attr( $code ); ?>" data-label="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $code, (array) $s['countries'], true ) ); ?>>
											<?php echo esc_html( $name ); ?> <span class="gcp-code"><?php echo esc_html( $code ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'If the country cannot be detected', 'oncepop' ); ?></th>
							<td>
								<label class="gcp-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'unknown_action' ) ); ?>" value="hide" <?php checked( $s['unknown_action'], 'hide' ); ?>> <?php esc_html_e( 'Do not show (safer)', 'oncepop' ); ?></label><br>
								<label class="gcp-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'unknown_action' ) ); ?>" value="show" <?php checked( $s['unknown_action'], 'show' ); ?>> <?php esc_html_e( 'Show', 'oncepop' ); ?></label>
							</td>
						</tr>
					</table>
				</div>

				<div class="gcp-card">
					<h2><?php esc_html_e( 'Behaviour & look', 'oncepop' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="gcp-freq"><?php esc_html_e( 'Show again after (days)', 'oncepop' ); ?></label></th>
							<td>
								<input type="number" id="gcp-freq" class="small-text" min="0" max="365" step="1" name="<?php echo esc_attr( self::name( 'frequency_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['frequency_days'] ); ?>">
								<p class="description"><?php esc_html_e( '0 = only the first time a visitor comes (never again in that browser). To show it again to everyone, use "Show again to everyone" below.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Once per IP address', 'oncepop' ); ?></th>
							<td>
								<?php self::checkbox( 'per_ip', __( 'Also remember by IP: if the same connection opens the site in another browser, in incognito or after clearing cookies, the popup is not shown again', 'oncepop' ), $s ); ?>
								<p>
									<label for="gcp-ipdays"><?php esc_html_e( 'Remember the IP for', 'oncepop' ); ?></label>
									<input type="number" id="gcp-ipdays" class="small-text" min="1" max="365" step="1" name="<?php echo esc_attr( self::name( 'ip_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['ip_days'] ); ?>">
									<?php esc_html_e( 'days', 'oncepop' ); ?>
								</p>
								<p class="description"><?php esc_html_e( 'Note: people on the same Wi-Fi (home, office, hotel) and some mobile networks share one IP, so only the first of them sees the popup during this period. The same browser never sees it twice either way.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-delay"><?php esc_html_e( 'Delay (seconds)', 'oncepop' ); ?></label></th>
							<td>
								<input type="number" id="gcp-delay" class="small-text" min="0" max="60" step="1" name="<?php echo esc_attr( self::name( 'delay' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['delay'] ); ?>">
								<p class="description"><?php esc_html_e( 'Counted from when the page has finished loading. The popup never appears earlier than ~3 seconds after load, so it never slows the page or affects the Google PageSpeed score.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-op"><?php esc_html_e( 'Background darkness (%)', 'oncepop' ); ?></label></th>
							<td><input type="range" id="gcp-op" min="30" max="95" step="5" name="<?php echo esc_attr( self::name( 'overlay_opacity' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['overlay_opacity'] ); ?>"> <output id="gcp-op-out"><?php echo esc_html( (string) (int) $s['overlay_opacity'] ); ?></output>%</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-maxw"><?php esc_html_e( 'Max width on desktop (px)', 'oncepop' ); ?></label></th>
							<td>
								<input type="number" id="gcp-maxw" class="small-text" min="200" max="1600" step="10" name="<?php echo esc_attr( self::name( 'max_width' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['max_width'] ); ?>">
								<p class="description"><?php esc_html_e( 'On phones and tablets the image always fits the screen automatically.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Closing', 'oncepop' ); ?></th>
							<td><?php self::checkbox( 'close_on_overlay', __( 'Also close when clicking the dark background (X and Esc always work)', 'oncepop' ), $s ); ?></td>
						</tr>
					</table>
				</div>

				<div class="gcp-card">
					<h2><?php esc_html_e( 'Security & advanced', 'oncepop' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Cloudflare', 'oncepop' ); ?></th>
							<td>
								<?php self::checkbox( 'trust_cloudflare', __( 'My site is behind Cloudflare (use its visitor IP and country)', 'oncepop' ), $s ); ?>
								<p class="description"><?php esc_html_e( 'Headers are only trusted when the request really comes from a Cloudflare IP, so they cannot be faked.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-proxies"><?php esc_html_e( 'Trusted reverse proxies', 'oncepop' ); ?></label></th>
							<td>
								<textarea id="gcp-proxies" class="large-text code" rows="2" name="<?php echo esc_attr( self::name( 'trusted_proxies' ) ); ?>" placeholder="10.0.0.0/8"><?php echo esc_textarea( $s['trusted_proxies'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Only if your host uses a proxy/load balancer (one IP or CIDR per line). Leave empty if unsure.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-origins"><?php esc_html_e( 'Other domains allowed to show the popup', 'oncepop' ); ?></label></th>
							<td>
								<textarea id="gcp-origins" class="large-text code" rows="2" name="<?php echo esc_attr( self::name( 'allowed_origins' ) ); ?>" placeholder="https://shop.example.com"><?php echo esc_textarea( $s['allowed_origins'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Your own domain (with and without www) is always allowed. Add other domains/subdomains here only if the embed snippet is used there.', 'oncepop' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-rate"><?php esc_html_e( 'Rate limit', 'oncepop' ); ?></label></th>
							<td><input type="number" id="gcp-rate" class="small-text" min="5" max="1000" name="<?php echo esc_attr( self::name( 'rate_limit' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['rate_limit'] ); ?>"> <?php esc_html_e( 'requests per IP per 10 minutes', 'oncepop' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="gcp-token"><?php esc_html_e( 'IPinfo token (optional)', 'oncepop' ); ?></label></th>
							<td>
								<input type="password" id="gcp-token" class="regular-text" autocomplete="off" name="<?php echo esc_attr( self::name( 'ipinfo_token' ) ); ?>" value="<?php echo esc_attr( $s['ipinfo_token'] ); ?>">
								<p class="description"><?php esc_html_e( 'Free token from ipinfo.io (Lite plan) for the most reliable lookups. Without it, free providers are used with automatic fallback. Results are cached 7 days per visitor.', 'oncepop' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save settings', 'oncepop' ) ); ?>
			</form>

			<div class="gcp-card">
				<h2><?php esc_html_e( 'Use on pages outside WordPress (.html via FTP)', 'oncepop' ); ?></h2>
				<p><?php esc_html_e( 'Paste this line before </body> in any static page on your domain. It uses the same settings, image and country rules.', 'oncepop' ); ?></p>
				<div class="gcp-snippet">
					<textarea id="gcp-snippet" class="large-text code" rows="2" readonly><?php echo esc_textarea( GCP_Frontend::embed_snippet() ); ?></textarea>
					<button type="button" class="button" id="gcp-copy-snippet"><?php esc_html_e( 'Copy', 'oncepop' ); ?></button>
				</div>
			</div>

			<div class="gcp-card">
				<h2><?php esc_html_e( 'Test & tools', 'oncepop' ); ?></h2>

				<h3><?php esc_html_e( 'Live preview (uses saved settings)', 'oncepop' ); ?></h3>
				<p class="gcp-inline">
					<label for="gcp-preview-country"><?php esc_html_e( 'Pretend visitor is from', 'oncepop' ); ?></label>
					<select id="gcp-preview-country">
						<option value=""><?php esc_html_e( '— my real location —', 'oncepop' ); ?></option>
						<?php foreach ( $countries as $code => $name ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button button-secondary" id="gcp-preview-btn"><?php esc_html_e( 'Preview popup', 'oncepop' ); ?></button>
					<a class="button" href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview on the website', 'oncepop' ); ?></a>
				</p>
				<p id="gcp-preview-result" class="gcp-result" aria-live="polite"></p>

				<h3><?php esc_html_e( 'Check an IP address', 'oncepop' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gcp-inline">
					<input type="hidden" name="action" value="gcp_test_ip">
					<?php wp_nonce_field( 'gcp_test_ip' ); ?>
					<input type="text" name="gcp_ip" class="regular-text" maxlength="64" value="<?php echo esc_attr( $client['ip'] ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Check', 'oncepop' ); ?></button>
				</form>
				<p class="description">
					<?php
					/* translators: %s: IP address */
					echo esc_html( sprintf( __( 'Your IP as seen by the plugin: %s', 'oncepop' ), '' !== $client['ip'] ? $client['ip'] : '?' ) );
					?>
				</p>
				<?php if ( 'tested' === $msg && is_array( $test ) ) : ?>
					<div class="gcp-result is-visible">
						<?php if ( ! empty( $test['error'] ) ) : ?>
							<?php echo esc_html( $test['error'] ); ?>
						<?php else : ?>
							<strong><?php echo esc_html( $test['ip'] ); ?></strong> →
							<?php echo esc_html( '' !== $test['country'] ? ( $countries[ $test['country'] ] ?? $test['country'] ) . ' (' . $test['country'] . ')' : __( 'unknown', 'oncepop' ) ); ?>
							<span class="gcp-muted">[<?php echo esc_html( $test['source'] ); ?>]</span> —
							<?php if ( $test['allowed'] ) : ?>
								<span class="gcp-yes"><?php esc_html_e( 'popup WILL be shown', 'oncepop' ); ?></span>
							<?php else : ?>
								<span class="gcp-no"><?php esc_html_e( 'popup will NOT be shown', 'oncepop' ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<h3><?php esc_html_e( 'Maintenance', 'oncepop' ); ?></h3>
				<div class="gcp-inline">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="gcp_reset">
						<?php wp_nonce_field( 'gcp_reset' ); ?>
						<button type="submit" class="button gcp-confirm" data-confirm="<?php esc_attr_e( 'Show the popup again to every visitor (once)?', 'oncepop' ); ?>"><?php esc_html_e( 'Show again to everyone', 'oncepop' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="gcp_clear_cache">
						<?php wp_nonce_field( 'gcp_clear_cache' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Clear country cache', 'oncepop' ); ?></button>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}
