<?php
/**
 * Sales overview rendering for WP Small Business admin.
 */

if (!defined('ABSPATH')) {
	exit;
}

trait WP_Small_Business_Admin_Sales_Overview_Trait {
	/**
	 * Handles manual per-order income account assignments from sales overview.
	 */
	public function handle_sales_income_account_actions() {
		if (!is_admin() || !isset($_POST['wp_small_business_sales_account_action'])) {
			return;
		}

		$page = isset($_POST['page']) ? sanitize_key(wp_unslash($_POST['page'])) : '';
		$tab  = isset($_POST['tab']) ? sanitize_key(wp_unslash($_POST['tab'])) : 'overview';
		if ($page !== 'wp-small-business-sales-invoices' || $tab !== 'overview') {
			return;
		}

		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung für diese Aktion.', 'wp-small-business'));
		}

		$action = sanitize_key((string) wp_unslash($_POST['wp_small_business_sales_account_action']));
		if ($action !== 'save_income_account') {
			return;
		}

		$order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
		check_admin_referer('wp_small_business_sales_income_account_' . $order_id, 'wp_small_business_sales_income_account_nonce');

		if ($order_id < 1 || !function_exists('wc_get_order')) {
			$this->redirect_sales_overview_with_notice('income_account_order_invalid');
		}

		$order = wc_get_order($order_id);
		if (!$order || !is_object($order) || !method_exists($order, 'get_id')) {
			$this->redirect_sales_overview_with_notice('income_account_order_invalid');
		}

		$submitted_account_id = isset($_POST['income_account_id']) ? absint(wp_unslash($_POST['income_account_id'])) : 0;
		$validated_account_id = $this->validate_sales_income_account_selection($submitted_account_id);
		if ($submitted_account_id > 0 && $validated_account_id === 0) {
			$this->redirect_sales_overview_with_notice('income_account_invalid');
		}

		if ($validated_account_id > 0) {
			$order->update_meta_data($this->order_income_account_id_meta_key, $validated_account_id);
		} else {
			$order->delete_meta_data($this->order_income_account_id_meta_key);
		}
		$order->save();

		$this->redirect_sales_overview_with_notice('income_account_saved');
	}

	/**
	 * Builds status info for invoice number rendering in order list.
	 *
	 * @param WC_Order|object $order WooCommerce order object.
	 *
	 * @return array<string, string>
	 */
	private function get_invoice_status_for_order($order) {
		$invoice_number = trim((string) $order->get_meta($this->order_invoice_number_meta_key, true));
		if ($invoice_number === '') {
			return array(
				'number' => '',
				'state'  => 'missing',
				'label'  => __('Noch nicht vergeben', 'wp-small-business'),
			);
		}

		$stored_pdf_path = $this->get_stored_invoice_pdf_path($order);
		if ($stored_pdf_path !== '' && is_readable($stored_pdf_path)) {
			return array(
				'number' => $invoice_number,
				'state'  => 'issued',
				'label'  => __('Ausgestellt', 'wp-small-business'),
			);
		}

		return array(
			'number' => $invoice_number,
			'state'  => 'reserved',
			'label'  => __('Noch nicht ausgestellt (Nummer reserviert)', 'wp-small-business'),
		);
	}

	/**
	 * Assigns missing invoice numbers in chronological order for grouped processing.
	 *
	 * Oldest order receives the lowest next free invoice number.
	 */
	private function assign_missing_invoice_numbers_for_overview() {
		if (!function_exists('wc_get_orders')) {
			return;
		}

		$page     = 1;
		$per_page = 200;
		$max_pass = 250;

		while ($page <= $max_pass) {
			$result = wc_get_orders(
				array(
					'limit'    => $per_page,
					'paginate' => true,
					'paged'    => $page,
					'page'     => $page,
					'orderby'  => 'date',
					'order'    => 'ASC',
					'return'   => 'objects',
					'type'     => 'shop_order',
				)
			);

			$orders    = array();
			$max_pages = 1;
			if (is_object($result) && isset($result->orders) && is_array($result->orders)) {
				$orders    = $result->orders;
				$max_pages = isset($result->max_num_pages) ? max(1, (int) $result->max_num_pages) : 1;
			} elseif (is_array($result)) {
				$orders = $result;
			}

			if (empty($orders)) {
				break;
			}

			$missing = array();
			foreach ($orders as $order) {
				if (!is_object($order) || !method_exists($order, 'get_meta')) {
					continue;
				}

				$invoice_number = trim((string) $order->get_meta($this->order_invoice_number_meta_key, true));
				if ($invoice_number === '') {
					$missing[] = $order;
				}
			}

			if (!empty($missing)) {
				usort($missing, array($this, 'compare_orders_by_date_and_id_asc'));
				foreach ($missing as $order) {
					$this->ensure_invoice_number_for_order($order);
				}
			}

			if ($page >= $max_pages) {
				break;
			}

			$page++;
		}
	}

	/**
	 * Compares two orders by date ascending, then by order ID ascending.
	 *
	 * @param WC_Order|object $left  Left order.
	 * @param WC_Order|object $right Right order.
	 *
	 * @return int
	 */
	private function compare_orders_by_date_and_id_asc($left, $right) {
		$left_date  = method_exists($left, 'get_date_created') ? $left->get_date_created() : null;
		$right_date = method_exists($right, 'get_date_created') ? $right->get_date_created() : null;
		$left_ts    = is_object($left_date) && method_exists($left_date, 'getTimestamp') ? (int) $left_date->getTimestamp() : 0;
		$right_ts   = is_object($right_date) && method_exists($right_date, 'getTimestamp') ? (int) $right_date->getTimestamp() : 0;

		if ($left_ts !== $right_ts) {
			return $left_ts < $right_ts ? -1 : 1;
		}

		$left_id  = method_exists($left, 'get_id') ? (int) $left->get_id() : 0;
		$right_id = method_exists($right, 'get_id') ? (int) $right->get_id() : 0;
		if ($left_id === $right_id) {
			return 0;
		}

		return $left_id < $right_id ? -1 : 1;
	}

	/**
	 * Redirect helper for sales overview notices.
	 *
	 * @param string $notice Notice key.
	 */
	private function redirect_sales_overview_with_notice($notice) {
		$current_page = isset($_GET['orders_page']) ? absint(wp_unslash($_GET['orders_page'])) : 1;
		if ($current_page < 1) {
			$current_page = 1;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'wp-small-business-sales-invoices',
					'tab'             => 'overview',
					'orders_page'     => $current_page,
					'wp_small_notice' => sanitize_key($notice),
				),
				admin_url('admin.php')
			)
		);
		exit;
	}

	/**
	 * Maps sales overview notice keys to message and type.
	 *
	 * @param string $notice Notice key.
	 *
	 * @return array{type: string, message: string}|null
	 */
	private function get_sales_overview_notice($notice) {
		$map = array(
			'invalid_order'         => array('type' => 'error', 'message' => __('Ungültige Bestellung für den Rechnungsdownload.', 'wp-small-business')),
			'woocommerce_missing'   => array('type' => 'error', 'message' => __('WooCommerce ist nicht verfügbar.', 'wp-small-business')),
			'order_missing'         => array('type' => 'error', 'message' => __('Bestellung wurde nicht gefunden oder wurde gelöscht.', 'wp-small-business')),
			'numbering_failed'      => array('type' => 'error', 'message' => __('Rechnungsnummer konnte nicht vergeben werden. Bitte Nummernformat, Startwert und Jahreskennzeichnung prüfen.', 'wp-small-business')),
			'invoice_file_missing'  => array('type' => 'error', 'message' => __('Rechnung war als erstellt markiert, die PDF-Datei fehlt jedoch im sicheren Speicher.', 'wp-small-business')),
			'invoice_read_failed'   => array('type' => 'error', 'message' => __('Gespeicherte Rechnungs-PDF konnte nicht gelesen werden.', 'wp-small-business')),
			'invoice_create_failed' => array('type' => 'error', 'message' => __('Rechnungs-PDF konnte nicht erzeugt werden.', 'wp-small-business')),
			'invoice_store_failed'  => array('type' => 'error', 'message' => __('Rechnungs-PDF konnte nicht sicher gespeichert werden.', 'wp-small-business')),
			'income_account_saved'  => array('type' => 'success', 'message' => __('Einnahmenkonto zur Bestellung gespeichert.', 'wp-small-business')),
			'income_account_invalid'=> array('type' => 'error', 'message' => __('Ungültiges Einnahmenkonto. Bitte ein aktives Konto vom Typ Einnahmen wählen.', 'wp-small-business')),
			'income_account_order_invalid' => array('type' => 'error', 'message' => __('Bestellung für Einnahmenkonto-Zuordnung wurde nicht gefunden.', 'wp-small-business')),
		);

		return isset($map[$notice]) ? $map[$notice] : null;
	}

	/**
	 * Renders sales and outgoing invoices overview based on WooCommerce orders.
	 */
	public function render_sales_invoices_page() {
		$allowed_tabs = array('overview', 'settings');
		$active_tab   = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
		if (!in_array($active_tab, $allowed_tabs, true)) {
			$active_tab = 'overview';
		}

		$current_page = isset($_GET['orders_page']) ? absint(wp_unslash($_GET['orders_page'])) : 1;
		if ($current_page < 1) {
			$current_page = 1;
		}

		$settings_tab_url = add_query_arg(
			array(
				'page' => 'wp-small-business-sales-invoices',
				'tab'  => 'settings',
			),
			admin_url('admin.php')
		);

		?>
		<div class="wrap">
			<h1><?php echo esc_html__('Ausgangsrechnungen', 'wp-small-business'); ?></h1>
			<p><?php echo esc_html__('Übersicht über WooCommerce-Bestellungen als Basis für die spätere Buchhaltungsfunktion.', 'wp-small-business'); ?></p>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url(add_query_arg(array('page' => 'wp-small-business-sales-invoices', 'tab' => 'overview'), admin_url('admin.php'))); ?>" class="nav-tab <?php echo $active_tab === 'overview' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Übersicht', 'wp-small-business'); ?></a>
				<a href="<?php echo esc_url($settings_tab_url); ?>" class="nav-tab <?php echo $active_tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__('Einstellungen', 'wp-small-business'); ?></a>
			</nav>

			<?php
			$notice_key = isset($_GET['wp_small_notice']) ? sanitize_key(wp_unslash($_GET['wp_small_notice'])) : '';
			$notice     = $this->get_sales_overview_notice($notice_key);
			?>
			<?php if (is_array($notice)) : ?>
				<div class="notice notice-<?php echo esc_attr($notice['type']); ?>">
					<p><?php echo esc_html($notice['message']); ?></p>
				</div>
			<?php endif; ?>

			<?php if ($active_tab === 'settings') : ?>
				<?php
				if (!function_exists('wc_get_order_statuses')) {
					?>
					<div class="notice notice-warning">
						<p><?php echo esc_html__('WooCommerce ist nicht verfügbar. Für die Status-Einstellungen wird eine aktive WooCommerce-Installation benötigt.', 'wp-small-business'); ?></p>
					</div>
					<?php
					echo '</div>';
					return;
				}

				$available_statuses = $this->get_available_order_statuses();
				$selected_statuses  = $this->get_accounting_relevant_statuses();
				$income_candidates  = $this->get_sales_income_account_candidates();
				$default_income_id  = $this->get_sales_default_income_account_id();
				?>
				<?php if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') : ?>
					<div class="notice notice-success is-dismissible">
						<p><?php echo esc_html__('Einstellungen gespeichert.', 'wp-small-business'); ?></p>
					</div>
				<?php endif; ?>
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
						<tr>
							<th scope="row"><?php echo esc_html__('Stornierte Rechnungen', 'wp-small-business'); ?></th>
							<td>
								<label>
									<input type="hidden" name="<?php echo esc_attr($this->cancelled_invoices_as_zero_option_key); ?>" value="0">
									<input
										type="checkbox"
										name="<?php echo esc_attr($this->cancelled_invoices_as_zero_option_key); ?>"
										value="1"
										<?php checked($this->should_cancelled_invoices_be_zero()); ?>
									>
									<?php echo esc_html__('Stornierte Rechnungen als Null (0 €) bilanzieren', 'wp-small-business'); ?>
								</label>
							</td>
						</tr>
					</table>

					<?php submit_button(__('Einstellungen speichern', 'wp-small-business')); ?>
				</form>
				<?php
				echo '</div>';
				return;
				?>
			<?php endif; ?>

			<?php
			if (!function_exists('wc_get_orders')) :
				?>
				<div class="notice notice-warning">
					<p><?php echo esc_html__('WooCommerce ist nicht verfügbar. Für die Übersicht wird eine aktive WooCommerce-Installation benötigt.', 'wp-small-business'); ?></p>
				</div>
				<?php
				echo '</div>';
				return;
			endif;

			$per_page = (int) apply_filters('wp_small_business_sales_overview_per_page', 20);
			if ($per_page < 1) {
				$per_page = 20;
			}
			$per_page = min($per_page, 200);
			$income_candidates = $this->get_sales_income_account_candidates();
			$income_candidate_map = array();
			foreach ($income_candidates as $candidate) {
				$income_candidate_map[(int) $candidate['id']] = $candidate;
			}
			$default_income_account_id = $this->get_sales_default_income_account_id();

			$this->assign_missing_invoice_numbers_for_overview();

			$order_query = array(
				'limit'    => $per_page,
				'paginate' => true,
				'paged'    => $current_page,
				'page'     => $current_page,
				'orderby'  => 'date',
				'order'    => 'DESC',
				'return'   => 'objects',
				'type'     => 'shop_order',
			);
			$result      = wc_get_orders($order_query);

			$orders       = array();
			$total_orders = 0;
			$max_pages    = 1;

			if (is_object($result) && isset($result->orders) && is_array($result->orders)) {
				$orders       = $result->orders;
				$total_orders = isset($result->total) ? (int) $result->total : count($orders);
				$max_pages    = isset($result->max_num_pages) ? max(1, (int) $result->max_num_pages) : 1;
			} elseif (is_array($result)) {
				$orders       = $result;
				$total_orders = count($orders);
			}

			$first_item = $total_orders > 0 ? (($current_page - 1) * $per_page) + 1 : 0;
			$last_item  = $total_orders > 0 ? min($total_orders, $first_item + count($orders) - 1) : 0;
			?>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: first row index, 2: last row index, 3: total rows, 4: rows per page */
						__('Angezeigt: %1$s–%2$s von %3$s Bestellungen (%4$s pro Seite).', 'wp-small-business'),
						number_format_i18n($first_item),
						number_format_i18n($last_item),
						number_format_i18n($total_orders),
						number_format_i18n($per_page)
					)
				);
				?>
			</p>

			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html__('Datum', 'wp-small-business'); ?></th>
						<th scope="col"><?php echo esc_html__('Bestellnummer', 'wp-small-business'); ?></th>
						<th scope="col"><?php echo esc_html__('Status', 'wp-small-business'); ?></th>
						<th scope="col"><?php echo esc_html__('Betrag', 'wp-small-business'); ?></th>
						<th scope="col"><?php echo esc_html__('Einnahmenkonto', 'wp-small-business'); ?></th>
						<th scope="col"><?php echo esc_html__('Rechnungsnummer', 'wp-small-business'); ?></th>
						<th scope="col"><?php echo esc_html__('Aktion', 'wp-small-business'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($orders)) : ?>
						<tr>
							<td colspan="7"><?php echo esc_html__('Keine Bestellungen gefunden.', 'wp-small-business'); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ($orders as $order) : ?>
							<?php
							if (!is_object($order) || !method_exists($order, 'get_id')) {
								continue;
							}

							$order_number = method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id();
							$order_date   = method_exists($order, 'get_date_created') ? $order->get_date_created() : null;
							$order_total  = method_exists($order, 'get_formatted_order_total')
								? $order->get_formatted_order_total()
								: (function_exists('wc_price') ? wc_price((float) $order->get_total()) : number_format_i18n((float) $order->get_total(), 2));
							$order_status = method_exists($order, 'get_status') ? (string) $order->get_status() : '';
							$status_key   = $order_status !== '' && strpos($order_status, 'wc-') !== 0 ? 'wc-' . $order_status : $order_status;
							$status_label = function_exists('wc_get_order_status_name') ? wc_get_order_status_name($status_key) : $order_status;
							$invoice_data  = $this->get_invoice_status_for_order($order);
							$is_relevant   = $this->is_order_accounting_relevant($order);
							$show_zero     = $this->should_cancelled_invoices_be_zero() && $this->is_order_cancelled($order);
							$download_url  = wp_nonce_url(
								add_query_arg(
									array(
										'action'      => 'wp_small_business_download_order_invoice',
										'order_id'    => (int) $order->get_id(),
										'orders_page' => $current_page,
										'tab'         => 'overview',
									),
									admin_url('admin-post.php')
								),
								'wp_small_business_download_order_invoice_' . (int) $order->get_id()
							);
							$assigned_income_account_id = method_exists($order, 'get_meta') ? absint($order->get_meta($this->order_income_account_id_meta_key, true)) : 0;
							$effective_income_account_id = $assigned_income_account_id > 0 ? $assigned_income_account_id : $default_income_account_id;
							$effective_income_account = $effective_income_account_id > 0 && isset($income_candidate_map[$effective_income_account_id]) ? $income_candidate_map[$effective_income_account_id] : null;
							?>
							<tr>
								<td>
									<?php
									echo esc_html(
										($order_date && method_exists($order_date, 'getTimestamp'))
											? wp_date(get_option('date_format'), (int) $order_date->getTimestamp())
											: '—'
									);
									?>
								</td>
								<td>
								    <?php if (method_exists($order, 'get_edit_order_url')) : ?>
								        <a href="<?php echo esc_url($order->get_edit_order_url()); ?>">
								            <?php echo esc_html($order_number); ?>
								        </a>
								    <?php else : ?>
								        <?php echo esc_html($order_number); ?>
								    <?php endif; ?>
								</td>
								<td><?php echo esc_html((string) $status_label); ?></td>
								<td>
									<?php if ($show_zero) : ?>
										<del><?php echo wp_kses_post((string) $order_total); ?></del>
										<?php echo wp_kses_post(function_exists('wc_price') ? wc_price(0) : '0 €'); ?>
									<?php elseif ($is_relevant) : ?>
										<?php echo wp_kses_post((string) $order_total); ?>
									<?php else : ?>
										<del><?php echo wp_kses_post((string) $order_total); ?></del><span aria-hidden="true">*</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if (is_array($effective_income_account)) : ?>
										<span style="<?php echo esc_attr($this->get_account_option_style((string) $effective_income_account['account_type'])); ?>">
											<?php echo esc_html((string) $effective_income_account['account_number'] . ' – ' . (string) $effective_income_account['account_label']); ?>
										</span>
										<br>
										<span class="description">
											<?php
											echo esc_html(
												$assigned_income_account_id > 0
													? __('Manuell zugeordnet', 'wp-small-business')
													: __('Standardkonto', 'wp-small-business')
											);
											?>
										</span>
									<?php else : ?>
										<span class="description"><?php echo esc_html__('Kein Einnahmenkonto gesetzt', 'wp-small-business'); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ($invoice_data['state'] === 'issued') : ?>
										<strong><?php echo esc_html($invoice_data['number']); ?></strong><br>
										<span class="description"><?php echo esc_html($invoice_data['label']); ?></span>
									<?php elseif ($invoice_data['state'] === 'reserved') : ?>
										<span class="description"><?php echo esc_html($invoice_data['label']); ?></span><br>
										<code><?php echo esc_html($invoice_data['number']); ?></code>
									<?php else : ?>
										<span class="description"><?php echo esc_html($invoice_data['label']); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<a class="button button-secondary" href="<?php echo esc_url($download_url); ?>">
										<?php echo esc_html__('Rechnung herunterladen', 'wp-small-business'); ?>
									</a>
									<?php if (!empty($income_candidates)) : ?>
										<form method="post" action="<?php echo esc_url(admin_url('admin.php?page=wp-small-business-sales-invoices&tab=overview&orders_page=' . $current_page)); ?>" style="margin-top:8px;">
											<?php wp_nonce_field('wp_small_business_sales_income_account_' . (int) $order->get_id(), 'wp_small_business_sales_income_account_nonce'); ?>
											<input type="hidden" name="page" value="wp-small-business-sales-invoices">
											<input type="hidden" name="tab" value="overview">
											<input type="hidden" name="wp_small_business_sales_account_action" value="save_income_account">
											<input type="hidden" name="order_id" value="<?php echo esc_attr((string) $order->get_id()); ?>">
											<select name="income_account_id">
												<option value="0"><?php echo esc_html__('Standardkonto verwenden', 'wp-small-business'); ?></option>
												<?php foreach ($income_candidates as $account) : ?>
													<?php
													$account_id = (int) $account['id'];
													$label = (string) $account['account_number'] . ' – ' . (string) $account['account_label'] . ' (' . (string) $account['account_type'] . ')';
													?>
													<option value="<?php echo esc_attr((string) $account_id); ?>" style="<?php echo esc_attr($this->get_account_option_style((string) $account['account_type'])); ?>" <?php selected($assigned_income_account_id, $account_id); ?>>
														<?php echo esc_html($label); ?>
													</option>
												<?php endforeach; ?>
											</select>
											<button type="submit" class="button button-small" style="margin-top:6px;"><?php echo esc_html__('Einnahmenkonto speichern', 'wp-small-business'); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<p class="description">
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s is URL to sales settings tab. */
						__('* Diese Rechnung wird aufgrund der Einstellung "Rechnungen, die in der Bilanzierung berücksichtigt werden" nicht in der Buchhaltung einberechnet, aber trotzdem angezeigt. Einstellungen: <a href="%s">zum Einstellungs-Tab</a>.', 'wp-small-business'),
						esc_url($settings_tab_url)
					)
				);
				?>
			</p>

			<?php if ($max_pages > 1) : ?>
				<?php
				$pagination = paginate_links(
					array(
						'base'      => add_query_arg(
							array(
								'page'        => 'wp-small-business-sales-invoices',
								'tab'         => 'overview',
								'orders_page' => '%#%',
							),
							admin_url('admin.php')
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

			<p>
				<em><?php echo esc_html__('Hinweis: Dieser Bereich wird in späteren Schritten um Buchhaltungsfunktionen erweitert.', 'wp-small-business'); ?></em>
			</p>
		</div>
		<?php
	}
}
