<?php
/**
 * Feature: Fix Doc Links (a.k.a. the internal link checker)
 * Admin tool: Tools → Fix Doc Links
 *
 * Scans configurable post types for internal hrefs (same host, or relative)
 * and checks whether each one still resolves to a current post/page/doc by
 * slug. A link whose slug now points at a different permalink gets offered
 * as an auto-fix (dry run, then a live commit). A link whose slug doesn't
 * match anything currently scanned gets flagged as broken ("Not Found") —
 * this is the actual broken-link report, no longer limited to a specific
 * path prefix.
 *
 * Optionally, a "path prefix" can still be set in Options to narrow scanning
 * to links containing a specific path segment (e.g. only /docs/) — leave it
 * blank to check every internal link.
 *
 * External (off-site) links are intentionally out of scope — checking those
 * would mean outbound HTTP requests per link, which this tool doesn't make.
 *
 * Results are cached (with a "Rescan Now" link to force a fresh scan) so
 * opening this page doesn't re-scan the whole site on every view. A live
 * commit always re-scans fresh right before writing, so it never applies
 * stale results, and clears the cache afterward.
 *
 * Moved out of features/dashboard/shortcodes/employee-directory.php into
 * its own feature folder, given a settings panel (post types to scan, the
 * optional path prefix, and posts to exclude), then broadened from a
 * /docs/-only stale-link fixer into a general internal broken-link checker.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================================================
// Settings
// =============================================================================

define('IVY_FIXLINKS_OPTION', 'ivy_fixlinks_settings');
define('IVY_FIXLINKS_CACHE_OPTION', 'ivy_fixlinks_scan_cache');

function ivy_fixlinks_default_settings() {
    return [
        'post_types'   => ['post', 'page', 'docs'],
        'path_prefix'  => '',
        'excluded_ids' => [],
    ];
}

function ivy_fixlinks_get_settings() {
    $saved = get_option(IVY_FIXLINKS_OPTION, []);
    if (!is_array($saved)) $saved = [];
    return array_merge(ivy_fixlinks_default_settings(), $saved);
}

/**
 * Post types offered in the settings panel — public and admin-visible.
 * Includes 'attachment' (labeled "Media" by WordPress) so links to a file's
 * own attachment page (e.g. domain.com/parent-post/some-file/, WordPress's
 * default nested permalink for an attached file) can be checked — not
 * checked by default, since most sites don't want every attachment
 * description scanned as a link source, but selectable.
 */
function ivy_fixlinks_available_post_types() {
    return get_post_types(['public' => true, 'show_ui' => true], 'objects');
}

function ivy_fixlinks_save_settings($input) {
    $defaults   = ivy_fixlinks_default_settings();
    $available  = array_keys(ivy_fixlinks_available_post_types());

    $post_types = isset($input['post_types']) && is_array($input['post_types'])
        ? array_values(array_intersect($available, array_map('sanitize_key', $input['post_types'])))
        : [];
    if (empty($post_types)) $post_types = $defaults['post_types'];

    // Blank means "check every internal link" — no longer required.
    $path_prefix = isset($input['path_prefix']) ? trim(sanitize_text_field($input['path_prefix'])) : '';
    if ($path_prefix !== '') {
        if ($path_prefix[0] !== '/') $path_prefix = '/' . $path_prefix;
        if (substr($path_prefix, -1) !== '/') $path_prefix .= '/';
    }

    $excluded_ids = [];
    if (!empty($input['excluded_ids'])) {
        foreach (preg_split('/[\s,]+/', (string) $input['excluded_ids']) as $id) {
            $id = absint($id);
            if ($id) $excluded_ids[] = $id;
        }
        $excluded_ids = array_values(array_unique($excluded_ids));
    }

    $settings = [
        'post_types'   => $post_types,
        'path_prefix'  => $path_prefix,
        'excluded_ids' => $excluded_ids,
    ];
    update_option(IVY_FIXLINKS_OPTION, $settings);
    ivy_fixlinks_clear_cache();
    return $settings;
}

// =============================================================================
// Scan cache
// =============================================================================

function ivy_fixlinks_settings_hash($settings) {
    return md5(serialize($settings));
}

function ivy_fixlinks_clear_cache() {
    delete_option(IVY_FIXLINKS_CACHE_OPTION);
}

/**
 * Returns a cached scan when one exists for the current settings, otherwise
 * runs a fresh scan and caches it. Pass $force to always re-scan (the
 * "Rescan Now" link) — a settings change also invalidates the cache
 * automatically since the cache key includes a hash of the settings.
 */
function ivy_fixlinks_get_cached_scan($settings, $force = false) {
    $hash  = ivy_fixlinks_settings_hash($settings);
    $cache = get_option(IVY_FIXLINKS_CACHE_OPTION, null);
    if (!$force && is_array($cache) && isset($cache['hash']) && $cache['hash'] === $hash) {
        return $cache;
    }
    [$stats, $log] = ivy_fixlinks_run_scan($settings);
    $cache = [
        'hash'       => $hash,
        'stats'      => $stats,
        'log'        => $log,
        'scanned_at' => time(),
    ];
    update_option(IVY_FIXLINKS_CACHE_OPTION, $cache, false);
    return $cache;
}

// =============================================================================
// Menu
// =============================================================================

add_action('admin_menu', function() {
    add_submenu_page('tools.php', 'Fix Doc Links', 'Fix Doc Links', 'manage_options', 'ivy-fix-doc-links', 'ivy_fix_doc_links_page');
});

// =============================================================================
// Slug resolution
// =============================================================================

/**
 * Resolve a slug to the best-matching permalink. Priority follows the
 * configured post-type scan order (first-configured wins), which lets the
 * settings panel double as a priority list. Returns
 * [permalink, matched_post_type, is_ambiguous] — is_ambiguous is true when
 * the same slug exists on more than one post type, so a caller can flag
 * the guess instead of silently picking one.
 */
/** Regex for the exact <a href="$href">...</a> anchor, reused for reading and for unlinking. */
function ivy_fixlinks_anchor_pattern($href) {
    return '/<a\b[^>]*href=["\']' . preg_quote($href, '/') . '["\'][^>]*>(.*?)<\/a>/is';
}

/**
 * Best-effort look at the <a> tag for a given href: the visible text (so the
 * results list shows what the link actually says, not just its URL) and
 * whether it wraps nothing but an image — i.e. a linked image/icon with no
 * caption, the case an image-unlink action targets. Falls back to empty/
 * false if the anchor can't be located (shouldn't normally happen, since
 * $href came from matching this same content).
 */
function ivy_fixlinks_analyze_link($content, $href) {
    if (!preg_match(ivy_fixlinks_anchor_pattern($href), $content, $m)) {
        return ['text' => '', 'is_image_only' => false];
    }
    $inner         = $m[1];
    $has_img       = (bool) preg_match('/<img\b/i', $inner);
    $without_media = preg_replace('/<img\b[^>]*\/?>/i', '', $inner);
    $remaining     = trim(wp_strip_all_tags($without_media));
    $is_image_only = $has_img && $remaining === '';

    $text = trim(wp_strip_all_tags($inner));
    if ($text === '') $text = $is_image_only ? '(image link, no caption text)' : '(no link text)';
    if (mb_strlen($text) > 100) $text = mb_substr($text, 0, 97) . '…';

    return ['text' => $text, 'is_image_only' => $is_image_only];
}

/** Strips the <a href="$href">...</a> wrapper off, keeping whatever it wraps (e.g. the <img>). All occurrences of this exact href. */
function ivy_fixlinks_unlink_href($content, $href) {
    return preg_replace(ivy_fixlinks_anchor_pattern($href), '$1', $content);
}

function ivy_fixlinks_resolve_slug($slug_map, $slug, $priority_types) {
    if (empty($slug_map[$slug])) return [null, null, false];
    $entry     = $slug_map[$slug];
    $ambiguous = count($entry) > 1;
    foreach ($priority_types as $type) {
        if (isset($entry[$type])) return [$entry[$type], $type, $ambiguous];
    }
    $keys = array_keys($entry);
    $type = $keys[0];
    return [$entry[$type], $type, $ambiguous];
}

// =============================================================================
// Scan
// =============================================================================

/** Builds the href-matching regex — every internal href when $path_prefix is blank, or only ones containing it. */
function ivy_fixlinks_build_href_pattern($path_prefix) {
    if ($path_prefix === '') {
        return '/href=(["\'])([^"\']+)\1/i';
    }
    $prefix_pattern = preg_quote($path_prefix, '/');
    return '/href=(["\'])([^"\']*' . $prefix_pattern . '[^"\']+)\1/i';
}

/**
 * Pure scan — no writes. Returns [$stats, $log]. $log entries carry
 * 'new_content' (the post's content with any fixable links rewritten) so a
 * caller can apply the fixes later without re-scanning.
 */
function ivy_fixlinks_run_scan($settings) {
    $post_types  = $settings['post_types'];
    $path_prefix = $settings['path_prefix'];
    $excluded    = $settings['excluded_ids'];

    $log   = [];
    $stats = ['posts_scanned' => 0, 'posts_updated' => 0, 'links_fixed' => 0, 'links_skipped' => 0, 'links_notfound' => 0, 'broken_images' => 0];

    global $wpdb;

    // What a link is allowed to RESOLVE to is deliberately broader than what
    // gets SCANNED for outgoing links. $post_types (the Options checkboxes)
    // controls the latter only — it's a performance/focus knob for what
    // content to search. Using it to also gate resolution was a bug: a link
    // to a perfectly real page would show as "broken" just because that
    // page's post type wasn't checked in Options. So resolution always
    // checks every public, admin-visible post type on the site, regardless
    // of what's currently checked for scanning.
    $resolvable_types  = array_values(array_unique(array_merge($post_types, array_keys(ivy_fixlinks_available_post_types()))));
    $type_placeholders = implode(',', array_fill(0, count($resolvable_types), '%s'));
    // 'inherit' is included alongside the normal statuses because WordPress
    // attachments (the "Media" post type) always carry status 'inherit',
    // never publish/private/draft — without it, attachment pages could
    // never be found here at all.
    $target_rows = $wpdb->get_results($wpdb->prepare("
        SELECT ID, post_name, post_type, post_status FROM {$wpdb->posts}
        WHERE post_type IN ($type_placeholders) AND post_status IN ('publish','private','draft','inherit') AND post_name != ''
    ", $resolvable_types), ARRAY_A);

    // Grouped by slug, then by post type, so a slug shared across types
    // (e.g. a doc and a page with the same slug) doesn't silently clobber
    // itself — ivy_fixlinks_resolve_slug() picks the best match (following
    // the configured post-type order) and flags ambiguity instead.
    $slug_to_permalink = [];
    foreach ($target_rows as $row) {
        $slug      = $row['post_name'];
        $permalink = get_permalink($row['ID']);
        if (!$permalink) continue;
        if (!isset($slug_to_permalink[$slug][$row['post_type']]) || $row['post_status'] === 'publish') {
            $slug_to_permalink[$slug][$row['post_type']] = $permalink;
        }
    }

    $scan_args = ['post_type' => $post_types, 'post_status' => ['publish','private','draft','inherit'], 'posts_per_page' => -1, 'fields' => 'ids'];
    if (!empty($excluded)) $scan_args['post__not_in'] = $excluded;
    $posts_to_scan          = get_posts($scan_args);
    $stats['posts_scanned'] = count($posts_to_scan);

    $href_pattern = ivy_fixlinks_build_href_pattern($path_prefix);
    $site_host    = parse_url(home_url(), PHP_URL_HOST);

    foreach ($posts_to_scan as $post_id) {
        $post    = get_post($post_id);
        $content = $post->post_content;
        if (empty($content)) continue;

        $found = preg_match_all($href_pattern, $content, $matches, PREG_SET_ORDER);
        if (!$found) continue;

        $new_content  = $content;
        $post_changed = false;
        $post_log     = [];

        foreach ($matches as $match) {
            $quote    = $match[1];
            $old_href = $match[2];

            // Non-http(s) schemes — mailto:, tel:, javascript:, data:, etc.
            // aren't page links and never resolve to a post slug.
            if (preg_match('#^[a-z][a-z0-9+.\-]*:(?!//)#i', $old_href)) continue;

            // Treat both "http(s)://host/..." and protocol-relative "//host/..."
            // as absolute, so a protocol-relative external link isn't mangled
            // as if it were a local path. Anything pointing at a different
            // host is external and out of scope for this checker.
            $is_absolute = (bool) preg_match('#^(https?:)?//#i', $old_href);
            if ($is_absolute) {
                $host_for_parse = (strpos($old_href, '//') === 0 ? 'http:' : '') . $old_href;
                $link_host      = parse_url($host_for_parse, PHP_URL_HOST);
                if ($link_host && $link_host !== $site_host) continue;
            }

            $path = preg_replace('#^(https?:)?//[^/]+#i', '', $old_href);

            // Direct links to uploaded media files (PDFs, Word docs, images,
            // etc.) aren't post-slug permalinks — they don't move when
            // permalink structure changes, and there's no post slug to
            // resolve them against. Without this they'd always come back as
            // a false "not found". A real check for these would mean
            // confirming the file still exists on disk, which this tool
            // doesn't do (see the write-up sent with this update).
            if (stripos($path, '/wp-content/uploads/') !== false) continue;

            // Split off the fragment first (it always comes last), then any
            // query string, so both survive the rewrite and neither corrupts
            // slug extraction.
            $fragment = '';
            if (strpos($path, '#') !== false) {
                [$path, $frag_part] = explode('#', $path, 2);
                $fragment = '#' . $frag_part;
            }
            $query = '';
            if (strpos($path, '?') !== false) {
                [$path, $query_part] = explode('?', $path, 2);
                $query = '?' . $query_part;
            }

            $parts = array_filter(explode('/', trim($path, '/')));
            $slug  = end($parts);

            // Root ("/"), anchor-only ("#foo"), or query-only ("?x=1") links
            // have no slug to resolve — nothing to check, so skip quietly
            // rather than flagging every in-page anchor as broken.
            if (empty($slug)) continue;

            $link_info = ivy_fixlinks_analyze_link($content, $old_href);

            [$target_permalink, $matched_type, $ambiguous] = ivy_fixlinks_resolve_slug($slug_to_permalink, $slug, $post_types);
            if ($target_permalink === null) {
                $stats['links_notfound']++;
                if ($link_info['is_image_only']) $stats['broken_images']++;
                $post_log[] = [
                    'status'        => 'not_found',
                    'old_href'      => $old_href,
                    'slug'          => $slug,
                    'link_text'     => $link_info['text'],
                    'is_image_only' => $link_info['is_image_only'],
                ];
                continue;
            }

            $new_href       = rtrim($target_permalink, '/') . '/' . $query . $fragment;
            $old_path_clean = rtrim(preg_replace('#^(https?:)?//[^/]+#i', '', $old_href), '/');
            $new_path_clean = rtrim(preg_replace('#^(https?:)?//[^/]+#i', '', $new_href), '/');

            if ($old_path_clean === $new_path_clean) {
                $stats['links_skipped']++;
                $post_log[] = ['status' => 'already_correct', 'old_href' => $old_href, 'link_text' => $link_info['text']];
                continue;
            }

            $new_content  = str_replace('href=' . $quote . $old_href . $quote, 'href=' . $quote . $new_href . $quote, $new_content);
            $stats['links_fixed']++;
            $post_changed = true;
            $post_log[]   = [
                'status'    => 'fixed',
                'old_href'  => $old_href,
                'new_href'  => $new_href,
                'slug'      => $slug,
                'post_type' => $matched_type,
                'ambiguous' => $ambiguous,
                'link_text' => $link_info['text'],
            ];
        }

        if ($post_changed) $stats['posts_updated']++;
        if (!empty($post_log)) {
            $log[] = [
                'post_id'     => $post_id,
                'post_title'  => $post->post_title,
                'post_type'   => $post->post_type,
                'changed'     => $post_changed,
                'changes'     => $post_log,
                'new_content' => $new_content,
            ];
        }
    }

    return [$stats, $log];
}

// =============================================================================
// "Open & Find" — jump into the post editor with the matching link
// highlighted, so you don't have to hunt for it in the content.
//
// Classic Editor (TinyMCE) only: the "Open & Find" link appends
// ?ivy_find=<urlencoded href> to the normal edit link, and this hook
// searches the Visual-tab editor body for an <a> with that exact href,
// scrolls it into view, and puts a highlight outline on it. If you're on
// the Text/HTML tab instead of Visual when the page loads, this can't find
// it — switch to Visual first. This doesn't work for the block editor
// (Gutenberg), only Classic Editor, since post content there isn't a
// single searchable HTML body the same way.
// =============================================================================

add_action('admin_footer-post.php', function() {
    if (empty($_GET['ivy_find']) || !current_user_can('manage_options')) return;
    $needle = wp_json_encode(wp_unslash($_GET['ivy_find']));
    ?>
    <script>
    (function() {
        var needle = <?php echo $needle; ?>;
        function findAndHighlight(attempts) {
            attempts = attempts || 0;
            var editor = (typeof tinymce !== 'undefined') ? tinymce.get('content') : null;
            var body   = editor && editor.getBody ? editor.getBody() : null;
            if (!body) {
                if (attempts < 40) { setTimeout(function(){ findAndHighlight(attempts + 1); }, 250); }
                return;
            }
            var links  = body.querySelectorAll('a[href]');
            var target = null;
            for (var i = 0; i < links.length; i++) {
                if (links[i].getAttribute('href') === needle) { target = links[i]; break; }
            }
            if (!target) {
                for (var j = 0; j < links.length; j++) {
                    var h = links[j].getAttribute('href');
                    if (h && (h.indexOf(needle) !== -1 || needle.indexOf(h) !== -1)) { target = links[j]; break; }
                }
            }
            if (!target) return;
            target.style.outline       = '3px solid #d63638';
            target.style.backgroundColor = '#fff3cd';
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        findAndHighlight();
    })();
    </script>
    <?php
});

// =============================================================================
// Page
// =============================================================================

function ivy_fix_doc_links_page() {
    if (!current_user_can('manage_options')) wp_die('Access denied.');

    $page_url = admin_url('tools.php?page=ivy-fix-doc-links');

    // --- Settings form submit -------------------------------------------------
    if (isset($_POST['ivy_fixlinks_save_settings'])) {
        check_admin_referer('ivy_fixlinks_save_settings');
        ivy_fixlinks_save_settings($_POST);
        wp_safe_redirect($page_url);
        exit;
    }

    // --- Quick "exclude this post" action -------------------------------------
    if (isset($_GET['exclude']) && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'ivy_fixlinks_exclude')) {
        $settings   = ivy_fixlinks_get_settings();
        $exclude_id = absint($_GET['exclude']);
        if ($exclude_id && !in_array($exclude_id, $settings['excluded_ids'], true)) {
            $settings['excluded_ids'][] = $exclude_id;
            update_option(IVY_FIXLINKS_OPTION, $settings);
            ivy_fixlinks_clear_cache();
        }
        wp_safe_redirect($page_url);
        exit;
    }
    if (isset($_GET['unexclude']) && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'ivy_fixlinks_exclude')) {
        $settings     = ivy_fixlinks_get_settings();
        $unexclude_id = absint($_GET['unexclude']);
        $settings['excluded_ids'] = array_values(array_diff($settings['excluded_ids'], [$unexclude_id]));
        update_option(IVY_FIXLINKS_OPTION, $settings);
        ivy_fixlinks_clear_cache();
        wp_safe_redirect($page_url);
        exit;
    }

    $settings = ivy_fixlinks_get_settings();

    // --- Unlink a single broken image link -------------------------------
    if (isset($_GET['unlink_post'], $_GET['unlink_href'], $_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'ivy_fixlinks_unlink')) {
        $unlink_post_id = absint($_GET['unlink_post']);
        $unlink_href    = wp_unslash($_GET['unlink_href']);
        $post           = $unlink_post_id ? get_post($unlink_post_id) : null;
        if ($post) {
            $updated = ivy_fixlinks_unlink_href($post->post_content, $unlink_href);
            if ($updated !== $post->post_content) {
                wp_update_post(['ID' => $unlink_post_id, 'post_content' => $updated]);
                ivy_fixlinks_clear_cache();
            }
        }
        wp_safe_redirect($page_url);
        exit;
    }

    // --- Unlink every broken image link found in the current scan --------
    if (isset($_GET['unlink_all']) && $_GET['unlink_all'] === '1') {
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'ivy_fixlinks_unlink_all')) {
            wp_die('Security check failed — please go back to the Fix Doc Links page and try again.');
        }
        $unlink_scan_result = ivy_fixlinks_run_scan($settings);
        $unlink_log         = $unlink_scan_result[1];
        $images_unlinked = 0;
        $posts_touched    = 0;
        foreach ($unlink_log as $entry) {
            $targets = [];
            foreach ($entry['changes'] as $c) {
                if ($c['status'] === 'not_found' && !empty($c['is_image_only'])) $targets[] = $c['old_href'];
            }
            if (empty($targets)) continue;
            $post = get_post($entry['post_id']);
            if (!$post) continue;
            $updated = $post->post_content;
            foreach ($targets as $href) {
                $updated = ivy_fixlinks_unlink_href($updated, $href);
            }
            if ($updated !== $post->post_content) {
                wp_update_post(['ID' => $entry['post_id'], 'post_content' => $updated]);
                $posts_touched++;
                $images_unlinked += count($targets);
            }
        }
        ivy_fixlinks_clear_cache();
        wp_safe_redirect(add_query_arg(['unlinked' => $images_unlinked, 'unlinked_posts' => $posts_touched], $page_url));
        exit;
    }

    // --- Commit / dry-run -------------------------------------------------
    $nonce_action = 'ivy_fix_doc_links_commit';
    $dry_run      = true;
    if (isset($_GET['commit']) && $_GET['commit'] === '1') {
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], $nonce_action)) {
            wp_die('Security check failed — please go back to the Fix Doc Links page and try again.');
        }
        $dry_run = false;
    }

    if ($dry_run) {
        $force = isset($_GET['rescan']) && $_GET['rescan'] === '1';
        $cache = ivy_fixlinks_get_cached_scan($settings, $force);
    } else {
        // Always re-scan fresh right before writing, so a commit never
        // applies a result that's gone stale since it was cached.
        [$fresh_stats, $fresh_log] = ivy_fixlinks_run_scan($settings);
        foreach ($fresh_log as $entry) {
            if ($entry['changed']) {
                wp_update_post(['ID' => $entry['post_id'], 'post_content' => $entry['new_content']]);
            }
        }
        ivy_fixlinks_clear_cache(); // site content just changed — next dry run should re-scan
        $cache = ['stats' => $fresh_stats, 'log' => $fresh_log, 'scanned_at' => time()];
    }

    $just_unlinked = isset($_GET['unlinked']) ? ['images' => absint($_GET['unlinked']), 'posts' => absint($_GET['unlinked_posts'] ?? 0)] : null;

    ivy_fixlinks_render_page($dry_run, $nonce_action, $page_url, $cache['stats'], $cache['log'], $settings, $cache['scanned_at'], $just_unlinked);
}

// =============================================================================
// Render
// =============================================================================

function ivy_fixlinks_render_page($dry_run, $nonce_action, $page_url, $stats, $log, $settings, $scanned_at, $just_unlinked = null) {
    $available_types  = ivy_fixlinks_available_post_types();
    $rescan_url       = esc_url(add_query_arg('rescan', '1', $page_url));
    $unlink_all_url   = esc_url(wp_nonce_url(add_query_arg('unlink_all', '1', $page_url), 'ivy_fixlinks_unlink_all'));
    ?>
    <style>
        #ivy-fixlinks{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1d2327;max-width:900px;padding:20px 0;}
        #ivy-fixlinks h1{font-size:1.4rem;margin:0 0 4px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
        .ivy-mode-badge{display:inline-block;padding:2px 10px;border-radius:20px;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;}
        .ivy-dry{background:#fff3cd;color:#856404;}
        .ivy-live{background:#d1e7dd;color:#0a3622;}
        .ivy-success{background:#d1e7dd;color:#0a3622;padding:10px 14px;border-radius:6px;font-weight:600;margin:14px 0;font-size:.88rem;}
        .ivy-scan-meta{font-size:.78rem;color:#888;margin:2px 0 14px;}
        .ivy-scan-meta a{color:#2271b1;text-decoration:none;}
        .ivy-scan-meta a:hover{text-decoration:underline;}

        details.ivy-settings{background:#fff;border:1px solid #e2e4e7;border-radius:6px;margin:16px 0;}
        details.ivy-settings summary{cursor:pointer;padding:10px 14px;font-size:.86rem;font-weight:600;color:#2271b1;list-style:none;}
        details.ivy-settings summary::-webkit-details-marker{display:none;}
        details.ivy-settings summary::before{content:"⚙ ";}
        .ivy-settings-body{padding:4px 16px 16px;border-top:1px solid #f0f0f0;font-size:.85rem;}
        .ivy-settings-row{margin:12px 0;}
        .ivy-settings-row label.ivy-settings-label{display:block;font-weight:600;margin-bottom:6px;}
        .ivy-settings-row .ivy-settings-help{color:#888;font-size:.78rem;margin-top:4px;}
        .ivy-type-check{display:inline-flex;align-items:center;gap:5px;margin:0 14px 6px 0;font-weight:400;}
        .ivy-settings-row input[type=text]{width:100%;max-width:420px;padding:7px 10px;border:1px solid #ccd0d4;border-radius:4px;font-size:.85rem;}
        .ivy-excluded-chip{display:inline-flex;align-items:center;gap:6px;background:#eef0f2;color:#444;font-size:.78rem;padding:3px 8px 3px 10px;border-radius:20px;margin:0 6px 6px 0;}
        .ivy-excluded-chip a{color:#a00;text-decoration:none;font-weight:700;}
        .ivy-save-btn{background:#2271b1;color:#fff;border:none;padding:8px 16px;border-radius:4px;font-size:.85rem;font-weight:600;cursor:pointer;}
        .ivy-save-btn:hover{background:#135e96;}

        .ivy-summary-bar{display:flex;flex-wrap:wrap;gap:4px 22px;background:#f6f7f7;border:1px solid #e2e4e7;border-radius:6px;padding:12px 16px;margin:16px 0;font-size:.82rem;color:#50575e;}
        .ivy-summary-bar b{color:#1d2327;font-size:.95rem;}
        .ivy-num-fixed b{color:#198754;}
        .ivy-num-notfound b{color:#d63638;}

        .ivy-commit-btn{display:inline-block;background:#d63638;color:#fff;padding:9px 18px;border-radius:4px;text-decoration:none;font-weight:600;font-size:.85rem;margin:4px 8px 20px 0;}
        .ivy-commit-btn:hover{background:#b32d2e;color:#fff;}
        .ivy-unlink-btn{display:inline-block;background:#2271b1;color:#fff;padding:9px 18px;border-radius:4px;text-decoration:none;font-weight:600;font-size:.85rem;margin:4px 0 20px;}
        .ivy-unlink-btn:hover{background:#135e96;color:#fff;}

        .ivy-notfound-box{background:#fff8f8;border:1px solid #f5c6cb;border-radius:6px;padding:12px 16px;margin-bottom:20px;font-size:.83rem;}
        .ivy-notfound-box p{margin:0 0 8px;color:#666;}
        .ivy-notfound-box ul{margin:0;padding-left:18px;}
        .ivy-notfound-box li{margin-bottom:4px;font-family:monospace;}

        .ivy-toolbar{display:flex;gap:10px;align-items:center;margin:0 0 12px;flex-wrap:wrap;}
        .ivy-toolbar input[type=search]{flex:1;min-width:180px;padding:7px 10px;border:1px solid #ccd0d4;border-radius:4px;font-size:.85rem;}
        .ivy-toolbar select{padding:7px 10px;border:1px solid #ccd0d4;border-radius:4px;font-size:.85rem;}
        .ivy-toolbar .ivy-count{font-size:.78rem;color:#888;white-space:nowrap;}

        details.ivy-post{background:#fff;border:1px solid #e2e4e7;border-radius:6px;margin-bottom:8px;}
        details.ivy-post[open]{border-color:#c3c4c7;}
        summary.ivy-post-summary{list-style:none;cursor:pointer;padding:10px 14px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:.86rem;}
        summary.ivy-post-summary::-webkit-details-marker{display:none;}
        summary.ivy-post-summary::before{content:"▸";color:#888;font-size:.75rem;transition:transform .15s;flex-shrink:0;}
        details[open] summary.ivy-post-summary::before{transform:rotate(90deg);}
        .ivy-post-title{font-weight:600;color:#2271b1;text-decoration:none;}
        .ivy-post-title:hover{text-decoration:underline;}
        .ivy-tag{font-size:.7rem;background:#eef0f2;color:#555;padding:2px 7px;border-radius:10px;}
        .ivy-tag-group{background:#e8f0fe;color:#1a56db;}
        .ivy-chip{font-size:.7rem;font-weight:700;padding:2px 7px;border-radius:10px;}
        .ivy-chip-fixed{background:#d1e7dd;color:#0a3622;}
        .ivy-chip-notfound{background:#f8d7da;color:#58151c;}
        .ivy-chip-ambiguous{background:#fff3cd;color:#856404;}
        .ivy-post-id{font-size:.72rem;color:#aaa;}
        .ivy-post-exclude{margin-left:auto;font-size:.72rem;color:#a00;text-decoration:none;white-space:nowrap;}
        .ivy-post-exclude:hover{text-decoration:underline;}

        .ivy-changes{padding:0 14px 10px;margin:0;list-style:none;border-top:1px solid #f0f0f0;}
        .ivy-change-row{padding:8px 0;border-bottom:1px solid #f5f5f5;font-size:.82rem;display:flex;align-items:flex-start;gap:10px;}
        .ivy-change-row:last-child{border-bottom:none;}
        .ivy-badge{font-size:.66rem;font-weight:700;padding:2px 7px;border-radius:10px;white-space:nowrap;flex-shrink:0;margin-top:2px;}
        .ivy-badge-fixed{background:#d1e7dd;color:#0a3622;}
        .ivy-badge-notfound{background:#f8d7da;color:#58151c;}
        .ivy-badge-skipped,.ivy-badge-correct{background:#eef0f2;color:#777;}
        .ivy-badge-ambiguous{background:#fff3cd;color:#856404;}
        .ivy-old-url{color:#d63638;word-break:break-all;}
        .ivy-new-url{color:#0a3622;word-break:break-all;}
        .ivy-link-text{font-weight:600;color:#333;margin-bottom:2px;}
        .ivy-find-link{font-size:.72rem;color:#2271b1;text-decoration:none;white-space:nowrap;flex-shrink:0;margin-top:2px;}
        .ivy-find-link:hover{text-decoration:underline;}
        .ivy-empty{color:#888;font-size:.85rem;padding:20px 0;}
    </style>
    <div id="ivy-fixlinks">
        <h1>🔗 Fix Doc Links <span class="ivy-mode-badge <?php echo $dry_run ? 'ivy-dry' : 'ivy-live'; ?>"><?php echo $dry_run ? 'Dry Run' : 'Live Run'; ?></span></h1>

        <div class="ivy-scan-meta">
            <?php if ($scanned_at): ?>
                Scanned <?php echo esc_html(human_time_diff($scanned_at, current_time('timestamp'))); ?> ago
                — <a href="<?php echo $rescan_url; ?>">Rescan Now</a>
            <?php endif; ?>
        </div>

        <?php if (!$dry_run): ?>
        <div class="ivy-success">✅ Done — <?php echo $stats['links_fixed']; ?> links updated across <?php echo $stats['posts_updated']; ?> posts.</div>
        <?php endif; ?>
        <?php if ($just_unlinked): ?>
        <div class="ivy-success">🖼️ Done — unlinked <?php echo $just_unlinked['images']; ?> broken image link<?php echo $just_unlinked['images'] === 1 ? '' : 's'; ?> across <?php echo $just_unlinked['posts']; ?> post<?php echo $just_unlinked['posts'] === 1 ? '' : 's'; ?> (the images themselves are untouched — just the dead link around them was removed).</div>
        <?php endif; ?>

        <details class="ivy-settings">
            <summary>Options — scanning <?php echo count($settings['post_types']); ?> post type<?php echo count($settings['post_types']) === 1 ? '' : 's'; ?> for <?php echo $settings['path_prefix'] === '' ? 'all internal links' : 'links containing "' . esc_html($settings['path_prefix']) . '"'; ?><?php if (!empty($settings['excluded_ids'])): ?>, <?php echo count($settings['excluded_ids']); ?> post<?php echo count($settings['excluded_ids']) === 1 ? '' : 's'; ?> excluded<?php endif; ?></summary>
            <div class="ivy-settings-body">
                <form method="post" action="<?php echo esc_url($page_url); ?>">
                    <?php wp_nonce_field('ivy_fixlinks_save_settings'); ?>

                    <div class="ivy-settings-row">
                        <label class="ivy-settings-label">Post types to scan</label>
                        <?php foreach ($available_types as $slug => $obj): ?>
                            <label class="ivy-type-check">
                                <input type="checkbox" name="post_types[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, $settings['post_types'], true)); ?>>
                                <?php echo esc_html($obj->labels->name); ?>
                            </label>
                        <?php endforeach; ?>
                        <div class="ivy-settings-help">Controls what content gets searched for outgoing links. A link can still resolve correctly to any real post/page/doc/media item on the site even if its type isn't checked here — checking a type just adds its own content to the scan, and (when a slug exists on more than one checked type) sets the priority order for which one wins.</div>
                    </div>

                    <div class="ivy-settings-row">
                        <label class="ivy-settings-label" for="ivy-path-prefix">Only check links containing (optional)</label>
                        <input type="text" id="ivy-path-prefix" name="path_prefix" value="<?php echo esc_attr($settings['path_prefix']); ?>" placeholder="Leave blank to check every internal link">
                        <div class="ivy-settings-help">Leave this blank to check all internal links as a general broken-link report. Set it (e.g. <code>/docs/</code> or <code>/kb/</code>) to narrow scanning to just that section.</div>
                    </div>

                    <div class="ivy-settings-row">
                        <label class="ivy-settings-label">Excluded posts</label>
                        <?php if (!empty($settings['excluded_ids'])): ?>
                            <div>
                                <?php foreach ($settings['excluded_ids'] as $ex_id):
                                    $ex_title = get_the_title($ex_id);
                                    if ($ex_title === '') $ex_title = '#' . $ex_id;
                                ?>
                                    <span class="ivy-excluded-chip"><?php echo esc_html($ex_title); ?> <a href="<?php echo esc_url(wp_nonce_url(add_query_arg('unexclude', $ex_id, $page_url), 'ivy_fixlinks_exclude')); ?>" title="Remove from excluded list">&times;</a></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <input type="text" name="excluded_ids" value="<?php echo esc_attr(implode(', ', $settings['excluded_ids'])); ?>" placeholder="Comma-separated post IDs">
                        <div class="ivy-settings-help">These posts are skipped entirely when scanning. You can also click "Exclude" next to any post below.</div>
                    </div>

                    <button type="submit" name="ivy_fixlinks_save_settings" value="1" class="ivy-save-btn">Save Options</button>
                </form>
            </div>
        </details>

        <div class="ivy-summary-bar">
            <span><b><?php echo $stats['posts_scanned']; ?></b> scanned</span>
            <span><b><?php echo $stats['posts_updated']; ?></b> posts <?php echo $dry_run ? 'to update' : 'updated'; ?></span>
            <span class="ivy-num-fixed"><b><?php echo $stats['links_fixed']; ?></b> links <?php echo $dry_run ? 'to fix' : 'fixed'; ?></span>
            <span class="ivy-num-notfound"><b><?php echo $stats['links_notfound']; ?></b> broken (not found)</span>
            <span><b><?php echo $stats['links_skipped']; ?></b> already correct</span>
            <?php if ($stats['broken_images'] > 0): ?><span><b><?php echo $stats['broken_images']; ?></b> of those are broken image links</span><?php endif; ?>
        </div>

        <?php if ($dry_run): ?>
            <?php if ($stats['links_fixed'] > 0): ?>
            <a href="<?php echo esc_url(wp_nonce_url($page_url . '&commit=1', $nonce_action)); ?>" class="ivy-commit-btn" onclick="return confirm('This will write changes to the database. Make sure you have a backup first. Continue?')">⚡ Run Live — Apply All Fixes</a>
            <?php endif; ?>
            <?php if ($stats['broken_images'] > 0): ?>
            <a href="<?php echo $unlink_all_url; ?>" class="ivy-unlink-btn" onclick="return confirm('This removes the dead link wrapped around <?php echo esc_js($stats['broken_images']); ?> broken image(s) — the images themselves stay, just the link around them is stripped. Make sure you have a backup first. Continue?')">🖼️ Unlink All Broken Image Links (<?php echo $stats['broken_images']; ?>)</a>
            <?php endif; ?>
            <?php if ($stats['links_fixed'] === 0 && $stats['broken_images'] === 0): ?>
            <p style="color:#666;font-size:.85rem;">No fixable links found.</p>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($log)): ?>
        <div class="ivy-toolbar">
            <input type="search" id="ivy-fl-search" placeholder="Filter by post title…">
            <select id="ivy-fl-status">
                <option value="action" selected>Needs attention</option>
                <option value="all">All links</option>
                <option value="not_found">Broken (not found) only</option>
                <option value="fixed">Fixed only</option>
                <option value="ambiguous">Ambiguous only</option>
                <option value="broken_image">Broken images only</option>
            </select>
            <span class="ivy-count" id="ivy-fl-count"></span>
        </div>

        <div id="ivy-fl-list">
            <?php foreach ($log as $entry):
                $fixed_ct = 0; $notfound_ct = 0; $ambiguous_ct = 0;
                foreach ($entry['changes'] as $c) {
                    if ($c['status'] === 'fixed') { $fixed_ct++; if (!empty($c['ambiguous'])) $ambiguous_ct++; }
                    if ($c['status'] === 'not_found') $notfound_ct++;
                }
                $groups        = get_the_terms($entry['post_id'], 'landing_page_groups');
                $exclude_link  = wp_nonce_url(add_query_arg('exclude', $entry['post_id'], $page_url), 'ivy_fixlinks_exclude');
            ?>
            <details class="ivy-post" data-title="<?php echo esc_attr(strtolower($entry['post_title'])); ?>">
                <summary class="ivy-post-summary">
                    <a href="<?php echo get_edit_post_link($entry['post_id']); ?>" class="ivy-post-title" target="_blank" onclick="event.stopPropagation()"><?php echo esc_html($entry['post_title']); ?> ↗</a>
                    <span class="ivy-tag"><?php echo esc_html($entry['post_type']); ?></span>
                    <?php if (!empty($groups) && !is_wp_error($groups)) foreach ($groups as $g): ?>
                        <span class="ivy-tag ivy-tag-group"><?php echo esc_html($g->name); ?></span>
                    <?php endforeach; ?>
                    <?php if ($fixed_ct): ?><span class="ivy-chip ivy-chip-fixed"><?php echo $fixed_ct; ?> <?php echo $dry_run ? 'to fix' : 'fixed'; ?></span><?php endif; ?>
                    <?php if ($notfound_ct): ?><span class="ivy-chip ivy-chip-notfound"><?php echo $notfound_ct; ?> broken</span><?php endif; ?>
                    <?php if ($ambiguous_ct): ?><span class="ivy-chip ivy-chip-ambiguous"><?php echo $ambiguous_ct; ?> ambiguous</span><?php endif; ?>
                    <span class="ivy-post-id">ID <?php echo $entry['post_id']; ?></span>
                    <a href="<?php echo esc_url($exclude_link); ?>" class="ivy-post-exclude" onclick="event.stopPropagation(); return confirm('Exclude this post from future scans?');">Exclude</a>
                </summary>
                <ul class="ivy-changes">
                    <?php foreach ($entry['changes'] as $change):
                        $find_url   = '';
                        $unlink_url = '';
                        if (in_array($change['status'], ['fixed', 'not_found'], true)) {
                            $edit_raw = get_edit_post_link($entry['post_id'], 'raw');
                            if ($edit_raw) $find_url = esc_url(add_query_arg('ivy_find', rawurlencode($change['old_href']), $edit_raw));
                        }
                        if ($change['status'] === 'not_found' && !empty($change['is_image_only'])) {
                            $unlink_url = esc_url(wp_nonce_url(add_query_arg(['unlink_post' => $entry['post_id'], 'unlink_href' => rawurlencode($change['old_href'])], $page_url), 'ivy_fixlinks_unlink'));
                        }
                    ?>
                    <li class="ivy-change-row" data-status="<?php echo esc_attr($change['status']); ?>" data-ambiguous="<?php echo !empty($change['ambiguous']) ? '1' : '0'; ?>" data-image="<?php echo !empty($change['is_image_only']) ? '1' : '0'; ?>">
                        <?php if ($change['status'] === 'fixed'): ?>
                            <span class="ivy-badge ivy-badge-fixed">Fixed</span>
                            <?php if (!empty($change['ambiguous'])): ?><span class="ivy-badge ivy-badge-ambiguous" title="This slug exists on more than one post type — double-check the target is right.">Ambiguous</span><?php endif; ?>
                            <div style="flex:1">
                            <?php if (!empty($change['link_text'])): ?><div class="ivy-link-text">"<?php echo esc_html($change['link_text']); ?>"</div><?php endif; ?>
                            <div class="ivy-old-url">✗ <?php echo esc_html($change['old_href']); ?></div>
                            <div class="ivy-new-url">✓ <?php echo esc_html($change['new_href']); ?> <span style="color:#999;font-size:.72rem">(<?php echo esc_html($change['post_type']); ?>)</span></div></div>
                            <?php if ($find_url): ?><a href="<?php echo $find_url; ?>" class="ivy-find-link" target="_blank">Open &amp; Find ↗</a><?php endif; ?>
                        <?php elseif ($change['status'] === 'not_found'): ?>
                            <span class="ivy-badge ivy-badge-notfound">Broken</span>
                            <?php if (!empty($change['is_image_only'])): ?><span class="ivy-badge ivy-badge-ambiguous" title="This is a linked image with no caption text — likely safe to just remove the dead link.">Image link</span><?php endif; ?>
                            <div style="flex:1">
                            <?php if (!empty($change['link_text'])): ?><div class="ivy-link-text">"<?php echo esc_html($change['link_text']); ?>"</div><?php endif; ?>
                            <div class="ivy-old-url"><?php echo esc_html($change['old_href']); ?></div></div>
                            <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-end;">
                            <?php if ($find_url): ?><a href="<?php echo $find_url; ?>" class="ivy-find-link" target="_blank">Open &amp; Find ↗</a><?php endif; ?>
                            <?php if ($unlink_url): ?><a href="<?php echo $unlink_url; ?>" class="ivy-find-link" onclick="return confirm('Remove the dead link around this image? The image itself stays, only the <a> wrapper is removed.');">Unlink Image</a><?php endif; ?>
                            </div>
                        <?php elseif ($change['status'] === 'already_correct'): ?>
                            <span class="ivy-badge ivy-badge-correct">OK</span><div style="color:#999"><?php echo esc_html($change['old_href']); ?></div>
                        <?php elseif ($change['status'] === 'skipped'): ?>
                            <span class="ivy-badge ivy-badge-skipped">Skipped</span><div style="color:#999"><?php echo esc_html($change['old_href']); ?> — <?php echo esc_html($change['reason']); ?></div>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </details>
            <?php endforeach; ?>
            <p class="ivy-empty" id="ivy-fl-empty" style="display:none;">No links match this filter.</p>
        </div>

        <script>
        (function(){
            var search = document.getElementById('ivy-fl-search');
            var status = document.getElementById('ivy-fl-status');
            var count  = document.getElementById('ivy-fl-count');
            var empty  = document.getElementById('ivy-fl-empty');
            var posts  = Array.prototype.slice.call(document.querySelectorAll('#ivy-fl-list > details.ivy-post'));

            function rowMatches(row, mode) {
                var s = row.dataset.status;
                if (mode === 'all') return true;
                if (mode === 'action') return s === 'fixed' || s === 'not_found';
                if (mode === 'ambiguous') return row.dataset.ambiguous === '1';
                if (mode === 'broken_image') return row.dataset.image === '1';
                return s === mode;
            }
            function run() {
                var q     = search.value.trim().toLowerCase();
                var mode  = status.value;
                var shown = 0;
                posts.forEach(function(post) {
                    var titleMatch = !q || post.dataset.title.indexOf(q) !== -1;
                    var rows = post.querySelectorAll('.ivy-change-row');
                    var anyRowVisible = false;
                    rows.forEach(function(row) {
                        var visible = rowMatches(row, mode);
                        row.style.display = visible ? '' : 'none';
                        if (visible) anyRowVisible = true;
                    });
                    var visible = titleMatch && anyRowVisible;
                    post.style.display = visible ? '' : 'none';
                    if (visible) shown++;
                });
                count.textContent = shown + ' of ' + posts.length + ' posts shown';
                empty.style.display = shown ? 'none' : '';
            }
            search.addEventListener('input', run);
            status.addEventListener('change', run);
            run();
        })();
        </script>
        <?php else: ?>
        <p class="ivy-empty">No links to review.</p>
        <?php endif; ?>
    </div>
    <?php
}
