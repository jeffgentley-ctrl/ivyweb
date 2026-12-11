/**
 * Office Map Directory — front-end [office_map] shortcode behavior.
 *
 * Handles floor-tab switching, "remember last floor" persistence
 * (via localStorage, config supplied through the localized OMDMap object),
 * and the legend search box that dims non-matching markers.
 *
 * Rewritten to restore lost functionality after the original file went
 * missing during the migration into IvyWeb Complete. Reconstructed from
 * the markup in class-omd-frontend.php and the selectors in frontend.css.
 */
(function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var wraps = document.querySelectorAll( '.omd-frontend-wrap' );
		if ( ! wraps.length ) {
			return;
		}
		wraps.forEach( initMap );
	} );

	function initMap( wrap ) {
		var floorPanels = wrap.querySelectorAll( '.omd-fe-floor' );
		var tabButtons   = wrap.querySelectorAll( '.omd-fe-tab-btn' );
		var searchInput  = wrap.querySelector( '.omd-fe-search-input' );

		var cfg           = window.OMDMap || {};
		var storageKey    = cfg.storageKey || 'omd_selected_floor';
		var floorKeys     = Array.isArray( cfg.floorKeys ) ? cfg.floorKeys : [];
		var persistFloor  = !! cfg.persistFloor;

		var initialFloor = wrap.getAttribute( 'data-default-floor' ) || ( floorKeys[ 0 ] || '' );

		if ( persistFloor ) {
			try {
				var stored = window.localStorage.getItem( storageKey );
				if ( stored && floorKeys.indexOf( stored ) !== -1 ) {
					initialFloor = stored;
				}
			} catch ( e ) {
				// localStorage unavailable (private browsing, disabled, etc.) — ignore.
			}
		}

		function showFloor( floor ) {
			floorPanels.forEach( function ( panel ) {
				panel.style.display = ( panel.getAttribute( 'data-floor' ) === floor ) ? '' : 'none';
			} );
			tabButtons.forEach( function ( btn ) {
				btn.classList.toggle( 'active', btn.getAttribute( 'data-floor' ) === floor );
			} );
		}

		if ( tabButtons.length ) {
			showFloor( initialFloor );

			tabButtons.forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var floor = btn.getAttribute( 'data-floor' );
					showFloor( floor );
					if ( persistFloor ) {
						try {
							window.localStorage.setItem( storageKey, floor );
						} catch ( e ) {
							// ignore
						}
					}
				} );
			} );
		}

		if ( searchInput ) {
			searchInput.addEventListener( 'input', function () {
				var term    = searchInput.value.trim().toLowerCase();
				var markers = wrap.querySelectorAll( '.omd-fe-marker' );

				markers.forEach( function ( marker ) {
					if ( ! term ) {
						marker.classList.remove( 'omd-fe-dimmed', 'omd-fe-highlight' );
						return;
					}
					var haystack = ( marker.getAttribute( 'data-search' ) || '' ).toLowerCase();
					var match    = haystack.indexOf( term ) !== -1;
					marker.classList.toggle( 'omd-fe-highlight', match );
					marker.classList.toggle( 'omd-fe-dimmed', ! match );
				} );
			} );
		}
	}
})();
