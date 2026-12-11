<?php
/**
 * Shortcode: [ivy_today_summary]
 * "Today at Ivy" — a condensed, combined card merging Who's Out
 * (out today + in late / out early / partial day) and Celebrations
 * (birthdays + anniversaries) into a single card.
 *
 * Originally built as a PREVIEW widget to sit alongside [ivy_whos_out]
 * and [ivy_celebrations]; it has since replaced both on the site.
 *
 * Finance/HR/Manager roles get a "+ Add Entry" button (shared modal —
 * add/recurring/scheduled tabs — from late-early.php). Because this
 * card shows Late/Early/Partial as a single flowing text line rather
 * than per-entry list rows, a successful add reloads the page instead
 * of patching the DOM in place (see ivy_le_manage_widget_assets()).
 *
 * Refresh: a ↻ button re-renders just this card over AJAX
 * (wp_ajax_ivy_today_refresh), bypassing the 15-minute BambooHR/Google
 * feed cache. Standalone it sits in the card's top-right corner; inside the
 * dashboard ([ivy_dashboard]) the card's own title is hidden, so
 * dashboard-editor.php renders the button in the ivd2-card-head bar instead.
 *
 * Depends on: helpers.php (ivy_get_bamboo_setting, ivy_parse_bamboo,
 * ivy_parse_celebrations, ivy_parse_late_early), shortcodes/late-early.php
 * (ivy_get_late_early_entries, ivy_le_entry_label, ivy_le_can_manage,
 * ivy_le_manage_button, ivy_le_manage_widget_assets).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_today_summary', function () {
	if ( is_admin() ) return '';
	return ivy_today_summary_render();
} );

/**
 * Renders the Today at Ivy card.
 *
 * @param bool $with_assets true for a normal page render (includes the Add
 *                          Entry modal + refresh script). false for the AJAX
 *                          refresh, which only needs the card markup.
 */
function ivy_today_summary_render( $with_assets = true ) {

	// ---------------------------------------------------------------
	// WP display-name lookup, shared by Who's Out and Celebrations.
	// BambooHR feeds only give us "First Last" as typed in BambooHR;
	// this maps that to each person's actual WP display_name so the
	// card matches what the rest of the site calls them (e.g. "Jeff G"
	// instead of "Jeff Gentley").
	// ---------------------------------------------------------------
	$wp_users_all      = get_users( [ 'number' => 500 ] );
	$bamboo_to_display = [];
	foreach ( $wp_users_all as $u ) {
		$first = trim( get_user_meta( $u->ID, 'first_name', true ) );
		$last  = trim( get_user_meta( $u->ID, 'last_name', true ) );
		if ( $first && $last ) {
			$bamboo_to_display[ strtolower( $first . ' ' . $last ) ] = $u->display_name;
		}
	}
	$to_display_name = function ( $name ) use ( $bamboo_to_display ) {
		return $bamboo_to_display[ strtolower( trim( $name ) ) ] ?? $name;
	};

	// ---------------------------------------------------------------
	// Who's Out data — same sources as [ivy_whos_out]
	// ---------------------------------------------------------------
	$out_url   = ivy_get_bamboo_setting( 'bamboo_out_feed' );
	$whos_out  = ivy_parse_bamboo( $out_url, 5, true );
	$out_today = array_values( array_filter( $whos_out, fn( $e ) => $e['is_today'] ) );
	foreach ( $out_today as &$p ) {
		$p['name'] = $to_display_name( $p['name'] );
	}
	unset( $p );

	$entries = ivy_get_late_early_entries();
	$late    = array_values( array_filter( $entries, fn( $e ) => $e['type'] === 'late' ) );
	$early   = array_values( array_filter( $entries, fn( $e ) => $e['type'] === 'early' ) );
	$partday = array_values( array_filter( $entries, fn( $e ) => $e['type'] === 'partday' ) );

	$gcal_url   = get_option( 'bamboohr_late_early_feed' );
	$gcal       = ivy_parse_late_early( $gcal_url );
	$gcal_late  = $gcal['late']  ?? [];
	$gcal_early = $gcal['early'] ?? [];

	$late_labels = array_merge(
		array_map( fn( $g ) => $g['display'], $gcal_late ),
		array_map( 'ivy_le_entry_label', $late )
	);
	$early_labels = array_merge(
		array_map( fn( $g ) => $g['display'], $gcal_early ),
		array_map( 'ivy_le_entry_label', $early )
	);
	$partday_labels = array_map( 'ivy_le_entry_label', $partday );

	// ---------------------------------------------------------------
	// Celebrations data — same sources + name reconciliation as
	// [ivy_celebrations], so display names match exactly.
	// ---------------------------------------------------------------
	$b_url = ivy_get_bamboo_setting( 'bamboo_birthday_feed' );
	$a_url = ivy_get_bamboo_setting( 'bamboo_anniversary_feed' );

	$birthdays     = ivy_parse_celebrations( $b_url, 7, 'birthday' );
	$anniversaries = ivy_parse_celebrations( $a_url, 7, 'anniversary' );

	$fix_names = function ( &$list, $url, $suffix ) use ( $bamboo_to_display ) {
		$raw = wp_remote_get( $url, [ 'timeout' => 10 ] );
		if ( is_wp_error( $raw ) ) return;
		$body = wp_remote_retrieve_body( $raw );
		preg_match_all( '/BEGIN:VEVENT(.*?)END:VEVENT/s', $body, $events );
		$map = [];
		foreach ( $events[1] as $ev ) {
			preg_match( '/SUMMARY[^:]*:(.+)/', $ev, $sm );
			if ( empty( $sm[1] ) ) continue;
			$bamboo_name = trim( preg_replace( '/ - ' . $suffix . '.*$/i', '', trim( $sm[1] ) ) );
			$display     = $bamboo_to_display[ strtolower( $bamboo_name ) ] ?? null;
			if ( $display ) $map[ strtolower( $bamboo_name ) ] = $display;
		}
		foreach ( $list as &$item ) {
			$key = strtolower( $item['name'] ?? '' );
			if ( isset( $map[ $key ] ) ) $item['name'] = $map[ $key ];
		}
		unset( $item );
	};
	$fix_names( $birthdays, $b_url, 'Birthday' );
	$fix_names( $anniversaries, $a_url, 'Anniversary' );

	$b_today    = array_values( array_filter( $birthdays, fn( $e ) => $e['is_today'] ) );
	$a_today    = array_values( array_filter( $anniversaries, fn( $e ) => $e['is_today'] ) );
	$b_upcoming = array_values( array_filter( $birthdays, fn( $e ) => ! $e['is_today'] ) );
	$a_upcoming = array_values( array_filter( $anniversaries, fn( $e ) => ! $e['is_today'] ) );

	$uid = 'ivyts_' . uniqid();

	ob_start();
	?>
	<style>
		/* One unified card color, one flowing column — no split panels */
		.ivy-today-card { background-color: #f2e3e1; }
		/* .ivy-section-title is absolutely positioned by the theme — reserve
		   room for it the same way every other dashboard card does. */
		.ivy-today-body { padding: var(--ivy-header-padding, 70px) 20px 20px; }

		.ivy-today-section { margin-bottom: 16px; }
		.ivy-today-section:last-child { margin-bottom: 0; }
		.ivy-today-section .bamboo-styled-label { margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }

		/* Who's Out — plain text line, no pill chips */
		.ivy-today-outline { font-size: 15.5px; line-height: 1.6; }
		.ivy-today-empty { font-size: 13.5px; opacity: 0.7; }

		/* Late / Early / Partial — bumped up, this is important info */
		.ivy-today-status { margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(0,0,0,0.12); }
		.ivy-today-status-row { display: flex; gap: 8px; font-size: 15px; line-height: 1.5; padding: 3px 0; }
		.ivy-today-status-row b { font-weight: 700; }
		.ivy-today-status-empty { font-size: 13.5px; opacity: 0.7; }

		.ivy-today-divider { border: none; border-top: 1px solid rgba(0,0,0,0.12); margin: 16px 0; }

		/* Celebrations */
		.ivy-today-celeb-section { margin-bottom: 12px; }
		.ivy-today-celeb-section:last-child { margin-bottom: 0; }
		.ivy-today-celeb-label { font-size: 13px; font-weight: 700; opacity: 0.65; margin-bottom: 5px; }
		.ivy-today-line { font-size: 16px; line-height: 1.5; margin-bottom: 4px; }
		.ivy-today-line b { font-weight: 700; }
		.ivy-today-upcoming { font-size: 13px; line-height: 1.5; opacity: 0.8; }

		/* Refresh button (↻) */
		.ivy-today-card { position: relative; }
		.ivy-today-refresh {
			width: 22px; height: 22px; padding: 0; line-height: 22px;
			border: none; border-radius: 50%; background: rgba(0,0,0,.14);
			color: inherit; font-size: 14px; font-weight: 700; cursor: pointer;
			display: inline-flex; align-items: center; justify-content: center;
		}
		.ivy-today-refresh:hover { background: rgba(0,0,0,.26); }
		.ivy-today-refresh:disabled { cursor: default; }
		.ivy-today-refresh.is-loading { animation: ivy-today-spin .8s linear infinite; }
		.ivy-today-refresh.is-error { background: #e74c3c; color: #fff; }
		@keyframes ivy-today-spin { to { transform: rotate(360deg); } }
		.ivy-today-refresh-inline { position: absolute; top: 8px; right: 10px; z-index: 11; }
		/* Dashboard hides the card's own title — the head-bar button is used there */
		.ivd2-card .ivy-today-refresh-inline, .ivd2-strip-col .ivy-today-refresh-inline { display: none; }
		.ivd2-card-head .ivy-today-refresh-head { position: absolute; top: 50%; right: 10px; margin-top: -10px; width: 20px; height: 20px; line-height: 20px; font-size: 13px; }
		.ivd2-card-head .ivy-today-refresh-head.is-loading { animation: ivy-today-spin .8s linear infinite; }

		/* Add Entry — the shared .ivy-le-add-btn is full-width/tall (sized
		   for the old Who's Out sidebar); override it here so it reads as a
		   small inline action instead of a big full-width CTA. The #<uid>
		   prefix out-specifies the shared rule regardless of style order. */
		#<?php echo esc_attr( $uid ); ?> .ivy-le-add-btn {
			display: inline-block;
			width: auto;
			margin: 10px 0 0;
			padding: 5px 14px;
			font-size: 12.5px;
			border-radius: 20px;
		}
	</style>

	<div class="ivy-dash-card ivy-today-card" id="<?php echo esc_attr( $uid ); ?>" style="border-radius: var(--ivy-card-radius, 12px);">
		<div class="ivy-section-title">Today at Ivy</div>
		<?php echo ivy_today_refresh_button( 'inline' ); ?>
		<div class="ivy-today-body">

			<div class="ivy-today-section ivy-today-out">
				<div class="bamboo-styled-label">🏢 Who's Out<?php if ( $out_today ) echo ' (' . count( $out_today ) . ')'; ?></div>
				<?php if ( empty( $out_today ) ) : ?>
					<div class="ivy-today-empty">Everyone is in! 🏢</div>
				<?php else : ?>
					<div class="ivy-today-outline"><?php echo esc_html( implode( ', ', array_column( $out_today, 'name' ) ) ); ?></div>
				<?php endif; ?>

				<?php if ( $late_labels || $early_labels || $partday_labels ) : ?>
					<div class="ivy-today-status">
						<?php if ( $late_labels ) : ?>
							<div class="ivy-today-status-row">🕐 <span><b>Late:</b> <?php echo esc_html( implode( ', ', $late_labels ) ); ?></span></div>
						<?php endif; ?>
						<?php if ( $early_labels ) : ?>
							<div class="ivy-today-status-row">🚪 <span><b>Early:</b> <?php echo esc_html( implode( ', ', $early_labels ) ); ?></span></div>
						<?php endif; ?>
						<?php if ( $partday_labels ) : ?>
							<div class="ivy-today-status-row">🌓 <span><b>Partial:</b> <?php echo esc_html( implode( ', ', $partday_labels ) ); ?></span></div>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<div class="ivy-today-status ivy-today-status-empty">No late arrivals, early departures, or partial days today</div>
				<?php endif; ?>

				<?php echo ivy_le_manage_button( $uid ); ?>
			</div>

			<hr class="ivy-today-divider">

			<div class="ivy-today-section ivy-today-celebrate">
				<div class="bamboo-styled-label">🎉 Celebrations</div>
				<?php if ( empty( $b_today ) && empty( $a_today ) && empty( $b_upcoming ) && empty( $a_upcoming ) ) : ?>
					<div class="ivy-today-empty">Nothing this week</div>
				<?php else : ?>

					<div class="ivy-today-celeb-section">
						<div class="ivy-today-celeb-label">🎂 Birthdays</div>
						<?php if ( empty( $b_today ) && empty( $b_upcoming ) ) : ?>
							<div class="ivy-today-empty">None this week</div>
						<?php else : ?>
							<?php if ( $b_today ) : ?>
								<div class="ivy-today-line"><b><?php echo esc_html( implode( ', ', array_column( $b_today, 'name' ) ) ); ?></b> — today!</div>
							<?php endif; ?>
							<?php if ( $b_upcoming ) :
								$bits = array_map( fn( $e ) => $e['name'] . ' (' . $e['date'] . ')', $b_upcoming );
								?>
								<div class="ivy-today-upcoming">Coming up: <?php echo esc_html( implode( ', ', $bits ) ); ?></div>
							<?php endif; ?>
						<?php endif; ?>
					</div>

					<div class="ivy-today-celeb-section">
						<div class="ivy-today-celeb-label">🎉 Anniversaries</div>
						<?php if ( empty( $a_today ) && empty( $a_upcoming ) ) : ?>
							<div class="ivy-today-empty">None this week</div>
						<?php else : ?>
							<?php foreach ( $a_today as $e ) : ?>
								<div class="ivy-today-line"><b><?php echo esc_html( $e['name'] ); ?></b> — today!<?php if ( ! empty( $e['years'] ) ) : ?> · <?php echo esc_html( $e['years'] ); ?><?php endif; ?></div>
							<?php endforeach; ?>
							<?php if ( $a_upcoming ) :
								$bits = array_map( fn( $e ) => $e['name'] . ' (' . $e['date'] . ( ! empty( $e['years'] ) ? ', ' . $e['years'] : '' ) . ')', $a_upcoming );
								?>
								<div class="ivy-today-upcoming">Coming up: <?php echo esc_html( implode( ', ', $bits ) ); ?></div>
							<?php endif; ?>
						<?php endif; ?>
					</div>

				<?php endif; ?>
			</div>

		</div>
	</div>

	<?php if ( $with_assets ) : ?>
		<?php echo ivy_le_manage_widget_assets( $uid ); ?>
		<?php echo ivy_today_refresh_script(); ?>
	<?php endif; ?>
	<?php
	return ob_get_clean();
}

/**
 * AJAX: clear the cached feeds behind Today at Ivy and return fresh card HTML.
 * Transient keys must match the ones built in helpers.php
 * (ivy_parse_bamboo / ivy_parse_celebrations / ivy_parse_late_early) and the
 * arguments ivy_today_summary_render() calls them with.
 */
add_action( 'wp_ajax_ivy_today_refresh', function () {
	check_ajax_referer( 'ivy_today_refresh', 'nonce' );

	$out_url  = ivy_get_bamboo_setting( 'bamboo_out_feed' );
	$b_url    = ivy_get_bamboo_setting( 'bamboo_birthday_feed' );
	$a_url    = ivy_get_bamboo_setting( 'bamboo_anniversary_feed' );
	$gcal_url = get_option( 'bamboohr_late_early_feed' );

	if ( $out_url )  delete_transient( 'ivy_bamboo_v6_' . md5( $out_url . '5' . '1' ) );
	if ( $b_url )    delete_transient( 'ivy_celebrations_' . md5( $b_url . '7' . 'birthday' ) );
	if ( $a_url )    delete_transient( 'ivy_celebrations_' . md5( $a_url . '7' . 'anniversary' ) );
	if ( $gcal_url ) delete_transient( 'ivy_late_early_' . md5( $gcal_url ) );

	wp_send_json_success( [ 'html' => ivy_today_summary_render( false ) ] );
} );

/**
 * Refresh button markup. $context 'inline' = inside the card (standalone use),
 * 'head' = inside the dashboard's ivd2-card-head bar.
 */
function ivy_today_refresh_button( $context = 'inline' ) {
	return '<button type="button" class="ivy-today-refresh ivy-today-refresh-' . esc_attr( $context ) . '" aria-label="Refresh Today at Ivy" title="Refresh">&#8635;</button>';
}

/**
 * Click handler for every .ivy-today-refresh button on the page. Printed once.
 * Swaps only the card's .ivy-today-body; the existing "+ Add Entry" button
 * node is carried over so its modal binding (late-early.php) keeps working.
 */
function ivy_today_refresh_script() {
	static $printed = false;
	if ( $printed ) return '';
	$printed = true;

	ob_start(); ?>
	<script>
	(function () {
		var AJAX  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		var NONCE = <?php echo wp_json_encode( wp_create_nonce( 'ivy_today_refresh' ) ); ?>;

		function refresh(btn) {
			var scope = btn.closest('.ivd2-card, .ivd2-strip-col');
			var card  = btn.closest('.ivy-today-card') || (scope && scope.querySelector('.ivy-today-card'));
			if (!card || btn.classList.contains('is-loading')) return;

			btn.classList.add('is-loading');
			btn.disabled = true;

			var fd = new FormData();
			fd.append('action', 'ivy_today_refresh');
			fd.append('nonce', NONCE);

			fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success || !res.data || !res.data.html) throw new Error('bad response');
					var tmp = document.createElement('div');
					tmp.innerHTML = res.data.html;
					var newBody = tmp.querySelector('.ivy-today-body');
					var oldBody = card.querySelector('.ivy-today-body');
					if (!newBody || !oldBody) throw new Error('missing body');

					var oldAdd = oldBody.querySelector('.ivy-le-add-btn');
					var newAdd = newBody.querySelector('.ivy-le-add-btn');
					if (oldAdd && newAdd) newAdd.parentNode.replaceChild(oldAdd, newAdd);

					oldBody.parentNode.replaceChild(newBody, oldBody);
					btn.title = 'Updated ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
				})
				.catch(function () {
					btn.classList.add('is-error');
					btn.title = 'Refresh failed — try again';
					setTimeout(function () { btn.classList.remove('is-error'); }, 2000);
				})
				.then(function () {
					btn.classList.remove('is-loading');
					btn.disabled = false;
				});
		}

		function bind() {
			document.querySelectorAll('.ivy-today-refresh').forEach(function (btn) {
				if (btn.dataset.ivyBound) return;
				btn.dataset.ivyBound = '1';
				btn.addEventListener('click', function (e) {
					e.preventDefault();
					e.stopPropagation();
					refresh(btn);
				});
			});
		}

		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind);
		else bind();
	})();
	</script>
	<?php
	return ob_get_clean();
}
