<?php
/**
 * Resolves income accounts for sales invoices and accounting rows.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Sales_Account_Resolver {
	private $accounts_store;
	private $default_option_key = 'wp_small_business_sales_default_income_account_id';
	private $order_meta_key = '_wp_small_business_income_account_id';

	/**
	 * @param WP_Small_Business_Accounts_Store|null $accounts_store Optional store.
	 */
	public function __construct($accounts_store = null) {
		$this->accounts_store = $accounts_store instanceof WP_Small_Business_Accounts_Store
			? $accounts_store
			: new WP_Small_Business_Accounts_Store();
	}

	/**
	 * Returns the configured and usable default income account.
	 *
	 * If no default was explicitly stored, the first active income account is
	 * used. An invalid legacy option is also repaired through that fallback.
	 *
	 * @return int
	 */
	public function get_default_account_id(): int {
		$stored = get_option($this->default_option_key, false);

		if ($stored !== false) {
			$stored_id = absint($stored);
			if ($stored_id === 0) {
				return 0;
			}
			$account = $this->accounts_store->get_account_by_id($stored_id);
			if ($this->is_usable_default_account($account)) {
				return $stored_id;
			}
		}

		foreach ($this->accounts_store->get_accounts_for_select(true) as $account) {
			if ($this->is_income_account($account)) {
				return (int) $account['id'];
			}
		}

		return 0;
	}

	/**
	 * Resolves the historical order assignment, falling back to the current default.
	 *
	 * @param WC_Order|object $order WooCommerce order.
	 *
	 * @return int
	 */
	public function get_order_account_id($order): int {
		$assigned_id = is_object($order) && method_exists($order, 'get_meta')
			? absint($order->get_meta($this->order_meta_key, true))
			: 0;

		$assigned_account = $assigned_id > 0 ? $this->accounts_store->get_account_by_id($assigned_id) : null;
		if ($this->is_income_account($assigned_account)) {
			return $assigned_id;
		}

		return $this->get_default_account_id();
	}

	/**
	 * Persists a resolved account on an invoice/order that has no valid assignment.
	 *
	 * @param WC_Order|object $order WooCommerce order.
	 *
	 * @return int Persisted or resolved account ID.
	 */
	public function ensure_order_account_id($order): int {
		$assigned_id = is_object($order) && method_exists($order, 'get_meta')
			? absint($order->get_meta($this->order_meta_key, true))
			: 0;
		$account_id  = $this->get_order_account_id($order);

		if (
			$account_id > 0
			&& $account_id !== $assigned_id
			&& is_object($order)
			&& method_exists($order, 'update_meta_data')
			&& method_exists($order, 'save')
		) {
			$order->update_meta_data($this->order_meta_key, $account_id);
			$order->save();
		}

		return $account_id;
	}

	/**
	 * @param array<string, mixed>|null $account Account record.
	 *
	 * @return bool
	 */
	private function is_usable_default_account($account): bool {
		return is_array($account)
			&& (int) $account['is_active'] === 1
			&& $this->is_income_account($account);
	}

	/**
	 * @param array<string, mixed>|null $account Account record.
	 *
	 * @return bool
	 */
	private function is_income_account($account): bool {
		return is_array($account)
			&& isset($account['account_type'])
			&& strpos(strtolower((string) $account['account_type']), 'einnahme') !== false;
	}
}
