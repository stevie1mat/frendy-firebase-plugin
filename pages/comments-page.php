<?php
function frendy_comments_page_callback() {
    echo '<div class="wrap"><h1>All Comments</h1><br/><br/>';

    // Filter form
    echo '<form id="commentFilterForm" style="margin-bottom: 20px;">';
    echo 'Flagged: 
        <select name="flag_filter">
            <option value="">All</option>
            <option value="1">Only Flagged</option>
            <option value="0">Only Not Flagged</option>
        </select> ';
    echo '<input type="submit" class="button" value="Apply Filter" />';
    echo '</form>';

    echo '<div id="commentTableWrapper">';
    echo '<p>Loading comments...</p>'; // Initial loader
    echo '</div>';

    echo '<script>
    jQuery(document).ready(function($) {
        function loadComments(page = 1, flagFilter = "") {
            $.post(ajaxurl, {
                action: "frendy_load_comments_page",
                page: page,
                flag_filter: flagFilter
            }, function(response) {
                $("#commentTableWrapper").html(response);
            });
        }

        loadComments();

        $("#commentFilterForm").on("submit", function(e) {
            e.preventDefault();
            const flagFilter = $("select[name=\'flag_filter\']").val();
            loadComments(1, flagFilter);
        });

        $(document).on("click", ".frendy-load-more-comments", function(e) {
            e.preventDefault();
            var nextPage = parseInt($(this).data("next-page"));
            var flagFilter = $("select[name=\'flag_filter\']").val();
            loadComments(nextPage, flagFilter);
        });

        $(document).on("click", ".flag-comment", function(e) {
            e.preventDefault();
            var $btn = $(this);
            var tweetId = $btn.data("tweet-id");
            var commentId = $btn.data("comment-id");

            if (!tweetId || !commentId) return;

            $.post(ajaxurl, {
                action: "frendy_flag_comment",
                tweet_id: tweetId,
                comment_id: commentId
            }, function(response) {
                if (response.success) {
                    $btn.text(response.data.label).css({ color: response.data.color, fontWeight: "bold" });
                } else {
                    alert("Failed to toggle flag status.");
                }
            });
        });
    });
    </script>';
    echo '</div>';
}


function frendy_render_comments_paginated($commentsData, $page = 1, $perPage = 5, $flagFilter = null) {
    $flatComments = [];
    foreach ($commentsData as $tweetId => $group) {
        foreach ($group as $commentId => $comment) {
            // Apply filter here
            if ($flagFilter === '1' && empty($comment['flagged'])) continue; // only flagged
            if ($flagFilter === '0' && !empty($comment['flagged'])) continue; // only not flagged

            $flatComments[] = ['tweetId' => $tweetId, 'commentId' => $commentId, 'data' => $comment];
        }
    }

    $total = count($flatComments);
    $totalPages = ceil($total / $perPage);
    $start = ($page - 1) * $perPage;
    $pagedComments = array_slice($flatComments, $start, $perPage);

    // Blacklist
    $blacklistPath = plugin_dir_path(__FILE__) . 'comment_blacklist.txt';
    $blacklist = file_exists($blacklistPath) ? file($blacklistPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $blacklist = array_map('strtolower', $blacklist);
    

    echo '<table class="widefat"><thead><tr>
        <th>Tweet ID</th>
        <th>Comment ID</th>
        <th>User</th>
        <th>Comment</th>
        <th>Timestamp</th>
        <th>Replies</th>
        <th>Flag</th>
        <th>Suggestion</th>
    </tr></thead><tbody>';

    foreach ($pagedComments as $item) {
        $comment = $item['data'];
        $text = strtolower($comment['text'] ?? '');
        $containsBlacklistedWord = false;
        foreach ($blacklist as $badWord) {
            if (strpos($text, $badWord) !== false) {
                $containsBlacklistedWord = true;
                break;
            }
        }

        echo '<tr>';
        echo '<td>' . esc_html($item['tweetId']) . '</td>';
        echo '<td>' . esc_html($item['commentId']) . '</td>';
        echo '<td><img src="' . esc_url($comment['profilePic'] ?? '') . '" width="30" height="30" style="border-radius:50%;vertical-align:middle;margin-right:6px;">' . esc_html($comment['displayName'] ?? '') . '</td>';
        echo '<td>' . esc_html($comment['text'] ?? '') . '</td>';
        echo '<td>' . (!empty($comment['timestamp']) ? date('Y-m-d H:i:s', $comment['timestamp'] / 1000) : '-') . '</td>';

        if (!empty($comment['replies'])) {
            echo '<td><ul>';
            foreach ($comment['replies'] as $r) {
                echo '<li>';
                echo '<img src="' . esc_url($r['profilePic'] ?? '') . '" width="25" height="25" style="border-radius:50%;margin-right:6px;">';
                echo '<strong>' . esc_html($r['displayName'] ?? '') . '</strong>: ';
                echo esc_html($r['text'] ?? '') . '<br><small>' . (!empty($r['timestamp']) ? date('Y-m-d H:i:s', $r['timestamp'] / 1000) : '-') . '</small>';
                echo '</li>';
            }
            echo '</ul></td>';
        } else {
            echo '<td><em>No replies</em></td>';
        }

        $flagged = !empty($comment['flagged']);
        $flagLabel = $flagged ? '🚩 Unflag' : '🚩 Flag';
        $buttonStyle = $flagged ? 'style="color:red;font-weight:bold;"' : '';
        echo '<td><a href="#" class="flag-comment" data-tweet-id="' . esc_attr($item['tweetId']) . '" data-comment-id="' . esc_attr($item['commentId']) . '" ' . $buttonStyle . '>' . $flagLabel . '</a></td>';

        echo '<td>' . ($containsBlacklistedWord ? '<strong style="color:red;">🚨 Contains abusive content</strong>' : '-') . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';

    

    if ($page < $totalPages) {
        echo '<p style="text-align:center; margin-top:20px;">
            <a href="#" class="button frendy-load-more-comments" data-next-page="' . ($page + 1) . '">See More Comments</a>
        </p>';
    }

     echo '<div class="wrap"><h1>Flagged Comments</h1><br/><br/>';

    $database = get_firebase_database();
    $flaggedComments = $database->getReference('flagged_comments')->getValue() ?? [];
   $flags = $database->getReference("flagged_comments/{$item['tweetId']}/{$item['commentId']}")->getValue() ?? [];
$flagCount = count($flags);

foreach ($allFlags as $flagKey => $flagEntry) {
    if (($flagEntry['commentText'] ?? '') === ($comment['commentText'] ?? '')) {
        $flagCount++;
    }
}
 $flagLabel = $flagged ? '🚩 Unflag' : '🚩 Flag';
        $buttonStyle = $flagged ? 'style="color:red;font-weight:bold;"' : '';
       

    echo '<table class="widefat"><thead><tr>
        <th>Tweet ID</th>
        <th>Comment ID</th>
        <th>User</th>
        <th>Comment</th>
        <th>Flagged Count</th>
        <th>Timestamp</th>
          <th>Actions</th>
    </tr></thead><tbody>';

    foreach ($flaggedComments as $tweetId => $comments) {
        foreach ($comments as $commentId => $comment) {
            echo '<tr>';
            echo '<td>' . esc_html($tweetId) . '</td>';
            echo '<td>' . esc_html($commentId) . '</td>';
            echo '<td>' . esc_html($comment['displayName'] ?? '') . '</td>';
            echo '<td>' . esc_html($comment['commentText'] ?? '') . '</td>';
           echo '<td>' . 1 . '</td>';


            echo '<td>' . (!empty($comment['timestamp']) ? esc_html($comment['timestamp']) : '-') . '</td>';
             echo '<td><a href="#" class="flag-comment" data-tweet-id="' . esc_attr($item['tweetId']) . '" data-comment-id="' . esc_attr($item['commentId']) . '" ' . $buttonStyle . '>' . $flagLabel . '</a></td>';
            echo '</tr>';
        }
    }

    echo '</tbody></table>';
    echo '</div>';
}


add_action('wp_ajax_frendy_load_comments_page', function () {
    $database = get_firebase_database();
    $commentsData = $database->getReference('comments')->getValue() ?? [];
    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
    $flagFilter = $_POST['flag_filter'] ?? null;
    frendy_render_comments_paginated($commentsData, $page, 5, $flagFilter);
    wp_die();
});


add_action('wp_ajax_frendy_flag_comment', function () {
    $tweetId = sanitize_text_field($_POST['tweet_id'] ?? '');
    $commentId = sanitize_text_field($_POST['comment_id'] ?? '');

    if (!$tweetId || !$commentId) {
        wp_send_json_error('Missing data');
    }

    try {
        $database = get_firebase_database();
        $ref = "comments/$tweetId/$commentId/flagged";
        $current = $database->getReference($ref)->getValue();
        $new = !$current;
        $database->getReference($ref)->set($new);

        $label = $new ? '🚩 Unflag' : '🚩 Flag';
        $color = $new ? 'red' : '';

        wp_send_json_success(['label' => $label, 'color' => $color]);
    } catch (Exception $e) {
        wp_send_json_error($e->getMessage());
    }
});
