import React, { useContext } from 'react';
import { FormGroup, FormControlLabel, Switch, FormControl, TextField, Typography } from '@material-ui/core';
import Context from '../store/store';
const { __ } = wp.i18n;

// Key settings step: the options most stores want to decide on first.
const KeySettings = () => {
    const ctx = useContext(Context);
    const available = ( window.frontend_ajax_object && frontend_ajax_object.key_settings_available ) || {};
    const show = ( key ) => available[ key ] !== false;
    const toggle = ( name, label, help ) => (
        <div className="wpsKeySetting" data-setting={ name }>
            <FormControlLabel
                control={ <Switch checked={ !! ctx.formFields[ name ] } onChange={ ctx.changeHandler } name={ name } color="primary" /> }
                label={ label }
                className="wpsFormLabel"
            />
            <Typography variant="body2" className="wpsKeySettingHelp">{ help }</Typography>
        </div>
    );
    return (
        <>
            <h3 className="wps-title">{ __( 'Key Settings', 'subscriptions-for-woocommerce' ) }</h3>
            <p className="wpsFormLabel">{ __( 'Choose how subscriptions behave. You can change all of this later in the settings.', 'subscriptions-for-woocommerce' ) }</p>
            <FormGroup>
                { show( 'CancelByCustomer' ) && toggle( 'CancelByCustomer', __( 'Allow customers to cancel their subscription', 'subscriptions-for-woocommerce' ), __( 'Customers can cancel from My Account.', 'subscriptions-for-woocommerce' ) ) }
                { show( 'RetryFailed' ) && toggle( 'RetryFailed', __( 'Retry failed renewal payments', 'subscriptions-for-woocommerce' ), __( 'A failed renewal is charged again 1, 3 and 5 days later.', 'subscriptions-for-woocommerce' ) ) }
                { show( 'MultipleQuantity' ) && toggle( 'MultipleQuantity', __( 'Allow multiple quantities', 'subscriptions-for-woocommerce' ), __( 'Customers can buy more than one of a subscription product.', 'subscriptions-for-woocommerce' ) ) }
                { show( 'ReminderEmail' ) && toggle( 'ReminderEmail', __( 'Send a reminder email before each renewal', 'subscriptions-for-woocommerce' ), __( 'Customers are reminded before they are charged, with links to manage or cancel.', 'subscriptions-for-woocommerce' ) ) }
            </FormGroup>
            { show( 'ReminderEmail' ) && ctx.formFields['ReminderEmail'] && (
                <FormControl component="fieldset" fullWidth className="fieldsetWrapper">
                    <TextField
                        type="number"
                        inputProps={ { min: 1, max: 60 } }
                        value={ ctx.formFields['ReminderDays'] }
                        onChange={ ctx.changeHandler }
                        id="ReminderDays"
                        name="ReminderDays"
                        label={ __( 'Days before renewal', 'subscriptions-for-woocommerce' ) }
                        variant="outlined"
                    />
                </FormControl>
            ) }
        </>
    );
};
export default KeySettings;
