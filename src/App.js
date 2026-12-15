import {useState} from 'react';
import { makeStyles } from '@material-ui/core/styles';
import { Button, Typography, Container, CircularProgress} from '@material-ui/core';
import Stepper from './component/Stepper';
import FirstStep from './component/FirstStep';
import SecondStep from './component/SecondStep';
import ThirdStep from './component/ThirdStep';
import KeySettings from './component/KeySettings';
import SetupComplete from './component/SetupComplete';
import FinalStep from './component/FinalStep';
import Context from './store/store';
import axios from 'axios';
const { __ } = wp.i18n;
import qs from 'qs';
const useStyles = makeStyles((theme) => ({
    instructions: {
        marginTop: theme.spacing(1),
        marginBottom: theme.spacing(1),
    },
}));
function App(props) {
    const [loading, setLoading] = useState(false);
    const defaultFormState = {
        EnablePlugin:true,
        AddToCartText:'Add to cart',
        PlaceOrderText:'Place order',
        ProductName:'',
        ProductDescription:'',
        ProductShortDescription:'',
        ProductPrice:'10',
        SubscriptionNumber:'1',
        SubscriptionInterval:'day',
        consetCheck:'yes',
        EnableWpsPaypal:false,
        EnableWpsPaypalTestmode:false,
        WpsPaypalClientId:'',
        WpsPaypalClientSecret:'',
        CancelByCustomer:true,
        RetryFailed:true,
        MultipleQuantity:false,
        ReminderEmail:false,
        ReminderDays:'7',
    };
    const [links, setLinks] = useState({});
    const [state, setState] = useState({
        ...defaultFormState,
        ...( frontend_ajax_object.multistep_defaults || {} ),
    });
    
    const supported_payment_gateway = frontend_ajax_object.supported_gateway;
    
    const [showAvailblePayment,setAvailblePayment] = useState(supported_payment_gateway);
    const GatewaySubmitHandler = ( id ) => {
        const newState = [...showAvailblePayment];
        const findIndex = newState.findIndex( item => item.id === id );
        newState[findIndex].is_activated = true;
        setAvailblePayment(  newState );
    }
    const classes = useStyles();
    const [activeStep, setActiveStep] = useState(0);
    const steps = [ __( 'General Settings', 'subscriptions-for-woocommerce' ), __( 'Key Settings', 'subscriptions-for-woocommerce' ), __( 'Create Subscription', 'subscriptions-for-woocommerce' ), __( 'Subscription Payment Gateway Configuration', 'subscriptions-for-woocommerce' ), __( 'Final Step', 'subscriptions-for-woocommerce' )];

    
    const onFormFieldHandler = (event) => {
        let value = ('checkbox' === event.target.type ) ? event.target.checked : event.target.value;
        setState({ ...state, [event.target.name]: value });
    };
    const getStepContent = (stepIndex) => {
        switch (stepIndex) {
            case 0:
                return (<FirstStep />);
            case 1:
                return (<KeySettings />);
            case 2:
                return (<SecondStep/>);
            case 3:
                return <ThirdStep />;
            case 4:
                return <FinalStep />;
            case 5:
                return <SetupComplete links={ links } />;
            default:
                return __( 'Unknown stepIndex', 'subscriptions-for-woocommerce' );
        }
    }
    const handleNext = () => {
        
        if( activeStep == 2 ){

            if( state['SubscriptionNumber'] < 0 || state['ProductPrice'] < 0){
            
                alert(__('Negative Subscription Interval Or Price is not allowed','subscriptions-for-woocommerce'));
             
            } else {
                setActiveStep((prevActiveStep) => prevActiveStep + 1);
            }
             
        } else {

            setActiveStep((prevActiveStep) => prevActiveStep + 1);
        }
    };

    const handleBack = () => {
        setActiveStep((prevActiveStep) => prevActiveStep - 1);
    };

    const handleFormSubmit = (e) => {
        e.preventDefault();
        setLoading(true);
        const user = {
            ...state,
            'action': 'wps_sfw_save_settings_filter',
            nonce: frontend_ajax_object.wps_sfw_react_nonce,   // pass the nonce here
        };
        
        axios.post(frontend_ajax_object.ajaxurl, qs.stringify(user) )
            .then(res => {
                setLoading(false);
                setLinks( ( res.data && res.data.links ) || {} );
                handleNext();
            }).catch(error=>{
                setLoading(false);
                alert( __( 'The setup could not be saved. Please try again.', 'subscriptions-for-woocommerce' ) );
        })
        
    }

    let nextButton = (
        <Button
            variant="contained" color="primary" onClick={handleNext} size="large">
            Next
        </Button>
    );
    if (activeStep === steps.length-1 ) {
        nextButton = (
            <Button
                onClick={handleFormSubmit}
                variant="contained" color="primary" size="large">
                Finish
            </Button>
        )
    }
    
    return (
        <Context.Provider value={{
            formFields:state,
            changeHandler:  onFormFieldHandler,
            showAvailblePayment: showAvailblePayment,
            paymentHandler : GatewaySubmitHandler
        }}>
            <div className="wpsMsfWrapper">
                <Stepper activeStep={activeStep} steps={steps}/>
                <div className="wpsHeadingWrap">
                    <h2>{__( 'Welcome to Subscriptions For WooCommerce', 'subscriptions-for-woocommerce' ) }</h2>
                    <h3>{__('Complete steps to start selling subscriptions','subscriptions-for-woocommerce') }</h3>
                </div>
                <Container maxWidth="sm">
                    <form className="wpsMsf">
                        <Typography className={classes.instructions}>
                            {(loading) ? <CircularProgress className="wpsCircularProgress" /> :getStepContent(activeStep)}
                        </Typography>
                        <div className="wpsButtonWrap">
                            {activeStep !== steps.length && <Button
                                disabled={activeStep === 0}
                                onClick={handleBack}
                                variant="contained" size="large">
                            Back
                            </Button>}
                            {activeStep !== steps.length && nextButton}
                        </div>
                    </form>
                </Container >
            </div>
        </Context.Provider>
    );
}

export default App;
