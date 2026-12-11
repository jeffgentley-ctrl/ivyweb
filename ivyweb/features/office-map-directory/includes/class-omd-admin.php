<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OMD_Admin {

	public static function init() {
		// Priority 20 — same fix as signature-generator/admin.php and
		// hauler-map/init.php: 'ivyweb-office' (the parent of 'Office Map'
		// below) registers at priority 11 in core/settings.php, so this
		// must run after it or WordPress produces the wrong internal page
		// hook — symptom: admin.php?page=omd-seat-editor (and its cards)
		// gives "Sorry, you are not allowed to access this page." even
		// for administrators. Found 2026-09-22 while auditing Office for
		// 404s (not yet confirmed broken by Jeff, but registers the exact
		// same way as the two confirmed-broken pages).
		add_action( 'admin_menu', array( __CLASS__, 'add_menus' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_cleanup_legacy_slashes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'dept_cleanup_notice' ) );

		add_action( 'wp_ajax_omd_add_seat', array( __CLASS__, 'ajax_add_seat' ) );
		add_action( 'wp_ajax_omd_update_seat', array( __CLASS__, 'ajax_update_seat' ) );
		add_action( 'wp_ajax_omd_move_seat', array( __CLASS__, 'ajax_move_seat' ) );
		add_action( 'wp_ajax_omd_delete_seat', array( __CLASS__, 'ajax_delete_seat' ) );
		add_action( 'wp_ajax_omd_bulk_assign_departments', array( __CLASS__, 'ajax_bulk_assign_departments' ) );
		add_action( 'wp_ajax_omd_save_floor_image', array( __CLASS__, 'ajax_save_floor_image' ) );
	}

	/**
	 * One-time cleanup for seats saved before the wp_unslash() fix, where
	 * WordPress's automatic magic-quotes escaping left literal backslashes
	 * in front of apostrophes (e.g. "O\'Brien" instead of "O'Brien").
	 * Runs once, then sets a flag so it never re-scans the table again.
	 */
	public static function maybe_cleanup_legacy_slashes() {
		if ( get_option( 'omd_slash_cleanup_done' ) ) {
			return;
		}

		global $wpdb;
		$table = OMD_DB::table_name();
		$seats = $wpdb->get_results( "SELECT id, seat_label, occupant_name, occupant_title, notes FROM $table" );

		if ( $seats ) {
			foreach ( $seats as $seat ) {
				$clean = array(
					'seat_label'     => stripslashes( $seat->seat_label ),
					'occupant_name'  => stripslashes( $seat->occupant_name ),
					'occupant_title' => stripslashes( $seat->occupant_title ),
					'notes'          => stripslashes( $seat->notes ),
				);

				$changed = ( $clean['seat_label'] !== $seat->seat_label )
					|| ( $clean['occupant_name'] !== $seat->occupant_name )
					|| ( $clean['occupant_title'] !== $seat->occupant_title )
					|| ( $clean['notes'] !== $seat->notes );

				if ( $changed ) {
					$wpdb->update( $table, $clean, array( 'id' => $seat->id ) );
				}
			}
		}

		update_option( 'omd_slash_cleanup_done', 1 );
	}

	public static function dept_cleanup_notice() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}

		$count = get_transient( 'omd_dept_cleanup_count' );
		if ( false === $count ) {
			return;
		}

		delete_transient( 'omd_dept_cleanup_count' );
		printf(
			'<div class="notice notice-info is-dismissible"><p>Office Map Directory cleared all department assignments on %d seat(s). Use <strong>Bulk Assign</strong> to assign everyone from your department list.</p></div>',
			intval( $count )
		);
	}

	public static function add_menus() {
		// Nested under the "Office" top-level menu as a single link — mirrors
		// the Leaf Board pattern. "Office Map" goes straight to a landing hub
		// page; Seat Editor / Directory / Bulk Assign / Departments / Floors
		// are all still fully functional pages, just reached via links on
		// that hub instead of their own separate menu rows.
		add_submenu_page( 'ivyweb-office', 'Office Map', 'Office Map', OMD_CAPABILITY, 'omd-seat-editor', array( __CLASS__, 'render_hub' ) );

		add_submenu_page( null, 'Seat Editor', 'Seat Editor', OMD_CAPABILITY, 'omd-seat-editor-tool', array( __CLASS__, 'render_seat_editor' ) );
		add_submenu_page( null, 'Directory (All Seats)', 'Directory', OMD_CAPABILITY, 'omd-directory', array( __CLASS__, 'render_directory' ) );
		add_submenu_page( null, 'Bulk Assign Departments', 'Bulk Assign', OMD_CAPABILITY, 'omd-bulk-assign', array( __CLASS__, 'render_bulk_assign' ) );
		add_submenu_page( null, 'Departments', 'Departments', OMD_CAPABILITY, 'omd-departments', array( __CLASS__, 'render_departments' ) );
		add_submenu_page( null, 'Floors & Shortcodes', 'Floors & Shortcodes', OMD_CAPABILITY, 'omd-floors', array( __CLASS__, 'render_floors' ) );
	}

	/**
	 * Landing hub — links out to each Office Map tool. Single-link menu
	 * pattern, same idea as the Leaf Board "Management Hub".
	 */
	public static function render_hub() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}
		$cards = array(
			array( 'title' => 'Seat Editor',   'desc' => 'Place and manage seats on the office map.',        'page' => 'omd-seat-editor-tool', 'icon' => 'dashicons-location-alt' ),
			array( 'title' => 'Directory',     'desc' => 'View and search every assigned seat.',              'page' => 'omd-directory',        'icon' => 'dashicons-id-alt' ),
			array( 'title' => 'Bulk Assign',   'desc' => 'Assign an entire department to seats at once.',     'page' => 'omd-bulk-assign',      'icon' => 'dashicons-groups' ),
			array( 'title' => 'Departments',   'desc' => 'Manage the department list used across the map.',   'page' => 'omd-departments',      'icon' => 'dashicons-admin-multisite' ),
			array( 'title' => 'Floors & Shortcodes', 'desc' => 'Add floors and get shortcodes for each map.',  'page' => 'omd-floors',           'icon' => 'dashicons-admin-tools' ),
		);
		?>
		<div class="wrap">
			<h1>Office Map</h1>
			<div style="display:flex;gap:20px;flex-wrap:wrap;margin-top:20px;">
				<?php foreach ( $cards as $c ) : ?>
					<div style="background:#fff;padding:25px;border:1px solid #ccd0d4;border-radius:8px;flex:1;min-width:220px;text-align:center;">
						<span class="dashicons <?php echo esc_attr( $c['icon'] ); ?>" style="font-size:40px;width:40px;height:40px;color:#2271b1;"></span>
						<h3><?php echo esc_html( $c['title'] ); ?></h3>
						<p><?php echo esc_html( $c['desc'] ); ?></p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $c['page'] ) ); ?>" class="button button-primary"><?php echo esc_html( $c['title'] ); ?></a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	public static function enqueue( $hook ) {
		if ( strpos( $hook, 'omd-' ) === false ) {
			return;
		}
		wp_enqueue_style( 'omd-admin', OMD_PLUGIN_URL . 'assets/css/admin.css', array(), OMD_VERSION );
		wp_enqueue_style( 'omd-frontend', OMD_PLUGIN_URL . 'assets/css/frontend.css', array(), OMD_VERSION );
		wp_enqueue_script( 'omd-admin', OMD_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), OMD_VERSION, true );
		wp_localize_script(
			'omd-admin',
			'OMD',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'omd_admin_nonce' ),
			)
		);
	}

	public static function icon_types() {
		return array( 'bathroom', 'printer', 'break_room', 'stairwell', 'elevator', 'vestibule', 'lounge' );
	}

	public static function locked_types() {
		return array( 'bathroom', 'elevator', 'vestibule', 'stairwell', 'break_room' );
	}

	private static function person_seat_types() {
		return array( 'office', 'cubicle' );
	}

	private static function editable_seat_types() {
		return array( 'cubicle', 'office', 'meeting', 'printer', 'lounge' );
	}

	private static function render_seat_type_options() {
		$labels = array(
			'cubicle' => 'Cubicle',
			'office'  => 'Office',
			'meeting' => 'Meeting Room',
			'printer' => 'Printer',
			'lounge'  => 'Lounge',
		);
		foreach ( self::editable_seat_types() as $type ) {
			printf(
				'<option value="%1$s">%2$s</option>',
				esc_attr( $type ),
				esc_html( $labels[ $type ] )
			);
		}
	}

	private static function render_department_checkboxes( $selected = '' ) {
		$selected_slugs = self::parse_department_slugs( $selected );
		$departments    = OMD_DB::get_departments();
		if ( empty( $departments ) ) {
			echo '<p class="omd-hint">No departments configured yet.</p>';
			return;
		}
		uasort(
			$departments,
			function ( $a, $b ) {
				return strcasecmp( $a['label'], $b['label'] );
			}
		);
		echo '<div class="omd-dept-checkboxes">';
		foreach ( $departments as $slug => $dept ) {
			printf(
				'<label class="omd-dept-check"><input type="checkbox" name="department[]" value="%1$s"%2$s> %3$s</label>',
				esc_attr( $slug ),
				checked( in_array( $slug, $selected_slugs, true ), true, false ),
				esc_html( $dept['label'] )
			);
		}
		echo '</div>';
	}

	private static function department_labels_for_seat( $department_raw ) {
		if ( ! $department_raw ) {
			return '';
		}
		$departments = OMD_DB::get_departments();
		$labels      = array();
		foreach ( self::parse_department_slugs( $department_raw ) as $slug ) {
			if ( isset( $departments[ $slug ] ) ) {
				$labels[] = $departments[ $slug ]['label'];
			}
		}
		return implode( ', ', $labels );
	}

	private static function render_seat_form_fields( $is_new = false ) {
		?>
		<?php if ( $is_new ) : ?>
			<input type="hidden" name="pos_x" value="">
			<input type="hidden" name="pos_y" value="">
		<?php else : ?>
			<input type="hidden" name="id" value="">
		<?php endif; ?>
		<p class="omd-form-row-type">
			<label>Type</label>
			<span class="omd-type-number-inline">
				<select name="seat_type" class="omd-seat-type-select">
					<?php self::render_seat_type_options(); ?>
				</select>
				<span class="omd-field omd-field-seat_label">
					<input type="text" name="seat_label" class="omd-seat-number" maxlength="3" inputmode="numeric" pattern="[0-9A-Za-z]{0,3}" placeholder="#" title="Number">
				</span>
			</span>
		</p>
		<p class="omd-field omd-field-occupant_name">
			<label class="omd-label-occupant_name">Occupant Name</label>
			<input type="text" name="occupant_name" placeholder="Leave blank if vacant"<?php echo $is_new ? ' autofocus' : ''; ?>>
		</p>
		<p class="omd-field omd-field-occupant_title">
			<label>Role</label>
			<select name="occupant_title">
				<?php self::render_role_options(); ?>
			</select>
		</p>
		<p class="omd-field omd-field-department">
			<label>Departments</label>
			<?php self::render_department_checkboxes(); ?>
		</p>
		<?php
	}

	private static function parse_department_slugs( $raw ) {
		if ( ! $raw ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
	}

	private static function role_options() {
		return array( 'Lead', 'Manager' );
	}

	private static function render_role_options( $selected = '' ) {
		echo '<option value="">— None —</option>';
		foreach ( self::role_options() as $role ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $role ),
				selected( $selected, $role, false ),
				esc_html( $role )
			);
		}
	}

	private static function marker_glyph( $seat ) {
		switch ( $seat->seat_type ) {
			case 'bathroom':
				return 'WC';
			case 'printer':
				return 'PR';
			case 'break_room':
				return 'BR';
			case 'stairwell':
				return 'ST';
			case 'elevator':
				return 'EL';
			case 'vestibule':
				return 'VB';
			case 'lounge':
				return 'LG';
			case 'meeting':
				return $seat->seat_label ? $seat->seat_label : 'MTG';
			default:
				return $seat->seat_label;
		}
	}

	private static function marker_title( $seat ) {
		$facility_labels = array(
			'bathroom'   => 'Restroom',
			'printer'    => 'Printer',
			'break_room' => 'Break Room',
			'stairwell'  => 'Stairwell',
			'elevator'   => 'Elevator',
			'vestibule'  => 'Vestibule',
		);

		if ( isset( $facility_labels[ $seat->seat_type ] ) ) {
			return $facility_labels[ $seat->seat_type ] . ( $seat->seat_label ? ' — ' . $seat->seat_label : '' );
		}

		switch ( $seat->seat_type ) {
			case 'lounge':
				return 'Lounge' . ( $seat->seat_label ? ' — ' . $seat->seat_label : '' );
			case 'meeting':
				return trim( $seat->seat_label . ' — ' . ( $seat->occupant_name ? $seat->occupant_name : 'Meeting Room' ), ' —' );
			default:
				return $seat->seat_label . ( $seat->occupant_name ? ' — ' . $seat->occupant_name : ' — Vacant' );
		}
	}

	private static function current_floor_key() {
		$floors = OMD_DB::get_floors();
		$keys   = array_keys( $floors );
		$floor  = isset( $_GET['floor'] ) ? sanitize_key( $_GET['floor'] ) : '';
		if ( ! isset( $floors[ $floor ] ) && $keys ) {
			$floor = $keys[0];
		}
		return $floor;
	}

	public static function render_seat_editor() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}
		$floors = OMD_DB::get_floors();
		$floor  = self::current_floor_key();

		if ( empty( $floors ) ) {
			echo '<div class="wrap"><h1>Office Map — Seat Editor</h1><p>No floors configured yet. Go to <strong>Floors &amp; Shortcodes</strong> to add one.</p></div>';
			return;
		}

		$image_url = $floors[ $floor ]['image'];
		$seats     = OMD_DB::get_seats( $floor );
		?>
		<div class="wrap omd-wrap">
			<h1>Office Map — Seat Editor</h1>
			<p>Click anywhere on the map to drop a new numbered seat. Drag a marker to reposition it. Click an existing marker to assign a person or edit/delete the seat.</p>
			<p class="omd-hint">Bathrooms, break rooms, elevators, vestibules, and stairwells are locked once placed — they stay on the map but can't be edited, moved, deleted, or added to.</p>

			<div class="omd-floor-tabs">
				<?php foreach ( $floors as $key => $f ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=omd-seat-editor-tool&floor=' . $key ) ); ?>"
					   class="button <?php echo $key === $floor ? 'button-primary' : ''; ?>">
						<?php echo esc_html( $f['label'] ); ?>
					</a>
				<?php endforeach; ?>
				<button type="button" id="omd-zoom-toggle" class="button">🔍 Zoom In for Precision</button>
			</div>

			<?php echo OMD_Frontend::render_legend(); ?>

			<div class="omd-editor-layout">
				<div class="omd-map-wrap" id="omd-map-wrap">
					<div id="omd-canvas" class="omd-canvas" data-floor="<?php echo esc_attr( $floor ); ?>" style="background-image:url('<?php echo esc_url( $image_url ); ?>');">
						<?php foreach ( $seats as $seat ) :
							$is_icon = in_array( $seat->seat_type, self::icon_types(), true );
							?>
							<div class="omd-marker omd-marker-<?php echo esc_attr( $seat->seat_type ); ?><?php echo $is_icon ? '' : ( $seat->occupant_name ? ' omd-occupied' : ' omd-vacant' ); ?>"
								 data-id="<?php echo esc_attr( $seat->id ); ?>"
								 data-label="<?php echo esc_attr( $seat->seat_label ); ?>"
								 data-type="<?php echo esc_attr( $seat->seat_type ); ?>"
								 data-name="<?php echo esc_attr( $seat->occupant_name ); ?>"
								 data-title="<?php echo esc_attr( $seat->occupant_title ); ?>"
								 data-department="<?php echo esc_attr( isset( $seat->department ) ? $seat->department : '' ); ?>"
								 style="left:<?php echo esc_attr( $seat->pos_x ); ?>%; top:<?php echo esc_attr( $seat->pos_y ); ?>%;"
								 title="<?php echo esc_attr( self::marker_title( $seat ) ); ?>">
								<span><?php echo esc_html( self::marker_glyph( $seat ) ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="omd-side-panel" id="omd-side-panel">
					<h2>Seat details</h2>
					<p class="omd-hint">Select a marker on the map, or click empty space to add one.</p>
				</div>
			</div>
		</div>

		<script type="text/template" id="omd-panel-template">
			<h2>Edit Seat</h2>
			<form id="omd-seat-form">
				<?php self::render_seat_form_fields( false ); ?>
				<p class="omd-form-actions">
					<button type="submit" class="button button-primary">Save</button>
					<button type="button" id="omd-delete-seat" class="button button-link-delete">Delete Seat</button>
				</p>
			</form>
		</script>

		<script type="text/template" id="omd-new-panel-template">
			<h2>New Seat</h2>
			<form id="omd-seat-form">
				<?php self::render_seat_form_fields( true ); ?>
				<p class="omd-form-actions">
					<button type="submit" class="button button-primary">Add Seat</button>
				</p>
			</form>
		</script>
		<?php
	}

	public static function render_bulk_assign() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}

		$floors     = OMD_DB::get_floors();
		$all_seats  = OMD_DB::get_all_seats();
		$filter     = isset( $_GET['floor'] ) ? sanitize_key( $_GET['floor'] ) : '';
		$show_empty = isset( $_GET['unassigned'] ) && '1' === $_GET['unassigned'];
		?>
		<div class="wrap omd-wrap" id="omd-bulk-assign">
			<h1>Bulk Assign Departments</h1>
			<p>Assign departments to many employees at once. Only offices and cubicles are listed here.</p>

			<form method="get" class="omd-bulk-filters">
				<input type="hidden" name="page" value="omd-bulk-assign">
				<label>
					Floor
					<select name="floor">
						<option value="">All floors</option>
						<?php foreach ( $floors as $key => $f ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $filter, $key ); ?>><?php echo esc_html( $f['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="omd-bulk-filter-check">
					<input type="checkbox" name="unassigned" value="1"<?php checked( $show_empty ); ?>>
					Show only seats without a department
				</label>
				<button type="submit" class="button">Filter</button>
			</form>

			<div class="omd-bulk-actions">
				<h2>Assign to selected seats</h2>
				<?php self::render_department_checkboxes(); ?>
				<p>
					<button type="button" class="button button-primary" id="omd-bulk-apply">Apply departments to selected</button>
					<span id="omd-bulk-status" class="omd-hint"></span>
				</p>
			</div>

			<table class="wp-list-table widefat fixed striped omd-bulk-table">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="omd-bulk-select-all"></td>
						<th>Floor</th>
						<th>#</th>
						<th>Type</th>
						<th>Name</th>
						<th>Current departments</th>
					</tr>
				</thead>
				<tbody>
				<?php
				$shown = 0;
				foreach ( $all_seats as $seat ) :
					if ( ! in_array( $seat->seat_type, self::person_seat_types(), true ) ) {
						continue;
					}
					if ( $filter && $seat->floor !== $filter ) {
						continue;
					}
					$dept_label = self::department_labels_for_seat( isset( $seat->department ) ? $seat->department : '' );
					if ( $show_empty && '' !== $dept_label ) {
						continue;
					}
					$shown++;
					?>
					<tr>
						<th scope="row" class="check-column"><input type="checkbox" class="omd-bulk-seat" value="<?php echo esc_attr( $seat->id ); ?>"></th>
						<td><?php echo esc_html( isset( $floors[ $seat->floor ] ) ? $floors[ $seat->floor ]['label'] : $seat->floor ); ?></td>
						<td><?php echo esc_html( $seat->seat_label ? $seat->seat_label : '—' ); ?></td>
						<td><?php echo esc_html( ucfirst( $seat->seat_type ) ); ?></td>
						<td><?php echo $seat->occupant_name ? esc_html( $seat->occupant_name ) : '<em>Vacant</em>'; ?></td>
						<td><?php echo $dept_label ? esc_html( $dept_label ) : '<em>None</em>'; ?></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( 0 === $shown ) : ?>
					<tr><td colspan="6">No matching seats found.</td></tr>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public static function render_directory() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}
		$seats  = OMD_DB::get_all_seats();
		$floors = OMD_DB::get_floors();
		?>
		<div class="wrap omd-wrap">
			<h1>Office Directory</h1>
			<p>All assigned and vacant seats across every floor. Use the Seat Editor to make changes.</p>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>Floor</th>
						<th>Seat</th>
						<th>Type</th>
						<th>Occupant</th>
						<th>Department</th>
						<th>Title</th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $seats ) ) : ?>
					<tr><td colspan="6">No seats added yet.</td></tr>
				<?php else : ?>
					<?php
					$departments = OMD_DB::get_departments();
					foreach ( $seats as $seat ) :
						$dept_label = self::department_labels_for_seat( isset( $seat->department ) ? $seat->department : '' );
						?>
						<tr>
							<td><?php echo esc_html( isset( $floors[ $seat->floor ] ) ? $floors[ $seat->floor ]['label'] : $seat->floor ); ?></td>
							<td><?php echo esc_html( $seat->seat_label ? $seat->seat_label : '—' ); ?></td>
							<td><?php echo esc_html( ucwords( str_replace( '_', ' ', $seat->seat_type ) ) ); ?></td>
							<?php if ( in_array( $seat->seat_type, self::icon_types(), true ) ) : ?>
								<td colspan="3"><em>—</em></td>
							<?php elseif ( 'meeting' === $seat->seat_type ) : ?>
								<td><?php echo esc_html( $seat->occupant_name ? $seat->occupant_name : 'Meeting Room' ); ?></td>
								<td><em>—</em></td>
								<td><em>Room</em></td>
							<?php else : ?>
								<td><?php echo $seat->occupant_name ? esc_html( $seat->occupant_name ) : '<em>Vacant</em>'; ?></td>
								<td><?php echo esc_html( $dept_label ); ?></td>
								<td><?php echo esc_html( $seat->occupant_title ); ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public static function render_departments() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}

		if ( isset( $_POST['omd_departments_nonce'] ) && wp_verify_nonce( $_POST['omd_departments_nonce'], 'omd_save_departments' ) ) {
			$departments = array();
			if ( ! empty( $_POST['dept_key'] ) || ! empty( $_POST['dept_label'] ) ) {
				$row_count = max(
					count( (array) ( $_POST['dept_key'] ?? array() ) ),
					count( (array) ( $_POST['dept_label'] ?? array() ) )
				);
				for ( $i = 0; $i < $row_count; $i++ ) {
					$label = isset( $_POST['dept_label'][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST['dept_label'][ $i ] ) ) : '';
					$key   = isset( $_POST['dept_key'][ $i ] ) ? sanitize_key( wp_unslash( $_POST['dept_key'][ $i ] ) ) : '';
					if ( '' === $key && '' !== $label ) {
						$key = sanitize_key( $label );
					}
					if ( '' === $key || '' === $label ) {
						continue;
					}
					$color = isset( $_POST['dept_color'][ $i ] ) ? sanitize_hex_color( wp_unslash( $_POST['dept_color'][ $i ] ) ) : '';
					if ( ! $color ) {
						$color = '#2271b1';
					}
					$departments[ $key ] = array(
						'label' => $label,
						'color' => $color,
					);
				}
			}
			OMD_DB::save_departments( $departments );
			echo '<div class="updated notice"><p>Departments saved.</p></div>';
		}

		$departments = OMD_DB::get_departments();
		?>
		<div class="wrap omd-wrap">
			<h1>Departments</h1>
			<p>Define departments and their colors. Assigned people on the map are labeled with their department color so teams are easy to spot.</p>
			<p class="omd-hint">The <strong>Key</strong> is stored internally (lowercase, no spaces). If you leave Key blank, it is auto-generated from the label. After adding a department here, reload the Seat Editor page before assigning it.</p>

			<form method="post" id="omd-departments-form">
				<?php wp_nonce_field( 'omd_save_departments', 'omd_departments_nonce' ); ?>
				<table class="widefat" id="omd-departments-table">
					<thead>
						<tr><th>Key (internal)</th><th>Label (shown on map)</th><th>Color</th><th></th></tr>
					</thead>
					<tbody>
					<?php foreach ( $departments as $key => $dept ) : ?>
						<tr>
							<td><input type="text" name="dept_key[]" value="<?php echo esc_attr( $key ); ?>"></td>
							<td><input type="text" name="dept_label[]" value="<?php echo esc_attr( $dept['label'] ); ?>"></td>
							<td><input type="color" name="dept_color[]" value="<?php echo esc_attr( $dept['color'] ); ?>"></td>
							<td><button type="button" class="button omd-remove-dept-row">Remove</button></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<button type="button" class="button" id="omd-add-dept-row">Add Department</button>
				</p>
				<p><button type="submit" class="button button-primary">Save Departments</button></p>
			</form>
		</div>
		<script>
		document.getElementById('omd-add-dept-row').addEventListener('click', function(){
			var tbody = document.querySelector('#omd-departments-table tbody');
			var row = document.createElement('tr');
			row.innerHTML = '<td><input type="text" name="dept_key[]"></td><td><input type="text" name="dept_label[]"></td><td><input type="color" name="dept_color[]" value="#2271b1"></td><td><button type="button" class="button omd-remove-dept-row">Remove</button></td>';
			tbody.appendChild(row);
		});
		document.querySelector('#omd-departments-table').addEventListener('click', function(e){
			if (e.target.classList.contains('omd-remove-dept-row')) {
				e.target.closest('tr').remove();
			}
		});
		</script>
		<?php
	}

	public static function render_floors() {
		if ( ! current_user_can( OMD_CAPABILITY ) ) {
			return;
		}

		if ( isset( $_POST['omd_floors_nonce'] ) && wp_verify_nonce( $_POST['omd_floors_nonce'], 'omd_save_floors' ) ) {
			$floors = array();
			if ( ! empty( $_POST['floor_key'] ) ) {
				foreach ( $_POST['floor_key'] as $i => $key ) {
					$key = sanitize_key( $key );
					if ( '' === $key ) {
						continue;
					}
					$floors[ $key ] = array(
						'label' => sanitize_text_field( wp_unslash( $_POST['floor_label'][ $i ] ) ),
						'image' => esc_url_raw( wp_unslash( $_POST['floor_image'][ $i ] ) ),
					);
				}
			}
			OMD_DB::save_floors( $floors );
			echo '<div class="updated notice"><p>Floors saved.</p></div>';
		}

		$floors = OMD_DB::get_floors();
		?>
		<div class="wrap omd-wrap">
			<h1>Floors & Shortcodes</h1>

			<h2>Shortcode usage</h2>
			<p>Drop this into any page or post to display a floor:</p>
			<ul>
				<?php foreach ( $floors as $key => $f ) : ?>
					<li><code>[office_map floor="<?php echo esc_attr( $key ); ?>"]</code> &mdash; <?php echo esc_html( $f['label'] ); ?></li>
				<?php endforeach; ?>
				<li><code>[office_map]</code> &mdash; shows a floor switcher with all floors.</li>
			</ul>

			<h2>Manage Floors</h2>
			<form method="post" id="omd-floors-form">
				<?php wp_nonce_field( 'omd_save_floors', 'omd_floors_nonce' ); ?>
				<table class="widefat" id="omd-floors-table">
					<thead>
						<tr><th>Key (used in shortcode)</th><th>Label</th><th>Image URL</th><th></th></tr>
					</thead>
					<tbody>
					<?php foreach ( $floors as $key => $f ) : ?>
						<tr>
							<td><input type="text" name="floor_key[]" value="<?php echo esc_attr( $key ); ?>"></td>
							<td><input type="text" name="floor_label[]" value="<?php echo esc_attr( $f['label'] ); ?>"></td>
							<td><input type="text" name="floor_image[]" value="<?php echo esc_attr( $f['image'] ); ?>" style="width:100%"></td>
							<td><button type="button" class="button omd-remove-row">Remove</button></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<button type="button" class="button" id="omd-add-floor-row">Add Floor</button>
				</p>
				<p><em>Tip: use the Media Library to upload your floor plan image, then paste its URL here.</em></p>
				<p><button type="submit" class="button button-primary">Save Floors</button></p>
			</form>
		</div>
		<script>
		document.getElementById('omd-add-floor-row').addEventListener('click', function(){
			var tbody = document.querySelector('#omd-floors-table tbody');
			var row = document.createElement('tr');
			row.innerHTML = '<td><input type="text" name="floor_key[]"></td><td><input type="text" name="floor_label[]"></td><td><input type="text" name="floor_image[]" style="width:100%"></td><td><button type="button" class="button omd-remove-row">Remove</button></td>';
			tbody.appendChild(row);
		});
		document.querySelector('#omd-floors-table').addEventListener('click', function(e){
			if (e.target.classList.contains('omd-remove-row')) {
				e.target.closest('tr').remove();
			}
		});
		</script>
		<?php
	}

	private static function verify_ajax() {
		if ( ! current_user_can( OMD_CAPABILITY ) || ! check_ajax_referer( 'omd_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( 'Permission denied', 403 );
		}
	}

	private static function sanitize_department( $raw ) {
		$slug = sanitize_key( wp_unslash( $raw ) );
		if ( '' === $slug ) {
			return '';
		}

		$departments = OMD_DB::get_departments();
		if ( isset( $departments[ $slug ] ) ) {
			return $slug;
		}

		foreach ( array_keys( $departments ) as $key ) {
			if ( strtolower( $key ) === $slug ) {
				return $key;
			}
		}

		return '';
	}

	private static function sanitize_role( $raw ) {
		$role = sanitize_text_field( wp_unslash( $raw ) );
		return in_array( $role, self::role_options(), true ) ? $role : '';
	}

	private static function parse_department_from_request() {
		if ( ! isset( $_POST['department'] ) ) {
			return '';
		}

		$raw = wp_unslash( $_POST['department'] );
		if ( is_array( $raw ) ) {
			$items = $raw;
		} else {
			$items = explode( ',', (string) $raw );
		}

		$slugs = array();
		foreach ( $items as $item ) {
			$item = is_string( $item ) ? trim( $item ) : '';
			if ( '' === $item ) {
				continue;
			}
			$slug = self::sanitize_department( $item );
			if ( '' === $slug ) {
				wp_send_json_error( 'One or more departments are not configured. Save them under Office Map → Departments, then reload the Seat Editor page.' );
			}
			$slugs[] = $slug;
		}

		return implode( ',', array_unique( $slugs ) );
	}

	public static function ajax_add_seat() {
		self::verify_ajax();

		$requested_type = isset( $_POST['seat_type'] ) ? sanitize_key( $_POST['seat_type'] ) : 'cubicle';
		if ( in_array( $requested_type, self::locked_types(), true ) ) {
			wp_send_json_error( 'This type is locked. No new bathrooms, elevators, vestibules, or stairwells can be added.' );
		}

		$is_person = in_array( $requested_type, self::person_seat_types(), true );

		$id = OMD_DB::insert_seat(
			array(
				'floor'          => sanitize_key( $_POST['floor'] ),
				'seat_label'     => sanitize_text_field( wp_unslash( $_POST['seat_label'] ) ),
				'seat_type'      => in_array( $_POST['seat_type'], array( 'office', 'cubicle', 'meeting', 'bathroom', 'printer', 'break_room', 'stairwell', 'elevator', 'vestibule', 'lounge' ), true ) ? $_POST['seat_type'] : 'cubicle',
				'pos_x'          => floatval( $_POST['pos_x'] ),
				'pos_y'          => floatval( $_POST['pos_y'] ),
				'occupant_name'  => sanitize_text_field( wp_unslash( $_POST['occupant_name'] ) ),
				'occupant_title' => $is_person ? self::sanitize_role( isset( $_POST['occupant_title'] ) ? $_POST['occupant_title'] : '' ) : '',
				'department'     => $is_person ? self::parse_department_from_request() : '',
			)
		);

		$seat = OMD_DB::get_seat( $id );
		wp_send_json_success( $seat );
	}

	public static function ajax_update_seat() {
		self::verify_ajax();

		$id      = intval( $_POST['id'] );
		$current = OMD_DB::get_seat( $id );

		if ( ! $current ) {
			wp_send_json_error( 'Seat not found.' );
		}
		if ( in_array( $current->seat_type, self::locked_types(), true ) ) {
			wp_send_json_error( 'This seat is locked and cannot be edited.' );
		}
		$requested_type = isset( $_POST['seat_type'] ) ? sanitize_key( $_POST['seat_type'] ) : $current->seat_type;
		if ( in_array( $requested_type, self::locked_types(), true ) ) {
			wp_send_json_error( 'That type is locked and cannot be assigned to a seat.' );
		}

		$is_person = in_array( $requested_type, self::person_seat_types(), true );

		OMD_DB::update_seat(
			$id,
			array(
				'seat_label'     => sanitize_text_field( wp_unslash( $_POST['seat_label'] ) ),
				'seat_type'      => in_array( $_POST['seat_type'], array( 'office', 'cubicle', 'meeting', 'bathroom', 'printer', 'break_room', 'stairwell', 'elevator', 'vestibule', 'lounge' ), true ) ? $_POST['seat_type'] : 'cubicle',
				'occupant_name'  => sanitize_text_field( wp_unslash( $_POST['occupant_name'] ) ),
				'occupant_title' => $is_person ? self::sanitize_role( isset( $_POST['occupant_title'] ) ? $_POST['occupant_title'] : '' ) : '',
				'department'     => $is_person ? self::parse_department_from_request() : '',
			)
		);

		$seat = OMD_DB::get_seat( $id );
		wp_send_json_success( $seat );
	}

	public static function ajax_bulk_assign_departments() {
		self::verify_ajax();

		if ( empty( $_POST['seat_ids'] ) ) {
			wp_send_json_error( 'Select at least one seat.' );
		}

		$raw_ids = wp_unslash( $_POST['seat_ids'] );
		$ids     = array_filter( array_map( 'intval', explode( ',', (string) $raw_ids ) ) );
		if ( empty( $ids ) ) {
			wp_send_json_error( 'Select at least one seat.' );
		}

		$department = self::parse_department_from_request();
		$updated    = 0;

		foreach ( $ids as $id ) {
			$seat = OMD_DB::get_seat( $id );
			if ( ! $seat || ! in_array( $seat->seat_type, self::person_seat_types(), true ) ) {
				continue;
			}
			OMD_DB::update_seat( $id, array( 'department' => $department ) );
			$updated++;
		}

		if ( 0 === $updated ) {
			wp_send_json_error( 'No eligible seats were updated.' );
		}

		wp_send_json_success( array( 'updated' => $updated ) );
	}

	public static function ajax_move_seat() {
		self::verify_ajax();

		$id      = intval( $_POST['id'] );
		$current = OMD_DB::get_seat( $id );

		if ( ! $current ) {
			wp_send_json_error( 'Seat not found.' );
		}
		if ( in_array( $current->seat_type, self::locked_types(), true ) ) {
			wp_send_json_error( 'This seat is locked and cannot be moved.' );
		}

		OMD_DB::update_seat(
			$id,
			array(
				'pos_x' => floatval( $_POST['pos_x'] ),
				'pos_y' => floatval( $_POST['pos_y'] ),
			)
		);

		wp_send_json_success();
	}

	public static function ajax_delete_seat() {
		self::verify_ajax();

		$id      = intval( $_POST['id'] );
		$current = OMD_DB::get_seat( $id );

		if ( ! $current ) {
			wp_send_json_error( 'Seat not found.' );
		}
		if ( in_array( $current->seat_type, self::locked_types(), true ) ) {
			wp_send_json_error( 'This seat is locked and cannot be deleted.' );
		}

		OMD_DB::delete_seat( $id );
		wp_send_json_success();
	}

	public static function ajax_save_floor_image() {
		self::verify_ajax();
		wp_send_json_success();
	}
}
