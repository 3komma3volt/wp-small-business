<?php
/**
 * Lightweight template engine for invoice rendering.
 */

if (!defined('ABSPATH')) {
	exit;
}

class WP_Small_Business_Template_Engine {
	/**
	 * Renders a template string using context values.
	 *
	 * Supported syntax:
	 * - {{field}} escaped output
	 * - {{{field}}} raw output
	 * - {{#items}}...{{/items}} section loops over arrays
	 *
	 * @param string               $template Template source.
	 * @param array<string, mixed> $context  Context values.
	 *
	 * @return string
	 */
	public function render($template, $context) {
		$output = (string) $template;
  
		$output = preg_replace_callback(
			'/\{\{#([\w.]+)\}\}([\s\S]*?)\{\{\/\1\}\}/',
			function ($matches) use ($context) {
				$key   = $matches[1];
				$inner = $matches[2];
				$value = $this->resolve_path($context, $key);

				if (!is_array($value)) {
					return !empty($value) ? $this->render($inner, $context) : '';
				}

				$rendered = '';
				foreach ($value as $item) {
					$item_context = is_array($item) ? array_merge($context, $item) : $context;
					$rendered    .= $this->render($inner, $item_context);
				}

				return $rendered;
			},
			$output
		);

		$output = preg_replace_callback(
			'/\{\{\{([\w.]+)\}\}\}/',
			function ($matches) use ($context) {
				return (string) $this->resolve_path($context, $matches[1]);
			},
			$output
		);

		$output = preg_replace_callback(
			'/\{\{([\w.]+)\}\}/',
			function ($matches) use ($context) {
				return esc_html((string) $this->resolve_path($context, $matches[1]));
			},
			$output
		);

		return $output;
	}

	/**
	 * Resolves dot-notation path from context array.
	 *
	 * @param array<string, mixed> $context Context map.
	 * @param string               $path    Dot-notation path.
	 *
	 * @return mixed
	 */
	private function resolve_path($context, $path) {
		$current = $context;
		$parts   = explode('.', (string) $path);

		foreach ($parts as $part) {
			if (!is_array($current) || !array_key_exists($part, $current)) {
				return '';
			}
			$current = $current[$part];
		}

		return $current;
	}
}
