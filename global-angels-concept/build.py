import sys
OUT = sys.argv[1]

CORE = r"""
const SYM={GBP:'£',EUR:'€',USD:'$'};
const IMG=(id,w,h)=>`https://images.unsplash.com/photo-${id}?w=${w}&h=${h}&fit=crop&q=75&auto=format`;
const GIFTS=[
 {id:'filter',p:'water',fund:'Water',n:'Family water filter',d:'Safe drinking water at home for a family of six.',pr:{GBP:35,EUR:42,USD:45},ga:true,img:'1548839140-29a749e1cf4d'},
 {id:'pan',p:'water',fund:'Water',n:'A share of the water pan',d:'Rainwater storage that carries the village through the dry season.',pr:{GBP:60,EUR:72,USD:78},ga:true,img:'1538300342682-cf57afb97285'},
 {id:'desk',p:'education',fund:'Education',n:'School desk for two',d:'Locally built, so two children stop sharing the floor.',pr:{GBP:60,EUR:72,USD:78},ga:true,img:'1503676260728-1c00da094a0b'},
 {id:'farm',p:'food',fund:'Food',n:'Organic farming kit',d:'Seeds, tools and training for one family plot.',pr:{GBP:45,EUR:54,USD:58},ga:true,img:'1416879595882-3373a0480b5b'},
 {id:'clinic',p:'health',fund:'Health',n:'Mother and baby clinic visit',d:'A check-up, vaccines and advice for one mother and child.',pr:{GBP:40,EUR:48,USD:52},ga:true,img:'1584515933487-779824d29309'},
 {id:'stall',p:'livelihoods',fund:'Livelihoods',n:'Market stall starter kit',d:'Stock and a stall so a women\'s co-op can start trading.',pr:{GBP:95,EUR:114,USD:124},ga:true,img:'1464226184884-fa280b87c399'},
 {id:'trip',p:'trips',fund:'Trips',n:'Discovery Trip instalment',d:'Part payment towards your place on a Tsavo trip.',pr:{GBP:250,EUR:300,USD:325},ga:false,img:'1436491865332-7a61a109cc05'}
];
const FILTERS=[['all','All gifts'],['water','Water'],['food','Food'],['education','Education'],['health','Health'],['livelihoods','Livelihoods'],['trips','Trips']];
const S={cur:'GBP',freq:'once',filter:'all',qty:{filter:2,desk:1,trip:1},own:0};
const $=s=>document.querySelector(s);
const money=v=>SYM[S.cur]+(Number.isInteger(v)?v.toLocaleString('en-GB'):v.toLocaleString('en-GB',{minimumFractionDigits:2,maximumFractionDigits:2}));
const stepper=g=>`<div class="step"><button type="button" data-dec="${g.id}" aria-label="One fewer ${g.n}">−</button><output>${S.qty[g.id]||0}</output><button type="button" data-inc="${g.id}" aria-label="One more ${g.n}">+</button></div>`;
function lines(){
  const out=GIFTS.filter(g=>S.qty[g.id]).map(g=>({...g,q:S.qty[g.id],amt:g.pr[S.cur]*S.qty[g.id]}));
  if(S.own) out.push({id:'own',p:'own',n:'Your own amount',fund:'Tsavo general',ga:true,q:1,amt:S.own});
  return out;
}
function calc(){
  const L=lines(),sub=L.reduce((a,l)=>a+l.amt,0),elig=L.filter(l=>l.ga).reduce((a,l)=>a+l.amt,0),gbp=S.cur==='GBP';
  const aid=gbp&&$('#ga').checked?elig*.25:0,feeV=sub?Math.round((sub*.019+.2)*100)/100:0,fee=$('#fee').checked?feeV:0;
  return {L,count:L.reduce((a,l)=>a+l.q,0),sub,elig,gbp,aid,feeV,fee,total:sub+fee,reach:sub+aid,per:S.freq==='monthly'?' a month':''};
}
function render(){
  const o=calc();
  $('#chips').innerHTML=FILTERS.map(([k,l])=>`<button type="button" data-filter="${k}" aria-pressed="${S.filter===k}">${l}</button>`).join('');
  $('#gifts').innerHTML=GIFTS.filter(g=>S.filter==='all'||g.p===S.filter).map(g=>T.gift(g,S.qty[g.id]||0,GIFTS.indexOf(g)+1)).join('')+(T.extra||'');
  document.querySelectorAll('.bagCount').forEach(e=>e.textContent=o.count);
  $('#lines').innerHTML=o.L.length?o.L.map(T.line).join(''):'<li class="empty">Your basket is empty. Add a gift to begin.</li>';
  $('#gaOpt').hidden=!o.gbp;
  $('#feeAmt').textContent=o.sub?'('+money(o.feeV)+')':'';
  $('#sums').innerHTML=T.sums(o);
  $('#fine').textContent={GBP:'Receipt issued in GBP by the UK charity (No. 1102826), with your Gift Aid declaration listed gift by gift.',
    EUR:'Receipt issued in EUR with every gift itemised. Gift Aid applies to GBP gifts from UK taxpayers.',
    USD:'Receipt issued in USD with US tax wording and every gift itemised.'}[S.cur];
  T.after&&T.after(o);
}
function toast(t){const e=$('#toast');e.textContent=t;e.classList.add('show');clearTimeout(toast.t);toast.t=setTimeout(()=>e.classList.remove('show'),3200)}
document.addEventListener('click',e=>{
  const b=e.target.closest('button');if(!b)return;const d=b.dataset;
  if(d.cur){S.cur=d.cur;S.own=0;document.querySelectorAll('[data-cur]').forEach(x=>x.setAttribute('aria-pressed',x===b))}
  else if(d.freq){S.freq=d.freq;document.querySelectorAll('[data-freq]').forEach(x=>x.setAttribute('aria-pressed',x===b))}
  else if(d.filter)S.filter=d.filter;
  else if(d.inc)S.qty[d.inc]=(S.qty[d.inc]||0)+1;
  else if(d.dec)S.qty[d.dec]=Math.max(0,(S.qty[d.dec]||0)-1);
  else if(d.rm){d.rm==='own'?S.own=0:S.qty[d.rm]=0}
  else if(d.pay){toast(d.pay==='receipt'?'Concept only. The PDF receipt downloads here.':d.pay==='enquire'?'Concept only. The trip enquiry form opens here.':'Concept only. Secure Stripe checkout opens here, no payment is taken.');return}
  else return;
  render();
});
document.addEventListener('submit',e=>{if(e.target.id!=='ownForm')return;e.preventDefault();const i=$('#ownAmt'),v=Math.floor(+i.value);if(v>0){S.own=v;i.value='';render()}});
['ga','fee'].forEach(id=>$('#'+id).addEventListener('change',render));
$('#dedOn').addEventListener('change',e=>$('#ded').hidden=!e.target.checked);
render();
"""

U = lambda i, w, h: "https://images.unsplash.com/photo-%s?w=%d&h=%d&fit=crop&q=75&auto=format" % (i, w, h)
CONCEPT = '<div class="concept"><b>Design concept</b> by SoftAIConnect for The Global Angels Foundation. Not the live site, sample figures, placeholder photos, no payment is taken.</div>'
OPTS = """
<label class="opt" id="gaOpt"><input type="checkbox" id="ga" checked><span><b>Add Gift Aid, at no cost to me.</b> I am a UK taxpayer. Applies only to the eligible gifts.</span></label>
<label class="opt"><input type="checkbox" id="fee"><span><b>Cover the card fee</b> so the whole gift arrives. <span id="feeAmt" class="num"></span></span></label>
<label class="opt"><input type="checkbox" id="dedOn"><span><b>Dedicate this gift</b> to someone special.</span></label>
<div class="ded" id="ded" hidden><input id="dedName" placeholder="Their name" aria-label="Their name"><input id="dedMsg" placeholder="A short message for their card" aria-label="Message"></div>
"""
BASE = """
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.55 var(--body);-webkit-font-smoothing:antialiased}
button,input{font:inherit;color:inherit}button{cursor:pointer}a{color:inherit}
[hidden]{display:none!important}
:focus-visible{outline:2px solid var(--focus);outline-offset:3px}
.wrap{max-width:1240px;margin:0 auto;padding:0 28px}
h1,h2,h3{font-family:var(--display);margin:0;text-wrap:balance}
.num{font-variant-numeric:tabular-nums}
.eyebrow{font-size:12px;letter-spacing:.22em;text-transform:uppercase;font-weight:600}
.concept{background:var(--conceptbg);color:var(--conceptfg);font-size:12.5px;letter-spacing:.03em;padding:8px 16px;text-align:center}
.concept b{font-weight:600}
.cur{display:flex;border:1px solid var(--line);border-radius:99px;padding:3px}
.cur button{background:none;border:0;font-size:12.5px;letter-spacing:.08em;padding:5px 11px;border-radius:99px;color:var(--ink-2)}
.cur button[aria-pressed="true"]{background:var(--accent);color:#fff;font-weight:600}
.step{display:inline-flex;align-items:center;border:1px solid var(--line);border-radius:99px;background:#fff}
.step button{background:none;border:0;width:34px;height:36px;font-size:18px;line-height:1;color:var(--accent)}
.step output{min-width:24px;text-align:center;font-weight:600}
.opt{display:flex;gap:12px;align-items:flex-start;padding-top:12px;font-size:14px;color:var(--ink-2)}
.opt b{color:var(--ink);font-weight:600}
.opt input{appearance:none;flex:none;width:20px;height:20px;border:1.5px solid var(--accent);border-radius:6px;margin:1px 0 0;display:grid;place-items:center;background:#fff}
.opt input:checked{background:var(--accent)}
.opt input:checked::after{content:"";width:10px;height:5px;border:2px solid #fff;border-top:0;border-right:0;transform:rotate(-45deg) translate(1px,-1px)}
.ded{margin:10px 0 0 32px;display:grid;gap:8px}
.ded input{border:1px solid var(--line);border-radius:10px;padding:10px 12px;background:#fff;width:100%}
.empty{color:var(--ink-2);padding:16px 0}
.toast{position:fixed;left:50%;bottom:26px;transform:translate(-50%,20px);background:var(--ink);color:#fff;border-radius:12px;padding:14px 20px;box-shadow:0 20px 50px -20px rgba(0,0,0,.5);opacity:0;pointer-events:none;transition:.25s;z-index:60;max-width:calc(100% - 32px);font-size:14.5px}
.toast.show{opacity:1;transform:translate(-50%,0)}
.sr{position:absolute;left:-9999px}
@media (prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}
"""

def page(title, fonts, css, body, tjs):
    return ("""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>%s</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?%s&display=swap" rel="stylesheet">
<style>%s%s</style>
</head>
<body>
%s
%s
<div class="toast" id="toast" role="status"></div>
<script>
%s
%s
</script>
</body>
</html>
""" % (title, fonts, css, BASE, CONCEPT, body, tjs, CORE))

# ---------------------------------------------------------------- 2. LIVING IN FLOW
flow_css = """
:root{
  /* Layout idea: light and airy. Everything sits in soft rounded bento tiles on pearl;
     water-teal carries every action and every measure, gold only marks the promise. */
  color-scheme:light;
  --bg:#F6F5F0; --tile:#FFFFFF; --mist:#E6F1F1; --line:#DCE3E2;
  --accent:#2B8A9C; --water-lt:#82C0C7; --deep:#12475A; --gold:#BDA769; --gold-dk:#8F7A3F;
  --ink:#22303A; --ink-2:#5F6D75; --focus:#2B8A9C;
  --conceptbg:#12475A; --conceptfg:#CFE6E9;
  --display:"Fraunces","Iowan Old Style",Georgia,serif;
  --body:"Figtree","Avenir Next",system-ui,sans-serif;
  --sign:"Mrs Saint Delafield",cursive; --r:28px;
}
h1,h2,h3{font-weight:300;letter-spacing:-.02em;color:var(--deep)}
em{font-style:italic;color:var(--accent)}
header{position:sticky;top:0;z-index:20;background:rgba(246,245,240,.9);backdrop-filter:blur(10px)}
.bar{display:flex;align-items:center;gap:20px;height:78px}
.brand{display:flex;align-items:center;gap:12px;text-decoration:none;margin-right:auto}
.slot{width:36px;height:44px;border:1px dashed var(--gold-dk);border-radius:99px 99px 4px 4px;display:grid;place-items:center;font-size:8px;line-height:1.1;text-align:center;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-dk)}
.wm{font-weight:400;letter-spacing:.32em;font-size:16px;line-height:1.1;color:var(--deep)}
.wm small{display:block;font-size:8.5px;letter-spacing:.42em;color:var(--gold-dk);margin-top:4px}
nav{display:flex;gap:4px;background:#fff;border-radius:99px;padding:5px;border:1px solid var(--line)}
nav a{text-decoration:none;font-size:14.5px;padding:7px 16px;border-radius:99px;color:var(--ink-2)}
nav a:hover{background:var(--mist);color:var(--deep)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border-radius:99px;padding:14px 26px;font-size:15px;font-weight:600;text-decoration:none;border:1px solid transparent}
.btn.teal{background:var(--accent);color:#fff}.btn.deep{background:var(--deep);color:#fff}
.btn.line{border-color:var(--line);background:#fff;color:var(--deep)}
.btn.white{background:#fff;color:var(--deep)}
.my{padding:10px 20px;font-size:14px}
.bento{display:grid;grid-template-columns:repeat(4,1fr);gap:18px}
.tile{background:var(--tile);border-radius:var(--r);padding:28px;position:relative;overflow:hidden}
.hero{padding-top:14px}
.lead{grid-column:span 2;grid-row:span 2;min-height:560px;color:#fff;display:flex;flex-direction:column;justify-content:flex-end;padding:44px;
  background:linear-gradient(180deg,rgba(18,71,90,.15) 0%%,rgba(18,71,90,.86) 78%%),url('%(ocean)s') center/cover}
.lead .eyebrow{color:#CFE6E9}
.lead h1{color:#fff;font-size:clamp(44px,5.2vw,74px);line-height:1;margin:16px 0 18px}
.lead h1 em{color:var(--water-lt)}
.lead p{margin:0 0 26px;font-size:18px;max-width:30em;color:#E3F0F1}
.cta{display:flex;flex-wrap:wrap;gap:12px}
.promise{border:1px solid var(--gold);display:flex;flex-direction:column;justify-content:space-between;min-height:270px}
.promise b{font:300 78px/1 var(--display);color:var(--gold-dk);letter-spacing:-.03em}
.promise p{margin:10px 0 0;color:var(--ink-2);font-size:15px}
.promise .sig{font:400 40px/1 var(--sign);color:var(--gold-dk)}
.today{background:var(--mist);display:flex;flex-direction:column;justify-content:space-between}
.today .big{font:300 64px/1 var(--display);color:var(--deep);letter-spacing:-.03em;margin:10px 0 4px}
.today .aid{color:var(--accent);font-weight:600;font-size:15px;min-height:24px}
.today a{font-weight:600;color:var(--deep);font-size:14.5px}
.pic{grid-column:span 2;min-height:270px;display:flex;align-items:flex-end;color:#fff;background:linear-gradient(transparent 40%%,rgba(18,71,90,.8)),url('%(hands)s') center/cover}
.pic span{font-size:13.5px}
.pic span b{display:block;font:300 28px/1.1 var(--display)}
section.blk{padding:84px 0 0}
.head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:end;gap:18px;margin-bottom:28px}
.head .eyebrow{color:var(--accent)}
.head h2{font-size:clamp(34px,4vw,54px);line-height:1.04;margin-top:10px}
.head p{margin:0;max-width:30em;color:var(--ink-2);font-size:17px}
.build{display:grid;grid-template-columns:minmax(0,1fr) 400px;gap:22px;align-items:start}
.chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px}
.chips button{background:#fff;border:1px solid var(--line);border-radius:99px;padding:8px 16px;font-size:14px;color:var(--ink-2)}
.chips button[aria-pressed="true"]{background:var(--deep);border-color:var(--deep);color:#fff}
.gifts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.g{background:#fff;border-radius:24px;padding:18px;display:grid;grid-template-columns:84px 1fr;gap:6px 16px;border:1.5px solid transparent;transition:border-color .2s,background .2s}
.g.on{border-color:var(--accent);background:linear-gradient(180deg,#fff,#F1F8F8)}
.blob{grid-row:span 2;width:84px;height:84px;border-radius:58%% 42%% 52%% 48%% / 46%% 56%% 44%% 54%%;background-size:cover;background-position:center}
.g small{font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:var(--accent);font-weight:600}
.g small.no{color:var(--gold-dk)}
.g h3{font-size:23px;line-height:1.12;margin:3px 0 4px;font-weight:400}
.g p{margin:0;font-size:14px;color:var(--ink-2)}
.g .end{grid-column:2;display:flex;justify-content:space-between;align-items:center;margin-top:8px}
.g .end b{font:400 26px/1 var(--display);color:var(--deep)}
.own{grid-column:1/-1;background:var(--mist);border-radius:24px;padding:18px 22px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
.own b{font:400 22px/1.1 var(--display);color:var(--deep);display:block}
.own span{font-size:14px;color:var(--ink-2)}
.own form{display:flex;gap:8px}
.own input{width:120px;border:1px solid var(--line);border-radius:99px;padding:10px 16px;background:#fff}
.own .btn{padding:10px 20px;font-size:14px}
.sum{position:sticky;top:94px;background:#fff;border-radius:var(--r);padding:26px;box-shadow:0 30px 60px -44px rgba(18,71,90,.6)}
.sum h3{font-size:30px;display:flex;justify-content:space-between;align-items:baseline}
.sum h3 small{font:600 12px var(--body);letter-spacing:.14em;text-transform:uppercase;color:var(--accent)}
.freq{display:grid;grid-template-columns:1fr 1fr;background:var(--mist);border-radius:99px;padding:4px;margin:16px 0 4px}
.freq button{background:none;border:0;border-radius:99px;padding:9px;font-size:14px;color:var(--ink-2)}
.freq button[aria-pressed="true"]{background:var(--accent);color:#fff;font-weight:600}
.lines{list-style:none;margin:8px 0 0;padding:0}
.lines li{display:grid;grid-template-columns:1fr auto;gap:0 12px;padding:11px 0;border-bottom:1px solid var(--line)}
.lines .f{font-size:12px;color:var(--ink-2)}
.lines .f i{font-style:normal;color:var(--accent);font-weight:600}.lines .f i.no{color:var(--gold-dk)}
.lines .a{grid-row:1/3;grid-column:2;text-align:right;align-self:center;font-weight:600}
.lines .a button{display:block;margin-left:auto;background:none;border:0;font-size:11.5px;text-decoration:underline;color:var(--ink-2);padding:0}
.sums{margin-top:18px}
.split{display:flex;height:14px;border-radius:99px;overflow:hidden;background:var(--mist);gap:2px}
.split i{background:var(--deep);min-width:0;transition:flex .3s}.split i.a{background:var(--water-lt)}
.legend{display:flex;justify-content:space-between;font-size:13.5px;margin-top:8px;color:var(--ink-2)}
.legend b{color:var(--deep)}.legend .a b{color:var(--accent)}
.tot{display:flex;justify-content:space-between;align-items:baseline;margin-top:16px;padding-top:14px;border-top:1px solid var(--line)}
.tot span{font-size:14px;color:var(--ink-2)}
.tot b{font:300 44px/1 var(--display);color:var(--deep);letter-spacing:-.02em}
.tot b small{font:400 14px var(--body);color:var(--ink-2);letter-spacing:0}
.pay{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px}
.pay .btn{padding:13px 10px;font-size:14.5px}.pay .card{grid-column:1/-1}
.pay .ap{background:#111;color:#fff}
.fine{font-size:12px;color:var(--ink-2);margin:12px 0 0}
.imp .t-total{background:var(--deep);color:#fff}
.imp .t-total .eyebrow{color:var(--water-lt)}
.imp .t-total .big{font:300 66px/1 var(--display);margin:16px 0 4px;letter-spacing:-.03em}
.imp .t-total p{margin:0;color:#CFE6E9;font-size:15px}
.imp .t-total dl{display:grid;grid-template-columns:1fr auto;gap:8px;margin:22px 0 0;font-size:14.5px;color:#CFE6E9}
.imp .t-total dd{margin:0;color:#fff;font-weight:600}
.t-funds{grid-column:span 2}
.tile h3{font-size:26px;margin-bottom:16px;font-weight:400}
.fund{margin-bottom:18px}.fund:last-child{margin:0}
.fund .t{display:flex;justify-content:space-between;font-size:15px;margin-bottom:7px}
.fund .t span{color:var(--accent);font-weight:600}
.meter{height:12px;border-radius:99px;background:var(--mist);overflow:hidden}
.meter i{display:block;height:100%%;border-radius:99px;background:linear-gradient(90deg,var(--accent),var(--water-lt))}
.fund small{display:block;margin-top:6px;color:var(--ink-2);font-size:13px}
.t-sign{background:var(--mist);display:flex;flex-direction:column;justify-content:space-between;gap:16px}
.t-sign p{margin:0;color:var(--ink-2);font-size:14.5px}
.t-sign .mail{background:#fff;border-radius:99px;padding:11px 16px;font-size:14px;color:var(--ink-2);border:1px solid var(--line)}
.t-sign .btn{width:100%%;padding:12px;font-size:14px}
.t-up{padding:0;display:flex;flex-direction:column}
.t-up .ph{height:150px;background-size:cover;background-position:center}
.t-up div.tx{padding:18px 22px 22px}
.t-up time{font-size:11.5px;letter-spacing:.14em;text-transform:uppercase;color:var(--accent);font-weight:600}
.t-up p{margin:4px 0 0;font:400 19px/1.25 var(--display);color:var(--deep)}
.t-trip{grid-column:span 2;color:#fff;min-height:300px;display:flex;flex-direction:column;justify-content:flex-end;background:linear-gradient(90deg,rgba(18,71,90,.88) 0%%,rgba(18,71,90,.25) 80%%),url('%(kili)s') center/cover}
.t-trip .eyebrow{color:var(--water-lt)}
.t-trip h3{color:#fff;font-size:34px;line-height:1.08;margin:10px 0 16px;max-width:13em;font-weight:300}
.sample{margin-top:16px;font-size:12.5px;color:var(--ink-2)}
footer{margin-top:84px;padding:30px 0;border-top:1px solid var(--line);font-size:13.5px;color:var(--ink-2)}
footer .wrap{display:flex;flex-wrap:wrap;gap:10px 30px;justify-content:space-between}
@media (max-width:1080px){nav{display:none}.bento{grid-template-columns:1fr 1fr}.build{grid-template-columns:1fr}.sum{position:static}}
@media (max-width:700px){.wrap{padding:0 16px}.slot,.my{display:none}.wm{font-size:13px;letter-spacing:.22em}.cur button{padding:5px 8px}
 .bento{grid-template-columns:1fr}.lead,.pic,.t-funds,.t-trip{grid-column:auto}.lead{min-height:440px;padding:28px}.gifts{grid-template-columns:1fr}section.blk{padding-top:56px}}
""" % dict(ocean=U("1505142468610-359e7d316be0", 1200, 1200), hands=U("1538300342682-cf57afb97285", 1200, 600), kili=U("1489392191049-fc10c97e64b6", 1200, 600))

flow_body = """
<header><div class="wrap bar">
  <a class="brand" href="#top" aria-label="Global Angels Foundation home"><span class="slot">official<br>logo</span><span class="wm">GLOBAL ANGELS<small>FOUNDATION</small></span></a>
  <nav aria-label="Main"><a href="#top">Tsavo</a><a href="#give">Give</a><a href="#impact">My Impact</a><a href="#trips">Trips</a><a href="#foot">Our History</a></nav>
  <div class="cur" role="group" aria-label="Currency"><button type="button" data-cur="GBP" aria-pressed="true">GBP</button><button type="button" data-cur="EUR" aria-pressed="false">EUR</button><button type="button" data-cur="USD" aria-pressed="false">USD</button></div>
  <a class="btn deep my" href="#impact">My Impact</a>
</div></header>
<main class="wrap" id="top">
<section class="bento hero">
  <div class="tile lead">
    <div class="eyebrow">Tsavo, Kenya</div>
    <h1>Giving that <em>flows</em> to where it is needed.</h1>
    <p>Build your own gift, see what it adds up to, and follow it to the village it reaches.</p>
    <div class="cta"><a class="btn white" href="#give">Build your gift</a><a class="btn line" style="background:none;color:#fff;border-color:rgba(255,255,255,.5)" href="#impact">Follow a gift</a></div>
  </div>
  <div class="tile promise"><div><b>100%%</b><p>Every penny of your public donation goes to the project you choose.</p></div><span class="sig">Molly x</span></div>
  <div class="tile today"><div><div class="eyebrow" style="color:var(--accent)">Your gift today</div><div class="big num" id="heroTotal"></div><div class="aid num" id="heroAid"></div></div><a href="#basket"><span class="bagCount">0</span> gifts in your basket. Review</a></div>
  <div class="tile pic"><span><b>Clean water comes first.</b>Placeholder photo. Swap for the Tsavo water pan.</span></div>
</section>

<section class="blk" id="give">
  <div class="head"><div><div class="eyebrow">Build your personalised impact</div><h2>Choose the gifts. <em>Watch the total grow.</em></h2></div>
  <p>Every gift goes to its own fund. Gift Aid is added only where a gift is eligible, and you see it as you build.</p></div>
  <div class="build">
    <div>
      <div class="chips" id="chips" role="group" aria-label="Filter gifts"></div>
      <div class="gifts" id="gifts"></div>
    </div>
    <aside class="sum" id="basket" aria-label="Impact summary">
      <h3>Impact summary <small><span class="bagCount">0</span> gifts</small></h3>
      <div class="freq" role="group" aria-label="How often"><button type="button" data-freq="once" aria-pressed="true">One time</button><button type="button" data-freq="monthly" aria-pressed="false">Monthly Angel Club</button></div>
      <ul class="lines" id="lines"></ul>
      %(opts)s
      <div class="sums num" id="sums"></div>
      <div class="pay"><button class="btn ap" type="button" data-pay="apple">Apple Pay</button><button class="btn line" type="button" data-pay="google">Google Pay</button><button class="btn teal card" type="button" data-pay="card">Pay by card</button></div>
      <p class="fine" id="fine"></p>
    </aside>
  </div>
</section>

<section class="blk imp" id="impact">
  <div class="head"><div><div class="eyebrow">My Impact</div><h2>Follow your gift <em>downstream.</em></h2></div>
  <p>No password to remember. We email you a link, and you see every gift, receipt and update for the funds you supported.</p></div>
  <div class="bento">
    <div class="tile t-total"><div class="eyebrow">Sarah M. · Angel since 2024</div><div class="big num">£1,250</div><p>given across 9 gifts</p>
      <dl class="num"><dt>Gift Aid added</dt><dd>£287.50</dd><dt>Monthly Angel Club</dt><dd>£25</dd></dl></div>
    <div class="tile t-funds"><h3>Where it went</h3>
      <div class="fund"><div class="t"><b>Tsavo water pan</b><span class="num">88%%</span></div><div class="meter"><i style="width:88%%"></i></div><small>You gave £610. Lining completed, pump on order.</small></div>
      <div class="fund"><div class="t"><b>Classrooms for Tsavo</b><span class="num">64%%</span></div><div class="meter"><i style="width:64%%"></i></div><small>You gave £480. 32 of 50 desks delivered.</small></div>
      <div class="fund"><div class="t"><b>Mother and baby clinic</b><span class="num">41%%</span></div><div class="meter"><i style="width:41%%"></i></div><small>You gave £160. Clinic days funded to March.</small></div></div>
    <div class="tile t-sign"><div><h3>Sign in by email</h3><p>Open the link we send. It works once and expires.</p></div>
      <div><div class="mail">sarah@example.org</div><button class="btn deep" style="margin-top:8px" type="button" data-pay="receipt">Download receipts</button></div></div>
    <div class="tile t-up"><div class="ph" style="background-image:url('%(u1)s')"></div><div class="tx"><time>12 Dec · Water</time><p>The water pan held its first full week of rain.</p></div></div>
    <div class="tile t-up"><div class="ph" style="background-image:url('%(u2)s')"></div><div class="tx"><time>28 Nov · Education</time><p>Sixteen new desks arrived, two of them yours.</p></div></div>
    <div class="tile t-trip" id="trips"><div class="eyebrow">Discovery &amp; Volunteer Trips</div><h3>Come and stand where your gift landed.</h3><div><button class="btn white" type="button" data-pay="enquire">Explore the trips</button></div></div>
  </div>
  <p class="sample">Sample donor and sample figures, shown to illustrate the dashboard.</p>
</section>
</main>
<footer id="foot"><div class="wrap"><span>The Global Angels Foundation · UK Registered Charity No. 1102826</span><span>Our History · Privacy · Contact</span><span>Concept by SoftAIConnect</span></div></footer>
""" % dict(opts=OPTS, u1=U("1547471080-7cc2caa01a7e", 600, 320), u2=U("1509099836639-18ba1795216d", 600, 320))

flow_js = r"""
const T={
 gift:(g,q)=>`<article class="g${q?' on':''}"><span class="blob" style="background-image:url('${IMG(g.img,200,200)}')"></span>
   <div><small class="${g.ga?'':'no'}">${g.fund} fund · ${g.ga?'Gift Aid':'no Gift Aid'}</small><h3>${g.n}</h3><p>${g.d}</p></div>
   <div class="end"><b class="num">${money(g.pr[S.cur])}</b>${stepper(g)}</div></article>`,
 extra:`<div class="own"><div><b>Or give your own amount</b><span>It goes to the Tsavo general fund, where it is needed most.</span></div>
   <form id="ownForm"><label class="sr" for="ownAmt">Amount</label><input id="ownAmt" type="number" min="1" step="1" placeholder="Amount" inputmode="numeric"><button class="btn deep" type="submit">Add</button></form></div>`,
 line:l=>`<li><span>${l.q>1?l.q+' × ':''}${l.n}</span><span class="f">${l.fund} fund · <i class="${l.ga?'':'no'}">${l.ga?'Gift Aid eligible':'not eligible'}</i></span>
   <span class="a num">${money(l.amt)}<button type="button" data-rm="${l.id}">Remove</button></span></li>`,
 sums:o=>`<div class="split"><i style="flex:${o.sub||1}"></i>${o.aid?`<i class="a" style="flex:${o.aid}"></i>`:''}</div>
   <div class="legend"><span>Your gifts <b>${money(o.sub)}</b></span>${o.aid?`<span class="a">Gift Aid <b>+${money(o.aid)}</b></span>`:o.gbp?'<span>Gift Aid not added</span>':'<span>Gift Aid is for GBP gifts</span>'}</div>
   ${o.fee?`<div class="legend"><span>Card fee covered <b>${money(o.fee)}</b></span></div>`:''}
   <div class="tot"><span>Reaches the projects<br><b style="font:600 16px var(--body);color:var(--accent);letter-spacing:0">${money(o.reach)}</b></span><b>${money(o.total)}<small>${o.per||' you pay'}</small></b></div>`,
 after:o=>{$('#heroTotal').textContent=money(o.reach);$('#heroAid').textContent=o.aid?'includes '+money(o.aid)+' Gift Aid':'reaches the projects'}
};
"""

# ---------------------------------------------------------------- 3. RADIANT CHANGEMAKER
rad_css = """
:root{
  /* Layout idea: a fashion magazine issue. Full-bleed cover photo, a numbered lookbook of gifts,
     the basket as a paper receipt, the donor record as a stamped passport. Wine leads, gold stamps. */
  color-scheme:light;
  --bg:#FDFBF7; --paper:#FFFFFF; --blush:#F6E9E6; --line:#E6DCD2;
  --accent:#9E2A4B; --wine-dk:#641A30; --gold:#BDA769; --gold-dk:#8F7A3F;
  --ink:#2A2529; --ink-2:#6B6165; --focus:#9E2A4B;
  --conceptbg:#2A2529; --conceptfg:#E9DFD6;
  --display:"Bodoni Moda","Didot","Bodoni MT",Georgia,serif;
  --body:"Hanken Grotesk","Helvetica Neue",system-ui,sans-serif;
  --sign:"Mrs Saint Delafield",cursive;
}
h1,h2,h3{font-weight:500;letter-spacing:-.015em}
em{font-style:italic;color:var(--accent)}
header{background:var(--bg);border-bottom:1px solid var(--line);position:sticky;top:0;z-index:20}
.bar{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;height:84px;gap:20px}
nav{display:flex;gap:24px}
nav a{text-decoration:none;font-size:13px;letter-spacing:.14em;text-transform:uppercase;color:var(--ink)}
nav a:hover{color:var(--accent)}
.brand{text-decoration:none;text-align:center;display:flex;align-items:center;gap:12px}
.slot{width:34px;height:42px;border:1px dashed var(--gold-dk);border-radius:99px 99px 4px 4px;display:grid;place-items:center;font-size:7.5px;line-height:1.1;text-align:center;text-transform:uppercase;letter-spacing:.08em;color:var(--gold-dk)}
.wm{letter-spacing:.34em;font-size:17px;line-height:1.1;text-align:left}
.wm small{display:block;font-size:8.5px;letter-spacing:.44em;color:var(--gold-dk);margin-top:4px}
.right{display:flex;justify-content:flex-end;align-items:center;gap:14px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:15px 28px;font-size:13px;letter-spacing:.16em;text-transform:uppercase;font-weight:600;text-decoration:none;border:1px solid transparent;border-radius:2px}
.btn.wine{background:var(--accent);color:#fff}.btn.wine:hover{background:var(--wine-dk)}
.btn.out{border-color:#fff;color:#fff;background:none}
.btn.ink{background:var(--ink);color:#fff}
.btn.gold{background:var(--gold);color:var(--ink)}
.btn.line{border-color:var(--ink);background:none}
.pass-link{font-size:13px;letter-spacing:.14em;text-transform:uppercase;text-decoration:none;border-bottom:1px solid var(--accent);padding-bottom:2px}
.cover{position:relative;color:#fff;min-height:640px;display:flex;align-items:flex-end;background:linear-gradient(100deg,rgba(60,14,28,.88) 0%%,rgba(60,14,28,.45) 48%%,rgba(60,14,28,.05) 100%%),url('%(cover)s') center 30%%/cover}
.cover .wrap{width:100%%;padding-top:80px;padding-bottom:64px;position:relative}
.cover .eyebrow{color:#EBD9B0}
.cover h1{font-size:clamp(50px,7vw,104px);line-height:.94;margin:18px 0 22px;max-width:9.5em}
.cover h1 em{color:#F0C9D2}
.cover p{font-size:19px;max-width:30em;margin:0 0 30px;color:#F6E9E6}
.cta{display:flex;flex-wrap:wrap;gap:12px}
.stamp{position:absolute;right:28px;bottom:54px;width:150px;height:150px;border-radius:50%%;background:var(--gold);color:var(--ink);display:grid;place-items:center;text-align:center;transform:rotate(-10deg);box-shadow:0 0 0 6px rgba(189,167,105,.35)}
.stamp::before{content:"";position:absolute;inset:8px;border-radius:50%%;border:1px dashed var(--ink)}
.stamp b{font:500 44px/1 var(--display);display:block}
.stamp i{font-style:normal;font-size:10px;letter-spacing:.24em;text-transform:uppercase;font-weight:600}
.stamp span{font:400 30px/1 var(--sign);display:block;margin-top:2px}
.strip{background:var(--blush);border-bottom:1px solid var(--line)}
.strip .wrap{display:flex;flex-wrap:wrap;gap:6px 30px;justify-content:space-between;padding-top:16px;padding-bottom:16px;font:italic 400 21px var(--display);color:var(--accent)}
section.blk{padding:88px 0}
.head{display:grid;grid-template-columns:1fr auto;gap:20px;align-items:end;margin-bottom:30px;border-bottom:1px solid var(--ink);padding-bottom:22px}
.head .eyebrow{color:var(--accent)}
.head h2{font-size:clamp(40px,5vw,68px);line-height:.98;margin-top:10px}
.chips{display:flex;flex-wrap:wrap;gap:20px}
.chips button{background:none;border:0;border-bottom:1px solid transparent;padding:4px 0;font-size:13px;letter-spacing:.14em;text-transform:uppercase;color:var(--ink-2)}
.chips button[aria-pressed="true"]{color:var(--accent);border-color:var(--accent);font-weight:600}
.gifts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:34px 22px}
.look{display:flex;flex-direction:column}
.look .ph{position:relative;aspect-ratio:3/4;background-size:cover;background-position:center;outline:1px solid var(--line)}
.look.on .ph{outline:3px solid var(--accent);outline-offset:3px}
.look .no{position:absolute;left:12px;top:10px;font:italic 400 20px var(--display);color:#fff;text-shadow:0 1px 8px rgba(0,0,0,.6)}
.look .tag{position:absolute;right:0;bottom:0;background:var(--bg);font-size:10.5px;letter-spacing:.14em;text-transform:uppercase;padding:6px 10px;font-weight:600;color:var(--accent)}
.look .tag.no2{color:var(--gold-dk)}
.look small{font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:var(--ink-2);margin-top:14px}
.look h3{font-size:25px;line-height:1.08;margin:4px 0 6px}
.look p{margin:0 0 14px;font-size:14.5px;color:var(--ink-2);flex:1}
.look .row{display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--line);padding-top:12px}
.look .row b{font:500 26px/1 var(--display)}
.add{background:none;border:1px solid var(--ink);padding:9px 16px;font-size:11.5px;letter-spacing:.16em;text-transform:uppercase;font-weight:600;border-radius:2px}
.add:hover{background:var(--accent);border-color:var(--accent);color:#fff}
.ownc{background:var(--accent);color:#fff;padding:26px;display:flex;flex-direction:column;justify-content:space-between;gap:20px;aspect-ratio:3/4}
.ownc h3{font-size:34px;line-height:1.02;font-style:italic;font-weight:400}
.ownc p{margin:10px 0 0;color:#F6E9E6;font-size:14.5px}
.ownc form{display:grid;gap:8px}
.ownc input{border:0;padding:12px 14px;background:#fff;border-radius:2px;color:var(--ink);width:100%%}
.ownc .btn{padding:12px}
.receipt{background:var(--blush)}
.paper{background:var(--paper);display:grid;grid-template-columns:1.1fr .9fr;box-shadow:0 30px 70px -50px rgba(100,26,48,.7);position:relative}
.paper::before,.paper::after{content:"";position:absolute;left:0;right:0;height:10px;background:radial-gradient(circle at 8px 0,var(--blush) 6px,transparent 6.5px) 0 0/16px 10px repeat-x}
.paper::before{top:0}.paper::after{bottom:0;transform:scaleY(-1)}
.paper>div{padding:44px 40px}
.paper>div+div{border-left:1px dashed var(--line)}
.paper h2{font-size:42px;line-height:1}
.paper h2 small{font:600 12px var(--body);letter-spacing:.16em;text-transform:uppercase;color:var(--accent);margin-left:10px;vertical-align:middle}
.lines{list-style:none;margin:20px 0 0;padding:0}
.lines li{display:grid;grid-template-columns:1fr auto;gap:0 14px;padding:14px 0;border-bottom:1px dashed var(--line)}
.lines .n{font:500 21px/1.2 var(--display)}
.lines .f{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--ink-2)}
.lines .f i{font-style:normal;color:var(--accent);font-weight:600}.lines .f i.no{color:var(--gold-dk)}
.lines .a{grid-row:1/3;grid-column:2;text-align:right;align-self:center;font-weight:600;font-size:17px}
.lines .a button{display:block;margin-left:auto;background:none;border:0;font-size:11.5px;text-decoration:underline;color:var(--ink-2);padding:0;font-weight:400}
.freq{display:grid;grid-template-columns:1fr 1fr;border:1px solid var(--ink);margin-bottom:6px}
.freq button{background:none;border:0;padding:11px;font-size:12px;letter-spacing:.14em;text-transform:uppercase}
.freq button[aria-pressed="true"]{background:var(--ink);color:#fff;font-weight:600}
.sums{margin-top:18px;border-top:1px solid var(--ink);padding-top:12px;display:grid;gap:5px}
.sums div{display:flex;justify-content:space-between;font-size:14.5px;color:var(--ink-2)}
.sums .aid{color:var(--accent);font-weight:600}
.sums .tot{font:500 34px/1.2 var(--display);color:var(--ink);align-items:baseline;margin-top:4px}
.sums .tot small{font:400 13px var(--body);color:var(--ink-2)}
.sums .reach{color:var(--gold-dk);font-weight:600}
.pay{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px}
.pay .btn{padding:14px 8px;font-size:12px}.pay .card{grid-column:1/-1}
.fine{font-size:12px;color:var(--ink-2);margin:12px 0 0}
.pill{position:fixed;right:22px;bottom:22px;z-index:40;background:var(--accent);color:#fff;text-decoration:none;border-radius:99px;padding:12px 14px 12px 22px;display:flex;align-items:center;gap:12px;font-size:13px;letter-spacing:.12em;text-transform:uppercase;font-weight:600;box-shadow:0 14px 34px -14px rgba(100,26,48,.9);border:2px solid var(--gold)}
.pill b{background:#fff;color:var(--accent);border-radius:99px;min-width:28px;height:28px;display:grid;place-items:center;font-size:13px;letter-spacing:0}
.passp{background:linear-gradient(140deg,var(--wine-dk),var(--accent));color:#fff}
.passp .head{border-color:rgba(255,255,255,.5)}
.passp .head .eyebrow{color:#EBD9B0}.passp .head h2 em{color:#EBD9B0}
.passp .head p{margin:0;max-width:26em;color:#F6E9E6}
.pgrid{display:grid;grid-template-columns:400px 1fr;gap:34px;align-items:start}
.book{background:var(--bg);color:var(--ink);padding:30px;border:1px solid var(--gold);outline:1px solid var(--gold);outline-offset:-8px}
.book .who{display:flex;justify-content:space-between;font-size:11.5px;letter-spacing:.16em;text-transform:uppercase;color:var(--ink-2)}
.book h3{font-size:36px;margin:14px 0 2px;font-style:italic;font-weight:400}
.book .big{font:500 20px var(--body)}
.stamps{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin:24px 0}
.st{aspect-ratio:1;border-radius:50%%;border:1.5px dashed var(--line);display:grid;place-items:center;text-align:center;font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--ink-2);line-height:1.3}
.st b{display:block;font:italic 400 19px/1.1 var(--display);letter-spacing:0;text-transform:none}
.st.got{border:2px solid var(--accent);color:var(--accent);transform:rotate(-7deg);box-shadow:inset 0 0 0 4px var(--bg),inset 0 0 0 5px var(--accent)}
.st.got:nth-child(odd){transform:rotate(6deg)}
.st.pend{border:1.5px dashed var(--gold-dk);color:var(--gold-dk);background:#FBF6E8}
.book .btn{width:100%%}
.side h3{font-size:28px;margin-bottom:16px;font-style:italic;font-weight:400}
.ups{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:34px}
.up .ph{aspect-ratio:16/10;background-size:cover;background-position:center}
.up time{display:block;margin-top:12px;font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:#EBD9B0}
.up p{margin:4px 0 0;font:400 22px/1.2 var(--display)}
table{width:100%%;border-collapse:collapse;font-size:15px}
th{text-align:left;font-size:11px;letter-spacing:.16em;text-transform:uppercase;font-weight:600;color:#EBD9B0;padding:0 0 10px;border-bottom:1px solid rgba(255,255,255,.5)}
td{padding:12px 0;border-bottom:1px solid rgba(255,255,255,.2)}
td:last-child,th:last-child{text-align:right}
td button{background:none;border:0;color:#fff;text-decoration:underline;padding:0;font-size:14px}
.sample{margin-top:18px;font-size:12.5px;color:#EFD5DB}
.trips .wrap{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:center}
.trips .ph{aspect-ratio:4/5;background:url('%(kili)s') center/cover;position:relative}
.trips .ph::after{content:"Placeholder photo";position:absolute;left:0;bottom:0;background:var(--bg);font-size:10.5px;letter-spacing:.14em;text-transform:uppercase;padding:6px 10px;color:var(--ink-2)}
.trips .eyebrow{color:var(--accent)}
.trips h2{font-size:clamp(40px,4.8vw,66px);line-height:.98;margin:12px 0 18px}
.trips p{color:var(--ink-2);font-size:17px;max-width:30em;margin:0 0 24px}
.trips ol{list-style:none;margin:0 0 30px;padding:0;border-top:1px solid var(--ink)}
.trips li{display:grid;grid-template-columns:60px 1fr;padding:14px 0;border-bottom:1px solid var(--line);align-items:baseline}
.trips li i{font:italic 400 24px var(--display);color:var(--accent)}
.trips li b{font:500 22px var(--display)}
footer{background:var(--ink);color:#BDB3B0;font-size:13.5px;padding:32px 0 86px}
footer .wrap{display:flex;flex-wrap:wrap;gap:10px 30px;justify-content:space-between}
@media (max-width:1080px){nav{display:none}.bar{grid-template-columns:auto 1fr}.gifts{grid-template-columns:repeat(2,minmax(0,1fr))}.paper,.pgrid,.trips .wrap{grid-template-columns:1fr}.paper>div+div{border-left:0;border-top:1px dashed var(--line)}.stamp{width:120px;height:120px;top:24px;bottom:auto}.stamp b{font-size:34px}}
@media (max-width:640px){.wrap{padding:0 16px}.slot,.pass-link{display:none}.wm{font-size:13px;letter-spacing:.22em}.cur button{padding:5px 8px}.head{grid-template-columns:1fr}.gifts{grid-template-columns:1fr}.ownc{aspect-ratio:auto}.paper>div{padding:34px 22px}.ups{grid-template-columns:1fr}section.blk{padding:56px 0}.cover{min-height:560px}}
""" % dict(cover=U("1509099836639-18ba1795216d", 1800, 1100), kili=U("1489392191049-fc10c97e64b6", 900, 1100))

rad_body = """
<header><div class="wrap bar">
  <nav aria-label="Main"><a href="#top">Tsavo</a><a href="#give">Give</a><a href="#trips">Trips</a><a href="#foot">Our History</a></nav>
  <a class="brand" href="#top" aria-label="Global Angels Foundation home"><span class="slot">official<br>logo</span><span class="wm">GLOBAL ANGELS<small>FOUNDATION</small></span></a>
  <div class="right"><div class="cur" role="group" aria-label="Currency"><button type="button" data-cur="GBP" aria-pressed="true">GBP</button><button type="button" data-cur="EUR" aria-pressed="false">EUR</button><button type="button" data-cur="USD" aria-pressed="false">USD</button></div><a class="pass-link" href="#passport">My Passport</a></div>
</div></header>

<section class="cover" id="top"><div class="wrap">
  <div class="eyebrow">The Tsavo Edit · Kenya</div>
  <h1>Be the reason a village <em>celebrates.</em></h1>
  <p>Pick the gifts that matter to you, give them in someone's name, and collect the story of every one.</p>
  <div class="cta"><a class="btn wine" href="#give">Personalise your gift</a><a class="btn out" href="#trips">Explore the trips</a></div>
  <div class="stamp"><div><b>100%%</b><i>Promise</i><span>Molly x</span></div></div>
</div></section>
<div class="strip"><div class="wrap"><span>Water</span><span>Food</span><span>Education</span><span>Health</span><span>Livelihoods</span><span>Environment</span></div></div>

<section class="blk" id="give"><div class="wrap">
  <div class="head"><div><div class="eyebrow">Make a direct impact</div><h2>The Giving <em>Edit</em></h2></div><div class="chips" id="chips" role="group" aria-label="Filter gifts"></div></div>
  <div class="gifts" id="gifts"></div>
</div></section>

<section class="blk receipt" id="basket"><div class="wrap"><div class="paper">
  <div><h2>Your Giving Basket <small><span class="bagCount">0</span> gifts</small></h2><ul class="lines" id="lines"></ul></div>
  <div>
    <div class="freq" role="group" aria-label="How often"><button type="button" data-freq="once" aria-pressed="true">Give once</button><button type="button" data-freq="monthly" aria-pressed="false">Monthly Angel</button></div>
    %(opts)s
    <div class="sums num" id="sums"></div>
    <div class="pay"><button class="btn ink" type="button" data-pay="apple">Apple Pay</button><button class="btn line" type="button" data-pay="google">Google Pay</button><button class="btn wine card" type="button" data-pay="card">Pay by card</button></div>
    <p class="fine" id="fine"></p>
  </div>
</div></div></section>

<section class="blk passp" id="passport"><div class="wrap">
  <div class="head"><div><div class="eyebrow">My Impact</div><h2>Your Angel <em>Passport</em></h2></div><p>One stamp for every pillar you have supported. Sign in with a link sent to your email, no password.</p></div>
  <div class="pgrid">
    <div class="book"><div class="who"><span>Angel Passport</span><span>Since 2024</span></div><h3>Sarah M.</h3><div class="big num">£1,250 given · £287.50 Gift Aid</div>
      <div class="stamps" id="stamps"></div>
      <button class="btn wine" type="button" data-pay="receipt">Download Gift Aid receipt</button></div>
    <div class="side">
      <h3>Field updates for your funds</h3>
      <div class="ups">
        <div class="up"><div class="ph" style="background-image:url('%(u1)s')"></div><time>12 Dec · Water</time><p>The water pan held its first full week of rain.</p></div>
        <div class="up"><div class="ph" style="background-image:url('%(u2)s')"></div><time>28 Nov · Education</time><p>Sixteen new desks arrived, two of them yours.</p></div>
      </div>
      <h3>Donation history</h3>
      <table class="num"><thead><tr><th>Date</th><th>Gift</th><th>Fund</th><th>Amount</th><th>Receipt</th></tr></thead><tbody>
        <tr><td>1 Dec 2026</td><td>Monthly Angel</td><td>Water</td><td>£25</td><td><button type="button" data-pay="receipt">PDF</button></td></tr>
        <tr><td>14 Nov 2026</td><td>2 × School desk for two</td><td>Education</td><td>£120</td><td><button type="button" data-pay="receipt">PDF</button></td></tr>
        <tr><td>2 Oct 2026</td><td>A share of the water pan</td><td>Water</td><td>£60</td><td><button type="button" data-pay="receipt">PDF</button></td></tr>
      </tbody></table>
      <p class="sample">Sample donor and sample figures, shown to illustrate the passport.</p>
    </div>
  </div>
</div></section>

<section class="blk trips" id="trips"><div class="wrap">
  <div class="ph"></div>
  <div><div class="eyebrow">Discovery &amp; Volunteer Trips</div><h2>Go and <em>meet them.</em></h2>
    <p>Travel to Tsavo with the Global Angels team and see the work for yourself.</p>
    <ol><li><i>01</i><b>Meet the community</b></li><li><i>02</i><b>Work on a project</b></li><li><i>03</i><b>See Tsavo at sunrise</b></li></ol>
    <button class="btn wine" type="button" data-pay="enquire">Enquire about a trip</button></div>
</div></section>
<footer id="foot"><div class="wrap"><span>The Global Angels Foundation · UK Registered Charity No. 1102826</span><span>Our History · Privacy · Contact</span><span>Concept by SoftAIConnect</span></div></footer>
<a class="pill" href="#basket">Your Giving Basket <span class="num" id="pillTotal"></span><b class="bagCount">0</b></a>
""" % dict(opts=OPTS, u1=U("1547471080-7cc2caa01a7e", 700, 440), u2=U("1504159506876-f8338247a14a", 700, 440))

rad_js = r"""
const PILLARS=['Water','Food','Education','Health','Livelihoods','Environment'],GOT=['Water','Education'];
const T={
 gift:(g,q,i)=>`<article class="look${q?' on':''}"><div class="ph" style="background-image:url('${IMG(g.img,600,800)}')"><span class="no">No. ${String(i).padStart(2,'0')}</span><span class="tag${g.ga?'':' no2'}">${g.ga?'Gift Aid':'No Gift Aid'}</span></div>
   <small>${g.fund} fund</small><h3>${g.n}</h3><p>${g.d}</p>
   <div class="row"><b class="num">${money(g.pr[S.cur])}</b>${q?stepper(g):`<button class="add" type="button" data-inc="${g.id}">Add to basket</button>`}</div></article>`,
 extra:`<div class="ownc"><div><h3>Or name your own amount.</h3><p>It goes to the Tsavo general fund, where it is needed most.</p></div>
   <form id="ownForm"><label class="sr" for="ownAmt">Amount</label><input id="ownAmt" type="number" min="1" step="1" placeholder="Amount" inputmode="numeric"><button class="btn gold" type="submit">Add to basket</button></form></div>`,
 line:l=>`<li><span class="n">${l.q>1?l.q+' × ':''}${l.n}</span><span class="f">${l.fund} fund · <i class="${l.ga?'':'no'}">${l.ga?'Gift Aid eligible':'not eligible'}</i></span>
   <span class="a num">${money(l.amt)}<button type="button" data-rm="${l.id}">Remove</button></span></li>`,
 sums:o=>`<div><span>Gifts</span><span>${money(o.sub)}</span></div>
   ${o.fee?`<div><span>Card fee covered</span><span>${money(o.fee)}</span></div>`:''}
   ${o.aid?`<div class="aid"><span>Gift Aid on ${money(o.elig)} of eligible gifts</span><span>+${money(o.aid)}</span></div>`:''}
   <div class="tot"><span>You pay</span><span>${money(o.total)}<small>${o.per}</small></span></div>
   <div class="reach"><span>Reaches the projects</span><span>${money(o.reach)}</span></div>`,
 after:o=>{
   $('#pillTotal').textContent=money(o.total);
   const inBag=o.L.map(l=>l.fund);
   $('#stamps').innerHTML=PILLARS.map(p=>GOT.includes(p)?`<div class="st got"><span><b>${p}</b>stamped</span></div>`
     :inBag.includes(p)?`<div class="st pend"><span><b>${p}</b>in your basket</span></div>`:`<div class="st"><span><b>${p}</b>not yet</span></div>`).join('');
 }
};
"""

open(OUT + "/living-in-flow.html", "w", encoding="utf-8").write(page(
    "Global Angels living in flow concept",
    "family=Fraunces:ital,opsz,wght@0,9..144,300..500;1,9..144,300..500&family=Figtree:wght@400;500;600&family=Mrs+Saint+Delafield",
    flow_css, flow_body, flow_js))
open(OUT + "/radiant-changemaker.html", "w", encoding="utf-8").write(page(
    "Global Angels radiant changemaker concept",
    "family=Bodoni+Moda:ital,opsz,wght@0,6..96,400..600;1,6..96,400..600&family=Hanken+Grotesk:wght@400;500;600&family=Mrs+Saint+Delafield",
    rad_css, rad_body, rad_js))
print("ok")
