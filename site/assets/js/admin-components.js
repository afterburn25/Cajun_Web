'use strict';

const contextualHelp=Array.from(document.querySelectorAll('.admin-context-help'));
for(const help of contextualHelp){
 const summary=help.querySelector(':scope > summary');
 if(!summary)continue;
 const sync=()=>summary.setAttribute('aria-expanded',String(help.open));
 help.addEventListener('toggle',sync);
 help.addEventListener('pointerenter',event=>{
  if(event.pointerType==='touch'||!matchMedia('(hover:hover) and (pointer:fine)').matches||help.open)return;
  help.dataset.hoverOpened='true';
  help.open=true;
 });
 help.addEventListener('pointerleave',()=>{
  if(help.dataset.hoverOpened!=='true')return;
  delete help.dataset.hoverOpened;
  help.open=false;
 });
 summary.addEventListener('click',event=>{
  if(help.dataset.hoverOpened!=='true')return;
  event.preventDefault();
  delete help.dataset.hoverOpened;
  help.open=true;
  sync();
 });
 summary.addEventListener('keydown',event=>{
  if(event.key==='Escape'&&help.open){event.preventDefault();help.open=false;summary.focus();}
 });
 sync();
}

document.addEventListener('pointerdown',event=>{
 for(const help of contextualHelp){
  if(help.open&&!help.contains(event.target))help.open=false;
 }
});

document.addEventListener('keydown',event=>{
 if(event.key!=='Escape')return;
 const openHelp=document.querySelector('.admin-context-help[open]');
 if(!openHelp)return;
 event.preventDefault();
 openHelp.open=false;
 openHelp.querySelector(':scope > summary')?.focus();
});

for(const form of document.querySelectorAll('form[data-admin-unsaved-warning]')){
 let changed=false;
 const markChanged=()=>{changed=true;form.dataset.unsaved='true';};
 const clearChanged=()=>{changed=false;delete form.dataset.unsaved;};
 const clearAfterUncanceled=event=>setTimeout(()=>{if(!event.defaultPrevented)clearChanged();},0);
 form.addEventListener('input',markChanged);
 form.addEventListener('change',markChanged);
 form.addEventListener('submit',clearAfterUncanceled);
 form.addEventListener('reset',clearAfterUncanceled);
 form.addEventListener('formdata',clearChanged);
 form.addEventListener('admin:form-committed',clearChanged);
 window.addEventListener('beforeunload',event=>{
  if(!changed)return;
  event.preventDefault();
  event.returnValue='';
 });
}

const errorSummaries=Array.from(document.querySelectorAll('[data-admin-error-summary]'));
for(const [summaryIndex,errorSummary] of errorSummaries.entries()){
 if(summaryIndex===0){
  errorSummary.focus({preventScroll:true});
  errorSummary.scrollIntoView({block:'nearest',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
 }
 for(const link of errorSummary.querySelectorAll('a[href^="#"]')){
  link.addEventListener('click',event=>{
   const id=link.getAttribute('href')?.slice(1);
   if(!id)return;
   const target=document.getElementById(id);
   if(!target)return;
   event.preventDefault();
   target.focus();
   target.scrollIntoView({block:'center',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
  });
 }
}
