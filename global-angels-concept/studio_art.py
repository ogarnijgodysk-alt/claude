"""Replace the 3D model with the Tsavo water-harvesting illustration and
animate it: rain, water running down the swales, pond ripples, heat, night,
the build loop. The four mode tabs zoom in and switch the animation."""
import sys, io, base64, pathlib
from PIL import Image
art, page = sys.argv[1], sys.argv[2]
im = Image.open(art).convert("RGB")
buf = io.BytesIO(); im.save(buf, "WEBP", quality=84, method=6)
pathlib.Path("assets/tsavo-water-system.webp").write_bytes(buf.getvalue())
uri = "data:image/webp;base64," + base64.b64encode(buf.getvalue()).decode()
s = pathlib.Path(page).read_text(encoding="utf-8")
def rep(a, b):
    global s
    assert s.count(a) == 1, (a[:50], s.count(a)); s = s.replace(a, b)

FLOWS = ["M330,413 L800,690", "M600,445 L1000,720", "M700,407 L1180,695", "M790,343 L1250,665", "M930,374 L1150,503"]
SVG = '''<svg class="sa-fx" id="saFx" viewBox="0 0 1672 941" preserveAspectRatio="none" aria-hidden="true">
  <defs>
    <filter id="saBlur" filterUnits="userSpaceOnUse" x="0" y="100" width="800" height="400"><feGaussianBlur stdDeviation="16"/></filter>
    <filter id="saSoft" x="-20%%" y="-20%%" width="140%%" height="140%%"><feGaussianBlur stdDeviation="1.6"/></filter>
    <radialGradient id="saSun"><stop offset="0" stop-color="#FFF3C4" stop-opacity=".95"/><stop offset="1" stop-color="#FFD98A" stop-opacity="0"/></radialGradient>
  </defs>
  <circle class="sa-sun" cx="1225" cy="160" r="150" fill="url(#saSun)"/>
  <rect class="sa-dry" width="1672" height="941" fill="#B4783A"/>
  <rect class="sa-lush" width="1672" height="941" fill="#3F9A55"/>
  <rect class="sa-night" width="1672" height="941" fill="#0A1240"/>
  <g class="sa-glow"><g filter="url(#saBlur)"><ellipse cx="450" cy="362" rx="135" ry="34" fill="#FFB347"/><ellipse cx="212" cy="252" rx="88" ry="17" fill="#FFB347"/><ellipse cx="335" cy="205" rx="34" ry="9" fill="#FFB347"/></g></g>
  <g class="sa-heat" fill="none" stroke="#FF9A3C" stroke-width="5" filter="url(#saSoft)"><ellipse cx="450" cy="300" rx="215" ry="60"/><ellipse cx="450" cy="300" rx="215" ry="60"/><ellipse cx="450" cy="300" rx="215" ry="60"/></g>
  <g class="sa-flow" fill="none" stroke="#D9F6FF" stroke-width="7" stroke-linecap="round" filter="url(#saSoft)">%s</g>
  <g class="sa-runoff" fill="none" stroke="#E9B27A" stroke-width="6" stroke-linecap="round" filter="url(#saSoft)"><path d="M420,470 L640,930"/><path d="M640,440 L880,930"/><path d="M860,400 L1120,930"/><path d="M1060,380 L1340,900"/><path d="M1240,400 L1520,860"/></g>
  <g class="sa-rip" fill="none" stroke="#fff" stroke-width="3"><ellipse cx="770" cy="440" rx="50" ry="17"/><ellipse cx="770" cy="440" rx="50" ry="17"/><ellipse cx="1195" cy="405" rx="130" ry="38"/><ellipse cx="1195" cy="405" rx="130" ry="38"/><ellipse cx="1195" cy="405" rx="130" ry="38"/></g>
  <g class="sa-fill"><ellipse cx="770" cy="440" rx="58" ry="20" fill="#7FE3F5"/><ellipse cx="1195" cy="405" rx="150" ry="44" fill="#7FE3F5"/></g>
  <g class="sa-grey" fill="#63E6D6" filter="url(#saSoft)">%s</g>
  <g class="sa-seep" fill="#BFEFFF">%s</g>
  <g class="sa-loop">
    <g class="lp lp0"><ellipse class="sa-ring" cx="770" cy="440" rx="74" ry="28"/><g class="sa-tag" transform="translate(770,372)"><rect x="-92" y="-20" width="184" height="36" rx="18"/><text y="5">1 · Dig the earth</text></g>
      <g fill="#C98A4E">%s</g></g>
    <g class="lp lp1"><ellipse class="sa-ring" cx="450" cy="300" rx="215" ry="150"/><g class="sa-tag" transform="translate(450,118)"><rect x="-118" y="-20" width="236" height="36" rx="18"/><text y="5">2 · Stack the earthbags</text></g>
      <g fill="none" stroke="#FFE2A8" stroke-width="6" stroke-linecap="round" class="sa-stack"><path d="M262,378 Q450,440 640,378"/><path d="M285,326 Q450,380 615,326"/><path d="M312,280 Q450,326 590,280"/><path d="M345,238 Q450,274 556,238"/><path d="M380,198 Q450,224 520,198"/></g></g>
    <g class="lp lp2"><ellipse class="sa-ring" cx="770" cy="440" rx="74" ry="28"/><g class="sa-tag" transform="translate(770,372)"><rect x="-112" y="-20" width="224" height="36" rx="18"/><text y="5">3 · The pit fills as a tank</text></g>
      <g fill="#8FE9FF">%s</g></g>
  </g>
  <g class="sa-rain" id="saRainCloud" stroke="#E6F7FF" stroke-width="2.4" stroke-linecap="round"></g>
  <g class="sa-rain sa-rain-all" id="saRainAll" stroke="#E6F7FF" stroke-width="2.6" stroke-linecap="round"></g>
</svg>''' % (
    "".join('<path d="%s" style="--d:%.1fs"/>' % (d, i * .35) for i, d in enumerate(FLOWS)),
    "".join('<circle r="7"><animateMotion dur="3.4s" begin="%.2fs" repeatCount="indefinite" path="M560,405 Q640,430 700,438 T770,442"/></circle>' % (i * .42) for i in range(8)),
    "".join('<circle r="5" cx="%d" cy="792"><animate attributeName="cy" values="792;884" dur="1.9s" begin="%.2fs" repeatCount="indefinite"/><animate attributeName="opacity" values="0;1;1;0" dur="1.9s" begin="%.2fs" repeatCount="indefinite"/></circle>' % (x, i * .3, i * .3) for i, x in enumerate([372, 425, 478, 530, 578, 400, 452, 505, 555])),
    "".join('<circle r="8"><animateMotion dur="2.2s" begin="%.2fs" repeatCount="indefinite" path="M770,440 Q660,300 500,330"/></circle>' % (i * .44) for i in range(5)),
    "".join('<circle r="7"><animateMotion dur="2s" begin="%.2fs" repeatCount="indefinite" path="M560,360 Q680,330 770,436"/></circle>' % (i * .33) for i in range(6)),
)

rep('<script src="https://unpkg.com/three@0.128.0/build/three.min.js"></script>', "")
rep('<div class="studio-hint">Drag to rotate · scroll is free</div>', '<div class="studio-scene" id="studioScene"><img class="studio-art" id="studioArt" alt="Illustration of the Tsavo water harvesting system: earth domes, contour swales and storage ponds on a hillside" src="%s">%s</div><div class="studio-hint">Choose a mode · drag to look around</div>' % (uri, SVG))
rep('<button type="button" id="studioAuto" class="active" aria-pressed="true">Auto-rotate</button>', '<button type="button" id="studioAuto" hidden>Auto-rotate</button>')
rep("Tsavo Eco-Engineering 3D Studio", "Tsavo Eco-Engineering Studio")
rep("Walk the hillside <em>in three dimensions</em>", "Walk the hillside, <em>system by system</em>")
rep("Drag to orbit the Marungu Hills. Switch the four engineering modes to see thermal mass, the zero-waste pit, grey water and the six swales.", "Switch the four engineering modes to watch thermal mass, the zero-waste pit, grey water and the swales at work.")
CSS = '''
/* animated illustration in place of the 3D model */
.studio-stage{min-height:0!important;aspect-ratio:1672/941;overflow:hidden;cursor:grab}
.studio-stage.grab{cursor:grabbing}
.studio-stage canvas{display:none!important}
.studio-scene{position:absolute;inset:0;transform-origin:0 0;transition:transform 1.5s cubic-bezier(.2,.7,.1,1);will-change:transform}
.studio-stage.grab .studio-scene{transition:none}
.studio-art{position:absolute;inset:0;width:100%;height:100%;user-select:none;-webkit-user-drag:none;transition:filter 1.2s ease}
.sa-fx{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
.sa-fx>*{transition:opacity 1s ease}
.sa-sun{animation:saSun 5s ease-in-out infinite;transform-box:fill-box;transform-origin:center}
@keyframes saSun{0%,100%{opacity:.35;scale:.9}50%{opacity:.75;scale:1.12}}
.sa-night,.sa-glow,.sa-heat,.sa-runoff,.sa-fill,.sa-grey,.sa-seep,.sa-loop,.sa-rain-all,.sa-dry,.sa-lush{opacity:0}
.sa-dry,.sa-lush{mix-blend-mode:soft-light}
.sa-flow{opacity:.5}
.sa-flow path{stroke-dasharray:26 64;animation:saFlow 1.5s linear infinite;animation-delay:var(--d)}
@keyframes saFlow{to{stroke-dashoffset:-90}}
.sa-runoff path{stroke-dasharray:40 50;animation:saFlow .55s linear infinite}
.sa-rip ellipse{transform-box:fill-box;transform-origin:center;animation:saRip 3.2s ease-out infinite;opacity:0}
.sa-rip ellipse:nth-child(2){animation-delay:1.6s}.sa-rip ellipse:nth-child(4){animation-delay:1.05s}.sa-rip ellipse:nth-child(5){animation-delay:2.1s}
@keyframes saRip{0%{scale:.15;opacity:.9}100%{scale:1;opacity:0}}
.sa-heat ellipse{transform-box:fill-box;transform-origin:center;animation:saHeat 3.6s ease-out infinite;opacity:0}
.sa-heat ellipse:nth-child(2){animation-delay:1.2s}.sa-heat ellipse:nth-child(3){animation-delay:2.4s}
@keyframes saHeat{0%{translate:0 70px;scale:1.12;opacity:0}25%{opacity:.75}100%{translate:0 -190px;scale:.55;opacity:0}}
.sa-fx.night .sa-glow{animation:saGlow 2.8s ease-in-out infinite}
@keyframes saGlow{0%,100%{opacity:.7}50%{opacity:1}}
.studio-stage .studio-hint{top:auto;bottom:12px}
.sa-rain line{animation:saRain .75s linear infinite;animation-delay:var(--d);opacity:0}
@keyframes saRain{0%{translate:0 0;opacity:0}15%{opacity:.85}100%{translate:-34px 230px;opacity:0}}
.sa-fill{animation:saFill 2.4s ease-in-out infinite}
@keyframes saFill{0%,100%{filter:brightness(1)}50%{filter:brightness(1.3)}}
.lp{opacity:0;transition:opacity .7s ease}
.sa-ring{fill:none;stroke:#F2D58E;stroke-width:5;stroke-dasharray:14 12;animation:saRing 9s linear infinite}
@keyframes saRing{to{stroke-dashoffset:-260}}
.sa-tag rect{fill:rgba(14,19,36,.86);stroke:#D6BA73;stroke-width:1.5}
.sa-tag text{fill:#F7EFD9;font:600 17px Jost,system-ui,sans-serif;text-anchor:middle}
.sa-stack path{stroke-dasharray:1;stroke-dashoffset:1;animation:saStack 2.6s ease-out infinite}
.sa-stack path:nth-child(2){animation-delay:.3s}.sa-stack path:nth-child(3){animation-delay:.6s}.sa-stack path:nth-child(4){animation-delay:.9s}.sa-stack path:nth-child(5){animation-delay:1.2s}
@keyframes saStack{0%{stroke-dashoffset:1;opacity:0}20%{opacity:1}60%{stroke-dashoffset:0;opacity:1}100%{stroke-dashoffset:0;opacity:0}}
/* states */
.sa-fx[data-mode=thermal]:not(.night):not(.cut) .sa-heat{opacity:1}
.sa-fx.night .sa-night{opacity:.58}.sa-fx.night .sa-glow{opacity:.95}.sa-fx.night .sa-sun{opacity:0;animation:none}
.sa-fx.cut .sa-seep{opacity:1}
.sa-fx[data-mode=loop] .sa-loop{opacity:1}.sa-fx[data-mode=loop] .sa-flow{opacity:.15}
.sa-fx[data-mode=loop][data-step="0"] .lp0,.sa-fx[data-mode=loop][data-step="1"] .lp1,.sa-fx[data-mode=loop][data-step="2"] .lp2{opacity:1}
.sa-fx[data-mode=loop][data-step="2"] .sa-fill{opacity:.5}
.sa-fx[data-mode=grey] .sa-grey{opacity:1}.sa-fx[data-mode=grey] .sa-flow{opacity:.8}
.sa-fx[data-mode=swales] .sa-flow{opacity:.85}
.sa-fx[data-mode=swales].rain .sa-rain-all{opacity:1}.sa-fx[data-mode=swales].rain .sa-fill{opacity:.55}.sa-fx[data-mode=swales].rain .sa-lush{opacity:.5}
.sa-fx[data-mode=swales].rain .sa-flow{opacity:1}.sa-fx[data-mode=swales].rain .sa-flow path{animation-duration:.8s}
.sa-fx[data-mode=swales].noswales .sa-flow,.sa-fx[data-mode=swales].noswales .sa-fill,.sa-fx[data-mode=swales].noswales .sa-rip,.sa-fx[data-mode=swales].noswales .sa-lush{opacity:0}
.sa-fx[data-mode=swales].noswales .sa-dry{opacity:.75}
.sa-fx[data-mode=swales].noswales.rain .sa-runoff{opacity:.9}
.studio-art.night{filter:brightness(.72) saturate(.6)}
.studio-art.dry{filter:saturate(.55) sepia(.3)}
@media (prefers-reduced-motion:reduce){.studio-scene{transition:none}.sa-fx *{animation:none!important}}
'''
i = s.rindex("</style>", 0, s.index("</head>")); s = s[:i] + CSS + s[i:]
JS = '''<script>
(function(){
  const stage=document.getElementById('studioStage'),scene=document.getElementById('studioScene'),art=document.getElementById('studioArt'),fx=document.getElementById('saFx'),root=document.getElementById('tsavoStudio'),ctrls=document.getElementById('studioCtrls'),status=document.getElementById('studioStatus');
  if(!stage||!scene)return;
  const NS='http://www.w3.org/2000/svg';
  function rainInto(id,n,x0,x1,y0,y1){const g=document.getElementById(id);for(let i=0;i<n;i++){const l=document.createElementNS(NS,'line'),x=x0+Math.random()*(x1-x0),y=y0+Math.random()*(y1-y0);
    l.setAttribute('x1',x);l.setAttribute('y1',y);l.setAttribute('x2',x-5);l.setAttribute('y2',y+30);l.style.setProperty('--d',(-Math.random()*.75).toFixed(2)+'s');g.append(l)}}
  rainInto('saRainCloud',26,40,400,70,150);rainInto('saRainAll',110,0,1700,-60,760);
  const FOCUS={thermal:[.25,.30,2.0],loop:[.37,.40,1.85],grey:[.42,.5,2.0],swales:[.62,.52,1.35],cut:[.2,.84,2.5]};
  const STEPS=['Digging the pit on the hillside.','Stacking earthbag rings into the Super Adobe dome.','The pit is lined and filling as an Earth Bag Water Storage Tank.'];
  let mode='thermal',fxp=.5,fyp=.5,sc=1,step=0,timer=null;
  function apply(){
    sc=Math.max(1,Math.min(3.2,sc));
    let tx=.5-fxp*sc,ty=.5-fyp*sc;
    tx=Math.min(0,Math.max(1-sc,tx));ty=Math.min(0,Math.max(1-sc,ty));
    fxp=(.5-tx)/sc;fyp=(.5-ty)/sc;
    scene.style.transform='translate('+(tx*100).toFixed(2)+'%,'+(ty*100).toFixed(2)+'%) scale('+sc.toFixed(3)+')';
  }
  function focus(k){const f=FOCUS[k];fxp=f[0];fyp=f[1];sc=f[2];apply()}
  function setStep(n){step=n;fx.dataset.step=n}
  function loopTimer(on){clearInterval(timer);timer=null;if(on)timer=setInterval(()=>{setStep((step+1)%3);if(mode==='loop')status.textContent=STEPS[step]},3000)}
  function go(m){mode=m;fx.dataset.mode=m;fx.classList.remove('night','cut','noswales');art.classList.remove('night','dry');
    fx.classList.toggle('rain',m==='swales');setStep(0);loopTimer(m==='loop');focus(m)}
  root.querySelectorAll('[data-studio]').forEach(b=>b.addEventListener('click',()=>go(b.dataset.studio)));
  ctrls.addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;const d=b.dataset;
    if(d.th){const n=d.th==='night';fx.classList.toggle('night',n);art.classList.toggle('night',n)}
    if(d.cut){const c=!fx.classList.contains('cut');fx.classList.toggle('cut',c);if(c){fx.classList.remove('night');art.classList.remove('night')}focus(c?'cut':'thermal')}
    if(d.loop==='play'){loopTimer(!timer)}
    if(d.loop==='step'){loopTimer(false);setStep((step+1)%3)}
    if(d.loop==='replay'){setStep(0);loopTimer(true)}
    if(d.sw){const off=d.sw==='off';fx.classList.toggle('noswales',off);art.classList.toggle('dry',off)}
    if(d.rain){fx.classList.toggle('rain')}
  });
  document.getElementById('studioIn').onclick=()=>{sc*=1.3;apply()};
  document.getElementById('studioOut').onclick=()=>{sc/=1.3;apply()};
  document.getElementById('studioReset').onclick=()=>{fxp=fyp=.5;sc=1;apply()};
  let drag=false,lx=0,ly=0;
  stage.addEventListener('pointerdown',e=>{if(e.target.closest('button')||sc<=1)return;drag=true;lx=e.clientX;ly=e.clientY;stage.classList.add('grab');stage.setPointerCapture(e.pointerId)});
  stage.addEventListener('pointermove',e=>{if(!drag)return;const r=stage.getBoundingClientRect();fxp-=(e.clientX-lx)/r.width/sc;fyp-=(e.clientY-ly)/r.height/sc;lx=e.clientX;ly=e.clientY;apply()});
  ['pointerup','pointercancel'].forEach(t=>stage.addEventListener(t,()=>{drag=false;stage.classList.remove('grab')}));
  fx.dataset.mode='idle';
  const io=new IntersectionObserver(es=>es.forEach(en=>{if(en.isIntersecting){io.disconnect();setTimeout(()=>{if(fx.dataset.mode==='idle')go('thermal')},1600)}}),{threshold:.55});
  io.observe(stage);
})();
</script>
'''
i = s.rindex("</body>"); s = s[:i] + JS + s[i:]
pathlib.Path(page).write_text(s, encoding="utf-8"); print("studio art", len(buf.getvalue()) // 1024, "KB", round(len(s) / 1e6, 2), "MB")
