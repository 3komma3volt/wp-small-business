<?php

class Test_WP_Small_Business_Order_Invoice_Metabox extends WP_UnitTestCase {
	/**
	 * @var WC_Order
	 */
	private $order;

	/**
	 * @var string
	 */
	private $pdf_path = '';

	public function setUp(): void {
		parent::setUp();
		$this->order = wc_create_order();
	}

	public function tearDown(): void {
		if ($this->pdf_path !== '' && file_exists($this->pdf_path)) {
			unlink($this->pdf_path);
		}
		$this->order->delete(true);
		parent::tearDown();
	}

	public function test_metabox_shows_create_then_download_and_falls_back_if_file_is_deleted() {
		$metabox = new WP_Small_Business_Order_Invoice_Metabox(new WP_Small_Business_Admin());

		$html = $this->render_metabox($metabox);
		$this->assertStringContainsString('PDF-Rechnung erstellen', $html);
		$this->assertStringNotContainsString('PDF-Rechnung herunterladen', $html);
		$this->assertStringContainsString('action=wpsb_create_order_invoice', $html);
		$this->assertStringNotContainsString('<form', $html);

		$upload_dir = wp_upload_dir();
		$invoice_dir = trailingslashit($upload_dir['basedir']) . 'wp-small-business/private/invoices/';
		wp_mkdir_p($invoice_dir);
		$this->pdf_path = $invoice_dir . 'metabox-test-' . (int) $this->order->get_id() . '.pdf';
		file_put_contents($this->pdf_path, "%PDF-1.4\n");

		$this->order->update_meta_data('_wp_small_business_invoice_number', 'RE-TEST-1');
		$this->order->update_meta_data('_wp_small_business_invoice_issued_at', '1733428800');
		$this->order->update_meta_data('_wp_small_business_invoice_pdf_path', basename($this->pdf_path));
		$this->order->save();

		$html = $this->render_metabox($metabox);
		$this->assertStringContainsString('PDF-Rechnung herunterladen', $html);
		$this->assertStringContainsString('RE-TEST-1', $html);

		unlink($this->pdf_path);
		$html = $this->render_metabox($metabox);
		$this->assertStringContainsString('PDF-Rechnung herunterladen', $html);
		$this->assertStringContainsString('RE-TEST-1', $html);
		$this->assertStringNotContainsString('PDF-Rechnung erstellen', $html);
	}

	public function test_existing_invoice_pdf_path_is_reused_without_regeneration() {
		$admin = new WP_Small_Business_Admin();
		$upload_dir = wp_upload_dir();
		$invoice_dir = trailingslashit($upload_dir['basedir']) . 'wp-small-business/private/invoices/';
		wp_mkdir_p($invoice_dir);
		$this->pdf_path = $invoice_dir . 'immutable-test-' . (int) $this->order->get_id() . '.pdf';
		$content = "%PDF-1.4\nimmutable-test\n";
		file_put_contents($this->pdf_path, $content);

		$this->order->update_meta_data('_wp_small_business_invoice_number', 'RE-IMMUTABLE-1');
		$this->order->update_meta_data('_wp_small_business_invoice_issued_at', '1733428800');
		$this->order->update_meta_data('_wp_small_business_invoice_pdf_path', basename($this->pdf_path));
		$this->order->save();

		$this->assertSame($this->pdf_path, $admin->get_or_create_invoice_pdf_path($this->order));
		$this->assertSame($content, file_get_contents($this->pdf_path));
	}

	public function test_missing_issued_invoice_pdf_is_regenerated_at_same_path_without_changing_document_identity() {
		$admin = new WP_Small_Business_Admin();
		$item = new WC_Order_Item_Product();
		$item->set_name('Regenerierungstest');
		$item->set_quantity(1);
		$item->set_subtotal(10);
		$item->set_total(10);
		$this->order->add_item($item);

		$upload_dir = wp_upload_dir();
		$invoice_dir = trailingslashit($upload_dir['basedir']) . 'wp-small-business/private/invoices/';
		wp_mkdir_p($invoice_dir);
		$missing_name = 'missing-issued-' . (int) $this->order->get_id() . '.pdf';
		$this->pdf_path = $invoice_dir . $missing_name;
		$this->order->update_meta_data('_wp_small_business_invoice_number', 'RE-MISSING-1');
		$this->order->update_meta_data('_wp_small_business_invoice_issued_at', '1733428800');
		$this->order->update_meta_data('_wp_small_business_invoice_pdf_path', $missing_name);
		$this->order->save();

		$result = $admin->get_or_create_invoice_pdf_path($this->order);

		$this->assertSame($this->pdf_path, $result);
		$this->assertFileExists($this->pdf_path);
		$this->assertGreaterThan(0, filesize($this->pdf_path));
		$this->assertSame('RE-MISSING-1', $this->order->get_meta('_wp_small_business_invoice_number', true));
		$this->assertSame('1733428800', $this->order->get_meta('_wp_small_business_invoice_issued_at', true));
		$this->assertSame($missing_name, $this->order->get_meta('_wp_small_business_invoice_pdf_path', true));
	}

	public function test_metabox_uses_woocommerce_order_screen_id() {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();
		$metabox = new WP_Small_Business_Order_Invoice_Metabox(new WP_Small_Business_Admin());
		$metabox->register_meta_box();

		$screen_id = wc_get_page_screen_id('shop-order');
		$this->assertArrayHasKey('wpsb-pdf-invoice', $wp_meta_boxes[$screen_id]['side']['default']);
	}

	private function render_metabox($metabox) {
		ob_start();
		$metabox->render_meta_box($this->order);
		return (string) ob_get_clean();
	}
}
