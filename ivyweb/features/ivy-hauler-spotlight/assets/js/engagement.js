/**
 * Ivy Hauler – Engagement JS
 *
 * Fires when a full hauler profile is on screen:
 *   1. Sends an AJAX view-log so it counts toward the leaderboard.
 *   2. Handles the 🔥 reaction button toggle without a page reload.
 */
jQuery( function ( $ ) {

    if ( typeof ivyHauler === 'undefined' || ! ivyHauler.userId ) return;

    /* ── View logging ────────────────────────────────────────────────────
       The full spotlight card carries data-hauler-id. If that element is
       on the page, log the view. The server uses INSERT IGNORE so repeat
       visits don't inflate the count.
    ─────────────────────────────────────────────────────────────────────── */
    var $card   = $( '.hauler-spotlight[data-hauler-id]' );
    var postId  = $card.length ? $card.data( 'hauler-id' ) : 0;

    if ( postId ) {
        $.post( ivyHauler.ajaxUrl, {
            action:  'ivy_log_view',
            nonce:   ivyHauler.nonce,
            post_id: postId
        } )
        .done( function ( res ) {
            if ( ! res.success ) return;

            var d = res.data;

            // Update view count text
            $( '.hauler-view-count' ).text(
                d.views + ( d.views === 1 ? ' employee has' : ' employees have' ) + ' viewed this profile'
            );

            // Update personal progress text
            $( '.hauler-my-views' ).text( d.userViews );
            $( '.hauler-total-haulers' ).text( d.totalHaulers );
        } );
    }

    /* ── Reaction toggle ─────────────────────────────────────────────────
       The button carries data-post-id. Clicking it fires AJAX and updates
       the count + active class in place.
    ─────────────────────────────────────────────────────────────────────── */
    $( document ).on( 'click', '.ivy-react-btn', function () {
        var $btn   = $( this );
        var pid    = $btn.data( 'post-id' );
        var $count = $btn.find( '.ivy-react-count' );

        // Optimistic UI — flip immediately, revert on error
        var wasReacted = $btn.hasClass( 'ivy-reacted' );
        $btn.toggleClass( 'ivy-reacted' ).prop( 'disabled', true );
        $count.text( parseInt( $count.text(), 10 ) + ( wasReacted ? -1 : 1 ) );

        $.post( ivyHauler.ajaxUrl, {
            action:  'ivy_toggle_reaction',
            nonce:   ivyHauler.nonce,
            post_id: pid
        } )
        .done( function ( res ) {
            if ( res.success ) {
                $btn.toggleClass( 'ivy-reacted', res.data.reacted );
                $count.text( res.data.reactionCount );
            } else {
                // Revert on failure
                $btn.toggleClass( 'ivy-reacted', wasReacted );
                $count.text( parseInt( $count.text(), 10 ) + ( wasReacted ? 1 : -1 ) );
            }
        } )
        .fail( function () {
            $btn.toggleClass( 'ivy-reacted', wasReacted );
        } )
        .always( function () {
            $btn.prop( 'disabled', false );
        } );
    } );

} );
