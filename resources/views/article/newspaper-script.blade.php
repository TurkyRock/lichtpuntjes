// Eén artikelopbouw voor de openbare pagina én de leespopup.
function newspaperLikeContents(d){
 const likes=Number.isInteger(d.likes_count)?d.likes_count:0,nl=lang==='nl';
 return '<span class="newspaper-like-inner"><span class="newspaper-heart'+(d.liked?' is-lit':'')+'" aria-hidden="true"></span><span>'+(d.liked?(nl?'Lichtpuntje gegeven':'Bright point given'):(nl?'Geef een lichtpuntje':'Give a bright point'))+'</span><span class="newspaper-number">'+new Intl.NumberFormat(nl?'nl-NL':'en-GB').format(likes)+'</span></span>';
}
function newspaperReadContents(d){
 const views=Number.isInteger(d.views_count)?d.views_count:0;
 const nl=lang==='nl';
 const consent=d.read_status==='statistics_consent_required',failed=d.read_status==='failed';
 const note=consent?'<small class="newspaper-read-note">'+(nl?'Jouw leesbeurt telt niet mee: statistieken staan uit.':'Your visit is not counted: statistics are off.')+' <button type="button" class="lp-cookie-link" data-cookie-settings>'+(nl?'Cookie-instellingen':'Cookie settings')+'</button></small>':failed?'<small class="newspaper-read-note">'+(nl?'De leesteller kon niet worden bijgewerkt.':'The read count could not be updated.')+'</small>':'';
 return '<span class="newspaper-number">'+new Intl.NumberFormat(nl?'nl-NL':'en-GB').format(views)+'</span><span>'+(nl?'keer gelezen':'reads')+'</span>'+note;
}
function newspaperEngagement(d){
 const nl=lang==='nl',label=!signedIn?(nl?'Log in om een lichtpuntje te geven':'Log in to give a bright point'):d.liked?(nl?'Lichtpuntje verwijderen':'Take back bright point'):(nl?'Geef een lichtpuntje':'Give a bright point');
 const names=canSeeHeartNames?'<button type="button" class="heart-names-trigger" data-heart-names="/hartjes/artikel/'+esc(d.id)+'" aria-haspopup="dialog" aria-label="'+(nl?'Bekijk wie een lichtpuntje gaf':'See who gave a bright point')+'"><span class="article-lightpoint-count" aria-hidden="true"></span> <span data-heart-total>'+Number(d.likes_count||0)+'</span></button>':'';
 return '<div class="newspaper-engagement" data-engagement="'+esc(d.id)+'"><div class="heart-names-anchor"><button type="button" class="like-button newspaper-like" data-newspaper-like data-like="'+esc(d.id)+'" aria-pressed="'+!!d.liked+'" aria-label="'+label+'"'+(pendingLikes.has(d.id)?' disabled':'')+'>'+newspaperLikeContents(d)+'</button>'+names+'</div><span class="newspaper-views"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><span data-read-count aria-live="polite">'+newspaperReadContents(d)+'</span></span></div>';
}
function newspaperRelatedMarkup(d){
 const candidates=isDetail?detailRelated:data,items=candidates.filter(item=>item.id!==d.id&&item[lang]&&Array.isArray(item[lang].body)).slice(0,3);if(!items.length)return '';
 return '<aside class="newspaper-related"><h3>'+(lang==='nl'?'Meer lichtpuntjes om te ontdekken':'More bright spots to discover')+'</h3><div class="newspaper-related-grid">'+items.map(item=>'<a class="newspaper-related-card" href="'+esc(storyPath(item))+'" data-related-story="'+esc(item.id)+'">'+(usablePhoto(item)?'<img src="'+esc(item.photo.url)+'" alt="" loading="lazy" width="100" height="82">':'<span class="related-paper-sun" aria-hidden="true">☀</span>')+'<span><strong>'+esc(item[lang].title)+'</strong><span>'+(lang==='nl'?'Lees dit lichtpuntje →':'Read this bright spot →')+'</span></span></a>').join('')+'</div></aside>';
}
function renderArticle(){
 const d=data.find(d=>d.id===opened)||openedStory;if(!d)return;
 const nl=lang==='nl',own=d.origin==='community',t=ui[lang],target=$('article'),same=target.dataset.newspaperId===String(d.id),active=document.activeElement;
 if(!same)actionMessage='';
 const keepFocus=same&&target.contains(active)&&active.id==='commentBody',selection=keepFocus?[active.selectionStart,active.selectionEnd]:null,readerTop=$('reader').scrollTop;
 const sourceUrl=safeWebUrl(d.url),by=own?'<span>'+(nl?'Van onze community':'From our community')+'</span><strong>'+esc(d.source)+'</strong>':(sourceUrl?'<a href="'+sourceUrl+'" target="_blank" rel="noopener noreferrer">'+esc(d.source)+' ↗</a>':'<strong>'+esc(d.source)+'</strong>');
 const summaryLabel=own?'':'<span class="newspaper-summary-label">'+(d.attribution?.editorial_format==='background'?(nl?'Achtergrond · AI-samenvatting':'Background · AI-generated summary'):(nl?'AI-samenvatting':'AI-generated summary'))+'</span>';
 const crumb='<nav class="story-breadcrumb" aria-label="'+(nl?'Kruimelpad':'Breadcrumb')+'"><a href="'+homePath('all')+'">← '+(nl?'Terug naar lichtpuntjes':'Back to bright spots')+'</a><span class="newspaper-topic">'+summaryLabel+'<a class="news-category" href="'+homePath(d.cat)+'">'+esc(t[d.cat]||d.cat)+'</a></span></nav>';
 const photo=usablePhoto(d)?'<figure class="article-photo newspaper-photo">'+photoMarkup(d,true)+(d.photo.generated?'<div class="newspaper-photo-label">'+aiImageLabel(d)+'</div>':'')+'</figure>':'';
 const location=Array.isArray(d.places)&&d.places.length?'<p class="meta">'+(nl?'Dit verhaal speelt in: ':'Story location: ')+d.places.map(p=>esc(p)).join(' · ')+'</p>':'';
 const at=d.attribution,license=at?safeWebUrl(at.license_url):'';
 const original=at?safeWebUrl(at.original_url):'';
 const originalLink=original&&at.original_title?'<a href="'+esc(original)+'" target="_blank" rel="noopener noreferrer">'+esc(at.original_title)+'</a> · ':'';
 const credit=at?'<p class="source-attribution small">'+(at.author?(nl?'Oorspronkelijke auteur: ':'Original author: ')+esc(at.author)+'. ':'')+originalLink+esc(at.credit||'')+' '+(nl?'Samengevat en vertaald door Jouw Lichtpuntjes.':'Summarised and translated by Jouw Lichtpuntjes.')+(at.no_endorsement?(nl?' Deze bewerking valt onder de verantwoordelijkheid van Jouw Lichtpuntjes.':' The original publisher does not necessarily endorse this adaptation.'):'')+(license?' <a href="'+esc(license)+'" target="_blank" rel="noopener noreferrer">'+esc(at.license||'')+'</a>':'')+'</p>':'';
 const source=!own&&sourceUrl?'<div class="sourcebox"><a class="primary" href="'+sourceUrl+'" target="_blank" rel="noopener noreferrer" aria-label="'+t.source+' — '+t.external+'">'+t.source+'</a><span class="sourcebox-name">'+(nl?'Bron: ':'Source: ')+esc(d.source)+'</span></div>':'';
 const share='<button type="button" class="share-story newspaper-share-toggle" aria-controls="shareOptions" aria-expanded="'+(shareMenuId===d.id)+'" data-share="'+esc(d.id)+'"'+(shareSending?' disabled':'')+'><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m15 3 6 6-6 6V11C8 11 5 13 3 19c0-9 4-13 12-13Z"/></svg>'+(nl?'Deel dit lichtpuntje':'Share this bright spot')+'</button>';
 $('readerCat').textContent=t[d.cat]||d.cat;
 const headingTag=isDetail?'h2':'h3';
 const body=d[lang].body.map((p,i)=>{
  const heading=d.summary_headings?.[lang]?.[i];
  return (heading?'<'+headingTag+'>'+esc(heading)+'</'+headingTag+'>':'')+'<p>'+esc(p)+'</p>';
 }).join('');
 const metadata='<div class="article-source">'+by+'<span aria-hidden="true">·</span><time datetime="'+esc(d.date||'')+'">'+date(d.date)+'</time>'+(d.content_updated_at?'<span>'+(nl?'Bijgewerkt':'Updated')+' <time datetime="'+esc(d.content_updated_at)+'">'+date(d.content_updated_at)+'</time></span>':'')+'</div>';
 const titleTag=isDetail?'h1':'h2';
 target.innerHTML='<div class="newspaper-story" data-newspaper-story><article class="newspaper-article">'+crumb+photo+'<'+titleTag+' class="newspaper-title" id="articleTitle">'+esc(d[lang].title)+'</'+titleTag+'>'+location+'<div class="newspaper-copy">'+body+source+'</div>'+(featuredMailIds.has(String(d.id))?($('dailyMailPrompt')?.innerHTML||''):'')+'<div class="newspaper-ribbon"'+(isDetail?' id="article-heart"':'')+'>'+newspaperEngagement(d)+share+shareMarkup(d.id)+'<p class="action-notice" data-article-notice role="status">'+esc(actionMessage)+'</p></div><footer class="newspaper-credits">'+metadata+credit+(d.photo?.generated?'':photoCredit(d))+'</footer></article>'+communityMarkup(d.id)+lightspotReportMarkup(d.id)+newspaperRelatedMarkup(d)+'</div>';
 target.dataset.newspaperId=d.id;
 if(same)$('reader').scrollTop=readerTop;else $('reader').scrollTop=0;
 if(keepFocus&&$('commentBody')){const field=$('commentBody');field.focus({preventScroll:true});field.setSelectionRange(...selection);}
}
