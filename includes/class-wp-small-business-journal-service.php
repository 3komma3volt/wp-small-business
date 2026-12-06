<?php
/**
 * Read-only journal aggregation.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Journal_Service {
	private $order_invoice_number_meta_key = '_wp_small_business_invoice_number';
	private $order_invoice_issued_at_meta_key = '_wp_small_business_invoice_issued_at';

	public function prepare($args = array()) {
		$args = wp_parse_args(
			$args,
			array(
				'start_date' => '',
				'end_date' => '',
				'type' => 'all',
				'status' => 'all',
				'account_id' => 0,
				'search' => '',
				'page' => 1,
				'per_page' => 20,
			)
		);

		$start_date = $this->normalize_date($args['start_date']);
		$end_date = $this->normalize_date($args['end_date']);
		if ($start_date === '' || $end_date === '') {
			return new WP_Error('invalid_journal_period', __('Bitte einen gültigen Journal-Zeitraum angeben.', 'wp-small-business'));
		}
		if ($start_date > $end_date) {
			return new WP_Error('invalid_journal_period', __('Das Startdatum darf nicht nach dem Enddatum liegen.', 'wp-small-business'));
		}

		$type = sanitize_key($args['type']);
		$status = sanitize_key($args['status']);
		$allowed_types = array('all', 'sale', 'refund', 'expense', 'depreciation');
		if (!in_array($type, $allowed_types, true)) {
			$type = 'all';
		}
		$status = $status === '' ? 'all' : $status;
		$account_id = absint($args['account_id']);
		$search = sanitize_text_field($args['search']);

		$rows = array();
		$data_gaps = array();

		$include_sales = in_array($type, array('all', 'sale'), true);
		$include_refunds = in_array($type, array('all', 'refund'), true);
		if ($include_sales || $include_refunds) {
			$sales_data = $this->prepare_woocommerce_rows($include_sales, $include_refunds, $start_date, $end_date);
			$rows = array_merge($rows, $sales_data['rows']);
			$data_gaps = array_merge($data_gaps, $sales_data['data_gaps']);
		}

		$include_expenses = in_array($type, array('all', 'expense'), true);
		$include_depreciation = in_array($type, array('all', 'depreciation'), true);
		if ($include_expenses || $include_depreciation) {
			$expense_data = $this->prepare_expense_rows($include_expenses, $include_depreciation, $start_date, $end_date);
			$rows = array_merge($rows, $expense_data['rows']);
			$data_gaps = array_merge($data_gaps, $expense_data['data_gaps']);
		}

		$rows = array_values(
			array_filter(
				$rows,
				function ($row) use ($status, $account_id, $search) {
					if ($status !== 'all') {
						$row_status = sanitize_key($row['status']);
						$payment_status = isset($row['payment_status']) ? sanitize_key($row['payment_status']) : '';
						$is_payment_filter = in_array($status, array('paid', 'unpaid'), true);
						$effective_payment_status = $payment_status !== '' ? $payment_status : $row_status;
						$status_matches = $row_status === $status || ($status === 'cancelled' && $row_status === 'wc-cancelled');
						if (($is_payment_filter && $effective_payment_status !== $status) || (!$is_payment_filter && !$status_matches)) {
							return false;
						}
					}
					if ($account_id > 0 && (int) $row['account_id'] !== $account_id) {
						return false;
					}
					return $search === '' || $this->row_matches_search($row, $search);
				}
			)
		);

		usort($rows, array($this, 'compare_rows'));

		$totals = array(
			'net_cents' => 0,
			'vat_cents' => 0,
			'gross_cents' => 0,
		);
		foreach ($rows as $row) {
			$totals['net_cents'] += (int) $row['net_cents'];
			$totals['vat_cents'] += (int) $row['vat_cents'];
			$totals['gross_cents'] += (int) $row['gross_cents'];
		}

		$total = count($rows);
		$per_page = max(1, min(200, absint($args['per_page'])));
		$max_pages = max(1, (int) ceil($total / $per_page));
		$page = min($max_pages, max(1, absint($args['page'])));
		$offset = ($page - 1) * $per_page;

		return array(
			'start_date' => $start_date,
			'end_date' => $end_date,
			'type' => $type,
			'status' => $status,
			'account_id' => $account_id,
			'search' => $search,
			'rows' => array_slice($rows, $offset, $per_page),
			'totals' => array(
				'net' => $this->cents_to_decimal($totals['net_cents']),
				'vat' => $this->cents_to_decimal($totals['vat_cents']),
				'gross' => $this->cents_to_decimal($totals['gross_cents']),
			),
			'total' => $total,
			'page' => $page,
			'per_page' => $per_page,
			'max_pages' => $max_pages,
			'data_gaps' => array_values(array_unique($data_gaps)),
		);
	}

	private function prepare_woocommerce_rows($include_sales, $include_refunds, $start_date, $end_date) {
		$rows = array();
		$data_gaps = array();
		if (!function_exists('wc_get_orders')) {
			$data_gaps[] = __('WooCommerce ist nicht verfügbar; Verkäufe und Rückerstattungen fehlen im Journal.', 'wp-small-business');
			return array('rows' => $rows, 'data_gaps' => $data_gaps);
		}

		$accounts_store = new WP_Small_Business_Accounts_Store();
		$account_resolver = new WP_Small_Business_Sales_Account_Resolver($accounts_store);

		if ($include_sales) {
			$result = $this->get_woocommerce_orders('shop_order');
			$data_gaps = array_merge($data_gaps, $result['data_gaps']);
			foreach ($result['orders'] as $order) {
				$date = $this->get_order_document_date($order);
				if ($date === '') {
					$data_gaps[] = sprintf(
						__('Bestellung %s besitzt weder Rechnungs- noch Bestelldatum und fehlt im Journal.', 'wp-small-business'),
						(string) $order->get_id()
					);
					continue;
				}
				if ($date < $start_date || $date > $end_date) {
					continue;
				}

				$account_id = $account_resolver->get_order_account_id($order);
				$account = $account_id > 0 ? $accounts_store->get_account_by_id($account_id) : null;
				$gross_cents = $this->amount_to_cents($order->get_total());
				$vat_cents = $this->amount_to_cents($order->get_total_tax());
				$invoice_number = trim((string) $order->get_meta($this->order_invoice_number_meta_key, true));
				$order_number = method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id();
				$order_status = sanitize_key($order->get_status());
				$payment_data = $this->get_order_payment_data($order);
				if (
					in_array($order_status, array('refunded', 'cancelled'), true)
					&& method_exists($order, 'get_refunds')
					&& empty($order->get_refunds())
				) {
					$data_gaps[] = sprintf(
						__('Bestellung %s ist storniert oder erstattet, besitzt aber keine WooCommerce-Erstattung; keine zusätzliche Buchung wurde erzeugt.', 'wp-small-business'),
						$order_number
					);
				}

				$rows[] = $this->build_row(
					'sale-' . (int) $order->get_id(),
					$date,
					'sale',
					'wc-' . sanitize_key($order->get_status()),
					(int) $order->get_id(),
					$invoice_number !== '' ? $invoice_number : $order_number,
					sprintf(__('WooCommerce-Bestellung %s', 'wp-small-business'), $order_number),
					$account_id,
					$this->account_label($account),
					$gross_cents - $vat_cents,
					$vat_cents,
					$gross_cents,
					$this->get_order_edit_url($order),
					array(
						'payment_status' => $payment_data['status'],
						'payment_date' => $payment_data['date'],
					)
				);
			}
		}

		if ($include_refunds) {
			$credit_note_numbers = new WP_Small_Business_Credit_Note_Number_Service();
			$credit_note_pdfs = new WP_Small_Business_Credit_Note_PDF_Service(
				new WP_Small_Business_Admin(),
				$credit_note_numbers
			);
			$result = $this->get_woocommerce_orders('shop_order_refund');
			$data_gaps = array_merge($data_gaps, $result['data_gaps']);
			foreach ($result['orders'] as $refund) {
				$date_created = method_exists($refund, 'get_date_created') ? $refund->get_date_created() : null;
				$date = $this->date_object_to_date($date_created);
				if ($date === '') {
					$data_gaps[] = sprintf(
						__('Rückerstattung %s besitzt kein Erstattungsdatum und fehlt im Journal.', 'wp-small-business'),
						(string) $refund->get_id()
					);
					continue;
				}
				if ($date < $start_date || $date > $end_date) {
					continue;
				}

				$parent_id = method_exists($refund, 'get_parent_id') ? (int) $refund->get_parent_id() : 0;
				$account_id = $account_resolver->get_default_account_id();
				$parent_number = (string) $parent_id;
				$parent_invoice_number = '';
				$edit_url = '';
				if ($parent_id > 0 && function_exists('wc_get_order')) {
					$parent = wc_get_order($parent_id);
					if (is_object($parent)) {
						$account_id = $account_resolver->get_order_account_id($parent);
						$parent_number = method_exists($parent, 'get_order_number') ? (string) $parent->get_order_number() : (string) $parent_id;
						$parent_invoice_number = trim((string) $parent->get_meta($this->order_invoice_number_meta_key, true));
						$edit_url = $this->get_order_edit_url($parent);
					}
				}
				$account = $account_id > 0 ? $accounts_store->get_account_by_id($account_id) : null;
				$gross_cents = abs($this->amount_to_cents(method_exists($refund, 'get_amount') ? $refund->get_amount() : 0));
				$vat_cents = abs($this->amount_to_cents(method_exists($refund, 'get_total_tax') ? $refund->get_total_tax() : 0));
				$credit_note_number = $credit_note_numbers->ensure_refund_number($refund);
				if (is_wp_error($credit_note_number)) {
					$data_gaps[] = sprintf(
						__('Rückerstattung %1$s konnte nicht nummeriert werden: %2$s', 'wp-small-business'),
						(string) $refund->get_id(),
						$credit_note_number->get_error_message()
					);
					$credit_note_number = (string) $refund->get_id();
				}

				$rows[] = $this->build_row(
					'refund-' . (int) $refund->get_id(),
					$date,
					'refund',
					'refund',
					(int) $refund->get_id(),
					(string) $credit_note_number,
					sprintf(
						__('Stornobeleg zu %1$s (Bestellung %2$s)', 'wp-small-business'),
						$parent_invoice_number !== '' ? $parent_invoice_number : $parent_number,
						(string) $parent_id
					),
					$account_id,
					$this->account_label($account),
					-($gross_cents - $vat_cents),
					-$vat_cents,
					-$gross_cents,
					$credit_note_pdfs->get_admin_download_url($refund)
				);
			}

			$deleted_refunds = get_option('wp_small_business_deleted_credit_notes', array());
			if (is_array($deleted_refunds)) {
				foreach ($deleted_refunds as $deleted_number => $deleted) {
					$date = isset($deleted['date']) ? (string) $deleted['date'] : '';
					if ($date === '' || $date < $start_date || $date > $end_date) {
						continue;
					}
					$gross_cents = $this->amount_to_cents(isset($deleted['gross']) ? $deleted['gross'] : 0);
					$vat_cents = $this->amount_to_cents(isset($deleted['vat']) ? $deleted['vat'] : 0);
					$rows[] = $this->build_row(
						'refund-deleted-' . (string) $deleted_number,
						$date,
						'refund',
						'deleted',
						isset($deleted['refund_id']) ? (int) $deleted['refund_id'] : 0,
						(string) $deleted_number,
						__('Gelöschter Stornobeleg; Nummer bleibt gesperrt und PDF wurde nicht verändert.', 'wp-small-business'),
						$account_resolver->get_default_account_id(),
						'',
						-($gross_cents - $vat_cents),
						-$vat_cents,
						-$gross_cents,
						''
					);
				}
			}
		}

		return array('rows' => $rows, 'data_gaps' => array_values(array_unique($data_gaps)));
	}

	private function get_woocommerce_orders($type) {
		$orders = array();
		$data_gaps = array();
		$page = 1;
		$max_pages = 1;
		$hard_limit = 250;

		while ($page <= $hard_limit) {
			$result = wc_get_orders(
				array(
					'limit' => 200,
					'paged' => $page,
					'paginate' => true,
					'return' => 'objects',
					'type' => $type,
					'orderby' => 'date',
					'order' => 'ASC',
				)
			);
			$page_orders = is_object($result) && isset($result->orders) ? $result->orders : (is_array($result) ? $result : array());
			$max_pages = is_object($result) && isset($result->max_num_pages) ? max(1, (int) $result->max_num_pages) : 1;
			foreach (is_array($page_orders) ? $page_orders : array() as $order) {
				if (is_object($order) && method_exists($order, 'get_id')) {
					$orders[] = $order;
				}
			}
			if ($page >= $max_pages) {
				break;
			}
			$page++;
		}

		if ($max_pages > $hard_limit) {
			$data_gaps[] = __('Die WooCommerce-Daten überschreiten das sichere Journal-Leselimit; weitere Einträge fehlen in dieser Ansicht.', 'wp-small-business');
		}

		return array('orders' => $orders, 'data_gaps' => $data_gaps);
	}

	private function prepare_expense_rows($include_expenses, $include_depreciation, $start_date, $end_date) {
		global $wpdb;

		$expenses_store = new WP_Small_Business_Expenses_Store();
		$expenses_table = $expenses_store->get_expenses_table_name();
		$allocations_table = $expenses_store->get_allocations_table_name();
		$depreciation_table = $expenses_store->get_depreciation_table_name();
		$accounts_table = (new WP_Small_Business_Accounts_Store())->get_table_name();
		$sql = "
			SELECT
				e.id AS expense_id,
				e.internal_number,
				e.document_date,
				e.supplier_invoice_id,
				e.description,
				e.status,
				e.payment_date,
				e.is_cancelled,
				e.account_id,
				e.net_amount,
				e.vat_amount,
				e.gross_amount,
				e.input_vat_account_id,
				e.output_vat_account_id,
				allocation.id AS allocation_id,
				allocation.allocation_type,
				allocation.description AS allocation_description,
				allocation.account_id AS allocation_account_id,
				allocation.net_amount AS allocation_net_amount,
				allocation.vat_amount AS allocation_vat_amount,
				allocation.gross_amount AS allocation_gross_amount,
				depreciation.id AS depreciation_id,
				depreciation.depreciable_amount,
				depreciation.useful_life_months,
				depreciation.depreciation_start_date,
				COALESCE(allocation_account.account_number, original_account.account_number) AS account_number,
				COALESCE(allocation_account.account_label, original_account.account_label) AS account_label
			FROM {$expenses_table} e
			LEFT JOIN {$allocations_table} allocation ON allocation.expense_id = e.id
			LEFT JOIN {$depreciation_table} depreciation ON depreciation.allocation_id = allocation.id
			LEFT JOIN {$accounts_table} allocation_account ON allocation_account.id = allocation.account_id
			LEFT JOIN {$accounts_table} original_account ON original_account.id = e.account_id
			ORDER BY e.document_date ASC, e.id ASC, allocation.position ASC, allocation.id ASC
		";
		$records = $wpdb->get_results($sql, ARRAY_A);
		$data_gaps = array();
		if (!is_array($records)) {
			$records = array();
			$data_gaps[] = __('Eingangsbelege konnten wegen eines Datenbankfehlers nicht vollständig in das Journal geladen werden.', 'wp-small-business');
		}
		$rows = array();

		foreach ($records as $record) {
			$is_allocation = !empty($record['allocation_id']);
			$is_depreciation = $is_allocation && $record['allocation_type'] === 'depreciation';
			$account_id = (int) ($is_allocation ? $record['allocation_account_id'] : $record['account_id']);
			$account_label = $this->account_parts_label($record['account_number'], $record['account_label']);
			$status = !empty($record['is_cancelled']) ? 'cancelled' : (string) $record['status'];
			$description = trim((string) $record['description']);
			if ($is_allocation && $record['allocation_description'] !== '') {
				$description .= ($description !== '' ? ' – ' : '') . (string) $record['allocation_description'];
			}

			if ($is_depreciation) {
				if (!$include_depreciation) {
					continue;
				}
				$schedule = $expenses_store->calculate_depreciation_schedule($record);
				foreach ($schedule as $period) {
					if ($period['date'] < $start_date || $period['date'] > $end_date) {
						continue;
					}
					$amount_cents = $this->amount_to_cents($period['amount']);
					$rows[] = $this->build_row(
						'depreciation-' . (int) $record['depreciation_id'] . '-' . (int) $period['period'],
						(string) $period['date'],
						'depreciation',
						!empty($record['is_cancelled']) ? 'cancelled' : 'depreciation',
						(int) $record['expense_id'],
						(string) $record['internal_number'],
						sprintf(
							__('Abschreibung %d/%d: %s', 'wp-small-business'),
							(int) $period['period'],
							(int) $record['useful_life_months'],
							$description
						),
						$account_id,
						$account_label,
						$amount_cents,
						0,
						$amount_cents,
						$this->get_expense_edit_url((int) $record['expense_id'])
					);
				}
				continue;
			}

			if (!$include_expenses || $record['document_date'] < $start_date || $record['document_date'] > $end_date) {
				continue;
			}
			$net_cents = $this->amount_to_cents($is_allocation ? $record['allocation_net_amount'] : $record['net_amount']);
			$vat_cents = $this->amount_to_cents($is_allocation ? $record['allocation_vat_amount'] : $record['vat_amount']);
			$gross_cents = $this->amount_to_cents($is_allocation ? $record['allocation_gross_amount'] : $record['gross_amount']);
			$rows[] = $this->build_row(
				'expense-' . (int) $record['expense_id'] . '-' . ($is_allocation ? (int) $record['allocation_id'] : 0),
				(string) $record['document_date'],
				'expense',
				$status,
				(int) $record['expense_id'],
				(string) $record['internal_number'],
				$description,
				$account_id,
				$account_label,
				$net_cents,
				$vat_cents,
				$gross_cents,
				$this->get_expense_edit_url((int) $record['expense_id']),
				array(
					'payment_status' => $status,
					'payment_date' => isset($record['payment_date']) ? (string) $record['payment_date'] : '',
				)
			);
		}

		return array('rows' => $rows, 'data_gaps' => $data_gaps);
	}

	private function build_row($key, $date, $type, $status, $source_id, $number, $description, $account_id, $account_label, $net_cents, $vat_cents, $gross_cents, $edit_url, $metadata = array()) {
		$row = array(
			'key' => (string) $key,
			'date' => (string) $date,
			'type' => (string) $type,
			'status' => sanitize_key($status),
			'source_id' => (int) $source_id,
			'number' => (string) $number,
			'description' => (string) $description,
			'account_id' => (int) $account_id,
			'account_label' => (string) $account_label,
			'net_cents' => (int) $net_cents,
			'vat_cents' => (int) $vat_cents,
			'gross_cents' => (int) $gross_cents,
			'net' => $this->cents_to_decimal($net_cents),
			'vat' => $this->cents_to_decimal($vat_cents),
			'gross' => $this->cents_to_decimal($gross_cents),
			'edit_url' => (string) $edit_url,
		);

		return is_array($metadata) ? array_merge($row, $metadata) : $row;
	}

	private function compare_rows($left, $right) {
		$date_comparison = strcmp((string) $left['date'], (string) $right['date']);
		if ($date_comparison !== 0) {
			return $date_comparison;
		}
		return strcmp((string) $left['key'], (string) $right['key']);
	}

	private function row_matches_search($row, $search) {
		$haystack = implode(
			' ',
			array(
				(string) $row['number'],
				(string) $row['description'],
				(string) $row['account_label'],
			)
		);
		return stripos($haystack, $search) !== false;
	}

	private function get_order_document_date($order) {
		$issued_at = absint($order->get_meta($this->order_invoice_issued_at_meta_key, true));
		if ($issued_at > 0) {
			return wp_date('Y-m-d', $issued_at);
		}
		return $this->date_object_to_date(method_exists($order, 'get_date_created') ? $order->get_date_created() : null);
	}

	private function get_order_payment_data($order) {
		$date_paid = method_exists($order, 'get_date_paid') ? $order->get_date_paid() : null;
		if (!is_object($date_paid) || !method_exists($date_paid, 'getTimestamp')) {
			return array(
				'status' => 'unpaid',
				'date' => '',
			);
		}

		$timestamp = (int) $date_paid->getTimestamp();
		return array(
			'status' => $timestamp > 0 ? 'paid' : 'unpaid',
			'date' => $timestamp > 0 ? gmdate('Y-m-d', $timestamp) : '',
		);
	}

	private function date_object_to_date($date) {
		return is_object($date) && method_exists($date, 'getTimestamp') ? wp_date('Y-m-d', (int) $date->getTimestamp()) : '';
	}

	private function get_order_edit_url($order) {
		if (method_exists($order, 'get_edit_order_url')) {
			return esc_url_raw((string) $order->get_edit_order_url());
		}
		$url = get_edit_post_link((int) $order->get_id(), '');
		if (is_string($url) && $url !== '') {
			return esc_url_raw($url);
		}
		return add_query_arg(
			array('page' => 'wc-orders', 'action' => 'edit', 'id' => (int) $order->get_id()),
			admin_url('admin.php')
		);
	}

	private function get_expense_edit_url($expense_id) {
		return add_query_arg(
			array(
				'page' => 'wp-small-business-expenses',
				'tab' => 'form',
				'edit_expense' => (int) $expense_id,
			),
			admin_url('admin.php')
		);
	}

	private function account_label($account) {
		return is_array($account)
			? $this->account_parts_label(isset($account['account_number']) ? $account['account_number'] : '', isset($account['account_label']) ? $account['account_label'] : '')
			: __('Kein Konto', 'wp-small-business');
	}

	private function account_parts_label($number, $label) {
		$number = trim((string) $number);
		$label = trim((string) $label);
		if ($number === '' && $label === '') {
			return __('Kein Konto', 'wp-small-business');
		}
		return trim($number . ' – ' . $label, ' –');
	}

	private function normalize_date($value) {
		$value = sanitize_text_field((string) $value);
		$timestamp = strtotime($value);
		if ($timestamp === false) {
			return '';
		}
		return gmdate('Y-m-d', $timestamp) === $value ? $value : '';
	}

	private function amount_to_cents($amount) {
		$amount = trim(str_replace(array("\xC2\xA0", ' '), '', (string) $amount));
		if (strpos($amount, ',') !== false) {
			$amount = str_replace('.', '', $amount);
			$amount = str_replace(',', '.', $amount);
		}
		return is_numeric($amount) ? (int) round((float) $amount * 100) : 0;
	}

	private function cents_to_decimal($cents) {
		return round(((int) $cents) / 100, 2);
	}
}
