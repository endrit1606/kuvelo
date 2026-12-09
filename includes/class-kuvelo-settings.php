<?php
/**
 * Settings storage, defaults and sanitizing.
 *
 * @package Kuvelo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings helper.
 */
class Kuvelo_Settings {

	/**
	 * Cached settings for the current request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Internal override so bump_version() can change the version while the
	 * sanitize callback (which always runs on update_option) blocks it for forms.
	 *
	 * @var int|null
	 */
	private static $forced_version = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'          => 0,
			'image_id'         => 0,
			'image_alt'        => '',
			'link_url'         => '',
			'link_new_tab'     => 0,
			'coupon_code'      => '',
			'coupon_label'     => 'Your coupon code:',
			'copy_text'        => 'Copy',
			'copied_text'      => 'Copied!',
			'close_label'      => 'Close',
			'mode'             => 'exclude',
			'countries'        => array( 'MK', 'XK', 'AL' ),
			'unknown_action'   => 'hide',
			'frequency_days'   => 0,
			'per_ip'           => 1,
			'ip_days'          => 30,
			'delay'            => 1,
			'overlay_opacity'  => 75,
			'max_width'        => 600,
			'close_on_overlay' => 1,
			'trust_cloudflare' => 0,
			'trusted_proxies'  => '',
			'ipinfo_token'     => '',
			'allowed_origins'  => '',
			'rate_limit'       => 30,
			'version'          => 1,
		);
	}

	/**
	 * Returns merged, sanitized settings.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			$stored      = get_option( KUVELO_OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Clears the per-request cache (after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Bumps the campaign version so every visitor sees the popup again.
	 *
	 * @return int New version.
	 */
	public static function bump_version() {
		$s                    = self::get();
		self::$forced_version = absint( $s['version'] ) + 1;
		$s['version']         = self::$forced_version;
		update_option( KUVELO_OPTION, $s, false );
		self::$forced_version = null;
		self::flush();
		return (int) self::get()['version'];
	}

	/**
	 * Clamp helper.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @param int   $def   Default if not numeric.
	 * @return int
	 */
	private static function clamp_int( $value, $min, $max, $def ) {
		if ( ! is_numeric( $value ) ) {
			return $def;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Short single-line text (labels, alt, coupon).
	 *
	 * @param mixed $value Raw.
	 * @param int   $max   Max length.
	 * @return string
	 */
	private static function text( $value, $max = 200 ) {
		$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		return mb_substr( $value, 0, $max );
	}

	/**
	 * Only http(s) URLs are allowed.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function http_url( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		if ( '' === $url || ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
			return '';
		}
		return mb_substr( $url, 0, 2000 );
	}

	/**
	 * Parses a textarea of IPs/CIDRs, keeping only valid entries.
	 *
	 * @param mixed $value Raw.
	 * @return string One entry per line.
	 */
	private static function cidr_list( $value ) {
		$lines = preg_split( '/[\s,]+/', is_scalar( $value ) ? (string) $value : '' );
		$keep  = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line && Kuvelo_Geo::is_valid_cidr( $line ) ) {
				$keep[] = $line;
			}
		}
		return implode( "\n", array_slice( array_unique( $keep ), 0, 100 ) );
	}

	/**
	 * Parses allowed origins (scheme://host[:port]).
	 *
	 * @param mixed $value Raw.
	 * @return string One origin per line.
	 */
	private static function origin_list( $value ) {
		$lines = preg_split( '/[\s,]+/', is_scalar( $value ) ? (string) $value : '' );
		$keep  = array();
		foreach ( $lines as $line ) {
			$origin = self::normalize_origin( $line );
			if ( '' !== $origin ) {
				$keep[] = $origin;
			}
		}
		return implode( "\n", array_slice( array_unique( $keep ), 0, 50 ) );
	}

	/**
	 * Normalizes an origin or URL to scheme://host[:port], lowercase.
	 *
	 * @param string $value URL or origin.
	 * @return string Empty string if invalid.
	 */
	public static function normalize_origin( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $value ) ) {
			$value = 'https://' . $value;
		}
		$parts = wp_parse_url( $value );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		if ( ! preg_match( '/^[a-z0-9.-]+$/', $host ) && ! filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$origin = strtolower( $parts['scheme'] ) . '://' . $host;
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	/**
	 * Sanitize callback for register_setting.
	 *
	 * @param mixed $input Raw POSTed array.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old = self::get();
		$d   = self::defaults();
		$in  = is_array( $input ) ? $input : array(); // options.php already unslashes.
		$out = array();

		$out['enabled']          = empty( $in['enabled'] ) ? 0 : 1;
		$out['link_new_tab']     = empty( $in['link_new_tab'] ) ? 0 : 1;
		$out['close_on_overlay'] = empty( $in['close_on_overlay'] ) ? 0 : 1;
		$out['trust_cloudflare'] = empty( $in['trust_cloudflare'] ) ? 0 : 1;

		$image_id = isset( $in['image_id'] ) ? absint( $in['image_id'] ) : 0;
		if ( $image_id && ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) ) ) {
			$image_id = 0;
		}
		$out['image_id'] = $image_id;

		$out['image_alt']    = self::text( $in['image_alt'] ?? '', 200 );
		$out['link_url']     = self::http_url( $in['link_url'] ?? '' );
		$out['coupon_code']  = self::text( $in['coupon_code'] ?? '', 64 );
		$out['coupon_label'] = self::text( $in['coupon_label'] ?? $d['coupon_label'], 120 );
		$out['copy_text']    = self::text( $in['copy_text'] ?? $d['copy_text'], 40 );
		$out['copied_text']  = self::text( $in['copied_text'] ?? $d['copied_text'], 40 );
		$out['close_label']  = self::text( $in['close_label'] ?? $d['close_label'], 40 );
		foreach ( array( 'copy_text', 'copied_text', 'close_label' ) as $k ) {
			if ( '' === $out[ $k ] ) {
				$out[ $k ] = $d[ $k ];
			}
		}

		$out['mode']           = ( isset( $in['mode'] ) && 'include' === $in['mode'] ) ? 'include' : 'exclude';
		$out['unknown_action'] = ( isset( $in['unknown_action'] ) && 'show' === $in['unknown_action'] ) ? 'show' : 'hide';

		$valid     = kuvelo_countries();
		$countries = array();
		if ( isset( $in['countries'] ) && is_array( $in['countries'] ) ) {
			foreach ( $in['countries'] as $code ) {
				$code = strtoupper( is_scalar( $code ) ? (string) $code : '' );
				if ( isset( $valid[ $code ] ) ) {
					$countries[ $code ] = $code;
				}
			}
		}
		$out['countries'] = array_values( $countries );

		$out['frequency_days']  = self::clamp_int( $in['frequency_days'] ?? 0, 0, 365, 0 );
		$out['per_ip']          = empty( $in['per_ip'] ) ? 0 : 1;
		$out['ip_days']         = self::clamp_int( $in['ip_days'] ?? 30, 1, 365, 30 );
		$out['delay']           = self::clamp_int( $in['delay'] ?? 1, 0, 60, 1 );
		$out['overlay_opacity'] = self::clamp_int( $in['overlay_opacity'] ?? 75, 30, 95, 75 );
		$out['max_width']       = self::clamp_int( $in['max_width'] ?? 600, 200, 1600, 600 );
		$out['rate_limit']      = self::clamp_int( $in['rate_limit'] ?? 30, 5, 1000, 30 );

		$out['trusted_proxies'] = self::cidr_list( $in['trusted_proxies'] ?? '' );
		$out['allowed_origins'] = self::origin_list( $in['allowed_origins'] ?? '' );

		$token               = isset( $in['ipinfo_token'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $in['ipinfo_token'] ) : '';
		$out['ipinfo_token'] = substr( $token, 0, 64 );

		// Version is never taken from the form; it only changes via the reset tool.
		$out['version'] = null !== self::$forced_version ? self::$forced_version : max( 1, absint( $old['version'] ) );

		self::flush();
		return $out;
	}
}
