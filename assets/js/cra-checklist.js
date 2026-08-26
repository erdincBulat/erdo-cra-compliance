/**
 * CRA Checklist — checkbox auto-save via AJAX.
 *
 * @package Erdo_CRAGuard
 */

( function ( $ ) {
	'use strict';

	var TOTAL = 26;

	function updateProgress( completed ) {
		var pct       = Math.round( completed / TOTAL * 100 );
		var pctColor  = pct >= 80 ? '#16a34a' : ( pct >= 50 ? '#d97706' : '#2563eb' );
		var remaining = TOTAL - completed;

		$( '.erdo-craguard-cl-bar__fill' ).css(
			{
				width:      pct + '%',
				background: 'linear-gradient(90deg, #2563eb 0%, ' + pctColor + ' 100%)',
			}
		);

		$( '.erdo-craguard-cl-bar__pct' )
			.text( pct + '%' )
			.css( 'color', pctColor );

		$( '.erdo-craguard-cl-progress__count' ).text( completed + ' / ' + TOTAL );

		var hint = '';
		if ( 100 === pct ) {
			hint = 'All requirements addressed';
		} else if ( pct >= 80 ) {
			hint = 'Nearly there — ' + remaining + ' items left';
		} else {
			hint = remaining + ' items remaining';
		}
		$( '.erdo-craguard-cl-bar__hint' ).text( hint );

		// Update the page header meta.
		$( '.erdo-craguard-header__meta' ).html(
			'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> ' +
			completed + ' of ' + TOTAL + ' completed'
		);
	}

	function updateSectionTally( $section ) {
		var $items    = $section.find( '.erdo-craguard-cl-item__checkbox' );
		var total     = $items.length;
		var completed = $items.filter( ':checked' ).length;
		$section.find( '.erdo-craguard-cl-section__tally' ).text( completed + ' / ' + total );
	}

	$( document ).on(
		'change',
		'.erdo-craguard-cl-item__checkbox',
		function () {
			var $cb      = $( this );
			var $label   = $cb.closest( '.erdo-craguard-cl-item' );
			var $section = $cb.closest( '.erdo-craguard-cl-section' );
			var itemId   = $cb.val();
			var checked  = $cb.is( ':checked' );

			$label.toggleClass( 'is-checked', checked );

			$.post(
				erdo_craguard.ajaxUrl,
				{
					action:  'erdo_craguard_save_checklist',
					nonce:   erdo_craguard.nonces.saveChecklist,
					item_id: itemId,
					checked: checked ? 'true' : 'false',
				}
			)
			.done(
				function ( res ) {
					if ( res.success ) {
							updateProgress( res.data.completed );
							updateSectionTally( $section );
					} else {
						// Revert on server-side failure.
						$cb.prop( 'checked', ! checked );
						$label.toggleClass( 'is-checked', ! checked );
					}
				}
			)
			.fail(
				function () {
					$cb.prop( 'checked', ! checked );
					$label.toggleClass( 'is-checked', ! checked );
				}
			);
		}
	);

} )( jQuery );
