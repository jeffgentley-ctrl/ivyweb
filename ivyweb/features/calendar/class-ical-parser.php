<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Office iCal feeds — settings page + hourly sync into ivy_cal_event posts.
 *
 * 2026-11-04: this class existed but was never instantiated (and its page
 * hung off the hidden Calendar Events menu), so there was no way to set
 * office feeds from wp-admin and the hourly sync never ran. Now:
 *   - instantiated from features/calendar/init.php
 *   - page lives at IvyWeb Settings → Office Calendar (admin.php?page=ivy-calendar-settings)
 *   - feed names are editable (ivy_office_ical_names, read by build_feeds())
 *   - hourly cron is actually scheduled
 *   - Force Sync only fires on this page, with a nonce
 *
 * Feed 0 is always shown as "Office" on the front end (same bucket as
 * office events added by hand from the calendar). Feeds 1+ show under
 * Shared Calendars using the name set here.
 */
if ( ! class_exists( 'Ivy_ICal_Parser' ) ) {
	class Ivy_ICal_Parser {
		const PAGE = 'ivy-calendar-settings';

		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_plugin_admin_menu' ), 20 );
			add_action( 'admin_init', array( $this, 'register_plugin_settings' ) );
			add_action( 'admin_init', array( $this, 'handle_manual_sync' ) );
			add_action( 'ivy_hourly_sync_event', array( $this, 'fetch_events' ) );
			add_action( 'init', array( $this, 'schedule_sync' ) );
			// Let ivy_admin_access (not just manage_options) save via options.php
			add_filter( 'option_page_capability_ivy_calendar_options', function() { return 'ivy_admin_access'; } );
		}

		public function schedule_sync() {
			if ( ! wp_next_scheduled( 'ivy_hourly_sync_event' ) ) {
				wp_schedule_event( time() + 300, 'hourly', 'ivy_hourly_sync_event' );
			}
		}

		public function add_plugin_admin_menu() {
			add_submenu_page( 'ivyweb-settings', 'Office Calendar', 'Office Calendar', 'ivy_admin_access', self::PAGE, array( $this, 'display_settings_page' ) );
		}

		public function register_plugin_settings() {
			register_setting( 'ivy_calendar_options', 'ivy_office_ical_urls', array(
				'sanitize_callback' => function( $v ) {
					$out = array();
					foreach ( (array) $v as $k => $url ) { $out[ (int) $k ] = esc_url_raw( trim( (string) $url ) ); }
					ksort( $out );
					return $out;
				},
			) );
			register_setting( 'ivy_calendar_options', 'ivy_office_ical_names', array(
				'sanitize_callback' => function( $v ) {
					$out = array();
					foreach ( (array) $v as $k => $name ) { $out[ (int) $k ] = sanitize_text_field( (string) $name ); }
					return $out;
				},
			) );
		}

		private function page_url( $args = array() ) {
			return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
		}

		public function display_settings_page() {
			if ( ! current_user_can( 'ivy_admin_access' ) ) wp_die( 'You do not have permission to view this page.' );

			$urls  = get_option( 'ivy_office_ical_urls' );
			$names = get_option( 'ivy_office_ical_names', array() );
			if ( ! is_array( $urls ) || empty( $urls ) ) { $urls = array( 0 => '' ); }
			if ( ! array_key_exists( 0, $urls ) ) { $urls = array( 0 => '' ) + $urls; ksort( $urls ); }
			if ( ! is_array( $names ) ) { $names = array(); }
			$last_sync = get_option( 'ivy_last_sync_time', 'Never' );
			$next      = wp_next_scheduled( 'ivy_hourly_sync_event' );
			?>
			<div class="wrap">
				<h1>Office Calendar</h1>
				<?php if ( isset( $_GET['sync_status'] ) && $_GET['sync_status'] === 'success' ) : ?>
					<div class="notice notice-success is-dismissible"><p>Sync finished.</p></div>
				<?php endif; ?>
				<p>Shared iCal feeds that everyone sees on the calendar. Feed 0 shows as <strong>Office</strong>; the others show under Shared Calendars with the name you give them.</p>
				<p><strong>Last sync:</strong> <?php echo esc_html( $last_sync ); ?>
					<?php if ( $next ) : ?> &nbsp;·&nbsp; <strong>Next automatic sync:</strong> <?php echo esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next ), 'Y-m-d g:i a' ) ); ?><?php endif; ?></p>

				<form method="post" action="options.php">
					<?php settings_fields( 'ivy_calendar_options' ); ?>
					<table class="form-table">
						<tr valign="top">
							<th scope="row">Office iCal Feeds</th>
							<td id="ivy-url-container">
								<?php foreach ( $urls as $index => $url ) : $index = (int) $index; ?>
									<div class="ivy-url-row" data-index="<?php echo $index; ?>" style="margin-bottom:10px;display:flex;align-items:center;gap:10px;">
										<span style="font-size:10px;color:#999;width:34px;">ID: <?php echo $index; ?></span>
										<?php if ( $index === 0 ) : ?>
											<input type="text" value="Office" class="regular-text" style="width:180px;" disabled />
										<?php else : ?>
											<input type="text" name="ivy_office_ical_names[<?php echo $index; ?>]" value="<?php echo esc_attr( $names[ $index ] ?? '' ); ?>" class="regular-text" style="width:180px;" placeholder="Name (e.g. Holidays)" />
										<?php endif; ?>
										<input type="url" name="ivy_office_ical_urls[<?php echo $index; ?>]" value="<?php echo esc_attr( $url ); ?>" class="regular-text" placeholder="https://..." />
										<?php if ( $index !== 0 ) : ?>
											<button type="button" class="button ivy-remove-row" style="color:red;border-color:#cc0000;">&times;</button>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</td>
						</tr>
					</table>
					<button type="button" id="ivy-add-url" class="button">+ Add Feed</button>
					<?php submit_button(); ?>
				</form>
				<hr>
				<h2>Sync Control</h2>
				<p>Runs automatically every hour. Only future events are imported.</p>
				<a href="<?php echo esc_url( wp_nonce_url( $this->page_url( array( 'sync_now' => 1 ) ), 'ivy_cal_sync_now' ) ); ?>" class="button button-secondary">Force Sync Now</a>
			</div>

			<script>
				document.getElementById('ivy-add-url').addEventListener('click', function() {
					const container = document.getElementById('ivy-url-container');
					let max = 0;
					container.querySelectorAll('.ivy-url-row').forEach(function(r) { max = Math.max(max, parseInt(r.dataset.index, 10) || 0); });
					const index = max + 1;
					const row = document.createElement('div');
					row.className = 'ivy-url-row';
					row.dataset.index = index;
					row.style.cssText = 'margin-bottom:10px;display:flex;align-items:center;gap:10px;';
					row.innerHTML = '<span style="font-size:10px;color:#999;width:34px;">ID: ' + index + '</span>'
						+ '<input type="text" name="ivy_office_ical_names[' + index + ']" value="" class="regular-text" style="width:180px;" placeholder="Name (e.g. Holidays)" />'
						+ '<input type="url" name="ivy_office_ical_urls[' + index + ']" value="" class="regular-text" placeholder="https://..." /> '
						+ '<button type="button" class="button ivy-remove-row" style="color:red;border-color:#cc0000;">&times;</button>';
					container.appendChild(row);
				});
				document.addEventListener('click', function(e) {
					if (e.target && e.target.classList.contains('ivy-remove-row')) {
						e.target.parentElement.remove();
					}
				});
			</script>
			<?php
		}

		public function handle_manual_sync() {
			if ( ( $_GET['page'] ?? '' ) !== self::PAGE || empty( $_GET['sync_now'] ) ) return;
			if ( ! current_user_can( 'ivy_admin_access' ) ) return;
			check_admin_referer( 'ivy_cal_sync_now' );
			$this->fetch_events();
			wp_safe_redirect( $this->page_url( array( 'sync_status' => 'success' ) ) );
			exit;
		}

		public function fetch_events() {
			if ( ! ini_get( 'safe_mode' ) ) { @set_time_limit( 300 ); }
			$urls = get_option( 'ivy_office_ical_urls' );
			if ( ! is_array( $urls ) ) return;
			$today_ts = strtotime( 'today' );

			foreach ( $urls as $feed_id => $url ) {
				if ( empty( $url ) ) continue;
				$response = wp_remote_get( $url, array( 'timeout' => 45, 'sslverify' => false ) );
				if ( is_wp_error( $response ) ) continue;
				$event_sections = explode( 'BEGIN:VEVENT', wp_remote_retrieve_body( $response ) );
				array_shift( $event_sections );

				foreach ( $event_sections as $section ) {
					preg_match( '/UID:(.*)/', $section, $u );
					preg_match( '/SUMMARY:(.*)/', $section, $s );
					preg_match( '/DTSTART[;:]?(?:VALUE=DATE:)?([0-9T]+)/', $section, $d );
					$uid   = isset( $u[1] ) ? trim( $u[1] ) : '';
					$title = isset( $s[1] ) ? trim( $s[1] ) : 'Untitled Event';
					$start = isset( $d[1] ) ? trim( $d[1] ) : '';

					if ( $uid && strtotime( substr( $start, 0, 8 ) ) >= $today_ts ) {
						$existing = get_posts( array( 'post_type' => 'ivy_cal_event', 'meta_key' => '_ivy_event_uid', 'meta_value' => $uid, 'fields' => 'ids', 'post_status' => 'any' ) );
						$args = array( 'post_title' => $title, 'post_type' => 'ivy_cal_event', 'post_status' => 'publish' );
						if ( ! empty( $existing ) ) {
							$args['ID'] = $existing[0]; wp_update_post( $args ); $pid = $existing[0];
						} else {
							$pid = wp_insert_post( $args );
						}
						update_post_meta( $pid, '_ivy_event_uid', $uid );
						update_post_meta( $pid, '_ivy_event_start', $start );
						update_post_meta( $pid, '_ivy_feed_id', $feed_id ); // Tagging the event
					}
				}
			}
			update_option( 'ivy_last_sync_time', current_time( 'mysql' ) );
		}
	}
}