<?php
/**
 * Plugin Name: WooCommerce Quantity Stepper (Category-based)
 * Description: اضافه کردن بخش پیکربندی برای انتخاب دسته‌هایی که باید خرید در مضارب خاص (مثلاً 20) انجام شود + اعمال رفتار step/min برای محصولات آن دسته.
 * Version: 1.1.0
 * Author: Ravino 
 * Text Domain: wc-quantity-stepper
 */

// جلوگیری از اجرا خارج از وردپرس
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 1) اضافه کردن سکشن جدید در تنظیمات ووکامرس -> Products
 */
add_filter( 'woocommerce_get_sections_products', function( $sections ) {
    $sections['quantity_steps'] = __( 'Quantity Steps', 'wc-quantity-stepper' );
    return $sections;
});

/**
 * 2) افزودن فیلدها برای سکشن جدید
 *    از تنظیمات ووکامرس استفاده می‌کنیم تا فرم ذخیره شود خودکار.
 */
add_filter( 'woocommerce_get_settings_products', function( $settings, $current_section ) {

    if ( 'quantity_steps' === $current_section ) {

        $options_id = 'wc_qs_options';

        $settings = array();

        $settings[] = array(
            'name' => __( 'Quantity Steps Settings', 'wc-quantity-stepper' ),
            'type' => 'title',
            'desc' => __( 'در این بخش دسته‌هایی که باید خرید در مضارب خاص انجام شود را انتخاب کنید. دسته‌ها به‌صورت ایجکسی جستجو می‌شوند. مقدار step هم می‌تواند تغییر کند.', 'wc-quantity-stepper' ),
            'id'   => $options_id
        );

        // فیلد ذخیره‌شونده آی‌دی دسته‌ها (کامای جدا)
        $settings[] = array(
            'name' => __( 'Selected Categories', 'wc-quantity-stepper' ),
            'type' => 'textarea',
            'desc' => __( 'دسته‌هایی که می‌خواهید محدودیت (step) روی آن‌ها اعمال شود. (فایل JS المان زیباتر با قابلیت جستجو جایگزین خواهد شد).', 'wc-quantity-stepper' ),
            'id'   => 'wc_qs_categories',
            'default' => ''
        );

        // فیلد step value (پیش‌فرض 20)
        $settings[] = array(
            'name' => __( 'Step value', 'wc-quantity-stepper' ),
            'type' => 'number',
            'desc' => __( 'ضریب/قدم خرید (مثلاً 20).', 'wc-quantity-stepper' ),
            'id'   => 'wc_qs_step',
            'default' => 20,
            'css' => 'width:100px;'
        );

        $settings[] = array(
            'type' => 'sectionend',
            'id'   => $options_id
        );

        return $settings;
    }

    return $settings;
}, 10, 2 );

/**
 * 3) enqueue script/style برای صفحه تنظیماتِ ما (فقط در صفحه ووکامرس settings)
 */
add_action( 'admin_enqueue_scripts', function( $hook ) {

    // فقط وقتیکه تو صفحه تنظیمات ووکامرس هستیم
    $screen = get_current_screen();
    if ( ! $screen ) return;

    // صفحهِ settings ووکامرس: wc-settings
    if ( 'woocommerce_page_wc-settings' !== $screen->id ) return;

    // فقط وقتی سکشن ما بازه (query param section=quantity_steps)
    if ( isset( $_GET['tab'] ) && 'products' === $_GET['tab'] && isset( $_GET['section'] ) && 'quantity_steps' === $_GET['section'] ) {

        // select2 از وردپرس استفاده می‌کنیم (در نسخه WP core ممکنه نباشه) - بنابراین از CDN ساده استفاده میکنیم
        wp_enqueue_style( 'wc-qs-select2-css', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', array(), '4.1.0' );
        wp_enqueue_script( 'wc-qs-select2-js', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array('jquery'), '4.1.0', true );

        // اسکریپت admin خودمون
        wp_enqueue_script( 'wc-qs-admin', plugin_dir_url( __FILE__ ) . 'admin-wc-qs.js', array( 'jquery', 'wc-qs-select2-js' ), '1.0.0', true );
        wp_localize_script( 'wc-qs-admin', 'wc_qs_vars', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'wc_qs_nonce' ),
            'selected' => get_option( 'wc_qs_categories', '' ),
        ) );
    }
});

/**
 * 4) AJAX handler برای جستجوی categories (برای select2)
 */
add_action( 'wp_ajax_wc_qs_search_cats', function() {
    check_ajax_referer( 'wc_qs_nonce', 'nonce' );

    $term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';

    $args = array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => false,
    );

    if ( $term ) {
        $args['search'] = $term;
    }

    $cats = get_terms( $args );

    $results = array();

    if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
        foreach ( $cats as $c ) {
            $results[] = array(
                'id' => $c->term_id,
                'text' => $c->name . ' (' . $c->slug . ')',
            );
        }
    }

    wp_send_json( $results );
});
add_filter( 'woocommerce_quantity_input_args', function( $args, $product ) {

    $cats_csv = get_option( 'wc_qs_categories', '' );
    $step = intval( get_option( 'wc_qs_step', 20 ) );
    if ( $step <= 0 ) $step = 20;

    if ( empty( $cats_csv ) ) {
        return $args;
    }

    $cat_ids = array_filter( array_map( 'absint', explode( ',', $cats_csv ) ) );
    if ( empty( $cat_ids ) ) {
        return $args;
    }
    foreach ( $cat_ids as $cat_id ) {
        if ( has_term( (int)$cat_id, 'product_cat', $product->get_id() ) ) {
            $args['step'] = $step;
            $args['min_value'] = $step;
            break;
        }
    }

    return $args;
}, 10, 2 );



add_filter( 'woocommerce_add_to_cart_validation', function( $passed, $product_id, $quantity ) {

    $step     = intval( get_option( 'wc_qs_step', 20 ) );
    $cats_csv = get_option( 'wc_qs_categories', '' );

    if ( empty( $cats_csv ) || $step <= 0 ) {
        return $passed;
    }

    $cat_ids = array_map( 'absint', explode( ',', $cats_csv ) );


    if ( ! has_term( $cat_ids, 'product_cat', $product_id ) ) {
        return $passed;
    }

   
    if ( $quantity % $step !== 0 ) {

        $next_valid = ceil( $quantity / $step ) * $step;

        wc_add_notice(
            sprintf(
                '❌ این محصول فقط باید مضربی از %d خریداری شود. لطفاً تعداد را به %d عدد افزایش دهید.',
                $step,
                $next_valid
            ),
            'error'
        );

        return false;
    }

    return $passed;

}, 10, 3 );



add_action( 'woocommerce_check_cart_items', function() {

    $step     = intval( get_option( 'wc_qs_step', 20 ) );
    $cats_csv = get_option( 'wc_qs_categories', '' );

    if ( empty( $cats_csv ) || $step <= 0 ) {
        return;
    }

    $cat_ids = array_map( 'absint', explode( ',', $cats_csv ) );

    foreach ( WC()->cart->get_cart() as $cart_item ) {

        $product_id = $cart_item['product_id'];
        $qty        = $cart_item['quantity'];

        if ( has_term( $cat_ids, 'product_cat', $product_id ) && $qty % $step !== 0 ) {

            $next_valid = ceil( $qty / $step ) * $step;

            wc_add_notice(
                sprintf(
                    '❌ تعداد محصول «%s» باید مضربی از %d باشد. مقدار صحیح: %d',
                    get_the_title( $product_id ),
                    $step,
                    $next_valid
                ),
                'error'
            );
        }
    }
});
