'use strict';
const CACHE='billkendra-pwa-v3';
const CORE=['/','/manifest.webmanifest','/assets/icons/billkendra-192.png','/assets/icons/billkendra-512.png'];
self.addEventListener('install',e=>e.waitUntil(caches.open(CACHE).then(c=>c.addAll(CORE)).then(()=>self.skipWaiting())));
self.addEventListener('activate',e=>e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k!==CACHE).map(k=>caches.delete(k)))).then(()=>self.clients.claim())));
self.addEventListener('fetch',e=>{const r=e.request,u=new URL(r.url);if(r.method!=='GET'||u.origin!==self.location.origin)return;if(u.pathname.endsWith('.php')||u.pathname.startsWith('/admin/'))return;if(r.mode==='navigate'){e.respondWith(fetch(r).catch(()=>caches.match('/')));return;}if(CORE.includes(u.pathname))e.respondWith(caches.match(r).then(c=>c||fetch(r)));});