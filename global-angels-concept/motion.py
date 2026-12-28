"""Add the motion layer to the Painted Wings concept page.
usage: motion.py <source.html> <output.html> [three.min.js]"""
import sys, pathlib

CSS = r"""
/* ===== Motion layer ===== */
.mo-progress{position:fixed;left:0;top:0;height:3px;width:100%;transform-origin:0 50%;transform:scaleX(var(--p,0));background:linear-gradient(90deg,#B8984C,#F0DC9E 45%,#A83B5A);z-index:300;pointer-events:none}
header{transition:box-shadow .35s,background .35s}
header .bar{transition:height .45s cubic-bezier(.16,1,.3,1)}
.brand-logo{transition:height .45s cubic-bezier(.16,1,.3,1)}
header.scrolled{box-shadow:0 16px 44px -26px rgba(22,27,46,.5)}
header.scrolled .bar{height:60px}
header.scrolled .brand-logo{height:33px}
.wow-reveal{opacity:1!important;transform:none!important}

/* hero entrance */
.mo-on .hero h1 .w{display:inline-block;overflow:hidden;vertical-align:bottom;padding:.08em .09em .16em;margin:-.08em -.09em -.16em}
.mo-on .hero h1 .w>span{display:inline-block;transform:translateY(118%) rotate(5deg);transform-origin:0 100%;animation:moWord 1.1s cubic-bezier(.16,1,.3,1) forwards;animation-delay:calc(.2s + var(--i)*.07s)}
@keyframes moWord{to{transform:none}}
.mo-on .hero .eyebrow,.mo-on .hero .lead,.mo-on .hero .cta,.mo-on .hero .promise{opacity:0;animation:moUp 1s cubic-bezier(.16,1,.3,1) forwards}
.mo-on .hero .eyebrow{animation-delay:.05s}.mo-on .hero .lead{animation-delay:.95s}.mo-on .hero .cta{animation-delay:1.1s}.mo-on .hero .promise{animation-delay:1.3s}
@keyframes moUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:none}}
.mo-on .hero .promise .sig{clip-path:inset(-30% 100% -30% 0);animation:moSign 1.7s cubic-bezier(.6,0,.2,1) 2s forwards}
@keyframes moSign{to{clip-path:inset(-30% -6% -30% 0)}}
.mo-on .seal{animation:moSeal 1.1s cubic-bezier(.34,1.56,.64,1) 1.5s both}
@keyframes moSeal{from{transform:scale(.4) rotate(-40deg);opacity:0}to{transform:none;opacity:1}}
.mo-on .seal::before{animation:moSpin 22s linear infinite}
@keyframes moSpin{to{transform:rotate(360deg)}}
.hero .photo{translate:0 var(--py,0px);will-change:translate}
.mo-on .hero .photo{clip-path:inset(100% 0 0 0 round 999px 999px 0 0);animation:moArch 1.5s cubic-bezier(.16,1,.3,1) forwards}
.mo-on .hero .photo.tall{animation-delay:.45s}.mo-on .hero .photo.short{animation-delay:.7s}
@keyframes moArch{to{clip-path:inset(0 0 0 0 round 999px 999px 0 0)}}

/* wings: stronger colour, slow beat, veins that draw themselves, a glint that crosses the wings */
.wings .shimmer{display:none}
.wings svg{transform-origin:50% 56%;translate:var(--wx,0px) var(--wy,0px);filter:saturate(1.3) drop-shadow(0 34px 46px rgba(168,59,90,.2))}
.wings.revealed svg,.hero .wings svg{opacity:1}
.mo-on .wings svg{animation:moBeat 5.6s ease-in-out infinite}
@keyframes moBeat{0%,100%{scale:1 1;rotate:-1.6deg}50%{scale:.84 1.03;rotate:1.6deg}}
.wings .wash{transform-box:view-box;transform-origin:450px 330px}
.mo-on .wings .wash{opacity:0}
.mo-on .wings.revealed .wash{animation:moWash 1.9s cubic-bezier(.16,1,.3,1) forwards;animation-delay:calc(.25s + var(--i)*.13s)}
@keyframes moWash{from{opacity:0;scale:.5}to{opacity:1;scale:1}}
.mo-on .wings .vein{stroke-dasharray:1;stroke-dashoffset:1}
.mo-on .wings.revealed .vein{animation:moDraw 2.4s cubic-bezier(.6,0,.2,1) forwards;animation-delay:calc(.7s + var(--i)*.09s)}
@keyframes moDraw{to{stroke-dashoffset:0}}
.mo-on .mo-glint{animation:moGlint 5s ease-in-out 2.2s infinite}
@keyframes moGlint{0%{translate:0 0}55%,100%{translate:1700px 0}}
.mo-dust{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:0}

/* ribbon becomes a slow marquee */
.mo-on .ribbon{overflow:hidden}
.mo-on .ribbon .wrap{max-width:none;padding:0;display:block}
.mo-track{display:flex;width:max-content;gap:72px;padding:18px 36px;animation:moMarq 36s linear infinite}
.ribbon:hover .mo-track{animation-play-state:paused}
@keyframes moMarq{to{transform:translateX(-50%)}}

/* scroll reveals */
.mo-on .mo{opacity:0;transform:translateY(46px) scale(.98);filter:blur(9px);transition:opacity 1s cubic-bezier(.16,1,.3,1),transform 1.2s cubic-bezier(.16,1,.3,1),filter 1s;transition-delay:var(--d,0s)}
.mo-on .mo.mo-in{opacity:1;transform:none;filter:none}
.mo-on .mo-h{clip-path:inset(0 -5% 100% -5%);transform:translateY(34px);transition:clip-path 1.2s cubic-bezier(.16,1,.3,1),transform 1.2s cubic-bezier(.16,1,.3,1)}
.mo-on .mo-h.mo-in{clip-path:inset(-12% -5% -18% -5%);transform:none}
.mo-on .letter .sig{clip-path:inset(-30% 100% -30% 0);transition:clip-path 1.9s cubic-bezier(.6,0,.2,1) 1s}
.mo-on .letter-card.mo-in .sig{clip-path:inset(-30% -6% -30% 0)}

/* meters fill when seen, with a travelling highlight */
.meter i{position:relative;overflow:hidden;transition:width 1.8s cubic-bezier(.16,1,.3,1)}
.mo-on .meter i::after{content:"";position:absolute;inset:0;background:linear-gradient(100deg,transparent 30%,rgba(255,255,255,.75) 50%,transparent 70%);transform:translateX(-120%);animation:moSheen 3.4s ease-in-out infinite}

/* buttons */
.btn{position:relative;overflow:hidden;transition:transform .3s cubic-bezier(.34,1.56,.64,1),box-shadow .3s}
.btn:hover{transform:translateY(-3px)}
.btn:active{transform:translateY(0) scale(.97)}
.btn.gold:hover{box-shadow:0 18px 40px -14px rgba(184,152,76,.95)}
.mo-on .btn.gold::after{content:"";position:absolute;inset:0;background:linear-gradient(110deg,transparent 35%,rgba(255,255,255,.75) 50%,transparent 65%);transform:translateX(-120%);animation:moSheen 4.6s ease-in-out infinite;pointer-events:none}
@keyframes moSheen{0%,55%{transform:translateX(-120%)}100%{transform:translateX(120%)}}
.add{transition:transform .25s cubic-bezier(.34,1.56,.64,1),background .2s}
.add:hover{transform:scale(1.07)}.add:active{transform:scale(.94)}

/* gift cards: lift, tilt toward the pointer, icon reacts */
.gift{transform:perspective(900px) rotateX(var(--rx,0deg)) rotateY(var(--ry,0deg)) translateY(var(--ty,0px));transition:transform .4s cubic-bezier(.16,1,.3,1),border-color .25s,box-shadow .4s}
.gift:hover{--ty:-10px;border-color:var(--gold);box-shadow:0 38px 64px -36px rgba(22,27,46,.6)}
.gift .art{position:relative;overflow:hidden}
.gift .art svg{transition:transform .6s cubic-bezier(.34,1.56,.64,1)}
.gift:hover .art svg{transform:scale(1.22) rotate(-7deg)}
.gift .art::after{content:"";position:absolute;inset:0;background:linear-gradient(115deg,transparent 35%,rgba(255,255,255,.8) 50%,transparent 65%);transform:translateX(-130%);transition:transform .9s cubic-bezier(.16,1,.3,1)}
.gift:hover .art::after{transform:translateX(130%)}
.sp-card,.fam,.dash .card,.gauge-card{transition:transform .5s cubic-bezier(.16,1,.3,1),box-shadow .5s}
.sp-card:hover,.fam:hover,.dash .card:hover,.gauge-card:hover{transform:translateY(-8px);box-shadow:0 34px 60px -38px rgba(22,27,46,.55)}
.sp-photo{overflow:hidden}
.sp-photo img{transition:transform 1.4s cubic-bezier(.16,1,.3,1)}
.sp-card:hover .sp-photo img{transform:scale(1.08)}

/* a gift flies to the basket */
.mo-fly{position:fixed;left:0;top:0;width:18px;height:18px;margin:-9px 0 0 -9px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#FFF3C9,#D6BA73 55%,#A83B5A);box-shadow:0 0 0 6px rgba(214,186,115,.25),0 0 26px 6px rgba(214,186,115,.7);z-index:400;pointer-events:none}
.mo-bump{animation:moBump .7s cubic-bezier(.34,1.56,.64,1)}
@keyframes moBump{0%{transform:scale(1)}35%{transform:scale(1.75)}100%{transform:scale(1)}}
.mo-ring{animation:moRing 1s ease-out}
@keyframes moRing{0%{box-shadow:0 0 0 0 rgba(214,186,115,.85)}100%{box-shadow:0 0 0 22px rgba(214,186,115,0)}}

/* a soft light follows the pointer on the dark panels */
.impact{position:relative}
.impact>.wrap{position:relative;z-index:1}
.mo-on .impact::after{content:"";position:absolute;inset:0;pointer-events:none;background:radial-gradient(560px circle at var(--mx,50%) var(--my,-20%),rgba(214,186,115,.2),transparent 62%)}

@media (prefers-reduced-motion:reduce){.mo-progress{display:none}.btn,.gift,.add{transition:none}}
"""

JS = r"""
(function(){
  const root=document.documentElement,$=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
  const reduce=matchMedia('(prefers-reduced-motion:reduce)').matches;
  const header=$('header');

  // scroll progress, compact header, photo parallax
  const bar=document.createElement('div');bar.className='mo-progress';document.body.append(bar);
  const photos=$$('.hero .photo');let ticking=false;
  function onScroll(){ticking=false;const y=scrollY,max=root.scrollHeight-innerHeight;
    bar.style.setProperty('--p',max>0?(y/max).toFixed(4):0);
    header&&header.classList.toggle('scrolled',y>40);
    if(!reduce&&y<innerHeight*1.4)photos.forEach((p,i)=>p.style.setProperty('--py',(-y*(i?.16:.07)).toFixed(1)+'px'));}
  addEventListener('scroll',()=>{if(!ticking){ticking=true;requestAnimationFrame(onScroll)}},{passive:true});onScroll();
  if(reduce||!('IntersectionObserver' in window))return;
  root.classList.add('mo-on');

  // hero headline: one word at a time
  const h1=$('.hero h1');
  if(h1){h1.setAttribute('aria-label',h1.textContent.replace(/\s+/g,' ').trim());let i=0;
    (function walk(n){[...n.childNodes].forEach(c=>{
      if(c.nodeType===3){const f=document.createDocumentFragment();
        c.textContent.split(/(\s+)/).forEach(t=>{if(!t)return;if(/^\s+$/.test(t)){f.append(' ');return}
          const w=document.createElement('span'),s=document.createElement('span');w.className='w';w.setAttribute('aria-hidden','true');s.textContent=t;s.style.setProperty('--i',i++);w.append(s);f.append(w)});
        c.replaceWith(f)}
      else if(c.nodeType===1)walk(c)})})(h1);}

  // wings: stronger washes, veins that draw, a glint clipped to the wing shape
  const NS='http://www.w3.org/2000/svg';
  $$('.wings svg').forEach((svg,k)=>{
    const g=svg.querySelectorAll(':scope > g');if(g.length<2)return;
    const wash=[...g[0].querySelectorAll('path')];
    wash.forEach((p,i)=>{p.classList.add('wash');p.style.setProperty('--i',i)});
    [...g[1].querySelectorAll('path')].forEach((p,i)=>{p.setAttribute('pathLength','1');p.classList.add('vein');p.style.setProperty('--i',i)});
    g[1].setAttribute('stroke-width','2.1');g[1].setAttribute('opacity','1');
    svg.querySelectorAll('stop').forEach(s=>{const o=parseFloat(s.getAttribute('stop-opacity'));if(o)s.setAttribute('stop-opacity',Math.min(.95,o*1.7+.1).toFixed(2))});
    const defs=svg.querySelector('defs');if(!defs)return;
    const cp=document.createElementNS(NS,'clipPath');cp.id='moClip'+k;
    wash.forEach(p=>{const c=document.createElementNS(NS,'path');c.setAttribute('d',p.getAttribute('d'));cp.append(c)});
    const lg=document.createElementNS(NS,'linearGradient');lg.id='moGl'+k;
    [[0,0],[.5,.95],[1,0]].forEach(([o,a])=>{const s=document.createElementNS(NS,'stop');s.setAttribute('offset',o);s.setAttribute('stop-color','#FFF6D8');s.setAttribute('stop-opacity',a);lg.append(s)});
    defs.append(cp,lg);
    const wrap=document.createElementNS(NS,'g');wrap.setAttribute('clip-path','url(#moClip'+k+')');
    const r=document.createElementNS(NS,'rect');r.setAttribute('x',-520);r.setAttribute('y',-40);r.setAttribute('width',300);r.setAttribute('height',720);
    r.setAttribute('fill','url(#moGl'+k+')');r.setAttribute('transform','skewX(-18)');r.setAttribute('class','mo-glint');wrap.append(r);svg.append(wrap);
  });
  // wings lean away from the pointer
  const hero=$('.hero'),hw=$('.hero .wings svg');
  if(hero&&hw)hero.addEventListener('pointermove',e=>{const r=hero.getBoundingClientRect();
    hw.style.setProperty('--wx',((.5-(e.clientX-r.left)/r.width)*34).toFixed(1)+'px');
    hw.style.setProperty('--wy',((.5-(e.clientY-r.top)/r.height)*22).toFixed(1)+'px')});

  // gold dust rising through the hero
  if(hero){const c=document.createElement('canvas');c.className='mo-dust';c.setAttribute('aria-hidden','true');hero.prepend(c);
    const x=c.getContext('2d');let W,H,on=true,P=[];const dpr=Math.min(devicePixelRatio||1,2),COL=['214,186,115','184,152,76','168,59,90','240,220,158'];
    const size=()=>{W=hero.clientWidth;H=hero.clientHeight;c.width=W*dpr;c.height=H*dpr;x.setTransform(dpr,0,0,dpr,0,0)};
    const make=(any)=>({x:Math.random()*W,y:any?Math.random()*H:H+10,r:.8+Math.random()*2.6,v:.18+Math.random()*.5,a:Math.random()*6.28,s:.006+Math.random()*.014,c:COL[Math.random()*COL.length|0]});
    size();P=Array.from({length:Math.round(Math.min(70,W/20))},()=>make(true));addEventListener('resize',size);
    new IntersectionObserver(e=>{on=e[0].isIntersecting;if(on)requestAnimationFrame(draw)}).observe(hero);
    function draw(){if(!on)return;x.clearRect(0,0,W,H);
      P.forEach((p,i)=>{p.y-=p.v;p.a+=p.s;p.x+=Math.sin(p.a)*.45;if(p.y<-10)P[i]=make(false);
        const al=.25+.55*(.5+.5*Math.sin(p.a*3));x.beginPath();x.arc(p.x,p.y,p.r,0,6.283);x.fillStyle='rgba('+p.c+','+al.toFixed(2)+')';
        x.shadowColor='rgba('+p.c+',.9)';x.shadowBlur=p.r*5;x.fill()});
      requestAnimationFrame(draw)}
    requestAnimationFrame(draw);}

  // ribbon marquee
  const rib=$('.ribbon .wrap');
  if(rib){const t=document.createElement('div');t.className='mo-track';const items=[...rib.children];
    for(let n=0;n<4;n++)items.forEach(s=>{const c=s.cloneNode(true);if(n)c.setAttribute('aria-hidden','true');t.append(c)});
    rib.replaceChildren(t);}

  // scroll reveals with a cascade inside each group
  const io=new IntersectionObserver(es=>es.forEach(en=>{if(!en.isIntersecting)return;const el=en.target;io.unobserve(el);
    el.classList.add('mo-in');
    if(el.classList.contains('mo'))setTimeout(()=>{el.classList.remove('mo');el.style.removeProperty('--d')},2200)}),{threshold:.14,rootMargin:'0px 0px -7% 0px'});
  const groups=new Map();
  $$('.letter-card,.sp-head p,.sp-card,.family-head,.fam,.sp-partner,.eco-head p,.eco-stage,.eco-card,.studio,.sec-head p,.gifts .gift,.own,.basket,.ba-copy,.ba-box,.dash .card,.gauge-card,.live-hist-wrap,.trips .photo,.trips .txt,.trips .go')
    .forEach(el=>{if(el.closest('.hero'))return;const n=groups.get(el.parentNode)||0;groups.set(el.parentNode,n+1);
      el.style.setProperty('--d',Math.min(n*.11,.66)+'s');el.classList.add('mo');io.observe(el)});
  // a clipped heading reports no visible area, so watch its parent instead
  const hio=new IntersectionObserver(es=>es.forEach(en=>{if(!en.isIntersecting)return;hio.unobserve(en.target);
    en.target.querySelectorAll(':scope > .mo-h').forEach(h=>h.classList.add('mo-in'))}),{threshold:.2,rootMargin:'0px 0px -7% 0px'});
  $$('section:not(.hero) h2').forEach(h=>{h.classList.add('mo-h');hio.observe(h.parentElement)});

  // meters fill from zero, figures count up
  const seen=new IntersectionObserver(es=>es.forEach(en=>{if(!en.isIntersecting)return;const el=en.target;seen.unobserve(el);
    if(el.dataset.moW!==undefined){el.style.width=el.dataset.moW;return}
    const m=el.dataset.moT.match(/^(\D*)(\d[\d,]*(?:\.\d+)?)(.*)$/s);if(!m)return;
    const to=parseFloat(m[2].replace(/,/g,'')),dec=(m[2].split('.')[1]||'').length,t0=performance.now();
    (function step(t){const k=Math.min(1,(t-t0)/1700),e=1-Math.pow(1-k,4);
      el.textContent=m[1]+(to*e).toLocaleString('en-GB',{minimumFractionDigits:dec,maximumFractionDigits:dec})+m[3];
      if(k<1)requestAnimationFrame(step);else el.textContent=el.dataset.moT})(t0)}),{threshold:.5});
  $$('.meter i').forEach(i=>{if(!i.style.width)return;i.dataset.moW=i.style.width;i.style.width='0%';seen.observe(i)});
  $$('.sp-stats b,.ba-stats b,.pass .big,.fund .t span').forEach(b=>{if(b.children.length||!/\d/.test(b.textContent))return;b.dataset.moT=b.textContent;seen.observe(b)});

  // gift cards tilt toward the pointer
  const gifts=$('#gifts');
  if(gifts&&matchMedia('(hover:hover)').matches){let cur=null;
    gifts.addEventListener('pointermove',e=>{const g=e.target.closest('.gift');
      if(cur&&cur!==g){cur.style.removeProperty('--rx');cur.style.removeProperty('--ry')}cur=g;if(!g)return;
      const r=g.getBoundingClientRect();g.style.setProperty('--ry',(((e.clientX-r.left)/r.width-.5)*11).toFixed(2)+'deg');
      g.style.setProperty('--rx',((.5-(e.clientY-r.top)/r.height)*9).toFixed(2)+'deg')});
    gifts.addEventListener('pointerleave',()=>{if(cur){cur.style.removeProperty('--rx');cur.style.removeProperty('--ry');cur=null}});}

  // a gift flies to the basket, the counter bumps
  document.addEventListener('click',e=>{const b=e.target.closest('[data-inc],.eco-add-btn,#ownForm button');if(!b)return;
    const from=b.getBoundingClientRect();
    const target=[$('.bagbtn'),$('#mobBagBar')].find(t=>t&&t.getBoundingClientRect().width>0);if(!target||!from.width)return;
    const to=target.getBoundingClientRect(),x0=from.left+from.width/2,y0=from.top+from.height/2,x1=to.left+to.width-22,y1=to.top+to.height/2;
    const d=document.createElement('div');d.className='mo-fly';document.body.append(d);
    d.animate([{transform:`translate(${x0}px,${y0}px) scale(.4)`,opacity:0},
      {transform:`translate(${x0+(x1-x0)*.35}px,${Math.min(y0,y1)-90+(y0-y1)*.2}px) scale(1.5)`,opacity:1,offset:.4},
      {transform:`translate(${x1}px,${y1}px) scale(.5)`,opacity:.9}],{duration:900,easing:'cubic-bezier(.5,0,.2,1)'}).onfinish=()=>{d.remove();
        const badge=target.querySelector('span')||target;[badge,target].forEach((el,i)=>{const cl=i?'mo-ring':'mo-bump';el.classList.remove(cl);void el.offsetWidth;el.classList.add(cl)})};
  },true);

  // pointer light on the dark impact section
  const imp=$('.impact');
  if(imp)imp.addEventListener('pointermove',e=>{const r=imp.getBoundingClientRect();imp.style.setProperty('--mx',(e.clientX-r.left)+'px');imp.style.setProperty('--my',(e.clientY-r.top)+'px')});
})();
"""

src, out = sys.argv[1], sys.argv[2]
s = pathlib.Path(src).read_text(encoding="utf-8")
assert "Motion layer" not in s, "already patched"
i = s.rindex("</style>", 0, s.index("</head>"))
s = s[:i] + CSS + s[i:]
if len(sys.argv) > 3:
    tag = '<script src="https://unpkg.com/three@0.128.0/build/three.min.js"></script>'
    assert s.count(tag) == 1
    three = pathlib.Path(sys.argv[3]).read_text(encoding="utf-8")
    assert "</script" not in three
    s = s.replace(tag, "<script>" + three + "</script>")
j = s.rindex("</body>")
s = s[:j] + "<script>" + JS + "</script>\n" + s[j:]
pathlib.Path(out).write_text(s, encoding="utf-8")
print("written", out, round(len(s) / 1e6, 2), "MB")
