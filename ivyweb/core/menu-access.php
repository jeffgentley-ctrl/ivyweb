<?php
/**
 * IvyWeb Complete — Access Control
 * Unified role rail + Menu Visibility / Capabilities tabs.
 * Replaces the old "Menu Access Control" checkbox-matrix screen and the
 * separate User Role Editor capability screen.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================================================
// One-time schema migration: old menu-slug-keyed {roles:[...]} -> role-keyed {hidden:[...]}
// Safe to run more than once — it only ever writes new data when it actually
// finds old-format entries, so it can never wipe already-migrated data.
// =============================================================================

add_action( 'admin_init', 'ivy_access_maybe_migrate_schema' );
function ivy_access_maybe_migrate_schema() {
    if ( get_option( 'ivy_menu_access_schema' ) === 'v2' ) {
        return;
    }

    $old_rules        = get_option( 'ivy_menu_access_rules', [] );
    $new_rules        = [];
    $found_old_format = false;

    if ( is_array( $old_rules ) ) {
        foreach ( $old_rules as $slug => $data ) {
            if ( ! is_array( $data ) || empty( $data['roles'] ) || ! is_array( $data['roles'] ) ) {
                continue;
            }
            $found_old_format = true;
            foreach ( $data['roles'] as $role ) {
                if ( ! isset( $new_rules[ $role ] ) ) {
                    $new_rules[ $role ] = [ 'hidden' => [] ];
                }
                $new_rules[ $role ]['hidden'][] = $slug;
            }
        }
    }

    if ( $found_old_format ) {
        update_option( 'ivy_menu_access_rules', $new_rules );
    }

    update_option( 'ivy_menu_access_schema', 'v2' );
}

// =============================================================================
// Admin menu registration — under Users
// =============================================================================

add_action( 'admin_menu', 'ivy_access_control_register_page', 99 );
function ivy_access_control_register_page() {
    add_submenu_page(
        'users.php',
        'Access Control',
        'Access Control',
        'manage_options',
        'ivy-access-control',
        'ivy_access_control_render_page'
    );
}

// Hide the standalone User Role Editor entry under Users — Access Control replaces it.
add_action( 'admin_menu', function() {
    remove_submenu_page( 'users.php', 'users-user-role-editor.php' );
}, 9999 );

// =============================================================================
// Grant ivy_admin_access to logged-in admin-area users
// =============================================================================

add_filter( 'user_has_cap', function( $allcaps, $caps, $args, $user ) {
    if ( is_admin() && is_user_logged_in() ) {
        $allcaps['ivy_admin_access'] = true;
    }
    return $allcaps;
}, 10, 4 );

// =============================================================================
// Roles helper (all roles except administrator)
// =============================================================================

function ivy_access_get_roles() {
    $wp_roles = wp_roles();
    $roles    = [];
    foreach ( $wp_roles->roles as $slug => $data ) {
        if ( $slug === 'administrator' ) {
            continue;
        }
        $roles[ $slug ] = $data['name'];
    }
    return $roles;
}
function ivy_menu_access_get_roles() {
    return ivy_access_get_roles();
}

// =============================================================================
// Visibility checks — role-based, no fake WP_User objects.
// Customize is special-cased: WP builds its slug dynamically with a
// per-request "return" URL param, so we match it by prefix instead of
// exact string.
// =============================================================================

function ivy_access_normalize_slug( $slug ) {
    if ( strpos( $slug, 'customize.php' ) === 0 ) {
        return 'customize.php';
    }
    // The "Department Page Groups" taxonomy is attached to multiple post
    // types (page, attachment, post, external_link), so WordPress registers
    // a separate submenu slug per type (e.g. "...&post_type=page",
    // "...&post_type=attachment"). Treat them all as one thing so a single
    // hide/show applies everywhere it appears, instead of relying on
    // client-side syncing across several independently-saved slugs.
    if ( strpos( $slug, 'edit-tags.php?taxonomy=landing_page_groups' ) === 0 ) {
        return 'edit-tags.php?taxonomy=landing_page_groups';
    }
    return $slug;
}

function ivy_access_slug_visible_for_roles( $slug, $roles ) {
    $rules  = get_option( 'ivy_menu_access_rules', [] );
    $lookup = ivy_access_normalize_slug( $slug );

    foreach ( (array) $roles as $role ) {
        $hidden = isset( $rules[ $role ]['hidden'] ) ? (array) $rules[ $role ]['hidden'] : [];
        if ( ! in_array( $lookup, $hidden, true ) ) {
            return true;
        }
    }
    return false;
}

function ivy_access_page_visible_for_user( $slug, $user ) {
    if ( ! $user || ! $user->exists() ) {
        return true;
    }
    if ( in_array( 'administrator', (array) $user->roles, true ) ) {
        return true;
    }
    return ivy_access_slug_visible_for_roles( $slug, $user->roles );
}

// =============================================================================
// Block direct URL access to hidden pages
// =============================================================================

add_action( 'admin_init', function() {
    if ( ! is_admin() || wp_doing_ajax() ) {
        return;
    }
    $user = wp_get_current_user();
    if ( ! $user || ! $user->exists() ) {
        return;
    }
    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    if ( $page === '' ) {
        return;
    }
    if ( ! ivy_access_page_visible_for_user( $page, $user ) ) {
        wp_die( 'You do not have permission to access this page.', 403 );
    }
} );

// =============================================================================
// Remove hidden menu/submenu items for non-admins
// =============================================================================

add_action( 'admin_menu', function() {
    global $menu, $submenu;

    $user = wp_get_current_user();
    if ( ! $user || ! $user->exists() ) {
        return;
    }
    if ( in_array( 'administrator', (array) $user->roles, true ) ) {
        return;
    }

    if ( is_array( $menu ) ) {
        foreach ( $menu as $item ) {
            $slug = $item[2] ?? '';
            if ( $slug && ! ivy_access_page_visible_for_user( $slug, $user ) ) {
                remove_menu_page( $slug );
            }
        }
    }

    if ( is_array( $submenu ) ) {
        foreach ( $submenu as $parent_slug => $items ) {
            foreach ( $items as $item ) {
                $slug = $item[2] ?? '';
                if ( $slug && ! ivy_access_page_visible_for_user( $slug, $user ) ) {
                    remove_submenu_page( $parent_slug, $slug );
                }
            }
        }
    }
}, 9999 );

// =============================================================================
// Full, dynamic capability catalog — every capability across all non-admin
// roles, grouped by feature, alphabetical within each group.
// =============================================================================

function ivy_access_get_all_capabilities() {
    $wp_roles   = wp_roles();
    $role_slugs = array_keys( $wp_roles->roles );
    $caps       = [];

    foreach ( $wp_roles->roles as $slug => $data ) {
        if ( $slug === 'administrator' ) {
            continue;
        }
        if ( empty( $data['capabilities'] ) ) {
            continue;
        }
        foreach ( array_keys( $data['capabilities'] ) as $cap ) {
            if ( strpos( $cap, 'level_' ) === 0 ) {
                continue;
            }
            if ( in_array( $cap, $role_slugs, true ) ) {
                continue;
            }
            $caps[ $cap ] = true;
        }
    }

    // Always offer these, even when no role has them yet, so they can be
    // switched on from Access Control (site-admin powers show in red there).
    foreach ( ivy_access_always_listed_caps() as $cap ) {
        $caps[ $cap ] = true;
    }

    return array_keys( $caps );
}

function ivy_access_always_listed_caps() {
    return [
        'read', 'upload_files', 'manage_categories', 'list_users', 'create_users', 'edit_users',
        'promote_users', 'delete_users', 'manage_options', 'unfiltered_html', 'edit_files',
        'edit_theme_options', 'activate_plugins', 'export', 'import', 'moderate_comments',
        'manage_cx_heroes', 'tech_cloud_backup',
    ];
}

function ivy_access_capability_group_for( $cap ) {
    // Ordered [regex => group]. First match wins, so more specific
    // patterns come before broader ones (e.g. Fools Events before Fools).
    // Regrouped 2026-10-24 so each capability sits under the feature that
    // actually checks it; "Other" should only hold true leftovers.
    $feature_map = [
        '/company_document|ivy_media_categor/'                 => 'Company Documents',
        '/(^|_)docs?(_|$)|doc_terms|knowledge_base|faq_builder/' => 'Knowledgebase (BetterDocs)',
        '/tfqb_/'                                              => 'TF Quote Builder',
        '/^ure_/'                                              => 'User Role Editor',
        '/team_member|manager_director/'                       => 'Manager Directory',
        '/(^|_)clubs?$|involved_item/'                         => 'Get Involved',
        '/idea_submission/'                                    => 'Idea Submissions',
        '/ivy_event/'                                          => 'Fools Events',
        '/fools_data/'                                         => 'Fools Bios',
        '/fools_galler|upload_fools_photos/'                   => 'Fools Photos & Galleries',
        '/ivy_fools/'                                          => 'Fools',
        '/ivy_cal_event|calendar/'                             => 'Calendar',
        '/leadership_note|manager_note|ivy_notes/'             => 'Manager Notes',
        '/ivy_lea(f|ves)/'                                     => 'Ivy Leaves',
        '/ivy_feedback/'                                       => 'Site Feedback',
        '/cx_hero/'                                            => 'CX Heroes',
        '/office_map/'                                         => 'Office Map',
        '/bulletin/'                                           => 'Bulletin Board',
        '/meeting_room/'                                       => 'Meeting Rooms',
        '/newsletter/'                                         => 'Newsletter',
        '/signature/'                                          => 'Signature Generator',
        '/sales_summary/'                                      => 'Sales Summary',
        '/sales_goal|goals_pdf/'                               => 'Sales Goals',
        '/employee_manual/'                                    => 'Employee Manual',
        '/external_link|landing_page/'                         => 'Landing Pages',
        '/marketing_feedback/'                                 => 'Marketing Feedback',
        '/^tech_/'                                             => 'Tech Tools',
        '/hauler/'                                             => 'Hauler Spotlight',
        '/bamboo/'                                             => 'BambooHR',
    ];
    foreach ( $feature_map as $pattern => $group ) {
        if ( preg_match( $pattern, $cap ) ) {
            return $group;
        }
    }

    $content_caps = [
        'edit_posts', 'edit_pages', 'edit_others_posts', 'edit_others_pages',
        'edit_published_posts', 'edit_published_pages', 'publish_posts', 'publish_pages',
        'delete_posts', 'delete_pages', 'delete_others_posts', 'delete_others_pages',
        'delete_published_posts', 'delete_published_pages', 'delete_private_posts', 'delete_private_pages',
        'edit_private_posts', 'edit_private_pages', 'read_private_posts', 'read_private_pages',
        'upload_files', 'read', 'create_posts',
    ];
    if ( in_array( $cap, $content_caps, true ) ) {
        return 'Content';
    }

    $core_caps = [
        'manage_options', 'manage_categories', 'moderate_comments', 'edit_theme_options',
        'list_users', 'edit_users', 'delete_users', 'create_users', 'promote_users', 'remove_users',
        'edit_files', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'delete_plugins',
        'install_themes', 'edit_themes', 'delete_themes', 'update_themes', 'switch_themes',
        'export', 'import', 'edit_dashboard', 'manage_links', 'unfiltered_html', 'unfiltered_upload',
        'update_core', 'install_languages', 'resume_plugins', 'resume_themes', 'view_site_health_checks',
        'delete_site', 'customize', 'edit_css',
    ];
    if ( in_array( $cap, $core_caps, true ) ) {
        return 'WordPress Core';
    }

    return 'Other';
}

// =============================================================================
// Unused capability cleanup (added 2026-10-24)
// -----------------------------------------------------------------------------
// Capabilities still saved on roles that nothing on the site checks anymore:
// leftovers from uninstalled plugins, from removed IvyWeb features, duplicate
// post-type registrations, and a couple of junk entries. Shown as a preview on
// the Access Control page; removed from every role (and any user who was
// given one directly) when an admin confirms.
// =============================================================================

function ivy_access_unused_cap_rules() {
    return [
        '/tribe_events|aggregator-records/'                => 'The Events Calendar (uninstalled)',
        '/mtt_/'                                           => 'Task tracker plugin (uninstalled)',
        '/(^|_)man_dirs?$/'                                => 'Old manager directory plugin (uninstalled)',
        '/document_departments/'                           => 'Old documents plugin (uninstalled)',
        '/^wf2fa_/'                                        => 'Wordfence 2FA (uninstalled)',
        '/^(ivy_tools_capability|tb_secure|check_links)$|link_checker/' => 'Old tools no longer in IvyWeb',
        '/fools_activit|engagement_response/'              => 'Engagement Challenge (removed)',
        '/(^|_)fools_events?$/'                            => 'Unused "fools_event" post type (Fools events use ivy_event)',
        '/fools_galleries$/'                               => 'Duplicate of the fools_gallery capabilities',
        '/ivy_leafs$/'                                     => 'Duplicate of the ivy_leaves capabilities',
        '/^(manage_mrb_rooms|manage_ivy_tools|create_roles|edit_roles|edit_post)$/' => 'Not checked by anything on the site (User Role Editor uses ure_* caps)',
        '/^do_not_allow$/'                                 => 'WordPress "never allow" placeholder — should never be granted',
        '/^(edit|delete|publish|read|create)_(others_|private_|published_)?s$/' => 'Junk (no post type)',
    ];
}

/** [ cap => [ 'why' => ..., 'roles' => [ role names ] ] ] for caps currently on any role. */
function ivy_access_find_unused_caps() {
    $rules = ivy_access_unused_cap_rules();
    $found = [];
    foreach ( wp_roles()->roles as $slug => $data ) {
        foreach ( array_keys( (array) ( $data['capabilities'] ?? [] ) ) as $cap ) {
            foreach ( $rules as $pattern => $why ) {
                if ( preg_match( $pattern, $cap ) ) {
                    $found[ $cap ]['why']     = $why;
                    $found[ $cap ]['roles'][] = translate_user_role( $data['name'] );
                    break;
                }
            }
        }
    }
    ksort( $found );
    return $found;
}

add_action( 'admin_post_ivy_access_remove_unused_caps', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission denied.' );
    check_admin_referer( 'ivy_access_remove_unused_caps' );

    $unused  = array_keys( ivy_access_find_unused_caps() );
    $removed = 0;
    if ( $unused ) {
        foreach ( array_keys( wp_roles()->roles ) as $slug ) {
            $role = get_role( $slug );
            if ( ! $role ) continue;
            foreach ( $unused as $cap ) {
                if ( $role->has_cap( $cap ) || array_key_exists( $cap, $role->capabilities ) ) {
                    $role->remove_cap( $cap );
                    $removed++;
                }
            }
        }
        // Capabilities granted to individual users (User Role Editor allows that).
        foreach ( get_users( [ 'fields' => 'all' ] ) as $user ) {
            foreach ( $unused as $cap ) {
                if ( array_key_exists( $cap, (array) $user->caps ) ) $user->remove_cap( $cap );
            }
        }
    }

    wp_safe_redirect( add_query_arg( [ 'page' => 'ivy-access-control', 'ivy_caps_removed' => count( $unused ) ], admin_url( 'users.php' ) ) );
    exit;
} );

function ivy_access_render_unused_caps_box() {
    if ( isset( $_GET['ivy_caps_removed'] ) ) {
        echo '<div class="notice notice-success is-dismissible"><p>Removed ' . absint( $_GET['ivy_caps_removed'] ) . ' unused capabilities from every role.</p></div>';
    }
    $unused = ivy_access_find_unused_caps();
    if ( ! $unused ) return;

    $by_why = [];
    foreach ( $unused as $cap => $info ) $by_why[ $info['why'] ][ $cap ] = $info['roles'];
    ?>
    <div class="notice notice-warning" style="padding:12px 16px;">
        <p style="margin:0 0 8px;"><strong><?php echo count( $unused ); ?> capabilities are still saved on roles but nothing on the site uses them.</strong></p>
        <details>
            <summary style="cursor:pointer;">Show what would be removed</summary>
            <?php foreach ( $by_why as $why => $caps ) : ?>
                <p style="margin:12px 0 4px;"><strong><?php echo esc_html( $why ); ?></strong> (<?php echo count( $caps ); ?>)</p>
                <ul style="margin:0 0 0 18px;list-style:disc;">
                    <?php foreach ( $caps as $cap => $role_names ) : ?>
                        <li><code><?php echo esc_html( $cap ); ?></code> — <?php echo esc_html( implode( ', ', array_unique( $role_names ) ) ); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </details>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px;"
              onsubmit="return confirm('Remove these <?php echo count( $unused ); ?> capabilities from every role? Take a backup first if you want to be able to undo this.');">
            <input type="hidden" name="action" value="ivy_access_remove_unused_caps">
            <?php wp_nonce_field( 'ivy_access_remove_unused_caps' ); ?>
            <button type="submit" class="button button-primary">Remove unused capabilities</button>
        </form>
    </div>
    <?php
}

function ivy_access_capability_catalog() {
    $caps    = ivy_access_get_all_capabilities();
    $grouped = [];

    foreach ( $caps as $cap ) {
        $group           = ivy_access_capability_group_for( $cap );
        $label           = ucwords( str_replace( '_', ' ', $cap ) );
        $grouped[ $group ][ $cap ] = [ $label, $cap ];
    }

    ksort( $grouped );
    foreach ( $grouped as &$entries ) {
        uasort( $entries, function( $a, $b ) {
            return strcasecmp( $a[0], $b[0] );
        } );
    }
    unset( $entries );

    return $grouped;
}

// =============================================================================
// AJAX: Save Menu Visibility
// =============================================================================

add_action( 'wp_ajax_ivy_access_save_menu', function() {
    check_ajax_referer( 'ivy_access_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied.' );
    }

    $role = isset( $_POST['role'] ) ? sanitize_key( $_POST['role'] ) : '';
    if ( ! $role || ! wp_roles()->is_role( $role ) ) {
        wp_send_json_error( 'Invalid role.' );
    }

    $hidden_raw = isset( $_POST['hidden'] ) ? (array) $_POST['hidden'] : [];
    $hidden     = [];
    foreach ( $hidden_raw as $slug ) {
        $slug = sanitize_text_field( wp_unslash( $slug ) );
        if ( $slug !== '' ) {
            $hidden[] = ivy_access_normalize_slug( $slug );
        }
    }
    $hidden = array_values( array_unique( $hidden ) );

    $rules = get_option( 'ivy_menu_access_rules', [] );
    if ( ! isset( $rules[ $role ] ) || ! is_array( $rules[ $role ] ) ) {
        $rules[ $role ] = [];
    }
    $rules[ $role ]['hidden'] = $hidden;

    update_option( 'ivy_menu_access_rules', $rules );

    wp_send_json_success( [ 'hidden' => $hidden ] );
} );

// =============================================================================
// AJAX: Save Capabilities
// =============================================================================

add_action( 'wp_ajax_ivy_access_save_caps', function() {
    check_ajax_referer( 'ivy_access_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied.' );
    }

    $role_slug = isset( $_POST['role'] ) ? sanitize_key( $_POST['role'] ) : '';
    if ( ! $role_slug || ! wp_roles()->is_role( $role_slug ) ) {
        wp_send_json_error( 'Invalid role.' );
    }

    $role = get_role( $role_slug );
    if ( ! $role ) {
        wp_send_json_error( 'Role not found.' );
    }

    // Caps sent are the ones that should be ON. Matched exactly against the
    // catalog below, so anything not in it is ignored (no sanitize_key: it
    // lowercases, which would silently strip a mixed-case cap on every save).
    $on_keys = isset( $_POST['caps'] ) ? array_map( 'strval', (array) wp_unslash( $_POST['caps'] ) ) : [];

    $cap_map = [];
    foreach ( ivy_access_capability_catalog() as $group => $entries ) {
        foreach ( $entries as $key => $entry ) {
            $targets = is_array( $entry[1] ) ? $entry[1] : [ $entry[1] ];
            $cap_map[ $key ] = $targets;
        }
    }

    foreach ( $cap_map as $key => $targets ) {
        $should_have = in_array( $key, $on_keys, true );
        foreach ( $targets as $cap ) {
            if ( $should_have ) {
                $role->add_cap( $cap );
            } else {
                $role->remove_cap( $cap );
            }
        }
    }

    wp_send_json_success( [ 'caps' => array_values( array_intersect( $on_keys, array_keys( $cap_map ) ) ) ] );
} );

// =============================================================================
// Visible-count badge helper
// =============================================================================

function ivy_access_visible_count( $role_slug ) {
    global $menu, $submenu;
    $count = 0;

    if ( is_array( $menu ) ) {
        foreach ( $menu as $item ) {
            $slug = $item[2] ?? '';
            if ( $slug && ivy_access_slug_visible_for_roles( $slug, [ $role_slug ] ) ) {
                $count++;
            }
        }
    }
    if ( is_array( $submenu ) ) {
        foreach ( $submenu as $items ) {
            foreach ( $items as $item ) {
                $slug = $item[2] ?? '';
                if ( $slug && ivy_access_slug_visible_for_roles( $slug, [ $role_slug ] ) ) {
                    $count++;
                }
            }
        }
    }
    return $count;
}

// =============================================================================
// Capabilities grid: one row per content type, one column per action.
// Every capability in the catalog lands in exactly one checkbox (a grid cell
// or "Other permissions") — the save handler removes anything not sent, so
// nothing may be left out of the page.
// =============================================================================

function ivy_access_cap_columns() {
    return [
        'read'     => 'View',
        'create'   => 'Create',
        'edit'     => 'Edit own',
        'publish'  => 'Publish',
        'edit_pub' => 'Edit published',
        'edit_oth' => 'Edit others',
        'delete'   => 'Delete own',
        'del_pub'  => 'Delete published',
        'del_oth'  => 'Delete others',
        'private'  => 'Private',
    ];
}

function ivy_access_build_cap_layout( $catalog ) {
    $rows  = [];
    $other = [];

    // Post type labels keyed by their "edit_posts" capability (edit_ivy_events → "Events")
    $pt_labels = [];
    foreach ( get_post_types( [], 'objects' ) as $pt ) {
        if ( ! empty( $pt->cap->edit_posts ) && ! isset( $pt_labels[ $pt->cap->edit_posts ] ) ) {
            $pt_labels[ $pt->cap->edit_posts ] = $pt->labels->name;
        }
    }

    foreach ( $catalog as $group => $entries ) {
        $caps = array_keys( $entries );
        $set  = array_flip( $caps );
        $used = [];

        // A content type shows up as a family: edit_others_X, publish_X, read_private_X …
        $bases = [];
        foreach ( $caps as $c ) {
            if ( preg_match( '/^(?:edit_others|edit_published|edit_private|delete_others|delete_published|delete_private|read_private|publish)_(.+)$/', $c, $m ) ) {
                $bases[ $m[1] ] = true;
            }
        }

        $singulars_of = function( $p ) {
            return array_values( array_diff( array_unique( [
                preg_replace( '/ies$/', 'y', $p ),
                preg_replace( '/ves$/', 'f', $p ),
                preg_replace( '/es$/', '', $p ),
                preg_replace( '/s$/', '', $p ),
            ] ), [ $p ] ) );
        };
        // Some plugins also register singular "others" caps (edit_others_club next to
        // edit_others_clubs) — fold the singular family into the plural row.
        foreach ( array_keys( $bases ) as $p ) {
            foreach ( $singulars_of( $p ) as $s ) {
                unset( $bases[ $s ] );
            }
        }

        foreach ( array_keys( $bases ) as $p ) {
            $forms = array_merge( [ $p ], $singulars_of( $p ) );
            $pre   = [
                'read'     => [ 'read_' ],
                'create'   => [ 'create_' ],
                'edit'     => [ 'edit_' ],
                'publish'  => [ 'publish_' ],
                'edit_pub' => [ 'edit_published_' ],
                'edit_oth' => [ 'edit_others_' ],
                'delete'   => [ 'delete_' ],
                'del_pub'  => [ 'delete_published_' ],
                'del_oth'  => [ 'delete_others_' ],
                'private'  => [ 'read_private_', 'edit_private_', 'delete_private_' ],
            ];
            $want = [];
            foreach ( $pre as $col => $prefixes ) {
                foreach ( $prefixes as $pf ) {
                    foreach ( $forms as $f ) {
                        $want[ $col ][] = $pf . $f;
                    }
                }
            }

            $cells = [];
            foreach ( $want as $col => $list ) {
                $have = [];
                foreach ( $list as $c ) {
                    if ( isset( $set[ $c ] ) && ! isset( $used[ $c ] ) ) {
                        $have[]     = $c;
                        $used[ $c ] = true;
                    }
                }
                if ( $have ) {
                    $cells[ $col ] = $have;
                }
            }
            if ( ! $cells ) continue;

            $label = $pt_labels[ 'edit_' . $p ] ?? ucwords( str_replace( '_', ' ', $p ) );
            $rows[] = [ 'group' => $group, 'label' => $label, 'id' => sanitize_html_class( $group . '-' . $p ), 'cells' => $cells ];
        }

        foreach ( $caps as $c ) {
            if ( ! isset( $used[ $c ] ) ) {
                $other[ $group ][ $c ] = $entries[ $c ][0];
            }
        }
    }

    usort( $rows, function( $a, $b ) {
        return strcasecmp( $a['group'] . ' ' . $a['label'], $b['group'] . ' ' . $b['label'] );
    } );

    return [ $rows, $other ];
}

/** Checkbox for a list of caps: checked when the role has all, half-checked when some. */
function ivy_access_cap_checkbox( $caps, $role_obj, $extra_attrs = '' ) {
    $have = [];
    foreach ( $caps as $c ) {
        if ( $role_obj && $role_obj->has_cap( $c ) ) $have[] = $c;
    }
    $all     = count( $have ) === count( $caps );
    $partial = $have && ! $all;
    printf(
        '<input type="checkbox" class="ivy-ac-cap-cb" data-caps="%s" data-have="%s"%s%s %s title="%s">',
        esc_attr( implode( ' ', $caps ) ),
        esc_attr( implode( ' ', $have ) ),
        $all ? ' checked' : '',
        $partial ? ' data-partial="1"' : '',
        $extra_attrs,
        esc_attr( implode( ', ', $caps ) )
    );
}

// =============================================================================
// Page-scoped styles
// =============================================================================

add_action( 'admin_print_styles-users_page_ivy-access-control', 'ivy_access_control_assets' );
function ivy_access_control_assets() {
    ?>
    <style>
        .ivy-ac-wrap { display: flex; gap: 20px; margin-top: 16px; align-items: flex-start; }
        .ivy-ac-rail { width: 200px; flex-shrink: 0; position: sticky; top: 46px; max-height: calc(100vh - 60px); overflow-y: auto; }
        .ivy-ac-role-row {
            display: flex; align-items: center; justify-content: space-between;
            padding: 7px 12px; margin-bottom: 4px; background: #fff;
            border: 1px solid #dcdcde; border-radius: 5px; text-decoration: none;
            color: #1d2327; font-weight: 500; font-size: 13px;
        }
        .ivy-ac-role-row:hover { border-color: #2271b1; color: #1d2327; }
        .ivy-ac-role-row.active { background: #2271b1; color: #fff; border-color: #2271b1; }
        .ivy-ac-role-row .count { font-size: 11px; font-weight: 600; opacity: .75; background: rgba(0,0,0,.06); padding: 1px 7px; border-radius: 10px; }
        .ivy-ac-role-row.active .count { background: rgba(255,255,255,.2); }

        .ivy-ac-main { flex: 1; min-width: 0; background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 16px 20px; }

        .ivy-ac-tabs { display: flex; align-items: center; gap: 4px; margin-bottom: 14px; border-bottom: 1px solid #dcdcde; }
        .ivy-ac-tab { padding: 10px 16px; cursor: pointer; border: none; background: none; font-weight: 600; font-size: 14px; color: #646970; border-bottom: 2px solid transparent; }
        .ivy-ac-tab.active { color: #2271b1; border-bottom-color: #2271b1; }
        .ivy-ac-panel { display: none; }
        .ivy-ac-panel.active { display: block; }
        .ivy-ac-saved-flash { color: #00a32a; font-weight: 600; margin-left: auto; opacity: 0; transition: opacity .3s; font-size: 13px; }
        .ivy-ac-saved-flash.show { opacity: 1; }
        .ivy-ac-saved-flash.error { color: #d63638; }

        .ivy-ac-toolbar { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .ivy-ac-toolbar input[type="text"] { width: 260px; }
        .ivy-ac-toolbar .ivy-ac-hint { color: #646970; font-size: 12px; }

        /* Shared: multi-column cards (menu items / other permissions) */
        .ivy-ac-cards { column-width: 240px; column-gap: 14px; }
        .ivy-ac-card { break-inside: avoid; display: inline-block; width: 100%; margin: 0 0 14px; border: 1px solid #e2e4e7; border-radius: 6px; background: #fff; }
        .ivy-ac-card-head { display: flex; align-items: center; gap: 6px; padding: 7px 10px; background: #f6f7f7; border-bottom: 1px solid #e2e4e7; font-weight: 600; font-size: 13px; border-radius: 6px 6px 0 0; }
        .ivy-ac-card-head label { display: flex; align-items: center; gap: 6px; cursor: pointer; flex: 1; }
        .ivy-ac-card-body { padding: 5px 10px 7px; }
        .ivy-ac-card-body:empty { display: none; }
        .ivy-ac-card-body label { display: flex; align-items: flex-start; gap: 6px; padding: 2px 0; font-size: 12.5px; line-height: 1.5; cursor: pointer; }
        .ivy-ac-card-body input, .ivy-ac-card-head input { margin: 2px 0 0 !important; }
        .ivy-ac-card.ivy-ac-off .ivy-ac-card-head { color: #8c8f94; }

        /* Capabilities grid */
        .ivy-ac-section-title { font-size: 14px; font-weight: 600; margin: 4px 0 8px; }
        .ivy-ac-grid-wrap { overflow-x: auto; margin-bottom: 22px; border: 1px solid #e2e4e7; border-radius: 6px; }
        table.ivy-ac-grid { border-collapse: collapse; width: 100%; font-size: 13px; }
        .ivy-ac-grid th, .ivy-ac-grid td { padding: 5px 8px; border-bottom: 1px solid #f0f0f1; text-align: center; }
        .ivy-ac-grid thead th { position: sticky; top: 0; background: #f6f7f7; font-size: 11.5px; font-weight: 600; color: #50575e; line-height: 1.25; vertical-align: bottom; border-bottom: 1px solid #e2e4e7; z-index: 1; }
        .ivy-ac-grid th.ivy-ac-type, .ivy-ac-grid td.ivy-ac-type { text-align: left; white-space: nowrap; }
        .ivy-ac-grid td.ivy-ac-type label { display: flex; align-items: center; gap: 8px; cursor: pointer; }
        .ivy-ac-grid td.ivy-ac-type small { display: block; color: #8c8f94; font-weight: 400; font-size: 11px; }
        .ivy-ac-grid tbody tr:hover { background: #f6f7f7; }
        .ivy-ac-grid td.ivy-ac-na { color: #c3c4c7; }
        .ivy-ac-grid input { margin: 0 !important; }
    </style>
    <?php
}

// =============================================================================
// Render page
// =============================================================================

function ivy_access_render_advanced( $embedded = false ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to access this page.' );
    }

    $roles        = ivy_access_get_roles();
    $current_role = isset( $_GET['role'] ) ? sanitize_key( $_GET['role'] ) : '';
    if ( ! $current_role || ! isset( $roles[ $current_role ] ) ) {
        $keys         = array_keys( $roles );
        $current_role = $keys[0] ?? '';
    }

    $rules           = get_option( 'ivy_menu_access_rules', [] );
    $hidden_for_role = isset( $rules[ $current_role ]['hidden'] ) ? (array) $rules[ $current_role ]['hidden'] : [];

    $role_obj = get_role( $current_role );
    $catalog  = ivy_access_capability_catalog();
    list( $grid_rows, $other_caps ) = ivy_access_build_cap_layout( $catalog );
    $columns  = ivy_access_cap_columns();

    // Only show columns that at least one row uses
    $used_cols = [];
    foreach ( $grid_rows as $r ) {
        foreach ( $r['cells'] as $col => $x ) $used_cols[ $col ] = true;
    }
    $columns = array_intersect_key( $columns, $used_cols );

    global $menu, $submenu;
    $nonce = wp_create_nonce( 'ivy_access_nonce' );
    ?>
    <div class="<?php echo $embedded ? 'ivy-ac-advanced' : 'wrap'; ?>">
        <?php if ( ! $embedded ) : ?>
        <h1>Access Control</h1>
        <?php ivy_access_render_unused_caps_box(); ?>
        <?php endif; ?>

        <div class="ivy-ac-wrap">
            <div class="ivy-ac-rail">
                <?php foreach ( $roles as $slug => $label ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'users.php?page=ivy-access-control&tab=advanced&role=' . $slug ) ); ?>"
                       class="ivy-ac-role-row <?php echo $slug === $current_role ? 'active' : ''; ?>"
                       data-role="<?php echo esc_attr( $slug ); ?>">
                        <span><?php echo esc_html( $label ); ?></span>
                        <span class="count"><?php echo intval( ivy_access_visible_count( $slug ) ); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="ivy-ac-main">
                <div class="ivy-ac-tabs">
                    <button type="button" class="ivy-ac-tab active" data-tab="menu">Menu Visibility</button>
                    <button type="button" class="ivy-ac-tab" data-tab="caps">Capabilities</button>
                    <span class="ivy-ac-saved-flash" id="ivy-ac-flash">Saved</span>
                </div>

                <!-- Menu Visibility -->
                <div class="ivy-ac-panel active" data-panel="menu">
                    <div class="ivy-ac-toolbar">
                        <input type="text" class="ivy-ac-search" data-target="#ivy-ac-menu-tree" placeholder="Search menu items…">
                        <span class="ivy-ac-hint">Checked = shown to <?php echo esc_html( $roles[ $current_role ] ?? $current_role ); ?>. Unchecking a main menu hides its sub-items too.</span>
                    </div>
                    <div id="ivy-ac-menu-tree" class="ivy-ac-cards" data-role="<?php echo esc_attr( $current_role ); ?>">
                        <?php if ( is_array( $menu ) ) : ?>
                            <?php foreach ( $menu as $item ) :
                                $slug = $item[2] ?? '';
                                if ( ! $slug || strpos( $slug, 'separator' ) === 0 ) continue;
                                $title        = trim( wp_strip_all_tags( preg_replace( '#<span[^>]*class="[^"]*(update-plugins|awaiting-mod|count)[^"]*"[^>]*>.*?</span>#is', '', $item[0] ?? $slug ) ) );
                                if ( $title === '' ) $title = $slug;
                                $lookup_slug  = ivy_access_normalize_slug( $slug );
                                $is_hidden    = in_array( $lookup_slug, $hidden_for_role, true );
                                $children_raw = isset( $submenu[ $slug ] ) ? $submenu[ $slug ] : [];
                                $children     = array_filter( $children_raw, function( $child ) use ( $slug ) {
                                    $child_slug = $child[2] ?? '';
                                    return $child_slug !== '' && $child_slug !== $slug;
                                } );
                                ?>
                                <div class="ivy-ac-card<?php echo $is_hidden ? ' ivy-ac-off' : ''; ?>">
                                    <div class="ivy-ac-card-head">
                                        <label>
                                            <input type="checkbox" class="ivy-ac-menu-toggle ivy-ac-parent" data-slug="<?php echo esc_attr( $lookup_slug ); ?>" data-title="<?php echo esc_attr( $title ); ?>" <?php checked( ! $is_hidden ); ?>>
                                            <?php echo esc_html( $title ); ?>
                                        </label>
                                    </div>
                                    <div class="ivy-ac-card-body"><?php foreach ( $children as $child ) :
                                            $child_slug        = $child[2] ?? '';
                                            if ( ! $child_slug ) continue;
                                            $child_title       = trim( wp_strip_all_tags( preg_replace( '#<span[^>]*class="[^"]*(update-plugins|awaiting-mod|count)[^"]*"[^>]*>.*?</span>#is', '', $child[0] ?? $child_slug ) ) );
                                            if ( $child_title === '' ) $child_title = $child_slug;
                                            $child_lookup_slug = ivy_access_normalize_slug( $child_slug );
                                            $child_hidden      = in_array( $child_lookup_slug, $hidden_for_role, true );
                                            ?>
                                            <label>
                                                <input type="checkbox" class="ivy-ac-menu-toggle ivy-ac-child" data-parent="<?php echo esc_attr( $lookup_slug ); ?>" data-slug="<?php echo esc_attr( $child_lookup_slug ); ?>" data-title="<?php echo esc_attr( $child_title ); ?>" <?php checked( ! $child_hidden ); ?>>
                                                <?php echo esc_html( $child_title ); ?>
                                            </label>
                                        <?php endforeach; ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Capabilities -->
                <div class="ivy-ac-panel" data-panel="caps">
                    <div id="ivy-ac-caps" data-role="<?php echo esc_attr( $current_role ); ?>">
                        <div class="ivy-ac-toolbar">
                            <input type="text" class="ivy-ac-search" data-target="#ivy-ac-caps" placeholder="Search content types or permissions…">
                            <span class="ivy-ac-hint">Hover a checkbox to see the exact capability. A dash means that action doesn't exist for that type.</span>
                        </div>

                        <?php if ( $grid_rows ) : ?>
                            <div class="ivy-ac-section-title">Content types</div>
                            <div class="ivy-ac-grid-wrap">
                                <table class="ivy-ac-grid">
                                    <thead>
                                        <tr>
                                            <th class="ivy-ac-type">Content type <small style="font-weight:400">(checkbox = all)</small></th>
                                            <?php foreach ( $columns as $col_label ) : ?>
                                                <th><?php echo esc_html( $col_label ); ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $grid_rows as $row ) : ?>
                                            <tr class="ivy-ac-filterable" data-row="<?php echo esc_attr( $row['id'] ); ?>">
                                                <td class="ivy-ac-type">
                                                    <label>
                                                        <input type="checkbox" class="ivy-ac-all" data-scope="<?php echo esc_attr( $row['id'] ); ?>">
                                                        <span><?php echo esc_html( $row['label'] ); ?>
                                                            <?php if ( strcasecmp( $row['label'], $row['group'] ) !== 0 ) : ?><small><?php echo esc_html( $row['group'] ); ?></small><?php endif; ?>
                                                        </span>
                                                    </label>
                                                </td>
                                                <?php foreach ( array_keys( $columns ) as $col ) : ?>
                                                    <?php if ( isset( $row['cells'][ $col ] ) ) : ?>
                                                        <td><?php ivy_access_cap_checkbox( $row['cells'][ $col ], $role_obj, 'data-scope="' . esc_attr( $row['id'] ) . '"' ); ?></td>
                                                    <?php else : ?>
                                                        <td class="ivy-ac-na">–</td>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <?php if ( $other_caps ) : ?>
                            <div class="ivy-ac-section-title">Other permissions</div>
                            <div class="ivy-ac-cards">
                                <?php foreach ( $other_caps as $group => $caps ) :
                                    $scope = sanitize_html_class( 'other-' . $group ); ?>
                                    <div class="ivy-ac-card ivy-ac-filterable">
                                        <div class="ivy-ac-card-head">
                                            <label>
                                                <input type="checkbox" class="ivy-ac-all" data-scope="<?php echo esc_attr( $scope ); ?>">
                                                <?php echo esc_html( $group ); ?>
                                            </label>
                                        </div>
                                        <div class="ivy-ac-card-body">
                                            <?php foreach ( $caps as $cap => $label ) : ?>
                                                <label>
                                                    <?php ivy_access_cap_checkbox( [ $cap ], $role_obj, 'data-scope="' . esc_attr( $scope ) . '"' ); ?>
                                                    <?php echo esc_html( $label ); ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function(){
        var nonce = <?php echo wp_json_encode( $nonce ); ?>;
        var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;

        var flashEl = document.getElementById('ivy-ac-flash');
        function flash(ok) {
            if (!flashEl) return;
            flashEl.textContent = ok ? 'Saved' : 'Save failed — reload and try again';
            flashEl.classList.toggle('error', !ok);
            flashEl.classList.add('show');
            setTimeout(function(){ flashEl.classList.remove('show'); }, ok ? 1200 : 5000);
        }

        function post(action, extra) {
            var params = new URLSearchParams();
            params.append('action', action);
            params.append('nonce', nonce);
            for (var k in extra) {
                if (!extra.hasOwnProperty(k)) continue;
                var v = extra[k];
                if (Array.isArray(v)) {
                    v.forEach(function(item){ params.append(k + '[]', item); });
                } else {
                    params.append(k, v);
                }
            }
            return fetch(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            }).then(function(r){ return r.json(); })
              .then(function(j){ flash(j && j.success); })
              .catch(function(){ flash(false); });
        }

        // Tabs (remember the last one used)
        var tabs = document.querySelectorAll('.ivy-ac-tab');
        var panels = document.querySelectorAll('.ivy-ac-panel');
        function showTab(name) {
            var tab = document.querySelector('.ivy-ac-tab[data-tab="' + name + '"]');
            if (!tab) return;
            tabs.forEach(function(t){ t.classList.remove('active'); });
            panels.forEach(function(p){ p.classList.remove('active'); });
            tab.classList.add('active');
            document.querySelector('.ivy-ac-panel[data-panel="' + name + '"]').classList.add('active');
            try { localStorage.setItem('ivyAcTab', name); } catch (e) {}
        }
        tabs.forEach(function(tab){
            tab.addEventListener('click', function(){ showTab(tab.dataset.tab); });
        });
        try { var last = localStorage.getItem('ivyAcTab'); if (last) showTab(last); } catch (e) {}

        // Search boxes
        document.querySelectorAll('.ivy-ac-search').forEach(function(input){
            input.addEventListener('input', function(){
                var term = input.value.toLowerCase();
                var root = document.querySelector(input.dataset.target);
                root.querySelectorAll('.ivy-ac-card, .ivy-ac-filterable').forEach(function(el){
                    el.style.display = (term === '' || el.textContent.toLowerCase().indexOf(term) !== -1) ? '' : 'none';
                });
            });
        });

        // ---------------- Menu Visibility ----------------
        var menuTree = document.getElementById('ivy-ac-menu-tree');
        var menuSaveTimer = null;
        var pendingMenuSave = null;

        function syncByTitle(sourceCb) {
            var title = sourceCb.dataset.title;
            if (!title) return;
            menuTree.querySelectorAll('.ivy-ac-menu-toggle').forEach(function(cb){
                if (cb !== sourceCb && cb.dataset.title === title) cb.checked = sourceCb.checked;
            });
        }
        function refreshCards() {
            menuTree.querySelectorAll('.ivy-ac-card').forEach(function(card){
                var p = card.querySelector('.ivy-ac-parent');
                card.classList.toggle('ivy-ac-off', p && !p.checked);
            });
        }
        function collectHiddenAndSave() {
            pendingMenuSave = function() {
                var hidden = [], seen = {};
                menuTree.querySelectorAll('.ivy-ac-menu-toggle').forEach(function(cb){
                    if (!cb.checked && !seen[cb.dataset.slug]) {
                        seen[cb.dataset.slug] = true;
                        hidden.push(cb.dataset.slug);
                    }
                });
                post('ivy_access_save_menu', { role: menuTree.dataset.role, hidden: hidden });
                pendingMenuSave = null;
            };
            clearTimeout(menuSaveTimer);
            menuSaveTimer = setTimeout(pendingMenuSave, 400);
        }

        if (menuTree) {
            menuTree.querySelectorAll('.ivy-ac-parent').forEach(function(parentCb){
                parentCb.addEventListener('change', function(){
                    parentCb.closest('.ivy-ac-card').querySelectorAll('.ivy-ac-child').forEach(function(childCb){
                        childCb.checked = parentCb.checked;
                        syncByTitle(childCb);
                    });
                    syncByTitle(parentCb);
                    refreshCards();
                    collectHiddenAndSave();
                });
            });
            menuTree.querySelectorAll('.ivy-ac-child').forEach(function(childCb){
                childCb.addEventListener('change', function(){
                    syncByTitle(childCb);
                    collectHiddenAndSave();
                });
            });
        }

        // ---------------- Capabilities ----------------
        var capsWrap = document.getElementById('ivy-ac-caps');
        var capsSaveTimer = null;
        var pendingCapsSave = null;

        function collectCapsAndSave() {
            pendingCapsSave = function() {
                var caps = [];
                capsWrap.querySelectorAll('.ivy-ac-cap-cb').forEach(function(cb){
                    // Half-checked (role has some of a combined cell) and untouched: keep exactly what it has
                    var list = cb.indeterminate ? cb.dataset.have : (cb.checked ? cb.dataset.caps : '');
                    if (list) list.split(' ').forEach(function(c){ if (c) caps.push(c); });
                });
                post('ivy_access_save_caps', { role: capsWrap.dataset.role, caps: caps });
                pendingCapsSave = null;
            };
            clearTimeout(capsSaveTimer);
            capsSaveTimer = setTimeout(pendingCapsSave, 400);
        }

        function updateAll(scope) {
            var allCb = capsWrap.querySelector('.ivy-ac-all[data-scope="' + scope + '"]');
            if (!allCb) return;
            var items = capsWrap.querySelectorAll('.ivy-ac-cap-cb[data-scope="' + scope + '"]');
            var on = 0, some = false;
            items.forEach(function(cb){ if (cb.checked) on++; if (cb.indeterminate) some = true; });
            allCb.checked = items.length > 0 && on === items.length;
            allCb.indeterminate = !allCb.checked && (on > 0 || some);
        }

        if (capsWrap) {
            capsWrap.querySelectorAll('.ivy-ac-cap-cb[data-partial]').forEach(function(cb){ cb.indeterminate = true; });
            capsWrap.querySelectorAll('.ivy-ac-all').forEach(function(a){ updateAll(a.dataset.scope); });

            capsWrap.querySelectorAll('.ivy-ac-cap-cb').forEach(function(cb){
                cb.addEventListener('change', function(){
                    cb.indeterminate = false;
                    updateAll(cb.dataset.scope);
                    collectCapsAndSave();
                });
            });
            capsWrap.querySelectorAll('.ivy-ac-all').forEach(function(allCb){
                allCb.addEventListener('change', function(){
                    capsWrap.querySelectorAll('.ivy-ac-cap-cb[data-scope="' + allCb.dataset.scope + '"]').forEach(function(cb){
                        cb.indeterminate = false;
                        cb.checked = allCb.checked;
                    });
                    allCb.indeterminate = false;
                    collectCapsAndSave();
                });
            });
        }

        // Switching roles: flush any pending save first
        document.querySelectorAll('.ivy-ac-role-row').forEach(function(link){
            link.addEventListener('click', function(){
                if (pendingMenuSave) { clearTimeout(menuSaveTimer); pendingMenuSave(); }
                if (pendingCapsSave) { clearTimeout(capsSaveTimer); pendingCapsSave(); }
            });
        });
    })();
    </script>
    <?php
}
