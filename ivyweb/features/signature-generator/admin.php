<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Register settings for the Signature Generator.
 */
function isg_register_settings() {
    register_setting( 'isg_options_group', 'isg_companies' );
    register_setting( 'isg_options_group', 'isg_awards' );
    register_setting( 'isg_options_group', 'isg_departments' );
    register_setting( 'isg_options_group', 'isg_titles' );
}
add_action( 'admin_init', 'isg_register_settings' );

/**
 * Add the management page to the IvyWeb Settings Menu.
 */

function isg_add_admin_menu() {
    add_submenu_page(
        'ivyweb-office',
        'Email Signature Generator',
        'Signature Gen',
        'ivy_admin_access',
        'ivy-signature-generator',
        'isg_settings_page_html'
    );
}
// Priority 20 — 'ivyweb-office' registers at priority 11 (core/settings.php).
// Registering at the default priority (10) ran before Office existed as a
// real top-level page, producing the wrong internal page hook — symptom:
// visiting admin.php?page=ivy-signature-generator directly gives
// WordPress's generic "Sorry, you are not allowed to access this page."
// (same bug already diagnosed/fixed this way elsewhere, e.g. mrb-admin.php
// and bulk-import.php). Found 2026-09-22 while auditing Office for 404s.
add_action('admin_menu', 'isg_add_admin_menu', 20);

/**
 * The Admin Page UI.
 */
function isg_settings_page_html() {
    if ( ! current_user_can( 'ivy_admin_access' ) ) return;

    $get_data = function($opt) {
        $val = get_option($opt, []);
        return is_string($val) ? json_decode($val, true) : $val;
    };

    $companies   = $get_data('isg_companies') ?: [];
    $awards      = $get_data('isg_awards') ?: [];
    $departments = $get_data('isg_departments') ?: [];
    $titles      = $get_data('isg_titles') ?: [];
    ?>
    <style>
        .isg-admin-wrap { max-width: 1000px; margin-top: 20px; font-family: sans-serif; }
        .isg-section { background: #fff; border: 1px solid #e6e6e6; padding: 22px; margin-bottom: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,.04); }
        .isg-item-list { list-style: none; padding: 0; }
        .isg-item-list li { padding: 12px 14px; border: 1px solid #f0f0f0; margin-bottom: 8px; border-left: 4px solid #ced220; border-radius: 6px; background: #f9f9f9; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .isg-fields { padding: 15px; background: #fff; border: 1px solid #ddd; margin-top: 10px; width: 100%; box-sizing: border-box; }
        .isg-fields label { display: block; font-weight: bold; margin: 10px 0 5px; }
        .isg-fields input { width: 100%; max-width: 450px; padding: 8px; border: 1px solid #ccc; border-radius: 3px; }
        .isg-btn-group { display: flex; gap: 5px; }
        .description { color: #666; font-style: italic; margin-bottom: 15px; }
        .award-preview { height: 40px; margin-right: 10px; vertical-align: middle; }
    </style>

    <div class="wrap isg-admin-wrap">
        <h1>Ivy Signature Settings</h1>
        
        <div class="isg-section">
            <h3>Manage Job Titles</h3>
            <ul class="isg-item-list">
                <?php if($titles): foreach($titles as $id => $t): ?>
                    <li>
                        <span><?php echo esc_html($t['titleName']); ?></span>
                        <button class="remove-item-button button" data-section="titles" data-id="<?php echo $id; ?>">Remove</button>
                    </li>
                <?php endforeach; else: echo "<li>No titles added yet.</li>"; endif; ?>
            </ul>
            <button class="button button-primary" onclick="jQuery('#new-title-box').slideToggle()">+ Add Title</button>
            <div id="new-title-box" class="isg-fields" style="display:none;">
                <input type="text" name="titleName" placeholder="e.g. Sales Manager">
                <button class="isg-add-new button button-primary" data-section="titles">Save Title</button>
            </div>
        </div>

        <div class="isg-section">
            <h3>Manage Companies</h3>
            <ul class="isg-item-list">
                <?php if($companies): foreach($companies as $id => $c): ?>
                    <li>
                        <strong><?php echo esc_html($c['companyName']); ?></strong>
                        <div class="isg-btn-group">
                            <button class="isg-edit-button button" data-section="companies" data-id="<?php echo $id; ?>">Edit</button>
                            <button class="remove-item-button button" data-section="companies" data-id="<?php echo $id; ?>">Remove</button>
                        </div>
                        <div id="isg-companies-fields-<?php echo $id; ?>" class="isg-fields" style="display:none;">
                            <label>Company Name</label><input type="text" name="companyName" value="<?php echo esc_attr($c['companyName']); ?>">
                            <label>Logo URL</label><input type="text" name="logoImg" value="<?php echo esc_attr($c['logoImg']); ?>">
                            <label>Website URL</label><input type="text" name="logoLink" value="<?php echo esc_attr($c['logoLink']); ?>">
                            <label>Address Line 1</label><input type="text" name="address_line1" value="<?php echo esc_attr($c['address_line1']); ?>">
                            <label>Address Line 2</label><input type="text" name="address_line2" value="<?php echo esc_attr($c['address_line2']); ?>">
                        </div>
                    </li>
                <?php endforeach; endif; ?>
            </ul>
            <button class="button button-primary" onclick="jQuery('#new-comp-box').slideToggle()">+ Add Company</button>
            <div id="new-comp-box" class="isg-fields" style="display:none;">
                <input type="text" name="companyName" placeholder="Company Name">
                <input type="text" name="logoImg" placeholder="Logo Image URL">
                <input type="text" name="logoLink" placeholder="Website URL">
                <input type="text" name="address_line1" placeholder="Address 1">
                <input type="text" name="address_line2" placeholder="Address 2">
                <button class="isg-add-new button button-primary" data-section="companies">Save Company</button>
            </div>
        </div>

        <div class="isg-section">
            <h3>Manage Awards</h3>
            <ul class="isg-item-list">
                <?php if($awards): foreach($awards as $id => $a): ?>
                    <li>
                        <span>
                            <?php if(!empty($a['awardImg'])): ?>
                                <img src="<?php echo esc_url($a['awardImg']); ?>" class="award-preview">
                            <?php endif; ?>
                            <strong><?php echo esc_html($a['awardName'] ?? 'Unnamed Award'); ?></strong>
                        </span>
                        <div class="isg-btn-group">
                            <button class="isg-edit-button button" data-section="awards" data-id="<?php echo $id; ?>">Edit</button>
                            <button class="remove-item-button button" data-section="awards" data-id="<?php echo $id; ?>">Remove</button>
                        </div>
                        <div id="isg-awards-fields-<?php echo $id; ?>" class="isg-fields" style="display:none;">
                            <label>Internal Name</label><input type="text" name="awardName" value="<?php echo esc_attr($a['awardName'] ?? ''); ?>">
                            <label>Award Image URL</label><input type="text" name="awardImg" value="<?php echo esc_attr($a['awardImg'] ?? ''); ?>">
                            <label>Alt Text</label><input type="text" name="awardAlt" value="<?php echo esc_attr($a['awardAlt'] ?? 'Award Icon'); ?>">
                        </div>
                    </li>
                <?php endforeach; endif; ?>
            </ul>
            <button class="button button-primary" onclick="jQuery('#new-award-box').slideToggle()">+ Add Award</button>
            <div id="new-award-box" class="isg-fields" style="display:none;">
                <input type="text" name="awardName" placeholder="Award Name">
                <input type="text" name="awardImg" placeholder="Award Image URL">
                <input type="text" name="awardAlt" placeholder="Alt Text">
                <button class="isg-add-new button button-primary" data-section="awards">Save Award</button>
            </div>
        </div>

        <div class="isg-section">
            <h3>Manage Departments</h3>
            <ul class="isg-item-list">
                <?php if($departments): foreach($departments as $id => $d): ?>
                    <li>
                        <strong><?php echo esc_html($d['shortcode']); ?></strong>
                        <div class="isg-btn-group">
                            <button class="isg-edit-button button" data-section="departments" data-id="<?php echo $id; ?>">Edit</button>
                            <button class="remove-item-button button" data-section="departments" data-id="<?php echo $id; ?>">Remove</button>
                        </div>
                        <div id="isg-departments-fields-<?php echo $id; ?>" class="isg-fields" style="display:none;">
                            <label>Department Name</label><input type="text" name="shortcode" value="<?php echo esc_attr($d['shortcode']); ?>">
                            <label>Primary Phone</label><input type="text" name="phone1" value="<?php echo esc_attr($d['phone1']); ?>">
                            <label>Secondary Phone</label><input type="text" name="phone2" value="<?php echo esc_attr($d['phone2']); ?>">
                        </div>
                    </li>
                <?php endforeach; endif; ?>
            </ul>
            <button class="button button-primary" onclick="jQuery('#new-dept-box').slideToggle()">+ Add Department</button>
            <div id="new-dept-box" class="isg-fields" style="display:none;">
                <input type="text" name="shortcode" placeholder="e.g. Technical Support">
                <input type="text" name="phone1" placeholder="Primary Phone">
                <input type="text" name="phone2" placeholder="Secondary Phone">
                <button class="isg-add-new button button-primary" data-section="departments">Save Department</button>
            </div>
        </div>
    </div>

    <script>
        jQuery(document).ready(function($){
            const ajaxNonce = '<?php echo wp_create_nonce("isg-update-nonce"); ?>';

            $('.isg-edit-button').on('click', function(){
                const $btn = $(this), section = $btn.data('section'), id = $btn.data('id');
                const $container = $('#isg-' + section + '-fields-' + id);
                if ($btn.text() === 'Edit') { $btn.text('Save').addClass('button-primary'); $container.slideDown(); }
                else {
                    let data = { action: 'isg_update_settings', _ajax_nonce: ajaxNonce, section: section, id: id };
                    $container.find('input').each(function(){ data[$(this).attr('name')] = $(this).val(); });
                    $.post(ajaxurl, data, function(res) { if(res.success) location.reload(); });
                }
            });

            $('.isg-add-new').on('click', function(){
                const $btn = $(this), section = $btn.data('section'), $fields = $btn.closest('.isg-fields');
                let data = { action: 'isg_update_settings', _ajax_nonce: ajaxNonce, section: section, id: 'new' };
                $fields.find('input').each(function(){ data[$(this).attr('name')] = $(this).val(); });
                $.post(ajaxurl, data, function(res) { if(res.success) location.reload(); });
            });

            $('.remove-item-button').on('click', function(){
                if(!confirm('Delete this item?')) return;
                const data = { action: 'isg_update_settings', _ajax_nonce: ajaxNonce, section: $(this).data('section'), id: $(this).data('id'), remove: 'true' };
                $.post(ajaxurl, data, function(res) { if(res.success) location.reload(); });
            });
        });
    </script>
    <?php
}

add_action('admin_enqueue_scripts', function($hook){ 
    if(strpos($hook, 'ivy-signature-generator') !== false) wp_enqueue_script('jquery'); 
});