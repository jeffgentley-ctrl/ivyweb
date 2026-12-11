<?php
/**
 * Post Type Switcher — init.php
 *
 * Adds a UI to change a post's type from the classic editor Publish metabox,
 * quick-edit / bulk-edit rows, and the block editor sidebar.
 */
defined( 'ABSPATH' ) || exit;

final class IvyWeb_Post_Type_Switcher {

	/** @var string Asset version for cache-busting */
	private string $asset_version = '202507200015';

	public function __construct() {
		add_action( 'init', [ $this, 'init' ] );
	}

	public function init(): void {
		add_action( 'admin_init', [ $this, 'admin_init' ] );
	}

	public function admin_init(): void {

		// Bail if page not allowed
		if ( ! $this->is_allowed_page() ) {
			return;
		}

		// Add column for quick-edit support across all switchable post types
		foreach ( $this->get_post_types( 'names' ) as $name ) {
			add_filter( "manage_{$name}_posts_columns",       [ $this, 'add_column'    ]        );
			add_action( "manage_{$name}_posts_custom_column", [ $this, 'manage_column' ], 10, 2 );
		}

		// Default the Type column to hidden
		add_filter( 'default_hidden_columns', [ $this, 'default_hidden_columns' ] );

		// Classic editor: Publish metabox + quick/bulk edit
		add_action( 'admin_head',                  [ $this, 'admin_head'        ] );
		add_action( 'post_submitbox_misc_actions', [ $this, 'metabox'           ] );
		add_action( 'quick_edit_custom_box',       [ $this, 'quick_edit'        ] );
		add_action( 'bulk_edit_custom_box',        [ $this, 'quick_edit_bulk'   ] );
		add_action( 'admin_enqueue_scripts',       [ $this, 'quick_edit_script' ] );

		// Block editor sidebar panel
		add_action( 'enqueue_block_editor_assets', [ $this, 'block_editor_assets' ] );

		// AJAX handler (block editor type change)
		add_action( 'wp_ajax_post_type_switcher', [ $this, 'handle_ajax' ] );

		// Override type on save
		add_filter( 'wp_insert_attachment_data', [ $this, 'override_type' ], 10, 2 );
		add_filter( 'wp_insert_post_data',       [ $this, 'override_type' ], 10, 2 );

		// WPML compatibility
		add_action( 'post_type_after_switch', [ $this, 'wpml_sync_type' ], 10, 3 );
	}

	// ── Classic editor metabox ─────────────────────────────────

	public function metabox(): void {
		$post_types = $this->get_post_types();
		$post_type  = get_post_type();
		$cpt_object = get_post_type_object( $post_type );

		if ( ! $cpt_object instanceof WP_Post_Type ) {
			return;
		}

		if ( ! in_array( $cpt_object, $post_types, true ) ) {
			$post_types[ $post_type ] = $cpt_object;
		}
		?>
		<div class="misc-pub-section misc-pub-section-last post-type-switcher">
			<label for="pts_post_type"><?php esc_html_e( 'Post Type:', 'post-type-switcher' ); ?></label>
			<span id="post-type-display"><?php echo esc_html( $cpt_object->labels->singular_name ); ?></span>

			<?php if ( current_user_can( $cpt_object->cap->publish_posts ) ) : ?>
				<a href="#" id="edit-post-type-switcher" class="hide-if-no-js"><?php esc_html_e( 'Edit', 'post-type-switcher' ); ?></a>
				<div id="post-type-select">
					<select name="pts_post_type" id="pts_post_type"><?php
						foreach ( $post_types as $_post_type => $pt ) :
							if ( ! current_user_can( $pt->cap->publish_posts ) ) continue;
							?><option value="<?php echo esc_attr( $pt->name ); ?>" <?php selected( $post_type, $_post_type ); ?>><?php echo esc_html( $pt->labels->singular_name ); ?></option><?php
						endforeach;
					?></select>
					<a href="#" id="save-post-type-switcher" class="hide-if-no-js button"><?php esc_html_e( 'OK', 'post-type-switcher' ); ?></a>
					<a href="#" id="cancel-post-type-switcher" class="hide-if-no-js"><?php esc_html_e( 'Cancel', 'post-type-switcher' ); ?></a>
				</div><?php
				wp_nonce_field( 'post-type-selector', 'pts-nonce-select' );
			endif;
			?>
		</div>
		<?php
	}

	// ── Columns ────────────────────────────────────────────────

	public function add_column( array $columns = [] ): array {
		return array_merge( $columns, [ 'post_type' => esc_html__( 'Type', 'post-type-switcher' ) ] );
	}

	public function default_hidden_columns( array $hidden = [] ): array {
		$hidden[] = 'post_type';
		return $hidden;
	}

	public function manage_column( string $column_name = '', int $post_id = 0 ): void {
		if ( 'post_type' !== $column_name ) return;
		$pt = get_post_type_object( get_post_type( $post_id ) );
		echo '<span data-post-type="' . esc_attr( $pt->name ) . '">' . esc_html( $pt->labels->singular_name ) . '</span>';
	}

	// ── Quick / Bulk edit ──────────────────────────────────────

	public function quick_edit( string $column_name = '' ): void {
		if ( 'post_type' !== $column_name ) return;
		?>
		<div id="pts_quick_edit" class="inline-edit-group wp-clearfix">
			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Post Type', 'post-type-switcher' ); ?></span>
				<?php wp_nonce_field( 'post-type-selector', 'pts-nonce-select' ); $this->select_box(); ?>
			</label>
		</div>
		<?php
	}

	public function quick_edit_bulk( string $column_name = '' ): void {
		if ( 'post_type' !== $column_name ) return;
		?>
		<label id="pts_bulk_edit" class="alignleft">
			<span class="title"><?php esc_html_e( 'Post Type', 'post-type-switcher' ); ?></span>
			<?php wp_nonce_field( 'post-type-selector', 'pts-nonce-select' ); $this->select_box( true ); ?>
		</label>
		<?php
	}

	public function quick_edit_script( string $hook = '' ): void {
		if ( 'edit.php' !== $hook ) return;
		wp_enqueue_script(
			'pts_quickedit',
			IVYWEB_URL . 'features/post-switch/assets/js/quickedit.js',
			[ 'jquery' ],
			$this->asset_version,
			true
		);
	}

	// ── Block editor ───────────────────────────────────────────

	public function block_editor_assets(): void {
		$current_post_type        = get_post_type();
		$current_post_type_object = get_post_type_object( $current_post_type );

		if ( ! current_user_can( $current_post_type_object->cap->publish_posts ) ) return;

		$switchable_types     = $this->get_post_types();
		$available_post_types = [];

		foreach ( $switchable_types as $post_type ) {
			if ( ! current_user_can( $post_type->cap->publish_posts ) ) continue;
			$available_post_types[] = [
				'value' => $post_type->name,
				'label' => $post_type->labels->singular_name,
			];
		}

		if ( empty( $available_post_types ) ) return;

		$change_url = add_query_arg( [
			'action'           => 'post_type_switcher',
			'pts-nonce-select' => wp_create_nonce( 'post-type-selector' ),
			'post_id'          => get_the_ID(),
		], admin_url( 'admin-ajax.php' ) );

		wp_enqueue_script(
			'pts_blockeditor',
			IVYWEB_URL . 'features/post-switch/assets/js/block.js',
			[ 'wp-components', 'wp-edit-post', 'wp-element', 'wp-i18n', 'wp-plugins' ],
			$this->asset_version
		);

		wp_localize_script( 'pts_blockeditor', 'ptsBlockEditor', [
			'availablePostTypes'   => $available_post_types,
			'currentPostType'      => $current_post_type,
			'currentPostTypeLabel' => $current_post_type_object->labels->singular_name,
			'changeUrl'            => $change_url,
		] );
	}

	// ── AJAX handler (block editor) ────────────────────────────

	public function handle_ajax(): void {
		if ( empty( $_GET['pts_post_type'] ) || empty( $_GET['pts-nonce-select'] ) || empty( $_GET['post_id'] ) ) {
			wp_die( esc_html__( 'Missing data.', 'post-type-switcher' ) );
		}

		$post_id          = absint( $_GET['post_id'] );
		$post_type        = sanitize_key( $_GET['pts_post_type'] );
		$post_type_object = get_post_type_object( $post_type );

		if (
			! wp_verify_nonce( $_GET['pts-nonce-select'], 'post-type-selector' )
			|| ! current_user_can( 'edit_post', $post_id )
			|| ! current_user_can( $post_type_object->cap->publish_posts )
		) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this post.', 'post-type-switcher' ) );
		}

		$original_post_type = get_post_type( $post_id );
		$this->set_post_type( $post_id, $post_type );

		do_action( 'post_type_after_switch', $post_type, $original_post_type, $post_id );

		wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) );
		exit;
	}

	// ── Save hook ──────────────────────────────────────────────

	public function override_type( array $data = [], array $postarr = [] ): array {
		if ( empty( $_REQUEST['pts_post_type'] ) || empty( $_REQUEST['pts-nonce-select'] ) ) return $data;
		if ( empty( $postarr['post_ID'] ) ) return $data;

		$post_id          = absint( $postarr['post_ID'] );
		$post_type        = sanitize_key( $_REQUEST['pts_post_type'] );
		$post_type_object = get_post_type_object( $post_type );

		if ( empty( $post_id ) || empty( $post_type ) || empty( $post_type_object ) ) return $data;
		if ( $post_type === $data['post_type'] ) return $data;
		if ( $post_id !== $postarr['ID'] ) return $data;
		if ( ! current_user_can( 'edit_post', $postarr['ID'] ) ) return $data;
		if ( ! current_user_can( $post_type_object->cap->publish_posts ) ) return $data;
		if ( ! wp_verify_nonce( $_REQUEST['pts-nonce-select'], 'post-type-selector' ) ) return $data;
		if ( wp_is_post_autosave( $postarr['ID'] ) ) return $data;
		if ( wp_is_post_revision( $postarr['ID'] ) ) return $data;
		if ( in_array( $postarr['post_type'], [ $post_type, 'revision' ], true ) ) return $data;

		$data['post_type'] = $post_type;
		do_action( 'post_type_after_switch', $post_type, $postarr['post_type'], $postarr['ID'] );

		return $data;
	}

	// ── WPML compatibility ─────────────────────────────────────

	public function wpml_sync_type( string $post_type, string $original_post_type, int $post_id ): void {
		global $wpdb, $sitepress;
		if ( ! is_a( $sitepress, '\SitePress' ) ) return;

		$post_type = sanitize_key( $post_type );
		$trid      = $wpdb->get_var( $wpdb->prepare( "SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_id = %d", $post_id ) );

		$wpdb->update( $wpdb->prefix . 'icl_translations', [ 'element_type' => 'post_' . $post_type ], [ 'trid' => $trid ] );

		$translation_items = $wpdb->get_col( $wpdb->prepare( "SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE trid = %d", $trid ) );
		if ( empty( $translation_items ) ) return;

		foreach ( $translation_items as $_post_id ) {
			$this->set_post_type( (int) $_post_id, $post_type );
		}
	}

	// ── Admin head (inline JS + CSS) ───────────────────────────

	public function admin_head(): void { ?>
		<script type="text/javascript">
		jQuery( document ).ready( function( $ ) {
			$( '.misc-pub-section.curtime.misc-pub-section-last' ).removeClass( 'misc-pub-section-last' );
			$( '#edit-post-type-switcher' ).on( 'click', function(e) {
				$( this ).hide(); $( '#post-type-select' ).slideDown(); e.preventDefault();
			});
			$( '#save-post-type-switcher' ).on( 'click', function(e) {
				$( '#post-type-select' ).slideUp(); $( '#edit-post-type-switcher' ).show();
				$( '#post-type-display' ).text( $( '#pts_post_type :selected' ).text() ); e.preventDefault();
			});
			$( '#cancel-post-type-switcher' ).on( 'click', function(e) {
				$( '#post-type-select' ).slideUp(); $( '#edit-post-type-switcher' ).show(); e.preventDefault();
			});
		});
		</script>
		<style type="text/css">
			#wpbody-content .inline-edit-row .inline-edit-col-right .alignleft + .alignleft { float: right; }
			#post-type-select { line-height: 2.5em; margin-top: 3px; display: none; }
			#post-type-select select#pts_post_type { margin-right: 2px; }
			#post-type-select a#save-post-type-switcher { vertical-align: middle; margin-right: 2px; }
			#post-type-display { font-weight: bold; }
			#post-body .post-type-switcher::before { content: '\f109'; font: 400 20px/1 dashicons; speak: never; display: inline-block; padding: 0 2px 0 0; top: 0; left: -1px; position: relative; vertical-align: top; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; text-decoration: none !important; color: #888; }
			.wp-list-table .column-post_type { width: 10%; }
			.edit-post-post-type { display: flex; align-items: center; flex-direction: row; gap: 8px; justify-content: space-between; margin-top: -8px; width: 100%; }
			.edit-post-post-type span { display: inline-block; flex-shrink: 0; padding: 6px 0; width: 45%; }
			.components-button.edit-post-post-type__toggle { height: auto; text-align: left; white-space: normal; word-break: break-word; }
			.editor-post-type__dialog-fieldset { margin: 8px; min-width: 248px; }
			.editor-post-type__dialog-fieldset .editor-post-type__dialog-legend { line-height: 1.2; margin-top: 0; margin-bottom: 16px; color: rgb(30,30,30); font-size: 13px; font-weight: 600; display: block; }
			.editor-post-type__dialog-fieldset .editor-post-type__choice { margin: 8px; display: block; }
			.editor-post-type__dialog-fieldset .editor-post-type__choice:last-child { margin-bottom: 0; }
			.editor-post-type__dialog-fieldset .editor-post-type__dialog-radio[type=radio] { display: inline-block; }
			.editor-post-type__dialog-fieldset .editor-post-type__dialog-label { margin: -3px 0 0 8px; display: inline-block; }
		</style>
		<?php
	}

	// ── Helpers ────────────────────────────────────────────────

	public function select_box( bool $bulk = false ): void {
		$post_types = $this->get_post_types();
		$post_type  = get_post_type();
		?>
		<select name="pts_post_type" id="pts_post_type">
			<?php if ( $bulk ) : ?>
				<option value="-1"><?php esc_html_e( '&mdash; No Change &mdash;', 'post-type-switcher' ); ?></option>
			<?php endif; ?>
			<?php foreach ( $post_types as $_post_type => $pt ) :
				if ( ! current_user_can( $pt->cap->publish_posts ) ) continue;
				$selected = $bulk ? '' : selected( $post_type, $_post_type, false );
				?><option value="<?php echo esc_attr( $pt->name ); ?>" <?php echo $selected; ?>><?php echo esc_html( $pt->labels->singular_name ); ?></option><?php
			endforeach; ?>
		</select>
		<?php
	}

	private static function is_allowed_page(): bool {
		$doing_allowed_ajax = wp_doing_ajax()
			&& ! empty( $_REQUEST['action'] )
			&& in_array( $_REQUEST['action'], [ 'inline-save', 'post_type_switcher' ], true );

		if ( ! is_blog_admin() && ! $doing_allowed_ajax ) {
			return false;
		}

		$pages = apply_filters( 'pts_allowed_pages', [ 'post.php', 'edit.php', 'admin-ajax.php' ] );
		return in_array( $GLOBALS['pagenow'], $pages, true );
	}

	private function set_post_type( int $post_id = 0, string $post_type = '' ): int {
		$current  = get_post_type( $post_id );
		$original = get_post_meta( $post_id, 'pts_original_type', true );
		$previous = get_post_meta( $post_id, 'pts_previous_type', true );
		$retval   = set_post_type( $post_id, $post_type );

		if ( ! empty( $retval ) ) {
			if ( empty( $original ) ) {
				add_post_meta( $post_id, 'pts_original_type', $current );
			} elseif ( $post_type === $original ) {
				delete_post_meta( $post_id, 'pts_original_type' );
			}

			if ( $post_type !== $previous ) {
				update_post_meta( $post_id, 'pts_previous_type', $current );
			} else {
				delete_post_meta( $post_id, 'pts_previous_type' );
			}
		}

		return (int) $retval;
	}

	private function get_post_types( string $output = 'objects' ): array {
		$types = get_post_types( apply_filters( 'pts_post_type_filter', [ 'public' => true, 'show_ui' => true ] ), $output );
		unset( $types['attachment'] );
		return (array) apply_filters( 'pts_get_post_types_filter', $types, $output );
	}
}

new IvyWeb_Post_Type_Switcher();
