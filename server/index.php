<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_login_session();
header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
$nonce = base64_encode(random_bytes(16));
header("Content-Security-Policy: default-src 'self'; script-src 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['logout'])) { $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
  $ip = (string) $_SERVER['REMOTE_ADDR']; $c = cfg();
  $tries = (int) rows('SELECT COUNT(*) AS n FROM login_attempts WHERE ip = ? AND ts > ?', [$ip, now_ms() - 900000])[0]['n'];
  if ($tries >= 10) $err = 'Too many attempts. Try again in 15 minutes.';
  elseif (hash_equals($c['pass_hash'], hash_pbkdf2('sha256', (string) ($_POST['password'] ?? ''), $c['pass_salt'], 200000))) {
    session_regenerate_id(true); $_SESSION['ok'] = true;
    db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    header('Location: ./'); exit;
  } else { db()->prepare('INSERT INTO login_attempts (ip, ts) VALUES (?, ?)')->execute([$ip, now_ms()]); $err = 'Wrong password.'; }
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect x='4' width='8' height='16' rx='2' fill='%2326282b'/%3E%3Ccircle cx='8' cy='3.4' r='1.8' fill='%23dc3c3d'/%3E%3Ccircle cx='8' cy='8' r='1.8' fill='%23fbb315'/%3E%3Ccircle cx='8' cy='12.6' r='1.8' fill='%230aac23'/%3E%3C/svg%3E">
<title>Kigali Junction Monitor</title>
<style>
:root{color-scheme:light;--bg:#f4f5f6;--card:#fff;--ink:#191919;--mute:#5f6368;--line:#e2e4e7;--car:#257de0;--motorcycle:#f47230;--bus:#00b894;--truck:#f2a600;--good:#0aac23;--warn:#fbb315;--bad:#dc3c3d;--off:#cfd2d6}
@media (prefers-color-scheme:dark){:root{color-scheme:dark;--bg:#101112;--card:#191919;--ink:#efefef;--mute:#a3a6aa;--line:#303236;--car:#338ced;--motorcycle:#e76624;--bus:#00a888;--truck:#d28e05;--off:#43464b}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.45 system-ui,"Segoe UI",Roboto,sans-serif}
main{max-width:1180px;margin:0 auto;padding:20px 16px 48px}h1{font-size:21px;margin:0}h2{font-size:15px;margin:0 0 2px}
header{display:flex;flex-wrap:wrap;gap:10px 20px;align-items:center;justify-content:space-between;margin-bottom:14px}
.mute{color:var(--mute);font-size:13px}.card{background:var(--card);border:1px solid var(--line);border-radius:8px;padding:14px 16px;min-width:0}
.bar{display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-bottom:14px}label{font-size:13px;color:var(--mute);display:block}
select,button,input{font:inherit;color:inherit;background:var(--card);border:1px solid var(--line);border-radius:6px;padding:7px 10px;max-width:100%}button{cursor:pointer}
:focus-visible{outline:2px solid var(--car);outline-offset:2px}
.grid{display:grid;gap:12px;grid-template-columns:repeat(12,minmax(0,1fr));margin-bottom:12px}.s3{grid-column:span 3}.s4{grid-column:span 4}.s6{grid-column:span 6}.s8{grid-column:span 8}.s12{grid-column:span 12}
.num{font-size:27px;font-weight:650;line-height:1.2;margin:2px 0}.num small{font-size:14px;font-weight:400;color:var(--mute)}
.pill{display:inline-flex;gap:6px;align-items:center;font-size:13px}.dot{width:10px;height:10px;border-radius:50%;background:var(--off);flex:none}
.heads{display:flex;gap:28px;margin-top:10px}.head{display:flex;gap:10px;align-items:center}.lamps{background:#26282b;border-radius:6px;padding:6px;display:grid;gap:5px}.lamps i{width:18px;height:18px;border-radius:50%;background:#4a4d52}
.legend{display:flex;flex-wrap:wrap;gap:4px 14px;font-size:13px;color:var(--mute);margin:4px 0}.legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:6px}
svg{display:block;width:100%;height:auto;overflow:visible}svg text{fill:var(--mute);font-size:12px}
.wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;font-variant-numeric:tabular-nums}th,td{padding:7px 8px;border-bottom:1px solid var(--line);text-align:right}th:first-child,td:first-child{text-align:left}th{font-size:13px;color:var(--mute);font-weight:500}
.demo{background:#fff2cc;color:#3d2f00;border:1px solid #d9b84a;border-radius:8px;padding:10px 14px;margin-bottom:14px}
#tip{position:fixed;pointer-events:none;background:var(--ink);color:var(--card);font-size:13px;padding:7px 10px;border-radius:6px;display:none;z-index:9;white-space:pre-line}
.login{max-width:330px;margin:14vh auto}.login input,.login button{width:100%;margin-top:8px}
@media(max-width:860px){.s3{grid-column:span 6}.s4,.s6,.s8{grid-column:span 12}}
</style></head><body>
<?php if (!logged_in()): ?>
<main class="login"><form method="post" class="card"><h1>Kigali Junction Monitor</h1><label for="p" style="margin-top:12px">Password</label>
<input id="p" type="password" name="password" autocomplete="current-password" required autofocus><button>Log in</button>
<?php if ($err) echo '<p role="alert">' . htmlspecialchars($err) . '</p>'; ?></form></main></body></html>
<?php exit; endif; ?>
<main>
<header><div><h1>Kigali Junction Monitor</h1><div class="mute">Edge prototype on Raspberry Pi 5</div></div>
<div style="display:flex;gap:14px;align-items:center"><span class="pill" id="online" role="status"><i class="dot"></i>Connecting</span><form method="post"><button name="logout" value="1">Log out</button></form></div></header>
<div id="demo" class="demo" hidden><b>Test data.</b> This session was generated by demo.py. These are not measurements.</div>
<div id="empty" class="card" hidden>No data yet. Run <code>python3 demo.py</code> on the Pi or on your computer to test the connection.</div>
<div id="app" hidden>
<div class="bar"><div><label for="ses">Session</label><select id="ses"></select></div>
<div><label for="min">Period</label><select id="min"><option value="15">Last 15 minutes</option><option value="60" selected>Last hour</option><option value="360">Last 6 hours</option><option value="0">Whole session</option></select></div>
<div><label for="exp">Download CSV</label><select id="exp"><option value="">Choose data</option><option value="counts">Vehicle counts</option><option value="decisions">Control decisions</option><option value="sensors">Sensor readings</option><option value="health">Device health</option></select></div></div>
<div class="grid">
<section class="card s4"><h2>Signal state</h2><div class="mute" id="plan"></div><div class="heads" id="heads"></div></section>
<section class="card s8"><h2>Requirement checks</h2><div class="mute">For the selected period</div><div class="grid" id="req" style="margin:8px 0 0"></div></section>
<section class="card s3"><div class="mute">Vehicles counted</div><div class="num" id="k1"></div></section>
<section class="card s3"><div class="mute">Motorcycle share</div><div class="num" id="k2"></div></section>
<section class="card s3"><div class="mute">Weighted demand</div><div class="num" id="k3"></div></section>
<section class="card s3"><div class="mute">Pi temperature and memory</div><div class="num" id="k4"></div></section>
<section class="card s12"><h2>Vehicles by class</h2><div class="mute" id="flowsub"></div><div class="legend" id="lg1"></div><div id="flow"></div></section>
<section class="card s12"><h2>Counts by approach</h2><div class="wrap"><table id="tab"></table></div></section>
<section class="card s6"><h2>Green time by phase (s)</h2><div class="legend" id="lg2"></div><div id="green"></div></section>
<section class="card s6"><h2>Decision latency (ms)</h2><div class="mute">Slowest decision in each interval</div><div id="lat"></div></section>
<section class="card s12"><h2>Ambient conditions</h2><div class="mute">Uncalibrated sensors. CO and NO₂ show change since the start of the session and are not concentrations.</div>
<div class="grid" style="margin:10px 0 0"><div class="s3"><b>Temperature (°C)</b><div id="e1"></div></div><div class="s3"><b>Humidity (%)</b><div id="e2"></div></div><div class="s3"><b>CO response (%)</b><div id="e3"></div></div><div class="s3"><b>NO₂ response (%)</b><div id="e4"></div></div></div></section>
</div></div></main><div id="tip"></div>
<script nonce="<?= $nonce ?>">
const $=i=>document.getElementById(i),CL=['car','motorcycle','bus','truck'],NAME={car:'Car',motorcycle:'Motorcycle',bus:'Bus',truck:'Truck'};
const esc=s=>String(s).replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';'),num=(v,d=0)=>v==null||isNaN(v)?'–':(+v).toLocaleString('en',{maximumFractionDigits:d,minimumFractionDigits:d});
const fmt=(t,o)=>new Intl.DateTimeFormat('en-GB',{timeZone:'Africa/Kigali',...o}).format(+t),hm=t=>fmt(t,{hour:'2-digit',minute:'2-digit'}),dt=t=>fmt(t,{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'});
function nice(m){if(!(m>0))return 1;const p=10**Math.floor(Math.log10(m));return[1,2,2.5,5,10].map(k=>k*p).find(k=>k>=m)}
// One chart helper: stacked bars or lines, with a tooltip that also works by touch and keyboard.
function chart(id,D,rows,series,o={}){
  const el=$(id),W=Math.max(220,el.clientWidth),H=o.h||190,L=42,R=10,T=10,B=24,n=[];
  const get=(r,k)=>r[k]==null?null:+r[k];
  if(!rows.length){el.innerHTML='<p class="mute">No data in this period</p>';return}
  let lo=0,hi=0;
  if(o.stack)hi=Math.max(...rows.map(r=>series.reduce((a,s)=>a+(get(r,s.k)||0),0)));
  else{const v=rows.flatMap(r=>series.map(s=>get(r,s.k))).filter(x=>x!=null);hi=Math.max(...v,o.limit||-1e9);lo=o.zero?0:Math.min(...v);if(o.zero!==true){const p=(hi-lo)*.15||1;hi+=p;lo-=p}}
  const st=nice((hi-lo)/4);lo=Math.floor(lo/st)*st;hi=Math.ceil(hi/st)*st||1;
  const x0=D.from-D.from%D.bucket,x1=Math.max(x0+D.bucket,D.to),X=t=>L+(t-x0)/(x1-x0)*(W-L-R),Y=v=>T+(hi-v)/(hi-lo)*(H-T-B),bw=Math.max(1.5,X(x0+D.bucket)-X(x0)-2);
  for(let v=lo;v<=hi+st/1e6;v+=st)n.push(`<line x1="${L}" x2="${W-R}" y1="${Y(v)}" y2="${Y(v)}" stroke="var(--line)"/><text x="${L-6}" y="${Y(v)+4}" text-anchor="end">${num(v,st<1?1:0)}</text>`);
  const k=W<300?2:W<600?4:7,long=x1-x0>86400000;for(let i=0;i<k;i++){const t=x0+(x1-x0)*i/(k-1);n.push(`<text x="${X(t)}" y="${H-5}" text-anchor="${i==0?'start':i==k-1?'end':'middle'}">${long?fmt(t,{day:'numeric',month:'short'}):hm(t)}</text>`)}
  if(o.stack)rows.forEach(r=>{let a=0;series.forEach(s=>{const v=get(r,s.k)||0;if(!v)return;const y=Y(a+v),h=Math.max(.5,Y(a)-y-(a?1.5:0));n.push(`<rect x="${X(+r.t)+1}" y="${y}" width="${Math.min(bw,40)}" height="${h}" fill="${s.c}"/>`);a+=v})});
  else series.forEach(s=>{let d='',prev=null;rows.forEach(r=>{const v=get(r,s.k);if(v==null){prev=null;return}d+=(prev!=null&&r.t-prev<=D.bucket*1.5?'L':'M')+X(+r.t+D.bucket/2).toFixed(1)+' '+Y(v).toFixed(1);prev=+r.t});n.push(`<path d="${d}" fill="none" stroke="${s.c}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>`)});
  if(o.limit)n.push(`<line x1="${L}" x2="${W-R}" y1="${Y(o.limit)}" y2="${Y(o.limit)}" stroke="var(--ink)" stroke-dasharray="5 4"/><text x="${W-R}" y="${Y(o.limit)-5}" text-anchor="end">Limit ${num(o.limit)}</text>`);
  el.innerHTML=`<svg viewBox="0 0 ${W} ${H}" role="img" tabindex="0" aria-label="${esc(o.label||'')}">${n.join('')}<line class="x" y1="${T}" y2="${H-B}" stroke="var(--mute)" visibility="hidden"/></svg>`;
  const svg=el.firstChild,cr=svg.querySelector('.x'),tip=$('tip');let cur=rows.length-1;
  const show=(i,px,py)=>{cur=i;const r=rows[i],x=X(+r.t+D.bucket/2);cr.setAttribute('x1',x);cr.setAttribute('x2',x);cr.setAttribute('visibility','visible');
    tip.textContent=dt(r.t)+'\n'+series.map(s=>s.n+': '+num(r[s.k],o.d||0)+(o.u||'')).join('\n');tip.style.display='block';tip.style.left=Math.max(4,Math.min(innerWidth-tip.offsetWidth-8,px+12))+'px';tip.style.top=Math.max(4,py-tip.offsetHeight-10)+'px'};
  const hide=()=>{tip.style.display='none';cr.setAttribute('visibility','hidden')};
  svg.onpointermove=svg.onpointerdown=e=>{const b=svg.getBoundingClientRect(),t=x0+((e.clientX-b.left)/b.width*W-L)/(W-L-R)*(x1-x0)-D.bucket/2;let i=0;rows.forEach((r,j)=>{if(Math.abs(r.t-t)<Math.abs(rows[i].t-t))i=j});show(i,e.clientX,e.clientY)};
  svg.onpointerleave=svg.onblur=hide;
  svg.onkeydown=e=>{const s={ArrowLeft:-1,ArrowRight:1}[e.key];if(!s)return;e.preventDefault();const i=Math.max(0,Math.min(rows.length-1,cur+s)),b=svg.getBoundingClientRect();show(i,b.left+X(+rows[i].t)/W*b.width,b.top+40)};
}
const legend=(id,s)=>$(id).innerHTML=s.map(x=>`<span><i style="background:${x.c}"></i>${x.n}</span>`).join('');
const FL=CL.map(k=>({k,n:NAME[k],c:`var(--${k})`})),GR=[{k:'green1',n:'Phase 1 (north–south)',c:'var(--car)'},{k:'green2',n:'Phase 2 (east–west)',c:'var(--motorcycle)'}];legend('lg1',FL);legend('lg2',GR);
let last=null,seq=0;
function draw(D){last=D;
  $('empty').hidden=!D.empty;$('app').hidden=!!D.empty;if(D.empty){$('online').innerHTML='<i class="dot"></i>No device yet';return}
  const h=D.latest,age=(D.now-h.ts)/1000,on=age<30;
  $('online').innerHTML=`<i class="dot" style="background:var(--${on?'good':'bad'})"></i>${on?'Online':'Offline, last seen '+dt(h.ts)}`;
  $('demo').hidden=!D.session.startsWith('demo');
  const sel=$('ses');if(document.activeElement!==sel){sel.innerHTML=D.sessions.map(s=>`<option value="${esc(s.session)}">${esc(s.session)} (${dt(s.first_ts)})</option>`).join('');sel.value=D.session}
  const d=D.decision;$('plan').textContent=d?`${d.plan==='fallback'?'Fixed plan (no camera data)':'Plan '+esc(d.plan)}, cycle ${num(d.cycle_s)} s`:'No decision yet';
  $('heads').innerHTML=[['Phase 1',h.signal1,'green1_s'],['Phase 2',h.signal2,'green2_s']].map(([n,s,g])=>{s=on?s:null;return`<div class="head"><div class="lamps">${[['red','bad'],['amber','warn'],['green','good']].map(([c,v])=>`<i${s===c?` style="background:var(--${v})"`:''}></i>`).join('')}</div><div><b>${n}</b><br>${s?s[0].toUpperCase()+s.slice(1):'No signal'}<div class="mute">Green ${d?num(d[g]):'–'} s</div></div></div>`}).join('');
  const L=D.latency,S=D.sensorlog,F=D.fps,req=[['R1 Processing rate',F.mean==null?null:F.mean>=5,num(F.mean,1),'fps',`Target 5 or more. Lowest ${num(F.low,1)}`],['R2 Latency, 95th percentile',L.p95==null?null:L.p95<=1000,num(L.p95),'ms','Target 1,000 or less'],['R5 Sensor records',S.pct>=95,num(S.pct,1),'%',`Target 95 or more. ${num(S.valid)} of ${num(S.expected)}`]];
  $('req').innerHTML=req.map(([n,ok,v,u,t])=>`<div class="s4"><div class="mute">${n}</div><div class="num">${v} <small>${u}</small></div><span class="pill"><i class="dot" style="background:var(--${ok==null?'off':ok?'good':'bad'})"></i>${ok==null?'No data':ok?'✓ Met':'✕ Not met'}</span><div class="mute">${t}</div></div>`).join('');
  const A=D.approaches,sum=k=>A.reduce((a,r)=>a+ +r[k],0),tot=CL.reduce((a,k)=>a+sum(k),0);
  $('k1').textContent=num(tot);$('k2').innerHTML=tot?num(100*sum('motorcycle')/tot,1)+' <small>%</small>':'–';$('k3').innerHTML=num(sum('pcu'))+' <small>PCU</small>';$('k4').innerHTML=`${num(h.cpu_temp)} <small>°C</small> ${num(h.mem_pct)} <small>%</small>`;
  const row=(n,f)=>`<tr><td>${n}</td>${CL.map(k=>`<td>${num(f(k))}</td>`).join('')}<td>${num(CL.reduce((a,k)=>a+ +f(k),0))}</td><td>${num(f('pcu'),1)}</td></tr>`;
  $('tab').innerHTML=`<thead><tr><th>Approach</th>${CL.map(k=>`<th>${NAME[k]}</th>`).join('')}<th>All vehicles</th><th>PCU</th></tr></thead><tbody>${A.map(r=>row(esc(r.approach),k=>r[k])).join('')}${row('<b>Total</b>',sum)}</tbody>`;
  $('flowsub').textContent=`Vehicles per ${D.bucket<3600000?D.bucket/60000+' minute'+(D.bucket>60000?'s':''):D.bucket/3600000+' hour'+(D.bucket>3600000?'s':'')}, all approaches`;
  chart('flow',D,D.flow,FL,{stack:1,h:230,label:'Vehicles by class over time'});chart('green',D,D.control,GR,{zero:true,d:1,u:' s',label:'Green time by phase'});
  chart('lat',D,D.control,[{k:'latency',n:'Latency',c:'var(--car)'}],{zero:true,limit:1000,u:' ms',label:'Decision latency'});
  [['e1','temp','Temperature',' °C'],['e2','hum','Humidity',' %'],['e3','co','CO',' %'],['e4','no2','NO₂',' %']].forEach(([i,k,n,u])=>chart(i,D,D.env,[{k,n,c:'var(--car)'}],{h:140,d:1,u,label:n}));
}
async function load(first){const q=++seq,p=new URLSearchParams({minutes:$('min').value});if(!first&&$('ses').value&&picked)p.set('session',$('ses').value);
  try{const r=await fetch('api/data.php?'+p,{cache:'no-store'});if(r.status===401){location.reload();return}if(!r.ok)throw 0;const D=await r.json();if(q===seq&&$('tip').style.display!=='block')draw(D)}
  catch(e){if(q===seq)$('online').innerHTML='<i class="dot" style="background:var(--warn)"></i>Cannot reach the server'}}
let picked=false;$('ses').onchange=()=>{picked=$('ses').selectedIndex>0;$('ses').blur();load()};$('min').onchange=()=>load();
$('exp').onchange=e=>{if(e.target.value)location.href='api/export.php?'+new URLSearchParams({table:e.target.value,session:last.session});e.target.value=''};
let rt;addEventListener('resize',()=>{clearTimeout(rt);rt=setTimeout(()=>last&&draw(last),150)});
load(true);setInterval(()=>document.hidden||load(),5000);document.addEventListener('visibilitychange',()=>document.hidden||load());
</script></body></html>
