<?php
/**
 * Immutable WooCommerce refund PDFs, protected downloads and customer links.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Credit_Note_PDF_Service {
	const META_PDF_PATH = '_wsb_credit_note_pdf_path';
	const META_CREATED_AT = '_wsb_credit_note_created_at';
	const META_STATE = '_wsb_credit_note_state';

	/**
	 * @var WP_Small_Business_Admin
	 */
	private $admin;

	/**
	 * @var WP_Small_Business_Credit_Note_Number_Service
	 */
	private $numbers;

	public function __construct($admin, $numbers) {
		$this->admin = $admin;
		$this->numbers = $numbers;
	}

	public function register_hooks() {
		add_action('woocommerce_order_fully_refunded', array($this, 'handle_order_refunded'), 9, 2);
		add_action('woocommerce_order_partially_refunded', array($this, 'handle_order_refunded'), 9, 2);
		add_action('woocommerce_refund_created', array($this, 'handle_refund_created'), 20, 2);
		add_action('woocommerce_order_refunded', array($this, 'handle_order_refunded'), 20, 2);
		add_action('admin_post_wpsb_download_credit_note', array($this, 'handle_download'));
		add_action('admin_post_nopriv_wpsb_download_credit_note', array($this, 'handle_download'));
		add_filter('woocommerce_email_attachments', array($this, 'filter_refund_email_attachments'), 20, 4);
		add_action('woocommerce_order_details_after_order_table', array($this, 'render_customer_downloads'));
		add_action('woocommerce_before_delete_order', array($this, 'mark_deleted_refund'), 10, 2);
	}

	public function handle_refund_created($refund_id) {
		$refund = $this->get_refund((int) $refund_id);
		if ($refund) {
			$result = $this->get_or_create_pdf_path($refund);
			if (is_wp_error($result)) {
				$this->log_error($refund, $result);
			}
		}
	}

	public function handle_order_refunded($order_id, $refund_id) {
		$this->handle_refund_created((int) $refund_id);
	}

	/**
	 * Returns or creates an immutable credit-note PDF.
	 *
	 * @param WC_Order_Refund $refund Refund.
	 *
	 * @return string|WP_Error
	 */
	public function get_or_create_pdf_path($refund) {
		$details = $this->get_pdf_details($refund);
		if ($details['exists']) {
			return $details['path'];
		}
		if ($details['relative_path'] !== '') {
			return new WP_Error('credit_note_pdf_unreadable', __('Der bereits erzeugte Stornobeleg fehlt oder ist nicht mehr lesbar und wird nicht neu berechnet.', 'wp-small-business'));
		}
		$validation = $this->validate_refund_total($refund);
		if (is_wp_error($validation)) {
			return $validation;
		}

		$number = $this->numbers->ensure_refund_number($refund);
		if (is_wp_error($number)) {
			return $number;
		}
		$context = $this->build_context($refund, $number);
		if (is_wp_error($context)) {
			return $context;
		}
		$pdf = $this->admin->render_invoice_template_pdf($context);
		if (is_wp_error($pdf)) {
			return $pdf;
		}

		$hash = substr((string) wp_hash($number . '|' . $refund->get_id()), 0, 12);
		$relative = $this->admin->store_invoice_document_file(
			sprintf('credit-note-%d-%s.pdf', (int) $refund->get_id(), $hash),
			$pdf
		);
		if (is_wp_error($relative)) {
			return $relative;
		}

		$refund->update_meta_data(self::META_PDF_PATH, $relative);
		$refund->update_meta_data(self::META_CREATED_AT, (string) current_time('timestamp'));
		$refund->update_meta_data(self::META_STATE, 'generated');
		$refund->save();

		$stored = $this->get_pdf_details($refund);
		return $stored['exists']
			? $stored['path']
			: new WP_Error('credit_note_pdf_unreadable', __('Der gespeicherte Stornobeleg ist nicht lesbar.', 'wp-small-business'));
	}

	/**
	 * Returns verified PDF details.
	 *
	 * @param WC_Order_Refund $refund Refund.
	 *
	 * @return array<string, mixed>
	 */
	public function get_pdf_details($refund) {
		$relative = is_object($refund) && method_exists($refund, 'get_meta')
			? trim((string) $refund->get_meta(self::META_PDF_PATH, true))
			: '';
		$path = $this->admin->get_invoice_document_full_path($relative);
		$exists = $path !== '' && is_file($path) && is_readable($path) && (int) filesize($path) > 0;
		return array(
			'path' => $exists ? $path : '',
			'relative_path' => $relative,
			'exists' => $exists,
		);
	}

	public function handle_download() {
		$refund_id = isset($_REQUEST['refund_id']) ? absint(wp_unslash($_REQUEST['refund_id'])) : 0;
		$refund = $this->get_refund($refund_id);
		if (!$refund) {
			wp_die(esc_html__('Erstattung konnte nicht geladen werden.', 'wp-small-business'), '', array('response' => 403));
		}

		check_admin_referer('wpsb_download_credit_note_' . $refund_id);
		$order = $this->get_parent_order($refund);
		if (!$order || !$this->can_download_order($order)) {
			wp_die(esc_html__('Keine Berechtigung für diesen Stornobeleg.', 'wp-small-business'), '', array('response' => 403));
		}

		$path = $this->get_or_create_pdf_path($refund);
		if (is_wp_error($path) || $path === '' || !is_readable($path)) {
			$message = is_wp_error($path) ? $path->get_error_message() : __('Stornobeleg ist nicht lesbar.', 'wp-small-business');
			$this->log_error($refund, is_wp_error($path) ? $path : new WP_Error('credit_note_pdf_unreadable', $message));
			wp_die(esc_html($message), '', array('response' => 500));
		}

		$content = file_get_contents($path);
		if (!is_string($content) || $content === '') {
			wp_die(esc_html__('Stornobeleg konnte nicht gelesen werden.', 'wp-small-business'), '', array('response' => 500));
		}
		$number = $this->numbers->get_refund_number($refund);
		(new WP_Small_Business_PDF_Exporter())->send_pdf_download(
			$content,
			sanitize_file_name($number) . '.pdf'
		);
	}

	public function get_admin_download_url($refund) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wpsb_download_credit_note',
					'refund_id' => (int) $refund->get_id(),
				),
				admin_url('admin-post.php')
			),
			'wpsb_download_credit_note_' . (int) $refund->get_id()
		);
	}

	public function render_customer_downloads($order) {
		$refunds = is_object($order) && method_exists($order, 'get_refunds') ? $order->get_refunds() : array();
		$links = array();
		foreach ($refunds as $refund) {
			$number = $this->numbers->ensure_refund_number($refund);
			if (is_wp_error($number)) {
				continue;
			}
			$links[] = sprintf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url($this->get_customer_download_url($order, $refund)),
				esc_html(sprintf(__('Stornobeleg %s (PDF)', 'wp-small-business'), $number))
			);
		}
		if (empty($links)) {
			return;
		}
		echo '<section class="woocommerce-order-credit-notes"><h2>' . esc_html__('Stornobelege', 'wp-small-business') . '</h2><ul>' . implode('', $links) . '</ul></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function filter_refund_email_attachments($attachments, $email_id, $object, $email = null) {
		$attachments = is_array($attachments) ? $attachments : array();
		$settings = $this->admin->get_credit_note_document_settings();
		if (
			!in_array($email_id, array('customer_refunded_order', 'customer_partially_refunded_order'), true)
			|| (string) $settings['attach_credit_note_to_refund_email'] !== '1'
			|| !($object instanceof WC_Order)
		) {
			return $attachments;
		}

		$refund = is_object($email) && isset($email->refund) && $email->refund instanceof WC_Order_Refund
			? $email->refund
			: null;
		if (!$refund) {
			$refunds = $object->get_refunds();
			$refund = is_array($refunds) && !empty($refunds) ? reset($refunds) : null;
		}
		if (!($refund instanceof WC_Order_Refund)) {
			error_log(
				sprintf(
					'WP Small Business could not resolve refund for email %s on order %d.',
					(string) $email_id,
					(int) $object->get_id()
				)
			);
			return $attachments;
		}
		$path = $this->get_or_create_pdf_path($refund);
		if (is_wp_error($path)) {
			$this->log_error($refund, $path);
			return $attachments;
		}
		if (!in_array($path, $attachments, true)) {
			$attachments[] = $path;
		}
		return $attachments;
	}

	public function mark_deleted_refund($order_id, $order = null) {
		$order = $order instanceof WC_Order_Refund ? $order : $this->get_refund((int) $order_id);
		if (!$order) {
			return;
		}
		$number = $this->numbers->get_refund_number($order);
		if ($number === '') {
			return;
		}
		$order->update_meta_data(self::META_STATE, 'deleted');
		$order->save();
		$registry = get_option('wp_small_business_deleted_credit_notes', array());
		$registry = is_array($registry) ? $registry : array();
		$registry[$number] = array(
			'refund_id' => (int) $order->get_id(),
			'parent_id' => (int) $order->get_parent_id(),
			'date' => $order->get_date_created() ? $order->get_date_created()->format('Y-m-d') : current_time('Y-m-d'),
			'gross' => abs((float) $order->get_amount()),
			'vat' => abs((float) $order->get_total_tax()),
			'state' => 'deleted',
			'deleted_at' => (string) current_time('timestamp'),
		);
		update_option('wp_small_business_deleted_credit_notes', $registry, false);
	}

	private function build_context($refund, $number) {
		$order = $this->get_parent_order($refund);
		if (!$order) {
			return new WP_Error('credit_note_parent_missing', __('Ursprungsbestellung der Rückerstattung konnte nicht geladen werden.', 'wp-small-business'));
		}
		$settings = $this->admin->get_credit_note_document_settings();
		$date = $refund->get_date_created();
		$timestamp = is_object($date) && method_exists($date, 'getTimestamp') ? (int) $date->getTimestamp() : time();
		$invoice_number = trim((string) $order->get_meta('_wp_small_business_invoice_number', true));
		$reference = $invoice_number !== ''
			? $invoice_number
			: (method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id());
		$invoice_date = $order->get_meta('_wp_small_business_invoice_issued_at', true);
		$invoice_date = $invoice_date
			? (int) $invoice_date
			: ($order->get_date_created() ? (int) $order->get_date_created()->getTimestamp() : $timestamp);

		$items = array();
		foreach (array('line_item', 'shipping', 'fee') as $item_type) {
			foreach ($refund->get_items($item_type) as $item) {
				$total = abs((float) (method_exists($item, 'get_total') ? $item->get_total() : 0));
				$quantity = method_exists($item, 'get_quantity') ? abs((float) $item->get_quantity()) : 1;
				$quantity = $quantity > 0 ? $quantity : 1;
				$items[] = array(
					'name' => method_exists($item, 'get_name') ? (string) $item->get_name() : ucfirst($item_type),
					'qty' => (string) $quantity,
					'unit_price' => $this->admin->format_invoice_document_price(-$total / $quantity),
					'total' => $this->admin->format_invoice_document_price(-$total),
				);
			}
		}
		$tax = abs((float) $refund->get_total_tax());
		if (!empty($items) && $tax > 0) {
			$items[] = array(
				'name' => __('Umsatzsteuer', 'wp-small-business'),
				'qty' => '1',
				'unit_price' => $this->admin->format_invoice_document_price(-$tax),
				'total' => $this->admin->format_invoice_document_price(-$tax),
			);
		}
		$amount = abs((float) $refund->get_amount());
		if (empty($items)) {
			$items[] = array(
				'name' => __('Erstattung', 'wp-small-business'),
				'qty' => '1',
				'unit_price' => $this->admin->format_invoice_document_price(-$amount),
				'total' => $this->admin->format_invoice_document_price(-$amount),
			);
		}
		$reason = trim((string) $refund->get_reason());
		$reference_text = sprintf(
			__('zu Rechnung %1$s vom %2$s%3$s', 'wp-small-business'),
			$reference,
			$this->admin->format_invoice_document_date($invoice_date),
			$reason !== '' ? '; ' . sprintf(__('Grund: %s', 'wp-small-business'), $reason) : ''
		);
		$title = (string) apply_filters(
			'wp_small_business_credit_note_title',
			$settings['credit_note_title'],
			$refund,
			$order
		);

		return array(
			'company_name' => (string) $settings['company_name'],
			'company_lines_html' => $this->lines_to_html((string) $settings['company_lines']),
			'bank_account_name' => (string) $settings['bank_account_name'],
			'bank_name' => (string) $settings['bank_name'],
			'iban' => (string) $settings['iban'],
			'bic' => (string) $settings['bic'],
			'account_number' => (string) $settings['account_number'],
			'sort_code' => (string) $settings['sort_code'],
			'logo_url' => (string) $settings['logo_url'],
			'logo_width' => (int) $settings['logo_width'],
			'logo_height' => (int) $settings['logo_height'],
			'has_logo' => !empty($settings['logo_url']),
			'invoice_label' => $title !== '' ? $title : __('Storno', 'wp-small-business'),
			'date_label' => __('Erstattungsdatum', 'wp-small-business'),
			'bill_to_label' => __('Kunde/Kundin', 'wp-small-business'),
			'item_label' => __('Position', 'wp-small-business'),
			'qty_label' => __('Menge', 'wp-small-business'),
			'unit_price_label' => __('Einzelpreis', 'wp-small-business'),
			'total_label' => __('Gesamt', 'wp-small-business'),
			'shipping_label' => __('Versandkosten', 'wp-small-business'),
			'invoice_number' => (string) $number,
			'date' => $this->admin->format_invoice_document_date($timestamp),
			'customer_name' => $order->get_formatted_billing_full_name(),
			'customer_lines_html' => $this->admin->build_customer_address_html_from_order($order),
			'header_text_html' => nl2br(esc_html($reference_text)),
			'footer_text_html' => nl2br(esc_html((string) $settings['footer_text'])),
			'items' => $items,
			'shipping_total' => '',
			'grand_total' => $this->admin->format_invoice_document_price(-$amount),
			'preview_source_hint' => '',
		);
	}

	private function validate_refund_total($refund) {
		$order = $this->get_parent_order($refund);
		if (!$order) {
			return new WP_Error('credit_note_parent_missing', __('Ursprungsbestellung fehlt.', 'wp-small-business'));
		}
		$sum = 0.0;
		foreach ($order->get_refunds() as $existing) {
			$sum += abs((float) $existing->get_amount());
		}
		if ($sum > (float) $order->get_total() + 0.01) {
			return new WP_Error('credit_note_refund_total_exceeded', __('Die Summe der Erstattungen übersteigt den Rechnungsbetrag.', 'wp-small-business'));
		}
		return true;
	}

	private function get_customer_download_url($order, $refund) {
		$args = array(
			'action' => 'wpsb_download_credit_note',
			'refund_id' => (int) $refund->get_id(),
		);
		if (method_exists($order, 'get_order_key')) {
			$args['key'] = (string) $order->get_order_key();
		}
		return wp_nonce_url(
			add_query_arg($args, admin_url('admin-post.php')),
			'wpsb_download_credit_note_' . (int) $refund->get_id()
		);
	}

	private function can_download_order($order) {
		if (current_user_can('edit_shop_orders')) {
			return true;
		}
		$user_id = get_current_user_id();
		if ($user_id > 0 && (int) $order->get_customer_id() === $user_id) {
			return true;
		}
		$key = isset($_REQUEST['key']) ? sanitize_text_field(wp_unslash($_REQUEST['key'])) : '';
		return $key !== '' && hash_equals((string) $order->get_order_key(), $key);
	}

	private function get_refund($refund_id) {
		$refund = $refund_id > 0 && function_exists('wc_get_order') ? wc_get_order($refund_id) : false;
		return $refund instanceof WC_Order_Refund ? $refund : false;
	}

	private function get_parent_order($refund) {
		$parent_id = (int) $refund->get_parent_id();
		$order = $parent_id > 0 && function_exists('wc_get_order') ? wc_get_order($parent_id) : false;
		return $order instanceof WC_Order ? $order : false;
	}

	private function lines_to_html($lines) {
		return nl2br(esc_html((string) $lines));
	}

	private function log_error($refund, $error) {
		error_log(
			sprintf(
				'WP Small Business credit note PDF failed for refund %d [%s]: %s',
				(int) $refund->get_id(),
				$error->get_error_code(),
				$error->get_error_message()
			)
		);
	}
}
