<?php
/**
 * Plugin Name: Frendy Orders API
 * Description: Custom REST API endpoints for WooCommerce orders, products, and pets.
 * Version: 1.6
 * Author: Steven Mathew
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register REST API routes
 */
add_action('rest_api_init', function () {

    register_rest_route('frendy/v1', '/orders', [
        'methods'             => 'GET',
        'callback'            => 'frendy_fb_get_orders_by_email',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/orders', [
        'methods'             => 'POST',
        'callback'            => 'frendy_fb_create_booking_order',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/orders/(?P<id>\d+)/reschedule', [
        'methods'             => 'POST',
        'callback'            => 'frendy_fb_reschedule_booking_order',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/orders/(?P<id>\d+)/cancel', [
        'methods'             => 'POST',
        'callback'            => 'frendy_fb_cancel_booking_order',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/products', [
        'methods'             => 'GET',
        'callback'            => 'frendy_fb_get_products',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/background-images', [
        'methods'             => 'GET',
        'callback'            => 'frendy_fb_get_background_images',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/store-checkout', [
        'methods'             => 'POST',
        'callback'            => 'frendy_fb_create_store_checkout',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/pets', [
        'methods'             => 'GET',
        'callback'            => 'frendy_fb_get_pets',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/pets', [
        'methods'             => 'POST',
        'callback'            => 'frendy_fb_create_pet',
        'permission_callback' => '__return_true',
    ]);
});

/**
 * Fetch WooCommerce orders by customer email
 */
function frendy_fb_get_orders_by_email($request) {

    if (!function_exists('wc_get_orders')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $email = sanitize_email($request->get_param('email'));

    if (empty($email)) {
        return new WP_Error('no_email', 'Email is required.', ['status' => 400]);
    }

    $orders = wc_get_orders([
        'limit'         => -1,
        'billing_email' => $email,
        'orderby'       => 'date',
        'order'         => 'DESC',
    ]);

    $data = [];

    foreach ($orders as $order) {
        $line_items = [];

        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $image = $product ? wp_get_attachment_url($product->get_image_id()) : null;

            $line_items[] = [
                'product_id' => $item->get_product_id(),
                'name'       => $item->get_name(),
                'quantity'   => $item->get_quantity(),
                'total'      => $item->get_total(),
                'image'      => $image,
            ];
        }

        $date_created = $order->get_date_created();

        $data[] = [
            'id'            => $order->get_id(),
            'total'         => $order->get_total(),
            'status'        => $order->get_status(),
            'date'          => $date_created ? $date_created->date('c') : '',
            'pet_id'        => $order->get_meta('pet_id'),
            'provider_id'   => $order->get_meta('provider_id'),
            'booking_date'  => $order->get_meta('booking_date'),
            'drop_off_time' => $order->get_meta('drop_off_time'),
            'pick_up_time'  => $order->get_meta('pick_up_time'),
            'booking_type'  => $order->get_meta('booking_type'),
            'items'         => $line_items,
        ];
    }

    return rest_ensure_response($data);
}

/**
 * Create WooCommerce booking order
 */
function frendy_fb_create_booking_order($request) {

    if (!function_exists('wc_create_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $product_id    = absint($request->get_param('product_id'));
    $pet_id        = absint($request->get_param('pet_id'));
    $provider_id   = absint($request->get_param('provider_id'));
    $booking_date  = sanitize_text_field($request->get_param('booking_date'));
    $drop_off_time = sanitize_text_field($request->get_param('drop_off_time'));
    $pick_up_time  = sanitize_text_field($request->get_param('pick_up_time'));
    $booking_type  = sanitize_text_field($request->get_param('booking_type'));

    $first_name = sanitize_text_field($request->get_param('first_name'));
    $last_name  = sanitize_text_field($request->get_param('last_name'));
    $email      = sanitize_email($request->get_param('email'));
    $phone      = sanitize_text_field($request->get_param('phone'));

    if (!$product_id || !$pet_id || !$provider_id || empty($booking_date) || empty($email)) {
        return new WP_Error(
            'missing_fields',
            'product_id, pet_id, provider_id, booking_date, and email are required.',
            ['status' => 400]
        );
    }

    $product = wc_get_product($product_id);

    if (!$product) {
        return new WP_Error('invalid_product', 'Product not found.', ['status' => 404]);
    }

    /**
     * Backend overbooking protection
     */
    $capacity = function_exists('get_field') ? (int) get_field('daily_capacity', $provider_id) : 0;

    if ($capacity <= 0) {
        return new WP_Error(
            'invalid_capacity',
            'Provider capacity is missing or invalid.',
            ['status' => 400]
        );
    }

    $existing_orders = wc_get_orders([
        'limit'      => -1,
        'status'     => ['pending', 'processing', 'completed', 'on-hold'],
        'meta_query' => [
            'relation' => 'AND',
            [
                'key'   => 'provider_id',
                'value' => $provider_id,
            ],
            [
                'key'   => 'booking_date',
                'value' => $booking_date,
            ],
        ],
        'return' => 'ids',
    ]);

    $booked    = count($existing_orders);
    $remaining = $capacity - $booked;

    if ($remaining <= 0) {
        return new WP_Error(
            'provider_full',
            'Provider is fully booked for this date.',
            ['status' => 400]
        );
    }

    $order = wc_create_order();

    if (is_wp_error($order)) {
        return $order;
    }

    $order->add_product($product, 1);

    $order->set_billing_first_name($first_name);
    $order->set_billing_last_name($last_name);
    $order->set_billing_email($email);
    $order->set_billing_phone($phone);

    $order->update_meta_data('pet_id', $pet_id);
    $order->update_meta_data('provider_id', $provider_id);
    $order->update_meta_data('booking_date', $booking_date);
    $order->update_meta_data('drop_off_time', $drop_off_time);
    $order->update_meta_data('pick_up_time', $pick_up_time);
    $order->update_meta_data('booking_type', $booking_type ?: 'dog_daycare');

    $order->calculate_totals();
    $order->update_status('pending', 'Frendy booking order created from API.');
    $order->save();

    return rest_ensure_response([
        'success'      => true,
        'message'      => 'Booking order created successfully.',
        'order_id'     => $order->get_id(),
        'order_status' => $order->get_status(),
        'total'        => $order->get_total(),
        'payment_url'  => $order->get_checkout_payment_url(),
        'availability' => [
            'capacity'         => $capacity,
            'booked_before'    => $booked,
            'remaining_before' => $remaining,
        ],
        'booking'      => [
            'pet_id'        => $pet_id,
            'provider_id'   => $provider_id,
            'booking_date'  => $booking_date,
            'drop_off_time' => $drop_off_time,
            'pick_up_time'  => $pick_up_time,
            'booking_type'  => $booking_type ?: 'dog_daycare',
        ],
    ]);
}

/**
 * Reschedule an existing WooCommerce booking order.
 */
function frendy_fb_reschedule_booking_order($request) {
    if (!function_exists('wc_get_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $order_id = absint($request['id']);
    $order = wc_get_order($order_id);

    if (!$order) {
        return new WP_Error('order_not_found', 'Order not found.', ['status' => 404]);
    }

    $email = sanitize_email($request->get_param('email'));
    $booking_date = sanitize_text_field($request->get_param('booking_date'));
    $drop_off_time = sanitize_text_field($request->get_param('drop_off_time'));
    $pick_up_time = sanitize_text_field($request->get_param('pick_up_time'));

    if (empty($booking_date) || empty($drop_off_time) || empty($pick_up_time)) {
        return new WP_Error(
            'missing_fields',
            'booking_date, drop_off_time, and pick_up_time are required.',
            ['status' => 400]
        );
    }

    if (!empty($email)) {
        $billing_email = sanitize_email($order->get_billing_email());
        if ($billing_email !== $email) {
            return new WP_Error('forbidden', 'This order does not belong to that email.', ['status' => 403]);
        }
    }

    $provider_id = absint($order->get_meta('provider_id'));
    $original_booking_date = sanitize_text_field($order->get_meta('booking_date'));
    $original_drop_off_time = sanitize_text_field($order->get_meta('drop_off_time'));
    $original_pick_up_time = sanitize_text_field($order->get_meta('pick_up_time'));

    $new_drop_off = frendy_fb_build_booking_datetime($booking_date, $drop_off_time);
    $new_pick_up = frendy_fb_build_booking_datetime($booking_date, $pick_up_time);

    if (!$new_drop_off || !$new_pick_up) {
        return new WP_Error('invalid_time', 'Invalid booking date or time.', ['status' => 400]);
    }

    $minimum_reschedule_time = new DateTime('now', wp_timezone());
    $minimum_reschedule_time->modify('+12 hours');
    if ($new_drop_off < $minimum_reschedule_time) {
        return new WP_Error(
            'reschedule_too_soon',
            'Rescheduled drop-off must be at least 12 hours from now.',
            [
                'status' => 400,
                'minimum_drop_off' => $minimum_reschedule_time->format('Y-m-d H:i:s'),
            ]
        );
    }

    if ($new_pick_up <= $new_drop_off) {
        return new WP_Error('invalid_pick_up', 'Pick-up time must be after drop-off time.', ['status' => 400]);
    }

    if ($provider_id > 0) {
        $capacity = function_exists('get_field') ? (int) get_field('daily_capacity', $provider_id) : 0;
        if ($capacity > 0) {
            $existing_orders = wc_get_orders([
                'limit'      => -1,
                'status'     => ['pending', 'processing', 'completed', 'on-hold'],
                'exclude'    => [$order_id],
                'meta_query' => [
                    'relation' => 'AND',
                    [
                        'key'   => 'provider_id',
                        'value' => $provider_id,
                    ],
                    [
                        'key'   => 'booking_date',
                        'value' => $booking_date,
                    ],
                ],
                'return' => 'ids',
            ]);

            if (count($existing_orders) >= $capacity) {
                return new WP_Error(
                    'provider_full',
                    'Provider is fully booked for this new date.',
                    ['status' => 400]
                );
            }
        }
    }

    $order->update_meta_data('booking_date', $booking_date);
    $order->update_meta_data('drop_off_time', $drop_off_time);
    $order->update_meta_data('pick_up_time', $pick_up_time);
    $order->add_order_note(
        sprintf(
            'Booking rescheduled from %s %s-%s to %s %s-%s.',
            $original_booking_date,
            $original_drop_off_time,
            $original_pick_up_time,
            $booking_date,
            $drop_off_time,
            $pick_up_time
        )
    );
    $order->save();

    return rest_ensure_response([
        'success' => true,
        'order_id' => $order_id,
        'booking_date' => $booking_date,
        'drop_off_time' => $drop_off_time,
        'pick_up_time' => $pick_up_time,
        'status' => $order->get_status(),
    ]);
}

function frendy_fb_cancel_booking_order($request) {
    if (!function_exists('wc_get_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $order_id = absint($request['id']);
    $order = wc_get_order($order_id);

    if (!$order) {
        return new WP_Error('order_not_found', 'Order not found.', ['status' => 404]);
    }

    $email = sanitize_email($request->get_param('email'));
    if (!empty($email)) {
        $billing_email = sanitize_email($order->get_billing_email());
        if ($billing_email !== $email) {
            return new WP_Error('forbidden', 'This order does not belong to that email.', ['status' => 403]);
        }
    }

    $status = $order->get_status();
    if (in_array($status, ['cancelled', 'failed', 'refunded'], true)) {
        return new WP_Error('already_closed', 'This booking is already closed.', ['status' => 400]);
    }

    $booking_date = sanitize_text_field($order->get_meta('booking_date'));
    $drop_off_time = sanitize_text_field($order->get_meta('drop_off_time'));
    $drop_off_date_time = frendy_fb_build_booking_datetime($booking_date, $drop_off_time);

    if (!$drop_off_date_time) {
        return new WP_Error('invalid_booking_time', 'Booking drop-off time is invalid.', ['status' => 400]);
    }

    $minimum_cancel_cutoff = new DateTime('now', wp_timezone());
    $minimum_cancel_cutoff->modify('+12 hours');
    if ($drop_off_date_time < $minimum_cancel_cutoff) {
        return new WP_Error(
            'cancel_too_late',
            'Bookings cannot be cancelled within 12 hours of the drop-off time.',
            [
                'status' => 400,
                'drop_off_time' => $drop_off_date_time->format('Y-m-d H:i:s'),
            ]
        );
    }

    $order->update_status('cancelled', 'Frendy booking cancelled from API.');
    $order->save();

    return rest_ensure_response([
        'success' => true,
        'order_id' => $order_id,
        'status' => $order->get_status(),
    ]);
}

function frendy_fb_build_booking_datetime($date, $time) {
    if (empty($date) || empty($time)) {
        return null;
    }

    try {
        return new DateTime($date . ' ' . $time, wp_timezone());
    } catch (Exception $exception) {
        return null;
    }
}

/**
 * Fetch WooCommerce products
 */
function frendy_fb_get_products($request) {

    if (!function_exists('wc_get_products')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $products = wc_get_products([
        'status'  => 'publish',
        'limit'   => 100,
        'orderby' => 'date',
        'order'   => 'DESC',
    ]);

    $data = [];

    foreach ($products as $product) {
        $categories = wp_get_post_terms($product->get_id(), 'product_cat');
        $category_name = !empty($categories) && !is_wp_error($categories) ? $categories[0]->name : '';

        $type = $product->get_type();
        $external_url = ($type === 'external') ? get_post_meta($product->get_id(), '_product_url', true) : '';

        $data[] = [
            'id'           => $product->get_id(),
            'name'         => $product->get_name(),
            'price'        => $product->get_price(),
            'description'  => $product->get_description(),
            'image'        => wp_get_attachment_url($product->get_image_id()),
            'category'     => $category_name,
            'type'         => $type,
            'external_url' => $external_url,
        ];
    }

    return rest_ensure_response($data);
}

/**
 * Fetch background images from Pexels without exposing the API key to the app.
 */
function frendy_fb_get_background_images($request) {
    $api_key = defined('FRENDY_PEXELS_API_KEY') ? FRENDY_PEXELS_API_KEY : getenv('FRENDY_PEXELS_API_KEY');

    if (empty($api_key)) {
        return new WP_Error(
            'missing_pexels_key',
            'Pexels API key is not configured on the server.',
            ['status' => 500]
        );
    }

    $query = sanitize_text_field($request->get_param('query'));
    $query = !empty($query) ? $query : 'dogs';
    $per_page = absint($request->get_param('per_page'));
    $per_page = $per_page > 0 ? min($per_page, 20) : 10;

    $url = add_query_arg([
        'query' => $query,
        'orientation' => 'portrait',
        'per_page' => $per_page,
    ], 'https://api.pexels.com/v1/search');

    $response = wp_remote_get($url, [
        'headers' => [
            'Authorization' => $api_key,
        ],
        'timeout' => 15,
    ]);

    if (is_wp_error($response)) {
        return new WP_Error(
            'pexels_request_failed',
            $response->get_error_message(),
            ['status' => 502]
        );
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);

    if ($status_code < 200 || $status_code >= 300 || !is_array($body)) {
        return new WP_Error(
            'pexels_bad_response',
            'Failed to fetch images from Pexels.',
            ['status' => 502, 'body' => $body]
        );
    }

    $images = [];

    if (!empty($body['photos']) && is_array($body['photos'])) {
        foreach ($body['photos'] as $photo) {
            if (!empty($photo['src']['portrait'])) {
                $images[] = esc_url_raw($photo['src']['portrait']);
            }
        }
    }

    return rest_ensure_response([
        'images' => $images,
    ]);
}

/**
 * Create a WooCommerce order and return the hosted checkout URL.
 */
function frendy_fb_create_store_checkout($request) {
    if (!function_exists('wc_create_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $params = $request->get_json_params();
    $billing = isset($params['billing']) && is_array($params['billing']) ? $params['billing'] : [];
    $line_items = isset($params['line_items']) && is_array($params['line_items']) ? $params['line_items'] : [];

    if (empty($billing['email']) || empty($line_items)) {
        return new WP_Error(
            'missing_fields',
            'Billing email and at least one line item are required.',
            ['status' => 400]
        );
    }

    $order = wc_create_order();

    if (is_wp_error($order)) {
        return $order;
    }

    foreach ($line_items as $item) {
        $product_id = isset($item['product_id']) ? absint($item['product_id']) : 0;
        $quantity = isset($item['quantity']) ? max(1, absint($item['quantity'])) : 1;

        if (!$product_id) {
            continue;
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            return new WP_Error('invalid_product', 'One or more products were not found.', ['status' => 404]);
        }

        $order->add_product($product, $quantity);
    }

    if (!$order->get_items()) {
        return new WP_Error('empty_order', 'No valid products were provided.', ['status' => 400]);
    }

    $order->set_billing_first_name(sanitize_text_field($billing['first_name'] ?? ''));
    $order->set_billing_last_name(sanitize_text_field($billing['last_name'] ?? ''));
    $order->set_billing_email(sanitize_email($billing['email'] ?? ''));
    $order->set_billing_phone(sanitize_text_field($billing['phone'] ?? ''));
    $order->set_billing_address_1(sanitize_text_field($billing['address_1'] ?? ''));
    $order->set_billing_city(sanitize_text_field($billing['city'] ?? ''));
    $order->set_billing_state(sanitize_text_field($billing['state'] ?? ''));
    $order->set_billing_postcode(sanitize_text_field($billing['postcode'] ?? ''));
    $order->set_billing_country(sanitize_text_field($billing['country'] ?? ''));
    $order->set_payment_method('woocommerce_payments');
    $order->set_payment_method_title('Credit Card (WooPayments)');

    $order->calculate_totals();
    $order->update_status('pending', 'Frendy store checkout created from API.');
    $order->save();

    return rest_ensure_response([
        'success' => true,
        'order_id' => $order->get_id(),
        'checkout_url' => $order->get_checkout_payment_url(),
        'status' => $order->get_status(),
        'total' => $order->get_total(),
    ]);
}

/**
 * Register Pet Custom Post Type
 */
add_action('init', 'frendy_fb_register_pet_cpt');

function frendy_fb_register_pet_cpt() {

    register_post_type('pet', [
        'labels' => [
            'name'               => 'Pets',
            'singular_name'      => 'Pet',
            'add_new'            => 'Add New',
            'add_new_item'       => 'Add New Pet',
            'edit_item'          => 'Edit Pet',
            'new_item'           => 'New Pet',
            'view_item'          => 'View Pet',
            'search_items'       => 'Search Pets',
            'not_found'          => 'No pets found',
            'not_found_in_trash' => 'No pets found in Trash',
            'menu_name'          => 'Pets',
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => true,
        'menu_icon'       => 'dashicons-admin-users',
        'supports'        => ['title', 'author'],
        'show_in_rest'    => true,
        'has_archive'     => false,
        'rewrite'         => false,
        'capability_type' => 'post',
        'map_meta_cap'    => true,
    ]);
}

/**
 * Fetch pets
 */
function frendy_fb_get_pets($request) {

    $pets = get_posts([
        'post_type'      => 'pet',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ]);

    $data = [];

    foreach ($pets as $pet) {
        $data[] = frendy_fb_format_pet_data($pet->ID);
    }

    return rest_ensure_response($data);
}

/**
 * Create pet
 */
function frendy_fb_create_pet($request) {

    $name = sanitize_text_field($request->get_param('name'));

    if (empty($name)) {
        return new WP_Error('missing_name', 'Pet name is required.', ['status' => 400]);
    }

    $pet_id = wp_insert_post([
        'post_type'   => 'pet',
        'post_title'  => $name,
        'post_status' => 'publish',
        'post_author' => get_current_user_id(),
    ]);

    if (is_wp_error($pet_id)) {
        return $pet_id;
    }

    if (function_exists('update_field')) {
        update_field('pet_photo', esc_url_raw($request->get_param('pet_photo')), $pet_id);
        update_field('species_dropdown', sanitize_text_field($request->get_param('species')), $pet_id);
        update_field('pet_gender', sanitize_text_field($request->get_param('pet_gender')), $pet_id);
        update_field('breed', sanitize_text_field($request->get_param('breed')), $pet_id);
        update_field('age', sanitize_text_field($request->get_param('age')), $pet_id);
        update_field('weight', sanitize_text_field($request->get_param('weight')), $pet_id);
        update_field('vaccinated', (bool) $request->get_param('vaccinated'), $pet_id);
        update_field('vaccination_file', esc_url_raw($request->get_param('vaccination_file')), $pet_id);
        update_field('vaccination_expiry_date', sanitize_text_field($request->get_param('vaccination_expiry_date')), $pet_id);
        update_field('special_notes', sanitize_textarea_field($request->get_param('special_notes')), $pet_id);
    }

    return rest_ensure_response([
        'success' => true,
        'message' => 'Pet created successfully.',
        'pet'     => frendy_fb_format_pet_data($pet_id),
    ]);
}

/**
 * Format pet data
 */
function frendy_fb_format_pet_data($pet_id) {

    return [
        'id'                      => $pet_id,
        'name'                    => get_the_title($pet_id),
        'pet_photo'               => function_exists('get_field') ? get_field('pet_photo', $pet_id) : '',
        'species'                 => function_exists('get_field') ? get_field('species_dropdown', $pet_id) : '',
        'pet_gender'              => function_exists('get_field') ? get_field('pet_gender', $pet_id) : '',
        'breed'                   => function_exists('get_field') ? get_field('breed', $pet_id) : '',
        'age'                     => function_exists('get_field') ? get_field('age', $pet_id) : '',
        'weight'                  => function_exists('get_field') ? get_field('weight', $pet_id) : '',
        'size'                    => get_post_meta($pet_id, 'size', true),
        'vaccinated'              => function_exists('get_field') ? get_field('vaccinated', $pet_id) : false,
        'vaccination_file'        => function_exists('get_field') ? get_field('vaccination_file', $pet_id) : '',
        'vaccination_expiry_date' => function_exists('get_field') ? get_field('vaccination_expiry_date', $pet_id) : '',
        'special_notes'           => function_exists('get_field') ? get_field('special_notes', $pet_id) : '',
    ];
}
