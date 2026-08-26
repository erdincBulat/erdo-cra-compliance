/**
 * Admin dashboard interactions: document generation, PDF download, checklist.
 *
 * @package Erdo_CRAGuard
 */

/* global erdo_craguard, jQuery */
(function ($) {
	'use strict';

	/* ── Developer Tools — document generation ───────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-generate-doc-btn',
		function (e) {
			e.preventDefault();

			var $btn    = $( this );
			var docType = $btn.data( 'doc-type' );
			var $output = $( '#erdo-craguard-doc-output-' + docType );
			var $wrap   = $output.closest( '.erdo-craguard-tool-output' );

			if ($btn.prop( 'disabled' )) {
				return;
			}

			$btn.prop( 'disabled', true ).text( erdo_craguard.strings.generating );

			$.ajax(
				{
					url:    erdo_craguard.ajaxUrl,
					method: 'POST',
					data:   {
						action:   'erdo_craguard_generate_doc',
						nonce:    erdo_craguard.nonces.generateDoc,
						doc_type: docType
					}
				}
			)
			.done(
				function (response) {
					if (response.success && response.data && response.data.content) {
						$output.val( response.data.content );
						$wrap.addClass( 'is-visible' );
						$btn.text( 'Regenerate' );
					} else {
						$output.val( (response.data && response.data.message) || 'Generation failed.' );
						$wrap.addClass( 'is-visible' );
						$btn.text( 'Generate' );
					}
					$btn.prop( 'disabled', false );
				}
			)
			.fail(
				function () {
					$output.val( 'Request failed. Please try again.' );
					$wrap.addClass( 'is-visible' );
					$btn.prop( 'disabled', false ).text( 'Generate' );
				}
			);
		}
	);

	/* ── PDF report download ─────────────────────────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-pdf-btn',
		function (e) {
			e.preventDefault();

			var $btn         = $( this );
			var originalHtml = $btn.html();

			$btn.prop( 'disabled', true ).html(
				'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> Generating…'
			);

			$.post(
				erdo_craguard.ajaxUrl,
				{
					action: 'erdo_craguard_download_pdf',
					nonce:  $btn.data( 'nonce' )
				}
			)
			.done(
				function (res) {
					if (res.success && res.data && res.data.token) {
						var serveUrl = erdo_craguard.ajaxUrl +
						'?action=erdo_craguard_serve_pdf' +
						'&token=' + encodeURIComponent( res.data.token ) +
						'&_wpnonce=' + encodeURIComponent( res.data.serve_nonce );
						var a        = document.createElement( 'a' );
						a.href       = serveUrl;
						a.download   = res.data.filename || 'cra-compliance-report.pdf';
						document.body.appendChild( a );
						a.click();
						document.body.removeChild( a );
					} else {
						var msg = (res.data && res.data.message) ? res.data.message : 'PDF generation failed.';
						// Simple failure fallback; no toast/notice system in this admin screen.
						window.alert( msg );
					}
				}
			)
			.fail(
				function () {
					// Simple failure fallback; no toast/notice system in this admin screen.
					window.alert( 'PDF generation failed. Please try again.' );
				}
			)
			.always(
				function () {
					$btn.prop( 'disabled', false ).html( originalHtml );
				}
			);
		}
	);

	/* ── Download document ────────────────────────────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-download-btn',
		function (e) {
			e.preventDefault();

			var $btn     = $( this );
			var target   = $btn.data( 'target' );
			var filename = $btn.data( 'filename' ) || 'document.txt';
			var content  = $( target ).val();

			if ( ! content) {
				return;
			}

			var mimeType = filename.slice( -5 ) === '.json'
			? 'application/json;charset=utf-8'
			: 'text/plain;charset=utf-8';

			var blob = new Blob( [content], { type: mimeType } );
			var url  = URL.createObjectURL( blob );
			var a    = document.createElement( 'a' );

			a.href     = url;
			a.download = filename;
			document.body.appendChild( a );
			a.click();
			document.body.removeChild( a );
			URL.revokeObjectURL( url );
		}
	);

	/* ── Copy-to-clipboard ───────────────────────────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-copy-btn',
		function (e) {
			e.preventDefault();

			var $btn    = $( this );
			var target  = $btn.data( 'target' );
			var $target = $( target );

			if ( ! $target.length) {
				return;
			}

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText( $target.val() ).then(
					function () {
						flashCopied( $btn );
					}
				);
			} else {
				$target.select();
				document.execCommand( 'copy' );
				flashCopied( $btn );
			}
		}
	);

	function escHtml(str) {
		return $( '<span>' ).text( String( str ) ).html();
	}

	function flashCopied($btn) {
		var original = $btn.text();
		$btn.text( 'Copied!' );
		setTimeout(
			function () {
				$btn.text( original ); },
			1500
		);
	}

	/* ── Patchstack — Test Connection ───────────────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-test-patchstack',
		function (e) {
			e.preventDefault();

			var $btn    = $( this );
			var $result = $btn.siblings( '.erdo-craguard-test-result' );

			$btn.prop( 'disabled', true ).text( 'Testing…' );
			$result.hide().removeClass( 'is-success is-error' );

			$.post(
				erdo_craguard.ajaxUrl,
				{
					action: 'erdo_craguard_patchstack_test',
					nonce:  erdo_craguard.nonces.patchstackTest
				}
			)
			.done(
				function (res) {
					var msg = res.data && res.data.message ? res.data.message : '';
					if (res.success) {
						$result.addClass( 'is-success' ).text( '✓ ' + msg ).show();
					} else {
						$result.addClass( 'is-error' ).text( '✗ ' + (msg || 'Connection failed.') ).show();
					}
				}
			)
			.fail(
				function () {
					$result.addClass( 'is-error' ).text( '✗ Request failed. Please try again.' ).show();
				}
			)
			.always(
				function () {
					$btn.prop( 'disabled', false ).text( 'Test Connection' );
				}
			);
		}
	);

	/* ── Incident Reports — Mark as Reported ───────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-ir-mark-btn',
		function (e) {
			e.preventDefault();

			var $btn    = $( this );
			var vulnKey = $btn.data( 'vuln-key' );
			var stage   = $btn.data( 'stage' );
			var nonce   = $btn.data( 'nonce' );
			var $stage  = $btn.closest( '.erdo-craguard-ir-stage' );

			$btn.prop( 'disabled', true ).text( 'Saving…' );

			$.post(
				erdo_craguard.ajaxUrl,
				{
					action:   'erdo_craguard_mark_reported',
					nonce:    nonce,
					vuln_key: vulnKey,
					stage:    stage
				}
			)
			.done(
				function (res) {
					if (res.success && res.data) {
						// Replace button with "Reported" label.
						var $content = $btn.closest( '.erdo-craguard-ir-stage__content' );
						$btn.remove();
						$content.append(
							'<div class="erdo-craguard-ir-stage__done-label">Reported: ' +
							escHtml( res.data.reported_at ) +
							'</div>'
						);
						// Update dot to done state.
						$stage
							.removeClass( 'erdo-craguard-ir-stage--pending erdo-craguard-ir-stage--urgent erdo-craguard-ir-stage--overdue' )
							.addClass( 'erdo-craguard-ir-stage--done' );
						var $dot = $stage.find( '.erdo-craguard-ir-stage__dot' );
						$dot.html(
							'<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>'
						);
						// Remove time-left badge.
						$stage.find( '.erdo-craguard-ir-stage__badge' ).remove();
					} else {
						$btn.prop( 'disabled', false ).text( 'Mark as Reported' );
						// Simple failure fallback; no toast/notice system in this admin screen.
						window.alert( (res.data && res.data.message) || 'Could not save. Please try again.' );
					}
				}
			)
			.fail(
				function () {
					$btn.prop( 'disabled', false ).text( 'Mark as Reported' );
					// Simple failure fallback; no toast/notice system in this admin screen.
					window.alert( 'Request failed. Please try again.' );
				}
			);
		}
	);

	/* ── Incident Reports — Generate Report Template ────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-ir-generate-btn',
		function (e) {
			e.preventDefault();

			var $btn    = $( this );
			var $card   = $btn.closest( '.erdo-craguard-ir-card' );
			var $output = $card.find( '.erdo-craguard-ir-report-output' );
			var $text   = $output.find( '.erdo-craguard-ir-report-text' );

			if ( ! $output.prop( 'hidden' )) {
				$output.prop( 'hidden', true );
				$btn.text( 'Generate Report Template' );
				return;
			}

			var plugin     = $card.data( 'plugin' ) || '';
			var version    = $card.data( 'version' ) || '';
			var cve        = $card.data( 'cve' ) || '';
			var cvss       = $card.data( 'cvss' ) || '—';
			var risk       = $card.data( 'risk' ) || '';
			var title      = $card.data( 'title' ) || 'Unknown vulnerability';
			var fixedIn    = $card.data( 'fixed-in' ) || '';
			var detectedAt = $card.data( 'detected-at' ) || '';

			var component = plugin + (version ? ' v' + version : '');
			var patchLine = fixedIn
			? 'Yes — update to version ' + fixedIn
			: 'No patch available yet';
			var now       = new Date().toISOString().replace( 'T', ' ' ).slice( 0, 16 ) + ' UTC';

			var report = [
			'VULNERABILITY INCIDENT REPORT',
			'CRA Article 14 / NIS2 Article 23',
			'Generated: ' + now,
			'',
			'VULNERABILITY DETAILS',
			'---------------------',
			'ID:                 ' + (cve || 'N/A'),
			'Title:              ' + title,
			'Affected Component: ' + component + ' (WordPress plugin)',
			'CVSS Score:         ' + cvss + ' (' + risk.toUpperCase() + ')',
			'Patch Available:    ' + patchLine,
			'Detection Date:     ' + detectedAt,
			'',
			'REPORTING TIMELINE',
			'------------------',
			'Early Warning (24h): [Date / Pending]',
			'Notification  (72h): [Date / Pending]',
			'Final Report (14d):  [Date / Pending]',
			'',
			'SITE INFORMATION',
			'----------------',
			'Site URL: ' + (window.location.origin || '[site URL]'),
			'',
			'IMPACT ASSESSMENT',
			'-----------------',
			'[Describe the potential impact on your systems and users.]',
			'',
			'ACTIONS TAKEN',
			'-------------',
			'[x] Vulnerability detected via automated scan',
			'[ ] Affected component disabled',
			'[ ] Patch applied (version: ' + (fixedIn || '___') + ')',
			'[ ] Alternative mitigation applied',
			'[ ] Users/customers notified if required',
			'',
			'CONTACT INFORMATION',
			'-------------------',
			'Name:  [Your name]',
			'Email: [Your email]',
			'Role:  [Your role / Site Administrator]',
			'',
			'NATIONAL CSIRT',
			'--------------',
			'Find your national CSIRT at:',
			'https://www.enisa.europa.eu/topics/incident-response/csirt-network',
			'',
			'---',
			'Generated by Erdo CRA Compliance Plugin',
			'This is a template. Verify with your legal/compliance team before submission.'
			].join( '\n' );

			$text.val( report );
			$output.prop( 'hidden', false );
			$btn.text( 'Hide Report Template' );
		}
	);

	/* ── Incident Reports — Copy template ───────────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-ir-copy-btn',
		function (e) {
			e.preventDefault();

			var $btn     = $( this );
			var $output  = $btn.closest( '.erdo-craguard-ir-report-output' );
			var $text    = $output.find( '.erdo-craguard-ir-report-text' );
			var $confirm = $output.find( '.erdo-craguard-ir-copy-confirm' );
			var content  = $text.val();

			if ( ! content) {
				return;
			}

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText( content ).then(
					function () {
						$confirm.prop( 'hidden', false );
						setTimeout(
							function () {
								$confirm.prop( 'hidden', true ); },
							1500
						);
					}
				);
			} else {
				$text.select();
				document.execCommand( 'copy' );
				$confirm.prop( 'hidden', false );
				setTimeout(
					function () {
						$confirm.prop( 'hidden', true ); },
					1500
				);
			}
		}
	);

	/* ── Scan results filter tabs ────────────────────────────────────────── */
	$( document ).on(
		'click',
		'.erdo-craguard-filter-btn',
		function () {
			var $btn   = $( this );
			var filter = $btn.data( 'filter' );
			var $table = $btn.closest( '.erdo-craguard-wrap' ).find( '.erdo-craguard-results-table' );
			var $noRow = $table.find( '.erdo-craguard-no-filter-row' );

			// Toggle active state.
			$btn.closest( '.erdo-craguard-filter-bar' )
			.find( '.erdo-craguard-filter-btn' )
			.removeClass( 'is-active' );
			$btn.addClass( 'is-active' );

			// Show/hide rows.
			var $dataRows = $table.find( 'tbody tr[data-scan-type]' );
			var visible   = 0;

			if (filter === 'all') {
				$dataRows.removeClass( 'erdo-hidden' );
				visible = $dataRows.length;
			} else {
				$dataRows.each(
					function () {
						if ($( this ).data( 'scan-type' ) === filter) {
							$( this ).removeClass( 'erdo-hidden' );
							visible++;
						} else {
							$( this ).addClass( 'erdo-hidden' );
						}
					}
				);
			}

			// Show "no results" row if filter matched nothing.
			if (visible === 0) {
				$noRow.addClass( 'is-visible' );
			} else {
				$noRow.removeClass( 'is-visible' );
			}
		}
	);

}(jQuery));
