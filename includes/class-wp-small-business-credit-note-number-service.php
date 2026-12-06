<?php
/**
 * Atomic, HPOS-compatible credit note numbering and migration.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Credit_Note_Number_Service {
	const META_NUMBER = '_wsb_credit_note_number';
	const META_SEQUENCE = '_wsb_credit_note_sequence';
	const META_YEAR = '_wsb_credit_note_year';

	private $numbering_option_key = 'wp_small_business_invoice_numbering';
	private $counter_option_key = 'wp_small_business_credit_note_counter_state';
	private $migration_option_key = 'wp_small_business_credit_note_migration_version';
	private $migration_cursor_option_key = 'wp_small_business_credit_note_migration_offset';
	private $migration_version = '1';
	private $batch_size = 50;

	public function register_hooks() {
		add_action('woocommerce_refund_created', array($this, 'handle_refund_created'), 10, 2);
		add_action('woocommerce_order_refunded', array($this, 'handle_order_refunded'), 10, 2);
		add_action('wp_small_business_migrate_credit_note_numbers', array($this, 'migrate_batch'));
	}

	public function handle_refund_created($refund_id) {
		$this->ensure_refund_number_by_id((int) $refund_id);
	}

	public function handle_order_refunded($order_id, $refund_id) {
		$this->ensure_refund_number_by_id((int) $refund_id);
	}

	public function ensure_refund_number_by_id($refund_id) {
		if ($refund_id < 1 || !function_exists('wc_get_order')) {
			return new WP_Error('invalid_credit_note_refund', __('Ungültige Rückerstattung.', 'wp-small-business'));
		}
		$refund = wc_get_order($refund_id);
		return $refund instanceof WC_Order_Refund
			? $this->ensure_refund_number($refund)
			: new WP_Error('invalid_credit_note_refund', __('Rückerstattung konnte nicht geladen werden.', 'wp-small-business'));
	}

	public function ensure_refund_number($refund) {
		$existing = $this->get_refund_number($refund);
		if ($existing !== '') {
			return $existing;
		}

		$result = $this->assign_missing_refunds((int) $refund->get_id());
		if (is_wp_error($result)) {
			return $result;
		}

		$number = $this->get_refund_number($refund);
		return $number !== ''
			? $number
			: new WP_Error('credit_note_number_unavailable', __('Stornonummer konnte nicht vergeben werden.', 'wp-small-business'));
	}

	public function get_refund_number($refund) {
		return is_object($refund) && method_exists($refund, 'get_meta')
			? trim((string) $refund->get_meta(self::META_NUMBER, true))
			: '';
	}

	public function migrate_batch() {
		if (!function_exists('wc_get_orders')) {
			return;
		}
		if ((string) get_option($this->migration_option_key, '') === $this->migration_version) {
			return;
		}

		$offset = absint(get_option($this->migration_cursor_option_key, 0));
		$result = $this->assign_missing_refunds(0, $this->batch_size, $offset);
		if (is_wp_error($result)) {
			error_log('WP Small Business credit note migration failed: ' . $result->get_error_message());
			return;
		}

		update_option($this->migration_cursor_option_key, (int) $result['next_offset'], false);
		if (!empty($result['has_more'])) {
			$this->schedule_migration_batch();
			return;
		}

		update_option($this->migration_option_key, $this->migration_version, false);
		delete_option($this->migration_cursor_option_key);
	}

	/**
	 * Assigns missing refunds in chronological order while holding one lock.
	 *
	 * @param int $target_refund_id Stop after this refund; zero processes one migration batch.
	 * @param int $limit  Batch limit; zero processes until target.
	 * @param int $offset Migration query offset.
	 *
	 * @return array<string, bool|int>|WP_Error
	 */
	private function assign_missing_refunds($target_refund_id = 0, $limit = 0, $offset = 0) {
		global $wpdb;
		if (!isset($wpdb) || !method_exists($wpdb, 'get_var')) {
			return new WP_Error('credit_note_counter_db_missing', __('Datenbankzugriff für den Stornozähler ist nicht verfügbar.', 'wp-small-business'));
		}

		$lock_name = sprintf('%s:%s:%d', (string) $wpdb->prefix, $this->counter_option_key, get_current_blog_id());
		$lock_acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock_name, 10));
		if ($lock_acquired !== 1) {
			return new WP_Error('credit_note_counter_lock_timeout', __('Stornonummer konnte nicht atomar vergeben werden.', 'wp-small-business'));
		}

		try {
			if ($target_refund_id === 0 && $limit > 0) {
				$result = wc_get_orders(
					array(
						'limit' => $limit,
						'offset' => $offset,
						'paginate' => true,
						'return' => 'objects',
						'type' => 'shop_order_refund',
						'orderby' => array('date' => 'ASC', 'ID' => 'ASC'),
						'order' => 'ASC',
					)
				);
				$refunds = is_object($result) && isset($result->orders) ? $result->orders : array();
				foreach ($refunds as $refund) {
					if ($this->get_refund_number($refund) === '') {
						$assignment = $this->assign_one_refund($refund);
						if (is_wp_error($assignment)) {
							return $assignment;
						}
					}
				}
				$count = count($refunds);
				return array(
					'has_more' => $count >= $limit,
					'next_offset' => $offset + $count,
				);
			}

			$page = 1;
			$target_found = $target_refund_id === 0;
			while ($page <= 10000) {
				$result = wc_get_orders(
					array(
						'limit' => 100,
						'page' => $page,
						'paginate' => true,
						'return' => 'objects',
						'type' => 'shop_order_refund',
						'orderby' => array('date' => 'ASC', 'ID' => 'ASC'),
						'order' => 'ASC',
					)
				);
				$refunds = is_object($result) && isset($result->orders) ? $result->orders : array();
				$max_pages = is_object($result) && isset($result->max_num_pages) ? max(1, (int) $result->max_num_pages) : 1;

				foreach ($refunds as $refund) {
					$number = $this->get_refund_number($refund);
					if ($number === '') {
						$assignment = $this->assign_one_refund($refund);
						if (is_wp_error($assignment)) {
							return $assignment;
						}
					}

					if ($target_refund_id > 0 && (int) $refund->get_id() === $target_refund_id) {
						$target_found = true;
					}
					if ($target_refund_id > 0 && $target_found) {
						return array(
							'has_more' => false,
							'next_offset' => 0,
						);
					}
				}

				if ($page >= $max_pages) {
					break;
				}
				$page++;
			}

			return array(
				'has_more' => !$target_found && $target_refund_id > 0,
				'next_offset' => 0,
			);
		} finally {
			$wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
		}
	}

	private function assign_one_refund($refund) {
		$date = method_exists($refund, 'get_date_created') ? $refund->get_date_created() : null;
		$timestamp = is_object($date) && method_exists($date, 'getTimestamp') ? (int) $date->getTimestamp() : 0;
		if ($timestamp < 1) {
			return new WP_Error('credit_note_date_missing', __('Rückerstattung besitzt kein Erstellungsdatum.', 'wp-small-business'));
		}

		$settings = $this->get_numbering_settings();
		$state = $this->get_counter_state();
		$year = (int) wp_date('Y', $timestamp);
		$initial_start = isset($state['initial_start_value']) ? max(1, (int) $state['initial_start_value']) : max(1, (int) $settings['counter_start_value']);
		$year_sequences = isset($state['next_sequences_by_year']) && is_array($state['next_sequences_by_year'])
			? $state['next_sequences_by_year']
			: array();
		if (!empty($settings['reset_yearly'])) {
			$next_sequence = isset($year_sequences[(string) $year])
				? max(1, (int) $year_sequences[(string) $year])
				: $initial_start;
		} else {
			$next_sequence = isset($state['next_sequence']) && (int) $state['next_sequence'] > 0
				? (int) $state['next_sequence']
				: $initial_start;
		}

		$credit_number = '';
		for ($attempt = 0; $attempt < 1000; $attempt++) {
			$candidate = WP_Small_Business_Number_Format::format(
				$settings,
				'credit_note_number_format',
				$next_sequence,
				$timestamp,
				'ST{YYYY}-{SEQ}'
			);
			if ($candidate !== '' && !$this->credit_number_exists($candidate)) {
				$credit_number = $candidate;
				break;
			}
			$next_sequence++;
		}
		if ($credit_number === '') {
			return new WP_Error('credit_note_counter_exhausted', __('Keine eindeutige Stornonummer konnte vergeben werden.', 'wp-small-business'));
		}

		$refund->update_meta_data(self::META_NUMBER, $credit_number);
		$refund->update_meta_data(self::META_SEQUENCE, (string) $next_sequence);
		$refund->update_meta_data(self::META_YEAR, (string) $year);
		$refund->save();

		$year_sequences[(string) $year] = (string) ($next_sequence + 1);
		$state = array(
			'activated' => '1',
			'initial_start_value' => (string) $initial_start,
			'next_sequence' => (string) ($next_sequence + 1),
			'counter_year' => (string) $year,
			'next_sequences_by_year' => $year_sequences,
			'updated_at' => (string) current_time('timestamp'),
		);
		update_option($this->counter_option_key, $state, false);

		return $credit_number;
	}

	private function schedule_migration_batch() {
		if (!wp_next_scheduled('wp_small_business_migrate_credit_note_numbers')) {
			wp_schedule_single_event(time() + 30, 'wp_small_business_migrate_credit_note_numbers');
		}
	}

	private function credit_number_exists($number) {
		$matches = wc_get_orders(
			array(
				'limit' => 1,
				'return' => 'ids',
				'type' => 'shop_order_refund',
				'meta_key' => self::META_NUMBER,
				'meta_value' => $number,
			)
		);
		$deleted = get_option('wp_small_business_deleted_credit_notes', array());
		return (is_array($matches) && !empty($matches))
			|| (is_array($deleted) && isset($deleted[$number]));
	}

	private function get_numbering_settings() {
		$settings = get_option($this->numbering_option_key, array());
		$settings = is_array($settings) ? $settings : array();
		$settings = wp_parse_args(
			$settings,
			array(
				'credit_note_number_format' => 'ST{YYYY}-{SEQ}',
				'date_format' => 'Ymd',
				'sequence_padding' => '4',
				'counter_start_value' => '1',
				'reset_yearly' => '0',
			)
		);
		$settings['sequence_padding'] = isset($settings['credit_note_sequence_padding'])
			? (string) $settings['credit_note_sequence_padding']
			: '4';
		return $settings;
	}

	private function get_counter_state() {
		$state = get_option($this->counter_option_key, array());
		return is_array($state) ? $state : array();
	}
}
