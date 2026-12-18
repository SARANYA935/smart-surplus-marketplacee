<?php
/**
 * Plugin Name: SSM Demo Payment
 * Description: Demo UPI/Card payment gateway for college project. No real money.
 * Version: 1.0
 */
if (!defined('ABSPATH')) exit;

add_action('plugins_loaded', 'ssm_init_demo_gateway', 20);
function ssm_init_demo_gateway() {
    if (!class_exists('WC_Payment_Gateway')) return;

    class SSM_Demo_Gateway extends WC_Payment_Gateway {
        public function __construct() {
            $this->id                 = 'ssm_demo';
            $this->method_title       = 'Online Payment (Demo)';
            $this->method_description = 'Demo UPI/Card payment for college project. No real money.';
            $this->has_fields         = true;
            $this->init_form_fields();
            $this->init_settings();
            $this->title   = 'Online Payment (UPI / Card) - Demo';
            $this->enabled = $this->get_option('enabled');
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        }
        public function init_form_fields() {
            $this->form_fields = array(
                'enabled' => array('title' => 'Enable', 'type' => 'checkbox', 'label' => 'Enable demo online payment', 'default' => 'yes'),
            );
        }
        public function payment_fields() {
            echo '<div class="ssm-pay">'
               . '<p><b>Demo mode:</b> no real money is charged.</p>'
               . '<label><input type="radio" name="ssm_pay_mode" value="upi" checked> UPI</label> &nbsp; '
               . '<label><input type="radio" name="ssm_pay_mode" value="card"> Credit / Debit Card</label>'
               . '<p><input type="text" name="ssm_pay_detail" placeholder="UPI ID (e.g. test@upi) or Card number"></p>'
               . '</div>';
        }
        public function process_payment($order_id) {
            $order = wc_get_order($order_id);
            $mode  = isset($_POST['ssm_pay_mode']) ? sanitize_text_field(wp_unslash($_POST['ssm_pay_mode'])) : 'upi';
            $order->payment_complete('DEMO-' . strtoupper(wp_generate_password(10, false)));
            $order->add_order_note('Demo online payment successful via ' . strtoupper($mode) . ' (no real money).');
            WC()->cart->empty_cart();
            return array('result' => 'success', 'redirect' => $this->get_return_url($order));
        }
    }

    add_filter('woocommerce_payment_gateways', function ($methods) {
        $methods[] = 'SSM_Demo_Gateway';
        return $methods;
    });
}
