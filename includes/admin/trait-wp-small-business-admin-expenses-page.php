<?php
/**
 * Admin management for incoming invoices and expenses.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Expenses_Page_Trait {
	private function get_expenses_store() {
		return new WP_Small_Business_Expenses_Store();
	}

	public function handle_expenses_actions() {
		if (!is_admin() || !isset($_POST['wp_small_business_expenses_action'])) {
			return;
		}

		$page = isset($_POST['page']) ? sanitize_key(wp_unslash($_POST['page'])) : '';
		if ($page !== 'wp-small-business-expenses') {
			return;
		}

		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Aktion.', 'wp-small-business'));
		}

		check_admin_referer('wp_small_business_expenses_save', 'wp_small_business_expenses_nonce');

		$expense_id = isset($_POST['expense_id']) ? absint(wp_unslash($_POST['expense_id'])) : 0;
		$action = isset($_POST['wp_small_business_expenses_action']) ? sanitize_key(wp_unslash($_POST['wp_small_business_expenses_action'])) : '';
		if ($action !== 'save') {
			return;
		}

		$raw_form = $this->collect_expense_form_values();
		$validation = $this->validate_expense_payload($raw_form, $expense_id);
		if (is_wp_error($validation)) {
			$this->set_expenses_flash('error', $validation->get_error_messages(), $raw_form);
			$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id) : array());
		}

		$upload = $this->prepare_expense_upload();
		if (is_wp_error($upload)) {
			$this->set_expenses_flash('error', array($upload->get_error_message()), $raw_form);
			$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id) : array());
		}

		$store = $this->get_expenses_store();
		if ($expense_id > 0) {
			$current = $store->get_expense_by_id($expense_id);
			if (!is_array($current)) {
				if (is_array($upload) && isset($upload['temp_path'])) {
					@unlink($upload['temp_path']);
				}
				$this->set_expenses_flash('error', array(__('Eingangsrechnung/Ausgabe wurde nicht gefunden.', 'wp-small-business')), $raw_form);
				$this->redirect_expenses_page();
			}

			if (is_array($upload)) {
				$result = $this->replace_expense_attachment($current, $upload);
				if (is_wp_error($result)) {
					$this->set_expenses_flash('error', array($result->get_error_message()), $raw_form);
					$this->redirect_expenses_page(array('edit_expense' => $expense_id));
				}
				$validation = array_merge($validation, $result);
			} elseif (!empty($current['attachment_path'])) {
				$validation['attachment_path'] = (string) $current['attachment_path'];
				$validation['attachment_original_name'] = (string) $current['attachment_original_name'];
				$validation['attachment_mime'] = (string) $current['attachment_mime'];
				$validation['attachment_size'] = (int) $current['attachment_size'];
			}

			$result = $store->update_expense($expense_id, $validation);
			if (is_wp_error($result)) {
				$this->set_expenses_flash('error', array($result->get_error_message()), $raw_form);
				$this->redirect_expenses_page(array('edit_expense' => $expense_id));
			}

			$this->set_expenses_flash('success', array(__('Eingangsrechnung/Ausgabe gespeichert.', 'wp-small-business')));
			$this->redirect_expenses_page(array('edit_expense' => $expense_id));
		}

		if (is_array($upload)) {
			$validation = array_merge($validation, $upload);
		}

		$result = $store->insert_expense($validation);
		if (is_wp_error($result)) {
			if (is_array($upload) && isset($upload['temp_path'])) {
				@unlink($upload['temp_path']);
			}
			$this->set_expenses_flash('error', array($result->get_error_message()), $raw_form);
			$this->redirect_expenses_page();
		}

		$this->set_expenses_flash('success', array(__('Eingangsrechnung/Ausgabe angelegt.', 'wp-small-business')));
		$this->redirect_expenses_page(array('edit_expense' => (int) $result));
	}

	public function handle_expense_download() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diesen Belegdownload.', 'wp-small-business'));
		}

		$expense_id = isset($_GET['expense_id']) ? absint(wp_unslash($_GET['expense_id'])) : 0;
		check_admin_referer('wp_small_business_expense_download_' . $expense_id);

		$row = $this->get_expenses_store()->get_expense_by_id($expense_id);
		if (!is_array($row) || empty($row['attachment_path'])) {
			wp_die(esc_html__('Beleg wurde nicht gefunden.', 'wp-small-business'), '', array('response' => 404));
		}

		$file_path = $this->resolve_private_expense_attachment_path((string) $row['attachment_path']);
		if ($file_path === '' || !is_readable($file_path)) {
			wp_die(esc_html__('Belegdatei ist nicht lesbar.', 'wp-small-business'), '', array('response' => 404));
		}

		$filename = !empty($row['attachment_original_name'])
			? sanitize_file_name((string) $row['attachment_original_name'])
			: 'beleg-' . sanitize_file_name((string) $row['internal_number']);
		$mime = !empty($row['attachment_mime']) ? (string) $row['attachment_mime'] : 'application/octet-stream';

		nocache_headers();
		header('Content-Type: ' . $mime);
		header('Content-Disposition: inline; filename="' . esc_attr($filename) . '"');
		header('Content-Length: ' . (string) filesize($file_path));
		readfile($file_path);
		exit;
	}

	public function render_expenses_page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Seite.', 'wp-small-business'));
		}

		$store = $this->get_expenses_store();
		$edit_id = isset($_GET['edit_expense']) ? absint(wp_unslash($_GET['edit_expense'])) : 0;
		$edit_row = $edit_id > 0 ? $store->get_expense_by_id($edit_id) : null;
		$flash = $this->consume_expenses_flash();
		$form = $this->get_expense_form_values($edit_row, $flash);

		?>
		<div class="wrap">
			<h1><?php echo esc_html__('Eingangsrechnungen & Ausgaben', 'wp-small-business'); ?></h1>
			<?php $this->render_expenses_flash($flash); ?>

			<h2><?php echo esc_html($edit_row ? __('Ausgabe bearbeiten', 'wp-small-business') : __('Ausgabe erfassen', 'wp-small-business')); ?></h2>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin.php?page=wp-small-business-expenses')); ?>">
				<?php wp_nonce_field('wp_small_business_expenses_save', 'wp_small_business_expenses_nonce'); ?>
				<input type="hidden" name="page" value="wp-small-business-expenses">
				<input type="hidden" name="wp_small_business_expenses_action" value="save">
				<input type="hidden" name="expense_id" value="<?php echo esc_attr((string) $edit_id); ?>">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="expense-internal-number"><?php echo esc_html__('Interne Belegnummer', 'wp-small-business'); ?></label></th>
						<td>
							<input type="text" id="expense-internal-number" class="regular-text" value="<?php echo esc_attr($edit_row ? (string) $edit_row['internal_number'] : __('Wird beim Speichern vergeben', 'wp-small-business')); ?>" disabled>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-document-date"><?php echo esc_html__('Belegdatum', 'wp-small-business'); ?></label></th>
						<td><input type="date" id="expense-document-date" name="document_date" value="<?php echo esc_attr((string) $form['document_date']); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-account-id"><?php echo esc_html__('Buchungskonto', 'wp-small-business'); ?></label></th>
						<td>
							<select id="expense-account-id" name="account_id" required>
								<option value=""><?php echo esc_html__('Bitte wählen', 'wp-small-business'); ?></option>
								<?php foreach ((new WP_Small_Business_Accounts_Store())->get_accounts_for_select(true) as $account) : ?>
									<option value="<?php echo esc_attr((string) $account['id']); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected((int) $form['account_id'], (int) $account['id']); ?>>
										<?php echo esc_html((string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-input-vat-id"><?php echo esc_html__('Vorsteuerkonto', 'wp-small-business'); ?></label></th>
						<td>
							<select id="expense-input-vat-id" name="input_vat_account_id">
								<option value="0"><?php echo esc_html__('— optional —', 'wp-small-business'); ?></option>
								<?php foreach ((new WP_Small_Business_Accounts_Store())->get_accounts_for_select(true) as $account) : ?>
									<option value="<?php echo esc_attr((string) $account['id']); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected((int) $form['input_vat_account_id'], (int) $account['id']); ?>>
										<?php echo esc_html((string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-output-vat-id"><?php echo esc_html__('USt-Konto', 'wp-small-business'); ?></label></th>
						<td>
							<select id="expense-output-vat-id" name="output_vat_account_id">
								<option value="0"><?php echo esc_html__('— optional —', 'wp-small-business'); ?></option>
								<?php foreach ((new WP_Small_Business_Accounts_Store())->get_accounts_for_select(true) as $account) : ?>
									<option value="<?php echo esc_attr((string) $account['id']); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected((int) $form['output_vat_account_id'], (int) $account['id']); ?>><?php echo esc_html((string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')'); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-supplier-id"><?php echo esc_html__('Externe Beleg-ID / Rechnungsnummer', 'wp-small-business'); ?></label></th>
						<td><input type="text" id="expense-supplier-id" name="supplier_invoice_id" class="regular-text" value="<?php echo esc_attr((string) $form['supplier_invoice_id']); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-description"><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></label></th>
						<td><textarea id="expense-description" name="description" rows="3" class="large-text"><?php echo esc_textarea((string) $form['description']); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-amount"><?php echo esc_html__('Betrag', 'wp-small-business'); ?></label></th>
						<td><input type="text" id="expense-amount" name="amount" class="regular-text" value="<?php echo esc_attr((string) $form['amount']); ?>" placeholder="z. B. 119,00" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-vat-mode"><?php echo esc_html__('Umsatzsteuerdarstellung', 'wp-small-business'); ?></label></th>
						<td>
							<select id="expense-vat-mode" name="vat_mode">
								<option value="gross" <?php selected((string) $form['vat_mode'], 'gross'); ?>><?php echo esc_html__('Betrag ist brutto', 'wp-small-business'); ?></option>
								<option value="net" <?php selected((string) $form['vat_mode'], 'net'); ?>><?php echo esc_html__('Betrag ist netto', 'wp-small-business'); ?></option>
								<option value="exempt" <?php selected((string) $form['vat_mode'], 'exempt'); ?>><?php echo esc_html__('Steuerfrei / keine Umsatzsteuer', 'wp-small-business'); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-vat-rate"><?php echo esc_html__('Umsatzsteuersatz', 'wp-small-business'); ?></label></th>
						<td><input type="text" id="expense-vat-rate" name="vat_rate" class="small-text" value="<?php echo esc_attr((string) $form['vat_rate']); ?>" placeholder="19 oder 0"> %</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-status"><?php echo esc_html__('Status', 'wp-small-business'); ?></label></th>
						<td>
							<select id="expense-status" name="status">
								<option value="unpaid" <?php selected((string) $form['status'], 'unpaid'); ?>><?php echo esc_html__('Noch nicht bezahlt', 'wp-small-business'); ?></option>
								<option value="paid" <?php selected((string) $form['status'], 'paid'); ?>><?php echo esc_html__('Bezahlt', 'wp-small-business'); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="expense-attachment"><?php echo esc_html__('Beleg hochladen', 'wp-small-business'); ?></label></th>
						<td>
							<input type="file" id="expense-attachment" name="expense_attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp">
							<p class="description"><?php echo esc_html__('PDF, JPG, PNG oder WebP, maximal 10 MB. Ohne neuen Upload bleibt der vorhandene Beleg erhalten.', 'wp-small-business'); ?></p>
							<?php if ($edit_row && !empty($edit_row['attachment_path'])) : ?>
								<p>
									<a href="<?php echo esc_url($this->get_expense_download_url((int) $edit_row['id'])); ?>" target="_blank" rel="noopener">
										<?php echo esc_html($edit_row['attachment_original_name'] ?: __('Beleg anzeigen', 'wp-small-business')); ?>
									</a>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button($edit_row ? __('Eingangsrechnung/Ausgabe speichern', 'wp-small-business') : __('Eingangsrechnung/Ausgabe anlegen', 'wp-small-business')); ?>
				<?php if ($edit_row) : ?>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wp-small-business-expenses')); ?>"><?php echo esc_html__('Neueingabe', 'wp-small-business'); ?></a>
				<?php endif; ?>
			</form>

			<hr>
			<h2><?php echo esc_html__('Bestehende Eingangsrechnungen/Ausgaben', 'wp-small-business'); ?></h2>
			<?php $this->render_expenses_list($store); ?>
		</div>
		<?php
	}

	private function render_expenses_list($store) {
		$current_page = isset($_GET['expenses_page']) ? absint(wp_unslash($_GET['expenses_page'])) : 1;
		$search = isset($_GET['expense_search']) ? sanitize_text_field(wp_unslash($_GET['expense_search'])) : '';
		$per_page = max(1, min(200, (int) apply_filters('wp_small_business_expenses_per_page', 20)));
		$result = $store->get_expenses(array('page' => $current_page, 'per_page' => $per_page, 'search' => $search));

		?>
		<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
			<input type="hidden" name="page" value="wp-small-business-expenses">
			<p>
				<label for="expense-search"><?php echo esc_html__('Suchen', 'wp-small-business'); ?></label>
				<input type="search" id="expense-search" name="expense_search" value="<?php echo esc_attr($search); ?>">
				<?php submit_button(__('Filtern', 'wp-small-business'), 'secondary', '', false); ?>
			</p>
		</form>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__('Interne Nr.', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Belegdatum', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Externe Nr.', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Beleg', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Aktionen', 'wp-small-business'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($result['rows'])) : ?>
					<tr><td colspan="9"><?php echo esc_html__('Keine Eingangsrechnungen/Ausgaben gefunden.', 'wp-small-business'); ?></td></tr>
				<?php else : ?>
					<?php foreach ($result['rows'] as $row) : ?>
						<tr>
							<td><code><?php echo esc_html((string) $row['internal_number']); ?></code></td>
							<td><?php echo esc_html(mysql2date(get_option('date_format'), (string) $row['document_date'] . ' 00:00:00')); ?></td>
							<td><?php echo esc_html((string) $row['supplier_invoice_id']); ?></td>
							<td><?php echo esc_html((string) $row['account_number'] . ' – ' . (string) $row['account_label']); ?></td>
							<td><?php echo esc_html((string) $row['description']); ?></td>
							<td><?php echo esc_html(number_format_i18n((float) $row['gross_amount'], 2)); ?></td>
							<td><?php echo esc_html($row['status'] === 'paid' ? __('Bezahlt', 'wp-small-business') : __('Noch nicht bezahlt', 'wp-small-business')); ?></td>
							<td>
								<?php if (!empty($row['attachment_path'])) : ?>
									<a href="<?php echo esc_url($this->get_expense_download_url((int) $row['id'])); ?>" target="_blank" rel="noopener"><?php echo esc_html__('Anzeigen', 'wp-small-business'); ?></a>
								<?php else : ?>
									<?php echo esc_html__('Kein Beleg', 'wp-small-business'); ?>
								<?php endif; ?>
							</td>
							<td>
								<a class="button button-secondary" href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-expenses', 'edit_expense' => (int) $row['id']), admin_url('admin.php'))); ?>"><?php echo esc_html__('Bearbeiten', 'wp-small-business'); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ((int) $result['max_pages'] > 1) : ?>
			<?php
			$pagination = paginate_links(
				array(
					'base' => add_query_arg(array('page' => 'wp-small-business-expenses', 'expense_search' => $search, 'expenses_page' => '%#%'), admin_url('admin.php')),
					'format' => '',
					'current' => (int) $result['page'],
					'total' => (int) $result['max_pages'],
					'mid_size' => 1,
					'prev_text' => __('« Zurück', 'wp-small-business'),
					'next_text' => __('Weiter »', 'wp-small-business'),
					'type' => 'plain',
				)
			);
			?>
			<div class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post($pagination); ?></div></div>
		<?php endif; ?>
		<?php
	}

	private function collect_expense_form_values() {
		return array(
			'document_date' => isset($_POST['document_date']) ? sanitize_text_field(wp_unslash($_POST['document_date'])) : '',
			'account_id' => isset($_POST['account_id']) ? absint(wp_unslash($_POST['account_id'])) : 0,
			'input_vat_account_id' => isset($_POST['input_vat_account_id']) ? absint(wp_unslash($_POST['input_vat_account_id'])) : 0,
			'output_vat_account_id' => isset($_POST['output_vat_account_id']) ? absint(wp_unslash($_POST['output_vat_account_id'])) : 0,
			'supplier_invoice_id' => isset($_POST['supplier_invoice_id']) ? sanitize_text_field(wp_unslash($_POST['supplier_invoice_id'])) : '',
			'description' => isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : '',
			'amount' => isset($_POST['amount']) ? sanitize_text_field(wp_unslash($_POST['amount'])) : '',
			'vat_mode' => isset($_POST['vat_mode']) ? sanitize_key(wp_unslash($_POST['vat_mode'])) : 'gross',
			'vat_rate' => isset($_POST['vat_rate']) ? sanitize_text_field(wp_unslash($_POST['vat_rate'])) : '',
			'status' => isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'unpaid',
		);
	}

	private function validate_expense_payload($raw, $expense_id) {
		$errors = array();
		$document_date = (string) $raw['document_date'];
		$timestamp = strtotime($document_date);
		if ($document_date === '' || $timestamp === false || date('Y-m-d', $timestamp) !== $document_date) {
			$errors[] = __('Bitte ein gültiges Belegdatum angeben.', 'wp-small-business');
		}

		$account_store = new WP_Small_Business_Accounts_Store();
		$account_id = absint($raw['account_id']);
		$account = $account_id > 0 ? $account_store->get_account_by_id($account_id) : null;
		if (!is_array($account) || (int) $account['is_active'] !== 1) {
			$errors[] = __('Bitte ein gültiges aktives Buchungskonto auswählen.', 'wp-small-business');
		}

		$input_vat_id = absint($raw['input_vat_account_id']);
		$output_vat_id = absint($raw['output_vat_account_id']);
		if ($input_vat_id > 0) {
			$input = $account_store->get_account_by_id($input_vat_id);
			if (!is_array($input) || (int) $input['is_active'] !== 1) {
				$errors[] = __('Das gewählte Vorsteuerkonto ist ungültig oder inaktiv.', 'wp-small-business');
			}
		}
		if ($output_vat_id > 0) {
			$output = $account_store->get_account_by_id($output_vat_id);
			if (!is_array($output) || (int) $output['is_active'] !== 1) {
				$errors[] = __('Das gewählte USt-Konto ist ungültig oder inaktiv.', 'wp-small-business');
			}
		}

		$amount_text = trim((string) $raw['amount']);
		if (strpos($amount_text, ',') !== false) {
			$amount_text = str_replace('.', '', $amount_text);
			$amount_text = str_replace(',', '.', $amount_text);
		}
		$amount = is_numeric($amount_text) ? (float) $amount_text : -1;
		if ($amount <= 0) {
			$errors[] = __('Der Betrag muss größer als 0 sein.', 'wp-small-business');
		}

		$vat_mode = (string) $raw['vat_mode'];
		if (!in_array($vat_mode, array('gross', 'net', 'exempt'), true)) {
			$vat_mode = 'gross';
		}
		$vat_rate_text = str_replace(',', '.', (string) $raw['vat_rate']);
		$vat_rate = $vat_mode === 'exempt' ? 0.0 : (is_numeric($vat_rate_text) ? (float) $vat_rate_text : -1);
		if ($vat_rate < 0 || $vat_rate > 100) {
			$errors[] = __('Der Umsatzsteuersatz muss zwischen 0 und 100 liegen.', 'wp-small-business');
		}

		$status = (string) $raw['status'];
		if (!in_array($status, array('unpaid', 'paid'), true)) {
			$status = 'unpaid';
		}

		if (!empty($errors)) {
			return new WP_Error('invalid_expense', implode(' ', $errors));
		}

		$net_amount = $amount;
		$vat_amount = 0.0;
		$gross_amount = $amount;
		if ($vat_mode === 'gross') {
			$gross_amount = $amount;
			$net_amount = $vat_rate >= 0 ? $gross_amount / (1 + ($vat_rate / 100)) : $gross_amount;
			$vat_amount = $gross_amount - $net_amount;
		} elseif ($vat_mode === 'net') {
			$net_amount = $amount;
			$vat_amount = $net_amount * ($vat_rate / 100);
			$gross_amount = $net_amount + $vat_amount;
		} else {
			$vat_rate = 0.0;
			$net_amount = $amount;
			$gross_amount = $amount;
		}

		return array(
			'document_date' => $document_date,
			'account_id' => $account_id,
			'input_vat_account_id' => $input_vat_id,
			'output_vat_account_id' => $output_vat_id,
			'supplier_invoice_id' => sanitize_text_field((string) $raw['supplier_invoice_id']),
			'description' => sanitize_textarea_field((string) $raw['description']),
			'amount' => $amount,
			'vat_mode' => $vat_mode,
			'vat_rate' => round($vat_rate, 2),
			'net_amount' => round($net_amount, 2),
			'vat_amount' => round($vat_amount, 2),
			'gross_amount' => round($gross_amount, 2),
			'status' => $status,
		);
	}

	private function prepare_expense_upload() {
		if (!isset($_FILES['expense_attachment']) || empty($_FILES['expense_attachment']['name'])) {
			return null;
		}

		$file = $_FILES['expense_attachment'];
		if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
			return new WP_Error('upload_error', __('Der Beleg konnte nicht hochgeladen werden.', 'wp-small-business'));
		}
		if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
			return new WP_Error('upload_invalid', __('Die hochgeladene Belegdatei ist ungültig.', 'wp-small-business'));
		}
		if ((int) $file['size'] > 10 * 1024 * 1024) {
			return new WP_Error('upload_too_large', __('Der Beleg darf maximal 10 MB groß sein.', 'wp-small-business'));
		}

		$original_name = sanitize_file_name((string) $file['name']);
		$checked = wp_check_filetype_and_ext($file['tmp_name'], $original_name);
		$extension = isset($checked['ext']) ? strtolower((string) $checked['ext']) : '';
		$allowed = array('pdf', 'jpg', 'jpeg', 'png', 'webp');
		if (!in_array($extension, $allowed, true) || empty($checked['type'])) {
			return new WP_Error('upload_type', __('Nur PDF-, JPG-, PNG- oder WebP-Dateien sind erlaubt.', 'wp-small-business'));
		}

		$private_dir = $this->get_private_expenses_dir();
		$temp_dir = trailingslashit($private_dir) . '.tmp';
		wp_mkdir_p($temp_dir);
		$this->protect_private_expenses_dir($private_dir);

		$temp_path = trailingslashit($temp_dir) . wp_generate_password(32, false, false) . '.' . $extension;
		if (!move_uploaded_file($file['tmp_name'], $temp_path)) {
			return new WP_Error('upload_move_failed', __('Der Beleg konnte nicht sicher gespeichert werden.', 'wp-small-business'));
		}

		return array(
			'temp_path' => $temp_path,
			'attachment_original_name' => $original_name,
			'attachment_mime' => (string) $checked['type'],
			'attachment_size' => (int) $file['size'],
			'extension' => $extension,
		);
	}

	private function replace_expense_attachment($current, $upload) {
		$private_dir = $this->get_private_expenses_dir();
		$year = substr((string) $current['document_date'], 0, 4);
		if (!preg_match('/^\d{4}$/', $year)) {
			$year = gmdate('Y');
		}
		$target_dir = trailingslashit($private_dir) . 'expenses/' . $year;
		wp_mkdir_p($target_dir);
		$filename = sanitize_file_name((string) $current['internal_number']) . '-' . wp_generate_password(12, false, false) . '.' . $upload['extension'];
		$target_path = trailingslashit($target_dir) . $filename;

		if (!@rename($upload['temp_path'], $target_path)) {
			@unlink($upload['temp_path']);
			return new WP_Error('attachment_move_failed', __('Der Beleg konnte nicht sicher gespeichert werden.', 'wp-small-business'));
		}

		if (!empty($current['attachment_path'])) {
			$old_path = $this->resolve_private_expense_attachment_path((string) $current['attachment_path']);
			if ($old_path !== '' && is_file($old_path)) {
				@unlink($old_path);
			}
		}

		$relative = $this->make_relative_private_attachment_path($target_path);
		return array(
			'attachment_path' => $relative,
			'attachment_original_name' => (string) $upload['attachment_original_name'],
			'attachment_mime' => (string) $upload['attachment_mime'],
			'attachment_size' => (int) $upload['attachment_size'],
		);
	}

	private function get_private_expenses_dir() {
		$upload_dir = wp_upload_dir();
		$base = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
		if ($base === '') {
			return '';
		}
		return trailingslashit($base) . 'wp-small-business-private';
	}

	private function protect_private_expenses_dir($private_dir) {
		if ($private_dir === '') {
			return;
		}
		wp_mkdir_p($private_dir);
		$htaccess = trailingslashit($private_dir) . '.htaccess';
		if (!file_exists($htaccess)) {
			@file_put_contents($htaccess, "Require all denied\n");
		}
		$index = trailingslashit($private_dir) . 'index.php';
		if (!file_exists($index)) {
			@file_put_contents($index, "<?php\n// Silence is golden.\n");
		}
	}

	private function resolve_private_expense_attachment_path($relative_path) {
		$private_dir = trailingslashit($this->get_private_expenses_dir());
		$relative_path = ltrim(str_replace(array('/', '\\'), '/', (string) $relative_path), '/');
		if ($relative_path === '' || strpos($relative_path, '../') !== false) {
			return '';
		}
		$path = $private_dir . $relative_path;
		$real_private = realpath($private_dir);
		$real_path = realpath($path);
		if ($real_private === false || $real_path === false) {
			return '';
		}
		if (strpos($real_path, rtrim($real_private, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0) {
			return '';
		}
		return $real_path;
	}

	private function make_relative_private_attachment_path($absolute_path) {
		$private_dir = rtrim($this->get_private_expenses_dir(), '/\\') . DIRECTORY_SEPARATOR;
		$absolute_path = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $absolute_path);
		$relative = str_replace(str_replace('/', DIRECTORY_SEPARATOR, $private_dir), '', $absolute_path);
		return str_replace(DIRECTORY_SEPARATOR, '/', ltrim($relative, '/'));
	}

	private function get_expense_download_url($expense_id) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wp_small_business_download_expense',
					'expense_id' => $expense_id,
				),
				admin_url('admin-post.php')
			),
			'wp_small_business_expense_download_' . $expense_id
		);
	}

	private function get_expense_form_values($edit_row, $flash) {
		$form = array(
			'document_date' => $edit_row ? (string) $edit_row['document_date'] : current_time('Y-m-d'),
			'account_id' => $edit_row ? (int) $edit_row['account_id'] : 0,
			'input_vat_account_id' => $edit_row ? (int) $edit_row['input_vat_account_id'] : 0,
			'output_vat_account_id' => $edit_row ? (int) $edit_row['output_vat_account_id'] : 0,
			'supplier_invoice_id' => $edit_row ? (string) $edit_row['supplier_invoice_id'] : '',
			'description' => $edit_row ? (string) $edit_row['description'] : '',
			'amount' => $edit_row ? number_format((float) $edit_row['amount'], 2, '.', '') : '',
			'vat_mode' => $edit_row ? (string) $edit_row['vat_mode'] : 'gross',
			'vat_rate' => $edit_row ? number_format((float) $edit_row['vat_rate'], 2, '.', '') : '',
			'status' => $edit_row ? (string) $edit_row['status'] : 'unpaid',
		);

		if (is_array($flash) && isset($flash['form']) && is_array($flash['form'])) {
			$form = wp_parse_args($flash['form'], $form);
		}
		return $form;
	}

	private function set_expenses_flash($type, $messages, $form = null) {
		$user_id = get_current_user_id();
		set_transient(
			'wp_small_business_expenses_flash_' . $user_id,
			array(
				'type' => $type,
				'messages' => is_array($messages) ? $messages : array((string) $messages),
				'form' => $form,
			),
			60
		);
	}

	private function consume_expenses_flash() {
		$key = 'wp_small_business_expenses_flash_' . get_current_user_id();
		$flash = get_transient($key);
		delete_transient($key);
		return is_array($flash) ? $flash : null;
	}

	private function render_expenses_flash($flash) {
		if (!is_array($flash) || empty($flash['messages'])) {
			return;
		}
		$class = $flash['type'] === 'success' ? 'notice-success' : 'notice-error';
		?>
		<div class="notice <?php echo esc_attr($class); ?> is-dismissible">
			<?php foreach ($flash['messages'] as $message) : ?>
				<p><?php echo esc_html((string) $message); ?></p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private function redirect_expenses_page($args = array()) {
		$defaults = array('page' => 'wp-small-business-expenses');
		wp_safe_redirect(add_query_arg(array_merge($defaults, $args), admin_url('admin.php')));
		exit;
	}
}
