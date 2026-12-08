<?php
/**
 * Client IP detection and IP -> country lookup.
 *
 * Security notes:
 * - Proxy headers (CF-Connecting-IP, X-Forwarded-For, CF-IPCountry) are only
 *   trusted when the direct connection (REMOTE_ADDR) comes from Cloudflare or
 *   from a proxy listed by the admin. Otherwise anyone could fake their country.
 * - Raw IPs are never stored; cache keys are salted HMACs.
 *
 * @package OncePop
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Geo helper.
 */
class GCP_Geo {

	/**
	 * Published Cloudflare edge ranges (https://www.cloudflare.com/ips/).
	 * Filterable through `gcp_cloudflare_ranges`.
	 *
	 * @return string[]
	 */
	public static function cloudflare_ranges() {
		$ranges = array(
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);
		return (array) apply_filters( 'gcp_cloudflare_ranges', $ranges );
	}

	/**
	 * Normalizes an IP (incl. IPv4-mapped IPv6). Returns '' when invalid.
	 *
	 * @param mixed $ip Raw IP.
	 * @return string
	 */
	public static function normalize_ip( $ip ) {
		$ip = is_string( $ip ) ? trim( $ip ) : '';
		// Strip brackets/port forms like "[2001:db8::1]:443" or "1.2.3.4:5678".
		if ( preg_match( '/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $ip, $m ) ) {
			$ip = $m[1];
		} elseif ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m ) ) {
			$ip = $m[1];
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		if ( preg_match( '/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m ) && filter_var( $m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $m[1];
		}
		$bin = inet_pton( $ip );
		return false === $bin ? '' : inet_ntop( $bin );
	}

	/**
	 * Validates "IP" or "IP/prefix".
	 *
	 * @param string $cidr Value.
	 * @return bool
	 */
	public static function is_valid_cidr( $cidr ) {
		$parts = explode( '/', (string) $cidr );
		if ( count( $parts ) > 2 ) {
			return false;
		}
		$ip = filter_var( $parts[0], FILTER_VALIDATE_IP );
		if ( ! $ip ) {
			return false;
		}
		if ( 1 === count( $parts ) ) {
			return true;
		}
		$max = false !== strpos( $ip, ':' ) ? 128 : 32;
		return ctype_digit( $parts[1] ) && (int) $parts[1] >= 0 && (int) $parts[1] <= $max;
	}

	/**
	 * Checks whether $ip lies in $cidr. Works for IPv4 and IPv6.
	 *
	 * @param string $ip   Normalized IP.
	 * @param string $cidr Range.
	 * @return bool
	 */
	public static function ip_in_cidr( $ip, $cidr ) {
		if ( ! self::is_valid_cidr( $cidr ) || '' === $ip ) {
			return false;
		}
		$parts  = explode( '/', $cidr );
		$ip_bin = inet_pton( $ip );
		$net    = inet_pton( $parts[0] );
		if ( false === $ip_bin || false === $net || strlen( $ip_bin ) !== strlen( $net ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
		$full = intdiv( $bits, 8 );
		if ( $full > 0 && substr( $ip_bin, 0, $full ) !== substr( $net, 0, $full ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $ip_bin[ $full ] ) & $mask ) === ( ord( $net[ $full ] ) & $mask );
	}

	/**
	 * Whether $ip is in any of the ranges.
	 *
	 * @param string   $ip     Normalized IP.
	 * @param string[] $ranges Ranges.
	 * @return bool
	 */
	public static function ip_in_any( $ip, $ranges ) {
		foreach ( $ranges as $range ) {
			if ( self::ip_in_cidr( $ip, trim( (string) $range ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reads a raw server value safely.
	 *
	 * @param string $key $_SERVER key.
	 * @return string
	 */
	private static function server( $key ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by callers (IP/country regex).
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? wp_unslash( $_SERVER[ $key ] ) : '';
	}

	/**
	 * Admin-configured trusted proxies.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	private static function trusted_proxies( $settings ) {
		$list = preg_split( '/\s+/', (string) $settings['trusted_proxies'], -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Determines the real visitor IP and whether the request came via Cloudflare.
	 *
	 * @param array|null $settings Settings (defaults to saved ones).
	 * @return array{ip:string, via_cloudflare:bool}
	 */
	public static function client( $settings = null ) {
		$settings = $settings ? $settings : GCP_Settings::get();
		$remote   = self::normalize_ip( self::server( 'REMOTE_ADDR' ) );
		$cf_on    = ! empty( $settings['trust_cloudflare'] );
		$cf       = $cf_on ? self::cloudflare_ranges() : array();
		$proxies  = self::trusted_proxies( $settings );

		// 1) Direct connection from Cloudflare edge.
		if ( $cf_on && self::ip_in_any( $remote, $cf ) ) {
			$cf_ip = self::normalize_ip( self::server( 'HTTP_CF_CONNECTING_IP' ) );
			if ( '' !== $cf_ip ) {
				return array(
					'ip'             => $cf_ip,
					'via_cloudflare' => true,
				);
			}
		}

		// 2) Direct connection from an admin-trusted reverse proxy: walk
		// X-Forwarded-For from the right, skipping trusted hops.
		if ( $proxies && self::ip_in_any( $remote, $proxies ) ) {
			$skip  = array_merge( $proxies, $cf );
			$chain = array_reverse( array_map( 'trim', explode( ',', self::server( 'HTTP_X_FORWARDED_FOR' ) ) ) );
			foreach ( array_slice( $chain, 0, 20 ) as $hop ) {
				$hop = self::normalize_ip( $hop );
				if ( '' === $hop ) {
					break; // Malformed entry: stop trusting the chain.
				}
				if ( ! self::ip_in_any( $hop, $skip ) ) {
					return array(
						'ip'             => $hop,
						'via_cloudflare' => false,
					);
				}
			}
			$real = self::normalize_ip( self::server( 'HTTP_X_REAL_IP' ) );
			if ( '' !== $real ) {
				return array(
					'ip'             => $real,
					'via_cloudflare' => false,
				);
			}
		}

		return array(
			'ip'             => $remote,
			'via_cloudflare' => false,
		);
	}

	/**
	 * True for private, loopback and reserved addresses (cannot be geolocated).
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Valid 2-letter code check.
	 *
	 * @param mixed $code Value.
	 * @return string Uppercase code or ''.
	 */
	public static function clean_code( $code ) {
		$code = strtoupper( trim( is_string( $code ) ? $code : '' ) );
		if ( ! preg_match( '/^[A-Z]{2}$/', $code ) || in_array( $code, array( 'XX', 'ZZ', 'T1', 'EU', 'AP' ), true ) ) {
			return '';
		}
		return $code;
	}

	/**
	 * Resolves the country of the current visitor.
	 *
	 * @param array|null $settings Settings.
	 * @param array|null $row      Visitor row already loaded by the caller (saves a query).
	 * @return array{country:string, source:string, ip:string}
	 */
	public static function visitor_country( $settings = null, $row = null ) {
		$settings = $settings ? $settings : GCP_Settings::get();
		$client   = self::client( $settings );
		$ip       = $client['ip'];

		/**
		 * Short-circuit the lookup (e.g. with your own GeoIP database).
		 * Return a 2-letter code to use it, or null to continue.
		 */
		$pre = apply_filters( 'gcp_pre_country', null, $ip );
		if ( null !== $pre ) {
			return array(
				'country' => self::clean_code( $pre ),
				'source'  => 'filter',
				'ip'      => $ip,
			);
		}

		if ( $client['via_cloudflare'] ) {
			$code = self::clean_code( self::server( 'HTTP_CF_IPCOUNTRY' ) );
			if ( '' !== $code ) {
				return array(
					'country' => $code,
					'source'  => 'cloudflare',
					'ip'      => $ip,
				);
			}
		}

		// Values set by the web server itself (mod_geoip / MaxMind module), not by the client.
		foreach ( array( 'GEOIP_COUNTRY_CODE', 'MM_COUNTRY_CODE' ) as $key ) {
			$code = self::clean_code( self::server( $key ) );
			if ( '' !== $code ) {
				return array(
					'country' => $code,
					'source'  => 'server',
					'ip'      => $ip,
				);
			}
		}

		return array(
			'country' => self::lookup( $ip, $settings, $source, $row ),
			'source'  => $source,
			'ip'      => $ip,
		);
	}

	/**
	 * Looks up an IP through external providers, with caching.
	 *
	 * @param string     $ip       IP.
	 * @param array      $settings Settings.
	 * @param string     $source   (out) Where the answer came from.
	 * @param array|null $row      Visitor row if already loaded.
	 * @return string Country code or '' if unknown.
	 */
	public static function lookup( $ip, $settings, &$source = '', $row = null ) {
		$ip = self::normalize_ip( $ip );
		if ( '' === $ip || ! self::is_public_ip( $ip ) ) {
			$source = 'private-ip';
			return '';
		}

		if ( null === $row ) {
			$row = GCP_Store::get( $ip );
		}
		if ( $row && $row['geo_until'] > time() && '' !== $row['country'] ) {
			$source = 'cache';
			return '--' === $row['country'] ? '' : $row['country'];
		}

		foreach ( self::providers( $settings ) as $name => $provider ) {
			if ( get_transient( 'gcp_down_' . $name ) ) {
				continue;
			}
			$down = false;
			$code = self::request( sprintf( $provider['url'], rawurlencode( $ip ) ), $provider['parse'], $down );
			if ( '' !== $code ) {
				GCP_Store::set_country( $ip, $code, 7 * DAY_IN_SECONDS );
				$source = $name;
				return $code;
			}
			if ( $down ) {
				// Provider unreachable / overloaded: skip it for 5 minutes so visitors don't wait on it.
				set_transient( 'gcp_down_' . $name, 1, 5 * MINUTE_IN_SECONDS );
			}
		}

		// Remember the failure briefly to avoid hammering providers.
		GCP_Store::set_country( $ip, '--', HOUR_IN_SECONDS );
		$source = 'failed';
		return '';
	}

	/**
	 * Provider definitions (all HTTPS).
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function providers( $settings ) {
		$providers = array();
		if ( ! empty( $settings['ipinfo_token'] ) ) {
			$providers['ipinfo'] = array(
				'url'   => 'https://api.ipinfo.io/lite/%s?token=' . rawurlencode( $settings['ipinfo_token'] ),
				'parse' => static function ( $body ) {
					$j = json_decode( $body, true );
					return is_array( $j ) && isset( $j['country_code'] ) ? $j['country_code'] : '';
				},
			);
		}
		$providers['country.is'] = array(
			'url'   => 'https://api.country.is/%s',
			'parse' => static function ( $body ) {
				$j = json_decode( $body, true );
				return is_array( $j ) && isset( $j['country'] ) ? $j['country'] : '';
			},
		);
		$providers['ipapi.co']   = array(
			'url'   => 'https://ipapi.co/%s/country/',
			'parse' => static function ( $body ) {
				return trim( $body );
			},
		);
		$providers['freeipapi']  = array(
			'url'   => 'https://freeipapi.com/api/json/%s',
			'parse' => static function ( $body ) {
				$j = json_decode( $body, true );
				return is_array( $j ) && isset( $j['countryCode'] ) ? $j['countryCode'] : '';
			},
		);
		return (array) apply_filters( 'gcp_geo_providers', $providers, $settings );
	}

	/**
	 * Performs one provider request.
	 *
	 * @param string   $url   URL.
	 * @param callable $parse Body parser.
	 * @param bool     $down  (out) True on network error, 5xx or 429.
	 * @return string
	 */
	private static function request( $url, $parse, &$down = false ) {
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 2.5,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'user-agent'          => 'OncePop/' . GCP_VERSION . '; ' . home_url( '/' ),
				'headers'             => array( 'Accept' => 'application/json, text/plain' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			$down = true;
			return '';
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $status ) {
			$down = ( $status >= 500 || 429 === $status );
			return '';
		}
		$body = (string) wp_remote_retrieve_body( $res );
		return self::clean_code( is_callable( $parse ) ? (string) call_user_func( $parse, $body ) : '' );
	}

	/**
	 * Applies the targeting rules.
	 *
	 * @param string $country  Code or ''.
	 * @param array  $settings Settings.
	 * @return bool True if the popup may be shown.
	 */
	public static function allowed( $country, $settings ) {
		if ( '' === $country ) {
			return 'show' === $settings['unknown_action'];
		}
		$listed = in_array( $country, (array) $settings['countries'], true );
		return 'include' === $settings['mode'] ? $listed : ! $listed;
	}

	/**
	 * Deletes all cached lookups and provider "down" flags.
	 */
	public static function clear_cache() {
		GCP_Store::clear_geo();
		foreach ( array_keys( self::providers( GCP_Settings::get() ) ) as $name ) {
			delete_transient( 'gcp_down_' . $name );
		}
	}
}
