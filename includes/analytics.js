(function () {
  'use strict';
  if (window.__bkAnalyticsStarted) return;
  window.__bkAnalyticsStarted = true;

  var started = Date.now();
  var endpoint = '/analytics-track.php';
  var params = new URLSearchParams(location.search);
  var ua = navigator.userAgent || '';
  var device = /ipad|tablet|android(?!.*mobile)/i.test(ua) ? 'tablet' : (/mobi|android|iphone/i.test(ua) ? 'mobile' : 'desktop');
  var screenResolution = (window.screen && screen.width && screen.height) ? (screen.width + 'x' + screen.height) : '';
  var language = (navigator.language || '').slice(0, 24);
  var scrollSent = false;
  var engagementSent = false;

  function basePayload(eventName) {
    return {
      event: eventName || 'view',
      path: location.pathname,
      title: document.title || '',
      referrer: document.referrer || '',
      utm_source: params.get('utm_source') || '',
      utm_medium: params.get('utm_medium') || '',
      utm_campaign: params.get('utm_campaign') || '',
      device: device,
      screen_resolution: screenResolution,
      language: language,
      duration: Math.min(3600, Math.round((Date.now() - started) / 1000))
    };
  }

  function send(eventName, eventType, eventParams) {
    var payload = basePayload(eventName);
    if (eventType) {
      payload.event_name = eventType;
      payload.event_params = eventParams || {};
    }
    var body = JSON.stringify(payload);
    if (navigator.sendBeacon && navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }))) return;
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: body,
      keepalive: true,
      credentials: 'same-origin'
    }).catch(function () {});
  }

  send('view');

  // A visitor remains "live" while their visible tab sends a heartbeat.
  var heartbeat = window.setInterval(function () {
    if (!document.hidden) send('heartbeat');
  }, 20000);

  document.addEventListener('click', function (event) {
    var anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
    if (!anchor) return;
    try {
      var target = new URL(anchor.href, location.href);
      var current = new URL(location.href);
      var host = target.hostname.slice(0, 120);
      var ext = (target.pathname.match(/\.([a-z0-9]{2,8})$/i) || [])[1];
      if (ext && /^(pdf|csv|xlsx?|docx?|zip|png|jpe?g|webp|txt)$/i.test(ext)) {
        send('event', 'file_download', { file_type: ext.toLowerCase(), host: host });
      } else if (target.hostname && target.hostname !== current.hostname) {
        send('event', 'outbound_click', { host: host });
      }
    } catch (ignore) {}
  }, true);

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || String(form.tagName).toLowerCase() !== 'form') return;
    var formId = (form.id || form.getAttribute('name') || 'form').slice(0, 120);
    send('event', 'form_submit', { form_id: formId });
  }, true);

  document.addEventListener('click', function (event) {
    var node = event.target && event.target.closest ? event.target.closest('[data-analytics-event]') : null;
    if (!node) return;
    var element = String(node.getAttribute('data-analytics-event') || 'custom').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 60) || 'custom';
    send('event', 'custom', { element: element });
  }, true);

  window.addEventListener('scroll', function () {
    if (scrollSent) return;
    var doc = document.documentElement;
    var height = Math.max(doc.scrollHeight, document.body ? document.body.scrollHeight : 0) - window.innerHeight;
    if (height > 0 && (window.scrollY / height) >= 0.9) {
      scrollSent = true;
      send('event', 'scroll_90', {});
    }
  }, { passive: true });

  window.addEventListener('pagehide', function () {
    window.clearInterval(heartbeat);
    var duration = Math.min(3600, Math.round((Date.now() - started) / 1000));
    if (duration >= 10 && !engagementSent) {
      engagementSent = true;
      send('event', 'user_engagement', {});
    }
    send('duration');
  }, { once: true });

  window.addEventListener('pageshow', function (event) {
    if (event.persisted) send('heartbeat');
  });
})();
