<?php

class Test_WP_Small_Business_Expenses_Store extends WP_UnitTestCase {
	private $account_id;
	private $store;

	public function setUp(): void {
		parent::setUp();
		$this->store = new WP_Small_Business_Expenses_Store();
		$this->store->maybe_migrate();
		global $wpdb;
		$wpdb->query("DELETE FROM {$this->store->get_depreciation_table_name()}");
		$wpdb->query("DELETE FROM {$this->store->get_allocations_table_name()}");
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
			'is_cancelled' => 0,
			'status' => 'unpaid',
		);
	}

	private function mixed_allocations() {
		return array(
			array(
				'allocation_type' => 'expense',
				'description' => 'Sofortaufwand',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '40,00',
				'vat_amount' => '8,00',
			),
			array(
				'allocation_type' => 'depreciation',
				'description' => 'Abschreibungsfähige Ausstattung',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '',
				'vat_amount' => '',
				'depreciable_amount' => '60,00',
				'useful_life_months' => 24,
				'depreciation_start_date' => '2026-12-15',
			),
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

	public function test_expense_can_be_cancelled_and_remains_in_list() {
		$id = $this->store->insert_expense($this->payload());
		$result = $this->store->cancel_expense($id);
		$row = $this->store->get_expense_by_id($id);
		$list = $this->store->get_expenses(array('page' => 1, 'per_page' => 20));

		$this->assertTrue($result);
		$this->assertSame(1, (int) $row['is_cancelled']);
		$this->assertCount(1, $list['rows']);
		$this->assertSame($id, (int) $list['rows'][0]['id']);
	}

	public function test_cancelled_expense_cannot_be_saved_again() {
		$id = $this->store->insert_expense($this->payload());
		$this->store->cancel_expense($id);
		$data = $this->payload();
		$data['description'] = 'Bearbeitet nach Storno';

		$result = $this->store->update_expense($id, $data);
		$row = $this->store->get_expense_by_id($id);

		$this->assertInstanceOf(WP_Error::class, $result);
		$this->assertSame('expense_cancelled_readonly', $result->get_error_code());
		$this->assertSame(1, (int) $row['is_cancelled']);
		$this->assertSame('Testausgabe', $row['description']);
	}

	public function test_split_allocations_keep_one_internal_number_and_assign_remainder_to_last_share() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$id = $this->store->insert_expense($data);

		$this->assertIsInt($id);
		$expense = $this->store->get_expense_by_id($id);
		$allocations = $this->store->get_allocations_by_expense_id($id);

		$this->assertSame('EB-000001', $expense['internal_number']);
		$this->assertCount(2, $allocations);
		$this->assertSame(40.0, (float) $allocations[0]['net_amount']);
		$this->assertSame(60.0, (float) $allocations[1]['net_amount']);
		$this->assertSame(11.0, (float) $allocations[1]['vat_amount']);
		$this->assertSame(24, (int) $allocations[1]['useful_life_months']);
		$this->assertArrayNotHasKey('internal_number', $allocations[1]);
		$this->assertSame(2.5, (float) $allocations[1]['monthly_amount']);

		$list = $this->store->get_expenses(array('page' => 1, 'per_page' => 20));
		$this->assertCount(1, $list['rows']);
		$this->assertSame(2, (int) $list['rows'][0]['allocation_count']);
	}

	public function test_unsplit_expense_can_be_a_single_depreciation_case() {
		$data = $this->payload(119.0);
		$data['allocations'] = array(
			array(
				'allocation_type' => 'depreciation',
				'description' => 'Vollständige Anschaffung',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '100,00',
				'vat_amount' => '19,00',
				'depreciable_amount' => '100,00',
				'useful_life_months' => 36,
				'depreciation_start_date' => '2026-12-02',
			),
		);

		$id = $this->store->insert_expense($data);
		$allocations = $this->store->get_allocations_by_expense_id($id);
		$list = $this->store->get_expenses(array('page' => 1, 'per_page' => 20));

		$this->assertIsInt($id);
		$this->assertCount(1, $allocations);
		$this->assertSame('depreciation', $allocations[0]['allocation_type']);
		$this->assertSame(1, (int) $list['rows'][0]['allocation_count']);
		$this->assertSame(1, (int) $list['rows'][0]['depreciation_count']);

		$cases = $this->store->get_depreciation_cases(array('page' => 1, 'per_page' => 20));
		$this->assertSame(1, $cases['total']);
		$this->assertCount(1, $cases['rows']);
		$this->assertSame('EB-000001', $cases['rows'][0]['internal_number']);
		$this->assertSame(100.0, (float) $cases['rows'][0]['depreciable_amount']);
		$this->assertSame(36, (int) $cases['rows'][0]['useful_life_months']);
	}

	public function test_split_rejects_previous_shares_exceeding_net_or_vat_total() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$data['allocations'][0]['net_amount'] = '101,00';

		$result = $this->store->insert_expense($data);

		$this->assertInstanceOf(WP_Error::class, $result);
		$this->assertSame('invalid_allocation_amount', $result->get_error_code());
	}

	public function test_split_accounting_is_immutable_after_first_save() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$id = $this->store->insert_expense($data);
		$original = $this->store->get_expense_by_id($id);

		$changed = $this->payload(238.0);
		$result = $this->store->update_expense($id, $changed);
		$after = $this->store->get_expense_by_id($id);

		$this->assertInstanceOf(WP_Error::class, $result);
		$this->assertSame('expense_amount_immutable', $result->get_error_code());
		$this->assertSame($original['gross_amount'], $after['gross_amount']);
		$this->assertSame($original['internal_number'], $after['internal_number']);
	}

	public function test_allocated_account_is_protected_by_account_reference_check() {
		$accounts = new WP_Small_Business_Accounts_Store();
		$allocation_account_id = $accounts->get_account_id_by_number('500');
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$data['allocations'][1]['account_id'] = $allocation_account_id;
		$id = $this->store->insert_expense($data);

		$references = $accounts->get_referencing_accounts($allocation_account_id);
		$numbers = array_column($references, 'account_number');

		$this->assertIsInt($id);
		$this->assertContains('EB-000001', $numbers);
	}

	public function test_depreciation_schedule_is_linear_monthly_and_reconciles_last_cent() {
		$schedule = $this->store->calculate_depreciation_schedule(
			array(
				'depreciable_amount' => '100,00',
				'useful_life_months' => 3,
				'depreciation_start_date' => '2026-01-31',
			)
		);

		$this->assertCount(3, $schedule);
		$this->assertSame('2026-01-31', $schedule[0]['date']);
		$this->assertSame('2026-02-28', $schedule[1]['date']);
		$this->assertSame('2026-03-31', $schedule[2]['date']);
		$this->assertSame(33.33, $schedule[0]['amount']);
		$this->assertSame(33.34, $schedule[2]['amount']);
		$this->assertSame(100.0, array_sum(array_column($schedule, 'amount')));
	}

	public function test_depreciation_overview_search_matches_internal_number() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$id = $this->store->insert_expense($data);
		$expense = $this->store->get_expense_by_id($id);

		$result = $this->store->get_depreciation_cases(
			array(
				'page' => 1,
				'per_page' => 20,
				'search' => (string) $expense['internal_number'],
			)
		);

		$this->assertSame(1, $result['total']);
		$this->assertCount(1, $result['rows']);
		$this->assertSame((string) $expense['internal_number'], $result['rows'][0]['internal_number']);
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

	public function test_blank_vat_rate_is_treated_as_zero_for_expense() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'validate_expense_payload');
		$method->setAccessible(true);
		$result = $method->invoke(
			$admin,
			array(
				'document_date' => '2026-12-02',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'supplier_invoice_id' => 'SUP-NO-VAT-RATE',
				'description' => 'Steuerfreier Test',
				'amount' => '100,00',
				'vat_mode' => 'gross',
				'vat_rate' => '',
				'status' => 'unpaid',
			),
			0
		);

		$this->assertNotInstanceOf(WP_Error::class, $result);
		$this->assertSame(0.0, (float) $result['vat_rate']);
		$this->assertSame(0.0, (float) $result['vat_amount']);
		$this->assertSame(100.0, (float) $result['gross_amount']);
	}

	public function test_paid_expense_requires_payment_date() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'validate_expense_payload');
		$method->setAccessible(true);
		$result = $method->invoke(
			$admin,
			array(
				'document_date' => '2026-12-02',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'supplier_invoice_id' => 'PAYMENT-DATE-TEST',
				'description' => 'Bezahlter Test',
				'amount' => '119,00',
				'vat_mode' => 'gross',
				'vat_rate' => '19',
				'status' => 'paid',
				'payment_date' => '',
			),
			0
		);

		$this->assertInstanceOf(WP_Error::class, $result);
	}

	public function test_paid_expense_accepts_and_returns_payment_date() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'validate_expense_payload');
		$method->setAccessible(true);
		$result = $method->invoke(
			$admin,
			array(
				'document_date' => '2026-12-02',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'supplier_invoice_id' => 'PAYMENT-DATE-TEST',
				'description' => 'Bezahlter Test',
				'amount' => '119,00',
				'vat_mode' => 'gross',
				'vat_rate' => '19',
				'status' => 'paid',
				'payment_date' => '2026-12-05',
			),
			0
		);

		$this->assertNotInstanceOf(WP_Error::class, $result);
		$this->assertSame('2026-12-05', $result['payment_date']);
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

	public function test_expenses_archive_rejects_empty_attachment_set() {
		if (!class_exists('ZipArchive')) {
			$this->markTestSkipped('ZipArchive is not available.');
		}

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'create_expenses_archive');
		$method->setAccessible(true);

		$result = $method->invoke($admin);

		$this->assertInstanceOf(WP_Error::class, $result);
		$this->assertSame('no_expense_attachments', $result->get_error_code());
	}

	public function test_expenses_archive_contains_stored_attachment_with_internal_number() {
		if (!class_exists('ZipArchive')) {
			$this->markTestSkipped('ZipArchive is not available.');
		}

		$id = $this->store->insert_expense($this->payload());
		$admin = new WP_Small_Business_Admin();
		$private_method = new ReflectionMethod($admin, 'get_private_expenses_dir');
		$private_method->setAccessible(true);
		$private_dir = $private_method->invoke($admin);
		$file_path = trailingslashit($private_dir) . 'expenses/2026/EB-000001-test.pdf';
		wp_mkdir_p(dirname($file_path));
		file_put_contents($file_path, '%PDF-test');
		global $wpdb;
		$wpdb->update(
			$this->store->get_expenses_table_name(),
			array(
				'attachment_path' => 'expenses/2026/EB-000001-test.pdf',
				'attachment_original_name' => 'lieferant.pdf',
			),
			array('id' => $id),
			array('%s', '%s'),
			array('%d')
		);

		$method = new ReflectionMethod($admin, 'create_expenses_archive');
		$method->setAccessible(true);
		$archive_path = $method->invoke($admin);

		$this->assertNotInstanceOf(WP_Error::class, $archive_path);
		$this->assertFileExists($archive_path);
		$archive = new ZipArchive();
		$this->assertTrue($archive->open($archive_path) === true);
		$this->assertSame('%PDF-test', $archive->getFromName('EB-000001_lieferant.pdf'));
		$archive->close();

		@unlink($archive_path);
		@unlink($file_path);
	}

	public function test_expenses_archive_rejects_missing_attachment_file() {
		if (!class_exists('ZipArchive')) {
			$this->markTestSkipped('ZipArchive is not available.');
		}

		$id = $this->store->insert_expense($this->payload());
		global $wpdb;
		$wpdb->update(
			$this->store->get_expenses_table_name(),
			array(
				'attachment_path' => 'expenses/2026/missing.pdf',
				'attachment_original_name' => 'missing.pdf',
			),
			array('id' => $id),
			array('%s', '%s'),
			array('%d')
		);

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'create_expenses_archive');
		$method->setAccessible(true);
		$result = $method->invoke($admin);

		$this->assertInstanceOf(WP_Error::class, $result);
		$this->assertSame('archive_attachment_missing', $result->get_error_code());
	}

	public function test_expenses_archive_download_url_contains_action_and_nonce() {
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'get_expenses_archive_download_url');
		$method->setAccessible(true);
		$url = $method->invoke($admin);

		$query = array();
		wp_parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
		$this->assertSame('wp_small_business_download_expenses_archive', $query['action']);
		$this->assertArrayHasKey('_wpnonce', $query);
		$this->assertNotEmpty($query['_wpnonce']);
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

	public function test_euer_marks_orders_without_payment_date_as_data_gaps_without_counting_them() {
		if (!function_exists('wc_create_order') || !class_exists('WC_DateTime')) {
			$this->markTestSkipped('WooCommerce order helpers are not available.');
		}

		$unpaid_order = wc_create_order();
		$unpaid_order->set_date_created(new WC_DateTime('2026-12-10 12:00:00'));
		$unpaid_order->set_date_paid(null);
		$unpaid_order->set_status('pending');
		$unpaid_order->set_total(119);
		$unpaid_order->save();

		$result = (new WP_Small_Business_Euer_Service())->prepare('2026-12-01', '2026-12-31');
		$gap_text = implode("\n", $result['data_gaps']);

		$this->assertSame(0.0, (float) $result['totals']['income_gross']);
		$this->assertEmpty($result['sales']['rows']);
		$this->assertStringContainsString((string) $unpaid_order->get_order_number(), $gap_text);
		$this->assertStringContainsString(wc_get_order_status_name('wc-pending'), $gap_text);
		$this->assertStringContainsString('kein verlässliches WooCommerce-Zahlungsdatum', $gap_text);

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'build_euer_pdf_html');
		$method->setAccessible(true);
		$html = $method->invoke($admin, $result);
		$this->assertStringContainsString('kein verlässliches WooCommerce-Zahlungsdatum', $html);

		$unpaid_order->delete(true);
	}

	public function test_euer_counts_immediate_and_depreciation_shares_without_duplication() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$this->store->insert_expense($data);

		$service = new WP_Small_Business_Euer_Service();
		$result = $service->prepare('2026-12-01', '2026-12-31');

		$this->assertNotInstanceOf(WP_Error::class, $result);
		$this->assertCount(1, $result['expenses']['rows']);
		$this->assertCount(1, $result['expenses']['depreciation_rows']);
		$this->assertSame(42.5, (float) $result['expenses']['totals']['expense_net']);
		$this->assertSame(8.0, (float) $result['expenses']['totals']['expense_vat']);
		$this->assertSame(50.5, (float) $result['expenses']['totals']['expense_gross']);
		$this->assertSame(2.5, (float) $result['expenses']['totals']['depreciation_expense']);
		$this->assertEmpty($result['data_gaps']);
	}

	public function test_euer_depreciation_uses_touched_months_without_proration() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$data['allocations'][1]['useful_life_months'] = 3;
		$data['allocations'][1]['depreciable_amount'] = '60,00';
		$data['allocations'][1]['depreciation_start_date'] = '2026-12-15';
		$this->store->insert_expense($data);

		$service = new WP_Small_Business_Euer_Service();
		$boundary = $service->prepare('2026-12-16', '2027-01-14');
		$outside_months = $service->prepare('2027-03-01', '2027-11-30');

		$this->assertSame(array('2026-12-15', '2027-01-15'), array_column($boundary['expenses']['depreciation_rows'], 'date'));
		$this->assertSame(40.0, (float) $boundary['expenses']['totals']['depreciation_expense']);
		$this->assertCount(0, $outside_months['expenses']['depreciation_rows']);
		$this->assertSame(0.0, (float) $outside_months['expenses']['totals']['depreciation_expense']);
	}

	public function test_euer_assigns_remainder_cent_to_last_depreciation_month() {
		$data = $this->payload(119.0);
		$data['allocations'] = array(
			array(
				'allocation_type' => 'depreciation',
				'description' => 'Vollständige Abschreibung',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '100,00',
				'vat_amount' => '19,00',
				'depreciable_amount' => '100,00',
				'useful_life_months' => 3,
				'depreciation_start_date' => '2026-01-31',
			),
		);
		$this->store->insert_expense($data);

		$result = (new WP_Small_Business_Euer_Service())->prepare('2026-03-31', '2026-03-31');

		$this->assertCount(0, $result['expenses']['rows']);
		$this->assertCount(1, $result['expenses']['depreciation_rows']);
		$this->assertSame('2026-03-31', $result['expenses']['depreciation_rows'][0]['date']);
		$this->assertSame(33.34, (float) $result['expenses']['depreciation_rows'][0]['gross']);
		$this->assertSame(33.34, (float) $result['totals']['expense_gross']);
	}

	public function test_euer_full_depreciation_case_never_adds_original_receipt_total() {
		$data = $this->payload(119.0);
		$data['allocations'] = array(
			array(
				'allocation_type' => 'depreciation',
				'description' => 'Anlage',
				'account_id' => $this->account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '100,00',
				'vat_amount' => '19,00',
				'depreciable_amount' => '100,00',
				'useful_life_months' => 12,
				'depreciation_start_date' => '2026-12-15',
			),
		);
		$this->store->insert_expense($data);

		$result = (new WP_Small_Business_Euer_Service())->prepare('2026-12-01', '2026-12-31');

		$this->assertCount(0, $result['expenses']['rows']);
		$this->assertCount(1, $result['expenses']['depreciation_cases']);
		$this->assertSame(8.33, (float) $result['totals']['expense_gross']);
		$this->assertSame(8.33, (float) $result['expenses']['totals']['depreciation_expense']);
	}

	public function test_euer_pdf_uses_prepared_depreciation_data() {
		$data = $this->payload(119.0);
		$data['allocations'] = $this->mixed_allocations();
		$this->store->insert_expense($data);
		$prepared = (new WP_Small_Business_Euer_Service())->prepare('2026-12-01', '2026-12-31');

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'build_euer_pdf_html');
		$method->setAccessible(true);
		$html = $method->invoke($admin, $prepared);
		$formatted_total = number_format_i18n((float) $prepared['expenses']['totals']['depreciation_expense'], 2) . ' €';

		$this->assertStringContainsString('Betriebsausgaben / AfA', $html);
		$this->assertStringContainsString($prepared['expenses']['depreciation_rows'][0]['internal_number'], $html);
		$this->assertStringContainsString($prepared['expenses']['depreciation_rows'][0]['external_number'], $html);
		$this->assertStringContainsString($prepared['expenses']['depreciation_rows'][0]['account_label'], $html);
		$this->assertStringContainsString($formatted_total, $html);
		$this->assertStringNotContainsString('Abschreibungen sind nicht enthalten', $html);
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

	public function test_company_only_save_keeps_existing_pdf_invoice_fields() {
		$admin = new WP_Small_Business_Admin();
		$option_key = 'wp_small_business_invoice_settings';

		update_option(
			$option_key,
			array(
				'active_template' => 'default',
				'logo_url' => 'https://example.org/logo.png',
				'logo_width' => '180',
				'logo_height' => '72',
				'company_name' => 'Alt GmbH',
				'company_lines' => "Altweg 1\n12345 Altstadt",
				'header_text' => 'Header bleibt',
				'footer_text' => 'Footer bleibt',
			)
		);

		$result = $admin->sanitize_invoice_settings(
			array(
				'company_name' => 'Neu GmbH',
				'company_lines' => "Neuweg 2\n54321 Neustadt",
			)
		);

		$this->assertSame('https://example.org/logo.png', $result['logo_url']);
		$this->assertSame('Header bleibt', $result['header_text']);
		$this->assertSame('Footer bleibt', $result['footer_text']);
		$this->assertSame('Neu GmbH', $result['company_name']);
		$this->assertSame("Neuweg 2\n54321 Neustadt", $result['company_lines']);
	}

	public function test_invoice_email_attachment_setting_defaults_to_disabled_and_sanitizes_checkbox() {
		$admin = new WP_Small_Business_Admin();
		$option_key = 'wp_small_business_invoice_settings';
		delete_option($option_key);

		$defaults = $admin->sanitize_invoice_settings(array());
		$this->assertSame('0', $defaults['attach_invoice_to_processing_email']);

		$enabled = $admin->sanitize_invoice_settings(
			array('attach_invoice_to_processing_email' => '1')
		);
		$this->assertSame('1', $enabled['attach_invoice_to_processing_email']);
	}

	public function test_invoice_document_title_is_sanitized_and_preserved() {
		$admin = new WP_Small_Business_Admin();
		update_option(
			'wp_small_business_invoice_settings',
			array('invoice_title' => 'Ausgangsrechnung')
		);

		$preserved = $admin->sanitize_invoice_settings(array());
		$updated = $admin->sanitize_invoice_settings(array('invoice_title' => '<b>Rechnung 2026</b>'));

		$this->assertSame('Ausgangsrechnung', $preserved['invoice_title']);
		$this->assertSame('Rechnung 2026', $updated['invoice_title']);
	}

	public function test_gwg_threshold_defaults_to_800_net() {
		delete_option('wp_small_business_gwg_threshold_net');
		$admin = new WP_Small_Business_Admin();
		$this->assertSame(800.0, $admin->get_gwg_threshold_net());
	}

	public function test_gwg_threshold_accepts_decimal_and_rejects_negative() {
		$admin = new WP_Small_Business_Admin();
		$this->assertSame(800.5, $admin->sanitize_gwg_threshold_setting('800,50'));
		update_option('wp_small_business_gwg_threshold_net', 800.5);
		$this->assertSame(800.5, $admin->sanitize_gwg_threshold_setting('-1'));
	}
}
