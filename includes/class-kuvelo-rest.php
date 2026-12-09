<?php
/**
 * Public REST API used by the popup script (WordPress pages and static embeds).
 *
 * The coupon/image data is only returned after the server-side country check,
 * so visitors in excluded countries never receive it — not even in page source.
 *
 * @package Kuvelo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller.
 */
class Kuvelo_REST {

	const NS = 'kuvelo/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'cors' ), 20, 4 );
	}

	/**
	 * Registers routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => '__return_true',
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NS,
			'/seen',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'seen' ),
				'permission_callback' => '__return_true',
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NS,
			'/popup',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'popup' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'preview' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'country' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( 'Kuvelo_Geo', 'clean_code' ),
					),
				),
			)
		);
	}

	/**
	 * Origins allowed to call the API from a browser.
	 *
	 * @return string[]
	 */
	public static function allowed_origins() {
		$s       = Kuvelo_Settings::get();
		$origins = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $url ) {
			$o = Kuvelo_Settings::normalize_origin( $url );
			if ( $o ) {
				$host      = (string) wp_parse_url( $o, PHP_URL_HOST );
				$port      = wp_parse_url( $o, PHP_URL_PORT );
				$port      = $port ? ':' . $port : '';
				$alt_host  = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
				$origins[] = 'https://' . $host . $port;
				$origins[] = 'http://' . $host . $port;
				$origins[] = 'https://' . $alt_host . $port;
				$origins[] = 'http://' . $alt_host . $port;
			}
		}
		foreach ( preg_split( '/\s+/', (string) $s['allowed_origins'], -1, PREG_SPLIT_NO_EMPTY ) as $o ) {
			$origins[] = $o;
		}
		return array_values( array_unique( (array) apply_filters( 'kuvelo_allowed_origins', $origins ) ) );
	}

	/**
	 * The request Origin header, normalized ('' when absent).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string|null Normalized origin, '' if absent, null if present but invalid (e.g. "null").
	 */
	private static function request_origin( $request ) {
		$raw = (string) $request->get_header( 'origin' );
		if ( '' === $raw ) {
			return '';
		}
		$norm = Kuvelo_Settings::normalize_origin( $raw );
		return ( '' === $norm || 'null' === strtolower( $raw ) ) ? null : $norm;
	}

	/**
	 * Whether the caller's Origin is permitted.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function origin_ok( $request ) {
		$origin = self::request_origin( $request );
		if ( '' === $origin ) {
			return true; // Same-origin GET (browsers omit Origin) or server-side call.
		}
		return null !== $origin && in_array( $origin, self::allowed_origins(), true );
	}

	/**
	 * Replace WordPress' permissive default CORS headers for our routes.
	 *
	 * @param bool            $served  Whether served.
	 * @param mixed           $result  Result.
	 * @param WP_REST_Request $request Request.
	 * @param WP_REST_Server  $server  Server.
	 * @return bool
	 */
	public static function cors( $served, $result, $request, $server ) {
		if ( ! $request instanceof WP_REST_Request || 0 !== strpos( $request->get_route(), '/' . self::NS . '/' ) ) {
			return $served;
		}
		if ( ! headers_sent() ) {
			header_remove( 'Access-Control-Allow-Origin' );
			header_remove( 'Access-Control-Allow-Credentials' );
			$origin = self::request_origin( $request );
			if ( $origin && in_array( $origin, self::allowed_origins(), true ) ) {
				$server->send_header( 'Access-Control-Allow-Origin', $origin );
			}
			$server->send_header( 'Vary', 'Origin' );
			$server->send_header( 'X-Robots-Tag', 'noindex' );
			$server->send_header( 'X-Content-Type-Options', 'nosniff' );
		}
		return $served;
	}

	/**
	 * GET /status — tiny, cacheable, no geo lookup.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function status( $request ) {
		if ( ! self::origin_ok( $request ) ) {
			return self::deny( 'origin', 403 );
		}
		$s   = Kuvelo_Settings::get();
		$res = new WP_REST_Response(
			array(
				'enabled' => (bool) $s['enabled'] && $s['image_id'] > 0,
				'version' => (int) $s['version'],
			)
		);
		$res->header( 'Cache-Control', 'public, max-age=300' );
		return $res;
	}

	/**
	 * Uniform negative answer.
	 *
	 * @param string $reason Reason code.
	 * @param int    $status HTTP status.
	 * @param array  $extra  Extra fields.
	 * @return WP_REST_Response
	 */
	private static function deny( $reason, $status = 200, $extra = array() ) {
		$res = new WP_REST_Response(
			array_merge(
				array(
					'show'   => false,
					'reason' => $reason,
				),
				$extra
			),
			$status
		);
		$res->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $res;
	}

	/**
	 * Search-engine, social-preview and SEO crawlers (Googlebot, Bingbot, Facebook, Semrush, Ahrefs…).
	 * They are not real visitors: no popup, no geo lookup, no DB writes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function is_bot( $request ) {
		$ua = (string) $request->get_header( 'user_agent' );
		if ( '' === $ua ) {
			return true;
		}
		$bot = (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|bingpreview|mediapartners|semrush|ahrefs/i', $ua )
			&& ! preg_match( '/cubot/i', $ua ); // "Cubot" is a phone brand.
		return (bool) apply_filters( 'kuvelo_is_bot', $bot, $ua );
	}

	/**
	 * Whether the visitor is over the rate limit (row from Kuvelo_Store::hit()).
	 *
	 * @param array|null $row   Visitor row.
	 * @param int        $limit Max requests per 10 minutes.
	 * @return bool
	 */
	private static function over_limit( $row, $limit ) {
		return $row && $row['rl_count'] > $limit;
	}

	/**
	 * How long an IP stays "done" after seeing the popup.
	 *
	 * @param array $s Settings.
	 * @return int Seconds.
	 */
	public static function ip_lock_seconds( $s ) {
		$days = (int) $s['ip_days'];
		if ( (int) $s['frequency_days'] > 0 ) {
			$days = min( $days, (int) $s['frequency_days'] );
		}
		return max( 1, $days ) * DAY_IN_SECONDS;
	}

	/**
	 * POST /seen — called by the script right after the popup was displayed.
	 * Only ever affects the caller's own IP.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function seen( $request ) {
		$s = Kuvelo_Settings::get();
		if ( ! self::origin_ok( $request ) ) {
			return self::deny( 'origin', 403 );
		}
		$res = new WP_REST_Response( array( 'ok' => true ) );
		$res->header( 'Cache-Control', 'no-store, private, max-age=0' );
		if ( ! $s['enabled'] || ! $s['per_ip'] || self::is_bot( $request ) ) {
			return $res;
		}
		$client = Kuvelo_Geo::client( $s );
		$row    = Kuvelo_Store::hit( $client['ip'] );
		if ( self::over_limit( $row, (int) $s['rate_limit'] ) ) {
			return self::deny( 'rate', 429 );
		}
		if ( '' !== $client['ip'] ) {
			Kuvelo_Store::mark_seen( $client['ip'], (int) $s['version'], time() + self::ip_lock_seconds( $s ) );
		}
		return $res;
	}

	/**
	 * Builds the public payload.
	 *
	 * @param array $s Settings.
	 * @return array|null Null if no usable image.
	 */
	public static function payload( $s ) {
		$id  = (int) $s['image_id'];
		$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		if ( ! $src || empty( $src[0] ) ) {
			return null;
		}
		$alt = '' !== $s['image_alt'] ? $s['image_alt'] : (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		$set = wp_get_attachment_image_srcset( $id, 'full' );

		return array(
			'show'     => true,
			'version'  => (int) $s['version'],
			'image'    => array(
				'url'    => esc_url_raw( $src[0] ),
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'srcset' => $set ? $set : '',
				'alt'    => sanitize_text_field( $alt ),
			),
			'link'     => $s['link_url'] ? array(
				'url'    => esc_url_raw( $s['link_url'], array( 'http', 'https' ) ),
				'newTab' => (bool) $s['link_new_tab'],
			) : null,
			'coupon'   => '' !== $s['coupon_code'] ? array(
				'code'   => $s['coupon_code'],
				'label'  => $s['coupon_label'],
				'copy'   => $s['copy_text'],
				'copied' => $s['copied_text'],
			) : null,
			'settings' => array(
				'delay'          => (int) $s['delay'],
				'opacity'        => (int) $s['overlay_opacity'],
				'maxWidth'       => (int) $s['max_width'],
				'closeOnOverlay' => (bool) $s['close_on_overlay'],
				'frequencyDays'  => (int) $s['frequency_days'],
				'closeLabel'     => $s['close_label'],
			),
		);
	}

	/**
	 * GET /popup — country check + data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function popup( $request ) {
		$s       = Kuvelo_Settings::get();
		$preview = (bool) $request->get_param( 'preview' );

		if ( $preview ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return self::deny( 'forbidden', 403 );
			}
			$geo     = Kuvelo_Geo::visitor_country( $s );
			$forced  = (string) $request->get_param( 'country' );
			$country = '' !== $forced ? $forced : $geo['country'];
			$allowed = Kuvelo_Geo::allowed( $country, $s );
			$debug   = array(
				'preview' => true,
				'country' => $country,
				'source'  => '' !== $forced ? 'forced' : $geo['source'],
				'allowed' => $allowed,
			);
			$data    = self::payload( $s );
			if ( ! $data ) {
				return self::deny( 'no-image', 200, $debug );
			}
			if ( ! $allowed ) {
				return self::deny( 'country', 200, $debug );
			}
			$res = new WP_REST_Response( array_merge( $data, $debug ) );
			$res->header( 'Cache-Control', 'no-store, private, max-age=0' );
			return $res;
		}

		if ( ! self::origin_ok( $request ) ) {
			return self::deny( 'origin', 403 );
		}
		if ( ! $s['enabled'] || ! $s['image_id'] ) {
			return self::deny( 'disabled' );
		}
		if ( self::is_bot( $request ) ) {
			return self::deny( 'bot' );
		}

		$client = Kuvelo_Geo::client( $s );
		$row    = Kuvelo_Store::hit( $client['ip'] );
		if ( self::over_limit( $row, (int) $s['rate_limit'] ) ) {
			return self::deny( 'rate', 429 );
		}

		// Once per IP: this connection already saw the current campaign.
		if ( $s['per_ip'] && $row && $row['seen_version'] >= (int) $s['version'] && $row['seen_until'] > time() ) {
			return self::deny( 'seen' );
		}

		$geo = Kuvelo_Geo::visitor_country( $s, $row );
		if ( ! Kuvelo_Geo::allowed( $geo['country'], $s ) ) {
			return self::deny( '' === $geo['country'] ? 'unknown' : 'country' );
		}

		$data = self::payload( $s );
		if ( ! $data ) {
			return self::deny( 'disabled' );
		}
		$res = new WP_REST_Response( $data );
		$res->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $res;
	}
}
