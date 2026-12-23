(function () {
	'use strict';
	var data = window.epcKanbanData || {};

	function post(action, payload) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', data.nonce || '');
		Object.keys(payload).forEach(function (key) { body.append(key, payload[key]); });
		return fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (response) { return response.json(); });
	}

	var form = document.getElementById('epc-card-form');
	if (form) {
		var type = document.getElementById('epc-card-type');
		var taskRows = form.querySelectorAll('.epc-task-fields');
		var transRows = form.querySelectorAll('.epc-translation-fields');
		function toggleType() {
			var isTranslation = type && type.value === 'translation';
			taskRows.forEach(function (row) { row.style.display = isTranslation ? 'none' : ''; });
			transRows.forEach(function (row) { row.style.display = isTranslation ? '' : 'none'; });
			var dueField = document.getElementById('epc-due-date');
			if (dueField) {
				if (isTranslation) { dueField.min = ''; dueField.max = ''; } else { dueField.dispatchEvent(new Event('epc-refresh-period')); }
			}
		}
		if (type) { type.addEventListener('change', toggleType); toggleType(); }

		var deliverable = document.getElementById('epc-deliverable-id');
		var due = document.getElementById('epc-due-date');
		function applyPeriod(fillDefault) {
			if (!due) { return; }
			var id = deliverable ? deliverable.value : '';
			var period = (data.deliverables && data.deliverables[id]) ? data.deliverables[id] : { start: '', end: '' };
			due.min = period.start || '';
			due.max = period.end || '';
			if (fillDefault && !due.value && period.end) { due.value = period.end; }
			if (due.value) {
				if (period.start && due.value < period.start) { due.value = period.start; }
				if (period.end && due.value > period.end) { due.value = period.end; }
			}
		}
		if (deliverable) {
			deliverable.addEventListener('change', function () { applyPeriod(true); });
			applyPeriod(true);
		}
		if (due) { due.addEventListener('epc-refresh-period', function () { applyPeriod(false); }); }

		var rows = document.getElementById('epc-checklist-rows');
		var template = document.getElementById('epc-checklist-template');
		var add = document.getElementById('epc-add-checklist');
		var nextIndex = rows ? rows.children.length : 0;
		if (add && rows && template) {
			add.addEventListener('click', function () {
				var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
				var wrapper = document.createElement('div');
				wrapper.innerHTML = html.trim();
				if (wrapper.firstElementChild) { rows.appendChild(wrapper.firstElementChild); }
			});
		}
		if (rows) {
			rows.addEventListener('click', function (event) {
				if (event.target.classList.contains('epc-remove-checklist')) {
					event.preventDefault();
					var row = event.target.closest('.epc-checklist-row');
					if (row) { row.remove(); }
				}
			});
		}
	}

	document.querySelectorAll('.epc-check-item').forEach(function (checkbox) {
		checkbox.addEventListener('change', function () {
			checkbox.disabled = true;
			post('epc_kanban_toggle_check', {
				card: checkbox.dataset.card,
				item: checkbox.dataset.item,
				checked: checkbox.checked ? '1' : '0'
			}).then(function (json) {
				if (!json || !json.success) { throw new Error('failed'); }
				var box = checkbox.closest('.epc-checklist');
				var progress = box ? box.querySelector('.epc-checklist-progress strong') : null;
				var bar = box ? box.querySelector('.epc-progress span') : null;
				if (progress) { progress.textContent = json.data.done + '/' + json.data.total; }
				if (bar) { bar.style.width = json.data.percent + '%'; }
			}).catch(function () {
				checkbox.checked = !checkbox.checked;
				window.alert((data.i18n && data.i18n.error) ? data.i18n.error : 'Error');
			}).then(function () { checkbox.disabled = false; });
		});
	});

	document.querySelectorAll('.epc-card-status').forEach(function (select) {
		select.addEventListener('change', function () {
			select.disabled = true;
			post('epc_kanban_move_status', { card: select.dataset.card, status: select.value }).then(function (json) {
				if (!json || !json.success) { throw new Error('failed'); }
				var card = select.closest('.epc-kanban-card');
				if (card) { card.dataset.status = select.value; }
			}).catch(function () {
				window.alert((data.i18n && data.i18n.error) ? data.i18n.error : 'Error');
			}).then(function () { select.disabled = false; });
		});
	});
})();
