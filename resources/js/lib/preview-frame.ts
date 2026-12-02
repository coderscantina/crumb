import type { Config, LocaleFile } from '../../../packages/runtime/src/contract'

/** What the preview shows: a layer, or the page after the choice with the way back to the settings. */
export type PreviewLayer = 'banner' | 'settings' | 'after'

export interface PreviewBanner {
  config: Config
  texts: LocaleFile
}

/** What the document below offers the admin once the banner's UI chunk has loaded. */
export interface PreviewFrame extends Window {
  /** Draws the banner again in place, without reloading anything. `link` shows a link to the settings in the page's footer. */
  crumbPreview?: (banner: PreviewBanner, layer: PreviewLayer, link: string | null) => void
}

// Written in two parts, or a parser of this file takes it for the end of a script.
const END = '<' + '/script>'

/**
 * The stand-in page of the banner preview. The published loader runs once and
 * fetches the UI chunk; from then on `crumbPreview()` hands that chunk each
 * new config and draws again at once. Nothing is stored and no beacon leaves:
 * the page clears the consent cookie first and stubs sendBeacon, the locale
 * fetch and the region lookup. The frame element gets a `crumb-ready` event
 * once it can draw, and `crumb-failed` when the loader did not load.
 */
export const previewDocument = (banner: PreviewBanner, compact: boolean): string => {
  // `<` escaped so nothing in a text can end the script element early.
  const data = JSON.stringify(banner).replace(/</g, '\\u003c')
  const loader = new URL('/api/runtime/loader.js', location.origin).href
  return `<!doctype html><html lang="${banner.texts.locale}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>:root{color-scheme:light dark}body{margin:0;font:15px/1.6 system-ui,sans-serif;background:light-dark(#f4f4f6,#121215);color:light-dark(#3a3a40,#b9b9c0)}
main{max-width:720px;margin:0 auto;padding:40px 24px;display:grid;gap:16px}${compact ? 'html{zoom:.5}' : ''}i{display:block;height:12px;border-radius:6px;background:light-dark(#dcdce2,#2a2a30)}main i:nth-child(1){height:28px;width:60%}main i:nth-child(3n){width:85%}
footer{position:fixed;inset:auto 0 0;display:flex;align-items:center;justify-content:center;gap:24px;padding:14px 24px;background:light-dark(#e6e6eb,#1d1d22)}footer[hidden]{display:none}footer i{width:72px}footer a{color:inherit;white-space:nowrap}</style>
<script>(function(){var p=${data},factory,host,ui,starting=true,shown,scrolls={};
try{document.cookie='crumb=; max-age=0; path=/';localStorage.removeItem('crumb')}catch(e){}
navigator.sendBeacon=function(){return true};
var f=self.fetch.bind(self);self.fetch=function(u,o){u=String(u);
if(u.indexOf(p.config.locales.base)===0)return Promise.resolve(new Response(JSON.stringify(p.texts),{headers:{'content-type':'application/json'}}));
if(u===p.config.endpoint+'/region')return Promise.resolve(new Response('{"region":null}',{headers:{'content-type':'application/json'}}));
return f(u,o)};
self.crumbConfig=p.config;
var tell=function(name){frameElement.dispatchEvent(new Event(name))};
self.crumbFailed=function(){tell('crumb-failed')};
/* The loader gets a stand-in for the UI that passes its calls to the one drawn last. Its own first call is dropped: the admin says what to draw. */
Object.defineProperty(self,'__crumbUi',{set:function(made){factory=made},get:function(){return factory&&function(given){host=given;
setTimeout(function(){starting=false});tell('crumb-ready');
return{show:function(settings){starting||ui.show(settings)},close:function(){ui&&ui.close()},button:function(){starting||ui.button()},placeholder:function(){}}}}});
var layers=function(){var root=document.querySelector('[data-crumb-banner]');return root?[].slice.call(root.shadowRoot.querySelectorAll('.layer,.body')):[]};
self.crumbPreview=function(next,layer,link){
if(shown)scrolls[shown]=layers().map(function(element){return element.scrollTop});
var scrolled=scrolls[layer]||[];shown=layer;
/* The modal layout takes the focus as it opens, and would take it from the field being typed in. A page that is not rendered cannot have it; this all happens before the browser paints. */
var page=document.documentElement;page.style.display='none';
if(ui)ui.close();
var old=document.querySelector('[data-crumb-button]');if(old)old.remove();
p.texts=next.texts;Object.assign(p.config,next.config);page.lang=next.texts.locale;
ui=factory(Object.assign({},host,{config:p.config,texts:p.texts}));
if(layer==='after')ui.button();else{ui.show(false);if(layer==='settings')ui.show(true);
/* Drawn again on every change, the banner must not slide in each time. */
var still=document.createElement('style');still.textContent='.layer{animation:none!important}';document.querySelector('[data-crumb-banner]').shadowRoot.append(still)}
page.style.display='';
layers().forEach(function(element,index){element.scrollTop=scrolled[index]||0});
var footer=document.querySelector('footer');footer.hidden=!(layer==='after'&&link);footer.querySelector('a').textContent=link||''}
})()${END}
<script src="${loader}" onerror="crumbFailed()">${END}</head><body><main aria-hidden="true">${'<i></i>'.repeat(10)}</main><footer hidden><i></i><a href="#" onclick="crumb.open();return false"></a><i></i></footer></body></html>`
}
