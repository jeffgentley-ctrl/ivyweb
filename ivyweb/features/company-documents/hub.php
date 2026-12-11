<?php
/**
 * Company Documents — Hub
 *
 * Single sidebar entry under Office collecting everything belonging to
 * the Company Documents feature (2026-09-22 menu reorg — previously
 * these were 5 separate rows under Office, plus Import from Media
 * Library sitting oddly as IvyWeb Settings' own default landing page).
 *
 * Documents & Forms (the company_document CPT — see caps.php), Import
 * from Media Library (bulk-import.php), Bulk Tag & Download
 * (bulk-actions.php), Orphaned Media & Documents and Docs Needing Review
 * (both reports.php) are all hidden from the sidebar now and reachable
 * only via the cards on this hub — same pattern already used for the
 * Meeting Rooms and Office Map hubs elsewhere under Office.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function() {
    add_submenu_page(
        'ivyweb-office',
        'Company Documents',
        'Company Documents',
        'edit_company_documents',
        'ivy-company-documents-hub',
        'ivydoc_render_company_documents_hub_page'
    );
}, 15 );

function ivydoc_render_company_documents_hub_page() {
    $links = [
        [ 'label' => 'Documents & Forms',        'desc' => 'Browse, upload, and manage all company documents.',                      'page' => 'edit.php?post_type=company_document' ],
        [ 'label' => 'Import from Media Library', 'desc' => 'Bring existing Media Library files into Documents & Forms, in batches.',   'page' => 'ivy-import-media-library' ],
        [ 'label' => 'Bulk Tag & Download',       'desc' => 'Tag or download a filtered batch of documents at once.',                  'page' => 'ivydoc-bulk-actions' ],
        [ 'label' => 'Orphaned Media',            'desc' => 'Media and documents with no category tag yet.',                           'page' => 'ivydoc-orphans' ],
        [ 'label' => 'Docs Needing Review',       'desc' => 'Documents whose review date has come up.',                                'page' => 'ivydoc-review' ],
    ];
    ?>
    <div class="wrap">
        <h1>Company Documents</h1>
        <p>Everything for managing company documents and the shared Media Library tagging system.</p>
        <div style="display:flex;gap:16px;flex-wrap:wrap;margin-top:16px;">
            <?php foreach ( $links as $l ) : ?>
            <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:16px 20px;flex:1;min-width:220px;max-width:280px;">
                <div style="font-weight:600;margin-bottom:4px;"><?php echo esc_html( $l['label'] ); ?></div>
                <div style="color:#666;font-size:13px;margin-bottom:10px;min-height:34px;"><?php echo esc_html( $l['desc'] ); ?></div>
                <a class="button" href="<?php echo esc_url( admin_url( strpos( $l['page'], '.php' ) !== false ? $l['page'] : 'admin.php?page=' . $l['page'] ) ); ?>">Open &rarr;</a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}
