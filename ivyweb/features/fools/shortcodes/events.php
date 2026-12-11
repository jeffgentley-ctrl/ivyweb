<?php
// 1. Sidebar List: [ivy_upcoming_events]
add_shortcode('ivy_upcoming_events', function() {
    if (is_admin()) return '';

    $today  = current_time('Y-m-d');
    $schema = get_option('ivy_event_form_schema_v2', []);
    $uid    = 'ivyue_' . uniqid();

    $q = new WP_Query([
        'post_type'      => 'ivy_event',
        'posts_per_page' => 5,
        'meta_key'       => '_event_startdate',
        'orderby'        => 'meta_value',
        'order'          => 'ASC',
        'meta_query'     => [['key' => '_event_startdate', 'value' => $today, 'compare' => '>=']],
    ]);

    $events = [];
    if ($q->have_posts()) {
        while ($q->have_posts()) {
            $q->the_post();
            $id              = get_the_ID();
            $meta            = [];
            $first_date_read = false;
            $first_time_read = false;
            foreach ($schema as $f) {
                $slug  = strtolower(preg_replace('/[^a-z]/', '', $f['label']));
                $value = get_post_meta($id, '_event_' . $slug, true);
                if ($f['type'] === 'date' && !$first_date_read) {
                    if ($value === '') $value = get_post_meta($id, '_event_startdate', true);
                    $first_date_read = true;
                } elseif ($f['type'] === 'time' && !$first_time_read) {
                    if ($value === '') $value = get_post_meta($id, '_event_starttime', true);
                    if ($value === '') $value = get_post_meta($id, '_event_time', true);
                    $first_time_read = true;
                }
                $meta[$slug] = $value;
            }
            $events[] = [
                'id'    => $id,
                'title' => get_the_title(),
                'date'  => get_post_meta($id, '_event_startdate', true),
                'meta'  => $meta,
            ];
        }
        wp_reset_postdata();
    }

    ob_start(); ?>
    <div class="ivy-dash-card card-events" id="<?php echo esc_attr($uid); ?>" style="border-radius: var(--ivy-card-radius, 12px);">
        <div class="ivy-section-title">Upcoming Events</div>
        <div class="ivy-sidebar-container">
            <?php if (empty($events)): ?>
                <p style="color:rgba(0,0,0,0.4); font-size:0.9rem; text-align:center; margin:0;">No upcoming events.</p>
            <?php else: foreach ($events as $e): ?>
                <div class="sidebar-list-item ivy-ue-trigger"
                     style="cursor:pointer;"
                     data-event="<?php echo esc_attr(wp_json_encode($e)); ?>">
                    <span><?php echo esc_html($e['title']); ?></span>
                    <span class="sidebar-list-date"><?php echo $e['date'] ? date('M j', strtotime($e['date'])) : ''; ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <style>
        .ivy-ev-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:10000; align-items:center; justify-content:center; }
        .ivy-ev-overlay.open { display:flex; }
        .ivy-ev-panel { background:#fff; color:#1e293b; border-radius:14px; width:90%; max-width:580px; max-height:88vh; overflow-y:auto; position:relative; box-shadow:0 20px 60px rgba(0,0,0,0.3); animation:ivySlideUp .2s ease; }
        @keyframes ivySlideUp { from{transform:translateY(20px);opacity:0} to{transform:translateY(0);opacity:1} }
        .ivy-ev-panel-head { padding:20px 24px 16px; border-bottom:1px solid rgba(0,0,0,0.08); display:flex; align-items:flex-start; gap:12px; }
        .ivy-ev-panel-head h3 { margin:0; font-size:1.25rem; font-weight:800; color:#1e293b; flex:1; line-height:1.3; }
        .ivy-ev-close { background:none; border:none; cursor:pointer; color:#94a3b8; font-size:1.4rem; line-height:1; padding:0; flex-shrink:0; transition:color .15s; }
        .ivy-ev-close:hover { color:#1e293b; }
        .ivy-ev-panel-body { padding:20px 24px 24px; }
        .ivy-ev-view-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
        .ivy-ev-view-grid .full-width { grid-column:1/-1; }
        .ivy-ev-field-label { font-size:0.7rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:#94a3b8; margin-bottom:3px; }
        .ivy-ev-field-value { font-size:0.95rem; color:#1e293b; font-weight:500; word-break:break-word; }
        .ivy-ev-field-value.empty { color:#cbd5e1; font-style:italic; }
        .ivy-ev-btn-close { padding:9px 20px; border-radius:6px; border:1px solid #e2e8f0; cursor:pointer; font-size:0.9rem; font-weight:600; background:#f8fafc; color:#475569; transition:background .15s; }
        .ivy-ev-btn-close:hover { background:#e2e8f0; }
    </style>

    <div class="ivy-ev-overlay ivy-ev-modal-overlay" id="<?php echo esc_attr($uid); ?>_modal" role="dialog" aria-modal="true">
        <div class="ivy-ev-panel">
            <div class="ivy-ev-panel-head">
                <h3 id="<?php echo esc_attr($uid); ?>_title">Event</h3>
                <button class="ivy-ev-close" id="<?php echo esc_attr($uid); ?>_close" aria-label="Close">&times;</button>
            </div>
            <div class="ivy-ev-panel-body">
                <div class="ivy-ev-view-grid" id="<?php echo esc_attr($uid); ?>_fields"></div>
                <div class="ivy-ev-actions" style="margin-top:20px;">
                    <button class="ivy-ev-btn-close" id="<?php echo esc_attr($uid); ?>_close2">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var wrap    = document.getElementById('<?php echo esc_js($uid); ?>');
        var overlay = document.getElementById('<?php echo esc_js($uid); ?>_modal');
        var titleEl = document.getElementById('<?php echo esc_js($uid); ?>_title');
        var fields  = document.getElementById('<?php echo esc_js($uid); ?>_fields');
        var schema  = <?php echo wp_json_encode(array_map(function($f) {
            return ['slug' => strtolower(preg_replace('/[^a-z]/', '', $f['label'])), 'label' => $f['label'], 'type' => $f['type']];
        }, $schema)); ?>;

        function formatValue(val, type) {
            if (!val || val === '') return null;
            if (type === 'date') { var d = new Date(val + 'T00:00:00'); return d.toLocaleDateString('en-US', {weekday:'long', year:'numeric', month:'long', day:'numeric'}); }
            if (type === 'time') { var parts = val.split(':'), h = parseInt(parts[0], 10), m = parts[1], ampm = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12; return h + ':' + m + ' ' + ampm; }
            return val;
        }

        function openModal(evData) {
            titleEl.textContent = evData.title;
            fields.innerHTML = '';
            schema.forEach(function(f) {
                if (f.type === 'role_selector') return;
                var formatted = formatValue(evData.meta[f.slug], f.type);
                var isFull    = (f.type === 'textarea' || !formatted) ? ' full-width' : '';
                var div       = document.createElement('div');
                div.className = isFull;
                div.innerHTML = '<div class="ivy-ev-field-label">' + f.label + '</div>'
                              + '<div class="ivy-ev-field-value' + (!formatted ? ' empty' : '') + '">'
                              + (formatted ? formatted.replace(/\n/g, '<br>') : '—') + '</div>';
                fields.appendChild(div);
            });
            overlay.classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        function closeModal() { overlay.classList.remove('open'); document.body.style.overflow = ''; }

        wrap.querySelectorAll('.ivy-ue-trigger').forEach(function(row) {
            row.addEventListener('click', function() { openModal(JSON.parse(this.dataset.event)); });
        });

        document.getElementById('<?php echo esc_js($uid); ?>_close').addEventListener('click', closeModal);
        document.getElementById('<?php echo esc_js($uid); ?>_close2').addEventListener('click', closeModal);
        overlay.addEventListener('click', function(e) { if (e.target === overlay) closeModal(); });
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeModal(); });
    })();
    </script>
    <?php return ob_get_clean();
});

// 2. Full Calendar: [ivy_event_calendar]
add_shortcode('ivy_event_calendar', function() {
    $user       = wp_get_current_user();
    $is_allowed = ivy_user_in_audience($user, ['administrator', 'employee_engagement', 'engagement_admin', 'fools']);
    $schema     = get_option('ivy_event_form_schema_v2', []);

    $month     = isset($_GET['ivy_m']) ? intval($_GET['ivy_m']) : (int)current_time('m');
    $year      = isset($_GET['ivy_y']) ? intval($_GET['ivy_y']) : (int)current_time('Y');
    $first_day = mktime(0, 0, 0, $month, 1, $year);
    $uid       = 'ivycal_' . uniqid();

    $field_types = [];
    foreach ($schema as $f) {
        $slug              = strtolower(preg_replace('/[^a-z]/', '', $f['label']));
        $field_types[$slug] = ['label' => $f['label'], 'type' => $f['type']];
    }

    // Load ALL events so recurring ones that fall in this month are included
    $q = new WP_Query(['post_type' => 'ivy_event', 'posts_per_page' => -1, 'post_status' => 'publish']);
    $events_by_day = [];
    while ($q->have_posts()) {
        $q->the_post();
        $id        = get_the_ID();
        $series_id = get_post_meta($id, '_event_series_id', true);

        // Collect all dates this event appears on in this month
        $dates_to_show = [];

        $d_val = get_post_meta($id, '_event_startdate', true);
        if (!$d_val) continue;

        // Non-recurring: only show if it falls in this month/year
        if (!$series_id) {
            if (date('m', strtotime($d_val)) == $month && date('Y', strtotime($d_val)) == $year) {
                $dates_to_show[] = $d_val;
            }
        } else {
            // For recurring: only the "master" post (lowest ID in series) holds recurrence meta
            $recurrence = get_post_meta($id, '_event_recurrence', true);
            if (!$recurrence) continue; // child posts in same series — skip, master handles display

            $start_ts    = strtotime($d_val);
            $month_start = mktime(0, 0, 0, $month, 1, $year);
            $month_end   = mktime(23, 59, 59, $month, date('t', $month_start), $year);
            $end_date    = get_post_meta($id, '_event_recur_end', true);
            $end_ts      = $end_date ? strtotime($end_date) : mktime(0, 0, 0, $month + 24, 1, $year);

            $cursor = $start_ts;
            while ($cursor <= min($end_ts, $month_end)) {
                if ($cursor >= $month_start && $cursor <= $month_end) {
                    $dates_to_show[] = date('Y-m-d', $cursor);
                }
                switch ($recurrence) {
                    case 'weekly':   $cursor = strtotime('+1 week', $cursor);   break;
                    case 'biweekly': $cursor = strtotime('+2 weeks', $cursor);  break;
                    case 'monthly':  $cursor = strtotime('+1 month', $cursor);  break;
                    case 'yearly':   $cursor = strtotime('+1 year', $cursor);   break;
                    default:         $cursor = $end_ts + 1; // break loop
                }
            }
        }

        foreach ($dates_to_show as $show_date) {
            $d = (int) date('j', strtotime($show_date));
            $meta_data       = [];
            $first_date_read = false;
            $first_time_read = false;
            foreach ($schema as $f) {
                $slug  = strtolower(preg_replace('/[^a-z]/', '', $f['label']));
                $value = get_post_meta($id, '_event_' . $slug, true);
                if ($f['type'] === 'date' && !$first_date_read) {
                    if ($value === '') $value = get_post_meta($id, '_event_startdate', true);
                    $value           = $show_date; // show the occurrence date, not original
                    $first_date_read = true;
                } elseif ($f['type'] === 'time' && !$first_time_read) {
                    if ($value === '') $value = get_post_meta($id, '_event_starttime', true);
                    if ($value === '') $value = get_post_meta($id, '_event_time', true);
                    $first_time_read = true;
                }
                $meta_data[$slug] = $value;
            }
            $events_by_day[$d][] = ['id' => $id, 'title' => get_the_title(), 'meta' => $meta_data];
        }
    }
    wp_reset_postdata();

    ob_start(); ?>
    <style>
        /* ── Calendar grid ── */
        .ivy-cal-wrap { background:#fff; border:1px solid #ddd; border-radius:12px; overflow:hidden; }
        .ivy-cal-day { background:#fff; min-height:90px; padding:8px; border:1px solid #eee; color:#000; }
        .ivy-cal-day-num { font-size:0.78rem; font-weight:700; color:#999; margin-bottom:4px; }
        .ivy-cal-day.ivy-cal-today { background:#fffbeb; }
        .ivy-cal-day.ivy-cal-today .ivy-cal-day-num { color:#d97706; }
        .ivy-cal-ev {
            background:#2e8b57; color:#fff !important; font-size:0.72rem;
            padding:3px 6px; border-radius:4px; margin-bottom:3px;
            cursor:pointer; line-height:1.3; border:none; width:100%;
            text-align:left; transition:background .15s;
        }
        .ivy-cal-ev:hover { background:#246b45; }
        .ivy-cal-dow { display:grid; grid-template-columns:repeat(7,1fr); background:#f1f5f9; }
        .ivy-cal-dow span { text-align:center; font-size:0.7rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:#94a3b8; padding:8px 0; }

        /* ── Modal overlay ── */
        .ivy-ev-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:10000; align-items:center; justify-content:center; }
        .ivy-ev-overlay.open { display:flex; }

        /* ── Panel — wide 2-col layout, no scroll ── */
        .ivy-ev-panel {
            background:#fff; color:#1e293b; border-radius:12px;
            width:95%; max-width:880px;
            position:relative;
            box-shadow:0 16px 48px rgba(0,0,0,0.25);
            animation:ivySlideUp .18s ease;
            overflow:hidden;
        }
        @keyframes ivySlideUp { from{transform:translateY(16px);opacity:0} to{transform:translateY(0);opacity:1} }

        .ivy-ev-panel-head {
            padding:14px 18px 12px;
            border-bottom:1px solid #f1f5f9;
            display:flex; align-items:center; gap:10px;
        }
        .ivy-ev-panel-head h3 { margin:0; font-size:1.05rem; font-weight:800; color:#1e293b; flex:1; line-height:1.3; }
        .ivy-ev-close { background:none; border:none; cursor:pointer; color:#94a3b8; font-size:1.3rem; line-height:1; padding:0; flex-shrink:0; transition:color .15s; }
        .ivy-ev-close:hover { color:#1e293b; }
        .ivy-ev-panel-body { padding:14px 18px 18px; }

        /* ── View mode ── */
        .ivy-ev-view-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px 16px; }
        .ivy-ev-view-grid .full-width { grid-column:1/-1; }
        .ivy-ev-field-label { font-size:0.66rem; font-weight:700; text-transform:uppercase; letter-spacing:0.8px; color:#94a3b8; margin-bottom:2px; }
        .ivy-ev-field-value { font-size:0.9rem; color:#1e293b; font-weight:500; word-break:break-word; }
        .ivy-ev-field-value.empty { color:#cbd5e1; font-style:italic; }

        /* ── Action buttons ── */
        .ivy-ev-actions { display:flex; gap:8px; margin-top:14px; }
        .ivy-ev-btn-edit { padding:8px 18px; border-radius:6px; border:none; cursor:pointer; font-size:0.85rem; font-weight:700; background:var(--ivy-action,#2c7be5); color:#fff; transition:opacity .15s; }
        .ivy-ev-btn-edit:hover { opacity:.85; }
        .ivy-ev-btn-close { padding:8px 18px; border-radius:6px; border:1px solid #e2e8f0; cursor:pointer; font-size:0.85rem; font-weight:600; background:#f8fafc; color:#475569; transition:background .15s; }
        .ivy-ev-btn-close:hover { background:#e2e8f0; }

        /* ── Edit/Add form ── */
        .ivy-ev-back { background:none; border:none; cursor:pointer; color:var(--ivy-action,#2c7be5); font-size:0.82rem; font-weight:600; padding:0; margin-bottom:10px; display:flex; align-items:center; gap:4px; }
        .ivy-ev-form-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px 14px; }
        .ivy-ev-form-grid .full-width { grid-column:1/-1; }
        .ivy-ev-form-label { font-weight:700; font-size:0.78rem; display:block; margin-bottom:4px; color:#475569; }
        .ivy-ev-form-input { width:100%; padding:6px 9px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.88rem; color:#1e293b; background:#fff; box-sizing:border-box; }
        .ivy-ev-form-input:focus { outline:none; border-color:var(--ivy-action,#2c7be5); }
        .ivy-ev-submit { width:100%; margin-top:12px; padding:10px; background:var(--ivy-action,#2c7be5); color:#fff; border:none; border-radius:8px; font-size:0.9rem; font-weight:700; cursor:pointer; transition:opacity .15s; }
        .ivy-ev-submit:hover { opacity:.88; }
    </style>

    <div class="ivy-cal-wrap" id="<?php echo esc_attr($uid); ?>">
        <!-- Header -->
        <div style="display:flex; justify-content:space-between; align-items:center; padding:14px 18px; background:#f8fafc; border-bottom:1px solid #e2e8f0;">
            <h2 style="margin:0; font-size:1.05rem; font-weight:800; color:#1e293b;"><?php echo date('F Y', $first_day); ?></h2>
            <div style="display:flex; gap:8px; align-items:center;">
                <?php if ($is_allowed) : ?>
                    <button class="ivy-ev-btn-add-new" style="padding:6px 13px; background:var(--ivy-action,#2c7be5); color:#fff; border:none; border-radius:6px; font-size:0.82rem; font-weight:700; cursor:pointer;">+ Add Event</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(add_query_arg(['ivy_m' => ($month==1?12:$month-1), 'ivy_y' => ($month==1?$year-1:$year)])); ?>" style="padding:5px 11px; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:6px; color:#475569; text-decoration:none; font-weight:700;">&larr;</a>
                <a href="<?php echo esc_url(add_query_arg(['ivy_m' => ($month==12?1:$month+1), 'ivy_y' => ($month==12?$year+1:$year)])); ?>" style="padding:5px 11px; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:6px; color:#475569; text-decoration:none; font-weight:700;">&rarr;</a>
            </div>
        </div>

        <!-- Day-of-week labels -->
        <div class="ivy-cal-dow">
            <?php foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $dow): ?>
                <span><?php echo $dow; ?></span>
            <?php endforeach; ?>
        </div>

        <!-- Grid -->
        <div style="display:grid; grid-template-columns:repeat(7,1fr);">
            <?php
            $today_str = current_time('Y-m-d');
            for ($x = 0; $x < date('w', $first_day); $x++) {
                echo '<div class="ivy-cal-day" style="background:#f9f9f9;"></div>';
            }
            for ($day = 1; $day <= date('t', $first_day); $day++) :
                $cell_date = date('Y-m-d', mktime(0,0,0,$month,$day,$year));
                $is_today  = ($cell_date === $today_str);
            ?>
                <div class="ivy-cal-day<?php echo $is_today ? ' ivy-cal-today' : ''; ?>">
                    <div class="ivy-cal-day-num"><?php echo $day; ?></div>
                    <?php if (isset($events_by_day[$day])) : foreach ($events_by_day[$day] as $e) : ?>
                        <button class="ivy-cal-ev ivy-ev-view-trigger"
                                data-event='<?php echo esc_attr(wp_json_encode($e)); ?>'>
                            <?php echo esc_html($e['title']); ?>
                        </button>
                    <?php endforeach; endif; ?>
                </div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- ── Modal ── -->
    <div class="ivy-ev-overlay ivy-ev-modal-overlay" id="<?php echo esc_attr($uid); ?>_modal" role="dialog" aria-modal="true">
        <div class="ivy-ev-panel">

            <div class="ivy-ev-panel-head">
                <h3 id="<?php echo esc_attr($uid); ?>_modal_title">Event</h3>
                <button class="ivy-ev-close ivy-ev-close-modal" aria-label="Close">&times;</button>
            </div>

            <div class="ivy-ev-panel-body">

                <!-- VIEW pane -->
                <div id="<?php echo esc_attr($uid); ?>_view_pane">
                    <div class="ivy-ev-view-grid" id="<?php echo esc_attr($uid); ?>_view_fields"></div>
                    <div class="ivy-ev-actions">
                        <?php if ($is_allowed): ?>
                            <button class="ivy-ev-btn-edit ivy-ev-switch-to-edit">✏️ Edit</button>
                        <?php endif; ?>
                        <button class="ivy-ev-btn-close ivy-ev-close-modal">Close</button>
                    </div>
                </div>

                <!-- EDIT / ADD pane -->
                <?php if ($is_allowed): ?>
                <div id="<?php echo esc_attr($uid); ?>_edit_pane" style="display:none;">
                    <button class="ivy-ev-back ivy-ev-switch-to-view">&#8592; Back</button>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="submit_front_event_v7">
                        <input type="hidden" name="event_id" id="<?php echo esc_attr($uid); ?>_ev_id" value="">
                        <?php wp_nonce_field('ivy_front_event_nonce'); ?>

                        <!-- Two-column form layout -->
                        <div style="display:grid; grid-template-columns:1fr 240px; gap:16px; align-items:start;">

                            <!-- LEFT: title + core schema fields (not role/user selectors) -->
                            <div>
                                <div style="margin-bottom:8px;">
                                    <label class="ivy-ev-form-label">Event Title <span style="color:#ef4444;">*</span></label>
                                    <input type="text" name="event_title" id="<?php echo esc_attr($uid); ?>_ev_title"
                                           class="ivy-ev-form-input" required>
                                </div>
                                <div class="ivy-ev-form-grid">
                                    <?php foreach ($schema as $f):
                                        if (in_array($f['type'], ['role_selector','user_selector'])) continue;
                                        $slug    = strtolower(preg_replace('/[^a-z]/', '', $f['label']));
                                        $req     = !empty($f['req']) ? 'required' : '';
                                        $full    = ($f['type'] === 'textarea') ? ' full-width' : '';
                                        $f_name  = ($f['type'] === 'date') ? 'f_val[startdate]'
                                                 : (($f['type'] === 'time') ? 'f_val[starttime]'
                                                 : 'f_val[' . $slug . ']');
                                        $f_class = 'ev-field-' . (($f['type']==='date') ? 'startdate' : (($f['type']==='time') ? 'starttime' : $slug));
                                    ?>
                                    <div class="<?php echo esc_attr(trim($full)); ?>">
                                        <label class="ivy-ev-form-label">
                                            <?php echo esc_html($f['label']); ?>
                                            <?php if ($req) echo '<span style="color:#ef4444;"> *</span>'; ?>
                                        </label>
                                        <?php if ($f['type'] === 'textarea'): ?>
                                            <textarea name="<?php echo $f_name; ?>" class="ivy-ev-form-input <?php echo $f_class; ?>"
                                                      rows="2" style="resize:vertical;" <?php echo $req; ?>></textarea>
                                        <?php elseif ($f['type'] === 'date'): ?>
                                            <input type="date" name="<?php echo $f_name; ?>" class="ivy-ev-form-input <?php echo $f_class; ?>" <?php echo $req; ?>>
                                        <?php elseif ($f['type'] === 'time'): ?>
                                            <input type="time" name="<?php echo $f_name; ?>" class="ivy-ev-form-input <?php echo $f_class; ?>" <?php echo $req; ?>>
                                        <?php else: ?>
                                            <input type="<?php echo esc_attr($f['type']); ?>" name="<?php echo $f_name; ?>"
                                                   class="ivy-ev-form-input <?php echo $f_class; ?>" <?php echo $req; ?>>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- RIGHT: departments, users, recurrence, submit -->
                            <div style="display:flex; flex-direction:column; gap:10px; border-left:1px solid #e2e8f0; padding-left:16px;">

                                <?php foreach ($schema as $f):
                                    if (!in_array($f['type'], ['role_selector','user_selector'])) continue;
                                    $slug    = strtolower(preg_replace('/[^a-z]/', '', $f['label']));
                                    $req     = !empty($f['req']) ? 'required' : '';
                                    $f_name  = 'f_val[' . $slug . ']';
                                    $f_class = 'ev-field-' . $slug;
                                ?>
                                <div>
                                    <label class="ivy-ev-form-label">
                                        <?php echo esc_html($f['label']); ?>
                                        <?php if ($req) echo '<span style="color:#ef4444;"> *</span>'; ?>
                                    </label>
                                    <?php if ($f['type'] === 'role_selector'): ?>
                                        <select name="<?php echo $f_name; ?>[]" class="ivy-ev-form-input <?php echo $f_class; ?>"
                                                multiple style="height:80px;" <?php echo $req; ?>>
                                            <?php foreach (ivy_audience_choices() as $rid => $rname): ?>
                                                <option value="<?php echo esc_attr($rid); ?>"><?php echo esc_html($rname); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <p style="margin:2px 0 0; font-size:0.7rem; color:#94a3b8;">Ctrl/Cmd for multiple</p>
                                    <?php else: ?>
                                        <select name="<?php echo $f_name; ?>" class="ivy-ev-form-input <?php echo $f_class; ?>" <?php echo $req; ?>>
                                            <option value="">Select user…</option>
                                            <?php foreach (get_users(['orderby'=>'display_name']) as $u): ?>
                                                <option value="<?php echo $u->ID; ?>"><?php echo esc_html($u->display_name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>

                                <div style="border-top:1px solid #e2e8f0; padding-top:10px;">
                                    <label class="ivy-ev-form-label">Repeats</label>
                                    <select name="f_val[recurrence]" id="<?php echo esc_attr($uid); ?>_recur" class="ivy-ev-form-input">
                                        <option value="">Does not repeat</option>
                                        <option value="weekly">Weekly</option>
                                        <option value="biweekly">Every 2 Weeks</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="yearly">Yearly</option>
                                    </select>
                                </div>
                                <div id="<?php echo esc_attr($uid); ?>_recur_end_wrap" style="display:none;">
                                    <label class="ivy-ev-form-label">Repeat Until</label>
                                    <input type="date" name="f_val[recur_end]" id="<?php echo esc_attr($uid); ?>_recur_end"
                                           class="ivy-ev-form-input">
                                </div>

                                <button type="submit" class="ivy-ev-submit" style="margin-top:auto;">Save Event</button>
                            </div>

                        </div><!-- /two-col -->
                    </form>
                </div>
                <?php endif; ?>

            </div><!-- /panel-body -->
        </div><!-- /panel -->
    </div><!-- /overlay -->

    <script>
    (function() {
        var wrap      = document.getElementById('<?php echo esc_js($uid); ?>');
        var overlay   = document.getElementById('<?php echo esc_js($uid); ?>_modal');
        var titleEl   = document.getElementById('<?php echo esc_js($uid); ?>_modal_title');
        var viewPane  = document.getElementById('<?php echo esc_js($uid); ?>_view_pane');
        var editPane  = document.getElementById('<?php echo esc_js($uid); ?>_edit_pane');
        var viewFields= document.getElementById('<?php echo esc_js($uid); ?>_view_fields');
        var evIdInput = document.getElementById('<?php echo esc_js($uid); ?>_ev_id');
        var evTitle   = document.getElementById('<?php echo esc_js($uid); ?>_ev_title');
        var recurSel  = document.getElementById('<?php echo esc_js($uid); ?>_recur');
        var recurEnd  = document.getElementById('<?php echo esc_js($uid); ?>_recur_end_wrap');
        var isAllowed = <?php echo $is_allowed ? 'true' : 'false'; ?>;
        var schema    = <?php echo wp_json_encode(array_map(function($f) {
            $slug = strtolower(preg_replace('/[^a-z]/', '', $f['label']));
            return ['slug' => $slug, 'label' => $f['label'], 'type' => $f['type']];
        }, $schema)); ?>;

        var currentEvent = null;

        // Show/hide "Repeat Until" based on recurrence selection
        if (recurSel && recurEnd) {
            recurSel.addEventListener('change', function() {
                recurEnd.style.display = this.value ? 'block' : 'none';
            });
        }

        function formatValue(val, type) {
            if (!val || val === '') return null;
            if (type === 'date') { var d = new Date(val + 'T00:00:00'); return d.toLocaleDateString('en-US', {weekday:'long', year:'numeric', month:'long', day:'numeric'}); }
            if (type === 'time') { var parts = val.split(':'), h = parseInt(parts[0], 10), m = parts[1], ampm = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12; return h + ':' + m + ' ' + ampm; }
            return val;
        }

        function openOverlay() { overlay.classList.add('open'); document.body.style.overflow = 'hidden'; }
        function closeOverlay() { overlay.classList.remove('open'); document.body.style.overflow = ''; currentEvent = null; }

        function showView(evData) {
            currentEvent = evData;
            titleEl.textContent = evData.title;
            viewFields.innerHTML = '';
            schema.forEach(function(f) {
                if (f.type === 'role_selector') return;
                var val       = evData.meta[f.slug];
                var formatted = formatValue(val, f.type);
                var isFull    = (f.type === 'textarea' || !formatted) ? ' full-width' : '';
                var div       = document.createElement('div');
                div.className = isFull;
                div.innerHTML = '<div class="ivy-ev-field-label">' + f.label + '</div>'
                              + '<div class="ivy-ev-field-value' + (!formatted ? ' empty' : '') + '">'
                              + (formatted ? formatted.replace(/\n/g,'<br>') : '—') + '</div>';
                viewFields.appendChild(div);
            });
            viewPane.style.display = 'block';
            if (editPane) editPane.style.display = 'none';
            openOverlay();
        }

        function showEdit(evData) {
            if (!isAllowed || !editPane) return;
            evIdInput.value     = evData ? evData.id : '';
            evTitle.value       = evData ? evData.title : '';
            titleEl.textContent = evData ? 'Edit Event' : 'Add Event';

            schema.forEach(function(f) {
                var cls = 'ev-field-' + (f.type === 'date' ? 'startdate' : (f.type === 'time' ? 'starttime' : f.slug));
                var el  = editPane.querySelector('.' + cls);
                if (!el) return;
                var val = evData ? (evData.meta[f.slug] || '') : '';
                if (el.tagName === 'SELECT' && el.multiple) {
                    var vals = Array.isArray(val) ? val : [val];
                    Array.from(el.options).forEach(function(opt) { opt.selected = vals.indexOf(opt.value) > -1; });
                } else {
                    el.value = val;
                }
            });

            // Reset recurrence fields
            if (recurSel) recurSel.value = '';
            if (recurEnd) recurEnd.style.display = 'none';

            viewPane.style.display = 'none';
            editPane.style.display = 'block';
            openOverlay();
        }

        // Click event pill → view modal
        wrap.querySelectorAll('.ivy-ev-view-trigger').forEach(function(btn) {
            btn.addEventListener('click', function() { showView(JSON.parse(this.dataset.event)); });
        });

        // Close buttons
        overlay.querySelectorAll('.ivy-ev-close-modal').forEach(function(btn) {
            btn.addEventListener('click', closeOverlay);
        });
        overlay.addEventListener('click', function(e) { if (e.target === overlay) closeOverlay(); });
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeOverlay(); });

        // Switch to edit / back to view
        if (isAllowed && editPane) {
            overlay.querySelectorAll('.ivy-ev-switch-to-edit').forEach(function(btn) {
                btn.addEventListener('click', function() { if (currentEvent) showEdit(currentEvent); });
            });
            overlay.querySelectorAll('.ivy-ev-switch-to-view').forEach(function(btn) {
                btn.addEventListener('click', function() { if (currentEvent) showView(currentEvent); });
            });

            // Add new event button
            var addBtn = wrap.querySelector('.ivy-ev-btn-add-new');
            if (addBtn) addBtn.addEventListener('click', function() { showEdit(null); });
        }
    })();
    </script>
    <?php return ob_get_clean();
});