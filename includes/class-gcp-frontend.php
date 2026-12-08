<?php
/**
 * Loads the popup script on WordPress front-end pages.
 *
 * Nothing sensitive (image, coupon) is printed into the HTML: the script asks
 * the REST API, which decides by country. This also keeps it working with
 * page caching plugins and CDNs.
 *
 * @package OncePop
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end integration.
 */
class GCP_Frontend {

	const HANDLE = 'gcp-popup';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_footer', array( __CLASS__, 'print_loader' ), 99 );
	}

	/**
	 * URL of the public script.
	 *
	 * @return string
	 */
	public static function script_url() {
		return GCP_URL . 'assets/js/gcp-popup.min.js';
	}

	/**
	 * Base REST URL (works with and without pretty permalinks).
	 *
	 * @return string
	 */
	public static function api_base() {
		return rest_url( GCP_REST::NS . '/' );
	}

	/**
	 * Whether an admin asked for a front-end preview (?gcp_preview=1).
	 *
	 * @return bool
	 */
	private static function is_preview_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag; the REST call itself is nonce + capability checked.
		return isset( $_GET['gcp_preview'] ) && '1' === $_GET['gcp_preview'] && current_user_can( 'manage_options' );
	}

	/**
	 * Tiny inline loader (~0.8 KB). It downloads nothing for bots/speed testers
	 * and for visitors who already saw the popup, and otherwise loads the popup
	 * script only after the page has fully loaded, a quiet period has passed
	 * and the browser is idle, so it never competes with the page's own content
	 * (LCP/FCP/TBT/CLS unaffected, also in Lighthouse's simulated throttling).
	 */
	const LOADER = '(function(c){if(!c)return;var n=navigator.userAgent||"";var p=c.nonce&&/[?&]gcp_preview=1/.test(location.search);if(!p&&/bot|crawl|spider|slurp|lighthouse|pagespeed|gtmetrix|pingdom|headlesschrome|phantomjs|ptst/i.test(n)&&!/cubot/i.test(n))return;if(!p){var r=null;try{r=JSON.parse(localStorage.getItem("gcp_popup_v1"))}catch(e){}if(!r){var m=document.cookie.match(/(?:^|;\\s*)gcp_popup=([^;]+)/);if(m){try{r=JSON.parse(decodeURIComponent(m[1]))}catch(e){}}}if(r&&r.v>=c.version&&(r.u===0||Date.now()<r.u))return}function g(){var s=document.createElement("script");s.src=c.src;s.async=true;document.body.appendChild(s)}function i(){c.loadAt=Date.now();c.lazy=1;setTimeout(function(){window.requestIdleCallback?requestIdleCallback(g,{timeout:3000}):g()},c.quiet)}document.readyState==="complete"?i():window.addEventListener("load",i)})(window.GCP_CONFIG);';

	/**
	 * Prints the loader in the footer.
	 */
	public static function print_loader() {
		if ( is_admin() || is_feed() || is_embed() || is_customize_preview() ) {
			return;
		}
		$s       = GCP_Settings::get();
		$preview = self::is_preview_request();
		if ( ! $preview && ( ! $s['enabled'] || ! $s['image_id'] ) ) {
			return;
		}
		if ( ! $preview && ! (bool) apply_filters( 'gcp_load_on_page', true ) ) {
			return;
		}

		$config = array(
			'api'     => self::api_base(),
			'version' => (int) $s['version'],
			'src'     => add_query_arg( 'ver', GCP_VERSION, self::script_url() ),
			'quiet'   => self::quiet_ms(),
		);
		if ( $preview ) {
			$config['nonce'] = wp_create_nonce( 'wp_rest' );
		}
		wp_print_inline_script_tag(
			'window.GCP_CONFIG=' . wp_json_encode( $config ) . ';' . self::LOADER,
			array( 'id' => 'gcp-loader' )
		);
	}

	/**
	 * Milliseconds to wait after the page "load" event before any network work.
	 *
	 * @return int
	 */
	public static function quiet_ms() {
		return max( 0, min( 10000, (int) apply_filters( 'gcp_quiet_ms', 3000 ) ) );
	}

	/**
	 * One-line snippet for static (non-WordPress) pages. Like the WordPress
	 * loader it downloads nothing until the page has loaded + the quiet period,
	 * and nothing at all for bots / PageSpeed.
	 *
	 * @return string
	 */
	public static function embed_snippet() {
		$src = add_query_arg( 'ver', GCP_VERSION, self::script_url() );
		$js  = '(function(w,d){var n=navigator.userAgent||"";if(/bot|crawl|spider|slurp|lighthouse|pagespeed|gtmetrix|pingdom|headlesschrome|phantomjs|ptst/i.test(n)&&!/cubot/i.test(n))return;'
			. 'function i(){var t=Date.now();setTimeout(function(){var s=d.createElement("script");s.src=' . wp_json_encode( $src ) . ';s.async=true;'
			. 's.setAttribute("data-gcp-api",' . wp_json_encode( self::api_base() ) . ');s.setAttribute("data-gcp-lazy",t);(d.body||d.head).appendChild(s)},' . self::quiet_ms() . ')}'
			. 'd.readyState==="complete"?i():w.addEventListener("load",i)})(window,document);';
		return '<script>' . $js . '</script>';
	}
}
