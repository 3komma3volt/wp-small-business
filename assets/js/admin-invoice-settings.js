(function () {
	'use strict';

	function escapeHtml(value) {
		return String(value || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function nl2br(value) {
		return escapeHtml(value).replace(/\n/g, '<br>');
	}

	function formatAddressLine(value) {
		var line = String(value || '').trim();
		if (!line) {
			return '';
		}

		var escaped = escapeHtml(line);
		escaped = escaped.replace(/^((?:[A-Za-z]{1,3}\s*-\s*)?\d{4,6})\s+(.+)$/u, '$1&nbsp;$2');
		escaped = escaped.replace(/\s+(\d+\s*[a-zA-Z]?(?:\s*[/-]\s*\d+\s*[a-zA-Z]?)?)(?=,|\s*$)/u, '&nbsp;$1');
		return escaped;
	}

	function addressNl2br(value) {
		return String(value || '')
			.split(/\r\n|\r|\n/)
			.map(function (line) {
				return formatAddressLine(line);
			})
			.join('<br>');
	}

	function resolvePath(data, path) {
		var current = data;
		var parts = path.split('.');
		for (var i = 0; i < parts.length; i += 1) {
			if (current === null || typeof current === 'undefined') {
				return '';
			}
			current = current[parts[i]];
		}
		return typeof current === 'undefined' || current === null ? '' : current;
	}

	function renderTemplate(template, context) {
		var output = String(template || '');

		output = output.replace(/\{\{#([\w.]+)\}\}([\s\S]*?)\{\{\/\1\}\}/g, function (_match, key, inner) {
			var value = resolvePath(context, key);
			if (Array.isArray(value)) {
				return value.map(function (item) {
					return renderTemplate(inner, Object.assign({}, context, item));
				}).join('');
			}
			return value ? renderTemplate(inner, context) : '';
		});

		output = output.replace(/\{\{\{([\w.]+)\}\}\}/g, function (_match, key) {
			return String(resolvePath(context, key));
		});

		output = output.replace(/\{\{([\w.]+)\}\}/g, function (_match, key) {
			return escapeHtml(resolvePath(context, key));
		});

		return output;
	}

	function getFieldValue(root, selector, fallback) {
		var element = root.querySelector(selector);
		if (!element) {
			return typeof fallback === 'undefined' ? '' : fallback;
		}
		return element.value;
	}

	function resolveTemplateContent(config) {
		var editorTemplateId = document.getElementById('wp-small-business-template-id');
		var editorTemplateContent = document.getElementById('wp-small-business-template-content');
		if (editorTemplateId && editorTemplateContent) {
			return editorTemplateContent.value || '';
		}

		var activeTemplateSelect = document.getElementById('wp-small-business-active-template');
		var templateId = (activeTemplateSelect && activeTemplateSelect.value) || config.activeTemplateId || 'default';
		var template = config.templates && config.templates[templateId] ? config.templates[templateId] : null;

		if (!template && config.templates) {
			template = config.templates.default || null;
		}

		return template && template.content ? template.content : '';
	}

	function buildContext(config) {
		var root = document;
		var settings = Object.assign({}, config.baseSettings || {});

		settings.logo_url = getFieldValue(root, '#wp-small-business-logo-url', settings.logo_url || '');
		settings.logo_width = getFieldValue(root, '#wp-small-business-logo-width', settings.logo_width || '180');
		settings.logo_height = getFieldValue(root, '#wp-small-business-logo-height', settings.logo_height || '72');
		settings.company_name = getFieldValue(root, '#wp-small-business-company-name', settings.company_name || '');
		settings.company_lines = getFieldValue(root, '#wp-small-business-company-lines', settings.company_lines || '');
		settings.header_text = getFieldValue(root, '#wp-small-business-header-text', settings.header_text || '');
		settings.footer_text = getFieldValue(root, '#wp-small-business-footer-text', settings.footer_text || '');

		var previewData = config.previewData || {};
		var i18n = config.i18n || {};
		var sourceHint = previewData.source === 'woocommerce' ? i18n.previewSourceOrder : i18n.previewSourceSample;
		var customerLines = (previewData.customer_lines || []).map(function (line) {
			return '<div style="white-space:nowrap;">' + formatAddressLine(line) + '</div>';
		}).join('');

		return {
			company_name: settings.company_name || '',
			company_lines_html: nl2br(settings.company_lines || ''),
			logo_url: settings.logo_url || '',
			logo_width: parseInt(settings.logo_width || '180', 10) || 180,
			logo_height: parseInt(settings.logo_height || '72', 10) || 72,
			has_logo: !!settings.logo_url,
			invoice_label: i18n.invoice || 'Rechnung',
			date_label: i18n.date || 'Datum',
			bill_to_label: i18n.billTo || 'Rechnung an',
			item_label: i18n.item || 'Position',
			qty_label: i18n.qty || 'Menge',
			unit_price_label: i18n.unitPrice || 'Einzelpreis',
			total_label: i18n.total || 'Gesamt',
			invoice_number: previewData.invoice_number || '',
			date: previewData.date || '',
			customer_name: previewData.customer_name || '',
			customer_lines_html: customerLines,
			header_text_html: nl2br(settings.header_text || ''),
			footer_text_html: nl2br(settings.footer_text || ''),
			items: Array.isArray(previewData.items) ? previewData.items : [],
			grand_total: previewData.grand_total || '',
			preview_source_hint: sourceHint || ''
		};
	}

	function renderPreview(frame, config) {
		var template = resolveTemplateContent(config);
		var context = buildContext(config);
		frame.srcdoc = renderTemplate(template, context);
	}

	function fitPreviewFrame(frame) {
		var previewColumn = frame.closest('.wp-small-business-invoice-settings-preview-column');
		if (!previewColumn) {
			return;
		}

		var availableWidth = previewColumn.clientWidth;
		var a4WidthPx = (210 / 25.4) * 96;
		var width = Math.min(availableWidth, a4WidthPx);

		frame.style.width = Math.max(240, width) + 'px';
		frame.style.height = (Math.max(240, width) * (297 / 210)) + 'px';
	}

	function formatDate(date, format) {
		var map = {
			Y: String(date.getFullYear()),
			y: String(date.getFullYear()).slice(-2),
			m: String(date.getMonth() + 1).padStart(2, '0'),
			d: String(date.getDate()).padStart(2, '0')
		};

		return String(format || 'Ymd').replace(/[Yymd]/g, function (token) {
			return map[token] || token;
		});
	}

	function renderNumberingSample(config) {
		var sampleElement = document.getElementById('wp-small-business-numbering-sample');
		if (!sampleElement) {
			return;
		}

		var sequence = parseInt(sampleElement.getAttribute('data-sequence') || String(config.numberingSequence || 123), 10);
		var configuredStart = parseInt(getFieldValue(document, '#wp-small-business-counter-start-value', String(sequence)), 10);
		if (!Number.isNaN(configuredStart) && configuredStart > 0) {
			sequence = configuredStart;
		}
		if (Number.isNaN(sequence) || sequence < 1) {
			sequence = 123;
		}

		var numberFormat = getFieldValue(document, '#wp-small-business-number-format', (config.numbering && config.numbering.number_format) || 'RE-{YYYY}-{MM}-{SEQ}');
		var dateFormat = getFieldValue(document, '#wp-small-business-number-date-format', (config.numbering && config.numbering.date_format) || 'Ymd');
		var padding = parseInt(getFieldValue(document, '#wp-small-business-number-sequence-padding', (config.numbering && config.numbering.sequence_padding) || '6'), 10);
		if (Number.isNaN(padding) || padding < 1) {
			padding = 6;
		}

		var now = new Date();
		var replacements = {
			'{DATE}': formatDate(now, dateFormat),
			'{YYYY}': formatDate(now, 'Y'),
			'{YY}': formatDate(now, 'y'),
			'{MM}': formatDate(now, 'm'),
			'{DD}': formatDate(now, 'd'),
			'{SEQ}': String(sequence).padStart(padding, '0')
		};

		var rendered = String(numberFormat || '').replace(/\{DATE\}|\{YYYY\}|\{YY\}|\{MM\}|\{DD\}|\{SEQ\}/g, function (token) {
			return replacements[token] || token;
		});

		sampleElement.textContent = rendered;
	}

	function initLogoMediaPicker(config, scheduleRender) {
		var logoInput = document.getElementById('wp-small-business-logo-url');
		var selectLogoButton = document.getElementById('wp-small-business-select-logo');
		var removeLogoButton = document.getElementById('wp-small-business-remove-logo');

		if (!logoInput || !selectLogoButton || typeof wp === 'undefined' || !wp.media) {
			return;
		}

		var mediaFrame = null;
		selectLogoButton.addEventListener('click', function () {
			if (!mediaFrame) {
				mediaFrame = wp.media({
					title: (config.i18n && config.i18n.selectLogo) || 'Logo auswählen',
					button: {
						text: (config.i18n && config.i18n.useLogo) || 'Dieses Logo verwenden'
					},
					library: { type: 'image' },
					multiple: false
				});

				mediaFrame.on('select', function () {
					var attachment = mediaFrame.state().get('selection').first().toJSON();
					logoInput.value = attachment.url || '';
					scheduleRender();
				});
			}

			mediaFrame.open();
		});

		if (removeLogoButton) {
			removeLogoButton.addEventListener('click', function () {
				logoInput.value = '';
				scheduleRender();
			});
		}
	}

	function initTemplateSelectorNavigation() {
		var selector = document.getElementById('wp-small-business-template-editor-select');
		if (!selector) {
			return;
		}

		selector.addEventListener('change', function () {
			var baseUrl = selector.getAttribute('data-base-url');
			if (!baseUrl) {
				return;
			}

			var targetUrl = new URL(baseUrl, window.location.origin);
			targetUrl.searchParams.set('template', selector.value);
			window.location.href = targetUrl.toString();
		});
	}

	function initStoreFieldRefresh(config, scheduleRender) {
		var storeProfile = config.storeProfile || {};
		document.querySelectorAll('.wp-small-business-refresh-store-field').forEach(function (button) {
			button.addEventListener('click', function () {
				var targetSelector = button.getAttribute('data-target');
				var sourceKey = button.getAttribute('data-source');
				if (!targetSelector || !sourceKey) {
					return;
				}

				var targetField = document.querySelector(targetSelector);
				if (!targetField) {
					return;
				}

				var value = typeof storeProfile[sourceKey] === 'string' ? storeProfile[sourceKey] : '';
				targetField.value = value;
				scheduleRender();
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var config = window.wpSmallBusinessInvoicePreview || {};
		var frame = document.getElementById('wp-small-business-invoice-preview-frame');

		if (!frame) {
			return;
		}

		var timerId = null;
		var scheduleRender = function () {
			if (timerId) {
				window.clearTimeout(timerId);
			}
			timerId = window.setTimeout(function () {
				renderPreview(frame, config);
				renderNumberingSample(config);
			}, 120);
		};

		document.querySelectorAll('.wp-small-business-preview-field').forEach(function (field) {
			field.addEventListener('input', scheduleRender);
			field.addEventListener('change', scheduleRender);
		});

		initLogoMediaPicker(config, scheduleRender);
		initStoreFieldRefresh(config, scheduleRender);
		initTemplateSelectorNavigation();
		renderPreview(frame, config);
		renderNumberingSample(config);
		fitPreviewFrame(frame);

		window.addEventListener('resize', function () {
			fitPreviewFrame(frame);
		});
		if (typeof ResizeObserver !== 'undefined') {
			var previewResizeObserver = new ResizeObserver(function () {
				fitPreviewFrame(frame);
			});
			var previewColumn = frame.closest('.wp-small-business-invoice-settings-preview-column');
			if (previewColumn) {
				previewResizeObserver.observe(previewColumn);
			}
		}
	});
})();
