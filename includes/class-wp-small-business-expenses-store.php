<?php
/**
 * Persistent storage and numbering for incoming invoices and expenses.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Expenses_Store {
	private $schema_version = '4';
	private $schema_version_option_key = 'wp_small_business_expenses_schema_version';

	public function get_expenses_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wp_small_business_expenses';
	}

	public function get_counter_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wp_small_business_expense_counter';
	}

	public function get_allocations_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wp_small_business_expense_allocations';
	}

	public function get_depreciation_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wp_small_business_depreciation_cases';
	}

	public function maybe_migrate() {
		$current_version = (string) get_option($this->schema_version_option_key, '');
		if ($current_version === $this->schema_version) {
			return;
		}

		$this->create_or_update_schema();

		global $wpdb;
		$counter_table = $this->get_counter_table_name();
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$counter_table} (counter_key, next_number) VALUES (%s, %d)",
				'expense',
				1
			)
		);

		update_option($this->schema_version_option_key, $this->schema_version, false);
	}

	private function create_or_update_schema() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();
		$expenses_table = $this->get_expenses_table_name();
		$counter_table = $this->get_counter_table_name();
		$allocations_table = $this->get_allocations_table_name();
		$depreciation_table = $this->get_depreciation_table_name();

		dbDelta(
			"CREATE TABLE {$expenses_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				internal_number varchar(32) NOT NULL,
				document_date date NOT NULL,
				account_id bigint(20) unsigned NOT NULL,
				input_vat_account_id bigint(20) unsigned NULL,
				output_vat_account_id bigint(20) unsigned NULL,
				supplier_invoice_id varchar(255) NOT NULL DEFAULT '',
				description text NOT NULL,
				amount decimal(14,2) NOT NULL,
				vat_mode varchar(20) NOT NULL DEFAULT 'gross',
				vat_rate decimal(6,2) NOT NULL DEFAULT 0,
				net_amount decimal(14,2) NOT NULL,
				vat_amount decimal(14,2) NOT NULL,
				gross_amount decimal(14,2) NOT NULL,
				is_cancelled tinyint(1) unsigned NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'unpaid',
				payment_date date NULL,
				attachment_path varchar(500) NULL,
				attachment_original_name varchar(255) NOT NULL DEFAULT '',
				attachment_mime varchar(100) NOT NULL DEFAULT '',
				attachment_size bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY internal_number (internal_number),
				KEY document_date (document_date),
				KEY account_id (account_id),
				KEY status (status)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$counter_table} (
				counter_key varchar(32) NOT NULL,
				next_number bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (counter_key)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$allocations_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				expense_id bigint(20) unsigned NOT NULL,
				allocation_type varchar(20) NOT NULL,
				position int(10) unsigned NOT NULL,
				description varchar(255) NOT NULL DEFAULT '',
				account_id bigint(20) unsigned NOT NULL,
				input_vat_account_id bigint(20) unsigned NULL,
				output_vat_account_id bigint(20) unsigned NULL,
				net_amount decimal(14,2) NOT NULL,
				vat_amount decimal(14,2) NOT NULL,
				gross_amount decimal(14,2) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY expense_position (expense_id, position),
				KEY expense_id (expense_id),
				KEY allocation_type (allocation_type),
				KEY account_id (account_id)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$depreciation_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				expense_id bigint(20) unsigned NOT NULL,
				allocation_id bigint(20) unsigned NOT NULL,
				depreciable_amount decimal(14,2) NOT NULL,
				useful_life_months int(10) unsigned NOT NULL,
				depreciation_start_date date NOT NULL,
				monthly_amount decimal(14,2) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY allocation_id (allocation_id),
				KEY expense_id (expense_id),
				KEY depreciation_start_date (depreciation_start_date)
			) {$charset_collate};"
		);
	}

	public function get_expenses($args = array()) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'page' => 1,
				'per_page' => 20,
				'search' => '',
			)
		);
		$page = max(1, absint($args['page']));
		$per_page = max(1, min(200, absint($args['per_page'])));
		$offset = ($page - 1) * $per_page;
		$table = $this->get_expenses_table_name();
		$accounts_table = (new WP_Small_Business_Accounts_Store())->get_table_name();
		$allocations_table = $this->get_allocations_table_name();

		$search = trim((string) $args['search']);
		$where_sql = '';
		$where_values = array();
		if ($search !== '') {
			$where_sql = ' WHERE e.internal_number LIKE %s OR e.supplier_invoice_id LIKE %s OR e.description LIKE %s ';
			$like = '%' . $wpdb->esc_like($search) . '%';
			$where_values = array($like, $like, $like);
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} e {$where_sql}";
		if (!empty($where_values)) {
			$count_sql = $wpdb->prepare($count_sql, $where_values);
		}
		$total = (int) $wpdb->get_var($count_sql);

		$query_values = $where_values;
		$query_values[] = $per_page;
		$query_values[] = $offset;
		$query_sql = "
			SELECT e.*, a.account_number, a.account_label,
				(SELECT COUNT(*) FROM {$allocations_table} allocation WHERE allocation.expense_id = e.id) AS allocation_count,
				(SELECT COUNT(*) FROM {$allocations_table} depreciation_allocation WHERE depreciation_allocation.expense_id = e.id AND depreciation_allocation.allocation_type = 'depreciation') AS depreciation_count
			FROM {$table} e
			LEFT JOIN {$accounts_table} a ON a.id = e.account_id
			{$where_sql}
			ORDER BY e.document_date DESC, e.id DESC
			LIMIT %d OFFSET %d
		";
		$rows = $wpdb->get_results($wpdb->prepare($query_sql, $query_values), ARRAY_A);

		return array(
			'rows' => is_array($rows) ? $rows : array(),
			'total' => $total,
			'page' => $page,
			'per_page' => $per_page,
			'max_pages' => max(1, (int) ceil($total / $per_page)),
		);
	}

	public function get_expense_by_id($expense_id) {
		global $wpdb;
		$expense_id = absint($expense_id);
		if ($expense_id < 1) {
			return null;
		}

		$table = $this->get_expenses_table_name();
		$accounts_table = (new WP_Small_Business_Accounts_Store())->get_table_name();
		$sql = $wpdb->prepare(
			"
			SELECT e.*, a.account_number, a.account_label,
				input_vat.account_number AS input_vat_account_number,
				input_vat.account_label AS input_vat_account_label,
				output_vat.account_number AS output_vat_account_number,
				output_vat.account_label AS output_vat_account_label
			FROM {$table} e
			LEFT JOIN {$accounts_table} a ON a.id = e.account_id
			LEFT JOIN {$accounts_table} input_vat ON input_vat.id = e.input_vat_account_id
			LEFT JOIN {$accounts_table} output_vat ON output_vat.id = e.output_vat_account_id
			WHERE e.id = %d
			LIMIT 1
			",
			$expense_id
		);
		$row = $wpdb->get_row($sql, ARRAY_A);
		return is_array($row) ? $row : null;
	}

	public function get_expenses_with_attachments() {
		global $wpdb;

		$table = $this->get_expenses_table_name();
		$rows = $wpdb->get_results(
			"
			SELECT id, internal_number, attachment_path, attachment_original_name
			FROM {$table}
			WHERE attachment_path IS NOT NULL AND attachment_path <> ''
			ORDER BY id ASC
			",
			ARRAY_A
		);

		return is_array($rows) ? $rows : array();
	}

	public function get_allocations_by_expense_id($expense_id) {
		global $wpdb;

		$expense_id = absint($expense_id);
		if ($expense_id < 1) {
			return array();
		}

		$allocations_table = $this->get_allocations_table_name();
		$depreciation_table = $this->get_depreciation_table_name();
		$accounts_table = (new WP_Small_Business_Accounts_Store())->get_table_name();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT allocation.*,
					account.account_number, account.account_label, account.account_type,
					input_vat.account_number AS input_vat_account_number,
					output_vat.account_number AS output_vat_account_number,
					depreciation.id AS depreciation_id,
					depreciation.depreciable_amount,
					depreciation.useful_life_months,
					depreciation.depreciation_start_date,
					depreciation.monthly_amount
				FROM {$allocations_table} allocation
				LEFT JOIN {$accounts_table} account ON account.id = allocation.account_id
				LEFT JOIN {$accounts_table} input_vat ON input_vat.id = allocation.input_vat_account_id
				LEFT JOIN {$accounts_table} output_vat ON output_vat.id = allocation.output_vat_account_id
				LEFT JOIN {$depreciation_table} depreciation ON depreciation.allocation_id = allocation.id
				WHERE allocation.expense_id = %d
				ORDER BY allocation.position ASC, allocation.id ASC
				",
				$expense_id
			),
			ARRAY_A
		);

		return is_array($rows) ? $rows : array();
	}

	public function expense_has_allocations($expense_id) {
		global $wpdb;

		$expense_id = absint($expense_id);
		if ($expense_id < 1) {
			return false;
		}

		$table = $this->get_allocations_table_name();
		return (int) $wpdb->get_var(
			$wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE expense_id = %d", $expense_id)
		) > 0;
	}

	public function get_depreciation_cases($args = array()) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'page' => 1,
				'per_page' => 20,
				'search' => '',
			)
		);
		$page = max(1, absint($args['page']));
		$per_page = max(1, min(200, absint($args['per_page'])));
		$offset = ($page - 1) * $per_page;
		$expenses_table = $this->get_expenses_table_name();
		$allocations_table = $this->get_allocations_table_name();
		$depreciation_table = $this->get_depreciation_table_name();
		$accounts_table = (new WP_Small_Business_Accounts_Store())->get_table_name();

		$where_sql = '';
		$where_values = array();
		$search = trim((string) $args['search']);
		if ($search !== '') {
			$where_sql = ' WHERE expense.internal_number LIKE %s OR expense.supplier_invoice_id LIKE %s OR expense.description LIKE %s OR allocation.description LIKE %s ';
			$like = '%' . $wpdb->esc_like($search) . '%';
			$where_values = array($like, $like, $like, $like);
		}

		$count_sql = "
			SELECT COUNT(*)
			FROM {$depreciation_table} depreciation
			INNER JOIN {$expenses_table} expense ON expense.id = depreciation.expense_id
			INNER JOIN {$allocations_table} allocation ON allocation.id = depreciation.allocation_id
			{$where_sql}
		";
		if (!empty($where_values)) {
			$count_sql = $wpdb->prepare($count_sql, $where_values);
		}
		$total = (int) $wpdb->get_var($count_sql);

		$query_values = $where_values;
		$query_values[] = $per_page;
		$query_values[] = $offset;
		$query_sql = "
			SELECT
				depreciation.*,
				expense.internal_number,
				expense.document_date,
				expense.supplier_invoice_id,
				expense.description AS expense_description,
				expense.status,
				allocation.position,
				allocation.description AS allocation_description,
				allocation.account_id,
				allocation.net_amount,
				allocation.vat_amount,
				allocation.gross_amount,
				account.account_number,
				account.account_label,
				(SELECT COUNT(*) FROM {$allocations_table} all_allocations WHERE all_allocations.expense_id = expense.id) AS allocation_count
			FROM {$depreciation_table} depreciation
			INNER JOIN {$expenses_table} expense ON expense.id = depreciation.expense_id
			INNER JOIN {$allocations_table} allocation ON allocation.id = depreciation.allocation_id
			LEFT JOIN {$accounts_table} account ON account.id = allocation.account_id
			{$where_sql}
			ORDER BY depreciation.depreciation_start_date DESC, expense.document_date DESC, depreciation.id DESC
			LIMIT %d OFFSET %d
		";
		$rows = $wpdb->get_results($wpdb->prepare($query_sql, $query_values), ARRAY_A);

		return array(
			'rows' => is_array($rows) ? $rows : array(),
			'total' => $total,
			'page' => $page,
			'per_page' => $per_page,
			'max_pages' => max(1, (int) ceil($total / $per_page)),
		);
	}

	public function calculate_depreciation_schedule($case) {
		$start_date = isset($case['depreciation_start_date']) ? (string) $case['depreciation_start_date'] : '';
		$months = isset($case['useful_life_months']) ? absint($case['useful_life_months']) : 0;
		$total_cents = $this->amount_to_cents(isset($case['depreciable_amount']) ? $case['depreciable_amount'] : 0);
		$start = DateTimeImmutable::createFromFormat('!Y-m-d', $start_date);
		if (!$start || $start->format('Y-m-d') !== $start_date || $months < 1 || $total_cents < 1) {
			return array();
		}

		$monthly_cents = intdiv($total_cents, $months);
		$allocated_cents = 0;
		$schedule = array();
		for ($month = 0; $month < $months; $month++) {
			$amount_cents = $month === $months - 1 ? $total_cents - $allocated_cents : $monthly_cents;
			$allocated_cents += $amount_cents;
			$period_start = $start->modify('first day of this month')->modify('+' . $month . ' months');
			$period_start = $period_start->setDate(
				(int) $period_start->format('Y'),
				(int) $period_start->format('m'),
				min((int) $start->format('d'), (int) $period_start->format('t'))
			);
			$schedule[] = array(
				'period' => $month + 1,
				'date' => $period_start->format('Y-m-d'),
				'amount' => round($amount_cents / 100, 2),
			);
		}

		return $schedule;
	}

	public function validate_allocations($allocations, $expense_data) {
		if (!is_array($allocations) || count($allocations) < 1) {
			return new WP_Error('invalid_allocations', __('Bitte mindestens einen Buchungsanteil erfassen.', 'wp-small-business'));
		}

		$expected_net_cents = $this->amount_to_cents(isset($expense_data['net_amount']) ? $expense_data['net_amount'] : 0);
		$expected_vat_cents = $this->amount_to_cents(isset($expense_data['vat_amount']) ? $expense_data['vat_amount'] : 0);
		if ($expected_net_cents < 0 || $expected_vat_cents < 0) {
			return new WP_Error('invalid_allocation_target', __('Der abzubildende Belegbetrag ist ungültig.', 'wp-small-business'));
		}

		$account_store = new WP_Small_Business_Accounts_Store();
		$normalized = array();
		$allocated_net_cents = 0;
		$allocated_vat_cents = 0;
		$last_index = count($allocations) - 1;

		foreach (array_values($allocations) as $index => $allocation) {
			$allocation = is_array($allocation) ? $allocation : array();
			$type = sanitize_key(isset($allocation['allocation_type']) ? $allocation['allocation_type'] : '');
			if (!in_array($type, array('expense', 'depreciation'), true)) {
				return new WP_Error('invalid_allocation_type', __('Bitte für jeden Anteil eine gültige Art wählen.', 'wp-small-business'));
			}

			$account_id = absint(isset($allocation['account_id']) ? $allocation['account_id'] : 0);
			$account = $account_id > 0 ? $account_store->get_account_by_id($account_id) : null;
			if (!is_array($account) || (int) $account['is_active'] !== 1) {
				return new WP_Error('invalid_allocation_account', __('Bitte für jeden Anteil ein aktives Buchungskonto wählen.', 'wp-small-business'));
			}

			$input_vat_account_id = absint(isset($allocation['input_vat_account_id']) ? $allocation['input_vat_account_id'] : 0);
			$output_vat_account_id = absint(isset($allocation['output_vat_account_id']) ? $allocation['output_vat_account_id'] : 0);
			foreach (array($input_vat_account_id, $output_vat_account_id) as $vat_account_id) {
				if ($vat_account_id > 0) {
					$vat_account = $account_store->get_account_by_id($vat_account_id);
					if (!is_array($vat_account) || (int) $vat_account['is_active'] !== 1) {
						return new WP_Error('invalid_allocation_vat_account', __('Ein Steuerkonto eines Aufteilungsanteils ist ungültig oder inaktiv.', 'wp-small-business'));
					}
				}
			}

			$net_cents = $index === $last_index ? $expected_net_cents - $allocated_net_cents : $this->amount_to_cents(isset($allocation['net_amount']) ? $allocation['net_amount'] : '');
			$vat_cents = $index === $last_index ? $expected_vat_cents - $allocated_vat_cents : $this->amount_to_cents(isset($allocation['vat_amount']) ? $allocation['vat_amount'] : '');
			if ($net_cents < 0 || $vat_cents < 0 || $net_cents + $vat_cents <= 0) {
				return new WP_Error('invalid_allocation_amount', __('Die Aufteilungsbeträge sind ungültig oder übersteigen den Belegbetrag.', 'wp-small-business'));
			}

			$gross_cents = $net_cents + $vat_cents;
			$row = array(
				'allocation_type' => $type,
				'position' => $index + 1,
				'description' => sanitize_text_field(isset($allocation['description']) ? $allocation['description'] : ''),
				'account_id' => $account_id,
				'input_vat_account_id' => $input_vat_account_id > 0 ? $input_vat_account_id : null,
				'output_vat_account_id' => $output_vat_account_id > 0 ? $output_vat_account_id : null,
				'net_amount' => round($net_cents / 100, 2),
				'vat_amount' => round($vat_cents / 100, 2),
				'gross_amount' => round($gross_cents / 100, 2),
			);

			if ($type === 'depreciation') {
				$depreciable_cents = $this->amount_to_cents(isset($allocation['depreciable_amount']) ? $allocation['depreciable_amount'] : '');
				$months = absint(isset($allocation['useful_life_months']) ? $allocation['useful_life_months'] : 0);
				$start_date = sanitize_text_field(isset($allocation['depreciation_start_date']) ? $allocation['depreciation_start_date'] : '');
				$start_timestamp = strtotime($start_date);
				if ($depreciable_cents < 1 || $depreciable_cents > $gross_cents) {
					return new WP_Error('invalid_depreciable_amount', __('Der abschreibungsfähige Betrag muss größer als 0 und höchstens so hoch wie der Anteil sein.', 'wp-small-business'));
				}
				if ($months < 1 || $months > 1200) {
					return new WP_Error('invalid_useful_life', __('Bitte eine Nutzungsdauer zwischen 1 und 1200 Monaten angeben.', 'wp-small-business'));
				}
				if ($start_date === '' || $start_timestamp === false || date('Y-m-d', $start_timestamp) !== $start_date) {
					return new WP_Error('invalid_depreciation_start', __('Bitte einen gültigen Abschreibungsbeginn angeben.', 'wp-small-business'));
				}

				$row['depreciable_amount'] = round($depreciable_cents / 100, 2);
				$row['useful_life_months'] = $months;
				$row['depreciation_start_date'] = $start_date;
				$row['monthly_amount'] = round(intdiv($depreciable_cents, $months) / 100, 2);
			}

			$normalized[] = $row;
			$allocated_net_cents += $net_cents;
			$allocated_vat_cents += $vat_cents;
		}

		if ($allocated_net_cents !== $expected_net_cents || $allocated_vat_cents !== $expected_vat_cents) {
			return new WP_Error('allocation_sum_mismatch', __('Die Netto- und Steueranteile entsprechen nicht dem Originalbeleg.', 'wp-small-business'));
		}

		return $normalized;
	}

	private function amount_to_cents($amount) {
		$amount = trim(str_replace(array("\xC2\xA0", ' '), '', (string) $amount));
		if (strpos($amount, ',') !== false) {
			$amount = str_replace('.', '', $amount);
			$amount = str_replace(',', '.', $amount);
		}
		if ($amount === '' || !is_numeric($amount)) {
			return 0;
		}
		return (int) round((float) $amount * 100);
	}

	public function insert_expense($data) {
		global $wpdb;

		$expenses_table = $this->get_expenses_table_name();
		$counter_table = $this->get_counter_table_name();
		$now = current_time('mysql');
		$allocations = null;
		if (array_key_exists('allocations', $data)) {
			$allocations = $this->validate_allocations($data['allocations'], $data);
			if (is_wp_error($allocations)) {
				return $allocations;
			}
		}

		$wpdb->query('START TRANSACTION');
		$counter_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT next_number FROM {$counter_table} WHERE counter_key = %s FOR UPDATE",
				'expense'
			),
			ARRAY_A
		);

		if (!is_array($counter_row)) {
			$wpdb->insert(
				$counter_table,
				array('counter_key' => 'expense', 'next_number' => 1),
				array('%s', '%d')
			);
			$counter_row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT next_number FROM {$counter_table} WHERE counter_key = %s FOR UPDATE",
					'expense'
				),
				ARRAY_A
			);
		}

		if (!is_array($counter_row)) {
			$wpdb->query('ROLLBACK');
			return new WP_Error('counter_read_failed', __('Interne Belegnummer konnte nicht reserviert werden.', 'wp-small-business'));
		}

		$next_number = (int) $counter_row['next_number'];
		if ($next_number < 1) {
			$wpdb->query('ROLLBACK');
			return new WP_Error('counter_invalid', __('Der interne Belegnummernkreis ist ungültig.', 'wp-small-business'));
		}
		$internal_number = 'EB-' . str_pad((string) $next_number, 6, '0', STR_PAD_LEFT);

		$insert_data = $this->build_insert_or_update_data($data, $now);
		if (!empty($data['temp_path']) && is_string($data['temp_path']) && is_file($data['temp_path'])) {
			$attachment = $this->move_new_attachment($internal_number, $now, $data);
			if (is_wp_error($attachment)) {
				@unlink($data['temp_path']);
				$wpdb->query('ROLLBACK');
				return $attachment;
			}
			$insert_data['attachment_path'] = $attachment['attachment_path'];
			$insert_data['attachment_original_name'] = $attachment['attachment_original_name'];
			$insert_data['attachment_mime'] = $attachment['attachment_mime'];
			$insert_data['attachment_size'] = $attachment['attachment_size'];
		}
		$insert_data['internal_number'] = $internal_number;
		$insert_data['created_at'] = $now;

		$insert_data = array_merge(
			array('internal_number' => $insert_data['internal_number']),
			$insert_data
		);
		unset($insert_data['created_at']);
		$insert_data['created_at'] = $now;

		$formats = array(
			'%s',
			'%s', '%d', '%d', '%d', '%s', '%s', '%f', '%s', '%f', '%f', '%f', '%f', '%d', '%s',
			'%s', '%s', '%s', '%d', '%s', '%s'
		);
		$inserted = $wpdb->insert($expenses_table, $insert_data, $formats);
		if ($inserted === false) {
			if (!empty($insert_data['attachment_path'])) {
				$this->remove_private_attachment((string) $insert_data['attachment_path']);
			}
			$wpdb->query('ROLLBACK');
			return new WP_Error('db_insert_failed', __('Eingangsrechnung/Ausgabe konnte nicht gespeichert werden.', 'wp-small-business'));
		}

		$expense_id = (int) $wpdb->insert_id;
		if (is_array($allocations)) {
			$saved_allocations = $this->insert_allocations($expense_id, $allocations, $now);
			if (is_wp_error($saved_allocations)) {
				$wpdb->query('ROLLBACK');
				if (!empty($insert_data['attachment_path'])) {
					$this->remove_private_attachment((string) $insert_data['attachment_path']);
				}
				return $saved_allocations;
			}
		}
		$counter_updated = $wpdb->update(
			$counter_table,
			array('next_number' => $next_number + 1),
			array('counter_key' => 'expense'),
			array('%d'),
			array('%s')
		);
		if ($counter_updated === false) {
			$wpdb->query('ROLLBACK');
			if (!empty($insert_data['attachment_path'])) {
				$this->remove_private_attachment((string) $insert_data['attachment_path']);
			}
			return new WP_Error('counter_update_failed', __('Der interne Belegnummernkreis konnte nicht aktualisiert werden.', 'wp-small-business'));
		}

		$wpdb->query('COMMIT');

		return $expense_id;
	}

	public function update_expense($expense_id, $data) {
		global $wpdb;

		$expense_id = absint($expense_id);
		if ($expense_id < 1) {
			return new WP_Error('invalid_expense', __('Ungültige Eingangsrechnung/Ausgabe.', 'wp-small-business'));
		}

		$table = $this->get_expenses_table_name();
		$now = current_time('mysql');
		$requested_allocations = array_key_exists('allocations', $data) ? $data['allocations'] : null;

		$wpdb->query('START TRANSACTION');
		$current = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $expense_id),
			ARRAY_A
		);
		if (!is_array($current)) {
			$wpdb->query('ROLLBACK');
			return new WP_Error('invalid_expense', __('Eingangsrechnung/Ausgabe wurde nicht gefunden.', 'wp-small-business'));
		}
		if (!empty($current['is_cancelled'])) {
			$wpdb->query('ROLLBACK');
			return new WP_Error('expense_cancelled_readonly', __('Stornierte Eingangsrechnungen/Ausgaben können nicht erneut gespeichert werden.', 'wp-small-business'));
		}
		if (!array_key_exists('is_cancelled', $data)) {
			$data['is_cancelled'] = !empty($current['is_cancelled']) ? 1 : 0;
		}

		$has_allocations = $this->expense_has_allocations($expense_id);
		$allocations = null;
		if ($has_allocations) {
			if ($requested_allocations !== null) {
				$wpdb->query('ROLLBACK');
				return new WP_Error('allocation_immutable', __('Gespeicherte Aufteilungs- und Abschreibungsanteile sind unveränderlich.', 'wp-small-business'));
			}
			$immutable_fields = array('account_id', 'input_vat_account_id', 'output_vat_account_id', 'amount', 'vat_mode', 'vat_rate', 'net_amount', 'vat_amount', 'gross_amount');
			foreach ($immutable_fields as $field) {
				$current_value = $current[$field];
				$new_value = isset($data[$field]) ? $data[$field] : null;
				$comparison = strpos($field, 'id') !== false
					? (string) absint($new_value)
					: (string) round((float) $new_value, in_array($field, array('vat_rate'), true) ? 4 : 2);
				$current_comparison = strpos($field, 'id') !== false
					? (string) absint($current_value)
					: (string) round((float) $current_value, in_array($field, array('vat_rate'), true) ? 4 : 2);
				if ($field === 'vat_mode') {
					$comparison = (string) $new_value;
					$current_comparison = (string) $current_value;
				}
				if ($comparison !== $current_comparison) {
					$wpdb->query('ROLLBACK');
					return new WP_Error('expense_amount_immutable', __('Betrag und Kontierung eines aufgeteilten Belegs sind unveränderlich.', 'wp-small-business'));
				}
			}
		} elseif ($requested_allocations !== null) {
			$allocations = $this->validate_allocations($requested_allocations, $data);
			if (is_wp_error($allocations)) {
				$wpdb->query('ROLLBACK');
				return $allocations;
			}
		}

		$update_data = $this->build_insert_or_update_data($data, $now);
		$formats = array(
			'%s', '%d', '%d', '%d', '%s', '%s', '%f', '%s', '%f', '%f', '%f', '%f', '%d', '%s',
			'%s', '%s', '%s', '%d', '%s'
		);
		$updated = $wpdb->update($table, $update_data, array('id' => $expense_id), $formats, array('%d'));

		if ($updated === false) {
			$wpdb->query('ROLLBACK');
			return new WP_Error('db_update_failed', __('Eingangsrechnung/Ausgabe konnte nicht gespeichert werden.', 'wp-small-business'));
		}

		if (is_array($allocations)) {
			$saved_allocations = $this->insert_allocations($expense_id, $allocations, $now);
			if (is_wp_error($saved_allocations)) {
				$wpdb->query('ROLLBACK');
				return $saved_allocations;
			}
		}

		$wpdb->query('COMMIT');
		return true;
	}

	public function cancel_expense($expense_id) {
		global $wpdb;

		$expense_id = absint($expense_id);
		if ($expense_id < 1) {
			return new WP_Error('invalid_expense', __('Ungültige Eingangsrechnung/Ausgabe.', 'wp-small-business'));
		}

		$table = $this->get_expenses_table_name();
		$current = $this->get_expense_by_id($expense_id);
		if (!is_array($current)) {
			return new WP_Error('invalid_expense', __('Eingangsrechnung/Ausgabe wurde nicht gefunden.', 'wp-small-business'));
		}
		if (!empty($current['is_cancelled'])) {
			return new WP_Error('expense_already_cancelled', __('Eingangsrechnung/Ausgabe ist bereits storniert.', 'wp-small-business'));
		}

		$updated = $wpdb->update(
			$table,
			array(
				'is_cancelled' => 1,
				'updated_at' => current_time('mysql'),
			),
			array('id' => $expense_id),
			array('%d', '%s'),
			array('%d')
		);

		if ($updated === false) {
			return new WP_Error('expense_cancel_failed', __('Eingangsrechnung/Ausgabe konnte nicht storniert werden.', 'wp-small-business'));
		}

		return true;
	}

	private function insert_allocations($expense_id, $allocations, $now) {
		global $wpdb;

		$allocations_table = $this->get_allocations_table_name();
		$depreciation_table = $this->get_depreciation_table_name();

		foreach ($allocations as $allocation) {
			$insert_data = array(
				'expense_id' => absint($expense_id),
				'allocation_type' => (string) $allocation['allocation_type'],
				'position' => absint($allocation['position']),
				'description' => (string) $allocation['description'],
				'account_id' => absint($allocation['account_id']),
				'input_vat_account_id' => $allocation['input_vat_account_id'],
				'output_vat_account_id' => $allocation['output_vat_account_id'],
				'net_amount' => (float) $allocation['net_amount'],
				'vat_amount' => (float) $allocation['vat_amount'],
				'gross_amount' => (float) $allocation['gross_amount'],
				'created_at' => $now,
			);
			$inserted = $wpdb->insert(
				$allocations_table,
				$insert_data,
				array('%d', '%s', '%d', '%s', '%d', '%d', '%d', '%f', '%f', '%f', '%s')
			);
			if ($inserted === false) {
				return new WP_Error('allocation_insert_failed', __('Ein Aufteilungsanteil konnte nicht gespeichert werden.', 'wp-small-business'));
			}

			$allocation_id = (int) $wpdb->insert_id;
			if ($allocation['allocation_type'] === 'depreciation') {
				$inserted = $wpdb->insert(
					$depreciation_table,
					array(
						'expense_id' => absint($expense_id),
						'allocation_id' => $allocation_id,
						'depreciable_amount' => (float) $allocation['depreciable_amount'],
						'useful_life_months' => absint($allocation['useful_life_months']),
						'depreciation_start_date' => (string) $allocation['depreciation_start_date'],
						'monthly_amount' => (float) $allocation['monthly_amount'],
						'created_at' => $now,
					),
					array('%d', '%d', '%f', '%d', '%s', '%f', '%s')
				);
				if ($inserted === false) {
					return new WP_Error('depreciation_insert_failed', __('Der Abschreibungsfall konnte nicht gespeichert werden.', 'wp-small-business'));
				}
			}
		}

		return true;
	}

	private function move_new_attachment($internal_number, $now, $data) {
		$upload_dir = wp_upload_dir();
		$base = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
		if ($base === '') {
			return new WP_Error('private_dir_missing', __('Der sichere Ablageordner ist nicht verfügbar.', 'wp-small-business'));
		}

		$private_dir = trailingslashit($base) . 'wp-small-business-private';
		wp_mkdir_p($private_dir);
		$htaccess = trailingslashit($private_dir) . '.htaccess';
		if (!file_exists($htaccess)) {
			@file_put_contents($htaccess, "Require all denied\n");
		}
		$index = trailingslashit($private_dir) . 'index.php';
		if (!file_exists($index)) {
			@file_put_contents($index, "<?php\n// Silence is golden.\n");
		}

		$year = gmdate('Y', strtotime((string) $now));
		if (!empty($data['document_date']) && preg_match('/^\d{4}/', (string) $data['document_date'])) {
			$year = substr((string) $data['document_date'], 0, 4);
		}
		$target_dir = trailingslashit($private_dir) . 'expenses/' . $year;
		wp_mkdir_p($target_dir);

		$filename = sanitize_file_name($internal_number) . '-' . wp_generate_password(12, false, false) . '.' . sanitize_key((string) $data['extension']);
		$target_path = trailingslashit($target_dir) . $filename;
		if (!@rename($data['temp_path'], $target_path)) {
			return new WP_Error('attachment_move_failed', __('Der Beleg konnte nicht sicher gespeichert werden.', 'wp-small-business'));
		}

		$relative = str_replace(trailingslashit($private_dir), '', $target_path);
		$relative = str_replace(array('\\', '/'), '/', $relative);

		return array(
			'attachment_path' => ltrim($relative, '/'),
			'attachment_original_name' => sanitize_file_name((string) $data['attachment_original_name']),
			'attachment_mime' => sanitize_mime_type((string) $data['attachment_mime']),
			'attachment_size' => absint($data['attachment_size']),
		);
	}

	private function remove_private_attachment($relative_path) {
		$upload_dir = wp_upload_dir();
		$base = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
		if ($base === '') {
			return;
		}

		$target = trailingslashit($base) . 'wp-small-business-private/' . ltrim((string) $relative_path, '/');
		$target = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $target);
		$private_real = realpath(trailingslashit($base) . 'wp-small-business-private');
		$target_real = realpath($target);
		if ($private_real !== false && $target_real !== false && strpos($target_real, rtrim($private_real, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0) {
			@unlink($target_real);
		}
	}

	private function build_insert_or_update_data($data, $now) {
		$input_vat_account_id = !empty($data['input_vat_account_id']) ? absint($data['input_vat_account_id']) : null;
		$output_vat_account_id = !empty($data['output_vat_account_id']) ? absint($data['output_vat_account_id']) : null;

		return array(
			'document_date' => (string) $data['document_date'],
			'account_id' => absint($data['account_id']),
			'input_vat_account_id' => $input_vat_account_id,
			'output_vat_account_id' => $output_vat_account_id,
			'supplier_invoice_id' => (string) $data['supplier_invoice_id'],
			'description' => (string) $data['description'],
			'amount' => (float) $data['amount'],
			'vat_mode' => (string) $data['vat_mode'],
			'vat_rate' => (float) $data['vat_rate'],
			'net_amount' => (float) $data['net_amount'],
			'vat_amount' => (float) $data['vat_amount'],
			'gross_amount' => (float) $data['gross_amount'],
			'is_cancelled' => !empty($data['is_cancelled']) ? 1 : 0,
			'status' => (string) $data['status'],
			'payment_date' => !empty($data['payment_date']) ? (string) $data['payment_date'] : null,
			'attachment_path' => isset($data['attachment_path']) ? (string) $data['attachment_path'] : null,
			'attachment_original_name' => isset($data['attachment_original_name']) ? (string) $data['attachment_original_name'] : '',
			'attachment_mime' => isset($data['attachment_mime']) ? (string) $data['attachment_mime'] : '',
			'attachment_size' => isset($data['attachment_size']) ? absint($data['attachment_size']) : 0,
			'updated_at' => $now,
		);
	}
}
