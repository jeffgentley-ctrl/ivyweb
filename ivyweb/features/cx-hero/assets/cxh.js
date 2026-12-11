/* Customer Experience Hero — modals, nomination submit, reactions, board filter */
(function () {
    'use strict';
    if (typeof CXH === 'undefined') return;

    function post(action, data) {
        var body = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) {
            Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
        }
        body.append('action', action);
        return fetch(CXH.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); });
    }

    function openModal(el) {
        if (!el) return;
        el.classList.add('open');
        el.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    function closeModal(el) {
        if (!el) return;
        el.classList.remove('open');
        el.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.cxh-overlay.open')) document.body.style.overflow = '';
    }

    // ---- Click delegation -------------------------------------------------
    document.addEventListener('click', function (e) {
        var t = e.target;

        // Any click outside the emoji picker (and its "+ React" button) closes it.
        if (!t.closest('.cxh-picker') && !t.closest('.cxh-react-add')) closePickers();

        var opener = t.closest('[data-cxh-open="nominate"]');
        if (opener) { e.preventDefault(); resetForm(); openModal(document.getElementById('cxh-nominate-modal')); return; }

        var tile = t.closest('.cxh-tile');
        if (tile) { openModal(document.getElementById(tile.dataset.modal)); return; }

        var story = t.closest('[data-cxh-story]');
        if (story) { e.preventDefault(); openModal(document.getElementById(story.dataset.cxhStory)); return; }

        var add = t.closest('.cxh-react-add');
        if (add) { togglePicker(add.closest('.cxh-reactions')); return; }

        if (t.closest('.cxh-modal-close')) { closeModal(t.closest('.cxh-overlay')); return; }
        if (t.classList.contains('cxh-overlay')) { closeModal(t); return; }

        var chip = t.closest('.cxh-chip');
        if (chip) { filterBoard(chip); return; }

        var react = t.closest('.cxh-react-btn');
        if (react) { doReact(react); }
    });

    function closePickers(except) {
        document.querySelectorAll('.cxh-reactions.picker-open').forEach(function (w) {
            if (w === except) return;
            w.classList.remove('picker-open');
            var b = w.querySelector('.cxh-react-add');
            if (b) b.setAttribute('aria-expanded', 'false');
        });
    }
    function togglePicker(wrap) {
        if (!wrap) return;
        closePickers(wrap);
        var open = wrap.classList.toggle('picker-open');
        var b = wrap.querySelector('.cxh-react-add');
        if (b) b.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { closePickers(); document.querySelectorAll('.cxh-overlay.open').forEach(closeModal); }
    });

    // ---- Board filter ------------------------------------------------------
    function filterBoard(chip) {
        var board = chip.closest('.cxh-board');
        var f = chip.dataset.filter;
        board.querySelectorAll('.cxh-chip').forEach(function (c) { c.classList.toggle('is-active', c === chip); });
        board.querySelectorAll('.cxh-tile').forEach(function (tile) {
            tile.hidden = !!f && tile.dataset.tenet !== f;
        });
    }

    // ---- Reactions ---------------------------------------------------------
    var busy = {};
    function doReact(btn) {
        var wrap = btn.closest('.cxh-reactions');
        var id = wrap.dataset.post;
        if (busy[id]) return;
        busy[id] = true;
        post('cxh_react', { nonce: CXH.reactNonce, post_id: id, idx: btn.dataset.idx })
            .then(function (res) {
                if (!res || !res.success) return;
                var counts = res.data.counts || {}, mine = res.data.mine;
                // Update every copy of this hero on the page (card + story popup):
                // rebuild the pills so only emojis with reactions show.
                document.querySelectorAll('.cxh-reactions[data-post="' + id + '"]').forEach(function (w) {
                    var emojis = [];
                    try { emojis = JSON.parse(w.dataset.emojis || '[]'); } catch (err) {}
                    var pills = w.querySelector('.cxh-react-pills');
                    if (!pills) return;
                    pills.innerHTML = '';
                    emojis.forEach(function (emoji, i) {
                        var n = counts[i] || 0;
                        if (!n) return;
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'cxh-react-btn' + (i === mine ? ' is-mine' : '');
                        b.dataset.idx = i;
                        b.setAttribute('aria-label', emoji + ' ' + n);
                        var e1 = document.createElement('span'); e1.className = 'cxh-emoji'; e1.textContent = emoji;
                        var e2 = document.createElement('span'); e2.className = 'cxh-count'; e2.textContent = n;
                        b.appendChild(e1); b.appendChild(e2);
                        pills.appendChild(b);
                    });
                    w.querySelectorAll('.cxh-picker-emoji').forEach(function (p) {
                        p.classList.toggle('is-mine', parseInt(p.dataset.idx, 10) === mine);
                    });
                });
                closePickers();
            })
            .catch(function () {})
            .then(function () { busy[id] = false; });
    }

    // ---- Nomination form ---------------------------------------------------
    function els() {
        var modal = document.getElementById('cxh-nominate-modal');
        if (!modal) return null;
        return {
            modal: modal,
            form: modal.querySelector('#cxh-nominate-form'),
            error: modal.querySelector('.cxh-form-error'),
            success: modal.querySelector('.cxh-form-success'),
            submit: modal.querySelector('#cxh-nominate-form button[type="submit"]')
        };
    }

    function resetForm() {
        var x = els();
        if (!x) return;
        x.form.hidden = false;
        x.success.hidden = true;
        x.error.hidden = true;
        x.submit.disabled = false;
        x.submit.textContent = 'Submit Nomination';
    }

    document.addEventListener('input', function (e) {
        if (!e.target.closest('#cxh-nominate-form')) return;
        var x = els();
        if (x) x.error.hidden = true;
    });

    document.addEventListener('submit', function (e) {
        if (e.target.id !== 'cxh-nominate-form') return;
        e.preventDefault();
        var x = els();
        var form = x.form;

        var missing = Array.prototype.some.call(form.querySelectorAll('[required]'), function (f) {
            return !String(f.value || '').trim();
        });
        if (missing) {
            x.error.textContent = 'Please pick who you are nominating and answer all three questions.';
            x.error.hidden = false;
            return;
        }

        x.error.hidden = true;
        x.submit.disabled = true;
        x.submit.textContent = 'Submitting…';

        var fd = new FormData(form);
        fd.append('nonce', CXH.submitNonce);
        post('cxh_submit', fd)
            .then(function (res) {
                if (res && res.success) {
                    form.reset();
                    form.hidden = true;
                    x.success.hidden = false;
                    setTimeout(function () {
                        closeModal(x.modal);
                        // An empty card has nothing to show until a reload picks the new hero up.
                        if (document.querySelector('.cxh-card-empty, .cxh-board')) window.location.reload();
                    }, 2200);
                } else {
                    x.error.textContent = (res && res.data && res.data.message) || 'Something went wrong — please try again.';
                    x.error.hidden = false;
                    x.submit.disabled = false;
                    x.submit.textContent = 'Submit Nomination';
                }
            })
            .catch(function () {
                x.error.textContent = 'Something went wrong — please try again.';
                x.error.hidden = false;
                x.submit.disabled = false;
                x.submit.textContent = 'Submit Nomination';
            });
    });
})();