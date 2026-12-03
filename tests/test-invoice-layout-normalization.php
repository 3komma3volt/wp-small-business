<?php

class Test_WP_Small_Business_Invoice_Layout_Normalization extends WP_UnitTestCase {
	private function normalize_html($html) {
		$admin  = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'normalize_invoice_layout_html');
		$method->setAccessible(true);

		return (string) $method->invoke($admin, $html);
	}

	private function normalize_template($template) {
		$admin  = new WP_Small_Business_Admin();
		$method = new ReflectionMethod($admin, 'normalize_invoice_template_markup');
		$method->setAccessible(true);

		return (string) $method->invoke($admin, $template);
	}

	public function test_footer_is_moved_to_fixed_wrapper() {
		$input = '<html><head><style>.footer{margin-top:20px;}</style></head><body><div class="page"><p>Text</p><div class="footer">Footer</div></div></body></html>';
		$html  = $this->normalize_html($input);

		$this->assertStringContainsString('wp-small-business-page-footer', $html);
		$this->assertStringContainsString('<div class="wp-small-business-page-footer"><div class="footer">Footer</div></div>', $html);
		$this->assertStringContainsString('wp-small-business-fixed-footer-css', $html);
		$this->assertStringNotContainsString('<div class="page"><p>Text</p><div class="footer">Footer</div></div>', $html);
	}

	public function test_normalization_is_idempotent() {
		$input   = '<html><head></head><body><div class="page"><p>Text</p><div class="footer">Footer</div></div></body></html>';
		$once    = $this->normalize_html($input);
		$twice   = $this->normalize_html($once);
		$matches = array();

		preg_match_all('/wp-small-business-fixed-footer-css/', $twice, $matches);
		$this->assertCount(1, $matches[0]);
	}

	public function test_default_header_text_is_moved_to_header_area() {
		$template = '<style>.muted{color:#6b7280;font-size:12px;}</style><div class="muted" style="margin-top:4px;">{{{company_lines_html}}}</div><p style="margin-top:18px;">{{{header_text_html}}}</p>';
		$result   = $this->normalize_template($template);

		$this->assertStringContainsString('<div class="header-text">{{{header_text_html}}}</div>', $result);
		$this->assertStringNotContainsString('<p style="margin-top:18px;">{{{header_text_html}}}</p>', $result);
	}
}
