<?php
/**
 * Dashboard card color picker — lets admins override each homepage dashboard
 * card's accent color (the stripe across the top of each white card)
 * without editing code. Background colors were retired 2026-11-16 with the
 * old top strip (the bg option is still saved, empty, but no longer used). Overrides are stored in the 'ivyweb_dashboard_colors'
 * (header) and 'ivyweb_dashboard_bg_colors' (background) options and applied
 * by ivy_dashboard_widgets() in dashboard-editor.php, which every card/strip
 * render already reads from.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Ivyweb_Dashboard_Colors {

	const OPTION    = 'ivyweb_dashboard_colors';
	const BG_OPTION = 'ivyweb_dashboard_bg_colors';

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'register_page' ], 21 );
		add_action( 'wp_ajax_ivyweb_save_dashboard_colors', [ __CLASS__, 'ajax_save' ] );
	}

	public static function register_page() {
		add_submenu_page(
			'ivyweb-settings',
			'Card Colors',
			'Card Colors',
			'ivy_admin_access',
			'ivyweb-dashboard-colors',
			[ __CLASS__, 'render_page' ]
		);
	}

	public static function ajax_save() {
		check_ajax_referer( 'ivyweb_dashboard_colors', 'nonce' );
		if ( ! current_user_can( 'ivy_admin_access' ) ) {
			wp_send_json_error( 'Not allowed' );
		}

		$widgets = function_exists( 'ivy_dashboard_widgets' ) ? ivy_dashboard_widgets() : [];

		$colors = isset( $_POST['colors'] ) && is_array( $_POST['colors'] ) ? wp_unslash( $_POST['colors'] ) : [];
		$clean  = [];
		foreach ( $colors as $key => $hex ) {
			$key = sanitize_key( $key );
			if ( ! isset( $widgets[ $key ] ) ) continue;
			$hex = sanitize_hex_color( $hex );
			if ( $hex ) $clean[ $key ] = $hex;
		}
		update_option( self::OPTION, $clean );

		$bg_colors = isset( $_POST['bg_colors'] ) && is_array( $_POST['bg_colors'] ) ? wp_unslash( $_POST['bg_colors'] ) : [];
		$bg_clean  = [];
		foreach ( $bg_colors as $key => $hex ) {
			$key = sanitize_key( $key );
			if ( ! isset( $widgets[ $key ] ) ) continue;
			$hex = sanitize_hex_color( $hex );
			if ( $hex ) $bg_clean[ $key ] = $hex;
		}
		update_option( self::BG_OPTION, $bg_clean );

		wp_send_json_success( [ 'saved' => count( $clean ), 'bg_saved' => count( $bg_clean ) ] );
	}

	public static function render_page() {
		if ( ! current_user_can( 'ivy_admin_access' ) ) return;

		$widgets      = function_exists( 'ivy_dashboard_widgets' ) ? ivy_dashboard_widgets() : [];
		$overrides    = get_option( self::OPTION, [] );
		$bg_overrides = get_option( self::BG_OPTION, [] );
		$nonce        = wp_create_nonce( 'ivyweb_dashboard_colors' );

		// Factory defaults: ask the registry with color overrides temporarily
		// disabled via filter, so Reset always restores the true built-in
		// color/background even after an override has been saved.
		$defaults    = [];
		$bg_defaults = [];
		if ( function_exists( 'ivy_dashboard_widgets' ) ) {
			add_filter( 'option_' . self::OPTION, '__return_empty_array' );
			add_filter( 'option_' . self::BG_OPTION, '__return_empty_array' );
			$builtin_widgets = ivy_dashboard_widgets();
			remove_filter( 'option_' . self::OPTION, '__return_empty_array' );
			remove_filter( 'option_' . self::BG_OPTION, '__return_empty_array' );
			foreach ( $builtin_widgets as $dkey => $dw ) {
				$defaults[ $dkey ]    = $dw['color'] ?? '#cccccc';
				$bg_defaults[ $dkey ] = $dw['bg'] ?? '#ffffff';
			}
		}
		?>
		<div class="wrap">
			<h1>Dashboard Card Colors</h1>
			<p>Every card on the IvyWeb homepage is white with a colored accent stripe across the top — pick that stripe color for each card here. CX Hero and Daily Leaf are featured cards with their own fixed colors, so they aren't listed. Changes take effect immediately after saving.</p>
			<div id="ivydc-status" style="margin:10px 0; font-weight:600;"></div>
			<table class="widefat striped" style="max-width:960px;">
				<thead>
					<tr>
						<th style="width:30%;">Card</th>
						<th>Accent Color</th>
						<th style="width:90px;"></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $widgets as $key => $w ):
					if ( ! empty( $w['featured'] ) ) continue; // fixed colors
					$is_strip      = false;
					$show_bg       = false; // backgrounds retired 2026-11-16 — every card is white now
					$current       = isset( $overrides[ $key ] ) ? $overrides[ $key ] : ( $w['color'] ?? '#cccccc' );
					$current_bg    = isset( $bg_overrides[ $key ] ) ? $bg_overrides[ $key ] : ( $w['bg'] ?? '#ffffff' );
				?>
					<tr data-key="<?php echo esc_attr( $key ); ?>">
						<td><?php echo esc_html( $w['label'] ?? $key ); ?><?php if ( $is_strip ): ?><br><span style="font-size:11px;color:#888;">top strip</span><?php endif; ?></td>
						<td>
							<span class="ivydc-swatch" style="display:inline-block;width:28px;height:28px;border-radius:6px;border:1px solid rgba(0,0,0,.15);vertical-align:middle;background:<?php echo esc_attr( $current ); ?>;"></span>
							<input type="color" class="ivydc-color-input" value="<?php echo esc_attr( $current ); ?>" style="vertical-align:middle;margin-left:8px;">
							<input type="text" class="ivydc-color-text" value="<?php echo esc_attr( $current ); ?>" style="width:90px;margin-left:6px;vertical-align:middle;">
						</td>
						<td><button type="button" class="button ivydc-reset">Reset</button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="button" class="button button-primary" id="ivydc-save">Save Colors</button></p>
		</div>
		<script>
		(function(){
			var defaultsData   = <?php echo wp_json_encode( $defaults ); ?>;
			var bgDefaultsData = <?php echo wp_json_encode( $bg_defaults ); ?>;

			function syncSwatch(row){
				var val = row.querySelector('.ivydc-color-text').value;
				row.querySelector('.ivydc-swatch').style.background = val;
				var bgText = row.querySelector('.ivydc-bg-text');
				if (bgText) {
					row.querySelector('.ivydc-bg-swatch').style.background = bgText.value;
				}
			}

			document.querySelectorAll('.ivydc-color-input').forEach(function(inp){
				inp.addEventListener('input', function(){
					var row = inp.closest('tr');
					row.querySelector('.ivydc-color-text').value = inp.value;
					syncSwatch(row);
				});
			});
			document.querySelectorAll('.ivydc-color-text').forEach(function(txt){
				txt.addEventListener('change', function(){
					var row = txt.closest('tr');
					var v = txt.value.trim();
					if (/^#[0-9a-fA-F]{6}$/.test(v)) {
						row.querySelector('.ivydc-color-input').value = v;
						syncSwatch(row);
					}
				});
			});
			document.querySelectorAll('.ivydc-bg-input').forEach(function(inp){
				inp.addEventListener('input', function(){
					var row = inp.closest('tr');
					row.querySelector('.ivydc-bg-text').value = inp.value;
					syncSwatch(row);
				});
			});
			document.querySelectorAll('.ivydc-bg-text').forEach(function(txt){
				txt.addEventListener('change', function(){
					var row = txt.closest('tr');
					var v = txt.value.trim();
					if (/^#[0-9a-fA-F]{6}$/.test(v)) {
						row.querySelector('.ivydc-bg-input').value = v;
						syncSwatch(row);
					}
				});
			});
			document.querySelectorAll('.ivydc-reset').forEach(function(btn){
				btn.addEventListener('click', function(){
					var row = btn.closest('tr');
					var key = row.getAttribute('data-key');
					var def = defaultsData[key] || '#cccccc';
					row.querySelector('.ivydc-color-input').value = def;
					row.querySelector('.ivydc-color-text').value = def;
					var bgInput = row.querySelector('.ivydc-bg-input');
					if (bgInput) {
						var bgDef = bgDefaultsData[key] || '#ffffff';
						bgInput.value = bgDef;
						row.querySelector('.ivydc-bg-text').value = bgDef;
					}
					syncSwatch(row);
				});
			});
			document.getElementById('ivydc-save').addEventListener('click', function(){
				var status = document.getElementById('ivydc-status');
				status.textContent = 'Saving…';
				status.style.color = '#333';

				var body = new URLSearchParams();
				body.append('action', 'ivyweb_save_dashboard_colors');
				body.append('nonce', '<?php echo esc_js( $nonce ); ?>');
				document.querySelectorAll('tr[data-key]').forEach(function(row){
					var key = row.getAttribute('data-key');
					var val = row.querySelector('.ivydc-color-text').value.trim();
					body.append('colors[' + key + ']', val);
					var bgText = row.querySelector('.ivydc-bg-text');
					if (bgText) {
						body.append('bg_colors[' + key + ']', bgText.value.trim());
					}
				});

				fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function(r){ return r.json(); })
					.then(function(data){
						if (data.success) {
							status.textContent = 'Saved! Refresh the homepage to see your changes.';
							status.style.color = '#1e5f2b';
						} else {
							status.textContent = 'Save failed: ' + (data.data || 'unknown error');
							status.style.color = '#a00';
						}
					})
					.catch(function(err){
						status.textContent = 'Save failed: ' + err;
						status.style.color = '#a00';
					});
			});
		})();
		</script>
		<?php
	}
}

Ivyweb_Dashboard_Colors::init();