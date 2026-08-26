/**
 * Scan progress polling and status notices.
 *
 * @package Erdo_CRAGuard
 */

/* global erdo_craguard, jQuery */
(function ($) {
	'use strict';

	var heartbeatTimer = null;
	var cooldownTimer  = null;
	var noticeTimer    = null;

	// ── Entry point ──────────────────────────────────────────────────────────

	// If the page loaded with a cooldown already in progress (PHP rendered a
	// disabled button with data-cooldown), start the JS countdown immediately.
	$(
		function () {
			var $btn      = $( '.erdo-craguard-scan-btn' ).first();
			var remaining = parseInt( $btn.data( 'cooldown' ), 10 ) || 0;
			if (remaining > 0) {
				startCooldown( $btn, remaining );
			}
		}
	);

	$( document ).on(
		'click',
		'.erdo-craguard-scan-btn',
		function (e) {
			e.preventDefault();
			if ($( this ).prop( 'disabled' )) {
				return; }
			runScan( $( this ), $( this ).data( 'frameworks' ) || ['cra', 'gdpr', 'nis2'] );
		}
	);

	// ── Scan flow ─────────────────────────────────────────────────────────────

	function runScan($btn, frameworks) {
		var $progress = $( '.erdo-craguard-scan-progress' );
		var $fill     = $progress.find( '.erdo-craguard-scan-progress__fill' );
		var $label    = $progress.find( '.erdo-craguard-scan-progress__label' );

		clearNotice();

		$btn.prop( 'disabled', true ).addClass( 'erdo-craguard-btn--loading' );
		$progress.show().attr( 'aria-hidden', 'false' );
		$fill.css( { transition: 'none', width: '0%' } );

		// Start: 5% immediately, then animate to 70% over 10s.
		setTimeout(
			function () {
				$fill.css( 'width', '5%' ); },
			50
		);
		setTimeout(
			function () {
				$fill.css( { transition: 'width 10s linear', width: '70%' } );
			},
			100
		);

		// After 10s: enter heartbeat (scan still running).
		setTimeout(
			function () {
				$label.text( 'Still scanning… large installs may take a minute.' );
				startHeartbeat( $fill );
			},
			10500
		);

		$.ajax(
			{
				url:     erdo_craguard.ajaxUrl,
				method:  'POST',
				data: {
					action:     'erdo_craguard_run_scan',
					nonce:      erdo_craguard.nonces.runScan,
					frameworks: frameworks
				},
				timeout: 300000
			}
		)
		.done(
			function (res) {
				stopHeartbeat();
				if (res.success) {
					$fill.css( { transition: 'width 0.4s ease', width: '100%' } );
					$label.text( erdo_craguard.strings.scanDone );

					// Re-enable button after redirect timeout (safety net).
					$btn.prop( 'disabled', false ).removeClass( 'erdo-craguard-btn--loading' );

					// Start cooldown on button.
					if (res.data && res.data.cooldown_seconds) {
						startCooldown( $btn, res.data.cooldown_seconds );
					}

					setTimeout(
						function () {
							$progress.hide().attr( 'aria-hidden', 'true' );
							window.location.href = buildScanResultsUrl();
						},
						700
					);
				} else {
					var cooldown = res.data && res.data.cooldown_seconds ? res.data.cooldown_seconds : 0;
					showError( $btn, $progress, $label, res.data && res.data.message, cooldown );
				}
			}
		)
		.fail(
			function (xhr) {
				stopHeartbeat();
				var msg, cooldown = 0;
				if (xhr.status === 429 && xhr.responseJSON && xhr.responseJSON.data) {
					msg      = xhr.responseJSON.data.message;
					cooldown = xhr.responseJSON.data.cooldown_seconds || 0;
				} else if (xhr.status === 409) {
					msg = 'A scan is already in progress. Please wait a moment.';
				} else if (xhr.statusText === 'timeout') {
					msg = 'Scan timed out. It may still be running — check back in a minute.';
				} else {
					msg = erdo_craguard.strings.scanFailed;
				}
				showError( $btn, $progress, $label, msg, cooldown );
			}
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	function startHeartbeat($fill) {
		var up = true;
		function beat() {
			$fill.css( { transition: 'width 1.8s ease-in-out', width: (up ? 76 : 68) + '%' } );
			up             = ! up;
			heartbeatTimer = setTimeout( beat, 1900 );
		}
		beat();
	}

	function stopHeartbeat() {
		if (heartbeatTimer) {
			clearTimeout( heartbeatTimer ); heartbeatTimer = null; }
	}

	/**
	 * Start a visual cooldown on the Scan Now button with a live countdown.
	 *
	 * @param {jQuery} $btn
	 * @param {number} seconds  Remaining cooldown in seconds.
	 */
	function startCooldown($btn, seconds) {
		if (cooldownTimer) {
			clearTimeout( cooldownTimer ); }
		var remaining = seconds;
		var origText  = $btn.text().trim();

		function tick() {
			if (remaining <= 0) {
				$btn.prop( 'disabled', false ).text( origText );
				return;
			}
			var m = Math.floor( remaining / 60 );
			var s = remaining % 60;
			$btn.prop( 'disabled', true ).text(
				'Next scan in ' + m + ':' + (s < 10 ? '0' : '') + s
			);
			remaining--;
			cooldownTimer = setTimeout( tick, 1000 );
		}
		tick();
	}

	/**
	 * Hide progress bar, re-enable button (with optional cooldown),
	 * show auto-dismissing error notice.
	 */
	function showError($btn, $progress, $label, message, cooldownSeconds) {
		stopHeartbeat();
		$progress.find( '.erdo-craguard-scan-progress__fill' ).css( 'width', '0%' );
		$progress.hide().attr( 'aria-hidden', 'true' );
		$label.removeClass( 'erdo-craguard-scan-progress__label--error' );

		if (cooldownSeconds && cooldownSeconds > 0) {
			startCooldown( $btn, cooldownSeconds );
		} else {
			$btn.prop( 'disabled', false ).removeClass( 'erdo-craguard-btn--loading' );
		}

		// Auto-dismissing notice (8 seconds).
		clearNotice();
		var msg     = message || erdo_craguard.strings.scanFailed;
		var $notice = $(
			'<div id="erdo-craguard-scan-notice" class="notice notice-error is-dismissible" style="margin-top:12px;">' +
			'<p>' + $( '<span>' ).text( msg ).html() + '</p>' +
			'</div>'
		);
		$( '.erdo-craguard-scan-progress' ).after( $notice );

		// Auto-dismiss after 8s.
		noticeTimer = setTimeout( clearNotice, 8000 );

		// Manual dismiss.
		$notice.on( 'click', '.notice-dismiss, p', clearNotice );
	}

	function clearNotice() {
		if (noticeTimer) {
			clearTimeout( noticeTimer ); noticeTimer = null; }
		$( '#erdo-craguard-scan-notice' ).remove();
	}

	function buildScanResultsUrl() {
		var base = erdo_craguard.ajaxUrl.replace( 'admin-ajax.php', 'admin.php' );
		var sep  = base.indexOf( '?' ) === -1 ? '?' : '&';
		return base + sep + 'page=erdo-craguard-scan-results';
	}

}(jQuery));
