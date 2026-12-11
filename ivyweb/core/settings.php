<?php
/**
 * Settings Page & Hub Controllers
 * Version: 13.5 - Renamed to Department Pages and Department Page Groups
 */

if (!defined('ABSPATH')) exit;

/**
 * 1. THE THEME KILL SWITCH
 */
add_action('init', function() {
    remove_action('customize_register', 'ivy_dashboard_theme_customizer');
}, 1);

/**
 * 2. ADMIN MENU STRUCTURE
 * Renames Pages -> Department Pages
 * Positions IvyWeb Settings Hub at 21 (Below Department Pages)
 */
add_action('admin_menu', function() {
    global $menu;

    // A. Rename default "Pages" to "Department Pages"
    foreach ($menu as $key => $item) {
        if ($item[2] === 'edit.php?post_type=page') {
            $menu[$key][0] = 'Department Pages';
            break;
        }
    }

    // B. Register IvyWeb Settings at Position 25 — default landing page is
    // now Dashboard Builder (2026-09-22: Import from Media Library moved
    // out to the new Company Documents hub under Office, along with the
    // rest of that feature's admin pages — see
    // features/company-documents/hub.php). Calendar Feeds and BambooHR Sync
    // moved OUT to WordPress's built-in Tools menu, next to Fix Doc Links.
    // The many other features that hang submenus off 'ivyweb-settings'
    // (Site Feedback, Nerdle, Wordle, etc.) are untouched — only this
    // menu's own default page changed.
    add_menu_page(
        'IvyWeb Settings', 
        'IvyWeb Settings', 
        'manage_options', 
        'ivyweb-settings', 
        'ivy_render_dashboard_builder', 
        'dashicons-admin-generic', 
        25 
    );
    // Actual "Dashboard Builder" submenu registration (overriding this
    // default row with a proper label) lives in
    // features/dashboard/shortcodes/dashboard-editor.php.

    // C/D. Calendar Feeds + BambooHR Sync now live under Tools, registered
    // in the block below (still call the same unchanged render functions —
    // only their menu location moved, not their settings-API wiring).
    add_submenu_page(
        'tools.php',
        'Calendar Feeds',
        'Calendar Feeds',
        'manage_options',
        'ivy-calendar-feeds',
        'ivy_render_calendar_feeds_page'
    );
    add_submenu_page(
        'tools.php',
        'BambooHR Sync',
        'BambooHR Sync',
        'manage_options',
        'ivyweb-bamboo-sync',
        'ivy_render_bamboo_sync_page'
    );

    // E. Register the "Office" top-level hub
    add_menu_page(
        'Office',
        'Office',
        'manage_options',
        'ivyweb-office',
        'ivy_render_office_landing_page',
        'dashicons-store',
        22
    );
}, 11);

/**
 * 2b. ADMIN MENU ORDER — divider lines
 * Group 1 (21 divider / 22-25): Office, Hauler Spotlight, Manager Notes, IvyWeb Settings
 * Group 2 (26 divider / 27-30): Employee Engagement, Ivy Fools, Get Involved, Ivy Bulletin Board
 *   (Employee Engagement took over slot 27 when Leaf Board stopped being a
 *   top-level menu — see features/fools/admin/menus.php)
 * Positions 21 and 26 are otherwise unused custom slots, so it's safe to
 * write directly into $menu here rather than fighting add_menu_page for a
 * "blank" entry (WordPress has no add_menu_page-level separator API).
 */
add_action('admin_menu', function() {
    global $menu;

    // Guard against clobbering a real menu item. If another plugin (or a
    // WordPress core menu, e.g. Comments defaults to 25) has ever claimed
    // position 21 or 26, blindly overwriting $menu[21]/$menu[26] here would
    // silently delete that entire top-level menu — which orphans any of its
    // registered submenus (they'd still exist in $submenu, just pointing at
    // a parent that no longer exists in $menu), producing broken/malformed
    // links for those submenus. Instead, only place the separator on a
    // genuinely free slot, walking outward from the intended position.
    $ivyweb_claim_separator_slot = function( $preferred ) use ( &$menu ) {
        if ( ! isset( $menu[ $preferred ] ) ) {
            return $preferred;
        }
        for ( $offset = 1; $offset < 5; $offset++ ) {
            foreach ( [ $preferred - $offset, $preferred + $offset ] as $candidate ) {
                if ( $candidate > 0 && ! isset( $menu[ $candidate ] ) ) {
                    return $candidate;
                }
            }
        }
        // Fall back to a high, essentially-never-used position rather than
        // ever overwriting an existing menu item.
        return $preferred + 1000;
    };

    $slot_1 = $ivyweb_claim_separator_slot( 21 );
    $menu[ $slot_1 ] = [ '', 'read', 'separator-ivyweb-1', '', 'wp-menu-separator' ];

    $slot_2 = $ivyweb_claim_separator_slot( 26 );
    $menu[ $slot_2 ] = [ '', 'read', 'separator-ivyweb-2', '', 'wp-menu-separator' ];
}, 999);

/**
 * 3. RENDER FUNCTIONS
 */
function ivy_render_calendar_feeds_page() {
    ?>
    <div class="wrap">
        <h1>Calendar Feeds Integration Hub</h1>
        <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; margin-top: 30px;">
            <h3>Connection Settings (API Config)</h3>
            <form method="post" action="options.php">
                <?php
                settings_fields('ivyweb-settings-group');
                do_settings_sections('ivyweb-settings');
                submit_button('Save API Settings');
                ?>
            </form>
        </div>
    </div>
    <?php
}

/**
 * 3b. OFFICE HUB LANDING PAGE
 * Simple directory of links — the actual settings screens live in their
 * own feature files and register themselves as submenus of 'ivyweb-office'.
 */
function ivy_render_office_landing_page() {
    // Every submenu registered under 'ivyweb-office' (features register
    // themselves here independently, so this list is hand-kept — when
    // adding a new submenu to this hub, add its card here too), grouped
    // for scannability. Fixed a stale slug along the way: Ivy Hauler Map
    // Settings pointed at 'customer-map', which was never a registered
    // page slug (the real one is 'ivy-hauler-map-settings-v2') — that
    // link was dead before this rewrite.
    $groups = [
        'Documents' => [
            [ 'label' => 'Company Documents',         'desc' => 'Documents & Forms, tagging, imports, and orphan/review reports — all in one hub.', 'page' => 'ivy-company-documents-hub' ],
        ],
        'Office Tools' => [
            [ 'label' => 'Employee Manual',           'desc' => 'Upload and manage the employee manual PDF.',              'page' => 'employee-manual-manager' ],
            [ 'label' => 'Sales Goal PDF',             'desc' => 'Upload and manage the current sales goal PDF.',           'page' => 'goals-pdf-manager' ],
            [ 'label' => 'Email Signature Generator',  'desc' => 'Configure the company email signature generator.',       'page' => 'ivy-signature-generator' ],
            [ 'label' => 'Ivy Hauler Map Settings',    'desc' => 'Configure the hauler map shown to customers.',            'page' => 'ivy-hauler-map-settings-v2' ],
            [ 'label' => 'Meeting Rooms',              'desc' => 'Manage meeting rooms and tablet displays.',               'page' => 'ivy-meeting-rooms' ],
            [ 'label' => 'Office Map',                 'desc' => 'Manage the office seating map.',                          'page' => 'omd-seat-editor' ],
        ],
        // 'Directories & Publishing' group removed 2026-09-22 — Managers
        // Directory and Newsletters both moved to the Manager Menu (see
        // core/post-types.php show_in_menu, dated the same day); these
        // links here had gone dead.
        'Sales' => [
            [ 'label' => 'TF Quotes',                  'desc' => 'Build Trash Flow quotes (Full Price or SaaS) and see saved quotes.', 'page' => 'tfqb-quotes' ],
            [ 'label' => 'Ready to send',              'desc' => 'Accepted quotes waiting for the admin team to send the agreement through BoldSign.', 'page' => 'admin.php?page=tfqb-quotes&tfqb_stage=accepted' ],
            [ 'label' => 'TF Proposal Package',        'desc' => 'Wording of the proposal pages customers get with every quote.', 'page' => 'tfqb-package' ],
            [ 'label' => 'Sales Summary',              'desc' => 'Font sizes for the Sales Summary report.', 'page' => 'ivy-sales-summary-settings' ],
        ],
        // 'Employee Photos' group removed 2026-09-22 — Pending Photos moved
        // to the Ivy Fools hub under Employee Engagement (it moderates the
        // Office Photo Gallery, which already lives there).
    ];
    ?>
    <div class="wrap">
        <h1>Office</h1>
        <p>Everyday office administration tools.</p>
        <?php foreach ( $groups as $group_label => $links ) : ?>
        <h2 style="margin-top:28px;font-size:14px;text-transform:uppercase;letter-spacing:.5px;color:#666;"><?php echo esc_html( $group_label ); ?></h2>
        <div style="display:flex;gap:16px;flex-wrap:wrap;margin-top:10px;">
            <?php foreach ( $links as $l ) : ?>
            <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:16px 20px;flex:1;min-width:220px;max-width:280px;">
                <div style="font-weight:600;margin-bottom:4px;"><?php echo esc_html( $l['label'] ); ?></div>
                <div style="color:#666;font-size:13px;margin-bottom:10px;min-height:34px;"><?php echo esc_html( $l['desc'] ); ?></div>
                <a class="button" href="<?php echo esc_url( admin_url( strpos( $l['page'], '.php' ) !== false ? $l['page'] : 'admin.php?page=' . $l['page'] ) ); ?>">Open &rarr;</a>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * 4. SETTINGS REGISTRATION (Admin)
 */
add_action('admin_init', function() {
    register_setting('ivyweb-settings-group', 'bamboohr_subdomain');
    register_setting('ivyweb-settings-group', 'bamboohr_late_early_feed'); 
    
    // BambooHR API key now lives in wp-config.php (IVY_BAMBOO_API_KEY).
    add_settings_section('ivy_bamboo_section', 'BambooHR', null, 'ivyweb-settings');

    add_settings_field('bamboohr_late_early_feed', 'In Late / Out Early Feed URL', function() {
        $val = get_option('bamboohr_late_early_feed');
        echo '<input type="text" name="bamboohr_late_early_feed" value="'.esc_url($val).'" class="large-text" placeholder="https://...">';
    }, 'ivyweb-settings', 'ivy_bamboo_section');

    // BambooHR Sync settings group (subdomain stored in ivy_bamboo_settings;
    // the API key is in wp-config.php as IVY_BAMBOO_API_KEY)
    register_setting('ivy_bamboo_sync_group', 'ivy_bamboo_settings', [
        'sanitize_callback' => function($input) {
            $existing = get_option('ivy_bamboo_settings', []);
            $out = is_array($existing) ? $existing : [];
            if (!empty($input['bamboo_subdomain'])) {
                $out['bamboo_subdomain'] = sanitize_text_field($input['bamboo_subdomain']);
            }
            return $out;
        }
    ]);

    // ---------------------------------------------------------------------------
    // Meeting Room Booking settings
    // ---------------------------------------------------------------------------
    register_setting( 'ivyweb-settings-group', 'mrb_restrict_editing', [
        'sanitize_callback' => function( $val ) {
            return ( $val === '1' ) ? '1' : '0';
        },
        'default' => '0',
    ] );

    add_settings_section(
        'ivy_mrb_section',
        'Meeting Room Booking',
        null,
        'ivyweb-settings'
    );

    add_settings_field(
        'mrb_restrict_editing',
        'Booking Edit Permissions',
        function() {
            $val = get_option( 'mrb_restrict_editing', '0' );
            ?>
            <label>
                <input type="checkbox" name="mrb_restrict_editing" value="1" <?php checked( $val, '1' ); ?>>
                Restrict editing and deleting bookings to the original booking owner
            </label>
            <p class="description">
                When <strong>unchecked</strong> (default): any logged-in staff member can edit or delete any booking.<br>
                When <strong>checked</strong>: only the person who created the booking can edit or delete it.<br>
                Administrators and editors can always edit any booking regardless of this setting.
            </p>
            <?php
        },
        'ivyweb-settings',
        'ivy_mrb_section'
    );
});

/**
 * 5. BAMBOOHR SYNC PAGE RENDER
 */
function ivy_render_bamboo_sync_page() {
    // Handle manual sync trigger
    if (isset($_GET['run_sync']) && $_GET['run_sync'] === '1' && check_admin_referer('ivy_run_sync')) {
        if (function_exists('ivy_sync_bamboohr_users')) {
            $started = time();
            ivy_sync_bamboohr_users();
            $st = function_exists('ivy_directory_get_status') ? ivy_directory_get_status() : null;
            if ($st && $st['last_success'] < $started && $st['last_error'] !== '') {
                echo '<div class="notice notice-error"><p><strong>Sync failed:</strong> ' . esc_html($st['last_error']) . ' The Employee Directory is still showing its saved copy.</p></div>';
            } else {
                echo '<div class="notice notice-success"><p><strong>Sync complete.</strong> BambooHR users and the Employee Directory have been updated.</p></div>';
            }
        }
    }

    // Save the directory alert email
    if (isset($_POST['ivy_directory_alert_email']) && check_admin_referer('ivy_directory_alert')) {
        $email = sanitize_email(wp_unslash($_POST['ivy_directory_alert_email']));
        if ($email === '' || is_email($email)) {
            update_option('ivy_directory_alert_email', $email);
            echo '<div class="notice notice-success"><p>Alert email saved.</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>That isn\'t a valid email address.</p></div>';
        }
    }

    // Handle dry run
    $dry_run_results = null;
    if (isset($_GET['dry_run']) && $_GET['dry_run'] === '1' && check_admin_referer('ivy_dry_run_sync')) {
        if (function_exists('ivy_sync_bamboohr_users_dry_run')) {
            $dry_run_results = ivy_sync_bamboohr_users_dry_run();
        }
    }

    ?>
    <div class="wrap">
        <h1>BambooHR User Sync</h1>

        <p style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;">
            <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'tools.php?page=ivyweb-bamboo-sync&run_sync=1' ), 'ivy_run_sync' ) ); ?>">Run sync now</a>
            <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'tools.php?page=ivyweb-bamboo-sync&dry_run=1' ), 'ivy_dry_run_sync' ) ); ?>">Dry run (preview user changes)</a>
        </p>
        <p class="description">Run sync now pulls the BambooHR directory, refreshes the Employee Directory copy, and creates/updates/removes WordPress users the same way the daily 6:00 AM run does. Dry run only shows what it would change.</p>

        <?php if ($dry_run_results !== null) : ?>
        <div style="background:#fff;padding:25px;border:1px solid #ccd0d4;border-radius:8px;margin-top:20px;">
            <h3 style="margin-top:0;">Dry Run Results</h3>

            <?php if (!empty($dry_run_results['error'])) : ?>
                <div class="notice notice-error"><p><?php echo esc_html($dry_run_results['error']); ?></p></div>
            <?php else : ?>

                <?php if (!empty($dry_run_results['create'])) : ?>
                <div style="margin-bottom:20px;">
                    <h4 style="color:#46b450;margin-bottom:8px;">&#10133; Would CREATE <?php echo count($dry_run_results['create']); ?> new WordPress user(s)</h4>
                    <table class="widefat striped" style="max-width:700px;">
                        <thead><tr><th>Name</th><th>BambooHR Email</th><th>Username (would be set to)</th></tr></thead>
                        <tbody>
                            <?php foreach ($dry_run_results['create'] as $r) : ?>
                            <tr>
                                <td><?php echo esc_html($r['name']); ?></td>
                                <td><?php echo esc_html($r['email']); ?></td>
                                <td><code><?php echo esc_html($r['username']); ?></code></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php if (!empty($dry_run_results['update'])) : ?>
                <div style="margin-bottom:20px;">
                    <h4 style="color:#0073aa;margin-bottom:8px;">&#8635; Would UPDATE <?php echo count($dry_run_results['update']); ?> existing user(s)</h4>
                    <table class="widefat striped" style="max-width:700px;">
                        <thead><tr><th>WordPress User</th><th>Matched By</th><th>BambooHR Name</th><th>BambooHR ID</th></tr></thead>
                        <tbody>
                            <?php foreach ($dry_run_results['update'] as $r) : ?>
                            <tr>
                                <td><?php echo esc_html($r['wp_user']); ?> <span style="color:#888;">(<?php echo esc_html($r['wp_email']); ?>)</span></td>
                                <td><span style="background:#e8f0fe;padding:2px 6px;border-radius:3px;font-size:11px;"><?php echo esc_html($r['match_method']); ?></span></td>
                                <td><?php echo esc_html($r['bamboo_name']); ?></td>
                                <td><?php echo esc_html($r['bamboo_id']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php if (!empty($dry_run_results['delete'])) : ?>
                <div style="margin-bottom:20px;">
                    <h4 style="color:#dc3232;margin-bottom:8px;">&#10005; Would DELETE <?php echo count($dry_run_results['delete']); ?> WordPress user(s) — not found in BambooHR</h4>
                    <table class="widefat striped" style="max-width:700px;">
                        <thead><tr><th>WordPress User</th><th>Email</th><th>BambooHR ID (stored)</th></tr></thead>
                        <tbody>
                            <?php foreach ($dry_run_results['delete'] as $r) : ?>
                            <tr style="background:#fef0f1;">
                                <td><?php echo esc_html($r['login']); ?></td>
                                <td><?php echo esc_html($r['email']); ?></td>
                                <td><?php echo esc_html($r['bamboohr_id']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p style="color:#dc3232;font-size:12px;margin-top:8px;">&#9888; Review this list carefully before running the live sync. Content from deleted users will be reassigned to the <code>ivycomputer</code> account.</p>
                </div>
                <?php endif; ?>

                <?php if (!empty($dry_run_results['skip'])) : ?>
                <div style="margin-bottom:20px;">
                    <h4 style="color:#888;margin-bottom:8px;">&#8212; Would SKIP <?php echo count($dry_run_results['skip']); ?> user(s)</h4>
                    <table class="widefat striped" style="max-width:700px;">
                        <thead><tr><th>WordPress User</th><th>Reason</th></tr></thead>
                        <tbody>
                            <?php foreach ($dry_run_results['skip'] as $r) : ?>
                            <tr>
                                <td><?php echo esc_html($r['login']); ?></td>
                                <td><?php echo esc_html($r['reason']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (function_exists('ivy_directory_get_status')) :
            $dir_status = ivy_directory_get_status();
            $dir_next   = wp_next_scheduled('ivy_bamboohr_cron_sync');
            $fmt        = 'D M j, g:i A';
        ?>
        <div style="background:#fff;padding:25px;border:1px solid #ccd0d4;border-radius:8px;margin-top:20px;">
            <h3 style="margin-top:0;">Employee Directory copy</h3>
            <table class="widefat striped" style="max-width:700px;">
                <tbody>
                    <tr><td style="width:200px;">Last successful sync</td><td><?php echo $dir_status['last_success'] ? esc_html(wp_date($fmt, $dir_status['last_success'])) . ' — ' . (int) $dir_status['count'] . ' employees' : 'Never'; ?></td></tr>
                    <tr><td>Last attempt</td><td><?php
                        if (!$dir_status['last_attempt']) {
                            echo 'Never';
                        } else {
                            echo esc_html(wp_date($fmt, $dir_status['last_attempt']));
                            if ($dir_status['last_error'] !== '') {
                                echo ' — <span style="color:#dc3232;">Failed: ' . esc_html($dir_status['last_error']) . '</span>';
                                if ($dir_status['retries'] > 0) echo ' (retry ' . (int) $dir_status['retries'] . ' of ' . IVY_DIRECTORY_MAX_RETRIES . ' scheduled)';
                            } else {
                                echo ' — <span style="color:#46b450;">OK</span>';
                            }
                        }
                    ?></td></tr>
                    <?php if ( ! empty( $dir_status['photos'] ) ) : ?>
                    <tr><td>Photos</td><td><?php echo (int) $dir_status['photos']['saved']; ?> saved<?php if ( ! empty( $dir_status['photos']['failed'] ) ) echo ' — <span style="color:#dc3232;">' . (int) $dir_status['photos']['failed'] . ' couldn\'t be downloaded</span>'; ?></td></tr>
                    <?php endif; ?>
                    <tr><td>Next scheduled run</td><td><?php echo $dir_next ? esc_html(wp_date($fmt, $dir_next)) : 'Not scheduled'; ?></td></tr>
                </tbody>
            </table>
            <form method="post" style="margin-top:15px;">
                <?php wp_nonce_field('ivy_directory_alert'); ?>
                <label for="ivy_directory_alert_email"><strong>Email me when the sync fails:</strong></label><br>
                <input type="email" id="ivy_directory_alert_email" name="ivy_directory_alert_email" class="regular-text"
                       value="<?php echo esc_attr(get_option('ivy_directory_alert_email', '')); ?>"
                       placeholder="<?php echo esc_attr(get_option('admin_email')); ?>">
                <?php submit_button('Save', 'secondary', 'submit', false); ?>
                <p class="description">Leave blank to use the site admin email (<?php echo esc_html(get_option('admin_email')); ?>). Sent once, after the 6:00 AM run and <?php echo IVY_DIRECTORY_MAX_RETRIES; ?> hourly retries have all failed.</p>
            </form>
        </div>
        <?php endif; ?>

        <div style="background:#fff;padding:25px;border:1px solid #ccd0d4;border-radius:8px;margin-top:20px;">
            <h3 style="margin-top:0;">How It Works</h3>
            <ul style="list-style:disc;padding-left:20px;color:#555;">
                <li>Runs automatically every day at 6:00 AM via WP-Cron (WP-Cron fires on the first page visit after 6:00).</li>
                <li>Each successful run also saves the Employee Directory's copy, including photos. The directory page reads that copy and never calls BambooHR itself, so it keeps working when BambooHR is down.</li>
                <li>If a run fails, the saved copy is kept, the sync retries hourly up to <?php echo defined('IVY_DIRECTORY_MAX_RETRIES') ? IVY_DIRECTORY_MAX_RETRIES : 3; ?> times, then emails the alert address above.</li>
                <li>Matches existing WordPress users by: BambooHR ID (if already synced), exact email, email prefix across any domain, or login name.</li>
                <li>Each user gets a <code>bamboohr_id</code> meta value used to match records on future syncs.</li>
                <li>Users manually created in WordPress (no BambooHR ID) are never deleted automatically.</li>
                <li>Administrators are always excluded from deletion.</li>
                <li>Removed employees have their content reassigned to the <code>ivycomputer</code> account.</li>
                <li>No new-user notification emails are sent for auto-created accounts.</li>
            </ul>
        </div>
    </div>
    <?php
}

/**
 * 7. COMPLETE CUSTOMIZER ARCHITECTURE
 */
add_action('customize_register', function($wp_customize) {

    $wp_customize->add_panel('ivy_master_dashboard_panel', [
        'title'       => 'Ivy Dashboard',
        'description' => 'Complete design control for the IvyWeb Intranet.',
        'priority'    => 30,
    ]);

    $sections = [
        'ivy_global_styles'    => '1. Global Styles',
        'ivy_card_colors'      => '2. Specific Card Colors',
        'ivy_gallery_styles'   => '3. Gallery & Media Styles',
        'ivy_sales_pdf'        => '4. Sales Goals & PDF Viewer',
        'ivy_icons_typo'       => '5. Icons & Typography',
    ];

    foreach ($sections as $id => $title) {
        $wp_customize->add_section($id, [
            'title' => $title,
            'panel' => 'ivy_master_dashboard_panel',
        ]);
    }

    $color_knobs = [
        'ivy_action_color'      => ['label' => 'Global Action Color', 'default' => '#0073aa', 'section' => 'ivy_global_styles'],
        'ivy_hover_color'       => ['label' => 'Hover Color', 'default' => '#005177', 'section' => 'ivy_global_styles'],
        'ivy_header_overlay'    => ['label' => 'Card Title Header Overlay', 'default' => 'rgba(0,0,0,0.15)', 'section' => 'ivy_global_styles'],
        'ivy_meeting-bg'        => ['label' => 'Meetings BG Color', 'default' => '#cae5b3', 'section' => 'ivy_card_colors'],
        'ivy_out-bg'            => ['label' => 'Who is Out BG Color', 'default' => '#e5b3b3', 'section' => 'ivy_card_colors'],
        'ivy_events-bg'         => ['label' => 'Events BG Color', 'default' => '#eac39b', 'section' => 'ivy_card_colors'],
        'ivy_blue-bg'           => ['label' => 'Blue System BG Color', 'default' => '#b3d9e8', 'section' => 'ivy_card_colors'],
        'ivy_pdf_dl_btn'        => ['label' => 'PDF Download Button Color', 'default' => '#0073aa', 'section' => 'ivy_sales_pdf'],
        'ivy_pdf_archive_bg'    => ['label' => 'PDF Archive List Background', 'default' => '#f9f9f9', 'section' => 'ivy_sales_pdf'],
        'ivy_link_icon_color'   => ['label' => 'External Link Icon (🔗)', 'default' => '#cc3333', 'section' => 'ivy_icons_typo'],
        'ivy_video_icon_color'  => ['label' => 'Video Link Icon (▶)', 'default' => '#ff0000', 'section' => 'ivy_icons_typo'],
        'ivy_doc_icon_color'    => ['label' => 'PDF/Doc Icon (📄)', 'default' => '#666666', 'section' => 'ivy_icons_typo'],
    ];

    foreach ($color_knobs as $id => $data) {
        $wp_customize->add_setting($id, ['default' => $data['default'], 'transport' => 'refresh', 'sanitize_callback' => 'sanitize_hex_color']);
        $wp_customize->add_control(new WP_Customize_Color_Control($wp_customize, $id, [
            'label' => $data['label'], 'section' => $data['section']
        ]));
    }

    $wp_customize->add_setting('ivy_card_radius', ['default' => 12, 'transport' => 'refresh', 'sanitize_callback' => 'absint']);
    $wp_customize->add_control('ivy_card_radius', [
        'label' => 'Global Corner Roundness (px)', 'section' => 'ivy_global_styles', 'type' => 'range',
        'input_attrs' => ['min' => 0, 'max' => 30],
    ]);

    $wp_customize->add_setting('ivy_header_padding', ['default' => 70, 'transport' => 'refresh', 'sanitize_callback' => 'absint']);
    $wp_customize->add_control('ivy_header_padding', [
        'label' => 'Header Content Offset (px)', 'section' => 'ivy_global_styles', 'type' => 'range',
        'input_attrs' => ['min' => 40, 'max' => 100],
    ]);

    $wp_customize->add_setting('ivy_grid_gap', ['default' => 20, 'transport' => 'refresh', 'sanitize_callback' => 'absint']);
    $wp_customize->add_control('ivy_grid_gap', [
        'label' => 'Global Grid Gap (px)', 'section' => 'ivy_global_styles', 'type' => 'number',
    ]);

    $wp_customize->add_setting('ivy_pdf_height', ['default' => 800, 'transport' => 'refresh', 'sanitize_callback' => 'absint']);
    $wp_customize->add_control('ivy_pdf_height', [
        'label' => 'PDF Viewer Height (px)', 'section' => 'ivy_sales_pdf', 'type' => 'number',
    ]);

    $wp_customize->add_setting('ivy_stay_logged_in', ['default' => 90, 'transport' => 'refresh', 'sanitize_callback' => 'absint']);
    $wp_customize->add_control('ivy_stay_logged_in', [
        'label' => 'Stay Logged In (Days)', 'section' => 'ivy_global_styles', 'type' => 'number',
    ]);

    $wp_customize->add_setting('ivy_gallery_cols', ['default' => 5, 'transport' => 'refresh', 'sanitize_callback' => 'absint']);
    $wp_customize->add_control('ivy_gallery_cols', [
        'label' => 'Gallery Grid Columns', 'section' => 'ivy_gallery_styles', 'type' => 'range',
        'input_attrs' => ['min' => 1, 'max' => 8],
    ]);

}, 999);
