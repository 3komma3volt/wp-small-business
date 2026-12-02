<?php
/**
 * Admin menu and pages for WP Small Business.
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-sales-overview.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-invoice-settings-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-accounts-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-expenses-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-euer-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-accounts-store.php';

class WP_Small_Business_Admin {
	use WP_Small_Business_Admin_Sales_Overview_Trait;
	use WP_Small_Business_Admin_Invoice_Settings_Page_Trait;
	use WP_Small_Business_Admin_Accounts_Page_Trait;
	use WP_Small_Business_Admin_Expenses_Page_Trait;
	use WP_Small_Business_Admin_Euer_Page_Trait;
	/**
	 * Settings option key for invoice configuration.
	 *
	 * @var string
	 */
	private $invoice_settings_option_key = 'wp_small_business_invoice_settings';

	/**
	 * Settings option key for invoice numbering configuration.
	 *
	 * @var string
	 */
	private $invoice_numbering_option_key = 'wp_small_business_invoice_numbering';

	/**
	 * Settings option key for accounting-relevant WooCommerce order statuses.
	 *
	 * @var string
	 */
	private $accounting_relevant_statuses_option_key = 'wp_small_business_accounting_relevant_order_statuses';

	/**
	 * Settings option key for zero-valued cancelled invoices.
	 *
	 * @var string
	 */
	private $cancelled_invoices_as_zero_option_key = 'wp_small_business_cancelled_invoices_as_zero';

	/**
	 * Settings option key for default income account for sales accounting.
	 *
	 * @var string
	 */
	private $sales_default_income_account_option_key = 'wp_small_business_sales_default_income_account_id';

	/**
	 * Option key for persisted invoice counter state.
	 *
	 * @var string
	 */
	private $invoice_counter_state_option_key = 'wp_small_business_invoice_counter_state';

	/**
	 * Order meta key for persisted invoice numbers.
	 *
	 * @var string
	 */
	private $order_invoice_number_meta_key = '_wp_small_business_invoice_number';

	/**
	 * Order meta key for persisted invoice PDF relative path.
	 *
	 * @var string
	 */
	private $order_invoice_pdf_meta_key = '_wp_small_business_invoice_pdf_path';

	/**
	 * Order meta key for invoice issue timestamp.
	 *
	 * @var string
	 */
	private $order_invoice_issued_at_meta_key = '_wp_small_business_invoice_issued_at';

	/**
	 * Order meta key for persisted invoice counter sequence value.
	 *
	 * @var string
	 */
	private $order_invoice_sequence_meta_key = '_wp_small_business_invoice_sequence';

	/**
	 * Order meta key for persisted invoice counter year reference.
	 *
	 * @var string
	 */
	private $order_invoice_counter_year_meta_key = '_wp_small_business_invoice_counter_year';

	/**
	 * Order meta key for assigned income account.
	 *
	 * @var string
	 */
	private $order_income_account_id_meta_key = '_wp_small_business_income_account_id';

	/**
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private $invoice_settings_page_hook = '';

	/**
	 * Accounts store service.
	 *
	 * @var WP_Small_Business_Accounts_Store|null
	 */
	private $accounts_store = null;

	/**
	 * Builds a consistent native select option style for an account type.
	 *
	 * @param string $account_type Account type label.
	 *
	 * @return string
	 */
	private function get_account_option_style($account_type) {
		$account_type = strtolower((string) $account_type);
		if (strpos($account_type, 'einnahme') !== false) {
			return 'color:#008a20;';
		}
		if (strpos($account_type, 'ausgabe') !== false) {
			return 'color:#b42318;';
		}
		return 'color:#000000;';
	}

	/**
	 * Placeholder submenu configuration.
	 *
	 * @var array<string, string>
	 */
	private $placeholder_pages = array(
		'wp-small-business-accounting'     => 'Kontierung & Abschreibung',
	);

	/**
	 * Registers WordPress hooks.
	 */
	public function register_hooks() {
		add_action('admin_menu', array($this, 'register_admin_menu'));
		add_action('admin_init', array($this, 'register_settings'));
		add_action('admin_init', array($this, 'handle_template_file_actions'));
		add_action('admin_init', array($this, 'handle_accounts_actions'));
		add_action('admin_init', array($this, 'handle_expenses_actions'));
		add_action('admin_init', array($this, 'handle_sales_income_account_actions'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
		if (is_admin()) {
			add_action('admin_footer', array($this, 'render_order_delete_confirmation_script'));
		}
		add_action('admin_post_wp_small_business_export_preview_pdf', array($this, 'handle_export_preview_pdf'));
		add_action('admin_post_wp_small_business_download_order_invoice', array($this, 'handle_download_order_invoice'));
		add_action('admin_post_wp_small_business_download_expense', array($this, 'handle_expense_download'));
		add_action('admin_post_wp_small_business_export_euer_pdf', array($this, 'handle_export_euer_pdf'));
		add_action('woocommerce_checkout_order_processed', array($this, 'ensure_invoice_number_for_order_id'));
	}

	/**
	 * Registers plugin menu and submenus in wp-admin.
	 */
	public function register_admin_menu() {
		$capability = 'manage_options';
		$menu_slug  = 'wp-small-business';

		add_menu_page(
			__('WP Small Business', 'wp-small-business'),
			__('WP Small Business', 'wp-small-business'),
			$capability,
			$menu_slug,
			array($this, 'render_overview_page'),
			'dashicons-calculator',
			56
		);

				add_submenu_page(
			$menu_slug,
			__('Übersicht', 'wp-small-business'),
			__('Übersicht', 'wp-small-business'),
			$capability,
			$menu_slug,
			array($this, 'render_overview_page')
		);

		add_submenu_page(
			$menu_slug,
			__('Verkäufe & Ausgangsrechnungen', 'wp-small-business'),
			__('Verkäufe & Ausgangsrechnungen', 'wp-small-business'),
			$capability,
			'wp-small-business-sales-invoices',
			array($this, 'render_sales_invoices_page')
		);

		add_submenu_page(
			$menu_slug,
			__('Kontenverwaltung', 'wp-small-business'),
			__('Kontenverwaltung', 'wp-small-business'),
			$capability,
			'wp-small-business-accounts',
			array($this, 'render_accounts_page')
		);

		add_submenu_page(
			$menu_slug,
			__('Eingangsrechnungen & Ausgaben', 'wp-small-business'),
			__('Eingangsrechnungen & Ausgaben', 'wp-small-business'),
			$capability,
			'wp-small-business-expenses',
			array($this, 'render_expenses_page')
		);

		add_submenu_page(
			$menu_slug,
			__('EÜR-Datenaufbereitung', 'wp-small-business'),
			__('EÜR-Datenaufbereitung', 'wp-small-business'),
			$capability,
			'wp-small-business-euer',
			array($this, 'render_euer_page')
		);

		foreach ($this->placeholder_pages as $slug => $menu_title) {
			add_submenu_page(
				$menu_slug,
				__($menu_title, 'wp-small-business'),
				__($menu_title, 'wp-small-business'),
				$capability,
				$slug,
				array($this, 'render_implemented_later_page')
			);
		}

		$this->invoice_settings_page_hook = (string) add_submenu_page(
			$menu_slug,
			__('PDF-Rechnungen', 'wp-small-business'),
			__('PDF-Rechnungen', 'wp-small-business'),
			$capability,
			'wp-small-business-pdf-settings',
			array($this, 'render_invoice_settings_page')
		);
	}

	/**
	 * Returns lazily created account store service.
	 *
	 * @return WP_Small_Business_Accounts_Store
	 */
	private function get_accounts_store() {
		if (!($this->accounts_store instanceof WP_Small_Business_Accounts_Store)) {
			$this->accounts_store = new WP_Small_Business_Accounts_Store();
		}

		return $this->accounts_store;
	}

	/**
	 * Registers settings for invoice and numbering configuration.
	 */
	public function register_settings() {
		register_setting(
			'wp_small_business_invoice_settings_group',
			$this->invoice_settings_option_key,
			array(
				'type'              => 'array',
				'sanitize_callback' => array($this, 'sanitize_invoice_settings'),
				'default'           => $this->get_default_invoice_settings(),
			)
		);

		register_setting(
			'wp_small_business_invoice_numbering_group',
			$this->invoice_numbering_option_key,
			array(
				'type'              => 'array',
				'sanitize_callback' => array($this, 'sanitize_invoice_numbering_settings'),
				'default'           => $this->get_default_invoice_numbering_settings(),
			)
		);

		register_setting(
			'wp_small_business_sales_settings_group',
			$this->accounting_relevant_statuses_option_key,
			array(
				'type'              => 'array',
				'sanitize_callback' => array($this, 'sanitize_accounting_relevant_statuses_settings'),
				'default'           => array(),
			)
		);

		register_setting(
			'wp_small_business_sales_settings_group',
			$this->cancelled_invoices_as_zero_option_key,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array($this, 'sanitize_cancelled_invoices_as_zero_setting'),
				'default'           => false,
			)
		);

		register_setting(
			'wp_small_business_sales_settings_group',
			$this->sales_default_income_account_option_key,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array($this, 'sanitize_sales_default_income_account_setting'),
				'default'           => $this->get_sales_default_income_account_id(),
			)
		);
	}

	/**
	 * Handles template save/create actions.
	 */
	public function handle_template_file_actions() {
		if (!is_admin()) {
			return;
		}

		$page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
		$tab  = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';

		if ($page !== 'wp-small-business-pdf-settings' || $tab !== 'templates') {
			return;
		}

		if (!isset($_POST['wp_small_business_template_action'])) {
			return;
		}

		if (!current_user_can('manage_options')) {
			return;
		}

		check_admin_referer('wp_small_business_template_action', 'wp_small_business_template_nonce');

		$action = sanitize_key((string) wp_unslash($_POST['wp_small_business_template_action']));
		if ($action === 'save_template') {
			$this->save_template_file_from_request();
			return;
		}

		if ($action === 'create_template') {
			$this->create_template_file_from_request();
		}
	}

	/**
	 * Exports current preview as PDF.
	 */
	public function handle_export_preview_pdf() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für den PDF-Export.', 'wp-small-business'));
		}

		check_admin_referer('wp_small_business_export_preview_pdf', 'wp_small_business_export_preview_pdf_nonce');

		$template = $this->get_active_invoice_template();
		if (!isset($template['content'])) {
			wp_die(esc_html__('Kein gültiges Template für den Export gefunden.', 'wp-small-business'));
		}

		$template_engine = new WP_Small_Business_Template_Engine();
		$context         = $this->build_invoice_template_context();
		$html            = $template_engine->render($template['content'], $context);
		$filename        = 'rechnungsvorschau-' . sanitize_file_name($template['id']) . '.pdf';

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		$result       = $pdf_exporter->export_html($html, $filename);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()));
		}
	}

	/**
	 * Ensures invoice number is created when a WooCommerce order is created.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public function ensure_invoice_number_for_order_id($order_id) {
		if (!function_exists('wc_get_order')) {
			return;
		}

		$order = wc_get_order(absint($order_id));
		if (!$order || !is_object($order)) {
			return;
		}

		$this->ensure_invoice_number_for_order($order);
	}

	/**
	 * Downloads existing invoice PDF or creates and downloads it once.
	 */
	public function handle_download_order_invoice() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für den Rechnungsdownload.', 'wp-small-business'));
		}

		$order_id = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;
		if ($order_id < 1) {
			$this->redirect_sales_overview_with_notice('invalid_order');
		}

		check_admin_referer('wp_small_business_download_order_invoice_' . $order_id);

		if (!function_exists('wc_get_order')) {
			$this->redirect_sales_overview_with_notice('woocommerce_missing');
		}

		$order = wc_get_order($order_id);
		if (!$order || !is_object($order) || !method_exists($order, 'get_id')) {
			$this->redirect_sales_overview_with_notice('order_missing');
		}
		if (method_exists($order, 'get_type') && (string) $order->get_type() !== 'shop_order') {
			$this->redirect_sales_overview_with_notice('invalid_order');
		}

		$invoice_number = $this->ensure_invoice_number_for_order($order);
		if ($invoice_number === '') {
			$this->redirect_sales_overview_with_notice('numbering_failed');
		}

		$stored_pdf_path = $this->get_stored_invoice_pdf_path($order);
		if ($stored_pdf_path !== '') {
			if (!is_readable($stored_pdf_path)) {
				$this->redirect_sales_overview_with_notice('invoice_file_missing');
			}

			$pdf_content = file_get_contents($stored_pdf_path);
			if (!is_string($pdf_content) || $pdf_content === '') {
				$this->redirect_sales_overview_with_notice('invoice_read_failed');
			}

			$pdf_exporter = new WP_Small_Business_PDF_Exporter();
			$pdf_exporter->send_pdf_download($pdf_content, $this->get_invoice_download_filename($order, $invoice_number));
			return;
		}

		$pdf_content = $this->create_invoice_pdf_content($order, $invoice_number);
		if (is_wp_error($pdf_content)) {
			$this->redirect_sales_overview_with_notice('invoice_create_failed');
		}

		$save_result = $this->store_invoice_pdf($order, $invoice_number, $pdf_content);
		if (is_wp_error($save_result)) {
			$this->redirect_sales_overview_with_notice('invoice_store_failed');
		}

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		$pdf_exporter->send_pdf_download($pdf_content, $this->get_invoice_download_filename($order, $invoice_number));
	}

	/**
	 * Saves an existing template as text file (custom override).
	 */
	private function save_template_file_from_request() {
		$template_id = isset($_POST['template_id']) ? sanitize_key((string) wp_unslash($_POST['template_id'])) : '';
		$name        = isset($_POST['template_name']) ? sanitize_text_field((string) wp_unslash($_POST['template_name'])) : '';
		$content     = isset($_POST['template_content']) ? (string) wp_unslash($_POST['template_content']) : '';

		$templates = $this->list_invoice_templates();
		if ($template_id === '' || !isset($templates[$template_id])) {
			$this->redirect_template_tab_with_notice('invalid_template', '');
		}

		if ($name === '') {
			$name = $templates[$template_id]['name'];
		}

		$file_content = $this->inject_template_name_header($name, $content);
		$result       = $this->write_custom_template_file($template_id, $file_content);
		if (!$result) {
			$this->redirect_template_tab_with_notice('save_failed', $template_id);
		}

		$this->redirect_template_tab_with_notice('saved', $template_id);
	}

	/**
	 * Creates a new template file from request values.
	 */
	private function create_template_file_from_request() {
		$name         = isset($_POST['new_template_name']) ? sanitize_text_field((string) wp_unslash($_POST['new_template_name'])) : '';
		$slug_raw     = isset($_POST['new_template_slug']) ? sanitize_title((string) wp_unslash($_POST['new_template_slug'])) : '';
		$source_id    = isset($_POST['new_template_source']) ? sanitize_key((string) wp_unslash($_POST['new_template_source'])) : 'default';
		$template_id  = $slug_raw !== '' ? sanitize_key($slug_raw) : sanitize_key($name);
		$templates    = $this->list_invoice_templates();

		if ($name === '' || $template_id === '') {
			$this->redirect_template_tab_with_notice('create_invalid', '');
		}

		if (isset($templates[$template_id])) {
			$this->redirect_template_tab_with_notice('create_exists', $template_id);
		}

		if (!isset($templates[$source_id])) {
			$source_id = 'default';
		}

		$source_content = isset($templates[$source_id]['content']) ? $templates[$source_id]['content'] : $this->get_default_invoice_template_markup();
		$file_content   = $this->inject_template_name_header($name, $source_content);
		$result         = $this->write_custom_template_file($template_id, $file_content);

		if (!$result) {
			$this->redirect_template_tab_with_notice('create_failed', '');
		}

		$this->redirect_template_tab_with_notice('created', $template_id);
	}

	/**
	 * Redirect helper for template tab notices.
	 *
	 * @param string $notice Notice key.
	 * @param string $template_id Template identifier.
	 */
	private function redirect_template_tab_with_notice($notice, $template_id) {
		$query = array(
			'page'   => 'wp-small-business-pdf-settings',
			'tab'    => 'templates',
			'notice' => $notice,
		);

		if ($template_id !== '') {
			$query['template'] = $template_id;
		}

		wp_safe_redirect(add_query_arg($query, admin_url('admin.php')));
		exit;
	}

	/**
	 * Sanitizes invoice settings fields.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 *
	 * @return array<string, string>
	 */
	public function sanitize_invoice_settings($input) {
		$defaults    = $this->get_default_invoice_settings();
		$template_ids = array_keys($this->list_invoice_templates());
		$output      = array();

		$output['active_template'] = isset($input['active_template']) ? sanitize_key((string) $input['active_template']) : $defaults['active_template'];
		if (!in_array($output['active_template'], $template_ids, true)) {
			$output['active_template'] = $defaults['active_template'];
		}

		$output['logo_url']    = isset($input['logo_url']) ? esc_url_raw((string) $input['logo_url']) : $defaults['logo_url'];
		$output['logo_width']  = isset($input['logo_width']) ? (string) min(max(absint($input['logo_width']), 40), 800) : $defaults['logo_width'];
		$output['logo_height'] = isset($input['logo_height']) ? (string) min(max(absint($input['logo_height']), 20), 400) : $defaults['logo_height'];
		$output['company_name']  = isset($input['company_name']) ? sanitize_text_field((string) $input['company_name']) : $defaults['company_name'];
		$output['company_lines'] = isset($input['company_lines']) ? sanitize_textarea_field((string) $input['company_lines']) : $defaults['company_lines'];
		$output['header_text'] = isset($input['header_text']) ? sanitize_textarea_field((string) $input['header_text']) : $defaults['header_text'];
		$output['footer_text'] = isset($input['footer_text']) ? sanitize_textarea_field((string) $input['footer_text']) : $defaults['footer_text'];

		return $output;
	}

	/**
	 * Sanitizes invoice numbering fields.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 *
	 * @return array<string, string>
	 */
	public function sanitize_invoice_numbering_settings($input) {
		$defaults = $this->get_default_invoice_numbering_settings();
		$current  = $this->get_invoice_numbering_settings();
		$output   = array();

		$output['number_format']      = isset($input['number_format']) ? sanitize_text_field((string) $input['number_format']) : $defaults['number_format'];
		$output['date_format']        = isset($input['date_format']) ? sanitize_text_field((string) $input['date_format']) : $defaults['date_format'];
		$output['sequence_padding']   = isset($input['sequence_padding']) ? (string) min(max(absint($input['sequence_padding']), 1), 12) : $defaults['sequence_padding'];
		$output['counter_start_value'] = isset($input['counter_start_value']) ? (string) max(1, absint($input['counter_start_value'])) : $defaults['counter_start_value'];
		$output['reset_yearly']       = isset($input['reset_yearly']) ? '1' : '0';

		if ($output['number_format'] === '') {
			$output['number_format'] = $defaults['number_format'];
		}

		if ($output['date_format'] === '') {
			$output['date_format'] = $defaults['date_format'];
		}

		if ($this->is_invoice_counter_activated()) {
			$output['counter_start_value'] = isset($current['counter_start_value']) ? (string) max(1, absint($current['counter_start_value'])) : $defaults['counter_start_value'];
			if (isset($input['counter_start_value']) && (string) $input['counter_start_value'] !== $output['counter_start_value']) {
				add_settings_error(
					$this->invoice_numbering_option_key,
					'counter_start_locked',
					__('Der Startwert ist bereits aktiviert und kann nicht mehr geändert werden.', 'wp-small-business'),
					'error'
				);
			}
		}

		if ($output['reset_yearly'] === '1' && !$this->numbering_format_supports_yearly_reset($output)) {
			$output['reset_yearly'] = isset($current['reset_yearly']) ? (string) $current['reset_yearly'] : '0';
			add_settings_error(
				$this->invoice_numbering_option_key,
				'counter_reset_requires_year',
				__('Jahresneustart nicht gespeichert: Ergänzen Sie eine Jahreskennzeichnung ({YYYY}, {YY} oder {DATE} mit Jahr) im Rechnungsnummernformat.', 'wp-small-business'),
				'error'
			);
		}

		return $output;
	}

	/**
	 * Sanitizes accounting-relevant order status settings.
	 *
	 * @param mixed $input Submitted status list.
	 *
	 * @return array<int, string>
	 */
	public function sanitize_accounting_relevant_statuses_settings($input) {
		if (!function_exists('wc_get_order_statuses')) {
			return array();
		}

		$available_statuses = array_keys(wc_get_order_statuses());
		$raw_values         = is_array($input) ? $input : array();
		$sanitized          = array();

		foreach ($raw_values as $value) {
			$status = sanitize_key((string) $value);
			if (in_array($status, $available_statuses, true) && !in_array($status, $sanitized, true)) {
				$sanitized[] = $status;
			}
		}

		return array_values($sanitized);
	}

	/**
	 * Sanitizes the cancelled-invoice zero-balance setting.
	 *
	 * @param mixed $input Submitted checkbox value.
	 *
	 * @return bool
	 */
	public function sanitize_cancelled_invoices_as_zero_setting($input): bool {
		return filter_var($input, FILTER_VALIDATE_BOOLEAN);
	}

	/**
	 * Sanitizes the default income account setting for sales accounting.
	 *
	 * @param mixed $input Submitted account ID.
	 *
	 * @return int
	 */
	public function sanitize_sales_default_income_account_setting($input): int {
		$account_id = absint($input);
		if ($account_id < 1) {
			return 0;
		}

		$account = $this->get_accounts_store()->get_account_by_id($account_id);
		if (!is_array($account) || (int) $account['is_active'] !== 1) {
			return 0;
		}

		return $this->is_income_account_type((string) $account['account_type']) ? $account_id : 0;
	}

	/**
	 * Enqueues admin assets on invoice settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin_assets($hook_suffix) {
		if ($hook_suffix !== $this->invoice_settings_page_hook) {
			return;
		}

		wp_enqueue_media();

		$asset_base_url      = plugin_dir_url(WP_SMALL_BUSINESS_PLUGIN_FILE) . 'assets/';
		$invoice_settings    = $this->get_invoice_settings();
		$numbering_settings  = $this->get_invoice_numbering_settings();
		$templates           = $this->list_invoice_templates();
		$serialized_templates = array();

		foreach ($templates as $template_id => $template) {
			$serialized_templates[$template_id] = array(
				'name'    => $template['name'],
				'content' => $template['content'],
			);
		}

		wp_enqueue_style(
			'wp-small-business-admin-invoice-settings',
			$asset_base_url . 'css/admin-invoice-settings.css',
			array(),
			WP_SMALL_BUSINESS_VERSION
		);

		wp_enqueue_script(
			'wp-small-business-admin-invoice-settings',
			$asset_base_url . 'js/admin-invoice-settings.js',
			array(),
			WP_SMALL_BUSINESS_VERSION,
			true
		);

		wp_localize_script(
			'wp-small-business-admin-invoice-settings',
			'wpSmallBusinessInvoicePreview',
			array(
				'baseSettings'      => $this->get_invoice_preview_settings(),
				'storeProfile'      => $this->get_woocommerce_store_profile(),
				'previewData'       => $this->get_invoice_preview_data(),
				'templates'         => $serialized_templates,
				'activeTemplateId'  => $invoice_settings['active_template'],
				'numbering'         => $numbering_settings,
				'numberingSequence' => max(1, (int) $numbering_settings['counter_start_value']),
				'i18n'              => array(
					'invoice'             => __('Rechnung', 'wp-small-business'),
					'date'                => __('Datum', 'wp-small-business'),
					'billTo'              => __('Rechnung an', 'wp-small-business'),
					'item'                => __('Position', 'wp-small-business'),
					'qty'                 => __('Menge', 'wp-small-business'),
					'unitPrice'           => __('Einzelpreis', 'wp-small-business'),
					'total'               => __('Gesamt', 'wp-small-business'),
					'previewSourceOrder'  => __('Vorschau basiert auf letztem WooCommerce-Verkauf.', 'wp-small-business'),
					'previewSourceSample' => __('Vorschau basiert auf Beispieldaten (kein Verkauf gefunden).', 'wp-small-business'),
					'selectLogo'          => __('Logo auswählen', 'wp-small-business'),
					'useLogo'             => __('Dieses Logo verwenden', 'wp-small-business'),
				),
			)
		);
	}

	/**
	 * Returns settings merged with defaults.
	 *
	 * @return array<string, string>
	 */
	private function get_invoice_settings() {
		$saved = get_option($this->invoice_settings_option_key, array());
		if (!is_array($saved)) {
			$saved = array();
		}

		return wp_parse_args($saved, $this->get_default_invoice_settings());
	}

	/**
	 * Returns numbering settings merged with defaults.
	 *
	 * @return array<string, string>
	 */
	private function get_invoice_numbering_settings() {
		$saved = get_option($this->invoice_numbering_option_key, array());
		if (!is_array($saved)) {
			$saved = array();
		}

		return wp_parse_args($saved, $this->get_default_invoice_numbering_settings());
	}

	/**
	 * Returns accounting-relevant order statuses.
	 *
	 * Uses defaults only while the option has never been saved.
	 *
	 * @return array<int, string>
	 */
	public function get_accounting_relevant_statuses(): array {
		$available_statuses = $this->get_available_order_statuses();
		$saved              = get_option($this->accounting_relevant_statuses_option_key, false);

		if ($saved === false) {
			$defaults = array('wc-completed', 'wc-processing');
			return array_values(array_intersect($defaults, array_keys($available_statuses)));
		}

		if (!is_array($saved)) {
			return array();
		}

		$valid = array();
		foreach ($saved as $status) {
			$status = sanitize_key((string) $status);
			if (isset($available_statuses[$status]) && !in_array($status, $valid, true)) {
				$valid[] = $status;
			}
		}

		return $valid;
	}

	/**
	 * Returns whether an order is accounting-relevant by status configuration.
	 *
	 * @param WC_Order|object $order WooCommerce order object.
	 *
	 * @return bool
	 */
	public function is_order_accounting_relevant($order): bool {
		if (!is_object($order) || !method_exists($order, 'get_status')) {
			return false;
		}

		$status_slug = sanitize_key((string) $order->get_status());
		if ($status_slug === '') {
			return false;
		}

		$status_with_prefix = 'wc-' . $status_slug;
		$relevant_statuses  = $this->get_accounting_relevant_statuses();

		return in_array($status_with_prefix, $relevant_statuses, true);
	}

	/**
	 * Returns available WooCommerce order statuses.
	 *
	 * @return array<string, string>
	 */
	public function get_available_order_statuses(): array {
		if (!function_exists('wc_get_order_statuses')) {
			return array();
		}

		$statuses = wc_get_order_statuses();
		return is_array($statuses) ? $statuses : array();
	}

	/**
	 * Returns whether cancelled invoices are to be shown as zero in accounting.
	 *
	 * @return bool
	 */
	public function should_cancelled_invoices_be_zero(): bool {
		return (bool) get_option($this->cancelled_invoices_as_zero_option_key, false);
	}

	/**
	 * Returns the configured default income account ID for sales accounting.
	 *
	 * @return int
	 */
	public function get_sales_default_income_account_id(): int {
		$stored = absint(get_option($this->sales_default_income_account_option_key, 0));
		if ($stored > 0) {
			$account = $this->get_accounts_store()->get_account_by_id($stored);
			if (is_array($account) && (int) $account['is_active'] === 1 && $this->is_income_account_type((string) $account['account_type'])) {
				return $stored;
			}
		}

		foreach ($this->get_accounts_store()->get_accounts_for_select(true) as $account) {
			if ($this->is_income_account_type((string) $account['account_type'])) {
				return (int) $account['id'];
			}
		}

		return 0;
	}

	/**
	 * Returns active accounts that can be used as income default account.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_sales_income_account_candidates(): array {
		$candidates = array();
		foreach ($this->get_accounts_store()->get_accounts_for_select(true) as $account) {
			if ($this->is_income_account_type((string) $account['account_type'])) {
				$candidates[] = $account;
			}
		}

		return $candidates;
	}

	/**
	 * Validates a selected income account ID for sales assignment.
	 *
	 * @param int $account_id Account ID to validate.
	 *
	 * @return int
	 */
	public function validate_sales_income_account_selection($account_id): int {
		$account_id = absint($account_id);
		if ($account_id < 1) {
			return 0;
		}

		foreach ($this->get_sales_income_account_candidates() as $candidate) {
			if ((int) $candidate['id'] === $account_id) {
				return $account_id;
			}
		}

		return 0;
	}

	/**
	 * Returns whether an account type belongs to income accounts.
	 *
	 * @param string $account_type Account type label.
	 *
	 * @return bool
	 */
	private function is_income_account_type($account_type): bool {
		return strpos(strtolower((string) $account_type), 'einnahme') !== false;
	}

	/**
	 * Returns whether an order has the WooCommerce cancelled status.
	 *
	 * @param WC_Order|object $order WooCommerce order object.
	 *
	 * @return bool
	 */
	public function is_order_cancelled($order): bool {
		if (!is_object($order) || !method_exists($order, 'get_status')) {
			return false;
		}

		return sanitize_key((string) $order->get_status()) === 'cancelled';
	}

	/**
	 * Returns default invoice settings.
	 *
	 * @return array<string, string>
	 */
	private function get_default_invoice_settings() {
		$store_profile = $this->get_woocommerce_store_profile();

		return array(
			'active_template' => 'default',
			'logo_url'        => '',
			'logo_width'      => '180',
			'logo_height'     => '72',
			'company_name'    => $store_profile['name'],
			'company_lines'   => $store_profile['lines_text'],
			'header_text'     => __('Vielen Dank für Ihren Einkauf!', 'wp-small-business'),
			'footer_text'     => __('Zahlbar innerhalb von 14 Tagen ohne Abzug.', 'wp-small-business'),
		);
	}

	/**
	 * Returns default numbering settings.
	 *
	 * @return array<string, string>
	 */
	private function get_default_invoice_numbering_settings() {
		return array(
			'number_format'      => 'RE-{YYYY}-{MM}-{SEQ}',
			'date_format'        => 'Ymd',
			'sequence_padding'   => '6',
			'counter_start_value'=> '1',
			'reset_yearly'       => '0',
		);
	}

	/**
	 * Returns built-in + custom templates.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function list_invoice_templates() {
		$templates = array();

		$plugin_templates = $this->read_templates_from_dir($this->get_plugin_templates_dir(), 'plugin');
		foreach ($plugin_templates as $template_id => $template) {
			$templates[$template_id] = $template;
		}

		$custom_templates = $this->read_templates_from_dir($this->get_custom_templates_dir(), 'custom');
		foreach ($custom_templates as $template_id => $template) {
			$templates[$template_id] = $template;
		}

		if (empty($templates)) {
			$templates['default'] = array(
				'id'      => 'default',
				'name'    => __('Standard A4', 'wp-small-business'),
				'content' => $this->get_default_invoice_template_markup(),
				'source'  => 'runtime',
				'path'    => '',
			);
		}

		return $templates;
	}

	/**
	 * Reads templates from directory.
	 *
	 * @param string $directory Directory path.
	 * @param string $source Source label.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function read_templates_from_dir($directory, $source) {
		$templates = array();
		if (!is_dir($directory)) {
			return $templates;
		}

		$files = glob(trailingslashit($directory) . '*.html');
		if (!is_array($files)) {
			return $templates;
		}

		foreach ($files as $file_path) {
			$content = file_get_contents($file_path);
			if ($content === false) {
				continue;
			}

			$template_id = sanitize_key(pathinfo($file_path, PATHINFO_FILENAME));
			if ($template_id === '') {
				continue;
			}

			$templates[$template_id] = array(
				'id'      => $template_id,
				'name'    => $this->extract_template_name((string) $content, $template_id),
				'content' => (string) $content,
				'source'  => $source,
				'path'    => $file_path,
			);
		}

		return $templates;
	}

	/**
	 * Gets plugin templates directory.
	 *
	 * @return string
	 */
	private function get_plugin_templates_dir() {
		return WP_SMALL_BUSINESS_PLUGIN_DIR . 'templates/invoices/';
	}

	/**
	 * Gets custom templates directory.
	 *
	 * @return string
	 */
	private function get_custom_templates_dir() {
		$upload_dir = wp_upload_dir();
		if (!isset($upload_dir['basedir'])) {
			return WP_SMALL_BUSINESS_PLUGIN_DIR . 'templates/custom/';
		}

		return trailingslashit($upload_dir['basedir']) . 'wp-small-business/templates/invoices/';
	}

	/**
	 * Ensures custom template directory exists.
	 *
	 * @return bool
	 */
	private function ensure_custom_templates_dir() {
		$dir = $this->get_custom_templates_dir();
		if (is_dir($dir)) {
			return true;
		}

		return (bool) wp_mkdir_p($dir);
	}

	/**
	 * Writes custom template file.
	 *
	 * @param string $template_id Template identifier.
	 * @param string $content Template content.
	 *
	 * @return bool
	 */
	private function write_custom_template_file($template_id, $content) {
		if (!$this->ensure_custom_templates_dir()) {
			return false;
		}

		$file = trailingslashit($this->get_custom_templates_dir()) . $template_id . '.html';
		return file_put_contents($file, $content) !== false;
	}

	/**
	 * Extracts template display name from content.
	 *
	 * @param string $content Template content.
	 * @param string $fallback_id Fallback id.
	 *
	 * @return string
	 */
	private function extract_template_name($content, $fallback_id) {
		if (preg_match('/<!--\s*Template Name:\s*(.+?)\s*-->/i', $content, $matches) === 1) {
			return sanitize_text_field($matches[1]);
		}

		return ucwords(str_replace(array('-', '_'), ' ', $fallback_id));
	}

	/**
	 * Injects/updates template name header.
	 *
	 * @param string $name Display name.
	 * @param string $content Template content.
	 *
	 * @return string
	 */
	private function inject_template_name_header($name, $content) {
		$header = '<!-- Template Name: ' . $name . ' -->';
		if (preg_match('/<!--\s*Template Name:\s*.+?\s*-->/i', $content) === 1) {
			return (string) preg_replace('/<!--\s*Template Name:\s*.+?\s*-->/i', $header, $content, 1);
		}

		return $header . "\n" . ltrim($content);
	}

	/**
	 * Returns default template markup.
	 *
	 * @return string
	 */
	private function get_default_invoice_template_markup() {
		$file = $this->get_plugin_templates_dir() . 'default.html';
		if (is_readable($file)) {
			$content = file_get_contents($file);
			if ($content !== false) {
				return (string) $content;
			}
		}

		return '<!-- Template Name: Standard A4 -->
<div class="page">
	<h1>{{invoice_label}} {{invoice_number}}</h1>
</div>';
	}

	/**
	 * Returns store profile from WooCommerce settings.
	 *
	 * @return array<string, mixed>
	 */
	private function get_woocommerce_store_profile() {
		$name = trim((string) get_option('blogname', ''));
		if ($name === '') {
			$name = __('Ihr Unternehmen', 'wp-small-business');
		}

		$address_1 = trim((string) get_option('woocommerce_store_address', ''));
		$address_2 = trim((string) get_option('woocommerce_store_address_2', ''));
		$postcode  = trim((string) get_option('woocommerce_store_postcode', ''));
		$city      = trim((string) get_option('woocommerce_store_city', ''));

		$lines = array_filter(
			array(
				$address_1,
				$address_2,
				trim($postcode . ' ' . $city),
			)
		);

		if (empty($lines)) {
			$lines = array(__('Bitte WooCommerce-Store-Adresse pflegen', 'wp-small-business'));
		}

		return array(
			'name'       => $name,
			'lines'      => array_values($lines),
			'lines_text' => implode("\n", $lines),
		);
	}

	/**
	 * Builds live preview settings payload.
	 *
	 * @return array<string, string>
	 */
	private function get_invoice_preview_settings() {
		$settings = $this->get_invoice_settings();

		return array(
			'logo_url'      => $settings['logo_url'],
			'logo_width'    => $settings['logo_width'],
			'logo_height'   => $settings['logo_height'],
			'header_text'   => $settings['header_text'],
			'footer_text'   => $settings['footer_text'],
			'company_name'  => $settings['company_name'],
			'company_lines' => $settings['company_lines'],
		);
	}

	/**
	 * Creates preview data from latest WooCommerce order or fallback sample data.
	 *
	 * @return array<string, mixed>
	 */
	private function get_invoice_preview_data() {
		$numbering = $this->get_invoice_numbering_settings();
		$sequence  = max(1, (int) $numbering['counter_start_value']);
		$sample    = array(
			'source'         => 'sample',
			'invoice_number' => $this->generate_invoice_number($numbering, $sequence),
			'date'           => wp_date(get_option('date_format')),
			'customer_name'  => 'Max Mustermann',
			'customer_lines' => array('Musterweg 12', '10115 Berlin'),
			'items'          => array(
				array(
					'name'       => 'Beispielprodukt A',
					'qty'        => '1',
					'unit_price' => '49,00 â‚¬',
					'total'      => '49,00 â‚¬',
				),
				array(
					'name'       => 'Beispielprodukt B',
					'qty'        => '2',
					'unit_price' => '15,00 â‚¬',
					'total'      => '30,00 â‚¬',
				),
			),
			'grand_total'    => '79,00 â‚¬',
		);

		if (!function_exists('wc_get_orders')) {
			return $sample;
		}

		$orders = wc_get_orders(
			array(
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
				'type'    => 'shop_order',
			)
		);

		if (empty($orders)) {
			return $sample;
		}

		$order = $orders[0];
		if (!is_object($order) || !method_exists($order, 'get_items') || !method_exists($order, 'get_id')) {
			return $sample;
		}

		$items = array();
		foreach ($order->get_items() as $item) {
			if (!is_object($item) || !method_exists($item, 'get_name')) {
				continue;
			}

			$line_subtotal = method_exists($item, 'get_subtotal') ? (float) $item->get_subtotal() : 0;
			$quantity      = method_exists($item, 'get_quantity') ? (float) $item->get_quantity() : 0;
			$unit_price    = $quantity > 0 ? $line_subtotal / $quantity : 0;

			$items[] = array(
				'name'       => $item->get_name(),
				'qty'        => (string) (method_exists($item, 'get_quantity') ? $item->get_quantity() : '1'),
				'unit_price' => $this->format_price($unit_price),
				'total'      => $this->format_price(method_exists($item, 'get_total') ? (float) $item->get_total() : $line_subtotal),
			);
		}

		if (empty($items)) {
			return $sample;
		}

		$customer_name = method_exists($order, 'get_formatted_billing_full_name')
			? trim((string) $order->get_formatted_billing_full_name())
			: '';
		if ($customer_name === '') {
			$billing_first_name = method_exists($order, 'get_billing_first_name') ? (string) $order->get_billing_first_name() : '';
			$billing_last_name  = method_exists($order, 'get_billing_last_name') ? (string) $order->get_billing_last_name() : '';
			$customer_name      = trim($billing_first_name . ' ' . $billing_last_name);
		}
		if ($customer_name === '') {
			$customer_name = __('Kunde/Kundin', 'wp-small-business');
		}

		$customer_lines = $this->build_customer_address_lines(
			method_exists($order, 'get_billing_address_1') ? trim((string) $order->get_billing_address_1()) : '',
			method_exists($order, 'get_billing_address_2') ? trim((string) $order->get_billing_address_2()) : '',
			method_exists($order, 'get_billing_postcode') ? trim((string) $order->get_billing_postcode()) : '',
			method_exists($order, 'get_billing_city') ? trim((string) $order->get_billing_city()) : '',
			method_exists($order, 'get_billing_country') ? trim((string) $order->get_billing_country()) : ''
		);

		$order_date = method_exists($order, 'get_date_created') ? $order->get_date_created() : null;
		$timestamp  = is_object($order_date) && method_exists($order_date, 'getTimestamp') ? (int) $order_date->getTimestamp() : time();

		return array(
			'source'         => 'woocommerce',
			'invoice_number' => $this->generate_invoice_number($numbering, $sequence, $timestamp),
			'date'           => wp_date(get_option('date_format'), $timestamp),
			'customer_name'  => $customer_name,
			'customer_lines' => empty($customer_lines) ? $sample['customer_lines'] : array_values($customer_lines),
			'items'          => $items,
			'grand_total'    => $this->format_price(method_exists($order, 'get_total') ? (float) $order->get_total() : 0),
		);
	}

	/**
	 * Builds template context used by browser preview and PDF export.
	 *
	 * @return array<string, mixed>
	 */
	private function build_invoice_template_context() {
		$settings    = $this->get_invoice_preview_settings();
		$preview     = $this->get_invoice_preview_data();
		$source_hint = $preview['source'] === 'woocommerce'
			? __('Vorschau basiert auf letztem WooCommerce-Verkauf.', 'wp-small-business')
			: __('Vorschau basiert auf Beispieldaten (kein Verkauf gefunden).', 'wp-small-business');

		return array(
			'company_name'       => (string) $settings['company_name'],
			'company_lines_html' => $this->lines_to_html((string) $settings['company_lines']),
			'logo_url'           => (string) $settings['logo_url'],
			'logo_width'         => (int) $settings['logo_width'],
			'logo_height'        => (int) $settings['logo_height'],
			'has_logo'           => !empty($settings['logo_url']),
			'invoice_label'      => __('Rechnung', 'wp-small-business'),
			'date_label'         => __('Datum', 'wp-small-business'),
			'bill_to_label'      => __('Rechnung an', 'wp-small-business'),
			'item_label'         => __('Position', 'wp-small-business'),
			'qty_label'          => __('Menge', 'wp-small-business'),
			'unit_price_label'   => __('Einzelpreis', 'wp-small-business'),
			'total_label'        => __('Gesamt', 'wp-small-business'),
			'invoice_number'     => (string) $preview['invoice_number'],
			'date'               => (string) $preview['date'],
			'customer_name'      => (string) $preview['customer_name'],
			'customer_lines_html'=> $this->customer_lines_to_html_from_array($preview['customer_lines']),
			'header_text_html'   => nl2br(esc_html((string) $settings['header_text'])),
			'footer_text_html'   => nl2br(esc_html((string) $settings['footer_text'])),
			'items'              => is_array($preview['items']) ? $preview['items'] : array(),
			'grand_total'        => (string) $preview['grand_total'],
			'preview_source_hint'=> $source_hint,
		);
	}

	/**
	 * Builds normalized customer address lines from WooCommerce billing fields.
	 *
	 * @param string $address_1 Primary billing address line.
	 * @param string $address_2 Secondary billing address line.
	 * @param string $postcode  Billing post code.
	 * @param string $city      Billing city.
	 * @param string $country   Billing country.
	 *
	 * @return array<int, string>
	 */
	private function build_customer_address_lines($address_1, $address_2, $postcode, $city, $country) {
		$address_1 = trim((string) $address_1);
		$address_2 = trim((string) $address_2);
		$postcode  = trim((string) $postcode);
		$city      = trim((string) $city);
		$country   = trim((string) $country);

		$house_number_pattern = '/^\d+\s*[a-zA-Z]?(?:\s*[\/-]\s*\d+\s*[a-zA-Z]?)?$/u';
		$street_with_number_pattern = '/\d+\s*[a-zA-Z]?(?:\s*[\/-]\s*\d+\s*[a-zA-Z]?)?\s*$/u';

		if ($address_1 !== '' && $address_2 !== '' && preg_match($house_number_pattern, $address_2) && !preg_match($street_with_number_pattern, $address_1)) {
			$address_1 = trim($address_1 . ' ' . $address_2);
			$address_2 = '';
		}

		$postal_city = trim($postcode . ' ' . $city);
		$lines       = array(
			$address_1,
			$address_2,
			$postal_city,
			$country,
		);

		$filtered = array();
		foreach ($lines as $line) {
			$line = trim((string) $line);
			if ($line !== '') {
				$filtered[] = $line;
			}
		}

		return $filtered;
	}

	/**
	 * Converts plain multiline text into escaped <br>-joined HTML.
	 *
	 * @param string $text Input text.
	 *
	 * @return string
	 */
	private function lines_to_html($text) {
		$lines = preg_split('/\r\n|\r|\n/', (string) $text);
		if (!is_array($lines)) {
			$lines = array((string) $text);
		}

		return $this->lines_to_html_from_array($lines);
	}

	/**
	 * Converts line array into escaped HTML block.
	 *
	 * @param mixed $lines Lines.
	 *
	 * @return string
	 */
	private function lines_to_html_from_array($lines) {
		if (!is_array($lines)) {
			$lines = array((string) $lines);
		}

		$filtered = array();
		foreach ($lines as $line) {
			$line = trim((string) $line);
			if ($line !== '') {
				$escaped_line = esc_html($line);
				$escaped_line = preg_replace('/\s+(\d+[a-zA-Z]?(?:\s*[\/-]\s*\d+[a-zA-Z]?)?)$/u', '&nbsp;$1', $escaped_line);
				$filtered[]   = is_string($escaped_line) ? $escaped_line : esc_html($line);
			}
		}

		return implode('<br>', $filtered);
	}

	/**
	 * Converts customer address lines into escaped HTML with stricter no-wrap handling.
	 *
	 * @param mixed $lines Customer address lines.
	 *
	 * @return string
	 */
	private function customer_lines_to_html_from_array($lines) {
		if (!is_array($lines)) {
			$lines = array((string) $lines);
		}

		$filtered = array();
		foreach ($lines as $line) {
			$line = trim((string) $line);
			if ($line !== '') {
				$filtered[] = '<div style="white-space:nowrap;">' . $this->format_customer_address_line($line) . '</div>';
			}
		}

		return implode('', $filtered);
	}

	/**
	 * Formats a customer address line so street+number and ZIP+city do not break.
	 *
	 * @param string $line Customer address line.
	 *
	 * @return string
	 */
	private function format_customer_address_line($line) {
		$line = preg_replace('/\s+/u', ' ', trim((string) $line));
		if (!is_string($line) || $line === '') {
			return '';
		}

		$escaped_line = esc_html($line);
		$escaped_line = preg_replace('/^((?:[A-Za-z]{1,3}\s*-\s*)?\d{4,6})\s+(.+)$/u', '$1&nbsp;$2', $escaped_line);
		$escaped_line = is_string($escaped_line) ? $escaped_line : esc_html($line);
		$escaped_line = preg_replace('/\s+(\d+\s*[a-zA-Z]?(?:\s*[\/-]\s*\d+\s*[a-zA-Z]?)?)(?=,|\s*$)/u', '&nbsp;$1', $escaped_line);

		return is_string($escaped_line) ? $escaped_line : esc_html($line);
	}

	/**
	 * Formats invoice number from configurable placeholders.
	 *
	 * @param array<string, string> $settings Numbering settings.
	 * @param int $sequence Sequence number.
	 * @param int|null $timestamp Optional timestamp.
	 *
	 * @return string
	 */
	private function generate_invoice_number($settings, $sequence, $timestamp = null) {
		$timestamp = $timestamp ? (int) $timestamp : time();
		$padding   = isset($settings['sequence_padding']) ? max(1, (int) $settings['sequence_padding']) : 6;
		$format    = isset($settings['number_format']) && $settings['number_format'] !== '' ? $settings['number_format'] : 'RE-{YYYY}-{MM}-{SEQ}';
		$date_fmt  = isset($settings['date_format']) && $settings['date_format'] !== '' ? $settings['date_format'] : 'Ymd';

		$replacements = array(
			'{DATE}' => wp_date($date_fmt, $timestamp),
			'{YYYY}' => wp_date('Y', $timestamp),
			'{YY}'   => wp_date('y', $timestamp),
			'{MM}'   => wp_date('m', $timestamp),
			'{DD}'   => wp_date('d', $timestamp),
			'{SEQ}'  => str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT),
		);

		return strtr($format, $replacements);
	}

	/**
	 * Formats a numeric value as amount for invoice preview.
	 *
	 * @param float $amount Amount.
	 *
	 * @return string
	 */
	private function format_price($amount) {
		if (function_exists('wc_price')) {
			$formatted = wp_strip_all_tags((string) wc_price($amount));
			$formatted = html_entity_decode($formatted, ENT_QUOTES | ENT_HTML5, get_bloginfo('charset'));
			$formatted = str_replace("\xc2\xa0", ' ', $formatted);
			$formatted = preg_replace('/\s+/', ' ', $formatted);
			return trim((string) $formatted);
		}

		return number_format_i18n($amount, 2) . ' â‚¬';
	}

	/**
	 * Resolves active invoice template from current settings.
	 *
	 * @return array<string, string>
	 */
	private function get_active_invoice_template() {
		$invoice_settings = $this->get_invoice_settings();
		$templates        = $this->list_invoice_templates();
		$template_id      = isset($invoice_settings['active_template']) ? $invoice_settings['active_template'] : 'default';

		if (!isset($templates[$template_id])) {
			$template_keys = array_keys($templates);
			$template_id   = isset($template_keys[0]) ? $template_keys[0] : 'default';
		}

		if (!isset($templates[$template_id])) {
			return array(
				'id'      => 'default',
				'content' => '',
			);
		}

		return $templates[$template_id];
	}

	/**
	 * Ensures a persisted invoice number exists for an order.
	 *
	 * @param WC_Order|object $order WooCommerce order object.
	 *
	 * @return string
	 */
	private function ensure_invoice_number_for_order($order) {
		if (!is_object($order) || !method_exists($order, 'get_id')) {
			return '';
		}

		$invoice_number = trim((string) $order->get_meta($this->order_invoice_number_meta_key, true));
		if ($invoice_number !== '') {
			return $invoice_number;
		}

		$assignment = $this->assign_invoice_number($order);
		if (is_wp_error($assignment) || !is_array($assignment)) {
			return '';
		}

		$order->update_meta_data($this->order_invoice_number_meta_key, (string) $assignment['invoice_number']);
		$order->update_meta_data($this->order_invoice_issued_at_meta_key, (string) $assignment['issued_at']);
		$order->update_meta_data($this->order_invoice_sequence_meta_key, (string) $assignment['sequence']);
		$order->update_meta_data($this->order_invoice_counter_year_meta_key, (string) $assignment['counter_year']);
		$order->save();

		return (string) $assignment['invoice_number'];
	}

	/**
	 * Atomically assigns next invoice number based on plugin counter state.
	 *
	 * @param WC_Order|object $order WooCommerce order object.
	 *
	 * @return array{invoice_number: string, sequence: int, issued_at: int, counter_year: int}|WP_Error
	 */
	private function assign_invoice_number($order) {
		global $wpdb;

		if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'prepare')) {
			return new WP_Error('invoice_counter_db_missing', __('Datenbankzugriff für den Rechnungszähler ist nicht verfügbar.', 'wp-small-business'));
		}

		$issued_at = current_time('timestamp');
		if ($issued_at < 1) {
			$issued_at = time();
		}

		$lock_name = sprintf('%s:%s:%d', (string) $wpdb->prefix, $this->invoice_counter_state_option_key, get_current_blog_id());
		$lock_acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock_name, 10)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ($lock_acquired !== 1) {
			return new WP_Error('invoice_counter_lock_timeout', __('Rechnungsnummer konnte nicht atomar vergeben werden. Bitte erneut versuchen.', 'wp-small-business'));
		}

		try {
			$numbering_settings = $this->get_invoice_numbering_settings();
			if (!empty($numbering_settings['reset_yearly']) && !$this->numbering_format_supports_yearly_reset($numbering_settings)) {
				return new WP_Error('invoice_counter_year_format_missing', __('Jahresneustart erfordert eine Jahreskennzeichnung im Rechnungsnummernformat.', 'wp-small-business'));
			}

			$state              = $this->get_invoice_counter_state();
			$counter_year       = (int) wp_date('Y', $issued_at);
			$start_value        = max(1, (int) $numbering_settings['counter_start_value']);
			$initial_start      = isset($state['initial_start_value']) ? max(1, (int) $state['initial_start_value']) : $start_value;

			$next_sequence = isset($state['next_sequence']) ? max(1, (int) $state['next_sequence']) : $initial_start;
			if (!empty($numbering_settings['reset_yearly']) && isset($state['counter_year']) && (int) $state['counter_year'] !== $counter_year) {
				$next_sequence = $initial_start;
			}

			$attempts = 0;
			$max_attempts = 1000;
			$invoice_number = '';
			while ($attempts < $max_attempts) {
				$attempts++;
				$candidate = trim($this->generate_invoice_number($numbering_settings, $next_sequence, $issued_at));
				if ($candidate !== '' && !$this->invoice_number_exists($candidate)) {
					$invoice_number = $candidate;
					break;
				}
				$next_sequence++;
			}

			if ($invoice_number === '') {
				return new WP_Error('invoice_counter_exhausted', __('Keine eindeutige Rechnungsnummer konnte vergeben werden.', 'wp-small-business'));
			}

			$state['activated']           = '1';
			$state['initial_start_value'] = (string) $initial_start;
			$state['next_sequence']       = (string) ($next_sequence + 1);
			$state['counter_year']        = (string) $counter_year;
			$state['updated_at']          = (string) $issued_at;
			if (!isset($state['activated_at']) || (int) $state['activated_at'] < 1) {
				$state['activated_at'] = (string) $issued_at;
			}

			$updated = update_option($this->invoice_counter_state_option_key, $state, false);
			if ($updated === false) {
				return new WP_Error('invoice_counter_persist_failed', __('Rechnungszähler konnte nicht gespeichert werden.', 'wp-small-business'));
			}

			return array(
				'invoice_number' => $invoice_number,
				'sequence'       => $next_sequence,
				'issued_at'      => $issued_at,
				'counter_year'   => $counter_year,
			);
		} finally {
			$wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Returns normalized invoice counter state from option storage.
	 *
	 * @return array<string, string>
	 */
	private function get_invoice_counter_state() {
		$state = get_option($this->invoice_counter_state_option_key, array());
		if (!is_array($state)) {
			$state = array();
		}

		return array(
			'activated'           => isset($state['activated']) ? (string) $state['activated'] : '0',
			'initial_start_value' => isset($state['initial_start_value']) ? (string) $state['initial_start_value'] : '',
			'next_sequence'       => isset($state['next_sequence']) ? (string) $state['next_sequence'] : '',
			'counter_year'        => isset($state['counter_year']) ? (string) $state['counter_year'] : '',
			'activated_at'        => isset($state['activated_at']) ? (string) $state['activated_at'] : '',
			'updated_at'          => isset($state['updated_at']) ? (string) $state['updated_at'] : '',
		);
	}

	/**
	 * Checks whether invoice counter is already activated/used.
	 *
	 * @return bool
	 */
	private function is_invoice_counter_activated() {
		$state = $this->get_invoice_counter_state();
		return isset($state['activated']) && $state['activated'] === '1';
	}

	/**
	 * Checks whether generated invoice number already exists.
	 *
	 * @param string $invoice_number Candidate invoice number.
	 *
	 * @return bool
	 */
	private function invoice_number_exists($invoice_number) {
		if (!function_exists('wc_get_orders')) {
			return false;
		}

		$matches = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'ids',
				'type'       => 'shop_order',
				'meta_key'   => $this->order_invoice_number_meta_key,
				'meta_value' => $invoice_number,
			)
		);

		return is_array($matches) && !empty($matches);
	}

	/**
	 * Checks whether numbering format contains a year discriminator.
	 *
	 * @param array<string, string> $settings Numbering settings.
	 *
	 * @return bool
	 */
	private function numbering_format_supports_yearly_reset($settings) {
		$format = isset($settings['number_format']) ? (string) $settings['number_format'] : '';
		$date_format = isset($settings['date_format']) ? (string) $settings['date_format'] : '';

		if (strpos($format, '{YYYY}') !== false || strpos($format, '{YY}') !== false) {
			return true;
		}

		return strpos($format, '{DATE}') !== false && (strpos($date_format, 'Y') !== false || strpos($date_format, 'y') !== false);
	}

	/**
	 * Returns stored invoice PDF file path for an order.
	 *
	 * @param WC_Order|object $order WooCommerce order object.
	 *
	 * @return string
	 */
	private function get_stored_invoice_pdf_path($order) {
		if (!is_object($order) || !method_exists($order, 'get_meta')) {
			return '';
		}

		$relative_path = trim((string) $order->get_meta($this->order_invoice_pdf_meta_key, true));
		if ($relative_path === '') {
			return '';
		}

		$relative_path = ltrim(wp_normalize_path($relative_path), '/');
		if ($relative_path === '' || strpos($relative_path, '..') !== false) {
			return '';
		}

		$base_dir = wp_normalize_path(trailingslashit($this->get_invoice_storage_dir()));
		$full     = wp_normalize_path($base_dir . $relative_path);
		if (strpos($full, $base_dir) !== 0) {
			return '';
		}

		return $full;
	}

	/**
	 * Generates PDF content for a WooCommerce order.
	 *
	 * @param WC_Order|object $order          WooCommerce order object.
	 * @param string          $invoice_number Persisted invoice number.
	 *
	 * @return string|WP_Error
	 */
	private function create_invoice_pdf_content($order, $invoice_number) {
		$template = $this->get_active_invoice_template();
		if (!isset($template['content']) || trim((string) $template['content']) === '') {
			return new WP_Error('invoice_template_missing', __('Kein gÃ¼ltiges Rechnungstemplate gefunden.', 'wp-small-business'));
		}

		$context = $this->build_invoice_context_for_order($order, $invoice_number);
		if (is_wp_error($context)) {
			return $context;
		}

		$template_engine = new WP_Small_Business_Template_Engine();
		$html            = $template_engine->render($template['content'], $context);

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		return $pdf_exporter->render_html($html);
	}

	/**
	 * Stores generated invoice PDF for repeat-safe downloads.
	 *
	 * @param WC_Order|object $order          WooCommerce order object.
	 * @param string          $invoice_number Persisted invoice number.
	 * @param string          $pdf_content    PDF binary content.
	 *
	 * @return true|WP_Error
	 */
	private function store_invoice_pdf($order, $invoice_number, $pdf_content) {
		if (!$this->ensure_invoice_storage_dir()) {
			return new WP_Error('invoice_storage_unavailable', __('Sicherer Rechnungs-Speicherordner konnte nicht erstellt werden.', 'wp-small-business'));
		}

		$order_id  = (int) $order->get_id();
		$hash_part = function_exists('wp_hash') ? substr((string) wp_hash($invoice_number . '|' . $order_id), 0, 12) : substr(md5($invoice_number . '|' . $order_id), 0, 12); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_md5
		$filename  = sprintf('invoice-%1$d-%2$s.pdf', $order_id, $hash_part);
		$full_path = trailingslashit($this->get_invoice_storage_dir()) . $filename;

		if (file_put_contents($full_path, $pdf_content) === false) {
			return new WP_Error('invoice_storage_failed', __('Rechnungs-PDF konnte nicht gespeichert werden.', 'wp-small-business'));
		}

		$order->update_meta_data($this->order_invoice_pdf_meta_key, $filename);
		$order->save();

		return true;
	}

	/**
	 * Builds invoice template context from order data.
	 *
	 * @param WC_Order|object $order          WooCommerce order object.
	 * @param string          $invoice_number Persisted invoice number.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function build_invoice_context_for_order($order, $invoice_number) {
		if (!is_object($order) || !method_exists($order, 'get_items')) {
			return new WP_Error('invoice_order_invalid', __('Bestellung konnte nicht fÃ¼r die Rechnung verarbeitet werden.', 'wp-small-business'));
		}

		$settings      = $this->get_invoice_preview_settings();
		$issued_at     = (int) $order->get_meta($this->order_invoice_issued_at_meta_key, true);
		$order_date    = method_exists($order, 'get_date_created') ? $order->get_date_created() : null;
		$timestamp     = $issued_at > 0 ? $issued_at : (is_object($order_date) && method_exists($order_date, 'getTimestamp') ? (int) $order_date->getTimestamp() : time());
		$customer_name = method_exists($order, 'get_formatted_billing_full_name')
			? trim((string) $order->get_formatted_billing_full_name())
			: '';
		if ($customer_name === '') {
			$billing_first_name = method_exists($order, 'get_billing_first_name') ? (string) $order->get_billing_first_name() : '';
			$billing_last_name  = method_exists($order, 'get_billing_last_name') ? (string) $order->get_billing_last_name() : '';
			$customer_name      = trim($billing_first_name . ' ' . $billing_last_name);
		}
		if ($customer_name === '') {
			$customer_name = __('Kunde/Kundin', 'wp-small-business');
		}

		$customer_lines = $this->build_customer_address_lines(
			method_exists($order, 'get_billing_address_1') ? trim((string) $order->get_billing_address_1()) : '',
			method_exists($order, 'get_billing_address_2') ? trim((string) $order->get_billing_address_2()) : '',
			method_exists($order, 'get_billing_postcode') ? trim((string) $order->get_billing_postcode()) : '',
			method_exists($order, 'get_billing_city') ? trim((string) $order->get_billing_city()) : '',
			method_exists($order, 'get_billing_country') ? trim((string) $order->get_billing_country()) : ''
		);

		$items = array();
		foreach ($order->get_items() as $item) {
			if (!is_object($item) || !method_exists($item, 'get_name')) {
				continue;
			}

			$line_subtotal = method_exists($item, 'get_subtotal') ? (float) $item->get_subtotal() : 0;
			$quantity      = method_exists($item, 'get_quantity') ? (float) $item->get_quantity() : 0;
			$unit_price    = $quantity > 0 ? $line_subtotal / $quantity : 0;

			$items[] = array(
				'name'       => $item->get_name(),
				'qty'        => (string) (method_exists($item, 'get_quantity') ? $item->get_quantity() : '1'),
				'unit_price' => $this->format_price($unit_price),
				'total'      => $this->format_price(method_exists($item, 'get_total') ? (float) $item->get_total() : $line_subtotal),
			);
		}

		if (empty($items)) {
			return new WP_Error('invoice_items_missing', __('Die Bestellung enthÃ¤lt keine abrechenbaren Positionen.', 'wp-small-business'));
		}

		return array(
			'company_name'        => (string) $settings['company_name'],
			'company_lines_html'  => $this->lines_to_html((string) $settings['company_lines']),
			'logo_url'            => (string) $settings['logo_url'],
			'logo_width'          => (int) $settings['logo_width'],
			'logo_height'         => (int) $settings['logo_height'],
			'has_logo'            => !empty($settings['logo_url']),
			'invoice_label'       => __('Rechnung', 'wp-small-business'),
			'date_label'          => __('Datum', 'wp-small-business'),
			'bill_to_label'       => __('Rechnung an', 'wp-small-business'),
			'item_label'          => __('Position', 'wp-small-business'),
			'qty_label'           => __('Menge', 'wp-small-business'),
			'unit_price_label'    => __('Einzelpreis', 'wp-small-business'),
			'total_label'         => __('Gesamt', 'wp-small-business'),
			'invoice_number'      => (string) $invoice_number,
			'date'                => wp_date(get_option('date_format'), $timestamp),
			'customer_name'       => $customer_name,
			'customer_lines_html' => $this->customer_lines_to_html_from_array(empty($customer_lines) ? array(__('Keine Adresse hinterlegt', 'wp-small-business')) : array_values($customer_lines)),
			'header_text_html'    => nl2br(esc_html((string) $settings['header_text'])),
			'footer_text_html'    => nl2br(esc_html((string) $settings['footer_text'])),
			'items'               => $items,
			'grand_total'         => $this->format_price(method_exists($order, 'get_total') ? (float) $order->get_total() : 0),
			'preview_source_hint' => '',
		);
	}

	/**
	 * Returns secure invoice storage directory path.
	 *
	 * @return string
	 */
	private function get_invoice_storage_dir() {
		$upload_dir = wp_upload_dir();
		if (!isset($upload_dir['basedir'])) {
			return WP_SMALL_BUSINESS_PLUGIN_DIR . 'storage/invoices/';
		}

		return trailingslashit($upload_dir['basedir']) . 'wp-small-business/private/invoices/';
	}

	/**
	 * Ensures secure invoice storage directory and access guards exist.
	 *
	 * @return bool
	 */
	private function ensure_invoice_storage_dir() {
		$dir = $this->get_invoice_storage_dir();
		if (!is_dir($dir) && !wp_mkdir_p($dir)) {
			return false;
		}

		$index_file = trailingslashit($dir) . 'index.php';
		if (!file_exists($index_file)) {
			file_put_contents($index_file, "<?php\n// Silence is golden.\n");
		}

		$htaccess = trailingslashit($dir) . '.htaccess';
		if (!file_exists($htaccess)) {
			file_put_contents($htaccess, "Deny from all\n");
		}

		$web_config = trailingslashit($dir) . 'web.config';
		if (!file_exists($web_config)) {
			file_put_contents($web_config, "<configuration>\n  <system.webServer>\n    <authorization>\n      <deny users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n");
		}

		return true;
	}

	/**
	 * Returns filename for PDF download header.
	 *
	 * @param WC_Order|object $order          WooCommerce order object.
	 * @param string          $invoice_number Persisted invoice number.
	 *
	 * @return string
	 */
	private function get_invoice_download_filename($order, $invoice_number) {
		$order_number = method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id();
		return sprintf(
			'%1$s-%2$s.pdf',
			sanitize_file_name($invoice_number),
			sanitize_file_name($order_number)
		);
	}

	/**
	 * Prints delete/trash confirmation for WooCommerce orders in wp-admin.
	 */
	public function render_order_delete_confirmation_script() {
		if (!is_admin() || !$this->is_woocommerce_order_admin_screen()) {
			return;
		}

		$warning_text = apply_filters(
			'wp_small_business_order_delete_confirm_text',
			__('Sicherheitsabfrage: Soll diese WooCommerce-Bestellung wirklich in den Papierkorb verschoben oder endgültig gelöscht werden? Fehlende Rechnungen sorgen für Lücken in den Rechnungsnummern, dies stellt ein buchhalterisches Problem dar. Rechnungen sollten daher nur storniert anstatt gelöscht zu werden!', 'wp-small-business')
		);
		?>
		<script type="text/javascript">
			jQuery(function ($) {
				var warningText = <?php echo wp_json_encode((string) $warning_text); ?>;

				$(document).on('click', '.row-actions .trash a, .row-actions .delete a, a.submitdelete', function (e) {
					if (window.confirm(warningText)) {
						return true;
					}

					e.preventDefault();
					return false;
				});

				$(document).on('click', '#doaction, #doaction2', function (e) {
					var isTopButton = $(this).is('#doaction');
					var selector = isTopButton ? '#bulk-action-selector-top' : '#bulk-action-selector-bottom';
					var action = $(selector).val();

					if (action !== 'trash' && action !== 'delete') {
						return true;
					}

					if (window.confirm(warningText)) {
						return true;
					}

					e.preventDefault();
					return false;
				});
			});
		</script>
		<?php
	}

	/**
	 * Checks if current screen is a WooCommerce order screen.
	 *
	 * @return bool
	 */
	private function is_woocommerce_order_admin_screen() {
		$screen = get_current_screen();
		if (!is_object($screen) || !isset($screen->id)) {
			return false;
		}

		$screen_id = (string) $screen->id;

		return in_array(
			$screen_id,
			array(
				'edit-shop_order',
				'shop_order',
				'woocommerce_page_wc-orders',
			),
			true
		);
	}

	/**
	 * Renders plugin overview page.
	 */
	public function render_overview_page() {
		?>
		<div class="wrap">
			<h1><?php echo esc_html__('WP Small Business', 'wp-small-business'); ?></h1>
			<p><?php echo esc_html__('Grundgerüst aktiviert. Die Menüstruktur für die schrittweise Entwicklung ist angelegt.', 'wp-small-business'); ?></p>
			<p><?php echo esc_html__('Weitere Funktionen werden gemäß freigegebenen Anforderungen sukzessive umgesetzt.', 'wp-small-business'); ?></p>
		</div>
		<?php
	}

	/**
	 * Renders placeholder page for features planned in later phases.
	 */
	public function render_implemented_later_page() {
		$page_slug  = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
		$page_title = isset($this->placeholder_pages[$page_slug]) ? $this->placeholder_pages[$page_slug] : __('Implemented Later', 'wp-small-business');

		?>
		<div class="wrap">
			<h1><?php echo esc_html($page_title); ?></h1>
			<p><?php echo esc_html__('Dieser MenÃ¼punkt ist fÃ¼r eine spÃ¤tere Umsetzungsphase vorgesehen.', 'wp-small-business'); ?></p>
			<p><?php echo esc_html__('Es wurden noch keine fachlichen Funktionen fÃ¼r diesen Bereich freigegeben.', 'wp-small-business'); ?></p>
			<p><strong><?php echo esc_html__('Status:', 'wp-small-business'); ?></strong> <?php echo esc_html__('Implemented Later', 'wp-small-business'); ?></p>
		</div>
		<?php
	}
}
