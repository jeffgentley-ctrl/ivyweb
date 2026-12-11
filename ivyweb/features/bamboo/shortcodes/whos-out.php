<?php
/**
 * Shortcode: [ivy_whos_out]
 * The Vine — Who's Out today + In Late / Out Early / Part Day board.
 *
 * Left column:  Who's Out today — pulled from BambooHR iCal feed.
 * Right column: In Late / Out Early / Part Day — from WP-managed store
 *               (ivy_get_late_early_entries). Finance/HR/Manager roles
 *               get the Manage button and modal.
 *
 * Depends on: helpers.php, shortcodes/late-early.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_whos_out', function() {
    if (is_admin()) return '';

    $out_url    = ivy_get_bamboo_setting('bamboo_out_feed');
    $whos_out   = ivy_parse_bamboo($out_url, 5, true);

    // Manual late/early entries (WP-managed)
    $entries    = ivy_get_late_early_entries();
    $late       = array_filter($entries, fn($e) => $e['type'] === 'late');
    $early      = array_filter($entries, fn($e) => $e['type'] === 'early');
    $partday    = array_filter($entries, fn($e) => $e['type'] === 'partday');

    // Google Calendar feed (read-only display — no edit controls)
    $gcal_url   = get_option('bamboohr_late_early_feed');
    $gcal       = ivy_parse_late_early($gcal_url);
    $gcal_late  = $gcal['late']  ?? [];
    $gcal_early = $gcal['early'] ?? [];

    $can_manage = ivy_le_can_manage();
    $all_users  = $can_manage ? get_users(['orderby' => 'display_name', 'order' => 'ASC', 'fields' => ['ID', 'display_name']]) : [];
    $recurring  = $can_manage ? get_option('ivy_late_early_recurring', []) : [];
    $nonce      = $can_manage ? wp_create_nonce('ivy_late_early_nonce') : '';
    $ical_url          = $can_manage ? add_query_arg(['ivy-late-early-ical' => '1', 'token' => ivy_le_ical_token(), 'd' => current_time('Y-m-d')], home_url('/')) : '';
    $gcal_subscribe_url = $can_manage ? 'https://www.google.com/calendar/render?cid=' . urlencode($ical_url) : '';
    $uid        = 'ivyvo_' . uniqid();

    ob_start(); ?>
    <style>
        .vine-top-row{display:flex;gap:30px}
        .vine-col-half{flex:1;min-width:0}
        .bamboo-styled-label{text-align:center !important;font-size:.85rem !important;font-weight:800 !important;text-transform:uppercase;letter-spacing:1.2px;color:#2c3e50;background:rgba(0,0,0,.04);padding:5px 0;border-radius:4px;margin-bottom:15px !important;border-bottom:2px solid rgba(0,0,0,.05)}
        .sidebar-list-item{margin-bottom:3px !important;display:flex;justify-content:space-between;align-items:center;gap:6px}
        .sub-section-gap{margin-top:25px}
        <?php if ($can_manage): ?>
        /* remove btn */
        #<?php echo esc_attr($uid); ?> .ivy-le-remove{background:none;border:none;cursor:pointer;color:rgba(0,0,0,.25);font-size:.9rem;padding:0 2px;line-height:1;flex-shrink:0;transition:color .15s}
        #<?php echo esc_attr($uid); ?> .ivy-le-remove:hover{color:#e74c3c}
        /* manage btn */
        .ivy-le-add-btn{display:block;width:100%;margin-top:18px;padding:9px 0;border:none;border-radius:6px;background:var(--ivy-action,#2c7be5);color:#fff;font-size:.9rem;font-weight:700;cursor:pointer;letter-spacing:.5px;transition:opacity .15s}
        .ivy-le-add-btn:hover{opacity:.85}
        /* overlay */
        .ivy-le-modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99998;align-items:center;justify-content:center}
        .ivy-le-modal-overlay.open{display:flex}
        .ivy-le-modal{background:#fff;border-radius:12px;padding:28px 32px;width:100%;max-width:460px;max-height:88vh;overflow-y:auto;box-shadow:0 8px 40px rgba(0,0,0,.2);position:relative}
        .ivy-le-modal h3{margin:0 0 16px;font-size:1.1rem;color:#1a1a2e}
        .ivy-le-tabs{display:flex;gap:0;border-bottom:2px solid #e9ecef;margin-bottom:20px}
        .ivy-le-tab{flex:1;padding:8px 0;border:none;background:none;font-size:.82rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#aaa;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .15s}
        .ivy-le-tab.active{color:var(--ivy-action,#2c7be5);border-bottom-color:var(--ivy-action,#2c7be5)}
        .ivy-le-tab-pane{display:none}.ivy-le-tab-pane.active{display:block}
        .ivy-le-modal label{display:block;font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#555;margin-bottom:4px;margin-top:14px}
        .ivy-le-modal label:first-child{margin-top:0}
        .ivy-le-field{width:100%;padding:9px 10px;border:1px solid #ddd;border-radius:6px;font-size:.95rem;box-sizing:border-box;background:#fff}
        .ivy-le-field:focus{outline:none;border-color:var(--ivy-action,#2c7be5)}
        /* typeahead */
        .ivy-le-ta-wrap{position:relative}
        .ivy-le-ta-input{width:100%;padding:9px 10px;border:1px solid #ddd;border-radius:6px;font-size:.95rem;box-sizing:border-box;background:#fff}
        .ivy-le-ta-input:focus{outline:none;border-color:var(--ivy-action,#2c7be5)}
        .ivy-le-ta-input.has-val{border-color:#10b981;background:#f0fdf4}
        .ivy-le-ta-drop{position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #ddd;border-top:none;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;z-index:9999;display:none;box-shadow:0 4px 12px rgba(0,0,0,.1)}
        .ivy-le-ta-drop.open{display:block}
        .ivy-le-ta-opt{padding:9px 12px;cursor:pointer;font-size:.9rem;color:#1e293b;border-bottom:1px solid #f1f5f9}
        .ivy-le-ta-opt:last-child{border-bottom:none}
        .ivy-le-ta-opt:hover,.ivy-le-ta-opt.focused{background:#f0f7ff}
        .ivy-le-ta-opt mark{background:none;color:var(--ivy-action,#2c7be5);font-weight:700}
        .ivy-le-ta-none{padding:9px 12px;font-size:.85rem;color:#aaa;font-style:italic}
        /* time */
        .ivy-le-time-wrap{position:relative;margin-bottom:0}
        .ivy-le-time-preview{font-size:.8rem;color:var(--ivy-action,#2c7be5);font-weight:700;min-height:1.2em;margin-top:4px}
        .ivy-le-time-preview.err{color:#e74c3c}
        .ivy-le-time-hint{font-size:.75rem;color:#aaa;margin-top:2px}
        /* type btns */
        .ivy-le-type-row{display:flex;gap:8px;margin-top:4px}
        .ivy-le-type-btn{flex:1;padding:8px 4px;border:2px solid #ddd;border-radius:6px;background:#fff;color:#374151 !important;font-size:.82rem;font-weight:700;cursor:pointer;transition:all .15s;text-align:center}
        .ivy-le-type-btn.active-late{border-color:#f59e0b;background:#fffbeb;color:#92400e !important}
        .ivy-le-type-btn.active-early{border-color:#6366f1;background:#eef2ff;color:#3730a3 !important}
        .ivy-le-type-btn.active-partday{border-color:#10b981;background:#ecfdf5;color:#065f46 !important}
        /* day pills */
        .ivy-le-days{display:flex;gap:5px;flex-wrap:wrap;margin-top:4px}
        .ivy-le-day-pill{padding:5px 10px;border:2px solid #e2e8f0;border-radius:20px;font-size:.78rem;font-weight:700;cursor:pointer;background:#fff;color:#64748b;transition:all .15s;user-select:none}
        .ivy-le-day-pill.on{border-color:var(--ivy-action,#2c7be5);background:var(--ivy-action,#2c7be5);color:#fff}
        /* recurring */
        .ivy-le-rec-list{margin-top:8px}
        .ivy-le-rec-item{display:flex;justify-content:space-between;align-items:flex-start;padding:10px 12px;background:#f8fafc;border-radius:6px;margin-bottom:6px;font-size:.88rem;gap:8px}
        .ivy-le-rec-item .rec-name{font-weight:700;color:#1e293b}
        .ivy-le-rec-item .rec-detail{color:#64748b;font-size:.8rem;margin-top:2px}
        .ivy-le-rec-del{background:none;border:none;cursor:pointer;color:#cbd5e1;font-size:1rem;padding:0;flex-shrink:0;transition:color .15s}
        .ivy-le-rec-del:hover{color:#e74c3c}
        /* actions */
        .ivy-le-modal-actions{display:flex;gap:10px;margin-top:18px}
        .ivy-le-modal-actions button{flex:1;padding:10px;border:none;border-radius:6px;font-size:.9rem;font-weight:700;cursor:pointer}
        .ivy-le-submit-btn{background:var(--ivy-action,#2c7be5);color:#fff;transition:opacity .15s}
        .ivy-le-submit-btn:hover{opacity:.88}
        .ivy-le-cancel-btn{background:#f1f3f5;color:#555}
        .ivy-le-cancel-btn:hover{background:#e2e6ea}
        .ivy-le-close-x{position:absolute;top:14px;right:18px;background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999;line-height:1}
        .ivy-le-msg{font-size:.82rem;color:#e74c3c;margin-top:8px;display:none}
        .ivy-le-ical-link{display:flex;align-items:center;gap:8px;margin-top:20px;padding:10px 12px;background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;font-size:.8rem;color:#0369a1;text-decoration:none;font-weight:600}
        .ivy-le-ical-link:hover{background:#e0f2fe}
        <?php endif; ?>
    </style>

    <div class="ivy-dash-card card-out" id="<?php echo esc_attr($uid); ?>" style="border-radius:var(--ivy-card-radius,12px);">
        <div class="ivy-section-title">The Vine</div>
        <div class="ivy-sidebar-container" style="padding-top:var(--ivy-header-padding,70px) !important;">

            <div class="vine-top-row">
                <!-- Who's Out (BambooHR) -->
                <div class="vine-col-half">
                    <div class="bamboo-styled-label">Who's Out</div>
                    <?php
                    $out_today = array_filter($whos_out, fn($e) => $e['is_today']);
                    if (!$out_today) {
                        echo '<div style="color:rgba(0,0,0,0.4);text-align:center;font-size:0.9rem;">Everyone is in! 🏢</div>';
                    } else {
                        // Group by department — matched by display name against
                        // WP users, same "department = non-excluded role" logic
                        // used elsewhere in the plugin (company-documents' caps.php).
                        // BambooHR's feed only gives us a free-text name, so a
                        // name that doesn't match any WP user (or matches an
                        // admin-only account) falls into "Other".
                        $grouped = [];
                        foreach ($out_today as $i) {
                            $dept = 'Other';
                            if (function_exists('ivydoc_get_user_department_slug')) {
                                $match = get_user_by('login', sanitize_title($i['name']));
                                if (!$match) {
                                    $found = get_users(['search' => $i['name'], 'search_columns' => ['display_name'], 'number' => 1]);
                                    $match = $found ? $found[0] : null;
                                }
                                if ($match) {
                                    $slug = ivydoc_get_user_department_slug($match);
                                    if ($slug) $dept = ucwords(str_replace(['-', '_'], ' ', $slug));
                                }
                            }
                            $grouped[$dept][] = $i;
                        }
                        ksort($grouped);
                        // "Other" always last rather than wherever it sorts alphabetically.
                        if (isset($grouped['Other'])) { $other = $grouped['Other']; unset($grouped['Other']); $grouped['Other'] = $other; }

                        foreach ($grouped as $dept_name => $people) {
                            echo '<div style="font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:#94a3b8;margin:10px 0 3px;">' . esc_html($dept_name) . '</div>';
                            foreach ($people as $i) {
                                echo '<div class="sidebar-list-item"><span>' . esc_html($i['name']) . '</span></div>';
                            }
                        }
                    }
                    ?>
                </div>

                <!-- In Late / Out Early / Partial Day (GCal + WP-managed) -->
                <div class="vine-col-half">
                    <div class="bamboo-styled-label">In Late</div>
                    <div class="ivy-le-list" data-type="late">
                    <?php if (empty($gcal_late) && empty($late)): ?>
                        <div class="ivy-le-empty" style="color:rgba(0,0,0,.4);text-align:center;font-size:.85rem;margin-bottom:15px;">No one late</div>
                    <?php else: ?>
                        <?php foreach ($gcal_late as $g): ?>
                        <div class="sidebar-list-item">
                            <span><?php echo esc_html($g['display']); ?></span>
                        </div>
                        <?php endforeach; ?>
                        <?php foreach ($late as $e): ?>
                        <div class="sidebar-list-item" data-entry-id="<?php echo esc_attr($e['id']); ?>">
                            <span><?php echo esc_html(ivy_le_entry_label($e)); ?></span>
                            <?php if ($can_manage): ?><button class="ivy-le-remove" title="Remove">✕</button><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </div>

                    <div class="bamboo-styled-label sub-section-gap">Out Early</div>
                    <div class="ivy-le-list" data-type="early">
                    <?php if (empty($gcal_early) && empty($early)): ?>
                        <div class="ivy-le-empty" style="color:rgba(0,0,0,.4);text-align:center;font-size:.85rem;margin-bottom:15px;">No early departures</div>
                    <?php else: ?>
                        <?php foreach ($gcal_early as $g): ?>
                        <div class="sidebar-list-item">
                            <span><?php echo esc_html($g['display']); ?></span>
                        </div>
                        <?php endforeach; ?>
                        <?php foreach ($early as $e): ?>
                        <div class="sidebar-list-item" data-entry-id="<?php echo esc_attr($e['id']); ?>">
                            <span><?php echo esc_html(ivy_le_entry_label($e)); ?></span>
                            <?php if ($can_manage): ?><button class="ivy-le-remove" title="Remove">✕</button><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </div>

                    <div class="bamboo-styled-label sub-section-gap">Partial Day</div>
                    <div class="ivy-le-list" data-type="partday">
                    <?php if (empty($partday)): ?>
                        <div class="ivy-le-empty" style="color:rgba(0,0,0,.4);text-align:center;font-size:.85rem;">No partial days</div>
                    <?php else: foreach ($partday as $e): ?>
                        <div class="sidebar-list-item" data-entry-id="<?php echo esc_attr($e['id']); ?>">
                            <span><?php echo esc_html(ivy_le_entry_label($e)); ?></span>
                            <?php if ($can_manage): ?><button class="ivy-le-remove" title="Remove">✕</button><?php endif; ?>
                        </div>
                    <?php endforeach; endif; ?>
                    </div>
                    <?php if ($can_manage): ?>
                    <button class="ivy-le-add-btn">+ Add Entry</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($can_manage): ?>
    <!-- ── Modal ── -->
    <div class="ivy-le-modal-overlay" id="<?php echo esc_attr($uid); ?>_modal">
        <div class="ivy-le-modal" role="dialog" aria-modal="true">
            <button class="ivy-le-close-x ivy-le-cancel-modal">&times;</button>
            <h3>Manage Late &amp; Early</h3>
            <div class="ivy-le-tabs">
                <button class="ivy-le-tab active" data-tab="add">Add Entry</button>
                <button class="ivy-le-tab" data-tab="scheduled">Scheduled</button>
                <button class="ivy-le-tab" data-tab="recurring">Recurring</button>
            </div>

            <!-- Add Entry tab -->
            <div class="ivy-le-tab-pane active" id="<?php echo esc_attr($uid); ?>_tab_add">
                <label>Employee</label>
                <div class="ivy-le-ta-wrap">
                    <input type="text" class="ivy-le-ta-input" id="<?php echo esc_attr($uid); ?>_user_search" placeholder="Type a name to search…" autocomplete="off">
                    <input type="hidden" id="<?php echo esc_attr($uid); ?>_user" value="">
                    <div class="ivy-le-ta-drop" id="<?php echo esc_attr($uid); ?>_user_drop"></div>
                </div>

                <label>Type</label>
                <div class="ivy-le-type-row" id="<?php echo esc_attr($uid); ?>_type_row">
                    <button class="ivy-le-type-btn active-late" data-type="late">In Late</button>
                    <button class="ivy-le-type-btn" data-type="early">Out Early</button>
                    <button class="ivy-le-type-btn" data-type="partday">Part Day</button>
                </div>

                <div id="<?php echo esc_attr($uid); ?>_time_block">
                    <label id="<?php echo esc_attr($uid); ?>_time_label">Time in</label>
                    <div class="ivy-le-time-wrap">
                        <input class="ivy-le-field" type="text" id="<?php echo esc_attr($uid); ?>_time" placeholder="e.g. 930a, 10:30, 2p" autocomplete="off">
                        <div class="ivy-le-time-preview" id="<?php echo esc_attr($uid); ?>_time_prev"></div>
                        <div class="ivy-le-time-hint">Type 930a → 9:30 AM · 2p → 2:00 PM · 1030 → 10:30 AM</div>
                    </div>
                </div>
                <div id="<?php echo esc_attr($uid); ?>_time_end_block" style="display:none;">
                    <label>Time back in</label>
                    <div class="ivy-le-time-wrap">
                        <input class="ivy-le-field" type="text" id="<?php echo esc_attr($uid); ?>_time_end" placeholder="e.g. 3p, 3:30" autocomplete="off">
                        <div class="ivy-le-time-preview" id="<?php echo esc_attr($uid); ?>_time_end_prev"></div>
                    </div>
                </div>

                <label>Date</label>
                <input class="ivy-le-field" type="date" id="<?php echo esc_attr($uid); ?>_date"
                    value="<?php echo esc_attr(current_time('Y-m-d')); ?>"
                    min="<?php echo esc_attr(current_time('Y-m-d')); ?>">

                <div class="ivy-le-msg" id="<?php echo esc_attr($uid); ?>_msg"></div>
                <div class="ivy-le-modal-actions">
                    <button class="ivy-le-submit-btn" id="<?php echo esc_attr($uid); ?>_submit">Save Entry</button>
                    <button class="ivy-le-cancel-btn ivy-le-cancel-modal">Cancel</button>
                </div>
            </div>

            <!-- Scheduled tab -->
            <div class="ivy-le-tab-pane" id="<?php echo esc_attr($uid); ?>_tab_scheduled">
    <div id="<?php echo esc_attr($uid); ?>_sched_loading" style="text-align:center;padding:20px 0;color:#aaa;font-size:.9rem;">Loading…</div>
    <div id="<?php echo esc_attr($uid); ?>_sched_list" style="display:none;"></div>
    <div style="border-top:1px solid #e9ecef;margin:16px 0 10px;"></div>
    <div style="font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.8px;color:#94a3b8;margin-bottom:8px;">Recurring Schedule</div>
    <div class="ivy-le-rec-list" id="<?php echo esc_attr($uid); ?>_rec_list">
    <?php if (empty($recurring)): ?>
        <div id="<?php echo esc_attr($uid); ?>_rec_empty" style="color:rgba(0,0,0,.4);font-size:.85rem;text-align:center;padding:8px 0;">No recurring entries set up.</div>
    <?php else:
        $type_labels = ['late'=>'In Late','early'=>'Out Early','partday'=>'Part Day'];
        foreach ($recurring as $r):
            $days_str  = implode(', ', array_map(fn($d) => substr($d,0,3), $r['days'] ?? []));
            $tl        = $type_labels[$r['type']] ?? $r['type'];
            $time_str  = $r['type'] === 'partday' ? ($r['time'].'–'.($r['time_end']??'')) : $r['time'];
            $end_label = !empty($r['end_date']) ? ' · Until ' . date('M j', strtotime($r['end_date'])) : '';
    ?>
        <div class="ivy-le-rec-item" data-rec-id="<?php echo esc_attr($r['id']); ?>">
            <div>
                <div class="rec-name"><?php echo esc_html($r['name']); ?> — <?php echo esc_html($tl); ?></div>
                <div class="rec-detail"><?php echo esc_html($time_str . ' · ' . $days_str . $end_label); ?></div>
            </div>
            <button class="ivy-le-rec-del" title="Remove recurring">✕</button>
        </div>
    <?php endforeach; endif; ?>
    </div>
</div>

            <!-- Recurring tab -->
            <div class="ivy-le-tab-pane" id="<?php echo esc_attr($uid); ?>_tab_recurring">
                <div style="font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#94a3b8;margin-bottom:12px;">Add New Recurring</div>

                <label>Employee</label>
                <div class="ivy-le-ta-wrap">
                    <input type="text" class="ivy-le-ta-input" id="<?php echo esc_attr($uid); ?>_rec_user_search" placeholder="Type a name to search…" autocomplete="off">
                    <input type="hidden" id="<?php echo esc_attr($uid); ?>_rec_user" value="">
                    <div class="ivy-le-ta-drop" id="<?php echo esc_attr($uid); ?>_rec_user_drop"></div>
                </div>

                <label>Type</label>
                <div class="ivy-le-type-row" id="<?php echo esc_attr($uid); ?>_rec_type_row">
                    <button class="ivy-le-type-btn active-late" data-type="late">In Late</button>
                    <button class="ivy-le-type-btn" data-type="early">Out Early</button>
                    <button class="ivy-le-type-btn" data-type="partday">Part Day</button>
                </div>

                <label>Time out at</label>
                <div class="ivy-le-time-wrap">
                    <input class="ivy-le-field" type="text" id="<?php echo esc_attr($uid); ?>_rec_time" placeholder="e.g. 1030a" autocomplete="off">
                    <div class="ivy-le-time-preview" id="<?php echo esc_attr($uid); ?>_rec_time_prev"></div>
                </div>
                <div id="<?php echo esc_attr($uid); ?>_rec_time_end_block" style="display:none;">
                    <label>Time back in</label>
                    <div class="ivy-le-time-wrap">
                        <input class="ivy-le-field" type="text" id="<?php echo esc_attr($uid); ?>_rec_time_end" placeholder="e.g. 3p" autocomplete="off">
                        <div class="ivy-le-time-preview" id="<?php echo esc_attr($uid); ?>_rec_time_end_prev"></div>
                    </div>
                </div>

                <label style="margin-top:14px;">End Date <span style="font-weight:400;color:#aaa;">(optional)</span></label>
                <input class="ivy-le-field" type="date" id="<?php echo esc_attr($uid); ?>_rec_end_date"
                    min="<?php echo esc_attr(current_time('Y-m-d')); ?>">

                <label style="margin-top:14px;">Repeats on</label>
                <div class="ivy-le-days" id="<?php echo esc_attr($uid); ?>_rec_days">
                    <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $d): ?>
                        <button class="ivy-le-day-pill" data-day="<?php echo $d; ?>"><?php echo substr($d,0,3); ?></button>
                    <?php endforeach; ?>
                </div>

                <div class="ivy-le-msg" id="<?php echo esc_attr($uid); ?>_rec_msg"></div>
                <div class="ivy-le-modal-actions">
                    <button class="ivy-le-submit-btn" id="<?php echo esc_attr($uid); ?>_rec_submit">Add Recurring</button>
                    <button class="ivy-le-cancel-btn ivy-le-cancel-modal">Cancel</button>
                </div>

                <a class="ivy-le-ical-link" href="<?php echo esc_url($gcal_subscribe_url); ?>" target="_blank">
                    📅 Subscribe in Google Calendar
                </a>
            </div>
        </div>
    </div>

    <script>
    (function(){
      try {
        var U         = '<?php echo esc_js($uid); ?>';
        var wrap      = document.getElementById(U);
        var overlay   = document.getElementById(U+'_modal');
        var ajaxUrl   = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
        var nonce     = '<?php echo esc_js($nonce); ?>';
        var selType   = 'late';
        var selRecType= 'late';
        var allUsers  = <?php echo wp_json_encode(array_map(fn($u) => ['id' => $u->ID, 'name' => $u->display_name], $all_users)); ?>;

        // ── typeahead ────────────────────────────────────────────────────────
        function makeTypeahead(inputId, hiddenId, dropId) {
            var inp=document.getElementById(inputId), hid=document.getElementById(hiddenId), drop=document.getElementById(dropId);
            if(!inp||!hid||!drop) return;
            var focusIdx=-1;
            function hl(str,q){ return str.replace(new RegExp('('+q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+')','gi'),'<mark>$1</mark>'); }
            function render(q){
                var ql=q.trim().toLowerCase();
                drop.innerHTML=''; focusIdx=-1;
                if(!ql){ drop.classList.remove('open'); return; }
                var m=allUsers.filter(function(u){ return u.name.toLowerCase().indexOf(ql)>-1; }).slice(0,12);
                if(!m.length){ drop.innerHTML='<div class="ivy-le-ta-none">No match found</div>'; }
                else{ m.forEach(function(u,i){ var o=document.createElement('div'); o.className='ivy-le-ta-opt'; o.dataset.id=u.id; o.dataset.name=u.name; o.dataset.idx=i; o.innerHTML=hl(u.name,ql); o.addEventListener('mousedown',function(e){ e.preventDefault(); choose(this.dataset.id,this.dataset.name); }); drop.appendChild(o); }); }
                drop.classList.add('open');
            }
            function choose(id,name){ hid.value=id; inp.value=name; inp.classList.add('has-val'); drop.classList.remove('open'); drop.innerHTML=''; }
            function clearVal(){ hid.value=''; inp.classList.remove('has-val'); }
            inp.addEventListener('input',function(){ clearVal(); render(this.value); });
            inp.addEventListener('keydown',function(e){
                var opts=drop.querySelectorAll('.ivy-le-ta-opt');
                if(e.key==='ArrowDown'){ e.preventDefault(); focusIdx=Math.min(focusIdx+1,opts.length-1); }
                else if(e.key==='ArrowUp'){ e.preventDefault(); focusIdx=Math.max(focusIdx-1,0); }
                else if(e.key==='Enter'&&focusIdx>=0&&opts[focusIdx]){ e.preventDefault(); choose(opts[focusIdx].dataset.id,opts[focusIdx].dataset.name); return; }
                else if(e.key==='Escape'){ drop.classList.remove('open'); return; }
                else return;
                opts.forEach(function(o){ o.classList.remove('focused'); });
                if(opts[focusIdx]) opts[focusIdx].classList.add('focused');
            });
            inp.addEventListener('blur',function(){ setTimeout(function(){ drop.classList.remove('open'); },150); });
            inp.addEventListener('focus',function(){ if(this.value&&!hid.value) render(this.value); });
        }
        function resetTypeahead(inputId,hiddenId){ var i=document.getElementById(inputId),h=document.getElementById(hiddenId); if(i){i.value='';i.classList.remove('has-val');} if(h) h.value=''; }
        makeTypeahead(U+'_user_search',U+'_user',U+'_user_drop');
        makeTypeahead(U+'_rec_user_search',U+'_rec_user',U+'_rec_user_drop');

        // ── open/close ───────────────────────────────────────────────────────
        wrap.querySelector('.ivy-le-add-btn').addEventListener('click',function(){
            overlay.classList.add('open'); document.body.style.overflow='hidden';
            switchTab('add'); resetAddForm();
        });
        function closeModal(){ overlay.classList.remove('open'); document.body.style.overflow=''; }
        overlay.querySelectorAll('.ivy-le-cancel-modal').forEach(function(b){ b.addEventListener('click',closeModal); });
        overlay.addEventListener('click',function(e){ if(e.target===overlay) closeModal(); });
        document.addEventListener('keydown',function(e){ if(e.key==='Escape') closeModal(); });

        // ── tabs ─────────────────────────────────────────────────────────────
        function switchTab(t){
            overlay.querySelectorAll('.ivy-le-tab').forEach(function(b){ b.classList.toggle('active',b.dataset.tab===t); });
            overlay.querySelectorAll('.ivy-le-tab-pane').forEach(function(p){ p.classList.toggle('active',p.id===U+'_tab_'+t); });
            if(t==='scheduled') loadScheduled();
        }
        overlay.querySelectorAll('.ivy-le-tab').forEach(function(b){ b.addEventListener('click',function(){ switchTab(this.dataset.tab); }); });

        // ── smart time parser ────────────────────────────────────────────────
        function parseTime(raw){
            raw=raw.trim().toLowerCase(); if(!raw) return '';
            var ap='',h,mn;
            var apM=raw.match(/^(.+?)\s*(a|am|p|pm)$/); if(apM){ raw=apM[1]; ap=apM[2].startsWith('p')?'PM':'AM'; }
            var col=raw.match(/^(\d{1,2}):(\d{2})$/);
            if(col){ h=parseInt(col[1]); mn=col[2]; if(h>23||parseInt(mn)>59) return ''; if(!ap){ ap=h>=12?'PM':'AM'; h=h%12||12; } return h+':'+mn+' '+ap; }
            var d=raw.replace(/\D/g,''); if(!d) return '';
            if(d.length<=2){h=parseInt(d);mn='00';} else if(d.length===3){h=parseInt(d[0]);mn=d.slice(1);} else{h=parseInt(d.slice(0,2));mn=d.slice(2,4);}
            if(parseInt(mn)>59) return '';
            if(!ap){ if(h>=1&&h<=7) ap='PM'; else if(h>=8&&h<=11) ap='AM'; else if(h===12) ap='PM'; else{ ap=h>=12?'PM':'AM'; h=h%12||12; } }
            return (h%12||12)+':'+String(mn).padStart(2,'0')+' '+ap;
        }
        function bindTimePreview(inputId,previewId){
            var inp=document.getElementById(inputId),prv=document.getElementById(previewId);
            if(!inp||!prv) return;
            inp.addEventListener('input',function(){
                var p=parseTime(this.value);
                if(!this.value){prv.textContent='';prv.className='ivy-le-time-preview';return;}
                if(p){prv.textContent='→ '+p;prv.className='ivy-le-time-preview';}
                else{prv.textContent='Unrecognised — try 930a or 10:30';prv.className='ivy-le-time-preview err';}
            });
        }
        bindTimePreview(U+'_time',U+'_time_prev');
        bindTimePreview(U+'_time_end',U+'_time_end_prev');
        bindTimePreview(U+'_rec_time',U+'_rec_time_prev');
        bindTimePreview(U+'_rec_time_end',U+'_rec_time_end_prev');

        // ── type toggles ─────────────────────────────────────────────────────
        function bindTypeRow(rowId,onChange){
            var row=document.getElementById(rowId); if(!row) return;
            row.querySelectorAll('.ivy-le-type-btn').forEach(function(b){
                b.addEventListener('click',function(){
                    row.querySelectorAll('.ivy-le-type-btn').forEach(function(x){ x.className='ivy-le-type-btn'; });
                    this.classList.add('active-'+this.dataset.type);
                    onChange(this.dataset.type);
                });
            });
        }
        bindTypeRow(U+'_type_row',function(t){
            selType=t;
            var lbl=document.getElementById(U+'_time_label');
            if(t==='late') lbl.textContent='Time in';
            else if(t==='early') lbl.textContent='Time out';
            else lbl.textContent='Time out at';
            document.getElementById(U+'_time_end_block').style.display=t==='partday'?'block':'none';
        });
        bindTypeRow(U+'_rec_type_row',function(t){
            selRecType=t;
            document.getElementById(U+'_rec_time_end_block').style.display=t==='partday'?'block':'none';
        });

        // ── day pills ────────────────────────────────────────────────────────
        document.getElementById(U+'_rec_days').querySelectorAll('.ivy-le-day-pill').forEach(function(p){
            p.addEventListener('click',function(){ this.classList.toggle('on'); });
        });

        // ── helpers ──────────────────────────────────────────────────────────
        function resetAddForm(){
            resetTypeahead(U+'_user_search',U+'_user');
            document.getElementById(U+'_time').value='';
            document.getElementById(U+'_time_end').value='';
            document.getElementById(U+'_time_prev').textContent='';
            document.getElementById(U+'_time_end_prev').textContent='';
            document.getElementById(U+'_msg').style.display='none';
            document.getElementById(U+'_time_end_block').style.display='none';
            // Reset date to today
            var dateEl=document.getElementById(U+'_date');
            if(dateEl) dateEl.value=new Date().toISOString().split('T')[0];
            selType='late';
            var row=document.getElementById(U+'_type_row');
            row.querySelectorAll('.ivy-le-type-btn').forEach(function(b){ b.className='ivy-le-type-btn'; });
            row.querySelector('[data-type="late"]').classList.add('active-late');
            document.getElementById(U+'_time_label').textContent='Time in';
        }
        function showMsg(id,txt){ var m=document.getElementById(id); m.textContent=txt; m.style.display='block'; }
        function hideMsg(id){ var m=document.getElementById(id); if(m) m.style.display='none'; }

        // ── submit add ───────────────────────────────────────────────────────
        document.getElementById(U+'_submit').addEventListener('click',function(){
            hideMsg(U+'_msg');
            var uid_val=document.getElementById(U+'_user').value;
            var time_val=document.getElementById(U+'_time').value;
            var tend_val=document.getElementById(U+'_time_end').value;
            var date_val=document.getElementById(U+'_date') ? document.getElementById(U+'_date').value : '';
            if(!uid_val){ showMsg(U+'_msg','Please select an employee.'); return; }
            if(!time_val){ showMsg(U+'_msg','Please enter a time.'); return; }
            if(selType==='partday'&&!tend_val){ showMsg(U+'_msg','Please enter an end time.'); return; }
            var fd=new FormData();
            fd.append('action','ivy_add_late_early'); fd.append('nonce',nonce);
            fd.append('user_id',uid_val); fd.append('type',selType); fd.append('time',time_val);
            if(selType==='partday') fd.append('time_end',tend_val);
            if(date_val) fd.append('date',date_val);
            fetch(ajaxUrl,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(data){
                if(!data.success){ showMsg(U+'_msg',data.data||'Error saving entry.'); return; }
                // Only add to today's visible board if the date is today
                if(data.data.is_today){
                    var list=wrap.querySelector('.ivy-le-list[data-type="'+data.data.list_type+'"]');
                    var empty=list.querySelector('.ivy-le-empty'); if(empty) empty.remove();
                    var div=document.createElement('div'); div.className='sidebar-list-item'; div.dataset.entryId=data.data.id; div.dataset.date=data.data.date;
                    div.innerHTML='<span>'+data.data.label+'</span><button class="ivy-le-remove" title="Remove">✕</button>';
                    list.appendChild(div); bindRemove(div.querySelector('.ivy-le-remove'));
                }
                closeModal();
            });
        });

        // ── remove entry ─────────────────────────────────────────────────────
        function bindRemove(btn){
            btn.addEventListener('click',function(){
                var item=this.closest('.sidebar-list-item');
                var fd=new FormData(); fd.append('action','ivy_remove_late_early'); fd.append('nonce',nonce); fd.append('entry_id',item.dataset.entryId);
                if(item.dataset.date) fd.append('date',item.dataset.date);
                fetch(ajaxUrl,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(data){
                    if(!data.success) return;
                    var list=item.closest('.ivy-le-list'); item.remove();
                    if(!list.querySelector('.sidebar-list-item')){
                        var t=list.dataset.type; var emp=document.createElement('div'); emp.className='ivy-le-empty';
                        emp.style.cssText='color:rgba(0,0,0,.4);text-align:center;font-size:.85rem;margin-bottom:15px;';
                        emp.textContent=t==='late'?'No one late':(t==='early'?'No early departures':'No partial days'); list.appendChild(emp);
                    }
                });
            });
        }
        wrap.querySelectorAll('.ivy-le-remove').forEach(bindRemove);

        // ── submit recurring ─────────────────────────────────────────────────
        document.getElementById(U+'_rec_submit').addEventListener('click',function(){
            hideMsg(U+'_rec_msg');
            var uid_val=document.getElementById(U+'_rec_user').value;
            var time_val=document.getElementById(U+'_rec_time').value;
            var tend_val=document.getElementById(U+'_rec_time_end').value;
            var days=[]; document.getElementById(U+'_rec_days').querySelectorAll('.ivy-le-day-pill.on').forEach(function(p){ days.push(p.dataset.day); });
            if(!uid_val){ showMsg(U+'_rec_msg','Please select an employee.'); return; }
            if(!time_val){ showMsg(U+'_rec_msg','Please enter a time.'); return; }
            if(selRecType==='partday'&&!tend_val){ showMsg(U+'_rec_msg','Please enter an end time.'); return; }
            if(!days.length){ showMsg(U+'_rec_msg','Please select at least one day.'); return; }
            var fd=new FormData(); fd.append('action','ivy_add_recurring_le'); fd.append('nonce',nonce);
            fd.append('user_id',uid_val); fd.append('type',selRecType); fd.append('time',time_val);
            if(selRecType==='partday') fd.append('time_end',tend_val);
            days.forEach(function(d){ fd.append('days[]',d); });
            var recEndEl=document.getElementById(U+'_rec_end_date'); if(recEndEl&&recEndEl.value) fd.append('end_date',recEndEl.value);
            fetch(ajaxUrl,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(data){
                if(!data.success){ showMsg(U+'_rec_msg',data.data||'Error saving.'); return; }
                var recList=document.getElementById(U+'_rec_list');
                var emp=document.getElementById(U+'_rec_empty'); if(emp) emp.remove();
                var r=data.data;
                var days_str=r.days.map(function(d){return d.slice(0,3);}).join(', ');
                var time_str=r.type==='partday'?(r.time+'–'+(r.time_end||'')):r.time;
                var item=document.createElement('div'); item.className='ivy-le-rec-item'; item.dataset.recId=r.id;
                var detail_str=time_str+' · '+days_str+(r.end_label?' · '+r.end_label:'');
                item.innerHTML='<div><div class="rec-name">'+r.name+' — '+r.type_label+'</div><div class="rec-detail">'+detail_str+'</div></div><button class="ivy-le-rec-del" title="Remove recurring">✕</button>';
                recList.appendChild(item); bindRecDel(item.querySelector('.ivy-le-rec-del'));
				closeModal();
                resetTypeahead(U+'_rec_user_search',U+'_rec_user');
                document.getElementById(U+'_rec_time').value=''; document.getElementById(U+'_rec_time_end').value='';
                document.getElementById(U+'_rec_time_prev').textContent=''; document.getElementById(U+'_rec_time_end_prev').textContent='';
                document.getElementById(U+'_rec_days').querySelectorAll('.ivy-le-day-pill.on').forEach(function(p){ p.classList.remove('on'); });
                var recEndReset=document.getElementById(U+'_rec_end_date'); if(recEndReset) recEndReset.value='';
            });
        });

        // ── remove recurring ─────────────────────────────────────────────────
        function bindRecDel(btn){
            btn.addEventListener('click',function(){
                var item=this.closest('.ivy-le-rec-item');
                var fd=new FormData(); fd.append('action','ivy_remove_recurring_le'); fd.append('nonce',nonce); fd.append('rec_id',item.dataset.recId);
                fetch(ajaxUrl,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(data){
                    if(!data.success) return; item.remove();
                    var recList=document.getElementById(U+'_rec_list');
                    if(!recList.querySelector('.ivy-le-rec-item')){ var emp=document.createElement('div'); emp.id=U+'_rec_empty'; emp.style.cssText='color:rgba(0,0,0,.4);font-size:.85rem;text-align:center;padding:12px 0;'; emp.textContent='No recurring entries yet.'; recList.appendChild(emp); }
                });
            });
        }
        document.querySelectorAll('#'+U+'_rec_list .ivy-le-rec-del').forEach(bindRecDel);

        // ── load scheduled ───────────────────────────────────────────────────
        function loadScheduled(){
            var loading=document.getElementById(U+'_sched_loading');
            var list=document.getElementById(U+'_sched_list');
            if(!loading||!list) return;
            loading.style.display='block'; list.style.display='none'; list.innerHTML='';
            var fd=new FormData(); fd.append('action','ivy_get_scheduled_le'); fd.append('nonce',nonce);
            fetch(ajaxUrl,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(data){
                loading.style.display='none'; list.style.display='block';
                if(!data.success||!data.data||!data.data.length){
                    list.innerHTML='<div style="color:rgba(0,0,0,.4);font-size:.85rem;text-align:center;padding:16px 0;">No upcoming entries scheduled.</div>';
                    return;
                }
                data.data.forEach(function(group){
                    var hdr=document.createElement('div');
                    hdr.style.cssText='font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.8px;color:#94a3b8;margin:14px 0 6px;';
                    hdr.textContent=group.label+' — '+group.date;
                    list.appendChild(hdr);
                    group.entries.forEach(function(e){
                        var row=document.createElement('div');
                        row.style.cssText='display:flex;justify-content:space-between;align-items:center;padding:7px 10px;background:#f8fafc;border-radius:6px;margin-bottom:4px;font-size:.88rem;gap:8px;';
                        row.dataset.entryId=e.id; row.dataset.date=e.date;
                        row.innerHTML='<span style="color:#1e293b;">'+e.label+'</span>'
                            +'<button style="background:none;border:none;cursor:pointer;color:#cbd5e1;font-size:1rem;padding:0;transition:color .15s;" '
                            +'onmouseover="this.style.color=\'rgb(231,76,60)\'" onmouseout="this.style.color=\'rgb(203,213,225)\'" '
                            +'title="Remove">✕</button>';
                        row.querySelector('button').addEventListener('click',function(){
                            var fd2=new FormData(); fd2.append('action','ivy_remove_late_early'); fd2.append('nonce',nonce);
                            fd2.append('entry_id',e.id); fd2.append('date',e.date);
                            fetch(ajaxUrl,{method:'POST',body:fd2}).then(function(r){return r.json();}).then(function(d){
                                if(d.success){
                                    row.remove();
                                    // Also remove from today's board if it was today
                                    var todayStr=new Date().toISOString().split('T')[0];
                                    if(e.date===todayStr){
                                        var board=wrap.querySelector('[data-entry-id="'+e.id+'"]');
                                        if(board){
                                            var blist=board.closest('.ivy-le-list'); board.remove();
                                            if(blist&&!blist.querySelector('.sidebar-list-item')){
                                                var emp=document.createElement('div'); emp.className='ivy-le-empty';
                                                emp.style.cssText='color:rgba(0,0,0,.4);text-align:center;font-size:.85rem;margin-bottom:15px;';
                                                emp.textContent=blist.dataset.type==='late'?'No one late':(blist.dataset.type==='early'?'No early departures':'No partial days'); blist.appendChild(emp);
                                            }
                                        }
                                    }
                                    // Remove group header if empty
                                    if(hdr.nextSibling===null||hdr.nextSibling===row.nextSibling){ hdr.remove(); }
                                }
                            });
                        });
                        list.appendChild(row);
                    });
                });
            });
        }

      } catch(e) { console.error('IvyLE script error:', e); }
    })();
    </script>
    <?php endif; ?>
    <?php return ob_get_clean();
});

// ── TEMPORARY DEBUG — remove this whole block when done ─────────────────────
// Visit ANY front-end page with ?bamboo_debug=1 appended to the URL.
// Optional: &name=Smith to show only VEVENT blocks containing "Smith".
// Works regardless of which shortcodes are on the page.
add_action( 'template_redirect', function() {
    if ( ! isset( $_GET['bamboo_debug'] ) ) return;
    $can = ( function_exists( 'ivy_le_can_manage' ) && ivy_le_can_manage() )
        || current_user_can( 'edit_plugins' )
        || current_user_can( 'manage_options' );
    if ( ! $can ) return;

    header( 'Content-Type: text/plain; charset=utf-8' );

    $out_url = function_exists( 'ivy_get_bamboo_setting' ) ? ivy_get_bamboo_setting( 'bamboo_out_feed' ) : '';
    if ( ! $out_url ) {
        echo "No bamboo_out_feed URL is set in ivy_bamboo_settings.";
        exit;
    }
    echo "Feed URL: {$out_url}\n\n";

    $resp = wp_remote_get( $out_url );
    if ( is_wp_error( $resp ) ) {
        echo "Feed fetch failed: " . $resp->get_error_message();
        exit;
    }

    $body   = wp_remote_retrieve_body( $resp );
    $filter = isset( $_GET['name'] ) ? sanitize_text_field( wp_unslash( $_GET['name'] ) ) : '';
    $blocks = explode( 'BEGIN:VEVENT', $body );
    array_shift( $blocks );
    $matched = 0;

    foreach ( $blocks as $ev ) {
        if ( $filter !== '' && stripos( $ev, $filter ) === false ) continue;
        $matched++;
        echo "BEGIN:VEVENT" . rtrim( preg_replace( '/END:VEVENT.*/s', 'END:VEVENT', $ev ) ) . "\n";

        // Trace: what the current parser extracts from this block
        $t_s = preg_match( '/DTSTART[^:]*:(\d{8})/', $ev, $m1 ) ? $m1[1] : '(no match)';
        $t_e = preg_match( '/DTEND[^:]*:(\d{8})/',   $ev, $m2 ) ? $m2[1] : '(no match)';
        $t_r = preg_match( '/RRULE:[^\r\n]+/i',      $ev, $m3 ) ? trim( $m3[0] ) : '(none)';
        $t_h = preg_match( '/\b(\d+(?:\.\d+)?)\s*(?:hr|hour)/i', $ev, $m4 ) ? $m4[1] : '(none)';
        echo ">>> PARSER SEES: DTSTART={$t_s}  DTEND={$t_e}  RRULE={$t_r}  HOURS={$t_h}\n\n";
    }

    if ( $matched === 0 ) {
        echo $filter !== ''
            ? "No VEVENT blocks contain \"{$filter}\". Total events in feed: " . count( $blocks ) . "\n"
            : "Feed contained no VEVENT blocks. First 500 chars:\n" . substr( $body, 0, 500 ) . "\n";
    }

    // What the LIVE parser on this server actually returns — proves whether
    // the deployed helpers.php is the version with start/end fields.
    if ( function_exists( 'ivy_parse_bamboo' ) ) {
        echo "=== LIVE PARSER OUTPUT (ivy_parse_bamboo, 60 days, strict=false) ===\n";
        $rows = ivy_parse_bamboo( $out_url, 60, false );
        $shown = 0;
        foreach ( $rows as $r ) {
            if ( $filter !== '' && stripos( $r['name'], $filter ) === false ) continue;
            $shown++;
            echo $r['name']
               . ' | ts=' . date( 'Y-m-d', $r['ts'] )
               . ' | start=' . ( isset( $r['start'] ) ? date( 'Y-m-d', $r['start'] ) : '*** MISSING — server helpers.php is OLD ***' )
               . ' | end=' . ( isset( $r['end'] ) ? date( 'Y-m-d', $r['end'] ) : '*** MISSING ***' )
               . "\n";
        }
        if ( ! $shown ) echo "(no parsed rows matched the name filter — " . count( $rows ) . " rows total)\n";
    } else {
        echo "ivy_parse_bamboo() does not exist on this server!\n";
    }
    exit;
} );
// ── END TEMPORARY DEBUG ──────────────────────────────────────────────────────