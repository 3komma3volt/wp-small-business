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
