<?php
/**
 * Shortcode: [employee_directory]
 *
 * Reads the saved copy of the BambooHR directory (features/employee-directory/
 * store.php), refreshed daily at 6:00 AM by the BambooHR sync. It never calls
 * BambooHR itself, so the page keeps working when BambooHR is down.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('employee_directory', function() {
    $snap      = ivy_directory_get_snapshot();
    $employees = $snap['employees'];

    if (empty($employees)) {
        $msg = '<p>The employee directory hasn\'t been loaded from BambooHR yet.</p>';
        if (current_user_can('manage_options')) {
            $status = ivy_directory_get_status();
            if (!empty($status['last_error'])) {
                $msg .= '<p><em>Last attempt failed: ' . esc_html($status['last_error']) . '</em></p>';
            }
            $msg .= '<p><a href="' . esc_url(admin_url('tools.php?page=ivyweb-bamboo-sync')) . '">Run the BambooHR sync now</a></p>';
        }
        return $msg;
    }

    $departments = array_unique(array_filter(array_column($employees, 'department')));
    sort($departments);

    ob_start(); ?>
    <style>
        .bamboo-controls{display:flex;gap:15px;margin-bottom:25px;flex-wrap:wrap;}
        .bamboo-search,.bamboo-filter{padding:10px;border:1px solid #ccc;border-radius:5px;flex-grow:1;}
        .bamboo-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:20px;}
        .emp-card{background:#fff;border:1px solid #eaeaea;padding:20px;text-align:center;border-radius:12px;transition:transform 0.2s;box-shadow:0 2px 5px rgba(0,0,0,.05);}
        .emp-card:hover{transform:translateY(-5px);box-shadow:0 5px 15px rgba(0,0,0,.1);}
        .emp-card img,.emp-initials{border-radius:50%;margin:0 auto 12px;width:90px;height:90px;object-fit:cover;background:#f9f9f9;border:3px solid #f0f0f0;box-sizing:border-box;}
        .emp-card img{display:block;}
        .emp-initials{display:flex;align-items:center;justify-content:center;background:#e4e9ee;color:#556;font-size:1.6em;font-weight:700;letter-spacing:.5px;}
        .emp-name{font-weight:700;display:block;color:#333;font-size:1.1em;margin-bottom:4px;}
        .emp-title{font-size:.85em;color:#666;font-style:italic;line-height:1.2;display:block;min-height:2.4em;}
        .emp-dept{margin-top:10px;display:inline-block;padding:3px 10px;background:#f0f4f8;color:#555;font-size:.75em;border-radius:20px;text-transform:uppercase;letter-spacing:.5px;}
        .emp-email{display:block;margin-top:8px;font-size:.8em;color:#0073aa;text-decoration:none;word-break:break-all;}
        .emp-email:hover{text-decoration:underline;}
        .bamboo-hidden{display:none!important;}
        .bamboo-updated{margin-top:20px;font-size:.8em;color:#888;text-align:right;}
    </style>
    <div class="bamboo-container">
        <div class="bamboo-controls">
            <input type="text" id="directorySearch" class="bamboo-search" placeholder="Search by name or title...">
            <select id="directoryFilter" class="bamboo-filter">
                <option value="">All Departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo esc_attr($dept); ?>"><?php echo esc_html($dept); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="bamboo-grid" id="employeeGrid">
            <?php foreach ($employees as $emp):
                $initials = strtoupper(
                    mb_substr($emp['firstName'] ?: $emp['displayName'], 0, 1) .
                    mb_substr($emp['lastName'], 0, 1)
                );
            ?>
            <div class="emp-card"
                 data-bamboo-id="<?php echo esc_attr($emp['id']); ?>"
                 data-name="<?php echo esc_attr(strtolower($emp['displayName'])); ?>"
                 data-title="<?php echo esc_attr(strtolower($emp['jobTitle'])); ?>"
                 data-dept="<?php echo esc_attr($emp['department']); ?>">
                <?php if (!empty($emp['photo'])): ?>
                    <img src="<?php echo esc_url($emp['photo']); ?>" loading="lazy" alt="">
                <?php else: ?>
                    <div class="emp-initials" aria-hidden="true"><?php echo esc_html($initials); ?></div>
                <?php endif; ?>
                <span class="emp-name"><?php echo esc_html($emp['displayName']); ?></span>
                <span class="emp-title"><?php echo esc_html($emp['jobTitle']); ?></span>
                <span class="emp-dept"><?php echo esc_html($emp['department']); ?></span>
                <?php if (!empty($emp['workEmail'])): ?>
                    <a href="mailto:<?php echo esc_attr($emp['workEmail']); ?>" class="emp-email"><?php echo esc_html($emp['workEmail']); ?></a>
                <?php endif; ?>
                <?php echo apply_filters('ivy_directory_card_extra', '', $emp); // Other features (e.g. Operator's Manuals) add to the card here. ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($snap['synced_at'])): ?>
            <div class="bamboo-updated">Updated from BambooHR <?php echo esc_html(wp_date('M j, g:i A', $snap['synced_at'])); ?></div>
        <?php endif; ?>
    </div>
    <script>
    (function() {
        var search = document.getElementById('directorySearch');
        var filter = document.getElementById('directoryFilter');
        var cards  = document.querySelectorAll('.emp-card');
        function run() {
            var q    = search.value.toLowerCase();
            var dept = filter.value;
            cards.forEach(function(c) {
                var match = (!q || c.dataset.name.includes(q) || c.dataset.title.includes(q))
                         && (!dept || c.dataset.dept === dept);
                c.classList.toggle('bamboo-hidden', !match);
            });
        }
        search.addEventListener('input', run);
        filter.addEventListener('change', run);
    })();
    </script>
    <?php
    return ob_get_clean();
});
