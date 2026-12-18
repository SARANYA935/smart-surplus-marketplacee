<?php
/**
 * Plugin Name: Smart Surplus Marketplace
 * Description: Auto discount for surplus stock based on age and expiry.
 * Version: 1.0
 * Author: Your Team Name
 */

if (!defined('ABSPATH')) exit;

add_filter('woocommerce_product_get_price', 'ssm_auto_discount', 20, 2);
function ssm_auto_discount($price, $product) {
    if ($price === '' || $price === null) return $price;

    $created = $product->get_date_created();
    $listed  = $created ? $created->getTimestamp() : time();
    $days    = (time() - $listed) / DAY_IN_SECONDS;

    $discount = 0;
    if ($days > 60)      $discount = 20;
    elseif ($days > 30)  $discount = 10;

    $expiry = get_post_meta($product->get_id(), 'expiry_date', true);
    if ($expiry) {
        $left = (strtotime($expiry) - time()) / DAY_IN_SECONDS;
        if ($left < 15) $discount = 40;
    }

    return $price - ($price * $discount / 100);
}
// Verified Supplier badge on product page
add_action('woocommerce_single_product_summary', 'ssm_verified_badge', 6);
function ssm_verified_badge() {
    global $product;
    $author_id = get_post_field('post_author', $product->get_id());
    $verified  = get_user_meta($author_id, 'is_verified', true);

    if ($verified) {
        echo '<p style="color:#1a7f37;font-weight:bold;">✔ Verified Supplier</p>';
    } else {
        echo '<p style="color:#b45309;">⚠ Supplier not verified</p>';
    }
}
// Live stock: AJAX endpoint
add_action('wp_ajax_ssm_get_stock', 'ssm_get_stock');
add_action('wp_ajax_nopriv_ssm_get_stock', 'ssm_get_stock');
function ssm_get_stock() {
    $id = intval($_GET['product_id'] ?? 0);
    $product = wc_get_product($id);
    if (!$product) wp_send_json_error();
    wp_send_json_success(array('stock' => $product->get_stock_quantity()));
}

// Live stock: show box + JS polling
add_action('woocommerce_single_product_summary', 'ssm_live_stock_box', 11);
function ssm_live_stock_box() {
    global $product;
    $id = $product->get_id();
    $url = admin_url('admin-ajax.php');
    echo '<p><strong>Live stock: <span id="ssm-stock">' . esc_html($product->get_stock_quantity()) . '</span> units</strong></p>';
    ?>
    <script>
    setInterval(function () {
        fetch("<?php echo esc_url($url); ?>?action=ssm_get_stock&product_id=<?php echo $id; ?>")
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) document.getElementById("ssm-stock").textContent = d.data.stock;
            });
    }, 10000);
    </script>
    <?php
}
// Minimum order quantity (B2B)
add_filter('woocommerce_quantity_input_args', 'ssm_min_qty', 10, 2);
function ssm_min_qty($args, $product) {
    $args['min_value'] = 10;
    $args['input_value'] = 10;
    return $args;
}
// AI demand prediction (simple moving average)
add_action('admin_menu', function () {
    add_menu_page('Demand Prediction', 'Demand AI', 'manage_options', 'ssm-demand', 'ssm_demand_page', 'dashicons-chart-line', 56);
});

function ssm_demand_page() {
    echo '<div class="wrap"><h1>AI Demand Prediction</h1>';
    echo '<table class="widefat"><thead><tr><th>Product</th><th>Sold (last 30 days)</th><th>Predicted next 30 days</th><th>Demand</th><th>Suggestion</th></tr></thead><tbody>';

    $orders = wc_get_orders(array('limit' => -1, 'date_created' => '>' . (time() - 30 * DAY_IN_SECONDS), 'status' => array('processing', 'completed', 'on-hold')));
    $products = wc_get_products(array('limit' => -1));
    foreach ($products as $p) {
        $sold = 0;
        foreach ($orders as $o) {
            foreach ($o->get_items() as $item) {
                if ($item->get_product_id() == $p->get_id()) $sold += $item->get_quantity();
            }
        }
        $predicted = round($sold * 1.1);
        if ($predicted >= 100)     { $level = 'High';   $tip = 'Demand high: reduce discount'; }
        elseif ($predicted >= 30)  { $level = 'Medium'; $tip = 'Keep current discount'; }
        else                       { $level = 'Low';    $tip = 'Demand low: increase discount to clear stock'; }

        echo '<tr><td>' . esc_html($p->get_name()) . '</td><td>' . $sold . '</td><td>' . $predicted . '</td><td><strong>' . $level . '</strong></td><td>' . $tip . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
// Homepage built with code: [ssm_home]
add_shortcode('ssm_home', 'ssm_home_page');
function ssm_home_page() {
        $cats = array(
        'hardware'    => array('Hardware', 'H'),
        'electronics' => array('Electronics', 'E'),
        'packaging'   => array('Packaging', 'P'),
        'textiles'    => array('Textiles', 'T'),
    );
    ob_start(); ?>
    <style>
      .ssm-hero{background:#EAF6E8;padding:70px 30px;border-radius:16px;margin-bottom:30px}
      .ssm-hero small{color:#1B7F3B;font-weight:600;font-size:16px}
      .ssm-hero h1{color:#0B2E4F;font-size:52px;margin:6px 0 12px;line-height:1.1}
      .ssm-hero p{color:#334155;font-size:18px;max-width:520px;margin-bottom:22px}
      .ssm-btn{display:inline-block;background:#1B7F3B;color:#fff!important;padding:12px 26px;border-radius:8px;font-weight:600;text-decoration:none;margin-right:10px}
      .ssm-btn:hover{background:#0B2E4F}
      .ssm-btn.alt{background:transparent;border:2px solid #1B7F3B;color:#1B7F3B!important}
      .ssm-h2{color:#0B2E4F;font-size:28px;margin:30px 0 14px}
      .ssm-cats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
      .ssm-cat{background:#EAF6E8;border-radius:14px;padding:26px 10px;text-align:center;color:#0B2E4F!important;font-weight:600;text-decoration:none;transition:.2s}
      .ssm-cat:hover{background:#1B7F3B;color:#fff!important;transform:translateY(-4px)}
      .ssm-cat span{display:block;font-size:34px;margin-bottom:6px}
      .ssm-steps{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
      .ssm-step{border:1px solid #D9E2EC;border-radius:14px;padding:22px}
      .ssm-step b{color:#1B7F3B;font-size:20px;display:block;margin-bottom:6px}
      @media(max-width:700px){.ssm-cats{grid-template-columns:repeat(2,1fr)}.ssm-steps{grid-template-columns:1fr}.ssm-hero h1{font-size:34px}}
    </style>

    <div class="ssm-hero">
      <small>Buy. Sell. Save.</small>
      <h1>Smart Surplus Marketplace</h1>
      <p>Give surplus products a new life. Buy great deals and support local sellers.</p>
      <a class="ssm-btn" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Explore Shop</a>
      <a class="ssm-btn alt" href="<?php echo esc_url(home_url('/vendor-onboarding/')); ?>">Become a Vendor</a>
    </div>

    <h2 class="ssm-h2">Shop by category</h2>
    <div class="ssm-cats">
    <?php foreach ($cats as $slug => $c):
        $link = get_term_link($slug, 'product_cat');
        if (is_wp_error($link)) continue; ?>
      <a class="ssm-cat" href="<?php echo esc_url($link); ?>"><span><?php echo $c[1]; ?></span><?php echo esc_html($c[0]); ?></a>
    <?php endforeach; ?>
    </div>

    <h2 class="ssm-h2">Featured products</h2>
    <?php echo do_shortcode('[products limit="4" columns="4"]'); ?>

    <h2 class="ssm-h2">How it works</h2>
    <div class="ssm-steps">
      <div class="ssm-step"><b>1. Supplier lists stock</b>Verified suppliers add unused stock.</div>
      <div class="ssm-step"><b>2. Auto discount</b>Price drops with stock age and expiry.</div>
      <div class="ssm-step"><b>3. Buy in bulk</b>More units, lower price per unit.</div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('ssm-home', 'ssm_home_page');
/* ===== Category strip under header ===== */
add_action('astra_header_after', 'ssm_cat_strip');
function ssm_cat_strip() {
    if (is_admin()) return;
    $terms = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
    if (is_wp_error($terms) || empty($terms)) return;
    echo '<div class="ssm-strip">';
    foreach ($terms as $t) {
        if ($t->slug === 'uncategorized') continue;
        echo '<a href="' . esc_url(get_term_link($t)) . '"><span class="ssm-ic">'
            . esc_html(mb_strtoupper(mb_substr($t->name, 0, 1))) . '</span>'
            . esc_html($t->name) . '</a>';
    }
    echo '</div>';
}
/* ===== Search bar under header ===== */
add_action('astra_header_after', 'ssm_search_bar', 5);
function ssm_search_bar() {
    if (is_admin()) return;
    echo '<div class="ssm-search-wrap"><form role="search" method="get" action="' . esc_url(home_url('/')) . '" class="ssm-search">'
       . '<input type="search" name="s" placeholder="Search for products, brands and more" value="' . esc_attr(get_search_query()) . '">'
       . '<input type="hidden" name="post_type" value="product">'
       . '<button type="submit">Search</button></form></div>';
}
/* ===== % OFF text in product list ===== */
add_action('woocommerce_after_shop_loop_item_title', 'ssm_percent_off', 11);
function ssm_percent_off() {
    global $product;
    $reg = (float) $product->get_regular_price();
    $now = (float) $product->get_price();
    if ($reg > 0 && $now < $reg) {
        $off = round((($reg - $now) / $reg) * 100);
        echo '<span class="ssm-off">' . $off . '% off</span>';
    }
}

/* ===== Buy Now button (product page) ===== */
add_action('woocommerce_after_add_to_cart_button', 'ssm_buy_now_btn');
function ssm_buy_now_btn() {
    global $product;
    echo '<button type="submit" name="add-to-cart" value="' . esc_attr($product->get_id()) . '" formaction="' . esc_url(add_query_arg('buy_now', '1', get_permalink($product->get_id()))) . '" class="button ssm-buynow">Buy Now</button>';
}

add_filter('woocommerce_add_to_cart_redirect', 'ssm_buy_now_redirect');
function ssm_buy_now_redirect($url) {
    if (!empty($_REQUEST['buy_now'])) return wc_get_checkout_url();
    return $url;
}
/* ===== Order Confirmed page ===== */
add_action('woocommerce_before_thankyou', 'ssm_order_confirmed', 5);
function ssm_order_confirmed($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) return;
    $date = date_i18n('D, d M Y', strtotime('+5 days', current_time('timestamp')));
    echo '<div class="ssm-confirm">'
       . '<div class="ssm-tick">&#10003;</div>'
       . '<h2>Order Confirmed!</h2>'
       . '<p>Thank you, ' . esc_html($order->get_billing_first_name()) . '. Your order <b>#' . esc_html($order->get_order_number()) . '</b> has been placed successfully.</p>'
       . '<p class="ssm-del">Estimated delivery: <b>' . esc_html($date) . '</b></p>'
       . '<a class="button" href="' . esc_url(wc_get_account_endpoint_url('orders')) . '">View My Orders</a> '
       . '<a class="button ssm-alt" href="' . esc_url(wc_get_page_permalink('shop')) . '">Continue Shopping</a>'
       . '</div>';
}
/* ===== Homepage banner slider ===== */
add_shortcode('ssm_banner', function () {
    $shop = esc_url(wc_get_page_permalink('shop'));
    return '<div class="ssm-slider">'
      . '<div class="ssm-slide s1"><h2>Up to 60% OFF on Surplus Stock</h2><p>Factory-direct bulk deals for your business</p><a href="' . $shop . '">Shop Now</a></div>'
      . '<div class="ssm-slide s2"><h2>Verified Suppliers Only</h2><p>Buy with confidence. Every seller is checked</p><a href="' . $shop . '">Explore</a></div>'
      . '<div class="ssm-slide s3"><h2>Bulk Orders, Bigger Savings</h2><p>Order 100+ units and save extra</p><a href="' . $shop . '">Buy in Bulk</a></div>'
      . '</div>';
});
/* ===== Demo Online Payment gateway (no real money) ===== */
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
/* ===== Admin: Online Payments (Demo) page ===== */
add_action('admin_menu', function () {
    add_menu_page('Online Payments', 'Online Payments', 'manage_woocommerce', 'ssm-payments', 'ssm_payments_page', 'dashicons-money-alt', 57);
});
function ssm_payments_page() {
    $orders = wc_get_orders(array('payment_method' => 'ssm_demo', 'limit' => 100, 'orderby' => 'date', 'order' => 'DESC'));
    $total = 0;
    echo '<div class="wrap"><h1>Online Payments (Demo)</h1>';
    if (empty($orders)) {
        echo '<p>No online payments yet.</p></div>';
        return;
    }
    echo '<table class="widefat striped"><thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Transaction ID</th><th>Status</th><th>Date</th></tr></thead><tbody>';
    foreach ($orders as $o) {
        if (in_array($o->get_status(), array('processing', 'completed'))) {
            $total += (float) $o->get_total();
        }
        echo '<tr>'
           . '<td><a href="' . esc_url($o->get_edit_order_url()) . '">#' . esc_html($o->get_order_number()) . '</a></td>'
           . '<td>' . esc_html($o->get_formatted_billing_full_name()) . '</td>'
           . '<td>' . wp_kses_post($o->get_formatted_order_total()) . '</td>'
           . '<td>' . esc_html($o->get_transaction_id()) . '</td>'
           . '<td>' . esc_html(wc_get_order_status_name($o->get_status())) . '</td>'
           . '<td>' . esc_html($o->get_date_created()->date_i18n('d M Y, h:i A')) . '</td>'
           . '</tr>';
    }
    echo '</tbody></table>';
    echo '<p><b>Total received (demo): &#8377;' . esc_html(number_format($total, 2)) . '</b></p></div>';
}
/* ===== Buy Now flow: only this product, demo payment preselected, progress steps ===== */
add_filter('woocommerce_add_to_cart_validation', function ($ok) {
    if (!empty($_REQUEST['buy_now']) && function_exists('WC') && WC()->cart) {
        WC()->cart->empty_cart();
    }
    return $ok;
});

function ssm_steps($active) {
    $labels = array('Product', 'Payment', 'Order Confirmed');
    echo '<ol class="ssm-steps">';
    foreach ($labels as $i => $l) {
        $n = $i + 1;
        $c = $n < $active ? 'done' : ($n == $active ? 'on' : '');
        echo '<li class="' . $c . '"><span>' . ($n < $active ? '&#10003;' : $n) . '</span>' . esc_html($l) . '</li>';
    }
    echo '</ol>';
}
add_action('woocommerce_before_checkout_form', function () {
    if (WC()->session && !WC()->session->get('chosen_payment_method')) {
        WC()->session->set('chosen_payment_method', 'ssm_demo');
    }
    ssm_steps(2);
}, 1);
add_action('woocommerce_before_thankyou', function () { ssm_steps(3); }, 1);
/* ===== Order tracking with bike rider ===== */
add_action('init', function () {
    register_post_status('wc-shipped', array('label' => 'Shipped', 'public' => true, 'show_in_admin_status_list' => true, 'show_in_admin_all_list' => true, 'label_count' => _n_noop('Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>')));
    register_post_status('wc-out-for-delivery', array('label' => 'Out for Delivery', 'public' => true, 'show_in_admin_status_list' => true, 'show_in_admin_all_list' => true, 'label_count' => _n_noop('Out for Delivery <span class="count">(%s)</span>', 'Out for Delivery <span class="count">(%s)</span>')));
});
add_filter('wc_order_statuses', function ($statuses) {
    $new = array();
    foreach ($statuses as $k => $v) {
        $new[$k] = $v;
        if ($k === 'wc-processing') {
            $new['wc-shipped'] = 'Shipped';
            $new['wc-out-for-delivery'] = 'Out for Delivery';
        }
    }
    return $new;
});
add_action('woocommerce_order_details_before_order_table', 'ssm_tracking');
function ssm_tracking($order) {
    if (!is_a($order, 'WC_Order')) return;
    $st = $order->get_status();
    if (in_array($st, array('cancelled', 'failed', 'refunded'))) return;
    $map = array('pending' => 1, 'on-hold' => 1, 'processing' => 1, 'shipped' => 2, 'out-for-delivery' => 3, 'completed' => 4);
    $cur = isset($map[$st]) ? $map[$st] : 1;
    $steps = array('Order Placed', 'Shipped', 'Out for Delivery', 'Delivered');
    $left  = (($cur - 0.5) / 4) * 100;
    $rider = '<svg viewBox="0 0 80 50" width="70" height="44" xmlns="http://www.w3.org/2000/svg">'
           . '<circle cx="16" cy="38" r="9" fill="none" stroke="#0B2E4F" stroke-width="3"/>'
           . '<circle cx="62" cy="38" r="9" fill="none" stroke="#0B2E4F" stroke-width="3"/>'
           . '<path d="M16 38 L30 38 L40 24 L58 24 L62 38" fill="none" stroke="#0B2E4F" stroke-width="3" stroke-linejoin="round"/>'
           . '<rect x="14" y="22" width="14" height="11" rx="2" fill="#1B7F3B"/>'
           . '<path d="M42 17 L36 30 L42 37" fill="none" stroke="#F59E0B" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>'
           . '<path d="M43 18 L56 23" fill="none" stroke="#F59E0B" stroke-width="3.5" stroke-linecap="round"/>'
           . '<circle cx="45" cy="9" r="6" fill="#F59E0B"/>'
           . '<path d="M39 8 A6 6 0 0 1 51 8 Z" fill="#14632E"/>'
           . '</svg>';
    echo '<div class="ssm-track-wrap"><div class="ssm-rider" style="left:' . esc_attr($left) . '%">' . $rider . '</div>';
    echo '<ol class="ssm-track">';
    foreach ($steps as $i => $label) {
        $n = $i + 1;
        $c = $n < $cur ? 'done' : ($n == $cur ? 'now done' : '');
        echo '<li class="' . $c . '"><span>' . ($n <= $cur ? '&#10003;' : $n) . '</span>' . esc_html($label) . '</li>';
    }
    echo '</ol></div>';
}
/* ===== Return request ===== */
add_action('init', function () {
    register_post_status('wc-return-requested', array('label' => 'Return Requested', 'public' => true, 'show_in_admin_status_list' => true, 'show_in_admin_all_list' => true, 'label_count' => _n_noop('Return Requested <span class="count">(%s)</span>', 'Return Requested <span class="count">(%s)</span>')));
});
add_filter('wc_order_statuses', function ($statuses) {
    $statuses['wc-return-requested'] = 'Return Requested';
    return $statuses;
});

add_action('woocommerce_order_details_after_order_table', 'ssm_return_box');
function ssm_return_box($order) {
    if (!is_a($order, 'WC_Order') || !is_user_logged_in()) return;
    $st = $order->get_status();
    if ($st === 'return-requested') {
        echo '<p class="ssm-return-note">&#10003; Return requested. Our team will contact you soon.</p>';
        return;
    }
    if ($st !== 'completed') return;
    $done = $order->get_date_completed();
    if (!$done || (time() - $done->getTimestamp()) > 7 * DAY_IN_SECONDS) {
        echo '<p class="ssm-return-note">Return window (7 days) is closed for this order.</p>';
        return;
    }
    echo '<form method="post" class="ssm-return-form"><h3>Return this order</h3>';
    wp_nonce_field('ssm_return', 'ssm_return_nonce');
    echo '<input type="hidden" name="ssm_return_order" value="' . esc_attr($order->get_id()) . '">'
       . '<p><select name="ssm_return_reason">'
       . '<option>Damaged product</option><option>Wrong item received</option><option>Quality not as expected</option><option>Other</option>'
       . '</select></p>'
       . '<p><button type="submit" class="button ssm-return-btn">Request Return</button></p></form>';
}
add_action('template_redirect', function () {
    if (empty($_POST['ssm_return_order']) || !is_user_logged_in()) return;
    if (!isset($_POST['ssm_return_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ssm_return_nonce'])), 'ssm_return')) return;
    $order = wc_get_order(absint($_POST['ssm_return_order']));
    if (!$order || (int) $order->get_user_id() !== get_current_user_id() || $order->get_status() !== 'completed') return;
    $reason = sanitize_text_field(wp_unslash($_POST['ssm_return_reason']));
    $order->update_status('return-requested', 'Return requested by customer. Reason: ' . $reason . '. ');
    wc_add_notice('Return request submitted.');
    wp_safe_redirect($order->get_view_order_url());
    exit;
});
/* ===== Flipkart-style login / register ===== */
add_action('woocommerce_before_customer_login_form', function () {
    $logo = get_theme_mod('custom_logo') ? wp_get_attachment_image(get_theme_mod('custom_logo'), 'full', false, array('class' => 'ssm-big-logo')) : '<h1 style="color:#fff">SurplusMart</h1>';
    echo '<div class="ssm-auth"><div class="ssm-auth-left">' . $logo
       . '<h2>Login to continue</h2><p>Get access to bulk deals, verified suppliers, your orders and wishlist.</p></div>'
       . '<div class="ssm-auth-right">';
});
add_action('woocommerce_after_customer_login_form', function () {
    echo '</div></div>';
});

/* Register: name fields, saved to the account */
add_action('woocommerce_register_form_start', function () {
    echo '<p class="form-row form-row-first"><label>First name&nbsp;<span class="required">*</span></label><input type="text" class="input-text" name="ssm_first_name" required></p>'
       . '<p class="form-row form-row-last"><label>Last name&nbsp;<span class="required">*</span></label><input type="text" class="input-text" name="ssm_last_name" required></p>';
});
add_filter('woocommerce_registration_errors', function ($errors) {
    if (empty($_POST['ssm_first_name'])) {
        $errors->add('ssm_fn', 'Please enter your first name.');
    }
    return $errors;
});
add_action('woocommerce_created_customer', function ($uid) {
    $f = isset($_POST['ssm_first_name']) ? sanitize_text_field(wp_unslash($_POST['ssm_first_name'])) : '';
    $l = isset($_POST['ssm_last_name']) ? sanitize_text_field(wp_unslash($_POST['ssm_last_name'])) : '';
    update_user_meta($uid, 'first_name', $f);
    update_user_meta($uid, 'last_name', $l);
    update_user_meta($uid, 'billing_first_name', $f);
    update_user_meta($uid, 'billing_last_name', $l);
    wp_update_user(array('ID' => $uid, 'display_name' => trim($f . ' ' . $l)));
});

/* After login / register go to Shop */
add_filter('woocommerce_login_redirect', function () { return wc_get_page_permalink('shop'); });
add_filter('woocommerce_registration_redirect', function () { return wc_get_page_permalink('shop'); });

/* Menu: "My account" becomes "Hi, Name" after login */
add_filter('nav_menu_item_title', function ($title, $item) {
    if (is_user_logged_in() && !empty($item->url) && stripos($item->url, 'my-account') !== false) {
        $u = wp_get_current_user();
        $n = $u->first_name ? $u->first_name : $u->display_name;
        return 'Hi, ' . esc_html($n);
    }
    return $title;
}, 10, 2);
/* ===== Login first, then Home ===== */
add_action('template_redirect', function () {
    if (is_user_logged_in() || is_admin()) return;
    if (wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) return;
    if (function_exists('is_account_page') && is_account_page()) return;   // login / register / lost password
    if (is_page('vendor-onboarding')) return;                              // supplier registration stays open
    wp_safe_redirect(wc_get_page_permalink('myaccount'));
    exit;
}, 5);

/* After login or register -> Home page */
add_filter('woocommerce_login_redirect', function () { return home_url('/'); }, 20);
add_filter('woocommerce_registration_redirect', function () { return home_url('/'); }, 20);
/* ===== Register first, Login on switch ===== */
add_action('woocommerce_after_customer_login_form', function () {
$start = isset($_POST['register']) ? 'register' : 'login';
    echo '<script>(function(){var l=document.querySelector(".ssm-auth-right .u-column1"),r=document.querySelector(".ssm-auth-right .u-column2");if(!l||!r)return;'
       . 'var p=document.createElement("p");p.className="ssm-switch";r.parentNode.appendChild(p);var mode="' . esc_js($start) . '";'
       . 'function render(){l.style.display=mode==="login"?"":"none";r.style.display=mode==="register"?"":"none";'
       . 'p.innerHTML=mode==="register"?"Existing user? <a href=\"#\">Login</a>":"New user? <a href=\"#\">Register</a>";'
       . 'p.querySelector("a").onclick=function(e){e.preventDefault();mode=mode==="register"?"login":"register";render();};}render();})();</script>';
}, 5);
/* ===== Wishlist + Cart icons (top right, every page) ===== */
function ssm_icons_html() {
    $n  = (function_exists('WC') && WC()->cart) ? WC()->cart->get_cart_contents_count() : 0;
    $wl = function_exists('tinv_url_wishlist_default') ? tinv_url_wishlist_default() : home_url('/my-wishlist/');
    $heart = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 21s-7-4.5-9.5-9A5.5 5.5 0 0 1 12 6a5.5 5.5 0 0 1 9.5 6c-2.5 4.5-9.5 9-9.5 9z"/></svg>';
    $cart  = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.5 11h10l2-8H6.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/></svg>';
    return '<div class="ssm-icons">'
         . '<a class="ssm-ic-btn" href="' . esc_url($wl) . '" title="Wishlist">' . $heart . '<span>Wishlist</span></a>'
         . '<a class="ssm-ic-btn" href="' . esc_url(wc_get_cart_url()) . '" title="Cart">' . $cart . '<span>Cart</span><b class="ssm-cart-count">' . intval($n) . '</b></a>'
         . '</div>';
}
add_action('wp_footer', function () {
    if (is_admin() || !is_user_logged_in() || !function_exists('WC')) return;
    echo ssm_icons_html();
});
add_filter('woocommerce_add_to_cart_fragments', function ($f) {
    $f['div.ssm-icons'] = ssm_icons_html();
    return $f;
});
/* ===== Cancel Order ===== */
add_action('woocommerce_order_details_after_order_table', 'ssm_cancel_box');
function ssm_cancel_box($order) {
    if (!is_user_logged_in() || $order->get_user_id() !== get_current_user_id()) return;
    if (!$order->has_status(array('pending', 'on-hold', 'processing'))) return;
    echo '<form method="post" class="ssm-cancel-box" onsubmit="return confirm(\'Are you sure you want to cancel this order\');">';
    wp_nonce_field('ssm_cancel_' . $order->get_id(), 'ssm_cancel_nonce');
    echo '<input type="hidden" name="ssm_cancel_order" value="' . esc_attr($order->get_id()) . '">';
    echo '<strong>want to cancel this order</strong> you can cancel it before it is shipped';
    echo '<button type="submit" class="ssm-cancel-btn">Cancel Order</button>';
    echo '</form>';
}

add_action('template_redirect', 'ssm_cancel_handler');
function ssm_cancel_handler() {
    if (empty($_POST['ssm_cancel_order']) || !is_user_logged_in()) return;
    $id = absint($_POST['ssm_cancel_order']);
    if (!isset($_POST['ssm_cancel_nonce']) || !wp_verify_nonce($_POST['ssm_cancel_nonce'], 'ssm_cancel_' . $id)) return;
    $order = wc_get_order($id);
    if (!$order || $order->get_user_id() !== get_current_user_id()) return;
    if (!$order->has_status(array('pending', 'on-hold', 'processing'))) return;
    $order->update_status('cancelled', 'Customer cancelled the order.');
    wc_add_notice('Your order #' . $order->get_order_number() . ' has been cancelled.', 'success');
    wp_safe_redirect($order->get_view_order_url());
    exit;
}
/* ===== Team Insights on Vendor Onboarding ===== */
add_filter('the_content', 'ssm_insights_append');
function ssm_insights_append($c) {
    if (!is_page('vendor-onboarding') || !in_the_loop() || !is_main_query()) return $c;
    return $c . ssm_insights_html();
}

function ssm_insights_html() {
    $HIGH = 100; $MED = 30; // Demand AI thresholds (change if your Demand AI page uses other numbers)
    $products = wc_get_products(array('limit' => 40, 'status' => 'publish'));
    $names = $stock = $disc = $pred = $pcol = array();
    $cats = array(); $hi = $me = $lo = 0; $units = 0;
    foreach ($products as $p) {
        $names[] = wp_trim_words($p->get_name(), 3, '');
        $s = (int) $p->get_stock_quantity(); $units += $s; $stock[] = $s;
        $reg = (float) $p->get_regular_price(); $sale = (float) $p->get_sale_price();
        $disc[] = ($reg > 0 && $sale > 0) ? round(($reg - $sale) / $reg * 100) : 0;
        $sold = (int) $p->get_total_sales(); $pr = round($sold * 1.1); $pred[] = $pr;
        if ($pr >= $HIGH) { $hi++; $pcol[] = '#1B7F3B'; }
        elseif ($pr >= $MED) { $me++; $pcol[] = '#F59E0B'; }
        else { $lo++; $pcol[] = '#94A3B8'; }
        $t = get_the_terms($p->get_id(), 'product_cat');
        $cn = ($t && !is_wp_error($t)) ? $t[0]->name : 'Other';
        $cats[$cn] = (isset($cats[$cn]) ? $cats[$cn] : 0) + $sold;
    }
    $vc = count_users(); $vendors = isset($vc['avail_roles']['seller']) ? (int) $vc['avail_roles']['seller'] : 0;
    $orders = count(wc_get_orders(array('limit' => -1, 'return' => 'ids')));
    $d = array('n' => $names, 'stock' => $stock, 'disc' => $disc, 'pred' => $pred, 'pcol' => $pcol,
               'cat' => array_keys($cats), 'catv' => array_values($cats), 'lvl' => array($hi, $me, $lo));
    ob_start(); ?>
    <style>
    .ssm-ins{margin:40px 0;font-family:inherit}
    .ssm-ins h2{color:#0B2E4F;border-left:6px solid #1B7F3B;padding-left:12px;margin:0 0 16px}
    .ssm-sec{background:#fff;border:1px solid #D9E2EC;border-radius:14px;padding:20px;margin-bottom:24px;box-shadow:0 2px 8px rgba(11,46,79,.06)}
    .ssm-sec h3{margin:0 0 4px;color:#14632E}.ssm-sec .role{color:#64748B;font-size:13px;margin-bottom:14px}
    .ssm-kpis{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px}
    .ssm-kpi{flex:1;min-width:120px;background:#EAF6E8;border-radius:10px;padding:12px;text-align:center}
    .ssm-kpi b{display:block;font-size:26px;color:#1B7F3B}.ssm-kpi span{font-size:12px;color:#0B2E4F}
    .ssm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:20px}
    .ssm-grid div{position:relative;height:280px}
    </style>
    <div class="ssm-ins">
      <h2>Marketplace Insights</h2>

      <div class="ssm-sec">
        <h3>1. Data Engineering</h3><div class="role">Live data from vendors, products and orders</div>
        <div class="ssm-kpis">
          <div class="ssm-kpi"><b><?php echo $vendors; ?></b><span>Vendors</span></div>
          <div class="ssm-kpi"><b><?php echo count($products); ?></b><span>Products</span></div>
          <div class="ssm-kpi"><b><?php echo $units; ?></b><span>Units in stock</span></div>
          <div class="ssm-kpi"><b><?php echo $orders; ?></b><span>Orders</span></div>
        </div>
        <div class="ssm-grid"><div><canvas id="ssmC1"></canvas></div></div>
      </div>

      <div class="ssm-sec">
        <h3>2. Data Analytics</h3><div class="role">Which categories sell and how big the discounts are</div>
        <div class="ssm-grid"><div><canvas id="ssmC2"></canvas></div><div><canvas id="ssmC3"></canvas></div></div>
      </div>

      <div class="ssm-sec">
        <h3>3. Data Science</h3><div class="role">Demand prediction = units sold in last 30 days x 1.1</div>
        <div class="ssm-grid"><div><canvas id="ssmC4"></canvas></div><div><canvas id="ssmC5"></canvas></div></div>
      </div>
    </div>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <script>
    (function(){
      var D = <?php echo wp_json_encode($d); ?>;
      var G='#1B7F3B', O='#F59E0B', N='#0B2E4F';
      function bar(id,label,data,color,title){
        new Chart(document.getElementById(id),{type:'bar',data:{labels:D.n,datasets:[{label:label,data:data,backgroundColor:color}]},
        options:{maintainAspectRatio:false,plugins:{title:{display:true,text:title},legend:{display:false}},scales:{y:{beginAtZero:true}}}});
      }
      function pie(id,labels,data,colors,title){
        new Chart(document.getElementById(id),{type:'doughnut',data:{labels:labels,datasets:[{data:data,backgroundColor:colors}]},
        options:{maintainAspectRatio:false,plugins:{title:{display:true,text:title}}}});
      }
      bar('ssmC1','Units',D.stock,G,'Live stock by product');
      pie('ssmC2',D.cat,D.catv,[G,O,N,'#14632E','#94A3B8','#F97316'],'Sales by category');
      bar('ssmC3','% off',D.disc,O,'Discount % by product');
      bar('ssmC4','Predicted demand',D.pred,D.pcol,'Predicted demand by product');
      pie('ssmC5',['High','Medium','Low'],D.lvl,[G,O,'#94A3B8'],'Demand level split');
    })();
    </script>
    <?php
    return ob_get_clean();
}


