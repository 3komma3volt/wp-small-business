<?php

class Test_WP_Small_Business_Sales_Overview_Order {
	private $total;
	private $remaining_refund_amount;

	public function __construct($total, $remaining_refund_amount) {
		$this->total = $total;
		$this->remaining_refund_amount = $remaining_refund_amount;
	}

	public function get_total() {
		return $this->total;
	}

	public function get_remaining_refund_amount() {
		return $this->remaining_refund_amount;
	}
}

class Test_WP_Small_Business_Sales_Overview_Amount extends WP_UnitTestCase {
	public function test_display_amount_without_refund_uses_original_total() {
		$this->assert_display_amount(100.0, 100.0);
	}

	public function test_display_amount_with_partial_refund_uses_remaining_total() {
		$this->assert_display_amount(100.0, 75.0);
	}

	public function test_display_amount_with_full_refund_uses_zero() {
		$this->assert_display_amount(100.0, 0.0);
	}

	private function assert_display_amount($total, $expected) {
		$order = new Test_WP_Small_Business_Sales_Overview_Order($total, $expected);
		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'get_order_display_amount');
		$method->setAccessible(true);

		$this->assertSame($expected, $method->invoke($admin, $order));
	}
}
