<?php
/**
 * Feature: Company Documents
 *
 * Load order:
 *   1. caps.php          — company_document post type, ivy_media_category
 *                           taxonomy (shared with the whole Media Library),
 *                           capability grants, per-department edit restriction
 *   2. admin.php          — file-attach meta box, admin list columns
 *   3. media-library.php  — wires ivy_media_category into the Media Library
 *                           (grid/list views, filter dropdown) — this is
 *                           what makes it a real, sitewide FileBird
 *                           replacement rather than just a document feature
 *   4. bulk-import.php    — "Import from Media Library" admin tool: browse
 *                           existing media in filtered batches, bulk-tag,
 *                           optionally create document entries
 *   5. reports.php        — Orphaned Media & Documents, Docs Needing Review
 *   6. bulk-actions.php   — Bulk Tag & Download
 *   7. hub.php             — Company Documents hub (2026-09-22): the single
 *                           sidebar entry under Office that ties #1, #4,
 *                           #5, #6 together — those pages are all hidden
 *                           from the sidebar and reachable only via cards
 *                           on this hub
 *   8. shortcodes/         — [ivy_document_library], [ivy_documents_card],
 *                           [ivy_docs_by_dept], [ivy_download_gallery]
 *                           (moved here from features/dashboard/shortcodes/
 *                           2026-09-22 — both query ivy_media_category)
 *
 * Note: capabilities for company_document + ivy_media_category are
 * auto-granted to `docs_editor` and `administrator` in caps.php.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/company-documents/caps.php';
require_once IVYWEB_PATH . 'features/company-documents/admin.php';
require_once IVYWEB_PATH . 'features/company-documents/media-library.php';
require_once IVYWEB_PATH . 'features/company-documents/bulk-import.php';
require_once IVYWEB_PATH . 'features/company-documents/reports.php';
require_once IVYWEB_PATH . 'features/company-documents/bulk-actions.php';
require_once IVYWEB_PATH . 'features/company-documents/hub.php';
require_once IVYWEB_PATH . 'features/company-documents/shortcodes/document-library.php';
require_once IVYWEB_PATH . 'features/company-documents/shortcodes/documents-card.php';
require_once IVYWEB_PATH . 'features/company-documents/shortcodes/docs-by-dept.php';
require_once IVYWEB_PATH . 'features/company-documents/shortcodes/download-gallery.php';
