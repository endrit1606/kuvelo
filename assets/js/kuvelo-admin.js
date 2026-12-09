/* Kuvelo — admin page. */
(function ($) {
	'use strict';
	var L = window.KUVELO_ADMIN || {};

	$(function () {
		/* Image picker */
		var frame = null;
		var $id = $('#kuvelo-image-id');
		var $prev = $('#kuvelo-image-preview');
		var $remove = $('#kuvelo-image-remove');

		$('#kuvelo-image-choose').on('click', function (e) {
			e.preventDefault();
			if (!window.wp || !wp.media) { return; }
			if (!frame) {
				frame = wp.media({ title: L.chooseImage, button: { text: L.useImage }, library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					if (!a || !a.id || a.type !== 'image') { return; }
					var url = (a.sizes && a.sizes.medium) ? a.sizes.medium.url : a.url;
					$id.val(String(parseInt(a.id, 10) || 0));
					var img = document.createElement('img');
					img.src = url;
					img.alt = '';
					$prev.empty().append(img).addClass('has-image');
					$remove.prop('hidden', false);
				});
			}
			frame.open();
		});

		$remove.on('click', function (e) {
			e.preventDefault();
			$id.val('0');
			$prev.empty().removeClass('has-image');
			$remove.prop('hidden', true);
		});

		/* Countries: search + chips */
		var $list = $('#kuvelo-countries');
		var $chips = $('#kuvelo-chips');

		function renderChips() {
			$chips.empty();
			var $checked = $list.find('input:checked');
			if (!$checked.length) {
				$chips.append($('<span class="kuvelo-muted"/>').text(L.noneChosen));
				return;
			}
			$checked.each(function () {
				var input = this;
				var $chip = $('<button type="button" class="kuvelo-chip"/>');
				$chip.text($(input).data('label') + ' (' + input.value + ')');
				$chip.append($('<span aria-hidden="true"> ×</span>'));
				$chip.on('click', function () {
					input.checked = false;
					renderChips();
				});
				$chips.append($chip);
			});
		}
		$list.on('change', 'input', renderChips);
		renderChips();

		$('#kuvelo-country-search').on('input', function () {
			var q = String(this.value || '').toLowerCase().trim();
			$list.children('label').each(function () {
				var name = String($(this).data('name') || '');
				this.hidden = q !== '' && name.indexOf(q) === -1;
			});
		}).on('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); }
		});

		/* Opacity output */
		$('#kuvelo-op').on('input', function () { $('#kuvelo-op-out').text(this.value); });

		/* Copy embed snippet */
		$('#kuvelo-copy-snippet').on('click', function () {
			var ta = document.getElementById('kuvelo-snippet');
			var $b = $(this);
			var done = function () {
				var t = $b.text();
				$b.text(L.copied);
				setTimeout(function () { $b.text(t); }, 1500);
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(ta.value).then(done, function () { ta.select(); document.execCommand('copy'); done(); });
			} else {
				ta.select();
				document.execCommand('copy');
				done();
			}
		});

		/* Confirm buttons */
		$('.kuvelo-confirm').on('click', function (e) {
			if (!window.confirm($(this).data('confirm'))) { e.preventDefault(); }
		});

		/* Live preview */
		var $res = $('#kuvelo-preview-result');
		$('#kuvelo-preview-btn').on('click', function () {
			if (!window.KuveloPopup) { return; }
			var country = $('#kuvelo-preview-country').val();
			$res.removeClass('is-yes is-no').addClass('is-visible').text(L.previewWait);
			window.KuveloPopup.preview(country).then(function (r) {
				var where = (r.country || '?') + (r.source ? ' [' + r.source + ']' : '');
				if (r.show) {
					$res.addClass('is-yes').text(L.previewYes + ' — ' + where);
				} else if (r.reason === 'country' || r.reason === 'no-image') {
					$res.addClass('is-no').text(L.previewNo + ' — ' + where + (r.reason === 'no-image' ? ' (no image)' : ''));
				} else {
					$res.addClass('is-no').text(L.previewErr);
				}
			}).catch(function () {
				$res.addClass('is-no').text(L.previewErr);
			});
		});
	});
})(jQuery);
