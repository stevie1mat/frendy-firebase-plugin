<?php
/*
Plugin Name: Frendy Firebase Plugin
Description: Connects to Firebase using the Admin SDK and displays data in WP Admin.
Version: 2.1
Author: Steven Mathew
*/

defined('ABSPATH') or die('No script kiddies please!');

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/firebase-helper.php';
require_once __DIR__ . '/includes/api/orders-api.php';
require_once plugin_dir_path(__FILE__) . 'pages/users-page.php';
require_once plugin_dir_path(__FILE__) . 'pages/tweets-page.php';
require_once plugin_dir_path(__FILE__) . 'pages/comments-page.php';
require_once plugin_dir_path(__FILE__) . 'pages/gps-page.php';


// ── Admin Menu ────────────────────────────────────────────────────────────────

add_action('admin_menu', 'frendy_add_admin_menu', 20);

function frendy_add_admin_menu()
{

    add_menu_page(
        'Frendy Dashboard',
        'Frendy',
        'manage_options',
        'frendy_dashboard',
        'frendy_dashboard_page',
        'dashicons-pets',
        2
    );

    add_submenu_page(
        'frendy_dashboard',
        'Dashboard',
        'Dashboard',
        'manage_options',
        'frendy_dashboard',
        'frendy_dashboard_page'
    );

    add_submenu_page(
        'frendy_dashboard',
        'All Users',
        'All Users',
        'manage_options',
        'frendy_users_page',
        'frendy_users_page_callback'
    );

    add_submenu_page(
        'frendy_dashboard',
        'All Tweets',
        'All Tweets',
        'manage_options',
        'frendy_tweets_page',
        'frendy_tweets_page_callback'
    );

    add_submenu_page(
        'frendy_dashboard',
        'All Comments',
        'All Comments',
        'manage_options',
        'frendy_comments_page',
        'frendy_comments_page_callback'
    );

    add_submenu_page(
        'frendy_dashboard',
        'GPS Devices',
        'GPS Devices',
        'manage_options',
        'frendy_gps_page',
        'frendy_gps_page_callback'
    );

    add_submenu_page(
        'frendy_dashboard',
        'Pet Bookings',
        'Pet Bookings',
        'manage_options',
        'frendy-bookings',
        'frendy_booking_manager_page'
    );

    add_submenu_page(
        'frendy_dashboard',
        'Pet Users',
        'Pet Users',
        'manage_options',
        'edit.php?post_type=pet'
    );

    add_submenu_page(
        'frendy_dashboard',
        'Providers',
        'Providers',
        'manage_options',
        'edit.php?post_type=provider'
    );
}


// ── Hide Separate Pets Menu ───────────────────────────────────────────────────

add_action('admin_menu', 'frendy_hide_pet_main_menu', 999);

function frendy_hide_pet_main_menu()
{
    remove_menu_page('edit.php?post_type=pet');
}


// ── Provider Custom Post Type ─────────────────────────────────────────────────

add_action('init', 'frendy_register_provider_cpt');

function frendy_register_provider_cpt()
{
    register_post_type('provider', [
        'labels' => [
            'name' => 'Providers',
            'singular_name' => 'Provider',
            'add_new' => 'Add New',
            'add_new_item' => 'Add New Provider',
            'edit_item' => 'Edit Provider',
            'new_item' => 'New Provider',
            'view_item' => 'View Provider',
            'search_items' => 'Search Providers',
            'not_found' => 'No providers found',
            'not_found_in_trash' => 'No providers found in Trash',
            'menu_name' => 'Providers',
        ],
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => false,
        'menu_icon' => 'dashicons-store',
        'supports' => ['title'],
        'show_in_rest' => true,
        'has_archive' => false,
        'rewrite' => false,
        'capability_type' => 'post',
        'map_meta_cap' => true,
    ]);
}


// ── REST API Routes ───────────────────────────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('frendy/v1', '/providers', [
        'methods' => 'GET',
        'callback' => 'frendy_get_providers',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/availability', [
        'methods' => 'GET',
        'callback' => 'frendy_get_availability',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/booking-checkout', [
        'methods' => 'POST',
        'callback' => 'frendy_fb_create_booking_checkout',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/provider-profile', [
        'methods' => 'GET',
        'callback' => 'frendy_get_provider_profile',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/provider-profile', [
        'methods' => 'POST',
        'callback' => 'frendy_save_provider_profile',
        'permission_callback' => '__return_true',
    ]);
});


// ── Booking Helper Functions ──────────────────────────────────────────────────

function frendy_count_todays_bookings()
{
    if (!function_exists('wc_get_orders'))
        return 0;

    $orders = wc_get_orders([
        'limit' => -1,
        'return' => 'ids',
    ]);

    return count($orders);
}

function frendy_count_pending_payments()
{
    if (!function_exists('wc_get_orders'))
        return 0;

    $orders = wc_get_orders([
        'limit' => -1,
        'status' => ['pending', 'failed', 'on-hold'],
        'return' => 'ids',
    ]);

    return count($orders);
}

function frendy_count_confirmed_today()
{
    if (!function_exists('wc_get_orders'))
        return 0;

    $orders = wc_get_orders([
        'limit' => -1,
        'status' => ['processing', 'completed'],
        'return' => 'ids',
    ]);

    return count($orders);
}

function frendy_get_todays_revenue()
{
    if (!function_exists('wc_get_orders'))
        return '0.00';

    $orders = wc_get_orders([
        'limit' => -1,
        'status' => ['processing', 'completed'],
    ]);

    $total = 0;

    foreach ($orders as $order) {
        $total += $order->get_total();
    }

    return number_format($total, 2);
}


// ── WooCommerce Order Detail Panel ────────────────────────────────────────────

add_action('woocommerce_admin_order_data_after_billing_address', 'frendy_show_booking_details_in_order_admin');

add_filter('manage_provider_posts_columns', 'frendy_provider_columns');
add_action('manage_provider_posts_custom_column', 'frendy_render_provider_column', 10, 2);
add_action('add_meta_boxes_provider', 'frendy_add_provider_status_meta_box');
add_action('save_post_provider', 'frendy_save_provider_status_meta_box');
add_action('admin_notices', 'frendy_provider_admin_notices');

function frendy_show_booking_details_in_order_admin($order)
{
    $pet_id = $order->get_meta('pet_id');
    $provider_id = $order->get_meta('provider_id');
    $booking_date = $order->get_meta('booking_date');
    $drop_off_time = $order->get_meta('drop_off_time');
    $pick_up_time = $order->get_meta('pick_up_time');
    $booking_type = $order->get_meta('booking_type');
    $remaining_balance = $order->get_meta('remaining_balance');

    if (!$pet_id && !$provider_id && !$booking_date && !$drop_off_time && !$pick_up_time && !$booking_type && !$remaining_balance) {
        return;
    }

    echo '<div style="margin-top:20px;padding:20px;border:1.5px solid #e0f5ec;border-radius:16px;background:#f6fdfb;">';
    echo '<h3 style="margin:0 0 14px;font-size:15px;font-weight:700;color:#00906a;">🐾 Frendy Booking Details</h3>';
    echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;">';

    $fields = [
        'Pet' => $pet_id ? get_the_title($pet_id) . ' (#' . $pet_id . ')' : null,
        'Provider' => $provider_id ? get_the_title($provider_id) . ' (#' . $provider_id . ')' : null,
        'Booking Type' => $booking_type,
        'Booking Date' => $booking_date ? date('F j, Y', strtotime($booking_date)) : null,
        'Drop-off Time' => $drop_off_time,
        'Pick-up Time' => $pick_up_time,
        'Remaining Balance' => $remaining_balance,
    ];

    foreach ($fields as $label => $value) {
        if (!$value)
            continue;

        echo '<div style="background:#fff;border:1px solid #d8f0e8;border-radius:10px;padding:12px 14px;">';
        echo '<div style="font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#8bc8b0;margin-bottom:4px;">' . esc_html($label) . '</div>';
        echo '<div style="font-size:14px;font-weight:600;color:#1a1a2e;">' . esc_html($value) . '</div>';
        echo '</div>';
    }

    echo '</div></div>';
}

function frendy_provider_columns($columns)
{
    $updated = [];
    foreach ($columns as $key => $label) {
        $updated[$key] = $label;
        if ($key === 'title') {
            $updated['provider_email'] = 'Provider Email';
            $updated['approval_status'] = 'Approval Status';
        }
    }

    return $updated;
}

function frendy_render_provider_column($column, $post_id)
{
    if ($column === 'provider_email') {
        echo esc_html(frendy_get_provider_email($post_id));
        return;
    }

    if ($column === 'approval_status') {
        echo esc_html(ucfirst(frendy_get_provider_approval_status($post_id)));
        return;
    }
}

function frendy_add_provider_status_meta_box()
{
    add_meta_box(
        'frendy-provider-status',
        'Provider Approval',
        'frendy_render_provider_status_meta_box',
        'provider',
        'side',
        'high'
    );
}

function frendy_render_provider_status_meta_box($post)
{
    wp_nonce_field('frendy_provider_status_meta_box', 'frendy_provider_status_nonce');
    $email = frendy_get_provider_email($post->ID);
    $approval_status = frendy_get_provider_approval_status($post->ID);
    $rejection_reason = (string) get_post_meta($post->ID, 'rejection_reason', true);
    $provider_uid = (string) get_post_meta($post->ID, 'provider_user_uid', true);
    ?>
    <p>
        <label for="frendy_provider_email"><strong>Provider Email</strong></label>
        <input type="email" id="frendy_provider_email" name="frendy_provider_email" value="<?php echo esc_attr($email); ?>" style="width:100%;margin-top:6px;">
    </p>
    <p>
        <label for="frendy_approval_status"><strong>Approval Status</strong></label>
        <select id="frendy_approval_status" name="frendy_approval_status" style="width:100%;margin-top:6px;">
            <option value="pending" <?php selected($approval_status, 'pending'); ?>>Pending</option>
            <option value="approved" <?php selected($approval_status, 'approved'); ?>>Approved</option>
            <option value="rejected" <?php selected($approval_status, 'rejected'); ?>>Rejected</option>
        </select>
    </p>
    <p id="frendy-rejection-reason-wrap" style="<?php echo $approval_status === 'rejected' ? '' : 'display:none;'; ?>">
        <label for="frendy_rejection_reason"><strong>Rejection Reason</strong></label>
        <textarea id="frendy_rejection_reason" name="frendy_rejection_reason" rows="4" style="width:100%;margin-top:6px;" placeholder="Required when status is Rejected" <?php echo $approval_status === 'rejected' ? 'required' : ''; ?>><?php echo esc_textarea($rejection_reason); ?></textarea>
    </p>
    <script>
        (function() {
            const statusField = document.getElementById('frendy_approval_status');
            const reasonWrap = document.getElementById('frendy-rejection-reason-wrap');
            const reasonField = document.getElementById('frendy_rejection_reason');
            if (!statusField || !reasonWrap || !reasonField) return;

            const toggleReason = function() {
                const isRejected = statusField.value === 'rejected';
                reasonWrap.style.display = isRejected ? '' : 'none';
                reasonField.required = isRejected;
                if (!isRejected) {
                    reasonField.value = '';
                }
            };

            statusField.addEventListener('change', toggleReason);
            toggleReason();
        })();
    </script>
    <?php if ($provider_uid !== ''): ?>
        <p><strong>Provider UID</strong><br><?php echo esc_html($provider_uid); ?></p>
    <?php endif;
}

function frendy_save_provider_status_meta_box($post_id)
{
    if (!isset($_POST['frendy_provider_status_nonce']) || !wp_verify_nonce($_POST['frendy_provider_status_nonce'], 'frendy_provider_status_meta_box')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $email = isset($_POST['frendy_provider_email']) ? sanitize_email(wp_unslash($_POST['frendy_provider_email'])) : '';
    $approval_status = isset($_POST['frendy_approval_status']) ? sanitize_text_field(wp_unslash($_POST['frendy_approval_status'])) : 'pending';
    $rejection_reason = isset($_POST['frendy_rejection_reason']) ? sanitize_textarea_field(wp_unslash($_POST['frendy_rejection_reason'])) : '';

    if (!in_array($approval_status, ['pending', 'approved', 'rejected'], true)) {
        $approval_status = 'pending';
    }

    if ($approval_status === 'rejected' && $rejection_reason === '') {
        set_transient('frendy_provider_notice_' . get_current_user_id(), 'Please add a rejection reason before saving a rejected provider.', 30);
        return;
    }

    if ($approval_status !== 'rejected') {
        $rejection_reason = '';
    }

    update_post_meta($post_id, 'provider_email', $email);
    update_post_meta($post_id, 'approval_status', $approval_status);
    update_post_meta($post_id, 'rejection_reason', $rejection_reason);
}

function frendy_provider_admin_notices()
{
    if (!is_admin()) {
        return;
    }

    $message = get_transient('frendy_provider_notice_' . get_current_user_id());
    if (!$message) {
        return;
    }

    delete_transient('frendy_provider_notice_' . get_current_user_id());
    echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($message) . '</p></div>';
}


// ── REST API Callbacks ────────────────────────────────────────────────────────

function frendy_get_providers($request)
{
    $providers = get_posts([
        'post_type' => 'provider',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => 'title',
        'order' => 'ASC',
    ]);

    $data = [];

    foreach ($providers as $provider) {
        $is_approved = frendy_get_provider_approval_status($provider->ID) === 'approved';

        if (!$is_approved)
            continue;

        $data[] = frendy_format_provider_response($provider->ID);
    }

    return rest_ensure_response($data);
}

function frendy_get_provider_profile($request)
{
    $email = sanitize_email($request->get_param('email'));
    if (empty($email)) {
        return new WP_REST_Response(['message' => 'email is required.'], 400);
    }

    $provider_id = frendy_find_provider_by_email($email);
    if (!$provider_id) {
        return rest_ensure_response([
            'exists' => false,
            'email' => $email,
        ]);
    }

    return rest_ensure_response([
        'exists' => true,
        'provider' => frendy_format_provider_response($provider_id, true),
    ]);
}

function frendy_save_provider_profile($request)
{
    $payload = $request->get_json_params();

    $email = isset($payload['email']) ? sanitize_email($payload['email']) : '';
    $name = isset($payload['name']) ? sanitize_text_field($payload['name']) : '';
    $service_type = isset($payload['service_type']) ? sanitize_text_field($payload['service_type']) : 'dog_daycare';
    $daily_capacity = isset($payload['daily_capacity']) ? absint($payload['daily_capacity']) : 0;
    $dropoff_start_time = isset($payload['dropoff_start_time']) ? sanitize_text_field($payload['dropoff_start_time']) : '';
    $dropoff_end_time = isset($payload['dropoff_end_time']) ? sanitize_text_field($payload['dropoff_end_time']) : '';
    $pickup_start_time = isset($payload['pickup_start_time']) ? sanitize_text_field($payload['pickup_start_time']) : '';
    $pickup_end_time = isset($payload['pickup_end_time']) ? sanitize_text_field($payload['pickup_end_time']) : '';
    $daily_rate_small = isset($payload['daily_rate_small']) ? (float) $payload['daily_rate_small'] : 0.0;
    $daily_rate_medium = isset($payload['daily_rate_medium']) ? (float) $payload['daily_rate_medium'] : 0.0;
    $daily_rate_large = isset($payload['daily_rate_large']) ? (float) $payload['daily_rate_large'] : 0.0;
    $daily_rate_giant = isset($payload['daily_rate_giant']) ? (float) $payload['daily_rate_giant'] : 0.0;
    $firebase_user_id = isset($payload['firebase_user_id']) ? sanitize_text_field($payload['firebase_user_id']) : '';

    if (empty($email) || empty($name) || !$daily_capacity || empty($dropoff_start_time) || empty($dropoff_end_time) || empty($pickup_start_time) || empty($pickup_end_time)) {
        return new WP_REST_Response(['message' => 'Missing required provider fields.'], 400);
    }

    if ($daily_rate_small <= 0 || $daily_rate_medium <= 0 || $daily_rate_large <= 0 || $daily_rate_giant <= 0) {
        return new WP_REST_Response(['message' => 'All daily rates must be greater than zero.'], 400);
    }

    $provider_id = frendy_find_provider_by_email($email);

    if ($provider_id) {
        wp_update_post([
            'ID' => $provider_id,
            'post_title' => $name,
        ]);
    } else {
        $provider_id = wp_insert_post([
            'post_type' => 'provider',
            'post_status' => 'publish',
            'post_title' => $name,
        ], true);

        if (is_wp_error($provider_id)) {
            return new WP_REST_Response(['message' => 'Unable to create provider.'], 500);
        }
    }

    $current_approval = frendy_get_provider_approval_status($provider_id);
    $next_approval = $current_approval === 'approved' ? 'approved' : 'pending';

    update_post_meta($provider_id, 'provider_email', $email);
    update_post_meta($provider_id, 'approval_status', $next_approval);
    if ($next_approval !== 'rejected') {
        update_post_meta($provider_id, 'rejection_reason', '');
    }
    update_post_meta($provider_id, 'provider_user_uid', $firebase_user_id);
    update_post_meta($provider_id, 'service_type', $service_type);
    update_post_meta($provider_id, 'daily_capacity', $daily_capacity);
    update_post_meta($provider_id, 'dropoff_start_time', $dropoff_start_time);
    update_post_meta($provider_id, 'dropoff_end_time', $dropoff_end_time);
    update_post_meta($provider_id, 'pickup_start_time', $pickup_start_time);
    update_post_meta($provider_id, 'pickup_end_time', $pickup_end_time);
    update_post_meta($provider_id, 'daily_rate_small', $daily_rate_small);
    update_post_meta($provider_id, 'daily_rate_medium', $daily_rate_medium);
    update_post_meta($provider_id, 'daily_rate_large', $daily_rate_large);
    update_post_meta($provider_id, 'daily_rate_giant', $daily_rate_giant);
    update_post_meta($provider_id, 'daily_rate', $daily_rate_small);

    return rest_ensure_response([
        'success' => true,
        'message' => $next_approval === 'approved'
            ? 'Provider details updated.'
            : 'Provider application submitted for approval.',
        'provider' => frendy_format_provider_response($provider_id, true),
    ]);
}

function frendy_find_provider_by_email($email)
{
    $email = sanitize_email($email);
    if (empty($email)) {
        return 0;
    }

    $providers = get_posts([
        'post_type' => 'provider',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page' => 1,
        'meta_query' => [
            [
                'key' => 'provider_email',
                'value' => $email,
                'compare' => '=',
            ],
        ],
        'fields' => 'ids',
    ]);

    return !empty($providers) ? (int) $providers[0] : 0;
}

function frendy_get_provider_email($provider_id)
{
    $email = get_post_meta($provider_id, 'provider_email', true);
    if ($email === '' && function_exists('get_field')) {
        $email = get_field('provider_email', $provider_id);
    }

    return sanitize_email($email);
}

function frendy_get_provider_service_type($provider_id)
{
    $service_type = function_exists('get_field') ? get_field('service_type', $provider_id) : '';
    if (is_array($service_type)) {
        if (!empty($service_type['value'])) {
            return sanitize_text_field($service_type['value']);
        }
        if (!empty($service_type['label'])) {
            return sanitize_text_field($service_type['label']);
        }
    }

    return sanitize_text_field((string) $service_type);
}

function frendy_get_provider_approval_status($provider_id)
{
    $status = get_post_meta($provider_id, 'approval_status', true);
    if ($status === '' && function_exists('get_field')) {
        $status = get_field('approval_status', $provider_id);
    }

    $status = strtolower(trim((string) $status));
    if ($status === '') {
        $is_active = function_exists('get_field') ? get_field('is_active', $provider_id) : false;
        return $is_active ? 'approved' : 'pending';
    }

    if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
        return 'pending';
    }

    return $status;
}

function frendy_format_provider_response($provider_id, $include_private = false)
{
    $daily_rates = frendy_get_provider_daily_rates($provider_id);
    $response = [
        'id' => $provider_id,
        'name' => get_the_title($provider_id),
        'service_type' => frendy_get_provider_service_type($provider_id),
        'daily_rate' => $daily_rates['small'],
        'daily_rate_small' => $daily_rates['small'],
        'daily_rate_medium' => $daily_rates['medium'],
        'daily_rate_large' => $daily_rates['large'],
        'daily_rate_giant' => $daily_rates['giant'],
        'daily_rates' => $daily_rates,
        'daily_capacity' => function_exists('get_field') ? get_field('daily_capacity', $provider_id) : '',
        'dropoff_start_time' => function_exists('get_field') ? get_field('dropoff_start_time', $provider_id) : '',
        'dropoff_end_time' => function_exists('get_field') ? get_field('dropoff_end_time', $provider_id) : '',
        'pickup_start_time' => function_exists('get_field') ? get_field('pickup_start_time', $provider_id) : '',
        'pickup_end_time' => function_exists('get_field') ? get_field('pickup_end_time', $provider_id) : '',
        'is_active' => frendy_get_provider_approval_status($provider_id) === 'approved',
    ];

    if ($include_private) {
        $response['provider_email'] = frendy_get_provider_email($provider_id);
        $response['approval_status'] = frendy_get_provider_approval_status($provider_id);
        $response['rejection_reason'] = (string) get_post_meta($provider_id, 'rejection_reason', true);
        $response['provider_user_uid'] = (string) get_post_meta($provider_id, 'provider_user_uid', true);
    }

    return $response;
}

function frendy_normalize_pet_size($size)
{
    $size = strtolower(trim((string) $size));

    if ($size === 'giant') {
        return 'giant';
    }

    if (in_array($size, ['small', 'medium', 'large'], true)) {
        return $size;
    }

    return 'small';
}

function frendy_get_provider_daily_rates($provider_id)
{
    $legacy_daily_rate = function_exists('get_field') ? (float) get_field('daily_rate', $provider_id) : 0.0;
    if ($legacy_daily_rate <= 0) {
        $legacy_daily_rate = 35.0;
    }

    $small = function_exists('get_field') ? (float) get_field('daily_rate_small', $provider_id) : 0.0;
    $medium = function_exists('get_field') ? (float) get_field('daily_rate_medium', $provider_id) : 0.0;
    $large = function_exists('get_field') ? (float) get_field('daily_rate_large', $provider_id) : 0.0;
    $giant = function_exists('get_field') ? (float) get_field('daily_rate_giant', $provider_id) : 0.0;

    return [
        'small' => $small > 0 ? $small : $legacy_daily_rate,
        'medium' => $medium > 0 ? $medium : $legacy_daily_rate,
        'large' => $large > 0 ? $large : $legacy_daily_rate,
        'giant' => $giant > 0 ? $giant : $legacy_daily_rate,
    ];
}

function frendy_get_pet_size($pet_id)
{
    $size = get_post_meta($pet_id, 'size', true);

    if ($size === '' && function_exists('get_field')) {
        $size = get_field('size', $pet_id);
    }

    return frendy_normalize_pet_size($size);
}

function frendy_get_availability($request)
{
    if (!function_exists('wc_get_orders')) {
        return new WP_REST_Response(['available' => false, 'message' => 'WooCommerce is required.'], 400);
    }

    $provider_id = absint($request->get_param('provider_id'));
    $date = sanitize_text_field($request->get_param('date'));

    if (!$provider_id || empty($date)) {
        return new WP_REST_Response(['available' => false, 'message' => 'provider_id and date are required.'], 400);
    }

    $provider = get_post($provider_id);

    if (!$provider || $provider->post_type !== 'provider') {
        return new WP_REST_Response(['available' => false, 'message' => 'Provider not found.'], 404);
    }

    if (frendy_get_provider_approval_status($provider_id) !== 'approved') {
        return new WP_REST_Response(['available' => false, 'message' => 'Provider is not approved.'], 400);
    }

    $capacity = function_exists('get_field') ? (int) get_field('daily_capacity', $provider_id) : 0;

    $orders = wc_get_orders([
        'limit' => -1,
        'status' => ['pending', 'processing', 'completed', 'on-hold'],
        'meta_query' => [
            'relation' => 'AND',
            ['key' => 'provider_id', 'value' => $provider_id],
            ['key' => 'booking_date', 'value' => $date],
        ],
        'return' => 'ids',
    ]);

    $booked = count($orders);
    $remaining = max(0, $capacity - $booked);

    return rest_ensure_response([
        'available' => $remaining > 0,
        'capacity' => $capacity,
        'booked' => $booked,
        'remaining' => $remaining,
        'dropoff_start_time' => function_exists('get_field') ? get_field('dropoff_start_time', $provider_id) : '',
        'dropoff_end_time' => function_exists('get_field') ? get_field('dropoff_end_time', $provider_id) : '',
        'pickup_start_time' => function_exists('get_field') ? get_field('pickup_start_time', $provider_id) : '',
        'pickup_end_time' => function_exists('get_field') ? get_field('pickup_end_time', $provider_id) : '',
    ]);
}

function frendy_fb_create_booking_checkout($request)
{
    if (!function_exists('wc_create_order') || !function_exists('wc_get_orders')) {
        return new WP_REST_Response(['message' => 'WooCommerce is required.'], 400);
    }

    $payload = $request->get_json_params();
    $provider_id = isset($payload['provider_id']) ? absint($payload['provider_id']) : 0;
    $pet_id = isset($payload['pet_id']) ? absint($payload['pet_id']) : 0;
    $booking_date = isset($payload['booking_date']) ? sanitize_text_field($payload['booking_date']) : '';
    $drop_off_time = isset($payload['drop_off_time']) ? sanitize_text_field($payload['drop_off_time']) : '';
    $pick_up_time = isset($payload['pick_up_time']) ? sanitize_text_field($payload['pick_up_time']) : '';
    $daily_rate = isset($payload['daily_rate']) ? (float) $payload['daily_rate'] : 0.0;
    $customer_email = isset($payload['customer_email']) ? sanitize_email($payload['customer_email']) : '';
    $customer_first_name = isset($payload['customer_first_name']) ? sanitize_text_field($payload['customer_first_name']) : '';
    $customer_last_name = isset($payload['customer_last_name']) ? sanitize_text_field($payload['customer_last_name']) : '';

    if (!$provider_id || !$pet_id || empty($booking_date) || empty($drop_off_time) || empty($pick_up_time) || empty($customer_email)) {
        return new WP_REST_Response([
            'message' => 'provider_id, pet_id, booking_date, drop_off_time, pick_up_time and customer_email are required.',
        ], 400);
    }

    if (!get_post($provider_id) || get_post_type($provider_id) !== 'provider') {
        return new WP_REST_Response(['message' => 'Provider not found.'], 404);
    }

    if (!get_post($pet_id) || get_post_type($pet_id) !== 'pet') {
        return new WP_REST_Response(['message' => 'Pet not found.'], 404);
    }

    if (frendy_get_provider_approval_status($provider_id) !== 'approved') {
        return new WP_REST_Response(['message' => 'Provider is not approved.'], 400);
    }

    $capacity = function_exists('get_field') ? (int) get_field('daily_capacity', $provider_id) : 0;
    $booked_orders = wc_get_orders([
        'limit' => -1,
        'status' => ['pending', 'processing', 'completed', 'on-hold'],
        'meta_query' => [
            'relation' => 'AND',
            ['key' => 'provider_id', 'value' => $provider_id],
            ['key' => 'booking_date', 'value' => $booking_date],
        ],
        'return' => 'ids',
    ]);
    if ($capacity > 0 && count($booked_orders) >= $capacity) {
        return new WP_REST_Response(['message' => 'This date is fully booked for this provider.'], 409);
    }

    $drop_timestamp = strtotime($booking_date . ' ' . $drop_off_time);
    $pick_timestamp = strtotime($booking_date . ' ' . $pick_up_time);
    if (!$drop_timestamp || !$pick_timestamp || $pick_timestamp <= $drop_timestamp) {
        return new WP_REST_Response(['message' => 'Invalid drop-off or pick-up time.'], 400);
    }

    $pet_size = frendy_get_pet_size($pet_id);
    $daily_rates = frendy_get_provider_daily_rates($provider_id);
    $resolved_daily_rate = isset($daily_rates[$pet_size]) ? (float) $daily_rates[$pet_size] : 0.0;

    if ($resolved_daily_rate <= 0 && $daily_rate > 0) {
        $resolved_daily_rate = $daily_rate;
    }
    if ($resolved_daily_rate <= 0) {
        $resolved_daily_rate = 35.0;
    }

    $number_of_days = 1;
    $total_amount = round($number_of_days * $resolved_daily_rate, 2);

    try {
        $order = wc_create_order(['status' => 'pending']);

        $fee_item = new WC_Order_Item_Fee();
        $fee_item->set_name('Frendy Day Care Service');
        $fee_item->set_amount($total_amount);
        $fee_item->set_total($total_amount);
        $fee_item->set_tax_status('taxable');
        $order->add_item($fee_item);

        $order->set_billing_first_name($customer_first_name);
        $order->set_billing_last_name($customer_last_name);
        $order->set_billing_email($customer_email);

        $order->update_meta_data('pet_id', $pet_id);
        $order->update_meta_data('provider_id', $provider_id);
        $order->update_meta_data('booking_type', 'dog_daycare');
        $order->update_meta_data('booking_date', $booking_date);
        $order->update_meta_data('drop_off_time', $drop_off_time);
        $order->update_meta_data('pick_up_time', $pick_up_time);
        $order->update_meta_data('pet_size', $pet_size);
        $order->update_meta_data('number_of_days', $number_of_days);
        $order->update_meta_data('daily_rate', $resolved_daily_rate);
        $order->update_meta_data('total_amount', $total_amount);
        $order->update_meta_data('deposit_amount', $total_amount);
        $order->update_meta_data('remaining_balance', 0.0);

        $order->calculate_totals(true);
        $order->save();

        return rest_ensure_response([
            'order_id' => $order->get_id(),
            'checkout_url' => $order->get_checkout_payment_url(),
            'deposit_amount' => $total_amount,
            'total_amount' => $total_amount,
            'remaining_balance' => 0.0,
            'tax_total' => (float) $order->get_total_tax(),
            'payable_total' => (float) $order->get_total(),
        ]);
    } catch (Exception $e) {
        return new WP_REST_Response([
            'message' => 'Unable to create booking checkout.',
            'error' => $e->getMessage(),
        ], 500);
    }
}


// ── Pet Bookings Page ─────────────────────────────────────────────────────────

function frendy_booking_manager_page()
{
    if (!function_exists('wc_get_orders')) {
        echo '<div class="notice notice-error"><p>WooCommerce is required for Frendy Booking Manager.</p></div>';
        return;
    }

    $today_bookings = frendy_count_todays_bookings();
    $pending_payments = frendy_count_pending_payments();
    $confirmed_today = frendy_count_confirmed_today();
    $todays_revenue = frendy_get_todays_revenue();
    $pet_count = wp_count_posts('pet')->publish ?? 0;

    $filter_date = isset($_GET['booking_date']) ? sanitize_text_field($_GET['booking_date']) : '';
    $filter_status = isset($_GET['booking_status']) ? sanitize_text_field($_GET['booking_status']) : '';

    $order_args = [
        'limit' => 50,
        'orderby' => 'date',
        'order' => 'DESC',
    ];

    if (!empty($filter_date)) {
        $order_args['meta_key'] = 'booking_date';
        $order_args['meta_value'] = $filter_date;
    }

    if (!empty($filter_status)) {
        $order_args['status'] = [$filter_status];
    }

    $orders = wc_get_orders($order_args);
    $today_label = date('l, F j', current_time('timestamp'));
    ?>

    <div class="frnd-bk-wrap">

        <div class="frnd-bk-header">
            <div>
                <h1 class="frnd-bk-title">Frendy Bookings</h1>
                <p class="frnd-bk-subtitle"><?php echo esc_html($today_label); ?></p>
            </div>

            <div class="frnd-bk-header-right">
                <a href="<?php echo esc_url(admin_url('edit.php?post_type=pet')); ?>"
                    class="frnd-bk-btn frnd-bk-btn-ghost">Pet Users</a>
                <a href="<?php echo esc_url(admin_url('edit.php?post_type=provider')); ?>"
                    class="frnd-bk-btn frnd-bk-btn-ghost">Providers</a>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=provider')); ?>"
                    class="frnd-bk-btn frnd-bk-btn-ghost">+ Add Provider</a>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=pet')); ?>"
                    class="frnd-bk-btn frnd-bk-btn-ghost">+ Add Pet</a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wc-orders')); ?>"
                    class="frnd-bk-btn frnd-bk-btn-primary">+ New Booking</a>
            </div>
        </div>

        <div class="frnd-bk-stats">
            <div class="frnd-bk-stat frnd-bk-stat--green">
                <div class="frnd-bk-stat-body">
                    <span class="frnd-bk-stat-label">Total Bookings</span>
                    <span class="frnd-bk-stat-value"><?php echo esc_html($today_bookings); ?></span>
                    <span class="frnd-bk-stat-sub">All bookings</span>
                </div>
            </div>

            <div class="frnd-bk-stat frnd-bk-stat--blue">
                <div class="frnd-bk-stat-body">
                    <span class="frnd-bk-stat-label">Confirmed Bookings</span>
                    <span class="frnd-bk-stat-value"><?php echo esc_html($confirmed_today); ?></span>
                    <span class="frnd-bk-stat-sub">Processing & completed</span>
                </div>
            </div>

            <div class="frnd-bk-stat frnd-bk-stat--amber">
                <div class="frnd-bk-stat-body">
                    <span class="frnd-bk-stat-label">Pending Payments</span>
                    <span class="frnd-bk-stat-value"><?php echo esc_html($pending_payments); ?></span>
                    <span class="frnd-bk-stat-sub">Awaiting payment</span>
                </div>
            </div>

            <div class="frnd-bk-stat frnd-bk-stat--teal">
                <div class="frnd-bk-stat-body">
                    <span class="frnd-bk-stat-label">Total Revenue</span>
                    <span class="frnd-bk-stat-value">$<?php echo esc_html($todays_revenue); ?></span>
                    <span class="frnd-bk-stat-sub">All confirmed orders</span>
                </div>
            </div>

            <div class="frnd-bk-stat frnd-bk-stat--pink">
                <div class="frnd-bk-stat-body">
                    <span class="frnd-bk-stat-label">Registered Pets</span>
                    <span class="frnd-bk-stat-value"><?php echo esc_html($pet_count); ?></span>
                    <span class="frnd-bk-stat-sub">Active pet profiles</span>
                </div>
            </div>
        </div>

        <div class="frnd-bk-section">
            <div class="frnd-bk-section-header">
                <div class="frnd-bk-section-title-row">
                    <h2 class="frnd-bk-section-title">Booking List</h2>
                    <?php if (!empty($orders)): ?>
                        <span class="frnd-bk-badge"><?php echo count($orders); ?> results</span>
                    <?php endif; ?>
                </div>

                <form method="get" class="frnd-bk-filters">
                    <input type="hidden" name="page" value="frendy-bookings">

                    <div class="frnd-bk-filter-field">
                        <label>Date</label>
                        <input type="date" name="booking_date" value="<?php echo esc_attr($filter_date); ?>">
                    </div>

                    <div class="frnd-bk-filter-field">
                        <label>Status</label>
                        <select name="booking_status">
                            <option value="">All Statuses</option>
                            <option value="pending" <?php selected($filter_status, 'pending'); ?>>Pending</option>
                            <option value="processing" <?php selected($filter_status, 'processing'); ?>>Confirmed</option>
                            <option value="completed" <?php selected($filter_status, 'completed'); ?>>Completed</option>
                            <option value="on-hold" <?php selected($filter_status, 'on-hold'); ?>>On Hold</option>
                            <option value="cancelled" <?php selected($filter_status, 'cancelled'); ?>>Cancelled</option>
                        </select>
                    </div>

                    <button type="submit" class="frnd-bk-btn frnd-bk-btn-primary frnd-bk-btn-sm">Filter</button>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings')); ?>"
                        class="frnd-bk-btn frnd-bk-btn-ghost frnd-bk-btn-sm">Reset</a>
                </form>
            </div>

            <?php if (!empty($orders)): ?>
                <div class="frnd-bk-table-wrap">
                    <table class="frnd-bk-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Pet</th>
                                <th>Provider</th>
                                <th>Date</th>
                                <th>Drop-off</th>
                                <th>Pick-up</th>
                                <th>Status</th>
                                <th>Total</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($orders as $order):
                                $order_id = $order->get_id();
                                $pet_id = $order->get_meta('pet_id');
                                $provider_id = $order->get_meta('provider_id');
                                $booking_date = $order->get_meta('booking_date');
                                $drop_off_time = $order->get_meta('drop_off_time');
                                $pick_up_time = $order->get_meta('pick_up_time');
                                $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
                                $customer_email = $order->get_billing_email();
                                $pet_name = $pet_id ? get_the_title($pet_id) : '-';
                                $provider_name = $provider_id ? get_the_title($provider_id) : '-';
                                $order_link = admin_url('post.php?post=' . $order_id . '&action=edit');
                                $status = $order->get_status();
                                $status_label = wc_get_order_status_name($status);
                                $initials = strtoupper(substr($order->get_billing_first_name(), 0, 1) . substr($order->get_billing_last_name(), 0, 1));
                                ?>
                                <tr>
                                    <td>
                                        <span class="frnd-bk-order-id">#<?php echo esc_html($order_id); ?></span>
                                    </td>

                                    <td>
                                        <div class="frnd-bk-customer">
                                            <div class="frnd-bk-avatar"><?php echo esc_html($initials ?: '?'); ?></div>
                                            <div>
                                                <div class="frnd-bk-customer-name">
                                                    <?php echo esc_html($customer_name ?: 'Guest'); ?>
                                                </div>
                                                <?php if ($customer_email): ?>
                                                    <div class="frnd-bk-customer-email"><?php echo esc_html($customer_email); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="frnd-bk-pet-pill">🐾 <?php echo esc_html($pet_name); ?></span>
                                    </td>

                                    <td>
                                        <span class="frnd-bk-provider-pill">🏠 <?php echo esc_html($provider_name); ?></span>
                                    </td>

                                    <td class="frnd-bk-date-cell">
                                        <?php echo $booking_date ? esc_html(date('M j, Y', strtotime($booking_date))) : '-'; ?>
                                    </td>

                                    <td>
                                        <span class="frnd-bk-time"><?php echo esc_html($drop_off_time ?: '-'); ?></span>
                                    </td>

                                    <td>
                                        <span class="frnd-bk-time"><?php echo esc_html($pick_up_time ?: '-'); ?></span>
                                    </td>

                                    <td>
                                        <span class="frnd-bk-status frnd-bk-status--<?php echo esc_attr($status); ?>">
                                            <?php echo esc_html($status_label); ?>
                                        </span>
                                    </td>

                                    <td class="frnd-bk-total">
                                        <?php echo wp_kses_post($order->get_formatted_order_total()); ?>
                                    </td>

                                    <td>
                                        <a href="<?php echo esc_url($order_link); ?>" class="frnd-bk-view-btn">View →</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="frnd-bk-empty">
                    <div class="frnd-bk-empty-icon">📭</div>
                    <h3>No bookings found</h3>
                    <p>Try adjusting your filters, or bookings will appear here once WooCommerce orders are created.</p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings')); ?>"
                        class="frnd-bk-btn frnd-bk-btn-ghost">Clear Filters</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <style>
        .frnd-bk-wrap {
            max-width: none;
            width: auto;
            margin: 0;
            padding: 24px 24px 40px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #1a1a2e;
        }

        .frnd-bk-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 36px;
            padding-bottom: 28px;
            border-bottom: 1.5px solid #e8eaef;
        }

        .frnd-bk-title {
            margin: 0 0 2px !important;
            font-size: 26px !important;
            font-weight: 700 !important;
            color: #1a1a2e !important;
            line-height: 1.2 !important;
        }

        .frnd-bk-subtitle {
            margin: 0 !important;
            font-size: 13px !important;
            color: #8b8fa8 !important;
        }

        .frnd-bk-header-right {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .frnd-bk-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none !important;
            transition: all 0.18s ease;
            border: none;
            white-space: nowrap;
        }

        .frnd-bk-btn-primary {
            background: linear-gradient(135deg, #00c896 0%, #00a878 100%);
            color: #fff !important;
            box-shadow: 0 4px 14px rgba(0, 200, 150, 0.35);
        }

        .frnd-bk-btn-ghost {
            background: #fff;
            color: #4a4e6a !important;
            border: 1.5px solid #e0e3ef;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .frnd-bk-btn-sm {
            padding: 8px 16px;
            font-size: 13px;
        }

        .frnd-bk-stats {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 18px;
            margin-bottom: 32px;
        }

        .frnd-bk-stat {
            background: #fff;
            border-radius: 20px;
            padding: 24px 22px;
            border: 1.5px solid transparent;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
        }

        .frnd-bk-stat--green {
            border-color: #d0f5ea;
        }

        .frnd-bk-stat--blue {
            border-color: #d0e8ff;
        }

        .frnd-bk-stat--amber {
            border-color: #fde8c0;
        }

        .frnd-bk-stat--teal {
            border-color: #c8f0e8;
        }

        .frnd-bk-stat--pink {
            border-color: #fdd8ec;
        }

        .frnd-bk-stat-body {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .frnd-bk-stat-label {
            font-size: 11.5px;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #8b8fa8;
        }

        .frnd-bk-stat-value {
            font-size: 36px;
            font-weight: 700;
            line-height: 1.1;
            letter-spacing: -1px;
        }

        .frnd-bk-stat--green .frnd-bk-stat-value {
            color: #00a878;
        }

        .frnd-bk-stat--blue .frnd-bk-stat-value {
            color: #2a6aad;
        }

        .frnd-bk-stat--amber .frnd-bk-stat-value {
            color: #c07810;
        }

        .frnd-bk-stat--teal .frnd-bk-stat-value {
            color: #0a9080;
        }

        .frnd-bk-stat--pink .frnd-bk-stat-value {
            color: #c0408a;
        }

        .frnd-bk-stat-sub {
            font-size: 12px;
            color: #aab0c8;
            margin-top: 2px;
        }

        .frnd-bk-section {
            background: #fff;
            border-radius: 24px;
            border: 1.5px solid #e8eaef;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }

        .frnd-bk-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            padding: 26px 30px 22px;
            border-bottom: 1.5px solid #f0f2f7;
        }

        .frnd-bk-section-title-row {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .frnd-bk-section-title {
            margin: 0 !important;
            font-size: 18px !important;
            font-weight: 700 !important;
            color: #1a1a2e !important;
        }

        .frnd-bk-badge {
            background: #f0f2f7;
            color: #6b6f8a;
            font-size: 12px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 20px;
        }

        .frnd-bk-filters {
            display: flex;
            align-items: flex-end;
            gap: 12px;
            flex-wrap: wrap;
        }

        .frnd-bk-filter-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .frnd-bk-filter-field label {
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #8b8fa8;
        }

        .frnd-bk-filter-field input[type="date"],
        .frnd-bk-filter-field select {
            height: 38px;
            border: 1.5px solid #e0e3ef;
            border-radius: 10px;
            padding: 0 12px;
            font-size: 13.5px;
            color: #1a1a2e;
            background: #fafbfc;
            outline: none;
            min-width: 150px;
        }

        .frnd-bk-table-wrap {
            overflow-x: auto;
        }

        .frnd-bk-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13.5px;
        }

        .frnd-bk-table thead th {
            padding: 14px 20px;
            text-align: left;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.07em;
            text-transform: uppercase;
            color: #9ba0b8;
            background: #fafbfc;
            border-bottom: 1.5px solid #f0f2f7;
            white-space: nowrap;
        }

        .frnd-bk-table thead th:first-child {
            padding-left: 30px;
        }

        .frnd-bk-table thead th:last-child {
            padding-right: 30px;
        }

        .frnd-bk-table tbody tr {
            border-bottom: 1px solid #f4f5f9;
        }

        .frnd-bk-table tbody tr:hover {
            background: #f8fffe;
        }

        .frnd-bk-table td {
            padding: 16px 20px;
            vertical-align: middle;
            color: #2c2e45;
        }

        .frnd-bk-table td:first-child {
            padding-left: 30px;
        }

        .frnd-bk-table td:last-child {
            padding-right: 30px;
        }

        .frnd-bk-order-id {
            font-family: monospace;
            font-size: 13px;
            font-weight: 500;
            color: #5a5e80;
            background: #f2f3f8;
            padding: 4px 10px;
            border-radius: 8px;
        }

        .frnd-bk-customer {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .frnd-bk-avatar {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: linear-gradient(135deg, #00c896 0%, #3b8bdd 100%);
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .frnd-bk-customer-name {
            font-weight: 600;
            font-size: 13.5px;
            color: #1a1a2e;
        }

        .frnd-bk-customer-email {
            font-size: 12px;
            color: #9ba0b8;
            margin-top: 1px;
        }

        .frnd-bk-pet-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #f0fdf8;
            color: #00906a;
            font-size: 12.5px;
            font-weight: 600;
            padding: 5px 11px;
            border-radius: 20px;
            border: 1px solid #c0f0e0;
            white-space: nowrap;
        }

        .frnd-bk-provider-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #eef6ff;
            color: #2a6aad;
            font-size: 12.5px;
            font-weight: 600;
            padding: 5px 11px;
            border-radius: 20px;
            border: 1px solid #c8ddff;
            white-space: nowrap;
        }

        .frnd-bk-date-cell {
            font-weight: 500;
            color: #4a4e6a;
        }

        .frnd-bk-time {
            font-family: monospace;
            font-size: 12.5px;
            color: #6a6e8a;
            background: #f4f5fb;
            padding: 4px 9px;
            border-radius: 7px;
        }

        .frnd-bk-total {
            font-weight: 700;
            font-size: 14px;
            color: #1a1a2e;
        }

        .frnd-bk-status {
            display: inline-flex;
            align-items: center;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .frnd-bk-status--processing {
            background: #e6f9f2;
            color: #00906a;
            border: 1px solid #b0ecd8;
        }

        .frnd-bk-status--completed {
            background: #e8f0fe;
            color: #2a6aad;
            border: 1px solid #b8d0f8;
        }

        .frnd-bk-status--pending {
            background: #fff8e6;
            color: #b07010;
            border: 1px solid #f8dca0;
        }

        .frnd-bk-status--on-hold {
            background: #fff0e6;
            color: #a05020;
            border: 1px solid #f8c8a0;
        }

        .frnd-bk-status--cancelled {
            background: #fef0f0;
            color: #a02828;
            border: 1px solid #f8c0c0;
        }

        .frnd-bk-status--failed {
            background: #fce8e8;
            color: #902020;
            border: 1px solid #f0b0b0;
        }

        .frnd-bk-view-btn {
            display: inline-flex;
            align-items: center;
            padding: 7px 14px;
            background: #f4f5fb;
            color: #4a4e6a !important;
            border-radius: 9px;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none !important;
            white-space: nowrap;
        }

        .frnd-bk-view-btn:hover {
            background: #00c896;
            color: #fff !important;
        }

        .frnd-bk-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 70px 30px;
            text-align: center;
        }

        .frnd-bk-empty-icon {
            font-size: 52px;
            margin-bottom: 16px;
            opacity: 0.7;
        }

        .frnd-bk-empty h3 {
            font-size: 20px !important;
            font-weight: 700 !important;
            color: #1a1a2e !important;
            margin: 0 0 8px !important;
        }

        .frnd-bk-empty p {
            color: #8b8fa8;
            font-size: 14px;
            margin: 0 0 20px !important;
            max-width: 360px;
        }

        @media (max-width: 1200px) {
            .frnd-bk-stats {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 900px) {
            .frnd-bk-wrap {
                padding: 24px 20px 40px;
            }

            .frnd-bk-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .frnd-bk-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
            }

            .frnd-bk-section-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        @media (max-width: 600px) {
            .frnd-bk-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <?php
}


// ── Main Dashboard Page ───────────────────────────────────────────────────────

function frendy_dashboard_page()
{
    try {
        $database = get_firebase_database();

        $profiles = $database->getReference('profile')->getValue() ?? [];
        $tweets = $database->getReference('tweet')->getValue() ?? [];
        $comments = $database->getReference('comments')->getValue() ?? [];
        $isOnline = $database->getReference('isOnline')->getValue() ?? [];

        $userCount = count($profiles);
        $tweetCount = count($tweets);

        $totalComments = 0;

        foreach ((array) $comments as $thread) {
            foreach ((array) $thread as $comment) {
                $totalComments++;
            }
        }

        $onlineCount = 0;

        foreach ((array) $isOnline as $uid => $status) {
            if (!empty($status['isOnline'])) {
                $onlineCount++;
            }
        }

        $gpsDeviceCount = 0;
        $lowBattery = 0;
        $midBattery = 0;
        $highBattery = 0;

        $response = wp_remote_get('http://35.183.12.133:5000/api/dashboard/gps-latest');

        if (is_array($response) && !is_wp_error($response)) {
            $gpsData = json_decode(wp_remote_retrieve_body($response), true);
            $gpsDeviceCount = count($gpsData['data'] ?? []);

            foreach (($gpsData['data'] ?? []) as $device) {
                $battery = (int) ($device['battery'] ?? 0);

                if ($battery <= 20) {
                    $lowBattery++;
                } elseif ($battery <= 60) {
                    $midBattery++;
                } else {
                    $highBattery++;
                }
            }
        }

        $petBookings = $database->getReference('pet_bookings')->getValue() ?? [];
        $totalBookings = count($petBookings);
        $pendingBookings = 0;
        $confirmedBookings = 0;
        $completedBookings = 0;

        foreach ((array) $petBookings as $booking) {
            $s = strtolower($booking['status'] ?? '');

            if ($s === 'pending') {
                $pendingBookings++;
            } elseif ($s === 'confirmed') {
                $confirmedBookings++;
            } elseif ($s === 'completed') {
                $completedBookings++;
            }
        }

        $safeTotal = max($totalBookings, 1);
        $pendPct = round(($pendingBookings / $safeTotal) * 100);
        $confPct = round(($confirmedBookings / $safeTotal) * 100);
        $compPct = round(($completedBookings / $safeTotal) * 100);

        $today_label = date('l, F j Y', current_time('timestamp'));
        ?>

        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
            integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA=="
            crossorigin="anonymous" referrerpolicy="no-referrer" />

        <style>
            #wpbody-content {
                background: #f0f2f5;
            }

            .frnd-wrap {
                max-width: 1380px;
                margin: 0 auto;
                padding: 36px 40px 60px;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                color: #1a1a2e;
            }

            .frnd-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 36px;
                padding-bottom: 28px;
                border-bottom: 1.5px solid #e8eaef;
            }

            .frnd-title {
                margin: 0 0 3px !important;
                font-size: 26px !important;
                font-weight: 700 !important;
                color: #1a1a2e !important;
                line-height: 1.2 !important;
            }

            .frnd-subtitle {
                margin: 0 !important;
                font-size: 13px !important;
                color: #8b8fa8 !important;
            }

            .frnd-header-right {
                display: flex;
                gap: 10px;
                align-items: center;
                flex-wrap: wrap;
            }

            .frnd-btn {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                padding: 10px 20px;
                border-radius: 10px;
                font-size: 13.5px;
                font-weight: 600;
                text-decoration: none !important;
                transition: all 0.18s ease;
                border: none;
                white-space: nowrap;
                cursor: pointer;
            }

            .frnd-btn i {
                font-size: 13px;
            }

            .frnd-btn-primary {
                background: linear-gradient(135deg, #00c896 0%, #00a878 100%);
                color: #fff !important;
                box-shadow: 0 4px 14px rgba(0, 200, 150, 0.35);
            }

            .frnd-btn-primary:hover {
                box-shadow: 0 6px 20px rgba(0, 200, 150, 0.45);
                transform: translateY(-1px);
            }

            .frnd-btn-ghost {
                background: #fff;
                color: #4a4e6a !important;
                border: 1.5px solid #e0e3ef;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            }

            .frnd-btn-ghost:hover {
                border-color: #00c896;
                color: #00a878 !important;
            }

            .frnd-section-label {
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.1em;
                text-transform: uppercase;
                color: #9ba0b8;
                margin-bottom: 16px;
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .frnd-section-label::after {
                content: '';
                flex: 1;
                height: 1px;
                background: #e8eaef;
            }

            .frnd-stats {
                display: grid;
                grid-template-columns: repeat(5, 1fr);
                gap: 18px;
                margin-bottom: 32px;
            }

            .frnd-stat {
                background: #fff;
                border-radius: 20px;
                padding: 24px 22px;
                border: 1.5px solid transparent;
                box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
                text-decoration: none !important;
                display: block;
                transition: transform 0.18s ease, box-shadow 0.18s ease;
            }

            .frnd-stat:hover {
                transform: translateY(-3px);
                box-shadow: 0 8px 24px rgba(0, 0, 0, 0.09);
            }

            .frnd-stat--green {
                border-color: #d0f5ea;
            }

            .frnd-stat--blue {
                border-color: #d0e8ff;
            }

            .frnd-stat--red {
                border-color: #fdd8d8;
            }

            .frnd-stat--sky {
                border-color: #c8eeff;
            }

            .frnd-stat--amber {
                border-color: #fde8c0;
            }

            .frnd-stat-icon {
                width: 42px;
                height: 42px;
                border-radius: 12px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 17px;
                margin-bottom: 18px;
            }

            .frnd-stat--green .frnd-stat-icon {
                background: #e6faf3;
                color: #00a878;
            }

            .frnd-stat--blue .frnd-stat-icon {
                background: #e8f2ff;
                color: #2a6aad;
            }

            .frnd-stat--red .frnd-stat-icon {
                background: #fff0f0;
                color: #c04040;
            }

            .frnd-stat--sky .frnd-stat-icon {
                background: #e4f6ff;
                color: #0080b0;
            }

            .frnd-stat--amber .frnd-stat-icon {
                background: #fff8e6;
                color: #c07810;
            }

            .frnd-stat-label {
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.06em;
                text-transform: uppercase;
                color: #8b8fa8;
                display: block;
                margin-bottom: 4px;
            }

            .frnd-stat-value {
                font-size: 38px;
                font-weight: 700;
                line-height: 1.1;
                letter-spacing: -1px;
                display: block;
                margin-bottom: 4px;
            }

            .frnd-stat--green .frnd-stat-value {
                color: #00a878;
            }

            .frnd-stat--blue .frnd-stat-value {
                color: #2a6aad;
            }

            .frnd-stat--red .frnd-stat-value {
                color: #c04040;
            }

            .frnd-stat--sky .frnd-stat-value {
                color: #0080b0;
            }

            .frnd-stat--amber .frnd-stat-value {
                color: #c07810;
            }

            .frnd-stat-sub {
                font-size: 12px;
                color: #aab0c8;
            }

            .frnd-pet-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 18px;
                margin-bottom: 32px;
            }

            .frnd-pet-card {
                background: #fff;
                border-radius: 20px;
                padding: 26px 22px;
                border: 1.5px solid transparent;
                box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
                transition: transform 0.18s ease, box-shadow 0.18s ease;
                text-decoration: none !important;
                display: block;
                color: inherit;
            }

            .frnd-pet-card:hover {
                transform: translateY(-3px);
                box-shadow: 0 8px 24px rgba(0, 0, 0, 0.09);
            }

            .frnd-pet-card--total {
                border-color: #e8d8ff;
            }

            .frnd-pet-card--pending {
                border-color: #fde8c0;
            }

            .frnd-pet-card--confirmed {
                border-color: #d0f5ea;
            }

            .frnd-pet-card--completed {
                border-color: #d0e8ff;
            }

            .frnd-pet-card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 18px;
            }

            .frnd-pet-card-icon {
                width: 42px;
                height: 42px;
                border-radius: 12px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 17px;
            }

            .frnd-pet-card--total .frnd-pet-card-icon {
                background: #f5eeff;
                color: #8040c0;
            }

            .frnd-pet-card--pending .frnd-pet-card-icon {
                background: #fff8e6;
                color: #b07010;
            }

            .frnd-pet-card--confirmed .frnd-pet-card-icon {
                background: #e6faf3;
                color: #00906a;
            }

            .frnd-pet-card--completed .frnd-pet-card-icon {
                background: #e8f2ff;
                color: #2a6aad;
            }

            .frnd-pet-badge {
                font-size: 10px;
                font-weight: 700;
                letter-spacing: 0.1em;
                text-transform: uppercase;
                padding: 4px 10px;
                border-radius: 20px;
            }

            .frnd-pet-card--total .frnd-pet-badge {
                background: #f5eeff;
                color: #8040c0;
                border: 1px solid #dcc8f8;
            }

            .frnd-pet-card--pending .frnd-pet-badge {
                background: #fff8e6;
                color: #b07010;
                border: 1px solid #f8dca0;
            }

            .frnd-pet-card--confirmed .frnd-pet-badge {
                background: #e6faf3;
                color: #00906a;
                border: 1px solid #b0ecd8;
            }

            .frnd-pet-card--completed .frnd-pet-badge {
                background: #e8f2ff;
                color: #2a6aad;
                border: 1px solid #b8d0f8;
            }

            .frnd-pet-value {
                font-size: 42px;
                font-weight: 700;
                letter-spacing: -1.5px;
                line-height: 1;
                margin-bottom: 6px;
            }

            .frnd-pet-card--total .frnd-pet-value {
                color: #8040c0;
            }

            .frnd-pet-card--pending .frnd-pet-value {
                color: #c07810;
            }

            .frnd-pet-card--confirmed .frnd-pet-value {
                color: #00906a;
            }

            .frnd-pet-card--completed .frnd-pet-value {
                color: #2a6aad;
            }

            .frnd-pet-label {
                font-size: 12.5px;
                color: #8b8fa8;
                margin-bottom: 18px;
            }

            .frnd-pet-bar {
                height: 4px;
                background: #f0f2f7;
                border-radius: 99px;
                overflow: hidden;
            }

            .frnd-pet-bar-fill {
                height: 100%;
                border-radius: 99px;
            }

            .frnd-pet-card--total .frnd-pet-bar-fill {
                background: #a060e0;
                width: 100%;
            }

            .frnd-pet-card--pending .frnd-pet-bar-fill {
                background: #f0a020;
            }

            .frnd-pet-card--confirmed .frnd-pet-bar-fill {
                background: #00c896;
            }

            .frnd-pet-card--completed .frnd-pet-bar-fill {
                background: #3b8bdd;
            }

            .frnd-chart-panel {
                background: #fff;
                border-radius: 24px;
                border: 1.5px solid #e8eaef;
                box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
                overflow: hidden;
                margin-bottom: 32px;
            }

            .frnd-chart-panel-header {
                padding: 26px 30px 22px;
                border-bottom: 1.5px solid #f0f2f7;
                display: flex;
                align-items: center;
                gap: 14px;
            }

            .frnd-chart-panel-header-icon {
                width: 40px;
                height: 40px;
                border-radius: 11px;
                background: #f0f2f7;
                display: flex;
                align-items: center;
                justify-content: center;
                color: #6b6f8a;
                font-size: 16px;
                flex-shrink: 0;
            }

            .frnd-chart-panel-header h2 {
                margin: 0 0 3px !important;
                font-size: 17px !important;
                font-weight: 700 !important;
                color: #1a1a2e !important;
            }

            .frnd-chart-panel-header p {
                margin: 0 !important;
                font-size: 13px !important;
                color: #8b8fa8 !important;
            }

            .frnd-charts-row {
                display: grid;
                grid-template-columns: 2fr 1fr 1fr;
            }

            .frnd-chart-col {
                padding: 28px 30px;
            }

            .frnd-chart-col+.frnd-chart-col {
                border-left: 1.5px solid #f0f2f7;
            }

            .frnd-chart-col-header {
                display: flex;
                align-items: center;
                gap: 10px;
                margin-bottom: 4px;
            }

            .frnd-chart-col-header-icon {
                width: 30px;
                height: 30px;
                border-radius: 8px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 13px;
                flex-shrink: 0;
            }

            .frnd-chart-col:nth-child(1) .frnd-chart-col-header-icon {
                background: #e8f2ff;
                color: #2a6aad;
            }

            .frnd-chart-col:nth-child(2) .frnd-chart-col-header-icon {
                background: #fff8e6;
                color: #c07810;
            }

            .frnd-chart-col:nth-child(3) .frnd-chart-col-header-icon {
                background: #f5eeff;
                color: #8040c0;
            }

            .frnd-chart-col h3 {
                margin: 0 !important;
                font-size: 14px !important;
                font-weight: 700 !important;
                color: #1a1a2e !important;
            }

            .frnd-chart-col p {
                margin: 4px 0 20px 40px !important;
                font-size: 12px !important;
                color: #9ba0b8 !important;
            }

            .frnd-chart-wrap {
                position: relative;
                height: 210px;
            }

            .frnd-online-badge {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                padding: 9px 18px;
                border-radius: 10px;
                background: linear-gradient(135deg, #00c896 0%, #00a878 100%);
                color: #fff;
                font-size: 13.5px;
                font-weight: 600;
                box-shadow: 0 4px 14px rgba(0, 200, 150, 0.35);
            }

            .frnd-online-dot {
                width: 8px;
                height: 8px;
                background: #fff;
                border-radius: 50%;
                display: inline-block;
                box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.3);
                animation: frnd-pulse 2s infinite;
            }

            @keyframes frnd-pulse {

                0%,
                100% {
                    box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.3);
                }

                50% {
                    box-shadow: 0 0 0 5px rgba(255, 255, 255, 0.1);
                }
            }

            .frnd-footer {
                text-align: center;
                font-size: 12px;
                color: #c0c4d8;
                padding-top: 12px;
            }

            @media (max-width: 1200px) {
                .frnd-stats {
                    grid-template-columns: repeat(3, 1fr);
                }

                .frnd-pet-grid {
                    grid-template-columns: repeat(2, 1fr);
                }

                .frnd-charts-row {
                    grid-template-columns: 1fr;
                }

                .frnd-chart-col+.frnd-chart-col {
                    border-left: none;
                    border-top: 1.5px solid #f0f2f7;
                }
            }

            @media (max-width: 900px) {
                .frnd-wrap {
                    padding: 24px 20px 40px;
                }

                .frnd-stats {
                    grid-template-columns: repeat(2, 1fr);
                }

                .frnd-header {
                    flex-direction: column;
                    align-items: flex-start;
                    gap: 16px;
                }
            }

            @media (max-width: 600px) {
                .frnd-stats {
                    grid-template-columns: 1fr;
                }

                .frnd-pet-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

        <div class="frnd-wrap">

            <div class="frnd-header">
                <div>
                    <h1 class="frnd-title">Frendy Dashboard</h1>
                    <p class="frnd-subtitle"><?php echo esc_html($today_label); ?></p>
                </div>

                <div class="frnd-header-right">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_users_page')); ?>"
                        class="frnd-btn frnd-btn-ghost"><i class="fa-regular fa-user"></i> Users</a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_tweets_page')); ?>"
                        class="frnd-btn frnd-btn-ghost"><i class="fa-regular fa-comment-dots"></i> Tweets</a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_gps_page')); ?>"
                        class="frnd-btn frnd-btn-ghost"><i class="fa-regular fa-map"></i> GPS Devices</a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings')); ?>"
                        class="frnd-btn frnd-btn-ghost"><i class="fa-regular fa-calendar-days"></i> Pet Bookings</a>
                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=pet')); ?>" class="frnd-btn frnd-btn-ghost"><i
                            class="fa-regular fa-user"></i> Pet Users</a>
                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=provider')); ?>"
                        class="frnd-btn frnd-btn-ghost"><i class="fa-regular fa-building"></i> Providers</a>

                    <div class="frnd-online-badge">
                        <span class="frnd-online-dot"></span>
                        <?php echo esc_html($onlineCount); ?> online now
                    </div>
                </div>
            </div>

            <div class="frnd-section-label">Platform Overview</div>

            <div class="frnd-stats">
                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_users_page')); ?>"
                    class="frnd-stat frnd-stat--green">
                    <div class="frnd-stat-icon"><i class="fa-regular fa-user"></i></div>
                    <span class="frnd-stat-label">Total Users</span>
                    <span class="frnd-stat-value"><?php echo esc_html($userCount); ?></span>
                    <span class="frnd-stat-sub">Registered profiles</span>
                </a>

                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_tweets_page')); ?>"
                    class="frnd-stat frnd-stat--blue">
                    <div class="frnd-stat-icon"><i class="fa-regular fa-comment-dots"></i></div>
                    <span class="frnd-stat-label">Total Tweets</span>
                    <span class="frnd-stat-value"><?php echo esc_html($tweetCount); ?></span>
                    <span class="frnd-stat-sub">Posts published</span>
                </a>

                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_comments_page')); ?>"
                    class="frnd-stat frnd-stat--red">
                    <div class="frnd-stat-icon"><i class="fa-regular fa-message"></i></div>
                    <span class="frnd-stat-label">Total Comments</span>
                    <span class="frnd-stat-value"><?php echo esc_html($totalComments); ?></span>
                    <span class="frnd-stat-sub">User interactions</span>
                </a>

                <a href="#" class="frnd-stat frnd-stat--sky">
                    <div class="frnd-stat-icon"><i class="fa-regular fa-circle-dot"></i></div>
                    <span class="frnd-stat-label">Online Users</span>
                    <span class="frnd-stat-value"><?php echo esc_html($onlineCount); ?></span>
                    <span class="frnd-stat-sub">Active right now</span>
                </a>

                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy_gps_page')); ?>"
                    class="frnd-stat frnd-stat--amber">
                    <div class="frnd-stat-icon"><i class="fa-regular fa-map"></i></div>
                    <span class="frnd-stat-label">GPS Devices</span>
                    <span class="frnd-stat-value"><?php echo esc_html($gpsDeviceCount); ?></span>
                    <span class="frnd-stat-sub">Active trackers</span>
                </a>
            </div>

            <div class="frnd-section-label">Pet Bookings</div>

            <div class="frnd-pet-grid">
                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings')); ?>"
                    class="frnd-pet-card frnd-pet-card--total">
                    <div class="frnd-pet-card-header">
                        <div class="frnd-pet-card-icon"><i class="fa-regular fa-calendar-days"></i></div>
                        <span class="frnd-pet-badge">All</span>
                    </div>
                    <div class="frnd-pet-value"><?php echo esc_html($totalBookings); ?></div>
                    <div class="frnd-pet-label">Total Bookings</div>
                    <div class="frnd-pet-bar">
                        <div class="frnd-pet-bar-fill" style="width:100%;"></div>
                    </div>
                </a>

                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings&booking_status=pending')); ?>"
                    class="frnd-pet-card frnd-pet-card--pending">
                    <div class="frnd-pet-card-header">
                        <div class="frnd-pet-card-icon"><i class="fa-regular fa-clock"></i></div>
                        <span class="frnd-pet-badge">Pending</span>
                    </div>
                    <div class="frnd-pet-value"><?php echo esc_html($pendingBookings); ?></div>
                    <div class="frnd-pet-label">Awaiting Confirmation</div>
                    <div class="frnd-pet-bar">
                        <div class="frnd-pet-bar-fill" style="width:<?php echo esc_attr($pendPct); ?>%;"></div>
                    </div>
                </a>

                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings&booking_status=processing')); ?>"
                    class="frnd-pet-card frnd-pet-card--confirmed">
                    <div class="frnd-pet-card-header">
                        <div class="frnd-pet-card-icon"><i class="fa-regular fa-circle-check"></i></div>
                        <span class="frnd-pet-badge">Confirmed</span>
                    </div>
                    <div class="frnd-pet-value"><?php echo esc_html($confirmedBookings); ?></div>
                    <div class="frnd-pet-label">Upcoming Appointments</div>
                    <div class="frnd-pet-bar">
                        <div class="frnd-pet-bar-fill" style="width:<?php echo esc_attr($confPct); ?>%;"></div>
                    </div>
                </a>

                <a href="<?php echo esc_url(admin_url('admin.php?page=frendy-bookings&booking_status=completed')); ?>"
                    class="frnd-pet-card frnd-pet-card--completed">
                    <div class="frnd-pet-card-header">
                        <div class="frnd-pet-card-icon"><i class="fa-regular fa-flag"></i></div>
                        <span class="frnd-pet-badge">Completed</span>
                    </div>
                    <div class="frnd-pet-value"><?php echo esc_html($completedBookings); ?></div>
                    <div class="frnd-pet-label">Finished Sessions</div>
                    <div class="frnd-pet-bar">
                        <div class="frnd-pet-bar-fill" style="width:<?php echo esc_attr($compPct); ?>%;"></div>
                    </div>
                </a>
            </div>

            <div class="frnd-section-label">Insights &amp; Analytics</div>

            <div class="frnd-chart-panel">
                <div class="frnd-chart-panel-header">
                    <div class="frnd-chart-panel-header-icon"><i class="fa-regular fa-chart-bar"></i></div>
                    <div>
                        <h2>Analytics Overview</h2>
                        <p>Real-time breakdown of activity, GPS health &amp; pet bookings</p>
                    </div>
                </div>

                <div class="frnd-charts-row">
                    <div class="frnd-chart-col">
                        <div class="frnd-chart-col-header">
                            <div class="frnd-chart-col-header-icon"><i class="fa-regular fa-chart-bar"></i></div>
                            <h3>Activity Overview</h3>
                        </div>
                        <p>Tweets, comments &amp; bookings at a glance</p>
                        <div class="frnd-chart-wrap"><canvas id="activityChart"></canvas></div>
                    </div>

                    <div class="frnd-chart-col">
                        <div class="frnd-chart-col-header">
                            <div class="frnd-chart-col-header-icon"><i class="fa-regular fa-battery-half"></i></div>
                            <h3>GPS Battery</h3>
                        </div>
                        <p>Device battery distribution</p>
                        <div class="frnd-chart-wrap"><canvas id="gpsBatteryChart"></canvas></div>
                    </div>

                    <div class="frnd-chart-col">
                        <div class="frnd-chart-col-header">
                            <div class="frnd-chart-col-header-icon"><i class="fa-regular fa-circle-dot"></i></div>
                            <h3>Booking Status</h3>
                        </div>
                        <p>Breakdown of pet bookings</p>
                        <div class="frnd-chart-wrap"><canvas id="bookingStatusChart"></canvas></div>
                    </div>
                </div>
            </div>

            <div class="frnd-footer">Frendy v2.1 &mdash; Built with <i class="fa-solid fa-heart"
                    style="color:#f87171;font-size:11px;"></i> by Steven Mathew</div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

        <script>
            Chart.defaults.color = '#9ba0b8';
            Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
            Chart.defaults.font.size = 12;

            new Chart(document.getElementById('activityChart'), {
                type: 'bar',
                data: {
                    labels: ['Tweets', 'Comments', 'Pet Bookings'],
                    datasets: [{
                        label: 'Count',
                        data: [
                            <?php echo (int) $tweetCount; ?>,
                            <?php echo (int) $totalComments; ?>,
                            <?php echo (int) $totalBookings; ?>
                        ],
                        backgroundColor: ['#d0e8ff', '#fdd8d8', '#e8d8ff'],
                        borderColor: ['#3b8bdd', '#c04040', '#a060e0'],
                        borderWidth: 2,
                        borderRadius: 10,
                        borderSkipped: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#1a1a2e',
                            padding: 10,
                            cornerRadius: 10
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { color: '#9ba0b8' }
                        },
                        y: {
                            grid: { color: '#f0f2f7' },
                            ticks: { color: '#9ba0b8' },
                            beginAtZero: true
                        }
                    }
                }
            });

            new Chart(document.getElementById('gpsBatteryChart'), {
                type: 'doughnut',
                data: {
                    labels: ['Low (\u226420%)', 'Medium', 'High (>60%)'],
                    datasets: [{
                        data: [
                            <?php echo (int) $lowBattery; ?>,
                            <?php echo (int) $midBattery; ?>,
                            <?php echo (int) $highBattery; ?>
                        ],
                        backgroundColor: ['#fdd8d8', '#fde8c0', '#d0f5ea'],
                        borderColor: ['#c04040', '#c07810', '#00a878'],
                        borderWidth: 2,
                        hoverOffset: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                padding: 12
                            }
                        },
                        tooltip: {
                            backgroundColor: '#1a1a2e',
                            cornerRadius: 10
                        }
                    }
                }
            });

            new Chart(document.getElementById('bookingStatusChart'), {
                type: 'doughnut',
                data: {
                    labels: ['Pending', 'Confirmed', 'Completed'],
                    datasets: [{
                        data: [
                            <?php echo (int) $pendingBookings; ?>,
                            <?php echo (int) $confirmedBookings; ?>,
                            <?php echo (int) $completedBookings; ?>
                        ],
                        backgroundColor: ['#fde8c0', '#d0f5ea', '#d0e8ff'],
                        borderColor: ['#c07810', '#00a878', '#3b8bdd'],
                        borderWidth: 2,
                        hoverOffset: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                padding: 12
                            }
                        },
                        tooltip: {
                            backgroundColor: '#1a1a2e',
                            cornerRadius: 10
                        }
                    }
                }
            });
        </script>

        <?php

    } catch (Exception $e) {
        echo '<div class="notice notice-error"><p>Error: ' . esc_html($e->getMessage()) . '</p></div>';
    }
}


// ── Better UI for Pets Admin Table ────────────────────────────────────────────

add_action('admin_head-edit.php', 'frendy_pet_admin_table_styles');

function frendy_pet_admin_table_styles()
{
    $screen = get_current_screen();

    if (!$screen || $screen->post_type !== 'pet') {
        return;
    }
    ?>
    <style>
        /* Keep normal WP admin background */
        body.post-type-pet #wpbody-content {
            background: transparent !important;
        }

        /* Full width */
        body.post-type-pet .wrap {
            max-width: none !important;
            width: auto !important;
            margin: 0 !important;
            padding: 24px 24px 40px !important;
        }

        /* Header */
        body.post-type-pet .wrap h1.wp-heading-inline {
            font-size: 28px !important;
            font-weight: 700 !important;
            color: #1d2327 !important;
            margin-right: 12px !important;
        }

        body.post-type-pet .page-title-action {
            background: #00a878 !important;
            border: 1px solid #00a878 !important;
            color: #ffffff !important;
            border-radius: 8px !important;
            padding: 7px 14px !important;
            font-weight: 600 !important;
            box-shadow: none !important;
        }

        body.post-type-pet .page-title-action:hover {
            background: #008f66 !important;
            border-color: #008f66 !important;
        }

        /* Status links */
        body.post-type-pet .subsubsub {
            margin: 16px 0 18px !important;
        }

        body.post-type-pet .subsubsub a {
            text-decoration: none !important;
            font-weight: 600 !important;
        }

        body.post-type-pet .subsubsub a.current {
            color: #00a878 !important;
        }

        /* Search area */
        body.post-type-pet .search-box input[type="search"] {
            height: 36px !important;
            border-radius: 6px !important;
            border: 1px solid #c3c4c7 !important;
            box-shadow: none !important;
        }

        body.post-type-pet .search-box .button {
            height: 36px !important;
            border-radius: 6px !important;
            font-weight: 600 !important;
        }

        /* Filters row */
        body.post-type-pet .tablenav {
            margin: 12px 0 !important;
            padding: 10px 0 !important;
            min-height: auto !important;
        }

        body.post-type-pet .tablenav .actions {
            display: flex !important;
            gap: 8px !important;
            align-items: center !important;
        }

        body.post-type-pet .tablenav select,
        body.post-type-pet .tablenav .button {
            min-height: 36px !important;
            border-radius: 6px !important;
            font-weight: 500 !important;
        }

        /* Table full width clean card */
        body.post-type-pet .wp-list-table {
            width: 100% !important;
            border: 1px solid #dcdcde !important;
            border-radius: 10px !important;
            overflow: hidden !important;
            background: #ffffff !important;
            box-shadow: none !important;
        }

        body.post-type-pet .wp-list-table thead th,
        body.post-type-pet .wp-list-table tfoot th {
            background: #f6f7f7 !important;
            color: #50575e !important;
            font-size: 13px !important;
            font-weight: 700 !important;
            padding: 13px 12px !important;
            border-bottom: 1px solid #dcdcde !important;
        }

        body.post-type-pet .wp-list-table tbody tr {
            background: #ffffff !important;
        }

        body.post-type-pet .wp-list-table tbody tr:nth-child(odd) {
            background: #fbfbfc !important;
        }

        body.post-type-pet .wp-list-table tbody tr:hover {
            background: #f2fbf8 !important;
        }

        body.post-type-pet .wp-list-table tbody td,
        body.post-type-pet .wp-list-table tbody th {
            padding: 16px 12px !important;
            border-bottom: 1px solid #eeeeee !important;
            vertical-align: middle !important;
        }

        /* Title */
        body.post-type-pet .wp-list-table .column-title strong a {
            color: #1d2327 !important;
            font-size: 15px !important;
            font-weight: 700 !important;
            text-decoration: none !important;
        }

        body.post-type-pet .wp-list-table .column-title strong a:hover {
            color: #00a878 !important;
        }

        /* Row actions */
        body.post-type-pet .row-actions {
            margin-top: 7px !important;
        }

        body.post-type-pet .row-actions a {
            font-weight: 500 !important;
        }

        /* Checkbox */
        body.post-type-pet input[type="checkbox"] {
            border-radius: 4px !important;
            box-shadow: none !important;
        }

        /* Count text */
        body.post-type-pet .displaying-num {
            color: #646970 !important;
            font-weight: 600 !important;
        }

        /* Bottom nav */
        body.post-type-pet .tablenav.bottom {
            margin-top: 14px !important;
        }
    </style>
    <?php
}

// ── Frendy Admin Menu Color ──────────────────────────────────────────────────

add_action('admin_head', 'frendy_admin_menu_color_styles');

function frendy_admin_menu_color_styles()
{
    ?>
    <style>
        /* Frendy menu item background */
        #adminmenu .toplevel_page_frendy_dashboard>a {
            background: #00a878 !important;
            color: #ffffff !important;
        }

        #adminmenu .toplevel_page_frendy_dashboard>a .wp-menu-name,
        #adminmenu .toplevel_page_frendy_dashboard>a .wp-menu-image:before {
            color: #ffffff !important;
        }

        /* Hover */
        #adminmenu .toplevel_page_frendy_dashboard>a:hover {
            background: #008f66 !important;
            color: #ffffff !important;
        }

        #adminmenu .toplevel_page_frendy_dashboard>a:hover .wp-menu-name,
        #adminmenu .toplevel_page_frendy_dashboard>a:hover .wp-menu-image:before {
            color: #ffffff !important;
        }

        /* Active/open Frendy menu */
        #adminmenu li.toplevel_page_frendy_dashboard.current>a,
        #adminmenu li.toplevel_page_frendy_dashboard.wp-has-current-submenu>a,
        #adminmenu li.toplevel_page_frendy_dashboard.wp-menu-open>a {
            background: #00a878 !important;
            color: #ffffff !important;
        }

        #adminmenu li.toplevel_page_frendy_dashboard.current>a .wp-menu-name,
        #adminmenu li.toplevel_page_frendy_dashboard.current>a .wp-menu-image:before,
        #adminmenu li.toplevel_page_frendy_dashboard.wp-has-current-submenu>a .wp-menu-name,
        #adminmenu li.toplevel_page_frendy_dashboard.wp-has-current-submenu>a .wp-menu-image:before,
        #adminmenu li.toplevel_page_frendy_dashboard.wp-menu-open>a .wp-menu-name,
        #adminmenu li.toplevel_page_frendy_dashboard.wp-menu-open>a .wp-menu-image:before {
            color: #ffffff !important;
        }

        /* Active arrow */
        #adminmenu li.toplevel_page_frendy_dashboard.wp-has-current-submenu:after,
        #adminmenu li.toplevel_page_frendy_dashboard.current:after {
            border-right-color: #00a878 !important;
        }
    </style>
    <?php
}

// ── Vaccination Upload + Mistral OCR + JSON Extraction API ───────────────────

add_action('rest_api_init', function () {
    register_rest_route('frendy/v1', '/pets/(?P<pet_id>\d+)/vaccination-upload-process', [
        'methods' => 'POST',
        'callback' => 'frendy_upload_and_process_vaccination_pdf',
        'permission_callback' => '__return_true',
    ]);
});

function frendy_upload_and_process_vaccination_pdf($request)
{
    $pet_id = absint($request['pet_id']);

    if (!$pet_id) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Pet ID is required.',
        ], 400);
    }

    $pet = get_post($pet_id);

    if (!$pet || $pet->post_type !== 'pet') {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Pet not found.',
        ], 404);
    }

    if (!defined('MISTRAL_API_KEY') || empty(MISTRAL_API_KEY)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'MISTRAL_API_KEY is missing in wp-config.php.',
        ], 500);
    }

    if (empty($_FILES['vaccination_file'])) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'vaccination_file is required.',
        ], 400);
    }

    $file = $_FILES['vaccination_file'];

    if (!empty($file['error'])) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Upload error code: ' . $file['error'],
        ], 400);
    }

    $allowed_mime_types = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'application/octet-stream',
    ];
    $allowed_extensions = ['pdf', 'jpg', 'jpeg', 'png'];

    $client_mime = strtolower((string) ($file['type'] ?? ''));
    $file_name = strtolower((string) ($file['name'] ?? ''));
    $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);

    $mime_allowed = in_array($client_mime, $allowed_mime_types, true);
    $ext_allowed = in_array($file_ext, $allowed_extensions, true);

    // iOS document picker can provide generic mime; allow by extension too.
    if (!$mime_allowed && !$ext_allowed) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Only PDF, JPG, or PNG files are allowed.',
            'received_type' => $client_mime,
            'received_extension' => $file_ext,
        ], 400);
    }

    $max_size = 10 * 1024 * 1024;

    if ($file['size'] > $max_size) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'File is too large. Max size is 10MB.',
        ], 400);
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    // Upload file to WordPress Media Library
    $attachment_id = media_handle_upload('vaccination_file', $pet_id);

    if (is_wp_error($attachment_id)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => $attachment_id->get_error_message(),
        ], 500);
    }

    $file_url = wp_get_attachment_url($attachment_id);
    $file_path = get_attached_file($attachment_id);
    $mime_type = get_post_mime_type($attachment_id);

    if (!$file_url || !$file_path || !file_exists($file_path)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'File uploaded, but WordPress could not find the file path or URL.',
            'attachment_id' => $attachment_id,
            'file_url' => $file_url,
            'file_path' => $file_path,
        ], 500);
    }

    // Save uploaded file details
    update_post_meta($pet_id, 'vaccination_file_id', $attachment_id);
    update_post_meta($pet_id, 'vaccination_file_url', $file_url);
    update_post_meta($pet_id, 'vaccination_status', 'uploaded');

    // Save into ACF file field
    // Field name: vaccination_file
    // ACF stores file fields as attachment ID internally
    if (function_exists('update_field')) {
        update_field('vaccination_file', $attachment_id, $pet_id);
    } else {
        update_post_meta($pet_id, 'vaccination_file', $attachment_id);
    }

    // Read file
    $file_contents = file_get_contents($file_path);

    if (!$file_contents) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Could not read uploaded vaccination file.',
        ], 500);
    }

    $base64_file = base64_encode($file_contents);

    if ($mime_type === 'application/pdf') {
        $document_url = 'data:application/pdf;base64,' . $base64_file;
    } elseif ($mime_type === 'image/jpeg') {
        $document_url = 'data:image/jpeg;base64,' . $base64_file;
    } elseif ($mime_type === 'image/png') {
        $document_url = 'data:image/png;base64,' . $base64_file;
    } else {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Unsupported file type for OCR.',
            'mime_type' => $mime_type,
        ], 400);
    }

    // Step 1: Mistral OCR
    update_post_meta($pet_id, 'vaccination_process_status', 'ocr_processing');

    $ocr_payload = [
        'model' => 'mistral-ocr-latest',
        'document' => [
            'type' => 'document_url',
            'document_url' => $document_url,
        ],
        'include_image_base64' => false,
    ];

    $ocr_response = wp_remote_post('https://api.mistral.ai/v1/ocr', [
        'timeout' => 120,
        'headers' => [
            'Authorization' => 'Bearer ' . MISTRAL_API_KEY,
            'Content-Type' => 'application/json',
        ],
        'body' => wp_json_encode($ocr_payload),
    ]);

    if (is_wp_error($ocr_response)) {
        update_post_meta($pet_id, 'vaccination_process_status', 'ocr_failed');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'Mistral OCR request failed.',
            'error' => $ocr_response->get_error_message(),
        ], 500);
    }

    $ocr_status_code = wp_remote_retrieve_response_code($ocr_response);
    $ocr_body = wp_remote_retrieve_body($ocr_response);
    $ocr_data = json_decode($ocr_body, true);

    if ($ocr_status_code < 200 || $ocr_status_code >= 300) {
        update_post_meta($pet_id, 'vaccination_process_status', 'ocr_failed');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'Mistral OCR failed.',
            'status_code' => $ocr_status_code,
            'response' => $ocr_data ?: $ocr_body,
        ], 500);
    }

    $ocr_text = '';

    if (!empty($ocr_data['pages']) && is_array($ocr_data['pages'])) {
        foreach ($ocr_data['pages'] as $page) {
            if (!empty($page['markdown'])) {
                $ocr_text .= "\n\n" . $page['markdown'];
            }
        }
    }

    $ocr_text = trim($ocr_text);

    if (empty($ocr_text)) {
        update_post_meta($pet_id, 'vaccination_process_status', 'ocr_no_text');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'OCR completed, but no text was extracted.',
            'raw_response' => $ocr_data,
        ], 422);
    }

    update_post_meta($pet_id, 'vaccination_ocr_provider', 'mistral');
    update_post_meta($pet_id, 'vaccination_extracted_text', $ocr_text);
    update_post_meta($pet_id, 'vaccination_process_status', 'ocr_extracted');

    // Step 2: Extract structured JSON from OCR text
    update_post_meta($pet_id, 'vaccination_process_status', 'json_processing');

    $prompt = '
You are extracting vaccination information from a pet medical record.

Return ONLY valid JSON.
Do not add markdown.
Do not add explanation.

Use ISO date format YYYY-MM-DD.
If a value is missing, use an empty string.
For confidence, use a number from 0 to 1.

Important:
"DUE DATE" means expiry date or next required vaccination date.
Rabies 3yr means rabies vaccine expiry/due date.
DHPP 3yr means DHPP/distemper combo expiry/due date.
Bordetella may appear as Bordetella, Kennel Cough, or Bord.
Lepto may appear as Lepto or Leptospirosis.
Lyme may appear as Lyme.

Return this JSON structure exactly:

{
  "pet_name": "",
  "owner_name": "",
  "clinic_name": "",
  "species": "",
  "breed": "",
  "sex": "",
  "dob": "",
  "weight": "",
  "rabies_expiry": "",
  "dhpp_expiry": "",
  "bordetella_expiry": "",
  "lepto_expiry": "",
  "lyme_expiry": "",
  "heartworm_test_due": "",
  "wellness_exam_due": "",
  "document_generated_date": "",
  "confidence": 0,
  "notes": ""
}

OCR TEXT:
' . $ocr_text;

    $json_payload = [
        'model' => 'mistral-large-latest',
        'messages' => [
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ],
        'temperature' => 0,
        'response_format' => [
            'type' => 'json_object',
        ],
    ];

    $json_response = wp_remote_post('https://api.mistral.ai/v1/chat/completions', [
        'timeout' => 120,
        'headers' => [
            'Authorization' => 'Bearer ' . MISTRAL_API_KEY,
            'Content-Type' => 'application/json',
        ],
        'body' => wp_json_encode($json_payload),
    ]);

    if (is_wp_error($json_response)) {
        update_post_meta($pet_id, 'vaccination_process_status', 'json_failed');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'Mistral JSON extraction request failed.',
            'error' => $json_response->get_error_message(),
        ], 500);
    }

    $json_status_code = wp_remote_retrieve_response_code($json_response);
    $json_body = wp_remote_retrieve_body($json_response);
    $json_data = json_decode($json_body, true);

    if ($json_status_code < 200 || $json_status_code >= 300) {
        update_post_meta($pet_id, 'vaccination_process_status', 'json_failed');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'Mistral JSON extraction failed.',
            'status_code' => $json_status_code,
            'response' => $json_data ?: $json_body,
        ], 500);
    }

    $json_text = $json_data['choices'][0]['message']['content'] ?? '';

    if (empty($json_text)) {
        update_post_meta($pet_id, 'vaccination_process_status', 'json_empty');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'Mistral returned empty JSON content.',
            'raw_response' => $json_data,
        ], 500);
    }

    $extracted = json_decode($json_text, true);

    if (!is_array($extracted)) {
        update_post_meta($pet_id, 'vaccination_process_status', 'json_invalid');

        return new WP_REST_Response([
            'success' => false,
            'message' => 'Mistral response was not valid JSON.',
            'raw_content' => $json_text,
        ], 500);
    }

    // Save full AI result
    update_post_meta($pet_id, 'vaccination_ai_provider', 'mistral');
    update_post_meta($pet_id, 'vaccination_ai_result_json', wp_json_encode($extracted));
    update_post_meta($pet_id, 'vaccination_process_status', 'json_extracted');
    update_post_meta($pet_id, 'vaccination_status', 'pending_review');

    // Save extracted fields
    update_post_meta($pet_id, 'vaccination_pet_name', sanitize_text_field($extracted['pet_name'] ?? ''));
    update_post_meta($pet_id, 'vaccination_owner_name', sanitize_text_field($extracted['owner_name'] ?? ''));
    update_post_meta($pet_id, 'vaccination_clinic_name', sanitize_text_field($extracted['clinic_name'] ?? ''));
    update_post_meta($pet_id, 'vaccination_species', sanitize_text_field($extracted['species'] ?? ''));
    update_post_meta($pet_id, 'vaccination_breed', sanitize_text_field($extracted['breed'] ?? ''));
    update_post_meta($pet_id, 'vaccination_sex', sanitize_text_field($extracted['sex'] ?? ''));
    update_post_meta($pet_id, 'vaccination_dob', sanitize_text_field($extracted['dob'] ?? ''));
    update_post_meta($pet_id, 'vaccination_weight', sanitize_text_field($extracted['weight'] ?? ''));

    update_post_meta($pet_id, 'rabies_expiry', sanitize_text_field($extracted['rabies_expiry'] ?? ''));
    update_post_meta($pet_id, 'dhpp_expiry', sanitize_text_field($extracted['dhpp_expiry'] ?? ''));
    update_post_meta($pet_id, 'bordetella_expiry', sanitize_text_field($extracted['bordetella_expiry'] ?? ''));
    update_post_meta($pet_id, 'lepto_expiry', sanitize_text_field($extracted['lepto_expiry'] ?? ''));
    update_post_meta($pet_id, 'lyme_expiry', sanitize_text_field($extracted['lyme_expiry'] ?? ''));
    update_post_meta($pet_id, 'heartworm_test_due', sanitize_text_field($extracted['heartworm_test_due'] ?? ''));
    update_post_meta($pet_id, 'wellness_exam_due', sanitize_text_field($extracted['wellness_exam_due'] ?? ''));

    update_post_meta($pet_id, 'vaccination_confidence', sanitize_text_field($extracted['confidence'] ?? ''));
    update_post_meta($pet_id, 'vaccination_notes', sanitize_textarea_field($extracted['notes'] ?? ''));

    return new WP_REST_Response([
        'success' => true,
        'message' => 'Vaccination uploaded and processed successfully.',
        'pet_id' => $pet_id,
        'attachment_id' => $attachment_id,
        'file_url' => $file_url,
        'status' => 'pending_review',
        'data' => $extracted,
    ], 200);
}
// ── Vaccination Review Box in Pet Admin ──────────────────────────────────────

add_action('add_meta_boxes', 'frendy_add_vaccination_review_box');

function frendy_add_vaccination_review_box()
{
    add_meta_box(
        'frendy_vaccination_review_box',
        'Vaccination Review',
        'frendy_render_vaccination_review_box',
        'pet',
        'normal',
        'high'
    );
}

function frendy_render_vaccination_review_box($post)
{
    $pet_id = $post->ID;

    $status = get_post_meta($pet_id, 'vaccination_status', true);
    $file_url = get_post_meta($pet_id, 'vaccination_file_url', true);
    $ai_json = get_post_meta($pet_id, 'vaccination_ai_result_json', true);
    $confidence = get_post_meta($pet_id, 'vaccination_confidence', true);

    $pet_name = get_post_meta($pet_id, 'vaccination_pet_name', true);
    $owner_name = get_post_meta($pet_id, 'vaccination_owner_name', true);
    $clinic_name = get_post_meta($pet_id, 'vaccination_clinic_name', true);
    $species = get_post_meta($pet_id, 'vaccination_species', true);
    $breed = get_post_meta($pet_id, 'vaccination_breed', true);
    $sex = get_post_meta($pet_id, 'vaccination_sex', true);
    $dob = get_post_meta($pet_id, 'vaccination_dob', true);
    $weight = get_post_meta($pet_id, 'vaccination_weight', true);

    $rabies = get_post_meta($pet_id, 'rabies_expiry', true);
    $dhpp = get_post_meta($pet_id, 'dhpp_expiry', true);
    $bordetella = get_post_meta($pet_id, 'bordetella_expiry', true);
    $lepto = get_post_meta($pet_id, 'lepto_expiry', true);
    $lyme = get_post_meta($pet_id, 'lyme_expiry', true);
    $heartworm = get_post_meta($pet_id, 'heartworm_test_due', true);
    $wellness = get_post_meta($pet_id, 'wellness_exam_due', true);
    $notes = get_post_meta($pet_id, 'vaccination_notes', true);

    wp_nonce_field('frendy_vaccination_review_action', 'frendy_vaccination_review_nonce');

    if (!$status && !$file_url && !$ai_json) {
        echo '<p style="margin:0;color:#666;">No vaccination document has been processed yet.</p>';
        return;
    }

    $status_label = $status ? $status : 'not_set';

    $status_color = '#6b7280';
    $status_bg = '#f3f4f6';

    if ($status === 'pending_review') {
        $status_color = '#b45309';
        $status_bg = '#fff7ed';
    } elseif ($status === 'approved') {
        $status_color = '#047857';
        $status_bg = '#ecfdf5';
    } elseif ($status === 'rejected') {
        $status_color = '#b91c1c';
        $status_bg = '#fef2f2';
    } elseif ($status === 'uploaded') {
        $status_color = '#2563eb';
        $status_bg = '#eff6ff';
    }
    ?>

    <style>
        .frendy-vax-review {
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            overflow: hidden;
            background: #ffffff;
        }

        .frendy-vax-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 18px;
            border-bottom: 1px solid #e5e7eb;
            background: #fafafa;
        }

        .frendy-vax-title {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #111827;
        }

        .frendy-vax-status {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .frendy-vax-body {
            padding: 18px;
        }

        .frendy-vax-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .frendy-vax-field {
            background: #f9fafb;
            border: 1px solid #eef0f3;
            border-radius: 12px;
            padding: 12px 14px;
        }

        .frendy-vax-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 5px;
        }

        .frendy-vax-value {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
            word-break: break-word;
        }

        .frendy-vax-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid #e5e7eb;
        }

        .frendy-vax-btn {
            border: none;
            border-radius: 9px;
            padding: 9px 16px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .frendy-vax-btn-approve {
            background: #00a878;
            color: #ffffff;
        }

        .frendy-vax-btn-reject {
            background: #dc2626;
            color: #ffffff;
        }

        .frendy-vax-file {
            display: inline-flex;
            align-items: center;
            margin-bottom: 16px;
            color: #2563eb;
            font-weight: 600;
            text-decoration: none;
        }

        .frendy-vax-file:hover {
            color: #1d4ed8;
        }

        @media (max-width: 1100px) {
            .frendy-vax-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .frendy-vax-grid {
                grid-template-columns: 1fr;
            }

            .frendy-vax-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>

    <div class="frendy-vax-review">
        <div class="frendy-vax-header">
            <h3 class="frendy-vax-title">Extracted Vaccination Information</h3>

            <span class="frendy-vax-status"
                style="background: <?php echo esc_attr($status_bg); ?>; color: <?php echo esc_attr($status_color); ?>;">
                <?php echo esc_html(str_replace('_', ' ', $status_label)); ?>
            </span>
        </div>

        <div class="frendy-vax-body">

            <?php if ($file_url): ?>
                <a class="frendy-vax-file" href="<?php echo esc_url($file_url); ?>" target="_blank">
                    View uploaded vaccination file
                </a>
            <?php endif; ?>

            <div class="frendy-vax-grid">
                <?php
                $fields = [
                    'Pet Name' => $pet_name,
                    'Owner Name' => $owner_name,
                    'Clinic Name' => $clinic_name,
                    'Species' => $species,
                    'Breed' => $breed,
                    'Sex' => $sex,
                    'DOB' => $dob,
                    'Weight' => $weight,
                    'Rabies Expiry' => $rabies,
                    'DHPP Expiry' => $dhpp,
                    'Bordetella Expiry' => $bordetella,
                    'Lepto Expiry' => $lepto,
                    'Lyme Expiry' => $lyme,
                    'Heartworm Test Due' => $heartworm,
                    'Wellness Exam Due' => $wellness,
                    'Confidence' => $confidence,
                ];

                foreach ($fields as $label => $value):
                    ?>
                    <div class="frendy-vax-field">
                        <span class="frendy-vax-label">
                            <?php echo esc_html($label); ?>
                        </span>
                        <span class="frendy-vax-value">
                            <?php echo esc_html($value ?: '-'); ?>
                        </span>
                    </div>
                    <?php
                endforeach;
                ?>
            </div>

            <?php if ($notes): ?>
                <div class="frendy-vax-field" style="margin-bottom:16px;">
                    <span class="frendy-vax-label">Notes</span>
                    <span class="frendy-vax-value">
                        <?php echo esc_html($notes); ?>
                    </span>
                </div>
            <?php endif; ?>

            <div class="frendy-vax-actions">

                <?php if ($status === 'approved'): ?>

                    <div class="frendy-vax-approved-box">
                        Vaccination is approved
                    </div>

                    <button type="submit" name="frendy_vaccination_review_action" value="reject"
                        class="frendy-vax-btn frendy-vax-btn-reject">
                        Reject / Revoke Approval
                    </button>

                <?php elseif ($status === 'rejected'): ?>

                    <div class="frendy-vax-rejected-box">
                        Vaccination was rejected
                    </div>

                    <button type="submit" name="frendy_vaccination_review_action" value="approve"
                        class="frendy-vax-btn frendy-vax-btn-approve">
                        Approve Anyway
                    </button>

                <?php else: ?>

                    <button type="submit" name="frendy_vaccination_review_action" value="approve"
                        class="frendy-vax-btn frendy-vax-btn-approve">
                        Approve Vaccination
                    </button>

                    <button type="submit" name="frendy_vaccination_review_action" value="reject"
                        class="frendy-vax-btn frendy-vax-btn-reject">
                        Reject
                    </button>

                <?php endif; ?>

            </div>
        </div>
    </div>

    <?php
}


// ── Save Vaccination Review Status ───────────────────────────────────────────

add_action('save_post_pet', 'frendy_save_vaccination_review_status');

function frendy_save_vaccination_review_status($post_id)
{
    if (!isset($_POST['frendy_vaccination_review_nonce'])) {
        return;
    }

    if (!wp_verify_nonce($_POST['frendy_vaccination_review_nonce'], 'frendy_vaccination_review_action')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (empty($_POST['frendy_vaccination_review_action'])) {
        return;
    }

    $action = sanitize_text_field($_POST['frendy_vaccination_review_action']);

    if ($action === 'approve') {
        update_post_meta($post_id, 'vaccination_status', 'approved');
        update_post_meta($post_id, 'vaccination_reviewed_at', current_time('mysql'));
        update_post_meta($post_id, 'vaccination_reviewed_by', get_current_user_id());
    }

    if ($action === 'reject') {
        update_post_meta($post_id, 'vaccination_status', 'rejected');
        update_post_meta($post_id, 'vaccination_reviewed_at', current_time('mysql'));
        update_post_meta($post_id, 'vaccination_reviewed_by', get_current_user_id());
    }
}

// ── Vaccination Status Check API ─────────────────────────────────────────────

// ── Vaccination Approval Status Check API ────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('frendy/v1', '/pets/(?P<pet_id>\d+)/vaccination-status', [
        'methods' => 'GET',
        'callback' => 'frendy_get_vaccination_status',
        'permission_callback' => '__return_true',
    ]);
});

function frendy_get_vaccination_status($request)
{
    $pet_id = absint($request['pet_id']);

    if (!$pet_id) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Pet ID is required.',
        ], 400);
    }

    $pet = get_post($pet_id);

    if (!$pet || $pet->post_type !== 'pet') {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Pet not found.',
        ], 404);
    }

    $status = get_post_meta($pet_id, 'vaccination_status', true);

    if (!$status) {
        $status = 'not_uploaded';
    }

    return new WP_REST_Response([
        'success' => true,
        'pet_id' => $pet_id,
        'status' => $status,
        'approved' => $status === 'approved',
    ], 200);
}
// ── Pet Profile API (Email-based) ───────────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('frendy/v1', '/pet-profile', [
        'methods' => 'GET',
        'callback' => 'frendy_get_pet_profile_by_email',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/pet-profile', [
        'methods' => 'POST',
        'callback' => 'frendy_upsert_pet_profile_by_email',
        'permission_callback' => '__return_true',
    ]);

    register_rest_route('frendy/v1', '/pets/(?P<pet_id>\d+)/photo-upload', [
        'methods' => 'POST',
        'callback' => 'frendy_upload_pet_photo',
        'permission_callback' => '__return_true',
    ]);
});

function frendy_find_pet_post_id_by_email($email)
{
    $query = new WP_Query([
        'post_type' => 'pet',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page' => 1,
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => 'owner_email',
                'value' => $email,
                'compare' => '=',
            ],
        ],
    ]);

    if (!empty($query->posts)) {
        return (int) $query->posts[0];
    }

    return 0;
}

function frendy_is_valid_pet_post_id($pet_id)
{
    $pet_id = absint($pet_id);

    if (!$pet_id) {
        return false;
    }

    $pet = get_post($pet_id);

    return $pet && $pet->post_type === 'pet' && $pet->post_status !== 'trash';
}

function frendy_get_pet_profile_by_email($request)
{
    $email = sanitize_email((string) $request->get_param('email'));
    $uid = sanitize_text_field((string) $request->get_param('uid'));

    if (empty($email) && empty($uid)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'email or uid is required.',
        ], 400);
    }

    $database = get_firebase_database();
    $profiles = $database->getReference('petProfile')->getValue();

    if (!is_array($profiles)) {
        return new WP_REST_Response([
            'success' => true,
            'exists' => false,
            'email' => $email,
        ], 200);
    }

    foreach ($profiles as $firebaseUserId => $profile) {
        if (!is_array($profile)) {
            continue;
        }

        $storedEmail = isset($profile['email']) ? sanitize_email((string) $profile['email']) : '';
        $storedUid = isset($profile['firebaseUserId'])
            ? sanitize_text_field((string) $profile['firebaseUserId'])
            : (isset($profile['uid']) ? sanitize_text_field((string) $profile['uid']) : '');

        $matchByEmail = !empty($email) && !empty($storedEmail) && strtolower($storedEmail) === strtolower($email);
        $matchByUid = !empty($uid) && !empty($storedUid) && $storedUid === $uid;

        if ($matchByEmail || $matchByUid) {
            $petId = isset($profile['pet_id']) ? absint($profile['pet_id']) : 0;
            if ($petId && !frendy_is_valid_pet_post_id($petId)) {
                $petId = 0;
            }
            if (!$petId) {
                if (!empty($email)) {
                    $petId = frendy_find_pet_post_id_by_email($email);
                }
                if (!$petId && !empty($uid)) {
                    $query = new WP_Query([
                        'post_type' => 'pet',
                        'post_status' => ['publish', 'draft', 'pending', 'private'],
                        'posts_per_page' => 1,
                        'fields' => 'ids',
                        'meta_query' => [
                            [
                                'key' => 'firebase_user_id',
                                'value' => $uid,
                                'compare' => '=',
                            ],
                        ],
                    ]);
                    if (!empty($query->posts)) {
                        $petId = (int) $query->posts[0];
                    }
                }
            }
            $petPhotoUrl = $petId > 0 ? (string) get_post_meta($petId, 'pet_photo_url', true) : '';
            $petPhotoId = $petId > 0 ? absint(get_post_meta($petId, 'pet_photo', true)) : 0;

            if ($petPhotoUrl !== '') {
                $profile['pet_photo_url'] = $petPhotoUrl;
                $profile['petImageUrl'] = $petPhotoUrl;
            }
            if ($petPhotoId > 0) {
                $profile['pet_photo'] = $petPhotoId;
            }

            $hasPet = $petId > 0;
            return new WP_REST_Response([
                'success' => true,
                'exists' => $hasPet,
                'email' => $email,
                'uid' => $uid,
                'firebase_user_id' => (string) $firebaseUserId,
                'pet_id' => $petId,
                'pet_count' => $hasPet ? 1 : 0,
                'pet_photo_url' => $petPhotoUrl,
                'pet_photo' => $petPhotoId > 0 ? $petPhotoId : null,
                'profile' => $profile,
            ], 200);
        }
    }

    return new WP_REST_Response([
        'success' => true,
        'exists' => false,
        'email' => $email,
    ], 200);
}

function frendy_upsert_pet_profile_by_email($request)
{
    $params = $request->get_json_params();

    if (!is_array($params)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Invalid JSON payload.',
        ], 400);
    }

    $email = sanitize_email((string) ($params['email'] ?? ''));

    if (empty($email)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'email is required.',
        ], 400);
    }

    $firebaseUserId = sanitize_text_field((string) ($params['firebaseUserId'] ?? ''));

    if (empty($firebaseUserId)) {
        $firebaseUserId = sanitize_text_field((string) ($params['uid'] ?? ''));
    }

    if (empty($firebaseUserId)) {
        $firebaseUserId = sanitize_key(md5(strtolower($email)));
    }

    $payload = $params;
    unset($payload['uid'], $payload['firebaseUserId']);

    $payload['email'] = $email;
    $payload['updatedAt'] = current_time('c');

    $database = get_firebase_database();

    // Attempt to update existing profile with same email (if any), regardless of key.
    $profiles = $database->getReference('petProfile')->getValue();
    if (is_array($profiles)) {
        foreach ($profiles as $existingKey => $existingProfile) {
            if (!is_array($existingProfile)) {
                continue;
            }

            $storedEmail = isset($existingProfile['email']) ? sanitize_email((string) $existingProfile['email']) : '';
            if (!empty($storedEmail) && strtolower($storedEmail) === strtolower($email)) {
                $firebaseUserId = (string) $existingKey;
                break;
            }
        }
    }

    $petId = frendy_find_pet_post_id_by_email($email);
    if (!$petId) {
        $petTitle = sanitize_text_field((string) ($payload['petName'] ?? 'Pet'));
        if ($petTitle === '') {
            $petTitle = 'Pet';
        }
        $petId = wp_insert_post([
            'post_type' => 'pet',
            'post_status' => 'publish',
            'post_title' => $petTitle,
        ]);
        if (is_wp_error($petId)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Failed to create pet record.',
                'error' => $petId->get_error_message(),
            ], 500);
        }
    } else {
        if (!empty($payload['petName'])) {
            wp_update_post([
                'ID' => $petId,
                'post_title' => sanitize_text_field((string) $payload['petName']),
            ]);
        }
    }

    update_post_meta($petId, 'owner_email', $email);
    update_post_meta($petId, 'firebase_user_id', $firebaseUserId);
    update_post_meta($petId, 'pet_name', sanitize_text_field((string) ($payload['petName'] ?? '')));
    $species = sanitize_text_field((string) ($payload['species'] ?? ($payload['species_dropdown'] ?? '')));
    $breed = sanitize_text_field((string) ($payload['breed'] ?? ''));
    $raw_gender = sanitize_text_field((string) ($payload['gender'] ?? ''));
    $raw_pet_gender = sanitize_text_field((string) ($payload['pet_gender'] ?? ''));
    $pet_gender = $raw_pet_gender !== '' ? $raw_pet_gender : $raw_gender;
    $gender_labels = [
        'male_neutered' => 'Male (Neutered)',
        'male_not_neutered' => 'Male (Not Neutered)',
        'female_spayed' => 'Female (Spayed)',
        'female_not_spayed' => 'Female (Not Spayed)',
    ];
    $gender = isset($gender_labels[$pet_gender]) ? $gender_labels[$pet_gender] : $raw_gender;
    if ($gender === '') {
        $gender = $pet_gender;
    }
    $age = sanitize_text_field((string) ($payload['age'] ?? ''));
    $weight = sanitize_text_field((string) ($payload['weight'] ?? ''));

    update_post_meta($petId, 'species', $species);
    update_post_meta($petId, 'breed', $breed);
    update_post_meta($petId, 'gender', $gender);
    update_post_meta($petId, 'pet_gender', $pet_gender);
    update_post_meta($petId, 'age', $age);
    update_post_meta($petId, 'weight', $weight);
    update_post_meta($petId, 'size', sanitize_text_field((string) ($payload['size'] ?? '')));

    if (function_exists('update_field')) {
        update_field('pet_gender', $pet_gender, $petId);
        update_field('species_dropdown', $species, $petId);
        update_field('breed', $breed, $petId);
        update_field('age', $age, $petId);
        update_field('weight', $weight, $petId);
    }

    $vaccinations = isset($payload['vaccinations']) && is_array($payload['vaccinations']) ? $payload['vaccinations'] : [];

    $rabies_expiry = sanitize_text_field((string) ($payload['rabies_expiry'] ?? ($vaccinations['rabies'] ?? '')));
    $dhpp_expiry = sanitize_text_field((string) ($payload['dhpp_expiry'] ?? ($payload['distemper_expiry'] ?? ($vaccinations['distemper'] ?? ''))));
    $bordetella_expiry = sanitize_text_field((string) ($payload['bordetella_expiry'] ?? ($vaccinations['bordetella'] ?? '')));

    update_post_meta($petId, 'rabies_expiry', $rabies_expiry);
    update_post_meta($petId, 'dhpp_expiry', $dhpp_expiry);
    update_post_meta($petId, 'bordetella_expiry', $bordetella_expiry);

    if (function_exists('update_field')) {
        update_field('rabies_expiry', $rabies_expiry, $petId);
        update_field('dhpp_expiry', $dhpp_expiry, $petId);
        update_field('bordetella_expiry', $bordetella_expiry, $petId);
    }

    $today = current_time('Y-m-d');

    $is_expired_date = function ($date) use ($today) {
        $date = trim((string) $date);
        if ($date === '') {
            return false;
        }
        $ts = strtotime($date);
        if (!$ts) {
            return false;
        }
        $normalized = date('Y-m-d', $ts);
        return $normalized < $today;
    };

    $rabies_expired = $is_expired_date($rabies_expiry) ? '1' : '0';
    $dhpp_expired = $is_expired_date($dhpp_expiry) ? '1' : '0';
    $bordetella_expired = $is_expired_date($bordetella_expiry) ? '1' : '0';

    update_post_meta($petId, 'rabies_expired', $rabies_expired);
    update_post_meta($petId, 'dhpp_expired', $dhpp_expired);
    update_post_meta($petId, 'bordetella_expired', $bordetella_expired);

    $has_any_expired = ($rabies_expired === '1' || $dhpp_expired === '1' || $bordetella_expired === '1');
    update_post_meta($petId, 'vaccination_has_expired', $has_any_expired ? '1' : '0');

    if ($has_any_expired) {
        update_post_meta($petId, 'vaccination_status', 'expired');
    } elseif ($rabies_expiry !== '' || $dhpp_expiry !== '' || $bordetella_expiry !== '') {
        update_post_meta($petId, 'vaccination_status', 'valid');
    }

    $payload['pet_id'] = (int) $petId;

    $database->getReference('petProfile/' . $firebaseUserId)->update($payload);

    return new WP_REST_Response([
        'success' => true,
        'message' => 'Pet profile saved.',
        'email' => $email,
        'firebase_user_id' => $firebaseUserId,
        'pet_id' => (int) $petId,
    ], 200);
}

function frendy_upload_pet_photo($request)
{
    $pet_id = absint($request['pet_id']);
    if (!$pet_id) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Pet ID is required.',
        ], 400);
    }

    $pet = get_post($pet_id);
    if (!$pet || $pet->post_type !== 'pet') {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Pet not found.',
        ], 404);
    }

    if (empty($_FILES['pet_photo'])) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'pet_photo is required.',
        ], 400);
    }

    $file = $_FILES['pet_photo'];
    if (!empty($file['error'])) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Upload error code: ' . $file['error'],
        ], 400);
    }

    $allowed_mime_types = ['image/jpeg', 'image/png', 'image/webp', 'application/octet-stream'];
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];

    $client_mime = strtolower((string) ($file['type'] ?? ''));
    $file_name = strtolower((string) ($file['name'] ?? ''));
    $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);

    $mime_allowed = in_array($client_mime, $allowed_mime_types, true);
    $ext_allowed = in_array($file_ext, $allowed_extensions, true);

    if (!$mime_allowed && !$ext_allowed) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Only JPG, PNG, or WEBP images are allowed.',
            'received_type' => $client_mime,
            'received_extension' => $file_ext,
        ], 400);
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $attachment_id = media_handle_upload('pet_photo', $pet_id);
    if (is_wp_error($attachment_id)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => $attachment_id->get_error_message(),
        ], 500);
    }

    $file_url = wp_get_attachment_url($attachment_id);

    if (function_exists('update_field')) {
        update_field('pet_photo', $attachment_id, $pet_id);
    }
    update_post_meta($pet_id, 'pet_photo', $attachment_id);
    update_post_meta($pet_id, 'pet_photo_url', $file_url);

    if (function_exists('set_post_thumbnail')) {
        set_post_thumbnail($pet_id, $attachment_id);
    }

    return new WP_REST_Response([
        'success' => true,
        'message' => 'Pet photo uploaded.',
        'pet_id' => $pet_id,
        'attachment_id' => $attachment_id,
        'file_url' => $file_url,
    ], 200);
}
