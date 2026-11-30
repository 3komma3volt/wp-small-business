<?php
/**
 * Admin menu and pages for WP Small Business.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Admin {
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
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private $invoice_settings_page_hook = '';

	/**
	 * Placeholder submenu configuration.
	 *
	 * @var array<string, string>
	 */
	private $placeholder_pages = array(
		'wp-small-business-sales-invoices' => 'Verkäufe & Ausgangsrechnungen',
		'wp-small-business-expenses'       => 'Eingangsrechnungen & Ausgaben',
		'wp-small-business-accounting'     => 'Kontierung & Abschreibung',
		'wp-small-business-euer-export'    => 'EÜR-Export',
	);

	/**
	 * Registers WordPress hooks.
	 */
	public function register_hooks() {
		add_action('admin_menu', array($this, 'register_admin_menu'));
		add_action('admin_init', array($this, 'register_settings'));
		add_action('admin_init', array($this, 'handle_template_file_actions'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
		add_action('admin_post_wp_small_business_export_preview_pdf', array($this, 'handle_export_preview_pdf'));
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

		$invoice_settings = $this->get_invoice_settings();
		$templates        = $this->list_invoice_templates();
		$template_id      = isset($invoice_settings['active_template']) ? $invoice_settings['active_template'] : 'default';

		if (!isset($templates[$template_id])) {
			$template_keys = array_keys($templates);
			$template_id   = isset($template_keys[0]) ? $template_keys[0] : 'default';
		}

		if (!isset($templates[$template_id]['content'])) {
			wp_die(esc_html__('Kein gültiges Template für den Export gefunden.', 'wp-small-business'));
		}

		$template_engine = new WP_Small_Business_Template_Engine();
		$context         = $this->build_invoice_template_context();
		$html            = $template_engine->render($templates[$template_id]['content'], $context);
		$filename        = 'rechnungsvorschau-' . sanitize_file_name($template_id) . '.pdf';

		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		$result       = $pdf_exporter->export_html($html, $filename);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()));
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
		$output   = array();

		$output['number_format']    = isset($input['number_format']) ? sanitize_text_field((string) $input['number_format']) : $defaults['number_format'];
		$output['date_format']      = isset($input['date_format']) ? sanitize_text_field((string) $input['date_format']) : $defaults['date_format'];
		$output['sequence_padding'] = isset($input['sequence_padding']) ? (string) min(max(absint($input['sequence_padding']), 1), 12) : $defaults['sequence_padding'];

		if ($output['number_format'] === '') {
			$output['number_format'] = $defaults['number_format'];
		}

		if ($output['date_format'] === '') {
			$output['date_format'] = $defaults['date_format'];
		}

		return $output;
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
				'numberingSequence' => 123,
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
			'number_format'    => 'RE-{YYYY}-{MM}-{SEQ}',
			'date_format'      => 'Ymd',
			'sequence_padding' => '6',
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
		$sample    = array(
			'source'         => 'sample',
			'invoice_number' => $this->generate_invoice_number($numbering, 1),
			'date'           => wp_date(get_option('date_format')),
			'customer_name'  => 'Max Mustermann',
			'customer_lines' => array('Musterweg 12', '10115 Berlin'),
			'items'          => array(
				array(
					'name'       => 'Beispielprodukt A',
					'qty'        => '1',
					'unit_price' => '49,00 €',
					'total'      => '49,00 €',
				),
				array(
					'name'       => 'Beispielprodukt B',
					'qty'        => '2',
					'unit_price' => '15,00 €',
					'total'      => '30,00 €',
				),
			),
			'grand_total'    => '79,00 €',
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

		$customer_name = trim($order->get_formatted_billing_full_name());
		if ($customer_name === '') {
			$customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
		}
		if ($customer_name === '') {
			$customer_name = __('Kunde/Kundin', 'wp-small-business');
		}

		$customer_lines = array_filter(
			array(
				trim((string) $order->get_billing_address_1()),
				trim((string) $order->get_billing_address_2()),
				trim((string) $order->get_billing_postcode() . ' ' . $order->get_billing_city()),
				trim((string) $order->get_billing_country()),
			)
		);

		$order_date = method_exists($order, 'get_date_created') ? $order->get_date_created() : null;
		$timestamp  = is_object($order_date) && method_exists($order_date, 'getTimestamp') ? (int) $order_date->getTimestamp() : time();

		return array(
			'source'         => 'woocommerce',
			'invoice_number' => $this->generate_invoice_number($numbering, (int) $order->get_id(), $timestamp),
			'date'           => wp_date(get_option('date_format'), $timestamp),
			'customer_name'  => $customer_name,
			'customer_lines' => empty($customer_lines) ? $sample['customer_lines'] : array_values($customer_lines),
			'items'          => $items,
			'grand_total'    => $this->format_price((float) $order->get_total()),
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
			'customer_lines_html'=> $this->lines_to_html_from_array($preview['customer_lines']),
			'header_text_html'   => nl2br(esc_html((string) $settings['header_text'])),
			'footer_text_html'   => nl2br(esc_html((string) $settings['footer_text'])),
			'items'              => is_array($preview['items']) ? $preview['items'] : array(),
			'grand_total'        => (string) $preview['grand_total'],
			'preview_source_hint'=> $source_hint,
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
				$filtered[] = esc_html($line);
			}
		}

		return implode('<br>', $filtered);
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

		return number_format_i18n($amount, 2) . ' €';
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
	 * Renders invoice settings with tabs and live preview.
	 */
	public function render_invoice_settings_page() {
		$invoice_settings   = $this->get_invoice_settings();
		$numbering_settings = $this->get_invoice_numbering_settings();
		$templates          = $this->list_invoice_templates();
		$tab                = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
		$selected_template  = isset($_GET['template']) ? sanitize_key(wp_unslash($_GET['template'])) : $invoice_settings['active_template'];

		if (!isset($templates[$selected_template])) {
			$selected_template = $invoice_settings['active_template'];
		}
		if (!isset($templates[$selected_template])) {
			$keys = array_keys($templates);
			$selected_template = isset($keys[0]) ? $keys[0] : 'default';
		}

		$current_editor_template = isset($templates[$selected_template]) ? $templates[$selected_template] : array(
			'id'      => 'default',
			'name'    => __('Standard A4', 'wp-small-business'),
			'content' => $this->get_default_invoice_template_markup(),
			'source'  => 'runtime',
			'path'    => '',
		);

		?>
		<div class="wrap">
			<h1><?php echo esc_html__('PDF-Rechnungen', 'wp-small-business'); ?></h1>
			<p><?php echo esc_html__('Konfiguration der Rechnungsvorlagen, Nummernkreise und Live-Vorschau.', 'wp-small-business'); ?></p>

			<?php $this->render_template_tab_notices(); ?>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-pdf-settings', 'tab' => 'settings'), admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Einstellungen', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-pdf-settings', 'tab' => 'templates'), admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'templates' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Templates', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-pdf-settings', 'tab' => 'numbering'), admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'numbering' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Rechnungsnummernkreis', 'wp-small-business'); ?></a>
			</nav>

			<div class="wp-small-business-invoice-settings-layout">
				<div class="wp-small-business-invoice-settings-form-column">
					<?php if ($tab === 'templates') : ?>
						<form method="post" action="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-pdf-settings', 'tab' => 'templates'), admin_url('admin.php'))); ?>" id="wp-small-business-invoice-template-form">
							<?php wp_nonce_field('wp_small_business_template_action', 'wp_small_business_template_nonce'); ?>
							<input type="hidden" name="wp_small_business_template_action" value="save_template">
							<input type="hidden" name="template_id" id="wp-small-business-template-id" value="<?php echo esc_attr($current_editor_template['id']); ?>">

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-template-editor-select"><?php echo esc_html__('Template auswählen', 'wp-small-business'); ?></label></th>
									<td>
										<select id="wp-small-business-template-editor-select" data-base-url="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-pdf-settings', 'tab' => 'templates'), admin_url('admin.php'))); ?>">
											<?php foreach ($templates as $template_id => $template) : ?>
												<option value="<?php echo esc_attr($template_id); ?>" <?php selected($selected_template, $template_id); ?>><?php echo esc_html($template['name']); ?></option>
											<?php endforeach; ?>
										</select>
										<p class="description"><?php echo esc_html__('Templates liegen textbasiert als .html Dateien im Plugin- oder Upload-Ordner.', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-template-name"><?php echo esc_html__('Template-Name', 'wp-small-business'); ?></label></th>
									<td><input type="text" id="wp-small-business-template-name" class="regular-text" name="template_name" value="<?php echo esc_attr($current_editor_template['name']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-template-content"><?php echo esc_html__('Template-Inhalt (HTML)', 'wp-small-business'); ?></label></th>
									<td>
										<textarea id="wp-small-business-template-content" class="large-text code wp-small-business-preview-field" name="template_content" rows="20"><?php echo esc_textarea($current_editor_template['content']); ?></textarea>
										<p class="description"><?php echo esc_html__('Platzhalter: {{invoice_number}}, {{date}}, {{customer_name}}, {{grand_total}}, {{#items}}...{{/items}}, {{{company_lines_html}}}, {{{header_text_html}}}, {{{footer_text_html}}}.', 'wp-small-business'); ?></p>
									</td>
								</tr>
							</table>

							<?php submit_button(__('Template speichern', 'wp-small-business')); ?>
						</form>

						<hr>

						<form method="post" action="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-pdf-settings', 'tab' => 'templates'), admin_url('admin.php'))); ?>">
							<?php wp_nonce_field('wp_small_business_template_action', 'wp_small_business_template_nonce'); ?>
							<input type="hidden" name="wp_small_business_template_action" value="create_template">

							<h2><?php echo esc_html__('Neues Template erstellen', 'wp-small-business'); ?></h2>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-new-template-name"><?php echo esc_html__('Name', 'wp-small-business'); ?></label></th>
									<td><input type="text" id="wp-small-business-new-template-name" class="regular-text" name="new_template_name" required></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-new-template-slug"><?php echo esc_html__('Dateiname / Slug', 'wp-small-business'); ?></label></th>
									<td><input type="text" id="wp-small-business-new-template-slug" class="regular-text" name="new_template_slug" placeholder="mein-template" required></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-new-template-source"><?php echo esc_html__('Basis-Template', 'wp-small-business'); ?></label></th>
									<td>
										<select id="wp-small-business-new-template-source" name="new_template_source">
											<?php foreach ($templates as $template_id => $template) : ?>
												<option value="<?php echo esc_attr($template_id); ?>"><?php echo esc_html($template['name']); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							</table>

							<?php submit_button(__('Template anlegen', 'wp-small-business'), 'secondary'); ?>
						</form>
					<?php elseif ($tab === 'numbering') : ?>
						<form method="post" action="options.php" id="wp-small-business-numbering-form">
							<?php settings_fields('wp_small_business_invoice_numbering_group'); ?>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-number-format"><?php echo esc_html__('Rechnungsnummern-Format', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" class="regular-text wp-small-business-preview-field" id="wp-small-business-number-format" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[number_format]" value="<?php echo esc_attr($numbering_settings['number_format']); ?>">
										<p class="description"><?php echo esc_html__('Platzhalter: {DATE}, {YYYY}, {YY}, {MM}, {DD}, {SEQ}', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-number-date-format"><?php echo esc_html__('Datumsformat für {DATE}', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" class="regular-text wp-small-business-preview-field" id="wp-small-business-number-date-format" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[date_format]" value="<?php echo esc_attr($numbering_settings['date_format']); ?>">
										<p class="description"><?php echo esc_html__('Verwendet WordPress/PHP Datumsformat, z. B. Ymd oder d.m.Y.', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-number-sequence-padding"><?php echo esc_html__('Stellen für laufende Nummer ({SEQ})', 'wp-small-business'); ?></label></th>
									<td><input type="number" min="1" max="12" step="1" class="small-text wp-small-business-preview-field" id="wp-small-business-number-sequence-padding" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[sequence_padding]" value="<?php echo esc_attr($numbering_settings['sequence_padding']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><?php echo esc_html__('Beispielvorschau', 'wp-small-business'); ?></th>
									<td><code id="wp-small-business-numbering-sample" data-sequence="123"><?php echo esc_html($this->generate_invoice_number($numbering_settings, 123)); ?></code></td>
								</tr>
							</table>

							<?php submit_button(__('Nummernkreis speichern', 'wp-small-business')); ?>
						</form>
					<?php else : ?>
						<form method="post" action="options.php" id="wp-small-business-invoice-settings-form">
							<?php settings_fields('wp_small_business_invoice_settings_group'); ?>

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-active-template"><?php echo esc_html__('Aktive Vorlage', 'wp-small-business'); ?></label></th>
									<td>
										<select name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[active_template]" id="wp-small-business-active-template" class="wp-small-business-preview-field">
											<?php foreach ($templates as $template_id => $template) : ?>
												<option value="<?php echo esc_attr($template_id); ?>" <?php selected($invoice_settings['active_template'], $template_id); ?>><?php echo esc_html($template['name']); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-company-name"><?php echo esc_html__('Firmenname', 'wp-small-business'); ?></label></th>
									<td>
										<input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[company_name]" type="text" id="wp-small-business-company-name" class="regular-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['company_name']); ?>">
										<button type="button" class="button wp-small-business-refresh-store-field" data-target="#wp-small-business-company-name" data-source="name"><?php echo esc_html__('Aus WooCommerce laden', 'wp-small-business'); ?></button>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-company-lines"><?php echo esc_html__('Firmenanschrift', 'wp-small-business'); ?></label></th>
									<td>
										<textarea name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[company_lines]" id="wp-small-business-company-lines" class="large-text wp-small-business-preview-field" rows="3"><?php echo esc_textarea($invoice_settings['company_lines']); ?></textarea>
										<p>
											<button type="button" class="button wp-small-business-refresh-store-field" data-target="#wp-small-business-company-lines" data-source="lines_text"><?php echo esc_html__('Aus WooCommerce laden', 'wp-small-business'); ?></button>
										</p>
										<p class="description"><?php echo esc_html__('Quelle: WooCommerce > Einstellungen > Allgemein (Shop-Adresse).', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-logo-url"><?php echo esc_html__('Rechnungslogo', 'wp-small-business'); ?></label></th>
									<td>
										<input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[logo_url]" type="url" id="wp-small-business-logo-url" class="regular-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['logo_url']); ?>" readonly>
										<p>
											<button type="button" class="button" id="wp-small-business-select-logo"><?php echo esc_html__('Logo aus Medien wählen / hochladen', 'wp-small-business'); ?></button>
											<button type="button" class="button" id="wp-small-business-remove-logo"><?php echo esc_html__('Logo entfernen', 'wp-small-business'); ?></button>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-logo-width"><?php echo esc_html__('Logo-Breite (px)', 'wp-small-business'); ?></label></th>
									<td><input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[logo_width]" type="number" min="40" max="800" step="1" id="wp-small-business-logo-width" class="small-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['logo_width']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-logo-height"><?php echo esc_html__('Logo-Höhe (px)', 'wp-small-business'); ?></label></th>
									<td><input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[logo_height]" type="number" min="20" max="400" step="1" id="wp-small-business-logo-height" class="small-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['logo_height']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-header-text"><?php echo esc_html__('Kopftext', 'wp-small-business'); ?></label></th>
									<td><textarea name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[header_text]" id="wp-small-business-header-text" class="large-text wp-small-business-preview-field" rows="3"><?php echo esc_textarea($invoice_settings['header_text']); ?></textarea></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-footer-text"><?php echo esc_html__('Fußtext', 'wp-small-business'); ?></label></th>
									<td><textarea name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[footer_text]" id="wp-small-business-footer-text" class="large-text wp-small-business-preview-field" rows="3"><?php echo esc_textarea($invoice_settings['footer_text']); ?></textarea></td>
								</tr>
							</table>

							<?php submit_button(__('Einstellungen speichern', 'wp-small-business')); ?>
							<?php
							$export_url = wp_nonce_url(
								admin_url('admin-post.php?action=wp_small_business_export_preview_pdf'),
								'wp_small_business_export_preview_pdf',
								'wp_small_business_export_preview_pdf_nonce'
							);
							?>
							<p>
								<a class="button button-secondary" href="<?php echo esc_url($export_url); ?>">
									<?php echo esc_html__('Vorschau-PDF exportieren', 'wp-small-business'); ?>
								</a>
							</p>
						</form>
					<?php endif; ?>
				</div>
				<div class="wp-small-business-invoice-settings-preview-column">
					<h2><?php echo esc_html__('Rechnungsvorschau', 'wp-small-business'); ?></h2>
					<iframe id="wp-small-business-invoice-preview-frame" title="<?php echo esc_attr__('PDF-Rechnungsvorschau', 'wp-small-business'); ?>"></iframe>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders notices on template tab.
	 */
	private function render_template_tab_notices() {
		$notice = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
		if ($notice === '') {
			return;
		}

		$type = 'updated';
		$text = '';

		switch ($notice) {
			case 'saved':
				$text = __('Template gespeichert.', 'wp-small-business');
				break;
			case 'created':
				$text = __('Template erstellt.', 'wp-small-business');
				break;
			case 'create_exists':
				$type = 'error';
				$text = __('Template-Slug existiert bereits.', 'wp-small-business');
				break;
			case 'create_invalid':
				$type = 'error';
				$text = __('Bitte Name und gültigen Slug angeben.', 'wp-small-business');
				break;
			default:
				$type = 'error';
				$text = __('Template-Aktion konnte nicht abgeschlossen werden.', 'wp-small-business');
				break;
		}

		echo '<div class="notice notice-' . esc_attr($type === 'updated' ? 'success' : 'error') . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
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
			<p><?php echo esc_html__('Dieser Menüpunkt ist für eine spätere Umsetzungsphase vorgesehen.', 'wp-small-business'); ?></p>
			<p><?php echo esc_html__('Es wurden noch keine fachlichen Funktionen für diesen Bereich freigegeben.', 'wp-small-business'); ?></p>
			<p><strong><?php echo esc_html__('Status:', 'wp-small-business'); ?></strong> <?php echo esc_html__('Implemented Later', 'wp-small-business'); ?></p>
		</div>
		<?php
	}
}
