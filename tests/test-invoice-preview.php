<?php

class Test_WP_Small_Business_Invoice_Preview extends WP_UnitTestCase {
	/**
	 * @var array<int, int>
	 */
	private $order_ids = array();

	/**
	 * @var array<int, string>
	 */
	private $pdf_paths = array();

	public function tearDown(): void {
		foreach ($this->pdf_paths as $pdf_path) {
			if (file_exists($pdf_path)) {
				unlink($pdf_path);
			}
		}
		foreach ($this->order_ids as $order_id) {
			$order = wc_get_order($order_id);
			if ($order) {
				$order->delete(true);
			}
		}

		$this->pdf_paths = array();
		$this->order_ids = array();
		parent::tearDown();
	}

	public function test_preview_uses_current_billing_address_after_order_change() {
		$order = $this->create_invoiced_order('RE-PREVIEW-ADDRESS', 1893456000, '2026-12-01 10:00:00');
		$order->set_billing_address_1('Alte Straße 1');
		$order->set_billing_postcode('10115');
		$order->set_billing_city('Altstadt');
		$order->save();

		$order->set_billing_address_1('Neue Straße');
		$order->set_billing_address_2('27');
		$order->set_billing_postcode('50667');
		$order->set_billing_city('Neustadt');
		$order->save();

		$preview = $this->get_preview_data();

		$this->assertSame('RE-PREVIEW-ADDRESS', $preview['invoice_number']);
		$this->assertContains('Neue Straße 27', $preview['customer_lines']);
		$this->assertContains('50667 Neustadt', $preview['customer_lines']);
		$this->assertNotContains('Alte Straße 1', $preview['customer_lines']);
	}

	public function test_preview_uses_latest_invoice_by_issue_timestamp() {
		$this->create_invoiced_order('RE-PREVIEW-NEWER-ORDER', 1893456000, '2027-12-01 10:00:00');
		$this->create_invoiced_order('RE-PREVIEW-LATEST-INVOICE', 1893542400, '2026-01-01 10:00:00');

		$preview = $this->get_preview_data();

		$this->assertSame('RE-PREVIEW-LATEST-INVOICE', $preview['invoice_number']);
	}

	public function test_preview_does_not_modify_stored_invoice_pdf() {
		$order = $this->create_invoiced_order('RE-PREVIEW-IMMUTABLE', 1893628800, '2026-12-03 10:00:00');
		$upload_dir = wp_upload_dir();
		$invoice_dir = trailingslashit($upload_dir['basedir']) . 'wp-small-business/private/invoices/';
		wp_mkdir_p($invoice_dir);
		$pdf_path = $invoice_dir . 'preview-immutable-' . $order->get_id() . '.pdf';
		$content = "%PDF-1.4\nstored-preview-test\n";
		file_put_contents($pdf_path, $content);
		$this->pdf_paths[] = $pdf_path;
		$order->update_meta_data('_wp_small_business_invoice_pdf_path', basename($pdf_path));
		$order->save();

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'build_invoice_template_context');
		$method->setAccessible(true);
		$context = $method->invoke($admin, array());

		$this->assertSame('RE-PREVIEW-IMMUTABLE', $context['invoice_number']);
		$this->assertFileExists($pdf_path);
		$this->assertSame($content, file_get_contents($pdf_path));
	}

	private function create_invoiced_order($invoice_number, $issued_at, $created_at) {
		$order = wc_create_order();
		$this->order_ids[] = (int) $order->get_id();
		$order->set_date_created(new WC_DateTime($created_at));
		$order->set_billing_first_name('Max');
		$order->set_billing_last_name('Mustermann');
		$order->set_billing_address_1('Musterstraße 12');
		$order->set_billing_postcode('10115');
		$order->set_billing_city('Berlin');
		$order->set_billing_country('DE');
		$order->set_total(49);

		$item = new WC_Order_Item_Product();
		$item->set_name('Vorschautest');
		$item->set_quantity(1);
		$item->set_subtotal(49);
		$item->set_total(49);
		$order->add_item($item);

		$order->update_meta_data('_wp_small_business_invoice_number', $invoice_number);
		$order->update_meta_data('_wp_small_business_invoice_issued_at', (string) $issued_at);
		$order->save();

		return $order;
	}

	private function get_preview_data() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'get_invoice_preview_data');
		$method->setAccessible(true);

		return $method->invoke($admin);
	}
}
