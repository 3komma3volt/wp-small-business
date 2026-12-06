<?php
/**
 * Admin menu and pages for WP Small Business.
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-sales-overview.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-sales-settings-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-invoice-settings-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-accounts-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-expenses-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-euer-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/admin/trait-wp-small-business-admin-journal-page.php';
require_once WP_SMALL_BUSINESS_PLUGIN_DIR . 'includes/class-wp-small-business-accounts-store.php';

class WP_Small_Business_Admin {
	use WP_Small_Business_Admin_Sales_Overview_Trait;
	use WP_Small_Business_Admin_Sales_Settings_Page_Trait;
	use WP_Small_Business_Admin_Invoice_Settings_Page_Trait;
	use WP_Small_Business_Admin_Accounts_Page_Trait;
	use WP_Small_Business_Admin_Expenses_Page_Trait;
	use WP_Small_Business_Admin_Euer_Page_Trait;
	use WP_Small_Business_Admin_Journal_Page_Trait;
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
	 * Settings option key for default income account for sales accounting.
	 *
	 * @var string
	 */
	private $sales_default_income_account_option_key = 'wp_small_business_sales_default_income_account_id';

	/**
	 * Settings option key for the net GWG threshold.
	 *
	 * @var string
	 */
	private $gwg_threshold_option_key = 'wp_small_business_gwg_threshold_net';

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
	 * One invoice PDF generation result per order and request.
	 *
	 * @var array<string, string|WP_Error>
	 */
	private static $invoice_pdf_generation_attempts = array();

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
		add_action('admin_post_wp_small_business_render_preview_pdf', array($this, 'handle_render_preview_pdf'));
		add_action('admin_post_wp_small_business_download_order_invoice', array($this, 'handle_download_order_invoice'));
		add_action('admin_post_wp_small_business_download_expense', array($this, 'handle_expense_download'));
		add_action('admin_post_wp_small_business_download_expenses_archive', array($this, 'handle_expenses_archive_download'));
		add_action('admin_post_wp_small_business_export_euer_pdf', array($this, 'handle_export_euer_pdf'));
		add_action('woocommerce_checkout_order_processed', array($this, 'ensure_invoice_number_for_order_id'));
		add_filter('woocommerce_email_attachments', array($this, 'filter_woocommerce_email_attachments'), 10, 3);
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
			array($this, 'render_journal_page'),
			'dashicons-calculator',
			56
		);

		add_submenu_page(
			$menu_slug,
			__('Journal', 'wp-small-business'),
			__('Journal', 'wp-small-business'),
			$capability,
			$menu_slug,
			array($this, 'render_journal_page')
		);

		add_submenu_page(
			$menu_slug,
			__('EÜR-Export', 'wp-small-business'),
			__('EÜR-Export', 'wp-small-business'),
			$capability,
			'wp-small-business-euer-export',
			array($this, 'render_euer_export_page')
		);

		add_submenu_page(
			$menu_slug,
			__('Ausgangsrechnungen', 'wp-small-business'),
			__('Ausgangsrechnungen', 'wp-small-business'),
			$capability,
			'wp-small-business-sales-invoices',
			array($this, 'render_sales_invoices_page')
		);

		add_submenu_page(
			$menu_slug,
			__('Eingangsrechnungen', 'wp-small-business'),
			__('Eingangsrechnungen', 'wp-small-business'),
			$capability,
			'wp-small-business-expenses',
			array($this, 'render_expenses_page')
		);

		$this->invoice_settings_page_hook = (string) add_submenu_page(
			$menu_slug,
			__('Einstellungen', 'wp-small-business'),
			__('Einstellungen', 'wp-small-business'),
			$capability,
			'wp-small-business-settings',
			array($this, 'render_settings_page')
		);

		add_submenu_page(
			null,
			__('Legacy Journal', 'wp-small-business'),
			__('Legacy Journal', 'wp-small-business'),
			$capability,
			'wp-small-business-journal',
			array($this, 'render_legacy_journal_redirect')
		);

		add_submenu_page(
			null,
			__('Legacy PDF-Rechnungen', 'wp-small-business'),
			__('Legacy PDF-Rechnungen', 'wp-small-business'),
			$capability,
			'wp-small-business-pdf-settings',
			array($this, 'render_legacy_pdf_settings_redirect')
		);

		add_submenu_page(
			null,
			__('Legacy Kontenverwaltung', 'wp-small-business'),
			__('Legacy Kontenverwaltung', 'wp-small-business'),
			$capability,
			'wp-small-business-accounts',
			array($this, 'render_legacy_accounts_redirect')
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
			$this->sales_default_income_account_option_key,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array($this, 'sanitize_sales_default_income_account_setting'),
				'default'           => $this->get_sales_default_income_account_id(),
			)
		);

		register_setting(
			'wp_small_business_depreciation_settings_group',
			$this->gwg_threshold_option_key,
			array(
				'type'              => 'number',
				'sanitize_callback' => array($this, 'sanitize_gwg_threshold_setting'),
				'default'           => 800,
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
		$settings_tab = isset($_GET['settings_tab']) ? sanitize_key(wp_unslash($_GET['settings_tab'])) : '';
		$pdf_tab = isset($_GET['pdf_tab']) ? sanitize_key(wp_unslash($_GET['pdf_tab'])) : '';

		$is_legacy_pdf_templates = ($page === 'wp-small-business-pdf-settings' && $tab === 'templates');
		$is_nested_pdf_templates = ($page === 'wp-small-business-settings' && $settings_tab === 'pdf' && $pdf_tab === 'templates');
		if (!$is_legacy_pdf_templates && !$is_nested_pdf_templates) {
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

		$template['content'] = $this->normalize_invoice_template_markup((string) $template['content']);
		$template_engine = new WP_Small_Business_Template_Engine();
		$context         = $this->build_invoice_template_context();
		$html            = $template_engine->render($template['content'], $context);
		$html            = $this->normalize_invoice_layout_html($html);
		$filename        = 'rechnungsvorschau-' . sanitize_file_name($template['id']) . '.pdf';

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		$result       = $pdf_exporter->export_html($html, $filename);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()));
		}
	}

	/**
	 * Renders current preview as inline PDF for iframe preview.
	 */
	public function handle_render_preview_pdf() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für die PDF-Vorschau.', 'wp-small-business'));
		}

		check_admin_referer('wp_small_business_preview_pdf', 'wp_small_business_preview_pdf_nonce');

		$template_content = isset($_POST['template_content']) ? (string) wp_unslash($_POST['template_content']) : '';
		$template_content = trim($template_content);
		if ($template_content === '') {
			$template = $this->get_active_invoice_template();
			if (!isset($template['content']) || trim((string) $template['content']) === '') {
				wp_die(esc_html__('Kein gültiges Template für die Vorschau gefunden.', 'wp-small-business'));
			}
			$template_content = (string) $template['content'];
		}

		$preview_settings = $this->get_invoice_preview_settings();
		if (isset($_POST['logo_url'])) {
			$preview_settings['logo_url'] = esc_url_raw((string) wp_unslash($_POST['logo_url']));
		}
		if (isset($_POST['logo_width'])) {
			$preview_settings['logo_width'] = (string) min(max(absint(wp_unslash($_POST['logo_width'])), 40), 800);
		}
		if (isset($_POST['logo_height'])) {
			$preview_settings['logo_height'] = (string) min(max(absint(wp_unslash($_POST['logo_height'])), 20), 400);
		}
		if (isset($_POST['company_name'])) {
			$preview_settings['company_name'] = sanitize_text_field((string) wp_unslash($_POST['company_name']));
		}
		if (isset($_POST['company_lines'])) {
			$preview_settings['company_lines'] = sanitize_textarea_field((string) wp_unslash($_POST['company_lines']));
		}
		if (isset($_POST['header_text'])) {
			$preview_settings['header_text'] = sanitize_textarea_field((string) wp_unslash($_POST['header_text']));
		}
		if (isset($_POST['footer_text'])) {
			$preview_settings['footer_text'] = sanitize_textarea_field((string) wp_unslash($_POST['footer_text']));
		}
		if (isset($_POST['invoice_title'])) {
			$preview_settings['invoice_title'] = sanitize_text_field((string) wp_unslash($_POST['invoice_title']));
		}

		$template_content = $this->normalize_invoice_template_markup($template_content);
		$template_engine  = new WP_Small_Business_Template_Engine();
		$context         = $this->build_invoice_template_context($preview_settings);
		$html            = $template_engine->render($template_content, $context);
		$html            = $this->normalize_invoice_layout_html($html);

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		$pdf_content  = $pdf_exporter->render_html($html);
		if (is_wp_error($pdf_content)) {
			wp_die(esc_html($pdf_content->get_error_message()));
		}

		nocache_headers();
		header('Content-Type: application/pdf');
		header('Content-Disposition: inline; filename="rechnungsvorschau.pdf"');
		header('Content-Length: ' . strlen($pdf_content));
		header('Content-Transfer-Encoding: binary');
		header('X-Content-Type-Options: nosniff');
		echo $pdf_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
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

		$pdf_path = $this->get_or_create_invoice_pdf_path($order);
		if (is_wp_error($pdf_path)) {
			$this->log_invoice_download_error($order, $pdf_path);
			$this->redirect_sales_overview_with_notice(
				$pdf_path->get_error_code() === 'invoice_number_unavailable'
					? 'numbering_failed'
					: 'invoice_create_failed',
				(string) $pdf_path->get_error_code()
			);
		}

		$refreshed_details = $this->get_order_invoice_pdf_details($order);
		$download_result = (new WP_Small_Business_PDF_Exporter())->send_pdf_file(
			(string) $pdf_path,
			$this->get_invoice_download_filename($order, (string) $refreshed_details['number'])
		);
		if (is_wp_error($download_result)) {
			$this->log_invoice_download_error($order, $download_result);
			$this->redirect_sales_overview_with_notice('invoice_read_failed', (string) $download_result->get_error_code());
		}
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
			'page'         => 'wp-small-business-settings',
			'settings_tab' => 'pdf',
			'pdf_tab'      => 'templates',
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
		$current     = $this->get_invoice_settings();
		$defaults    = $this->get_default_invoice_settings();
		$template_ids = array_keys($this->list_invoice_templates());
		$output      = array();

		$output['active_template'] = isset($input['active_template']) ? sanitize_key((string) $input['active_template']) : $current['active_template'];
		if (!in_array($output['active_template'], $template_ids, true)) {
			$output['active_template'] = in_array($current['active_template'], $template_ids, true) ? $current['active_template'] : $defaults['active_template'];
		}

		$output['logo_url']    = isset($input['logo_url']) ? esc_url_raw((string) $input['logo_url']) : $current['logo_url'];
		$output['logo_width']  = isset($input['logo_width']) ? (string) min(max(absint($input['logo_width']), 40), 800) : $current['logo_width'];
		$output['logo_height'] = isset($input['logo_height']) ? (string) min(max(absint($input['logo_height']), 20), 400) : $current['logo_height'];
		$output['company_name']  = isset($input['company_name']) ? sanitize_text_field((string) $input['company_name']) : $current['company_name'];
		$output['company_lines'] = isset($input['company_lines']) ? sanitize_textarea_field((string) $input['company_lines']) : $current['company_lines'];
		foreach (array('bank_account_name', 'bank_name', 'iban', 'bic', 'account_number', 'sort_code') as $field) {
			$output[$field] = isset($input[$field]) ? sanitize_text_field((string) $input[$field]) : $current[$field];
		}
		$output['header_text'] = isset($input['header_text']) ? sanitize_textarea_field((string) $input['header_text']) : $current['header_text'];
		$output['footer_text'] = isset($input['footer_text']) ? sanitize_textarea_field((string) $input['footer_text']) : $current['footer_text'];
		$output['invoice_title'] = isset($input['invoice_title']) ? sanitize_text_field((string) $input['invoice_title']) : $current['invoice_title'];
		$output['credit_note_title'] = isset($input['credit_note_title']) ? sanitize_text_field((string) $input['credit_note_title']) : $current['credit_note_title'];
		$output['attach_invoice_to_processing_email'] = isset($input['attach_invoice_to_processing_email'])
			? ((string) $input['attach_invoice_to_processing_email'] === '1' ? '1' : '0')
			: $current['attach_invoice_to_processing_email'];
		$output['attach_credit_note_to_refund_email'] = isset($input['attach_credit_note_to_refund_email'])
			? ((string) $input['attach_credit_note_to_refund_email'] === '1' ? '1' : '0')
			: $current['attach_credit_note_to_refund_email'];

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
		$output['credit_note_number_format'] = isset($input['credit_note_number_format']) ? sanitize_text_field((string) $input['credit_note_number_format']) : $defaults['credit_note_number_format'];
		$output['date_format']        = isset($input['date_format']) ? sanitize_text_field((string) $input['date_format']) : $defaults['date_format'];
		$output['sequence_padding']   = isset($input['sequence_padding']) ? (string) min(max(absint($input['sequence_padding']), 1), 12) : $defaults['sequence_padding'];
		$output['credit_note_sequence_padding'] = isset($input['credit_note_sequence_padding']) ? (string) min(max(absint($input['credit_note_sequence_padding']), 1), 12) : $defaults['credit_note_sequence_padding'];
		$output['counter_start_value'] = isset($input['counter_start_value']) ? (string) max(1, absint($input['counter_start_value'])) : $defaults['counter_start_value'];
		$output['reset_yearly']       = isset($input['reset_yearly']) ? '1' : '0';

		if ($output['number_format'] === '') {
			$output['number_format'] = $defaults['number_format'];
		}
		if ($output['credit_note_number_format'] === '') {
			$output['credit_note_number_format'] = $defaults['credit_note_number_format'];
		}

		if ($output['date_format'] === '') {
			$output['date_format'] = $defaults['date_format'];
		}

		if ($this->is_invoice_counter_activated() || $this->is_credit_note_counter_activated()) {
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

		if ($output['reset_yearly'] === '1' && (
			!$this->numbering_format_supports_yearly_reset($output)
			|| !WP_Small_Business_Number_Format::supports_yearly_reset($output, 'credit_note_number_format')
		)) {
			$output['reset_yearly'] = isset($current['reset_yearly']) ? (string) $current['reset_yearly'] : '0';
			add_settings_error(
				$this->invoice_numbering_option_key,
				'counter_reset_requires_year',
				__('Jahresneustart nicht gespeichert: Ergänzen Sie eine Jahreskennzeichnung ({YYYY}, {YY} oder {DATE} mit Jahr) im Rechnungs- und Stornonummernformat.', 'wp-small-business'),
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
	 * Sanitizes the net GWG threshold.
	 *
	 * @param mixed $input Submitted threshold.
	 *
	 * @return float
	 */
	public function sanitize_gwg_threshold_setting($input): float {
		$raw = trim((string) $input);
		$raw = str_replace(',', '.', $raw);
		if (!is_numeric($raw)) {
			add_settings_error(
				$this->gwg_threshold_option_key,
				'gwg_threshold_invalid',
				__('Bitte einen gültigen GWG-Wert angeben.', 'wp-small-business'),
				'error'
			);
			return (float) $this->get_gwg_threshold_net();
		}

		$value = (float) $raw;
		if ($value < 0) {
			add_settings_error(
				$this->gwg_threshold_option_key,
				'gwg_threshold_negative',
				__('Die GWG-Grenze darf nicht negativ sein.', 'wp-small-business'),
				'error'
			);
			return (float) $this->get_gwg_threshold_net();
		}

		return round($value, 2);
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
		$page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
		if ($page !== 'wp-small-business-settings') {
			return;
		}

		$asset_base_url = plugin_dir_url(WP_SMALL_BUSINESS_PLUGIN_FILE) . 'assets/';
		$settings_tab = isset($_GET['settings_tab']) ? sanitize_key(wp_unslash($_GET['settings_tab'])) : 'company';

		if ($settings_tab === 'company') {
			wp_enqueue_script(
				'wp-small-business-admin-iban-check',
				$asset_base_url . 'js/admin-iban-check.js',
				array(),
				WP_SMALL_BUSINESS_VERSION,
				true
			);
			wp_localize_script(
				'wp-small-business-admin-iban-check',
				'wpsbIban',
				array(
					'valid'   => __('✔ IBAN gültig', 'wp-small-business'),
					'invalid' => __('✖ Ungültige IBAN (Prüfsumme/Format fehlerhaft)', 'wp-small-business'),
				)
			);
			return;
		}

		if (!in_array($settings_tab, array('pdf', 'numbering'), true)) {
			return;
		}

		wp_enqueue_media();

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
				'previewPdf'        => array(
					'endpoint' => admin_url('admin-post.php'),
					'action'   => 'wp_small_business_render_preview_pdf',
					'nonce'    => wp_create_nonce('wp_small_business_preview_pdf'),
				),
				'previewLogoPlaceholder' => $this->get_preview_logo_placeholder_data_uri(),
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
										'shipping'            => __('Versandkosten', 'wp-small-business'),
					'previewSourceOrder'  => __('Vorschau basiert auf der zuletzt erstellten Rechnung.', 'wp-small-business'),
					'previewSourceSample' => __('Vorschau basiert auf Beispieldaten (keine passende Rechnung gefunden).', 'wp-small-business'),
					'previewPdfError'     => __('PDF-Vorschau konnte nicht geladen werden.', 'wp-small-business'),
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
	 * Formats dates shown in invoice and credit-note documents.
	 *
	 * @param int|null $timestamp Unix timestamp.
	 *
	 * @return string
	 */
	public function format_invoice_document_date($timestamp = null) {
		$numbering   = $this->get_invoice_numbering_settings();
		$date_format = trim((string) $numbering['date_format']);

		if ($date_format === '') {
			$date_format = trim((string) get_option('date_format'));
		}
		if ($date_format === '') {
			$date_format = 'Y-m-d';
		}

		return wp_date($date_format, $timestamp === null ? null : (int) $timestamp);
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
	 * Returns the configured default income account ID for sales accounting.
	 *
	 * @return int
	 */
	public function get_sales_default_income_account_id(): int {
		return (new WP_Small_Business_Sales_Account_Resolver($this->get_accounts_store()))->get_default_account_id();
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
	 * Returns the configured net GWG threshold.
	 *
	 * @return float
	 */
	public function get_gwg_threshold_net(): float {
		$saved = get_option($this->gwg_threshold_option_key, null);
		if ($saved === null || $saved === '') {
			return 800.0;
		}

		$raw = str_replace(',', '.', (string) $saved);
		$value = is_numeric($raw) ? (float) $raw : 800.0;
		return $value >= 0 ? round($value, 2) : 800.0;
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
			'bank_account_name' => '',
			'bank_name' => '',
			'iban' => '',
			'bic' => '',
			'account_number' => '',
			'sort_code' => '',
			'header_text'     => __('Vielen Dank für Ihren Einkauf!', 'wp-small-business'),
			'footer_text'     => __('Zahlbar innerhalb von 14 Tagen ohne Abzug.', 'wp-small-business'),
			'invoice_title' => 'Rechnung',
			'credit_note_title' => 'Storno',
			'attach_invoice_to_processing_email' => '0',
			'attach_credit_note_to_refund_email' => '0',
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
			'credit_note_number_format' => 'ST{YYYY}-{SEQ}',
			'date_format'        => 'Ymd',
			'sequence_padding'   => '6',
			'credit_note_sequence_padding' => '4',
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
			'logo_url'          => $settings['logo_url'],
			'logo_width'        => $settings['logo_width'],
			'logo_height'       => $settings['logo_height'],
			'header_text'       => $settings['header_text'],
			'footer_text'       => $settings['footer_text'],
			'invoice_title'     => $settings['invoice_title'],
			'company_name'      => $settings['company_name'],
			'company_lines'     => $settings['company_lines'],
			'bank_account_name' => $settings['bank_account_name'],
			'bank_name'         => $settings['bank_name'],
			'iban'              => $settings['iban'],
			'bic'               => $settings['bic'],
			'account_number'    => $settings['account_number'],
			'sort_code'         => $settings['sort_code'],
		);
	}

	/**
	 * Creates preview data from the latest suitable issued invoice.
	 *
	 * Invoice recency is based on the persisted invoice issue timestamp, with the
	 * order creation timestamp as a legacy fallback and order ID as tie-breaker.
	 *
	 * @return array<string, mixed>
	 */
	private function get_invoice_preview_data() {
		$numbering = $this->get_invoice_numbering_settings();
		$sequence  = max(1, (int) $numbering['counter_start_value']);
		$sample    = array(
			'source'         => 'sample',
			'invoice_number' => $this->generate_invoice_number($numbering, $sequence),
			'date'           => $this->format_invoice_document_date(),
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
			'shipping_total' => '',
			'grand_total'    => '79,00 â‚¬',
		);

		$order = $this->get_latest_invoice_preview_order();
		if (!$order) {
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

		$customer_lines = $this->build_customer_address_lines_from_order($order);
		$timestamp      = $this->get_invoice_order_sort_timestamp($order);

		return array(
			'source'         => 'woocommerce',
			'invoice_number' => trim((string) $order->get_meta($this->order_invoice_number_meta_key, true)),
			'date'           => $this->format_invoice_document_date($timestamp),
			'customer_name'  => $customer_name,
			'customer_lines' => empty($customer_lines) ? $sample['customer_lines'] : array_values($customer_lines),
			'items'          => $items,
			'shipping_total' => method_exists($order, 'get_shipping_total') && (float) $order->get_shipping_total() > 0 ? $this->format_price((float) $order->get_shipping_total()) : '',
			'grand_total'    => $this->format_price(method_exists($order, 'get_total') ? (float) $order->get_total() : 0),
		);
	}

	/**
	 * Resolves the newest persisted invoice whose order still has invoice lines.
	 *
	 * The Order API is queried by persisted invoice-number metadata. IDs are
	 * reloaded through wc_get_order() so preview address data is read from the
	 * current WooCommerce order instead of a previously prepared document.
	 *
	 * @return WC_Order|object|null
	 */
	private function get_latest_invoice_preview_order() {
		if (!function_exists('wc_get_orders') || !function_exists('wc_get_order')) {
			return null;
		}

		$order_ids = wc_get_orders(
			array(
				'limit'      => -1,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'return'     => 'ids',
				'type'       => 'shop_order',
				'meta_key'   => $this->order_invoice_number_meta_key,
			)
		);

		$orders = array();
		foreach (is_array($order_ids) ? $order_ids : array() as $order_id) {
			$order = wc_get_order(absint($order_id));
			if (!is_object($order) || !method_exists($order, 'get_items') || !method_exists($order, 'get_meta')) {
				continue;
			}

			$invoice_number = trim((string) $order->get_meta($this->order_invoice_number_meta_key, true));
			if ($invoice_number === '' || empty($order->get_items())) {
				continue;
			}

			$orders[] = $order;
		}

		usort(
			$orders,
			function ($left, $right) {
				$left_timestamp  = $this->get_invoice_order_sort_timestamp($left);
				$right_timestamp = $this->get_invoice_order_sort_timestamp($right);
				if ($left_timestamp !== $right_timestamp) {
					return $left_timestamp > $right_timestamp ? -1 : 1;
				}

				$left_id  = method_exists($left, 'get_id') ? (int) $left->get_id() : 0;
				$right_id = method_exists($right, 'get_id') ? (int) $right->get_id() : 0;
				if ($left_id === $right_id) {
					return 0;
				}

				return $left_id > $right_id ? -1 : 1;
			}
		);

		return isset($orders[0]) ? $orders[0] : null;
	}

	/**
	 * Returns the persisted invoice timestamp or the order-date legacy fallback.
	 *
	 * @param WC_Order|object $order WooCommerce order.
	 *
	 * @return int
	 */
	private function get_invoice_order_sort_timestamp($order) {
		$issued_at = is_object($order) && method_exists($order, 'get_meta')
			? (int) $order->get_meta($this->order_invoice_issued_at_meta_key, true)
			: 0;
		if ($issued_at > 0) {
			return $issued_at;
		}

		$order_date = is_object($order) && method_exists($order, 'get_date_created')
			? $order->get_date_created()
			: null;

		return is_object($order_date) && method_exists($order_date, 'getTimestamp')
			? (int) $order_date->getTimestamp()
			: 0;
	}

	/**
	 * Builds template context used by browser preview and PDF export.
	 *
	 * @param array<string, string> $settings_overrides Optional unsaved settings overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function build_invoice_template_context($settings_overrides = array()) {
		$settings    = wp_parse_args($settings_overrides, $this->get_invoice_preview_settings());
		$preview     = $this->get_invoice_preview_data();
		$source_hint = $preview['source'] === 'woocommerce'
			? __('Vorschau basiert auf der zuletzt erstellten Rechnung.', 'wp-small-business')
			: __('Vorschau basiert auf Beispieldaten (keine passende Rechnung gefunden).', 'wp-small-business');
		$logo_url    = (string) $settings['logo_url'];
		if ($logo_url === '') {
			$logo_url = $this->get_preview_logo_placeholder_data_uri();
		}

		return array(
			'company_name'       => (string) $settings['company_name'],
			'company_lines_html' => $this->lines_to_html((string) $settings['company_lines']),
			'bank_account_name'  => (string) $settings['bank_account_name'],
			'bank_name'          => (string) $settings['bank_name'],
			'iban'               => (string) $settings['iban'],
			'bic'                => (string) $settings['bic'],
			'account_number'     => (string) $settings['account_number'],
			'sort_code'          => (string) $settings['sort_code'],
			'logo_url'           => $logo_url,
			'logo_width'         => (int) $settings['logo_width'],
			'logo_height'        => (int) $settings['logo_height'],
			'has_logo'           => true,
			'invoice_label'      => $this->get_invoice_document_title($settings),
			'date_label'         => __('Datum', 'wp-small-business'),
			'bill_to_label'      => __('Rechnung an', 'wp-small-business'),
			'item_label'         => __('Position', 'wp-small-business'),
			'qty_label'          => __('Menge', 'wp-small-business'),
			'unit_price_label'   => __('Einzelpreis', 'wp-small-business'),
			'total_label'        => __('Gesamt', 'wp-small-business'),
			'shipping_label'      => __('Versandkosten', 'wp-small-business'),
			'invoice_number'     => (string) $preview['invoice_number'],
			'date'               => (string) $preview['date'],
			'customer_name'      => (string) $preview['customer_name'],
			'customer_lines_html'=> $this->customer_lines_to_html_from_array($preview['customer_lines']),
			'header_text_html'   => nl2br(esc_html((string) $settings['header_text'])),
			'footer_text_html'   => nl2br(esc_html((string) $settings['footer_text'])),
			'items'              => is_array($preview['items']) ? $preview['items'] : array(),
			'shipping_total'     => (string) $preview['shipping_total'],
			'grand_total'        => (string) $preview['grand_total'],
			'preview_source_hint'=> $source_hint,
		);
	}

	/**
	 * Normalizes invoice HTML so footer is fixed at page bottom across preview/export.
	 *
	 * @param string $html Rendered invoice HTML.
	 *
	 * @return string
	 */
	private function normalize_invoice_layout_html($html) {
		$html = (string) $html;
		if ($html === '') {
			return $html;
		}

		if (strpos($html, 'wp-small-business-page-footer') === false) {
			$footer_html = '';
			if (preg_match('/<div class="footer">[\s\S]*?<\/div>/i', $html, $matches) === 1) {
				$footer_html = $matches[0];
				$html        = preg_replace('/<div class="footer">[\s\S]*?<\/div>/i', '', $html, 1);
			}

			if ($footer_html !== '') {
				$footer_node = '<div class="wp-small-business-page-footer">' . $footer_html . '</div>';
				if (strpos($html, '</body>') !== false) {
					$html = str_replace('</body>', $footer_node . "\n</body>", $html);
				} else {
					$html .= $footer_node;
				}
			}
		}

		$has_layout_css = strpos($html, 'wp-small-business-fixed-footer-css') !== false
			|| strpos($html, '.wp-small-business-page-footer{') !== false
			|| strpos($html, '.wp-small-business-page-footer {') !== false;
		if ($has_layout_css) {
			return $html;
		}

		$layout_css = '<style id="wp-small-business-fixed-footer-css">@page { size: A4; margin: 12mm 12mm 25mm 12mm; }.wp-small-business-page-footer{position:fixed;left:0;right:0;top:auto;bottom:-13mm;margin:0;padding:0 12mm;}.wp-small-business-page-footer .footer{margin:0 !important;margin-top:0 !important;}</style>';
		if (strpos($html, '</head>') !== false) {
			return str_replace('</head>', $layout_css . "\n</head>", $html);
		}

		return $layout_css . $html;
	}

	/**
	 * Returns a lightweight inline SVG placeholder used in invoice preview when no logo is set.
	 *
	 * @return string
	 */
	private function get_preview_logo_placeholder_data_uri() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="360" height="120" viewBox="0 0 360 120"><rect width="360" height="120" rx="8" fill="#f3f4f6"/><rect x="14" y="14" width="332" height="92" rx="6" fill="#ffffff" stroke="#d1d5db"/><text x="180" y="66" text-anchor="middle" fill="#6b7280" font-family="Arial,sans-serif" font-size="16">Logo Vorschau</text></svg>';

		return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
	}

	/**
	 * Normalizes known invoice template variants so header text is placed in header area.
	 *
	 * @param string $template_content Template markup before rendering.
	 *
	 * @return string
	 */
	private function normalize_invoice_template_markup($template_content) {
		$template_content = (string) $template_content;
		if ($template_content === '' || strpos($template_content, '{{{header_text_html}}}') === false) {
			return $template_content;
		}

		$default_body_header = '<p style="margin-top:18px;">{{{header_text_html}}}</p>';
		if (strpos($template_content, $default_body_header) !== false) {
			$template_content = str_replace($default_body_header, '', $template_content);
			$template_content = str_replace(
				'<div class="muted" style="margin-top:4px;">{{{company_lines_html}}}</div>',
				'<div class="muted" style="margin-top:4px;">{{{company_lines_html}}}</div><div class="header-text">{{{header_text_html}}}</div>',
				$template_content
			);
			if (strpos($template_content, '.header-text{') === false && strpos($template_content, '.header-text {') === false) {
				$template_content = str_replace(
					'.muted{color:#6b7280;font-size:12px;}',
					'.muted{color:#6b7280;font-size:12px;}.header-text{margin-top:8px;font-size:12px;line-height:1.35;color:#111827;}',
					$template_content
				);
			}
		}

		$din_body_header = '<div class="text-block">{{{header_text_html}}}</div>';
		if (strpos($template_content, $din_body_header) !== false) {
			$template_content = str_replace($din_body_header, '', $template_content);
			$template_content = str_replace(
				'<div style="margin-top: 4mm;"><strong>{{date_label}}:</strong> {{date}}</div>',
				'<div style="margin-top: 4mm;"><strong>{{date_label}}:</strong> {{date}}</div><div class="header-text">{{{header_text_html}}}</div>',
				$template_content
			);
			if (strpos($template_content, '.header-text{') === false && strpos($template_content, '.header-text {') === false) {
				$template_content = str_replace(
					'.meta {',
					'.header-text { margin-top: 3mm; font-size: 9pt; line-height: 1.35; color: #111827; }' . "\n\t\t.meta {",
					$template_content
				);
			}
		}

		return $template_content;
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
	 * Builds normalized customer address lines from a WooCommerce order.
	 *
	 * @param WC_Order|object $order WooCommerce order.
	 *
	 * @return array<int, string>
	 */
	private function build_customer_address_lines_from_order($order) {
		if (!is_object($order)) {
			return array();
		}

		return $this->build_customer_address_lines(
			method_exists($order, 'get_billing_address_1') ? (string) $order->get_billing_address_1() : '',
			method_exists($order, 'get_billing_address_2') ? (string) $order->get_billing_address_2() : '',
			method_exists($order, 'get_billing_postcode') ? (string) $order->get_billing_postcode() : '',
			method_exists($order, 'get_billing_city') ? (string) $order->get_billing_city() : '',
			method_exists($order, 'get_billing_country') ? (string) $order->get_billing_country() : ''
		);
	}

	/**
	 * Builds the shared, rendered billing address for invoice document types.
	 *
	 * @param WC_Order|object $order WooCommerce order.
	 *
	 * @return string
	 */
	public function build_customer_address_html_from_order($order) {
		$customer_lines = $this->build_customer_address_lines_from_order($order);

		return $this->customer_lines_to_html_from_array(
			empty($customer_lines)
				? array(__('Keine Adresse hinterlegt', 'wp-small-business'))
				: array_values($customer_lines)
		);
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
		return WP_Small_Business_Number_Format::format(
			$settings,
			'number_format',
			(int) $sequence,
			$timestamp ? (int) $timestamp : time(),
			'RE-{YYYY}-{MM}-{SEQ}'
		);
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
	 * Returns the configurable invoice title.
	 *
	 * @param array<string, string> $settings Invoice settings.
	 * @param WC_Order|object|null  $order    Optional WooCommerce order.
	 *
	 * @return string
	 */
	private function get_invoice_document_title($settings, $order = null) {
		$title = isset($settings['invoice_title']) ? trim((string) $settings['invoice_title']) : '';
		$title = $title !== '' ? $title : __('Rechnung', 'wp-small-business');
		return (string) apply_filters('wp_small_business_invoice_title', $title, $order);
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

		(new WP_Small_Business_Sales_Account_Resolver($this->get_accounts_store()))->ensure_order_account_id($order);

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
	 * Checks whether the independent credit-note counter has been activated.
	 *
	 * @return bool
	 */
	private function is_credit_note_counter_activated() {
		$state = get_option('wp_small_business_credit_note_counter_state', array());
		return is_array($state) && isset($state['activated']) && $state['activated'] === '1';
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
		return WP_Small_Business_Number_Format::supports_yearly_reset($settings);
	}

	/**
	 * Attaches the persisted or newly generated invoice to processing-order emails.
	 *
	 * @param array<int, string> $attachments Existing email attachments.
	 * @param string             $email_id    WooCommerce email identifier.
	 * @param WC_Order|mixed     $object      WooCommerce order object.
	 *
	 * @return array<int, string>
	 */
	public function filter_woocommerce_email_attachments($attachments, $email_id, $object) {
		$attachments = is_array($attachments) ? $attachments : array();
		$settings = $this->get_invoice_settings();
		if (
			(string) $email_id !== 'customer_processing_order'
			|| (string) $settings['attach_invoice_to_processing_email'] !== '1'
			|| !class_exists('WC_Order', false)
			|| !($object instanceof WC_Order)
		) {
			return $attachments;
		}

		try {
			$pdf_path = $this->get_or_create_invoice_pdf_path($object);
		} catch (Throwable $exception) {
			$this->log_invoice_email_error(
				$object,
				'exception',
				$exception->getMessage()
			);
			return $attachments;
		}

		if (is_wp_error($pdf_path)) {
			$this->log_invoice_email_error(
				$object,
				$pdf_path->get_error_code(),
				$pdf_path->get_error_message()
			);
			return $attachments;
		}
		if (!$this->is_readable_invoice_pdf($pdf_path)) {
			$this->log_invoice_email_error(
				$object,
				'invoice_pdf_unreadable',
				__('Das erzeugte Rechnungs-PDF fehlt oder ist nicht lesbar.', 'wp-small-business')
			);
			return $attachments;
		}

		if (!in_array($pdf_path, $attachments, true)) {
			$attachments[] = $pdf_path;
		}

		return $attachments;
	}

	/**
	 * Returns an existing invoice file or generates and stores it once.
	 *
	 * @param WC_Order $order WooCommerce order.
	 *
	 * @return string|WP_Error
	 */
	public function get_or_create_invoice_pdf_path($order) {
		$stored_path = $this->get_stored_invoice_pdf_path($order);
		if ($this->is_readable_invoice_pdf($stored_path)) {
			return $stored_path;
		}
		$order_id = is_object($order) && method_exists($order, 'get_id') ? (int) $order->get_id() : 0;
		$attempt_key = $order_id > 0 ? (string) $order_id : spl_object_hash($order);
		if (isset(self::$invoice_pdf_generation_attempts[$attempt_key])) {
			return self::$invoice_pdf_generation_attempts[$attempt_key];
		}

		try {
			$invoice_number = $this->ensure_invoice_number_for_order($order);
			if ($invoice_number === '') {
				$result = new WP_Error('invoice_number_unavailable', __('Rechnungsnummer konnte nicht ermittelt werden.', 'wp-small-business'));
			} else {
				$pdf_content = $this->create_invoice_pdf_content($order, $invoice_number);
				if (is_wp_error($pdf_content)) {
					$result = $pdf_content;
				} else {
					$store_result = $this->store_invoice_pdf($order, $invoice_number, $pdf_content);
					if (is_wp_error($store_result)) {
						$result = $store_result;
					} else {
						$result = $this->get_stored_invoice_pdf_path($order);
						if (!$this->is_readable_invoice_pdf($result)) {
							$result = new WP_Error('invoice_pdf_unreadable', __('Das erzeugte Rechnungs-PDF fehlt oder ist nicht lesbar.', 'wp-small-business'));
						}
					}
				}
			}
		} catch (Throwable $exception) {
			$result = new WP_Error(
				'invoice_generation_exception',
				sprintf(
					__('PDF-Rechnung konnte nicht erzeugt werden: %s', 'wp-small-business'),
					$exception->getMessage()
				)
			);
		}

		self::$invoice_pdf_generation_attempts[$attempt_key] = $result;
		return $result;
	}

	/**
	 * Checks that an invoice path points to a readable, non-empty PDF file.
	 *
	 * @param string $path Candidate file path.
	 *
	 * @return bool
	 */
	private function is_readable_invoice_pdf($path) {
		return is_string($path)
			&& $path !== ''
			&& is_file($path)
			&& is_readable($path)
			&& (int) filesize($path) > 0;
	}

	/**
	 * Returns invoice metadata and the verified stored PDF state for an order.
	 *
	 * @param WC_Order|object $order WooCommerce order.
	 *
	 * @return array<string, mixed>
	 */
	public function get_order_invoice_pdf_details($order) {
		$number = '';
		$issued_at = 0;
		$path = '';
		$relative_path = '';

		if (is_object($order) && method_exists($order, 'get_meta')) {
			$this->ensure_invoice_storage_dir();
			$number = trim((string) $order->get_meta($this->order_invoice_number_meta_key, true));
			$issued_at = (int) $order->get_meta($this->order_invoice_issued_at_meta_key, true);
			$relative_path = trim((string) $order->get_meta($this->order_invoice_pdf_meta_key, true));
			$path = $this->get_stored_invoice_pdf_path($order);
		}

		return array(
			'number' => $number,
			'issued_at' => $issued_at,
			'path' => $path,
			'relative_path' => $relative_path,
			'exists' => $this->is_readable_invoice_pdf($path),
		);
	}

	/**
	 * Logs protected invoice download failures.
	 *
	 * @param WC_Order $order Order.
	 * @param WP_Error $error Error.
	 */
	private function log_invoice_download_error($order, $error) {
		$logger = function_exists('wc_get_logger') ? wc_get_logger() : null;
		$message = sprintf(
			__('Rechnungs-PDF konnte für Bestellung #%1$d nicht bereitgestellt werden (%2$s): %3$s', 'wp-small-business'),
			(int) $order->get_id(),
			(string) $error->get_error_code(),
			(string) $error->get_error_message()
		);
		if (is_object($logger) && method_exists($logger, 'error')) {
			$logger->error(
				$message,
				array(
					'source' => 'wp-small-business',
					'order_id' => (int) $order->get_id(),
				)
			);
		}

		error_log($message);
	}

	/**
	 * Logs non-fatal invoice attachment failures to WooCommerce.
	 *
	 * @param WC_Order $order   WooCommerce order.
	 * @param string   $code    Failure code.
	 * @param string   $message Failure message.
	 */
	private function log_invoice_email_error($order, $code, $message) {
		$log_message = sprintf(
			__('Rechnungs-PDF konnte nicht an Bestellbestätigung #%1$s angehängt werden (%2$s): %3$s', 'wp-small-business'),
			(string) $order->get_id(),
			(string) $code,
			(string) $message
		);
		error_log($log_message);

		$logger = function_exists('wc_get_logger') ? wc_get_logger() : null;
		if (!is_object($logger) || !method_exists($logger, 'error')) {
			return;
		}

		$logger->error(
			$log_message,
			array(
				'source' => 'wp-small-business',
				'order_id' => (int) $order->get_id(),
			)
		);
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
		$context = $this->build_invoice_context_for_order($order, $invoice_number);
		if (is_wp_error($context)) {
			return $context;
		}

		return $this->render_invoice_template_pdf($context);
	}

	/**
	 * Renders the configured invoice template from an arbitrary document context.
	 *
	 * @param array<string, mixed> $context Template context.
	 *
	 * @return string|WP_Error
	 */
	public function render_invoice_template_pdf($context) {
		$template = $this->get_active_invoice_template();
		if (!isset($template['content']) || trim((string) $template['content']) === '') {
			return new WP_Error('invoice_template_missing', __('Kein gültiges Rechnungstemplate gefunden.', 'wp-small-business'));
		}

		$template['content'] = $this->normalize_invoice_template_markup((string) $template['content']);
		$template_engine = new WP_Small_Business_Template_Engine();
		$html            = $template_engine->render($template['content'], $context);
		$html            = $this->normalize_invoice_layout_html($html);

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		return $pdf_exporter->render_html($html);
	}

	/**
	 * Returns settings required to render a credit-note context.
	 *
	 * @return array<string, string>
	 */
	public function get_credit_note_document_settings() {
		return $this->get_invoice_settings();
	}

	/**
	 * Formats a monetary amount using the existing invoice formatter.
	 *
	 * @param float $amount Amount.
	 *
	 * @return string
	 */
	public function format_invoice_document_price($amount) {
		return $this->format_price((float) $amount);
	}

	/**
	 * Stores a rendered document in the protected invoice directory.
	 *
	 * @param string $filename Relative filename.
	 * @param string $content  PDF content.
	 *
	 * @return string|WP_Error
	 */
	public function store_invoice_document_file($filename, $content) {
		$filename = sanitize_file_name((string) $filename);
		if ($filename === '' || !is_string($content) || $content === '') {
			return new WP_Error('invoice_document_invalid', __('Der PDF-Beleg ist ungültig.', 'wp-small-business'));
		}
		if (!$this->ensure_invoice_storage_dir()) {
			return new WP_Error('invoice_storage_unavailable', __('Sicherer Rechnungs-Speicherordner ist nicht verfügbar oder nicht beschreibbar.', 'wp-small-business'));
		}
		$full_path = trailingslashit($this->get_invoice_storage_dir()) . $filename;
		if (file_put_contents($full_path, $content) === false || !is_readable($full_path)) {
			return new WP_Error('invoice_storage_failed', __('PDF-Beleg konnte nicht gespeichert oder gelesen werden.', 'wp-small-business'));
		}
		return $filename;
	}

	/**
	 * Resolves a relative protected document path.
	 *
	 * @param string $relative_path Relative filename.
	 *
	 * @return string
	 */
	public function get_invoice_document_full_path($relative_path) {
		$relative_path = ltrim(wp_normalize_path((string) $relative_path), '/');
		if ($relative_path === '' || strpos($relative_path, '..') !== false) {
			return '';
		}
		$base_dir = wp_normalize_path(trailingslashit($this->get_invoice_storage_dir()));
		$full_path = wp_normalize_path($base_dir . $relative_path);
		return strpos($full_path, $base_dir) === 0 ? $full_path : '';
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
		$storage_dir = $this->get_invoice_storage_dir();
		if (!is_writable($storage_dir)) {
			return new WP_Error('invoice_storage_unavailable', __('Der sichere Rechnungs-Speicherordner ist nicht beschreibbar.', 'wp-small-business'));
		}
		if (!is_string($pdf_content) || $pdf_content === '') {
			return new WP_Error('pdf_render_failed', __('Das erzeugte PDF ist leer.', 'wp-small-business'));
		}

		$order_id = (int) $order->get_id();
		$filename = is_object($order) && method_exists($order, 'get_meta')
			? trim((string) $order->get_meta($this->order_invoice_pdf_meta_key, true))
			: '';
		$full_path = '';
		if ($filename !== '') {
			$full_path = $this->get_stored_invoice_pdf_path($order);
			if ($full_path === '') {
				return new WP_Error('invoice_storage_invalid_path', __('Der gespeicherte Pfad der Rechnungs-PDF ist ungültig oder liegt außerhalb des sicheren Speicherverzeichnisses.', 'wp-small-business'));
			}
		} else {
			$hash_part = function_exists('wp_hash') ? substr((string) wp_hash($invoice_number . '|' . $order_id), 0, 12) : substr(md5($invoice_number . '|' . $order_id), 0, 12); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_md5
			$filename  = sprintf('invoice-%1$d-%2$s.pdf', $order_id, $hash_part);
			$full_path = trailingslashit($storage_dir) . $filename;
		}

		$target_dir = dirname($full_path);
		if (!is_dir($target_dir) && !wp_mkdir_p($target_dir)) {
			return new WP_Error('invoice_storage_unavailable', __('Das Zielverzeichnis der Rechnungs-PDF konnte nicht erstellt werden.', 'wp-small-business'));
		}
		if (!is_writable($target_dir)) {
			return new WP_Error('invoice_storage_unavailable', __('Das Zielverzeichnis der Rechnungs-PDF ist nicht beschreibbar.', 'wp-small-business'));
		}

		if (file_put_contents($full_path, $pdf_content) === false || !$this->is_readable_invoice_pdf($full_path)) {
			return new WP_Error('invoice_storage_failed', __('Rechnungs-PDF konnte nicht im Zielverzeichnis gespeichert oder lesbar gemacht werden.', 'wp-small-business'));
		}

		$order->update_meta_data($this->order_invoice_pdf_meta_key, $filename);
		$order->save();

		$stored_path = $this->get_stored_invoice_pdf_path($order);
		if (!$this->is_readable_invoice_pdf($stored_path)) {
			return new WP_Error('invoice_pdf_unreadable', __('Das gespeicherte Rechnungs-PDF ist nicht lesbar.', 'wp-small-business'));
		}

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
			'bank_account_name'   => (string) $settings['bank_account_name'],
			'bank_name'           => (string) $settings['bank_name'],
			'iban'                => (string) $settings['iban'],
			'bic'                 => (string) $settings['bic'],
			'account_number'      => (string) $settings['account_number'],
			'sort_code'           => (string) $settings['sort_code'],
			'logo_url'            => (string) $settings['logo_url'],
			'logo_width'          => (int) $settings['logo_width'],
			'logo_height'         => (int) $settings['logo_height'],
			'has_logo'            => !empty($settings['logo_url']),
			'invoice_label'       => $this->get_invoice_document_title($settings, $order),
			'date_label'          => __('Datum', 'wp-small-business'),
			'bill_to_label'       => __('Rechnung an', 'wp-small-business'),
			'item_label'          => __('Position', 'wp-small-business'),
			'qty_label'           => __('Menge', 'wp-small-business'),
			'unit_price_label'    => __('Einzelpreis', 'wp-small-business'),
			'total_label'         => __('Gesamt', 'wp-small-business'),
			'shipping_label'     => __('Versandkosten', 'wp-small-business'),
			'invoice_number'      => (string) $invoice_number,
			'date'                => $this->format_invoice_document_date($timestamp),
			'customer_name'       => $customer_name,
			'customer_lines_html' => $this->build_customer_address_html_from_order($order),
			'header_text_html'    => nl2br(esc_html((string) $settings['header_text'])),
			'footer_text_html'    => nl2br(esc_html((string) $settings['footer_text'])),
			'items'               => $items,
			'shipping_total'      => method_exists($order, 'get_shipping_total') && (float) $order->get_shipping_total() > 0 ? $this->format_price((float) $order->get_shipping_total()) : '',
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
		if (!is_writable($dir)) {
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
	public function get_invoice_download_filename($order, $invoice_number) {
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
	 * Renders grouped settings area with nested tabs.
	 */
	public function render_settings_page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Seite.', 'wp-small-business'));
		}

		$allowed_tabs = array('company', 'pdf', 'numbering', 'accounts', 'depreciation', 'sales-invoices');
		$settings_tab = isset($_GET['settings_tab']) ? sanitize_key(wp_unslash($_GET['settings_tab'])) : 'company';
		$pdf_tab = isset($_GET['pdf_tab']) ? sanitize_key(wp_unslash($_GET['pdf_tab'])) : '';
		if ($settings_tab === 'pdf' && $pdf_tab === 'numbering') {
			wp_safe_redirect($this->get_settings_page_url('numbering'));
			exit;
		}
		if (!in_array($settings_tab, $allowed_tabs, true)) {
			$settings_tab = 'company';
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html__('Einstellungen', 'wp-small-business'); ?></h1>
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url($this->get_settings_page_url('company')); ?>" class="nav-tab <?php echo $settings_tab === 'company' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Firma', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url($this->get_settings_page_url('pdf')); ?>" class="nav-tab <?php echo $settings_tab === 'pdf' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('PDF-Rechnung', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url($this->get_settings_page_url('numbering')); ?>" class="nav-tab <?php echo $settings_tab === 'numbering' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Nummernkreise', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url($this->get_settings_page_url('accounts')); ?>" class="nav-tab <?php echo $settings_tab === 'accounts' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Kontenverwaltung', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url($this->get_settings_page_url('sales-invoices')); ?>" class="nav-tab <?php echo $settings_tab === 'sales-invoices' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Ausgangsrechnungen', 'wp-small-business'); ?></a>
			</nav>

			<?php
			if ($settings_tab === 'pdf') {
				$this->render_invoice_settings_page(true);
			} elseif ($settings_tab === 'numbering') {
				$this->render_invoice_settings_page(true, 'numbering');
			} elseif ($settings_tab === 'accounts') {
				$this->render_accounts_page(true);
			} elseif ($settings_tab === 'sales-invoices') {
				$this->render_sales_settings_page();
			} elseif ($settings_tab === 'depreciation') {
				$this->render_depreciation_settings_page();
			} else {
				$this->render_company_settings_page();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Renders company settings subsection.
	 */
	private function render_company_settings_page() {
		$invoice_settings = $this->get_invoice_settings();
		$store_profile = $this->get_woocommerce_store_profile();

		$woocommerce_company_name = (string) $store_profile['name'];
		$woocommerce_company_lines = implode("\n", $store_profile['lines']);
		$bacs_accounts = get_option('woocommerce_bacs_accounts', array());
		$woocommerce_bank_data = array();
		if (is_array($bacs_accounts)) {
			foreach ($bacs_accounts as $account) {
				if (!is_array($account)) {
					continue;
				}
				$candidate = array(
					'bank_account_name' => isset($account['account_name']) ? (string) $account['account_name'] : '',
					'bank_name' => isset($account['bank_name']) ? (string) $account['bank_name'] : '',
					'iban' => isset($account['iban']) ? (string) $account['iban'] : '',
					'bic' => isset($account['bic']) ? (string) $account['bic'] : '',
					'account_number' => isset($account['account_number']) ? (string) $account['account_number'] : '',
					'sort_code' => isset($account['sort_code']) ? (string) $account['sort_code'] : '',
				);
				if (count(array_filter($candidate, 'strlen')) > 0) {
					$woocommerce_bank_data = $candidate;
					break;
				}
			}
		}
		?>
		<h2><?php echo esc_html__('Firma', 'wp-small-business'); ?></h2>
		<p><?php echo esc_html__('Pflege von Firmenname und Anschrift für die Verwendung in PDF-Rechnungen und Auswertungen.', 'wp-small-business'); ?></p>
		<?php $this->render_settings_saved_notice_for_company(); ?>
		<form method="post" action="options.php">
			<?php settings_fields('wp_small_business_invoice_settings_group'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp-small-business-company-name"><?php echo esc_html__('Firmenname', 'wp-small-business'); ?></label></th>
					<td>
						<input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[company_name]" type="text" id="wp-small-business-company-name" class="regular-text" value="<?php echo esc_attr($invoice_settings['company_name']); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-company-lines"><?php echo esc_html__('Firmenanschrift', 'wp-small-business'); ?></label></th>
					<td>
						<textarea name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[company_lines]" id="wp-small-business-company-lines" class="large-text" rows="3"><?php echo esc_textarea($invoice_settings['company_lines']); ?></textarea>
												<button
    type="button"
    class="button"
    id="wp-small-business-import-woocommerce-company"
    data-company-name="<?php echo esc_attr($woocommerce_company_name); ?>"
    data-company-lines="<?php echo esc_attr($woocommerce_company_lines); ?>"
>
    <?php echo esc_html__('Daten aus WooCommerce übernehmen', 'wp-small-business'); ?>
</button>
					</td>
				</tr>
				<?php foreach (array('bank_account_name' => __('Kontoinhaber', 'wp-small-business'), 'bank_name' => __('Bankname', 'wp-small-business'), 'iban' => 'IBAN', 'bic' => 'BIC', 'account_number' => __('Kontonummer', 'wp-small-business'), 'sort_code' => __('Bankleitzahl / Sort Code', 'wp-small-business')) as $field => $label) : ?>
				<tr>
					<th scope="row"><label for="wp-small-business-<?php echo esc_attr($field); ?>"><?php echo esc_html($label); ?></label></th>
					<td><input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[<?php echo esc_attr($field); ?>]" type="text" id="wp-small-business-<?php echo esc_attr($field); ?>" class="regular-text" value="<?php echo esc_attr($invoice_settings[$field]); ?>"></td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<td></td>
					<td>
						<p class="description"><?php echo esc_html__('Diese Angaben werden in PDF-Rechnungen und EÜR-PDF-Auswertungen und E-Rechnung verwendet.', 'wp-small-business'); ?></p>
						<button type="button" class="button" style="margin-top:12px;" id="wp-small-business-import-woocommerce-bank" data-bank="<?php echo esc_attr(wp_json_encode($woocommerce_bank_data)); ?>"><?php echo esc_html__('Bankdaten aus WooCommerce übernehmen', 'wp-small-business'); ?></button>
							<p id="wp-small-business-bank-import-notice" class="description" role="status" aria-live="polite"></p>
					</td>
				</tr>
			
					</table>
			<?php submit_button(__('Einstellungen speichern', 'wp-small-business')); ?>
		</form>

		<script>
    document.addEventListener('DOMContentLoaded', function () {
        const importButton = document.getElementById('wp-small-business-import-woocommerce-company');
        const bankImportButton = document.getElementById('wp-small-business-import-woocommerce-bank');

        if (importButton) {
        importButton.addEventListener('click', function () {
            const companyNameField = document.getElementById('wp-small-business-company-name');
            const companyLinesField = document.getElementById('wp-small-business-company-lines');

            if (companyNameField) {
                companyNameField.value = importButton.dataset.companyName || '';
            }

            if (companyLinesField) {
                companyLinesField.value = importButton.dataset.companyLines || '';
            }
        });
        }

        if (bankImportButton) {
            bankImportButton.addEventListener('click', function () {
                const bankData = JSON.parse(bankImportButton.dataset.bank || '{}');
                const notice = document.getElementById('wp-small-business-bank-import-notice');
                const fields = ['bank_account_name', 'bank_name', 'iban', 'bic', 'account_number', 'sort_code'];
                let imported = false;
                fields.forEach(function (field) {
                    const input = document.getElementById('wp-small-business-' + field);
                    if (input && bankData[field]) {
                        input.value = bankData[field];
                        imported = true;
                    }
                });
                notice.textContent = imported ? '<?php echo esc_js(__('Bankdaten wurden in die Felder übernommen. Speichern Sie die Einstellungen, um sie zu sichern.', 'wp-small-business')); ?>' : '<?php echo esc_js(__('Keine importierbaren Bankdaten in WooCommerce gefunden.', 'wp-small-business')); ?>';
            });
        }
    });
		</script>
		<?php
	}

	

	/**
	 * Redirect legacy journal slug to the new default page.
	 */
	public function render_legacy_journal_redirect() {
		$args = array('page' => 'wp-small-business');
		$keys = array(
			'journal_start',
			'journal_end',
			'journal_type',
			'journal_status',
			'journal_account',
			'journal_search',
			'journal_page',
		);

		foreach ($keys as $key) {
			if (isset($_GET[$key])) {
				$args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
			}
		}

		wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
		exit;
	}

	/**
	 * Redirect legacy PDF settings slug to new settings navigation.
	 */
	public function render_legacy_pdf_settings_redirect() {
		$pdf_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
		if ($pdf_tab === 'numbering') {
			wp_safe_redirect($this->get_settings_page_url('numbering'));
			exit;
		}
		wp_safe_redirect($this->get_settings_page_url('pdf', array('pdf_tab' => $pdf_tab)));
		exit;
	}

	/**
	 * Redirect legacy accounts slug to new settings navigation.
	 */
	public function render_legacy_accounts_redirect() {
		$accounts_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
		$args = array('accounts_tab' => $accounts_tab);
		if (isset($_GET['edit_account'])) {
			$args['edit_account'] = absint(wp_unslash($_GET['edit_account']));
		}
		if (isset($_GET['accounts_page'])) {
			$args['accounts_page'] = absint(wp_unslash($_GET['accounts_page']));
		}
		if (isset($_GET['settings_accounts_page'])) {
			$args['settings_accounts_page'] = absint(wp_unslash($_GET['settings_accounts_page']));
		}
		wp_safe_redirect($this->get_settings_page_url('accounts', $args));
		exit;
	}

	/**
	 * Builds URL for grouped settings page.
	 *
	 * @param string              $settings_tab Settings tab key.
	 * @param array<string,mixed> $args Additional args.
	 *
	 * @return string
	 */
	private function get_settings_page_url($settings_tab = 'company', $args = array()) {
		$query_args = array_merge(
			array(
				'page' => 'wp-small-business-settings',
				'settings_tab' => $settings_tab,
			),
			$args
		);

		return add_query_arg($query_args, admin_url('admin.php'));
	}

	/**
	 * Renders saved notice for company settings.
	 */
	private function render_settings_saved_notice_for_company() {
		if (!isset($_GET['settings-updated'])) {
			return;
		}
		$settings_updated = sanitize_text_field(wp_unslash($_GET['settings-updated']));
		if ($settings_updated !== '1' && strtolower($settings_updated) !== 'true') {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Einstellungen gespeichert.', 'wp-small-business') . '</p></div>';
	}

}
