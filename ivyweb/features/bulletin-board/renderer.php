<?php
/**
 * Bulletin Board — Renderer
 * ivy_bulletin_render_comment() and ivy_bulletin_render_post()
 * Called by the shortcode and AJAX handlers.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_bulletin_render_comment($comment, $depth = 0) {
    if (!$comment) return '';
    $user    = get_userdata($comment->user_id);
    $avatar  = get_avatar_url($comment->user_id, ['size' => 32]);
    $time    = human_time_diff(strtotime($comment->comment_date), current_time('timestamp')) . ' ago';
    $content = esc_html($comment->comment_content);
    $indent  = $depth > 0 ? 'margin-left:' . min($depth * 24, 72) . 'px;' : '';
    $cid     = (int) $comment->comment_ID;
    $post_id = (int) $comment->comment_post_ID;

    // Get children
    $children = get_comments(['parent' => $cid, 'post_id' => $post_id, 'status' => 'approve', 'order' => 'ASC']);
    $children_html = '';
    foreach ($children as $child) {
        $children_html .= ivy_bulletin_render_comment($child, $depth + 1);
    }

    return '
    <div class="ibb-comment" id="ibb-comment-' . $cid . '" style="' . $indent . '">
        <div class="ibb-comment-inner">
            <img src="' . esc_url($avatar) . '" class="ibb-avatar" width="32" height="32" alt="">
            <div class="ibb-comment-body">
                <div class="ibb-comment-meta">
                    <span class="ibb-comment-author">' . esc_html($comment->comment_author) . '</span>
                    <span class="ibb-comment-time">' . $time . '</span>
                </div>
                <div class="ibb-comment-content">' . nl2br($content) . '</div>
                <button class="ibb-reply-btn" data-post="' . $post_id . '" data-parent="' . $cid . '" data-author="' . esc_attr($comment->comment_author) . '">↩ Reply</button>
            </div>
        </div>
    </div>
    ' . $children_html;
}

function ivy_bulletin_render_post($post_id) {
    $post     = get_post($post_id);
    if (!$post) return '';
    $author   = get_userdata($post->post_author);
    $avatar   = get_avatar_url($post->post_author, ['size' => 40]);
    $category = get_post_meta($post_id, '_bulletin_category', true);
    $status   = get_post_meta($post_id, '_bulletin_status', true) ?: 'open';
    $img_id   = get_post_meta($post_id, '_bulletin_image', true);
    $flagged  = get_post_meta($post_id, '_bulletin_flagged', true);
    $flag_ct  = (int) get_post_meta($post_id, '_bulletin_flag_count', true);
    $time     = human_time_diff(strtotime($post->post_date), current_time('timestamp')) . ' ago';
    $uid      = get_current_user_id();
    $is_author = $author && (int)$post->post_author === $uid;
    $is_admin  = current_user_can('manage_options');
    $flagged_by = (array) get_post_meta($post_id, '_bulletin_flagged_by', true);
    $already_flagged = in_array($uid, $flagged_by);

    $closed_class = $status === 'closed' ? ' ibb-post--closed' : '';

    $img_html = '';
    if ($img_id) {
        $img_url = wp_get_attachment_image_url($img_id, 'large');
        if ($img_url) {
            $img_html = '<div class="ibb-post-image"><img src="' . esc_url($img_url) . '" alt="" loading="lazy" onclick="ibbOpenImage(\'' . esc_js($img_url) . '\')"></div>';
        }
    }

    // Get top-level comments
    $comments = get_comments(['post_id' => $post_id, 'parent' => 0, 'status' => 'approve', 'order' => 'ASC']);
    $comments_html = '';
    foreach ($comments as $c) {
        $comments_html .= ivy_bulletin_render_comment($c, 0);
    }

    $toggle_label = $status === 'closed' ? 'Reopen' : 'Mark Resolved';
    $toggle_icon  = $status === 'closed' ? '🔓' : '✓';

    $actions = '';
    if ($is_author || $is_admin) {
        $actions .= '<button class="ibb-action-btn ibb-toggle-btn" data-id="' . $post_id . '">' . $toggle_icon . ' ' . $toggle_label . '</button>';
        $actions .= '<button class="ibb-action-btn ibb-delete-btn" data-id="' . $post_id . '">🗑 Delete</button>';
    }
    if (!$is_author) {
        $flag_label = $already_flagged ? 'Flagged' : '🚩 Flag';
        $flag_disabled = $already_flagged ? ' disabled' : '';
        $actions .= '<button class="ibb-action-btn ibb-flag-btn" data-id="' . $post_id . '"' . $flag_disabled . '>' . $flag_label . ($flag_ct ? ' (' . $flag_ct . ')' : '') . '</button>';
    }

    return '
    <div class="ibb-post' . $closed_class . '" id="ibb-post-' . $post_id . '" data-id="' . $post_id . '">
        <div class="ibb-post-header">
            <img src="' . esc_url($avatar) . '" class="ibb-avatar ibb-avatar--lg" width="40" height="40" alt="">
            <div class="ibb-post-meta">
                <div class="ibb-post-author">' . esc_html($author ? $author->display_name : 'Unknown') . '</div>
                <div class="ibb-post-time">' . $time . ' &middot; <span class="ibb-cat-badge">' . esc_html($category) . '</span></div>
            </div>
            ' . ($status === 'closed' ? '<span class="ibb-closed-badge">Resolved</span>' : '') . '
        </div>
        <h3 class="ibb-post-title">' . esc_html($post->post_title) . '</h3>
        <div class="ibb-post-content">' . nl2br(esc_html($post->post_content)) . '</div>
        ' . $img_html . '
        <div class="ibb-post-actions">' . $actions . '</div>
        <div class="ibb-comments-wrap">
            <div class="ibb-comments" id="ibb-comments-' . $post_id . '">' . $comments_html . '</div>
            ' . ($status !== 'closed' ? '
            <div class="ibb-reply-form" id="ibb-reply-form-' . $post_id . '">
                <div class="ibb-reply-to" id="ibb-reply-to-' . $post_id . '" style="display:none;"></div>
                <textarea class="ibb-reply-input" id="ibb-reply-input-' . $post_id . '" placeholder="Write a reply…" rows="2"></textarea>
                <div class="ibb-reply-actions">
                    <button class="ibb-submit-reply-btn" data-post="' . $post_id . '">Post Reply</button>
                    <button class="ibb-cancel-reply-btn" data-post="' . $post_id . '" style="display:none;">Cancel</button>
                </div>
            </div>' : '') . '
        </div>
    </div>';
}
