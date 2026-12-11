<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OMD_Frontend {

	public static function init() {
		add_shortcode( 'office_map', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_style( 'omd-frontend', OMD_PLUGIN_URL . 'assets/css/frontend.css', array(), OMD_VERSION );
		wp_register_script( 'omd-frontend', OMD_PLUGIN_URL . 'assets/js/frontend.js', array( 'jquery' ), OMD_VERSION, true );
	}

	public static function get_icon_config() {
		return array(
			'bathroom'   => array( 'label' => 'Bathroom',   'color' => '#1565c0' ),
			'printer'    => array( 'label' => 'Printer',    'color' => '#d62b27' ),
			'break_room' => array( 'label' => 'Break Room', 'color' => '#e0741a' ),
			'stairwell'  => array( 'label' => 'Stairwell',  'color' => '#46525c' ),
			'elevator'   => array( 'label' => 'Elevator',   'color' => '#0a9c8d' ),
			'vestibule'  => array( 'label' => 'Vestibule',  'color' => '#8a5a34' ),
			'lounge'     => array( 'label' => 'Lounge',     'color' => '#c2437a' ),
		);
	}

	public static function break_words( $text ) {
		$words = preg_split( '/\s+/', trim( $text ) );
		return implode( '<br>', array_map( 'esc_html', $words ) );
	}

	public static function parse_department_slugs( $raw ) {
		if ( ! $raw ) {
			return array();
		}
		$slugs = array_map( 'trim', explode( ',', $raw ) );
		return array_values( array_filter( $slugs ) );
	}

	public static function department_labels( $raw ) {
		$labels = array();
		foreach ( self::parse_department_slugs( $raw ) as $slug ) {
			$dept = OMD_DB::get_department( $slug );
			if ( $dept ) {
				$labels[] = $dept['label'];
			}
		}
		return $labels;
	}

	public static function department_colors( $raw ) {
		$colors = array();
		foreach ( self::parse_department_slugs( $raw ) as $slug ) {
			$dept = OMD_DB::get_department( $slug );
			if ( $dept ) {
				$colors[] = $dept['color'];
			}
		}
		return $colors;
	}

	public static function department_search_text( $raw ) {
		return implode( ' ', self::department_labels( $raw ) );
	}

	private static function label_attrs( $department_raw, $occupied ) {
		if ( ! $occupied ) {
			return array( 'class' => 'omd-fe-label', 'style' => '' );
		}

		$colors = self::department_colors( $department_raw );
		if ( empty( $colors ) ) {
			return array( 'class' => 'omd-fe-label', 'style' => '' );
		}

		$class = 'omd-fe-label omd-fe-has-dept';
		if ( count( $colors ) > 1 ) {
			$class .= ' omd-fe-multi-dept';
		}

		return array(
			'class' => $class,
			'style' => '--dept-color:' . $colors[0] . ';',
		);
	}

	public static function render_legend( $include_search = false ) {
		$icons = self::get_icon_config();
		ob_start();
		?>
		<div class="omd-legend">
			<div class="omd-legend-group">
				<div class="omd-legend-item">
					<span class="omd-legend-icon omd-fe-meeting-icon"><span class="omd-fe-icon-glyph"></span></span>
					Meeting Room
				</div>
				<?php foreach ( $icons as $type => $data ) : ?>
					<div class="omd-legend-item">
						<span class="omd-legend-icon omd-fe-<?php echo esc_attr( $type ); ?>"><span class="omd-fe-icon-glyph"></span></span>
						<?php echo esc_html( $data['label'] ); ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $include_search ) : ?>
				<div class="omd-fe-search">
					<label class="omd-fe-search-label" for="omd-fe-search">Search</label>
					<input type="search" id="omd-fe-search" class="omd-fe-search-input" placeholder="Name or department…" autocomplete="off">
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function render_person_label( $seat, $type ) {
		$occupied    = (bool) $seat->occupant_name;
		$dept_raw    = isset( $seat->department ) ? $seat->department : '';
		$label       = self::label_attrs( $dept_raw, $occupied );
		$dept_labels = self::department_labels( $dept_raw );
		$dept_colors = self::department_colors( $dept_raw );
		?>
		<div class="<?php echo esc_attr( $label['class'] ); ?>"<?php echo $label['style'] ? ' style="' . esc_attr( $label['style'] ) . '"' : ''; ?>>
			<?php if ( count( $dept_colors ) > 1 ) : ?>
				<div class="omd-fe-dept-stripes" aria-hidden="true">
					<?php foreach ( $dept_colors as $color ) : ?>
						<span style="background:<?php echo esc_attr( $color ); ?>;"></span>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( $occupied ) : ?>
				<span class="omd-fe-name"><?php echo esc_html( $seat->occupant_name ); ?></span>
				<?php if ( ! empty( $dept_labels ) ) : ?>
					<span class="omd-fe-dept"><?php echo esc_html( implode( ' · ', $dept_labels ) ); ?></span>
				<?php endif; ?>
				<?php if ( $seat->occupant_title ) : ?>
					<span class="omd-fe-title"><?php echo esc_html( $seat->occupant_title ); ?></span>
				<?php endif; ?>
			<?php else : ?>
				<span class="omd-fe-name omd-fe-vacant-text">Vacant</span>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function render_shortcode( $atts ) {
		$atts   = shortcode_atts( array( 'floor' => '' ), $atts, 'office_map' );
		$floors = OMD_DB::get_floors();
		$icons  = self::get_icon_config();

		if ( empty( $floors ) ) {
			return '<p>No office floors have been configured yet.</p>';
		}

		wp_enqueue_style( 'omd-frontend' );
		wp_enqueue_script( 'omd-frontend' );

		$floor_keys = array_keys( $floors );
		$selected   = $atts['floor'] && isset( $floors[ $atts['floor'] ] ) ? $atts['floor'] : $floor_keys[0];

		wp_localize_script(
			'omd-frontend',
			'OMDMap',
			array(
				'storageKey'    => 'omd_selected_floor',
				'defaultFloor'  => $selected,
				'floorKeys'     => $floor_keys,
				'persistFloor'  => ( '' === $atts['floor'] && count( $floors ) > 1 ),
			)
		);

		ob_start();
		?>
		<div class="omd-frontend-wrap" data-default-floor="<?php echo esc_attr( $selected ); ?>">
			<div class="omd-fe-toolbar">
				<?php if ( '' === $atts['floor'] && count( $floors ) > 1 ) : ?>
					<div class="omd-fe-tabs">
						<?php foreach ( $floors as $key => $f ) : ?>
							<button type="button" class="omd-fe-tab-btn<?php echo $key === $selected ? ' active' : ''; ?>" data-floor="<?php echo esc_attr( $key ); ?>">
								<?php echo esc_html( $f['label'] ); ?>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<?php echo self::render_legend( true ); ?>

			<?php foreach ( $floors as $key => $f ) :
				if ( '' !== $atts['floor'] && $key !== $selected ) {
					continue;
				}
				$seats = OMD_DB::get_seats( $key );
				?>
				<div class="omd-fe-floor" data-floor="<?php echo esc_attr( $key ); ?>" style="<?php echo $key === $selected ? '' : 'display:none;'; ?>">
					<div class="omd-fe-canvas" style="background-image:url('<?php echo esc_url( $f['image'] ); ?>');">
						<?php foreach ( $seats as $seat ) :
							$type       = $seat->seat_type;
							$dept_raw   = isset( $seat->department ) ? $seat->department : '';
							$dept_text  = self::department_search_text( $dept_raw );

							if ( isset( $icons[ $type ] ) ) {
								$type_label = $icons[ $type ]['label'];
								$search     = strtolower( $type_label . ' ' . $seat->seat_label . ' ' . $seat->notes );
								$is_printer = ( 'printer' === $type );
								?>
								<div class="omd-fe-marker omd-fe-facility omd-fe-<?php echo esc_attr( $type ); ?><?php echo $is_printer ? ' omd-fe-facility-printer' : ''; ?>" style="left:<?php echo esc_attr( $seat->pos_x ); ?>%; top:<?php echo esc_attr( $seat->pos_y ); ?>%;" data-search="<?php echo esc_attr( $search ); ?>" aria-label="<?php echo esc_attr( $is_printer && $seat->seat_label ? $seat->seat_label : $type_label ); ?>">
									<span class="omd-fe-facility-icon"><span class="omd-fe-icon-glyph" aria-hidden="true"></span></span>
									<?php if ( $is_printer && $seat->seat_label ) : ?>
										<span class="omd-fe-printer-name"><?php echo esc_html( $seat->seat_label ); ?></span>
									<?php endif; ?>
								</div>
								<?php
								continue;
							}

							if ( 'meeting' === $type ) {
								$search = strtolower( $seat->seat_label . ' ' . $seat->occupant_name . ' meeting room ' . $seat->notes );
								?>
								<div class="omd-fe-marker omd-fe-meeting" style="left:<?php echo esc_attr( $seat->pos_x ); ?>%; top:<?php echo esc_attr( $seat->pos_y ); ?>%;" data-search="<?php echo esc_attr( $search ); ?>">
									<div class="omd-fe-meeting-stack">
										<span class="omd-fe-meeting-icon" aria-hidden="true"><span class="omd-fe-icon-glyph"></span></span>
										<div class="omd-fe-label omd-fe-label-meeting">
											<?php if ( $seat->seat_label ) : ?><span class="omd-fe-number"><?php echo esc_html( $seat->seat_label ); ?></span><?php endif; ?>
											<span class="omd-fe-name"><?php echo esc_html( $seat->occupant_name ?: 'Meeting Room' ); ?></span>
										</div>
									</div>
								</div>
								<?php
								continue;
							}

							$occupied = (bool) $seat->occupant_name;
							$search   = strtolower( $seat->seat_label . ' ' . $seat->occupant_name . ' ' . $seat->occupant_title . ' ' . $dept_text . ' ' . $seat->notes );
							$aria     = $occupied
								? trim( $seat->occupant_name . ( $dept_text ? ', ' . $dept_text : '' ) . ( $seat->occupant_title ? ', ' . $seat->occupant_title : '' ) )
								: 'Vacant';
							?>
							<div class="omd-fe-marker omd-fe-<?php echo esc_attr( $type ); ?><?php echo $occupied ? ' omd-fe-occupied' : ' omd-fe-vacant'; ?>" style="left:<?php echo esc_attr( $seat->pos_x ); ?>%; top:<?php echo esc_attr( $seat->pos_y ); ?>%;" data-search="<?php echo esc_attr( $search ); ?>" aria-label="<?php echo esc_attr( $aria ); ?>">
								<?php self::render_person_label( $seat, $type ); ?>
								<?php if ( 'office' === $type && $seat->seat_label ) : ?>
									<span class="omd-fe-room-number"><?php echo esc_html( $seat->seat_label ); ?></span>
								<?php endif; ?>
								<?php if ( $seat->notes ) : ?><div class="omd-fe-hovercard omd-fe-notes-hover"><?php echo esc_html( $seat->notes ); ?></div><?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
