<?php

class Test_WP_Small_Business_Credit_Note_Number_Service extends WP_UnitTestCase {
	private $order_ids = array();

	public function tearDown(): void {
		foreach ($this->order_ids as $order_id) {
			$order = wc_get_order($order_id);
			if ($order instanceof WC_Order) {
				$order->delete(true);
			}
		}
		delete_option('wp_small_business_credit_note_counter_state');
		delete_option('wp_small_business_credit_note_migration_version');
		delete_option('wp_small_business_credit_note_migration_offset');
		delete_option('wp_small_business_invoice_numbering');
		delete_option('wp_small_business_accounting_relevant_order_statuses');
		parent::tearDown();
	}

	public function test_partial_refunds_receive_independent_persistent_numbers() {
		update_option(
			'wp_small_business_invoice_numbering',
			array(
				'credit_note_number_format' => 'ST{YYYY}-{SEQ}',
				'credit_note_sequence_padding' => '4',
				'counter_start_value' => '1',
				'reset_yearly' => '1',
				'date_format' => 'Ymd',
			)
		);
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$first = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 10,
				'reason' => 'Teil 1',
				'refund_payment' => false,
			)
		);
		$second = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 5,
				'reason' => 'Teil 2',
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $first);
		$this->assertInstanceOf(WC_Order_Refund::class, $second);

		$first->set_date_created(new WC_DateTime('2026-01-10 10:00:00'));
		$second->set_date_created(new WC_DateTime('2026-01-11 10:00:00'));
		$first->delete_meta_data(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER);
		$second->delete_meta_data(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER);
		$first->save();
		$second->save();
		delete_option('wp_small_business_credit_note_counter_state');

		$service = new WP_Small_Business_Credit_Note_Number_Service();
		$this->assertSame('ST2026-0001', $service->ensure_refund_number($first));
		$this->assertSame('ST2026-0002', $service->ensure_refund_number($second));

		update_option(
			'wp_small_business_invoice_numbering',
			array(
				'credit_note_number_format' => 'NEU-{SEQ}',
				'credit_note_sequence_padding' => '5',
				'counter_start_value' => '1',
				'reset_yearly' => '1',
				'date_format' => 'Ymd',
			)
		);
		$this->assertSame('ST2026-0001', $service->ensure_refund_number($first));
		$this->assertSame('ST2026-0002', $service->ensure_refund_number($second));
	}

	public function test_migration_is_idempotent() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 3,
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->delete_meta_data(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER);
		$refund->save();
		delete_option('wp_small_business_credit_note_counter_state');
		$service = new WP_Small_Business_Credit_Note_Number_Service();

		$service->migrate_batch();
		$first = wc_get_order($refund->get_id())->get_meta(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER, true);
		$state = get_option('wp_small_business_credit_note_counter_state');
		delete_option('wp_small_business_credit_note_migration_version');
		$service->migrate_batch();

		$this->assertSame(
			$first,
			wc_get_order($refund->get_id())->get_meta(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER, true)
		);
		$this->assertSame($state, get_option('wp_small_business_credit_note_counter_state'));
	}

	public function test_journal_uses_credit_note_number_and_parent_invoice_reference() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->update_meta_data('_wp_small_business_invoice_number', 'RE-2026-1234');
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 4,
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->set_date_created(new WC_DateTime('2026-03-02 12:00:00'));
		$refund->save();

		$credit_note_numbers = new WP_Small_Business_Credit_Note_Number_Service();
		$number = $credit_note_numbers->ensure_refund_number($refund);
		$result = (new WP_Small_Business_Journal_Service())->prepare(
			array(
				'start_date' => '2026-03-01',
				'end_date' => '2026-03-31',
				'type' => 'refund',
			)
		);

		$this->assertCount(1, $result['rows']);
		$this->assertSame($number, $result['rows'][0]['document_number']);
		$this->assertStringContainsString('Stornobeleg zu RE-2026-1234', $result['rows'][0]['description']);
		$this->assertStringContainsString('Bestellung ' . $order->get_id(), $result['rows'][0]['description']);
	}

	public function test_credit_note_pdf_context_uses_negative_totals_and_refund_number() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_date_created(new WC_DateTime('2026-05-01 10:00:00'));
		$order->set_total(119);
		$order->update_meta_data('_wp_small_business_invoice_number', 'RE-2026-0042');
		$order->update_meta_data('_wp_small_business_invoice_issued_at', '1777622400');
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 59.5,
				'reason' => 'Teilweise Rückgabe',
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->set_date_created(new WC_DateTime('2026-05-12 12:00:00'));
		$refund->save();

		$numbers = new WP_Small_Business_Credit_Note_Number_Service();
		$number = $numbers->ensure_refund_number($refund);
		$service = new WP_Small_Business_Credit_Note_PDF_Service(new WP_Small_Business_Admin(), $numbers);
		$method = new ReflectionMethod($service, 'build_context');
		$method->setAccessible(true);
		$context = $method->invoke($service, $refund, $number);

		$this->assertSame($number, $context['invoice_number']);
		$this->assertSame('Storno', $context['invoice_label']);
		$this->assertStringContainsString('RE-2026-0042', wp_strip_all_tags($context['header_text_html']));
		$this->assertStringContainsString('-', $context['grand_total']);
		$this->assertFalse(has_action('woocommerce_order_status_refunded', array($service, 'handle_refund_created')));
	}

	public function test_credit_note_address_uses_invoice_address_normalization() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_billing_address_1('Musterstraße');
		$order->set_billing_address_2('12');
		$order->set_billing_postcode('12345');
		$order->set_billing_city('Musterstadt');
		$order->set_billing_country('DE');
		$order->set_total(119);
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 19,
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->set_date_created(new WC_DateTime('2026-05-12 12:00:00'));
		$refund->save();

		$admin = new WP_Small_Business_Admin();
		$service = new WP_Small_Business_Credit_Note_PDF_Service($admin, new WP_Small_Business_Credit_Note_Number_Service());
		$method = new ReflectionMethod($service, 'build_context');
		$method->setAccessible(true);
		$context = $method->invoke($service, $refund, 'ST2026-0001');

		$expected = $admin->build_customer_address_html_from_order($order);
		$this->assertSame($expected, $context['customer_lines_html']);
		$this->assertStringContainsString('Musterstraße&nbsp;12', $context['customer_lines_html']);
		$this->assertStringNotContainsString('>12</div>', $context['customer_lines_html']);
	}

	public function test_credit_note_address_preserves_additional_line_and_omits_empty_line() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_billing_address_1('Musterstraße 12');
		$order->set_billing_address_2('2. OG');
		$order->set_billing_postcode('12345');
		$order->set_billing_city('Musterstadt');
		$order->set_billing_country('DE');
		$order->set_total(119);
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 19,
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->set_date_created(new WC_DateTime('2026-05-13 12:00:00'));
		$refund->save();

		$admin = new WP_Small_Business_Admin();
		$service = new WP_Small_Business_Credit_Note_PDF_Service($admin, new WP_Small_Business_Credit_Note_Number_Service());
		$method = new ReflectionMethod($service, 'build_context');
		$method->setAccessible(true);
		$with_addition = $admin->build_customer_address_html_from_order($order);
		$with_addition_context = $method->invoke($service, $refund, 'ST2026-0002');
		$this->assertSame($with_addition, $with_addition_context['customer_lines_html']);
		$this->assertStringContainsString('>2. OG</div>', $with_addition);

		$order->set_billing_address_2('');
		$order->save();
		$without_addition = $admin->build_customer_address_html_from_order($order);
		$without_addition_context = $method->invoke($service, $refund, 'ST2026-0002');
		$this->assertSame($without_addition, $without_addition_context['customer_lines_html']);
		$this->assertStringNotContainsString('<div style="white-space:nowrap;"></div>', $without_addition);
		$this->assertSame(
			'<div style="white-space:nowrap;">Musterstraße&nbsp;12</div>',
			substr($without_addition, 0, strpos($without_addition, '</div>') + 6)
		);
	}

	public function test_euer_uses_credit_note_number_without_exposing_refund_id_as_document_number() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_date_created(new WC_DateTime('2026-06-01 10:00:00'));
		$order->set_total(119);
		$order->update_meta_data('_wp_small_business_invoice_number', 'RE-2026-0099');
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 59.5,
				'reason' => 'Teilweise Rückgabe',
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->set_date_created(new WC_DateTime('2026-06-12 12:00:00'));
		$refund->update_meta_data(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER, 'ST2026-0042');
		$refund->save();

		$result = (new WP_Small_Business_Euer_Service())->prepare('2026-06-01', '2026-06-30');

		$this->assertCount(1, $result['sales']['refund_rows']);
		$this->assertSame('ST2026-0042', $result['sales']['refund_rows'][0]['document_number']);
		$this->assertSame((int) $refund->get_id(), $result['sales']['refund_rows'][0]['refund_id']);
		$this->assertNotSame((string) $refund->get_id(), $result['sales']['refund_rows'][0]['document_number']);

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'build_euer_pdf_html');
		$method->setAccessible(true);
		$html = $method->invoke($admin, $result);
		$this->assertStringContainsString('ST2026-0042', $html);
		$this->assertStringNotContainsString('<td>' . (int) $refund->get_id() . '</td>', $html);

		$administrator = self::factory()->user->create(array('role' => 'administrator'));
		wp_set_current_user($administrator);
		$_GET['euer_start'] = '2026-06-01';
		$_GET['euer_end'] = '2026-06-30';
		ob_start();
		$admin->render_euer_export_page();
		$preview = (string) ob_get_clean();
		unset($_GET['euer_start'], $_GET['euer_end']);

		$this->assertStringContainsString('ST2026-0042', $preview);
		$this->assertStringNotContainsString('<td>' . (int) $refund->get_id() . '</td>', $preview);
	}

	public function test_euer_does_not_zero_cancelled_order_without_refund() {
		update_option(
			'wp_small_business_accounting_relevant_order_statuses',
			array('wc-cancelled')
		);
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_date_created(new WC_DateTime('2026-08-01 10:00:00'));
		$order->set_date_paid(new WC_DateTime('2026-08-02 10:00:00'));
		$order->set_status('cancelled');
		$order->set_total(119);
		$order->save();

		$result = (new WP_Small_Business_Euer_Service())->prepare('2026-08-01', '2026-08-31');

		$this->assertCount(1, $result['sales']['rows']);
		$this->assertSame(119.0, (float) $result['sales']['rows'][0]['gross']);
		$this->assertSame(119.0, (float) $result['totals']['income_gross']);
		$this->assertEmpty($result['sales']['refund_rows']);
	}

	public function test_euer_marks_refund_without_credit_note_number_as_data_gap() {
		$order = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_date_created(new WC_DateTime('2026-07-01 10:00:00'));
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount' => 10,
				'refund_payment' => false,
			)
		);
		$this->assertInstanceOf(WC_Order_Refund::class, $refund);
		$refund->set_date_created(new WC_DateTime('2026-07-05 12:00:00'));
		$refund->delete_meta_data(WP_Small_Business_Credit_Note_Number_Service::META_NUMBER);
		$refund->save();

		$result = (new WP_Small_Business_Euer_Service())->prepare('2026-07-01', '2026-07-31');
		$gap_text = implode("\n", $result['data_gaps']);

		$this->assertCount(1, $result['sales']['refund_rows']);
		$this->assertSame('', $result['sales']['refund_rows'][0]['document_number']);
		$this->assertStringContainsString('besitzt keine Stornobelegnummer', $gap_text);
		$this->assertStringContainsString((string) $refund->get_id(), $gap_text);

		$admin = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'build_euer_pdf_html');
		$method->setAccessible(true);
		$html = $method->invoke($admin, $result);
		$this->assertStringContainsString('besitzt keine Stornobelegnummer', $html);
		$this->assertStringNotContainsString('<td>' . (int) $refund->get_id() . '</td>', $html);
	}
}
