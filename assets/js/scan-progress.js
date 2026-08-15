/* global erdoCRAGuard, jQuery */
(function ($) {
	'use strict';

	/**
	 * Kick off a compliance scan via AJAX.
	 * Handles the progress bar and redirects to scan results on completion.
	 */
	function runScan($btn, frameworks) {
		var $progress = $('.erdo-craguard-scan-progress');
		var $fill     = $progress.find('.erdo-craguard-scan-progress__fill');
		var $label    = $progress.find('.erdo-craguard-scan-progress__label');

		// Lock the button and show progress bar.
		$btn.prop('disabled', true).addClass('erdo-craguard-btn--loading');
		$progress.show().attr('aria-hidden', 'false');
		$fill.css('width', '5%');
		$label.text(erdoCRAGuard.strings.scanning);

		// Animate the bar to ~80% while waiting (real completion sets 100%).
		animateProgress($fill, 80, 12000);

		$.ajax({
			url:    erdoCRAGuard.ajaxUrl,
			method: 'POST',
			data:   {
				action:     'erdo_craguard_run_scan',
				nonce:      erdoCRAGuard.nonces.runScan,
				frameworks: frameworks || ['cra', 'gdpr', 'nis2']
			},
			timeout: 120000  // 2-minute timeout for large installs
		})
		.done(function (response) {
			if (response.success) {
				$fill.css({ transition: 'width 0.3s ease', width: '100%' });
				$label.text(erdoCRAGuard.strings.scanDone);

				setTimeout(function () {
					// Redirect to scan results page.
					window.location.href = addQueryArg(
						'page', 'erdo-craguard-scan-results',
						getAdminUrl()
					);
				}, 800);
			} else {
				showScanError($btn, $progress, $label, response.data && response.data.message);
			}
		})
		.fail(function (xhr) {
			var msg = xhr.status === 409
				? 'A scan is already in progress. Please wait a moment and try again.'
				: erdoCRAGuard.strings.scanFailed;
			showScanError($btn, $progress, $label, msg);
		});
	}

	/** Animate the progress fill bar smoothly toward a target width. */
	function animateProgress($fill, targetPct, durationMs) {
		$fill.css({ transition: 'width ' + durationMs + 'ms linear', width: targetPct + '%' });
	}

	/**
	 * Reset UI and display an error notice.
	 * Shows a dismissible WP admin notice near the progress bar instead of
	 * briefly flashing text inside the bar (which was too easy to miss).
	 */
	function showScanError($btn, $progress, $label, message) {
		var $fill = $progress.find('.erdo-craguard-scan-progress__fill');

		// Stop the fill animation and reset width so the next scan starts fresh.
		$fill.css({ transition: 'none', width: '0%' });
		$label.text('').removeClass('erdo-craguard-scan-progress__label--error');
		$progress.hide().attr('aria-hidden', 'true');

		// Re-enable the button right away so the user can retry.
		$btn.prop('disabled', false).removeClass('erdo-craguard-btn--loading');

		// Remove any leftover notice from a previous error before inserting a new one.
		$('.erdo-craguard-scan-error-notice').remove();

		var errorText = message || erdoCRAGuard.strings.scanFailed;
		var $notice = $(
			'<div class="notice notice-error is-dismissible erdo-craguard-scan-error-notice" style="margin:12px 0;">' +
			'<p>' + $('<span>').text(errorText).html() + '</p>' +
			'</div>'
		);

		// Insert right after the progress bar so it appears near the Scan Now button.
		$progress.after($notice);

		// Auto-dismiss after 10 seconds.
		setTimeout(function () {
			$notice.fadeOut(300, function () { $(this).remove(); });
		}, 10000);
	}

	/** Build an admin.php URL with a query arg appended. */
	function addQueryArg(key, value, base) {
		var sep = base.indexOf('?') === -1 ? '?' : '&';
		return base + sep + encodeURIComponent(key) + '=' + encodeURIComponent(value);
	}

	/** Return the admin-ajax.php base URL as admin.php. */
	function getAdminUrl() {
		return erdoCRAGuard.ajaxUrl.replace('admin-ajax.php', 'admin.php');
	}

	// Bind to all scan buttons across plugin pages.
	$(document).on('click', '.erdo-craguard-scan-btn', function (e) {
		e.preventDefault();

		if ($(this).prop('disabled')) {
			return;
		}

		// Collect active frameworks from nonce data attribute or default.
		var frameworks = $(this).data('frameworks') || ['cra', 'gdpr', 'nis2'];
		runScan($(this), frameworks);
	});

}(jQuery));
