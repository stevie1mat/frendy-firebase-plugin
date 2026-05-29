<?php
function frendy_gps_page_callback() {
    echo '<div class="wrap"><h1>All GPS Devices</h1><br/><br/>';

    // Filter form
    echo '<form id="gpsFilterForm" style="margin-bottom: 20px;">';
    echo 'Device ID: <input type="text" name="filter_device_id" /> ';
    echo 'Battery: <select name="filter_battery">
            <option value="">All</option>
            <option value="low">Low (<=20%)</option>
            <option value="medium">Medium (21-60%)</option>
            <option value="high">High (>60%)</option>
        </select> ';
    echo '<input type="submit" class="button" value="Filter" />';
    echo '</form>';

    echo '<div id="gpsDeviceResults">';
    echo '<p>Loading GPS devices...</p>';
    echo '</div>';

    echo '<script>
    jQuery(document).ready(function($) {
        function loadGPSDevices(filters = {}) {
            $.post(ajaxurl, Object.assign({ action: "frendy_filter_gps_devices" }, filters), function(response) {
                $("#gpsDeviceResults").html(response);
            });
        }

        loadGPSDevices();

        $("#gpsFilterForm").on("submit", function(e) {
            e.preventDefault();
            const data = $(this).serialize();
            const filters = Object.fromEntries(new URLSearchParams(data));
            loadGPSDevices(filters);
        });
    });
    </script>';
    echo '</div>';
}

function frendy_render_filtered_gps_devices($devices = [], $filters = []) {
    echo '<table class="widefat">';
    echo '<thead><tr>
        <th>Device ID</th>
        <th>Latitude</th>
        <th>Longitude</th>
        <th>Battery</th>
        <th>Timestamp</th>
        <th>Residence Time</th>
    </tr></thead><tbody>';

    foreach ($devices as $device) {
        $battery = (int)($device['battery'] ?? 0);
        $match = true;

        if (!empty($filters['filter_device_id']) && stripos($device['device_id'], $filters['filter_device_id']) === false) {
            $match = false;
        }

        if (!empty($filters['filter_battery'])) {
            if ($filters['filter_battery'] === 'low' && $battery > 20) $match = false;
            elseif ($filters['filter_battery'] === 'medium' && ($battery <= 20 || $battery > 60)) $match = false;
            elseif ($filters['filter_battery'] === 'high' && $battery <= 60) $match = false;
        }

        if ($match) {
            echo '<tr>';
            echo '<td>' . esc_html($device['device_id'] ?? '-') . '</td>';
            echo '<td>' . esc_html($device['latitude'] ?? '-') . '</td>';
            echo '<td>' . esc_html($device['longitude'] ?? '-') . '</td>';
            echo '<td>' . esc_html($battery) . '%</td>';
            echo '<td>' . esc_html($device['timestamp'] ?? '-') . '</td>';
            echo '<td>' . esc_html($device['residence_time'] ?? '0') . '</td>';
            echo '</tr>';
        }
    }

    echo '</tbody></table>';
}

add_action('wp_ajax_frendy_filter_gps_devices', function() {
    $response = wp_remote_get("http://35.183.12.133:5000/api/dashboard/gps-latest");
    $gpsData = is_array($response) && !is_wp_error($response)
        ? json_decode(wp_remote_retrieve_body($response), true)
        : ['data' => []];

    $devices = $gpsData['data'] ?? [];
    frendy_render_filtered_gps_devices($devices, $_POST);
    wp_die();
});
