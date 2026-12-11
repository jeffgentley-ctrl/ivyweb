<?php
/**
 * Settings page: rotation duration + WYSIWYG form builder.
 *
 * Field data is stored as a re-indexed array of field definitions:
 *   ivy_hauler_fields => [
 *     0 => [ 'key' => 'company_name', 'label' => 'Company Name', 'type' => 'text', 'required' => 1 ],
 *     1 => [ 'key' => 'image_1',      'label' => 'Photo',         'type' => 'image','required' => 0 ],
 *     ...
 *   ]
 */
if ( class_exists( 'Ivy_Hauler_Settings' ) ) return;

class Ivy_Hauler_Settings {

    const ALLOWED_TYPES = array( 'text', 'email', 'tel', 'url', 'number', 'date', 'image' );

    // Human-readable labels for the type dropdown
    private static $type_labels = array(
        'text'   => 'Text',
        'email'  => 'Email',
        'tel'    => 'Phone',
        'url'    => 'URL',
        'number' => 'Number',
        'date'   => 'Date',
        'image'  => 'Image',
    );

    public function __construct() {
        add_action( 'admin_menu',  array( $this, 'add_settings_page' ) );
        add_action( 'admin_init',  array( $this, 'register_settings' ) );
        add_action( 'admin_post_ivy_hauler_rotate_now',   array( $this, 'handle_rotate_now' ) );
        add_action( 'admin_post_ivy_hauler_reset_stats',  array( $this, 'handle_reset_stats' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
    }

    /* ── Enqueue ────────────────────────────────────────────────────────── */

    public function enqueue( $hook ) {
        if ( false === strpos( $hook, 'ivy-hauler-settings' ) ) return;
        wp_enqueue_script( 'jquery-ui-sortable' );
        wp_enqueue_script(
            'ivy-hauler-admin',
            IVY_HAULER_URL . 'assets/js/admin.js',
            array( 'jquery', 'jquery-ui-sortable' ),
            '2.4.0',
            true
        );
        // Front-end card styles, reused so the live preview in Card Appearance
        // matches the real spotlight card exactly (same classes, same CSS vars).
        wp_enqueue_style( 'ivy-hauler-front', IVY_HAULER_URL . 'assets/css/frontend.css', array(), '2.5.0' );
        wp_enqueue_style( 'ivy-hauler-admin', IVY_HAULER_URL . 'assets/css/admin.css', array( 'ivy-hauler-front' ), '2.4.0' );

        // Reserved field keys, so the form builder can warn in real time when
        // a custom field's key collides with a built-in one (it would
        // otherwise be silently dropped on render/save — see sanitize_fields()).
        wp_localize_script( 'ivy-hauler-admin', 'ivyHaulerAdmin', array(
            'hardcodedKeys' => array_values( Ivy_Hauler_Meta_Fields::HARDCODED ),
        ) );
    }

    /* ── Settings API ───────────────────────────────────────────────────── */

    public function register_settings() {
        register_setting(
            'ivy_hauler_options_group',
            'ivy_hauler_fields',
            array( 'sanitize_callback' => array( $this, 'sanitize_fields' ) )
        );
        register_setting(
            'ivy_hauler_options_group',
            'ivy_hauler_duration',
            array( 'sanitize_callback' => 'absint' )
        );
        register_setting(
            'ivy_hauler_options_group',
            'ivy_hauler_features',
            array( 'sanitize_callback' => array( $this, 'sanitize_features' ) )
        );
        register_setting(
            'ivy_hauler_options_group',
            'ivy_hauler_styles',
            array( 'sanitize_callback' => array( $this, 'sanitize_styles' ) )
        );
        register_setting(
            'ivy_hauler_options_group',
            'ivy_hauler_rotation_order',
            array( 'sanitize_callback' => array( $this, 'sanitize_rotation_order' ) )
        );
    }

    public function sanitize_rotation_order( $input ) {
        if ( ! is_array( $input ) ) return array();
        return array_values( array_map( 'absint', $input ) );
    }

    public function sanitize_styles( $input ) {
        $d     = ivy_hauler_default_styles();
        $clean = array();
        $clean['logo_max_width'] = max( 40,  min( 400, (int) ( isset( $input['logo_max_width'] ) ? $input['logo_max_width'] : $d['logo_max_width'] ) ) );
        $clean['name_font_size'] = max( 12,  min( 72,  (int) ( isset( $input['name_font_size'] ) ? $input['name_font_size'] : $d['name_font_size'] ) ) );
        $clean['radius']         = max( 0,   min( 40,  (int) ( isset( $input['radius'] )         ? $input['radius']         : $d['radius'] ) ) );
        foreach ( array( 'accent', 'card_bg', 'label_color' ) as $k ) {
            $v          = isset( $input[ $k ] ) ? sanitize_hex_color( $input[ $k ] ) : null;
            $clean[ $k ] = $v ? $v : $d[ $k ];
        }
        return $clean;
    }

    public function sanitize_features( $input ) {
        $defaults = ivy_hauler_default_features();
        $clean    = array();
        foreach ( array_keys( $defaults ) as $key ) {
            $clean[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
        }
        return $clean;
    }

    public function sanitize_fields( $input ) {
        if ( ! is_array( $input ) ) return array();
        $clean = array();

        // Reserve the hard-coded field keys up front so a custom field can
        // never silently collide with one — Ivy_Hauler_Meta_Fields excludes
        // any custom field whose key matches a hard-coded key when rendering
        // and saving, so without this a colliding field would save here but
        // then never actually appear or store data anywhere.
        $seen_keys = Ivy_Hauler_Meta_Fields::HARDCODED;

        foreach ( $input as $field ) {
            if ( empty( $field['key'] ) ) continue;

            $key = sanitize_key( $field['key'] );
            if ( empty( $key ) ) continue;

            // Ensure unique keys — append _2, _3 etc. if duplicated or if it
            // collides with a hard-coded key.
            $base = $key;
            $i    = 2;
            while ( in_array( $key, $seen_keys, true ) ) {
                $key = $base . '_' . $i++;
            }
            $seen_keys[] = $key;

            $raw_type = isset( $field['type'] ) ? $field['type'] : '';
            $type     = in_array( $raw_type, self::ALLOWED_TYPES, true ) ? $raw_type : 'text';

            $clean[] = array(
                'key'      => $key,
                'label'    => sanitize_text_field( isset( $field['label'] ) ? $field['label'] : '' ),
                'type'     => $type,
                'required' => ! empty( $field['required'] ) ? 1 : 0,
            );
        }
        return $clean;
    }

    /* ── Menu ───────────────────────────────────────────────────────────── */

    public function add_settings_page() {
        add_submenu_page(
            'edit.php?post_type=hauler',
            'Hauler Settings',
            'Settings',
            'manage_options',
            'ivy-hauler-settings',
            array( $this, 'render_settings_page' )
        );
    }

    /* ── Manual rotate handler ──────────────────────────────────────────── */

    public function handle_reset_stats() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        check_admin_referer( 'ivy_hauler_reset_stats' );

        global $wpdb;

        // Clear view tracking table
        $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}hauler_views" );

        // Clear reactions post meta
        $wpdb->delete( $wpdb->postmeta, array( 'meta_key' => 'ivy_hauler_reactions' ) );

        // Reset rotation so next visit picks fresh
        delete_option( 'ivy_hauler_current' );

        wp_redirect( add_query_arg( array(
            'post_type'   => 'hauler',
            'page'        => 'ivy-hauler-settings',
            'stats-reset' => '1',
        ), admin_url( 'edit.php' ) ) );
        exit;
    }

    public function handle_rotate_now() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        check_admin_referer( 'ivy_hauler_rotate_now' );
        Ivy_Hauler_Rotation::force_advance();
        wp_redirect( add_query_arg( array(
            'post_type' => 'hauler',
            'page'      => 'ivy-hauler-settings',
            'rotated'   => '1',
        ), admin_url( 'edit.php' ) ) );
        exit;
    }

    /* ── Render ─────────────────────────────────────────────────────────── */

    public function render_settings_page() {
        $fields   = get_option( 'ivy_hauler_fields', array() );
        $duration = max( 1, (int) get_option( 'ivy_hauler_duration', 7 ) );
        $current  = get_option( 'ivy_hauler_current', array() );
        $features = get_option( 'ivy_hauler_features', ivy_hauler_default_features() );
        if ( ! is_array( $features ) ) $features = ivy_hauler_default_features();

        $feature_labels = array(
            'engagement'       => array(
                'label' => 'Engagement Tracking',
                'desc'  => 'View counts, fire reaction button, and personal progress bar. Enables <code>[hauler_leaderboard]</code>.',
            ),
            'leaderboard'      => array(
                'label' => 'View Leaderboard',
                'desc'  => 'Shows <code>[hauler_leaderboard]</code> — ranked list of who has viewed the most profiles. Requires Engagement.',
            ),
            'mini_card'        => array(
                'label' => 'Mini Card',
                'desc'  => 'Enables <code>[hauler_mini]</code> shortcode — compact spotlight card for your front page.',
            ),
        );

        $current_title = '';
        $days_elapsed  = 0;
        $days_left     = $duration;

        if ( ! empty( $current['post_id'] ) ) {
            $current_title = get_the_title( (int) $current['post_id'] );
            if ( ! empty( $current['start'] ) ) {
                $days_elapsed = (int) floor( ( time() - (int) $current['start'] ) / DAY_IN_SECONDS );
                $days_left    = max( 0, $duration - $days_elapsed );
            }
        }

        $styles = get_option( 'ivy_hauler_styles', ivy_hauler_default_styles() );
        if ( ! is_array( $styles ) ) $styles = ivy_hauler_default_styles();
        $ds = ivy_hauler_default_styles();
        ?>
        <div class="wrap ivy-hauler-settings">
            <h1>Hauler Spotlight Settings</h1>

            <?php if ( ! empty( $_GET['rotated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Spotlight advanced to the next hauler.</p></div>
            <?php endif; ?>

            <?php if ( ! empty( $_GET['settings-updated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
            <?php endif; ?>

            <?php if ( ! empty( $_GET['stats-reset'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>All stats and engagement data have been cleared.</p></div>
            <?php endif; ?>

            <!-- ── Current spotlight status ── -->
            <div class="ivy-status-box">
                <h2>Current Spotlight</h2>
                <?php if ( $current_title ) : ?>
                    <p>Now showing: <strong><?php echo esc_html( $current_title ); ?></strong></p>
                    <p>
                        <?php echo (int) $days_elapsed; ?> day<?php echo 1 !== $days_elapsed ? 's' : ''; ?> elapsed
                        &mdash;
                        <?php echo (int) $days_left; ?> day<?php echo 1 !== $days_left ? 's' : ''; ?> remaining before automatic rotation.
                    </p>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                        <input type="hidden" name="action" value="ivy_hauler_rotate_now">
                        <?php wp_nonce_field( 'ivy_hauler_rotate_now' ); ?>
                        <button type="submit" class="button button-secondary">Rotate Now →</button>
                    </form>
                <?php else : ?>
                    <p>No spotlight is active. Publish at least one Hauler to get started.</p>
                <?php endif; ?>

                <p style="margin-top:14px">
                    Use shortcode <code>[hauler_spotlight]</code> on any page to display the current spotlight.
                </p>
            </div>

            <!-- ── Main settings form ── -->
            <form method="post" action="options.php" id="ivy-settings-form">
                <?php settings_fields( 'ivy_hauler_options_group' ); ?>

                <h2>Rotation Duration</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="ivy_hauler_duration">Days per Spotlight</label></th>
                        <td>
                            <input type="number" id="ivy_hauler_duration" name="ivy_hauler_duration"
                                   value="<?php echo (int) $duration; ?>" min="1" max="365"
                                   style="width:80px"> days
                            <p class="description">How many days each hauler stays in the spotlight before the next one takes over.</p>
                        </td>
                    </tr>
                </table>

                <!-- ── Features ── -->
                <h2 style="margin-top:28px">Features</h2>
                <p>Turn features on or off. You can always re-enable them later — no data is deleted when a feature is turned off.</p>
                <table class="form-table">
                    <?php foreach ( $feature_labels as $fkey => $fdata ) :
                        $enabled = ! isset( $features[ $fkey ] ) || ! empty( $features[ $fkey ] );
                    ?>
                    <tr>
                        <th scope="row">
                            <label for="ivy_feature_<?php echo esc_attr( $fkey ); ?>">
                                <?php echo esc_html( $fdata['label'] ); ?>
                            </label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox"
                                       id="ivy_feature_<?php echo esc_attr( $fkey ); ?>"
                                       name="ivy_hauler_features[<?php echo esc_attr( $fkey ); ?>]"
                                       value="1"
                                       <?php checked( $enabled ); ?>>
                                Enable
                            </label>
                            <p class="description"><?php echo wp_kses( $fdata['desc'], array( 'code' => array() ) ); ?></p>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>

                <!-- ── Card Appearance ── -->
                <h2 style="margin-top:28px">Card Appearance</h2>
                <p>Adjust sizes and colors without touching CSS. Changes apply to all spotlight cards site-wide.</p>

                <div class="ivy-style-editor">
                    <div class="ivy-style-controls">
                        <div class="ivy-style-control">
                            <label for="ivy_style_logo_max_width">Logo Max Width</label>
                            <div class="ivy-px-input-wrap">
                                <input type="number" id="ivy_style_logo_max_width"
                                       name="ivy_hauler_styles[logo_max_width]"
                                       value="<?php echo (int) ( isset( $styles['logo_max_width'] ) ? $styles['logo_max_width'] : $ds['logo_max_width'] ); ?>"
                                       min="40" max="400" style="width:70px">
                                <span class="ivy-px-label">px</span>
                            </div>
                            <p class="description">Max width of the company logo.</p>
                        </div>
                        <div class="ivy-style-control">
                            <label for="ivy_style_name_font_size">Company Name Size</label>
                            <div class="ivy-px-input-wrap">
                                <input type="number" id="ivy_style_name_font_size"
                                       name="ivy_hauler_styles[name_font_size]"
                                       value="<?php echo (int) ( isset( $styles['name_font_size'] ) ? $styles['name_font_size'] : $ds['name_font_size'] ); ?>"
                                       min="12" max="72" style="width:70px">
                                <span class="ivy-px-label">px</span>
                            </div>
                            <p class="description">Font size of the hauler name.</p>
                        </div>
                        <div class="ivy-style-control">
                            <label for="ivy_style_radius">Card Corner Radius</label>
                            <div class="ivy-px-input-wrap">
                                <input type="number" id="ivy_style_radius"
                                       name="ivy_hauler_styles[radius]"
                                       value="<?php echo (int) ( isset( $styles['radius'] ) ? $styles['radius'] : $ds['radius'] ); ?>"
                                       min="0" max="40" style="width:70px">
                                <span class="ivy-px-label">px</span>
                            </div>
                            <p class="description">Rounded corners on the card.</p>
                        </div>
                        <div class="ivy-style-control">
                            <label for="ivy_style_accent">Accent Color</label>
                            <input type="color" id="ivy_style_accent"
                                   name="ivy_hauler_styles[accent]"
                                   value="<?php echo esc_attr( isset( $styles['accent'] ) ? $styles['accent'] : $ds['accent'] ); ?>">
                            <p class="description">Buttons, links, badge strip.</p>
                        </div>
                        <div class="ivy-style-control">
                            <label for="ivy_style_card_bg">Card Background</label>
                            <input type="color" id="ivy_style_card_bg"
                                   name="ivy_hauler_styles[card_bg]"
                                   value="<?php echo esc_attr( isset( $styles['card_bg'] ) ? $styles['card_bg'] : $ds['card_bg'] ); ?>">
                            <p class="description">Background of the spotlight card.</p>
                        </div>
                        <div class="ivy-style-control">
                            <label for="ivy_style_label_color">Field Label Color</label>
                            <input type="color" id="ivy_style_label_color"
                                   name="ivy_hauler_styles[label_color]"
                                   value="<?php echo esc_attr( isset( $styles['label_color'] ) ? $styles['label_color'] : $ds['label_color'] ); ?>">
                            <p class="description">Color of field labels (Company Name:, State:…).</p>
                        </div>
                    </div>

                    <!-- Live preview — mirrors the real .hauler-spotlight card, updated by JS as the controls above change -->
                    <div class="ivy-style-preview-wrap">
                        <p class="ivy-style-preview-label">Live Preview</p>
                        <div id="ivy-style-preview" class="ivy-style-preview">
                            <div class="hauler-spotlight">
                                <div class="hauler-spotlight-badge">Current Spotlight</div>
                                <div class="hauler-header">
                                    <div class="hauler-header-left">
                                        <h2 class="hauler-title">Sample Hauling Co.</h2>
                                        <div class="hauler-header-location">Barre, VT</div>
                                    </div>
                                    <div class="ivy-preview-logo-placeholder">LOGO</div>
                                </div>
                                <div class="hauler-body">
                                    <div class="hauler-fields">
                                        <div class="hauler-field">
                                            <span class="hauler-label">Sales Rep</span>
                                            <span class="hauler-value">Jane Doe</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="hauler-engagement">
                                    <div class="hauler-engagement-left">
                                        <button class="ivy-react-btn ivy-reacted" disabled>&#x1F44D; <span>12</span></button>
                                        <span class="hauler-view-count">8 employees have viewed this profile</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ── Rotation Order ── -->
                <h2 style="margin-top:28px">Rotation Order</h2>
                <p>Drag haulers into the order you want them to appear in the spotlight. New haulers are appended to the end automatically.</p>
                <?php
                $saved_order  = (array) get_option( 'ivy_hauler_rotation_order', array() );
                $all_hauler_ids = get_posts( array(
                    'post_type'      => 'hauler',
                    'post_status'    => 'publish',
                    'posts_per_page' => -1,
                    'fields'         => 'ids',
                ) );
                // Build display order: saved first, then any new ones not yet in the list
                $ordered_ids = array();
                foreach ( $saved_order as $sid ) {
                    if ( in_array( (int) $sid, array_map( 'intval', $all_hauler_ids ), true ) ) {
                        $ordered_ids[] = (int) $sid;
                    }
                }
                foreach ( $all_hauler_ids as $hid ) {
                    if ( ! in_array( (int) $hid, $ordered_ids, true ) ) {
                        $ordered_ids[] = (int) $hid;
                    }
                }
                ?>
                <?php if ( empty( $ordered_ids ) ) : ?>
                    <p class="description">No published haulers yet.</p>
                <?php else : ?>
                <p>
                    <button type="button" id="ivy-rotation-sort-az" class="button button-secondary">Sort A–Z</button>
                    <button type="button" id="ivy-rotation-shuffle" class="button button-secondary">Shuffle</button>
                </p>
                <ul id="ivy-rotation-rows" class="ivy-rotation-list">
                    <?php foreach ( $ordered_ids as $hid ) :
                        $logo = get_post_meta( $hid, 'company_logo', true );
                    ?>
                    <li class="ivy-rotation-row" data-id="<?php echo (int) $hid; ?>" data-title="<?php echo esc_attr( get_the_title( $hid ) ); ?>">
                        <input type="hidden" name="ivy_hauler_rotation_order[]" value="<?php echo (int) $hid; ?>">
                        <span class="ivy-drag-handle" title="Drag to reorder">&#9776;</span>
                        <?php if ( $logo ) : ?>
                            <img src="<?php echo esc_url( $logo ); ?>" alt="" class="ivy-rotation-thumb">
                        <?php else : ?>
                            <span class="ivy-rotation-thumb ivy-rotation-thumb--empty"></span>
                        <?php endif; ?>
                        <span class="ivy-rotation-title"><?php echo esc_html( get_the_title( $hid ) ); ?></span>
                        <a href="<?php echo esc_url( get_edit_post_link( $hid ) ); ?>" class="ivy-rotation-edit button button-small" target="_blank">Edit</a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <!-- ── Form Builder ── -->
                <h2 style="margin-top:28px">Profile Form Builder</h2>
                <div class="notice notice-info inline" style="margin:0 0 16px 0">
                    <p>
                        <strong>Built-in fields</strong> are always on every profile and cannot be removed:
                        Company Logo, Location, Contacts, About, Why They Chose Trash Flow?, Salesperson, Customer Image.
                        Use the builder below to add <em>extra</em> fields only.
                    </p>
                </div>
                <p>
                    Drag rows to reorder. The <em>Field Key</em> is the database identifier —
                    <strong>changing a key after profiles are saved will orphan that field's data</strong>.
                    A key that matches a built-in field or another row will be renamed automatically when you save.
                </p>

                <table class="widefat ivy-field-table" id="ivy-field-builder">
                    <thead>
                        <tr>
                            <th class="ivy-col-drag"></th>
                            <th>Field Label</th>
                            <th>Field Key <small style="font-weight:normal">(unique, no spaces)</small></th>
                            <th>Type</th>
                            <th class="ivy-col-center">Required</th>
                            <th class="ivy-col-center">Remove</th>
                        </tr>
                    </thead>
                    <tbody id="ivy-field-rows">
                        <?php foreach ( $fields as $i => $field ) :
                            $this->render_field_row( (int) $i, $field );
                        endforeach; ?>
                    </tbody>
                </table>

                <p>
                    <button type="button" id="ivy-add-field" class="button button-secondary">+ Add Field</button>
                </p>

                <?php submit_button( 'Save Settings' ); ?>
            </form>

            <!-- ── Reset Stats ── -->
            <div class="ivy-danger-zone">
                <h2>Reset Stats</h2>
                <p>Clears all view counts and reactions, and resets the rotation to start fresh. <strong>This cannot be undone.</strong></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                      onsubmit="return confirm('Are you sure? This will permanently delete all engagement data.');">
                    <input type="hidden" name="action" value="ivy_hauler_reset_stats">
                    <?php wp_nonce_field( 'ivy_hauler_reset_stats' ); ?>
                    <button type="submit" class="button ivy-reset-btn">&#x26A0; Reset All Stats</button>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Renders a single field-builder table row.
     * Used for both the PHP loop and a JS template (index = __IDX__).
     */
    private function render_field_row( $i, $field = array() ) {
        $key      = isset( $field['key'] )      ? esc_attr( $field['key'] )   : '';
        $label    = isset( $field['label'] )    ? esc_attr( $field['label'] ) : '';
        $type     = isset( $field['type'] )     ? $field['type']              : 'text';
        $required = ! empty( $field['required'] );
        $n        = esc_attr( (string) $i );
        ?>
        <tr class="ivy-field-row">
            <td class="ivy-drag-handle" title="Drag to reorder">&#9776;</td>
            <td>
                <input type="text"
                       name="ivy_hauler_fields[<?php echo $n; ?>][label]"
                       value="<?php echo $label; ?>"
                       class="ivy-label-input regular-text"
                       placeholder="e.g. Company Name">
            </td>
            <td>
                <input type="text"
                       name="ivy_hauler_fields[<?php echo $n; ?>][key]"
                       value="<?php echo $key; ?>"
                       class="ivy-key-input regular-text"
                       placeholder="e.g. company_name">
                <p class="ivy-key-warning description" style="display:none"></p>
            </td>
            <td>
                <select name="ivy_hauler_fields[<?php echo $n; ?>][type]">
                    <?php foreach ( self::ALLOWED_TYPES as $t ) :
                        $tlabel = isset( self::$type_labels[ $t ] ) ? self::$type_labels[ $t ] : ucfirst( $t );
                    ?>
                        <option value="<?php echo esc_attr( $t ); ?>"
                            <?php selected( $type, $t ); ?>>
                            <?php echo esc_html( $tlabel ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td class="ivy-col-center">
                <input type="checkbox"
                       name="ivy_hauler_fields[<?php echo $n; ?>][required]"
                       value="1"
                       <?php checked( $required ); ?>>
            </td>
            <td class="ivy-col-center">
                <button type="button" class="button ivy-remove-row" title="Remove field">&#10005;</button>
            </td>
        </tr>
        <?php
    }
}
