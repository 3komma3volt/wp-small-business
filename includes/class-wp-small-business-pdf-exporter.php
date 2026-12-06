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
		$pdf_content = $this->render_html($html);
		if (is_wp_error($pdf_content)) {
			return $pdf_content;
		}

		$this->send_pdf_download($pdf_content, $filename);
		return true;
	}

	/**
	 * Renders HTML as PDF content.
	 *
	 * @param string $html PDF HTML content.
	 *
	 * @return string|WP_Error
	 */
	public function render_html($html) {
		$classes = $this->get_dompdf_classes();
		if ($classes === false) {
			return new WP_Error('pdf_engine_missing', __('PDF-Engine (Dompdf) ist nicht verfügbar.', 'wp-small-business'));
		}

		$options_class = $classes['options'];
		$dompdf_class  = $classes['dompdf'];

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

		return $pdf_content;
	}

	/**
	 * Sends PDF content as secure download response.
	 *
	 * @param string $pdf_content PDF binary content.
	 * @param string $filename    Download filename.
	 */
	public function send_pdf_download($pdf_content, $filename) {
		nocache_headers();
		header('Content-Type: application/pdf');
		header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
		header('Content-Length: ' . strlen($pdf_content));
		header('Content-Transfer-Encoding: binary');
		header('X-Content-Type-Options: nosniff');
		echo $pdf_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Streams an existing PDF file as a secure download response.
	 *
	 * @param string $path     Readable PDF path.
	 * @param string $filename Download filename.
	 */
	public function send_pdf_file($path, $filename) {
		if (!is_string($path) || !is_file($path) || !is_readable($path) || (int) filesize($path) < 1) {
			return new WP_Error('pdf_file_unreadable', __('Das gespeicherte PDF ist nicht lesbar.', 'wp-small-business'));
		}

		nocache_headers();
		header('Content-Type: application/pdf');
		header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
		header('Content-Length: ' . (int) filesize($path));
		header('Content-Transfer-Encoding: binary');
		header('X-Content-Type-Options: nosniff');
		readfile($path); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Ensures Dompdf class is available.
	 *
	 * @return bool
	 */
	private function bootstrap_dompdf() {
		if ($this->has_dompdf_classes()) {
			return true;
		}

		foreach ($this->collect_dompdf_autoload_candidates() as $autoload_file) {
			if (is_readable($autoload_file)) {
				require_once $autoload_file;
				if ($this->has_dompdf_classes()) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Collects autoload candidates that are likely to provide Dompdf classes.
	 *
	 * @return array<int, string>
	 */
	private function collect_dompdf_autoload_candidates() {
		$candidates = array(
			WP_SMALL_BUSINESS_PLUGIN_DIR . 'vendor/strauss/autoload.php',
			WP_SMALL_BUSINESS_PLUGIN_DIR . 'vendor/autoload.php',
			WP_CONTENT_DIR . '/vendor/autoload.php',
			ABSPATH . 'vendor/autoload.php',
		);

		$glob_patterns = array(
			WP_PLUGIN_DIR . '/*/vendor/dompdf/dompdf',
			WP_PLUGIN_DIR . '/*/vendor/strauss/dompdf/dompdf',
		);

		foreach ($glob_patterns as $pattern) {
			$matches = glob($pattern, GLOB_ONLYDIR);
			if (!is_array($matches)) {
				continue;
			}

			foreach ($matches as $dompdf_dir) {
				$vendor_dir = dirname(dirname($dompdf_dir));
				$candidates[] = $vendor_dir . '/autoload.php';
			}
		}

		$candidates = array_values(array_unique($candidates));
		return $candidates;
	}

	/**
	 * Resolves available Dompdf class names.
	 *
	 * @return array{options: string, dompdf: string}|false
	 */
	private function get_dompdf_classes() {
		$this->bootstrap_dompdf();

		if (class_exists('WPO\\IPS\\Vendor\\Dompdf\\Dompdf') && class_exists('WPO\\IPS\\Vendor\\Dompdf\\Options')) {
			return array(
				'options' => 'WPO\\IPS\\Vendor\\Dompdf\\Options',
				'dompdf'  => 'WPO\\IPS\\Vendor\\Dompdf\\Dompdf',
			);
		}

		if (class_exists('Dompdf\\Dompdf') && class_exists('Dompdf\\Options')) {
			return array(
				'options' => 'Dompdf\\Options',
				'dompdf'  => 'Dompdf\\Dompdf',
			);
		}

		return false;
	}

	/**
	 * Checks whether supported Dompdf classes are currently loaded.
	 *
	 * @return bool
	 */
	private function has_dompdf_classes() {
		return (
			(class_exists('WPO\\IPS\\Vendor\\Dompdf\\Dompdf') && class_exists('WPO\\IPS\\Vendor\\Dompdf\\Options'))
			|| (class_exists('Dompdf\\Dompdf') && class_exists('Dompdf\\Options'))
		);
	}
}
