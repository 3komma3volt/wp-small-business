<?php

class Test_WP_Small_Business_Invoice_Date_Format extends WP_UnitTestCase {
	/**
	 * @var mixed
	 */
	private $original_numbering;

	/**
	 * @var mixed
	 */
	private $original_wp_date_format;

	public function setUp(): void {
		parent::setUp();
		$this->original_numbering       = get_option('wp_small_business_invoice_numbering', null);
		$this->original_wp_date_format  = get_option('date_format', null);
	}

	public function tearDown(): void {
		$this->restore_option('wp_small_business_invoice_numbering', $this->original_numbering);
		$this->restore_option('date_format', $this->original_wp_date_format);
		parent::tearDown();
	}

	public function test_document_date_uses_numbering_date_format() {
		update_option('date_format', 'j. F Y');
		update_option('wp_small_business_invoice_numbering', array('date_format' => 'Y-m-d'));

		$admin = new WP_Small_Business_Admin();

		$this->assertSame('2026-12-05', $admin->format_invoice_document_date(strtotime('2026-12-05 12:00:00')));
	}

	public function test_document_date_falls_back_to_wordpress_format_for_empty_value() {
		update_option('date_format', 'd.m.Y');
		update_option('wp_small_business_invoice_numbering', array('date_format' => ''));

		$admin = new WP_Small_Business_Admin();

		$this->assertSame('05.12.2026', $admin->format_invoice_document_date(strtotime('2026-12-05 12:00:00')));
	}

	private function restore_option($name, $value) {
		if ($value === null) {
			delete_option($name);
			return;
		}

		update_option($name, $value);
	}
}
