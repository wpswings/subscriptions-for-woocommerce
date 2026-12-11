/* global wpsSfwCancelSurvey, jQuery */
( function ( $ ) {
	'use strict';

	$( function () {
		var $survey = $( '#wps-sfw-cancel-survey' );
		if ( ! $survey.length ) {
			return;
		}

		// Pro's smart cancel flow owns the cancel click when it is active.
		if ( $( '#wps-ai-cancel-overlay' ).length ) {
			return;
		}

		var $form     = $survey.find( '.wps-sfw-cancel-survey__form' );
		var $submit   = $survey.find( '.wps-sfw-cancel-survey__submit' );
		var $comment  = $survey.find( '.wps-sfw-cancel-survey__comment' );
		var required  = !! ( window.wpsSfwCancelSurvey && wpsSfwCancelSurvey.required );
		var $lastLink = null;

		// Cancel links carry wps_subscription_status=; pause links use a different param.
		function isCancelLink( href ) {
			return /[?&]wps_subscription_status=/.test( href ) && /[?&]wps_subscription_id=\d+/.test( href );
		}

		function subscriptionId( href ) {
			var m = href.match( /[?&]wps_subscription_id=(\d+)/ );
			return m ? m[ 1 ] : '';
		}

		function syncState() {
			var reason = $form.find( 'input[name="wps_sfw_cancel_reason"]:checked' ).val() || '';
			$comment.prop( 'hidden', 'other' !== reason );
			$submit.prop( 'disabled', required && '' === reason );
		}

		function open( href, $link ) {
			$form.attr( 'action', href );
			$form.find( 'input[name="wps_sfw_cancel_survey_subscription"]' ).val( subscriptionId( href ) );
			$form.find( 'input[name="wps_sfw_cancel_reason"]' ).prop( 'checked', false );
			$comment.val( '' );
			syncState();

			$lastLink = $link;
			$survey.prop( 'hidden', false );
			$( 'body' ).addClass( 'wps-sfw-cancel-survey-open' );
			$form.find( 'input[name="wps_sfw_cancel_reason"]' ).first().trigger( 'focus' );
		}

		function close() {
			$survey.prop( 'hidden', true );
			$( 'body' ).removeClass( 'wps-sfw-cancel-survey-open' );
			if ( $lastLink ) {
				$lastLink.trigger( 'focus' );
			}
		}

		$( document ).on( 'click', 'a', function ( e ) {
			var href = $( this ).attr( 'href' ) || '';
			if ( ! isCancelLink( href ) ) {
				return;
			}

			e.preventDefault();
			open( href, $( this ) );
		} );

		$form.on( 'change', 'input[name="wps_sfw_cancel_reason"]', syncState );

		$form.on( 'submit', function ( e ) {
			if ( required && ! $form.find( 'input[name="wps_sfw_cancel_reason"]:checked' ).length ) {
				e.preventDefault();
				return;
			}
			$submit.prop( 'disabled', true );
		} );

		$survey.on( 'click', '[data-wps-sfw-survey-close]', function ( e ) {
			e.preventDefault();
			close();
		} );

		$( document ).on( 'keydown', function ( e ) {
			if ( 27 === e.keyCode && ! $survey.prop( 'hidden' ) ) {
				close();
			}
		} );
	} );
}( jQuery ) );
