<?php
/*
Plugin Name: Force Author Pending
Description: Forces authors to submit posts for review, shows correct notice, and removes stale edit locks.
Version: 1.0
Author: Zubair Ibn Zamir
*/

// 1️⃣ Prevent Authors from Publishing (only allow Submit for Review)
add_action('init', function() {
    $role = get_role('author');
    if ($role) {
        $role->remove_cap('publish_posts');
        $role->add_cap('edit_posts');
        $role->add_cap('delete_posts');
        $role->add_cap('edit_published_posts');
        $role->add_cap('upload_files');
    }
});

// 2️⃣ When author saves a draft → make it Pending
add_filter('wp_insert_post_data', function($data, $postarr) {
    if (current_user_can('author') && $data['post_status'] === 'draft') {
        $data['post_status'] = 'pending';
    }
    return $data;
}, 10, 2);

// 2️⃣ (continued) Change "Draft saved" → "Post submitted for review"
add_action('admin_print_footer_scripts', function() {
    if (!current_user_can('author')) return;
    ?>
    <script>
    (function() {
        const observer = new MutationObserver(() => {
            document.querySelectorAll('.components-snackbar__content').forEach(el => {
                if (el.textContent.includes('Draft saved')) {
                    el.textContent = 'Post submitted for review.';
                }
            });
        });
        observer.observe(document.body, { childList: true, subtree: true });
    })();
    </script>
    <?php
// 3️⃣ Remove "is currently editing" lock after submit// 
add_action('transition_post_status', function($new_status, $old_status, $post) {
    if ($new_status === 'pending') {
        // Immediately clear any lock when moved to pending
        delete_post_meta($post->ID, '_edit_lock');
        delete_post_meta($post->ID, '_edit_last');

        // Run again after a short delay (covers async saves)
        wp_schedule_single_event(time() + 5, 'clear_edit_lock_event_retry', [$post->ID]);
    }
}, 10, 3);

add_action('clear_edit_lock_event_retry', function($post_id) {
    delete_post_meta($post_id, '_edit_lock');
    delete_post_meta($post_id, '_edit_last');
});

// 4️⃣ After post is published, author can view but not edit/delete
add_filter('map_meta_cap', function($caps, $cap, $user_id, $args) {
    if (in_array($cap, ['edit_post', 'delete_post']) && !empty($args[0])) {
        $post = get_post($args[0]);
        if ($post && $post->post_status === 'publish' && (int) $post->post_author === (int) $user_id) {
            // Block authors from editing/deleting their own published posts
            $caps[] = 'do_not_allow';
        }
    }
    return $caps;
}, 10, 4);


