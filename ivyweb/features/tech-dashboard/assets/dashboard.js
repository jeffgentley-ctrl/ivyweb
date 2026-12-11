/* Tech Dashboard — dashboard.js */
/* global ITD */

const $ = id => document.getElementById(id);
const REFRESH_MS      = 120000;
const WARN_THRESHOLD  = 15;

// ── Helpers ─────────────────────────────────────────────────
function esc(str) {
    if (str===null||str===undefined) return '—';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function ajax(action, data={}) {
    const body=new URLSearchParams({action,nonce:ITD.nonce,...data});
    return fetch(ITD.ajaxUrl,{method:'POST',body})
        .then(r=>r.json()).then(j=>{if(!j.success)throw new Error(j.data?.message||'AJAX error');return j.data;});
}
function setHtml(id,html){const el=$(id);if(el)el.innerHTML=html;}
function errorHtml(msg){return `<div class="itd-error">⚠ ${esc(msg)}</div>`;}
function loadingHtml(){return '<div class="itd-loading">Loading…</div>';}

// ── Theme ────────────────────────────────────────────────────
let _serverData=null,_techData=null;
function updateTheme(s,t){
    const root=$('itd-root');if(!root)return;
    if(s&&!s.error&&!s.all_ok){
        const hasDown=(s.servers||[]).some(x=>x.status.toLowerCase().includes('down'));
        if(hasDown){root.dataset.theme='critical';return;}
        root.dataset.theme='warning';return;
    }
    if(t&&!t.error){
        const total=(t.st?.total||0)+(t.lm?.total||0)+(t.cb?.total||0);
        if(total>=WARN_THRESHOLD){root.dataset.theme='warning';return;}
    }
    root.dataset.theme='normal';
}

// ── Timestamp ────────────────────────────────────────────────
function renderTimestamp(){const el=$('itd-timestamp');if(el)el.textContent=new Date().toLocaleTimeString();}

// ── Server Status ────────────────────────────────────────────
function renderServerStatus(data){
    if(data.error){setHtml('itd-server-body',errorHtml(data.error));return;}
    const servers=data.servers||[];
    const cls  = data.all_ok ? 'itd-server-indicator--ok' : (servers.some(s=>s.status.toLowerCase().includes('down'))?'itd-server-indicator--critical':'itd-server-indicator--warning');
    const icon = data.all_ok ? '✓' : '✕';
    // Not-OK servers are listed right in the card (the View Details pop-up is gone).
    let list='';
    if(!data.all_ok){
        list='<div class="itd-server-list" style="width:100%;text-align:left">';
        for(const s of servers){
            if(s.status.toLowerCase()==='ok') continue;
            const c=s.status.toLowerCase().includes('down')?'down':'warning';
            list+=`<div class="itd-server-item itd-server-item--${c}">
                <span class="itd-server-item__name">${esc(s.name)}</span>
                <span class="itd-server-item__status">${esc(s.status)}</span>
            </div>`;
        }
        list+='</div>';
    }
    setHtml('itd-server-body',`
        <div class="itd-server-widget" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center">
            <div class="itd-server-indicator ${cls}">${icon}</div>
            ${list}
        </div>`);
}

// ── Pop-out window ────────────────────────────────────────────
function openModal(title,html){
    const t=$('itd-modal-title'); if(t) t.textContent=title;
    setHtml('itd-modal-body',html);
    $('itd-modal')?.classList.add('open');
}
function initModal(){
    const closeBtn=$('itd-modal-close');
    const overlay=$('itd-modal');
    if(closeBtn) closeBtn.addEventListener('click',()=>overlay?.classList.remove('open'));
    if(overlay)  overlay.addEventListener('click',e=>{if(e.target===overlay)overlay.classList.remove('open');});
    document.addEventListener('keydown',e=>{if(e.key==='Escape')overlay?.classList.remove('open');});
}

// ── Tech Board ────────────────────────────────────────────────
function renderTechBoard(data){
    if(data.error){setHtml('itd-calls-body',errorHtml(data.error));return;}
    const bucket=(b,label,redOnOvertime=false)=>{
        const numColor = redOnOvertime && b.overtime>0 ? 'color:var(--c-danger)' : '';
        const otColor  = b.overtime>0 ? 'color:var(--c-warning)' : 'color:var(--c-muted)';
        return `<div class="itd-call-bucket">
            <div class="itd-call-bucket__label">${label}</div>
            <div class="itd-call-bucket__num" style="${numColor}">${b.total}</div>
            <div class="itd-call-bucket__sub" style="${otColor}">${b.overtime>0?`${b.overtime} &gt;2hr`:''}&nbsp;</div>
        </div>`;
    };
    setHtml('itd-calls-body',bucket(data.st,'Active',true)+bucket(data.lm,'Left Msg')+bucket(data.cb,'Callbacks'));
}

// ── On-Call ───────────────────────────────────────────────────
function renderPhoneStatus(data){
    if(data.error){setHtml('itd-phone-body',errorHtml(data.error));return;}
    const current=(data.current_users||[]).join(', ')||'—';
    const next   =(data.next_users   ||[]).join(', ')||'—';
    const temp   =data.is_temp?`<div style="font-size:11px;color:#888;margin-top:2px">Temp until ${esc(data.temp_till)}</div>`:'';
    setHtml('itd-phone-body',`
        <div class="itd-oncall-current">${esc(current)}</div>
        ${temp}
        <div class="itd-oncall-next">Next: ${esc(next)}</div>`);
}

// ── Known Bugs ────────────────────────────────────────────────
function knownBugsToolbar(data){
    const t=data&&data.updated?new Date(data.updated*1000).toLocaleTimeString():'';
    return `<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <span class="itd-muted-text">${t?'Updated '+esc(t):''}</span>
        <button class="itd-btn" id="itd-bugs-refresh">⟳ Refresh</button></div>`;
}
function renderKnownBugs(data){
    if(data.error){setHtml('itd-bugs-body',knownBugsToolbar(data)+errorHtml(data.error));return;}
    if(!data.bugs||data.bugs.length===0){setHtml('itd-bugs-body',knownBugsToolbar(data)+'<div class="itd-all-ok">✓ No open bugs</div>');return;}
    let html=knownBugsToolbar(data)+`<div class="itd-table-wrap"><table class="itd-table">
        <thead><tr><th>WO#</th><th>Version</th><th>Status</th><th>Description</th><th>Reported</th></tr></thead><tbody>`;
    for(const b of data.bugs){
        html+=`<tr>
            <td class="itd-code">#${esc(b.id)}</td>
            <td class="itd-muted-text">${esc(b.reported_ver||'—')}</td>
            <td><span class="itd-pill itd-pill--warning">${esc(b.current_status)}</span></td>
            <td>${esc(b.description)}</td>
            <td class="itd-muted-text">${esc(b.date_reported)}</td>
        </tr>`;
    }
    html+=`</tbody></table></div><div class="itd-muted-text" style="margin-top:6px">${data.bugs.length} open bug(s)</div>`;
    setHtml('itd-bugs-body',html);
}

// ── TeleRoute ─────────────────────────────────────────────────
function renderTRLicenseLookup(data){
    if(data.error){setHtml('itd-tr-licenses-body',errorHtml(data.error));return;}
    const usedColor=data.at_limit?'style="color:var(--itd-danger);font-weight:bold"':'';
    const alert=data.at_limit?`<div class="itd-error" style="margin-top:8px">⚠ All licenses in use — eligible for reset</div>`:'';
    setHtml('itd-tr-licenses-body',`
        <div class="itd-stat-row"><span class="itd-stat-row__label">Hauler</span><span>${esc(data.hauler_id)} – ${esc(data.name)}</span></div>
        <div class="itd-stat-row"><span class="itd-stat-row__label">In Use</span><span ${usedColor}>${data.lics_in_use} / ${data.num_licenses}</span></div>
        <div class="itd-stat-row"><span class="itd-stat-row__label">Data to Web</span><span class="itd-muted-text">${esc(data.data_to_web)}</span></div>
        ${alert}`);
}
function renderResetResult(data){
    const el=$('itd-reset-result');if(!el)return;
    el.style.display='block';
    el.className=data.success?'itd-result-box itd-result-box--ok':'itd-result-box itd-result-box--error';
    el.innerHTML=data.success?`✓ ${esc(data.message)}`:(`⚠ ${esc(data.message)}`);
}
function renderActivityResult(data){
    const el=$('itd-activity-result');if(!el)return;
    if(data.error){el.innerHTML=errorHtml(data.error);return;}
    el.innerHTML=`
        <div class="itd-stat-row"><span class="itd-stat-row__label">Last In</span><span>${esc(data.last_in)}</span></div>
        <div class="itd-stat-row"><span class="itd-stat-row__label">Last Pickup</span><span>${esc(data.last_pickup)}</span></div>
        <div class="itd-stat-row"><span class="itd-stat-row__label">Pending</span><span style="font-weight:bold">${esc(data.num_pickup)}</span></div>
        <div class="itd-muted-text" style="font-size:11px;margin-top:4px">Last 7 days only — older activity shows as "More than 7 days ago".</div>`;
}

// ── Email Pipeline ────────────────────────────────────────────
let _pendingData=null;
function renderEmailPipeline(data){
    if(data.error){setHtml('itd-email-summary-body',errorHtml(data.error));return;}
    _pendingData=data;
    const pendColor = data.total_pending>50000 ? 'itd-email-stat__num--danger' : 'itd-email-stat__num--warn';
    setHtml('itd-email-summary-body',`
        <div style="display:flex;gap:14px">
            <div class="itd-email-stat itd-email-stat--pending" style="flex:1">
                <div class="itd-email-stat__num ${pendColor}">${data.total_pending.toLocaleString()}</div>
                <div class="itd-email-stat__label">Total Pending</div>
            </div>
        </div>
        <div style="text-align:center;margin-top:8px">
            <button class="itd-btn itd-btn--primary" id="itd-pending-info-btn">More Info</button>
        </div>`);
}
// Pending batches by hauler — shown in the pop-out, from data already loaded
// with the card (no extra query).
function openPendingModal(){
    const d=_pendingData;
    let html;
    if(!d||!d.pending||d.pending.length===0){
        html='<div class="itd-muted-text">No pending emails.</div>';
    } else {
        html=`<div class="itd-table-wrap"><table class="itd-table"><thead><tr><th>Hauler DB ID</th><th>Pending</th></tr></thead><tbody>`;
        for(const r of d.pending) html+=`<tr><td class="itd-code">${esc(r.hauler_id)}</td><td>${r.num.toLocaleString()}</td></tr>`;
        html+=`</tbody></table></div><div class="itd-muted-text" style="margin-top:6px">Top 10 haulers by pending emails.</div>`;
    }
    openModal('Pending Emails',html);
}
document.addEventListener('click',e=>{
    if(e.target&&e.target.id==='itd-pending-info-btn'){e.preventDefault();openPendingModal();}
});

// ── Bulk Email ────────────────────────────────────────────────
function renderBulkEmail(data){
    if(data.error){setHtml('itd-bulk-email-body',errorHtml(data.error));return;}
    if(!data.jobs||data.jobs.length===0){setHtml('itd-bulk-email-body',`<div class="itd-muted-text">No recent bulk email jobs for hauler DB ID ${esc(data.hauler_id)}.</div>`);return;}
    let html=`<div class="itd-table-wrap"><table class="itd-table">
        <thead><tr><th>Batch</th><th>Hauler DB ID</th><th>Sent</th><th>Status</th><th>Progress</th><th>Heartbeat</th></tr></thead><tbody>`;
    for(const j of data.jobs){
        const pCls=j.in_progress?'itd-pill--warning':(j.status==='Done'?'itd-pill--ok':'itd-pill--info');
        html+=`<tr>
            <td class="itd-code">${j.batch_id}</td>
            <td class="itd-code">${esc(j.hauler_id)}</td>
            <td class="itd-muted-text">${esc(j.datetime_sent)}</td>
            <td><span class="itd-pill ${pCls}">${esc(j.status)}</span></td>
            <td>${esc(j.progress)}</td>
            <td class="itd-muted-text">${esc(j.heartbeat)}</td>
        </tr>`;
    }
    html+='</tbody></table></div>';
    setHtml('itd-bulk-email-body',html);
}

// ── RouteOpt ──────────────────────────────────────────────────
function renderRouteOpt(data){
    if(data.error){setHtml('itd-routeopt-inner',errorHtml(data.error));return;}
    if(!data.batches||data.batches.length===0){setHtml('itd-routeopt-inner','<div class="itd-all-ok">✓ No active batches</div>');return;}
    let html=`<div class="itd-table-wrap"><table class="itd-table"><thead><tr><th>Hauler</th><th>Route</th><th>Size</th><th>Status</th><th>In Queue</th></tr></thead><tbody>`;
    for(const b of data.batches) html+=`<tr><td class="itd-code">${esc(b.hauler_id)}</td><td>${esc(b.route_name)}</td><td>${esc(b.batch_size)}</td><td><span class="itd-pill itd-pill--warning">${esc(b.status_label)}</span></td><td class="itd-muted-text">${esc(b.batch_in)}</td></tr>`;
    html+='</tbody></table></div>';
    setHtml('itd-routeopt-inner',html);
}

// ── Cloud DB ──────────────────────────────────────────────────
function renderCloudProcesses(server,data){
    const bodyId=`itd-cloud-inner-${server}`;
    const badge=$(`itd-badge-${server}`);
    if(data.error){setHtml(bodyId,errorHtml(data.error));if(badge){badge.textContent='!';badge.style.background='var(--itd-danger)';}return;}
    if(badge) badge.textContent=data.count;
    if(!data.processes||data.processes.length===0){setHtml(bodyId,'<div class="itd-muted-text">No active connections.</div>');return;}
    let html=`<div class="itd-table-wrap"><table class="itd-table"><thead><tr><th>User</th><th>From</th><th>DB</th><th>Time</th><th>State</th><th>Command</th></tr></thead><tbody>`;
    for(const p of data.processes) html+=`<tr><td class="itd-code">${esc(p.user)}</td><td class="itd-muted-text">${esc(p.host)}</td><td>${esc(p.db)}</td><td>${p.time}s</td><td class="itd-muted-text">${esc(p.state)}</td><td class="itd-code" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${esc(p.command)}">${esc(p.command)}</td></tr>`;
    html+='</tbody></table></div>';
    setHtml(bodyId,html);
}
function renderCloudSearch(results){
    const el=$('itd-cloud-search-results');if(!el)return;
    el.style.display='block';
    const entries=Object.entries(results);
    if(entries.every(([,v])=>!v.error&&(!v||v.length===0))){el.innerHTML='<div class="itd-muted-text">No connections found.</div>';return;}
    let html='';
    for(const [server,rows] of entries){
        if(!rows||rows.length===0) continue;
        if(rows.error){html+=`<div class="itd-error">${server.toUpperCase()}: ${esc(rows.error)}</div>`;continue;}
        html+=`<h4 style="margin:10px 0 4px;font-size:12px">${server.toUpperCase()}</h4>
            <div class="itd-table-wrap"><table class="itd-table"><thead><tr><th>User</th><th>From</th><th>DB</th><th>Time</th><th>State</th></tr></thead><tbody>`;
        for(const p of rows) html+=`<tr><td class="itd-code">${esc(p.USER)}</td><td class="itd-muted-text">${esc(p.HOST)}</td><td>${esc(p.DB)}</td><td>${esc(p.TIME)}s</td><td class="itd-muted-text">${esc(p.STATE)}</td></tr>`;
        html+='</tbody></table></div>';
    }
    el.innerHTML=html||'<div class="itd-muted-text">No results.</div>';
}

// ── In-House Cloud Backup ──────────────────────────────────────
function renderCloudBackupForm(data){
    if(data.error){setHtml('itd-backup-inner',errorHtml(data.error));return;}
    const haulers=data.haulers||{}, users=data.users||{};
    const haulerLabelToIdx={};
    const haulerListOpts=Object.entries(haulers).map(([idx,h])=>{
        haulerLabelToIdx[h.label]=idx;
        return `<option data-idx="${idx}" value="${esc(h.label)}"></option>`;
    }).join('');
    const userOpts=Object.entries(users).map(([idx,name])=>`<option value="${idx}">${esc(name)}</option>`).join('');
    setHtml('itd-backup-inner',`
        <p class="itd-muted-text">Restores a copy of a cloud hauler's live database into a local <code>cloud_&lt;user&gt;</code> database on wizard. This drops and recreates the target database first.</p>
        <div class="itd-form-row" style="flex-direction:column;align-items:stretch;gap:10px;min-width:0">
            <label style="min-width:0;display:block">Hauler / cloud database
                <input type="text" id="itd-backup-hauler" list="itd-backup-hauler-list" placeholder="Type or choose a hauler…" autocomplete="off" style="display:block;width:100%;max-width:100%;min-width:0;box-sizing:border-box;margin-top:4px">
                <datalist id="itd-backup-hauler-list">${haulerListOpts}</datalist>
            </label>
            <label><input type="checkbox" id="itd-backup-skip-images" checked> Skip Images table</label>
            <label style="min-width:0;display:block">Restore into (existing wizard user)
                <select id="itd-backup-user" style="display:block;width:100% !important;max-width:100% !important;box-sizing:border-box !important;margin-top:4px !important;padding:6px 9px;border:1px solid #cbd5e1;border-radius:4px;background:#fff">
                    <option value="0">— Choose a user —</option>
                    ${userOpts}
                </select>
            </label>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button id="itd-backup-restore-btn" class="itd-btn itd-btn--danger">Restore Backup</button>
            </div>
        </div>
        <div id="itd-backup-progress" style="display:none;margin-top:10px">
            <div style="background:var(--c-border,#e5e7eb);border-radius:4px;height:8px;overflow:hidden">
                <div id="itd-backup-progress-fill" style="background:var(--c-cloud-acc,#2271b1);height:100%;width:0%;transition:width .3s ease"></div>
            </div>
            <div id="itd-backup-progress-label" class="itd-muted-text" style="margin-top:4px;font-size:12px"></div>
        </div>
        <div id="itd-backup-result" class="itd-result-box" style="display:none;margin-top:10px"></div>`);

    // Remember/restore the last "Restore into" selection per browser.
    const userSel=$('itd-backup-user');
    if(userSel){
        try{
            const remembered=localStorage.getItem('ivyCloudBackupUser');
            if(remembered){
                for(let i=0;i<userSel.options.length;i++){
                    if(userSel.options[i].text===remembered){userSel.selectedIndex=i;break;}
                }
            }
        }catch(e){}
        userSel.addEventListener('change',()=>{
            try{localStorage.setItem('ivyCloudBackupUser',userSel.options[userSel.selectedIndex]?.text||'');}catch(e){}
        });
    }

    const btn=$('itd-backup-restore-btn');
    if(btn){
        btn.addEventListener('click',()=>{
            const haulerInput=$('itd-backup-hauler');
            const haulerLabel=haulerInput?.value?.trim()||'';
            const haulerIdx=haulerLabelToIdx[haulerLabel];
            const user=$('itd-backup-user')?.value;
            if(haulerIdx===undefined){alert('Please choose a valid hauler from the list.');return;}
            if(!user||user==='0'){alert('Please select a user.');return;}
            const skipImages=$('itd-backup-skip-images')?.checked?'Y':'';
            btn.disabled=true;btn.textContent='Restoring…';
            runCloudBackupRestore(haulerIdx,user,skipImages).finally(()=>{btn.disabled=false;btn.textContent='Restore Backup';});
        });
    }

}
async function runCloudBackupRestore(haulerIdx,userIdx,skipImages){
    const track=$('itd-backup-progress'),fill=$('itd-backup-progress-fill'),label=$('itd-backup-progress-label');
    const resultEl=$('itd-backup-result');
    if(resultEl) resultEl.style.display='none';
    const setStage=(pct,text)=>{if(fill)fill.style.width=pct+'%';if(label)label.textContent=text;};
    if(track) track.style.display='block';
    setStage(2,'Starting…');
    try {
        const start=await ajax('itd_cloud_backup_start',{hauler:haulerIdx,user:userIdx,skip_images:skipImages});
        if(!start.success||!start.job_id) throw new Error(start.message||'Could not start the restore.');
        const jobId=start.job_id;

        // The restore itself now runs entirely on the server (see the
        // "Background restore job" section in cloud-backup.php) — this
        // loop just polls for progress, it isn't driving the work, so
        // the restore keeps going even if this tab reloads or closes.
        let job=null, pollCount=0;
        while(!job||job.status!=='done'){
            await new Promise(res=>setTimeout(res,1500));
            const st=await ajax('itd_cloud_backup_status',{job_id:jobId});
            if(!st.success) throw new Error(st.message||'Lost track of the restore job.');
            job=st.job;
            pollCount++;
            if(job.status==='starting'&&pollCount>=20){
                throw new Error('The restore never started running on the server after 30s. The background trigger this relies on may be blocked on this host — check with hosting/security settings, or ask about a different approach.');
            }
            setStage(job.percent??0,job.label||'Working…');
        }
        if(!job.success) throw new Error(job.message||'Restore failed.');
        renderCloudBackupResult(job.result&&Object.keys(job.result).length?job.result:{success:true,message:job.message});
    } catch(e){
        setStage(100,'Failed');
        renderCloudBackupResult({success:false,message:e.message});
    }
}
function renderCloudBackupResult(data){
    const el=$('itd-backup-result');if(!el)return;
    el.style.display='block';
    el.className=data.success?'itd-result-box itd-result-box--ok':'itd-result-box itd-result-box--error';
    if(data.success){
        el.innerHTML=`✓ ${esc(data.message)}<br>Hostname: ${esc(data.hostname)}<br>Username: ${esc(data.username)}<br>Password: ${esc(data.password)}`;
    } else {
        el.innerHTML=`⚠ ${esc(data.message)}`;
    }
}

// ── Collapsibles ──────────────────────────────────────────────
function initCollapsibles(){
    document.querySelectorAll('.itd-collapsible').forEach(header=>{
        header.addEventListener('click', e=>{
            // Don't fire if clicking the collapse button itself (handled separately)
            if(e.target.classList.contains('itd-collapse-btn')) return;
            toggleCollapsible(header);
        });
    });
    document.querySelectorAll('.itd-collapse-btn').forEach(btn=>{
        btn.addEventListener('click',()=>{
            const header=btn.closest('.itd-collapsible');
            if(header) toggleCollapsible(header);
        });
    });
}
function toggleCollapsible(header){
    const targetId=header.dataset.target;
    const body=document.getElementById(targetId);
    const btn=header.querySelector('.itd-collapse-btn');
    if(!body) return;
    const isOpen=body.style.display!=='none';
    body.style.display=isOpen?'none':'block';
    if(btn) btn.textContent=isOpen?'▶ Show':'▼ Hide';
    // Known Bugs only loads when opened (server caches it 15 min).
    if(!isOpen&&targetId==='itd-bugs-body-wrap'&&knownBugsStale()) loadKnownBugs(false);
}

// ── Known Bugs (on demand) ────────────────────────────────────
const BUGS_MAX_AGE=15*60*1000;
let _bugsLoadedAt=0,_bugsLoading=false;
function knownBugsStale(){return Date.now()-_bugsLoadedAt>=BUGS_MAX_AGE;}
function knownBugsOpen(){const b=$('itd-bugs-body-wrap');return !!b&&b.style.display!=='none';}
function loadKnownBugs(force){
    if(_bugsLoading) return;
    _bugsLoading=true;
    if(!_bugsLoadedAt) setHtml('itd-bugs-body',loadingHtml());
    const btn=$('itd-bugs-refresh'); if(btn){btn.disabled=true;btn.textContent='Refreshing…';}
    ajax('itd_known_bugs',force?{force:'1'}:{})
        .then(d=>{renderKnownBugs(d);_bugsLoadedAt=Date.now();})
        .catch(e=>setHtml('itd-bugs-body',errorHtml(e.message)))
        .finally(()=>{_bugsLoading=false;});
}
document.addEventListener('click',e=>{
    if(e.target&&e.target.id==='itd-bugs-refresh'){e.preventDefault();e.stopPropagation();loadKnownBugs(true);}
});

// ── Controls ──────────────────────────────────────────────────
function initControls(){
    // TeleRoute lookup — one Hauler ID runs both the license and activity
    // queries in parallel; each half renders on its own, so a slow or failed
    // one doesn't block the other.
    const trBtn=$('itd-tr-lookup-btn');
    const trInput=$('itd-tr-lookup-id');
    if(trBtn){
        const doTRLookup=()=>{
            const id=trInput?.value?.trim();if(!id||parseInt(id)<=0) return;
            trBtn.disabled=true;trBtn.textContent='…';
            $('itd-tr-results').style.display='block';
            setHtml('itd-tr-licenses-body',loadingHtml());
            setHtml('itd-activity-result',loadingHtml());
            const lic=ajax('itd_tr_licenses',{hauler_id:id})
                .then(d=>{
                    renderTRLicenseLookup(d);
                    // Pre-fill Release Licenses when every license is in use
                    // (still needs the Clear Licenses click + confirm).
                    const r=$('itd-reset-hauler-id');
                    if(d&&d.at_limit&&r) r.value=id;
                })
                .catch(e=>setHtml('itd-tr-licenses-body',errorHtml(e.message)));
            const act=ajax('itd_tr_activity',{hauler_id:id})
                .then(renderActivityResult)
                .catch(e=>renderActivityResult({error:e.message}));
            Promise.allSettled([lic,act]).finally(()=>{trBtn.disabled=false;trBtn.textContent='Look Up';});
        };
        trBtn.addEventListener('click',doTRLookup);
        trInput?.addEventListener('keydown',e=>{if(e.key==='Enter')doTRLookup();});
    }

    // License reset
    const resetBtn=$('itd-reset-lics-btn');
    if(resetBtn){
        resetBtn.addEventListener('click',()=>{
            const id=$('itd-reset-hauler-id')?.value?.trim();
            if(!id||parseInt(id)<=0)return;
            if(!confirm(`Reset all TeleRoute licenses for hauler #${id}?`))return;
            resetBtn.disabled=true;
            ajax('itd_reset_licenses',{hauler_id:id}).then(renderResetResult).catch(e=>renderResetResult({success:false,message:e.message})).finally(()=>resetBtn.disabled=false);
        });
    }

    // Bulk email lookup — one hauler DB ID at a time, only on request
    const bulkSearchBtn=$('itd-bulk-search-btn');
    const bulkInput=$('itd-bulk-search');
    if(bulkSearchBtn){
        bulkSearchBtn.addEventListener('click',()=>{
            const id=parseInt(bulkInput?.value||'',10);
            if(!id||id<=0){setHtml('itd-bulk-email-body','<div class="itd-muted-text">Enter a hauler DB ID.</div>');return;}
            bulkSearchBtn.disabled=true;
            setHtml('itd-bulk-email-body',loadingHtml());
            ajax('itd_bulk_email',{hauler_id:String(id)}).then(renderBulkEmail)
                .catch(e=>setHtml('itd-bulk-email-body',errorHtml(e.message)))
                .finally(()=>{bulkSearchBtn.disabled=false;});
        });
        bulkInput?.addEventListener('keydown',e=>{if(e.key==='Enter')bulkSearchBtn.click();});
    }

    // Cloud search
    const cloudSearchBtn=$('itd-cloud-search-btn');
    const cloudInput=$('itd-cloud-user-search');
    if(cloudSearchBtn){
        const doSearch=()=>{
            const username=cloudInput?.value?.trim();if(!username)return;
            cloudSearchBtn.disabled=true;cloudSearchBtn.textContent='…';
            $('itd-cloud-search-results').style.display='block';
            setHtml('itd-cloud-search-results',loadingHtml());
            ajax('itd_cloud_search',{username}).then(renderCloudSearch).catch(e=>setHtml('itd-cloud-search-results',errorHtml(e.message))).finally(()=>{cloudSearchBtn.disabled=false;cloudSearchBtn.textContent='Search';});
        };
        cloudSearchBtn.addEventListener('click',doSearch);
        cloudInput?.addEventListener('keydown',e=>{if(e.key==='Enter')doSearch();});
    }
}

// ── Load functions ────────────────────────────────────────────
// Everything (except Cloud Backup's form and the on-demand lookups)
// comes from ONE request — itd_dashboard_all — which the server caches for
// 60s and shares across every viewer. It used to be 11 requests per refresh,
// per open tab, each opening its own DB connection.
let _firstLoad=true;
let _inFlight=false;
let _lastLoad=0;

function showInitialLoading(){
    ['itd-email-summary-body','itd-routeopt-inner'].forEach(id=>setHtml(id,loadingHtml()));
}
function renderEverything(d){
    const s=d.server_status||{},t=d.tech_board||{};
    _serverData=s;_techData=t;
    renderServerStatus(s);renderTechBoard(t);
    renderPhoneStatus(d.phone_status||{});
    updateTheme(s,t);
    renderEmailPipeline(d.email_pipeline||{error:'No data.'});
    renderRouteOpt(d.routeopt||{error:'No data.'});
    const cloud=d.cloud||{};
    for(const [server,data] of Object.entries(cloud)) renderCloudProcesses(server,data||{error:'No data.',count:0});
    renderTimestamp();
}
function renderEverythingError(msg){
    // Only replace panels with an error on the very first load; after
    // that, keep showing the last good data rather than blanking the page.
    if(!_firstLoad) return;
    ['itd-email-summary-body','itd-routeopt-inner'].forEach(id=>setHtml(id,errorHtml(msg)));
}
function loadEverything(){
    if(_inFlight) return Promise.resolve(); // previous refresh still running — don't stack another on top
    _inFlight=true;
    if(_firstLoad) showInitialLoading();
    return ajax('itd_dashboard_all')
        .then(d=>{renderEverything(d);_firstLoad=false;})
        .catch(e=>{console.error('Dashboard load failed:',e);renderEverythingError(e.message);})
        .finally(()=>{_inFlight=false;_lastLoad=Date.now();});
}
function loadCloudBackup(){
    setHtml('itd-backup-inner',loadingHtml());
    ajax('itd_cloud_backup_options').then(renderCloudBackupForm).catch(e=>setHtml('itd-backup-inner',errorHtml(e.message)));
}

// ── Auto-refresh scheduler ────────────────────────────────────
// - Pauses while the tab is hidden / window minimized; refreshes right
//   away on return if the data is older than REFRESH_MS.
// - Stops after IDLE_MS with no mouse/keyboard/scroll/touch activity and
//   shows a "paused" note; any activity resumes it (and refreshes if stale).
// - Uses setTimeout chained after each load finishes, so a slow server
//   can't cause refreshes to stack.
const IDLE_MS=15*60*1000;
let _timer=null;
let _lastActivity=Date.now();
let _idlePaused=false;

function setPausedNote(show){
    let el=$('itd-paused-note');
    if(show&&!el){
        const ts=document.querySelector('#itd-root .itd-last-updated');
        if(!ts) return;
        el=document.createElement('span');
        el.id='itd-paused-note';
        el.className='itd-paused-note';
        el.textContent='Auto-refresh paused (inactive) — move the mouse to resume';
        ts.appendChild(el);
    } else if(!show&&el){
        el.remove();
    }
}
function clearTimer(){if(_timer){clearTimeout(_timer);_timer=null;}}
function scheduleNext(delay){
    clearTimer();
    if(document.hidden||_idlePaused) return;
    _timer=setTimeout(tick,Math.max(0,delay));
}
function tick(){
    _timer=null;
    if(document.hidden) return;
    if(Date.now()-_lastActivity>=IDLE_MS){
        _idlePaused=true;setPausedNote(true);return;
    }
    if(knownBugsOpen()&&knownBugsStale()) loadKnownBugs(false);
    loadEverything().finally(()=>scheduleNext(REFRESH_MS));
}
function resumeIfStale(){
    const age=Date.now()-_lastLoad;
    if(age>=REFRESH_MS) tick();
    else scheduleNext(REFRESH_MS-age);
}
function onActivity(){
    _lastActivity=Date.now();
    if(_idlePaused&&!document.hidden){
        _idlePaused=false;setPausedNote(false);
        resumeIfStale();
    }
}
function initAutoRefresh(){
    ['mousemove','keydown','scroll','click','touchstart'].forEach(ev=>
        window.addEventListener(ev,onActivity,{passive:true})
    );
    document.addEventListener('visibilitychange',()=>{
        if(document.hidden){clearTimer();return;}
        _lastActivity=Date.now();
        if(_idlePaused){_idlePaused=false;setPausedNote(false);}
        resumeIfStale();
    });
    // Belt and braces: kill the timer when the page is being unloaded.
    window.addEventListener('pagehide',clearTimer);
}

// ── Init ──────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded',()=>{
    initModal();
    initCollapsibles();
    initControls();
    initAutoRefresh();
    loadEverything().finally(()=>scheduleNext(REFRESH_MS));
    loadCloudBackup();
    const refreshBtn=$('itd-refresh-btn');
    if(refreshBtn){
        refreshBtn.addEventListener('click',()=>{
            refreshBtn.disabled=true;
            // Server cache still applies (max 60s old), so mashing this
            // can't hammer the DB servers.
            loadEverything().finally(()=>{refreshBtn.disabled=false;scheduleNext(REFRESH_MS);});
        });
    }
});