<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OMD_DB {

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'omd_seats';
	}

	public static function create_table() {
		global $wpdb;
		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			floor VARCHAR(50) NOT NULL,
			seat_label VARCHAR(50) NOT NULL,
			seat_type VARCHAR(20) NOT NULL DEFAULT 'cubicle',
			pos_x DECIMAL(6,3) NOT NULL DEFAULT 0,
			pos_y DECIMAL(6,3) NOT NULL DEFAULT 0,
			occupant_name VARCHAR(150) NOT NULL DEFAULT '',
			occupant_title VARCHAR(150) NOT NULL DEFAULT '',
			department VARCHAR(200) NOT NULL DEFAULT '',
			notes TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY floor (floor)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		self::maybe_upgrade_columns();
	}

	/**
	 * dbDelta can miss new columns on existing installs — add department if absent.
	 */
	public static function maybe_upgrade_columns() {
		global $wpdb;
		$table = self::table_name();

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		$column = $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'department'" );
		if ( null === $column ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN department VARCHAR(200) NOT NULL DEFAULT '' AFTER occupant_title" );
		} else {
			$wpdb->query( "ALTER TABLE `{$table}` MODIFY COLUMN department VARCHAR(200) NOT NULL DEFAULT ''" );
		}
	}

	public static function seed_default_departments() {
		if ( function_exists( 'omd_seed_default_departments' ) ) {
			omd_seed_default_departments();
			return;
		}
		update_option( 'omd_departments', omd_default_departments() );
	}

	public static function get_departments() {
		$departments = get_option( 'omd_departments', array() );
		return is_array( $departments ) ? $departments : array();
	}

	public static function save_departments( $departments ) {
		update_option( 'omd_departments', $departments );
	}

	public static function get_department( $slug ) {
		$departments = self::get_departments();
		return isset( $departments[ $slug ] ) ? $departments[ $slug ] : null;
	}

	/**
	 * Clear every seat department assignment (one-time fresh start before bulk assign).
	 *
	 * @return int Number of seats cleared.
	 */
	public static function clear_all_department_assignments() {
		global $wpdb;
		$table = self::table_name();
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE department != ''" );

		if ( $count > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE $table SET department = %s, updated_at = %s WHERE department != %s",
					'',
					current_time( 'mysql' ),
					''
				)
			);
		}

		return $count;
	}

	public static function get_seats( $floor ) {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM $table WHERE floor = %s ORDER BY seat_label ASC", $floor )
		);
	}

	public static function get_all_seats() {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->get_results( "SELECT * FROM $table ORDER BY floor ASC, seat_label ASC" );
	}

	public static function get_seat( $id ) {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
	}

	public static function insert_seat( $data ) {
		global $wpdb;
		$table = self::table_name();
		$now   = current_time( 'mysql' );

		$wpdb->insert(
			$table,
			array(
				'floor'          => $data['floor'],
				'seat_label'     => $data['seat_label'],
				'seat_type'      => isset( $data['seat_type'] ) ? $data['seat_type'] : 'cubicle',
				'pos_x'          => $data['pos_x'],
				'pos_y'          => $data['pos_y'],
				'occupant_name'  => isset( $data['occupant_name'] ) ? $data['occupant_name'] : '',
				'occupant_title' => isset( $data['occupant_title'] ) ? $data['occupant_title'] : '',
				'department'     => isset( $data['department'] ) ? $data['department'] : '',
				'notes'          => isset( $data['notes'] ) ? $data['notes'] : '',
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $wpdb->insert_id;
	}

	public static function update_seat( $id, $data ) {
		global $wpdb;
		$table = self::table_name();
		$data['updated_at'] = current_time( 'mysql' );

		$formats = array();
		foreach ( $data as $key => $val ) {
			$formats[] = in_array( $key, array( 'pos_x', 'pos_y' ), true ) ? '%f' : '%s';
		}

		return $wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) );
	}

	public static function delete_seat( $id ) {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
	}

	public static function get_floors() {
		$floors = get_option( 'omd_floors', array() );
		return is_array( $floors ) ? $floors : array();
	}

	public static function save_floors( $floors ) {
		update_option( 'omd_floors', $floors );
	}
}
