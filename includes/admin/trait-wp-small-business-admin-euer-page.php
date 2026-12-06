<?php
/**
 * Read-only EÜR data preparation and preview.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Euer_Page_Trait {
	public function handle_export_euer_pdf() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für den EÜR-PDF-Export.', 'wp-small-business'));
		}

		check_admin_referer('wp_small_business_export_euer_pdf');

		$start_date = isset($_POST['euer_start']) ? sanitize_text_field(wp_unslash($_POST['euer_start'])) : '';
		$end_date = isset($_POST['euer_end']) ? sanitize_text_field(wp_unslash($_POST['euer_end'])) : '';
		$service = new WP_Small_Business_Euer_Service();
		$data = $service->prepare($start_date, $end_date);
		if (is_wp_error($data)) {
			wp_die(esc_html($data->get_error_message()));
		}

		$html = $this->build_euer_pdf_html($data);
		$filename = 'eur-auswertung-' . $data['start_date'] . '-bis-' . $data['end_date'] . '.pdf';
		$pdf_exporter = new WP_Small_Business_PDF_Exporter();
		$result = $pdf_exporter->export_html($html, $filename);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()));
		}
	}

	public function render_euer_export_page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Seite.', 'wp-small-business'));
		}

		$default_start = gmdate('Y') . '-01-01';
		$default_end = gmdate('Y') . '-12-31';
		$start_date = isset($_GET['euer_start']) ? sanitize_text_field(wp_unslash($_GET['euer_start'])) : $default_start;
		$end_date = isset($_GET['euer_end']) ? sanitize_text_field(wp_unslash($_GET['euer_end'])) : $default_end;

		$service = new WP_Small_Business_Euer_Service();
		$data = $service->prepare($start_date, $end_date);
		?>
		<div class="wrap">
			<h1><?php echo esc_html__('EÜR-Export', 'wp-small-business'); ?></h1>
			<p><?php echo esc_html__('Read-only-Vorschau für einen benutzerdefinierten Zeitraum. Diese Ansicht ist noch kein rechtsverbindlicher oder abschließender EÜR-Export.', 'wp-small-business'); ?></p>

			<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
				<input type="hidden" name="page" value="wp-small-business-euer-export">
				<table class="form-table" role="presentation">
					<tr>
						<td colspan="2">
							<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
								<label for="euer-start"><strong><?php echo esc_html__('Von', 'wp-small-business'); ?></strong></label>
								<input type="date" id="euer-start" name="euer_start" value="<?php echo esc_attr($start_date); ?>" required>
								<label for="euer-end"><strong><?php echo esc_html__('Bis', 'wp-small-business'); ?></strong></label>
								<input type="date" id="euer-end" name="euer_end" value="<?php echo esc_attr($end_date); ?>" required>
								<?php submit_button(__('Daten aufbereiten', 'wp-small-business'), 'primary', 'submit', false); ?>
							</div>
						</td>
					</tr>
				</table>
			</form>

			<?php if (!is_wp_error($data)) : ?>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
					<?php wp_nonce_field('wp_small_business_export_euer_pdf'); ?>
					<input type="hidden" name="action" value="wp_small_business_export_euer_pdf">
					<input type="hidden" name="euer_start" value="<?php echo esc_attr($data['start_date']); ?>">
					<input type="hidden" name="euer_end" value="<?php echo esc_attr($data['end_date']); ?>">
					<?php submit_button(__('EÜR-Auswertung als PDF herunterladen', 'wp-small-business'), 'secondary'); ?>
				</form>
			<?php endif; ?>

			<?php if (is_wp_error($data)) : ?>
				<div class="notice notice-error"><p><?php echo esc_html($data->get_error_message()); ?></p></div>
			<?php else : ?>
				<hr>
				<h2><?php echo esc_html__('Zusammenfassung', 'wp-small-business'); ?></h2>
				<table class="widefat striped">
					<tbody>
						<tr><th><?php echo esc_html__('Einnahmen (netto)', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['totals']['income_net'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Umsatzsteuer aus Verkäufen', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['totals']['income_vat'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Einnahmen (brutto)', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['totals']['income_gross'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Ausgaben (netto)', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['totals']['expense_net'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Vorsteuer aus Eingangsbelegen', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['totals']['expense_vat'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Ausgaben (brutto)', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['totals']['expense_gross'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Davon Betriebsausgaben / AfA im Zeitraum', 'wp-small-business'); ?></th><td><?php echo esc_html($this->format_euer_amount($data['expenses']['totals']['depreciation_expense'])); ?></td></tr>
						<tr><th><?php echo esc_html__('Nettodifferenz Einnahmen minus Ausgaben', 'wp-small-business'); ?></th><td><strong><?php echo esc_html($this->format_euer_amount($data['totals']['net_difference'])); ?></strong></td></tr>
						<tr><th><?php echo esc_html__('Bruttodifferenz Einnahmen minus Ausgaben', 'wp-small-business'); ?></th><td><strong><?php echo esc_html($this->format_euer_amount($data['totals']['gross_difference'])); ?></strong></td></tr>
					</tbody>
				</table>

				<?php if (!empty($data['data_gaps'])) : ?>
					<h2><?php echo esc_html__('Datenlücken und Einschränkungen', 'wp-small-business'); ?></h2>
					<ul>
						<?php foreach ($data['data_gaps'] as $gap) : ?>
							<li><?php echo esc_html($gap); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<h2><?php echo esc_html__('Einnahmen nach Konten', 'wp-small-business'); ?></h2>
				<?php $this->render_euer_account_groups($data['sales']['account_groups'], 'income'); ?>

				<h2><?php echo esc_html__('Ausgaben nach Konten', 'wp-small-business'); ?></h2>
				<?php $this->render_euer_account_groups($data['expenses']['account_groups'], 'expense'); ?>

				<h2><?php echo esc_html__('Rückerstattungen im Zeitraum', 'wp-small-business'); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php echo esc_html__('Erstattungsdatum', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Ursprungsbestellung', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Beleg / Bezeichnung', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Einnahmenkonto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('USt-Satz', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('USt', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if (empty($data['sales']['refund_rows'])) : ?>
							<tr><td colspan="8"><?php echo esc_html__('Keine Rückerstattungen im Zeitraum gefunden.', 'wp-small-business'); ?></td></tr>
						<?php else : ?>
							<?php foreach ($data['sales']['refund_rows'] as $refund) : ?>
								<tr>
									<td><?php echo esc_html($refund['date']); ?></td>
									<td><?php echo esc_html($refund['parent_number']); ?></td>
									<td><?php echo esc_html($refund['document_number'] . ' – ' . $refund['description']); ?></td>
									<td><?php echo esc_html($refund['account_label']); ?></td>
									<td><?php echo esc_html($this->format_euer_amount(-$refund['net'])); ?></td>
									<td><?php echo esc_html($this->format_euer_vat_rate($refund['vat_rate_label'])); ?></td>
									<td><?php echo esc_html($this->format_euer_amount(-$refund['vat'])); ?></td>
									<td><?php echo esc_html($this->format_euer_amount(-$refund['gross'])); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<h2><?php echo esc_html__('Verkäufe im Zeitraum', 'wp-small-business'); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php echo esc_html__('Zahlungsdatum', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Beleg / Bezeichnung', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Einnahmenkonto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('USt-Satz', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('USt', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Bilanzierung', 'wp-small-business'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if (empty($data['sales']['rows'])) : ?>
							<tr><td colspan="9"><?php echo esc_html__('Keine Verkäufe im Zeitraum gefunden.', 'wp-small-business'); ?></td></tr>
						<?php else : ?>
							<?php foreach ($data['sales']['rows'] as $row) : ?>
								<?php
								$status_key   = (string) $row['status'];
								$status_label = function_exists('wc_get_order_status_name')
									? wc_get_order_status_name($status_key)
									: $status_key;
								?>
								<tr>
									<td><?php echo esc_html($row['date']); ?></td>
									<td><?php echo esc_html($row['document_number'] . ' – ' . $row['description']); ?></td>
									<td><?php echo esc_html((string) $status_label); ?></td>
									<td><?php echo esc_html($row['account_label']); ?></td>
									<td><?php echo esc_html($this->format_euer_amount($row['net'])); ?></td>
									<td><?php echo esc_html($this->format_euer_vat_rate($row['vat_rate_label'])); ?></td>
									<td><?php echo esc_html($this->format_euer_amount($row['vat'])); ?></td>
									<td><?php echo esc_html($this->format_euer_amount($row['gross'])); ?></td>
									<td>
										<?php
										if (!$row['is_relevant']) {
											echo esc_html__('Nicht berücksichtigt', 'wp-small-business');
										} else {
											echo esc_html__('Berücksichtigt', 'wp-small-business');
										}
										?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<h2><?php echo esc_html__('Eingangsrechnungen/Ausgaben im Zeitraum', 'wp-small-business'); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php echo esc_html__('Datum', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Zahlungsdatum', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Interne Nr.', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Externe Nr.', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Steuersatz', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Vorsteuer', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if (empty($data['expenses']['rows'])) : ?>
							<tr><td colspan="11"><?php echo esc_html__('Keine Eingangsbelege im Zeitraum gefunden.', 'wp-small-business'); ?></td></tr>
						<?php else : ?>
							<?php foreach ($data['expenses']['rows'] as $row) : ?>
								<tr>
									<td><?php echo esc_html($row['date']); ?></td>
									<td><?php echo esc_html($row['payment_date'] !== '' ? $row['payment_date'] : __('Nicht erfasst', 'wp-small-business')); ?></td>
									<td><code><?php echo esc_html($row['internal_number']); ?></code></td>
									<td><?php echo esc_html($row['external_number']); ?></td>
									<td><?php echo esc_html($row['account_label']); ?></td>
									<td><?php echo esc_html($row['description']); ?></td>
									<td><?php echo esc_html($this->format_euer_amount($row['net'])); ?></td>
									<td><?php echo esc_html($this->format_euer_vat_rate($row['vat_rate_label'])); ?></td>
									<td><?php echo esc_html($this->format_euer_amount($row['vat'])); ?></td>
									<td><?php echo esc_html($this->format_euer_amount($row['gross'])); ?></td>
									<td><?php echo esc_html($row['status'] === 'paid' ? __('Bezahlt', 'wp-small-business') : __('Noch nicht bezahlt', 'wp-small-business')); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<h2><?php echo esc_html__('Betriebsausgaben / AfA aus Monatsplänen', 'wp-small-business'); ?></h2>
				<p><strong><?php echo esc_html__('Summe im Zeitraum:', 'wp-small-business'); ?></strong> <?php echo esc_html($this->format_euer_amount($data['expenses']['totals']['depreciation_expense'])); ?></p>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php echo esc_html__('Monat', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Quellbeleg', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Beschreibung', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('Planmonat', 'wp-small-business'); ?></th>
							<th><?php echo esc_html__('AfA', 'wp-small-business'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if (empty($data['expenses']['depreciation_rows'])) : ?>
							<tr><td colspan="6"><?php echo esc_html__('Keine Abschreibungsbeträge im Zeitraum.', 'wp-small-business'); ?></td></tr>
						<?php else : ?>
							<?php foreach ($data['expenses']['depreciation_cases'] as $case) : ?>
								<?php foreach ($case['months'] as $month) : ?>
									<tr>
										<td><?php echo esc_html(substr((string) $month['date'], 0, 7)); ?></td>
										<td><code><?php echo esc_html($case['internal_number']); ?></code><?php if ($case['external_number'] !== '') : ?> / <?php echo esc_html($case['external_number']); ?><?php endif; ?></td>
										<td><?php echo esc_html($case['account_label']); ?></td>
										<td><?php echo esc_html($case['description']); ?></td>
										<td><?php echo esc_html($month['period'] . '/' . $case['useful_life_months']); ?></td>
										<td><?php echo esc_html($this->format_euer_amount($month['gross'])); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<p class="description">
					<?php echo esc_html__('Hinweis: Abschreibungen werden ausschließlich mit den gespeicherten Monatsplanbeträgen ausgewiesen, deren Abschreibungsmonat den gewählten Zeitraum berührt. Es erfolgt keine anteilige Berechnung angebrochener Monate.', 'wp-small-business'); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_euer_account_groups($groups, $type) {
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php echo esc_html__('Konto', 'wp-small-business'); ?></th>
					<th><?php echo esc_html__('Netto', 'wp-small-business'); ?></th>
					<th><?php echo esc_html($type === 'income' ? __('USt', 'wp-small-business') : __('Vorsteuer', 'wp-small-business')); ?></th>
					<th><?php echo esc_html__('Brutto', 'wp-small-business'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($groups)) : ?>
					<tr><td colspan="4"><?php echo esc_html__('Keine Kontensummen vorhanden.', 'wp-small-business'); ?></td></tr>
				<?php else : ?>
					<?php foreach ($groups as $group) : ?>
						<tr>
							<td><?php echo esc_html($group['account_label']); ?></td>
							<td><?php echo esc_html($this->format_euer_amount($group['net'])); ?></td>
							<td><?php echo esc_html($this->format_euer_amount($group['vat'])); ?></td>
							<td><?php echo esc_html($this->format_euer_amount($group['gross'])); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	private function format_euer_amount($amount) {
		return number_format_i18n((float) $amount, 2) . ' €';
	}

	private function build_euer_pdf_html($data) {
		$invoice_settings = $this->get_invoice_settings();
		$profile = $this->get_woocommerce_store_profile();
		$company_name = isset($invoice_settings['company_name']) ? trim((string) $invoice_settings['company_name']) : '';
		if ($company_name === '') {
			$company_name = isset($profile['name']) ? (string) $profile['name'] : get_bloginfo('name');
		}
		$company_lines = isset($profile['lines_text']) ? (string) $profile['lines_text'] : '';
		$created = wp_date(get_option('date_format') . ' ' . get_option('time_format'));

		$html = '<!doctype html><html><head><meta charset="utf-8"><style>
			body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #222; }
			h1 { font-size: 18pt; margin-bottom: 4mm; }
			h2 { font-size: 12pt; margin-top: 8mm; margin-bottom: 3mm; }
			.disclaimer { border: 1px solid #777; padding: 3mm; background: #f3f3f3; }
			.meta, .totals { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
			.meta td { padding: 1.5mm 2mm; vertical-align: top; }
			.totals th, .totals td { border: 1px solid #bbb; padding: 1.8mm; text-align: right; }
			.totals th { background: #eee; }
			.totals th:first-child, .totals td:first-child { text-align: left; }
			table.groups { width: 100%; border-collapse: collapse; }
			table.groups th, table.groups td { border: 1px solid #bbb; padding: 1.5mm; text-align: right; }
			table.groups th { background: #eee; }
			table.groups th:first-child, table.groups td:first-child { text-align: left; }
			table.details { width: 100%; border-collapse: collapse; font-size: 7.5pt; }
			table.details th, table.details td { border: 1px solid #bbb; padding: 1mm; vertical-align: top; }
			table.details th { background: #eee; text-align: left; }
			table.details td.amount { text-align: right; white-space: nowrap; }
			.gap { color: #8a1f11; }
		</style></head><body>';

		$html .= '<h1>Einnahmen-Ausgaben-Auswertung</h1>';
		$html .= '<table class="meta"><tr>';
		$html .= '<td><strong>' . esc_html($company_name) . '</strong><br>' . nl2br(esc_html($company_lines)) . '</td>';
		$html .= '<td><strong>Zeitraum:</strong> ' . esc_html($data['start_date']) . ' bis ' . esc_html($data['end_date']) . '<br><strong>Erstellt:</strong> ' . esc_html($created) . '</td>';
		$html .= '</tr></table>';
		$html .= '<p class="disclaimer"><strong>Interne Auswertung / Vorbereitungshilfe.</strong> Keine amtliche Anlage EÜR, keine Steuerberatung und keine ELSTER-Übermittlung. Keine festen steuerlichen EÜR-Zeilenzuordnungen.</p>';

		$html .= '<h2>Gesamtsummen</h2><table class="totals">';
		$summary_rows = array(
			__('Einnahmen netto', 'wp-small-business') => $data['totals']['income_net'],
			__('Umsatzsteuer aus Verkäufen', 'wp-small-business') => $data['totals']['income_vat'],
			__('Einnahmen brutto', 'wp-small-business') => $data['totals']['income_gross'],
			__('Ausgaben netto', 'wp-small-business') => $data['totals']['expense_net'],
			__('Vorsteuer aus Eingangsbelegen', 'wp-small-business') => $data['totals']['expense_vat'],
			__('Ausgaben brutto', 'wp-small-business') => $data['totals']['expense_gross'],
			__('Davon Betriebsausgaben / AfA', 'wp-small-business') => $data['expenses']['totals']['depreciation_expense'],
			__('Nettodifferenz', 'wp-small-business') => $data['totals']['net_difference'],
			__('Bruttodifferenz', 'wp-small-business') => $data['totals']['gross_difference'],
		);
		foreach ($summary_rows as $label => $amount) {
			$html .= '<tr><th>' . esc_html($label) . '</th><td>' . esc_html($this->format_euer_amount($amount)) . '</td></tr>';
		}
		$html .= '</table>';

		$html .= $this->build_euer_pdf_group_html(__('Einnahmen nach Konten', 'wp-small-business'), $data['sales']['account_groups'], true);
		$html .= $this->build_euer_pdf_group_html(__('Ausgaben nach Konten', 'wp-small-business'), $data['expenses']['account_groups'], false);

		$html .= '<h2>Vorgänge: Verkäufe und Zahlungseingänge</h2>';
		$html .= '<table class="details"><tr><th>Zahlungsdatum</th><th>Belegnummer</th><th>Bezeichnung</th><th>Konto</th><th>Netto</th><th>USt-Satz</th><th>USt</th><th>Brutto</th><th>Status</th></tr>';
		if (empty($data['sales']['rows'])) {
			$html .= '<tr><td colspan="9">Keine Verkäufe im Zeitraum.</td></tr>';
		} else {
			foreach ($data['sales']['rows'] as $row) {
				$html .= '<tr><td>' . esc_html($row['date']) . '</td>';
				$html .= '<td>' . esc_html($row['document_number']) . '</td>';
				$html .= '<td>' . esc_html($row['description']) . '</td>';
				$html .= '<td>' . esc_html($row['account_label']) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount($row['net'])) . '</td>';
				$html .= '<td>' . esc_html($this->format_euer_vat_rate($row['vat_rate_label'])) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount($row['vat'])) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount($row['gross'])) . '</td>';
				$html .= '<td>' . esc_html($row['is_relevant'] ? 'Berücksichtigt' : 'Nicht berücksichtigt') . '</td></tr>';
			}
		}
		$html .= '</table>';

		$html .= '<h2>Vorgänge: Eingangsrechnungen und Ausgaben</h2>';
		$html .= '<table class="details"><tr><th>Belegdatum</th><th>Zahlungsdatum</th><th>Interne / externe Nr.</th><th>Bezeichnung</th><th>Konto</th><th>Netto</th><th>Steuersatz</th><th>Vorsteuer</th><th>Brutto</th></tr>';
		if (empty($data['expenses']['rows'])) {
			$html .= '<tr><td colspan="9">Keine Eingangsrechnungen/Ausgaben im Zeitraum.</td></tr>';
		} else {
			foreach ($data['expenses']['rows'] as $row) {
				$document_number = (string) $row['internal_number'];
				if ((string) $row['external_number'] !== '') {
					$document_number .= ' / ' . (string) $row['external_number'];
				}
				$payment_date = (string) $row['payment_date'];
				$payment_label = $payment_date !== '' ? $payment_date : __('Nicht erfasst', 'wp-small-business');
				$html .= '<tr><td>' . esc_html($row['date']) . '</td><td>' . esc_html($payment_label) . '</td>';
				$html .= '<td>' . esc_html($document_number) . '</td><td>' . esc_html($row['description']) . '</td>';
				$html .= '<td>' . esc_html($row['account_label']) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount($row['net'])) . '</td>';
				$html .= '<td>' . esc_html($this->format_euer_vat_rate($row['vat_rate_label'])) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount($row['vat'])) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount($row['gross'])) . '</td></tr>';
			}
		}
		$html .= '</table>';

		$html .= '<h2>Betriebsausgaben / AfA aus Monatsplänen</h2>';
		$html .= '<p><strong>Summe im Zeitraum:</strong> ' . esc_html($this->format_euer_amount($data['expenses']['totals']['depreciation_expense'])) . '</p>';
		$html .= '<table class="groups"><tr><th>Monat</th><th>Quellbeleg</th><th>Konto</th><th>Beschreibung</th><th>Planmonat</th><th>AfA</th></tr>';
		if (empty($data['expenses']['depreciation_rows'])) {
			$html .= '<tr><td colspan="6">Keine Abschreibungsbeträge im Zeitraum.</td></tr>';
		} else {
			foreach ($data['expenses']['depreciation_cases'] as $case) {
				foreach ($case['months'] as $month) {
					$source = (string) $case['internal_number'];
					if ($case['external_number'] !== '') {
						$source .= ' / ' . (string) $case['external_number'];
					}
					$html .= '<tr><td>' . esc_html(substr((string) $month['date'], 0, 7)) . '</td>';
					$html .= '<td>' . esc_html($source) . '</td><td>' . esc_html($case['account_label']) . '</td>';
					$html .= '<td>' . esc_html($case['description']) . '</td>';
					$html .= '<td>' . esc_html($month['period'] . '/' . $case['useful_life_months']) . '</td>';
					$html .= '<td>' . esc_html($this->format_euer_amount($month['gross'])) . '</td></tr>';
				}
			}
		}
		$html .= '</table>';

		$html .= '<h2>Rückerstattungen</h2>';
		$html .= '<table class="details"><tr><th>Erstattungsdatum</th><th>Belegnummer</th><th>Bezeichnung</th><th>Konto</th><th>Netto</th><th>USt-Satz</th><th>USt</th><th>Brutto</th></tr>';
		if (empty($data['sales']['refund_rows'])) {
			$html .= '<tr><td colspan="8">Keine Rückerstattungen im Zeitraum.</td></tr>';
		} else {
			foreach ($data['sales']['refund_rows'] as $refund) {
				$html .= '<tr><td>' . esc_html($refund['date']) . '</td><td>' . esc_html($refund['document_number']) . '</td>';
				$html .= '<td>' . esc_html($refund['description']) . '</td><td>' . esc_html($refund['account_label']) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount(-$refund['net'])) . '</td>';
				$html .= '<td>' . esc_html($this->format_euer_vat_rate($refund['vat_rate_label'])) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount(-$refund['vat'])) . '</td>';
				$html .= '<td class="amount">' . esc_html($this->format_euer_amount(-$refund['gross'])) . '</td></tr>';
			}
		}
		$html .= '</table>';

		$html .= '<h2>Berechnungsgrundlagen und Datenlücken</h2><ul>';
		$html .= '<li>Einnahmen werden nur für Bestellungen mit verifiziertem WooCommerce-Zahlungsdatum (date_paid) innerhalb des Zeitraums gezählt.</li>';
		$html .= '<li>Rückerstattungen werden separat nach ihrem Erstattungsdatum abgezogen; keine Doppelzählung über Zahlungs- und Erstattungszeiträume.</li>';
		$html .= '<li>Verkäufe werden anhand der konfigurierten WooCommerce-Status gefiltert. Korrekturen werden ausschließlich über vorhandene Erstattungen abgezogen; ein Statuswechsel allein ändert keinen Betrag.</li>';
		$html .= '<li>Eingangsrechnungen/Ausgaben werden nach Belegdatum einbezogen. Unbezahlte Eingangsbelege werden nicht zusätzlich als Cashflow bereinigt.</li>';
		$html .= '<li>Rabatte, Versandkosten und Gebühren werden nur in den vorhandenen WooCommerce-Brutto-/Steuerwerten berücksichtigt und nicht separat steuerlich neu klassifiziert.</li>';
		$html .= '<li>Abschreibungen werden ausschließlich als gespeicherte Monatsplanbeträge übernommen, deren Abschreibungsmonat den Zeitraum berührt; ohne anteilige Monatsberechnung oder eigene AfA-Berechnung im PDF.</li>';
		$html .= '<li>Amtliche EÜR-Zeilenzuordnungen, Steuerberatung und steuerliche Prüfkonformität sind nicht enthalten.</li>';
		foreach ($data['data_gaps'] as $gap) {
			$html .= '<li class="gap">' . esc_html($gap) . '</li>';
		}
		if (empty($data['data_gaps'])) {
			$html .= '<li>Keine Plugin-seitig erkannten Datenlücken für diesen Zeitraum.</li>';
		}
		$html .= '</ul>';

		$html .= '</body></html>';
		return $html;
	}

	private function build_euer_pdf_group_html($title, $groups, $income) {
		$html = '<h2>' . esc_html($title) . '</h2>';
		$html .= '<table class="groups"><tr><th>Konto</th><th>Netto</th><th>' . ($income ? 'Umsatzsteuer' : 'Vorsteuer') . '</th><th>Brutto</th></tr>';
		if (empty($groups)) {
			$html .= '<tr><td colspan="4">Keine Kontensummen vorhanden.</td></tr>';
		} else {
			foreach ($groups as $group) {
				$html .= '<tr><td>' . esc_html($group['account_label']) . '</td>';
				$html .= '<td>' . esc_html($this->format_euer_amount($group['net'])) . '</td>';
				$html .= '<td>' . esc_html($this->format_euer_amount($group['vat'])) . '</td>';
				$html .= '<td>' . esc_html($this->format_euer_amount($group['gross'])) . '</td></tr>';
			}
		}
		$html .= '</table>';
		return $html;
	}

	private function format_euer_vat_rate($rate) {
		$rate = trim((string) $rate);
		if ($rate === '') {
			return __('Nicht ermittelbar', 'wp-small-business');
		}
		$formatted = array();
		foreach (explode('|', $rate) as $single_rate) {
			$single_rate = str_replace(',', '.', trim($single_rate));
			if ($single_rate !== '' && is_numeric($single_rate)) {
				$formatted[] = number_format_i18n((float) $single_rate, 2) . ' %';
			}
		}
		if (empty($formatted)) {
			return __('Nicht ermittelbar', 'wp-small-business');
		}
		return implode(', ', $formatted);
	}
}
