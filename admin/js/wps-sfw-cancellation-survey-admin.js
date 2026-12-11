/* global jQuery */
( function ( $ ) {
	'use strict';

	$( function () {
		var $cancelToggle = $( '#wps_sfw_cancel_subscription_for_customer' );
		var $surveyToggle = $( '#wps_sfw_cancel_survey_enable' );

		function row( selector ) {
			return $( selector ).closest( '.wps-sfw-setting-field' );
		}

		var $surveyRows = row( '#wps_sfw_cancel_survey_enable' );
		var $detailRows = row( '#wps_sfw_cancel_survey_title' )
			.add( row( '#wps_sfw_cancel_survey_reasons' ) )
			.add( row( '#wps_sfw_cancel_survey_show_other' ) )
			.add( row( '#wps_sfw_cancel_survey_require_reason' ) );

		// Survey settings are hidden while customer cancellation is off.
		function syncVisibility() {
			var cancelOn = $cancelToggle.is( ':checked' );
			$surveyRows.toggle( cancelOn );
			$detailRows.toggle( cancelOn && $surveyToggle.is( ':checked' ) );
		}

		if ( $cancelToggle.length && $surveyToggle.length ) {
			$cancelToggle.on( 'change', syncVisibility );
			$surveyToggle.on( 'change', syncVisibility );
			syncVisibility();
		}

		// Reasons list: add / remove / reorder.
		$( document ).on( 'click', '.wps-sfw-reason-list__add', function () {
			var $list = $( this ).closest( '.wps-sfw-reason-list' );
			var $row  = $list.find( '.wps-sfw-reason-list__template .wps-sfw-reason-list__item' ).first().clone();
			$row.find( 'input' ).prop( 'disabled', false ).val( '' );
			$list.find( '.wps-sfw-reason-list__items' ).append( $row );
			$row.find( 'input' ).trigger( 'focus' );
		} );

		$( document ).on( 'click', '.wps-sfw-reason-list__remove', function () {
			$( this ).closest( '.wps-sfw-reason-list__item' ).remove();
		} );

		$( document ).on( 'click', '.wps-sfw-reason-list__up', function () {
			var $item = $( this ).closest( '.wps-sfw-reason-list__item' );
			$item.prev().before( $item );
		} );

		$( document ).on( 'click', '.wps-sfw-reason-list__down', function () {
			var $item = $( this ).closest( '.wps-sfw-reason-list__item' );
			$item.next().after( $item );
		} );
	} );
}( jQuery ) );
