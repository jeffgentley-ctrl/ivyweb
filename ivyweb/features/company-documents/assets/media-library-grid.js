/**
 * Injects an ivy_media_category filter dropdown into the Media Library's
 * GRID view toolbar (upload.php default view + the attachment picker
 * modal). The classic list view already has this via restrict_manage_posts;
 * grid view has no equivalent hook, so we extend wp.media's toolbar view.
 *
 * Relies on `ivydocCategories` being localized (see media-library.php).
 */
(function ($) {
    if (typeof wp === 'undefined' || !wp.media || !wp.media.view || !wp.media.view.AttachmentsBrowser) {
        return;
    }
    if (typeof ivydocCategories === 'undefined') {
        return;
    }

    var OriginalCreateToolbar = wp.media.view.AttachmentsBrowser.prototype.createToolbar;

    wp.media.view.AttachmentsBrowser.prototype.createToolbar = function () {
        OriginalCreateToolbar.apply(this, arguments);

        var browser = this;

        var FilterView = wp.media.View.extend({
            tagName: 'div',
            className: 'ivy-category-filter-wrap',
            render: function () {
                var $select = $('<select>', { id: 'ivy-media-category-filter' })
                    .append($('<option>', { value: '', text: 'All Categories' }));

                $.each(ivydocCategories, function (i, term) {
                    $select.append($('<option>', { value: term.slug, text: term.name + ' (' + term.count + ')' }));
                });

                $select.on('change', function () {
                    var val = $(this).val();
                    browser.collection.props.set({
                        ivy_media_category: val || null,
                        ignore: (+new Date())
                    });
                });

                this.$el.html($select);
                return this;
            }
        });

        this.toolbar.set('ivyCategoryFilter', new FilterView().render(), { priority: -75 });
    };
})(jQuery);
