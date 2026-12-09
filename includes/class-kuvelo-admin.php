<?php
/**
 * Admin settings page and tools.
 *
 * @package Kuvelo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Kuvelo_Admin {

	const SLUG  = 'kuvelo';
	const GROUP = 'kuvelo_group';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_kuvelo_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_post_kuvelo_clear_cache', array( __CLASS__, 'handle_clear_cache' ) );
		add_action( 'admin_post_kuvelo_test_ip', array( __CLASS__, 'handle_test_ip' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KUVELO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'kuvelo' ) . '</a>' );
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
			__( 'Kuvelo', 'kuvelo' ),
			__( 'Kuvelo', 'kuvelo' ),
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
			KUVELO_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Kuvelo_Settings', 'sanitize' ),
				'show_in_rest'      => false,
				'default'           => Kuvelo_Settings::defaults(),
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
		wp_enqueue_style( 'kuvelo-admin', KUVELO_URL . 'assets/css/kuvelo-admin.css', array(), KUVELO_VERSION );
		wp_enqueue_script( 'kuvelo-admin', KUVELO_URL . 'assets/js/kuvelo-admin.js', array( 'jquery' ), KUVELO_VERSION, true );
		wp_localize_script(
			'kuvelo-admin',
			'KUVELO_ADMIN',
			array(
				'chooseImage' => __( 'Choose popup image', 'kuvelo' ),
				'useImage'    => __( 'Use this image', 'kuvelo' ),
				'copied'      => __( 'Copied!', 'kuvelo' ),
				'noneChosen'  => __( 'No countries selected', 'kuvelo' ),
				'previewWait' => __( 'Loading preview…', 'kuvelo' ),
				'previewNo'   => __( 'Popup would NOT be shown', 'kuvelo' ),
				'previewYes'  => __( 'Popup shown', 'kuvelo' ),
				'previewErr'  => __( 'Preview failed. Save the settings and choose an image first.', 'kuvelo' ),
			)
		);
		// Popup script in manual mode, used for the live preview button.
		wp_enqueue_script( 'kuvelo-popup-preview', Kuvelo_Frontend::script_url(), array(), KUVELO_VERSION, true );
		wp_add_inline_script(
			'kuvelo-popup-preview',
			'window.KUVELO_CONFIG=' . wp_json_encode(
				array(
					'api'    => Kuvelo_Frontend::api_base(),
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
			wp_die( esc_html__( 'You are not allowed to do this.', 'kuvelo' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * "Show again to everyone".
	 */
	public static function handle_reset() {
		self::guard( 'kuvelo_reset' );
		Kuvelo_Settings::bump_version();
		wp_safe_redirect( self::page_url( array( 'kuvelo_msg' => 'reset' ) ) );
		exit;
	}

	/**
	 * Clear geo cache.
	 */
	public static function handle_clear_cache() {
		self::guard( 'kuvelo_clear_cache' );
		Kuvelo_Geo::clear_cache();
		wp_safe_redirect( self::page_url( array( 'kuvelo_msg' => 'cache' ) ) );
		exit;
	}

	/**
	 * Test an IP address lookup.
	 */
	public static function handle_test_ip() {
		self::guard( 'kuvelo_test_ip' );
		$s = Kuvelo_Settings::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in self::guard() via check_admin_referer().
		$raw    = isset( $_POST['kuvelo_ip'] ) ? sanitize_text_field( wp_unslash( $_POST['kuvelo_ip'] ) ) : '';
		$ip     = Kuvelo_Geo::normalize_ip( $raw );
		$result = array( 'ip' => $raw );
		if ( '' === $ip ) {
			$result['error'] = __( 'Invalid IP address.', 'kuvelo' );
		} else {
			$source            = '';
			$country           = Kuvelo_Geo::lookup( $ip, $s, $source );
			$result['ip']      = $ip;
			$result['country'] = $country;
			$result['source']  = $source;
			$result['allowed'] = Kuvelo_Geo::allowed( $country, $s );
		}
		set_transient( 'kuvelo_test_' . get_current_user_id(), $result, 120 );
		wp_safe_redirect( self::page_url( array( 'kuvelo_msg' => 'tested' ) ) );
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
			'<label class="kuvelo-check"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
			esc_attr( KUVELO_OPTION ),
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
		return KUVELO_OPTION . '[' . $key . ']';
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = Kuvelo_Settings::get();
		$countries = kuvelo_countries();
		$img       = $s['image_id'] ? wp_get_attachment_image_url( $s['image_id'], 'medium' ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		$msg     = isset( $_GET['kuvelo_msg'] ) ? sanitize_key( wp_unslash( $_GET['kuvelo_msg'] ) ) : '';
		$test    = get_transient( 'kuvelo_test_' . get_current_user_id() );
		$client  = Kuvelo_Geo::client( $s );
		$preview = add_query_arg( 'kuvelo_preview', '1', home_url( '/' ) );
		?>
		<div class="wrap kuvelo-wrap">
			<h1><?php esc_html_e( 'Kuvelo', 'kuvelo' ); ?></h1>

			<?php if ( 'reset' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Done. Every visitor will see the popup again (once).', 'kuvelo' ); ?></p></div>
			<?php elseif ( 'cache' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Country cache cleared.', 'kuvelo' ); ?></p></div>
			<?php endif; ?>
			<?php settings_errors(); ?>

			<div class="kuvelo-status <?php echo $s['enabled'] && $s['image_id'] ? 'is-on' : 'is-off'; ?>">
				<strong><?php echo $s['enabled'] && $s['image_id'] ? esc_html__( 'Popup is ON', 'kuvelo' ) : esc_html__( 'Popup is OFF', 'kuvelo' ); ?></strong>
				<?php if ( $s['enabled'] && ! $s['image_id'] ) : ?>
					<span><?php esc_html_e( '— choose an image to activate it.', 'kuvelo' ); ?></span>
				<?php endif; ?>
				<span class="kuvelo-muted"><?php echo esc_html( sprintf( /* translators: %d: campaign version */ __( 'Campaign #%d', 'kuvelo' ), (int) $s['version'] ) ); ?></span>
			</div>

			<form method="post" action="options.php" class="kuvelo-form">
				<?php settings_fields( self::GROUP ); ?>

				<div class="kuvelo-card">
					<h2><?php esc_html_e( 'Popup', 'kuvelo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Status', 'kuvelo' ); ?></th>
							<td>
								<label class="kuvelo-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::name( 'enabled' ) ); ?>" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
									<span class="kuvelo-slider" aria-hidden="true"></span>
									<span class="kuvelo-switch-label"><?php esc_html_e( 'ON — show the popup (stays active until you turn it OFF)', 'kuvelo' ); ?></span>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Image', 'kuvelo' ); ?></th>
							<td>
								<input type="hidden" id="kuvelo-image-id" name="<?php echo esc_attr( self::name( 'image_id' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['image_id'] ); ?>">
								<div id="kuvelo-image-preview" class="kuvelo-image-preview<?php echo $img ? ' has-image' : ''; ?>">
									<?php if ( $img ) : ?>
										<img src="<?php echo esc_url( $img ); ?>" alt="">
									<?php endif; ?>
								</div>
								<p>
									<button type="button" class="button button-primary" id="kuvelo-image-choose"><?php esc_html_e( 'Choose image', 'kuvelo' ); ?></button>
									<button type="button" class="button" id="kuvelo-image-remove" <?php echo $img ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'kuvelo' ); ?></button>
								</p>
								<p class="description"><?php esc_html_e( 'E.g. a "You earned a coupon code" graphic. Recommended: 1080px wide, JPG/PNG/WebP.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-alt"><?php esc_html_e( 'Image description (alt)', 'kuvelo' ); ?></label></th>
							<td><input type="text" id="kuvelo-alt" class="regular-text" maxlength="200" name="<?php echo esc_attr( self::name( 'image_alt' ) ); ?>" value="<?php echo esc_attr( $s['image_alt'] ); ?>" placeholder="<?php esc_attr_e( 'You earned a 10% coupon code', 'kuvelo' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-link"><?php esc_html_e( 'Link when image is clicked', 'kuvelo' ); ?></label></th>
							<td>
								<input type="url" id="kuvelo-link" class="regular-text" maxlength="2000" name="<?php echo esc_attr( self::name( 'link_url' ) ); ?>" value="<?php echo esc_attr( $s['link_url'] ); ?>" placeholder="https://">
								<p><?php self::checkbox( 'link_new_tab', __( 'Open in a new tab', 'kuvelo' ), $s ); ?></p>
								<p class="description"><?php esc_html_e( 'Optional. Leave empty for no link.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-code"><?php esc_html_e( 'Coupon code (text)', 'kuvelo' ); ?></label></th>
							<td>
								<input type="text" id="kuvelo-code" class="regular-text" maxlength="64" name="<?php echo esc_attr( self::name( 'coupon_code' ) ); ?>" value="<?php echo esc_attr( $s['coupon_code'] ); ?>" placeholder="WELCOME10">
								<p class="description"><?php esc_html_e( 'Optional. If filled, it is shown under the image with a "Copy" button. Leave empty if the code is already in the image.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Texts', 'kuvelo' ); ?></th>
							<td class="kuvelo-grid">
								<label><?php esc_html_e( 'Coupon label', 'kuvelo' ); ?><input type="text" maxlength="120" name="<?php echo esc_attr( self::name( 'coupon_label' ) ); ?>" value="<?php echo esc_attr( $s['coupon_label'] ); ?>"></label>
								<label><?php esc_html_e( 'Copy button', 'kuvelo' ); ?><input type="text" maxlength="40" name="<?php echo esc_attr( self::name( 'copy_text' ) ); ?>" value="<?php echo esc_attr( $s['copy_text'] ); ?>"></label>
								<label><?php esc_html_e( 'After copying', 'kuvelo' ); ?><input type="text" maxlength="40" name="<?php echo esc_attr( self::name( 'copied_text' ) ); ?>" value="<?php echo esc_attr( $s['copied_text'] ); ?>"></label>
								<label><?php esc_html_e( 'Close (X) label for screen readers', 'kuvelo' ); ?><input type="text" maxlength="40" name="<?php echo esc_attr( self::name( 'close_label' ) ); ?>" value="<?php echo esc_attr( $s['close_label'] ); ?>"></label>
							</td>
						</tr>
					</table>
				</div>

				<div class="kuvelo-card">
					<h2><?php esc_html_e( 'Countries (by visitor IP)', 'kuvelo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Rule', 'kuvelo' ); ?></th>
							<td>
								<label class="kuvelo-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="exclude" <?php checked( $s['mode'], 'exclude' ); ?>> <?php esc_html_e( 'Show in ALL countries EXCEPT the selected ones', 'kuvelo' ); ?></label><br>
								<label class="kuvelo-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="include" <?php checked( $s['mode'], 'include' ); ?>> <?php esc_html_e( 'Show ONLY in the selected countries', 'kuvelo' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Selected countries', 'kuvelo' ); ?></th>
							<td>
								<div id="kuvelo-chips" class="kuvelo-chips" aria-live="polite"></div>
								<input type="search" id="kuvelo-country-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search country…', 'kuvelo' ); ?>" autocomplete="off">
								<div class="kuvelo-countries" id="kuvelo-countries">
									<?php foreach ( $countries as $code => $name ) : ?>
										<label data-name="<?php echo esc_attr( strtolower( $name . ' ' . $code ) ); ?>">
											<input type="checkbox" name="<?php echo esc_attr( self::name( 'countries' ) ); ?>[]" value="<?php echo esc_attr( $code ); ?>" data-label="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $code, (array) $s['countries'], true ) ); ?>>
											<?php echo esc_html( $name ); ?> <span class="kuvelo-code"><?php echo esc_html( $code ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'If the country cannot be detected', 'kuvelo' ); ?></th>
							<td>
								<label class="kuvelo-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'unknown_action' ) ); ?>" value="hide" <?php checked( $s['unknown_action'], 'hide' ); ?>> <?php esc_html_e( 'Do not show (safer)', 'kuvelo' ); ?></label><br>
								<label class="kuvelo-radio"><input type="radio" name="<?php echo esc_attr( self::name( 'unknown_action' ) ); ?>" value="show" <?php checked( $s['unknown_action'], 'show' ); ?>> <?php esc_html_e( 'Show', 'kuvelo' ); ?></label>
							</td>
						</tr>
					</table>
				</div>

				<div class="kuvelo-card">
					<h2><?php esc_html_e( 'Behaviour & look', 'kuvelo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="kuvelo-freq"><?php esc_html_e( 'Show again after (days)', 'kuvelo' ); ?></label></th>
							<td>
								<input type="number" id="kuvelo-freq" class="small-text" min="0" max="365" step="1" name="<?php echo esc_attr( self::name( 'frequency_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['frequency_days'] ); ?>">
								<p class="description"><?php esc_html_e( '0 = only the first time a visitor comes (never again in that browser). To show it again to everyone, use "Show again to everyone" below.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Once per IP address', 'kuvelo' ); ?></th>
							<td>
								<?php self::checkbox( 'per_ip', __( 'Also remember by IP: if the same connection opens the site in another browser, in incognito or after clearing cookies, the popup is not shown again', 'kuvelo' ), $s ); ?>
								<p>
									<label for="kuvelo-ipdays"><?php esc_html_e( 'Remember the IP for', 'kuvelo' ); ?></label>
									<input type="number" id="kuvelo-ipdays" class="small-text" min="1" max="365" step="1" name="<?php echo esc_attr( self::name( 'ip_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['ip_days'] ); ?>">
									<?php esc_html_e( 'days', 'kuvelo' ); ?>
								</p>
								<p class="description"><?php esc_html_e( 'Note: people on the same Wi-Fi (home, office, hotel) and some mobile networks share one IP, so only the first of them sees the popup during this period. The same browser never sees it twice either way.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-delay"><?php esc_html_e( 'Delay (seconds)', 'kuvelo' ); ?></label></th>
							<td>
								<input type="number" id="kuvelo-delay" class="small-text" min="0" max="60" step="1" name="<?php echo esc_attr( self::name( 'delay' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['delay'] ); ?>">
								<p class="description"><?php esc_html_e( 'Counted from when the page has finished loading. The popup script is only downloaded about 3 seconds after the page has loaded, so it does not delay the page itself.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-op"><?php esc_html_e( 'Background darkness (%)', 'kuvelo' ); ?></label></th>
							<td><input type="range" id="kuvelo-op" min="30" max="95" step="5" name="<?php echo esc_attr( self::name( 'overlay_opacity' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['overlay_opacity'] ); ?>"> <output id="kuvelo-op-out"><?php echo esc_html( (string) (int) $s['overlay_opacity'] ); ?></output>%</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-maxw"><?php esc_html_e( 'Max width on desktop (px)', 'kuvelo' ); ?></label></th>
							<td>
								<input type="number" id="kuvelo-maxw" class="small-text" min="200" max="1600" step="10" name="<?php echo esc_attr( self::name( 'max_width' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['max_width'] ); ?>">
								<p class="description"><?php esc_html_e( 'On phones and tablets the image always fits the screen automatically.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Closing', 'kuvelo' ); ?></th>
							<td><?php self::checkbox( 'close_on_overlay', __( 'Also close when clicking the dark background (X and Esc always work)', 'kuvelo' ), $s ); ?></td>
						</tr>
					</table>
				</div>

				<div class="kuvelo-card">
					<h2><?php esc_html_e( 'Security & advanced', 'kuvelo' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Cloudflare', 'kuvelo' ); ?></th>
							<td>
								<?php self::checkbox( 'trust_cloudflare', __( 'My site is behind Cloudflare (use its visitor IP and country)', 'kuvelo' ), $s ); ?>
								<p class="description"><?php esc_html_e( 'Headers are only trusted when the request really comes from a Cloudflare IP, so they cannot be faked.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-proxies"><?php esc_html_e( 'Trusted reverse proxies', 'kuvelo' ); ?></label></th>
							<td>
								<textarea id="kuvelo-proxies" class="large-text code" rows="2" name="<?php echo esc_attr( self::name( 'trusted_proxies' ) ); ?>" placeholder="10.0.0.0/8"><?php echo esc_textarea( $s['trusted_proxies'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Only if your host uses a proxy/load balancer (one IP or CIDR per line). Leave empty if unsure.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-origins"><?php esc_html_e( 'Other domains allowed to show the popup', 'kuvelo' ); ?></label></th>
							<td>
								<textarea id="kuvelo-origins" class="large-text code" rows="2" name="<?php echo esc_attr( self::name( 'allowed_origins' ) ); ?>" placeholder="https://shop.example.com"><?php echo esc_textarea( $s['allowed_origins'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Your own domain (with and without www) is always allowed. Add other domains/subdomains here only if the embed snippet is used there.', 'kuvelo' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-rate"><?php esc_html_e( 'Rate limit', 'kuvelo' ); ?></label></th>
							<td><input type="number" id="kuvelo-rate" class="small-text" min="5" max="1000" name="<?php echo esc_attr( self::name( 'rate_limit' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['rate_limit'] ); ?>"> <?php esc_html_e( 'requests per IP per 10 minutes', 'kuvelo' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="kuvelo-token"><?php esc_html_e( 'IPinfo token (optional)', 'kuvelo' ); ?></label></th>
							<td>
								<input type="password" id="kuvelo-token" class="regular-text" autocomplete="off" name="<?php echo esc_attr( self::name( 'ipinfo_token' ) ); ?>" value="<?php echo esc_attr( $s['ipinfo_token'] ); ?>">
								<p class="description"><?php esc_html_e( 'Free token from ipinfo.io (Lite plan) for the most reliable lookups. Without it, free providers are used with automatic fallback. Results are cached 7 days per visitor.', 'kuvelo' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save settings', 'kuvelo' ) ); ?>
			</form>

			<div class="kuvelo-card">
				<h2><?php esc_html_e( 'Use on pages outside WordPress (.html via FTP)', 'kuvelo' ); ?></h2>
				<p><?php esc_html_e( 'Paste this line before </body> in any static page on your domain. It uses the same settings, image and country rules.', 'kuvelo' ); ?></p>
				<div class="kuvelo-snippet">
					<textarea id="kuvelo-snippet" class="large-text code" rows="2" readonly><?php echo esc_textarea( Kuvelo_Frontend::embed_snippet() ); ?></textarea>
					<button type="button" class="button" id="kuvelo-copy-snippet"><?php esc_html_e( 'Copy', 'kuvelo' ); ?></button>
				</div>
			</div>

			<div class="kuvelo-card">
				<h2><?php esc_html_e( 'Test & tools', 'kuvelo' ); ?></h2>

				<h3><?php esc_html_e( 'Live preview (uses saved settings)', 'kuvelo' ); ?></h3>
				<p class="kuvelo-inline">
					<label for="kuvelo-preview-country"><?php esc_html_e( 'Pretend visitor is from', 'kuvelo' ); ?></label>
					<select id="kuvelo-preview-country">
						<option value=""><?php esc_html_e( '— my real location —', 'kuvelo' ); ?></option>
						<?php foreach ( $countries as $code => $name ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button button-secondary" id="kuvelo-preview-btn"><?php esc_html_e( 'Preview popup', 'kuvelo' ); ?></button>
					<a class="button" href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview on the website', 'kuvelo' ); ?></a>
				</p>
				<p id="kuvelo-preview-result" class="kuvelo-result" aria-live="polite"></p>

				<h3><?php esc_html_e( 'Check an IP address', 'kuvelo' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kuvelo-inline">
					<input type="hidden" name="action" value="kuvelo_test_ip">
					<?php wp_nonce_field( 'kuvelo_test_ip' ); ?>
					<input type="text" name="kuvelo_ip" class="regular-text" maxlength="64" value="<?php echo esc_attr( $client['ip'] ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Check', 'kuvelo' ); ?></button>
				</form>
				<p class="description">
					<?php
					/* translators: %s: IP address */
					echo esc_html( sprintf( __( 'Your IP as seen by the plugin: %s', 'kuvelo' ), '' !== $client['ip'] ? $client['ip'] : '?' ) );
					?>
				</p>
				<?php if ( 'tested' === $msg && is_array( $test ) ) : ?>
					<div class="kuvelo-result is-visible">
						<?php if ( ! empty( $test['error'] ) ) : ?>
							<?php echo esc_html( $test['error'] ); ?>
						<?php else : ?>
							<strong><?php echo esc_html( $test['ip'] ); ?></strong> →
							<?php echo esc_html( '' !== $test['country'] ? ( $countries[ $test['country'] ] ?? $test['country'] ) . ' (' . $test['country'] . ')' : __( 'unknown', 'kuvelo' ) ); ?>
							<span class="kuvelo-muted">[<?php echo esc_html( $test['source'] ); ?>]</span> —
							<?php if ( $test['allowed'] ) : ?>
								<span class="kuvelo-yes"><?php esc_html_e( 'popup WILL be shown', 'kuvelo' ); ?></span>
							<?php else : ?>
								<span class="kuvelo-no"><?php esc_html_e( 'popup will NOT be shown', 'kuvelo' ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<h3><?php esc_html_e( 'Maintenance', 'kuvelo' ); ?></h3>
				<div class="kuvelo-inline">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="kuvelo_reset">
						<?php wp_nonce_field( 'kuvelo_reset' ); ?>
						<button type="submit" class="button kuvelo-confirm" data-confirm="<?php esc_attr_e( 'Show the popup again to every visitor (once)?', 'kuvelo' ); ?>"><?php esc_html_e( 'Show again to everyone', 'kuvelo' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="kuvelo_clear_cache">
						<?php wp_nonce_field( 'kuvelo_clear_cache' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Clear country cache', 'kuvelo' ); ?></button>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}
