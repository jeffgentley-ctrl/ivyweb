<?php
/**
 * Company Documents — Post Type, Taxonomy & Capabilities
 *
 * Registers `company_document` (one uploaded file per post, attached via
 * postmeta — see admin.php) and `ivy_media_category`: a single flat,
 * multi-select taxonomy shared between `company_document` AND `attachment`
 * (i.e. the whole Media Library) — the FileBird replacement's core
 * organizing primitive. A document (or any media item) can carry as many
 * tags as make sense (department, audience, year, whatever you create) —
 * there's no fixed "audience" field and no folder hierarchy to fight with.
 *
 * Independent of FileBird on purpose — see project discussion 2026-08-27.
 * Bulk retagging (any number of items, any tag change) is WordPress's
 * normal Quick/Bulk Edit or the [[bulk-import tool]] in bulk-import.php,
 * never a one-item-at-a-time folder move.
 *
 * Permissions:
 *   - `docs_editor` and `administrator` get full company_document CRUD
 *     capabilities and full rights to manage `ivy_media_category` terms
 *     (granted below on `init`, priority 5 — see the 2026-08-27 bug note:
 *     this MUST run before `admin_menu`, which is why it's not on
 *     `admin_init`).
 *   - A docs_editor may only edit/delete documents that carry a tag
 *     matching THEIR OWN inferred department (same "non-excluded role"
 *     inference logic as [ivy_docs_by_dept]) — enforced via map_meta_cap
 *     below. If a docs_editor also uses department-style tags (e.g. a
 *     "sales" tag matching their department role), this still restricts
 *     them the same way it did with the old dedicated taxonomy.
 *   - Reading the library page is gated at the shortcode level (any
 *     logged-in user), not through post-level capability checks.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Post type + taxonomy
// ---------------------------------------------------------------------------

add_action( 'init', function() {

    register_post_type( 'company_document', [
        'labels' => [
            'name'          => 'Documents & Forms',
            'singular_name' => 'Document',
            'add_new'       => 'Add New Document',
            'add_new_item'  => 'Add New Document',
            'edit_item'     => 'Edit Document',
            'new_item'      => 'New Document',
            'view_item'     => 'View Document',
            'search_items'  => 'Search Documents',
            'not_found'     => 'No documents found',
            'all_items'     => 'All Documents',
            'menu_name'     => 'Documents & Forms',
        ],
        'public'          => false,
        'show_ui'         => true,
        // Hidden from the Office sidebar since 2026-09-22 — reachable only
        // via the "Documents & Forms" card on the Company Documents hub
        // (features/company-documents/hub.php).
        'show_in_menu'    => false,
        'menu_icon'       => 'dashicons-media-document',
        'supports'        => [ 'title', 'author' ],
        'show_in_rest'    => false,
        'capability_type' => [ 'company_document', 'company_documents' ],
        'map_meta_cap'    => true,
    ] );

    // Flat, multi-select, shared across the whole Media Library — not just
    // company_document. Registering it on 'attachment' is what lets any
    // image/file in the Media Library carry these same tags; see
    // media-library.php for the admin UI that exposes that on attachments
    // (WordPress doesn't do this automatically the way it does for CPTs).
    register_taxonomy( 'ivy_media_category', [ 'company_document', 'attachment' ], [
        'hierarchical'      => false,
        'public'            => false,
        'show_ui'           => true,
        'show_admin_column' => true,
        'show_in_rest'      => false,
        'labels' => [
            'name'          => 'Categories',
            'singular_name' => 'Category',
            'menu_name'     => 'Categories',
            'all_items'     => 'All Categories',
            'edit_item'     => 'Edit Category',
            'add_new_item'  => 'Add New Category',
            'new_item_name' => 'New Category Name',
            'search_items'  => 'Search Categories',
        ],
    ] );

} );

// Seed the two categories most people will want on day one — same as the
// old department/audience fields, but from here on these are just tags
// like any other; add, rename or delete them freely from Categories.
add_action( 'init', function() {
    if ( get_option( 'ivydoc_seeded_categories' ) ) return;
    foreach ( [ 'Internal Procedure', 'Customer-Facing' ] as $name ) {
        if ( ! term_exists( $name, 'ivy_media_category' ) ) {
            wp_insert_term( $name, 'ivy_media_category' );
        }
    }
    update_option( 'ivydoc_seeded_categories', 1 );
}, 6 );

// ---------------------------------------------------------------------------
// Capability grants
// ---------------------------------------------------------------------------

function ivydoc_grant_caps() {
    $full_caps = [
        'edit_company_document', 'read_company_document', 'delete_company_document',
        'edit_company_documents', 'edit_others_company_documents', 'publish_company_documents',
        'read_private_company_documents', 'delete_company_documents', 'delete_others_company_documents',
        'delete_published_company_documents', 'delete_private_company_documents',
        'edit_published_company_documents', 'edit_private_company_documents',
        'manage_ivy_media_categories', 'edit_ivy_media_categories',
        'delete_ivy_media_categories', 'assign_ivy_media_categories',
        'upload_files', // needed to retag/attach existing Media Library items
    ];
    foreach ( [ 'administrator', 'docs_editor' ] as $role_name ) {
        $role = get_role( $role_name );
        if ( ! $role ) continue;
        foreach ( $full_caps as $cap ) {
            $role->add_cap( $cap );
        }
    }
}
// MUST run before admin_menu (which decides whether the CPT's admin menu
// shows, based on current_user_can()) — admin_init fires too late for
// that check on the same request. See the 2026-08-27 bug note above.
add_action( 'init', 'ivydoc_grant_caps', 5 );

// ---------------------------------------------------------------------------
// Department inference — mirrors [ivy_docs_by_dept]'s logic so "your
// department" means the same thing everywhere in the plugin. Department is
// no longer a dedicated taxonomy — it's just whichever ivy_media_category
// tag happens to share a slug with the user's department role.
// ---------------------------------------------------------------------------

function ivydoc_excluded_roles() {
    return [
        'docs_editor', 'ivy_employee', 'team_member', 'employee_engagement',
        'employeeengagement', 'fools', 'administrator', 'subscriber',
    ];
}

/**
 * The department slug for a user, or '' if they don't have an inferable
 * department (e.g. an admin, or a docs_editor with no other role).
 */
function ivydoc_get_user_department_slug( $user ) {
    if ( ! $user || is_wp_error( $user ) ) return '';
    if ( function_exists( 'ivy_dept_is_active' ) && ivy_dept_is_active() ) {
        $depts = ivy_user_departments( $user->ID );
        return $depts ? sanitize_title( reset( $depts ) ) : '';
    }
    $dept_roles = array_diff( (array) $user->roles, ivydoc_excluded_roles() );
    if ( empty( $dept_roles ) ) return '';
    return sanitize_title( reset( $dept_roles ) );
}

// ---------------------------------------------------------------------------
// Restrict docs_editor to documents tagged with their own department
// ---------------------------------------------------------------------------

add_filter( 'map_meta_cap', function( $caps, $cap, $user_id, $args ) {
    if ( ! in_array( $cap, [ 'edit_post', 'delete_post' ], true ) ) return $caps;
    if ( empty( $args[0] ) ) return $caps;

    $post = get_post( $args[0] );
    if ( ! $post || $post->post_type !== 'company_document' ) return $caps;

    $user = get_userdata( $user_id );
    if ( ! $user ) return $caps;

    // Administrators are never restricted by department.
    if ( in_array( 'administrator', (array) $user->roles, true ) ) return $caps;

    // Only docs_editor is restricted this way — anything else holding these
    // caps (there shouldn't be, today) goes through normal WP resolution.
    if ( ! in_array( 'docs_editor', (array) $user->roles, true ) ) return $caps;

    $their_dept = ivydoc_get_user_department_slug( $user );
    $doc_terms  = wp_get_post_terms( $post->ID, 'ivy_media_category', [ 'fields' => 'slugs' ] );

    if ( $their_dept && in_array( $their_dept, $doc_terms, true ) ) {
        return $caps; // matches — leave WP's own meta-cap resolution in place
    }

    return [ 'do_not_allow' ];
}, 10, 4 );

// ---------------------------------------------------------------------------
// Per-tag VIEW restriction (separate from the docs_editor EDIT restriction
// above). Any ivy_media_category term can be marked "restrict viewing to
// this department" — if a document carries a restricted term the current
// user doesn't match, it's hidden from them entirely in the front-end
// library/dashboard/search, not just uneditable. Terms with no restriction
// flag are visible to everyone, same as today.
// ---------------------------------------------------------------------------

add_action( 'ivy_media_category_add_form_fields', function() {
    ?>
    <div class="form-field">
        <label><input type="checkbox" name="ivydoc_dept_restricted" value="1"> Restrict viewing to this department</label>
        <p>If checked, only users whose department matches this tag's slug (or administrators) can see items tagged with it. Leave unchecked for a normal, visible-to-everyone tag.</p>
    </div>
    <div class="form-field">
        <label for="ivydoc_notify_emails">Notify on change (emails)</label>
        <input type="text" name="ivydoc_notify_emails" id="ivydoc_notify_emails" value="">
        <p>Comma-separated email addresses to notify whenever a document carrying this tag is added or updated. Leave blank for no notification.</p>
    </div>
    <?php
} );

add_action( 'ivy_media_category_edit_form_fields', function( $term ) {
    $restricted = get_term_meta( $term->term_id, 'ivydoc_dept_restricted', true );
    $emails     = get_term_meta( $term->term_id, 'ivydoc_notify_emails', true );
    ?>
    <tr class="form-field">
        <th scope="row"><label>Restrict viewing</label></th>
        <td>
            <label><input type="checkbox" name="ivydoc_dept_restricted" value="1" <?php checked( $restricted, '1' ); ?>> Restrict viewing to this department</label>
            <p class="description">Only users whose department matches this tag's slug (or administrators) can see items tagged with it.</p>
        </td>
    </tr>
    <tr class="form-field">
        <th scope="row"><label for="ivydoc_notify_emails">Notify on change</label></th>
        <td>
            <input type="text" name="ivydoc_notify_emails" id="ivydoc_notify_emails" value="<?php echo esc_attr( $emails ); ?>" class="regular-text">
            <p class="description">Comma-separated email addresses to notify whenever a document carrying this tag is added or updated.</p>
        </td>
    </tr>
    <?php
} );

function ivydoc_save_term_meta( $term_id ) {
    if ( isset( $_POST['ivydoc_dept_restricted'] ) ) {
        update_term_meta( $term_id, 'ivydoc_dept_restricted', '1' );
    } else {
        delete_term_meta( $term_id, 'ivydoc_dept_restricted' );
    }
    if ( isset( $_POST['ivydoc_notify_emails'] ) ) {
        $emails = sanitize_text_field( wp_unslash( $_POST['ivydoc_notify_emails'] ) );
        update_term_meta( $term_id, 'ivydoc_notify_emails', $emails );
    }
}
add_action( 'created_ivy_media_category', 'ivydoc_save_term_meta' );
add_action( 'edited_ivy_media_category', 'ivydoc_save_term_meta' );

/**
 * Can this user see a given company_document (or any post) based on its
 * ivy_media_category tags? Administrators always can. A post with no
 * restricted tags is visible to everyone (logged in, per the shortcode's
 * own login gate).
 */
function ivydoc_user_can_view_document( $post_id, $user = null ) {
    $user = $user ?: wp_get_current_user();
    if ( ! $user || ! $user->ID ) return false;
    if ( in_array( 'administrator', (array) $user->roles, true ) ) return true;

    $terms = wp_get_post_terms( $post_id, 'ivy_media_category' );
    if ( is_wp_error( $terms ) || empty( $terms ) ) return true;

    $restricted_terms = array_filter( $terms, function( $t ) {
        return (bool) get_term_meta( $t->term_id, 'ivydoc_dept_restricted', true );
    } );
    if ( empty( $restricted_terms ) ) return true;

    $their_dept = ivydoc_get_user_department_slug( $user );
    if ( ! $their_dept ) return false;

    foreach ( $restricted_terms as $t ) {
        if ( $t->slug === $their_dept ) return true;
    }
    return false;
}

/**
 * Emails everyone subscribed (via ivydoc_notify_emails term meta) to any
 * tag on this document. Fired from admin.php's save_post_company_document
 * handler after the post/meta are saved.
 */
function ivydoc_notify_tag_subscribers( $post_id, $is_new ) {
    $terms = wp_get_post_terms( $post_id, 'ivy_media_category' );
    if ( is_wp_error( $terms ) || empty( $terms ) ) return;

    $recipients = [];
    foreach ( $terms as $term ) {
        $raw = get_term_meta( $term->term_id, 'ivydoc_notify_emails', true );
        if ( ! $raw ) continue;
        foreach ( explode( ',', $raw ) as $email ) {
            $email = trim( $email );
            if ( is_email( $email ) ) $recipients[ $email ] = true;
        }
    }
    if ( empty( $recipients ) ) return;

    $post    = get_post( $post_id );
    $subject = ( $is_new ? 'New document added: ' : 'Document updated: ' ) . $post->post_title;
    $link    = admin_url( 'post.php?post=' . $post_id . '&action=edit' );
    $body    = $post->post_title . ( $is_new ? ' was just added.' : ' was just updated.' ) . "

" . $link;

    wp_mail( array_keys( $recipients ), $subject, $body );
}
