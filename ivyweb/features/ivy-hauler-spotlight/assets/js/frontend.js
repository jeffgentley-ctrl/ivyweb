/**
 * Ivy Hauler – Frontend JS
 *
 * Image lightbox for the customer photo (.ivy-zoomable). Uses a single
 * delegated click listener on document instead of binding per-render, so
 * it works correctly no matter how many spotlight cards render on one page
 * (e.g. [hauler_spotlight] plus the single-hauler auto-injected card) —
 * previously this was an inline <script> re-emitted on every card render,
 * which could double-bind click handlers on the same image.
 */
( function () {
    var lightbox = null;

    function ensureLightbox() {
        if ( lightbox ) return lightbox;

        lightbox = document.createElement( 'div' );
        lightbox.id = 'ivy-lightbox';
        lightbox.className = 'ivy-lightbox ivy-lightbox-modal-overlay';
        lightbox.innerHTML = '<button class="ivy-lightbox-close" aria-label="Close">&times;</button><img src="" alt="">';
        document.body.appendChild( lightbox );

        lightbox.addEventListener( 'click', function ( e ) {
            if ( e.target === lightbox || e.target.classList.contains( 'ivy-lightbox-close' ) ) {
                lightbox.classList.remove( 'open' );
            }
        } );

        document.addEventListener( 'keydown', function ( e ) {
            if ( e.key === 'Escape' ) lightbox.classList.remove( 'open' );
        } );

        return lightbox;
    }

    document.addEventListener( 'click', function ( e ) {
        var img = e.target.closest ? e.target.closest( '.ivy-zoomable' ) : null;
        if ( ! img ) return;

        var box = ensureLightbox();
        box.querySelector( 'img' ).src = img.src;
        box.querySelector( 'img' ).alt = img.alt;
        box.classList.add( 'open' );
    } );
} )();
