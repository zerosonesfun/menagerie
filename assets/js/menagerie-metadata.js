(function () {
	'use strict';

	var cfg = window.MenagerieMetadata || {};

	function text(value) {
		return value == null ? '' : String(value);
	}

	function stringOr(key, fallback) {
		return cfg.strings && cfg.strings[key] ? cfg.strings[key] : fallback;
	}

	function statusLabel(status, hasLocation) {
		if (status === 'clean') {
			return stringOr('clean', 'GPS removed and verified.');
		}
		if (status === 'failed' || status === 'unverified' || status === 'quarantined') {
			return stringOr('failed', 'GPS could not be verified as removed.');
		}
		if (hasLocation) {
			return stringOr('present', 'This file still contains location metadata.');
		}
		return stringOr('none', 'No location metadata found in this file.');
	}

	function appendGroup(panel, title, rows) {
		var heading = document.createElement('h3');
		heading.textContent = title;
		panel.appendChild(heading);

		if (!rows || !rows.length) {
			var empty = document.createElement('p');
			empty.className = 'menagerie-metadata-empty';
			empty.textContent = stringOr('empty', 'None');
			panel.appendChild(empty);
			return;
		}

		var table = document.createElement('table');
		table.className = 'widefat striped';
		var tbody = document.createElement('tbody');
		rows.forEach(function (row) {
			var tr = document.createElement('tr');
			if (row && row.gps) {
				tr.className = 'menagerie-metadata-gps';
			}
			var th = document.createElement('th');
			th.scope = 'row';
			th.textContent = text(row && row.name);
			var td = document.createElement('td');
			td.textContent = text(row && row.value);
			tr.appendChild(th);
			tr.appendChild(td);
			tbody.appendChild(tr);
		});
		table.appendChild(tbody);
		panel.appendChild(table);
	}

	function appendError(panel, message) {
		var error = document.createElement('p');
		error.className = 'menagerie-metadata-error';
		error.textContent = text(message);
		panel.appendChild(error);
	}

	function render(panel, data) {
		panel.textContent = '';

		var status = document.createElement('p');
		var strong = document.createElement('strong');
		strong.textContent = stringOr('status', 'Privacy status') + ':';
		status.appendChild(strong);
		status.appendChild(document.createTextNode(' ' + statusLabel(data.gpsStatus, data.hasLocation)));
		panel.appendChild(status);

		if (data.gpsError) {
			appendError(panel, data.gpsError);
		}
		if (!data.readable) {
			appendError(panel, data.error || stringOr('unreadable', 'Metadata could not be read.'));
		}

		var facts = document.createElement('p');
		facts.textContent = text(data.format) + ' · ' + text(data.width) + '×' + text(data.height);
		panel.appendChild(facts);

		appendGroup(panel, 'EXIF', data.exif);
		appendGroup(panel, 'XMP', data.xmp);
		appendGroup(panel, 'IPTC', data.iptc);
		panel.hidden = false;
	}

	function panelFor(button) {
		var host = button.closest('.compat-field-menagerie_metadata, td, .media-modal');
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
		panel.textContent = stringOr('loading', 'Loading metadata…');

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
				panel.textContent = stringOr('error', 'Metadata could not be loaded.');
				return;
			}
			render(panel, payload.data);
		}).catch(function () {
			panel.textContent = stringOr('error', 'Metadata could not be loaded.');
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
