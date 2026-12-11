<?php
/**
 * Admin meta box for Hauler profiles.
 *
 * Hard-coded fields (always present, in this order):
 *   company_logo, location, contacts, about, why_trash_flow, salesperson, customer_image
 *
 * Additional fields from the form builder (ivy_hauler_fields option) render
 * below the hard-coded set. Any builder entry whose key matches a hard-coded
 * key is automatically skipped so nothing duplicates.
 */
class Ivy_Hauler_Meta_Fields {

    /** Meta keys owned by this class — excluded from the custom-field loop. */
    const HARDCODED = array(
        'company_logo', 'location', 'contacts',
        'about', 'why_trash_flow', 'salesperson', 'customer_image',
    );

    public function __construct() {
        add_action( 'add_meta_boxes',        array( $this, 'add_meta_boxes' ) );
        add_action( 'save_post_hauler',      array( $this, 'save_meta' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
    }

    /* ── Enqueue ────────────────────────────────────────────────────────── */

    public function enqueue( $hook ) {
        global $post_type;
        if ( 'hauler' !== $post_type ) return;
        wp_enqueue_media();
        wp_enqueue_script(
            'ivy-hauler-admin',
            IVY_HAULER_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            '2.3.1',
            true
        );
        wp_enqueue_style( 'ivy-hauler-admin', IVY_HAULER_URL . 'assets/css/admin.css', array(), '2.3.1' );
    }

    /* ── Meta box registration ──────────────────────────────────────────── */

    public function add_meta_boxes() {
        add_meta_box(
            'hauler_profile',
            'Hauler Profile',
            array( $this, 'render' ),
            'hauler',
            'normal',
            'high'
        );
    }

    /* ── Main render ────────────────────────────────────────────────────── */

    public function render( $post ) {
        wp_nonce_field( 'save_hauler_meta', 'hauler_meta_nonce' );
        $id = $post->ID;
        echo '<div class="ivy-meta-fields">';

        $this->field_image(      $id, 'company_logo',   'Company Logo' );
        $this->field_text(       $id, 'location',       'Location', 'City, State (e.g. Portland, OR)', true );
        $this->field_contacts(   $id );
        $this->field_textarea(   $id, 'about',          'About' );
        $this->field_textarea(   $id, 'why_trash_flow', 'Why They Chose Trash Flow?' );
        $this->field_salesperson( $id );
        $this->field_image(      $id, 'customer_image', 'Customer Image' );

        // Custom fields from the form builder (hard-coded keys excluded)
        $custom = array_filter(
            (array) get_option( 'ivy_hauler_fields', array() ),
            function ( $f ) {
                return ! empty( $f['key'] ) && ! in_array( $f['key'], self::HARDCODED, true );
            }
        );

        if ( ! empty( $custom ) ) {
            echo '<hr class="ivy-section-divider">';
            echo '<p class="ivy-section-label"><strong>Additional Fields</strong></p>';
            foreach ( $custom as $field ) {
                $this->field_custom( $id, $field );
            }
        }

        echo '</div>';
    }

    /* ── Hard-coded field renderers ─────────────────────────────────────── */

    private function field_text( $id, $key, $label, $placeholder = '', $required = false ) {
        $val      = (string) get_post_meta( $id, $key, true );
        $req_attr = $required ? ' required' : '';
        $req_mark = $required ? '<span class="ivy-required" title="Required">*</span>' : '';
        echo '<div class="ivy-field-wrap">';
        echo '<label><strong>' . esc_html( $label ) . '</strong>' . $req_mark . '</label>';
        echo '<input type="text"'
            . ' name="hauler_meta[' . esc_attr( $key ) . ']"'
            . ' value="' . esc_attr( $val ) . '"'
            . ' placeholder="' . esc_attr( $placeholder ) . '"'
            . $req_attr . '>';
        echo '</div>';
    }

    private function field_textarea( $id, $key, $label, $required = false ) {
        $val      = (string) get_post_meta( $id, $key, true );
        $req_attr = $required ? ' required' : '';
        $req_mark = $required ? '<span class="ivy-required" title="Required">*</span>' : '';
        echo '<div class="ivy-field-wrap">';
        echo '<label><strong>' . esc_html( $label ) . '</strong>' . $req_mark . '</label>';
        echo '<textarea name="hauler_meta[' . esc_attr( $key ) . ']" rows="4"' . $req_attr . '>'
            . esc_textarea( $val ) . '</textarea>';
        echo '</div>';
    }

    private function field_image( $id, $key, $label ) {
        $val           = (string) get_post_meta( $id, $key, true );
        $preview_style = $val ? '' : ' style="display:none"';
        echo '<div class="ivy-field-wrap">';
        echo '<label><strong>' . esc_html( $label ) . '</strong></label>';
        echo '<div class="ivy-image-field" data-key="' . esc_attr( $key ) . '">';
        echo '<input type="text"'
            . ' name="hauler_meta[' . esc_attr( $key ) . ']"'
            . ' value="' . esc_attr( $val ) . '"'
            . ' class="ivy-image-url">';
        echo ' <button type="button" class="button ivy-upload-btn">Upload / Select Image</button>';
        echo '<img src="' . esc_url( $val ) . '" class="ivy-image-preview" alt=""' . $preview_style . '>';
        echo '</div>';
        echo '</div>';
    }

    private function field_contacts( $id ) {
        $contacts = get_post_meta( $id, 'contacts', true );
        if ( ! is_array( $contacts ) || empty( $contacts ) ) {
            $contacts = array( array( 'name' => '', 'title' => '' ) );
        }
        echo '<div class="ivy-field-wrap">';
        echo '<label><strong>Contacts</strong></label>';
        echo '<div class="ivy-contacts-list" data-key="contacts">';
        foreach ( $contacts as $ci => $c ) {
            $cname  = esc_attr( isset( $c['name'] )  ? $c['name']  : '' );
            $ctitle = esc_attr( isset( $c['title'] ) ? $c['title'] : '' );
            echo '<div class="ivy-contact-row">'
                . '<input type="text" name="hauler_meta[contacts][' . (int) $ci . '][name]"'
                . ' placeholder="Name" value="' . $cname . '" class="ivy-contact-name regular-text">'
                . '<span class="ivy-contact-sep">&mdash;</span>'
                . '<input type="text" name="hauler_meta[contacts][' . (int) $ci . '][title]"'
                . ' placeholder="Title / Role" value="' . $ctitle . '" class="ivy-contact-title regular-text">'
                . '<button type="button" class="button ivy-remove-contact" title="Remove">&#10005;</button>'
                . '</div>';
        }
        echo '<button type="button" class="button button-secondary ivy-add-contact">+ Add Contact</button>';
        echo '</div>';
        echo '</div>';
    }

    private function field_salesperson( $id ) {
        $val   = (int) get_post_meta( $id, 'salesperson', true );
        // Sales department (or the old Sales role before the move-over)
        $users = ivy_audience_users( 'sales', array( 'orderby' => 'display_name', 'order' => 'ASC' ) );
        echo '<div class="ivy-field-wrap">';
        echo '<label><strong>Salesperson</strong></label>';
        if ( empty( $users ) ) {
            echo '<p class="description">No users with the <strong>Sales</strong> role found. '
                . '<a href="' . esc_url( admin_url( 'users.php' ) ) . '">Manage Users &rarr;</a></p>';
        } else {
            echo '<select name="hauler_meta[salesperson]" class="ivy-salesperson-select">';
            echo '<option value="">&#8212; None &#8212;</option>';
            foreach ( $users as $user ) {
                echo '<option value="' . (int) $user->ID . '"'
                    . selected( $val, (int) $user->ID, false ) . '>'
                    . esc_html( $user->display_name )
                    . '</option>';
            }
            echo '</select>';
        }
        echo '</div>';
    }

    /* ── Custom field renderer (form builder additions) ─────────────────── */

    private function field_custom( $id, $field ) {
        $key      = $field['key'];
        $label    = isset( $field['label'] ) ? $field['label'] : $key;
        $type     = isset( $field['type'] )  ? $field['type']  : 'text';
        $required = ! empty( $field['required'] );
        $val      = get_post_meta( $id, $key, true );

        $req_attr = $required ? ' required' : '';
        $req_mark = $required ? '<span class="ivy-required" title="Required">*</span>' : '';
        $fid      = 'ivy_field_' . esc_attr( $key );

        echo '<div class="ivy-field-wrap ivy-type-' . esc_attr( $type ) . '">';
        echo '<label for="' . $fid . '"><strong>' . esc_html( $label ) . '</strong>' . $req_mark . '</label>';

        if ( 'state' === $type ) {
            echo '<input type="text" id="' . $fid . '"'
                . ' name="hauler_meta[' . esc_attr( $key ) . ']"'
                . ' value="' . esc_attr( strtoupper( (string) $val ) ) . '"'
                . ' maxlength="2" pattern="[A-Za-z]{2}" class="ivy-state-input" placeholder="TX"'
                . $req_attr . '>';

        } elseif ( 'contacts' === $type ) {
            $contacts = is_array( $val ) ? $val : array();
            if ( empty( $contacts ) ) $contacts = array( array( 'name' => '', 'title' => '' ) );
            echo '<div class="ivy-contacts-list" data-key="' . esc_attr( $key ) . '">';
            foreach ( $contacts as $ci => $c ) {
                $cn = esc_attr( isset( $c['name'] ) ? $c['name'] : '' );
                $ct = esc_attr( isset( $c['title'] ) ? $c['title'] : '' );
                echo '<div class="ivy-contact-row">'
                    . '<input type="text" name="hauler_meta[' . esc_attr( $key ) . '][' . (int) $ci . '][name]" placeholder="Name" value="' . $cn . '" class="ivy-contact-name regular-text">'
                    . '<span class="ivy-contact-sep">&mdash;</span>'
                    . '<input type="text" name="hauler_meta[' . esc_attr( $key ) . '][' . (int) $ci . '][title]" placeholder="Title / Role" value="' . $ct . '" class="ivy-contact-title regular-text">'
                    . '<button type="button" class="button ivy-remove-contact" title="Remove">&#10005;</button>'
                    . '</div>';
            }
            echo '<button type="button" class="button button-secondary ivy-add-contact">+ Add Contact</button>';
            echo '</div>';

        } elseif ( 'textarea' === $type ) {
            echo '<textarea id="' . $fid . '" name="hauler_meta[' . esc_attr( $key ) . ']" rows="4"' . $req_attr . '>'
                . esc_textarea( $val ) . '</textarea>';

        } elseif ( 'image' === $type ) {
            $ps = $val ? '' : ' style="display:none"';
            echo '<div class="ivy-image-field" data-key="' . esc_attr( $key ) . '">';
            echo '<input type="text" id="' . $fid . '" name="hauler_meta[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '" class="ivy-image-url"' . $req_attr . '>';
            echo ' <button type="button" class="button ivy-upload-btn">Upload / Select Image</button>';
            echo '<img src="' . esc_url( $val ) . '" class="ivy-image-preview" alt=""' . $ps . '>';
            echo '</div>';

        } else {
            // text | email | tel | url | number
            echo '<input type="' . esc_attr( $type ) . '" id="' . $fid . '"'
                . ' name="hauler_meta[' . esc_attr( $key ) . ']"'
                . ' value="' . esc_attr( $val ) . '"'
                . $req_attr . '>';
        }

        echo '</div>';
    }

    /* ── Save ───────────────────────────────────────────────────────────── */

    public function save_meta( $post_id ) {
        if ( empty( $_POST['hauler_meta_nonce'] )
            || ! wp_verify_nonce( $_POST['hauler_meta_nonce'], 'save_hauler_meta' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        $raw = isset( $_POST['hauler_meta'] ) ? (array) $_POST['hauler_meta'] : array();

        // ── Hard-coded fields ────────────────────────────────────────────
        update_post_meta( $post_id, 'company_logo',
            isset( $raw['company_logo'] ) ? esc_url_raw( $raw['company_logo'] ) : '' );

        update_post_meta( $post_id, 'location',
            isset( $raw['location'] ) ? sanitize_text_field( $raw['location'] ) : '' );

        $raw_contacts   = ( isset( $raw['contacts'] ) && is_array( $raw['contacts'] ) ) ? $raw['contacts'] : array();
        $clean_contacts = array();
        foreach ( $raw_contacts as $entry ) {
            if ( ! is_array( $entry ) ) continue;
            $n = sanitize_text_field( isset( $entry['name'] )  ? $entry['name']  : '' );
            $t = sanitize_text_field( isset( $entry['title'] ) ? $entry['title'] : '' );
            if ( $n || $t ) $clean_contacts[] = array( 'name' => $n, 'title' => $t );
        }
        update_post_meta( $post_id, 'contacts', $clean_contacts );

        update_post_meta( $post_id, 'about',
            isset( $raw['about'] ) ? sanitize_textarea_field( $raw['about'] ) : '' );

        update_post_meta( $post_id, 'why_trash_flow',
            isset( $raw['why_trash_flow'] ) ? sanitize_textarea_field( $raw['why_trash_flow'] ) : '' );

        update_post_meta( $post_id, 'salesperson',
            isset( $raw['salesperson'] ) ? absint( $raw['salesperson'] ) : 0 );

        update_post_meta( $post_id, 'customer_image',
            isset( $raw['customer_image'] ) ? esc_url_raw( $raw['customer_image'] ) : '' );

        // ── Custom fields from form builder ──────────────────────────────
        $custom = array_filter(
            (array) get_option( 'ivy_hauler_fields', array() ),
            function ( $f ) {
                return ! empty( $f['key'] ) && ! in_array( $f['key'], self::HARDCODED, true );
            }
        );

        foreach ( $custom as $field ) {
            $key  = $field['key'];
            $type = isset( $field['type'] ) ? $field['type'] : 'text';

            if ( 'contacts' === $type ) {
                $rc = ( isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ) ? $raw[ $key ] : array();
                $cc = array();
                foreach ( $rc as $e ) {
                    if ( ! is_array( $e ) ) continue;
                    $n = sanitize_text_field( isset( $e['name'] )  ? $e['name']  : '' );
                    $t = sanitize_text_field( isset( $e['title'] ) ? $e['title'] : '' );
                    if ( $n || $t ) $cc[] = array( 'name' => $n, 'title' => $t );
                }
                update_post_meta( $post_id, $key, $cc );
                continue;
            }

            if ( ! array_key_exists( $key, $raw ) ) continue;
            $value = $raw[ $key ];

            if ( 'state' === $type ) {
                $v = strtoupper( sanitize_text_field( $value ) );
                update_post_meta( $post_id, $key, substr( $v, 0, 2 ) );
            } elseif ( 'textarea' === $type ) {
                update_post_meta( $post_id, $key, sanitize_textarea_field( $value ) );
            } elseif ( in_array( $type, array( 'image', 'url' ), true ) ) {
                update_post_meta( $post_id, $key, esc_url_raw( $value ) );
            } elseif ( 'number' === $type ) {
                update_post_meta( $post_id, $key, is_numeric( $value ) ? $value + 0 : '' );
            } else {
                update_post_meta( $post_id, $key, sanitize_text_field( $value ) );
            }
        }
    }
}
