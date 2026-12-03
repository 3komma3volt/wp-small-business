<?php
/**
 * Accounts page rendering and actions for WP Small Business admin.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Accounts_Page_Trait {
	/**
	 * Handles account create/update/delete/status actions.
	 */
	public function handle_accounts_actions() {
		if (!is_admin() || !isset($_POST['wp_small_business_accounts_action'])) {
			return;
		}

		$page = isset($_POST['page']) ? sanitize_key(wp_unslash($_POST['page'])) : '';
		$settings_tab = isset($_POST['settings_tab']) ? sanitize_key(wp_unslash($_POST['settings_tab'])) : '';
		$is_legacy_page = $page === 'wp-small-business-accounts';
		$is_nested_page = $page === 'wp-small-business-settings' && $settings_tab === 'accounts';
		if (!$is_legacy_page && !$is_nested_page) {
			return;
		}

		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Aktion.', 'wp-small-business'));
		}

		$action = sanitize_key(wp_unslash($_POST['wp_small_business_accounts_action']));
		switch ($action) {
			case 'save':
				$this->handle_save_account_action();
				break;
			case 'toggle_active':
				$this->handle_toggle_account_active_action();
				break;
			case 'delete':
				$this->handle_delete_account_action();
				break;
		}
	}

	/**
	 * Renders accounts page with overview/settings tabs.
	 */
	public function render_accounts_page($embedded = false) {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Seite.', 'wp-small-business'));
		}

		$allowed_tabs = array('overview', 'settings');
		$tab_query_key = $embedded ? 'accounts_tab' : 'tab';
		$active_tab   = isset($_GET[$tab_query_key]) ? sanitize_key(wp_unslash($_GET[$tab_query_key])) : 'overview';
		if (!in_array($active_tab, $allowed_tabs, true)) {
			$active_tab = 'overview';
		}

		$store = $this->get_accounts_store();
		$flash = $this->consume_accounts_flash();

		?>
		<?php if (!$embedded) : ?>
			<div class="wrap">
		<?php endif; ?>
			<h2><?php echo esc_html__('Kontenverwaltung', 'wp-small-business'); ?></h2>
			<p><?php echo esc_html__('Verwaltung der buchhalterischen Konten inklusive Steuerkonto-Verknüpfungen.', 'wp-small-business'); ?></p>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url($this->get_accounts_page_url('overview')); ?>" class="nav-tab <?php echo $active_tab === 'overview' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Übersicht', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url($this->get_accounts_page_url('settings')); ?>" class="nav-tab <?php echo $active_tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Einstellungen', 'wp-small-business'); ?></a>
			</nav>

			<?php $this->render_accounts_flash_notice($flash); ?>

			<?php if ($active_tab === 'overview') : ?>
				<?php $this->render_accounts_overview_tab($store); ?>
			<?php else : ?>
				<?php $this->render_accounts_settings_tab($store, $flash); ?>
			<?php endif; ?>
		<?php if (!$embedded) : ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders active accounts table.
	 *
	 * @param WP_Small_Business_Accounts_Store $store Accounts store.
	 */
	private function render_accounts_overview_tab($store) {
		$current_page = isset($_GET['accounts_page']) ? absint(wp_unslash($_GET['accounts_page'])) : 1;
		if ($current_page < 1) {
			$current_page = 1;
		}

		$per_page = (int) apply_filters('wp_small_business_accounts_overview_per_page', 20);
		$per_page = max(1, min(200, $per_page));

		$result      = $store->get_accounts(
			array(
				'active_only' => true,
				'page'        => $current_page,
				'per_page'    => $per_page,
			)
		);
		$rows        = $result['rows'];
		$total       = (int) $result['total'];
		$max_pages   = (int) $result['max_pages'];
		$first_item  = $total > 0 ? (($current_page - 1) * $per_page) + 1 : 0;
		$last_item   = $total > 0 ? min($total, $first_item + count($rows) - 1) : 0;

		?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: first row index, 2: last row index, 3: total rows, 4: rows per page */
					__('Angezeigt: %1$s–%2$s von %3$s aktiven Konten (%4$s pro Seite).', 'wp-small-business'),
					number_format_i18n($first_item),
					number_format_i18n($last_item),
					number_format_i18n($total),
					number_format_i18n($per_page)
				)
			);
			?>
		</p>

		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__('Kontonummer', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Bezeichnung', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Typ', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Vorsteuerkonto', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Vorsteuer-Prozentsatz', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Umsatzsteuerkonto', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Umsatzsteuer-Prozentsatz', 'wp-small-business'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($rows)) : ?>
					<tr>
						<td colspan="7"><?php echo esc_html__('Keine aktiven Konten gefunden.', 'wp-small-business'); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ($rows as $row) : ?>
						<tr>
							<td><code><?php echo esc_html((string) $row['account_number']); ?></code></td>
							<td><?php echo esc_html((string) $row['account_label']); ?></td>
							<td><?php echo esc_html((string) $row['account_type']); ?></td>
							<td><?php echo esc_html($this->format_account_reference_text($row['input_vat_account_number'], $row['input_vat_account_label'])); ?></td>
							<td><?php echo esc_html($this->format_percentage_text($row['input_vat_rate'])); ?></td>
							<td><?php echo esc_html($this->format_account_reference_text($row['output_vat_account_number'], $row['output_vat_account_label'])); ?></td>
							<td><?php echo esc_html($this->format_percentage_text($row['output_vat_rate'])); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ($max_pages > 1) : ?>
			<?php
			$pagination = paginate_links(
				array(
					'base'      => add_query_arg(
						array(
							'accounts_page' => '%#%',
						),
						$this->get_accounts_page_url('overview')
					),
					'format'    => '',
					'current'   => $current_page,
					'total'     => $max_pages,
					'mid_size'  => 1,
					'prev_text' => __('« Zurück', 'wp-small-business'),
					'next_text' => __('Weiter »', 'wp-small-business'),
					'type'      => 'plain',
				)
			);
			?>
			<?php if (is_string($pagination) && $pagination !== '') : ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<?php echo wp_kses_post($pagination); ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders settings tab form and account administration table.
	 *
	 * @param WP_Small_Business_Accounts_Store $store Accounts store.
	 * @param array<string, mixed>|null         $flash Flash payload.
	 */
	private function render_accounts_settings_tab($store, $flash) {
		$edit_account_id = isset($_GET['edit_account']) ? absint(wp_unslash($_GET['edit_account'])) : 0;
		$edit_account    = $edit_account_id > 0 ? $store->get_account_by_id($edit_account_id) : null;

		$form_values = array(
			'account_id'            => $edit_account ? (int) $edit_account['id'] : 0,
			'account_number'        => $edit_account ? (string) $edit_account['account_number'] : '',
			'account_label'         => $edit_account ? (string) $edit_account['account_label'] : '',
			'account_type'          => $edit_account ? (string) $edit_account['account_type'] : '',
			'input_vat_account_id'  => $edit_account ? (int) $edit_account['input_vat_account_id'] : 0,
			'input_vat_rate'        => $edit_account && $edit_account['input_vat_rate'] !== null ? (string) $edit_account['input_vat_rate'] : '',
			'output_vat_account_id' => $edit_account ? (int) $edit_account['output_vat_account_id'] : 0,
			'output_vat_rate'       => $edit_account && $edit_account['output_vat_rate'] !== null ? (string) $edit_account['output_vat_rate'] : '',
			'is_active'             => $edit_account ? (int) $edit_account['is_active'] : 1,
		);

		if (is_array($flash) && isset($flash['form']) && is_array($flash['form'])) {
			$form_values = wp_parse_args($flash['form'], $form_values);
		}

		$account_types      = $store->get_supported_account_types();
		$accounts_for_ref   = $store->get_accounts_for_select(true);
		$list_page          = isset($_GET['settings_accounts_page']) ? absint(wp_unslash($_GET['settings_accounts_page'])) : 1;
		$list_page          = max(1, $list_page);
		$list_per_page      = (int) apply_filters('wp_small_business_accounts_settings_per_page', 20);
		$list_per_page      = max(1, min(200, $list_per_page));
		$all_accounts       = $store->get_accounts(
			array(
				'active_only' => false,
				'page'        => $list_page,
				'per_page'    => $list_per_page,
			)
		);
		?>
		<p class="description">
			<?php echo esc_html__('Regel für Inaktiv-Status: Ein Konto darf nicht deaktiviert werden, solange es von anderen Konten als Vorsteuer- oder Umsatzsteuerkonto referenziert wird. Entfernen Sie zuerst die Referenzen.', 'wp-small-business'); ?>
		</p>

		<form method="post" action="<?php echo esc_url($this->get_accounts_page_url('settings')); ?>">
			<?php wp_nonce_field('wp_small_business_accounts_save', 'wp_small_business_accounts_nonce'); ?>
			<input type="hidden" name="page" value="<?php echo esc_attr($this->get_accounts_action_page_slug()); ?>">
			<input type="hidden" name="<?php echo esc_attr($this->get_accounts_tab_query_key()); ?>" value="settings">
			<?php if ($this->is_accounts_nested_context()) : ?>
				<input type="hidden" name="settings_tab" value="accounts">
			<?php endif; ?>
			<input type="hidden" name="wp_small_business_accounts_action" value="save">
			<input type="hidden" name="account_id" value="<?php echo esc_attr((string) $form_values['account_id']); ?>">

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp-small-business-account-number"><?php echo esc_html__('Kontonummer', 'wp-small-business'); ?></label></th>
					<td><input type="text" class="regular-text" id="wp-small-business-account-number" name="account_number" value="<?php echo esc_attr((string) $form_values['account_number']); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-label"><?php echo esc_html__('Bezeichnung', 'wp-small-business'); ?></label></th>
					<td><input type="text" class="regular-text" id="wp-small-business-account-label" name="account_label" value="<?php echo esc_attr((string) $form_values['account_label']); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-type"><?php echo esc_html__('Typ', 'wp-small-business'); ?></label></th>
					<td>
						<select id="wp-small-business-account-type" name="account_type" required>
							<option value=""><?php echo esc_html__('Bitte wählen', 'wp-small-business'); ?></option>
							<?php foreach ($account_types as $type) : ?>
								<option value="<?php echo esc_attr($type); ?>" <?php selected((string) $form_values['account_type'], (string) $type); ?>><?php echo esc_html($type); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-input-vat-id"><?php echo esc_html__('Optionales Vorsteuerkonto', 'wp-small-business'); ?></label></th>
					<td>
						<select id="wp-small-business-account-input-vat-id" name="input_vat_account_id">
							<option value="0"><?php echo esc_html__('— kein Vorsteuerkonto —', 'wp-small-business'); ?></option>
							<?php foreach ($accounts_for_ref as $account) : ?>
								<?php
								$reference_id = (int) $account['id'];
								$label        = (string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')';
								?>
								<option value="<?php echo esc_attr((string) $reference_id); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected((int) $form_values['input_vat_account_id'], $reference_id); ?>>
									<?php echo esc_html($label); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-input-vat-rate"><?php echo esc_html__('Vorsteuer-Prozentsatz', 'wp-small-business'); ?></label></th>
					<td><input type="text" class="small-text" id="wp-small-business-account-input-vat-rate" name="input_vat_rate" value="<?php echo esc_attr((string) $form_values['input_vat_rate']); ?>" placeholder="z. B. 19 oder 0"></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-output-vat-id"><?php echo esc_html__('Optionales Umsatzsteuerkonto', 'wp-small-business'); ?></label></th>
					<td>
						<select id="wp-small-business-account-output-vat-id" name="output_vat_account_id">
							<option value="0"><?php echo esc_html__('— kein Umsatzsteuerkonto —', 'wp-small-business'); ?></option>
							<?php foreach ($accounts_for_ref as $account) : ?>
								<?php
								$reference_id = (int) $account['id'];
								$label        = (string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')';
								?>
								<option value="<?php echo esc_attr((string) $reference_id); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected((int) $form_values['output_vat_account_id'], $reference_id); ?>>
									<?php echo esc_html($label); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-output-vat-rate"><?php echo esc_html__('Umsatzsteuer-Prozentsatz', 'wp-small-business'); ?></label></th>
					<td><input type="text" class="small-text" id="wp-small-business-account-output-vat-rate" name="output_vat_rate" value="<?php echo esc_attr((string) $form_values['output_vat_rate']); ?>" placeholder="z. B. 19 oder 0"></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp-small-business-account-status"><?php echo esc_html__('Status', 'wp-small-business'); ?></label></th>
					<td>
						<select id="wp-small-business-account-status" name="is_active">
							<option value="1" <?php selected((int) $form_values['is_active'], 1); ?>><?php echo esc_html__('Aktiv', 'wp-small-business'); ?></option>
							<option value="0" <?php selected((int) $form_values['is_active'], 0); ?>><?php echo esc_html__('Inaktiv', 'wp-small-business'); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<?php
			if ((int) $form_values['account_id'] > 0) {
				submit_button(__('Konto speichern', 'wp-small-business'));
				?>
				<a href="<?php echo esc_url($this->get_accounts_page_url('settings')); ?>" class="button button-secondary"><?php echo esc_html__('Neueingabe', 'wp-small-business'); ?></a>
				<?php
			} else {
				submit_button(__('Konto anlegen', 'wp-small-business'));
			}
			?>
		</form>

		<hr>

		<h2><?php echo esc_html__('Bestehende Konten', 'wp-small-business'); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__('Kontonummer', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Bezeichnung', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Typ', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
					<th scope="col"><?php echo esc_html__('Aktionen', 'wp-small-business'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($all_accounts['rows'])) : ?>
					<tr>
						<td colspan="5"><?php echo esc_html__('Keine Konten vorhanden.', 'wp-small-business'); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ($all_accounts['rows'] as $account) : ?>
						<?php
						$account_id = (int) $account['id'];
						$edit_url   = add_query_arg(
							array(
								'edit_account' => $account_id,
							),
							$this->get_accounts_page_url('settings')
						);
						$is_active  = (int) $account['is_active'] === 1;
						?>
						<tr>
							<td><code><?php echo esc_html((string) $account['account_number']); ?></code></td>
							<td><?php echo esc_html((string) $account['account_label']); ?></td>
							<td><?php echo esc_html((string) $account['account_type']); ?></td>
							<td><?php echo esc_html($is_active ? __('Aktiv', 'wp-small-business') : __('Inaktiv', 'wp-small-business')); ?></td>
							<td>
								<a class="button button-secondary" href="<?php echo esc_url($edit_url); ?>"><?php echo esc_html__('Bearbeiten', 'wp-small-business'); ?></a>
								<form method="post" action="<?php echo esc_url($this->get_accounts_page_url('settings')); ?>" style="display:inline-block; margin-left:6px;">
									<?php wp_nonce_field('wp_small_business_accounts_toggle_active_' . $account_id, 'wp_small_business_accounts_nonce'); ?>
									<input type="hidden" name="page" value="<?php echo esc_attr($this->get_accounts_action_page_slug()); ?>">
									<input type="hidden" name="<?php echo esc_attr($this->get_accounts_tab_query_key()); ?>" value="settings">
									<?php if ($this->is_accounts_nested_context()) : ?>
										<input type="hidden" name="settings_tab" value="accounts">
									<?php endif; ?>
									<input type="hidden" name="wp_small_business_accounts_action" value="toggle_active">
									<input type="hidden" name="account_id" value="<?php echo esc_attr((string) $account_id); ?>">
									<input type="hidden" name="target_active" value="<?php echo esc_attr($is_active ? '0' : '1'); ?>">
									<button type="submit" class="button button-secondary">
										<?php echo esc_html($is_active ? __('Deaktivieren', 'wp-small-business') : __('Aktivieren', 'wp-small-business')); ?>
									</button>
								</form>
								<form method="post" action="<?php echo esc_url($this->get_accounts_page_url('settings')); ?>" style="display:inline-block; margin-left:6px;">
									<?php wp_nonce_field('wp_small_business_accounts_delete_' . $account_id, 'wp_small_business_accounts_nonce'); ?>
									<input type="hidden" name="page" value="<?php echo esc_attr($this->get_accounts_action_page_slug()); ?>">
									<input type="hidden" name="<?php echo esc_attr($this->get_accounts_tab_query_key()); ?>" value="settings">
									<?php if ($this->is_accounts_nested_context()) : ?>
										<input type="hidden" name="settings_tab" value="accounts">
									<?php endif; ?>
									<input type="hidden" name="wp_small_business_accounts_action" value="delete">
									<input type="hidden" name="account_id" value="<?php echo esc_attr((string) $account_id); ?>">
									<button type="submit" class="button button-link-delete" onclick="return confirm('<?php echo esc_js(__('Konto wirklich löschen?', 'wp-small-business')); ?>');">
										<?php echo esc_html__('Löschen', 'wp-small-business'); ?>
									</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php if ((int) $all_accounts['max_pages'] > 1) : ?>
			<?php
			$pagination = paginate_links(
				array(
					'base'      => add_query_arg(
						array(
							'settings_accounts_page'=> '%#%',
						),
						$this->get_accounts_page_url('settings')
					),
					'format'    => '',
					'current'   => $list_page,
					'total'     => (int) $all_accounts['max_pages'],
					'mid_size'  => 1,
					'prev_text' => __('« Zurück', 'wp-small-business'),
					'next_text' => __('Weiter »', 'wp-small-business'),
					'type'      => 'plain',
				)
			);
			?>
			<?php if (is_string($pagination) && $pagination !== '') : ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<?php echo wp_kses_post($pagination); ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Handles account save (create/update).
	 */
	private function handle_save_account_action() {
		check_admin_referer('wp_small_business_accounts_save', 'wp_small_business_accounts_nonce');

		$store      = $this->get_accounts_store();
		$account_id = isset($_POST['account_id']) ? absint(wp_unslash($_POST['account_id'])) : 0;
		$raw_form   = $this->collect_raw_account_form_values();

		$validation = $this->validate_account_payload($raw_form, $account_id);
		if (is_wp_error($validation)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => $validation->get_error_messages(),
					'form'     => $raw_form,
				)
			);
			$this->redirect_to_accounts_settings($account_id > 0 ? array('edit_account' => $account_id) : array());
		}

		$payload = $validation;

		if ($account_id > 0) {
			$current = $store->get_account_by_id($account_id);
			if (!is_array($current)) {
				$this->set_accounts_flash(
					array(
						'type'     => 'error',
						'messages' => array(__('Konto wurde nicht gefunden.', 'wp-small-business')),
						'form'     => $raw_form,
					)
				);
				$this->redirect_to_accounts_settings();
			}
		}

		if ($store->account_number_exists($payload['account_number'], $account_id)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => array(__('Die Kontonummer ist bereits vergeben.', 'wp-small-business')),
					'form'     => $raw_form,
				)
			);
			$this->redirect_to_accounts_settings($account_id > 0 ? array('edit_account' => $account_id) : array());
		}

		if ($account_id > 0) {
			$result = $store->update_account($account_id, $payload);
			if (is_wp_error($result)) {
				$this->set_accounts_flash(
					array(
						'type'     => 'error',
						'messages' => array($result->get_error_message()),
						'form'     => $raw_form,
					)
				);
				$this->redirect_to_accounts_settings(array('edit_account' => $account_id));
			}

			$this->set_accounts_flash(
				array(
					'type'     => 'success',
					'messages' => array(__('Konto gespeichert.', 'wp-small-business')),
				)
			);
			$this->redirect_to_accounts_settings(array('edit_account' => $account_id));
		}

		$result = $store->insert_account($payload);
		if (is_wp_error($result)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => array($result->get_error_message()),
					'form'     => $raw_form,
				)
			);
			$this->redirect_to_accounts_settings();
		}

		$this->set_accounts_flash(
			array(
				'type'     => 'success',
				'messages' => array(__('Konto angelegt.', 'wp-small-business')),
			)
		);
		$this->redirect_to_accounts_settings(array('edit_account' => (int) $result));
	}

	/**
	 * Handles account activation/deactivation.
	 */
	private function handle_toggle_account_active_action() {
		$account_id = isset($_POST['account_id']) ? absint(wp_unslash($_POST['account_id'])) : 0;
		check_admin_referer('wp_small_business_accounts_toggle_active_' . $account_id, 'wp_small_business_accounts_nonce');

		$store   = $this->get_accounts_store();
		$account = $store->get_account_by_id($account_id);
		if (!is_array($account)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => array(__('Konto wurde nicht gefunden.', 'wp-small-business')),
				)
			);
			$this->redirect_to_accounts_settings();
		}

		$target_active = isset($_POST['target_active']) && absint(wp_unslash($_POST['target_active'])) === 1;
		if (!$target_active) {
			$references = $store->get_referencing_accounts($account_id);
			if (!empty($references)) {
				$messages   = array(
					__('Das Konto kann nicht deaktiviert werden, solange andere Konten darauf verweisen.', 'wp-small-business'),
					__('Entfernen Sie zuerst die folgenden Referenzen oder löschen Sie die referenzierenden Konten.', 'wp-small-business'),
				);
				$messages[] = $this->build_reference_list_message($references);
				$this->set_accounts_flash(
					array(
						'type'     => 'error',
						'messages' => $messages,
					)
				);
				$this->redirect_to_accounts_settings();
			}
		}

		$payload = array(
			'account_number'        => (string) $account['account_number'],
			'account_label'         => (string) $account['account_label'],
			'account_type'          => (string) $account['account_type'],
			'input_vat_account_id'  => isset($account['input_vat_account_id']) ? (int) $account['input_vat_account_id'] : 0,
			'input_vat_rate'        => $account['input_vat_rate'],
			'output_vat_account_id' => isset($account['output_vat_account_id']) ? (int) $account['output_vat_account_id'] : 0,
			'output_vat_rate'       => $account['output_vat_rate'],
			'is_active'             => $target_active ? 1 : 0,
		);

		$result = $store->update_account($account_id, $payload);
		if (is_wp_error($result)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => array($result->get_error_message()),
				)
			);
			$this->redirect_to_accounts_settings();
		}

		$this->set_accounts_flash(
			array(
				'type'     => 'success',
				'messages' => array($target_active ? __('Konto aktiviert.', 'wp-small-business') : __('Konto deaktiviert.', 'wp-small-business')),
			)
		);
		$this->redirect_to_accounts_settings(array('edit_account' => $account_id));
	}

	/**
	 * Handles account deletion.
	 */
	private function handle_delete_account_action() {
		$account_id = isset($_POST['account_id']) ? absint(wp_unslash($_POST['account_id'])) : 0;
		check_admin_referer('wp_small_business_accounts_delete_' . $account_id, 'wp_small_business_accounts_nonce');

		$store   = $this->get_accounts_store();
		$account = $store->get_account_by_id($account_id);
		if (!is_array($account)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => array(__('Konto wurde nicht gefunden.', 'wp-small-business')),
				)
			);
			$this->redirect_to_accounts_settings();
		}

		$references = $store->get_referencing_accounts($account_id);
		if (!empty($references)) {
			$messages   = array(
				__('Das Konto kann nicht gelöscht werden, solange andere Konten darauf verweisen.', 'wp-small-business'),
				__('Entfernen Sie zuerst die Referenzen oder löschen Sie die referenzierenden Konten.', 'wp-small-business'),
				$this->build_reference_list_message($references),
			);
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => $messages,
				)
			);
			$this->redirect_to_accounts_settings();
		}

		$result = $store->delete_account($account_id);
		if (is_wp_error($result)) {
			$this->set_accounts_flash(
				array(
					'type'     => 'error',
					'messages' => array($result->get_error_message()),
				)
			);
			$this->redirect_to_accounts_settings();
		}

		$this->set_accounts_flash(
			array(
				'type'     => 'success',
				'messages' => array(__('Konto gelöscht.', 'wp-small-business')),
			)
		);
		$this->redirect_to_accounts_settings();
	}

	/**
	 * Validates and normalizes account payload from settings form.
	 *
	 * @param array<string, mixed> $raw_form Form values.
	 * @param int                  $account_id Edited account ID.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function validate_account_payload($raw_form, $account_id) {
		$errors      = new WP_Error();
		$store       = $this->get_accounts_store();
		$account_id  = absint($account_id);

		$number = sanitize_text_field((string) $raw_form['account_number']);
		$number = trim($number);
		if ($number === '') {
			$errors->add('account_number_required', __('Bitte eine Kontonummer angeben.', 'wp-small-business'));
		}
		if (strlen($number) > 64) {
			$errors->add('account_number_too_long', __('Kontonummer darf maximal 64 Zeichen lang sein.', 'wp-small-business'));
		}

		$label = sanitize_text_field((string) $raw_form['account_label']);
		$label = trim($label);
		if ($label === '') {
			$errors->add('account_label_required', __('Bitte eine Bezeichnung angeben.', 'wp-small-business'));
		}

		$allowed_types = $store->get_supported_account_types();
		$type          = sanitize_text_field((string) $raw_form['account_type']);
		if ($type === '' || !in_array($type, $allowed_types, true)) {
			$errors->add('account_type_invalid', __('Bitte einen gültigen Kontotyp auswählen.', 'wp-small-business'));
		}

		$input_vat_account_id  = absint($raw_form['input_vat_account_id']);
		$output_vat_account_id = absint($raw_form['output_vat_account_id']);
		$is_active             = absint($raw_form['is_active']) === 1 ? 1 : 0;

		if ($account_id > 0 && ($input_vat_account_id === $account_id || $output_vat_account_id === $account_id)) {
			$errors->add('self_reference', __('Ein Konto darf sich nicht selbst als Vorsteuer- oder Umsatzsteuerkonto referenzieren.', 'wp-small-business'));
		}

		$input_ref_account  = null;
		$output_ref_account = null;
		if ($input_vat_account_id > 0) {
			$input_ref_account = $store->get_account_by_id($input_vat_account_id);
			if (!is_array($input_ref_account)) {
				$errors->add('input_ref_missing', __('Das gewählte Vorsteuerkonto existiert nicht.', 'wp-small-business'));
			} elseif ((int) $input_ref_account['is_active'] !== 1) {
				$errors->add('input_ref_inactive', __('Vorsteuerkonto muss aktiv sein.', 'wp-small-business'));
			}
		}

		if ($output_vat_account_id > 0) {
			$output_ref_account = $store->get_account_by_id($output_vat_account_id);
			if (!is_array($output_ref_account)) {
				$errors->add('output_ref_missing', __('Das gewählte Umsatzsteuerkonto existiert nicht.', 'wp-small-business'));
			} elseif ((int) $output_ref_account['is_active'] !== 1) {
				$errors->add('output_ref_inactive', __('Umsatzsteuerkonto muss aktiv sein.', 'wp-small-business'));
			}
		}

		$input_rate  = null;
		$output_rate = null;

		if ($input_vat_account_id > 0) {
			$input_rate = $this->parse_percentage_value($raw_form['input_vat_rate']);
			if (is_wp_error($input_rate)) {
				$errors->add('input_rate_invalid', __('Bitte einen gültigen Vorsteuer-Prozentsatz zwischen 0 und 100 angeben.', 'wp-small-business'));
			}
		}

		if ($output_vat_account_id > 0) {
			$output_rate = $this->parse_percentage_value($raw_form['output_vat_rate']);
			if (is_wp_error($output_rate)) {
				$errors->add('output_rate_invalid', __('Bitte einen gültigen Umsatzsteuer-Prozentsatz zwischen 0 und 100 angeben.', 'wp-small-business'));
			}
		}

		if ($is_active !== 1 && $account_id > 0) {
			$current_account = $store->get_account_by_id($account_id);
			$was_active      = is_array($current_account) && (int) $current_account['is_active'] === 1;
			if ($was_active) {
				$references = $store->get_referencing_accounts($account_id);
				if (!empty($references)) {
					$errors->add('cannot_deactivate_referenced', __('Das Konto kann nicht deaktiviert werden, solange andere Konten darauf verweisen.', 'wp-small-business'));
				}
			}
		}

		if ($errors->has_errors()) {
			return $errors;
		}

		return array(
			'account_number'        => $number,
			'account_label'         => $label,
			'account_type'          => $type,
			'input_vat_account_id'  => $input_vat_account_id > 0 ? $input_vat_account_id : null,
			'input_vat_rate'        => $input_vat_account_id > 0 ? $input_rate : null,
			'output_vat_account_id' => $output_vat_account_id > 0 ? $output_vat_account_id : null,
			'output_vat_rate'       => $output_vat_account_id > 0 ? $output_rate : null,
			'is_active'             => $is_active,
		);
	}

	/**
	 * Parses percentage input from text input.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return float|WP_Error
	 */
	private function parse_percentage_value($value) {
		$raw = trim((string) $value);
		if ($raw === '') {
			return new WP_Error('missing_percentage', __('Prozentsatz fehlt.', 'wp-small-business'));
		}

		$raw = str_replace(',', '.', $raw);
		if (!is_numeric($raw)) {
			return new WP_Error('invalid_percentage', __('Prozentsatz ist ungültig.', 'wp-small-business'));
		}

		$parsed = (float) $raw;
		if ($parsed < 0 || $parsed > 100) {
			return new WP_Error('percentage_out_of_range', __('Prozentsatz muss zwischen 0 und 100 liegen.', 'wp-small-business'));
		}

		return $parsed;
	}

	/**
	 * Collects raw account form values.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_raw_account_form_values() {
		return array(
			'account_id'            => isset($_POST['account_id']) ? absint(wp_unslash($_POST['account_id'])) : 0,
			'account_number'        => isset($_POST['account_number']) ? (string) wp_unslash($_POST['account_number']) : '',
			'account_label'         => isset($_POST['account_label']) ? (string) wp_unslash($_POST['account_label']) : '',
			'account_type'          => isset($_POST['account_type']) ? (string) wp_unslash($_POST['account_type']) : '',
			'input_vat_account_id'  => isset($_POST['input_vat_account_id']) ? absint(wp_unslash($_POST['input_vat_account_id'])) : 0,
			'input_vat_rate'        => isset($_POST['input_vat_rate']) ? (string) wp_unslash($_POST['input_vat_rate']) : '',
			'output_vat_account_id' => isset($_POST['output_vat_account_id']) ? absint(wp_unslash($_POST['output_vat_account_id'])) : 0,
			'output_vat_rate'       => isset($_POST['output_vat_rate']) ? (string) wp_unslash($_POST['output_vat_rate']) : '',
			'is_active'             => isset($_POST['is_active']) ? absint(wp_unslash($_POST['is_active'])) : 1,
		);
	}

	/**
	 * Returns page URL for accounts admin tabs.
	 *
	 * @param string              $tab Active tab.
	 * @param array<string, mixed> $args Additional query args.
	 *
	 * @return string
	 */
	private function get_accounts_page_url($tab = 'overview', $args = array()) {
		$query_args = array('page' => 'wp-small-business-accounts', 'tab' => $tab);
		if ($this->is_accounts_nested_context()) {
			$query_args = array(
				'page' => 'wp-small-business-settings',
				'settings_tab' => 'accounts',
				'accounts_tab' => $tab,
			);
		}
		$query_args = array_merge($query_args, $args);

		return add_query_arg($query_args, admin_url('admin.php'));
	}

	/**
	 * Returns whether accounts screen is rendered inside grouped settings.
	 *
	 * @return bool
	 */
	private function is_accounts_nested_context() {
		$page = isset($_REQUEST['page']) ? sanitize_key(wp_unslash($_REQUEST['page'])) : '';
		$settings_tab = isset($_REQUEST['settings_tab']) ? sanitize_key(wp_unslash($_REQUEST['settings_tab'])) : '';
		return $page === 'wp-small-business-settings' && $settings_tab === 'accounts';
	}

	/**
	 * Returns the active accounts tab query key for current context.
	 *
	 * @return string
	 */
	private function get_accounts_tab_query_key() {
		return $this->is_accounts_nested_context() ? 'accounts_tab' : 'tab';
	}

	/**
	 * Returns page slug used by account action forms.
	 *
	 * @return string
	 */
	private function get_accounts_action_page_slug() {
		return $this->is_accounts_nested_context() ? 'wp-small-business-settings' : 'wp-small-business-accounts';
	}

	/**
	 * Redirect helper for accounts settings tab.
	 *
	 * @param array<string, mixed> $args Additional query args.
	 */
	private function redirect_to_accounts_settings($args = array()) {
		wp_safe_redirect($this->get_accounts_page_url('settings', $args));
		exit;
	}

	/**
	 * Persists one-time flash payload for current user.
	 *
	 * @param array<string, mixed> $payload Flash payload.
	 */
	private function set_accounts_flash($payload) {
		set_transient('wp_small_business_accounts_flash_' . get_current_user_id(), $payload, 60);
	}

	/**
	 * Reads and clears one-time flash payload.
	 *
	 * @return array<string, mixed>|null
	 */
	private function consume_accounts_flash() {
		$key     = 'wp_small_business_accounts_flash_' . get_current_user_id();
		$payload = get_transient($key);
		delete_transient($key);

		return is_array($payload) ? $payload : null;
	}

	/**
	 * Renders account action flash notice.
	 *
	 * @param array<string, mixed>|null $flash Flash payload.
	 */
	private function render_accounts_flash_notice($flash) {
		if (!is_array($flash) || empty($flash['messages']) || !is_array($flash['messages'])) {
			return;
		}

		$type = isset($flash['type']) && $flash['type'] === 'success' ? 'success' : 'error';
		?>
		<div class="notice notice-<?php echo esc_attr($type); ?> is-dismissible">
			<?php foreach ($flash['messages'] as $message) : ?>
				<p><?php echo esc_html((string) $message); ?></p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Formats reference account label.
	 *
	 * @param mixed $number Account number.
	 * @param mixed $label  Account label.
	 *
	 * @return string
	 */
	private function format_account_reference_text($number, $label) {
		$number = trim((string) $number);
		$label  = trim((string) $label);
		if ($number === '') {
			return '—';
		}

		if ($label === '') {
			return $number;
		}

		return $number . ' – ' . $label;
	}

	/**
	 * Formats percentage display.
	 *
	 * @param mixed $value Percentage value.
	 *
	 * @return string
	 */
	private function format_percentage_text($value) {
		if ($value === null || $value === '') {
			return '—';
		}

		return number_format_i18n((float) $value, 2) . ' %';
	}

	/**
	 * Builds message listing account references.
	 *
	 * @param array<int, array<string, mixed>> $references Referencing accounts.
	 *
	 * @return string
	 */
	private function build_reference_list_message($references) {
		$items = array();

		foreach ($references as $reference) {
			$number      = isset($reference['account_number']) ? (string) $reference['account_number'] : '';
			$label       = isset($reference['account_label']) ? (string) $reference['account_label'] : '';
			$uses_booking = !empty($reference['uses_booking']);
			$uses_input  = !empty($reference['uses_input_vat']);
			$uses_output = !empty($reference['uses_output_vat']);
			$relations   = array();

			if ($uses_booking) {
				$relations[] = __('Buchungskonto', 'wp-small-business');
			}
			if ($uses_input) {
				$relations[] = __('Vorsteuerkonto', 'wp-small-business');
			}
			if ($uses_output) {
				$relations[] = __('Umsatzsteuerkonto', 'wp-small-business');
			}

			$relation_text = implode(', ', $relations);
			$items[]       = trim($number . ' – ' . $label . ' (' . $relation_text . ')');
		}

		return implode(' | ', $items);
	}
}
