/* Trash Flow Quote Builder -- live preview, launcher fill, module helpers, settings logo picker */
(function () {
  'use strict';
  if (typeof TFQB === 'undefined') return;

  /* ---------- Builder: live preview ---------- */
  var form = document.getElementById('tfqb-form');
  var preview = document.getElementById('tfqb-preview');
  var state = document.getElementById('tfqb-preview-state');
  var timer = null;
  var seq = 0;

  // Note under ZIP: the sales tax rate that ZIP found (so a wrong ZIP is easy to spot).
  function showZipNote(tax) {
    var note = document.getElementById('tfqb-zip-note');
    if (!note) return;
    if (!tax || !tax.zip) { note.textContent = ''; note.classList.remove('is-error'); return; }
    note.textContent = tax.found ? 'Sales tax for ' + tax.zip + ': ' + tax.pct : 'No sales tax rate found for ZIP ' + tax.zip;
    note.classList.toggle('is-error', !tax.found);
  }

  function refreshPreview() {
    if (!form || !preview) return;
    var mine = ++seq;
    var fd = new FormData(form);
    fd.delete('_wpnonce');
    fd.delete('_wp_http_referer');
    fd.set('action', 'tfqb_preview');
    fd.set('_ajax_nonce', TFQB.nonce);
    if (state) state.textContent = 'Updating...';
    fetch(TFQB.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (mine !== seq) return; // a newer request is on its way
        if (res && res.success) {
          preview.innerHTML = res.data.html;
          if (state) state.textContent = '';
          showZipNote(res.data.tax);
        } else if (state) {
          state.textContent = 'Preview failed';
        }
      })
      .catch(function () { if (state && mine === seq) state.textContent = 'Preview failed'; });
  }

  if (form) {
    var schedule = function () { clearTimeout(timer); timer = setTimeout(refreshPreview, 250); };
    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
  }

  /* ---------- Builder: customer from the "Quote Customer" desktop launcher ---------- */
  // Launcher opens page#tfqb&cmp1=...&anu1=... (after the # so customer data never reaches the server or its logs).
  function setVal(name, value) {
    var el = form && form.elements[name];
    if (el) el.value = value;
  }

  function applyExport(d) {
    if (!d.cmp1 && !d.anu1) return false;
    var street = [d.ba11, d.ba21].filter(Boolean).join(' ');
    var cityLine = ((d.bct1 || '') + (d.bst1 ? ', ' + d.bst1 : '') + ' ' + (d.bzp1 || '')).trim();
    setVal('business_name', d.cmp1 || '');
    setVal('contact_name', d.cnt1 || '');
    setVal('addr_street', street);
    setVal('addr_city', d.bct1 || '');
    setVal('addr_state', d.bst1 || '');
    setVal('addr_zip', d.bzp1 || '');
    setVal('customer_id', (d.anu1 || '').replace(/\D/g, ''));
    return true;
  }

  if (form && location.hash.indexOf('#tfqb&') === 0) {
    var d = {};
    new URLSearchParams(location.hash.slice(6)).forEach(function (v, k) { d[k.toLowerCase()] = v.trim(); });
    if (applyExport(d)) refreshPreview();
    try { history.replaceState(null, '', location.pathname + location.search); } catch (e) {} // reload won't refill
  }

  /* ---------- Builder: quantity steppers ---------- */
  function setNum(el, v) {
    var min = parseInt(el.min || '0', 10), max = parseInt(el.max || '999', 10);
    el.value = Math.max(min, Math.min(max, v));
    el.dispatchEvent(new Event('input', { bubbles: true }));
  }

  if (form) {
    form.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.tfqb-step') : null;
      if (!b) return;
      var inp = b.parentNode.querySelector('input[type="number"]');
      if (inp) setNum(inp, (parseInt(inp.value, 10) || 0) + parseInt(b.getAttribute('data-step'), 10));
    });
  }

  /* ---------- Builder: linked modules ---------- */
  // Tip Ticket checked -> Scale Houses to 1 (if 0). Unchecked -> back to 0, only if it's still the 1 we added.
  // Teleroute > 0 -> AVS checked. Teleroute back to 0 -> AVS unchecked, only if we checked it.
  // Checking AVS never touches Teleroute.
  function modInput(col, type) {
    return form ? form.querySelector('input[type="' + type + '"][name="modules[' + col + ']"]') : null;
  }
  var tip = modInput('alic_landfill', 'checkbox');
  var scales = modInput('alic_scales', 'number');
  var tr = modInput('alic_tr', 'number');
  var avs = modInput('alic_avs', 'checkbox');
  var linking = false; // true while we change a field ourselves
  var scalesAuto = false;
  var avsAuto = false;

  function linked(fn) { linking = true; try { fn(); } finally { linking = false; } }

  if (tip && scales) {
    tip.addEventListener('change', function () {
      var n = parseInt(scales.value, 10) || 0;
      if (tip.checked && n < 1) {
        linked(function () { setNum(scales, 1); });
        scalesAuto = true;
      } else if (!tip.checked && scalesAuto && n === 1) {
        linked(function () { setNum(scales, 0); });
        scalesAuto = false;
      }
    });
    scales.addEventListener('input', function () { if (!linking) scalesAuto = false; });
  }

  if (tr && avs) {
    tr.addEventListener('input', function () {
      var n = parseInt(tr.value, 10) || 0;
      if (n > 0 && !avs.checked) {
        linked(function () { avs.checked = true; avs.dispatchEvent(new Event('change', { bubbles: true })); });
        avsAuto = true;
      } else if (n === 0 && avsAuto && avs.checked) {
        linked(function () { avs.checked = false; avs.dispatchEvent(new Event('change', { bubbles: true })); });
        avsAuto = false;
      }
    });
    avs.addEventListener('change', function () { if (!linking) avsAuto = false; });
  }

  /* ---------- Builder: Trash Flow / Trash Flow Lite -- one or the other ---------- */
  var tfFull = modInput('alic_base', 'checkbox');
  var tfLite = modInput('alic_billing_sm', 'checkbox');
  if (tfFull && tfLite) {
    tfFull.addEventListener('change', function () { if (tfFull.checked) tfLite.checked = false; });
    tfLite.addEventListener('change', function () { if (tfLite.checked) tfFull.checked = false; });
  }

  /* ---------- Builder: Scale Houses / Scale Interface only with Tip Ticket ---------- */
  var scalesBox = document.getElementById('tfqb-scales');
  var scaleIf = modInput('alic_scale_interfaces', 'number');
  function updateScales() {
    if (!scalesBox) return;
    var n = (scales ? parseInt(scales.value, 10) || 0 : 0) + (scaleIf ? parseInt(scaleIf.value, 10) || 0 : 0);
    scalesBox.hidden = !((tip && tip.checked) || n > 0);
  }
  if (tip) tip.addEventListener('change', function () { setTimeout(updateScales, 0); });

  /* ---------- Builder: free service-contract months (Full Price new sales only) ---------- */
  function updateSupportRow() {
    var row = document.getElementById('tfqb-support-row');
    var sup = document.getElementById('tfqb-support-months');
    if (!form || !row) return;
    var saas = !!form.querySelector('input[name="is_saas"][value="1"]:checked');
    var addon = Array.prototype.some.call(form.querySelectorAll('.tfqb-owned-input'), function (el) { return (parseInt(el.value, 10) || 0) > 0; });
    var hide = saas || addon;
    if (sup && row.hidden && !hide && (sup.value === '' || sup.value === '0')) sup.value = sup.getAttribute('data-default') || '3';
    row.hidden = hide;
  }

  /* ---------- Builder: "Already owns" -> add-on quote ---------- */
  // Anything owned turns the quote into an add-on quote; Stations then means stations to ADD.
  // Add-ons don't come with free service: free months drop to 0 (rep can still enter some).
  var wasAddon = null;
  function updateOwnedState() {
    if (!form) return;
    var n = 0;
    Array.prototype.forEach.call(form.querySelectorAll('.tfqb-owned-input'), function (el) {
      if ((parseInt(el.value, 10) || 0) > 0) n++;
    });
    var isAddon = n > 0;
    if (wasAddon !== null && isAddon !== wasAddon) {
      var saas = !!form.querySelector('input[name="is_saas"][value="1"]:checked');
      Array.prototype.forEach.call(form.querySelectorAll('.tfqb-free-input'), function (el) {
        var def = el.getAttribute(saas ? 'data-saas' : 'data-full') || '0';
        if (isAddon && el.value === def) el.value = 0;
        else if (!isAddon && (el.value === '0' || el.value === '')) el.value = def;
      });
    }
    wasAddon = isAddon;
    updateSupportRow();
    var label = document.getElementById('tfqb-stations-label');
    var state = document.getElementById('tfqb-owned-state');
    if (label) label.textContent = n ? 'Stations to add' : 'Stations';
    if (state) state.textContent = n ? '— add-on quote, ' + n + ' item' + (n === 1 ? '' : 's') + ' owned' : '— empty, so this is a new quote';
  }
  if (form) {
    form.addEventListener('input', function (e) {
      if (e.target.classList && e.target.classList.contains('tfqb-owned-input')) updateOwnedState();
    });
    updateOwnedState();
  }

  /* ---------- Builder: "Send to Hold List" checkbox follows the Hold List ID ---------- */
  var sendHl = document.getElementById('tfqb-send-hl');
  var sendHlTo = document.getElementById('tfqb-send-hl-to');
  function updateSendHl() {
    if (!form || !sendHl) return;
    var idEl = form.elements['customer_id'];
    var id = idEl ? String(idEl.value).replace(/\D/g, '') : '';
    sendHl.hidden = !id;
    if (sendHlTo) sendHlTo.textContent = id ? id + '@hlivy.com' : '';
  }
  if (form && form.elements['customer_id']) {
    form.elements['customer_id'].addEventListener('input', updateSendHl);
    updateSendHl();
  }

  /* ---------- Builder: Load from Hold List ---------- */
  // Fills business name, billing address and contact from the Hold List customer,
  // and replaces modules, stations and Full Price / SaaS with their Trash Flow license.
  // Several contacts -> a required dropdown that starts on "Select a contact".
  var hlBtn = document.getElementById('tfqb-hl-load');
  var hlMsg = document.getElementById('tfqb-hl-msg');
  var contactInput = document.getElementById('tfqb-contact');
  var contactPick = document.getElementById('tfqb-contact-pick');
  function hlSay(text, isError) {
    if (!hlMsg) return;
    hlMsg.textContent = text;
    hlMsg.classList.toggle('is-error', !!isError);
  }
  function showContactPick(list) {
    if (!contactInput || !contactPick) return;
    if (!list || list.length < 2) {
      contactPick.hidden = true;
      contactPick.disabled = true;
      contactPick.required = false;
      contactInput.hidden = false;
      return;
    }
    contactPick.innerHTML = '';
    var first = new Option('Select a contact', '');
    contactPick.add(first);
    list.forEach(function (c) {
      contactPick.add(new Option(c.title ? c.name + ' (' + c.title + ')' : c.name, c.name));
    });
    contactPick.add(new Option('Other (type a name)', '__other'));
    contactPick.value = '';
    contactPick.hidden = false;
    contactPick.disabled = false;
    contactPick.required = true;
    contactInput.hidden = true;
    contactInput.value = '';
  }
  if (contactPick && contactInput) {
    contactPick.addEventListener('change', function () {
      if (contactPick.value === '__other') {
        showContactPick(null); // back to the text box
        contactInput.value = '';
        contactInput.focus();
        return;
      }
      contactInput.value = contactPick.value;
    });
  }
  if (form && hlBtn) {
    hlBtn.addEventListener('click', function () {
      var idEl = form.elements['customer_id'];
      var hlId = idEl ? String(idEl.value).replace(/\D/g, '') : '';
      if (!hlId) { hlSay('Enter a Hold List ID first.', true); if (idEl) idEl.focus(); return; }
      var fd = new FormData();
      fd.set('action', 'tfqb_hl_load');
      fd.set('_ajax_nonce', TFQB.nonce);
      fd.set('hl_id', hlId);
      hlBtn.disabled = true;
      hlSay('Loading...', false);
      fetch(TFQB.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.success) {
            hlSay((res && res.data && res.data.message) || 'Can\'t reach Hold List. Enter manually.', true);
            return;
          }
          var d = res.data;
          setVal('business_name', d.business_name || '');
          setVal('addr_street', d.addr_street || '');
          setVal('addr_city', d.addr_city || '');
          setVal('addr_state', d.addr_state || '');
          setVal('addr_zip', d.addr_zip || '');
          var contacts = d.contacts || [];
          showContactPick(contacts);
          if (contacts.length < 2 && contactInput) contactInput.value = contacts.length ? contacts[0].name : '';

          // What they already own (lic_*): non-empty -> add-on quote.
          var owned = d.owned || {};
          Array.prototype.forEach.call(form.querySelectorAll('.tfqb-owned-input'), function (el) {
            var col = el.name.slice(6, -1); // owned[alic_x] -> alic_x
            el.value = parseInt(owned[col], 10) || 0;
          });
          if (form.elements['owned_stations']) form.elements['owned_stations'].value = d.owned ? (d.owned_stations || 0) : 0;
          if (form.elements['on_contract']) form.elements['on_contract'].checked = !!d.on_contract;
          updateOwnedState();

          if (d.modules) {
            linked(function () {
              Object.keys(d.modules).forEach(function (col) {
                var n = parseInt(d.modules[col], 10) || 0;
                var box = modInput(col, 'checkbox');
                var num = modInput(col, 'number');
                if (box) box.checked = n > 0;
                if (num) num.value = n;
              });
            });
            scalesAuto = false;
            avsAuto = false;
            if (form.elements['stations']) form.elements['stations'].value = d.stations;
            if (form.elements['lic_id']) form.elements['lic_id'].value = d.lic_id || 0;
            var radio = form.querySelector('input[name="is_saas"][value="' + (d.is_saas ? '1' : '0') + '"]');
            if (radio && !radio.checked) {
              radio.checked = true;
              radio.dispatchEvent(new Event('change', { bubbles: true })); // swaps the type's defaults
            }
          } else if (form.elements['lic_id']) {
            form.elements['lic_id'].value = 0;
          }
          updateScales();
          var type = d.is_saas ? 'SaaS' : 'Full Price';
          if (d.license_note === 'No Additions') {
            hlSay('Loaded customer. No Additions.', true);
          } else if (d.license_note) {
            hlSay('Loaded customer; ' + d.license_note + '. Enter modules manually.', true);
          } else if (d.owned) {
            hlSay('Loaded add-on quote (license #' + d.lic_id + ', ' + type + ').', false);
          } else {
            hlSay('Loaded customer and license #' + d.lic_id + ' (' + type + ').', false);
          }
          refreshPreview();
          if (contacts.length > 1 && contactPick) contactPick.focus();
        })
        .catch(function () { hlSay('Can\'t reach Hold List. Enter manually.', true); })
        .then(function () { hlBtn.disabled = false; });
    });
  }

  /* ---------- Builder: defaults follow Full Price / SaaS ---------- */
  // Switching the quote type swaps in that type's defaults (Terms, Included items,
  // free months), unless they were edited for this quote. SaaS hides support months.
  if (form) {
    var norm = function (t) { return String(t || '').replace(/\r\n?/g, '\n').trim(); };
    var swap = function (el, toSaas) {
      if (!el) return;
      var from = el.getAttribute(toSaas ? 'data-full' : 'data-saas');
      if (norm(el.value) === norm(from)) {
        el.value = el.getAttribute(toSaas ? 'data-saas' : 'data-full');
      }
    };
    form.addEventListener('change', function (e) {
      if (e.target.name !== 'is_saas') return;
      var toSaas = e.target.value === '1';
      Array.prototype.forEach.call(form.querySelectorAll('.tfqb-sheet-text [data-full]'), function (el) { swap(el, toSaas); });
      Array.prototype.forEach.call(form.querySelectorAll('.tfqb-text-type'), function (el) { el.textContent = toSaas ? 'SaaS' : 'Full Price'; });
      Array.prototype.forEach.call(form.querySelectorAll('.tfqb-free-input'), function (el) { swap(el, toSaas); });
      updateSupportRow();
    });
  }

  /* ---------- Builder: save / reset my "Quote text & terms" ---------- */
  var textSave = document.getElementById('tfqb-text-save');
  var textReset = document.getElementById('tfqb-text-reset');
  var textMsg = document.getElementById('tfqb-text-msg');
  var textSource = document.getElementById('tfqb-text-source');
  function sheetFields() {
    return Array.prototype.slice.call(form.querySelectorAll('.tfqb-sheet-text [data-full]'));
  }
  function fieldKey(el) { return el.name.replace(/^sheet\[|\]$/g, ''); }
  function applyText(d, setValues) {
    var saas = !!form.querySelector('input[name="is_saas"][value="1"]:checked');
    sheetFields().forEach(function (el) {
      var k = fieldKey(el);
      if (d.full && k in d.full) el.setAttribute('data-full', d.full[k]);
      if (d.saas && k in d.saas) el.setAttribute('data-saas', d.saas[k]);
      if (setValues) el.value = el.getAttribute(saas ? 'data-saas' : 'data-full');
    });
  }
  function textCall(action, done) {
    var fd = new FormData();
    fd.set('action', action);
    fd.set('_ajax_nonce', TFQB.nonce);
    fd.set('is_saas', form.querySelector('input[name="is_saas"][value="1"]:checked') ? '1' : '0');
    sheetFields().forEach(function (el) { fd.set(el.name, el.value); });
    if (textMsg) textMsg.textContent = 'Saving...';
    fetch(TFQB.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) { if (textMsg) textMsg.textContent = 'Could not save. Try again.'; return; }
        done(res.data);
        if (textMsg) textMsg.textContent = res.data.message || '';
      })
      .catch(function () { if (textMsg) textMsg.textContent = 'Could not save. Try again.'; });
  }
  if (form && textSave) {
    textSave.addEventListener('click', function () {
      textCall('tfqb_save_my_text', function (d) {
        applyText(d, false);
        if (textReset) textReset.hidden = false;
        if (textSource) textSource.textContent = '\u2014 pre-filled with your saved wording; changes apply to this quote only unless you save them';
      });
    });
  }
  if (form && textReset) {
    textReset.addEventListener('click', function () {
      if (!window.confirm('Reset your saved wording (Full Price and SaaS) to the company defaults?')) return;
      textCall('tfqb_reset_my_text', function (d) {
        applyText(d, true);
        textReset.hidden = true;
        if (textSource) textSource.textContent = '\u2014 pre-filled with the company defaults; changes apply to this quote only unless you save them';
        refreshPreview();
      });
    });
  }

  /* ---------- My quotes: select + delete ---------- */
  var bulk = document.getElementById('tfqb-bulk');
  if (bulk) {
    var boxes = function () { return Array.prototype.slice.call(bulk.querySelectorAll('input[name="ids[]"]')); };
    var all = document.getElementById('tfqb-check-all');
    var delBtn = document.getElementById('tfqb-bulk-delete');
    var countEl = document.getElementById('tfqb-bulk-count');
    var update = function () {
      var n = boxes().filter(function (b) { return b.checked; }).length;
      if (delBtn) { delBtn.disabled = n === 0; delBtn.textContent = n ? 'Delete selected (' + n + ')' : 'Delete selected'; }
      if (countEl) countEl.textContent = n ? n + ' selected' : '';
      if (all) { var t = boxes().length; all.checked = t > 0 && n === t; all.indeterminate = n > 0 && n < t; }
    };
    bulk.addEventListener('change', function (e) {
      if (e.target === all) boxes().forEach(function (b) { b.checked = all.checked; });
      update();
    });
    var old = document.getElementById('tfqb-select-old');
    if (old) old.addEventListener('click', function () {
      boxes().forEach(function (b) { var s = b.getAttribute('data-status'); b.checked = s === 'expired' || s === 'superseded'; });
      update();
    });
    bulk.addEventListener('submit', function (e) {
      var btn = e.submitter;
      var msg;
      if (btn && btn.name === 'delete_one') {
        msg = btn.getAttribute('data-confirm') || 'Permanently delete this quote?';
      } else {
        var n = boxes().filter(function (b) { return b.checked; }).length;
        if (!n) { e.preventDefault(); return; }
        msg = 'Permanently delete ' + n + ' quote' + (n === 1 ? '' : 's') + '? This cannot be undone.';
      }
      if (!window.confirm(msg)) e.preventDefault();
    });
    update();
  }

  /* ---------- Settings: logo picker ---------- */
  var pick = document.getElementById('tfqb-logo-pick');
  if (pick && window.wp && wp.media) {
    var frame = null;
    pick.addEventListener('click', function () {
      if (!frame) {
        frame = wp.media({ title: 'PDF logo', library: { type: ['image/png', 'image/jpeg'] }, multiple: false });
        frame.on('select', function () {
          var a = frame.state().get('selection').first().toJSON();
          document.getElementById('tfqb-logo-id').value = a.id;
          document.getElementById('tfqb-logo-preview').src = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
        });
      }
      frame.open();
    });
    var reset = document.getElementById('tfqb-logo-reset');
    reset.addEventListener('click', function () {
      document.getElementById('tfqb-logo-id').value = 0;
      document.getElementById('tfqb-logo-preview').src = reset.getAttribute('data-default');
    });
  }
})();