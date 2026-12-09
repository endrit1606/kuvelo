<?php
/**
 * Plugin Name:       Kuvelo – Country-Targeted Coupon Popup
 * Plugin URI:        https://github.com/endrit1606/kuvelo
 * Description:       Shows an image popup (e.g. "You earned a coupon code") once per visitor, with country targeting by IP. Works on WordPress pages and on static .html pages via an embed snippet.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Endrit Zejneli
 * Author URI:        https://github.com/endrit1606
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kuvelo
 *
 * @package Kuvelo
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

define( 'KUVELO_VERSION', '1.2.0' );
define( 'KUVELO_FILE', __FILE__ );
define( 'KUVELO_DIR', plugin_dir_path( __FILE__ ) );
define( 'KUVELO_URL', plugin_dir_url( __FILE__ ) );
define( 'KUVELO_OPTION', 'kuvelo_settings' );

require_once KUVELO_DIR . 'includes/countries.php';
require_once KUVELO_DIR . 'includes/class-kuvelo-settings.php';
require_once KUVELO_DIR . 'includes/class-kuvelo-store.php';
require_once KUVELO_DIR . 'includes/class-kuvelo-geo.php';
require_once KUVELO_DIR . 'includes/class-kuvelo-rest.php';
require_once KUVELO_DIR . 'includes/class-kuvelo-frontend.php';
require_once KUVELO_DIR . 'includes/class-kuvelo-admin.php';

/**
 * Activation: store defaults without overwriting existing settings.
 */
function kuvelo_activate() {
	if ( false === get_option( KUVELO_OPTION, false ) ) {
		add_option( KUVELO_OPTION, Kuvelo_Settings::defaults(), '', false );
	}
	Kuvelo_Store::maybe_install();
}
register_activation_hook( __FILE__, 'kuvelo_activate' );

/**
 * Deactivation: stop the cleanup job (data is kept until uninstall).
 */
function kuvelo_deactivate() {
	wp_clear_scheduled_hook( Kuvelo_Store::CRON_HOOK );
}
register_deactivation_hook( __FILE__, 'kuvelo_deactivate' );

add_action( Kuvelo_Store::CRON_HOOK, array( 'Kuvelo_Store', 'cleanup' ) );
add_action( 'admin_init', array( 'Kuvelo_Store', 'maybe_install' ) );
add_action( 'rest_api_init', array( 'Kuvelo_Store', 'maybe_install' ), 5 );

add_action(
	'plugins_loaded',
	static function () {
		Kuvelo_REST::init();
		Kuvelo_Frontend::init();
		if ( is_admin() ) {
			Kuvelo_Admin::init();
		}
	}
);
