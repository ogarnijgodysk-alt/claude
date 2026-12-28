"""Replace the 3D model with the Tsavo water-harvesting illustration.
The four mode tabs zoom into the matching part of the picture."""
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
rep('<script src="https://unpkg.com/three@0.128.0/build/three.min.js"></script>', "")
rep('<div class="studio-hint">Drag to rotate · scroll is free</div>', '<img class="studio-art" id="studioArt" alt="Illustration of the Tsavo water harvesting system: earth domes, contour swales and storage ponds on a hillside" src="%s"><div class="studio-hint">Choose a mode to zoom in · drag to look around</div>' % uri)
rep('<button type="button" id="studioAuto" class="active" aria-pressed="true">Auto-rotate</button>', '<button type="button" id="studioAuto" hidden>Auto-rotate</button>')
rep("Tsavo Eco-Engineering 3D Studio", "Tsavo Eco-Engineering Studio")
rep("Walk the hillside <em>in three dimensions</em>", "Walk the hillside, <em>system by system</em>")
rep("Drag to orbit the Marungu Hills. Switch the four engineering modes to see thermal mass, the zero-waste pit, grey water and the six swales.", "Switch the four engineering modes to zoom into thermal mass, the zero-waste pit, grey water and the swales.")
CSS = '''
/* illustration in place of the 3D model */
.studio-stage{min-height:0!important;aspect-ratio:1672/941;overflow:hidden;cursor:grab}
.studio-stage.grab{cursor:grabbing}
.studio-stage canvas{display:none!important}
.studio-art{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transform-origin:0 0;transition:transform 1.5s cubic-bezier(.2,.7,.1,1),filter 1.2s ease;user-select:none;-webkit-user-drag:none;will-change:transform}
.studio-stage.grab .studio-art{transition:filter 1.2s ease}
.studio-art.night{filter:brightness(.7) saturate(.6)}
.studio-stage::after{content:"";position:absolute;inset:0;background:#1A2A70;mix-blend-mode:multiply;opacity:0;transition:opacity 1.2s ease;pointer-events:none;z-index:1}
.studio-stage:has(.studio-art.night)::after{opacity:.62}
@media (prefers-reduced-motion:reduce){.studio-art{transition:none}}
'''
i = s.rindex("</style>", 0, s.index("</head>")); s = s[:i] + CSS + s[i:]
JS = '''<script>
(function(){
  const stage=document.getElementById('studioStage'),art=document.getElementById('studioArt'),root=document.getElementById('tsavoStudio');
  if(!stage||!art)return;
  const FOCUS={thermal:[.25,.30,2.0],loop:[.455,.46,2.3],grey:[.47,.6,1.75],swales:[.66,.5,1.5]};
  let fx=.5,fy=.5,sc=1;
  function apply(){
    sc=Math.max(1,Math.min(3.2,sc));
    let tx=.5-fx*sc,ty=.5-fy*sc;
    tx=Math.min(0,Math.max(1-sc,tx));ty=Math.min(0,Math.max(1-sc,ty));
    fx=(.5-tx)/sc;fy=(.5-ty)/sc;
    art.style.transform='translate('+(tx*100).toFixed(2)+'%,'+(ty*100).toFixed(2)+'%) scale('+sc.toFixed(3)+')';
  }
  function go(m){const f=FOCUS[m];if(!f)return;fx=f[0];fy=f[1];sc=f[2];apply();if(m!=='thermal')art.classList.remove('night')}
  root.querySelectorAll('[data-studio]').forEach(b=>b.addEventListener('click',()=>go(b.dataset.studio)));
  document.getElementById('studioIn').onclick=()=>{sc*=1.3;apply()};
  document.getElementById('studioOut').onclick=()=>{sc/=1.3;apply()};
  document.getElementById('studioReset').onclick=()=>{fx=fy=.5;sc=1;apply();art.classList.remove('night')};
  document.getElementById('studioCtrls').addEventListener('click',e=>{const b=e.target.closest('[data-th]');if(b)art.classList.toggle('night',b.dataset.th==='night')});
  let drag=false,lx=0,ly=0;
  stage.addEventListener('pointerdown',e=>{if(e.target.closest('button')||sc<=1)return;drag=true;lx=e.clientX;ly=e.clientY;stage.classList.add('grab');stage.setPointerCapture(e.pointerId)});
  stage.addEventListener('pointermove',e=>{if(!drag)return;const r=stage.getBoundingClientRect();fx-=(e.clientX-lx)/r.width/sc;fy-=(e.clientY-ly)/r.height/sc;lx=e.clientX;ly=e.clientY;apply()});
  ['pointerup','pointercancel'].forEach(t=>stage.addEventListener(t,()=>{drag=false;stage.classList.remove('grab')}));
  const io=new IntersectionObserver(es=>es.forEach(en=>{if(en.isIntersecting){io.disconnect();setTimeout(()=>{if(sc===1)go('thermal')},1400)}}),{threshold:.55});
  io.observe(stage);
})();
</script>
'''
i = s.rindex("</body>"); s = s[:i] + JS + s[i:]
pathlib.Path(page).write_text(s, encoding="utf-8"); print("studio art", len(buf.getvalue()) // 1024, "KB", round(len(s) / 1e6, 2), "MB")
