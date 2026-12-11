<?php
/**
 * Shortcode: [ivy_docs_by_dept]
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('ivy_docs_by_dept', function() {
    $users = get_users([
        'role__in' => ['docs_editor'],
        'orderby'  => 'display_name',
    ]);
    if (empty($users)) {
        return '<p style="color:#888; font-style:italic;">No Documentation Editors found.</p>';
    }
    $excluded_roles = [
        'docs_editor', 'ivy_employee', 'team_member', 'employee_engagement',
        'employeeengagement', 'fools', 'administrator', 'subscriber'
    ];
    $departments = [];
    $use_depts = function_exists('ivy_dept_is_active') && ivy_dept_is_active();
    foreach ($users as $user) {
        if ($use_depts) {
            // Departments (core/departments.php) — someone in two shows under both
            $names = array_map('ivy_dept_name', ivy_user_departments($user->ID));
            if (!$names) $names = ['General'];
        } else {
            $dept_roles = array_diff($user->roles, $excluded_roles);
            $raw_dept   = !empty($dept_roles) ? reset($dept_roles) : 'general';
            $names      = [ucwords(str_replace(['_', '-'], ' ', $raw_dept))];
        }
        foreach ($names as $dept_name) {
            $departments[$dept_name][] = [
                'name'  => $user->display_name,
                'email' => $user->user_email,
            ];
        }
    }
    ksort($departments);
    $output  = '<div class="ivy-dept-grid" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:30px;margin-top:30px;align-items:start;">';
    foreach ($departments as $dept => $staff) {
        $output .= '<div style="margin-bottom:25px;">';
        $output .= '<h3 style="margin:0 0 8px 0;font-size:20px;color:#1d2327;text-transform:uppercase;letter-spacing:0.05em;border-bottom:1px solid #dcdcde;padding-bottom:3px;">' . esc_html($dept) . '</h3>';
        $output .= '<ul style="list-style:none;margin:0;padding:0;">';
        foreach ($staff as $person) {
            $output .= '<li style="padding:5px 0;font-size:18px;color:#2c3338;">';
            $output .= '<strong style="font-weight:500;">' . esc_html($person['name']) . '</strong>';
            $output .= ' <span style="color:#2c3338;font-size:16px;margin-left:8px;">- ' . esc_html($person['email']) . '</span>';
            $output .= '</li>';
        }
        $output .= '</ul></div>';
    }
    $output .= '</div>';
    return $output;
});
