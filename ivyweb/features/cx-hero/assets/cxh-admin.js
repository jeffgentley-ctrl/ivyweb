/**
 * CX Hero Settings — emoji picker for each tenet's Reactions.
 *
 * Each .cxh-emoji-field holds a hidden input (space-separated emojis, same
 * format the settings form always saved), a row of chips and a "+ Add"
 * button. One shared picker panel opens under whichever button was clicked.
 * Emojis stay in the order they were picked; click a chip to remove it.
 */
(function () {
    'use strict';

    var DATA = window.CXH_EMOJI || [];
    var panel, search, tabs, grid, counter, activeField = null, activeGroup = 0;

    // ---- field helpers ---------------------------------------------------
    function getList(field) {
        var v = field.querySelector('input[type=hidden]').value.trim();
        return v ? v.split(/\s+/) : [];
    }
    function setList(field, list) {
        field.querySelector('input[type=hidden]').value = list.join(' ');
        renderChips(field);
        updateCounter();
    }
    function maxOf(field) { return parseInt(field.getAttribute('data-max'), 10) || 5; }

    function renderChips(field) {
        var box  = field.querySelector('.cxh-emoji-chips');
        var list = getList(field);
        box.innerHTML = '';
        if (!list.length) {
            var empty = document.createElement('span');
            empty.className = 'cxh-emoji-empty';
            empty.textContent = 'None picked';
            box.appendChild(empty);
        }
        list.forEach(function (e, i) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'cxh-emoji-chip';
            b.title = 'Remove';
            b.setAttribute('aria-label', 'Remove ' + e);
            b.innerHTML = '<span class="cxh-emoji-chip-e"></span><span class="cxh-emoji-chip-x" aria-hidden="true">&times;</span>';
            b.firstChild.textContent = e;
            b.addEventListener('click', function () {
                var l = getList(field);
                l.splice(i, 1);
                setList(field, l);
            });
            box.appendChild(b);
        });
        var add = field.querySelector('.cxh-emoji-add');
        add.disabled = list.length >= maxOf(field);
        add.title = add.disabled ? 'Limit reached — remove one to add another' : '';
    }

    // ---- picker panel ------------------------------------------------------
    function buildPanel() {
        panel = document.createElement('div');
        panel.className = 'cxh-picker';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'Pick an emoji');
        panel.hidden = true;
        panel.innerHTML =
            '<div class="cxh-picker-top">' +
                '<input type="search" class="cxh-picker-search" placeholder="Search emojis…" aria-label="Search emojis">' +
                '<span class="cxh-picker-count"></span>' +
                '<button type="button" class="cxh-picker-close" aria-label="Close">&times;</button>' +
            '</div>' +
            '<div class="cxh-picker-tabs" role="tablist"></div>' +
            '<div class="cxh-picker-grid"></div>';
        document.body.appendChild(panel);

        search  = panel.querySelector('.cxh-picker-search');
        tabs    = panel.querySelector('.cxh-picker-tabs');
        grid    = panel.querySelector('.cxh-picker-grid');
        counter = panel.querySelector('.cxh-picker-count');

        DATA.forEach(function (g, gi) {
            var t = document.createElement('button');
            t.type = 'button';
            t.className = 'cxh-picker-tab';
            t.title = g[0];
            t.setAttribute('role', 'tab');
            t.setAttribute('aria-label', g[0]);
            t.textContent = g[1];
            t.addEventListener('click', function () {
                search.value = '';
                activeGroup = gi;
                renderGrid();
                grid.scrollTop = 0;
            });
            tabs.appendChild(t);
        });

        search.addEventListener('input', renderGrid);
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { // pick the first result
                e.preventDefault();
                var first = grid.querySelector('.cxh-picker-emoji:not(:disabled)');
                if (first) first.click();
            }
        });
        panel.querySelector('.cxh-picker-close').addEventListener('click', close);

        grid.addEventListener('click', function (e) {
            var b = e.target.closest('.cxh-picker-emoji');
            if (!b || b.disabled || !activeField) return;
            var list = getList(activeField);
            if (list.length >= maxOf(activeField)) return;
            list.push(b.getAttribute('data-e'));
            setList(activeField, list);
            renderGrid(); // greys out the one just added
            if (list.length >= maxOf(activeField)) close();
        });

        document.addEventListener('mousedown', function (e) {
            if (panel.hidden) return;
            if (panel.contains(e.target) || e.target.closest('.cxh-emoji-add')) return;
            close();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !panel.hidden) close();
        });
        window.addEventListener('resize', function () { if (!panel.hidden) position(); });
    }

    function renderGrid() {
        var q    = search.value.trim().toLowerCase();
        var have = activeField ? getList(activeField) : [];
        var html = '';
        var items;

        Array.prototype.forEach.call(tabs.children, function (t, i) {
            t.classList.toggle('is-active', !q && i === activeGroup);
            t.setAttribute('aria-selected', !q && i === activeGroup ? 'true' : 'false');
        });

        if (q) {
            var words = q.split(/\s+/);
            items = [];
            DATA.forEach(function (g) {
                g[2].forEach(function (it) {
                    for (var w = 0; w < words.length; w++) if (it[2].indexOf(words[w]) === -1) return;
                    items.push(it);
                });
            });
            // Best matches first: where the closest match to the first search word (e.g. "fire" → 🔥 before ❤️‍🔥).
            items = items.map(function (it, i) {
                    var w = words[0], nm = it[1];
                    var score = nm === w ? 0 : nm.indexOf(w) === 0 ? 1 : (' ' + nm + ' ').indexOf(' ' + w + ' ') !== -1 ? 2 : nm.indexOf(w) !== -1 ? 3 : 4;
                    return [it, score, i];
                })
                .sort(function (x, y) { return (x[1] - y[1]) || (x[2] - y[2]); })
                .map(function (x) { return x[0]; });
            if (!items.length) { grid.innerHTML = '<p class="cxh-picker-none">No emojis match “' + escapeHtml(q) + '”.</p>'; return; }
        } else {
            items = DATA[activeGroup] ? DATA[activeGroup][2] : [];
            html += '<div class="cxh-picker-head">' + escapeHtml(DATA[activeGroup][0]) + '</div>';
        }

        items.forEach(function (it) {
            var used = have.indexOf(it[0]) !== -1;
            var name = it[1];
            html += '<button type="button" class="cxh-picker-emoji" data-e="' + it[0] + '" title="' + escapeHtml(used ? 'Already added' : name) + '"'
                 + (used ? ' disabled' : '') + ' aria-label="' + escapeHtml(name) + '">' + it[0] + '</button>';
        });
        grid.innerHTML = html;
    }

    function updateCounter() {
        if (!panel || !activeField) return;
        counter.textContent = getList(activeField).length + ' / ' + maxOf(activeField);
    }

    function position() {
        var btn = activeField.querySelector('.cxh-emoji-add');
        var r   = btn.getBoundingClientRect();
        var w   = panel.offsetWidth;
        var h   = panel.offsetHeight;
        var left = r.left + window.scrollX;
        if (left + w > window.scrollX + document.documentElement.clientWidth - 8) {
            left = r.right + window.scrollX - w;
        }
        var top = r.bottom + window.scrollY + 6;
        if (r.bottom + h + 6 > window.innerHeight && r.top - h - 6 > 0) {
            top = r.top + window.scrollY - h - 6; // open upward when there's no room below
        }
        panel.style.left = Math.max(8, left) + 'px';
        panel.style.top  = top + 'px';
    }

    function open(field) {
        if (!panel) buildPanel();
        activeField = field;
        search.value = '';
        panel.hidden = false;
        renderGrid();
        updateCounter();
        position();
        search.focus();
    }

    function close() {
        if (!panel || panel.hidden) return;
        panel.hidden = true;
        if (activeField) {
            var add = activeField.querySelector('.cxh-emoji-add');
            if (!add.disabled) add.focus();
        }
        activeField = null;
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // ---- init ------------------------------------------------------------
    document.querySelectorAll('.cxh-emoji-field').forEach(function (field) {
        renderChips(field);
        field.querySelector('.cxh-emoji-add').addEventListener('click', function () {
            if (panel && !panel.hidden && activeField === field) { close(); return; }
            open(field);
        });
    });
})();
