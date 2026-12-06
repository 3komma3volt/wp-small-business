<?php
/**
 * Shared formatting and validation for document number formats.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Number_Format {
	/**
	 * Formats a number from configurable placeholders.
	 *
	 * @param array<string, string> $settings  Numbering settings.
	 * @param string                $format_key Format setting key.
	 * @param int                   $sequence Sequence.
	 * @param int                   $timestamp Timestamp.
	 * @param string                $fallback Default format.
	 *
	 * @return string
	 */
	public static function format($settings, $format_key, $sequence, $timestamp, $fallback) {
		$padding = isset($settings['sequence_padding']) ? max(1, (int) $settings['sequence_padding']) : 6;
		$format = isset($settings[$format_key]) && (string) $settings[$format_key] !== ''
			? (string) $settings[$format_key]
			: $fallback;
		$date_format = isset($settings['date_format']) && (string) $settings['date_format'] !== ''
			? (string) $settings['date_format']
			: 'Ymd';

		return strtr(
			$format,
			array(
				'{DATE}' => wp_date($date_format, (int) $timestamp),
				'{YYYY}' => wp_date('Y', (int) $timestamp),
				'{YY}' => wp_date('y', (int) $timestamp),
				'{MM}' => wp_date('m', (int) $timestamp),
				'{DD}' => wp_date('d', (int) $timestamp),
				'{SEQ}' => str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT),
			)
		);
	}

	/**
	 * Checks whether a format contains a year discriminator.
	 *
	 * @param array<string, string> $settings Numbering settings.
	 * @param string                $format_key Format setting key.
	 *
	 * @return bool
	 */
	public static function supports_yearly_reset($settings, $format_key = 'number_format') {
		$format = isset($settings[$format_key]) ? (string) $settings[$format_key] : '';
		$date_format = isset($settings['date_format']) ? (string) $settings['date_format'] : '';

		if (strpos($format, '{YYYY}') !== false || strpos($format, '{YY}') !== false) {
			return true;
		}

		return strpos($format, '{DATE}') !== false
			&& (strpos($date_format, 'Y') !== false || strpos($date_format, 'y') !== false);
	}
}
