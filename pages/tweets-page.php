<?php
function frendy_tweets_page_callback() {
    $database = get_firebase_database();
    $tweets = $database->getReference('tweet')->getValue() ?? [];

    echo '<div class="wrap"><h1>All Tweets</h1><br/><br/>';

    // Filter form
    echo '<form id="tweetFilterForm" style="margin-bottom: 20px;">';
    echo 'User Name: <input type="text" name="filter_name" /> ';
    echo 'Description: <input type="text" name="filter_description" /> ';
    echo 'Flagged: <select name="filter_flagged">
            <option value="">All</option>
            <option value="1">Flagged</option>
            <option value="0">Not Flagged</option>
        </select> ';
    echo ' <input type="submit" class="button" value="Filter" />';
    echo '</form>';

    echo '<div id="tweetResults">';
    frendy_render_filtered_tweets($tweets);
    echo '</div>';

    echo '<script>
    jQuery(document).ready(function($) {
        $("#tweetFilterForm").on("submit", function(e) {
            e.preventDefault();
            $.post(ajaxurl, $(this).serialize() + "&action=frendy_filter_tweets", function(response) {
                $("#tweetResults").html(response);
            });
        });
    });
    </script>';

    echo '</div>';
}

function frendy_render_filtered_tweets($tweets, $filters = []) {
    $filteredTweets = array_filter($tweets, function ($tweet) use ($filters) {
        if (!empty($filters['filter_name']) && stripos($tweet['user']['displayName'] ?? '', $filters['filter_name']) === false) return false;
        if (!empty($filters['filter_description']) && stripos($tweet['description'] ?? '', $filters['filter_description']) === false) return false;
        if (isset($filters['filter_flagged']) && $filters['filter_flagged'] !== '' && (int)($tweet['flagged'] ?? 0) != (int)$filters['filter_flagged']) return false;
        return true;
    });

    echo '<table class="widefat">';
    echo '<thead><tr>
        <th>Tweet ID</th>
        <th>User ID</th>
        <th>Display Name</th>
        <th>Username</th>
        <th>Profile Pic</th>
        <th>Description</th>
        <th>Image</th>
        <th>Created At</th>
        <th>Likes</th>
        <th>Retweets</th>
        <th>Comments</th>
        <th>Flagged</th>
    </tr></thead><tbody>';

   foreach ($filteredTweets as $id => $t) {
    $likeCount = isset($t['likeList']) && is_array($t['likeList']) ? count($t['likeList']) : 0;

    echo '<tr>';
    echo '<td>' . esc_html($id) . '</td>';
    echo '<td>' . esc_html($t['user']['userId'] ?? '') . '</td>';
    echo '<td>' . esc_html($t['user']['displayName'] ?? '') . '</td>';
    echo '<td>' . esc_html($t['user']['userName'] ?? '') . '</td>';
    echo '<td><img src="' . esc_url($t['user']['profilePic'] ?? '') . '" width="40" height="40" style="border-radius:50%;"></td>';
    echo '<td>' . esc_html($t['description'] ?? '') . '</td>';
    echo '<td>';
    if (!empty($t['imagePath'])) {
        echo '<img src="' . esc_url($t['imagePath']) . '" width="60">';
    }
    echo '</td>';
    echo '<td>' . esc_html($t['createdAt'] ?? '') . '</td>';
    echo '<td>' . esc_html($likeCount) . '</td>';
    echo '<td>' . esc_html($t['retweetCount'] ?? 0) . '</td>';
    echo '<td>' . esc_html($t['commentCount'] ?? 0) . '</td>';
    echo '<td>' . (!empty($t['flagged']) ? '🚩 Yes' : '✅ No') . '</td>';
    echo '</tr>';
}


    echo '</tbody></table>';
}
