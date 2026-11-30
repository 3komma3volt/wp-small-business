<?php
/**
 * Main plugin bootstrap and lifecycle handling.
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-admin.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-template-engine.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-pdf-exporter.php';

class WP_Small_Business_Plugin {
	/**
	 * Registers plugin hooks.
	 */
	public function register_hooks() {
		register_activation_hook(WP_SMALL_BUSINESS_PLUGIN_FILE, array($this, 'on_activation'));
		add_action('plugins_loaded', array($this, 'load_textdomain'));

		$admin = new WP_Small_Business_Admin();
		$admin->register_hooks();
	}

	/**
	 * Handles plugin activation lifecycle tasks.
	 */
	public function on_activation() {
		update_option('wp_small_business_plugin_version', WP_SMALL_BUSINESS_VERSION);
	}

	/**
	 * Loads plugin translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'wp-small-business',
			false,
			dirname(plugin_basename(WP_SMALL_BUSINESS_PLUGIN_FILE)) . '/languages'
		);
	}
}
