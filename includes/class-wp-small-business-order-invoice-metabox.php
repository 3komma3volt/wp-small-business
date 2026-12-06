<?php
/**
 * WooCommerce order invoice metabox and protected actions.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Order_Invoice_Metabox {
	/**
	 * Invoice admin service.
	 *
	 * @var WP_Small_Business_Admin
	 */
	private $admin;

	/**
	 * @var WP_Small_Business_Credit_Note_PDF_Service|null
	 */
	private $credit_note_pdfs;

	/**
	 * @param WP_Small_Business_Admin $admin Invoice admin service.
	 * @param WP_Small_Business_Credit_Note_PDF_Service|null $credit_note_pdfs Credit-note service.
	 */
	public function __construct($admin, $credit_note_pdfs = null) {
		$this->admin = $admin;
		$this->credit_note_pdfs = $credit_note_pdfs;
	}

	/**
	 * Registers metabox, actions and notices.
	 */
	public function register_hooks() {
		add_action('add_meta_boxes', array($this, 'register_meta_box'));
		add_action('admin_notices', array($this, 'render_admin_notice'));
		add_action('admin_post_wpsb_create_order_invoice', array($this, 'handle_create'));
		add_action('admin_post_wpsb_download_order_invoice', array($this, 'handle_download'));
	}

	/**
	 * Registers the order invoice metabox on the WooCommerce screen.
	 */
	public function register_meta_box() {
		$screen_id = function_exists('wc_get_page_screen_id')
			? wc_get_page_screen_id('shop-order')
			: 'shop_order';
		$screen_id = $screen_id !== '' ? $screen_id : 'shop_order';

		add_meta_box(
			'wpsb-pdf-invoice',
			__('PDF-Rechnung', 'wp-small-business'),
			array($this, 'render_meta_box'),
			$screen_id,
			'side',
			'default'
		);
	}

	/**
	 * Renders the metabox for a classic or HPOS WooCommerce order screen.
	 *
	 * @param WP_Post|WC_Order $context Screen callback context.
	 */
	public function render_meta_box($context) {
		$order = $this->get_order_from_context($context);
		if (!$order) {
			echo '<p>' . esc_html__('Bestellung konnte nicht geladen werden.', 'wp-small-business') . '</p>';
			return;
		}

		$details = $this->admin->get_order_invoice_pdf_details($order);
		$invoice_exists = $details['exists']
			|| (string) $details['number'] !== ''
			|| (string) $details['relative_path'] !== ''
			|| (int) $details['issued_at'] > 0;
		if ($invoice_exists) {
			$this->render_existing_invoice($order, $details);
		} else {
			$this->render_create_link($order);
		}

		$this->render_credit_notes($order);
	}

	/**
	 * Handles invoice creation from the metabox.
	 */
	public function handle_create() {
		$order = $this->get_authorized_order_from_request('GET', 'wpsb_create_order_invoice');
		if (is_wp_error($order)) {
			wp_die(esc_html($order->get_error_message()));
		}

		try {
			$result = $this->admin->get_or_create_invoice_pdf_path($order);
		} catch (Throwable $exception) {
			$this->log_creation_error(
				$order,
				'exception',
				$exception->getMessage()
			);
			$this->redirect_to_order($order, 'create_failed', 'exception');
		}

		if (is_wp_error($result)) {
			$this->log_creation_error(
				$order,
				$result->get_error_code(),
				$result->get_error_message()
			);
			$this->redirect_to_order($order, 'create_failed', $result->get_error_code());
		}

		$this->redirect_to_order($order, 'created');
	}

	/**
	 * Sends an existing invoice PDF through a protected admin endpoint.
	 */
	public function handle_download() {
		$order = $this->get_authorized_order_from_request('GET', 'wpsb_download_order_invoice');
		if (is_wp_error($order)) {
			wp_die(esc_html($order->get_error_message()));
		}

		try {
			$pdf_path = $this->admin->get_or_create_invoice_pdf_path($order);
		} catch (Throwable $exception) {
			$this->log_creation_error(
				$order,
				'exception',
				$exception->getMessage()
			);
			$this->redirect_to_order($order, 'create_failed', 'exception');
		}

		if (is_wp_error($pdf_path)) {
			$this->log_creation_error($order, $pdf_path->get_error_code(), $pdf_path->get_error_message());
			$this->redirect_to_order($order, 'create_failed', $pdf_path->get_error_code());
		}

		$details = $this->admin->get_order_invoice_pdf_details($order);
		$exporter = new WP_Small_Business_PDF_Exporter();
		$result = $exporter->send_pdf_file(
			(string) $pdf_path,
			$this->admin->get_invoice_download_filename($order, (string) $details['number'])
		);
		if (is_wp_error($result)) {
			$this->log_creation_error($order, $result->get_error_code(), $result->get_error_message());
			$this->redirect_to_order($order, 'read_failed');
		}
	}

	/**
	 * Renders a notice after a metabox action.
	 */
	public function render_admin_notice() {
		if (!isset($_GET['wpsb_invoice_notice'])) {
			return;
		}

		$notice = sanitize_key(wp_unslash($_GET['wpsb_invoice_notice']));
		$messages = array(
			'created' => array('success', __('PDF-Rechnung wurde erstellt.', 'wp-small-business')),
			'create_failed' => array('error', $this->get_creation_error_message()),
			'read_failed' => array('error', __('Das gespeicherte PDF-Rechnungsdokument konnte nicht gelesen werden.', 'wp-small-business')),
		);
		if (!isset($messages[$notice])) {
			return;
		}

		?>
		<div class="notice notice-<?php echo esc_attr($messages[$notice][0]); ?> is-dismissible">
			<p><?php echo esc_html($messages[$notice][1]); ?></p>
		</div>
		<?php
	}

	/**
	 * @param WC_Order             $order   WooCommerce order.
	 * @param array<string, mixed> $details Invoice details.
	 */
	private function render_existing_invoice($order, $details) {
		?>
		<?php if ($details['number'] !== '') : ?>
			<p><strong><?php echo esc_html__('Rechnungsnummer:', 'wp-small-business'); ?></strong> <?php echo esc_html((string) $details['number']); ?></p>
		<?php endif; ?>
		<?php if ((int) $details['issued_at'] > 0) : ?>
			<p><strong><?php echo esc_html__('Erstellt:', 'wp-small-business'); ?></strong> <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $details['issued_at'])); ?></p>
		<?php endif; ?>
		<?php
		$download_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wpsb_download_order_invoice',
					'order_id' => (int) $order->get_id(),
				),
				admin_url('admin-post.php')
			),
			'wpsb_download_order_invoice_' . (int) $order->get_id()
		);
		?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url($download_url); ?>"><?php echo esc_html__('PDF-Rechnung herunterladen', 'wp-small-business'); ?></a>
		</p>
		<?php
	}

	/**
	 * @param WC_Order $order WooCommerce order.
	 */
	private function render_create_link($order) {
		$create_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wpsb_create_order_invoice',
					'order_id' => (int) $order->get_id(),
				),
				admin_url('admin-post.php')
			),
			'wpsb_create_order_invoice_' . (int) $order->get_id()
		);
		?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url($create_url); ?>"><?php echo esc_html__('PDF-Rechnung erstellen', 'wp-small-business'); ?></a>
		</p>
		<?php
	}

	/**
	 * Renders one protected PDF button per refund.
	 *
	 * @param WC_Order $order Order.
	 */
	private function render_credit_notes($order) {
		if (!$this->credit_note_pdfs || !method_exists($order, 'get_refunds')) {
			return;
		}
		$refunds = $order->get_refunds();
		if (empty($refunds)) {
			return;
		}
		echo '<hr><h4>' . esc_html__('Stornobelege', 'wp-small-business') . '</h4>';
		foreach ($refunds as $refund) {
			$number = (string) $refund->get_meta(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER, true);
			?>
			<p>
				<a class="button" href="<?php echo esc_url($this->credit_note_pdfs->get_admin_download_url($refund)); ?>">
					<?php echo esc_html(sprintf(__('Stornobeleg (PDF): %s', 'wp-small-business'), $number)); ?>
				</a>
			</p>
			<?php
		}
	}

	/**
	 * Returns a specific creation failure message from the redirect result.
	 *
	 * @return string
	 */
	private function get_creation_error_message() {
		$error_code = isset($_GET['wpsb_invoice_error'])
			? sanitize_key(wp_unslash($_GET['wpsb_invoice_error']))
			: '';
		$messages = array(
			'invoice_number_unavailable' => __('PDF-Rechnung konnte nicht erstellt werden: Die Rechnungsnummer konnte nicht vergeben werden.', 'wp-small-business'),
			'invoice_template_missing' => __('PDF-Rechnung konnte nicht erstellt werden: Kein gültiges Rechnungstemplate wurde gefunden.', 'wp-small-business'),
			'invoice_items_missing' => __('PDF-Rechnung konnte nicht erstellt werden: Die Bestellung enthält keine abrechenbaren Positionen.', 'wp-small-business'),
			'pdf_engine_missing' => __('PDF-Rechnung konnte nicht erstellt werden: Die PDF-Engine ist nicht verfügbar.', 'wp-small-business'),
			'pdf_render_failed' => __('PDF-Rechnung konnte nicht erstellt werden: Das PDF konnte nicht gerendert werden.', 'wp-small-business'),
			'invoice_storage_unavailable' => __('PDF-Rechnung konnte nicht erstellt werden: Das geschützte Zielverzeichnis ist nicht verfügbar oder nicht beschreibbar.', 'wp-small-business'),
			'invoice_storage_failed' => __('PDF-Rechnung konnte nicht erstellt werden: Die PDF-Datei konnte nicht im Zielverzeichnis gespeichert werden.', 'wp-small-business'),
			'invoice_storage_invalid_path' => __('PDF-Rechnung konnte nicht erstellt werden: Der gespeicherte Zielpfad ist ungültig oder liegt außerhalb des sicheren Verzeichnisses.', 'wp-small-business'),
			'invoice_pdf_unreadable' => __('PDF-Rechnung konnte nicht erstellt werden: Die gespeicherte Datei ist nicht lesbar.', 'wp-small-business'),
			'invoice_order_invalid' => __('PDF-Rechnung konnte nicht erstellt werden: Die Bestellung konnte nicht für die Rechnung verarbeitet werden.', 'wp-small-business'),
			'invoice_generation_exception' => __('PDF-Rechnung konnte nicht erstellt werden: Während der Erzeugung ist ein Fehler aufgetreten. Details stehen im Serverfehlerprotokoll.', 'wp-small-business'),
			'exception' => __('PDF-Rechnung konnte wegen eines internen Fehlers nicht erstellt werden.', 'wp-small-business'),
		);

		return isset($messages[$error_code])
			? $messages[$error_code]
			: __('PDF-Rechnung konnte nicht erstellt werden. Details wurden in das Serverfehlerprotokoll geschrieben.', 'wp-small-business');
	}

	/**
	 * Writes invoice creation errors to the server log.
	 *
	 * @param WC_Order $order   WooCommerce order.
	 * @param string   $code    Error code.
	 * @param string   $message Error message.
	 */
	private function log_creation_error($order, $code, $message) {
		error_log(
			sprintf(
				'WP Small Business invoice creation failed for order %d [%s]: %s',
				(int) $order->get_id(),
				(string) $code,
				(string) $message
			)
		);
	}

	/**
	 * Resolves and authorizes an order request.
	 *
	 * @param string $method       Request method.
	 * @param string $nonce_action Nonce action prefix.
	 *
	 * @return WC_Order|WP_Error
	 */
	private function get_authorized_order_from_request($method, $nonce_action) {
		if (!current_user_can('edit_shop_orders')) {
			return new WP_Error('forbidden', __('Keine Berechtigung für diese Rechnungsaktion.', 'wp-small-business'));
		}

		$request = $method === 'POST' ? $_POST : $_GET;
		$order_id = isset($request['order_id']) ? absint(wp_unslash($request['order_id'])) : 0;
		if ($order_id < 1) {
			return new WP_Error('invalid_order', __('Ungültige Bestellung.', 'wp-small-business'));
		}

		check_admin_referer($nonce_action . '_' . $order_id);
		$order = function_exists('wc_get_order') ? wc_get_order($order_id) : false;
		if (!($order instanceof WC_Order)) {
			return new WP_Error('missing_order', __('Bestellung konnte nicht geladen werden.', 'wp-small-business'));
		}
		if (method_exists($order, 'get_type') && $order->get_type() !== 'shop_order') {
			return new WP_Error('invalid_order_type', __('Der Datensatz ist keine WooCommerce-Bestellung.', 'wp-small-business'));
		}

		return $order;
	}

	/**
	 * Resolves an order from the HPOS order or classic post callback context.
	 *
	 * @param mixed $context Screen callback context.
	 *
	 * @return WC_Order|false
	 */
	private function get_order_from_context($context) {
		$order_id = 0;
		if ($context instanceof WC_Order) {
			$order_id = (int) $context->get_id();
		} elseif (is_object($context) && isset($context->ID)) {
			$order_id = (int) $context->ID;
		}

		$order = $order_id > 0 && function_exists('wc_get_order') ? wc_get_order($order_id) : false;
		return $order instanceof WC_Order ? $order : false;
	}

	/**
	 * Redirects back to the order edit screen with an action result.
	 *
	 * @param WC_Order $order  WooCommerce order.
	 * @param string   $notice Notice key.
	 */
	private function redirect_to_order($order, $notice, $error_code = '') {
		$url = method_exists($order, 'get_edit_order_url')
			? $order->get_edit_order_url()
			: admin_url('admin.php?page=wc-orders&action=edit&id=' . (int) $order->get_id());
		$url = add_query_arg('wpsb_invoice_notice', sanitize_key($notice), $url);
		if ($error_code !== '') {
			$url = add_query_arg('wpsb_invoice_error', sanitize_key($error_code), $url);
		}
		wp_safe_redirect($url);
		exit;
	}
}
