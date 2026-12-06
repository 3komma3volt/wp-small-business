<?php

class Test_WP_Small_Business_Sales_Accounts_Store extends WP_Small_Business_Accounts_Store {
	private $accounts = array();
	private $select_accounts = array();

	public function __construct($accounts, $select_accounts = null) {
		$this->accounts = $accounts;
		$this->select_accounts = is_array($select_accounts) ? $select_accounts : $accounts;
	}

	public function get_account_by_id($account_id) {
		$account_id = (int) $account_id;
		return isset($this->accounts[$account_id]) ? $this->accounts[$account_id] : null;
	}

	public function get_accounts_for_select($active_only = false) {
		return $this->select_accounts;
	}
}

class Test_WP_Small_Business_Sales_Order {
	private $meta = array();
	public $save_count = 0;

	public function __construct($account_id = 0) {
		$this->meta['_wp_small_business_income_account_id'] = $account_id;
	}

	public function get_meta($key, $single = true) {
		return isset($this->meta[$key]) ? $this->meta[$key] : '';
	}

	public function update_meta_data($key, $value) {
		$this->meta[$key] = $value;
	}

	public function save() {
		$this->save_count++;
		return true;
	}
}

class Test_WP_Small_Business_Sales_Account_Resolver extends WP_UnitTestCase {
	private const OPTION_KEY = 'wp_small_business_sales_default_income_account_id';

	public function tearDown(): void {
		delete_option(self::OPTION_KEY);
		parent::tearDown();
	}

	public function test_unstored_default_falls_back_to_first_active_income_account() {
		delete_option(self::OPTION_KEY);
		$resolver = $this->resolver(
			array(7 => $this->account(7, '700', 'Erlöse 19 %', 'Einnahmen', 1)),
			array($this->account(7, '700', 'Erlöse 19 %', 'Einnahmen', 1))
		);

		$this->assertSame(7, $resolver->get_default_account_id());
		$this->assertSame(7, $resolver->get_order_account_id(new Test_WP_Small_Business_Sales_Order()));
	}

	public function test_invalid_legacy_default_uses_resolved_fallback() {
		update_option(self::OPTION_KEY, 999);
		$resolver = $this->resolver(
			array(8 => $this->account(8, '800', 'Erlöse', 'Einnahmen', 1)),
			array($this->account(8, '800', 'Erlöse', 'Einnahmen', 1))
		);

		$this->assertSame(8, $resolver->get_default_account_id());
		$this->assertSame(8, $resolver->get_order_account_id(new Test_WP_Small_Business_Sales_Order()));
	}

	public function test_existing_order_assignment_is_preserved_even_if_account_became_inactive() {
		update_option(self::OPTION_KEY, 8);
		$resolver = $this->resolver(
			array(
				7 => $this->account(7, '700', 'Alte Erlöse', 'Einnahmen', 0),
				8 => $this->account(8, '800', 'Neue Erlöse', 'Einnahmen', 1),
			)
		);

		$this->assertSame(7, $resolver->get_order_account_id(new Test_WP_Small_Business_Sales_Order(7)));
	}

	public function test_existing_invoice_without_meta_is_backfilled_with_resolved_default() {
		update_option(self::OPTION_KEY, 8);
		$order = new Test_WP_Small_Business_Sales_Order();
		$resolver = $this->resolver(
			array(8 => $this->account(8, '800', 'Erlöse', 'Einnahmen', 1))
		);

		$this->assertSame(8, $resolver->ensure_order_account_id($order));
		$this->assertSame(8, (int) $order->get_meta('_wp_small_business_income_account_id', true));
		$this->assertSame(1, $order->save_count);
	}

	public function test_stale_order_assignment_is_replaced_for_invoice_persistence() {
		update_option(self::OPTION_KEY, 8);
		$order = new Test_WP_Small_Business_Sales_Order(999);
		$resolver = $this->resolver(
			array(8 => $this->account(8, '800', 'Erlöse', 'Einnahmen', 1))
		);

		$this->assertSame(8, $resolver->ensure_order_account_id($order));
		$this->assertSame(8, (int) $order->get_meta('_wp_small_business_income_account_id', true));
	}

	private function resolver($accounts, $select_accounts = null) {
		return new WP_Small_Business_Sales_Account_Resolver(
			new Test_WP_Small_Business_Sales_Accounts_Store($accounts, $select_accounts)
		);
	}

	private function account($id, $number, $label, $type, $active) {
		return array(
			'id' => $id,
			'account_number' => $number,
			'account_label' => $label,
			'account_type' => $type,
			'is_active' => $active,
		);
	}
}
