(function ($) {
	'use strict';

	$(document).on('click', '[data-epc-media-picker]', function (event) {
		event.preventDefault();
		var target = $('#' + $(this).data('target'));
		var frame = wp.media({
			title: epcMediaL10n.title,
			button: { text: epcMediaL10n.button },
			multiple: false,
			library: { type: 'image' }
		});
		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			target.val(attachment.id);
			$('#epc-project-logo-preview').attr('src', attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url);
		});
		frame.open();
	});

	$(document).on('click', '[data-epc-media-clear]', function (event) {
		event.preventDefault();
		$('#' + $(this).data('target')).val('');
		$('#epc-project-logo-preview').attr('src', '');
	});
})(jQuery);
