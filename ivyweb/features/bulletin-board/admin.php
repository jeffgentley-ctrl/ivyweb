<?php
/**
 * Bulletin Board — Admin Pages
 * Registers the admin menu items for category management and flagged posts.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('admin_menu', function() {
    // Nested under Employee Engagement (2026-09-22, Jeff's menu reorg) —
    // was its own top-level add_menu_page(). The Bulletin Posts CPT
    // (core/post-types.php) and Flagged Posts below still register against
    // 'ivy-bulletin-board' unchanged, so they no longer get their own
    // sidebar row — quick-link buttons were added to this page instead,
    // see ivy_bulletin_cats_page() below.
    add_submenu_page(
        'ivy-engagement-hub',
        'Ivy Bulletin Board',
        'Ivy Bulletin Board',
        'ivy_admin_access',
        'ivy-bulletin-board',
        'ivy_bulletin_cats_page'
    );

    add_submenu_page(
        'ivy-bulletin-board',
        'Bulletin Categories',
        'Categories',
        'ivy_admin_access',
        'ivy-bulletin-cats',
        'ivy_bulletin_cats_page'
    );
    add_submenu_page(
        'ivy-bulletin-board',
        'Flagged Posts',
        'Flagged Posts',
        'ivy_admin_access',
        'ivy-bulletin-flagged',
        'ivy_bulletin_flagged_page'
    );
}, 20);

function ivy_bulletin_cats_page() {
    if (isset($_POST['ivy_bcat_nonce']) && wp_verify_nonce($_POST['ivy_bcat_nonce'], 'ivy_bcat_save')) {
        $raw  = sanitize_textarea_field($_POST['ivy_bcats'] ?? '');
        $cats = array_values(array_unique(array_filter(array_map('trim', explode("\n", $raw)))));
        update_option('ivy_bulletin_categories', $cats);
        echo '<div class="notice notice-success"><p>Categories saved.</p></div>';
    }
    $cats = (array) get_option('ivy_bulletin_categories', ['Events', 'Borrowing & Lending', 'Recommendations', 'For Sale', 'General']);
    ?>
    <div class="wrap">
        <h1>Bulletin Board Categories</h1>
        <p style="margin-bottom:16px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ivy-bulletin-flagged' ) ); ?>" class="button">Flagged Posts</a>
            <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=bulletin_post' ) ); ?>" class="button">All Bulletin Posts</a>
        </p>
        <p>One category per line. Changes take effect immediately on the frontend.</p>
        <form method="post">
            <?php wp_nonce_field('ivy_bcat_save', 'ivy_bcat_nonce'); ?>
            <textarea name="ivy_bcats" rows="12" style="width:400px;font-family:monospace;"><?php echo esc_textarea(implode("\n", $cats)); ?></textarea>
            <br><br>
            <input type="submit" class="button button-primary" value="Save Categories">
        </form>
    </div>
    <?php
}

function ivy_bulletin_flagged_page() {
    // Allow unflag action
    if (isset($_GET['unflag']) && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'ivy_unflag_' . $_GET['unflag'])) {
        delete_post_meta((int)$_GET['unflag'], '_bulletin_flagged');
        delete_post_meta((int)$_GET['unflag'], '_bulletin_flag_count');
        echo '<div class="notice notice-success"><p>Post unflagged.</p></div>';
    }
    if (isset($_GET['delete_post']) && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'ivy_delete_' . $_GET['delete_post'])) {
        wp_delete_post((int)$_GET['delete_post'], true);
        echo '<div class="notice notice-success"><p>Post deleted.</p></div>';
    }

    $flagged = get_posts([
        'post_type'      => 'bulletin_post',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'meta_key'       => '_bulletin_flagged',
        'meta_value'     => '1',
    ]);
    ?>
    <div class="wrap">
        <h1>Flagged Bulletin Posts</h1>
        <?php if (empty($flagged)): ?>
            <p>No flagged posts.</p>
        <?php else: ?>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>Post</th><th>Author</th><th>Flags</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($flagged as $p):
                $count  = (int) get_post_meta($p->ID, '_bulletin_flag_count', true);
                $author = get_userdata($p->post_author);
            ?>
            <tr>
                <td><?php echo esc_html($p->post_title); ?><br><small style="color:#999"><?php echo esc_html(wp_trim_words($p->post_content, 15)); ?></small></td>
                <td><?php echo esc_html($author ? $author->display_name : '—'); ?></td>
                <td><?php echo $count; ?></td>
                <td>
                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=ivy-bulletin-flagged&unflag=' . $p->ID), 'ivy_unflag_' . $p->ID); ?>" class="button button-small">Unflag</a>
                    &nbsp;
                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=ivy-bulletin-flagged&delete_post=' . $p->ID), 'ivy_delete_' . $p->ID); ?>" class="button button-small" style="color:#d63638" onclick="return confirm('Delete this post?')">Delete</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}

