<?php
/**
 * Per-visitor (per-IP) storage in one small indexed table.
 *
 * One row per visitor IP (stored only as a salted hash) holds:
 * - the cached country lookup,
 * - whether this IP already saw the popup (for "once per IP"),
 * - the rate-limit counter.
 * Each API call costs at most 1 write + 1 indexed read. Expired rows are
 * removed by a daily cron job.
 *
 * @package OncePop
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visitor store.
 */
class GCP_Store {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'gcp_daily_cleanup';
	const RL_WINDOW  = 600; // Rate-limit window: 10 minutes.

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'gcp_visitors';
	}

	/**
	 * Creates/updates the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
  ip_hash char(32) NOT NULL,
  country char(2) NOT NULL DEFAULT '',
  geo_until int(10) unsigned NOT NULL DEFAULT 0,
  seen_version int(10) unsigned NOT NULL DEFAULT 0,
  seen_until int(10) unsigned NOT NULL DEFAULT 0,
  rl_start int(10) unsigned NOT NULL DEFAULT 0,
  rl_count int(10) unsigned NOT NULL DEFAULT 0,
  expires int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (ip_hash),
  KEY expires (expires)
) {$charset};";
		dbDelta( $sql );
		update_option( 'gcp_db_version', self::DB_VERSION, true );
	}

	/**
	 * Installs if the plugin was updated by uploading files (no activation hook).
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( 'gcp_db_version' ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Salted, non-reversible key for an IP.
	 *
	 * @param string $ip IP.
	 * @return string 32 hex chars.
	 */
	public static function key( $ip ) {
		return substr( hash_hmac( 'sha256', (string) $ip, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Reads a visitor row.
	 *
	 * @param string $ip IP.
	 * @return array|null
	 */
	public static function get( $ip ) {
		global $wpdb;
		if ( '' === $ip ) {
			return null;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, prepared value.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE ip_hash = %s", self::key( $ip ) ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		return array(
			'country'      => (string) $row['country'],
			'geo_until'    => (int) $row['geo_until'],
			'seen_version' => (int) $row['seen_version'],
			'seen_until'   => (int) $row['seen_until'],
			'rl_start'     => (int) $row['rl_start'],
			'rl_count'     => (int) $row['rl_count'],
		);
	}

	/**
	 * Counts one request for rate limiting (atomic) and returns the row.
	 *
	 * @param string $ip IP.
	 * @return array|null Row, or null if storage is unavailable.
	 */
	public static function hit( $ip ) {
		global $wpdb;
		if ( '' === $ip ) {
			return null;
		}
		$now   = time();
		$old   = $now - self::RL_WINDOW;
		$table = self::table();
		// Assignments run left to right: rl_count must be computed before rl_start changes.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table name (prefix + constant); all values prepared.
		$ok = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (ip_hash, rl_start, rl_count, expires) VALUES (%s, %d, 1, %d)
				ON DUPLICATE KEY UPDATE rl_count = IF(rl_start < %d, 1, rl_count + 1), rl_start = IF(rl_start < %d, %d, rl_start), expires = GREATEST(expires, %d)",
				self::key( $ip ),
				$now,
				$now + self::RL_WINDOW,
				$old,
				$old,
				$now,
				$now + self::RL_WINDOW
			)
		);
		// phpcs:enable
		return false === $ok ? null : self::get( $ip );
	}

	/**
	 * Caches a country lookup.
	 *
	 * @param string $ip      IP.
	 * @param string $country Code, or '--' for "unknown".
	 * @param int    $ttl     Seconds.
	 */
	public static function set_country( $ip, $country, $ttl ) {
		global $wpdb;
		$until = time() + (int) $ttl;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table name (prefix + constant); all values prepared.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (ip_hash, country, geo_until, expires) VALUES (%s, %s, %d, %d)
				ON DUPLICATE KEY UPDATE country = %s, geo_until = %d, expires = GREATEST(expires, %d)",
				self::key( $ip ),
				$country,
				$until,
				$until,
				$country,
				$until,
				$until
			)
		);
		// phpcs:enable
	}

	/**
	 * Remembers that this IP saw the popup.
	 *
	 * @param string $ip      IP.
	 * @param int    $version Campaign version.
	 * @param int    $until   Timestamp until which the IP is "done".
	 */
	public static function mark_seen( $ip, $version, $until ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table name (prefix + constant); all values prepared.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (ip_hash, seen_version, seen_until, expires) VALUES (%s, %d, %d, %d)
				ON DUPLICATE KEY UPDATE seen_version = %d, seen_until = %d, expires = GREATEST(expires, %d)",
				self::key( $ip ),
				$version,
				$until,
				$until,
				$version,
				$until,
				$until
			)
		);
		// phpcs:enable
	}

	/**
	 * Forget all cached countries (keeps "seen" data).
	 */
	public static function clear_geo() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, no user input.
		$wpdb->query( "UPDATE {$table} SET country = '', geo_until = 0" );
	}

	/**
	 * Daily cleanup of expired rows (uses the `expires` index).
	 */
	public static function cleanup() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, prepared value.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires < %d", time() ) );
	}

	/**
	 * Drops the table (uninstall).
	 */
	public static function drop() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
}
