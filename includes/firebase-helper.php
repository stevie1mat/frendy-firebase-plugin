<?php

use Kreait\Firebase\Factory;

function get_firebase_database() {
    $serviceAccountPath = plugin_dir_path(__DIR__) . 'firebase_credentials.json';

    $factory = (new Factory)
        ->withServiceAccount($serviceAccountPath)
        ->withDatabaseUri('https://frendy-app-default-rtdb.firebaseio.com');

    return $factory->createDatabase();
}

function render_firebase_page() {
    try {
        $database = get_firebase_database();

        // Fetch all data
        $tweets = $database->getReference('tweet')->getValue();
        $comments = $database->getReference('comments')->getValue();
        $profiles = $database->getReference('profile')->getValue();
        $isOnline = $database->getReference('isOnline')->getValue();

        echo '<div class="wrap"><h1>Frendy Firebase Dashboard</h1>';

        // Tweets Table
        echo '<h2>Tweets</h2>';
        echo '<table class="widefat"><thead><tr><th>ID</th><th>Description</th><th>User</th></tr></thead><tbody>';
        foreach ((array)$tweets as $id => $t) {
            echo '<tr>';
            echo '<td>' . esc_html($id) . '</td>';
            echo '<td>' . esc_html($t['description'] ?? '') . '</td>';
            echo '<td>' . esc_html($t['user']['userId'] ?? '') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        // Comments Table
       // Comments Table
echo '<h2>Comments</h2>';
echo '<table class="widefat"><thead><tr><th>Comment ID</th><th>User ID</th><th>Display Name</th><th>Text</th><th>Profile Pic</th><th>Timestamp</th></tr></thead><tbody>';

foreach ((array)$comments as $threadId => $threadComments) {
    foreach ((array)$threadComments as $commentId => $comment) {
        echo '<tr>';
        echo '<td>' . esc_html($commentId) . '</td>';
        echo '<td>' . esc_html($comment['userId'] ?? '') . '</td>';
        echo '<td>' . esc_html($comment['displayName'] ?? '') . '</td>';
        echo '<td>' . esc_html($comment['text'] ?? '') . '</td>';
        echo '<td><img src="' . esc_url($comment['profilePic'] ?? '') . '" width="40" height="40" style="border-radius:50%;"></td>';
        echo '<td>' . esc_html(date('Y-m-d H:i:s', (int)($comment['timestamp'] ?? 0) / 1000)) . '</td>';
        echo '</tr>';
    }
}

echo '</tbody></table>';


        // Profiles Table
        echo '<h2>Profiles</h2>';
        echo '<table class="widefat"><thead><tr><th>User ID</th><th>Name</th><th>Bio</th></tr></thead><tbody>';
        foreach ((array)$profiles as $userId => $p) {
            echo '<tr>';
            echo '<td>' . esc_html($userId) . '</td>';
            echo '<td>' . esc_html($p['name'] ?? '') . '</td>';
            echo '<td>' . esc_html($p['bio'] ?? '') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        // Online Status Table
        echo '<h2>Online Status</h2>';
        echo '<table class="widefat"><thead><tr><th>User ID</th><th>Status</th></tr></thead><tbody>';
        foreach ((array)$isOnline as $userId => $status) {
            echo '<tr>';
            echo '<td>' . esc_html($userId) . '</td>';
            echo '<td>' . ($status ? '🟢 Online' : '⚪ Offline') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        echo '</div>';

    } catch (Exception $e) {
        echo '<div class="notice notice-error"><p>Error: ' . esc_html($e->getMessage()) . '</p></div>';
    }
}
