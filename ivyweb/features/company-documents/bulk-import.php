<?php
/**
 * Company Documents — Bulk Import from Media Library
 *
 * The tool that actually replaces FileBird's "drag one file at a time"
 * workflow: browse your existing Media Library in filtered batches (file
 * type / date range / tag status / where the file is used / current
 * FileBird folder, if FileBird's tables are still present), select a
 * batch, and either:
 *   - tag them with one or more ivy_media_category terms (works on any
 *     media — images included),
 *   - tag them with the tag suggested by where they're used, or
 *   - also create a company_document entry for each selected file so it
 *     shows up in [ivy_document_library].
 *
 * Batches are capped at IVYDOC_IMPORT_PER_PAGE (200) per page load on purpose — with thousands of
 * files, one page can't safely process everything in a single request.
 *
 * FileBird's own tables are only ever READ here (to help you triage what's
 * already loosely grouped there) — nothing in this file writes to them.
 *
 * 2026-11-05: added the "where used" index (see ivydoc_build_usage_index),
 * the Tag status + Used in filters, the Used in / Suggested tag columns and
 * the "Apply Suggested Tag(s)" action.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'IVYDOC_IMPORT_PER_PAGE', 200 ); // raised from 50 on 2026-11-05 so big batches (e.g. hundreds of unused files) can be selected at once
// Bump whenever ivydoc_build_usage_index() gains a new source, so cached
// indexes from before the change are rebuilt instead of trusted.
define( 'IVYDOC_USAGE_INDEX_VERSION', 3 );

// Parent is null — hidden since 2026-09-22 (previously this was
// 'ivyweb-settings' own default landing page; that's now Dashboard
// Builder — see core/settings.php and dashboard-editor.php). Reachable
// only via the "Import from Media Library" card on the Company Documents
// hub (features/company-documents/hub.php).
add_action( 'admin_menu', function() {
    add_submenu_page(
        null,
        'Import from Media Library',
        'Import from Media Library',
        'edit_company_documents',
        'ivy-import-media-library',
        'ivydoc_render_import_page'
    );
}, 20 );

/**
 * Does a FileBird-style folder table exist, and if so which name/columns?
 * Detected defensively — different FileBird versions/forks vary — so this
 * degrades to "no folder filter" rather than erroring if it doesn't match.
 */
function ivydoc_detect_filebird_table() {
    global $wpdb;
    // Confirmed 2026-09-21 against the live DB: FileBird's folder table is
    // just `{prefix}fbv` (id, name, parent, type, ord, created_by) — there
    // is no separate `fbv_folder` table on this install. Kept as a single
    // defensive check (rather than hardcoding the name outright) in case a
    // different FileBird version/fork is ever installed with a renamed table.
    $table = $wpdb->prefix . 'fbv';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( $table ) . "'" ) === $table ) {
        $cols = $wpdb->get_col( "DESC {$table}", 0 );
        if ( in_array( 'name', $cols, true ) && in_array( 'id', $cols, true ) ) {
            return $table;
        }
    }
    return null;
}

// ---------------------------------------------------------------------------
// "Where used" index
//
// Works out, for every Media Library file, where on the site it's used.
// Built in one pass and cached in the `ivydoc_usage_index` option (not
// autoloaded) because checking thousands of files one by one on every page
// load would be far too slow. Rebuild it from the import page after content
// changes.
//
// Sources checked (from a sweep of every IvyWeb feature, 2026-11-05):
//   By attachment ID
//     - post_parent ("attached") — incl. Fools galleries (fools_gallery)
//     - _thumbnail_id (featured image, any post type)
//     - _bulletin_image (Bulletin Board)
//     - _ivy_photo_id (Manager Directory)
//     - _ivydoc_file_id (Documents & Forms)
//     - _ivy_gallery_pending (Fools photos waiting for approval)
//     - landing_page_groups terms on the attachment (Landing Pages)
//     - wp-image-N / [gallery ids] / media block ids in post content
//     - site_icon, theme custom_logo, tfqb_settings[sheet_logo_id]
//   By URL (anything containing the uploads path)
//     - post content (pages, docs, newsletters, notes, every post type)
//     - post meta (hauler company_logo / customer_image / custom hauler
//       fields, external links, anything else storing a URL)
//     - options (omd_floors office map floor plans, dashboard banner, …)
//     - user meta
//   By query (files pulled in at render time, never referenced directly)
//     - [ivy_download_gallery category="slug"] / folder_id="N" in post
//       content, post meta or options — every image it would show
//   Third-party (checked 2026-11-05)
//     - BetterDocs: category icons (termmeta doc_category_image-id), FAQ
//       group icons (termmeta faq_group_icon URL), betterdocs_settings
//       docs_list_icon / print_logo; articles (docs post type) are covered
//       by the generic content/meta/featured-image checks
//     - Theme (Neve-based IvyWeb): theme mods with logo/image/icon keys
//     - EmbedPress: PDF poster images (_ep_pdf_thumbnail_id), branding logo
//       (stored with its URL, covered by the options scan)
//     - Ivy Room Booking, Ivy Sales Academy, Mammoth, PushFeedback, Slodds
//       Random Facts, WP File Manager: don't store Media Library files
// No IvyWeb custom table (mrb_*, omd_seats, hauler_views) stores files.
// ---------------------------------------------------------------------------

/** Suggested tag per post type, where the post type's own plural label isn't the best tag name. */
function ivydoc_usage_suggest_overrides() {
    return [
        'hauler'           => 'Hauler Profiles',
        'fools_gallery'    => 'Fools Gallery',
        'company_document' => 'Documents & Forms',
        'page'             => 'Pages',
        'post'             => 'Posts',
        'docs'             => 'Knowledge Base', // BetterDocs articles
    ];
}

/** Friendly names for options that hold files: option_name => [ label, suggested tag ]. */
function ivydoc_usage_option_labels() {
    return [
        'omd_floors'                 => [ 'Office Map floor plans', 'Office Map' ],
        'ivy_dashboard_banner'       => [ 'Dashboard banner', 'Dashboard' ],
        'ivy_dashboard_banner_draft' => [ 'Dashboard banner (draft)', 'Dashboard' ],
        'tfqb_settings'              => [ 'Quote Builder settings', 'Quote Builder' ],
        'site_icon'                  => [ 'Site icon', 'Branding' ],
        'betterdocs_settings'        => [ 'Knowledge Base settings', 'Knowledge Base' ],
        'embedpress:global_brand'    => [ 'EmbedPress brand logo', 'Branding' ],
        'theme_mods_' . get_stylesheet() => [ 'Theme settings', 'Branding' ],
    ];
}

/** How a file is used, by meta key. */
function ivydoc_usage_meta_how() {
    return [
        '_thumbnail_id'   => 'featured image',
        '_bulletin_image' => 'bulletin image',
        '_ivy_photo_id'   => 'photo',
        '_ivydoc_file_id' => 'document file',
        'company_logo'    => 'logo',
        'customer_image'  => 'customer image',
    ];
}

/** Normalise an uploads-relative path so resized copies (-300x200) and -scaled originals match the original file. */
function ivydoc_usage_norm_path( $path ) {
    $p = strtolower( ltrim( $path, '/' ) );
    $p = preg_replace( '#-\d+x\d+(\.[a-z0-9]+)$#', '$1', $p );
    $p = preg_replace( '#-scaled(\.[a-z0-9]+)$#', '$1', $p );
    return $p;
}

/** Uploads path relative to the site root, e.g. "wp-content/uploads". */
function ivydoc_usage_uploads_rel() {
    $ud  = wp_upload_dir( null, false );
    $rel = trim( (string) wp_parse_url( $ud['baseurl'], PHP_URL_PATH ), '/' );
    return $rel !== '' ? $rel : 'wp-content/uploads';
}

/**
 * Pull every attachment ID referenced in a block of text (HTML, serialized
 * PHP, JSON) — by uploads URL, wp-image-N class, [gallery ids] or media
 * block attributes. Only returns IDs that are real attachments.
 */
function ivydoc_usage_extract( $text, $uploads_rel, $path_map, $is_att ) {
    if ( ! is_string( $text ) || $text === '' ) return [];
    $ids = [];
    $t   = str_replace( '\\/', '/', $text ); // JSON-escaped slashes

    if ( stripos( $t, $uploads_rel ) !== false ) {
        preg_match_all( '#' . preg_quote( $uploads_rel, '#' ) . '/([^\s"\'<>()\\\\?\#,;]+)#i', $t, $m );
        foreach ( $m[1] as $raw ) {
            $key = ivydoc_usage_norm_path( rawurldecode( rtrim( $raw, '.' ) ) );
            if ( isset( $path_map[ $key ] ) ) $ids[] = $path_map[ $key ];
        }
    }
    if ( preg_match_all( '#wp-image-(\d+)#', $t, $m ) ) {
        foreach ( $m[1] as $id ) $ids[] = (int) $id;
    }
    if ( preg_match_all( '#\[gallery[^\]]*\bids=["\']([\d,\s]+)["\']#i', $t, $m ) ) {
        foreach ( $m[1] as $list ) foreach ( explode( ',', $list ) as $id ) $ids[] = (int) $id;
    }
    if ( preg_match_all( '#<!--\s*wp:(?:core/)?(?:image|file|video|audio|cover|media-text|gallery)\s+(\{.*?\})\s*/?-->#s', $t, $m ) ) {
        foreach ( $m[1] as $json ) {
            if ( preg_match_all( '#"(?:id|mediaId)"\s*:\s*(\d+)#', $json, $mm ) ) {
                foreach ( $mm[1] as $id ) $ids[] = (int) $id;
            }
            if ( preg_match_all( '#"ids"\s*:\s*\[([\d,\s]+)\]#', $json, $mm ) ) {
                foreach ( $mm[1] as $list ) foreach ( explode( ',', $list ) as $id ) $ids[] = (int) $id;
            }
        }
    }

    $out = [];
    foreach ( $ids as $id ) {
        if ( isset( $is_att[ $id ] ) ) $out[ $id ] = true;
    }
    return array_keys( $out );
}

/** Build (and cache) the where-used index for the whole Media Library. */
function ivydoc_build_usage_index() {
    global $wpdb;
    @set_time_limit( 300 );

    $uses   = []; // attachment_id => [ key => [ g, l, p, u ] ]
    $groups = []; // group_key => [ label, suggest ]

    // Attachment lookup tables.
    $path_map = [];
    $is_att   = [];
    foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment'" ) as $id ) {
        $is_att[ (int) $id ] = true;
    }
    $rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file'" );
    foreach ( $rows as $r ) {
        $id = (int) $r->post_id;
        if ( isset( $is_att[ $id ] ) ) $path_map[ ivydoc_usage_norm_path( $r->meta_value ) ] = $id;
    }
    unset( $rows );

    $uploads_rel = ivydoc_usage_uploads_rel();
    $like_plain  = '%' . $wpdb->esc_like( $uploads_rel ) . '%';
    $like_json   = '%' . $wpdb->esc_like( str_replace( '/', '\\/', $uploads_rel ) ) . '%';
    $overrides   = ivydoc_usage_suggest_overrides();
    $how_map     = ivydoc_usage_meta_how();

    $add = function( $att_id, $gkey, $glabel, $suggest, $label, $post_id = 0, $user_id = 0 ) use ( &$uses, &$groups ) {
        $uses[ $att_id ][ $gkey . '|' . $label ] = [ 'g' => $gkey, 'l' => $label, 'p' => (int) $post_id, 'u' => (int) $user_id ];
        if ( ! isset( $groups[ $gkey ] ) ) $groups[ $gkey ] = [ 'label' => $glabel, 'suggest' => $suggest ];
    };

    $add_post = function( $att_id, $post_id, $how ) use ( $add, $overrides ) {
        $post = get_post( $post_id );
        if ( $post && $post->post_type === 'revision' ) $post = get_post( $post->post_parent );
        if ( ! $post || in_array( $post->post_status, [ 'trash', 'auto-draft' ], true ) ) return;
        if ( (int) $post->ID === (int) $att_id || $post->post_type === 'attachment' ) return;
        $obj     = get_post_type_object( $post->post_type );
        $plural  = $obj ? $obj->labels->name : ucfirst( $post->post_type );
        $suggest = $overrides[ $post->post_type ] ?? $plural;
        $title   = $post->post_title !== '' ? $post->post_title : '(no title)';
        $add( $att_id, 'pt:' . $post->post_type, $plural, $suggest, $title . ( $how ? ' (' . $how . ')' : '' ), $post->ID );
    };

    // 1. Attached to a post (post_parent) — includes Fools galleries.
    $rows = $wpdb->get_results( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent > 0" );
    _prime_post_caches( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'post_parent' ) ) ), false, false );
    foreach ( $rows as $r ) $add_post( (int) $r->ID, (int) $r->post_parent, 'attached' );
    unset( $rows );

    // 2. ID-based meta keys.
    $id_keys = [ '_thumbnail_id', '_bulletin_image', '_ivy_photo_id', '_ivydoc_file_id' ];
    $rows = $wpdb->get_results(
        "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
         WHERE meta_key IN ('" . implode( "','", array_map( 'esc_sql', $id_keys ) ) . "')"
    );
    _prime_post_caches( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) ) ), false, false );
    foreach ( $rows as $r ) {
        $att = (int) $r->meta_value;
        if ( isset( $is_att[ $att ] ) ) $add_post( $att, (int) $r->post_id, $how_map[ $r->meta_key ] ?? $r->meta_key );
    }
    unset( $rows );

    // 3. Fools photos waiting for approval (detached, flagged on the attachment itself).
    foreach ( $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ivy_gallery_pending'" ) as $id ) {
        $id = (int) $id;
        if ( isset( $is_att[ $id ] ) ) $add( $id, 'fools_pending', 'Fools Gallery (pending approval)', 'Fools Gallery', 'Waiting for approval' );
    }

    // 4. Landing page groups assigned directly to the attachment.
    $rows = $wpdb->get_results(
        "SELECT tr.object_id, t.name FROM {$wpdb->term_relationships} tr
         JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
         JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
         WHERE tt.taxonomy = 'landing_page_groups'"
    );
    foreach ( $rows as $r ) {
        $id = (int) $r->object_id;
        if ( isset( $is_att[ $id ] ) ) $add( $id, 'landing', 'Landing Page Groups', 'Landing Pages', 'Group: ' . $r->name );
    }
    unset( $rows );

    // 5. Post content, in chunks.
    $last = 0;
    do {
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_content FROM {$wpdb->posts}
             WHERE ID > %d
               AND post_type NOT IN ('revision','attachment','customize_changeset','oembed_cache','user_request')
               AND post_status NOT IN ('trash','auto-draft','inherit')
               AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )
             ORDER BY ID ASC LIMIT 300",
            $last, $like_plain, $like_json, '%wp-image-%', '%gallery%'
        ) );
        _prime_post_caches( array_map( 'intval', wp_list_pluck( $rows, 'ID' ) ), false, false );
        foreach ( $rows as $r ) {
            $last = (int) $r->ID;
            foreach ( ivydoc_usage_extract( $r->post_content, $uploads_rel, $path_map, $is_att ) as $att ) {
                $add_post( $att, $last, 'in content' );
            }
        }
        $count = count( $rows );
        unset( $rows );
    } while ( $count === 300 );

    // 6. Post meta holding URLs (hauler logos/customer images, custom fields, links…), in chunks.
    $last = 0;
    do {
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT pm.meta_id, pm.post_id, pm.meta_key, pm.meta_value
             FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_id > %d
               AND p.post_type NOT IN ('attachment','revision')
               AND pm.meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata')
               AND ( pm.meta_value LIKE %s OR pm.meta_value LIKE %s )
             ORDER BY pm.meta_id ASC LIMIT 500",
            $last, $like_plain, $like_json
        ) );
        _prime_post_caches( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) ) ), false, false );
        foreach ( $rows as $r ) {
            $last = (int) $r->meta_id;
            foreach ( ivydoc_usage_extract( $r->meta_value, $uploads_rel, $path_map, $is_att ) as $att ) {
                $add_post( $att, (int) $r->post_id, $how_map[ $r->meta_key ] ?? ltrim( $r->meta_key, '_' ) );
            }
        }
        $count = count( $rows );
        unset( $rows );
    } while ( $count === 500 );

    // 7. Options holding URLs.
    $opt_labels = ivydoc_usage_option_labels();
    $add_option = function( $att, $name ) use ( $add, $opt_labels ) {
        if ( isset( $opt_labels[ $name ] ) ) {
            $add( $att, 'opt:' . $name, $opt_labels[ $name ][0], $opt_labels[ $name ][1], $opt_labels[ $name ][0] );
        } else {
            $add( $att, 'opt:other', 'Other site settings', 'Site Settings', 'Setting: ' . $name );
        }
    };
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT option_name, option_value FROM {$wpdb->options}
         WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s
           AND option_name NOT IN ('ivydoc_usage_index','rewrite_rules')
           AND ( option_value LIKE %s OR option_value LIKE %s )",
        $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $like_plain, $like_json
    ) );
    foreach ( $rows as $r ) {
        foreach ( ivydoc_usage_extract( $r->option_value, $uploads_rel, $path_map, $is_att ) as $att ) {
            $add_option( $att, $r->option_name );
        }
    }
    unset( $rows );

    // 7b. Options holding attachment IDs.
    $site_icon = (int) get_option( 'site_icon' );
    if ( isset( $is_att[ $site_icon ] ) ) $add_option( $site_icon, 'site_icon' );
    $custom_logo = (int) get_theme_mod( 'custom_logo' );
    if ( isset( $is_att[ $custom_logo ] ) ) $add( $custom_logo, 'opt:custom_logo', 'Site logo', 'Branding', 'Site logo' );
    $tfqb = get_option( 'tfqb_settings', [] );
    $tfqb_logo = is_array( $tfqb ) ? (int) ( $tfqb['sheet_logo_id'] ?? 0 ) : 0;
    if ( isset( $is_att[ $tfqb_logo ] ) ) $add( $tfqb_logo, 'opt:tfqb_settings', 'Quote Builder settings', 'Quote Builder', 'Quote sheet logo' );

    // 8. User meta holding URLs.
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta}
         WHERE meta_value LIKE %s OR meta_value LIKE %s",
        $like_plain, $like_json
    ) );
    foreach ( $rows as $r ) {
        $user = get_userdata( (int) $r->user_id );
        if ( ! $user ) continue;
        foreach ( ivydoc_usage_extract( $r->meta_value, $uploads_rel, $path_map, $is_att ) as $att ) {
            $add( $att, 'users', 'User Profiles', 'User Profiles', $user->display_name . ' (' . ltrim( $r->meta_key, '_' ) . ')', 0, $user->ID );
        }
    }
    unset( $rows );

    // 9. [ivy_download_gallery] — pulls images in by tag (category="slug") or
    // FileBird folder (folder_id="N") at render time, so the files are never
    // referenced by URL/ID anywhere. Find every gallery shortcode (post
    // content, post meta, options) and count the images it would show.
    $gallery_hosts = []; // [ 'text' => …, 'label' => …, 'post_id' => … ]
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT ID, post_title, post_content FROM {$wpdb->posts}
         WHERE post_type NOT IN ('revision','attachment') AND post_status NOT IN ('trash','auto-draft','inherit')
           AND post_content LIKE %s",
        '%' . $wpdb->esc_like( 'ivy_download_gallery' ) . '%'
    ) );
    foreach ( $rows as $r ) {
        $gallery_hosts[] = [ 'text' => $r->post_content, 'label' => ( $r->post_title !== '' ? $r->post_title : '(no title)' ), 'post_id' => (int) $r->ID ];
    }
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT pm.post_id, p.post_title, pm.meta_value FROM {$wpdb->postmeta} pm
         JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE p.post_type NOT IN ('revision','attachment') AND p.post_status NOT IN ('trash','auto-draft')
           AND pm.meta_value LIKE %s",
        '%' . $wpdb->esc_like( 'ivy_download_gallery' ) . '%'
    ) );
    foreach ( $rows as $r ) {
        $gallery_hosts[] = [ 'text' => $r->meta_value, 'label' => ( $r->post_title !== '' ? $r->post_title : '(no title)' ), 'post_id' => (int) $r->post_id ];
    }
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT option_name, option_value FROM {$wpdb->options}
         WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s
           AND option_name <> 'ivydoc_usage_index' AND option_value LIKE %s",
        $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', '%' . $wpdb->esc_like( 'ivy_download_gallery' ) . '%'
    ) );
    foreach ( $rows as $r ) {
        $label = ivydoc_usage_option_labels()[ $r->option_name ][0] ?? ( 'Setting: ' . $r->option_name );
        $gallery_hosts[] = [ 'text' => $r->option_value, 'label' => $label, 'post_id' => 0 ];
    }
    unset( $rows );

    if ( $gallery_hosts ) {
        $fbv_ok = (bool) ivydoc_detect_filebird_table();
        $cache  = [];
        // Same selection the shortcode itself makes: images only.
        $images_for = function( $kind, $value ) use ( &$cache, $wpdb, $fbv_ok ) {
            $key = $kind . ':' . $value;
            if ( isset( $cache[ $key ] ) ) return $cache[ $key ];
            $ids = [];
            if ( $kind === 'category' ) {
                $term = get_term_by( 'slug', $value, 'ivy_media_category' );
                if ( $term ) {
                    $ids = get_posts( [
                        'post_type'      => 'attachment',
                        'post_status'    => 'inherit',
                        'post_mime_type' => 'image',
                        'posts_per_page' => -1,
                        'fields'         => 'ids',
                        'tax_query'      => [ [ 'taxonomy' => 'ivy_media_category', 'field' => 'term_id', 'terms' => $term->term_id ] ],
                    ] );
                }
            } elseif ( $kind === 'folder' && $fbv_ok ) {
                $ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT af.attachment_id FROM {$wpdb->prefix}fbv_attachment_folder af
                     JOIN {$wpdb->posts} p ON p.ID = af.attachment_id
                     WHERE af.folder_id = %d AND p.post_mime_type LIKE 'image/%%'",
                    (int) $value
                ) );
            }
            return $cache[ $key ] = array_map( 'intval', $ids );
        };

        $regex = '/' . get_shortcode_regex( [ 'ivy_download_gallery' ] ) . '/s';
        foreach ( $gallery_hosts as $host ) {
            $text = str_replace( '\\"', '"', (string) $host['text'] ); // shortcodes stored inside JSON
            if ( ! preg_match_all( $regex, $text, $m, PREG_SET_ORDER ) ) continue;
            foreach ( $m as $match ) {
                $atts = shortcode_parse_atts( $match[3] );
                if ( ! is_array( $atts ) ) $atts = [];
                $cat = sanitize_title( $atts['category'] ?? '' );
                $fid = absint( $atts['folder_id'] ?? 0 );
                if ( $cat !== '' ) {
                    $ids  = $images_for( 'category', $cat );
                    $what = 'gallery: ' . $cat;
                } elseif ( $fid ) {
                    $ids  = $images_for( 'folder', $fid );
                    $what = 'gallery: FileBird folder ' . $fid;
                } else {
                    continue;
                }
                foreach ( $ids as $att ) {
                    if ( isset( $is_att[ $att ] ) ) {
                        // No suggested tag — these files are already tagged with the gallery's category.
                        $add( $att, 'gallery', 'Download Galleries', '', $host['label'] . ' (' . $what . ')', $host['post_id'] );
                    }
                }
            }
        }
    }

    // 10. Term meta — BetterDocs category icons (by ID), FAQ group icons
    // (by URL), and any other category/tag setting that holds a file URL.
    $is_kb_tax = function( $tax ) {
        return strpos( $tax, 'doc' ) !== false || strpos( $tax, 'betterdocs' ) !== false || $tax === 'knowledge_base';
    };
    $rows = $wpdb->get_results(
        "SELECT tm.meta_value, t.name, tt.taxonomy FROM {$wpdb->termmeta} tm
         JOIN {$wpdb->terms} t ON t.term_id = tm.term_id
         JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
         WHERE tm.meta_key = 'doc_category_image-id'"
    );
    foreach ( $rows as $r ) {
        $att = (int) $r->meta_value;
        if ( isset( $is_att[ $att ] ) ) $add( $att, 'kb', 'Knowledge Base', 'Knowledge Base', 'Category: ' . $r->name . ' (category icon)' );
    }
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT tm.meta_key, tm.meta_value, t.name, tt.taxonomy FROM {$wpdb->termmeta} tm
         JOIN {$wpdb->terms} t ON t.term_id = tm.term_id
         JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
         WHERE tm.meta_value LIKE %s OR tm.meta_value LIKE %s",
        $like_plain, $like_json
    ) );
    foreach ( $rows as $r ) {
        $how = $r->meta_key === 'faq_group_icon' ? 'FAQ group icon' : ltrim( $r->meta_key, '_' );
        foreach ( ivydoc_usage_extract( $r->meta_value, $uploads_rel, $path_map, $is_att ) as $att ) {
            if ( $is_kb_tax( $r->taxonomy ) ) {
                $add( $att, 'kb', 'Knowledge Base', 'Knowledge Base', 'Category: ' . $r->name . ' (' . $how . ')' );
            } else {
                $add( $att, 'terms', 'Category / tag settings', 'Site Settings', $r->name . ' (' . $how . ')' );
            }
        }
    }
    unset( $rows );

    // Pull attachment IDs out of a setting value: int, numeric string, an
    // array/JSON with id / light / dark keys (theme logo), or nested arrays.
    $ids_in_value = function( $value ) use ( &$ids_in_value ) {
        if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) return [ (int) $value ];
        if ( is_string( $value ) && $value !== '' && ( $value[0] === '{' || $value[0] === '[' ) ) {
            $decoded = json_decode( $value, true );
            if ( is_array( $decoded ) ) $value = $decoded;
        }
        if ( ! is_array( $value ) ) return [];
        $out = [];
        foreach ( [ 'id', 'ID', 'light', 'dark', 'attachment_id', 'image_id', 'logo_id' ] as $k ) {
            if ( isset( $value[ $k ] ) ) $out = array_merge( $out, $ids_in_value( $value[ $k ] ) );
        }
        return $out;
    };

    // 11. BetterDocs settings that are media pickers (may be stored by ID).
    $bd = get_option( 'betterdocs_settings', [] );
    if ( is_array( $bd ) ) {
        foreach ( [ 'docs_list_icon' => 'Docs List Icon', 'print_logo' => 'Print Logo' ] as $key => $what ) {
            if ( empty( $bd[ $key ] ) ) continue;
            foreach ( $ids_in_value( $bd[ $key ] ) as $att ) {
                if ( isset( $is_att[ $att ] ) ) $add( $att, 'kb', 'Knowledge Base', 'Knowledge Base', 'Settings: ' . $what );
            }
        }
    }

    // 12. Theme settings holding images by ID (logo light/dark variants,
    // scroll-to-top image, etc. — the IvyWeb theme is Neve-based).
    foreach ( (array) get_theme_mods() as $key => $value ) {
        if ( ! preg_match( '/logo|image|icon|background|favicon/i', (string) $key ) ) continue;
        foreach ( $ids_in_value( $value ) as $att ) {
            if ( isset( $is_att[ $att ] ) ) $add( $att, 'opt:theme', 'Theme settings', 'Branding', 'Theme: ' . $key );
        }
    }

    // 13. EmbedPress PDF previews — EmbedPress generates a poster image for
    // each embedded PDF and links it via _ep_pdf_thumbnail_id on the PDF.
    $rows = $wpdb->get_results(
        "SELECT pm.post_id, pm.meta_value, p.post_title FROM {$wpdb->postmeta} pm
         JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = '_ep_pdf_thumbnail_id'"
    );
    foreach ( $rows as $r ) {
        $att = (int) $r->meta_value;
        if ( isset( $is_att[ $att ] ) ) $add( $att, 'embedpress', 'EmbedPress PDF previews', '', 'Preview of ' . ( $r->post_title !== '' ? $r->post_title : 'PDF #' . $r->post_id ), (int) $r->post_id );
    }
    unset( $rows );

    $list = [];
    foreach ( $uses as $att => $arr ) $list[ $att ] = array_values( $arr );

    $index = [ 'built' => time(), 'v' => IVYDOC_USAGE_INDEX_VERSION, 'uses' => $list, 'groups' => $groups ];
    update_option( 'ivydoc_usage_index', $index, false );
    return $index;
}

/** The cached index, building it on first use. */
function ivydoc_get_usage_index() {
    $index = get_option( 'ivydoc_usage_index' );
    // An index built by an older version of this file (missing sources added
    // since) is rebuilt automatically rather than trusted.
    if ( is_array( $index ) && isset( $index['built'] ) && ( $index['v'] ?? 0 ) === IVYDOC_USAGE_INDEX_VERSION ) return $index;
    return ivydoc_build_usage_index();
}

/** Suggested tag names for one file — optionally only from one "Used in" group. */
function ivydoc_usage_suggestions( $att_id, $index, $only_group = '' ) {
    $out = [];
    foreach ( $index['uses'][ $att_id ] ?? [] as $u ) {
        if ( $only_group && $u['g'] !== $only_group ) continue;
        $s = $index['groups'][ $u['g'] ]['suggest'] ?? '';
        if ( $s !== '' ) $out[ $s ] = true;
    }
    return array_keys( $out );
}

/** One "Used in" entry as HTML, linked to wherever it can be edited. */
function ivydoc_usage_render_use( $u, $groups ) {
    $text = esc_html( ( $groups[ $u['g'] ]['label'] ?? '' ) . ': ' . $u['l'] );
    $link = '';
    if ( ! empty( $u['p'] ) ) {
        $link = get_edit_post_link( $u['p'] ) ?: get_permalink( $u['p'] );
    } elseif ( ! empty( $u['u'] ) ) {
        $link = get_edit_user_link( $u['u'] );
    }
    return $link ? '<a href="' . esc_url( $link ) . '" target="_blank">' . $text . '</a>' : $text;
}

// Rebuild button.
add_action( 'admin_init', function() {
    if ( ( $_GET['page'] ?? '' ) !== 'ivy-import-media-library' || empty( $_GET['ivydoc_rebuild_usage'] ) ) return;
    check_admin_referer( 'ivydoc_rebuild_usage' );
    if ( ! current_user_can( 'edit_company_documents' ) ) return;
    ivydoc_build_usage_index();
    wp_safe_redirect( add_query_arg( 'ivydoc_rebuilt', 1, remove_query_arg( [ 'ivydoc_rebuild_usage', '_wpnonce', 'ivydoc_tagged', 'ivydoc_created', 'ivydoc_skipped' ] ) ) );
    exit;
} );

// ---------------------------------------------------------------------------
// Handle bulk action POST (tag-only, tag + create documents, auto-tag from
// FileBird, apply suggested tags)
// ---------------------------------------------------------------------------

add_action( 'admin_init', function() {
    if ( empty( $_POST['ivydoc_import_action'] ) ) return;
    if ( ! isset( $_POST['ivydoc_import_nonce'] ) || ! wp_verify_nonce( $_POST['ivydoc_import_nonce'], 'ivydoc_import' ) ) return;
    if ( ! current_user_can( 'edit_company_documents' ) ) return;

    global $wpdb;
    $action = $_POST['ivydoc_import_action'];

    $ids = array_map( 'absint', (array) ( $_POST['attachment_ids'] ?? [] ) );
    $ids = array_filter( $ids );

    // "Move Selected to Trash" — only from the "Not used anywhere" view, only
    // when MEDIA_TRASH is on (so nothing is ever permanently deleted here),
    // and each file is re-checked against the where-used index first.
    if ( $action === 'trash_selected' ) {
        $keep = array_intersect_key( $_POST, array_flip( [ 'ivydoc_type', 'ivydoc_folder', 'ivydoc_status', 'ivydoc_usage', 'ivydoc_date_from', 'ivydoc_date_to' ] ) );
        $base = array_merge( $keep, [ 'page' => 'ivy-import-media-library', 'paged' => 1 ] );

        if ( ! defined( 'MEDIA_TRASH' ) || ! MEDIA_TRASH ) {
            wp_safe_redirect( add_query_arg( array_merge( $base, [ 'ivydoc_trash_error' => 'no_media_trash' ] ), admin_url( 'admin.php' ) ) );
            exit;
        }
        if ( ( $_POST['ivydoc_usage'] ?? '' ) !== 'none' ) {
            wp_safe_redirect( add_query_arg( array_merge( $base, [ 'ivydoc_trash_error' => 'wrong_view' ] ), admin_url( 'admin.php' ) ) );
            exit;
        }

        // Fresh check right before trashing — never trust a cached index for a delete.
        $index   = ivydoc_build_usage_index();
        $trashed = 0;
        $kept    = 0;
        foreach ( $ids as $attachment_id ) {
            if ( get_post_type( $attachment_id ) !== 'attachment' ) continue;
            if ( ! empty( $index['uses'][ $attachment_id ] ) || ! current_user_can( 'delete_post', $attachment_id ) ) {
                $kept++;
                continue;
            }
            // With MEDIA_TRASH on, wp_delete_attachment( $id, false ) moves to trash.
            if ( wp_delete_attachment( $attachment_id, false ) ) $trashed++;
        }

        wp_safe_redirect( add_query_arg( array_merge( $base, [ 'ivydoc_trashed' => $trashed, 'ivydoc_trash_kept' => $kept ] ), admin_url( 'admin.php' ) ) );
        exit;
    }

    $term_names = array_filter( array_map( 'trim', explode( ',', wp_unslash( $_POST['ivydoc_categories'] ?? '' ) ) ) );
    $existing_terms = array_map( 'absint', (array) ( $_POST['existing_terms'] ?? [] ) );

    // "Auto-Tag from FileBird Folder" pulls a DIFFERENT term per item — each
    // attachment's own current FileBird folder name, turned into (or matched
    // against) a real ivy_media_category term — rather than one shared value
    // applied to the whole selected batch. Look all of that up up front.
    $folder_name_by_attachment = [];
    if ( $action === 'auto_tag_filebird' && $ids ) {
        $filebird_table = ivydoc_detect_filebird_table();
        if ( $filebird_table ) {
            $id_list = implode( ',', $ids );
            $rows = $wpdb->get_results(
                "SELECT af.attachment_id, f.name FROM {$wpdb->prefix}fbv_attachment_folder af
                 JOIN {$filebird_table} f ON f.id = af.folder_id
                 WHERE af.attachment_id IN ({$id_list})"
            );
            foreach ( $rows as $row ) $folder_name_by_attachment[ (int) $row->attachment_id ] = $row->name;
        }
    }

    // "Apply Suggested Tag(s)" — also per item. If the Used in filter is set
    // to one specific group, only that group's suggestion is applied.
    $usage_index = null;
    $usage_group = '';
    if ( $action === 'apply_suggested' ) {
        $usage_index = ivydoc_get_usage_index();
        $posted_group = sanitize_text_field( wp_unslash( $_POST['ivydoc_usage'] ?? '' ) );
        if ( $posted_group !== '' && $posted_group !== 'none' && isset( $usage_index['groups'][ $posted_group ] ) ) {
            $usage_group = $posted_group;
        }
    }

    $created = 0;
    $tagged  = 0;
    $skipped = 0; // auto-tag / suggested only: items with nothing to pull a name from
    $already = 0; // suggested only: items that already have a category

    foreach ( $ids as $attachment_id ) {
        if ( get_post_type( $attachment_id ) !== 'attachment' ) continue;

        $term_ids = $existing_terms;

        if ( $action === 'auto_tag_filebird' ) {
            if ( ! isset( $folder_name_by_attachment[ $attachment_id ] ) ) {
                $skipped++;
                continue; // no FileBird folder — leave it for manual tagging
            }
            $name = $folder_name_by_attachment[ $attachment_id ];
            $term = term_exists( $name, 'ivy_media_category' );
            if ( ! $term ) $term = wp_insert_term( $name, 'ivy_media_category' );
            if ( ! is_wp_error( $term ) ) $term_ids[] = (int) $term['term_id'];
        } elseif ( $action === 'apply_suggested' ) {
            // Already has a category (any) — leave it alone.
            $current = wp_get_object_terms( $attachment_id, 'ivy_media_category', [ 'fields' => 'ids' ] );
            if ( ! is_wp_error( $current ) && $current ) {
                $already++;
                continue;
            }
            $term_ids    = []; // suggestions only — ignore the manual checkboxes
            $suggestions = ivydoc_usage_suggestions( $attachment_id, $usage_index, $usage_group );
            if ( ! $suggestions ) {
                $skipped++;
                continue;
            }
            foreach ( $suggestions as $name ) {
                $term = term_exists( $name, 'ivy_media_category' );
                if ( ! $term ) $term = wp_insert_term( $name, 'ivy_media_category' );
                if ( ! is_wp_error( $term ) ) $term_ids[] = (int) $term['term_id'];
            }
        } else {
            foreach ( $term_names as $name ) {
                $term = term_exists( $name, 'ivy_media_category' );
                if ( ! $term ) $term = wp_insert_term( $name, 'ivy_media_category' );
                if ( ! is_wp_error( $term ) ) $term_ids[] = (int) $term['term_id'];
            }
        }
        $term_ids = array_unique( array_filter( $term_ids ) );

        if ( $term_ids ) {
            wp_set_object_terms( $attachment_id, $term_ids, 'ivy_media_category', true ); // append, don't replace
            $tagged++;
        }

        if ( $action === 'create_documents' ) {
            $already = get_posts( [
                'post_type'      => 'company_document',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_ivydoc_file_id',
                'meta_value'     => $attachment_id,
            ] );
            if ( empty( $already ) ) {
                $title    = get_the_title( $attachment_id ) ?: basename( get_attached_file( $attachment_id ) );
                $doc_id   = wp_insert_post( [
                    'post_type'   => 'company_document',
                    'post_title'  => $title,
                    'post_status' => 'publish',
                ] );
                if ( $doc_id && ! is_wp_error( $doc_id ) ) {
                    update_post_meta( $doc_id, '_ivydoc_file_id', $attachment_id );
                    if ( $term_ids ) wp_set_object_terms( $doc_id, $term_ids, 'ivy_media_category', false );
                    $created++;
                }
            }
        }
    }

    $keep = array_intersect_key( $_POST, array_flip( [ 'ivydoc_type', 'ivydoc_folder', 'ivydoc_status', 'ivydoc_usage', 'ivydoc_date_from', 'ivydoc_date_to', 'paged' ] ) );
    // With "Untagged only" on, tagged items drop off the list — go back to
    // page 1 so the items that just moved up aren't skipped.
    if ( ( $keep['ivydoc_status'] ?? '' ) === 'untagged' ) $keep['paged'] = 1;

    $redirect = add_query_arg( array_merge(
        $keep,
        [ 'page' => 'ivy-import-media-library', 'ivydoc_tagged' => $tagged, 'ivydoc_created' => $created, 'ivydoc_skipped' => $skipped, 'ivydoc_already' => $already, 'ivydoc_last' => $action ]
    ), admin_url( 'admin.php' ) );
    wp_safe_redirect( $redirect );
    exit;
} );

// ---------------------------------------------------------------------------
// Render
// ---------------------------------------------------------------------------

function ivydoc_render_import_page() {
    global $wpdb;

    $type_filter   = sanitize_text_field( $_GET['ivydoc_type'] ?? '' );
    // Numeric = a specific FileBird folder ID; 'uncategorized' = items with no
    // row in FileBird's folder table at all; '' = no folder filter.
    $folder_filter = sanitize_text_field( $_GET['ivydoc_folder'] ?? '' );
    // 'untagged' = no ivy_media_category tag at all; '' = everything.
    $status_filter = sanitize_text_field( $_GET['ivydoc_status'] ?? '' );
    // Group key from the usage index; 'none' = not used anywhere; '' = any.
    $usage_filter  = sanitize_text_field( $_GET['ivydoc_usage'] ?? '' );
    $date_from     = sanitize_text_field( $_GET['ivydoc_date_from'] ?? '' );
    $date_to       = sanitize_text_field( $_GET['ivydoc_date_to'] ?? '' );
    $paged         = max( 1, absint( $_GET['paged'] ?? 1 ) );

    $index  = ivydoc_get_usage_index();
    $groups = $index['groups'];
    if ( $usage_filter !== '' && $usage_filter !== 'none' && ! isset( $groups[ $usage_filter ] ) ) $usage_filter = '';

    $type_map = [
        'pdf'   => 'application/pdf',
        'doc'   => 'application/msword',
        'docx'  => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'   => 'application/vnd.ms-excel',
        'xlsx'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image' => 'image',
    ];

    $query_args = [
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => IVYDOC_IMPORT_PER_PAGE,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ];
    if ( $type_filter && isset( $type_map[ $type_filter ] ) ) {
        $query_args['post_mime_type'] = $type_map[ $type_filter ];
    }
    if ( $date_from || $date_to ) {
        $query_args['date_query'] = [ array_filter( [ 'after' => $date_from ?: null, 'before' => $date_to ?: null, 'inclusive' => true ] ) ];
    }
    if ( $status_filter === 'untagged' ) {
        $query_args['tax_query'] = [ [ 'taxonomy' => 'ivy_media_category', 'operator' => 'NOT EXISTS' ] ];
    }

    // FileBird folder + Used in filters both narrow by ID — combine them here.
    // (WP_Query ignores post__not_in whenever post__in is set, so the two
    // lists are merged by hand.)
    $include = null;
    $exclude = [];

    $filebird_table = ivydoc_detect_filebird_table();
    if ( $filebird_table && $folder_filter === 'uncategorized' ) {
        // "Uncategorized" = never given a FileBird folder at all — FileBird
        // doesn't write a row for items sitting in its root/default bucket,
        // so this is everything with no matching attachment_id in its table.
        $exclude = array_merge( $exclude, array_map( 'absint', $wpdb->get_col( "SELECT DISTINCT attachment_id FROM {$wpdb->prefix}fbv_attachment_folder" ) ) );
    } elseif ( $filebird_table && absint( $folder_filter ) > 0 ) {
        $include = array_map( 'absint', $wpdb->get_col( $wpdb->prepare(
            "SELECT attachment_id FROM {$wpdb->prefix}fbv_attachment_folder WHERE folder_id = %d", absint( $folder_filter )
        ) ) );
    }

    if ( $usage_filter === 'none' ) {
        $exclude = array_merge( $exclude, array_map( 'intval', array_keys( $index['uses'] ) ) );
    } elseif ( $usage_filter !== '' ) {
        $in_group = [];
        foreach ( $index['uses'] as $att => $list ) {
            foreach ( $list as $u ) {
                if ( $u['g'] === $usage_filter ) { $in_group[] = (int) $att; break; }
            }
        }
        $include = $include === null ? $in_group : array_values( array_intersect( $include, $in_group ) );
    }

    if ( $include !== null ) {
        if ( $exclude ) $include = array_values( array_diff( $include, $exclude ) );
        $query_args['post__in'] = $include ?: [ 0 ];
    } elseif ( $exclude ) {
        $query_args['post__not_in'] = array_values( array_unique( $exclude ) );
    }

    $q = new WP_Query( $query_args );

    // Look up existing category tags + (if present) FileBird folder name per attachment in this page.
    $folder_names = [];
    if ( $filebird_table && $q->posts ) {
        $ids = wp_list_pluck( $q->posts, 'ID' );
        $rows = $wpdb->get_results(
            "SELECT af.attachment_id, f.name FROM {$wpdb->prefix}fbv_attachment_folder af
             JOIN {$filebird_table} f ON f.id = af.folder_id
             WHERE af.attachment_id IN (" . implode( ',', array_map( 'absint', $ids ) ) . ")"
        );
        foreach ( $rows as $row ) $folder_names[ $row->attachment_id ] = $row->name;
    }

    $all_categories = get_terms( [ 'taxonomy' => 'ivy_media_category', 'hide_empty' => false ] );
    if ( is_wp_error( $all_categories ) ) $all_categories = [];

    $filebird_folders = [];
    if ( $filebird_table ) {
        $filebird_folders = $wpdb->get_results( "SELECT id, name FROM {$filebird_table} ORDER BY name ASC" );
    }

    // Used in dropdown: groups sorted by name, with how many files each holds.
    $group_counts = [];
    foreach ( $index['uses'] as $list ) {
        $seen = [];
        foreach ( $list as $u ) {
            if ( isset( $seen[ $u['g'] ] ) ) continue;
            $seen[ $u['g'] ] = true;
            $group_counts[ $u['g'] ] = ( $group_counts[ $u['g'] ] ?? 0 ) + 1;
        }
    }
    $group_keys = array_keys( $groups );
    usort( $group_keys, function( $a, $b ) use ( $groups ) { return strcasecmp( $groups[ $a ]['label'], $groups[ $b ]['label'] ); } );

    $rebuild_url = wp_nonce_url( add_query_arg( 'ivydoc_rebuild_usage', 1 ), 'ivydoc_rebuild_usage' );

    $tagged  = isset( $_GET['ivydoc_tagged'] ) ? absint( $_GET['ivydoc_tagged'] ) : null;
    $created = isset( $_GET['ivydoc_created'] ) ? absint( $_GET['ivydoc_created'] ) : null;
    $skipped = isset( $_GET['ivydoc_skipped'] ) ? absint( $_GET['ivydoc_skipped'] ) : null;
    $already = isset( $_GET['ivydoc_already'] ) ? absint( $_GET['ivydoc_already'] ) : 0;
    $last    = sanitize_text_field( $_GET['ivydoc_last'] ?? '' );
    ?>
    <div class="wrap">
        <h1>Import from Media Library</h1>
        <p>Browse your existing Media Library in batches, tag what you find, and optionally turn document-type files into entries in the library. Nothing here is deleted or moved — FileBird's own folders (if you still use them) are untouched.</p>

        <?php if ( $tagged !== null ) : ?>
            <div class="notice notice-success"><p>
                Tagged <?php echo (int) $tagged; ?> item(s)<?php if ( $created ) echo ', created ' . (int) $created . ' document entr' . ( $created === 1 ? 'y' : 'ies' ); ?>.
                <?php if ( $skipped && $last === 'apply_suggested' ) : ?>
                    Skipped <?php echo (int) $skipped; ?> item(s) with no suggested tag — tag those by hand.
                <?php elseif ( $skipped ) : ?>
                    Skipped <?php echo (int) $skipped; ?> item(s) with no FileBird folder — filter by "Untagged only" below to find and tag those by hand.
                <?php endif; ?>
                <?php if ( $already ) : ?>
                    Left <?php echo (int) $already; ?> item(s) alone that already have a category.
                <?php endif; ?>
            </p></div>
        <?php endif; ?>
        <?php if ( isset( $_GET['ivydoc_trashed'] ) ) : ?>
            <div class="notice notice-success"><p>
                Moved <?php echo (int) $_GET['ivydoc_trashed']; ?> file(s) to the trash — restore them from Media Library (list view) → Trash.
                <?php if ( ! empty( $_GET['ivydoc_trash_kept'] ) ) : ?>
                    Kept <?php echo (int) $_GET['ivydoc_trash_kept']; ?> file(s) that are in use or that you can't delete.
                <?php endif; ?>
            </p></div>
        <?php endif; ?>
        <?php if ( ( $_GET['ivydoc_trash_error'] ?? '' ) === 'no_media_trash' ) : ?>
            <div class="notice notice-error"><p>Nothing was deleted: media trash is off. Add <code>define( 'MEDIA_TRASH', true );</code> to wp-config.php first.</p></div>
        <?php elseif ( ( $_GET['ivydoc_trash_error'] ?? '' ) === 'wrong_view' ) : ?>
            <div class="notice notice-error"><p>Nothing was deleted: files can only be trashed from the "Not used anywhere" view.</p></div>
        <?php endif; ?>
        <?php if ( ! empty( $_GET['ivydoc_rebuilt'] ) ) : ?>
            <div class="notice notice-success"><p>Where-used info rebuilt.</p></div>
        <?php endif; ?>

        <p style="color:#555;">
            Where-used info last checked <?php echo esc_html( human_time_diff( (int) $index['built'], time() ) ); ?> ago
            (<?php echo number_format_i18n( count( $index['uses'] ) ); ?> files in use).
            <a href="<?php echo esc_url( $rebuild_url ); ?>" class="button button-small" style="margin-left:6px;">Rebuild</a>
            <span style="font-size:12px;color:#888;">Rebuild after adding or changing pages, haulers, galleries etc. Takes a few seconds.</span>
        </p>

        <form method="get" style="margin:16px 0; display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="page" value="ivy-import-media-library">
            <label>File type<br>
                <select name="ivydoc_type">
                    <option value="">All types</option>
                    <option value="pdf" <?php selected( $type_filter, 'pdf' ); ?>>PDF</option>
                    <option value="doc" <?php selected( $type_filter, 'doc' ); ?>>DOC</option>
                    <option value="docx" <?php selected( $type_filter, 'docx' ); ?>>DOCX</option>
                    <option value="xls" <?php selected( $type_filter, 'xls' ); ?>>XLS</option>
                    <option value="xlsx" <?php selected( $type_filter, 'xlsx' ); ?>>XLSX</option>
                    <option value="image" <?php selected( $type_filter, 'image' ); ?>>Images</option>
                </select>
            </label>
            <label>Tag status<br>
                <select name="ivydoc_status">
                    <option value="">All files</option>
                    <option value="untagged" <?php selected( $status_filter, 'untagged' ); ?>>Untagged only (no IvyWeb category)</option>
                </select>
            </label>
            <label>Used in<br>
                <select name="ivydoc_usage">
                    <option value="">Anywhere</option>
                    <option value="none" <?php selected( $usage_filter, 'none' ); ?>>— Not used anywhere —</option>
                    <?php foreach ( $group_keys as $gk ) : ?>
                        <option value="<?php echo esc_attr( $gk ); ?>" <?php selected( $usage_filter, $gk ); ?>><?php echo esc_html( $groups[ $gk ]['label'] ); ?> (<?php echo (int) ( $group_counts[ $gk ] ?? 0 ); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ( $filebird_folders ) : ?>
                <label>FileBird folder<br>
                    <select name="ivydoc_folder">
                        <option value="">All folders</option>
                        <option value="uncategorized" <?php selected( $folder_filter, 'uncategorized' ); ?>>— Uncategorized (no FileBird folder) —</option>
                        <?php foreach ( $filebird_folders as $f ) : ?>
                            <option value="<?php echo (int) $f->id; ?>" <?php selected( $folder_filter, (string) $f->id ); ?>><?php echo esc_html( $f->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label>From<br><input type="date" name="ivydoc_date_from" value="<?php echo esc_attr( $date_from ); ?>"></label>
            <label>To<br><input type="date" name="ivydoc_date_to" value="<?php echo esc_attr( $date_to ); ?>"></label>
            <button type="submit" class="button">Filter</button>
        </form>

        <?php if ( ! $q->have_posts() ) : ?>
            <p><em>No media items match this filter.</em></p>
        <?php else : ?>
            <p style="color:#555;"><strong><?php echo number_format_i18n( $q->found_posts ); ?></strong> matching item(s).</p>
            <form method="post">
                <?php wp_nonce_field( 'ivydoc_import', 'ivydoc_import_nonce' ); ?>
                <?php foreach ( [ 'ivydoc_type', 'ivydoc_folder', 'ivydoc_status', 'ivydoc_usage', 'ivydoc_date_from', 'ivydoc_date_to', 'paged' ] as $k ) : ?>
                    <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $_GET[ $k ] ?? '' ); ?>">
                <?php endforeach; ?>

                <table class="wp-list-table widefat fixed striped" style="margin-top:10px;">
                    <thead><tr>
                        <td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.ivydoc-row-check').forEach(c=>c.checked=this.checked)"></td>
                        <th>File</th><th style="width:110px;">Type</th><th style="width:95px;">Uploaded</th><th>Current Categories</th><th style="width:24%;">Used in</th><th>Suggested tag</th>
                        <?php if ( $filebird_table ) : ?><th>FileBird Folder</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $q->posts as $att ) :
                        $terms = get_the_terms( $att->ID, 'ivy_media_category' );
                        $term_names = ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'name' ) : [];
                        $row_uses = $index['uses'][ $att->ID ] ?? [];
                        // No suggestion once the file has any category.
                        $suggest  = $term_names ? [] : ivydoc_usage_suggestions( $att->ID, $index, ( $usage_filter !== 'none' ) ? $usage_filter : '' );
                        ?>
                        <tr>
                            <th class="check-column"><input type="checkbox" class="ivydoc-row-check" name="attachment_ids[]" value="<?php echo (int) $att->ID; ?>"></th>
                            <td><a href="<?php echo esc_url( get_edit_post_link( $att->ID ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $att->ID ) ); ?></a></td>
                            <td style="word-break:break-all;"><?php echo esc_html( $att->post_mime_type ); ?></td>
                            <td><?php echo esc_html( get_the_date( 'M j, Y', $att ) ); ?></td>
                            <td><?php echo $term_names ? esc_html( implode( ', ', $term_names ) ) : '<em style="color:#999;">none</em>'; ?></td>
                            <td>
                                <?php if ( ! $row_uses ) : ?>
                                    <em style="color:#999;">not used anywhere</em>
                                <?php else :
                                    $shown = array_slice( $row_uses, 0, 3 );
                                    $rest  = array_slice( $row_uses, 3 );
                                    foreach ( $shown as $u ) echo '<div>' . ivydoc_usage_render_use( $u, $groups ) . '</div>';
                                    if ( $rest ) {
                                        $titles = array_map( function( $u ) use ( $groups ) { return ( $groups[ $u['g'] ]['label'] ?? '' ) . ': ' . $u['l']; }, $rest );
                                        echo '<div style="color:#666;" title="' . esc_attr( implode( "\n", $titles ) ) . '">+' . count( $rest ) . ' more</div>';
                                    }
                                endif; ?>
                            </td>
                            <td>
                                <?php if ( $suggest ) : foreach ( $suggest as $s ) : ?>
                                    <span style="display:inline-block;background:#eef4ff;border:1px solid #c7d7f5;border-radius:10px;padding:0 8px;margin:1px 2px 1px 0;font-size:12px;"><?php echo esc_html( $s ); ?></span>
                                <?php endforeach; else : ?>
                                    <em style="color:#999;">—</em>
                                <?php endif; ?>
                            </td>
                            <?php if ( $filebird_table ) : ?>
                                <td><?php echo isset( $folder_names[ $att->ID ] ) ? esc_html( $folder_names[ $att->ID ] ) : '<em style="color:#999;">—</em>'; ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php
                $total_pages = $q->max_num_pages;
                if ( $total_pages > 1 ) {
                    echo '<div style="margin:12px 0;">';
                    echo paginate_links( [
                        'base'      => add_query_arg( 'paged', '%#%' ),
                        'format'    => '',
                        'current'   => $paged,
                        'total'     => $total_pages,
                    ] );
                    echo '</div>';
                }
                ?>

                <?php if ( $usage_filter === 'none' ) : ?>
                <div style="margin-top:16px; padding:16px; background:#fff; border:1px solid #f0b8b8; border-radius:6px; max-width:600px;">
                    <p><strong>Move unused files to the trash:</strong> "Not used anywhere" only means nothing inside WordPress points at the file — links in emails, Teams, bookmarks or other sites aren't checked. Trashed files can be restored from Media Library (list view) → Trash.</p>
                    <?php if ( defined( 'MEDIA_TRASH' ) && MEDIA_TRASH ) : ?>
                        <p>
                            <button type="submit" name="ivydoc_import_action" value="trash_selected" class="button" style="color:#b32d2e;border-color:#b32d2e;"
                                onclick="var n=document.querySelectorAll('.ivydoc-row-check:checked').length; if(!n){alert('Select at least one file first.');return false;} return confirm('Move '+n+' file(s) to the trash? You can restore them from Media Library → Trash.');">Move Selected to Trash</button>
                        </p>
                    <?php else : ?>
                        <p style="color:#b32d2e;">Media trash is off, so this is disabled. Add <code>define( 'MEDIA_TRASH', true );</code> to wp-config.php to turn it on.</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div style="margin-top:16px; padding:16px; background:#fff; border:1px solid #dcdcde; border-radius:6px; max-width:600px;">
                    <p><strong>Apply suggested tags:</strong> for each selected item, add the tag shown in its "Suggested tag" column (creating the tag if it doesn't exist yet). Nothing is applied until you click — check the column first and untick anything you don't want.
                    <?php if ( $usage_filter !== '' && $usage_filter !== 'none' ) : ?>
                        Because "Used in" is set to <em><?php echo esc_html( $groups[ $usage_filter ]['label'] ); ?></em>, only that suggestion (<strong><?php echo esc_html( $groups[ $usage_filter ]['suggest'] ); ?></strong>) is applied.
                    <?php endif; ?>
                    Items with no suggestion, or that already have a category, are skipped.</p>
                    <p>
                        <button type="submit" name="ivydoc_import_action" value="apply_suggested" class="button button-primary">Apply Suggested Tag(s) to Selected</button>
                    </p>
                </div>

                <?php if ( $filebird_table ) : ?>
                <div style="margin-top:16px; padding:16px; background:#fff; border:1px solid #dcdcde; border-radius:6px; max-width:600px;">
                    <p><strong>Auto-tag from FileBird:</strong> for each selected item, use its <em>current</em> FileBird folder name as its category (creating that category if it doesn't exist yet) — no need to pick a category by hand. Items with no FileBird folder are skipped and left for you to tag manually.</p>
                    <p>
                        <button type="submit" name="ivydoc_import_action" value="auto_tag_filebird" class="button button-secondary">Auto-Tag Selected from FileBird Folder</button>
                    </p>
                </div>
                <?php endif; ?>

                <div style="margin-top:16px; padding:16px; background:#fff; border:1px solid #dcdcde; border-radius:6px; max-width:600px;">
                    <p><strong>Or apply the same category(ies) to selected items by hand:</strong></p>
                    <?php if ( $all_categories ) : ?>
                        <p>Existing categories:<br>
                            <?php foreach ( $all_categories as $t ) : ?>
                                <label style="margin-right:14px; display:inline-block;">
                                    <input type="checkbox" name="existing_terms[]" value="<?php echo (int) $t->term_id; ?>"> <?php echo esc_html( $t->name ); ?>
                                </label>
                            <?php endforeach; ?>
                        </p>
                    <?php endif; ?>
                    <p>
                        <label>New categories (comma-separated, creates them if new)<br>
                            <input type="text" name="ivydoc_categories" style="width:100%;" placeholder="e.g. Sales, 2026">
                        </label>
                    </p>
                    <p>
                        <button type="submit" name="ivydoc_import_action" value="tag_only" class="button button-secondary">Tag Selected</button>
                        <button type="submit" name="ivydoc_import_action" value="create_documents" class="button button-primary">Tag &amp; Create Document Entries</button>
                    </p>
                    <p style="font-size:12px;color:#666;">"Create Document Entries" makes sense for PDFs/Office files — it adds them to [ivy_document_library]. For images or anything else, use "Tag Selected" only.</p>
                </div>
            </form>
        <?php endif; ?>
    </div>
    <?php
}