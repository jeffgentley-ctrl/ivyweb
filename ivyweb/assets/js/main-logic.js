jQuery(document).ready(function($) {

    // --- 1. DYNAMIC CONTENT CARD TOGGLE ---
    $('.show-more-button').each(function() {
        var $button = $(this);
        var targetListSelector = $button.data('target-list');
        var $targetList = $(targetListSelector);
        
        if ($targetList.length > 0) {
            var $hiddenItems = $targetList.find('.hidden-item');
            if ($hiddenItems.length > 0) {
                $button.text('Show More (' + $hiddenItems.length + ' more)');
                $button.data('hidden-count', $hiddenItems.length);
                $button.data('expanded', false);
            } else {
                $button.hide();
            }
        }
    });

    $(document).on('click', '.show-more-button', function(e) {
        e.preventDefault();
        var $button = $(this);
        var $targetList = $($button.data('target-list'));
        if (!$targetList.length) return;

        var $hiddenItems = $targetList.find('.hidden-item');
        var isExpanded = $button.data('expanded') === true;

        if (isExpanded) {
            $hiddenItems.slideUp(300);
            $button.text('Show More (' + $button.data('hidden-count') + ' more)');
            $button.data('expanded', false);
            $('html, body').animate({
                scrollTop: $targetList.closest('.card').offset().top - 50 
            }, 500);
        } else {
            $hiddenItems.slideDown(300);
            $button.text('Show Less');
            $button.data('expanded', true);
        }
    });

// --- 2. CLICK TO COPY LOGIC (SELF-HEALING) ---
$(document).on('mouseenter', 'code, pre', function() {
    // Automatically create the tooltip div if it's not found on the page
    if ($('.ivy-copy-tooltip').length === 0) {
        $('body').append('<div class="ivy-copy-tooltip" style="position:absolute; display:none; background:#333; color:#fff; padding:5px 10px; border-radius:4px; z-index:100000; pointer-events:none; font-size:12px;">Click to Copy</div>');
    }

    const $tooltip = $('.ivy-copy-tooltip');
    const rect = this.getBoundingClientRect();
    
    $tooltip.text('Click to Copy').css({
        display: 'block',
        top: (window.scrollY + rect.top - 35) + 'px',
        left: (window.scrollX + rect.left) + 'px'
    });
}).on('mouseleave', 'code, pre', function() {
    $('.ivy-copy-tooltip').hide();
}).on('click', 'code, pre', async function() {
    const $tooltip = $('.ivy-copy-tooltip');
    const text = $(this).text();
    
    try {
        // Standard Modern Method
        await navigator.clipboard.writeText(text);
        $tooltip.text('Copied!');
    } catch (err) {
        // Fallback for Legacy browsers or restrictive Intranet security
        const textArea = document.createElement("textarea");
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand("copy");
        document.body.removeChild(textArea);
        $tooltip.text('Copied!');
    }
    setTimeout(() => $tooltip.hide(), 1000);
});

    // --- 3. CLUB MODAL LOGIC ---
    // Moved into features/fools/shortcodes/get-involved.php (it duplicated the
    // open handler there). Club/committee modals now use .open like every other modal.

    // --- 4. FORCE DOWNLOAD FOR GALLERY ---
    $('.ivy-download-item a, .logo-download-gallery a').each(function() {
        var href = $(this).attr('href');
        if (href && href.match(/\.(jpg|jpeg|png|gif|svg|zip|pdf|doc|docx|mp4|mov)$/i)) {
            var parts = href.split('/');
            var fileName = parts[parts.length - 1] || 'download';
            $(this).attr('download', fileName);
            $(this).attr('target', '_blank');
        }
    });

    // Sales Goals Archive Toggle
    $(document).on('click', '.qgpdf-archives-button', function(e) {
        e.preventDefault();
        var $list = $('.qgpdf-archives-list');
        if ($list.length > 0) {
            $list.slideToggle();
            $(this).text($(this).text() === 'Show Archived PDFs' ? 'Hide Archived PDFs' : 'Show Archived PDFs');
        }
    });
});

// --- 5. AUTO-REFRESH ---
// Reloads the page every 15 minutes so pages left open (e.g. overnight) stay
// current. The reload is LOCKED — it waits and re-checks every 30 seconds —
// while any of these are true:
//   1. window.ivywebSuppressAutoRefresh is true (manual opt-in for any feature)
//   2. A modal is open. Every modal on the site uses a wrapper whose class
//      contains "modal-overlay" and gets the class "open" while visible.
//   3. A form field has unsaved changes: the user changed it (real input,
//      not a script) and its value still differs from its original value.
//      This holds even after they click away from the field. Submitting or
//      resetting the form, or the field going back to its original value,
//      clears the lock. Search boxes are ignored.
//   4. A text field is focused (typing in progress).
// Add data-ivy-no-lock to a field or container to exclude it from check 3.
(function() {
    var INTERVAL    = 15 * 60 * 1000; // 15 minutes
    var RETRY_CHECK = 30 * 1000;      // re-check this often if a reload was locked

    var TEXT_TYPES = ['text', 'email', 'url', 'tel', 'number', 'password', 'date',
                      'time', 'datetime-local', 'month', 'week', 'color', 'range'];
    var SKIP_TYPES = ['hidden', 'submit', 'button', 'reset', 'image', 'search'];

    // Fields the user has actually interacted with (ignores script-set values)
    var touched = [];
    function markTouched(e) {
        if (!e.isTrusted) return;
        var el = e.target;
        if (!el || !(el.matches('input, textarea, select') || el.isContentEditable)) return;
        if (touched.indexOf(el) === -1) touched.push(el);
    }
    document.addEventListener('input',  markTouched, true);
    document.addEventListener('change', markTouched, true);

    // Submitting or resetting a form clears its fields from the lock
    function clearForm(e) {
        var form = e.target;
        touched = touched.filter(function(el) { return !form.contains(el); });
    }
    document.addEventListener('submit', clearForm, true);
    document.addEventListener('reset',  clearForm, true);

    function isVisible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function isExcluded(el) {
        if (el.closest('[data-ivy-no-lock]')) return true;
        if (el.closest('form[role="search"], .search-form, .searchform')) return true;
        if (el.tagName === 'INPUT') {
            var type = (el.getAttribute('type') || 'text').toLowerCase();
            if (SKIP_TYPES.indexOf(type) !== -1) return true;
        }
        return false;
    }

    function isChanged(el) {
        if (el.isContentEditable) return true; // no original value to compare — touched counts
        var tag = el.tagName;
        if (tag === 'SELECT') {
            var opts = el.options, hasDefault = false, i;
            for (i = 0; i < opts.length; i++) {
                if (opts[i].defaultSelected) hasDefault = true;
                if (opts[i].selected !== opts[i].defaultSelected) {
                    // single selects with no default fall back to the first option
                    if (!hasDefault && !el.multiple) continue;
                    return true;
                }
            }
            if (!hasDefault && !el.multiple) return el.selectedIndex > 0;
            return false;
        }
        if (tag === 'INPUT') {
            var type = (el.getAttribute('type') || 'text').toLowerCase();
            if (type === 'checkbox' || type === 'radio') return el.checked !== el.defaultChecked;
            if (type === 'file') return !!el.value;
        }
        return el.value !== el.defaultValue;
    }

    function hasDirtyField() {
        // drop fields that were removed from the page
        touched = touched.filter(function(el) { return document.body.contains(el); });
        for (var i = 0; i < touched.length; i++) {
            var el = touched[i];
            if (el.disabled || isExcluded(el) || !isVisible(el)) continue;
            if (isChanged(el)) return true;
        }
        return false;
    }

    function hasOpenModal() {
        return !!document.querySelector('[class*="modal-overlay"].open');
    }

    function isTyping() {
        var el = document.activeElement;
        if (!el) return false;
        if (el.tagName === 'TEXTAREA' || el.isContentEditable) return true;
        if (el.tagName === 'INPUT') {
            var type = (el.getAttribute('type') || 'text').toLowerCase();
            return TEXT_TYPES.indexOf(type) !== -1;
        }
        return false;
    }

    function isLocked() {
        return !!window.ivywebSuppressAutoRefresh || hasOpenModal() || hasDirtyField() || isTyping();
    }
    function safeReload() {
        if (isLocked()) {
            setTimeout(safeReload, RETRY_CHECK);
            return;
        }
        location.reload();
    }

    setTimeout(safeReload, INTERVAL);
})();
