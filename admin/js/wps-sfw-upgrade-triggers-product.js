/* global jQuery */
( function ( $ ) {
	'use strict';

	$( function () {
		var $checkbox = $( '#_wps_sfw_product' );
		var $card     = $( '#wps-sfw-variable-upgrade-card' );

		if ( ! $checkbox.length || ! $card.length ) {
			return;
		}

		function isVariable() {
			return 'variable' === $( '#product-type' ).val();
		}

		// Ticking "Subscription" on a variable product shows the Pro card instead.
		$checkbox.on( 'change', function () {
			if ( ! isVariable() || ! $checkbox.is( ':checked' ) ) {
				return;
			}

			$checkbox.prop( 'checked', false ).trigger( 'change' );
			$( '.general_options a' ).trigger( 'click' );
			$card.prop( 'hidden', false );
			$card.find( '.wps-sfw-upgrade-card__cta' ).trigger( 'focus' );
		} );

		$card.on( 'click', '.wps-sfw-upgrade-card__dismiss', function () {
			$card.prop( 'hidden', true );
		} );

		$( '#product-type' ).on( 'change', function () {
			if ( ! isVariable() ) {
				$card.prop( 'hidden', true );
			}
		} );
	} );
}( jQuery ) );
