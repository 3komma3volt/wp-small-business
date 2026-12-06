<?php

class Test_WP_Small_Business_Journal_Service extends WP_UnitTestCase {
	private $expense_account_id;
	private $depreciation_account_id;
	private $service;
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
		$this->expense_account_id = $accounts->get_account_id_by_number('100');
		$this->depreciation_account_id = $accounts->get_account_id_by_number('500');
		$this->service = new WP_Small_Business_Journal_Service();
	}

	public function test_split_depreciation_source_is_replaced_by_monthly_rows() {
		$this->create_split_expense();

		$expense_result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'type' => 'expense',
			)
		);
		$depreciation_result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2027-02-28',
				'type' => 'depreciation',
			)
		);

		$this->assertCount(1, $expense_result['rows']);
		$this->assertSame('expense', $expense_result['rows'][0]['type']);
		$this->assertSame(48.0, $expense_result['totals']['gross']);
		$this->assertCount(3, $depreciation_result['rows']);
		$this->assertSame('depreciation', $depreciation_result['rows'][0]['type']);
		$this->assertSame(7.5, $depreciation_result['totals']['gross']);
		$this->assertSame(0.0, $depreciation_result['totals']['vat']);
	}

	public function test_journal_filters_by_account_and_search() {
		$this->create_split_expense();

		$account_result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'account_id' => $this->depreciation_account_id,
			)
		);
		$search_result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'search' => 'EB-000001',
			)
		);

		$this->assertCount(1, $account_result['rows']);
		$this->assertSame('depreciation', $account_result['rows'][0]['type']);
		$this->assertSame((string) $this->depreciation_account_id, (string) $account_result['rows'][0]['account_id']);
		$this->assertCount(2, $search_result['rows']);
	}

	public function test_totals_use_all_filtered_rows_across_pages() {
		for ($index = 0; $index < 25; $index++) {
			$this->store->insert_expense($this->expense_payload(10.0 + $index, 'Beleg ' . $index));
		}

		$result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'type' => 'expense',
				'page' => 2,
				'per_page' => 20,
			)
		);

		$this->assertSame(25, $result['total']);
		$this->assertCount(5, $result['rows']);
		$this->assertSame(550.0, $result['totals']['gross']);
		$this->assertSame(2, $result['page']);
	}

	public function test_journal_pagination_preserves_initial_default_period() {
		$original_get = $_GET;
		$_GET = array();
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'render_journal_pagination');
		$method->setAccessible(true);

		ob_start();
		try {
			$method->invoke(
				$admin,
				array(
					'start_date' => '2026-01-01',
					'end_date' => '2026-12-31',
					'type' => 'all',
					'status' => 'all',
					'account_id' => 0,
					'search' => '',
					'page' => 1,
					'max_pages' => 2,
				)
			);
			$output = ob_get_clean();
		} finally {
			$_GET = $original_get;
		}

		$output = html_entity_decode($output, ENT_QUOTES);
		$this->assertStringContainsString('journal_start=2026-01-01', $output);
		$this->assertStringContainsString('journal_end=2026-12-31', $output);
	}

	public function test_cancelled_depreciation_rows_remain_visible_and_filterable() {
		$id = $this->create_split_expense();
		$this->store->cancel_expense($id);

		$result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'status' => 'cancelled',
			)
		);

		$this->assertCount(2, $result['rows']);
		$this->assertSame(array('expense', 'depreciation'), array_column($result['rows'], 'type'));
		$this->assertSame(50.5, $result['totals']['gross']);
	}

	public function test_unpaid_sale_remains_in_journal_with_unpaid_status_and_no_payment_date() {
		if (!function_exists('wc_create_order') || !class_exists('WC_DateTime')) {
			$this->markTestSkipped('WooCommerce order helpers are not available.');
		}

		$order = wc_create_order();
		$issued_at = (new WC_DateTime('2026-12-12 10:00:00'))->getTimestamp();
		$order->set_date_created(new WC_DateTime('2026-12-11 12:00:00'));
		$order->set_date_paid(null);
		$order->set_status('pending');
		$order->set_total(119);
		$order->update_meta_data('_wp_small_business_invoice_number', 'RE-2026-0110');
		$order->update_meta_data('_wp_small_business_invoice_issued_at', $issued_at);
		$order->save();

		$result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'type' => 'sale',
			)
		);
		$unpaid_result = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'type' => 'sale',
				'status' => 'unpaid',
			)
		);

		$this->assertCount(1, $result['rows']);
		$this->assertSame('RE-2026-0110', $result['rows'][0]['number']);
		$this->assertSame('2026-12-12', $result['rows'][0]['date']);
		$this->assertSame('unpaid', $result['rows'][0]['payment_status']);
		$this->assertSame('', $result['rows'][0]['payment_date']);
		$this->assertCount(1, $unpaid_result['rows']);

		$order->delete(true);
	}

	public function test_late_payment_updates_same_journal_sale_and_euer_payment_year() {
		if (!function_exists('wc_create_order') || !class_exists('WC_DateTime')) {
			$this->markTestSkipped('WooCommerce order helpers are not available.');
		}

		update_option('wp_small_business_accounting_relevant_order_statuses', array('wc-completed'));
		$order = wc_create_order();
		$order->set_date_created(new WC_DateTime('2026-12-20 12:00:00'));
		$order->set_date_paid(null);
		$order->set_status('pending');
		$order->set_total(119);
		$order->update_meta_data('_wp_small_business_invoice_number', 'RE-2026-0120');
		$order->update_meta_data('_wp_small_business_invoice_issued_at', (new WC_DateTime('2026-12-21 09:00:00'))->getTimestamp());
		$order->save();

		$unpaid_journal = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'type' => 'sale',
			)
		);

		$order->set_date_paid(new WC_DateTime('2027-01-05 14:30:00'));
		$order->set_status('completed');
		$order->save();

		$paid_journal = $this->service->prepare(
			array(
				'start_date' => '2026-12-01',
				'end_date' => '2026-12-31',
				'type' => 'sale',
			)
		);
		$january_journal = $this->service->prepare(
			array(
				'start_date' => '2027-01-01',
				'end_date' => '2027-01-31',
				'type' => 'sale',
			)
		);
		$december_euer = (new WP_Small_Business_Euer_Service())->prepare('2026-12-01', '2026-12-31');
		$january_euer = (new WP_Small_Business_Euer_Service())->prepare('2027-01-01', '2027-01-31');

		$this->assertCount(1, $unpaid_journal['rows']);
		$this->assertSame('unpaid', $unpaid_journal['rows'][0]['payment_status']);
		$this->assertCount(1, $paid_journal['rows']);
		$this->assertSame('RE-2026-0120', $paid_journal['rows'][0]['number']);
		$this->assertSame('2026-12-21', $paid_journal['rows'][0]['date']);
		$this->assertSame('paid', $paid_journal['rows'][0]['payment_status']);
		$this->assertSame('2027-01-05', $paid_journal['rows'][0]['payment_date']);
		$this->assertEmpty($january_journal['rows']);
		$this->assertSame(0.0, (float) $december_euer['totals']['income_gross']);
		$this->assertEmpty($december_euer['sales']['rows']);
		$this->assertCount(1, $january_euer['sales']['rows']);
		$this->assertSame(119.0, (float) $january_euer['totals']['income_gross']);
		$this->assertSame('2027-01-05', $january_euer['sales']['rows'][0]['date']);
		$this->assertSame('RE-2026-0120', $january_euer['sales']['rows'][0]['document_number']);

		$order->delete(true);
		delete_option('wp_small_business_accounting_relevant_order_statuses');
	}

	private function create_split_expense() {
		$data = $this->expense_payload(119.0, 'Gemischter Beleg');
		$data['allocations'] = array(
			array(
				'allocation_type' => 'expense',
				'description' => 'Sofortaufwand',
				'account_id' => $this->expense_account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '40,00',
				'vat_amount' => '8,00',
			),
			array(
				'allocation_type' => 'depreciation',
				'description' => 'Ausstattung',
				'account_id' => $this->depreciation_account_id,
				'input_vat_account_id' => 0,
				'output_vat_account_id' => 0,
				'net_amount' => '',
				'vat_amount' => '',
				'depreciable_amount' => '60,00',
				'useful_life_months' => 24,
				'depreciation_start_date' => '2026-12-15',
			),
		);
		return $this->store->insert_expense($data);
	}

	private function expense_payload($amount, $description) {
		$net = round((float) $amount / 1.19, 2);
		return array(
			'document_date' => '2026-12-02',
			'account_id' => $this->expense_account_id,
			'input_vat_account_id' => 0,
			'output_vat_account_id' => 0,
			'supplier_invoice_id' => 'SUP-' . wp_generate_password(8, false, false),
			'description' => $description,
			'amount' => (float) $amount,
			'vat_mode' => 'gross',
			'vat_rate' => 19,
			'net_amount' => $net,
			'vat_amount' => round((float) $amount - $net, 2),
			'gross_amount' => (float) $amount,
			'is_cancelled' => 0,
			'status' => 'unpaid',
		);
	}
}
