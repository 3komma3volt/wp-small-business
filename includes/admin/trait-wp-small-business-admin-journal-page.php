<?php
/**
 * Read-only journal page.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Journal_Page_Trait {
	public function render_journal_page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Seite.', 'wp-small-business'));
		}

		$current_year = (string) wp_date('Y');
		$start_date = isset($_GET['journal_start']) ? sanitize_text_field(wp_unslash($_GET['journal_start'])) : $current_year . '-01-01';
		$end_date = isset($_GET['journal_end']) ? sanitize_text_field(wp_unslash($_GET['journal_end'])) : $current_year . '-12-31';
		$type = isset($_GET['journal_type']) ? sanitize_key(wp_unslash($_GET['journal_type'])) : 'all';
		$status = isset($_GET['journal_status']) ? sanitize_key(wp_unslash($_GET['journal_status'])) : 'all';
		$account_id = isset($_GET['journal_account']) ? absint(wp_unslash($_GET['journal_account'])) : 0;
		$search = isset($_GET['journal_search']) ? sanitize_text_field(wp_unslash($_GET['journal_search'])) : '';
		$page = isset($_GET['journal_page']) ? absint(wp_unslash($_GET['journal_page'])) : 1;

		$service = new WP_Small_Business_Journal_Service();
		$data = $service->prepare(
			array(
				'start_date' => $start_date,
				'end_date' => $end_date,
				'type' => $type,
				'status' => $status,
				'account_id' => $account_id,
				'search' => $search,
				'page' => $page,
				'per_page' => 20,
			)
		);

		$accounts = (new WP_Small_Business_Accounts_Store())->get_accounts_for_select(false);
		?>
		<div class="wrap">
			<h1><?php echo esc_html__('Journal', 'wp-small-business'); ?></h1>
			<p><?php echo esc_html__('Chronologische Read-only-Übersicht. Summen beziehen sich auf alle aktuell gefilterten Journalzeilen.', 'wp-small-business'); ?></p>

			<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
				<input type="hidden" name="page" value="wp-small-business">
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php echo esc_html__('Zeitraum', 'wp-small-business'); ?></th>
							<td>
								<label for="journal-start" class="screen-reader-text"><?php echo esc_html__('Von', 'wp-small-business'); ?></label>
								<input type="date" id="journal-start" name="journal_start" value="<?php echo esc_attr($start_date); ?>" required>
								<label for="journal-end"><?php echo esc_html__('bis', 'wp-small-business'); ?></label>
								<input type="date" id="journal-end" name="journal_end" value="<?php echo esc_attr($end_date); ?>" required>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__('Filter', 'wp-small-business'); ?></th>
							<td style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
								<label>
									<span class="screen-reader-text"><?php echo esc_html__('Art', 'wp-small-business'); ?></span>
									<select name="journal_type">
										<option value="all" <?php selected($type, 'all'); ?>><?php echo esc_html__('Alle Arten', 'wp-small-business'); ?></option>
										<option value="sale" <?php selected($type, 'sale'); ?>><?php echo esc_html__('Verkäufe', 'wp-small-business'); ?></option>
										<option value="refund" <?php selected($type, 'refund'); ?>><?php echo esc_html__('Rückerstattungen', 'wp-small-business'); ?></option>
										<option value="expense" <?php selected($type, 'expense'); ?>><?php echo esc_html__('Eingangsbelege/Ausgaben', 'wp-small-business'); ?></option>
										<option value="depreciation" <?php selected($type, 'depreciation'); ?>><?php echo esc_html__('Abschreibungen', 'wp-small-business'); ?></option>
									</select>
								</label>
								<label>
									<span class="screen-reader-text"><?php echo esc_html__('Status', 'wp-small-business'); ?></span>
									<select name="journal_status">
										<?php foreach ($this->get_journal_status_options() as $status_key => $status_label) : ?>
											<option value="<?php echo esc_attr($status_key); ?>" <?php selected($status, $status_key); ?>><?php echo esc_html($status_label); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label>
									<span class="screen-reader-text"><?php echo esc_html__('Konto', 'wp-small-business'); ?></span>
									<select name="journal_account">
										<option value="0"><?php echo esc_html__('Alle Konten', 'wp-small-business'); ?></option>
										<?php foreach ($accounts as $account) : ?>
											<?php
											$account_label = (string) $account['account_number'] . ' – ' . (string) $account['account_label'];
											if (empty($account['is_active'])) {
												$account_label .= ' (' . __('inaktiv', 'wp-small-business') . ')';
											}
											?>
											<option value="<?php echo esc_attr((string) $account['id']); ?>" <?php selected($account_id, (int) $account['id']); ?>>
												<?php echo esc_html($account_label); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
								<label>
									<span class="screen-reader-text"><?php echo esc_html__('Suche', 'wp-small-business'); ?></span>
									<input type="search" name="journal_search" value="<?php echo esc_attr($search); ?>" placeholder="<?php echo esc_attr__('Nummer, Beschreibung, Konto', 'wp-small-business'); ?>">
								</label>
								<?php submit_button(__('Filtern', 'wp-small-business'), 'primary', 'submit', false); ?>
							</td>
						</tr>
					</tbody>
				</table>
			</form>

			<?php if (is_wp_error($data)) : ?>
				<div class="notice notice-error"><p><?php echo esc_html($data->get_error_message()); ?></p></div>
			<?php else : ?>
				<?php if (!empty($data['data_gaps'])) : ?>
					<div class="notice notice-warning">
						<?php foreach ($data['data_gaps'] as $gap) : ?>
							<p><?php echo esc_html($gap); ?></p>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<h2><?php echo esc_html__('Summen der gefilterten Einträge', 'wp-small-business'); ?></h2>
				<table class="widefat striped" style="max-width:640px;">
					<tbody>
						<tr><th><?php echo esc_html__('Anzahl', 'wp-small-business'); ?></th><td><?php echo esc_html((string) $data['total']); ?></td></tr>
						<tr><th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_journal_amount($data['totals']['net'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Steuer', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_journal_amount($data['totals']['vat'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th><td><strong><?php echo esc_html($this->format_journal_amount($data['totals']['gross'])); ?></strong></td></tr>
					</tbody>
				</table>

				<h2><?php echo esc_html__('Einträge', 'wp-small-business'); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php echo esc_html__('Rechnungs-/Belegdatum', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Zahlungsdatum', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Art', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Nummer', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Steuer', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if (empty($data['rows'])) : ?>
							<tr><td colspan="10"><?php echo esc_html__('Keine Journal-Einträge für die gewählten Filter.', 'wp-small-business'); ?></td></tr>
						<?php else : ?>
							<?php foreach ($data['rows'] as $row) : ?>
								<tr>
									<td><?php echo esc_html($row['date']); ?></td>
									<td><?php echo esc_html(isset($row['payment_date']) && $row['payment_date'] !== '' ? $row['payment_date'] : '—'); ?></td>
									<td><?php echo esc_html($this->get_journal_type_label($row['type'])); ?></td>
									<td>
										<?php if ($row['edit_url'] !== '') : ?>
											<a href="<?php echo esc_url($row['edit_url']); ?>"><code><?php echo esc_html($row['number']); ?></code></a>
										<?php else : ?>
											<code><?php echo esc_html($row['number']); ?></code>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html($row['description']); ?></td>
									<td><?php echo esc_html($row['account_label']); ?></td>
									<td>
										<?php if ($row['type'] === 'sale') : ?>
											<?php echo esc_html($this->get_journal_payment_status_label(isset($row['payment_status']) ? $row['payment_status'] : 'unpaid')); ?>
											<br><small><?php echo esc_html__('Bestellstatus:', 'wp-small-business'); ?> <?php echo esc_html($this->get_journal_status_label($row['status'])); ?></small>
										<?php else : ?>
											<?php echo esc_html($this->get_journal_status_label($row['status'])); ?>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html($this->format_journal_amount($row['net'])); ?></td>
									<td><?php echo esc_html($this->format_journal_amount($row['vat'])); ?></td>
									<td><?php echo esc_html($this->format_journal_amount($row['gross'])); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<?php $this->render_journal_pagination($data); ?>
				<p class="description">
					<?php echo esc_html__('Abschreibungsfälle erscheinen ausschließlich als monatliche Journalzeilen; der Original-Abschreibungsanteil wird nicht zusätzlich geführt.', 'wp-small-business'); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function get_journal_status_options() {
		$options = array(
			'all' => __('Alle Status', 'wp-small-business'),
			'paid' => __('Bezahlt', 'wp-small-business'),
			'unpaid' => __('Unbezahlt', 'wp-small-business'),
			'cancelled' => __('Storniert', 'wp-small-business'),
			'refund' => __('Rückerstattung', 'wp-small-business'),
			'deleted' => __('Gelöscht', 'wp-small-business'),
			'depreciation' => __('Abschreibung', 'wp-small-business'),
		);
		if (function_exists('wc_get_order_statuses')) {
			foreach (wc_get_order_statuses() as $key => $label) {
				$options[sanitize_key($key)] = (string) $label;
			}
		}
		return $options;
	}

	private function get_journal_type_label($type) {
		$labels = array(
			'sale' => __('Verkauf', 'wp-small-business'),
			'refund' => __('Rückerstattung', 'wp-small-business'),
			'expense' => __('Eingangsbeleg', 'wp-small-business'),
			'depreciation' => __('Abschreibung', 'wp-small-business'),
		);
		return isset($labels[$type]) ? $labels[$type] : (string) $type;
	}

	private function get_journal_status_label($status) {
		$options = $this->get_journal_status_options();
		return isset($options[$status]) ? $options[$status] : (string) $status;
	}

	private function get_journal_payment_status_label($status) {
		return sanitize_key($status) === 'paid'
			? __('Bezahlt', 'wp-small-business')
			: __('Unbezahlt', 'wp-small-business');
	}

	private function format_journal_amount($amount) {
		return number_format_i18n((float) $amount, 2) . ' €';
	}

	private function render_journal_pagination($data) {
		if ((int) $data['max_pages'] < 2) {
			return;
		}

		$pagination_args = array(
			'page' => 'wp-small-business',
			'journal_start' => $data['start_date'],
			'journal_end' => $data['end_date'],
			'journal_type' => $data['type'],
			'journal_status' => $data['status'],
			'journal_account' => $data['account_id'],
			'journal_search' => $data['search'],
		);
		$base_url = add_query_arg($pagination_args, admin_url('admin.php'));
		$links = paginate_links(
			array(
				'base' => add_query_arg('journal_page', '%#%', $base_url),
				'format' => '',
				'current' => (int) $data['page'],
				'total' => (int) $data['max_pages'],
				'type' => 'array',
			)
		);
		if (!is_array($links)) {
			return;
		}

		echo '<nav class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(implode(' ', $links));
		echo '</div></nav>';
	}
}
