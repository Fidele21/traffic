<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
$u = begin_private();
head(site_name());
$files = ['counts' => ['Vehicle counts', 'By class and approach', 'car'], 'decisions' => ['Signal decisions', 'Plan, green times and latency', 'light'], 'sensors' => ['Sensor readings', 'Temperature, humidity and gas', 'temp'], 'health' => ['Device health', 'Frames per second, heat, memory', 'chip']];
$menu = '<details class="menu"><summary class="btn main">' . icon('down') . 'Export' . icon('turn') . '</summary><div class="drop">';
foreach ($files as $k => [$n, $d, $i]) $menu .= "<a data-table=\"$k\" href=\"api/export.php?table=$k\">" . icon($i) . "<span>$n<small>$d (CSV)</small></span></a>";
$menu .= '<hr><button type="button" id="print">' . icon('print') . '<span>Print or save as PDF<small>The page as you see it now</small></span></button></div></details>';
top($u, 'dash', 'Dashboard', ['now' => 'Junction now', 'traffic' => 'Traffic', 'control' => 'Signal control', 'environment' => 'Environment'],
  '<span class="pill" id="online" role="status"><i class="dot"></i>Connecting</span>', $menu);
?>
<div id="demo" class="notice" hidden><?= icon('warn') ?><span><b>Test data.</b> This session was made by demo.py. These are not measurements.</span></div>
<div id="empty" class="card" hidden><h2>No data yet</h2><p><?= $u['role'] === 'admin' ? 'Add your Raspberry Pi and copy its key file to it. Data appears here a few seconds after it starts.</p><a class="btn main" href="admin.php#devices">Add a device' . '</a>' : 'The junction has not sent any data. This page updates by itself when it does.</p>' ?></div>
<div id="app" hidden>
<div class="bar"><select id="ses" aria-label="Session"></select>
<div class="seg" role="radiogroup" aria-label="Period"><?php foreach (['15' => '15 min', '60' => '1 hour', '360' => '6 hours', '0' => 'All'] as $v => $n) echo "<label><input type=\"radio\" name=\"min\" value=\"$v\"" . ($v == 60 ? ' checked' : '') . "><span>$n</span></label>"; ?></div></div>
<div class="grid block" id="now">
<section class="card s6 jcard" id="jcard"><div class="head"><div><h2>Junction now</h2><div class="mute" id="plan"></div></div><button type="button" id="full" aria-pressed="false"><?= icon('full') ?><span>Full view</span></button></div>
<?= vehicle_shapes() . junction('', '', true) ?>
<div class="types"><?php foreach (VEHICLES as $v => $n) echo "<div style=\"color:var(--$v)\"><svg width=\"34\" height=\"22\" aria-hidden=\"true\"><use href=\"#v-$v\"/></svg><span><b data-type=\"all-$v\">–</b><small>$n</small></span></div>"; ?></div>
<div class="phase" id="heads"></div></section>
<div class="s6 stack"><section class="card kpis"><div><div class="mute">Vehicles counted</div><div class="num" id="k1"></div></div><div><div class="mute">Motorcycle share</div><div class="num" id="k2"></div></div><div><div class="mute">Weighted demand</div><div class="num" id="k3"></div></div><div><div class="mute">Pi heat and memory</div><div class="num" id="k4"></div></div></section>
<section class="card checks"><h2>Requirement checks</h2><div class="mute">Measured over the selected period</div><div id="req"></div></section></div></div>
<div class="grid block" id="traffic"><section class="card s12"><h2>Vehicles by class</h2><div class="mute" id="flowsub"></div><div class="legend" id="lg1"></div><div class="plot" id="flow"></div></section>
<section class="card s12"><h2>Counts by approach</h2><div class="wrap"><table id="tab"></table></div></section></div>
<div class="grid block" id="control"><section class="card s6"><h2>Green time by phase</h2><div class="mute">Seconds per cycle</div><div class="legend" id="lg2"></div><div class="plot" id="green"></div></section>
<section class="card s6"><h2>Decision latency</h2><div class="mute">Slowest decision in each interval, in milliseconds</div><div class="plot" id="lat"></div></section></div>
<section class="card" id="environment"><h2>Environment</h2><div class="mute">Uncalibrated sensors. CO and NO₂ show change since the start of the session and are not concentrations.</div>
<div class="grid" style="margin-top:16px"><div class="s3"><h3>Temperature (°C)</h3><div class="plot" id="e1"></div></div><div class="s3"><h3>Humidity (%)</h3><div class="plot" id="e2"></div></div><div class="s3"><h3>CO response (%)</h3><div class="plot" id="e3"></div></div><div class="s3"><h3>NO₂ response (%)</h3><div class="plot" id="e4"></div></div></div></section>
</div><div id="tip"></div>
<script nonce="<?= nonce() ?>">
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
  const x0=D.from-D.from%D.bucket,x1=x0+Math.max(1,Math.ceil((D.to-x0)/D.bucket))*D.bucket,X=t=>L+(t-x0)/(x1-x0)*(W-L-R),Y=v=>T+(hi-v)/(hi-lo)*(H-T-B),bw=Math.max(1.5,X(x0+D.bucket)-X(x0)-2);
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
  const sel=$('ses');if(document.activeElement!==sel){sel.innerHTML=D.sessions.map(s=>`<option value="${esc(s.session)}">${esc(s.session)}, ${dt(s.first_ts)}</option>`).join('');sel.value=D.session}
  const d=D.decision;const per={15:'last 15 minutes',60:'last hour',360:'last 6 hours',0:'whole session'}[document.querySelector('[name=min]:checked').value];$('plan').textContent=(d?`${d.plan==='fallback'?'Fixed plan (no camera data)':'Plan '+esc(d.plan)}, cycle ${num(d.cycle_s)} s`:'No decision yet')+'. Vehicles counted in the '+per+'.';
  const sig=[on?h.signal1:null,on?h.signal2:null];
  document.querySelectorAll('[data-head]').forEach(x=>x.setAttribute('class',sig[x.dataset.head-1]||''));
  document.querySelectorAll('[data-stop]').forEach(x=>x.setAttribute('class','stop '+(sig[x.dataset.stop-1]||'')));
  document.querySelectorAll('[data-count]').forEach(x=>{const r=D.approaches.find(a=>a.approach===x.dataset.count);x.textContent=r?num(CL.reduce((a,k)=>a+ +r[k],0)):'–'});
  document.querySelectorAll('[data-type]').forEach(x=>{const [a,k]=x.dataset.type.split('-'),r=D.approaches.filter(q=>a==='all'||q.approach===a);x.textContent=r.length?num(r.reduce((s,q)=>s+ +q[k],0)):'–'});
  $('heads').innerHTML=[['Phase 1, north–south','green1_s'],['Phase 2, east–west','green2_s']].map(([n,g],i)=>`<div><h3>${n}</h3><span class="pill"><i class="dot" style="background:var(--${{red:'bad',amber:'warn',green:'good'}[sig[i]]||'off'})"></i>${sig[i]?sig[i][0].toUpperCase()+sig[i].slice(1):'No signal'}</span><div class="mute">Green ${d?num(d[g]):'–'} s of each cycle</div></div>`).join('');
  const L=D.latency,S=D.sensorlog,F=D.fps,req=[['R1 Processing rate',F.mean==null?null:F.mean>=5,num(F.mean,1),'fps',`Target 5 or more. Lowest ${num(F.low,1)}`],['R2 Latency, 95th percentile',L.p95==null?null:L.p95<=1000,num(L.p95),'ms','Target 1,000 or less'],['R5 Sensor records',S.pct>=95,num(S.pct,1),'%',`Target 95 or more. ${num(S.valid)} of ${num(S.expected)}`]];
  $('req').innerHTML=req.map(([n,ok,v,u,t])=>`<div class="check"><div><h3>${n}</h3><div class="mute">${t}</div></div><div class="num">${v} <small>${u}</small></div><span class="tag ${ok==null?'':ok?'good':'bad'}">${ok==null?'No data':ok?'✓ Met':'✕ Not met'}</span></div>`).join('');
  const A=D.approaches,sum=k=>A.reduce((a,r)=>a+ +r[k],0),tot=CL.reduce((a,k)=>a+sum(k),0);
  $('k1').textContent=num(tot);$('k2').innerHTML=tot?num(100*sum('motorcycle')/tot,1)+' <small>%</small>':'–';$('k3').innerHTML=num(sum('pcu'))+' <small>PCU</small>';$('k4').innerHTML=`${num(h.cpu_temp)} <small>°C</small> ${num(h.mem_pct)} <small>%</small>`;
  const row=(n,f)=>`<tr><td>${n}</td>${CL.map(k=>`<td>${num(f(k))}</td>`).join('')}<td>${num(CL.reduce((a,k)=>a+ +f(k),0))}</td><td>${num(f('pcu'),1)}</td></tr>`;
  $('tab').innerHTML=`<thead><tr><th>Approach</th>${CL.map(k=>`<th>${NAME[k]}</th>`).join('')}<th>All vehicles</th><th>PCU</th></tr></thead><tbody>${[...A].sort((a,b)=>'NESW'.indexOf(a.approach)-'NESW'.indexOf(b.approach)).map(r=>row(esc({N:'North',E:'East',S:'South',W:'West'}[r.approach]||r.approach),k=>r[k])).join('')}${row('Total',sum).replace('<tr>','<tr class="sum">')}</tbody>`;
  $('flowsub').textContent=`Vehicles per ${D.bucket<3600000?D.bucket/60000+' minute'+(D.bucket>60000?'s':''):D.bucket/3600000+' hour'+(D.bucket>3600000?'s':'')}, all approaches`;
  chart('flow',D,D.flow,FL,{stack:1,h:230,label:'Vehicles by class over time'});chart('green',D,D.control,GR,{zero:true,d:1,u:' s',label:'Green time by phase'});
  chart('lat',D,D.control,[{k:'latency',n:'Latency',c:'var(--car)'}],{zero:true,limit:1000,h:226,u:' ms',label:'Decision latency'});
  [['e1','temp','Temperature',' °C'],['e2','hum','Humidity',' %'],['e3','co','CO',' %'],['e4','no2','NO₂',' %']].forEach(([i,k,n,u])=>chart(i,D,D.env,[{k,n,c:'var(--car)'}],{h:140,d:1,u,label:n}));
}
async function load(first){const q=++seq,p=new URLSearchParams({minutes:document.querySelector('[name=min]:checked').value});if(!first&&$('ses').value&&picked)p.set('session',$('ses').value);
  try{const r=await fetch('api/data.php?'+p,{cache:'no-store'});if(r.status===401){location.reload();return}if(!r.ok)throw 0;const D=await r.json();if(q===seq&&$('tip').style.display!=='block')draw(D)}
  catch(e){if(q===seq)$('online').innerHTML='<i class="dot" style="background:var(--warn)"></i>Cannot reach the server'}}
let picked=false;$('ses').onchange=()=>{picked=$('ses').selectedIndex>0;$('ses').blur();load()};document.querySelectorAll('[name=min]').forEach(r=>r.onchange=()=>load());
document.querySelectorAll('[data-table]').forEach(a=>a.onclick=()=>{if(last)a.href='api/export.php?'+new URLSearchParams({table:a.dataset.table,session:last.session})});$('print').onclick=()=>{document.querySelector('details.menu[open]').open=false;print()};
// Full view: the browser's full screen where allowed, otherwise the whole window.
const jc=$('jcard'),fb=$('full'),setFull=on=>{jc.classList.toggle('full',on);document.body.classList.toggle('still',on);fb.lastChild.textContent=on?'Exit full view':'Full view';fb.setAttribute('aria-pressed',on)};
fb.onclick=()=>{const on=!jc.classList.contains('full');setFull(on);if(on)jc.requestFullscreen?.().catch(()=>{});else if(document.fullscreenElement)document.exitFullscreen()};
document.addEventListener('fullscreenchange',()=>document.fullscreenElement||setFull(false));addEventListener('keydown',e=>e.key==='Escape'&&!document.fullscreenElement&&setFull(false));
let rt;addEventListener('resize',()=>{clearTimeout(rt);rt=setTimeout(()=>last&&draw(last),150)});
load(true);setInterval(()=>document.hidden||load(),5000);document.addEventListener('visibilitychange',()=>document.hidden||load());
</script>
<?php foot();
