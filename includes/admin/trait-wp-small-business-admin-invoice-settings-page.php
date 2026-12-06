<?php
/**
 * Invoice settings page rendering for WP Small Business admin.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Invoice_Settings_Page_Trait {
	/**
	 * Renders invoice settings with tabs and live preview.
	 */
	public function render_invoice_settings_page($embedded = false, $tab_override = '') {
		$invoice_settings   = $this->get_invoice_settings();
		$numbering_settings = $this->get_invoice_numbering_settings();
		$counter_activated  = $this->is_invoice_counter_activated() || $this->is_credit_note_counter_activated();
		$templates          = $this->list_invoice_templates();
		$tab_query_key      = $embedded ? 'pdf_tab' : 'tab';
		$tab                = $tab_override !== '' ? sanitize_key($tab_override) : (isset($_GET[$tab_query_key]) ? sanitize_key(wp_unslash($_GET[$tab_query_key])) : 'settings');
		$selected_template  = isset($_GET['template']) ? sanitize_key(wp_unslash($_GET['template'])) : $invoice_settings['active_template'];
		$base_args          = $embedded
			? array('page' => 'wp-small-business-settings', 'settings_tab' => 'pdf')
			: array('page' => 'wp-small-business-pdf-settings');

		if (!isset($templates[$selected_template])) {
			$selected_template = $invoice_settings['active_template'];
		}
		if (!isset($templates[$selected_template])) {
			$keys = array_keys($templates);
			$selected_template = isset($keys[0]) ? $keys[0] : 'default';
		}

		$current_editor_template = isset($templates[$selected_template]) ? $templates[$selected_template] : array(
			'id'      => 'default',
			'name'    => __('Standard A4', 'wp-small-business'),
			'content' => $this->get_default_invoice_template_markup(),
			'source'  => 'runtime',
			'path'    => '',
		);
		$credit_numbering_settings = $numbering_settings;
		$credit_numbering_settings['sequence_padding'] = $numbering_settings['credit_note_sequence_padding'];

		?>
		<?php if (!$embedded) : ?>
			<div class="wrap">
		<?php endif; ?>
			<h2><?php echo esc_html($tab === 'numbering' ? __('Nummernkreise', 'wp-small-business') : __('PDF-Rechnung', 'wp-small-business')); ?></h2>
			<p><?php echo esc_html($tab === 'numbering' ? __('Konfiguration der Rechnungs- und Stornonummernkreise.', 'wp-small-business') : __('Konfiguration der Rechnungsvorlagen und Live-Vorschau.', 'wp-small-business')); ?></p>
			<?php $this->render_settings_saved_notice($tab); ?>
			<?php settings_errors($this->invoice_numbering_option_key); ?>

			<?php $this->render_template_tab_notices(); ?>

			<?php if ($tab !== 'numbering') : ?>
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url(add_query_arg(array_merge($base_args, array($tab_query_key => 'settings')), admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Einstellungen', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url(add_query_arg(array_merge($base_args, array($tab_query_key => 'templates')), admin_url('admin.php'))); ?>" class="nav-tab <?php echo $tab === 'templates' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Templates', 'wp-small-business'); ?></a>
			</nav>
			<?php endif; ?>

			<div class="wp-small-business-invoice-settings-layout">
				<div class="wp-small-business-invoice-settings-form-column">
					<?php if ($tab === 'templates') : ?>
						<form method="post" action="<?php echo esc_url(add_query_arg(array_merge($base_args, array($tab_query_key => 'templates')), admin_url('admin.php'))); ?>" id="wp-small-business-invoice-template-form">
							<?php wp_nonce_field('wp_small_business_template_action', 'wp_small_business_template_nonce'); ?>
							<input type="hidden" name="wp_small_business_template_action" value="save_template">
							<input type="hidden" name="template_id" id="wp-small-business-template-id" value="<?php echo esc_attr($current_editor_template['id']); ?>">

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-template-editor-select"><?php echo esc_html__('Template auswählen', 'wp-small-business'); ?></label></th>
									<td>
										<select id="wp-small-business-template-editor-select" data-base-url="<?php echo esc_url(add_query_arg(array_merge($base_args, array($tab_query_key => 'templates')), admin_url('admin.php'))); ?>">
											<?php foreach ($templates as $template_id => $template) : ?>
												<option value="<?php echo esc_attr($template_id); ?>" <?php selected($selected_template, $template_id); ?>><?php echo esc_html($template['name']); ?></option>
											<?php endforeach; ?>
										</select>
										<p class="description"><?php echo esc_html__('Templates liegen textbasiert als .html Dateien im Plugin- oder Upload-Ordner.', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-template-name"><?php echo esc_html__('Template-Name', 'wp-small-business'); ?></label></th>
									<td><input type="text" id="wp-small-business-template-name" class="regular-text" name="template_name" value="<?php echo esc_attr($current_editor_template['name']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-template-content"><?php echo esc_html__('Template-Inhalt (HTML)', 'wp-small-business'); ?></label></th>
									<td>
										<textarea id="wp-small-business-template-content" class="large-text code wp-small-business-preview-field" name="template_content" rows="20"><?php echo esc_textarea($current_editor_template['content']); ?></textarea>
										<details class="wp-small-business-template-placeholders" style="max-width: 760px; margin-top: 10px;">
											<summary><?php echo esc_html__('Verfügbare Template-Platzhalter anzeigen', 'wp-small-business'); ?></summary>
										<table class="widefat striped" style="margin-top: 10px;">
											<thead>
												<tr>
													<th scope="col" style="padding-left: 20px;"><?php echo esc_html__('Platzhalter', 'wp-small-business'); ?></th>
													<th scope="col" style="padding-left: 20px;"><?php echo esc_html__('Bedeutung', 'wp-small-business'); ?></th>
												</tr>
											</thead>
											<tbody>
												<tr>
													<td><code>{{company_name}}</code></td>
													<td><?php echo esc_html__('Name des Unternehmens', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{{company_lines_html}}}</code></td>
													<td><?php echo esc_html__('Firmenadressblock (mit Zeilenumbrüchen)', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{bank_account_name}}</code></td>
													<td><?php echo esc_html__('Kontoinhaber', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{bank_name}}</code></td>
													<td><?php echo esc_html__('Bankname', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{iban}}</code></td>
													<td><?php echo esc_html__('IBAN', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{bic}}</code></td>
													<td><?php echo esc_html__('BIC', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{account_number}}</code></td>
													<td><?php echo esc_html__('Kontonummer', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{sort_code}}</code></td>
													<td><?php echo esc_html__('Bankleitzahl / Sort Code', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{logo_url}}</code></td>
													<td><?php echo esc_html__('URL des Firmenlogos', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{logo_width}}</code> / <code>{{logo_height}}</code></td>
													<td><?php echo esc_html__('Maximale Breite und Höhe des Logos in Pixeln', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{#has_logo}}...{{/has_logo}}</code></td>
													<td><?php echo esc_html__('Inhalt nur anzeigen, wenn ein Logo hinterlegt ist', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{invoice_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Rechnung“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{invoice_number}}</code></td>
													<td><?php echo esc_html__('Rechnungsnummer', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{date_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Datum“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{date}}</code></td>
													<td><?php echo esc_html__('Rechnungsdatum', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{bill_to_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Rechnung an“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{customer_name}}</code></td>
													<td><?php echo esc_html__('Name des Rechnungsempfängers', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{{customer_lines_html}}}</code></td>
													<td><?php echo esc_html__('Rechnungsadresse des Empfängers (mit Zeilenumbrüchen)', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{{header_text_html}}}</code></td>
													<td><?php echo esc_html__('Kopftext oberhalb der Tabelle (HTML-formatiert)', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{item_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Position“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{qty_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Menge“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{unit_price_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Einzelpreis“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{total_label}}</code></td>
													<td><?php echo esc_html__('Bezeichnung „Gesamt“', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{#items}}...{{/items}}</code></td>
													<td><?php echo esc_html__('Schleife über Rechnungspositionen', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{name}}</code></td>
													<td><?php echo esc_html__('Produktname innerhalb der Positionsschleife', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{qty}}</code></td>
													<td><?php echo esc_html__('Menge innerhalb der Positionsschleife', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{unit_price}}</code></td>
													<td><?php echo esc_html__('Einzelpreis innerhalb der Positionsschleife', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{total}}</code></td>
													<td><?php echo esc_html__('Positionssumme innerhalb der Positionsschleife', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{shipping_label}}</code></td>
													<td><?php echo esc_html__('Beschriftung der Versandkostenposition in der Rechnungstabelle.', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{shipping_total}}</code></td>
													<td><?php echo esc_html__('Versandbetrag; innerhalb von {{#shipping_total}}...{{/shipping_total}} nur bei Versandkosten größer als null ausgegeben.', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{grand_total}}</code></td>
													<td><?php echo esc_html__('Gesamtsumme der Rechnung (inklusive Versandkosten)', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{{footer_text_html}}}</code></td>
													<td><?php echo esc_html__('Fußtext unterhalb der Tabelle (HTML-formatiert)', 'wp-small-business'); ?></td>
												</tr>
												<tr>
													<td><code>{{preview_source_hint}}</code></td>
													<td><?php echo esc_html__('Hinweis zur Datenquelle der Vorschau', 'wp-small-business'); ?></td>
												</tr>
											</tbody>
										</table>
										</details>
									</td>
								</tr>
							</table>

							<?php submit_button(__('Template speichern', 'wp-small-business')); ?>
						</form>

						<hr>

						<form method="post" action="<?php echo esc_url(add_query_arg(array_merge($base_args, array($tab_query_key => 'templates')), admin_url('admin.php'))); ?>">
							<?php wp_nonce_field('wp_small_business_template_action', 'wp_small_business_template_nonce'); ?>
							<input type="hidden" name="wp_small_business_template_action" value="create_template">

							<h2><?php echo esc_html__('Neues Template erstellen', 'wp-small-business'); ?></h2>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-new-template-name"><?php echo esc_html__('Name', 'wp-small-business'); ?></label></th>
									<td><input type="text" id="wp-small-business-new-template-name" class="regular-text" name="new_template_name" required></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-new-template-slug"><?php echo esc_html__('Dateiname / Slug', 'wp-small-business'); ?></label></th>
									<td><input type="text" id="wp-small-business-new-template-slug" class="regular-text" name="new_template_slug" placeholder="mein-template" required></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-new-template-source"><?php echo esc_html__('Basis-Template', 'wp-small-business'); ?></label></th>
									<td>
										<select id="wp-small-business-new-template-source" name="new_template_source">
											<?php foreach ($templates as $template_id => $template) : ?>
												<option value="<?php echo esc_attr($template_id); ?>"><?php echo esc_html($template['name']); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							</table>

							<?php submit_button(__('Template anlegen', 'wp-small-business'), 'secondary'); ?>
						</form>
					<?php elseif ($tab === 'numbering') : ?>
						<form method="post" action="options.php" id="wp-small-business-numbering-form">
							<?php settings_fields('wp_small_business_invoice_numbering_group'); ?>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-number-format"><?php echo esc_html__('Rechnungsnummern-Format', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" class="regular-text wp-small-business-preview-field" id="wp-small-business-number-format" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[number_format]" value="<?php echo esc_attr($numbering_settings['number_format']); ?>">
										<p class="description"><?php echo esc_html__('Platzhalter: {DATE}, {YYYY}, {YY}, {MM}, {DD}, {SEQ}', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-credit-note-number-format"><?php echo esc_html__('Stornonummern-Format', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" class="regular-text wp-small-business-preview-field" id="wp-small-business-credit-note-number-format" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[credit_note_number_format]" value="<?php echo esc_attr($numbering_settings['credit_note_number_format']); ?>">
										<p class="description"><?php echo esc_html__('Platzhalter: {DATE}, {YYYY}, {YY}, {MM}, {DD}, {SEQ}. Standard: ST{YYYY}-{SEQ}', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-number-date-format"><?php echo esc_html__('Datumsformat für {DATE} / {{date}}', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" class="regular-text wp-small-business-preview-field" id="wp-small-business-number-date-format" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[date_format]" value="<?php echo esc_attr($numbering_settings['date_format']); ?>">
										<p class="description"><?php echo esc_html__('Gilt für {DATE} in Nummern sowie {{date}} in Rechnungs- und Stornobeleg-PDFs. Verwendet WordPress/PHP Datumsformat, z. B. Ymd oder d.m.Y.', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-number-sequence-padding"><?php echo esc_html__('Stellen für laufende Nummer ({SEQ})', 'wp-small-business'); ?></label></th>
									<td><input type="number" min="1" max="12" step="1" class="small-text wp-small-business-preview-field" id="wp-small-business-number-sequence-padding" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[sequence_padding]" value="<?php echo esc_attr($numbering_settings['sequence_padding']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-credit-note-sequence-padding"><?php echo esc_html__('Stellen für laufende Stornonummer ({SEQ})', 'wp-small-business'); ?></label></th>
									<td><input type="number" min="1" max="12" step="1" class="small-text wp-small-business-preview-field" id="wp-small-business-credit-note-sequence-padding" name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[credit_note_sequence_padding]" value="<?php echo esc_attr($numbering_settings['credit_note_sequence_padding']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-counter-start-value"><?php echo esc_html__('Startwert laufende Nummer', 'wp-small-business'); ?></label></th>
									<td>
										<input
											type="number"
											min="1"
											step="1"
											class="small-text wp-small-business-preview-field"
											id="wp-small-business-counter-start-value"
											name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[counter_start_value]"
											value="<?php echo esc_attr($numbering_settings['counter_start_value']); ?>"
											<?php disabled($counter_activated, true); ?>
										>
										<p class="description">
											<?php echo esc_html__('Dieser Wert ist die erste zu vergebende laufende Nummer (Standard: 1).', 'wp-small-business'); ?>
										</p>
										<?php if ($counter_activated) : ?>
											<p class="description"><strong><?php echo esc_html__('Der Startwert ist bereits aktiviert und schreibgeschützt.', 'wp-small-business'); ?></strong></p>
										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php echo esc_html__('Jahreswechsel', 'wp-small-business'); ?></th>
									<td>
										<label for="wp-small-business-reset-yearly">
											<input
												type="checkbox"
												id="wp-small-business-reset-yearly"
												name="<?php echo esc_attr($this->invoice_numbering_option_key); ?>[reset_yearly]"
												value="1"
												<?php checked($numbering_settings['reset_yearly'], '1'); ?>
											>
											<?php echo esc_html__('Zählerstand zum Jahreswechsel auf den ursprünglichen Startwert zurücksetzen', 'wp-small-business'); ?>
										</label>
										<p class="description">
											<?php echo esc_html__('Maßgeblich ist die WordPress-Zeitzone (Einstellungen > Allgemein). Für eindeutige Nummern muss das Format eine Jahreskennzeichnung enthalten.', 'wp-small-business'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php echo esc_html__('Beispielvorschau Rechnung', 'wp-small-business'); ?></th>
									<td><code id="wp-small-business-numbering-sample" data-sequence="<?php echo esc_attr(max(1, (int) $numbering_settings['counter_start_value'])); ?>"><?php echo esc_html($this->generate_invoice_number($numbering_settings, max(1, (int) $numbering_settings['counter_start_value']))); ?></code></td>
								</tr>
								<tr>
									<th scope="row"><?php echo esc_html__('Beispielvorschau Storno', 'wp-small-business'); ?></th>
									<td><code id="wp-small-business-numbering-sample" data-sequence="1"><?php echo esc_html(WP_Small_Business_Number_Format::format($credit_numbering_settings, 'credit_note_number_format', 1, time(), 'ST{YYYY}-{SEQ}')); ?></code></td>
								</tr>
							</table>

							<?php submit_button(__('Nummernkreise speichern', 'wp-small-business')); ?>
						</form>
					<?php else : ?>
						<form method="post" action="options.php" id="wp-small-business-invoice-settings-form">
							<?php settings_fields('wp_small_business_invoice_settings_group'); ?>

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="wp-small-business-active-template"><?php echo esc_html__('Aktive Vorlage', 'wp-small-business'); ?></label></th>
									<td>
										<select name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[active_template]" id="wp-small-business-active-template" class="wp-small-business-preview-field">
											<?php foreach ($templates as $template_id => $template) : ?>
												<option value="<?php echo esc_attr($template_id); ?>" <?php selected($invoice_settings['active_template'], $template_id); ?>><?php echo esc_html($template['name']); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>

								<tr>
									<th scope="row"><label for="wp-small-business-invoice-title"><?php echo esc_html__('Dokumententitel für Rechnung', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" id="wp-small-business-invoice-title" class="regular-text wp-small-business-preview-field" name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[invoice_title]" value="<?php echo esc_attr($invoice_settings['invoice_title']); ?>">
										<p class="description"><?php echo esc_html__('Kann über den Filter „wp_small_business_invoice_title“ überschrieben werden.', 'wp-small-business'); ?></p>
									</td>
								</tr>
																<tr>
									<th scope="row"><?php echo esc_html__('E-Mail-Anhang für Rechnungen', 'wp-small-business'); ?></th>
									<td>
										<input type="hidden" name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[attach_invoice_to_processing_email]" value="0">
										<label for="wp-small-business-attach-invoice-to-processing-email">
											<input type="checkbox" id="wp-small-business-attach-invoice-to-processing-email" name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[attach_invoice_to_processing_email]" value="1" <?php checked((string) $invoice_settings['attach_invoice_to_processing_email'], '1'); ?>>
											<?php echo esc_html__('Rechnung automatisch an Bestellbestätigung anhängen', 'wp-small-business'); ?>
										</label>
										<p class="description"><?php echo esc_html__('Gilt für die WooCommerce-E-Mail „In Bearbeitung“ an den Kunden.', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-credit-note-title"><?php echo esc_html__('Dokumententitel für Storno', 'wp-small-business'); ?></label></th>
									<td>
										<input type="text" id="wp-small-business-credit-note-title" class="regular-text wp-small-business-preview-field" name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[credit_note_title]" value="<?php echo esc_attr($invoice_settings['credit_note_title']); ?>">
										<p class="description"><?php echo esc_html__('Kann über den Filter „wp_small_business_credit_note_title“ überschrieben werden.', 'wp-small-business'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php echo esc_html__('E-Mail-Anhang für Erstattung', 'wp-small-business'); ?></th>
									<td>
										<input type="hidden" name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[attach_credit_note_to_refund_email]" value="0">
										<label for="wp-small-business-attach-credit-note-to-refund-email">
											<input type="checkbox" id="wp-small-business-attach-credit-note-to-refund-email" name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[attach_credit_note_to_refund_email]" value="1" <?php checked((string) $invoice_settings['attach_credit_note_to_refund_email'], '1'); ?>>
											<?php echo esc_html__('Stornobeleg automatisch an Erstattungs-E-Mail anhängen', 'wp-small-business'); ?>
										</label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-logo-url"><?php echo esc_html__('Rechnungslogo', 'wp-small-business'); ?></label></th>
									<td>
										<input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[logo_url]" type="url" id="wp-small-business-logo-url" class="regular-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['logo_url']); ?>" readonly>
										<p>
											<button type="button" class="button" id="wp-small-business-select-logo"><?php echo esc_html__('Logo aus Medien wählen / hochladen', 'wp-small-business'); ?></button>
											<button type="button" class="button" id="wp-small-business-remove-logo"><?php echo esc_html__('Logo entfernen', 'wp-small-business'); ?></button>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-logo-width"><?php echo esc_html__('Logo-Breite (px)', 'wp-small-business'); ?></label></th>
									<td><input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[logo_width]" type="number" min="40" max="800" step="1" id="wp-small-business-logo-width" class="small-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['logo_width']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-logo-height"><?php echo esc_html__('Logo-Höhe (px)', 'wp-small-business'); ?></label></th>
									<td><input name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[logo_height]" type="number" min="20" max="400" step="1" id="wp-small-business-logo-height" class="small-text wp-small-business-preview-field" value="<?php echo esc_attr($invoice_settings['logo_height']); ?>"></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-header-text"><?php echo esc_html__('Kopftext', 'wp-small-business'); ?></label></th>
									<td><textarea name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[header_text]" id="wp-small-business-header-text" class="large-text wp-small-business-preview-field" rows="3"><?php echo esc_textarea($invoice_settings['header_text']); ?></textarea></td>
								</tr>
								<tr>
									<th scope="row"><label for="wp-small-business-footer-text"><?php echo esc_html__('Fußtext', 'wp-small-business'); ?></label></th>
									<td><textarea name="<?php echo esc_attr($this->invoice_settings_option_key); ?>[footer_text]" id="wp-small-business-footer-text" class="large-text wp-small-business-preview-field" rows="3"><?php echo esc_textarea($invoice_settings['footer_text']); ?></textarea></td>
								</tr>
							</table>

							<?php submit_button(__('Einstellungen speichern', 'wp-small-business')); ?>
							<?php
							$export_url = wp_nonce_url(
								admin_url('admin-post.php?action=wp_small_business_export_preview_pdf'),
								'wp_small_business_export_preview_pdf',
								'wp_small_business_export_preview_pdf_nonce'
							);
							?>
							<p>
								<a class="button button-secondary" href="<?php echo esc_url($export_url); ?>">
									<?php echo esc_html__('Vorschau-PDF exportieren', 'wp-small-business'); ?>
								</a>
							</p>
						</form>
					<?php endif; ?>
				</div>
				<div class="wp-small-business-invoice-settings-preview-column">
					<h2><?php echo esc_html__('Rechnungsvorschau', 'wp-small-business'); ?></h2>
					<iframe id="wp-small-business-invoice-preview-frame" title="<?php echo esc_attr__('PDF-Rechnungsvorschau', 'wp-small-business'); ?>"></iframe>
				</div>
			</div>
		<?php if (!$embedded) : ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders notices on template tab.
	 */
	private function render_template_tab_notices() {
		$notice = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
		if ($notice === '') {
			return;
		}

		$type = 'updated';
		$text = '';

		switch ($notice) {
			case 'saved':
				$text = __('Template gespeichert.', 'wp-small-business');
				break;
			case 'created':
				$text = __('Template erstellt.', 'wp-small-business');
				break;
			case 'create_exists':
				$type = 'error';
				$text = __('Template-Slug existiert bereits.', 'wp-small-business');
				break;
			case 'create_invalid':
				$type = 'error';
				$text = __('Bitte Name und gültigen Slug angeben.', 'wp-small-business');
				break;
			default:
				$type = 'error';
				$text = __('Template-Aktion konnte nicht abgeschlossen werden.', 'wp-small-business');
				break;
		}

		echo '<div class="notice notice-' . esc_attr($type === 'updated' ? 'success' : 'error') . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
	}

	/**
	 * Renders WordPress-style success notice after options.php save redirects.
	 *
	 * @param string $tab Active invoice settings tab.
	 */
	private function render_settings_saved_notice($tab) {
		if (!isset($_GET['settings-updated'])) {
			return;
		}

		$settings_updated = sanitize_text_field(wp_unslash($_GET['settings-updated']));
		if ($settings_updated !== '1' && strtolower($settings_updated) !== 'true') {
			return;
		}

		if ($tab !== 'settings' && $tab !== 'numbering') {
			return;
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Einstellungen gespeichert.', 'wp-small-business') . '</p></div>';
	}
}
