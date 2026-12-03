<?php
/**
 * Persistent account storage, migration, and account queries.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Accounts_Store {
	/**
	 * Accounts schema version.
	 *
	 * @var string
	 */
	private $schema_version = '1';

	/**
	 * Schema version option key.
	 *
	 * @var string
	 */
	private $schema_version_option_key = 'wp_small_business_accounts_schema_version';

	/**
	 * Returns the accounts table name.
	 *
	 * @return string
	 */
	public function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . 'wp_small_business_accounts';
	}

	/**
	 * Creates/updates schema and performs idempotent seeding.
	 */
	public function maybe_migrate() {
		$current_version = (string) get_option($this->schema_version_option_key, '');
		if ($current_version === $this->schema_version) {
			return;
		}

		$this->create_or_update_schema();
		$this->seed_standard_accounts();
		update_option($this->schema_version_option_key, $this->schema_version, false);
	}

	/**
	 * Returns all supported account types based on standard data.
	 *
	 * @return array<int, string>
	 */
	public function get_supported_account_types() {
		$types = array();

		foreach ($this->get_standard_accounts() as $row) {
			if (!in_array($row['account_type'], $types, true)) {
				$types[] = $row['account_type'];
			}
		}

		return $types;
	}

	/**
	 * Returns paginated account rows with optional active filter.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 *
	 * @return array<string, mixed>
	 */
	public function get_accounts($args = array()) {
		global $wpdb;

		$defaults = array(
			'active_only' => false,
			'page'        => 1,
			'per_page'    => 20,
		);
		$args     = wp_parse_args($args, $defaults);

		$page     = max(1, absint($args['page']));
		$per_page = max(1, min(200, absint($args['per_page'])));
		$offset   = ($page - 1) * $per_page;

		$table         = $this->get_table_name();
		$where_sql     = '';
		$where_values  = array();
		$active_only   = !empty($args['active_only']);

		if ($active_only) {
			$where_sql    = ' WHERE a.is_active = %d ';
			$where_values = array(1);
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} a {$where_sql}";
		if (!empty($where_values)) {
			$count_sql = $wpdb->prepare($count_sql, $where_values);
		}
		$total = (int) $wpdb->get_var($count_sql); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$query_values = $where_values;
		$query_values[] = $per_page;
		$query_values[] = $offset;

		$rows_sql = "
			SELECT
				a.id,
				a.account_number,
				a.account_label,
				a.account_type,
				a.input_vat_account_id,
				a.input_vat_rate,
				a.output_vat_account_id,
				a.output_vat_rate,
				a.is_active,
				vat_in.account_number AS input_vat_account_number,
				vat_in.account_label AS input_vat_account_label,
				vat_out.account_number AS output_vat_account_number,
				vat_out.account_label AS output_vat_account_label
			FROM {$table} a
			LEFT JOIN {$table} vat_in ON vat_in.id = a.input_vat_account_id
			LEFT JOIN {$table} vat_out ON vat_out.id = a.output_vat_account_id
			{$where_sql}
			ORDER BY CAST(a.account_number AS UNSIGNED), a.account_number ASC, a.id ASC
			LIMIT %d OFFSET %d
		";
		$rows_sql = $wpdb->prepare($rows_sql, $query_values);
		$rows     = $wpdb->get_results($rows_sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if (!is_array($rows)) {
			$rows = array();
		}

		return array(
			'rows'      => $rows,
			'total'     => $total,
			'page'      => $page,
			'per_page'  => $per_page,
			'max_pages' => max(1, (int) ceil($total / $per_page)),
		);
	}

	/**
	 * Returns all accounts for select fields.
	 *
	 * @param bool $active_only Only include active accounts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_accounts_for_select($active_only = false) {
		global $wpdb;

		$table     = $this->get_table_name();
		$where_sql = $active_only ? ' WHERE is_active = %d ' : '';
		$sql       = "
			SELECT id, account_number, account_label, account_type, is_active
			FROM {$table}
			{$where_sql}
			ORDER BY CAST(account_number AS UNSIGNED), account_number ASC, id ASC
		";

		if ($active_only) {
			$sql = $wpdb->prepare($sql, 1);
		}

		$rows = $wpdb->get_results($sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Returns a single account row by ID.
	 *
	 * @param int $account_id Account ID.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_account_by_id($account_id) {
		global $wpdb;

		$account_id = absint($account_id);
		if ($account_id < 1) {
			return null;
		}

		$table = $this->get_table_name();
		$sql   = $wpdb->prepare(
			"
			SELECT id, account_number, account_label, account_type, input_vat_account_id, input_vat_rate, output_vat_account_id, output_vat_rate, is_active
			FROM {$table}
			WHERE id = %d
			LIMIT 1
		",
			$account_id
		);
		$row   = $wpdb->get_row($sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return is_array($row) ? $row : null;
	}

	/**
	 * Returns account ID by account number.
	 *
	 * @param string $account_number Account number.
	 *
	 * @return int
	 */
	public function get_account_id_by_number($account_number) {
		global $wpdb;

		$account_number = trim((string) $account_number);
		if ($account_number === '') {
			return 0;
		}

		$table = $this->get_table_name();
		$sql   = $wpdb->prepare(
			"SELECT id FROM {$table} WHERE account_number = %s LIMIT 1",
			$account_number
		);

		return (int) $wpdb->get_var($sql); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Returns whether another account with the same number already exists.
	 *
	 * @param string $account_number Account number.
	 * @param int    $exclude_id Optional ID to exclude.
	 *
	 * @return bool
	 */
	public function account_number_exists($account_number, $exclude_id = 0) {
		global $wpdb;

		$account_number = trim((string) $account_number);
		if ($account_number === '') {
			return false;
		}

		$table      = $this->get_table_name();
		$exclude_id = absint($exclude_id);

		if ($exclude_id > 0) {
			$sql = $wpdb->prepare(
				"SELECT id FROM {$table} WHERE account_number = %s AND id != %d LIMIT 1",
				$account_number,
				$exclude_id
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT id FROM {$table} WHERE account_number = %s LIMIT 1",
				$account_number
			);
		}

		return (int) $wpdb->get_var($sql) > 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Inserts a new account row.
	 *
	 * @param array<string, mixed> $data Sanitized account payload.
	 *
	 * @return int|WP_Error
	 */
	public function insert_account($data) {
		global $wpdb;

		$table = $this->get_table_name();
		$now   = current_time('mysql');

		$insert_data = array(
			'account_number'       => (string) $data['account_number'],
			'account_label'        => (string) $data['account_label'],
			'account_type'         => (string) $data['account_type'],
			'input_vat_account_id' => isset($data['input_vat_account_id']) ? absint($data['input_vat_account_id']) : null,
			'input_vat_rate'       => $this->normalize_nullable_decimal($data['input_vat_rate']),
			'output_vat_account_id'=> isset($data['output_vat_account_id']) ? absint($data['output_vat_account_id']) : null,
			'output_vat_rate'      => $this->normalize_nullable_decimal($data['output_vat_rate']),
			'is_active'            => !empty($data['is_active']) ? 1 : 0,
			'created_at'           => $now,
			'updated_at'           => $now,
		);

		$formats = array('%s', '%s', '%s', '%d', '%f', '%d', '%f', '%d', '%s', '%s');
		if ($insert_data['input_vat_account_id'] === 0) {
			$insert_data['input_vat_account_id'] = null;
		}
		if ($insert_data['output_vat_account_id'] === 0) {
			$insert_data['output_vat_account_id'] = null;
		}

		$result = $wpdb->insert($table, $insert_data, $formats);
		if ($result === false) {
			return new WP_Error('db_insert_failed', __('Konto konnte nicht gespeichert werden.', 'wp-small-business'));
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates an existing account row.
	 *
	 * @param int                 $account_id Account ID.
	 * @param array<string, mixed> $data Sanitized account payload.
	 *
	 * @return bool|WP_Error
	 */
	public function update_account($account_id, $data) {
		global $wpdb;

		$account_id = absint($account_id);
		if ($account_id < 1) {
			return new WP_Error('invalid_account', __('Ungültiges Konto.', 'wp-small-business'));
		}

		$table       = $this->get_table_name();
		$update_data = array(
			'account_number'       => (string) $data['account_number'],
			'account_label'        => (string) $data['account_label'],
			'account_type'         => (string) $data['account_type'],
			'input_vat_account_id' => isset($data['input_vat_account_id']) ? absint($data['input_vat_account_id']) : null,
			'input_vat_rate'       => $this->normalize_nullable_decimal($data['input_vat_rate']),
			'output_vat_account_id'=> isset($data['output_vat_account_id']) ? absint($data['output_vat_account_id']) : null,
			'output_vat_rate'      => $this->normalize_nullable_decimal($data['output_vat_rate']),
			'is_active'            => !empty($data['is_active']) ? 1 : 0,
			'updated_at'           => current_time('mysql'),
		);

		if ($update_data['input_vat_account_id'] === 0) {
			$update_data['input_vat_account_id'] = null;
		}
		if ($update_data['output_vat_account_id'] === 0) {
			$update_data['output_vat_account_id'] = null;
		}

		$formats = array('%s', '%s', '%s', '%d', '%f', '%d', '%f', '%d', '%s');
		$result  = $wpdb->update($table, $update_data, array('id' => $account_id), $formats, array('%d'));

		if ($result === false) {
			return new WP_Error('db_update_failed', __('Konto konnte nicht gespeichert werden.', 'wp-small-business'));
		}

		return true;
	}

	/**
	 * Deletes an account row.
	 *
	 * @param int $account_id Account ID.
	 *
	 * @return bool|WP_Error
	 */
	public function delete_account($account_id) {
		global $wpdb;

		$account_id = absint($account_id);
		if ($account_id < 1) {
			return new WP_Error('invalid_account', __('Ungültiges Konto.', 'wp-small-business'));
		}

		$table  = $this->get_table_name();
		$result = $wpdb->delete($table, array('id' => $account_id), array('%d'));
		if ($result === false) {
			return new WP_Error('db_delete_failed', __('Konto konnte nicht gelöscht werden.', 'wp-small-business'));
		}

		return true;
	}

	/**
	 * Returns accounts that reference a given account.
	 *
	 * @param int $account_id Referenced account ID.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_referencing_accounts($account_id) {
		global $wpdb;

		$account_id = absint($account_id);
		if ($account_id < 1) {
			return array();
		}

		$table = $this->get_table_name();
		$sql   = $wpdb->prepare(
			"
			SELECT
				id,
				account_number,
				account_label,
				is_active,
				CASE WHEN input_vat_account_id = %d THEN 1 ELSE 0 END AS uses_input_vat,
				CASE WHEN output_vat_account_id = %d THEN 1 ELSE 0 END AS uses_output_vat
			FROM {$table}
			WHERE input_vat_account_id = %d OR output_vat_account_id = %d
			ORDER BY CAST(account_number AS UNSIGNED), account_number ASC, id ASC
		",
			$account_id,
			$account_id,
			$account_id,
			$account_id
		);
		$rows  = $wpdb->get_results($sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = is_array($rows) ? $rows : array();

		$expenses_table = $wpdb->prefix . 'wp_small_business_expenses';
		$allocations_table = $wpdb->prefix . 'wp_small_business_expense_allocations';
		$expense_references_sql = $wpdb->prepare(
			"
			SELECT
				internal_number AS account_number,
				description AS account_label,
				CASE WHEN account_id = %d THEN 1 ELSE 0 END AS uses_booking,
				CASE WHEN input_vat_account_id = %d THEN 1 ELSE 0 END AS uses_input_vat,
				CASE WHEN output_vat_account_id = %d THEN 1 ELSE 0 END AS uses_output_vat
			FROM {$expenses_table}
			WHERE account_id = %d OR input_vat_account_id = %d OR output_vat_account_id = %d
			ORDER BY internal_number ASC
			",
			$account_id,
			$account_id,
			$account_id,
			$account_id,
			$account_id,
			$account_id
		);
		$expense_references = $wpdb->get_results($expense_references_sql, ARRAY_A);
		if (is_array($expense_references)) {
			$rows = array_merge($rows, $expense_references);
		}

		$allocation_references_sql = $wpdb->prepare(
			"
			SELECT
				expense.internal_number AS account_number,
				CONCAT('Aufteilung: ', allocation.description) AS account_label,
				CASE WHEN allocation.account_id = %d THEN 1 ELSE 0 END AS uses_booking,
				CASE WHEN allocation.input_vat_account_id = %d THEN 1 ELSE 0 END AS uses_input_vat,
				CASE WHEN allocation.output_vat_account_id = %d THEN 1 ELSE 0 END AS uses_output_vat
			FROM {$allocations_table} allocation
			INNER JOIN {$expenses_table} expense ON expense.id = allocation.expense_id
			WHERE allocation.account_id = %d
				OR allocation.input_vat_account_id = %d
				OR allocation.output_vat_account_id = %d
			ORDER BY expense.internal_number ASC, allocation.position ASC
			",
			$account_id,
			$account_id,
			$account_id,
			$account_id,
			$account_id,
			$account_id
		);
		$allocation_references = $wpdb->get_results($allocation_references_sql, ARRAY_A);
		if (is_array($allocation_references)) {
			$rows = array_merge($rows, $allocation_references);
		}

		return $rows;
	}

	/**
	 * Creates/updates accounts database table.
	 */
	private function create_or_update_schema() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = $this->get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			account_number varchar(64) NOT NULL,
			account_label varchar(255) NOT NULL,
			account_type varchar(100) NOT NULL,
			input_vat_account_id bigint(20) unsigned NULL,
			input_vat_rate decimal(6,2) NULL,
			output_vat_account_id bigint(20) unsigned NULL,
			output_vat_rate decimal(6,2) NULL,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY account_number (account_number),
			KEY input_vat_account_id (input_vat_account_id),
			KEY output_vat_account_id (output_vat_account_id),
			KEY is_active (is_active)
		) {$charset_collate};";

		dbDelta($sql);
	}

	/**
	 * Seeds standard account records idempotently.
	 */
	private function seed_standard_accounts() {
		global $wpdb;

		$table        = $this->get_table_name();
		$now          = current_time('mysql');
		$existing     = $wpdb->get_results("SELECT id, account_number FROM {$table}", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$number_to_id = array();

		if (is_array($existing)) {
			foreach ($existing as $row) {
				$number = isset($row['account_number']) ? (string) $row['account_number'] : '';
				$id     = isset($row['id']) ? absint($row['id']) : 0;
				if ($number !== '' && $id > 0) {
					$number_to_id[$number] = $id;
				}
			}
		}

		$inserted_numbers = array();
		foreach ($this->get_standard_accounts() as $standard) {
			$number = $standard['account_number'];
			if (isset($number_to_id[$number])) {
				continue;
			}

			$inserted = $wpdb->insert(
				$table,
				array(
					'account_number'       => $number,
					'account_label'        => $standard['account_label'],
					'account_type'         => $standard['account_type'],
					'input_vat_account_id' => null,
					'input_vat_rate'       => null,
					'output_vat_account_id'=> null,
					'output_vat_rate'      => null,
					'is_active'            => 1,
					'created_at'           => $now,
					'updated_at'           => $now,
				),
				array('%s', '%s', '%s', '%d', '%f', '%d', '%f', '%d', '%s', '%s')
			);

			if ($inserted === false) {
				continue;
			}

			$inserted_id = absint($wpdb->insert_id);
			if ($inserted_id > 0) {
				$number_to_id[$number] = $inserted_id;
				$inserted_numbers[]    = $number;
			}
		}

		foreach ($inserted_numbers as $number) {
			$account_id = isset($number_to_id[$number]) ? absint($number_to_id[$number]) : 0;
			if ($account_id < 1) {
				continue;
			}

			$standard = $this->find_standard_account_by_number($number);
			if ($standard === null) {
				continue;
			}

			$input_ref_id  = null;
			$input_ref_num = $standard['input_vat_account_number'];
			if ($input_ref_num !== null && isset($number_to_id[$input_ref_num])) {
				$input_ref_id = absint($number_to_id[$input_ref_num]);
			}

			$output_ref_id  = null;
			$output_ref_num = $standard['output_vat_account_number'];
			if ($output_ref_num !== null && isset($number_to_id[$output_ref_num])) {
				$output_ref_id = absint($number_to_id[$output_ref_num]);
			}

			$wpdb->update(
				$table,
				array(
					'input_vat_account_id' => $input_ref_id,
					'input_vat_rate'       => $input_ref_id !== null ? $this->normalize_nullable_decimal($standard['input_vat_rate']) : null,
					'output_vat_account_id'=> $output_ref_id,
					'output_vat_rate'      => $output_ref_id !== null ? $this->normalize_nullable_decimal($standard['output_vat_rate']) : null,
					'updated_at'           => $now,
				),
				array('id' => $account_id),
				array('%d', '%f', '%d', '%f', '%s'),
				array('%d')
			);
		}
	}

	/**
	 * Finds one standard account by account number.
	 *
	 * @param string $account_number Account number.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find_standard_account_by_number($account_number) {
		foreach ($this->get_standard_accounts() as $standard) {
			if ($standard['account_number'] === $account_number) {
				return $standard;
			}
		}

		return null;
	}

	/**
	 * Normalizes nullable decimal values.
	 *
	 * @param mixed $value Decimal value or null.
	 *
	 * @return float|null
	 */
	private function normalize_nullable_decimal($value) {
		if ($value === null || $value === '') {
			return null;
		}

		return (float) $value;
	}

	/**
	 * Returns default account definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_standard_accounts() {
		return array(
			array('account_number' => '100', 'account_label' => 'Allgemeines Ausgabenkonto (kein passenderes Konto?)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => null, 'input_vat_rate' => null, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '110', 'account_label' => 'Waren, Rohstoffe und Hilfsstoffe', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '111', 'account_label' => 'Bürobedarf', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '112', 'account_label' => 'Fortbildungskosten', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '113', 'account_label' => 'Verbrauchsmaterial (bitte auf Konto 110 buchen)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '114', 'account_label' => 'Rechts- und Steuerberatung, Buchführung', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '115', 'account_label' => 'Fachliteratur', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '120', 'account_label' => 'Bezogene Leistungen für unmittelbaren Betriebszweck', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '121', 'account_label' => 'Porto', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '122', 'account_label' => 'Telekommunikation', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '123', 'account_label' => 'Energie', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '124', 'account_label' => 'Beiträge, Gebühren, Abgaben und Versicherungen (ohne Gebäude und Kfz)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '125', 'account_label' => 'Werbekosten', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '130', 'account_label' => 'Gehälter, Löhne, Versicherungsbeiträge für Arbeitnehmer', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '140', 'account_label' => 'Aufwendungen für geringwertige Wirtschaftsgüter (GWG)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '150', 'account_label' => 'Miete/Pacht für Geschäftsräume', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '155', 'account_label' => 'Miete/Leasing für bewegliche Wirtschaftsgüter', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '160', 'account_label' => 'Aufwendungen für Grundstücke', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '165', 'account_label' => 'Erhaltungsaufwendungen für betrieblich genutzte Grundstücke', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '170', 'account_label' => 'Aufwendungen für ein häusliches Arbeitszimmer', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '175', 'account_label' => 'Tagespauschale für die Tätigkeit in der häuslichen Wohnung', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '180', 'account_label' => 'Verpflegungsmehraufwendungen', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '181', 'account_label' => 'Fahrtkosten öffentlich (Bahn, ÖPNV, Taxi)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '182', 'account_label' => 'Übernachtungs- und Reisenebenkosten bei Geschäftsreisen', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '183', 'account_label' => 'Privat-PKW für betriebliche Fahrten', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '184', 'account_label' => 'Laufende und feste KFZ-Kosten ohne AFA und Zinsen', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '185', 'account_label' => 'Miete / Aufwendungen für doppelte Haushaltsführung', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '186', 'account_label' => 'KFZ-Leasingkosten', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '187', 'account_label' => 'Steuern, Versicherung, Maut für KFZ', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '188', 'account_label' => 'KFZ-Kosten für Wege zwischen Wohnung und Betriebsstätte; Familienheimfahrten', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '189', 'account_label' => 'Mindestens abziehbare KFZ-Kosten für Wege zw. Wohnung und Betriebsstätte', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '190', 'account_label' => 'Geschenke - abziehbar', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '195', 'account_label' => 'Geschenke - nicht abziehbar', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '200', 'account_label' => 'Bewirtung - abziehbar', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '205', 'account_label' => 'Bewirtung - nicht abziehbar', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '210', 'account_label' => 'Sonstige abziehbare Betriebsausgaben', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '215', 'account_label' => 'Sonstige nicht abziehbare Betriebsausgaben', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '220', 'account_label' => 'Instandhaltung und Reparaturen', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '221', 'account_label' => 'Laufende EDV-Kosten', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '222', 'account_label' => 'Abfallbeseitigung und Entsorgung', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '223', 'account_label' => 'Verpackung und Transport', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '230', 'account_label' => 'Betriebsausgabenpauschale für bestimmte Berufsgruppen', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '235', 'account_label' => 'Freibetrag nach §3 Nr.26 und 26a EStG', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '240', 'account_label' => 'Schuldzinsen (Finanzierung von Anschaffungs-/Herstellungskosten)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '245', 'account_label' => 'Übrige Schuldzinsen (nicht abziehbar)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '246', 'account_label' => 'Übrige Schuldzinsen (abziehbar)', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '300', 'account_label' => 'AfA auf unbewegliche Wirtschaftsgüter', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '310', 'account_label' => 'AfA auf immaterielle Wirtschaftsgüter', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '320', 'account_label' => 'AfA auf bewegliche Wirtschaftsgüter', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '330', 'account_label' => 'Sonderabschreibungen nach §7g EStG', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '340', 'account_label' => 'Herabsetzungsbeträge nach §7g Abs. 2 EStG', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '350', 'account_label' => 'Auflösung Sammelposten nach §6 Abs. 2a EStG', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '360', 'account_label' => 'Restbuchwert der ausgeschiedenen Anlagegüter', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '100', 'input_vat_rate' => 19, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '450', 'account_label' => 'Entnahme vom Geschäftskonto', 'account_type' => 'Neutral', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '496', 'account_label' => 'Gewerbesteuer - nicht abziehbar', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '497', 'account_label' => 'Gewerbesteuer - abziehbar', 'account_type' => 'Ausgaben', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '498', 'account_label' => 'Vorsteuerbeträge', 'account_type' => 'Ausgaben (Steuer)', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '499', 'account_label' => 'An das FA gezahlte Umsatzsteuer', 'account_type' => 'Ausgaben (Steuer)', 'input_vat_account_number' => '120', 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '500', 'account_label' => 'Allgemeines Einnahmenkonto', 'account_type' => 'Einnahmen', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '520', 'account_label' => 'Umsatzsteuer 0 %', 'account_type' => 'Neutral', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '600', 'account_label' => 'Entnahme von Anlagevermögen', 'account_type' => 'Einnahmen', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '500', 'output_vat_rate' => 19),
			array('account_number' => '605', 'account_label' => 'Veräußerung von Anlagevermögen', 'account_type' => 'Einnahmen', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '500', 'output_vat_rate' => 19),
			array('account_number' => '610', 'account_label' => 'Sonstige Sach-, Nutzungs- und Leistungsentnahmen', 'account_type' => 'Einnahmen', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '500', 'output_vat_rate' => 19),
			array('account_number' => '620', 'account_label' => 'Private KFZ-Nutzung', 'account_type' => 'Einnahmen', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '500', 'output_vat_rate' => 19),
			array('account_number' => '630', 'account_label' => 'Private Telefonnutzung', 'account_type' => 'Einnahmen', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '500', 'output_vat_rate' => 19),
			array('account_number' => '650', 'account_label' => 'Einlage auf das Geschäftskonto', 'account_type' => 'Neutral', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => null, 'output_vat_rate' => null),
			array('account_number' => '998', 'account_label' => 'Vereinnahmte Umsatzsteuer', 'account_type' => 'Einnahmen (Steuer)', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '520', 'output_vat_rate' => 0),
			array('account_number' => '999', 'account_label' => 'Vom FA erstattete Umsatzsteuer', 'account_type' => 'Einnahmen (Steuer)', 'input_vat_account_number' => null, 'input_vat_rate' => 0, 'output_vat_account_number' => '520', 'output_vat_rate' => 0),
		);
	}
}
