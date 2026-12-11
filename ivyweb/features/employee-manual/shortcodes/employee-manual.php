<?php
/**
 * Shortcode: [ivy_employee_manual]
 * Displays the current employee manual PDF using PDF.js (canvas-rendered,
 * no browser PDF toolbar chrome), with a page-thumbnail sidebar, prev/next
 * paging, in-document text search with match highlighting, clickable link
 * annotations (external URLs + internal cross-references), and a small
 * download icon. Archive browsing is intentionally not shown here — manage
 * old versions from IvyWeb Settings → Employee Manual in wp-admin.
 * Reads from ivman_latest_manual option.
 * Depends on: admin.php (ivman_handle_upload, options)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_employee_manual', function() {
    $curr = get_option( 'ivman_latest_manual' );

    if ( ! $curr ) return '<p>No employee manual currently available.</p>';

    $uid         = 'ivman_' . uniqid();
    $pdf_url     = esc_url( $curr['url'] );
    $view_height = 700;

    ob_start(); ?>
    <div class="ivman-container" id="<?php echo esc_attr( $uid ); ?>" style="max-width:80%;margin:0 auto;">

        <div class="ivman-toolbar" style="display:flex;align-items:center;justify-content:space-between;background:#f5f5f5;padding:8px 12px;border:1px solid #e0e0e0;border-bottom:none;border-radius:var(--ivy-card-radius,12px) var(--ivy-card-radius,12px) 0 0;">
            <div style="display:flex;align-items:center;gap:12px;">
                <button type="button" class="ivman-toggle-sidebar" title="Toggle page thumbnails" style="background:none;border:none;cursor:pointer;color:#555;display:flex;align-items:center;">
                    <span class="dashicons dashicons-menu-alt" style="font-size:18px;width:18px;height:18px;"></span>
                </button>
                <div class="ivman-nav" style="display:flex;align-items:center;gap:10px;">
                    <button type="button" class="ivman-prev" style="background:none;border:none;cursor:pointer;font-size:18px;color:#555;line-height:1;">&#8249;</button>
                    <span style="font-size:13px;color:#555;"><span class="ivman-pagenum">1</span> / <span class="ivman-pagecount">–</span></span>
                    <button type="button" class="ivman-next" style="background:none;border:none;cursor:pointer;font-size:18px;color:#555;line-height:1;">&#8250;</button>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:12px;">
                <button type="button" class="ivman-toggle-search" title="Search manual" style="background:none;border:none;cursor:pointer;color:#555;display:flex;align-items:center;">
                    <span class="dashicons dashicons-search" style="font-size:18px;width:18px;height:18px;"></span>
                </button>
                <a href="<?php echo $pdf_url; ?>" download title="Download manual" class="ivman-download-icon" style="color:#555;text-decoration:none;display:flex;align-items:center;">
                    <span class="dashicons dashicons-download" style="font-size:18px;width:18px;height:18px;"></span>
                </a>
            </div>
        </div>

        <div class="ivman-searchbar" style="display:none;align-items:center;gap:8px;background:#f5f5f5;padding:8px 12px;border-left:1px solid #e0e0e0;border-right:1px solid #e0e0e0;">
            <input type="text" class="ivman-search-input" placeholder="Loading search index…" disabled
                   style="flex:1;font-size:13px;padding:5px 8px;border:1px solid #ccc;border-radius:4px;">
            <span class="ivman-search-count" style="font-size:12px;color:#555;white-space:nowrap;min-width:36px;text-align:center;">0/0</span>
            <button type="button" class="ivman-search-prev" style="background:none;border:none;cursor:pointer;color:#555;font-size:16px;">&#8249;</button>
            <button type="button" class="ivman-search-next" style="background:none;border:none;cursor:pointer;color:#555;font-size:16px;">&#8250;</button>
        </div>

        <div class="ivman-body" style="display:flex;border:1px solid #e0e0e0;border-top:none;border-radius:0 0 var(--ivy-card-radius,12px) var(--ivy-card-radius,12px);box-shadow:0 1px 3px rgba(0,0,0,0.08), 0 8px 20px rgba(0,0,0,0.07);overflow:hidden;">
            <div class="ivman-sidebar" style="flex:0 0 100px;background:#2b2b2b;padding:10px 8px;overflow-y:auto;max-height:<?php echo esc_attr( $view_height ); ?>px;display:flex;flex-direction:column;align-items:center;gap:10px;"></div>
            <div class="ivman-canvas-wrap" style="flex:1;background:#fff;overflow:auto;text-align:center;padding:10px 0;max-height:<?php echo esc_attr( $view_height ); ?>px;">
                <div class="ivman-canvas-inner" style="position:relative;display:inline-block;">
                    <canvas class="ivman-canvas"></canvas>
                </div>
            </div>
        </div>

    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
    (function() {
        var container = document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
        if ( ! container || typeof pdfjsLib === 'undefined' ) return;

        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        var canvas       = container.querySelector( '.ivman-canvas' );
        var canvasInner  = container.querySelector( '.ivman-canvas-inner' );
        var ctx          = canvas.getContext( '2d' );
        var pageNumEl    = container.querySelector( '.ivman-pagenum' );
        var pageCountEl  = container.querySelector( '.ivman-pagecount' );
        var prevBtn      = container.querySelector( '.ivman-prev' );
        var nextBtn      = container.querySelector( '.ivman-next' );
        var canvasWrap   = container.querySelector( '.ivman-canvas-wrap' );
        var sidebar      = container.querySelector( '.ivman-sidebar' );
        var toggleSideBtn = container.querySelector( '.ivman-toggle-sidebar' );

        var searchBar     = container.querySelector( '.ivman-searchbar' );
        var searchInput   = container.querySelector( '.ivman-search-input' );
        var searchCountEl = container.querySelector( '.ivman-search-count' );
        var searchPrevBtn = container.querySelector( '.ivman-search-prev' );
        var searchNextBtn = container.querySelector( '.ivman-search-next' );
        var toggleSearchBtn = container.querySelector( '.ivman-toggle-search' );

        var pdfDoc      = null;
        var pageNum     = 1;
        var thumbs      = [];
        var textCache   = {};
        var matches     = [];
        var matchIndex  = -1;
        var highlightEl = null;
        var linkEls     = [];

        function clearHighlight() {
            if ( highlightEl ) {
                highlightEl.remove();
                highlightEl = null;
            }
        }

        function drawHighlight( match, viewport ) {
            var item        = match.item;
            var tx          = pdfjsLib.Util.transform( viewport.transform, item.transform );
            var fontHeight  = Math.hypot( tx[2], tx[3] );
            var scaleFactor = Math.hypot( viewport.transform[0], viewport.transform[1] );
            var width       = item.width * scaleFactor;
            var left        = tx[4];
            var top         = tx[5] - fontHeight;

            highlightEl = document.createElement( 'div' );
            highlightEl.style.cssText = 'position:absolute;left:' + left + 'px;top:' + top + 'px;width:' + width + 'px;height:' + fontHeight + 'px;background:rgba(255,213,0,0.55);pointer-events:none;';
            canvasInner.appendChild( highlightEl );
        }

        function clearLinks() {
            linkEls.forEach( function( el ) { el.remove(); } );
            linkEls = [];
        }

        function resolveDestPageNum( dest ) {
            var destPromise = ( typeof dest === 'string' ) ? pdfDoc.getDestination( dest ) : Promise.resolve( dest );
            return destPromise.then( function( destArray ) {
                if ( ! destArray || ! destArray[0] ) return null;
                return pdfDoc.getPageIndex( destArray[0] ).then( function( idx ) { return idx + 1; } );
            } );
        }

        function handleNamedAction( action ) {
            if ( ! pdfDoc ) return;
            if ( action === 'NextPage' && pageNum < pdfDoc.numPages ) { pageNum++; renderPage( pageNum ); }
            else if ( action === 'PrevPage' && pageNum > 1 ) { pageNum--; renderPage( pageNum ); }
            else if ( action === 'FirstPage' ) { pageNum = 1; renderPage( pageNum ); }
            else if ( action === 'LastPage' ) { pageNum = pdfDoc.numPages; renderPage( pageNum ); }
        }

        function renderLinks( page, viewport ) {
            clearLinks();
            page.getAnnotations().then( function( annotations ) {
                annotations.forEach( function( annot ) {
                    if ( annot.subtype !== 'Link' || ! annot.rect ) return;

                    var rect   = viewport.convertToViewportRectangle( annot.rect );
                    var left   = Math.min( rect[0], rect[2] );
                    var top    = Math.min( rect[1], rect[3] );
                    var width  = Math.abs( rect[2] - rect[0] );
                    var height = Math.abs( rect[3] - rect[1] );

                    var a = document.createElement( 'a' );
                    a.className = 'ivman-link-annot';
                    a.style.cssText = 'position:absolute;left:' + left + 'px;top:' + top + 'px;width:' + width + 'px;height:' + height + 'px;cursor:pointer;display:block;';

                    var url = annot.url || annot.unsafeUrl;

                    if ( url ) {
                        a.href   = url;
                        a.target = '_blank';
                        a.rel    = 'noopener noreferrer';
                    } else if ( annot.dest ) {
                        a.href = '#';
                        a.addEventListener( 'click', function( e ) {
                            e.preventDefault();
                            resolveDestPageNum( annot.dest ).then( function( destPage ) {
                                if ( destPage ) {
                                    pageNum = destPage;
                                    renderPage( pageNum );
                                }
                            } );
                        } );
                    } else if ( annot.action ) {
                        a.href = '#';
                        a.addEventListener( 'click', function( e ) {
                            e.preventDefault();
                            handleNamedAction( annot.action );
                        } );
                    } else {
                        return;
                    }

                    canvasInner.appendChild( a );
                    linkEls.push( a );
                } );
            } );
        }

        function renderPage( num, highlightMatch ) {
            pdfDoc.getPage( num ).then( function( page ) {
                var wrapWidth = canvasWrap.clientWidth - 20;
                var unscaled  = page.getViewport( { scale: 1 } );
                var scale     = wrapWidth / unscaled.width;
                var viewport  = page.getViewport( { scale: scale } );
                canvas.width  = viewport.width;
                canvas.height = viewport.height;

                page.render( { canvasContext: ctx, viewport: viewport } ).promise.then( function() {
                    pageNumEl.textContent = num;
                    thumbs.forEach( function( t, i ) {
                        t.style.borderColor = ( i + 1 === num ) ? '#4d90fe' : 'transparent';
                    } );
                    clearHighlight();
                    if ( highlightMatch ) {
                        drawHighlight( highlightMatch, viewport );
                    }
                    renderLinks( page, viewport );
                } );
            } );
        }

        function buildThumbnail( num ) {
            pdfDoc.getPage( num ).then( function( page ) {
                var unscaled = page.getViewport( { scale: 1 } );
                var scale    = 80 / unscaled.width;
                var viewport = page.getViewport( { scale: scale } );

                var thumbWrap = document.createElement( 'div' );
                thumbWrap.style.cssText = 'cursor:pointer;border:2px solid transparent;border-radius:2px;overflow:hidden;flex-shrink:0;';

                var tCanvas = document.createElement( 'canvas' );
                tCanvas.width  = viewport.width;
                tCanvas.height = viewport.height;
                var tCtx = tCanvas.getContext( '2d' );
                page.render( { canvasContext: tCtx, viewport: viewport } );

                var label = document.createElement( 'div' );
                label.textContent = num;
                label.style.cssText = 'color:#ccc;font-size:10px;text-align:center;margin-top:2px;';

                thumbWrap.appendChild( tCanvas );
                thumbWrap.appendChild( label );
                thumbWrap.addEventListener( 'click', function() {
                    pageNum = num;
                    renderPage( pageNum );
                } );

                sidebar.appendChild( thumbWrap );
                thumbs[ num - 1 ] = thumbWrap;
            } );
        }

        function buildTextCache( num ) {
            return pdfDoc.getPage( num ).then( function( page ) {
                return page.getTextContent().then( function( content ) {
                    textCache[ num ] = content.items;
                } );
            } );
        }

        function updateSearchCount() {
            searchCountEl.textContent = matches.length ? ( matchIndex + 1 ) + '/' + matches.length : '0/0';
        }

        function jumpToMatch( idx ) {
            if ( idx < 0 || idx >= matches.length ) return;
            matchIndex = idx;
            var m = matches[ idx ];
            pageNum = m.page;
            renderPage( pageNum, m );
            updateSearchCount();
        }

        function runSearch( query ) {
            query = query.toLowerCase().trim();
            matches = [];
            if ( query ) {
                Object.keys( textCache ).map( Number ).sort( function( a, b ) { return a - b; } ).forEach( function( p ) {
                    textCache[ p ].forEach( function( item ) {
                        if ( item.str.toLowerCase().indexOf( query ) !== -1 ) {
                            matches.push( { page: p, item: item } );
                        }
                    } );
                } );
            }
            matchIndex = matches.length ? 0 : -1;
            updateSearchCount();
            if ( matchIndex >= 0 ) jumpToMatch( matchIndex );
        }

        pdfjsLib.getDocument( <?php echo wp_json_encode( $pdf_url ); ?> ).promise.then( function( doc ) {
            pdfDoc = doc;
            pageCountEl.textContent = doc.numPages;
            renderPage( pageNum );

            var textPromises = [];
            for ( var i = 1; i <= doc.numPages; i++ ) {
                buildThumbnail( i );
                textPromises.push( buildTextCache( i ) );
            }
            Promise.all( textPromises ).then( function() {
                searchInput.disabled = false;
                searchInput.placeholder = 'Search manual…';
            } );
        } );

        prevBtn.addEventListener( 'click', function() {
            if ( ! pdfDoc || pageNum <= 1 ) return;
            pageNum--;
            renderPage( pageNum );
        } );

        nextBtn.addEventListener( 'click', function() {
            if ( ! pdfDoc || pageNum >= pdfDoc.numPages ) return;
            pageNum++;
            renderPage( pageNum );
        } );

        toggleSideBtn.addEventListener( 'click', function() {
            sidebar.style.display = ( sidebar.style.display === 'none' ) ? 'flex' : 'none';
        } );

        toggleSearchBtn.addEventListener( 'click', function() {
            var showing = searchBar.style.display === 'flex';
            searchBar.style.display = showing ? 'none' : 'flex';
            if ( ! showing ) searchInput.focus();
        } );

        searchInput.addEventListener( 'keydown', function( e ) {
            if ( e.key === 'Enter' ) {
                e.preventDefault();
                runSearch( searchInput.value );
            }
        } );

        searchPrevBtn.addEventListener( 'click', function() {
            if ( ! matches.length ) return;
            jumpToMatch( ( matchIndex - 1 + matches.length ) % matches.length );
        } );

        searchNextBtn.addEventListener( 'click', function() {
            if ( ! matches.length ) return;
            jumpToMatch( ( matchIndex + 1 ) % matches.length );
        } );
    })();
    </script>
    <?php
    return ob_get_clean();
} );
