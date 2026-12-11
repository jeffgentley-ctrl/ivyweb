<?php
/**
 * Shortcode: [tf_pricing_calculator]
 * TF Pricing Calculator — Light Mode
 * Interactive product/module pricing calculator with license tiers,
 * proration, service contract, product/service subtotals, and commission breakdown.
 *
 * Shortcode tag is unchanged from the original WPCode snippet.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'tf_pricing_calculator', 'tf_pricing_calculator_render' );

function tf_pricing_calculator_render() {
    ob_start();
    ?>
    <style>
    @import url('https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500;600&display=swap');

    .tfpc-wrap *, .tfpc-wrap *::before, .tfpc-wrap *::after { box-sizing: border-box; margin: 0; padding: 0; }
    .tfpc-wrap {
        --tfpc-bg: #f8f9fa;
        --tfpc-surface: #ffffff;
        --tfpc-surface2: #f1f3f5;
        --tfpc-border: #e9ecef;
        --tfpc-border2: #dee2e6;
        --tfpc-accent: #82a71a;
        --tfpc-accent2: #2b8a3e;
        --tfpc-accent3: #1971c2;
        --tfpc-accent4: #d9480f;
        --tfpc-text: #212529;
        --tfpc-muted: #495057;
        --tfpc-dimmed: #868e96;
        --tfpc-radius: 10px;
        font-family: 'DM Sans', sans-serif;
        background: var(--tfpc-bg);
        color: var(--tfpc-text);
        padding: 2rem;
        border-radius: 12px;
        max-width: 1240px;
        margin: 20px auto;
        box-shadow: 0 4px 20px rgba(0,0,0,0.05);
    }

    .tfpc-layout { display: grid; grid-template-columns: 1fr 400px; gap: 1.5rem; }
    @media (max-width: 900px) { .tfpc-layout { grid-template-columns: 1fr; } }

    .tfpc-panel { background: var(--tfpc-surface); border: 1px solid var(--tfpc-border); border-radius: var(--tfpc-radius); overflow: hidden; }
    .tfpc-panel-header { padding: 12px 20px; border-bottom: 1px solid var(--tfpc-border); font-size: 11px; font-family: 'DM Mono', monospace; letter-spacing: 0.1em; text-transform: uppercase; color: var(--tfpc-muted); background: var(--tfpc-surface2); }

    .tfpc-section-label { padding: 10px 20px 4px; font-size: 10px; font-family: 'DM Mono', monospace; letter-spacing: 0.12em; text-transform: uppercase; color: var(--tfpc-dimmed); border-top: 1px solid var(--tfpc-border); margin-top: 2px; }
    .tfpc-section-label.tfpc-first { border-top: none; margin-top: 0; }

    .tfpc-module-list { padding: 6px 12px; display: flex; flex-direction: column; gap: 2px; }
    .tfpc-module-row { display: flex; align-items: center; gap: 10px; padding: 9px 14px; border-radius: 8px; cursor: pointer; transition: background 0.15s; border: 1px solid transparent; }
    .tfpc-module-row:hover { background: var(--tfpc-surface2); }
    .tfpc-module-row.tfpc-selected { background: #f0fdf4; border-color: var(--tfpc-accent); }
    .tfpc-module-row.tfpc-eservice.tfpc-selected { background: #f0f7ff; border-color: var(--tfpc-accent3); }
    .tfpc-module-row.tfpc-disabled { opacity: 0.32; cursor: not-allowed; pointer-events: none; }

    .tfpc-module-check { width: 18px; height: 18px; border-radius: 4px; border: 1.5px solid var(--tfpc-border2); flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: #fff; }
    .tfpc-module-row.tfpc-selected .tfpc-module-check { background: var(--tfpc-accent); border-color: var(--tfpc-accent); }
    .tfpc-module-row.tfpc-eservice.tfpc-selected .tfpc-module-check { background: var(--tfpc-accent3); border-color: var(--tfpc-accent3); }
    .tfpc-check-icon { display: none; filter: brightness(0) invert(1); }
    .tfpc-module-row.tfpc-selected .tfpc-check-icon { display: block; }

    .tfpc-module-name { flex: 1; font-size: 14px; font-weight: 500; }
    .tfpc-mod-note { font-size: 10px; color: var(--tfpc-dimmed); font-family: 'DM Mono', monospace; }
    .tfpc-module-price { font-family: 'DM Mono', monospace; font-size: 13px; color: var(--tfpc-muted); text-align: right; }
    .tfpc-svc-note { display: block; font-size: 10px; color: var(--tfpc-dimmed); }
    .tfpc-setup-badge { font-size: 10px; font-family: 'DM Mono', monospace; background: #e7f5ff; color: var(--tfpc-accent3); padding: 2px 7px; border-radius: 4px; }

    .tfpc-truck-wrap input { width: 52px; background: #fff; border: 1px solid var(--tfpc-border2); border-radius: 5px; padding: 4px 6px; color: var(--tfpc-text); font-family: 'DM Mono', monospace; text-align: center; }

    .tfpc-license-section { padding: 20px; border-bottom: 1px solid var(--tfpc-border); background: #fff; }
    .tfpc-license-label { font-size: 11px; font-family: 'DM Mono', monospace; letter-spacing: 0.1em; text-transform: uppercase; color: var(--tfpc-muted); margin-bottom: 12px; }
    .tfpc-license-input-row { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
    .tfpc-license-big-input { width: 90px; background: var(--tfpc-surface2); border: 1px solid var(--tfpc-border2); border-radius: 8px; padding: 10px 14px; color: var(--tfpc-text); font-family: 'DM Mono', monospace; font-size: 24px; text-align: center; outline: none; }
    .tfpc-license-big-input:disabled { opacity: 0.4; cursor: not-allowed; }
    .tfpc-license-multiplier { font-size: 13px; color: var(--tfpc-dimmed); font-family: 'DM Mono', monospace; }

    .tfpc-prorate-section { padding: 16px 20px; border-top: 1px solid var(--tfpc-border); }
    .tfpc-date-input { background: #fff; border: 1px solid var(--tfpc-border2); border-radius: 6px; padding: 7px 10px; color: var(--tfpc-text); font-family: 'DM Mono', monospace; }

    .tfpc-btn-sm { font-size: 11px; font-family: 'DM Mono', monospace; background: transparent; border: 1px solid var(--tfpc-border2); color: var(--tfpc-muted); padding: 5px 12px; border-radius: 6px; cursor: pointer; }
    .tfpc-select-all-row { display: flex; gap: 8px; padding: 10px 12px 4px; }

    .tfpc-summary-card { background: var(--tfpc-surface); border: 1px solid var(--tfpc-border); border-radius: var(--tfpc-radius); padding: 20px; display: grid; grid-template-columns: 1fr 1fr; gap: 1px; }
    .tfpc-summary-half + .tfpc-summary-half { padding-left: 20px; border-left: 1px solid var(--tfpc-border); }
    .tfpc-summary-amount { font-size: 36px; font-weight: 600; }
    .tfpc-summary-label { font-size: 11px; font-family: 'DM Mono', monospace; text-transform: uppercase; color: var(--tfpc-muted); }
    .tfpc-orange { color: var(--tfpc-accent4); }

    .tfpc-onetime-card { background: #e7f5ff; border: 1px solid #d0ebff; border-radius: var(--tfpc-radius); padding: 12px 20px; display: flex; justify-content: space-between; align-items: center; }
    .tfpc-onetime-value { font-family: 'DM Mono', monospace; font-size: 18px; color: var(--tfpc-accent3); font-weight: 600; }

    .tfpc-prorate-card { background: #f4fce3; border: 1px solid #d8f5a2; border-radius: var(--tfpc-radius); padding: 14px 20px; }
    .tfpc-prorate-stat-val { font-family: 'DM Mono', monospace; font-size: 20px; color: #5c940d; font-weight: 600; }

    .tfpc-bd-header { display: grid; grid-template-columns: 1fr 80px 80px; padding: 6px 18px; border-bottom: 1px solid var(--tfpc-border); }
    .tfpc-bd-header span { font-size: 10px; font-family: 'DM Mono', monospace; color: var(--tfpc-dimmed); text-align: right; }
    .tfpc-bd-header span:first-child { text-align: left; }
    .tfpc-bd-row { display: grid; grid-template-columns: 1fr 80px 80px; align-items: center; padding: 9px 18px; font-size: 13px; border-bottom: 1px solid var(--tfpc-border); background: #fff; }
    .tfpc-bd-note { font-size: 10px; font-family: 'DM Mono', monospace; color: var(--tfpc-dimmed); margin-top: 2px; }
    .tfpc-bd-price { font-family: 'DM Mono', monospace; color: var(--tfpc-accent2); text-align: right; font-weight: 600; }
    .tfpc-bd-comm { font-family: 'DM Mono', monospace; color: var(--tfpc-accent4); text-align: right; font-weight: 600; }
    .tfpc-bd-subtotal-row { display: grid; grid-template-columns: 1fr 80px 80px; padding: 8px 18px; font-size: 12px; font-weight: 600; color: var(--tfpc-muted); background: var(--tfpc-surface2); border-bottom: 1px solid var(--tfpc-border); }
    .tfpc-bd-total-row { display: grid; grid-template-columns: 1fr 80px 80px; padding: 11px 18px; font-weight: 600; border-top: 2px solid var(--tfpc-border2); }
    .tfpc-summary-sub { font-size: 11px; font-family: 'DM Mono', monospace; color: var(--tfpc-dimmed); margin-top: 4px; }
    .tfpc-bd-section { padding: 8px 18px 2px; font-size: 10px; font-family: 'DM Mono', monospace; color: var(--tfpc-dimmed); text-transform: uppercase; letter-spacing: 0.1em; border-top: 1px solid var(--tfpc-border); background: var(--tfpc-surface2); }
    .tfpc-no-modules { padding: 20px 18px; color: var(--tfpc-dimmed); font-size: 13px; font-family: 'DM Mono', monospace; }
    .tfpc-quote-panel { display: flex; flex-direction: column; gap: 1rem; }
    .tfpc-breakdown-card { background: var(--tfpc-surface); border: 1px solid var(--tfpc-border); border-radius: var(--tfpc-radius); overflow: hidden; }
    .tfpc-sym { font-size: 20px; vertical-align: super; }
    .tfpc-prorate-label { font-size: 11px; font-family: 'DM Mono', monospace; letter-spacing: 0.1em; text-transform: uppercase; color: var(--tfpc-muted); margin-bottom: 8px; }
    .tfpc-prorate-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .tfpc-prorate-toggle { display: flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer; }
    .tfpc-prorate-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 10px; }
    .tfpc-prorate-stat-label { font-size: 11px; font-family: 'DM Mono', monospace; color: var(--tfpc-muted); text-transform: uppercase; margin-bottom: 4px; }
    .tfpc-prorate-info { font-size: 12px; font-family: 'DM Mono', monospace; color: #5c940d; margin-top: 8px; }
    </style>

    <div class="tfpc-wrap">
      <div class="tfpc-layout">
        <div class="tfpc-panel">
          <div class="tfpc-license-section">
            <div class="tfpc-license-input-row">
              <div>
                <div class="tfpc-license-label">Licenses</div>
                <input class="tfpc-license-big-input" type="number" id="tfpc-licExisting" value="1" min="0" oninput="tfpcUpdate()">
              </div>
              <div>
                <div class="tfpc-license-label">Licenses to add</div>
                <input class="tfpc-license-big-input" type="number" id="tfpc-licCount" value="0" min="0" title="Enter a value in Licenses first" oninput="tfpcUpdate()">
              </div>
              <div class="tfpc-license-multiplier" id="tfpc-multiplierInfo"></div>
            </div>
          </div>

          <div class="tfpc-panel-header">Products &amp; Services</div>
          <div class="tfpc-select-all-row">
            <button class="tfpc-btn-sm" onclick="tfpcSelectAll()">Select all modules</button>
            <button class="tfpc-btn-sm" onclick="tfpcClearAll()">Clear</button>
          </div>
          <div class="tfpc-section-label tfpc-first">Core modules</div>
          <div class="tfpc-module-list" id="tfpc-moduleList"></div>
          <div class="tfpc-section-label">Services</div>
          <div class="tfpc-module-list" id="tfpc-eserviceList"></div>

          <div class="tfpc-prorate-section">
            <div class="tfpc-prorate-label">Proration</div>
            <div class="tfpc-prorate-row">
              <label class="tfpc-prorate-toggle">
                <input type="checkbox" id="tfpc-prorateCb" onchange="tfpcUpdate()">
                Prorate
              </label>
              <input type="date" id="tfpc-startDate" class="tfpc-date-input" oninput="tfpcUpdate()" style="display:none;">
            </div>
            <div class="tfpc-prorate-info" id="tfpc-prorateInfo" style="display:none;"></div>
          </div>
        </div>

        <div class="tfpc-quote-panel">
          <div class="tfpc-summary-card">
            <div class="tfpc-summary-half">
              <div class="tfpc-summary-label">Monthly recurring</div>
              <div class="tfpc-summary-amount"><span class="tfpc-sym">$</span><span id="tfpc-monthlyTotal">0.00</span></div>
              <div class="tfpc-summary-sub" id="tfpc-summaryBreakdown"></div>
            </div>
            <div class="tfpc-summary-half">
              <div class="tfpc-summary-label">Commission</div>
              <div class="tfpc-summary-amount"><span class="tfpc-sym">$</span><span class="tfpc-orange" id="tfpc-commTotal">0.00</span></div>
              <div class="tfpc-summary-sub tfpc-orange" id="tfpc-commSub">/month</div>
            </div>
          </div>
          <div class="tfpc-onetime-card" id="tfpc-onetimeCard" style="display:none;">
            <div>
              <div class="tfpc-onetime-label">One-time setup</div>
              <div class="tfpc-onetime-value" id="tfpc-onetimeTotal">$0.00</div>
            </div>
          </div>
          <div class="tfpc-prorate-card" id="tfpc-prorateCard" style="display:none;">
            <div class="tfpc-prorate-card-label" style="color:#5c940d">First month (prorated)</div>
            <div class="tfpc-prorate-grid">
              <div class="tfpc-prorate-stat">
                <div class="tfpc-prorate-stat-label">Prorated charge</div>
                <div class="tfpc-prorate-stat-val" id="tfpc-prorateCharge">$0.00</div>
              </div>
              <div class="tfpc-prorate-stat">
                <div class="tfpc-prorate-stat-label">Prorated commission</div>
                <div class="tfpc-prorate-stat-val" id="tfpc-prorateComm">$0.00</div>
              </div>
            </div>
          </div>
          <div class="tfpc-breakdown-card">
            <div class="tfpc-panel-header" id="tfpc-breakdownHeader">Line items</div>
            <div class="tfpc-breakdown-list" id="tfpc-breakdownList">
              <div class="tfpc-no-modules">No products selected</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <script>
    (function() {
        // ── Pricing constants ────────────────────────────────────────────
        const BREAKEVEN_MONTHS = 18;     // subscription = full price / 18 per month
        const SUB_COMM_RATE    = 0.23;   // commission on subscription portion
        const SVC_RATE         = 0.01;   // service contract: 1% of full price per month (12% / year)
        const SVC_COMM_RATE    = 0.1667; // commission on service contract
        const FLAT_COMM_RATE   = 0.16;   // commission on items with no full price, and eServices

        // Subscription and service contract are derived from fullPrice.
        //   flat:true     → charged once per account, NOT multiplied by license count
        //   requires:'id' → selecting this module also selects that one
        const MODULES = [
            { id:'tf_lite',     name:'TF Lite',            fullPrice:350  },
            { id:'tf_base',     name:'TF Base',            fullPrice:1800 },
            { id:'tf_billing',  name:'TF Billing',         fullPrice:550  },
            { id:'adv_billing', name:'Advanced Billing',   fullPrice:700  },
            { id:'routing',     name:'Routing',            fullPrice:550  },
            { id:'container',   name:'Container Tracking', fullPrice:550  },
            { id:'material',    name:'Material Tracking',  fullPrice:250  },
            { id:'tipticket',   name:'TipTicket',          fullPrice:250, requires:'scale', note:'adds Scale Houses' },
            { id:'scale',       name:'Scale Houses',       fullPrice:800, flat:true, setupFee:400, note:'once per account' },
        ];

        // License multiplier that applies to a given module.
        // Flat (once-per-account) modules are only charged on a new account (no existing licenses).
        const modMult = (m, mult, existing, add) => m.flat ? (existing === 0 && add > 0 ? 1 : 0) : mult;

        const ESERVICES = [
            { id:'avs',       name:'AVS',                price:25.00, type:'tiered',   note:'follows license tiers' },
            { id:'teleroute', name:'TeleRoute',          price:35.00, type:'per_unit', note:'per truck · requires AVS', requires:'avs', unitLabel:'trucks' },
            { id:'routeopt',  name:'Route Optimization', price:60.00, type:'flat',     note:'once per account' },
            { id:'cloud',     name:'Cloud',              price:40.00, type:'tiered',   note:'follows license tiers' },
        ];

        // Subscription price (excludes service contract)
        function subPrice(m)      { return m.fullPrice / BREAKEVEN_MONTHS; }
        function subCommission(m) { return subPrice(m) * SUB_COMM_RATE; }
        // Service contract (monthly)
        function svcPrice(m)      { return m.fullPrice * SVC_RATE; }
        function svcCommission(m) {
            return svcPrice(m) * SVC_COMM_RATE;
        }

        const money = v => '$' + v.toLocaleString('en-US', { minimumFractionDigits:2, maximumFractionDigits:2 });

        const selected = new Set(), eselected = new Set();
        const unitCounts = { teleroute: 1 };

        function calcMultiplier(n) {
            if (n < 1) return 0;
            return 1.0 + Math.min(Math.max(n-1,0),7) * 0.5 + Math.max(n-8,0) * 0.25;
        }

        // Multiplier for adding `add` licenses on top of `existing` ones:
        // only the new license positions are priced (1st = 100%, 2nd–8th = 50%, 9th+ = 25%).
        function addMultiplier(existing, add) {
            return calcMultiplier(existing + add) - calcMultiplier(existing);
        }

        function multiplierLabel(existing, add) {
            if (add === 0) return 'No licenses &rarr; <strong>0.00&times;</strong> base';
            const from = existing + 1, to = existing + add;
            const t1 = from <= 1 ? 1 : 0;
            const t2 = Math.max(0, Math.min(to, 8) - Math.max(from, 2) + 1);
            const t3 = Math.max(0, to - Math.max(from, 9) + 1);
            let p = [];
            if (t1 > 0) p.push('1 &times; full');
            if (t2 > 0) p.push(t2 + ' &times; 50%');
            if (t3 > 0) p.push(t3 + ' &times; 25%');
            const range = add === 1 ? 'License #' + from : 'Licenses #' + from + '&ndash;' + to;
            return range + ': ' + p.join(' + ') + ' &rarr; <strong>' + addMultiplier(existing, add).toFixed(2) + '&times;</strong> base'
                + (existing > 0 ? '<br>' + to + ' total after add' : '');
        }

        function getProrateInfo(dateStr) {
            if (!dateStr) return null;
            const parts = dateStr.split('-');
            const start = new Date(parts[0], parts[1]-1, parts[2]);
            if (isNaN(start)) return null;
            const year = start.getFullYear(), month = start.getMonth();
            const daysInMonth = new Date(year, month+1, 0).getDate();
            const daysRemaining = daysInMonth - start.getDate() + 1;
            return { ratio: daysRemaining/daysInMonth, daysRemaining, daysInMonth, dateStr };
        }

        const chk = () => '<svg class="tfpc-check-icon" width="10" height="8" viewBox="0 0 10 8" fill="none"><path d="M1 4L3.5 6.5L9 1" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';

        function buildLists() {
            document.getElementById('tfpc-moduleList').innerHTML = MODULES.map(m =>
                `<div class="tfpc-module-row" id="tfpc-row-${m.id}" onclick="tfpcToggle('${m.id}')">
                    <div class="tfpc-module-check">${chk()}</div>
                    <div class="tfpc-module-name">${m.name}${m.note ? ` <span class="tfpc-mod-note">${m.note}</span>` : ''}</div>
                    ${m.setupFee ? `<span class="tfpc-setup-badge">+$${m.setupFee} setup</span>` : ''}
                    <div class="tfpc-module-price">$${subPrice(m).toFixed(2)}/mo<span class="tfpc-svc-note">+$${svcPrice(m).toFixed(2)} svc</span></div>
                </div>`
            ).join('');

            document.getElementById('tfpc-eserviceList').innerHTML = ESERVICES.map(e => {
                const unitEl = e.type==='per_unit'
                    ? `<div class="tfpc-truck-wrap" onclick="event.stopPropagation()">
                        <input type="number" id="tfpc-unit-${e.id}" value="${unitCounts[e.id]||1}" min="1"
                        oninput="tfpcUnitChange('${e.id}',this.value)">
                        <span>${e.unitLabel}</span></div>` : '';
                return `<div class="tfpc-module-row tfpc-eservice" id="tfpc-row-${e.id}" onclick="tfpcToggleE('${e.id}')">
                    <div class="tfpc-module-check">${chk()}</div>
                    <div class="tfpc-module-name">${e.name} <span class="tfpc-mod-note">${e.note}</span></div>
                    ${unitEl}
                    <div class="tfpc-module-price">$${e.price.toFixed(2)}</div>
                </div>`;
            }).join('');
        }

        function setModule(id, on) {
            on ? selected.add(id) : selected.delete(id);
            document.getElementById('tfpc-row-'+id).classList.toggle('tfpc-selected', on);
        }

        window.tfpcToggle = function(id) {
            const m  = MODULES.find(x => x.id===id);
            const on = !selected.has(id);
            setModule(id, on);
            // Selecting a module pulls in what it requires
            if (on && m.requires) setModule(m.requires, true);
            // Removing a module removes anything that requires it
            if (!on) MODULES.forEach(x => { if (x.requires===id) setModule(x.id, false); });
            tfpcUpdate();
        };

        window.tfpcToggleE = function(id) {
            const svc = ESERVICES.find(e => e.id===id);
            if (svc.requires && !eselected.has(svc.requires)) return;
            eselected.has(id) ? eselected.delete(id) : eselected.add(id);
            if (id==='avs' && !eselected.has('avs')) {
                eselected.delete('teleroute');
                document.getElementById('tfpc-row-teleroute').classList.remove('tfpc-selected');
            }
            document.getElementById('tfpc-row-'+id).classList.toggle('tfpc-selected', eselected.has(id));
            refreshDisabled();
            tfpcUpdate();
        };

        window.tfpcUnitChange = function(id, val) {
            unitCounts[id] = Math.max(1, parseInt(val)||1);
            tfpcUpdate();
        };

        function refreshDisabled() {
            ESERVICES.forEach(e => {
                if (e.requires) document.getElementById('tfpc-row-'+e.id).classList.toggle('tfpc-disabled', !eselected.has(e.requires));
            });
        }

        window.tfpcSelectAll = function() {
            MODULES.forEach(m => { selected.add(m.id); document.getElementById('tfpc-row-'+m.id).classList.add('tfpc-selected'); });
            ESERVICES.forEach(e => {
                if (!e.requires || eselected.has(e.requires)) {
                    eselected.add(e.id);
                    document.getElementById('tfpc-row-'+e.id).classList.add('tfpc-selected');
                }
            });
            tfpcUpdate();
        };

        window.tfpcClearAll = function() {
            selected.clear(); eselected.clear();
            MODULES.forEach(m => document.getElementById('tfpc-row-'+m.id).classList.remove('tfpc-selected'));
            ESERVICES.forEach(e => document.getElementById('tfpc-row-'+e.id).classList.remove('tfpc-selected'));
            tfpcUpdate();
        };

        window.tfpcUpdate = function() {
            // Licenses = customer's license count. Licenses to add is only active once Licenses has a value:
            //   add = 0 → price all Licenses as a new sale
            //   add > 0 → Licenses are existing; price only the added ones at their tier
            const lic   = Math.max(0, parseInt(document.getElementById('tfpc-licExisting').value)||0);
            const addEl = document.getElementById('tfpc-licCount');
            addEl.disabled = lic === 0;
            const add      = lic > 0 ? Math.max(0, parseInt(addEl.value)||0) : 0;
            const existing = add > 0 ? lic : 0;
            const n        = add > 0 ? add : lic;
            const mult     = addMultiplier(existing, n);
            document.getElementById('tfpc-multiplierInfo').innerHTML = multiplierLabel(existing, n);

            const prorateCb   = document.getElementById('tfpc-prorateCb');
            const startDateEl = document.getElementById('tfpc-startDate');
            startDateEl.style.display = prorateCb.checked ? 'inline-block' : 'none';

            let prorateData = (prorateCb.checked && startDateEl.value) ? getProrateInfo(startDateEl.value) : null;

            let onetime=0;
            let prodTotal=0, prodComm=0;      // products subtotal
            let svcTotal=0,  svcCommTotal=0;  // service contract
            let servTotal=0, servComm=0;      // services subtotal
            const coreLines=[], eLines=[];

            MODULES.filter(m => selected.has(m.id)).forEach(m => {
                const mm   = modMult(m, mult, existing, n);
                const cost = subPrice(m) * mm;
                const comm = subCommission(m) * mm;
                prodTotal += cost; prodComm += comm;
                if (m.setupFee && mm > 0) onetime += m.setupFee;
                const desc = m.flat ? (mm > 0 ? '1 per account' : (existing > 0 ? 'already on account' : 'no licenses')) : (mult !== 1 ? '×'+mult.toFixed(2) : '');
                coreLines.push({ name:m.name, desc, cost, comm });

                svcTotal     += svcPrice(m) * mm;
                svcCommTotal += svcCommission(m) * mm;
            });

            // Service contract is billed with the products
            prodTotal += svcTotal; prodComm += svcCommTotal;

            ESERVICES.filter(e => eselected.has(e.id)).forEach(e => {
                // tiered   (AVS, Cloud)   → network pricing, incl. on add-on licenses
                // flat     (Route Opt)    → once per account, not charged again on add-ons
                // per_unit (TeleRoute)    → per truck, not tied to licenses, not charged again on add-ons
                let cost, desc;
                if (e.type === 'tiered') {
                    cost = e.price * mult;
                    desc = '×' + mult.toFixed(2);
                } else if (existing > 0) {
                    cost = 0;
                    desc = 'already on account';
                } else if (e.type === 'flat') {
                    cost = n > 0 ? e.price : 0;
                    desc = '1 per account';
                } else {
                    cost = e.price * (unitCounts[e.id]||1);
                    desc = (unitCounts[e.id]||1) + ' ' + e.unitLabel;
                }
                const comm = cost * FLAT_COMM_RATE;
                servTotal += cost; servComm += comm;
                eLines.push({ name:e.name, desc, cost, comm });
            });

            const monthly   = prodTotal + servTotal;
            const totalComm = prodComm  + servComm;

            document.getElementById('tfpc-summaryBreakdown').textContent =
                (prodTotal || servTotal) ? `Products ${money(prodTotal)} · Services ${money(servTotal)}` : '';

            document.getElementById('tfpc-monthlyTotal').textContent = monthly.toFixed(2);
            document.getElementById('tfpc-commTotal').textContent    = totalComm.toFixed(2);

            const oc = document.getElementById('tfpc-onetimeCard');
            oc.style.display = onetime > 0 ? 'flex' : 'none';
            if (onetime > 0) document.getElementById('tfpc-onetimeTotal').textContent = '$'+onetime.toFixed(2);

            const prorateCard = document.getElementById('tfpc-prorateCard');
            if (prorateData) {
                prorateCard.style.display = 'block';
                document.getElementById('tfpc-prorateCharge').textContent = '$'+(monthly*prorateData.ratio).toFixed(2);
                document.getElementById('tfpc-prorateComm').textContent   = '$'+(totalComm*prorateData.ratio).toFixed(2);
            } else {
                prorateCard.style.display = 'none';
            }

            const el = document.getElementById('tfpc-breakdownList');
            if (coreLines.length + eLines.length === 0) {
                el.innerHTML = '<div class="tfpc-no-modules">No products selected</div>';
                return;
            }

            const ratio  = prorateData ? prorateData.ratio : 1;
            const colHdr = label => `<div class="tfpc-bd-header"><span>${label}</span><span>Price</span><span>Commission</span></div>`;
            const row = l => `<div class="tfpc-bd-row"><div><div class="tfpc-bd-name">${l.name}</div>${l.desc ? `<div class="tfpc-bd-note">${l.desc}</div>` : ''}</div><div class="tfpc-bd-price">$${(l.cost*ratio).toFixed(2)}</div><div class="tfpc-bd-comm">$${(l.comm*ratio).toFixed(2)}</div></div>`;
            const subtotal = (label, cost, comm) => `<div class="tfpc-bd-subtotal-row"><div>${label}</div><div class="tfpc-bd-price">$${(cost*ratio).toFixed(2)}</div><div class="tfpc-bd-comm">$${(comm*ratio).toFixed(2)}</div></div>`;
            let html = '';

            if (coreLines.length > 0) {
                html += '<div class="tfpc-bd-section">Products</div>' + colHdr('Product');
                coreLines.forEach(l => html += row(l));
                if (svcTotal > 0) html += row({ name:'Service contract', desc:'1% of full price', cost:svcTotal, comm:svcCommTotal });
                html += subtotal('Product subtotal', prodTotal, prodComm);
            }
            if (eLines.length > 0) {
                html += '<div class="tfpc-bd-section">Services</div>' + colHdr('Service');
                eLines.forEach(l => html += row(l));
                html += subtotal('Service subtotal', servTotal, servComm);
            }

            el.innerHTML = html + `<div class="tfpc-bd-total-row"><div>Total</div><div class="tfpc-bd-price">$${(monthly*ratio).toFixed(2)}</div><div class="tfpc-bd-comm">$${(totalComm*ratio).toFixed(2)}</div></div>`;
        };

        buildLists();
        tfpcUpdate();
    })();
    </script>
    <?php
    return ob_get_clean();
}