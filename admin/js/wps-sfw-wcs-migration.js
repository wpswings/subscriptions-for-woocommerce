/* global wpsSfwWcsMigration, jQuery */
( function ( $ ) {
	'use strict';

	function format( text, values ) {
		return values.reduce( function ( out, value, i ) {
			return out.replace( '%' + ( i + 1 ) + '$d', value );
		}, text );
	}

	$( function () {
		var $button  = $( '#wps-sfw-wcs-migrate' );
		var $status  = $( '.wps-sfw-wcs-migration__status' );
		var $failed  = $( '.wps-sfw-wcs-migration__failed' );
		var imported = 0;
		var products = 0;
		var failures = {};

		function finish() {
			$status.text( format( wpsSfwWcsMigration.i18n.done, [ imported, products, Object.keys( failures ).length ] ) );
			$button.prop( 'disabled', false );
		}

		function runBatch( convertProducts ) {
			$.post( wpsSfwWcsMigration.ajaxUrl, {
				action: wpsSfwWcsMigration.action,
				nonce: wpsSfwWcsMigration.nonce,
				convert_products: convertProducts ? 1 : 0,
				exclude: Object.keys( failures ),
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						$status.text( wpsSfwWcsMigration.i18n.error );
						$button.prop( 'disabled', false );
						return;
					}

					var data = response.data;
					imported += Object.keys( data.imported ).length;
					products += data.products;

					$.each( data.failed, function ( id, message ) {
						failures[ id ] = message;
						$( '<li>' ).attr( 'data-source-id', id ).text( '#' + id + ': ' + message ).appendTo( $failed );
					} );

					var progressed = Object.keys( data.imported ).length || Object.keys( data.failed ).length;
					if ( data.remaining > 0 && progressed ) {
						$status.text( format( wpsSfwWcsMigration.i18n.progress, [ imported, data.remaining ] ) );
						runBatch( false );
					} else {
						finish();
					}
				} )
				.fail( function () {
					$status.text( wpsSfwWcsMigration.i18n.error );
					$button.prop( 'disabled', false );
				} );
		}

		$button.on( 'click', function () {
			imported = 0;
			products = 0;
			failures = {};
			$failed.empty();
			$button.prop( 'disabled', true );
			runBatch( $( '#wps-sfw-wcs-convert-products' ).is( ':checked' ) );
		} );
	} );
}( jQuery ) );
