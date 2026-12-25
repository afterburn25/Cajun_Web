'use strict';
const sidebar=document.querySelector('.admin-sidebar');
const btn=document.querySelector('.sidebar-toggle');
const navigation=document.querySelector('[data-admin-navigation]');

if(navigation){
 const groups=Array.from(navigation.querySelectorAll('[data-nav-group]'));
 const search=document.querySelector('[data-admin-nav-search]');
 const searchStatus=document.querySelector('[data-admin-nav-search-status]');
 const empty=document.querySelector('[data-admin-nav-empty]');
 const key='cwp:admin-navigation:v1:'+location.pathname+':'+navigation.dataset.navAccount;
 let saved={};
 try{const value=JSON.parse(localStorage.getItem(key)||'{}');if(value&&typeof value==='object'&&!Array.isArray(value))saved=value;}catch(e){/* Native disclosures remain usable when storage is unavailable. */}
 const snapshotGroups=()=>{
  const state={};for(const item of groups)state[item.dataset.navGroup]=item.open;
  saved=state;
  try{localStorage.setItem(key,JSON.stringify(state));}catch(e){/* Preferences are optional. */}
 };
 for(const group of groups){
  const name=group.dataset.navGroup;
  if(!group.hasAttribute('data-active')&&typeof saved[name]==='boolean')group.open=saved[name];
  group.addEventListener('toggle',()=>{
   if(search?.value.trim())return;
   snapshotGroups();
  });
 }
 if(search){
  search.closest('.admin-nav-search')?.removeAttribute('hidden');
  const directLinks=Array.from(navigation.children).filter(item=>item.matches('a[data-nav-item]'));
  const restoreGroup=group=>{group.hidden=false;group.open=group.hasAttribute('data-active')||(typeof saved[group.dataset.navGroup]==='boolean'&&saved[group.dataset.navGroup]);};
  let searching=false;
  const filter=()=>{
   const query=search.value.trim().toLocaleLowerCase();let visible=0;
   if(query&&!searching)snapshotGroups();
   searching=!!query;
   for(const link of directLinks){const match=!query||link.dataset.navLabel.includes(query);link.hidden=!match;if(match)visible++;}
   for(const group of groups){
    const links=Array.from(group.querySelectorAll('a[data-nav-item]'));
    if(!query){for(const link of links)link.hidden=false;restoreGroup(group);visible+=links.length;continue;}
    const groupMatch=group.dataset.navLabel.includes(query);let matches=0;
    for(const link of links){const match=groupMatch||link.dataset.navLabel.includes(query);link.hidden=!match;if(match)matches++;}
    group.hidden=matches===0;if(matches){group.open=true;visible+=matches;}
   }
   if(empty)empty.hidden=visible!==0||!query;
   if(searchStatus)searchStatus.textContent=query?(visible===1?'1 administration page found':visible+' administration pages found'):'';
  };
  search.addEventListener('input',filter);
  search.addEventListener('keydown',event=>{if(event.key==='Escape'&&search.value){event.preventDefault();search.value='';filter();}});
 }
}

if(sidebar&&btn){
 const mobile=matchMedia('(max-width:760px)');
 const closeButton=sidebar.querySelector('[data-admin-nav-close]');
 function sync(){
  const open=mobile.matches&&sidebar.classList.contains('open');
  sidebar.inert=mobile.matches&&!open;
  btn.setAttribute('aria-expanded',String(open));
  document.body.classList.toggle('admin-nav-open',open);
 }
 function close(restoreFocus=false){
  sidebar.classList.remove('open');sync();
  if(restoreFocus)btn.focus();
 }
 btn.addEventListener('click',()=>{
  if(sidebar.classList.contains('open')){close(true);return;}
  sidebar.classList.add('open');sync();
  const current=sidebar.querySelector('a[aria-current="page"]');
  const closedGroup=current?.closest('details:not([open])');
  const target=closedGroup?.querySelector('summary')||current||sidebar.querySelector('nav summary,nav a');
  if(target)target.focus();
 });
 if(closeButton)closeButton.addEventListener('click',()=>close(true));
 document.addEventListener('click',e=>{if(!sidebar.contains(e.target)&&!btn.contains(e.target))close();});
 document.addEventListener('keydown',e=>{
  if(e.defaultPrevented||!mobile.matches||!sidebar.classList.contains('open'))return;
  if(e.key==='Escape'){e.preventDefault();close(true);return;}
  if(e.key!=='Tab')return;
  const focusable=Array.from(sidebar.querySelectorAll('a[href],button,summary')).filter(el=>el.getClientRects().length&&getComputedStyle(el).visibility!=='hidden');
  const first=focusable[0],last=focusable[focusable.length-1];
  if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}
  else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}
 });
 mobile.addEventListener('change',()=>close());
 sync();
}

for(const fieldset of document.querySelectorAll('[data-software-editions]')){
 const cards=Array.from(fieldset.querySelectorAll('[data-software-edition]'));
 const add=fieldset.querySelector('[data-software-edition-add]');
 const count=fieldset.querySelector('[data-software-edition-count]');
 const status=fieldset.querySelector('[data-software-edition-status]');
 if(!add||!count||cards.length!==6)continue;
 const initial=Number.parseInt(count.value,10);
 cards.forEach((card,index)=>{card.hidden=index>=(Number.isInteger(initial)&&initial>=1&&initial<=cards.length?initial:1);});
 const sync=()=>{
  const visible=cards.filter(card=>!card.hidden).length;
  count.value=String(visible);
  add.hidden=visible>=cards.length;
  if(status)status.textContent=visible+' of '+cards.length+' edition slots shown.';
 };
 add.addEventListener('click',()=>{
  const next=cards.find(card=>card.hidden);if(!next)return;
  next.hidden=false;sync();
  const input=next.querySelector('input[name^="edition_name_"]');if(input)input.focus();
 });
 sync();
}

if(location.hash){
 const focusDeepLink=()=>{
  let target=null;
  try{target=document.querySelector(location.hash);}catch(e){/* Ignore malformed external fragments. */}
  if(target?.matches('[data-admin-deep-link-target]')){
   const active=document.activeElement;
   if(active&&active!==document.body&&active!==document.documentElement&&active!==target)return;
   target.focus({preventScroll:true});
  }
 };
 const scheduleDeepLinkFocus=()=>requestAnimationFrame(focusDeepLink);
 scheduleDeepLinkFocus();
 window.addEventListener('pageshow',scheduleDeepLinkFocus,{once:true});
}

for(const form of document.querySelectorAll('form[data-software-package-upload]')){
 const progress=form.querySelector('[data-upload-progress]');
 const status=form.querySelector('[data-upload-status]');
 form.addEventListener('submit',event=>{
  if(!window.XMLHttpRequest||!form.checkValidity())return;
  event.preventDefault();const request=new XMLHttpRequest();request.open('POST',form.action||window.location.href);request.responseType='text';
  if(progress){progress.hidden=false;progress.value=0;}if(status)status.textContent='Uploading package…';
  request.upload.addEventListener('progress',e=>{if(e.lengthComputable&&progress){progress.value=Math.round(e.loaded/e.total*100);if(status)status.textContent='Uploading package… '+progress.value+'%';}});
  request.addEventListener('load',()=>{
   const target=new URL(request.responseURL||window.location.href,window.location.href);
   const legacyReview=target.searchParams.has('software_upload');
   const wizardReview=target.searchParams.has('software_wizard_upload');
   if(request.status>=200&&request.status<400&&target.origin===window.location.origin
    &&legacyReview!==wizardReview){
    target.hash=legacyReview?'#software-existing-package-tools':'#software-onboarding';
    if(status)status.textContent='Upload complete. Loading review…';form.dispatchEvent(new CustomEvent('admin:form-committed'));window.location.assign(target.href);return;
   }
   let message='The package could not be uploaded. Choose the ZIP again to retry.';
   try{const response=new DOMParser().parseFromString(request.responseText,'text/html');const alert=response.querySelector('[role="alert"],.notice.error');if(alert?.textContent.trim())message=alert.textContent.trim();}catch(e){/* Keep the bounded retry message when the response is not readable HTML. */}
   if(status)status.textContent=message;if(progress)progress.hidden=true;
  });
  request.addEventListener('error',()=>{if(status)status.textContent='The upload was interrupted. Choose the ZIP again to retry.';if(progress)progress.hidden=true;});
  request.send(new FormData(form));
 });
}
