import React from 'react';
import { Button } from '@material-ui/core';
const { __ } = wp.i18n;

// Shown after the wizard is saved: what to do next.
const SetupComplete = ( { links } ) => {
    const items = [
        links.product_edit && { key: 'product_edit', url: links.product_edit, label: __( 'Edit your subscription product', 'subscriptions-for-woocommerce' ) },
        links.product_view && { key: 'product_view', url: links.product_view, label: __( 'View it in your store', 'subscriptions-for-woocommerce' ) },
        links.payments && { key: 'payments', url: links.payments, label: __( 'Set up payment methods', 'subscriptions-for-woocommerce' ) },
        links.subscriptions && { key: 'subscriptions', url: links.subscriptions, label: __( 'See your subscriptions', 'subscriptions-for-woocommerce' ) },
    ].filter( Boolean );
    return (
        <div className="wpsSetupComplete">
            <h2 className="wps-title">{ __( "You're all set", 'subscriptions-for-woocommerce' ) }</h2>
            <p className="wpsFormLabel">{ __( 'Your subscription setup has been saved. Here is what you can do next:', 'subscriptions-for-woocommerce' ) }</p>
            <ul className="wpsSetupNext">
                { items.map( ( item ) => ( <li key={ item.key }><a className={ 'wpsSetupNext__' + item.key } href={ item.url }>{ item.label }</a></li> ) ) }
            </ul>
            <Button variant="contained" color="primary" size="large" href={ links.settings || frontend_ajax_object.redirect_url } className="wpsSetupDashboard">
                { __( 'Go to settings', 'subscriptions-for-woocommerce' ) }
            </Button>
        </div>
    );
};
export default SetupComplete;
