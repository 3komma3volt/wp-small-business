<?php
/**
 * Sales settings page rendering for WP Small Business admin.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Sales_Settings_Page_Trait {
	/**
	 * Renders sales and outgoing invoices settings.
	 */
	public function render_sales_settings_page() {
		?>
		<h2><?php echo esc_html__('Ausgangsrechnungen', 'wp-small-business'); ?></h2>
		<?php if (!function_exists('wc_get_order_statuses')) : ?>
			<div class="notice notice-warning">
				<p><?php echo esc_html__('WooCommerce ist nicht verfügbar. Für die Status-Einstellungen wird eine aktive WooCommerce-Installation benötigt.', 'wp-small-business'); ?></p>
			</div>
			<?php return; ?>
		<?php endif; ?>

		<?php
		$available_statuses = $this->get_available_order_statuses();
		$selected_statuses  = $this->get_accounting_relevant_statuses();
		$income_candidates  = $this->get_sales_income_account_candidates();
		$default_income_id  = $this->get_sales_default_income_account_id();
		$this->render_settings_saved_notice_for_company();
		?>
		<form method="post" action="options.php">
			<?php settings_fields('wp_small_business_sales_settings_group'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__('Rechnungen, die in der Bilanzierung berücksichtigt werden', 'wp-small-business'); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr($this->accounting_relevant_statuses_option_key); ?>[]" value="">
						<?php foreach ($available_statuses as $status_key => $status_label) : ?>
							<label style="display:block; margin-bottom:6px;">
								<input
									type="checkbox"
									name="<?php echo esc_attr($this->accounting_relevant_statuses_option_key); ?>[]"
									value="<?php echo esc_attr($status_key); ?>"
									<?php checked(in_array($status_key, $selected_statuses, true)); ?>
								>
								<?php echo esc_html($status_label); ?>
							</label>
						<?php endforeach; ?>
						<p class="description"><?php echo esc_html__('Nur Rechnungen mit diesen Bestellstatus werden später in der Buchhaltung berücksichtigt. Andere Rechnungen werden weiterhin angezeigt.', 'wp-small-business'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__('Standardkonto für Einnahmen', 'wp-small-business'); ?></th>
					<td>
						<?php if (empty($income_candidates)) : ?>
							<p class="description">
								<?php echo esc_html__('Es ist aktuell kein aktives Einnahmen-Konto vorhanden. Bitte legen Sie zuerst in der Kontenverwaltung ein aktives Konto vom Typ Einnahmen an.', 'wp-small-business'); ?>
							</p>
							<input type="hidden" name="<?php echo esc_attr($this->sales_default_income_account_option_key); ?>" value="0">
						<?php else : ?>
							<select name="<?php echo esc_attr($this->sales_default_income_account_option_key); ?>">
								<option value="0"><?php echo esc_html__('— kein Standardkonto —', 'wp-small-business'); ?></option>
								<?php foreach ($income_candidates as $account) : ?>
									<?php
									$account_id = (int) $account['id'];
									$label      = (string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')';
									?>
									<option value="<?php echo esc_attr((string) $account_id); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected($default_income_id, $account_id); ?>>
										<?php echo esc_html($label); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php echo esc_html__('Dieses Konto wird als Standard für künftige Buchungszuordnungen von Verkäufen vorgemerkt.', 'wp-small-business'); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php submit_button(__('Einstellungen speichern', 'wp-small-business')); ?>
		</form>
		<?php
	}
}
