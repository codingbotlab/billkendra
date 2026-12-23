'use strict';
const SCOPE=new URL('./',self.registration.scope).pathname;
self.addEventListener('install',e=>e.waitUntil(self.skipWaiting()));
self.addEventListener('activate',e=>e.waitUntil(self.clients.claim()));
self.addEventListener('fetch',e=>{
 const r=e.request,u=new URL(r.url);
 if(r.method!=='GET'||u.origin!==self.location.origin||!u.pathname.startsWith(SCOPE))return;
 if(u.pathname.slice(SCOPE.length).startsWith('api/'))return;
 if(r.mode==='navigate')e.respondWith(fetch(r).catch(()=>new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PIMS Offline</title><p style="font:16px Arial;padding:24px">PIMS records require an internet connection. Reconnect and reload.</p>',{status:503,headers:{'Content-Type':'text/html; charset=utf-8'}})));
});
