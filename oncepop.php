<?php
/**
 * Plugin Name:       OncePop – Country-Targeted Coupon Popup
 * Plugin URI:        https://github.com/endrit1606/oncepop
 * Description:       Shows an image popup (e.g. "You earned a coupon code") once per visitor, with country targeting by IP. Works on WordPress pages and on static .html pages via an embed snippet.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Endrit Zejneli
 * Author URI:        https://github.com/endrit1606
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oncepop
 *
 * @package OncePop
 *
 * Copyright (C) 2026 Endrit Zejneli
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GCP_VERSION', '1.1.0' );
define( 'GCP_FILE', __FILE__ );
define( 'GCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'GCP_URL', plugin_dir_url( __FILE__ ) );
define( 'GCP_OPTION', 'gcp_settings' );

require_once GCP_DIR . 'includes/countries.php';
require_once GCP_DIR . 'includes/class-gcp-settings.php';
require_once GCP_DIR . 'includes/class-gcp-store.php';
require_once GCP_DIR . 'includes/class-gcp-geo.php';
require_once GCP_DIR . 'includes/class-gcp-rest.php';
require_once GCP_DIR . 'includes/class-gcp-frontend.php';
require_once GCP_DIR . 'includes/class-gcp-admin.php';

/**
 * Activation: store defaults without overwriting existing settings.
 */
function gcp_activate() {
	if ( false === get_option( GCP_OPTION, false ) ) {
		add_option( GCP_OPTION, GCP_Settings::defaults(), '', false );
	}
	GCP_Store::maybe_install();
}
register_activation_hook( __FILE__, 'gcp_activate' );

/**
 * Deactivation: stop the cleanup job (data is kept until uninstall).
 */
function gcp_deactivate() {
	wp_clear_scheduled_hook( GCP_Store::CRON_HOOK );
}
register_deactivation_hook( __FILE__, 'gcp_deactivate' );

add_action( GCP_Store::CRON_HOOK, array( 'GCP_Store', 'cleanup' ) );
add_action( 'admin_init', array( 'GCP_Store', 'maybe_install' ) );
add_action( 'rest_api_init', array( 'GCP_Store', 'maybe_install' ), 5 );

add_action(
	'plugins_loaded',
	static function () {
		GCP_REST::init();
		GCP_Frontend::init();
		if ( is_admin() ) {
			GCP_Admin::init();
		}
	}
);
