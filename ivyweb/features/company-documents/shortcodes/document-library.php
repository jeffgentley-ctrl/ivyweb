<?php
/**
 * Shortcode: [ivy_document_library]
 *
 * Card gallery of company_document posts — filterable by any combination
 * of ivy_media_category tags (multi-select, OR logic: showing everything
 * that matches at least one active tag). Logged-in users only; nothing
 * here reads from FileBird.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function ivydoc_file_icon_svg( $ext ) {
    $ext = strtolower( $ext );
    $map = [
        'pdf'  => [ 'fill' => '#fbe9e9', 'stroke' => '#cc3333', 'label' => 'PDF',  'fs' => 7   ],
        'doc'  => [ 'fill' => '#e8f0fb', 'stroke' => '#3b6bb3', 'label' => 'DOC',  'fs' => 6.6 ],
        'docx' => [ 'fill' => '#e8f0fb', 'stroke' => '#3b6bb3', 'label' => 'DOCX', 'fs' => 6.3 ],
        'xls'  => [ 'fill' => '#e8f6ee', 'stroke' => '#1e7a44', 'label' => 'XLS',  'fs' => 6.6 ],
        'xlsx' => [ 'fill' => '#e8f6ee', 'stroke' => '#1e7a44', 'label' => 'XLSX', 'fs' => 6   ],
    ];
    $d = $map[ $ext ] ?? [ 'fill' => '#f1f5f9', 'stroke' => '#666666', 'label' => strtoupper( $ext ) ?: 'FILE', 'fs' => 6 ];
    return sprintf(
        '<svg width="30" height="34" viewBox="0 0 24 28" fill="none"><path d="M3 1h13l5 5v20a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1z" fill="%1$s" stroke="%2$s" stroke-width="1.4"/><path d="M16 1v5h5" stroke="%2$s" stroke-width="1.4" fill="none"/><text x="12" y="20" font-size="%3$s" font-weight="700" fill="%2$s" text-anchor="middle" font-family="Inter, sans-serif">%4$s</text></svg>',
        esc_attr( $d['fill'] ), esc_attr( $d['stroke'] ), esc_attr( $d['fs'] ), esc_html( $d['label'] )
    );
}

add_shortcode( 'ivy_document_library', function() {
    if ( ! is_user_logged_in() ) {
        return '<p style="color:#888;font-style:italic;">Please log in to view company documents.</p>';
    }

    $categories = get_terms( [ 'taxonomy' => 'ivy_media_category', 'hide_empty' => true, 'object_ids' => null ] );
    // Only show categories actually used on at least one company_document (hide_empty above
    // counts across ALL object types the taxonomy is registered on, including attachments —
    // so filter down to ones actually attached to a document).
    if ( is_wp_error( $categories ) ) $categories = [];
    $categories = array_values( array_filter( $categories, function( $term ) {
        $matching = get_posts( [ 'post_type' => 'company_document', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'tax_query' => [ [ 'taxonomy' => 'ivy_media_category', 'field' => 'term_id', 'terms' => $term->term_id ] ] ] );
        foreach ( $matching as $mid ) {
            if ( ivydoc_user_can_view_document( $mid ) ) return true;
        }
        return false;
    } ) );

    $docs = get_posts( [
        'post_type'      => 'company_document',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'modified',
        'order'          => 'DESC',
    ] );

    // Per-tag view restriction — hide anything the current user's
    // department doesn't clear (admins always see everything).
    $docs = array_values( array_filter( $docs, function( $d ) {
        return ivydoc_user_can_view_document( $d->ID );
    } ) );

    $user_id       = get_current_user_id();
    $recent_ids    = get_user_meta( $user_id, 'ivydoc_recently_viewed', true );
    $recent_ids    = is_array( $recent_ids ) ? $recent_ids : [];
    $recent_docs   = [];
    foreach ( $recent_ids as $rid ) {
        $rdoc = get_post( $rid );
        if ( $rdoc && $rdoc->post_type === 'company_document' && $rdoc->post_status === 'publish' ) {
            $recent_docs[] = $rdoc;
        }
    }

    $saved_filters = get_user_meta( $user_id, 'ivydoc_saved_filters', true );
    $saved_filters = is_array( $saved_filters ) ? $saved_filters : [];

    ob_start();
    ?>
    <div class="ivydoc-library" style="font-family:'Inter','Roboto',system-ui,sans-serif; color:#1e293b;">

        <?php if ( ! empty( $recent_docs ) ) : ?>
        <div style="margin:0 0 20px;">
            <div style="font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:#94a3b8;margin-bottom:8px;">Recently Viewed</div>
            <div style="display:flex;gap:10px;overflow-x:auto;padding-bottom:4px;">
                <?php foreach ( $recent_docs as $rdoc ) :
                    $rfile_id = (int) get_post_meta( $rdoc->ID, '_ivydoc_file_id', true );
                    if ( ! $rfile_id ) continue;
                    $rext = strtolower( pathinfo( get_attached_file( $rfile_id ), PATHINFO_EXTENSION ) );
                    ?>
                    <a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=ivydoc_download&id=' . $rdoc->ID ) ); ?>"
                       style="flex:0 0 auto;display:flex;align-items:center;gap:8px;background:#fff;border:1px solid rgba(0,0,0,.08);border-radius:8px;padding:8px 12px;text-decoration:none;color:#1e293b;font-size:12.5px;font-weight:600;">
                        <?php echo ivydoc_file_icon_svg( $rext ); ?>
                        <?php echo esc_html( $rdoc->post_title ); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div style="display:flex; align-items:center; gap:10px; margin:0 0 10px; flex-wrap:wrap;">
            <select id="ivydoc-saved-filter-select" style="padding:7px 10px;border-radius:6px;border:1px solid rgba(0,0,0,.12);font-size:12.5px;">
                <option value="">Saved filters&hellip;</option>
                <?php foreach ( array_keys( $saved_filters ) as $fname ) : ?>
                    <option value="<?php echo esc_attr( $fname ); ?>"><?php echo esc_html( $fname ); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="ivydoc-save-filter" style="padding:7px 12px;border-radius:6px;border:1px solid rgba(0,0,0,.12);background:#fff;font-size:12.5px;font-weight:600;cursor:pointer;">Save Current Filter</button>
            <button type="button" id="ivydoc-delete-filter" style="padding:7px 12px;border-radius:6px;border:1px solid rgba(0,0,0,.12);background:#fff;font-size:12.5px;font-weight:600;cursor:pointer;display:none;color:#b91c1c;">Delete</button>
        </div>

        <div style="display:flex; align-items:center; gap:10px; margin:0 0 22px; flex-wrap:wrap;">
            <div style="flex:0 0 260px; position:relative;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" style="position:absolute;left:12px;top:11px;"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                <input type="text" id="ivydoc-search" placeholder="Search documents..." style="width:100%;padding:9px 12px 9px 34px;border-radius:20px;border:1px solid rgba(0,0,0,.12);font-size:13px;font-family:inherit;background:#fff;">
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;" id="ivydoc-filters">
                <?php foreach ( $categories as $cat ) : ?>
                    <span class="ivydoc-pill" data-cat="<?php echo esc_attr( $cat->slug ); ?>" style="padding:6px 16px;border-radius:20px;background:#fff;border:1px solid rgba(0,0,0,.1);color:#1e293b;font-size:12.5px;font-weight:600;cursor:pointer;">
                        <?php echo esc_html( $cat->name ); ?>
                    </span>
                <?php endforeach; ?>
                <?php if ( ! empty( $categories ) ) : ?>
                    <span id="ivydoc-clear" style="padding:6px 16px;border-radius:20px;color:#64748b;font-size:12.5px;font-weight:600;cursor:pointer;display:none;">Clear</span>
                <?php endif; ?>
            </div>
        </div>
        <p style="font-size:12px;color:#94a3b8;margin:-14px 0 20px;">Click any number of categories to filter — showing documents that match at least one selected.</p>

        <?php if ( empty( $docs ) ) : ?>
            <p style="color:#888;font-style:italic;">No documents have been added yet.</p>
        <?php else : ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:18px;" id="ivydoc-grid">
                <?php foreach ( $docs as $doc ) :
                    $file_id  = (int) get_post_meta( $doc->ID, '_ivydoc_file_id', true );
                    if ( ! $file_id ) continue; // skip docs with no file attached yet
                    $url      = wp_get_attachment_url( $file_id );
                    if ( ! $url ) continue;
                    $ext      = strtolower( pathinfo( get_attached_file( $file_id ), PATHINFO_EXTENSION ) );
                    $terms    = wp_get_post_terms( $doc->ID, 'ivy_media_category' );
                    $cat_slugs = wp_list_pluck( $terms, 'slug' );
                    $cat_names = wp_list_pluck( $terms, 'name' );
                    $updated   = get_the_modified_date( 'M j', $doc );
                    ?>
                    <div class="ivydoc-card" data-cats="<?php echo esc_attr( implode( ' ', $cat_slugs ) ); ?>" data-title="<?php echo esc_attr( strtolower( $doc->post_title ) ); ?>"
                         style="background:#fff;border-radius:12px;border:1px solid rgba(0,0,0,.06);box-shadow:0 1px 3px rgba(0,0,0,.08),0 8px 20px rgba(0,0,0,.07);padding:18px 16px;display:flex;flex-direction:column;gap:10px;">
                        <div style="display:flex;align-items:flex-start;justify-content:space-between;">
                            <?php echo ivydoc_file_icon_svg( $ext ); ?>
                        </div>
                        <div style="font-size:14px;font-weight:600;line-height:1.3;"><?php echo esc_html( $doc->post_title ); ?></div>
                        <?php if ( $cat_names ) : ?>
                            <div style="display:flex;flex-wrap:wrap;gap:4px;">
                                <?php foreach ( $cat_names as $cn ) : ?>
                                    <span style="font-size:9.5px;font-weight:700;letter-spacing:.3px;text-transform:uppercase;padding:2px 7px;border-radius:20px;background:#eef2f7;color:#475569;"><?php echo esc_html( $cn ); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div style="font-size:11.5px;color:#94a3b8;">Updated <?php echo esc_html( $updated ); ?></div>
                        <a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=ivydoc_download&id=' . $doc->ID ) ); ?>" style="margin-top:auto;background:#0073aa;color:#fff;text-align:center;padding:8px 12px;border-radius:4px;font-weight:600;font-size:0.85rem;">Download</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
    (function(){
        var search = document.getElementById('ivydoc-search');
        var pills  = document.querySelectorAll('.ivydoc-pill');
        var clear  = document.getElementById('ivydoc-clear');
        var cards  = document.querySelectorAll('.ivydoc-card');
        var active = new Set();

        var savedSelect  = document.getElementById('ivydoc-saved-filter-select');
        var saveBtn      = document.getElementById('ivydoc-save-filter');
        var deleteBtn    = document.getElementById('ivydoc-delete-filter');
        var ajaxUrl      = '<?php echo esc_js( admin_url( "admin-ajax.php" ) ); ?>';
        var filterNonce  = '<?php echo esc_js( wp_create_nonce( "ivydoc-filters" ) ); ?>';
        var savedFilters = <?php echo wp_json_encode( $saved_filters ); ?>;

        function paint() {
            pills.forEach(function(p){
                var on = active.has(p.dataset.cat);
                p.style.background = on ? '#0073aa' : '#fff';
                p.style.color = on ? '#fff' : '#1e293b';
                p.style.border = on ? 'none' : '1px solid rgba(0,0,0,.1)';
            });
            if (clear) clear.style.display = active.size ? '' : 'none';
            if (deleteBtn) deleteBtn.style.display = (savedSelect && savedSelect.value) ? '' : 'none';
        }
        function applyFilters() {
            var q = (search ? search.value : '').toLowerCase().trim();
            cards.forEach(function(card){
                var cardCats = (' ' + card.dataset.cats + ' ');
                var catMatch = active.size === 0;
                if (!catMatch) {
                    active.forEach(function(c){ if (cardCats.indexOf(' ' + c + ' ') !== -1) catMatch = true; });
                }
                var titleMatch = !q || card.dataset.title.indexOf(q) !== -1;
                card.style.display = (catMatch && titleMatch) ? '' : 'none';
            });
        }
        pills.forEach(function(pill){
            pill.addEventListener('click', function(){
                var c = pill.dataset.cat;
                if (active.has(c)) { active.delete(c); } else { active.add(c); }
                if (savedSelect) savedSelect.value = '';
                paint();
                applyFilters();
            });
        });
        if (clear) clear.addEventListener('click', function(){ active.clear(); if (savedSelect) savedSelect.value = ''; paint(); applyFilters(); });
        if (search) search.addEventListener('input', applyFilters);

        // Saved filters: load
        if (savedSelect) {
            savedSelect.addEventListener('change', function(){
                var name = savedSelect.value;
                paint();
                if (!name || !savedFilters[name]) { active.clear(); applyFilters(); return; }
                active.clear();
                savedFilters[name].forEach(function(c){ active.add(c); });
                paint();
                applyFilters();
            });
        }

        // Saved filters: save current
        if (saveBtn) {
            saveBtn.addEventListener('click', function(){
                if (active.size === 0) { alert('Select at least one category first.'); return; }
                var name = prompt('Name this filter:');
                if (!name) return;
                var body = new URLSearchParams();
                body.append('action', 'ivydoc_save_filter');
                body.append('_ajax_nonce', filterNonce);
                body.append('name', name);
                Array.from(active).forEach(function(c){ body.append('categories[]', c); });
                fetch(ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        if (res.success) {
                            savedFilters = res.data.saved;
                            if (savedSelect) {
                                var exists = Array.from(savedSelect.options).some(function(o){ return o.value === name; });
                                if (!exists) {
                                    var opt = document.createElement('option');
                                    opt.value = name; opt.textContent = name;
                                    savedSelect.appendChild(opt);
                                }
                                savedSelect.value = name;
                            }
                            paint();
                        } else {
                            alert(res.data || 'Could not save filter.');
                        }
                    });
            });
        }

        // Saved filters: delete
        if (deleteBtn) {
            deleteBtn.addEventListener('click', function(){
                var name = savedSelect ? savedSelect.value : '';
                if (!name) return;
                if (!confirm('Delete the saved filter "' + name + '"?')) return;
                var body = new URLSearchParams();
                body.append('action', 'ivydoc_delete_filter');
                body.append('_ajax_nonce', filterNonce);
                body.append('name', name);
                fetch(ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        if (res.success) {
                            savedFilters = res.data.saved;
                            var opt = savedSelect.querySelector('option[value="' + CSS.escape(name) + '"]');
                            if (opt) opt.remove();
                            savedSelect.value = '';
                            paint();
                        }
                    });
            });
        }
    })();
    </script>
    <?php
    return ob_get_clean();
} );
