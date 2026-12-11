<?php
/**
 * Tech Dashboard — init.php
 *
 * Registers the [ivy_tech_dashboard] shortcode, loads the other files, and
 * renders the page (shell + panel markup). Replaces the standalone
 * "Ivy Tech Dashboard" plugin.
 *
 * Files:
 *   db.php            DB connection factory + credentials
 *   data.php          every query that feeds a panel/lookup
 *   cloud-backup.php  In-House Cloud Backup restore tool
 *   ajax.php          AJAX endpoints (incl. the single cached dashboard request)
 *   assets/           dashboard.js / dashboard.css
 */
defined( 'ABSPATH' ) || exit;

define( 'ITD_DIR', IVYWEB_PATH . 'features/tech-dashboard/' );
define( 'ITD_URL', IVYWEB_URL  . 'features/tech-dashboard/' );

require_once ITD_DIR . 'db.php';
require_once ITD_DIR . 'data.php';
require_once ITD_DIR . 'cloud-backup.php';
require_once ITD_DIR . 'ajax.php';

add_shortcode( 'ivy_tech_dashboard', 'itd_render_dashboard' );

function itd_render_dashboard(): string {
    itd_enqueue_assets();
    ob_start();
    ?>
    <div id="itd-root">

      <div class="itd-masthead">
        <span class="itd-masthead__title">Ivy Tech Dashboard</span>
        <span class="itd-last-updated">Updated: <span id="itd-timestamp">—</span></span>
        <button id="itd-refresh-btn" class="itd-btn" style="margin-left:8px">⟳ Refresh</button>
      </div>

      <div class="itd-tab-content itd-tab-content--active" id="itd-pane-dashboard">
        <?php itd_render_dashboard_tab(); ?>
      </div>

    </div>
    <?php
    return ob_get_clean();
}

function itd_enqueue_assets(): void {
    wp_enqueue_style(
        'itd-styles',
        ITD_URL . 'assets/dashboard.css',
        [],
        // File's last-modified time, so browsers pick up a new copy as soon
        // as the file is replaced (stale cached JS caused errors before).
        (string) @filemtime( ITD_DIR . 'assets/dashboard.css' ) ?: IVYWEB_VERSION
    );
    wp_enqueue_script(
        'itd-script',
        ITD_URL . 'assets/dashboard.js',
        [],
        (string) @filemtime( ITD_DIR . 'assets/dashboard.js' ) ?: IVYWEB_VERSION,
        true
    );
    wp_localize_script( 'itd-script', 'ITD', [
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'itd_nonce' ),
    ] );
}


/**
 * Panel markup. Layout: Row 1 — Tech Board, Server Status, Email Pipeline
 * summary, On-Call. Row 2 — Release Licenses, In-House Cloud Backup.
 * Row 3 — Known Bugs (collapsed by default). Then the grouped "Server Info"
 * section: Pending Emails, Bulk Email Jobs, RouteOpt Queue, Cloud Servers,
 * and the TeleRoute License/Activity lookups.
 */
function itd_render_dashboard_tab(): void { ?>

  <!-- Pop-out window (used by Email Pipeline → More Info) -->
  <div class="itd-modal-overlay" id="itd-modal">
    <div class="itd-modal">
      <div class="itd-modal__header">
        <span id="itd-modal-title"></span>
        <button class="itd-modal__close" id="itd-modal-close">✕</button>
      </div>
      <div class="itd-modal__body" id="itd-modal-body">
        <div class="itd-loading">Loading…</div>
      </div>
    </div>
  </div>

  <div class="itd-dashboard-grid">

    <!-- ══ ROW 1: Tech Board | Server Status | Email Pipeline | On-Call ══ -->
    <div class="itd-row1" style="display:grid;grid-template-columns:1.6fr 1fr 1fr 0.8fr;gap:14px">

      <section class="itd-panel itd-panel--calls">
        <h2 class="itd-panel__title">Tech Board</h2>
        <div class="itd-calls-row" id="itd-calls-body">
          <div class="itd-loading" style="padding:16px">Loading…</div>
        </div>
      </section>

      <section class="itd-panel itd-panel--server" id="itd-server-status">
        <h2 class="itd-panel__title">Server Status</h2>
        <div id="itd-server-body">
          <div class="itd-server-widget">
            <div class="itd-loading" style="padding:8px">Loading…</div>
          </div>
        </div>
      </section>

      <section class="itd-panel itd-panel--email">
        <h2 class="itd-panel__title">Email Pipeline</h2>
        <div class="itd-panel__body">
          <div id="itd-email-summary-body">
            <div class="itd-loading">Loading…</div>
          </div>
        </div>
      </section>

      <section class="itd-panel itd-panel--oncall" id="itd-phone-status">
        <h2 class="itd-panel__title">On-Call</h2>
        <div class="itd-oncall-body" id="itd-phone-body">
          <div class="itd-loading">Loading…</div>
        </div>
      </section>

    </div><!-- .itd-row1 -->

    <!-- ══ ROW 2: Release Licenses | In-House Cloud Backup ══ -->
    <div class="itd-row2" style="display:grid;grid-template-columns:1fr 1fr;gap:14px">

   <section class="itd-panel itd-panel--tr">
  <h2 class="itd-panel__title" style="background:var(--c-tr-bg);color:var(--c-tr-acc)">Release Licenses</h2>
  <div class="itd-panel__body">
    <p style="font-size:11px;color:var(--c-muted);margin-bottom:6px">Only works when all licenses are in use.</p>
    <div class="itd-form-row" style="flex-direction:column; align-items:stretch">
      <!-- Input will still fill the whole box -->
      <input type="number" id="itd-reset-hauler-id" placeholder="Hauler DB #" min="1" />

      <!-- Added align-self: flex-start to only shrink the button -->
      <button id="itd-reset-lics-btn" class="itd-btn itd-btn--danger" style="margin-top:6px; align-self: flex-start;">Clear Licenses</button>
    </div>
    <!-- Success/error message from Clear Licenses (renderResetResult in dashboard.js) -->
    <div id="itd-reset-result" class="itd-result-box" style="display:none;margin-top:8px;"></div>
  </div>
</section>



      <section class="itd-panel itd-panel--cloud">
        <h2 class="itd-panel__title">Cloud Backup Loader</h2>

        <div class="itd-panel__body" id="itd-backup-inner">

          <div class="itd-loading">Loading…</div>
        </div>
      </section>

    </div><!-- .itd-row2 -->

    <!-- ══ ROW 3: Known Bugs — collapsed by default ══ -->
    <section class="itd-panel itd-panel--bugs" style="grid-column:1/-1">
      <h2 class="itd-panel__title itd-collapsible" data-target="itd-bugs-body-wrap">
        Known Bugs
        <button class="itd-collapse-btn">▶ Show</button>
      </h2>
      <div class="itd-collapsible-body" id="itd-bugs-body-wrap" style="display:none;">
        <div class="itd-panel__body" id="itd-bugs-body">
          <div class="itd-loading">Loading…</div>
        </div>
      </div>
    </section>

    <!-- ══ ROW 4: Server Info — grouped, lower-priority ══ -->
    <div class="itd-panel" style="grid-column:1/-1">
      <h2 class="itd-panel__title">Server Info</h2>
      <div class="itd-panel__body" style="display:flex;flex-direction:column;gap:14px">

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">

          <div class="itd-panel itd-panel--tr">
            <h2 class="itd-panel__title" style="background:var(--c-tr-bg);color:var(--c-tr-acc)">TeleRoute</h2>
            <div class="itd-panel__body" style="display:flex;flex-direction:column;gap:16px">

              <div>
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:var(--c-tr-acc);margin-bottom:6px">License Status</div>
                <div class="itd-form-row">
                  <input type="number" id="itd-lic-lookup-id" placeholder="Hauler ID" min="1" />
                  <button id="itd-lic-lookup-btn" class="itd-btn">Look Up</button>
                </div>
                <div id="itd-tr-licenses-body"></div>
              </div>

              <div style="border-top:1px solid #bae6fd;padding-top:14px">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:var(--c-tr-acc);margin-bottom:6px">Activity Status</div>
                <div class="itd-form-row">
                  <input type="text" id="itd-activity-hauler-id" placeholder="Hauler ID" />
                  <button id="itd-activity-search-btn" class="itd-btn">Look Up</button>
                </div>
                <div class="itd-muted-text" style="font-size:11px;margin-top:4px">Checks the last 7 days only — older activity shows as "More than 7 days ago".</div>
                <div id="itd-activity-result" class="itd-result-box" style="display:none;"></div>
              </div>

            </div>
          </div>

          <section class="itd-panel itd-panel--tr">
            <h2 class="itd-panel__title itd-collapsible" data-target="itd-routeopt-body">
              RouteOpt Queue
              <button class="itd-collapse-btn">▶ Show</button>
            </h2>
            <div class="itd-collapsible-body" id="itd-routeopt-body" style="display:none;">
              <div class="itd-panel__body" id="itd-routeopt-inner">
                <div class="itd-loading">Loading…</div>
              </div>
            </div>
          </section>

        </div>

        <!-- Cloud Servers (2/3) | Bulk Email Jobs (1/3) -->
        <div style="display:grid;grid-template-columns:2fr 1fr;gap:14px;align-items:start">

          <section class="itd-panel itd-panel--cloud">
            <h2 class="itd-panel__title itd-collapsible" data-target="itd-cloud-servers-body">
              🖥 Cloud Servers
              <button class="itd-collapse-btn">▶ Show</button>
            </h2>
            <div class="itd-collapsible-body" id="itd-cloud-servers-body" style="display:none;">
              <div class="itd-panel__body">

                <div style="margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid #cbd5e1">
                  <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:var(--c-cloud-acc);margin-bottom:8px">Search by Username, Database, or Hauler ID</div>
                  <div class="itd-search-bar">
                    <input type="text" id="itd-cloud-user-search" placeholder="Enter username, database name, or hauler ID…" autocomplete="off" />
                    <button id="itd-cloud-search-btn" class="itd-btn">Search</button>
                  </div>
                  <div id="itd-cloud-search-results" style="display:none;margin-top:10px"></div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                  <?php foreach ( itd_cloud_servers() as $key ) : ?>
                    <div class="itd-panel">
                      <h2 class="itd-panel__title itd-collapsible" data-target="itd-cloud-body-<?php echo esc_attr($key); ?>">
                        <?php echo esc_html(strtoupper($key)); ?>
                        <span class="itd-badge itd-cloud-conn-badge" id="itd-badge-<?php echo esc_attr($key); ?>"></span>
                        <button class="itd-collapse-btn">▶ Show</button>
                      </h2>
                      <div class="itd-collapsible-body" id="itd-cloud-body-<?php echo esc_attr($key); ?>" style="display:none;">
                        <div class="itd-panel__body" id="itd-cloud-inner-<?php echo esc_attr($key); ?>"></div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>

              </div>
            </div>
          </section>


          <section class="itd-panel itd-panel--bugs">
            <h2 class="itd-panel__title">Bulk Email Jobs
              <span class="itd-panel__subtitle">one hauler at a time — newest 500 batches</span>
            </h2>
            <div class="itd-panel__body">
              <div class="itd-search-bar">
                <input type="number" id="itd-bulk-search" placeholder="Hauler DB ID" min="1" />
                <button id="itd-bulk-search-btn" class="itd-btn">Look Up</button>
              </div>
              <div id="itd-bulk-email-body">
                <div class="itd-muted-text">Enter a hauler DB ID to see its recent bulk email jobs.</div>
              </div>
            </div>
            <div class="itd-panel__note">
              <p>Watch Heartbeat — if Progress and Heartbeat haven't changed in 20+ min, the sender has likely crashed. Notify Programming.</p>
            </div>
          </section>

        </div>

      </div>
    </div><!-- Server Info -->

  </div><!-- .itd-dashboard-grid -->

<?php }
