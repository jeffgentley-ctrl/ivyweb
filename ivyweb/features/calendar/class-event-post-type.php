<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Ivy_Event_Post_Type
 *
 * NOTE: The `ivy_cal_event` post type itself is registered in
 * core/post-types.php (single source of truth — this class used to also
 * register it with a different `supports` array, but was never
 * instantiated, so that registration never actually ran and its
 * `supports => ['title','editor','author','custom-fields']` was dead code).
 *
 * What WAS happening: the live registration only supports `title`, and
 * because every field this feature cares about (_ivy_event_start,
 * _ivy_event_location, _ivy_event_desc, etc.) is stored as a protected
 * (underscore-prefixed) meta key, it wouldn't show in the generic Custom
 * Fields box even if `custom-fields` support were added. So editing an
 * event in wp-admin showed nothing but the title field.
 *
 * This class now adds a dedicated meta box with labeled fields for the
 * data the calendar actually uses, wired directly to those meta keys.
 */
class Ivy_Event_Post_Type {
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
		add_action( 'save_post_ivy_cal_event', array( $this, 'save_metabox' ) );
	}

	public function add_metabox() {
		add_meta_box(
			'ivy_event_details',
			'Event Details',
			array( $this, 'render_metabox' ),
			'ivy_cal_event',
			'normal',
			'high'
		);
	}

	public function render_metabox( $post ) {
		wp_nonce_field( 'ivy_event_details_save', 'ivy_event_details_nonce' );

		$start = get_post_meta( $post->ID, '_ivy_event_start', true );
		$date  = $start ? substr( $start, 0, 4 ) . '-' . substr( $start, 4, 2 ) . '-' . substr( $start, 6, 2 ) : '';
		$time  = ( strlen( $start ) > 9 ) ? substr( $start, 9, 2 ) . ':' . substr( $start, 11, 2 ) : '';

		$location = get_post_meta( $post->ID, '_ivy_event_location', true );
		$desc     = get_post_meta( $post->ID, '_ivy_event_desc', true );
		$uid      = get_post_meta( $post->ID, '_ivy_event_uid', true );
		$feed_id  = get_post_meta( $post->ID, '_ivy_feed_id', true );
		$master   = get_post_meta( $post->ID, '_ivy_recur_master', true );

		global $wpdb;
		$series_count = $master ? (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_ivy_recur_master' AND meta_value = %s",
			$master
		) ) : 0;
		?>
		<style>
			.ivy-em-row{margin-bottom:14px;}
			.ivy-em-row label{display:block;font-weight:600;margin-bottom:4px;}
			.ivy-em-row input[type=date],
			.ivy-em-row input[type=time],
			.ivy-em-row input[type=text],
			.ivy-em-row select{width:100%;max-width:320px;}
			.ivy-em-row textarea{width:100%;max-width:500px;}
			.ivy-em-recur-row{display:flex;gap:16px;flex-wrap:wrap;}
			.ivy-em-recur-row > div{flex:1;min-width:180px;}
			.ivy-em-meta{color:#777;font-size:12px;margin-top:20px;border-top:1px solid #eee;padding-top:10px;}
			.ivy-em-notice{background:#fff8e1;border-left:4px solid #f57f17;padding:8px 12px;margin-bottom:14px;font-size:13px;}
		</style>
		<div class="ivy-em-row">
			<label for="ivy_em_date">Date</label>
			<input type="date" id="ivy_em_date" name="ivy_em_date" value="<?php echo esc_attr( $date ); ?>">
		</div>
		<div class="ivy-em-row">
			<label for="ivy_em_time">Time (leave blank for all-day)</label>
			<input type="time" id="ivy_em_time" name="ivy_em_time" value="<?php echo esc_attr( $time ); ?>">
		</div>
		<div class="ivy-em-row">
			<label for="ivy_em_location">Location</label>
			<input type="text" id="ivy_em_location" name="ivy_em_location" value="<?php echo esc_attr( $location ); ?>">
		</div>
		<div class="ivy-em-row">
			<label for="ivy_em_desc">Description</label>
			<textarea id="ivy_em_desc" name="ivy_em_desc" rows="4"><?php echo esc_textarea( $desc ); ?></textarea>
		</div>

		<?php if ( $master ) : ?>
			<div class="ivy-em-notice">
				This post is one occurrence of a recurring series (<?php echo esc_html( $series_count ); ?> total). To change the
				recurrence pattern or edit every occurrence at once, use the "Edit all" option in the
				<code>[ivy_calendar]</code> front-end instead — changing the recurrence fields here won't apply retroactively.
			</div>
		<?php else : ?>
			<div class="ivy-em-row ivy-em-recur-row">
				<div>
					<label for="ivy_em_recur">Repeats</label>
					<select id="ivy_em_recur" name="ivy_em_recur">
						<option value="none">Does not repeat</option>
						<option value="daily">Daily</option>
						<option value="weekly">Weekly</option>
						<option value="biweekly">Every 2 weeks</option>
						<option value="monthly">Monthly</option>
						<option value="yearly">Yearly</option>
					</select>
				</div>
				<div>
					<label for="ivy_em_recur_end">Repeat until (optional, max 2 years)</label>
					<input type="date" id="ivy_em_recur_end" name="ivy_em_recur_end">
				</div>
			</div>
			<p class="description">Saving with a repeat option selected will generate the additional occurrences as separate linked posts (same as adding a recurring event from the calendar).</p>
			<script>
			(function(){
				var sel = document.getElementById('ivy_em_recur');
				var endWrap = document.getElementById('ivy_em_recur_end').closest('div');
				function toggle(){ endWrap.style.display = sel.value === 'none' ? 'none' : 'block'; }
				if ( sel ) { sel.addEventListener('change', toggle); toggle(); }
			})();
			</script>
		<?php endif; ?>

		<div class="ivy-em-meta">
			<strong>UID:</strong> <?php echo esc_html( $uid ?: '—' ); ?>
			&nbsp; | &nbsp; <strong>Feed ID:</strong> <?php echo esc_html( $feed_id !== '' ? $feed_id : '—' ); ?>
			<?php if ( $master ) : ?>
				&nbsp; | &nbsp; <strong>Series ID:</strong> <?php echo esc_html( $master ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public function save_metabox( $post_id ) {
		if ( ! isset( $_POST['ivy_event_details_nonce'] ) ||
			! wp_verify_nonce( $_POST['ivy_event_details_nonce'], 'ivy_event_details_save' ) ) return;
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;

		$date     = sanitize_text_field( $_POST['ivy_em_date'] ?? '' );
		$time     = sanitize_text_field( $_POST['ivy_em_time'] ?? '' );
		$location = sanitize_text_field( $_POST['ivy_em_location'] ?? '' );
		$desc     = sanitize_textarea_field( $_POST['ivy_em_desc'] ?? '' );

		if ( $date ) {
			$start_str = str_replace( '-', '', $date );
			if ( $time ) $start_str .= 'T' . str_replace( ':', '', $time ) . '00';
			update_post_meta( $post_id, '_ivy_event_start', $start_str );
		}

		update_post_meta( $post_id, '_ivy_event_location', $location );
		update_post_meta( $post_id, '_ivy_event_desc', $desc );

		if ( ! get_post_meta( $post_id, '_ivy_event_uid', true ) ) {
			update_post_meta( $post_id, '_ivy_event_uid', 'office_' . $post_id );
			update_post_meta( $post_id, '_ivy_feed_id', 0 );
		}

		// Only offer to set up recurrence for a post that isn't already part
		// of a series (see the notice in render_metabox() for why).
		$already_in_series = (bool) get_post_meta( $post_id, '_ivy_recur_master', true );
		$recur     = sanitize_text_field( $_POST['ivy_em_recur']     ?? 'none' );
		$recur_end = sanitize_text_field( $_POST['ivy_em_recur_end'] ?? '' );

		if ( $date && $recur !== 'none' && ! $already_in_series ) {
			$this->expand_recurrence( $post_id, get_the_title( $post_id ), $date, $time, $location, $desc, $recur, $recur_end );
		}
	}

	/**
	 * Creates the additional occurrence posts for a newly-recurring event,
	 * mirroring Ivy_Calendar_Renderer::save_office_event()'s expansion logic
	 * so both entry points behave identically.
	 */
	private function expand_recurrence( $first_post_id, $title, $date, $time, $location, $desc, $recur, $recur_end ) {
		$master_id = uniqid( 'officeser_', true );
		update_post_meta( $first_post_id, '_ivy_recur_master', $master_id );

		$start_ts  = strtotime( $date );
		$end_limit = $recur_end ? min( strtotime( $recur_end ), strtotime( '+2 years', $start_ts ) ) : strtotime( '+2 years', $start_ts );
		$cursor    = $start_ts;
		$count     = 0;

		// Advance past the first occurrence (already saved as $first_post_id).
		$cursor = $this->advance( $cursor, $recur );
		$count++;

		while ( $cursor <= $end_limit && $count < 500 ) {
			$cur_str = date( 'Ymd', $cursor ) . ( $time ? 'T' . str_replace( ':', '', $time ) . '00' : '' );
			$pid = wp_insert_post( array(
				'post_title'  => $title,
				'post_type'   => 'ivy_cal_event',
				'post_status' => 'publish',
			) );
			if ( $pid && ! is_wp_error( $pid ) ) {
				update_post_meta( $pid, '_ivy_event_start',   $cur_str );
				update_post_meta( $pid, '_ivy_feed_id',       0 );
				update_post_meta( $pid, '_ivy_event_uid',     'office_' . $pid );
				update_post_meta( $pid, '_ivy_recur_master',  $master_id );
				if ( $location ) update_post_meta( $pid, '_ivy_event_location', $location );
				if ( $desc )     update_post_meta( $pid, '_ivy_event_desc',     $desc );
			}
			$count++;
			$cursor = $this->advance( $cursor, $recur );
		}
	}

	private function advance( $cursor, $recur ) {
		switch ( $recur ) {
			case 'daily':    return strtotime( '+1 day',   $cursor );
			case 'weekly':   return strtotime( '+1 week',  $cursor );
			case 'biweekly': return strtotime( '+2 weeks', $cursor );
			case 'monthly':  return strtotime( '+1 month', $cursor );
			case 'yearly':   return strtotime( '+1 year',  $cursor );
			default:         return PHP_INT_MAX;
		}
	}
}
