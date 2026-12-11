<?php
/**
 * Plugin Name: Ivy DB Compare
 * Description: Compare the structure and data of two MySQL/MariaDB databases. Add the shortcode [ivy_db_compare] to any page. Read-only; passwords are never saved.
 * Version:     1.3.1
 * Author:      Ivy Computer Inc.
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IVYDBC_VERSION', '1.3.1' );
require_once __DIR__ . '/includes/class-ivydbc-comparer.php';

/**
 * Who can use the tool. Default: any logged-in user ("read").
 * To limit it, e.g. to editors and admins, add to a small custom plugin:
 *   add_filter( 'ivydbc_capability', fn() => 'edit_pages' );
 */
function ivydbc_capability() {
	return apply_filters( 'ivydbc_capability', 'read' );
}

/**
 * Tables the TrashFlow program fills in itself. They always match, so they
 * are never compared or copied. Change the list with the 'ivydbc_program_tables' filter.
 */
function ivydbc_program_tables() {
	return apply_filters( 'ivydbc_program_tables', array(
		'ACH_Banks',
		'CreateCommands',
		'Event_types',
		'Service_types',
		'Reg_bill_code_codes',
		'Rcode_descriptions',
		'Customer_comment_ratings',
		'Company_truck_types',
	) );
}

/**
 * The table that decides whether A and B are copies of the same database.
 * If its rows match up to a point, they are; if none match, they are separate
 * databases and no script is offered. Change with the 'ivydbc_anchor_table' filter.
 */
/**
 * Tables whose differences don't matter. Never compared or copied.
 * Change with the 'ivydbc_ignored_tables' filter.
 */
function ivydbc_ignored_tables() {
	return apply_filters( 'ivydbc_ignored_tables', array(
		'Bulkmail_batches',
		'Bulkmail_exceptions',
		'Nag_error_log',
		'SpecSettings',
		'Tilebar_display',
		'Workorder_priority',
	) );
}

function ivydbc_anchor_table() {
	return apply_filters( 'ivydbc_anchor_table', 'Customers' );
}

function ivydbc_can_use() {
	return is_user_logged_in() && current_user_can( ivydbc_capability() );
}

/**
 * Shortcode: put [ivy_db_compare] on any page.
 */
add_shortcode( 'ivy_db_compare', function () {
	if ( ! is_user_logged_in() ) {
		return '<div class="ivydbc"><p class="ivydbc-msg">Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to use DB Compare.</p></div>';
	}
	if ( ! ivydbc_can_use() ) {
		return '<div class="ivydbc"><p class="ivydbc-msg">You do not have permission to use DB Compare.</p></div>';
	}

	$url = plugin_dir_url( __FILE__ ) . 'assets/';
	wp_enqueue_style( 'ivydbc', $url . 'ivydbc.css', array(), IVYDBC_VERSION );
	wp_enqueue_script( 'ivydbc', $url . 'ivydbc.js', array(), IVYDBC_VERSION, true );
	wp_localize_script( 'ivydbc', 'IVYDBC', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'ivydbc' ),
		'skip'    => array_values( ivydbc_program_tables() ),
		'anchor'  => ivydbc_anchor_table(),
		'ignore'  => array_values( ivydbc_ignored_tables() ),
	) );

	$fields = array(
		'host'     => array( 'Host', 'text', '' ),
		'port'     => array( 'Port', 'number', '3306' ),
		'user'     => array( 'User', 'text', '' ),
		'password' => array( 'Password', 'password', '' ),
		'database' => array( 'Database', 'text', '' ),
	);
	ob_start();
	?>
	<div class="ivydbc">
		<p class="ivydbc-intro">Compare the structure and data of two MySQL/MariaDB databases. Nothing in either database is changed: missing rows are written to a SQL script you review and run yourself. Passwords are never saved.</p>

		<form id="ivydbc-form" autocomplete="off">
			<div class="ivydbc-conns">
				<?php foreach ( array( 'a' => 'Database A', 'b' => 'Database B' ) as $side => $title ) : ?>
					<fieldset class="ivydbc-conn">
						<legend><?php echo esc_html( $title ); ?></legend>
						<?php foreach ( $fields as $key => $f ) : ?>
							<label>
								<span><?php echo esc_html( $f[0] ); ?></span>
								<input type="<?php echo esc_attr( $f[1] ); ?>"
									name="<?php echo esc_attr( $side . '[' . $key . ']' ); ?>"
									value="<?php echo esc_attr( $f[2] ); ?>"
									<?php echo 'password' === $key ? 'autocomplete="new-password"' : ''; ?>>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
			</div>
			<div class="ivydbc-actions">
				<button type="submit" class="ivydbc-btn ivydbc-btn-primary" id="ivydbc-go">Compare</button>
				<button type="button" class="ivydbc-btn" id="ivydbc-export" disabled>Export report (CSV)</button>
			</div>
		</form>

		<div id="ivydbc-status" class="ivydbc-status" aria-live="polite"></div>
		<progress id="ivydbc-progress" hidden></progress>

		<div id="ivydbc-results" hidden>
			<div id="ivydbc-banner" class="ivydbc-banner" hidden></div>
			<div class="ivydbc-tabs" role="tablist">
				<button type="button" class="ivydbc-tabbtn is-active" data-tab="data" role="tab">Data</button>
				<button type="button" class="ivydbc-tabbtn" data-tab="schema" role="tab" id="ivydbc-schema-tab" hidden>Schema issues</button>
			</div>
			<div class="ivydbc-tab" data-tab="data">
				<div class="ivydbc-toolbar">
					<label>Copy missing rows
						<select id="ivydbc-dir">
							<option value="b2a">from B into A</option>
							<option value="a2b">from A into B</option>
						</select>
					</label>
					<button type="button" class="ivydbc-btn ivydbc-btn-primary" id="ivydbc-sql" disabled>Download SQL script</button>
					<label class="ivydbc-check"><input type="checkbox" id="ivydbc-onlydiff" checked> Show only differences</label>
				</div>
				<p class="ivydbc-hint">Tick the tables to include in the script. Click a table name to see its rows.</p>
				<div class="ivydbc-scroll"><table class="ivydbc-table" id="ivydbc-datatable"></table></div>
				<div id="ivydbc-rows"></div>
			</div>
			<div class="ivydbc-tab" data-tab="schema" hidden>
				<p class="ivydbc-hint">Only columns both tables have are compared and copied.</p>
				<div class="ivydbc-scroll"><table class="ivydbc-table" id="ivydbc-schema"></table></div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
} );

function ivydbc_cfg( $side ) {
	$raw = isset( $_POST[ $side ] ) && is_array( $_POST[ $side ] ) ? wp_unslash( $_POST[ $side ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return array(
		'host'     => isset( $raw['host'] ) ? trim( sanitize_text_field( $raw['host'] ) ) : '',
		'port'     => isset( $raw['port'] ) ? absint( $raw['port'] ) : 3306,
		'user'     => isset( $raw['user'] ) ? trim( sanitize_text_field( $raw['user'] ) ) : '',
		'password' => isset( $raw['password'] ) ? (string) $raw['password'] : '', // used as-is, never stored
		'database' => isset( $raw['database'] ) ? trim( sanitize_text_field( $raw['database'] ) ) : '',
	);
}

add_action( 'wp_ajax_ivydbc', function () {
	check_ajax_referer( 'ivydbc', 'nonce' );
	if ( ! ivydbc_can_use() ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to use this tool.' ), 403 );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 600 );
	}
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'admin' ); // big tables need more than the default front-end limit
	}
	$step  = isset( $_POST['step'] ) ? sanitize_key( $_POST['step'] ) : '';
	$table = isset( $_POST['table'] ) ? (string) wp_unslash( $_POST['table'] ) : ''; // escaped as an identifier in the comparer

	try {
		$cmp = new IvyDBC_Comparer( ivydbc_cfg( 'a' ), ivydbc_cfg( 'b' ) );
		switch ( $step ) {
			case 'schema':
				$result = $cmp->schema_step();
				break;
			case 'table':
				$result = $cmp->table_step( $table );
				break;
			case 'rows':
				$result = $cmp->rows_step( $table );
				break;
			default:
				throw new Exception( 'Unknown step.' );
		}
		unset( $cmp ); // close connections before responding
		wp_send_json_success( $result );
	} catch ( Throwable $e ) {
		wp_send_json_error( array( 'message' => $e->getMessage() ) );
	}
} );

/**
 * Download the SQL script that copies missing rows. Streamed so large
 * tables don't build up in memory. Nothing is run against either database.
 */
add_action( 'wp_ajax_ivydbc_sql', function () {
	check_ajax_referer( 'ivydbc', 'nonce' );
	if ( ! ivydbc_can_use() ) {
		wp_die( 'You do not have permission to use this tool.', 403 );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 1800 );
	}
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'admin' );
	}
	$dir    = ( isset( $_POST['dir'] ) && 'a2b' === $_POST['dir'] ) ? 'a2b' : 'b2a';
	$tables = isset( $_POST['tables'] ) && is_array( $_POST['tables'] ) ? array_map( 'strval', wp_unslash( $_POST['tables'] ) ) : array(); // phpcs:ignore
	$skip   = array_map( 'strtolower', array_merge( ivydbc_program_tables(), ivydbc_ignored_tables() ) );
	$tables = array_values( array_filter( $tables, function ( $t ) use ( $skip ) {
		return ! in_array( strtolower( $t ), $skip, true );
	} ) );
	$a      = ivydbc_cfg( 'a' );
	$b      = ivydbc_cfg( 'b' );
	$target = 'a2b' === $dir ? $b['database'] : $a['database'];
	$file   = 'copy_into_' . preg_replace( '/[^A-Za-z0-9_-]+/', '_', $target ) . '_' . gmdate( 'Ymd_His' ) . '.sql';

	while ( ob_get_level() ) {
		ob_end_clean();
	}
	nocache_headers();
	header( 'Content-Type: application/sql; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $file . '"' );
	header( 'X-Content-Type-Options: nosniff' );

	$n   = 0;
	$out = function ( $text ) use ( &$n ) {
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- SQL file download
		if ( 0 === ( ++$n % 50 ) ) {
			flush();
		}
	};
	try {
		$cmp = new IvyDBC_Comparer( $a, $b );
		$cmp->write_sql( $tables, $dir, $out );
		unset( $cmp );
	} catch ( Throwable $e ) {
		$out( '-- ERROR: ' . str_replace( "\n", ' ', $e->getMessage() ) . "\n" );
	}
	exit;
} );
