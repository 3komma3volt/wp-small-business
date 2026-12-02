<?php
/**
 * Persistent storage and numbering for incoming invoices and expenses.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Expenses_Store {
	private $schema_version = '1';
	private $schema_version_option_key = 'wp_small_business_expenses_schema_version';

	public function get_expenses_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wp_small_business_expenses';
	}

	public function get_counter_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wp_small_business_expense_counter';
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
				status varchar(20) NOT NULL DEFAULT 'unpaid',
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
			SELECT e.*, a.account_number, a.account_label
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

	public function insert_expense($data) {
		global $wpdb;

		$expenses_table = $this->get_expenses_table_name();
		$counter_table = $this->get_counter_table_name();
		$now = current_time('mysql');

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
			'%s', '%d', '%d', '%d', '%s', '%s', '%f', '%s', '%f', '%f', '%f', '%f', '%s',
			'%s', '%s', '%s', '%d', '%s', '%s'
		);
		$inserted = $wpdb->insert($expenses_table, $insert_data, $formats);
		if ($inserted === false) {
			if (!empty($insert_data['attachment_path'])) {
				$upload_dir = wp_upload_dir();
				$base = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
				if ($base !== '') {
					$target = trailingslashit($base) . 'wp-small-business-private/' . ltrim((string) $insert_data['attachment_path'], '/');
					@unlink(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $target));
				}
			}
			$wpdb->query('ROLLBACK');
			return new WP_Error('db_insert_failed', __('Eingangsrechnung/Ausgabe konnte nicht gespeichert werden.', 'wp-small-business'));
		}

		$expense_id = (int) $wpdb->insert_id;
		$counter_updated = $wpdb->update(
			$counter_table,
			array('next_number' => $next_number + 1),
			array('counter_key' => 'expense'),
			array('%d'),
			array('%s')
		);
		if ($counter_updated === false) {
			$wpdb->query('ROLLBACK');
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
		$update_data = $this->build_insert_or_update_data($data, current_time('mysql'));
		$formats = array(
			'%s', '%d', '%d', '%d', '%s', '%s', '%f', '%s', '%f', '%f', '%f', '%f', '%s',
			'%s', '%s', '%s', '%d', '%s'
		);
		$updated = $wpdb->update($table, $update_data, array('id' => $expense_id), $formats, array('%d'));

		if ($updated === false) {
			return new WP_Error('db_update_failed', __('Eingangsrechnung/Ausgabe konnte nicht gespeichert werden.', 'wp-small-business'));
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
			'status' => (string) $data['status'],
			'attachment_path' => isset($data['attachment_path']) ? (string) $data['attachment_path'] : null,
			'attachment_original_name' => isset($data['attachment_original_name']) ? (string) $data['attachment_original_name'] : '',
			'attachment_mime' => isset($data['attachment_mime']) ? (string) $data['attachment_mime'] : '',
			'attachment_size' => isset($data['attachment_size']) ? absint($data['attachment_size']) : 0,
			'updated_at' => $now,
		);
	}
}
