/* AisleBell storefront: cache-proof signup (token fetched on demand). */
(function ($) {
	'use strict';

	var cfg = window.aislebellForm || {};
	var token = null;
	var tokenAt = 0;
	var pending = null;

	function fetchToken() {
		if (pending) {
			return pending;
		}
		pending = window.fetch(cfg.restUrl + 'token', { credentials: 'same-origin', cache: 'no-store' })
			.then(function (res) { return res.json(); })
			.then(function (data) {
				token = data && data.token ? data.token : null;
				tokenAt = Date.now();
				pending = null;
				return token;
			})
			.catch(function () {
				pending = null;
				return null;
			});
		return pending;
	}

	function ready() {
		// Make sure the token is at least minAge seconds old before posting.
		var wait = Math.max(0, (cfg.minAge || 1) * 1000 + 150 - (Date.now() - tokenAt));
		return (token ? Promise.resolve(token) : fetchToken()).then(function (t) {
			wait = Math.max(0, (cfg.minAge || 1) * 1000 + 150 - (Date.now() - tokenAt));
			return new Promise(function (resolve) { setTimeout(function () { resolve(t); }, wait); });
		});
	}

	function say($form, text, isError) {
		$form.find('.aislebell-message').text(text).prop('hidden', false).toggleClass('is-error', !!isError);
	}

	function channelFrom($form) {
		if ($form.find('.aislebell-whatsapp-consent').is(':checked')) {
			return 'whatsapp';
		}
		if ($form.find('.aislebell-sms-consent').is(':checked')) {
			return 'sms';
		}
		return 'email';
	}

	function submit($form) {
		var $button = $form.find('.aislebell-submit');
		var label = $button.text();
		$button.prop('disabled', true).text(cfg.i18n.sending);

		ready().then(function (t) {
			var body = new window.FormData($form[0]);
			body.set('token', t || '');
			body.set('preferred_channel', channelFrom($form));
			body.set('consent', $form.find('.aislebell-consent-input').length ? ($form.find('.aislebell-consent-input').is(':checked') ? '1' : '0') : '1');
			['whatsapp_consent', 'sms_consent'].forEach(function (name) {
				var $box = $form.find('.aislebell-' + name.replace('_', '-'));
				if ($box.length) {
					body.set(name, $box.is(':checked') ? '1' : '0');
				}
			});
			return window.fetch(cfg.restUrl + 'subscribe', { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' })
				.then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); });
		}).then(function (result) {
			var msg = (result.data && result.data.message) || cfg.i18n.error;
			say($form, msg, !result.ok);
			if (result.data && result.data.code && 0 === String(result.data.code).indexOf('aislebell_token')) {
				token = null;
			}
			if (result.ok) {
				$form.find('.aislebell-email, .aislebell-phone').val('');
				$form.find('input[type="checkbox"]').prop('checked', false);
			}
		}).catch(function () {
			say($form, cfg.i18n.error, true);
		}).then(function () {
			$button.prop('disabled', false).text(label);
		});
	}

	// Fetch a token as soon as the shopper shows intent; nothing is fetched for passers-by.
	$(document).on('focusin pointerenter', '.aislebell-form', function () {
		if (!token) {
			fetchToken();
		}
	});

	$(document).on('submit', '.aislebell-form form', function (e) {
		e.preventDefault();
		submit($(this));
	});

	$(document).on('found_variation', 'form.variations_form', function (event, variation) {
		var $wrap = $(this).closest('.product').find('.aislebell-form');
		if (!$wrap.length) {
			return;
		}
		var soldOut = variation && variation.aislebell_oos;
		$wrap.prop('hidden', !soldOut);
		$wrap.find('.aislebell-variation-id').val(soldOut ? variation.variation_id : 0);
	});

	$(document).on('reset_data', 'form.variations_form', function () {
		var $wrap = $(this).closest('.product').find('.aislebell-form');
		$wrap.prop('hidden', true);
		$wrap.find('.aislebell-variation-id').val(0);
	});
})(jQuery);
