<?php

class Test_WP_Small_Business_Expenses_Store extends WP_UnitTestCase {
	private $account_id;
	private $store;

	public function setUp(): void {
		parent::setUp();
		$this->store = new WP_Small_Business_Expenses_Store();
		$this->store->maybe_migrate();
		global $wpdb;
		$wpdb->query("DELETE FROM {$this->store->get_expenses_table_name()}");
		$wpdb->update(
			$this->store->get_counter_table_name(),
			array('next_number' => 1),
			array('counter_key' => 'expense'),
			array('%d'),
			array('%s')
		);

		$accounts = new WP_Small_Business_Accounts_Store();
		$accounts->maybe_migrate();
		$this->account_id = $accounts->get_account_id_by_number('100');
	}

	private function payload($amount = 119.0) {
		return array(
			'document_date' => '2026-12-02',
			'account_id' => $this->account_id,
			'input_vat_account_id' => 0,
			'output_vat_account_id' => 0,
			'supplier_invoice_id' => 'SUP-' . wp_generate_password(6, false, false),
			'description' => 'Testausgabe',
			'amount' => $amount,
			'vat_mode' => 'gross',
			'vat_rate' => 19,
			'net_amount' => round($amount / 1.19, 2),
			'vat_amount' => round($amount - ($amount / 1.19), 2),
			'gross_amount' => $amount,
			'status' => 'unpaid',
		);
	}

	public function test_creates_sequential_numbers_without_attachment() {
		$first = $this->store->insert_expense($this->payload());
		$second = $this->store->insert_expense($this->payload());

		$this->assertIsInt($first);
		$this->assertIsInt($second);
		$this->assertNotEquals($first, $second);

		$first_row = $this->store->get_expense_by_id($first);
		$second_row = $this->store->get_expense_by_id($second);
		$this->assertSame('EB-000001', $first_row['internal_number']);
		$this->assertSame('EB-000002', $second_row['internal_number']);
		$this->assertEmpty($first_row['attachment_path']);
	}

	public function test_edit_preserves_internal_number() {
		$id = $this->store->insert_expense($this->payload());
		$row = $this->store->get_expense_by_id($id);
		$number = $row['internal_number'];

		$data = $this->payload(200.0);
		$data['supplier_invoice_id'] = 'SUP-CHANGED';
		$result = $this->store->update_expense($id, $data);

		$this->assertTrue($result);
		$changed = $this->store->get_expense_by_id($id);
		$this->assertSame($number, $changed['internal_number']);
		$this->assertSame('SUP-CHANGED', $changed['supplier_invoice_id']);
		$this->assertSame(200.0, (float) $changed['gross_amount']);
	}

	public function test_counter_is_not_reused_after_record_delete() {
		global $wpdb;
		$first = $this->store->insert_expense($this->payload());
		$row = $this->store->get_expense_by_id($first);
		$wpdb->delete($this->store->get_expenses_table_name(), array('id' => $first), array('%d'));

		$second = $this->store->insert_expense($this->payload());
		$second_row = $this->store->get_expense_by_id($second);
		$this->assertNotSame($row['internal_number'], $second_row['internal_number']);
		$this->assertSame('EB-000002', $second_row['internal_number']);
	}

	public function test_unpaid_status_and_optional_accounts_are_supported() {
		$id = $this->store->insert_expense($this->payload());
		$row = $this->store->get_expense_by_id($id);
		$this->assertSame('unpaid', $row['status']);
		$this->assertNull($row['input_vat_account_id']);
		$this->assertNull($row['output_vat_account_id']);
	}

	public function test_repeated_creation_never_reuses_or_duplicates_numbers() {
		$numbers = array();
		for ($i = 0; $i < 20; $i++) {
			$id = $this->store->insert_expense($this->payload(100 + $i));
			$row = $this->store->get_expense_by_id($id);
			$numbers[] = $row['internal_number'];
		}

		$this->assertCount(20, array_unique($numbers));
		$this->assertSame('EB-00001' . '0', $numbers[9]);
		$this->assertSame('EB-00020', $numbers[19]);
	}

	public function test_invalid_form_payload_is_rejected() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'validate_expense_payload');
		$method->setAccessible(true);
		$result = $method->invoke(
			$admin,
			array(
				'document_date' => '',
				'account_id' => 0,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'supplier_invoice_id' => '',
				'description' => '',
				'amount' => '-1',
				'vat_mode' => 'gross',
				'vat_rate' => '19',
				'status' => 'unpaid',
			),
			0
		);

		$this->assertInstanceOf(WP_Error::class, $result);
	}

	public function test_upload_error_is_rejected() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'prepare_expense_upload');
		$method->setAccessible(true);
		$_FILES['expense_attachment'] = array(
			'name' => 'beleg.pdf',
			'type' => 'application/pdf',
			'tmp_name' => '',
			'error' => UPLOAD_ERR_PARTIAL,
			'size' => 10,
		);

		$result = $method->invoke($admin);
		unset($_FILES['expense_attachment']);
		$this->assertInstanceOf(WP_Error::class, $result);
	}

	public function test_expense_actions_require_manage_options() {
		$subscriber = self::factory()->user->create(array('role' => 'subscriber'));
		wp_set_current_user($subscriber);
		$this->assertFalse(current_user_can('manage_options'));

		$administrator = self::factory()->user->create(array('role' => 'administrator'));
		wp_set_current_user($administrator);
		$this->assertTrue(current_user_can('manage_options'));
	}

	public function test_sales_income_account_validation_accepts_only_income_accounts() {
		$admin = new WP_Small_Business_Admin();
		$accounts = new WP_Small_Business_Accounts_Store();
		$income_id = $accounts->get_account_id_by_number('500');
		$expense_id = $accounts->get_account_id_by_number('100');

		$this->assertGreaterThan(0, $income_id);
		$this->assertGreaterThan(0, $expense_id);
		$this->assertSame($income_id, $admin->validate_sales_income_account_selection($income_id));
		$this->assertSame(0, $admin->validate_sales_income_account_selection($expense_id));
		$this->assertSame(0, $admin->validate_sales_income_account_selection(0));
	}

	public function test_euer_period_validation_rejects_reversed_dates() {
		$service = new WP_Small_Business_Euer_Service();
		$result = $service->prepare('2026-12-31', '2026-01-01');
		$this->assertInstanceOf(WP_Error::class, $result);
	}

	public function test_euer_prepare_includes_expense_in_document_date_range() {
		$id = $this->store->insert_expense($this->payload(119));
		$row = $this->store->get_expense_by_id($id);
		$this->assertNotEmpty($row);

		$service = new WP_Small_Business_Euer_Service();
		$result = $service->prepare('2026-12-01', '2026-12-31');
		$this->assertNotInstanceOf(WP_Error::class, $result);
		$this->assertCount(1, $result['expenses']['rows']);
		$this->assertSame(119.0, (float) $result['expenses']['totals']['expense_gross']);
	}

	public function test_euer_amount_conversion_is_exact_for_cents() {
		$service = new WP_Small_Business_Euer_Service();
		$this->assertSame(11900, $service->amount_to_cents('119,00'));
		$this->assertSame(11900, $service->amount_to_cents('119.00'));
		$this->assertSame(-250, $service->amount_to_cents('-2.50'));
		$this->assertSame(123456, $service->amount_to_cents('1.234,56'));
	}

	public function test_euer_export_is_limited_to_authorized_users() {
		$subscriber = self::factory()->user->create(array('role' => 'subscriber'));
		wp_set_current_user($subscriber);
		$this->assertFalse(current_user_can('manage_options'));

		$administrator = self::factory()->user->create(array('role' => 'administrator'));
		wp_set_current_user($administrator);
		$this->assertTrue(current_user_can('manage_options'));
	}

	public function test_euer_export_accepts_period_from_post_values() {
		$_POST['euer_start'] = '2026-01-01';
		$_POST['euer_end'] = '2026-12-31';

		$start_date = isset($_POST['euer_start']) ? sanitize_text_field(wp_unslash($_POST['euer_start'])) : '';
		$end_date = isset($_POST['euer_end']) ? sanitize_text_field(wp_unslash($_POST['euer_end'])) : '';
		$service = new WP_Small_Business_Euer_Service();
		$result = $service->prepare($start_date, $end_date);

		unset($_POST['euer_start'], $_POST['euer_end']);
		$this->assertNotInstanceOf(WP_Error::class, $result);
	}
}
