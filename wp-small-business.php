<?php
/**
 * Plugin Name:       WP Small Business
 * Description:       Buchhaltungs-Grundplugin mit Backend-Menüstruktur für stufenweise Umsetzung.
 * Version:           0.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WP Small Business
 * Text Domain:       wp-small-business
 */

if (!defined('ABSPATH')) {
	exit;
}

define('WP_SMALL_BUSINESS_VERSION', '0.2.0');
define('WP_SMALL_BUSINESS_PLUGIN_FILE', __FILE__);
define('WP_SMALL_BUSINESS_PLUGIN_DIR', plugin_dir_path(__FILE__));

require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-plugin.php';

function wp_small_business_bootstrap() {
	$plugin = new WP_Small_Business_Plugin();
	$plugin->register_hooks();
}

wp_small_business_bootstrap();
