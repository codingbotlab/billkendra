(function () {
  'use strict';
  if (window.__bkAnalyticsStarted) return;
  window.__bkAnalyticsStarted = true;

  var started = Date.now();
  var endpoint = '/analytics-track.php';
  var params = new URLSearchParams(location.search);
  var ua = navigator.userAgent || '';
  var device = /tablet|ipad/i.test(ua) ? 'tablet' : (/mobi|android|iphone/i.test(ua) ? 'mobile' : 'desktop');

  function send(eventName) {
    var payload = {
      event: eventName || 'view',
      path: location.pathname,
      title: document.title || '',
      referrer: document.referrer || '',
      utm_source: params.get('utm_source') || '',
      utm_medium: params.get('utm_medium') || '',
      utm_campaign: params.get('utm_campaign') || '',
      device: device,
      duration: Math.min(3600, Math.round((Date.now() - started) / 1000))
    };
    var body = JSON.stringify(payload);
    if (navigator.sendBeacon) {
      navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }));
    } else {
      fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true }).catch(function () {});
    }
  }

  send('view');
  window.addEventListener('pagehide', function () { send('duration'); }, { once: true });
})();
