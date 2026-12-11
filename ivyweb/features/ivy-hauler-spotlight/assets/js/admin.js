/**
 * Ivy Hauler – Admin JS
 *
 * Handles:
 *   1. Settings page — WYSIWYG form builder (sortable rows, add/remove, auto-key)
 *   1b. Settings page — field-key collision warnings
 *   2. Settings page — rotation order (drag-to-reorder + sort/shuffle)
 *   3. Settings page — live Card Appearance preview
 *   4. Hauler edit screen — WordPress media uploader wired to image fields
 *   5. Hauler edit screen — contacts repeater
 */
jQuery( function ( $ ) {

    /* ══════════════════════════════════════════════════════════════════════
       1. FORM BUILDER  (Settings page)
       ══════════════════════════════════════════════════════════════════════ */

    var $rows = $( '#ivy-field-rows' );

    if ( $rows.length ) {

        // ── Drag-to-reorder ──────────────────────────────────────────────
        $rows.sortable( {
            handle:    '.ivy-drag-handle',
            axis:      'y',
            tolerance: 'pointer',
            update:    function () { reindexRows(); }
        } );

        // ── Add new row ──────────────────────────────────────────────────
        $( '#ivy-add-field' ).on( 'click', function () {
            var idx = $rows.find( '.ivy-field-row' ).length;
            var typeLabels = {
                text: 'Text', email: 'Email', tel: 'Phone', url: 'URL',
                number: 'Number', date: 'Date', image: 'Image'
            };
            var typeOptions = Object.keys( typeLabels ).map( function ( t ) {
                return '<option value="' + t + '">' + typeLabels[ t ] + '</option>';
            } ).join( '' );

            var row = [
                '<tr class="ivy-field-row ivy-row-new">',
                '  <td class="ivy-drag-handle" title="Drag to reorder">&#9776;</td>',
                '  <td>',
                '    <input type="text"',
                '           name="ivy_hauler_fields[' + idx + '][label]"',
                '           class="ivy-label-input regular-text"',
                '           placeholder="e.g. Company Name">',
                '  </td>',
                '  <td>',
                '    <input type="text"',
                '           name="ivy_hauler_fields[' + idx + '][key]"',
                '           class="ivy-key-input regular-text"',
                '           placeholder="e.g. company_name">',
                '    <p class="ivy-key-warning description" style="display:none"></p>',
                '  </td>',
                '  <td>',
                '    <select name="ivy_hauler_fields[' + idx + '][type]">',
                '      ' + typeOptions,
                '    </select>',
                '  </td>',
                '  <td class="ivy-col-center">',
                '    <input type="checkbox" name="ivy_hauler_fields[' + idx + '][required]" value="1">',
                '  </td>',
                '  <td class="ivy-col-center">',
                '    <button type="button" class="button ivy-remove-row" title="Remove field">&#10005;</button>',
                '  </td>',
                '</tr>'
            ].join( '\n' );

            $rows.append( row );
            $rows.find( '.ivy-field-row:last .ivy-label-input' ).focus();
        } );

        // ── Auto-generate key from label ─────────────────────────────────
        // Only runs while the key field has not been manually edited.
        $rows.on( 'input', '.ivy-label-input', function () {
            var $row = $( this ).closest( 'tr' );
            var $key = $row.find( '.ivy-key-input' );
            if ( $key.data( 'user-edited' ) ) return;
            $key.val(
                $( this ).val()
                    .toLowerCase()
                    .replace( /[^a-z0-9]+/g, '_' )
                    .replace( /^_+|_+$/, '' )
            );
        } );

        // Mark key as manually edited once the user types in it
        $rows.on( 'input', '.ivy-key-input', function () {
            $( this ).data( 'user-edited', true );
        } );

        // ── Remove row ───────────────────────────────────────────────────
        $rows.on( 'click', '.ivy-remove-row', function () {
            $( this ).closest( 'tr' ).fadeOut( 150, function () {
                $( this ).remove();
                reindexRows();
                checkKeyCollisions();
            } );
        } );

        // ── Re-index on form submit ───────────────────────────────────────
        // Ensures the PHP side receives a clean 0-based array even after
        // rows are removed or reordered.
        $( '#ivy-settings-form' ).on( 'submit', function () {
            reindexRows();
        } );

        /**
         * Walk every field-builder row and rewrite the [n] index in each
         * input/select name so PHP receives a compact, 0-based array.
         */
        function reindexRows() {
            $rows.find( '.ivy-field-row' ).each( function ( i ) {
                $( this ).find( 'input, select' ).each( function () {
                    var name = $( this ).attr( 'name' );
                    if ( name ) {
                        $( this ).attr( 'name', name.replace( /\[\d+\]/, '[' + i + ']' ) );
                    }
                } );
            } );
        }

        /* ══════════════════════════════════════════════════════════════
           1b. FIELD-KEY COLLISION WARNING
           A custom field whose key matches a built-in key (company_logo,
           location, etc.) or another custom field's key is silently
           excluded on render/save (see class-meta-fields.php). The server
           now auto-renames it on save so nothing is ever lost silently,
           but this warns as you type so it's not a surprise later.
           ══════════════════════════════════════════════════════════════ */
        var hardcodedKeys = ( typeof ivyHaulerAdmin !== 'undefined' && ivyHaulerAdmin.hardcodedKeys )
            ? ivyHaulerAdmin.hardcodedKeys
            : [];

        function checkKeyCollisions() {
            var seen = {};
            hardcodedKeys.forEach( function ( k ) { seen[ k ] = 'hardcoded'; } );

            $rows.find( '.ivy-field-row' ).each( function () {
                var $row  = $( this );
                var $key  = $row.find( '.ivy-key-input' );
                var $warn = $row.find( '.ivy-key-warning' );
                var key   = ( $key.val() || '' ).trim().toLowerCase();

                if ( ! key ) {
                    $warn.hide();
                    return;
                }

                if ( seen[ key ] === 'hardcoded' ) {
                    $warn.text( 'This key is already used by a built-in field — it will be renamed automatically when you save.' ).show();
                } else if ( seen[ key ] === 'custom' ) {
                    $warn.text( 'This key is already used by another field above — it will be renamed automatically when you save.' ).show();
                } else {
                    $warn.hide();
                    seen[ key ] = 'custom';
                }
            } );
        }

        $rows.on( 'input', '.ivy-key-input, .ivy-label-input', checkKeyCollisions );
        $( '#ivy-add-field' ).on( 'click', function () { setTimeout( checkKeyCollisions, 0 ); } );
        checkKeyCollisions(); // initial pass for rows already on the page
    }

    /* ══════════════════════════════════════════════════════════════════════
       2. ROTATION ORDER  (Settings page — hauler order list)
       ══════════════════════════════════════════════════════════════════════ */

    var $rotationRows = $( '#ivy-rotation-rows' );
    if ( $rotationRows.length ) {
        $rotationRows.sortable( {
            handle:    '.ivy-drag-handle',
            axis:      'y',
            tolerance: 'pointer'
            // Hidden inputs carry their own post ID — no re-indexing needed
        } );

        $( '#ivy-rotation-sort-az' ).on( 'click', function () {
            var $items = $rotationRows.find( '.ivy-rotation-row' ).get();
            $items.sort( function ( a, b ) {
                return $( a ).data( 'title' ).toString().localeCompare( $( b ).data( 'title' ).toString() );
            } );
            $.each( $items, function ( i, row ) { $rotationRows.append( row ); } );
        } );

        $( '#ivy-rotation-shuffle' ).on( 'click', function () {
            var $items = $rotationRows.find( '.ivy-rotation-row' ).get();
            for ( var i = $items.length - 1; i > 0; i-- ) {
                var j = Math.floor( Math.random() * ( i + 1 ) );
                var tmp = $items[ i ]; $items[ i ] = $items[ j ]; $items[ j ] = tmp;
            }
            $.each( $items, function ( i, row ) { $rotationRows.append( row ); } );
        } );
    }

    /* ══════════════════════════════════════════════════════════════════════
       3. LIVE CARD APPEARANCE PREVIEW  (Settings page)
       ══════════════════════════════════════════════════════════════════════ */

    var previewEl = document.getElementById( 'ivy-style-preview' );
    if ( previewEl ) {
        var $logoWidth  = $( '#ivy_style_logo_max_width' );
        var $nameSize   = $( '#ivy_style_name_font_size' );
        var $radius     = $( '#ivy_style_radius' );
        var $accent     = $( '#ivy_style_accent' );
        var $cardBg     = $( '#ivy_style_card_bg' );
        var $labelColor = $( '#ivy_style_label_color' );

        function updatePreview() {
            previewEl.style.setProperty( '--ivy-logo-max-width', ( $logoWidth.val() || 120 ) + 'px' );
            previewEl.style.setProperty( '--ivy-name-font-size', ( $nameSize.val()  || 26 )  + 'px' );
            previewEl.style.setProperty( '--ivy-radius',         ( $radius.val()    || 10 )  + 'px' );
            previewEl.style.setProperty( '--ivy-accent',         $accent.val()     || '#2271b1' );
            previewEl.style.setProperty( '--ivy-card-bg',        $cardBg.val()     || '#ffffff' );
            previewEl.style.setProperty( '--ivy-label-color',    $labelColor.val() || '#555555' );
        }

        $logoWidth.add( $nameSize ).add( $radius ).add( $accent ).add( $cardBg ).add( $labelColor )
            .on( 'input change', updatePreview );

        updatePreview();
    }

    /* ══════════════════════════════════════════════════════════════════════
       4. MEDIA UPLOADER  (Hauler edit screen)
       ══════════════════════════════════════════════════════════════════════ */

    // Opens the WP media modal when the Upload button is clicked.
    $( document ).on( 'click', '.ivy-upload-btn', function ( e ) {
        e.preventDefault();

        var $btn     = $( this );
        var $wrapper = $btn.closest( '.ivy-image-field' );
        var $urlInput = $wrapper.find( '.ivy-image-url' );
        var $preview  = $wrapper.find( '.ivy-image-preview' );

        // Create (or reuse) the media frame
        var frame = wp.media( {
            title:    'Select or Upload an Image',
            button:   { text: 'Use this image' },
            multiple: false,
            library:  { type: 'image' }
        } );

        frame.on( 'select', function () {
            var attachment = frame.state().get( 'selection' ).first().toJSON();
            $urlInput.val( attachment.url ).trigger( 'input' );
        } );

        frame.open();
    } );

    // Live-preview when the URL is typed directly
    $( document ).on( 'input', '.ivy-image-url', function () {
        var $wrapper = $( this ).closest( '.ivy-image-field' );
        var $preview = $wrapper.find( '.ivy-image-preview' );
        var url      = $( this ).val().trim();

        if ( url ) {
            $preview.attr( 'src', url ).show();
        } else {
            $preview.hide().attr( 'src', '' );
        }
    } );

    /* ======================================================================
       5. CONTACTS REPEATER  (Hauler edit screen — contacts field)
       Bound directly at DOM-ready — avoids WP admin stopPropagation issues.
       ====================================================================== */

    /**
     * Rewrite hauler_meta[key][N][name|title] indices after add/remove.
     */
    function reindexContacts( $list ) {
        var key = $list.data( 'key' );
        $list.find( '.ivy-contact-row' ).each( function ( i ) {
            $( this ).find( 'input' ).each( function () {
                var field = $( this ).hasClass( 'ivy-contact-name' ) ? 'name' : 'title';
                $( this ).attr( 'name', 'hauler_meta[' + key + '][' + i + '][' + field + ']' );
            } );
        } );
    }

    function removeContactRow( $row, $list ) {
        if ( $list.find( '.ivy-contact-row' ).length <= 1 ) {
            $list.find( 'input' ).val( '' );
            return;
        }
        $row.remove();
        reindexContacts( $list );
    }

    function addContactRow( $list ) {
        var $addBtn = $list.children( '.ivy-add-contact' );
        var $row    = $( '<div class="ivy-contact-row"></div>' );

        $row.append(
            $( '<input type="text" class="ivy-contact-name regular-text">' )
                .attr( 'placeholder', 'Name' )
        );
        $row.append( '<span class="ivy-contact-sep">&mdash;</span>' );
        $row.append(
            $( '<input type="text" class="ivy-contact-title regular-text">' )
                .attr( 'placeholder', 'Title / Role' )
        );

        var $removeBtn = $( '<button type="button" class="button ivy-remove-contact" title="Remove">&#10005;</button>' );
        $removeBtn.on( 'click', function ( e ) {
            e.preventDefault();
            removeContactRow( $row, $list );
        } );
        $row.append( $removeBtn );

        $addBtn.before( $row );
        reindexContacts( $list );
        $row.find( '.ivy-contact-name' ).focus();
    }

    // Wire up each contacts list found on the page at load time
    $( '.ivy-contacts-list' ).each( function () {
        var $list = $( this );

        // Add button — direct binding (no bubbling needed)
        $list.children( '.ivy-add-contact' ).on( 'click', function ( e ) {
            e.preventDefault();
            addContactRow( $list );
        } );

        // Remove buttons already rendered by PHP
        $list.find( '.ivy-remove-contact' ).on( 'click', function ( e ) {
            e.preventDefault();
            removeContactRow( $( this ).closest( '.ivy-contact-row' ), $list );
        } );
    } );

    // Auto-uppercase the state input
    $( document ).on( 'input', '.ivy-state-input', function () {
        var v = $( this ).val();
        $( this ).val( v.replace( /[^a-zA-Z]/g, '' ).toUpperCase().slice( 0, 2 ) );
    } );

} );
