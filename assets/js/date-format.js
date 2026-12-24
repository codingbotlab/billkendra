/* BillKendra date presentation: dd/mm/yyyy. Stored/submitted values remain ISO. */
(function(){
 'use strict';
 document.documentElement.lang='en-GB';
 function formatText(value){
  return value.replace(/\b(\d{1,2})\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+(\d{4})\b/gi,function(_,d,m,y){
   var months={jan:'01',feb:'02',mar:'03',apr:'04',may:'05',jun:'06',jul:'07',aug:'08',sep:'09',oct:'10',nov:'11',dec:'12'};
   return String(d).padStart(2,'0')+'/'+months[m.toLowerCase().slice(0,3)]+'/'+y;
  }).replace(/\b(\d{4})-(\d{2})-(\d{2})\b/g,'$3/$2/$1');
 }
 function apply(root){
  (root||document).querySelectorAll('input[type="date"]').forEach(function(el){el.lang='en-GB';});
  var walker=document.createTreeWalker(root||document,NodeFilter.SHOW_TEXT);
  var node;
  while((node=walker.nextNode())){
   var p=node.parentElement;
   if(!p||/^(SCRIPT|STYLE|TEXTAREA|CODE|PRE)$/i.test(p.tagName)||p.closest('[contenteditable="true"]'))continue;
   var next=formatText(node.nodeValue);
   if(next!==node.nodeValue)node.nodeValue=next;
  }
 }
 function run(){apply(document);}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',run,{once:true});else run();
 new MutationObserver(function(records){records.forEach(function(r){r.addedNodes.forEach(function(n){if(n.nodeType===1)apply(n);else if(n.nodeType===3){var p=n.parentElement;if(p&&!/^(SCRIPT|STYLE|TEXTAREA|CODE|PRE)$/i.test(p.tagName)){var v=formatText(n.nodeValue);if(v!==n.nodeValue)n.nodeValue=v;}}});});}).observe(document.documentElement,{childList:true,subtree:true});
})();