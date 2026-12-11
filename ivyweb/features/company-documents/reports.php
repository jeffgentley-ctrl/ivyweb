<?php
/**
 * Company Documents — Orphan Finder
 *
 * Admin report: media items and documents that carry NO ivy_media_category
 * tag at all. Since the whole "FileBird replacement" system depends on
 * tags for finding things, an untagged item is effectively invisible to
 * search/filtering — this page surfaces those so they don't get lost.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function() {
    // Parent is null on both — hidden from the Office sidebar since
    // 2026-09-22. Reachable only via cards on the Company Documents hub
    // (features/company-documents/hub.php).
    add_submenu_page(
        null,
        'Orphaned Media & Documents',
        'Orphaned Media',
        'edit_company_documents',
        'ivydoc-orphans',
        'ivydoc_render_orphans_page'
    );
    add_submenu_page(
        null,
        'Documents Needing Review',
        'Docs Needing Review',
        'edit_company_documents',
        'ivydoc-review',
        'ivydoc_render_review_page'
    );
}, 21 );

function ivydoc_render_review_page() {
    if ( ! current_user_can( 'edit_company_documents' ) ) {
        wp_die( 'Insufficient permissions.' );
    }

    $docs = get_posts( [
        'post_type'      => 'company_document',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'meta_key'       => '_ivydoc_review_date',
        'orderby'        => 'meta_value',
        'order'          => 'ASC',
    ] );

    echo '<div class="wrap">';
    echo '<h1>Documents Needing Review</h1>';
    echo '<p style="color:#555;">Documents with a review date set, soonest first. Overdue items are red.</p>';

    if ( empty( $docs ) ) {
        echo '<p style="color:#2e7d32;font-weight:600;">No documents have a review date set.</p></div>';
        return;
    }

    echo '<table class="widefat striped"><thead><tr><th>Title</th><th>Review Date</th><th>Status</th><th>Edit</th></tr></thead><tbody>';
    foreach ( $docs as $doc ) {
        $review = get_post_meta( $doc->ID, '_ivydoc_review_date', true );
        if ( ! $review ) continue;
        $days  = (int) floor( ( strtotime( $review ) - current_time( 'timestamp' ) ) / DAY_IN_SECONDS );
        $color = $days < 0 ? '#b91c1c' : ( $days <= 30 ? '#b45309' : '#1e293b' );
        $status = $days < 0 ? ( abs( $days ) . ' days overdue' ) : ( $days . ' days left' );
        echo '<tr>';
        echo '<td>' . esc_html( $doc->post_title ) . '</td>';
        echo '<td>' . esc_html( $review ) . '</td>';
        echo '<td style="color:' . esc_attr( $color ) . ';font-weight:600;">' . esc_html( $status ) . '</td>';
        echo '<td><a href="' . esc_url( get_edit_post_link( $doc->ID ) ) . '">Edit &rarr;</a></td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
    echo '</div>';
}

function ivydoc_render_orphans_page() {
    if ( ! current_user_can( 'edit_company_documents' ) ) {
        wp_die( 'Insufficient permissions.' );
    }

    $paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
    $per_page = 50;

    $q = new WP_Query( [
        'post_type'      => [ 'attachment', 'company_document' ],
        'post_status'    => [ 'inherit', 'publish' ],
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'tax_query'      => [
            [
                'taxonomy' => 'ivy_media_category',
                'operator' => 'NOT EXISTS',
            ],
        ],
    ] );

    echo '<div class="wrap">';
    echo '<h1>Orphaned Media &amp; Documents</h1>';
    echo '<p style="color:#555;max-width:700px;">Items below have no category tag at all, so they won\'t show up in the document library filters or the Media Library category filter. Open each one and add at least one tag to bring it into the tagging system.</p>';
    echo '<p><strong>' . number_format_i18n( $q->found_posts ) . '</strong> untagged item' . ( $q->found_posts === 1 ? '' : 's' ) . '.</p>';

    if ( ! $q->have_posts() ) {
        echo '<p style="color:#2e7d32;font-weight:600;">Nothing untagged — everything has at least one category.</p>';
        echo '</div>';
        return;
    }

    echo '<table class="widefat striped"><thead><tr><th>Title</th><th>Type</th><th>Uploaded / Created</th><th>Edit</th></tr></thead><tbody>';
    while ( $q->have_posts() ) {
        $q->the_post();
        $post = get_post();
        $type_label = $post->post_type === 'attachment' ? 'Media' : 'Document';
        $edit_link  = get_edit_post_link( $post->ID );
        echo '<tr>';
        echo '<td>' . esc_html( get_the_title() ?: '(no title)' ) . '</td>';
        echo '<td>' . esc_html( $type_label ) . '</td>';
        echo '<td>' . esc_html( get_the_date() ) . '</td>';
        echo '<td><a href="' . esc_url( $edit_link ) . '">Edit &rarr;</a></td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
    wp_reset_postdata();

    $total_pages = (int) $q->max_num_pages;
    if ( $total_pages > 1 ) {
        echo '<p style="margin-top:14px;">';
        for ( $i = 1; $i <= $total_pages; $i++ ) {
            if ( $i === $paged ) {
                echo '<strong style="margin-right:8px;">' . $i . '</strong>';
            } else {
                echo '<a style="margin-right:8px;" href="' . esc_url( add_query_arg( 'paged', $i ) ) . '">' . $i . '</a>';
            }
        }
        echo '</p>';
    }

    echo '</div>';
}
