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

		$expense_id = isset($_POST['expense_id']) ? absint(wp_unslash($_POST['expense_id'])) : 0;
		$action = isset($_POST['wp_small_business_expenses_action']) ? sanitize_key(wp_unslash($_POST['wp_small_business_expenses_action'])) : '';
		if (!in_array($action, array('save', 'cancel'), true)) {
			return;
		}

		$store = $this->get_expenses_store();
		check_admin_referer('wp_small_business_expenses_' . $action, 'wp_small_business_expenses_nonce');

		$current = $expense_id > 0 ? $store->get_expense_by_id($expense_id) : null;
		if ($expense_id > 0 && !is_array($current)) {
			$this->set_expenses_flash('error', array(__('Eingangsrechnung wurde nicht gefunden.', 'wp-small-business')));
			$this->redirect_expenses_page();
		}
		if ($action === 'save' && is_array($current) && !empty($current['is_cancelled'])) {
			$this->set_expenses_flash('error', array(__('Stornierte Eingangsrechnungen können nicht erneut gespeichert werden.', 'wp-small-business')));
			$this->redirect_expenses_page(array('edit_expense' => $expense_id, 'tab' => 'form'));
		}

		if ($action === 'cancel') {
			$result = $store->cancel_expense($expense_id);
			if (is_wp_error($result)) {
				$this->set_expenses_flash('error', array($result->get_error_message()));
				$this->redirect_expenses_page(array('edit_expense' => $expense_id, 'tab' => 'form'));
			}

			$this->set_expenses_flash('success', array(__('Eingangsrechnung wurde storniert und bleibt in der Liste erhalten.', 'wp-small-business')));
			$this->redirect_expenses_page(array('edit_expense' => $expense_id, 'tab' => 'form'));
		}

		$raw_form = $this->collect_expense_form_values();
		$validation = $this->validate_expense_payload($raw_form, $expense_id);
		if (is_wp_error($validation)) {
			$this->set_expenses_flash('error', $validation->get_error_messages(), $raw_form);
			$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id, 'tab' => 'form') : array('tab' => 'form'));
		}
		$validation['is_cancelled'] = is_array($current) && !empty($current['is_cancelled']) ? 1 : 0;

		$has_allocations = $expense_id > 0 && $store->expense_has_allocations($expense_id);
		if (!empty($raw_form['split_enabled']) && !empty($raw_form['depreciation_enabled'])) {
			$this->set_expenses_flash(
				'error',
				array(__('Bitte entweder eine Aufteilung oder eine vollständige Abschreibung auswählen.', 'wp-small-business')),
				$raw_form
			);
			$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id, 'tab' => 'form') : array('tab' => 'form'));
		}
		if ($has_allocations && !$this->expense_accounting_matches($validation, $current)) {
			$this->set_expenses_flash(
				'error',
				array(__('Betrag und Kontierung eines aufgeteilten Belegs sind unveränderlich.', 'wp-small-business')),
				$raw_form
			);
			$this->redirect_expenses_page(array('edit_expense' => $expense_id, 'tab' => 'form'));
		}
		if (!$has_allocations && !empty($raw_form['depreciation_enabled'])) {
			$full_depreciation = array(
				array(
					'allocation_type' => 'depreciation',
					'description' => (string) $validation['description'],
					'account_id' => (int) $validation['account_id'],
					'input_vat_account_id' => (int) $validation['input_vat_account_id'],
					'output_vat_account_id' => (int) $validation['output_vat_account_id'],
					'net_amount' => (string) $validation['net_amount'],
					'vat_amount' => (string) $validation['vat_amount'],
					'depreciable_amount' => (string) $raw_form['depreciable_amount'],
					'useful_life_months' => (int) $raw_form['useful_life_months'],
					'depreciation_start_date' => (string) $raw_form['depreciation_start_date'],
				)
			);
			$allocations = $store->validate_allocations($full_depreciation, $validation);
			if (is_wp_error($allocations)) {
				$this->set_expenses_flash('error', $allocations->get_error_messages(), $raw_form);
				$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id, 'tab' => 'form') : array('tab' => 'form'));
			}
			$validation['allocations'] = $allocations;
		} elseif (!$has_allocations && !empty($raw_form['split_enabled'])) {
			$allocations = $store->validate_allocations(isset($raw_form['allocations']) ? $raw_form['allocations'] : array(), $validation);
			if (!is_wp_error($allocations) && count($allocations) < 2) {
				$allocations = new WP_Error('invalid_split_allocations', __('Bitte mindestens zwei Anteile für eine Aufteilung erfassen.', 'wp-small-business'));
			}
			if (is_wp_error($allocations)) {
				$this->set_expenses_flash('error', $allocations->get_error_messages(), $raw_form);
				$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id, 'tab' => 'form') : array('tab' => 'form'));
			}
			$validation['allocations'] = $allocations;
		}

		$upload = $this->prepare_expense_upload();
		if (is_wp_error($upload)) {
			$this->set_expenses_flash('error', array($upload->get_error_message()), $raw_form);
			$this->redirect_expenses_page($expense_id > 0 ? array('edit_expense' => $expense_id, 'tab' => 'form') : array('tab' => 'form'));
		}

		if ($expense_id > 0) {
			if (is_array($upload)) {
				$result = $this->replace_expense_attachment($current, $upload);
				if (is_wp_error($result)) {
					$this->set_expenses_flash('error', array($result->get_error_message()), $raw_form);
					$this->redirect_expenses_page(array('edit_expense' => $expense_id, 'tab' => 'form'));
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
				$this->redirect_expenses_page(array('edit_expense' => $expense_id, 'tab' => 'form'));
			}

			$this->set_expenses_flash('success', array(__('Eingangsrechnung gespeichert.', 'wp-small-business')));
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
			$this->redirect_expenses_page(array('tab' => 'form'));
		}

		$this->set_expenses_flash('success', array(__('Eingangsrechnung angelegt.', 'wp-small-business')));
		$this->redirect_expenses_page(array('edit_expense' => (int) $result, 'tab' => 'form'));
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

	public function handle_expenses_archive_download() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für den Belegarchiv-Download.', 'wp-small-business'));
		}

		check_admin_referer('wp_small_business_download_expenses_archive');

		$archive_path = $this->create_expenses_archive();
		if (is_wp_error($archive_path)) {
			wp_die(esc_html($archive_path->get_error_message()), '', array('response' => 500));
		}

		register_shutdown_function(
			function () use ($archive_path) {
				if (is_file($archive_path)) {
					@unlink($archive_path);
				}
			}
		);

		$filename = 'wp-small-business-belege-' . gmdate('Ymd-His') . '.zip';
		nocache_headers();
		header('Content-Type: application/zip');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Content-Length: ' . (string) filesize($archive_path));
		readfile($archive_path);
		exit;
	}

	public function render_expenses_page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Seite.', 'wp-small-business'));
		}

		$store = $this->get_expenses_store();
		$edit_id = isset($_GET['edit_expense']) ? absint(wp_unslash($_GET['edit_expense'])) : 0;
		$edit_row = $edit_id > 0 ? $store->get_expense_by_id($edit_id) : null;
		$allocations = $edit_row ? $store->get_allocations_by_expense_id($edit_id) : array();
		$flash = $this->consume_expenses_flash();
		$form = $this->get_expense_form_values($edit_row, $flash);
		$active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
		$active_tab = in_array($active_tab, array('overview', 'form', 'depreciation'), true) ? $active_tab : ($edit_id > 0 || $flash ? 'form' : 'overview');

		?>
		<div class="wrap">
			<h1><?php echo esc_html__('Eingangsrechnungen', 'wp-small-business'); ?></h1>
			<?php $this->render_expenses_flash($flash); ?>
			<nav class="nav-tab-wrapper">
				<a class="nav-tab <?php echo $active_tab === 'overview' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-expenses', 'tab' => 'overview'), admin_url('admin.php'))); ?>"><?php echo esc_html__('Übersicht', 'wp-small-business'); ?></a>
				<a class="nav-tab <?php echo $active_tab === 'form' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-expenses', 'tab' => 'form'), admin_url('admin.php'))); ?>"><?php echo esc_html__('Ausgabe erfassen', 'wp-small-business'); ?></a>
				<a class="nav-tab <?php echo $active_tab === 'depreciation' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-expenses', 'tab' => 'depreciation'), admin_url('admin.php'))); ?>"><?php echo esc_html__('Abschreibungen', 'wp-small-business'); ?></a>
			</nav>

			<?php if ($active_tab === 'form') : ?>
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
						<th scope="row"><label for="expense-payment-date"><?php echo esc_html__('Zahlungsdatum', 'wp-small-business'); ?></label></th>
						<td>
							<input type="date" id="expense-payment-date" name="payment_date" value="<?php echo esc_attr((string) $form['payment_date']); ?>">
							<p class="description"><?php echo esc_html__('Bei bezahlten Ausgaben für die EÜR-Vorgangsliste angeben.', 'wp-small-business'); ?></p>
						</td>
					</tr>
					<?php $this->render_expense_depreciation_section($form, $allocations); ?>
					<?php $this->render_expense_allocation_section($form, $allocations); ?>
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
				<?php if (!$edit_row || empty($edit_row['is_cancelled'])) : ?>
					<?php submit_button($edit_row ? __('Eingangsrechnung/Ausgabe speichern', 'wp-small-business') : __('Eingangsrechnung/Ausgabe anlegen', 'wp-small-business')); ?>
				<?php else : ?>
					<p class="description"><strong><?php echo esc_html__('Dieser Beleg ist storniert und kann nicht erneut gespeichert werden.', 'wp-small-business'); ?></strong></p>
				<?php endif; ?>
			</form>
				<?php if ($edit_row && empty($edit_row['is_cancelled'])) : ?>
					<form method="post" action="<?php echo esc_url(admin_url('admin.php?page=wp-small-business-expenses')); ?>" style="margin-top: 24px;">
						<?php wp_nonce_field('wp_small_business_expenses_cancel', 'wp_small_business_expenses_nonce'); ?>
						<input type="hidden" name="page" value="wp-small-business-expenses">
						<input type="hidden" name="wp_small_business_expenses_action" value="cancel">
						<input type="hidden" name="expense_id" value="<?php echo esc_attr((string) $edit_id); ?>">
						<button
							type="submit"
							class="button button-primary"
							style="background:#b32d2e;border-color:#b32d2e;color:#fff;"
							onclick="return window.confirm(<?php echo esc_attr(wp_json_encode(__('Soll diese Eingangsrechnung wirklich storniert werden? Sie bleibt in der Liste erhalten.', 'wp-small-business'))); ?>);"
						>
							<?php echo esc_html__('Eingangsrechnung stornieren', 'wp-small-business'); ?>
						</button>
					</form>
				<?php endif; ?>
			<?php elseif ($active_tab === 'overview') : ?>
				<h2><?php echo esc_html__('Bestehende Eingangsrechnungen', 'wp-small-business'); ?></h2>
				<?php $this->render_expenses_list($store); ?>
			<?php else : ?>
				<h2><?php echo esc_html__('Abschreibungsübersicht', 'wp-small-business'); ?></h2>
				<p><?php echo esc_html__('Die Monatspläne dienen der internen Vorbereitung. Sie werden nicht in EÜR oder PDF-Export eingerechnet.', 'wp-small-business'); ?></p>
				<?php $this->render_depreciation_overview($store); ?>
			<?php endif; ?>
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
			<input type="hidden" name="tab" value="overview">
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
					<th scope="col"><?php echo esc_html__('Aufteilung', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Beleg', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Aktionen', 'wp-small-business'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($result['rows'])) : ?>
					<tr><td colspan="10"><?php echo esc_html__('Keine Eingangsrechnungen gefunden.', 'wp-small-business'); ?></td></tr>
				<?php else : ?>
					<?php foreach ($result['rows'] as $row) : ?>
						<tr>
							<td><code><?php echo esc_html((string) $row['internal_number']); ?></code></td>
							<td><?php echo esc_html(mysql2date(get_option('date_format'), (string) $row['document_date'] . ' 00:00:00')); ?></td>
							<td><?php echo esc_html((string) $row['supplier_invoice_id']); ?></td>
							<td><?php echo esc_html((string) $row['account_number'] . ' – ' . (string) $row['account_label']); ?></td>
							<td><?php echo esc_html((string) $row['description']); ?></td>
							<td><?php echo esc_html(number_format_i18n((float) $row['gross_amount'], 2)); ?></td>
							<td>
								<?php if (!empty($row['allocation_count'])) : ?>
									<span class="dashicons dashicons-networking" aria-hidden="true"></span>
									<?php
									if ((int) $row['allocation_count'] === 1 && (int) $row['depreciation_count'] === 1) {
										echo esc_html__('Vollständiger Beleg: Abschreibung', 'wp-small-business');
									} else {
										echo esc_html(
											sprintf(
												_n(
													'%d Anteil',
													'%d Anteile',
													(int) $row['allocation_count'],
													'wp-small-business'
												),
												(int) $row['allocation_count']
											)
										);
									}
									?>
								<?php else : ?>
									<?php echo esc_html__('Nicht aufgeteilt', 'wp-small-business'); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if (!empty($row['is_cancelled'])) : ?>
									<strong><?php echo esc_html__('Storniert', 'wp-small-business'); ?></strong><br>
									<small><?php echo esc_html($row['status'] === 'paid' ? __('Zahlungsstatus: Bezahlt', 'wp-small-business') : __('Zahlungsstatus: Noch nicht bezahlt', 'wp-small-business')); ?></small>
								<?php else : ?>
									<?php echo esc_html($row['status'] === 'paid' ? __('Bezahlt', 'wp-small-business') : __('Noch nicht bezahlt', 'wp-small-business')); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if (!empty($row['attachment_path'])) : ?>
									<a href="<?php echo esc_url($this->get_expense_download_url((int) $row['id'])); ?>" target="_blank" rel="noopener"><?php echo esc_html__('Anzeigen', 'wp-small-business'); ?></a>
								<?php else : ?>
									<?php echo esc_html__('Kein Beleg', 'wp-small-business'); ?>
								<?php endif; ?>
							</td>
							<td>
								<a class="button button-secondary" href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-expenses', 'tab' => 'form', 'edit_expense' => (int) $row['id']), admin_url('admin.php'))); ?>"><?php echo esc_html__('Bearbeiten', 'wp-small-business'); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<p>
			<a class="button button-secondary" href="<?php echo esc_url($this->get_expenses_archive_download_url()); ?>">
				<?php echo esc_html__('Alle Belege als ZIP herunterladen', 'wp-small-business'); ?>
			</a>
		</p>

		<?php if ((int) $result['max_pages'] > 1) : ?>
			<?php
			$pagination = paginate_links(
				array(
					'base' => add_query_arg(array('page' => 'wp-small-business-expenses', 'tab' => 'overview', 'expense_search' => $search, 'expenses_page' => '%#%'), admin_url('admin.php')),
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

	private function render_depreciation_overview($store) {
		$current_page = isset($_GET['depreciation_page']) ? absint(wp_unslash($_GET['depreciation_page'])) : 1;
		$search = isset($_GET['depreciation_search']) ? sanitize_text_field(wp_unslash($_GET['depreciation_search'])) : '';
		$per_page = max(1, min(200, (int) apply_filters('wp_small_business_depreciations_per_page', 20)));
		$result = $store->get_depreciation_cases(
			array(
				'page' => $current_page,
				'per_page' => $per_page,
				'search' => $search,
			)
		);
		?>
		<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
			<input type="hidden" name="page" value="wp-small-business-expenses">
			<input type="hidden" name="tab" value="depreciation">
			<p>
				<label for="depreciation-search"><?php echo esc_html__('Suchen', 'wp-small-business'); ?></label>
				<input type="search" id="depreciation-search" name="depreciation_search" value="<?php echo esc_attr($search); ?>">
				<?php submit_button(__('Filtern', 'wp-small-business'), 'secondary', '', false); ?>
			</p>
		</form>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__('Beleg', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Abschreibungsfähiger Betrag', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Nutzungsdauer', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Zeitraum', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Monatsplan', 'wp-small-business'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($result['rows'])) : ?>
					<tr><td colspan="7"><?php echo esc_html__('Keine Abschreibungsfälle gefunden.', 'wp-small-business'); ?></td></tr>
				<?php else : ?>
					<?php foreach ($result['rows'] as $case) : ?>
						<?php
						$schedule = $store->calculate_depreciation_schedule($case);
						$last_period = !empty($schedule) ? end($schedule) : null;
						$source_description = (string) $case['allocation_description'];
						if ($source_description === '') {
							$source_description = (string) $case['expense_description'];
						}
						?>
						<tr>
							<td>
								<a href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-expenses', 'tab' => 'form', 'edit_expense' => (int) $case['expense_id']), admin_url('admin.php'))); ?>"><code><?php echo esc_html((string) $case['internal_number']); ?></code></a>
								<?php if (!empty($case['supplier_invoice_id'])) : ?>
									<br><small><?php echo esc_html((string) $case['supplier_invoice_id']); ?></small>
								<?php endif; ?>
								<br><small>
									<?php
									echo esc_html(
										(int) $case['allocation_count'] === 1
											? __('Vollständiger Beleg', 'wp-small-business')
											: sprintf(__('Anteil %d', 'wp-small-business'), (int) $case['position'])
									);
									?>
								</small>
							</td>
							<td><?php echo esc_html($source_description); ?></td>
							<td><?php echo esc_html((string) $case['account_number'] . ' – ' . (string) $case['account_label']); ?></td>
							<td>
								<?php echo esc_html(number_format_i18n((float) $case['depreciable_amount'], 2) . ' €'); ?>
								<br><small><?php echo esc_html(sprintf(__('Anteil brutto: %s €', 'wp-small-business'), number_format_i18n((float) $case['gross_amount'], 2))); ?></small>
							</td>
							<td><?php echo esc_html(sprintf(_n('%d Monat', '%d Monate', (int) $case['useful_life_months'], 'wp-small-business'), (int) $case['useful_life_months'])); ?></td>
							<td>
								<?php echo esc_html(mysql2date(get_option('date_format'), (string) $case['depreciation_start_date'] . ' 00:00:00')); ?>
								<?php if (is_array($last_period)) : ?>
									<br><?php echo esc_html__('bis', 'wp-small-business'); ?>
									<?php echo esc_html(mysql2date(get_option('date_format'), (string) $last_period['date'] . ' 00:00:00')); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if (empty($schedule)) : ?>
									<?php echo esc_html__('Monatsplan konnte nicht berechnet werden.', 'wp-small-business'); ?>
								<?php else : ?>
									<details>
										<summary><?php echo esc_html(sprintf(__('Anzeigen (%d Monate)', 'wp-small-business'), count($schedule))); ?></summary>
										<table class="widefat striped" style="margin-top:8px;min-width:240px">
											<thead>
												<tr>
													<th><?php echo esc_html__('Nr.', 'wp-small-business'); ?></th>
													<th><?php echo esc_html__('Datum', 'wp-small-business'); ?></th>
													<th><?php echo esc_html__('Betrag', 'wp-small-business'); ?></th>
												</tr>
											</thead>
											<tbody>
												<?php foreach ($schedule as $period) : ?>
													<tr>
														<td><?php echo esc_html((string) $period['period']); ?></td>
														<td><?php echo esc_html(mysql2date(get_option('date_format'), (string) $period['date'] . ' 00:00:00')); ?></td>
														<td><?php echo esc_html(number_format_i18n((float) $period['amount'], 2) . ' €'); ?></td>
													</tr>
												<?php endforeach; ?>
											</tbody>
										</table>
									</details>
								<?php endif; ?>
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
					'base' => add_query_arg(
						array(
							'page' => 'wp-small-business-expenses',
							'tab' => 'depreciation',
							'depreciation_search' => $search,
							'depreciation_page' => '%#%',
						),
						admin_url('admin.php')
					),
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

	private function render_expense_depreciation_section($form, $saved_allocations) {
		$is_full_depreciation = count($saved_allocations) === 1
			&& isset($saved_allocations[0]['allocation_type'])
			&& $saved_allocations[0]['allocation_type'] === 'depreciation';
		?>
		<tr>
			<th scope="row"><?php echo esc_html__('Abschreibung des Gesamtbelegs', 'wp-small-business'); ?></th>
			<td>
				<?php if (!empty($saved_allocations)) : ?>
					<?php if ($is_full_depreciation) : ?>
						<strong><?php echo esc_html__('Gesamter Beleg als Abschreibungsfall erfasst.', 'wp-small-business'); ?></strong>
					<?php else : ?>
						<span class="description"><?php echo esc_html__('Der Beleg ist aufgeteilt; Abschreibungsdaten stehen bei den jeweiligen Anteilen.', 'wp-small-business'); ?></span>
					<?php endif; ?>
				<?php else : ?>
					<label>
						<input type="checkbox" id="expense-depreciation-enabled" name="depreciation_enabled" value="1" <?php checked(!empty($form['depreciation_enabled'])); ?>>
						<?php echo esc_html__('Gesamten Beleg als Abschreibungsfall erfassen', 'wp-small-business'); ?>
					</label>
					<div id="expense-full-depreciation-fields" class="wp-sb-field-stack"<?php echo empty($form['depreciation_enabled']) ? ' hidden' : ''; ?>>
						<label>
							<?php echo esc_html__('Abschreibungsfähiger Betrag (€)', 'wp-small-business'); ?>
							<input type="text" inputmode="decimal" name="depreciable_amount" value="<?php echo esc_attr((string) $form['depreciable_amount']); ?>" placeholder="z. B. 800,00"<?php disabled(empty($form['depreciation_enabled'])); ?>>
						</label>
						<label>
							<?php echo esc_html__('Nutzungsdauer (Monate)', 'wp-small-business'); ?>
							<input class="small-text" type="number" min="1" max="1200" name="useful_life_months" value="<?php echo esc_attr((string) $form['useful_life_months']); ?>"<?php disabled(empty($form['depreciation_enabled'])); ?>>
						</label>
						<label>
							<?php echo esc_html__('Abschreibungsbeginn', 'wp-small-business'); ?>
							<input type="date" name="depreciation_start_date" value="<?php echo esc_attr((string) $form['depreciation_start_date']); ?>"<?php disabled(empty($form['depreciation_enabled'])); ?>>
						</label>
					</div>
					<p class="description"><?php echo esc_html__('Nur aktivieren, wenn der vollständige Beleg abgeschrieben wird. Die Felder bleiben bei normalen Ausgaben ausgeblendet.', 'wp-small-business'); ?></p>
					<style>
						#expense-full-depreciation-fields[hidden] { display: none !important; }
						#expense-full-depreciation-fields { max-width: 360px; margin-top: 12px; }
						#expense-full-depreciation-fields input { max-width: 100%; }
					</style>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private function render_expense_allocation_section($form, $saved_allocations) {
		$accounts = (new WP_Small_Business_Accounts_Store())->get_accounts_for_select(true);
		?>
		<tr>
			<th scope="row"><?php echo esc_html__('Buchhalterische Aufteilung', 'wp-small-business'); ?></th>
			<td>
				<?php if (!empty($saved_allocations)) : ?>
					<p><strong><?php echo esc_html__('Aufteilung gespeichert und unveränderlich.', 'wp-small-business'); ?></strong></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php echo esc_html__('Art', 'wp-small-business'); ?></th>
								<th><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
								<th><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
								<th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th>
								<th><?php echo esc_html__('Steuer', 'wp-small-business'); ?></th>
								<th><?php echo esc_html__('Abschreibung', 'wp-small-business'); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($saved_allocations as $allocation) : ?>
								<tr>
									<td><?php echo esc_html($allocation['allocation_type'] === 'depreciation' ? __('Abschreibung', 'wp-small-business') : __('Sofortaufwand', 'wp-small-business')); ?></td>
									<td><?php echo esc_html((string) $allocation['description']); ?></td>
									<td><?php echo esc_html((string) $allocation['account_number'] . ' – ' . (string) $allocation['account_label']); ?></td>
									<td><?php echo esc_html(number_format_i18n((float) $allocation['net_amount'], 2)); ?></td>
									<td><?php echo esc_html(number_format_i18n((float) $allocation['vat_amount'], 2)); ?></td>
									<td>
										<?php if ($allocation['allocation_type'] === 'depreciation') : ?>
											<?php
											echo esc_html(
												sprintf(
													__('%s € über %d Monate ab %s; monatlich %s €', 'wp-small-business'),
													number_format_i18n((float) $allocation['depreciable_amount'], 2),
													(int) $allocation['useful_life_months'],
													mysql2date(get_option('date_format'), (string) $allocation['depreciation_start_date'] . ' 00:00:00'),
													number_format_i18n((float) $allocation['monthly_amount'], 2)
												)
											);
											?>
										<?php else : ?>
											—
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description"><?php echo esc_html__('Abschreibungsfälle besitzen keine eigene EB-Nummer und sind nicht Teil der EÜR-Auswertung. Sofortaufwand-Anteile werden statt des aufgeteilten Gesamtbelegs ausgewertet.', 'wp-small-business'); ?></p>
				<?php else : ?>
					<label>
						<input type="checkbox" id="expense-split-enabled" name="split_enabled" value="1" <?php checked(!empty($form['split_enabled'])); ?>>
						<?php echo esc_html__('Beleg beim Speichern in buchhalterische Anteile aufteilen', 'wp-small-business'); ?>
					</label>
					<p class="description"><?php echo esc_html__('Nach dem Speichern sind Belegsumme, Kontierung und Anteile unveränderlich. Netto- und Steueranteile werden getrennt abgeglichen; der Restcent wird dem letzten Anteil zugewiesen.', 'wp-small-business'); ?></p>
					<div id="expense-allocation-editor"<?php echo empty($form['split_enabled']) ? ' hidden' : ''; ?>>
						<style>
							.wp-sb-allocation-scroll { max-width: 100%; overflow-x: auto; }
							.wp-sb-allocation-table { min-width: 1100px; table-layout: fixed; }
							.wp-sb-allocation-table th:nth-child(1) { width: 135px; }
							.wp-sb-allocation-table th:nth-child(2) { width: 160px; }
							.wp-sb-allocation-table th:nth-child(3) { width: 190px; }
							.wp-sb-allocation-table th:nth-child(4) { width: 190px; }
							.wp-sb-allocation-table th:nth-child(5) { width: 175px; }
							.wp-sb-allocation-table th:nth-child(6) { width: 210px; }
							.wp-sb-allocation-table th:nth-child(7) { width: 90px; }
							.wp-sb-allocation-table td { vertical-align: top; overflow-wrap: anywhere; }
							.wp-sb-allocation-table input[type="text"],
							.wp-sb-allocation-table input[type="number"],
							.wp-sb-allocation-table input[type="date"],
							.wp-sb-allocation-table select { box-sizing: border-box; max-width: 100%; width: 100%; }
							.wp-sb-field-stack { display: grid; gap: 8px; }
							.wp-sb-field-stack label { display: block; font-weight: 600; }
							.wp-sb-field-stack .description { font-weight: 400; }
							.wp-sb-allocation-table [hidden] { display: none !important; }
						</style>
						<div class="wp-sb-allocation-scroll">
						<table class="widefat striped wp-sb-allocation-table" id="expense-allocation-table">
							<thead>
								<tr>
									<th><?php echo esc_html__('Art', 'wp-small-business'); ?></th>
									<th><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
									<th><?php echo esc_html__('Buchungskonto', 'wp-small-business'); ?></th>
									<th><?php echo esc_html__('Vorsteuerkonto / USt-Konto', 'wp-small-business'); ?></th>
									<th><?php echo esc_html__('Beträge des Anteils', 'wp-small-business'); ?></th>
									<th><?php echo esc_html__('Abschreibungsdaten', 'wp-small-business'); ?></th>
									<th><?php echo esc_html__('Aktion', 'wp-small-business'); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								$form_allocations = !empty($form['allocations']) && is_array($form['allocations'])
									? array_values($form['allocations'])
									: array(array('allocation_type' => 'expense'), array('allocation_type' => 'expense'));
								foreach ($form_allocations as $index => $allocation) :
									?>
									<tr class="expense-allocation-row" data-index="<?php echo esc_attr((string) $index); ?>">
										<td>
											<select class="expense-allocation-type" name="allocations[<?php echo esc_attr((string) $index); ?>][allocation_type]">
												<option value="expense" <?php selected(isset($allocation['allocation_type']) ? $allocation['allocation_type'] : '', 'expense'); ?>><?php echo esc_html__('Sofortaufwand', 'wp-small-business'); ?></option>
												<option value="depreciation" <?php selected(isset($allocation['allocation_type']) ? $allocation['allocation_type'] : '', 'depreciation'); ?>><?php echo esc_html__('Abschreibungsfall', 'wp-small-business'); ?></option>
											</select>
										</td>
										<td><input type="text" name="allocations[<?php echo esc_attr((string) $index); ?>][description]" value="<?php echo esc_attr(isset($allocation['description']) ? (string) $allocation['description'] : ''); ?>"></td>
										<td>
											<select name="allocations[<?php echo esc_attr((string) $index); ?>][account_id]">
												<option value=""><?php echo esc_html__('Bitte wählen', 'wp-small-business'); ?></option>
												<?php $this->render_expense_account_options($accounts, isset($allocation['account_id']) ? (int) $allocation['account_id'] : 0); ?>
											</select>
										</td>
										<td>
											<div class="wp-sb-field-stack">
												<label>
													<?php echo esc_html__('Vorsteuerkonto', 'wp-small-business'); ?>
													<select name="allocations[<?php echo esc_attr((string) $index); ?>][input_vat_account_id]">
														<option value="0"><?php echo esc_html__('— optional —', 'wp-small-business'); ?></option>
														<?php $this->render_expense_account_options($accounts, isset($allocation['input_vat_account_id']) ? (int) $allocation['input_vat_account_id'] : 0); ?>
													</select>
												</label>
												<label>
													<?php echo esc_html__('USt-Konto', 'wp-small-business'); ?>
													<select name="allocations[<?php echo esc_attr((string) $index); ?>][output_vat_account_id]">
														<option value="0"><?php echo esc_html__('— optional —', 'wp-small-business'); ?></option>
														<?php $this->render_expense_account_options($accounts, isset($allocation['output_vat_account_id']) ? (int) $allocation['output_vat_account_id'] : 0); ?>
													</select>
												</label>
											</div>
										</td>
										<td>
											<div class="wp-sb-field-stack">
												<label>
													<?php echo esc_html__('Nettoanteil (€)', 'wp-small-business'); ?>
													<input class="expense-allocation-net" type="text" inputmode="decimal" placeholder="z. B. 40,00" name="allocations[<?php echo esc_attr((string) $index); ?>][net_amount]" value="<?php echo esc_attr(isset($allocation['net_amount']) ? (string) $allocation['net_amount'] : ''); ?>">
												</label>
												<label>
													<?php echo esc_html__('Steueranteil (€)', 'wp-small-business'); ?>
													<input class="expense-allocation-vat" type="text" inputmode="decimal" placeholder="z. B. 7,60" name="allocations[<?php echo esc_attr((string) $index); ?>][vat_amount]" value="<?php echo esc_attr(isset($allocation['vat_amount']) ? (string) $allocation['vat_amount'] : ''); ?>">
												</label>
											</div>
											<p class="description expense-allocation-remainder" hidden><?php echo esc_html__('Automatisch: Rest des Netto- und Steuerbetrags.', 'wp-small-business'); ?></p>
										</td>
										<td>
											<div class="wp-sb-field-stack expense-depreciation-fields"<?php echo !isset($allocation['allocation_type']) || $allocation['allocation_type'] !== 'depreciation' ? ' hidden' : ''; ?>>
												<label><?php echo esc_html__('Abschreibungsfähiger Betrag', 'wp-small-business'); ?>
													<input type="text" inputmode="decimal" placeholder="z. B. 40,00" name="allocations[<?php echo esc_attr((string) $index); ?>][depreciable_amount]" value="<?php echo esc_attr(isset($allocation['depreciable_amount']) ? (string) $allocation['depreciable_amount'] : ''); ?>">
												</label>
												<label><?php echo esc_html__('Nutzungsdauer (Monate)', 'wp-small-business'); ?>
													<input class="small-text" type="number" min="1" max="1200" name="allocations[<?php echo esc_attr((string) $index); ?>][useful_life_months]" value="<?php echo esc_attr(isset($allocation['useful_life_months']) ? (string) $allocation['useful_life_months'] : ''); ?>">
												</label>
												<label><?php echo esc_html__('Abschreibungsbeginn', 'wp-small-business'); ?>
													<input type="date" name="allocations[<?php echo esc_attr((string) $index); ?>][depreciation_start_date]" value="<?php echo esc_attr(isset($allocation['depreciation_start_date']) ? (string) $allocation['depreciation_start_date'] : ''); ?>">
												</label>
											</div>
										</td>
										<td>
											<button type="button" class="button expense-remove-allocation"<?php echo $index < 2 ? ' hidden' : ''; ?>><?php echo esc_html__('Entfernen', 'wp-small-business'); ?></button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						</div>
						<p>
							<button type="button" class="button" id="expense-add-allocation"><?php echo esc_html__('Weiteren Anteil hinzufügen', 'wp-small-business'); ?></button>
						</p>
					</div>
					<script>
						(function () {
							var checkbox = document.getElementById('expense-split-enabled');
							var editor = document.getElementById('expense-allocation-editor');
							var table = document.getElementById('expense-allocation-table');
							var addButton = document.getElementById('expense-add-allocation');
							var fullDepreciation = document.getElementById('expense-depreciation-enabled');
							var fullDepreciationFields = document.getElementById('expense-full-depreciation-fields');
							function updateFullDepreciationFields() {
								var enabled = fullDepreciation.checked;
								fullDepreciationFields.hidden = !enabled;
								fullDepreciationFields.querySelectorAll('input').forEach(function (field) {
									field.disabled = !enabled;
								});
							}
							function updateRows() {
								var rows = table.querySelectorAll('.expense-allocation-row');
								rows.forEach(function (row, index) {
									var isLast = index === rows.length - 1;
									row.querySelectorAll('input,select').forEach(function (field) {
										field.disabled = !checkbox.checked;
									});
									row.querySelectorAll('.expense-allocation-net,.expense-allocation-vat').forEach(function (input) {
										input.disabled = !checkbox.checked || isLast;
									});
									row.querySelector('.expense-allocation-remainder').hidden = !isLast;
									var type = row.querySelector('.expense-allocation-type').value;
									var depreciationFields = row.querySelector('.expense-depreciation-fields');
									depreciationFields.hidden = type !== 'depreciation';
									depreciationFields.querySelectorAll('input,select').forEach(function (field) {
										field.disabled = !checkbox.checked || type !== 'depreciation';
									});
									row.querySelector('.expense-remove-allocation').hidden = index < 2;
								});
							}
							if (checkbox && editor && table && addButton && fullDepreciation && fullDepreciationFields) {
								checkbox.addEventListener('change', function () {
									if (checkbox.checked) {
										fullDepreciation.checked = false;
									}
									editor.hidden = !checkbox.checked;
									updateFullDepreciationFields();
									updateRows();
								});
								fullDepreciation.addEventListener('change', function () {
									if (fullDepreciation.checked) {
										checkbox.checked = false;
										editor.hidden = true;
										updateRows();
									}
									updateFullDepreciationFields();
								});
								table.addEventListener('change', function (event) {
									if (event.target.classList.contains('expense-allocation-type')) {
										updateRows();
										fullDepreciationFields.querySelectorAll('input').forEach(function (field) {
											field.disabled = !fullDepreciation.checked;
										});
									}
								});
								table.addEventListener('click', function (event) {
									if (!event.target.classList.contains('expense-remove-allocation')) {
										return;
									}
									var rows = table.querySelectorAll('.expense-allocation-row');
									if (rows.length <= 2) {
										return;
									}
									event.target.closest('tr').remove();
									table.querySelectorAll('.expense-allocation-row').forEach(function (row, index) {
										row.querySelectorAll('[name]').forEach(function (field) {
											field.name = field.name.replace(/allocations\[\d+\]/, 'allocations[' + index + ']');
										});
									});
									updateRows();
								});
								addButton.addEventListener('click', function () {
									var rows = table.querySelectorAll('.expense-allocation-row');
									var clone = rows[0].cloneNode(true);
									var index = rows.length;
									clone.querySelectorAll('[name]').forEach(function (field) {
										field.name = field.name.replace(/allocations\[\d+\]/, 'allocations[' + index + ']');
										field.value = '';
									});
									clone.querySelector('.expense-allocation-type').value = 'expense';
									clone.querySelector('.expense-depreciation-fields').hidden = true;
									clone.querySelector('.expense-remove-allocation').hidden = false;
									table.querySelector('tbody').appendChild(clone);
									updateRows();
								});
								updateFullDepreciationFields();
								updateRows();
							}
						}());
					</script>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private function render_expense_account_options($accounts, $selected_id) {
		foreach ($accounts as $account) {
			?>
			<option value="<?php echo esc_attr((string) $account['id']); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected((int) $selected_id, (int) $account['id']); ?>>
				<?php echo esc_html((string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')'); ?>
			</option>
			<?php
		}
	}

	private function collect_expense_form_values() {
		$allocations = array();
		if (isset($_POST['allocations']) && is_array($_POST['allocations'])) {
			foreach (array_values(wp_unslash($_POST['allocations'])) as $allocation) {
				if (!is_array($allocation)) {
					continue;
				}
				$allocations[] = array(
					'allocation_type' => isset($allocation['allocation_type']) ? sanitize_key($allocation['allocation_type']) : 'expense',
					'description' => isset($allocation['description']) ? sanitize_text_field($allocation['description']) : '',
					'account_id' => isset($allocation['account_id']) ? absint($allocation['account_id']) : 0,
					'input_vat_account_id' => isset($allocation['input_vat_account_id']) ? absint($allocation['input_vat_account_id']) : 0,
					'output_vat_account_id' => isset($allocation['output_vat_account_id']) ? absint($allocation['output_vat_account_id']) : 0,
					'net_amount' => isset($allocation['net_amount']) ? sanitize_text_field($allocation['net_amount']) : '',
					'vat_amount' => isset($allocation['vat_amount']) ? sanitize_text_field($allocation['vat_amount']) : '',
					'depreciable_amount' => isset($allocation['depreciable_amount']) ? sanitize_text_field($allocation['depreciable_amount']) : '',
					'useful_life_months' => isset($allocation['useful_life_months']) ? absint($allocation['useful_life_months']) : 0,
					'depreciation_start_date' => isset($allocation['depreciation_start_date']) ? sanitize_text_field($allocation['depreciation_start_date']) : '',
				);
			}
		}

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
			'payment_date' => isset($_POST['payment_date']) ? sanitize_text_field(wp_unslash($_POST['payment_date'])) : '',
			'split_enabled' => !empty($_POST['split_enabled']) ? 1 : 0,
			'depreciation_enabled' => !empty($_POST['depreciation_enabled']) ? 1 : 0,
			'depreciable_amount' => isset($_POST['depreciable_amount']) ? sanitize_text_field(wp_unslash($_POST['depreciable_amount'])) : '',
			'useful_life_months' => isset($_POST['useful_life_months']) ? absint(wp_unslash($_POST['useful_life_months'])) : 0,
			'depreciation_start_date' => isset($_POST['depreciation_start_date']) ? sanitize_text_field(wp_unslash($_POST['depreciation_start_date'])) : '',
			'allocations' => $allocations,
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
		$vat_rate_text = trim(str_replace(',', '.', (string) $raw['vat_rate']));
		$vat_rate = $vat_mode === 'exempt' || $vat_rate_text === '' ? 0.0 : (is_numeric($vat_rate_text) ? (float) $vat_rate_text : -1);
		if ($vat_rate < 0 || $vat_rate > 100) {
			$errors[] = __('Der Umsatzsteuersatz muss zwischen 0 und 100 liegen.', 'wp-small-business');
		}

		$status = (string) $raw['status'];
		if (!in_array($status, array('unpaid', 'paid'), true)) {
			$status = 'unpaid';
		}
		$payment_date = isset($raw['payment_date']) ? trim((string) $raw['payment_date']) : '';
		$payment_timestamp = $payment_date !== '' ? strtotime($payment_date) : false;
		if ($payment_date !== '' && ($payment_timestamp === false || date('Y-m-d', $payment_timestamp) !== $payment_date)) {
			$errors[] = __('Bitte ein gültiges Zahlungsdatum angeben oder das Feld leer lassen.', 'wp-small-business');
		} elseif ($status === 'paid' && $payment_date === '') {
			$errors[] = __('Bitte für bezahlte Ausgaben ein Zahlungsdatum angeben.', 'wp-small-business');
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
			'is_cancelled' => 0,
			'status' => $status,
			'payment_date' => $payment_date,
		);
	}

	private function expense_accounting_matches($validated, $current) {
		$integer_fields = array('account_id', 'input_vat_account_id', 'output_vat_account_id');
		$decimal_fields = array('amount', 'vat_rate', 'net_amount', 'vat_amount', 'gross_amount');

		foreach ($integer_fields as $field) {
			if (absint(isset($validated[$field]) ? $validated[$field] : 0) !== absint(isset($current[$field]) ? $current[$field] : 0)) {
				return false;
			}
		}
		foreach ($decimal_fields as $field) {
			$precision = $field === 'vat_rate' ? 4 : 2;
			if ((string) round((float) (isset($validated[$field]) ? $validated[$field] : 0), $precision) !== (string) round((float) (isset($current[$field]) ? $current[$field] : 0), $precision)) {
				return false;
			}
		}

		return (string) $validated['vat_mode'] === (string) $current['vat_mode'];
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

	private function get_expenses_archive_download_url() {
		return wp_nonce_url(
			add_query_arg(
				array('action' => 'wp_small_business_download_expenses_archive'),
				admin_url('admin-post.php')
			),
			'wp_small_business_download_expenses_archive'
		);
	}

	private function create_expenses_archive() {
		if (!class_exists('ZipArchive')) {
			return new WP_Error('zip_unavailable', __('Der ZIP-Export ist auf diesem Server nicht verfügbar.', 'wp-small-business'));
		}

		$attachments = $this->get_expenses_store()->get_expenses_with_attachments();
		if (empty($attachments)) {
			return new WP_Error('no_expense_attachments', __('Es sind keine gespeicherten Belege zum Herunterladen vorhanden.', 'wp-small-business'));
		}

		$archive_path = wp_tempnam('wp-small-business-belege.zip');
		if ($archive_path === '') {
			return new WP_Error('archive_temp_failed', __('Für das Belegarchiv konnte keine temporäre Datei erstellt werden.', 'wp-small-business'));
		}

		$archive = new ZipArchive();
		$opened = $archive->open($archive_path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		if ($opened !== true) {
			@unlink($archive_path);
			return new WP_Error('archive_open_failed', __('Das Belegarchiv konnte nicht erstellt werden.', 'wp-small-business'));
		}

		foreach ($attachments as $attachment) {
			$file_path = $this->resolve_private_expense_attachment_path((string) $attachment['attachment_path']);
			if ($file_path === '' || !is_readable($file_path)) {
				$archive->close();
				@unlink($archive_path);
				return new WP_Error(
					'archive_attachment_missing',
					sprintf(
						__('Die Datei des Belegs %s ist nicht lesbar. Es wurde kein unvollständiges Archiv erstellt.', 'wp-small-business'),
						(string) $attachment['internal_number']
					)
				);
			}

			$original_name = sanitize_file_name((string) $attachment['attachment_original_name']);
			if ($original_name === '') {
				$original_name = basename($file_path);
			}
			$archive_name = sanitize_file_name((string) $attachment['internal_number']) . '_' . $original_name;
			if (!$archive->addFile($file_path, $archive_name)) {
				$archive->close();
				@unlink($archive_path);
				return new WP_Error(
					'archive_add_failed',
					sprintf(
						__('Der Beleg %s konnte nicht zum Archiv hinzugefügt werden.', 'wp-small-business'),
						(string) $attachment['internal_number']
					)
				);
			}
		}

		if (!$archive->close()) {
			@unlink($archive_path);
			return new WP_Error('archive_close_failed', __('Das Belegarchiv konnte nicht abgeschlossen werden.', 'wp-small-business'));
		}

		return $archive_path;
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
			'vat_rate' => $edit_row ? number_format((float) $edit_row['vat_rate'], 2, '.', '') : '0.00',
			'status' => $edit_row ? (string) $edit_row['status'] : 'unpaid',
			'payment_date' => $edit_row && !empty($edit_row['payment_date']) ? (string) $edit_row['payment_date'] : '',
			'is_cancelled' => $edit_row && !empty($edit_row['is_cancelled']) ? 1 : 0,
			'split_enabled' => 0,
			'depreciation_enabled' => 0,
			'depreciable_amount' => '',
			'useful_life_months' => 0,
			'depreciation_start_date' => '',
			'allocations' => array(),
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
		$defaults = array('page' => 'wp-small-business-expenses', 'tab' => 'form');
		wp_safe_redirect(add_query_arg(array_merge($defaults, $args), admin_url('admin.php')));
		exit;
	}
}
