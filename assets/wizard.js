(function () {
	'use strict';

	var container = document.getElementById('epc-wizard-partners');
	var addButton = document.getElementById('epc-add-partner');
	var template = document.getElementById('epc-partner-row-template');

	if (!container || !addButton || !template) {
		return;
	}

	var index = container.querySelectorAll('.epc-wizard-partner-row').length || 1;
	addButton.addEventListener('click', function () {
		var html = template.innerHTML.replace(/__INDEX__/g, String(index));
		index += 1;
		container.insertAdjacentHTML('beforeend', html);
	});

	container.addEventListener('click', function (event) {
		if (event.target && event.target.classList.contains('epc-remove-partner')) {
			event.preventDefault();
			var rows = container.querySelectorAll('.epc-wizard-partner-row');
			if (rows.length > 1) {
				event.target.closest('.epc-wizard-partner-row').remove();
			}
		}
	});
})();
