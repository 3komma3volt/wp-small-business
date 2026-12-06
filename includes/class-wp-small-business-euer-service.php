<?php
/**
 * Read-only preparation of EÜR data for a custom period.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Euer_Service {
	private $accounting_statuses_option_key = 'wp_small_business_accounting_relevant_order_statuses';
	private $order_invoice_number_meta_key = '_wp_small_business_invoice_number';

	public function prepare($start_date, $end_date) {
		$start_date = $this->normalize_date($start_date);
		$end_date = $this->normalize_date($end_date);

		if ($start_date === '' || $end_date === '') {
			return new WP_Error('invalid_period', __('Bitte einen gültigen Zeitraum angeben.', 'wp-small-business'));
		}
		if ($start_date > $end_date) {
			return new WP_Error('invalid_period', __('Das Startdatum darf nicht nach dem Enddatum liegen.', 'wp-small-business'));
		}

		$sales = $this->prepare_sales($start_date, $end_date);
		$expenses = $this->prepare_expenses($start_date, $end_date);

		$totals = array(
			'income_gross' => $sales['totals']['income_gross'],
			'income_net' => $sales['totals']['income_net'],
			'income_vat' => $sales['totals']['income_vat'],
			'expense_gross' => $expenses['totals']['expense_gross'],
			'expense_net' => $expenses['totals']['expense_net'],
			'expense_vat' => $expenses['totals']['expense_vat'],
		);
		$totals['gross_difference'] = round($totals['income_gross'] - $totals['expense_gross'], 2);
		$totals['net_difference'] = round($totals['income_net'] - $totals['expense_net'], 2);

		return array(
			'start_date' => $start_date,
			'end_date' => $end_date,
			'totals' => $totals,
			'sales' => $sales,
			'expenses' => $expenses,
			'data_gaps' => array_values(array_unique(array_merge(
				isset($sales['data_gaps']) && is_array($sales['data_gaps']) ? $sales['data_gaps'] : array(),
				isset($expenses['data_gaps']) && is_array($expenses['data_gaps']) ? $expenses['data_gaps'] : array()
			))),
		);
	}

	private function normalize_date($value) {
		$value = sanitize_text_field((string) $value);
		$timestamp = strtotime($value);
		if ($timestamp === false) {
			return '';
		}
		$normalized = gmdate('Y-m-d', $timestamp);
		return $normalized === $value ? $normalized : '';
	}

	public function amount_to_cents($amount) {
		$amount = trim(str_replace(array("\xC2\xA0", ' '), '', (string) $amount));
		if (strpos($amount, ',') !== false) {
			$amount = str_replace('.', '', $amount);
			$amount = str_replace(',', '.', $amount);
		}
		if (!is_numeric($amount)) {
			return 0;
		}
		$negative = (float) $amount < 0;
		$absolute = number_format(abs((float) $amount), 2, '.', '');
		$cents = (int) round(((float) $absolute) * 100);
		return $negative ? -$cents : $cents;
	}

	private function cents_to_decimal($cents) {
		return round(((int) $cents) / 100, 2);
	}

	private function prepare_sales($start_date, $end_date) {
		if (!function_exists('wc_get_orders')) {
			return array(
				'rows' => array(),
				'totals' => array('income_gross' => 0, 'income_net' => 0, 'income_vat' => 0, 'excluded_gross' => 0),
				'account_groups' => array(),
				'refund_rows' => array(),
				'data_gaps' => array(__('WooCommerce ist nicht verfügbar; Verkäufe können nicht ausgewertet werden.', 'wp-small-business')),
			);
		}

		$relevant_statuses = $this->get_relevant_statuses();
		$accounts_store = new WP_Small_Business_Accounts_Store();
		$account_resolver = new WP_Small_Business_Sales_Account_Resolver($accounts_store);
		$default_income_account_id = $account_resolver->get_default_account_id();
		$account_groups = array();

		$rows = array();
		$refund_rows = array();
		$data_gaps = array();
		$per_page = 200;
		$income_gross_cents = 0;
		$income_net_cents = 0;
		$income_vat_cents = 0;
		$excluded_gross_cents = 0;

		$orders_by_id = array();
		$order_period_references = array();
		$date_queries = array(
			'date_paid' => $start_date . ' 00:00:00...' . $end_date . ' 23:59:59',
			'date_created' => $start_date . ' 00:00:00...' . $end_date . ' 23:59:59',
			'date_completed' => $start_date . ' 00:00:00...' . $end_date . ' 23:59:59',
		);
		foreach ($date_queries as $date_field => $date_range) {
			$page = 1;
			$max_pages = 1;
			while ($page <= 250) {
				$query = array(
					'limit' => $per_page,
					'paged' => $page,
					'paginate' => true,
					'return' => 'objects',
					'type' => 'shop_order',
					'orderby' => 'date',
					'order' => 'ASC',
				);
				$query[$date_field] = $date_range;
				$result = wc_get_orders($query);
				$queried_orders = is_object($result) && isset($result->orders) ? $result->orders : (is_array($result) ? $result : array());
				$max_pages = is_object($result) && isset($result->max_num_pages) ? max(1, (int) $result->max_num_pages) : 1;

				foreach (is_array($queried_orders) ? $queried_orders : array() as $order) {
					if (!is_object($order) || !method_exists($order, 'get_id')) {
						continue;
					}
					$date_paid = method_exists($order, 'get_date_paid') ? $order->get_date_paid() : null;
					$has_valid_payment_date = $date_paid && method_exists($date_paid, 'getTimestamp') && (int) $date_paid->getTimestamp() > 0;
					if ($date_field !== 'date_paid' && $has_valid_payment_date) {
						continue;
					}

					$order_id = (int) $order->get_id();
					$orders_by_id[$order_id] = $order;
					if ($date_field !== 'date_paid') {
						$reference_label = $date_field === 'date_created'
							? __('Erstellungsdatum', 'wp-small-business')
							: __('Abschlussdatum', 'wp-small-business');
						$order_period_references[$order_id][$reference_label] = true;
					}
				}

				if ($page >= $max_pages) {
					break;
				}
				$page++;
			}

			if ($max_pages > 250) {
				$data_gaps[] = sprintf(
					__('Die WooCommerce-Bestellungen zur Datenfeldprüfung „%s“ überschreiten das sichere Leselimit; weitere Datenlücken können fehlen.', 'wp-small-business'),
					(string) $date_field
				);
			}
		}

		foreach ($orders_by_id as $order) {
			$status = method_exists($order, 'get_status') ? sanitize_key((string) $order->get_status()) : '';
			$status_key = 'wc-' . $status;
			$status_label = function_exists('wc_get_order_status_name') ? (string) wc_get_order_status_name($status_key) : $status;
			$is_relevant = in_array($status_key, $relevant_statuses, true);
			$date_paid = method_exists($order, 'get_date_paid') ? $order->get_date_paid() : null;
			$date_paid_is_valid = $date_paid && method_exists($date_paid, 'getTimestamp') && (int) $date_paid->getTimestamp() > 0;
			$date_paid_text = $date_paid_is_valid ? gmdate('Y-m-d', (int) $date_paid->getTimestamp()) : '';

			if (!$date_paid_is_valid) {
				$number = method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id();
				$period_references = isset($order_period_references[(int) $order->get_id()])
					? array_keys($order_period_references[(int) $order->get_id()])
					: array();
				$period_reference = !empty($period_references)
					? implode(' / ', $period_references)
					: __('Erstellungs- oder Abschlussdatum', 'wp-small-business');
				$data_gaps[] = sprintf(
					__('Bestellung %1$s (Bestellstatus: %2$s) ist unbezahlt oder hat kein verlässliches WooCommerce-Zahlungsdatum. Zahlungsstatus: Unbezahlt; die Bestellung wurde nicht als Einnahme gezählt. Zeitraumbezug: %3$s.', 'wp-small-business'),
					$number,
					$status_label,
					$period_reference
				);
				continue;
			}
			if ($date_paid_text < $start_date || $date_paid_text > $end_date) {
				continue;
			}

			$gross_cents = method_exists($order, 'get_total') ? $this->amount_to_cents($order->get_total()) : 0;
			$vat_cents = method_exists($order, 'get_total_tax') ? $this->amount_to_cents($order->get_total_tax()) : 0;
			$net_cents = $gross_cents - $vat_cents;

			if (!$is_relevant) {
				$excluded_gross_cents += $gross_cents;
			}

			if ($is_relevant) {
				$income_gross_cents += $gross_cents;
				$income_net_cents += $net_cents;
				$income_vat_cents += $vat_cents;
			}

			$account_id = $account_resolver->get_order_account_id($order);
			$account = $account_id > 0 ? $accounts_store->get_account_by_id($account_id) : null;
			$account_label = is_array($account) ? (string) $account['account_number'] . ' – ' . (string) $account['account_label'] : __('Kein Einnahmenkonto', 'wp-small-business');

			if ($is_relevant) {
				$key = $account_id > 0 ? (string) $account_id : 'none';
				if (!isset($account_groups[$key])) {
					$account_groups[$key] = array(
						'account_id' => $account_id,
						'account_label' => $account_label,
						'gross_cents' => 0,
						'net_cents' => 0,
						'vat_cents' => 0,
					);
				}
				$account_groups[$key]['gross_cents'] += $gross_cents;
				$account_groups[$key]['net_cents'] += $net_cents;
				$account_groups[$key]['vat_cents'] += $vat_cents;
			}

			$order_number = method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id();
			$invoice_number = method_exists($order, 'get_meta') ? trim((string) $order->get_meta($this->order_invoice_number_meta_key, true)) : '';
			$rows[] = array(
				'id' => (int) $order->get_id(),
				'number' => $order_number,
				'document_number' => $invoice_number !== '' ? $invoice_number : $order_number,
				'description' => sprintf(__('WooCommerce-Bestellung %s', 'wp-small-business'), $order_number),
				'date' => $date_paid_text,
				'payment_date' => $date_paid_text,
				'payment_status' => 'paid',
				'status' => $status_key,
				'is_relevant' => $is_relevant,
				'gross' => $this->cents_to_decimal($gross_cents),
				'net' => $this->cents_to_decimal($net_cents),
				'vat' => $this->cents_to_decimal($vat_cents),
				'vat_rate_label' => $this->get_order_vat_rate_label($order),
				'account_id' => $account_id,
				'account_label' => $account_label,
			);
		}

		$refund_page = 1;
		while ($refund_page <= 250 && function_exists('wc_get_orders')) {
			$refund_result = wc_get_orders(
				array(
					'limit' => $per_page,
					'paged' => $refund_page,
					'paginate' => true,
					'return' => 'objects',
					'type' => 'shop_order_refund',
					'orderby' => 'date',
					'order' => 'ASC',
					'date_created' => $start_date . ' 00:00:00...' . $end_date . ' 23:59:59',
				)
			);
			$refunds = is_object($refund_result) && isset($refund_result->orders) ? $refund_result->orders : (is_array($refund_result) ? $refund_result : array());
			$refund_max_pages = is_object($refund_result) && isset($refund_result->max_num_pages) ? max(1, (int) $refund_result->max_num_pages) : 1;

			foreach ($refunds as $refund) {
				if (!is_object($refund)) {
					continue;
				}
				$refund_id = method_exists($refund, 'get_id') ? (int) $refund->get_id() : 0;
				$credit_note_number = method_exists($refund, 'get_meta')
					? trim((string) $refund->get_meta(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER, true))
					: '';
				$date_created = method_exists($refund, 'get_date_created') ? $refund->get_date_created() : null;
				$refund_gross_cents = method_exists($refund, 'get_amount') ? abs($this->amount_to_cents($refund->get_amount())) : 0;
				$refund_vat_cents = method_exists($refund, 'get_total_tax') ? abs($this->amount_to_cents($refund->get_total_tax())) : 0;
				$refund_net_cents = $refund_gross_cents - $refund_vat_cents;

				$parent_id = method_exists($refund, 'get_parent_id') ? (int) $refund->get_parent_id() : 0;
				$account_id = $default_income_account_id;
				$account_label = __('Kein Einnahmenkonto', 'wp-small-business');
				$parent_number = (string) $parent_id;
				$refund_rate_label = $this->get_order_vat_rate_label($refund);
				$parent = null;
				if ($parent_id > 0 && function_exists('wc_get_order')) {
					$parent = wc_get_order($parent_id);
					$account_id = $account_resolver->get_order_account_id($parent);
					if (is_object($parent)) {
						$parent_number = method_exists($parent, 'get_order_number') ? (string) $parent->get_order_number() : (string) $parent_id;
						$parent_invoice_number = method_exists($parent, 'get_meta') ? trim((string) $parent->get_meta($this->order_invoice_number_meta_key, true)) : '';
						if ($parent_invoice_number !== '') {
							$parent_number = $parent_invoice_number;
						}
						$parent_rate_label = $this->get_order_vat_rate_label($parent);
						if ($refund_rate_label === '' && $parent_rate_label !== '') {
							$refund_rate_label = $parent_rate_label;
						}
					}
				}
				$account = $account_id > 0 ? $accounts_store->get_account_by_id($account_id) : null;
				if (is_array($account)) {
					$account_label = (string) $account['account_number'] . ' – ' . (string) $account['account_label'];
				}

				$income_gross_cents -= $refund_gross_cents;
				$income_net_cents -= $refund_net_cents;
				$income_vat_cents -= $refund_vat_cents;

				$key = $account_id > 0 ? (string) $account_id : 'none';
				if (!isset($account_groups[$key])) {
					$account_groups[$key] = array(
						'account_id' => $account_id,
						'account_label' => $account_label,
						'gross_cents' => 0,
						'net_cents' => 0,
						'vat_cents' => 0,
					);
				}
				$account_groups[$key]['gross_cents'] -= $refund_gross_cents;
				$account_groups[$key]['net_cents'] -= $refund_net_cents;
				$account_groups[$key]['vat_cents'] -= $refund_vat_cents;

				$refund_rows[] = array(
					'refund_id' => $refund_id,
					'parent_id' => $parent_id,
					'document_number' => $credit_note_number,
					'description' => sprintf(__('Rückerstattung zu %s', 'wp-small-business'), $parent_number),
					'parent_number' => $parent_number,
					'date' => $date_created && method_exists($date_created, 'getTimestamp') ? gmdate('Y-m-d', (int) $date_created->getTimestamp()) : '',
					'gross' => $this->cents_to_decimal($refund_gross_cents),
					'net' => $this->cents_to_decimal($refund_net_cents),
					'vat' => $this->cents_to_decimal($refund_vat_cents),
					'vat_rate_label' => $refund_rate_label,
					'account_label' => $account_label,
					'vat_reliable' => method_exists($refund, 'get_total_tax'),
				);

				if ($credit_note_number === '') {
					$data_gaps[] = sprintf(
						__('Rückerstattung %1$s zu Bestellung %2$s besitzt keine Stornobelegnummer; die Belegnummer bleibt in der EÜR-Auswertung leer.', 'wp-small-business'),
						(string) $refund_id,
						(string) $parent_id
					);
				}
				if (!method_exists($refund, 'get_total_tax')) {
					$data_gaps[] = __('Mindestens eine Rückerstattung enthält keine verlässliche getrennte Umsatzsteuerangabe.', 'wp-small-business');
				}
			}

			if ($refund_page >= $refund_max_pages) {
				break;
			}
			$refund_page++;
		}

		foreach ($account_groups as &$group) {
			$group['gross'] = $this->cents_to_decimal($group['gross_cents']);
			$group['net'] = $this->cents_to_decimal($group['net_cents']);
			$group['vat'] = $this->cents_to_decimal($group['vat_cents']);
			unset($group['gross_cents'], $group['net_cents'], $group['vat_cents']);
		}
		unset($group);

		return array(
			'rows' => $rows,
			'totals' => array(
				'income_gross' => $this->cents_to_decimal($income_gross_cents),
				'income_net' => $this->cents_to_decimal($income_net_cents),
				'income_vat' => $this->cents_to_decimal($income_vat_cents),
				'excluded_gross' => $this->cents_to_decimal($excluded_gross_cents),
			),
			'account_groups' => array_values($account_groups),
			'refund_rows' => $refund_rows,
			'data_gaps' => array_values(array_unique($data_gaps)),
		);
	}

	private function prepare_expenses($start_date, $end_date) {
		global $wpdb;

		$expenses_store = new WP_Small_Business_Expenses_Store();
		$table = $expenses_store->get_expenses_table_name();
		$allocations_table = $expenses_store->get_allocations_table_name();
		$depreciation_table = $expenses_store->get_depreciation_table_name();
		$accounts_table = (new WP_Small_Business_Accounts_Store())->get_table_name();
		$sql = "
			SELECT e.*,
				a.account_number AS original_account_number,
				a.account_label AS original_account_label,
				allocation.id AS allocation_id,
				allocation.allocation_type,
				allocation.description AS allocation_description,
				allocation.account_id AS allocation_account_id,
				allocation.net_amount AS allocation_net_amount,
				allocation.vat_amount AS allocation_vat_amount,
				allocation.gross_amount AS allocation_gross_amount,
				allocation_account.account_number AS allocation_account_number,
				allocation_account.account_label AS allocation_account_label,
				depreciation.id AS depreciation_id,
				depreciation.depreciable_amount,
				depreciation.useful_life_months,
				depreciation.depreciation_start_date
			FROM {$table} e
			LEFT JOIN {$accounts_table} a ON a.id = e.account_id
			LEFT JOIN {$allocations_table} allocation ON allocation.expense_id = e.id
			LEFT JOIN {$accounts_table} allocation_account ON allocation_account.id = allocation.account_id
			LEFT JOIN {$depreciation_table} depreciation ON depreciation.allocation_id = allocation.id
			ORDER BY e.document_date ASC, e.id ASC, allocation.position ASC, allocation.id ASC
		";
		$rows = $wpdb->get_results($sql, ARRAY_A);
		$rows = is_array($rows) ? $rows : array();

		$immediate_net_cents = 0;
		$immediate_vat_cents = 0;
		$immediate_gross_cents = 0;
		$depreciation_cents = 0;
		$groups = array();
		$result_rows = array();
		$depreciation_rows = array();
		$depreciation_cases = array();
		$data_gaps = array();
		$start_month = substr($start_date, 0, 7);
		$end_month = substr($end_date, 0, 7);

		foreach ($rows as $row) {
			$has_allocation = !empty($row['allocation_id']);
			$is_depreciation = $has_allocation && (string) $row['allocation_type'] === 'depreciation';
			if ($is_depreciation) {
				$schedule = $expenses_store->calculate_depreciation_schedule($row);
				$selected_periods = array_values(
					array_filter(
						$schedule,
						function ($period) use ($start_month, $end_month) {
							$period_month = isset($period['date']) ? substr((string) $period['date'], 0, 7) : '';
							return $period_month !== '' && $period_month >= $start_month && $period_month <= $end_month;
						}
					)
				);
				if (empty($schedule)) {
					$data_gaps[] = sprintf(
						__('Der Abschreibungsfall zu Eingangsbeleg %s hat keinen gültigen Monatsplan.', 'wp-small-business'),
						(string) $row['internal_number']
					);
					continue;
				}

				$account_id = (int) $row['allocation_account_id'];
				$account_number = (string) $row['allocation_account_number'];
				$account_label_text = (string) $row['allocation_account_label'];
				$account_label = trim($account_number . ' – ' . $account_label_text);
				$case_cents = 0;
				$case_periods = array();
				foreach ($selected_periods as $period) {
					$amount_cents = $this->amount_to_cents($period['amount']);
					$case_cents += $amount_cents;
					$depreciation_cents += $amount_cents;
					$this->add_expense_account_amount($groups, $account_id, $account_label, $amount_cents, 0, $amount_cents);
					$period_row = array(
						'depreciation_id' => (int) $row['depreciation_id'],
						'expense_id' => (int) $row['id'],
						'internal_number' => (string) $row['internal_number'],
						'external_number' => (string) $row['supplier_invoice_id'],
						'date' => (string) $period['date'],
						'period' => (int) $period['period'],
						'useful_life_months' => (int) $row['useful_life_months'],
						'account_id' => $account_id,
						'account_label' => $account_label,
						'description' => trim((string) $row['description'] . ((string) $row['allocation_description'] !== '' ? ' – ' . (string) $row['allocation_description'] : '')),
						'net' => $this->cents_to_decimal($amount_cents),
						'vat' => 0,
						'gross' => $this->cents_to_decimal($amount_cents),
					);
					$depreciation_rows[] = $period_row;
					$case_periods[] = $period_row;
				}

				if (!empty($case_periods)) {
					$depreciation_cases[] = array(
						'depreciation_id' => (int) $row['depreciation_id'],
						'expense_id' => (int) $row['id'],
						'internal_number' => (string) $row['internal_number'],
						'external_number' => (string) $row['supplier_invoice_id'],
						'document_date' => (string) $row['document_date'],
						'description' => trim((string) $row['description'] . ((string) $row['allocation_description'] !== '' ? ' – ' . (string) $row['allocation_description'] : '')),
						'account_id' => $account_id,
						'account_label' => $account_label,
						'depreciation_start_date' => (string) $row['depreciation_start_date'],
						'useful_life_months' => (int) $row['useful_life_months'],
						'depreciable_amount' => (float) $row['depreciable_amount'],
						'selected_amount' => $this->cents_to_decimal($case_cents),
						'months' => $case_periods,
					);
				}
				continue;
			}

			if ((string) $row['document_date'] < $start_date || (string) $row['document_date'] > $end_date) {
				continue;
			}

			$row_net_cents = $this->amount_to_cents($has_allocation ? $row['allocation_net_amount'] : $row['net_amount']);
			$row_vat_cents = $this->amount_to_cents($has_allocation ? $row['allocation_vat_amount'] : $row['vat_amount']);
			$row_gross_cents = $this->amount_to_cents($has_allocation ? $row['allocation_gross_amount'] : $row['gross_amount']);
			$immediate_net_cents += $row_net_cents;
			$immediate_vat_cents += $row_vat_cents;
			$immediate_gross_cents += $row_gross_cents;

			$account_id = (int) ($has_allocation ? $row['allocation_account_id'] : $row['account_id']);
			$account_number = $has_allocation ? $row['allocation_account_number'] : $row['original_account_number'];
			$account_label_text = $has_allocation ? $row['allocation_account_label'] : $row['original_account_label'];
			$account_label = trim((string) $account_number . ' – ' . (string) $account_label_text);
			$this->add_expense_account_amount($groups, $account_id, $account_label, $row_net_cents, $row_vat_cents, $row_gross_cents);

			$result_rows[] = array(
				'id' => (int) $row['id'],
				'internal_number' => (string) $row['internal_number'],
				'external_number' => (string) $row['supplier_invoice_id'],
				'date' => (string) $row['document_date'],
				'payment_date' => isset($row['payment_date']) ? (string) $row['payment_date'] : '',
				'description' => trim((string) $row['description'] . ($has_allocation && (string) $row['allocation_description'] !== '' ? ' – ' . (string) $row['allocation_description'] : '')),
				'status' => (string) $row['status'],
				'account_id' => $account_id,
				'account_label' => $account_label,
				'gross' => $this->cents_to_decimal($row_gross_cents),
				'net' => $this->cents_to_decimal($row_net_cents),
				'vat' => $this->cents_to_decimal($row_vat_cents),
				'vat_rate_label' => (string) $row['vat_rate'],
			);
		}

		foreach ($groups as &$group) {
			$group['gross'] = $this->cents_to_decimal($group['gross_cents']);
			$group['net'] = $this->cents_to_decimal($group['net_cents']);
			$group['vat'] = $this->cents_to_decimal($group['vat_cents']);
			unset($group['gross_cents'], $group['net_cents'], $group['vat_cents']);
		}
		unset($group);

		usort(
			$depreciation_rows,
			function ($left, $right) {
				$date_comparison = strcmp((string) $left['date'], (string) $right['date']);
				return $date_comparison !== 0 ? $date_comparison : strcmp((string) $left['internal_number'], (string) $right['internal_number']);
			}
		);

		return array(
			'rows' => $result_rows,
			'depreciation_rows' => $depreciation_rows,
			'depreciation_cases' => $depreciation_cases,
			'totals' => array(
				'expense_gross' => $this->cents_to_decimal($immediate_gross_cents + $depreciation_cents),
				'expense_net' => $this->cents_to_decimal($immediate_net_cents + $depreciation_cents),
				'expense_vat' => $this->cents_to_decimal($immediate_vat_cents),
				'immediate_expense_gross' => $this->cents_to_decimal($immediate_gross_cents),
				'immediate_expense_net' => $this->cents_to_decimal($immediate_net_cents),
				'immediate_expense_vat' => $this->cents_to_decimal($immediate_vat_cents),
				'depreciation_expense' => $this->cents_to_decimal($depreciation_cents),
			),
			'account_groups' => array_values($groups),
			'data_gaps' => array_values(array_unique($data_gaps)),
		);
	}

	private function add_expense_account_amount(&$groups, $account_id, $account_label, $net_cents, $vat_cents, $gross_cents) {
		$key = (string) $account_id;
		if (!isset($groups[$key])) {
			$groups[$key] = array(
				'account_id' => (int) $account_id,
				'account_label' => (string) $account_label,
				'gross_cents' => 0,
				'net_cents' => 0,
				'vat_cents' => 0,
			);
		}
		$groups[$key]['gross_cents'] += (int) $gross_cents;
		$groups[$key]['net_cents'] += (int) $net_cents;
		$groups[$key]['vat_cents'] += (int) $vat_cents;
	}

	private function get_order_vat_rate_label($order) {
		if (!is_object($order) || !method_exists($order, 'get_items')) {
			return '';
		}

		$rates = array();
		foreach ($order->get_items('tax') as $tax_item) {
			if (!is_object($tax_item)) {
				continue;
			}
			$rate = method_exists($tax_item, 'get_rate_percent') ? (string) $tax_item->get_rate_percent() : '';
			$rate = str_replace(',', '.', trim($rate));
			if ($rate === '' || !is_numeric($rate)) {
				continue;
			}
			$rates[(string) ((float) $rate)] = (float) $rate;
		}
		if (empty($rates)) {
			return method_exists($order, 'get_total_tax') && $this->amount_to_cents($order->get_total_tax()) === 0 ? '0' : '';
		}

		sort($rates, SORT_NUMERIC);
		return implode('|', array_map('strval', $rates));
	}

	private function get_relevant_statuses() {
		if (!function_exists('wc_get_order_statuses')) {
			return array();
		}

		$available_statuses = wc_get_order_statuses();
		$available_keys = is_array($available_statuses) ? array_keys($available_statuses) : array();
		$saved = get_option($this->accounting_statuses_option_key, false);

		if ($saved === false) {
			$defaults = array('wc-completed', 'wc-processing');
			return array_values(array_intersect($defaults, $available_keys));
		}

		if (!is_array($saved)) {
			return array();
		}

		$statuses = array();
		foreach ($saved as $status) {
			$key = sanitize_key((string) $status);
			if (in_array($key, $available_keys, true) && !in_array($key, $statuses, true)) {
				$statuses[] = $key;
			}
		}

		return $statuses;
	}
}
