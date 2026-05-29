<?php
function frendy_users_page_callback() {
    $database = get_firebase_database();
    $profiles = $database->getReference('profile')->getValue() ?? [];

    echo '<div class="wrap"><br/><br/><h1>All Users</h1><br/><br/>';

    // Filter form with AJAX
    echo '<form id="userFilterForm" style="margin-bottom: 20px;">';
    echo 'Name: <input type="text" name="filter_name" /> ';
    echo 'Gender: <select name="filter_gender">
            <option value="">All</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
        </select> ';
    echo 'Breed: <input type="text" name="filter_breed" /> ';
    echo 'Online: <select name="filter_online">
            <option value="">All</option>
            <option value="1">Online</option>
            <option value="0">Offline</option>
        </select> ';
    echo 'Verified: <select name="filter_verified">
            <option value="">All</option>
            <option value="1">Yes</option>
            <option value="0">No</option>
        </select> ';
    echo ' <input type="submit" class="button" value="Filter" />';
    echo '</form>';

    echo '<div id="userResults">';
    frendy_render_filtered_users($profiles);
    echo '</div>';

    echo '<script>
    jQuery(document).ready(function($) {
        $("#userFilterForm").on("submit", function(e) {
            e.preventDefault();
            $.post(ajaxurl, $(this).serialize() + "&action=frendy_filter_users", function(response) {
                $("#userResults").html(response);
            });
        });
    });
    </script>';
    echo '</div>';
}

function frendy_render_filtered_users($profiles, $filters = []) {
    $filteredProfiles = array_filter($profiles, function ($user) use ($filters) {
        if (!empty($filters['filter_name']) && stripos($user['displayName'] ?? '', $filters['filter_name']) === false) return false;
        if (!empty($filters['filter_gender']) && ($user['gender'] ?? '') !== $filters['filter_gender']) return false;
        if (!empty($filters['filter_breed']) && stripos($user['breed'] ?? '', $filters['filter_breed']) === false) return false;
        if (isset($filters['filter_online']) && $filters['filter_online'] !== '' && (int)($user['isOnline'] ?? 0) != (int)$filters['filter_online']) return false;
        if (isset($filters['filter_verified']) && $filters['filter_verified'] !== '' && (int)($user['isVerified'] ?? 0) != (int)$filters['filter_verified']) return false;
        return true;
    });

    echo '<table class="widefat">';
    echo '<thead><tr>
        <th>Profile Pic</th>
        <th>User ID</th>
        <th>Username</th>
        <th>Display Name</th>
        <th>Breed</th>
        <th>Age</th>
        <th>Gender</th>
        <th>Email</th>
        <th>Location</th>
        <th>Bio</th>
        <th>Size</th>
        <th>Followers</th>
        <th>Following</th>
        <th>Online</th>
        <th>Verified</th>
        <th>Marker Visible</th>
        <th>Visibility Status</th>
    </tr></thead><tbody>';

    foreach ($filteredProfiles as $uid => $user) {
        echo '<tr>';
        echo '<td><img src="' . esc_url($user['profilePic'] ?? '') . '" width="40" height="40" style="border-radius:50%;"></td>';
        echo '<td>' . esc_html($uid) . '</td>';
        echo '<td>' . esc_html($user['userName'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['displayName'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['breed'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['age'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['gender'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['email'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['location'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['bio'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['size'] ?? '') . '</td>';
        echo '<td>' . esc_html($user['followers'] ?? 0) . '</td>';
        echo '<td>' . esc_html($user['following'] ?? 0) . '</td>';
        echo '<td>' . (!empty($user['isOnline']) ? '🟢' : '⚪') . '</td>';
        echo '<td>' . (!empty($user['isVerified']) ? '✅' : '❌') . '</td>';
        echo '<td>' . (!empty($user['isMarkerVisible']) ? '👁️' : '🚫') . '</td>';
        echo '<td>' . (!empty($user['visibilityStatus']) ? 'Visible' : 'Hidden') . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}


add_action('wp_ajax_frendy_filter_users', function() {
    $database = get_firebase_database();
    $profiles = $database->getReference('profile')->getValue() ?? [];
    frendy_render_filtered_users($profiles, $_POST);
    wp_die();
});