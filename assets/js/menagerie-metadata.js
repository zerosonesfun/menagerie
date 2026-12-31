(function () {
	'use strict';

	var cfg = window.MenagerieMetadata || {};

	function text(value) {
		return value == null ? '' : String(value);
	}

	function statusLabel(status, hasLocation) {
		if (status === 'clean') {
			return cfg.strings && cfg.strings.clean ? cfg.strings.clean : 'GPS removed and verified.';
		}
		if (status === 'failed' || status === 'unverified' || status === 'quarantined') {
			return cfg.strings && cfg.strings.failed ? cfg.strings.failed : 'GPS could not be verified as removed.';
		}
		if (hasLocation) {
			return cfg.strings && cfg.strings.present ? cfg.strings.present : 'This file still contains location metadata.';
		}
		return cfg.strings && cfg.strings.none ? cfg.strings.none : 'No location metadata found in this file.';
	}

	function renderGroup(title, rows) {
		var html = '<h3>' + title + '</h3>';
		if (!rows || !rows.length) {
			html += '<p class="menagerie-metadata-empty">' + text(cfg.strings && cfg.strings.empty ? cfg.strings.empty : 'None') + '</p>';
			return html;
		}
		html += '<table class="widefat striped"><tbody>';
		rows.forEach(function (row) {
			html += '<tr' + (row.gps ? ' class="menagerie-metadata-gps"' : '') + '><th scope="row"></th><td></td></tr>';
		});
		html += '</tbody></table>';
		var wrap = document.createElement('div');
		wrap.innerHTML = html;
		var trs = wrap.querySelectorAll('tr');
		rows.forEach(function (row, index) {
			if (!trs[index]) {
				return;
			}
			trs[index].querySelector('th').textContent = text(row.name);
			trs[index].querySelector('td').textContent = text(row.value);
		});
		return wrap.innerHTML;
	}

	function render(panel, data) {
		var html = '<p><strong>' + text(cfg.strings && cfg.strings.status ? cfg.strings.status : 'Privacy status') + ':</strong> ' + statusLabel(data.gpsStatus, data.hasLocation) + '</p>';
		if (data.gpsError) {
			html += '<p class="menagerie-metadata-error"></p>';
		}
		if (!data.readable) {
			html += '<p class="menagerie-metadata-error"></p>';
		}
		html += '<p>' + text(data.format) + ' · ' + text(data.width) + '×' + text(data.height) + '</p>';
		html += renderGroup('EXIF', data.exif);
		html += renderGroup('XMP', data.xmp);
		html += renderGroup('IPTC', data.iptc);
		panel.innerHTML = html;
		var errors = panel.querySelectorAll('.menagerie-metadata-error');
		var errorIndex = 0;
		if (data.gpsError && errors[errorIndex]) {
			errors[errorIndex].textContent = text(data.gpsError);
			errorIndex += 1;
		}
		if (!data.readable && errors[errorIndex]) {
			errors[errorIndex].textContent = text(data.error || (cfg.strings && cfg.strings.unreadable) || 'Metadata could not be read.');
		}
		panel.hidden = false;
	}

	function panelFor(button) {
		var host = button.closest('.compat-field-menagerie_metadata, .menagerie-metadata-box, td, .media-modal');
		var panel = host ? host.querySelector('.menagerie-metadata-panel') : null;
		if (panel) {
			return panel;
		}
		panel = document.createElement('div');
		panel.className = 'menagerie-metadata-panel';
		panel.hidden = true;
		button.insertAdjacentElement('afterend', panel);
		return panel;
	}

	function load(button) {
		var id = button.getAttribute('data-attachment-id');
		if (!id || !cfg.ajaxUrl) {
			return;
		}
		var panel = panelFor(button);
		panel.hidden = false;
		panel.textContent = cfg.strings && cfg.strings.loading ? cfg.strings.loading : 'Loading metadata…';

		var body = new window.FormData();
		body.append('action', 'menagerie_attachment_metadata');
		body.append('nonce', cfg.nonce || '');
		body.append('attachment_id', id);

		window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		}).then(function (response) {
			return response.json();
		}).then(function (payload) {
			if (!payload || !payload.success || !payload.data) {
				panel.textContent = cfg.strings && cfg.strings.error ? cfg.strings.error : 'Metadata could not be loaded.';
				return;
			}
			render(panel, payload.data);
		}).catch(function () {
			panel.textContent = cfg.strings && cfg.strings.error ? cfg.strings.error : 'Metadata could not be loaded.';
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('.menagerie-view-metadata');
		if (!button) {
			return;
		}
		event.preventDefault();
		load(button);
	});
})();
