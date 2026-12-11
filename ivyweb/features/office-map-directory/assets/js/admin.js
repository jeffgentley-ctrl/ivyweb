/**
 * Office Map Directory — admin Seat Editor + Bulk Assign behavior.
 *
 * Rewritten to restore lost functionality after the original file went
 * missing during the migration into IvyWeb Complete. Reconstructed from
 * the markup, data attributes, and AJAX endpoints in class-omd-admin.php.
 *
 * Requires jQuery and the localized `OMD` object (ajaxUrl, nonce),
 * both supplied by OMD_Admin::enqueue().
 */
jQuery( function ( $ ) {
	'use strict';

	if ( 'undefined' === typeof OMD ) {
		return;
	}

	var ICON_TYPES   = [ 'bathroom', 'printer', 'break_room', 'stairwell', 'elevator', 'vestibule', 'lounge' ];
	var LOCKED_TYPES = [ 'bathroom', 'elevator', 'vestibule', 'stairwell', 'break_room' ];
	var PERSON_TYPES = [ 'office', 'cubicle' ];

	var FACILITY_LABELS = {
		bathroom:   'Restroom',
		printer:    'Printer',
		break_room: 'Break Room',
		stairwell:  'Stairwell',
		elevator:   'Elevator',
		vestibule:  'Vestibule'
	};

	var GLYPHS = {
		bathroom: 'WC', printer: 'PR', break_room: 'BR',
		stairwell: 'ST', elevator: 'EL', vestibule: 'VB', lounge: 'LG'
	};

	function isLocked( type ) { return LOCKED_TYPES.indexOf( type ) !== -1; }
	function isIcon( type )   { return ICON_TYPES.indexOf( type ) !== -1; }
	function isPerson( type ) { return PERSON_TYPES.indexOf( type ) !== -1; }

	function markerGlyph( seat ) {
		if ( GLYPHS[ seat.seat_type ] ) {
			return GLYPHS[ seat.seat_type ];
		}
		if ( 'meeting' === seat.seat_type ) {
			return seat.seat_label || 'MTG';
		}
		return seat.seat_label || '';
	}

	function markerTitle( seat ) {
		if ( FACILITY_LABELS[ seat.seat_type ] ) {
			return FACILITY_LABELS[ seat.seat_type ] + ( seat.seat_label ? ' — ' + seat.seat_label : '' );
		}
		if ( 'lounge' === seat.seat_type ) {
			return 'Lounge' + ( seat.seat_label ? ' — ' + seat.seat_label : '' );
		}
		if ( 'meeting' === seat.seat_type ) {
			return ( seat.seat_label + ' — ' + ( seat.occupant_name || 'Meeting Room' ) )
				.replace( /^\s*—\s*/, '' )
				.trim();
		}
		return seat.seat_label + ( seat.occupant_name ? ' — ' + seat.occupant_name : ' — Vacant' );
	}

	// -------------------------------------------------------------------
	// Shared AJAX helper
	// -------------------------------------------------------------------
	function ajaxCall( action, data, onSuccess, onError ) {
		var payload = $.extend( { action: action, nonce: OMD.nonce }, data );
		$.post( OMD.ajaxUrl, payload )
			.done( function ( response ) {
				if ( response && response.success ) {
					onSuccess( response.data );
				} else {
					var msg = ( response && response.data ) ? response.data : 'Something went wrong.';
					window.alert( msg );
					if ( onError ) { onError( response ); }
				}
			} )
			.fail( function () {
				window.alert( 'Request failed. Please check your connection and try again.' );
				if ( onError ) { onError(); }
			} );
	}

	// =====================================================================
	// Seat Editor (map canvas)
	// =====================================================================
	var $canvas = $( '#omd-canvas' );

	if ( $canvas.length ) {
		var $mapWrap    = $( '#omd-map-wrap' );
		var $sidePanel  = $( '#omd-side-panel' );
		var $zoomToggle = $( '#omd-zoom-toggle' );
		var floor       = $canvas.data( 'floor' );

		$zoomToggle.on( 'click', function () {
			$mapWrap.toggleClass( 'omd-zoom-mode' );
		} );

		function resetPanel() {
			$sidePanel.html( '<h2>Seat details</h2><p class="omd-hint">Select a marker on the map, or click empty space to add one.</p>' );
		}

		function toggleTypeFields( $form ) {
			var type = $form.find( '[name="seat_type"]' ).val();
			$form.find( '.omd-field-occupant_title, .omd-field-department' ).toggle( isPerson( type ) );
		}

		function setDepartmentCheckboxes( $form, departmentCsv ) {
			var slugs = ( departmentCsv || '' ).split( ',' )
				.map( function ( s ) { return s.trim(); } )
				.filter( Boolean );
			$form.find( 'input[name="department[]"]' ).each( function () {
				$( this ).prop( 'checked', slugs.indexOf( $( this ).val() ) !== -1 );
			} );
		}

		function serializeDepartments( $form ) {
			return $form.find( 'input[name="department[]"]:checked' ).map( function () { return this.value; } ).get();
		}

		function markerToSeatData( $marker ) {
			return {
				id:              $marker.data( 'id' ),
				seat_type:       $marker.attr( 'data-type' ),
				seat_label:      $marker.attr( 'data-label' ) || '',
				occupant_name:   $marker.attr( 'data-name' ) || '',
				occupant_title:  $marker.attr( 'data-title' ) || '',
				department:      $marker.attr( 'data-department' ) || ''
			};
		}

		function applyMarkerState( $marker, seat ) {
			var classes = [ 'omd-marker', 'omd-marker-' + seat.seat_type ];
			if ( ! isIcon( seat.seat_type ) ) {
				classes.push( seat.occupant_name ? 'omd-occupied' : 'omd-vacant' );
			}
			$marker.attr( 'class', classes.join( ' ' ) );
			$marker.attr( 'data-id', seat.id );
			$marker.attr( 'data-label', seat.seat_label || '' );
			$marker.attr( 'data-type', seat.seat_type );
			$marker.attr( 'data-name', seat.occupant_name || '' );
			$marker.attr( 'data-title', seat.occupant_title || '' );
			$marker.attr( 'data-department', seat.department || '' );
			$marker.attr( 'title', markerTitle( seat ) );
			$marker.css( { left: seat.pos_x + '%', top: seat.pos_y + '%' } );
			if ( ! $marker.find( 'span' ).length ) {
				$marker.append( '<span></span>' );
			}
			$marker.find( 'span' ).text( markerGlyph( seat ) );
		}

		function buildMarker( seat ) {
			var $marker = $( '<div></div>' );
			applyMarkerState( $marker, seat );
			return $marker;
		}

		// ---- Open panels ---------------------------------------------------
		function openNewPanel( posX, posY ) {
			var tpl = document.getElementById( 'omd-new-panel-template' );
			if ( ! tpl ) { return; }

			$sidePanel.html( tpl.innerHTML );
			var $form = $sidePanel.find( '#omd-seat-form' );
			$form.find( '[name="pos_x"]' ).val( posX );
			$form.find( '[name="pos_y"]' ).val( posY );

			toggleTypeFields( $form );
			$form.find( '[name="seat_type"]' ).on( 'change', function () { toggleTypeFields( $form ); } );

			$form.on( 'submit', function ( e ) {
				e.preventDefault();
				submitNewSeat( $form );
			} );
		}

		function openEditPanel( $marker ) {
			var seat = markerToSeatData( $marker );
			var tpl  = document.getElementById( 'omd-panel-template' );
			if ( ! tpl ) { return; }

			$sidePanel.html( tpl.innerHTML );
			var $form = $sidePanel.find( '#omd-seat-form' );
			$form.find( '[name="id"]' ).val( seat.id );
			$form.find( '[name="seat_type"]' ).val( seat.seat_type );
			$form.find( '[name="seat_label"]' ).val( seat.seat_label );
			$form.find( '[name="occupant_name"]' ).val( seat.occupant_name );
			$form.find( '[name="occupant_title"]' ).val( seat.occupant_title );
			setDepartmentCheckboxes( $form, seat.department );

			toggleTypeFields( $form );
			$form.find( '[name="seat_type"]' ).on( 'change', function () { toggleTypeFields( $form ); } );

			$form.on( 'submit', function ( e ) {
				e.preventDefault();
				submitUpdateSeat( $form, seat.id, $marker );
			} );

			$sidePanel.find( '#omd-delete-seat' ).on( 'click', function () {
				deleteSeat( seat.id, $marker );
			} );
		}

		// ---- Submit handlers -------------------------------------------------
		function submitNewSeat( $form ) {
			var data = {
				floor:           floor,
				seat_type:       $form.find( '[name="seat_type"]' ).val(),
				seat_label:      $form.find( '[name="seat_label"]' ).val(),
				pos_x:           $form.find( '[name="pos_x"]' ).val(),
				pos_y:           $form.find( '[name="pos_y"]' ).val(),
				occupant_name:   $form.find( '[name="occupant_name"]' ).val(),
				occupant_title:  $form.find( '[name="occupant_title"]' ).val(),
				department:      serializeDepartments( $form )
			};
			ajaxCall( 'omd_add_seat', data, function ( seat ) {
				var $marker = buildMarker( seat );
				$canvas.append( $marker );
				bindMarkerEvents( $marker );
				resetPanel();
			} );
		}

		function submitUpdateSeat( $form, id, $marker ) {
			var data = {
				id:              id,
				seat_type:       $form.find( '[name="seat_type"]' ).val(),
				seat_label:      $form.find( '[name="seat_label"]' ).val(),
				occupant_name:   $form.find( '[name="occupant_name"]' ).val(),
				occupant_title:  $form.find( '[name="occupant_title"]' ).val(),
				department:      serializeDepartments( $form )
			};
			ajaxCall( 'omd_update_seat', data, function ( seat ) {
				applyMarkerState( $marker, seat );
				resetPanel();
			} );
		}

		function deleteSeat( id, $marker ) {
			if ( ! window.confirm( 'Delete this seat? This cannot be undone.' ) ) {
				return;
			}
			ajaxCall( 'omd_delete_seat', { id: id }, function () {
				$marker.remove();
				resetPanel();
			} );
		}

		function moveSeat( id, posX, posY ) {
			ajaxCall( 'omd_move_seat', { id: id, pos_x: posX, pos_y: posY }, function () {
				// saved — nothing further to do, marker is already in place.
			} );
		}

		// ---- Click empty canvas to add a seat ---------------------------------
		$canvas.on( 'click', function ( e ) {
			if ( $( e.target ).closest( '.omd-marker' ).length ) {
				return;
			}
			var offset = $canvas.offset();
			var posX = ( ( e.pageX - offset.left ) / $canvas.outerWidth() ) * 100;
			var posY = ( ( e.pageY - offset.top ) / $canvas.outerHeight() ) * 100;
			posX = Math.max( 0, Math.min( 100, posX ) );
			posY = Math.max( 0, Math.min( 100, posY ) );
			openNewPanel( posX.toFixed( 3 ), posY.toFixed( 3 ) );
		} );

		// ---- Marker click (edit) / drag (move) ---------------------------------
		var DRAG_THRESHOLD = 4;

		function bindMarkerEvents( $marker ) {
			var dragging = false;
			var moved    = false;
			var startX, startY;

			$marker.on( 'mousedown', function ( e ) {
				if ( isLocked( $marker.attr( 'data-type' ) ) ) {
					return;
				}
				e.preventDefault();
				dragging = true;
				moved    = false;
				startX   = e.pageX;
				startY   = e.pageY;

				$( document ).on( 'mousemove.omdMarker', onMouseMove );
				$( document ).on( 'mouseup.omdMarker', onMouseUp );
			} );

			function onMouseMove( e ) {
				if ( ! dragging ) { return; }
				var dx = e.pageX - startX;
				var dy = e.pageY - startY;
				if ( ! moved && Math.sqrt( ( dx * dx ) + ( dy * dy ) ) > DRAG_THRESHOLD ) {
					moved = true;
				}
				if ( ! moved ) { return; }

				var offset = $canvas.offset();
				var posX = ( ( e.pageX - offset.left ) / $canvas.outerWidth() ) * 100;
				var posY = ( ( e.pageY - offset.top ) / $canvas.outerHeight() ) * 100;
				posX = Math.max( 0, Math.min( 100, posX ) );
				posY = Math.max( 0, Math.min( 100, posY ) );
				$marker.css( { left: posX + '%', top: posY + '%' } );
				$marker.data( 'pendingPos', { x: posX, y: posY } );
			}

			function onMouseUp() {
				dragging = false;
				$( document ).off( '.omdMarker' );

				if ( moved ) {
					var pos = $marker.data( 'pendingPos' );
					if ( pos ) {
						moveSeat( $marker.data( 'id' ), pos.x.toFixed( 3 ), pos.y.toFixed( 3 ) );
					}
				} else {
					openEditPanel( $marker );
				}
			}
		}

		$canvas.find( '.omd-marker' ).each( function () {
			bindMarkerEvents( $( this ) );
		} );
	}

	// =====================================================================
	// Bulk Assign Departments screen
	// =====================================================================
	var $bulkWrap = $( '#omd-bulk-assign' );

	if ( $bulkWrap.length ) {
		var $selectAll = $( '#omd-bulk-select-all' );
		var $seatChecks = $bulkWrap.find( '.omd-bulk-seat' );
		var $applyBtn = $( '#omd-bulk-apply' );
		var $status = $( '#omd-bulk-status' );

		$selectAll.on( 'change', function () {
			$seatChecks.prop( 'checked', $selectAll.prop( 'checked' ) );
		} );

		$applyBtn.on( 'click', function () {
			var ids = $seatChecks.filter( ':checked' ).map( function () { return this.value; } ).get();
			if ( ! ids.length ) {
				$status.text( 'Select at least one seat first.' );
				return;
			}

			var departments = $bulkWrap.find( '.omd-bulk-actions input[name="department[]"]:checked' )
				.map( function () { return this.value; } ).get();

			$status.text( 'Saving…' );
			ajaxCall( 'omd_bulk_assign_departments', { seat_ids: ids.join( ',' ), department: departments }, function ( data ) {
				$status.text( 'Updated ' + data.updated + ' seat(s). Reload the page to see the new department column.' );
			}, function () {
				$status.text( '' );
			} );
		} );
	}
} );
