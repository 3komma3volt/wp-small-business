<?php
/**
 * Main plugin bootstrap and lifecycle handling.
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-accounts-store.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-sales-account-resolver.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-expenses-store.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-number-format.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-credit-note-number-service.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-credit-note-pdf-service.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-journal-service.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-admin.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-template-engine.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-pdf-exporter.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-euer-service.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-order-invoice-metabox.php';

class WP_Small_Business_Plugin {
	/**
	 * Registers plugin hooks.
	 */
	public function register_hooks() {
		register_activation_hook(WP_SMALL_BUSINESS_PLUGIN_FILE, array($this, 'on_activation'));
		add_action('plugins_loaded', array($this, 'load_textdomain'));
		add_action('admin_init', array($this, 'maybe_run_migrations'));

		$admin = new WP_Small_Business_Admin();
		$admin->register_hooks();
		$credit_note_numbers = new WP_Small_Business_Credit_Note_Number_Service();
		$credit_note_numbers->register_hooks();
		$credit_note_pdfs = new WP_Small_Business_Credit_Note_PDF_Service($admin, $credit_note_numbers);
		$credit_note_pdfs->register_hooks();
		$invoice_metabox = new WP_Small_Business_Order_Invoice_Metabox($admin, $credit_note_pdfs);
		$invoice_metabox->register_hooks();
	}

	/**
	 * Handles plugin activation lifecycle tasks.
	 */
	public function on_activation() {
		update_option('wp_small_business_plugin_version', WP_SMALL_BUSINESS_VERSION);
		$this->maybe_run_migrations();
	}

	/**
	 * Runs schema/data migrations needed for current plugin version.
	 */
	public function maybe_run_migrations() {
		$accounts_store = new WP_Small_Business_Accounts_Store();
		$accounts_store->maybe_migrate();
		$expenses_store = new WP_Small_Business_Expenses_Store();
		$expenses_store->maybe_migrate();
		$credit_note_numbers = new WP_Small_Business_Credit_Note_Number_Service();
		$credit_note_numbers->migrate_batch();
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
