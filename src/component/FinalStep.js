import React,{useContext,Fragment} from 'react';
import Context from '../store/store';
import {Radio,RadioGroup, FormControlLabel, FormControl, FormLabel, TextField } from '@material-ui/core';
import { makeStyles } from '@material-ui/core/styles';
const { __ } = wp.i18n;
const useStyles = makeStyles({
      margin: {
        marginBottom: '20px',
      },
});
export default function FinalStep(props) {
    const classes = useStyles();
    const ctx = useContext(Context)
    const available = ( window.frontend_ajax_object && frontend_ajax_object.key_settings_available ) || {};
    const show = ( key ) => available[ key ] !== false;
    return (
        <Fragment>
            <h3 className="wps-title">{ __( 'Review and finish', 'subscriptions-for-woocommerce' ) }</h3>
            <ul className="wpsSetupSummary">
                <li data-summary="plugin">{ __( 'Plugin', 'subscriptions-for-woocommerce' ) }: <strong>{ ctx.formFields['EnablePlugin'] ? __( 'Enabled', 'subscriptions-for-woocommerce' ) : __( 'Disabled', 'subscriptions-for-woocommerce' ) }</strong></li>
                <li data-summary="product">{ __( 'Subscription product', 'subscriptions-for-woocommerce' ) }: <strong>{ ctx.formFields['ProductName'] || __( 'Subscription', 'subscriptions-for-woocommerce' ) }</strong>, { ctx.formFields['ProductPrice'] } / { ctx.formFields['SubscriptionNumber'] } { ctx.formFields['SubscriptionInterval'] }</li>
                <li data-summary="cancel">{ __( 'Customers can cancel', 'subscriptions-for-woocommerce' ) }: <strong>{ ctx.formFields['CancelByCustomer'] ? __( 'Yes', 'subscriptions-for-woocommerce' ) : __( 'No', 'subscriptions-for-woocommerce' ) }</strong></li>
                { show( 'RetryFailed' ) && <li data-summary="retry">{ __( 'Retry failed renewals', 'subscriptions-for-woocommerce' ) }: <strong>{ ctx.formFields['RetryFailed'] ? __( 'Yes', 'subscriptions-for-woocommerce' ) : __( 'No', 'subscriptions-for-woocommerce' ) }</strong></li> }
                { show( 'MultipleQuantity' ) && <li data-summary="quantity">{ __( 'Multiple quantities', 'subscriptions-for-woocommerce' ) }: <strong>{ ctx.formFields['MultipleQuantity'] ? __( 'Yes', 'subscriptions-for-woocommerce' ) : __( 'No', 'subscriptions-for-woocommerce' ) }</strong></li> }
                { show( 'ReminderEmail' ) && <li data-summary="reminder">{ __( 'Renewal reminder email', 'subscriptions-for-woocommerce' ) }: <strong>{ ctx.formFields['ReminderEmail'] ? ctx.formFields['ReminderDays'] + ' ' + __( 'days before', 'subscriptions-for-woocommerce' ) : __( 'Off', 'subscriptions-for-woocommerce' ) }</strong></li> }
            </ul>
            <FormControl component="fieldset" fullWidth className="fieldsetWrapper">
                <FormLabel component="legend" className="wpsFormLabel">{ __('Bingo! You are all set to take advantage of your subscription business. Lastly, we urge you to allow us collect some','subscriptions-for-woocommerce')} <a href='https://wpswings.com/plugin-usage-tracking/' target="_blank" >{__('information','subscriptions-for-woocommerce') }</a> { __( 'in order to improve this plugin and provide better support. If you want, you can dis-allow anytime settings, We never track down your personal data. Promise!', 'subscriptions-for-woocommerce') }
                </FormLabel>
                <RadioGroup aria-label="gender" name="consetCheck" value={ctx.formFields['consetCheck']} onChange={ctx.changeHandler} className={classes.margin}>
                    <FormControlLabel value="yes" control={<Radio color="primary"/>} label={ __( 'Yes. Definitely, you guys rock!', 'subscriptions-for-woocommerce' ) } className="wpsFormRadio"/>
                    <FormControlLabel value="no" control={<Radio color="primary"/>} label={ __( 'No, not required.', 'subscriptions-for-woocommerce' ) } className="wpsFormRadio"/>
                </RadioGroup>
            </FormControl>
            
        </Fragment> 

    );
}