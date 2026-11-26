/* Abdelhamed Funnel Health Monitor RUM Telemetry (<3KB) — Zero-blocking, Cache-safe */
(function(){
try{
var c=window.AFHM_CFG;if(!c||!c.ep||!c.tk)return;
if(c.sample<100&&Math.random()*100>c.sample)return;
var q=[],sent={},flushing=false,netTs=0;
var sid='';try{sid=sessionStorage.getItem('afhm_sid')||'';if(!sid){sid='s'+Math.random().toString(36).slice(2,10)+Date.now().toString(36);sessionStorage.setItem('afhm_sid',sid);}}catch(e){sid='m'+Date.now().toString(36);}
function ign(m){if(!c.ign||!c.ign.length)return false;for(var i=0;i<c.ign.length;i++){if(c.ign[i]&&m.indexOf(c.ign[i])!==-1)return true;}return false;}
function push(ev){
try{
var k=ev.type+'|'+(ev.msg||'').slice(0,80);
if(ev.type!=='page_view'&&ev.type!=='pixel_ok'&&sent[k])return;
sent[k]=1;q.push(ev);
if(q.length>=5)flush();else if(!flushing){flushing=true;setTimeout(flush,2500);}
}catch(e){}
}
function flush(){
flushing=false;if(!q.length)return;
var batch=q.splice(0,20);
var body=JSON.stringify({tk:c.tk,sid:sid,url:location.href,stage:c.stage,events:batch});
try{
if(navigator.sendBeacon){navigator.sendBeacon(c.ep,new Blob([body],{type:'application/json'}));return;}
}catch(e){}
try{fetch(c.ep,{method:'POST',headers:{'Content-Type':'application/json'},body:body,keepalive:true});}catch(e){}
}
var paid=/[?&](utm_source|fbclid|gclid|ttclid|ScCid)=/i.test(location.search);
push({type:'page_view',paid:paid?1:0});
if(c.js){
window.addEventListener('error',function(e){
var m=String((e&&e.message)||'JS Error');if(ign(m))return;
push({type:'js_error',msg:m,src:String((e&&e.filename)||''),stack:String((e&&e.error&&e.error.stack)||'').slice(0,1200)});
});
window.addEventListener('unhandledrejection',function(e){
var r=e&&e.reason;var m=String((r&&r.message)||r||'Promise Rejection');if(ign(m))return;
push({type:'promise_error',msg:m,stack:String((r&&r.stack)||'').slice(0,1200)});
});
}
function isWatchUrl(u){return /(wc-ajax=|\/wc\/store\/|admin-ajax\.php|contact-form-7|fluentform|wpforms|gravityforms|elementor)/i.test(u);}
if(c.ajax&&window.fetch){
var of=window.fetch;
window.fetch=function(input,init){
var u=typeof input==='string'?input:(input&&input.url)||'';
var watch=isWatchUrl(u);if(watch)netTs=Date.now();
return of.apply(this,arguments).then(function(res){
if(watch&&res&&res.status>=400)push({type:'ajax_error',msg:'Fetch HTTP '+res.status+' on '+u.split('?')[0],endpoint:u.slice(0,250),status:res.status});
return res;
},function(err){
if(watch)push({type:'ajax_error',msg:'Fetch network error: '+String(err&&err.message||err),endpoint:u.slice(0,250),status:0});
throw err;
});
};
}
if(c.ajax&&window.XMLHttpRequest){
var ox=XMLHttpRequest.prototype.open,os=XMLHttpRequest.prototype.send;
XMLHttpRequest.prototype.open=function(m,u){this._afhmU=String(u||'');return ox.apply(this,arguments);};
XMLHttpRequest.prototype.send=function(){
var u=this._afhmU||'';
if(isWatchUrl(u)){
netTs=Date.now();
this.addEventListener('loadend',function(){
if(this.status>=400||this.status===0)push({type:'ajax_error',msg:'XHR HTTP '+this.status+' on '+u.split('?')[0],endpoint:u.slice(0,250),status:this.status});
});
}
return os.apply(this,arguments);
};
}
if(c.dead){
var clk={el:null,n:0,t:0},baseSel='#place_order,.wc-block-components-checkout-place-order-button,.single_add_to_cart_button,button[type="submit"],input[type="submit"]';
if(Array.isArray(c.forms)&&c.forms.length){baseSel+=','+c.forms.map(function(s){return s+' button,'+s+' input[type="submit"]';}).join(',');}
document.addEventListener('click',function(e){
var b=e.target&&e.target.closest?e.target.closest(baseSel):null;
if(!b)return;
var now=Date.now();
if(clk.el===b&&now-clk.t<6000){clk.n++;}else{clk={el:b,n:1,t:now};}
if(clk.n>=(c.deadN||3)&&now-netTs>5000){
push({type:'dead_click',msg:'Repeated clicks ('+clk.n+') on unresponsive submit button',selector:b.id?('#'+b.id):(b.className||'submit').slice(0,80)});
clk.n=0;
}
},true);
}
if(c.spin){
var spinStart=0;
setInterval(function(){
var sp=document.querySelector('.blockUI.blockOverlay,.wc-block-components-spinner');
var vis=sp&&sp.offsetParent!==null;
if(vis){if(!spinStart)spinStart=Date.now();else if((Date.now()-spinStart)/1000>=(c.spinSec||15)){push({type:'stuck_spinner',msg:'Checkout spinner stuck for '+(c.spinSec||15)+'s+'});spinStart=0;}}
else{spinStart=0;}
},2000);
}
if(c.payDom){
setTimeout(function(){
var pm=document.querySelector('#payment,.wc-block-checkout__payment-method,.wc_payment_methods');
if(pm&&pm.getBoundingClientRect().height<10){push({type:'payment_dom_empty',msg:'Payment gateway container rendered with zero height'});}
},4000);
}
if(c.pixels){
setTimeout(function(){
var p=c.pixels,checks=[['meta','fbq'],['ga4','gtag'],['tiktok','ttq'],['snap','snaptr']];
for(var i=0;i<checks.length;i++){
if(!p[checks[i][0]])continue;
var ok=typeof window[checks[i][1]]!=='undefined'||(checks[i][0]==='ga4'&&Array.isArray(window.dataLayer));
push({type:ok?'pixel_ok':'pixel_missing',pixel:checks[i][0],msg:'Pixel not initialized: '+checks[i][0]});
}
if(Array.isArray(p.custom)){
for(var j=0;j<p.custom.length;j++){
var g=p.custom[j];if(!g)continue;
push({type:(typeof window[g]!=='undefined')?'pixel_ok':'pixel_missing',pixel:g,msg:'Custom tag missing: '+g});
}
}
},4500);
}
window.addEventListener('pagehide',flush);
}catch(e){}
})();
