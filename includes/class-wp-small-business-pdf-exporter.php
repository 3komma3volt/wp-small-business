<?php
/**
 * PDF export service.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_PDF_Exporter {
	/**
	 * Exports HTML as PDF and outputs it to browser.
	 *
	 * @param string $html     PDF HTML content.
	 * @param string $filename Download filename.
	 *
	 * @return true|WP_Error
	 */
	public function export_html($html, $filename) {
		if (!$this->bootstrap_dompdf()) {
			return new WP_Error('pdf_engine_missing', __('PDF-Engine (Dompdf) ist nicht verfügbar.', 'wp-small-business'));
		}

		$options_class = 'WPO\\IPS\\Vendor\\Dompdf\\Options';
		$dompdf_class  = 'WPO\\IPS\\Vendor\\Dompdf\\Dompdf';

		$options = new $options_class();
		if (method_exists($options, 'setIsRemoteEnabled')) {
			$options->setIsRemoteEnabled(true);
		}
		if (method_exists($options, 'setDefaultFont')) {
			$options->setDefaultFont('DejaVu Sans');
		}

		$dompdf = new $dompdf_class($options);
		$dompdf->loadHtml((string) $html, 'UTF-8');
		$dompdf->setPaper('A4', 'portrait');
		$dompdf->render();

		$pdf_content = $dompdf->output();
		if (!is_string($pdf_content) || $pdf_content === '') {
			return new WP_Error('pdf_render_failed', __('PDF konnte nicht erzeugt werden.', 'wp-small-business'));
		}

		nocache_headers();
		header('Content-Type: application/pdf');
		header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
		header('Content-Length: ' . strlen($pdf_content));
		echo $pdf_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Ensures Dompdf class is available.
	 *
	 * @return bool
	 */
	private function bootstrap_dompdf() {
		if (class_exists('WPO\\IPS\\Vendor\\Dompdf\\Dompdf')) {
			return true;
		}

		$candidates = array(
			WP_PLUGIN_DIR . '/woocommerce-pdf-invoices-packing-slips/vendor/strauss/autoload.php',
			WP_PLUGIN_DIR . '/woocommerce-pdf-invoices-packing-slips/vendor/autoload.php',
		);

		foreach ($candidates as $autoload_file) {
			if (is_readable($autoload_file)) {
				require_once $autoload_file;
				if (class_exists('WPO\\IPS\\Vendor\\Dompdf\\Dompdf')) {
					return true;
				}
			}
		}

		return false;
	}
}
