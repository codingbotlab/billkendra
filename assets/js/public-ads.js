(function () {
  'use strict';
  if (window.__bkPublicAdsLoaded) return;
  window.__bkPublicAdsLoaded = true;

  var slot = document.getElementById('bk-global-ad-slot');
  if (!slot) return;

  fetch('/ad-banner.php', {
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { 'Accept': 'text/html' }
  })
    .then(function (response) {
      if (!response.ok) throw new Error('Ad request failed');
      return response.text();
    })
    .then(function (markup) {
      if (!markup || !markup.trim()) return;

      var doc = new DOMParser().parseFromString(markup, 'text/html');
      // The PHP endpoint returns its placement styles in the response body.
      // Move them into the real document head so responsive visibility rules apply.
      Array.prototype.forEach.call(doc.querySelectorAll('style'), function (node) {
        document.head.appendChild(node.cloneNode(true));
      });

      function activateScripts(wrap) {
        Array.prototype.forEach.call(wrap.querySelectorAll('script'), function (oldScript) {
          var script = document.createElement('script');
          Array.prototype.forEach.call(oldScript.attributes, function (attribute) {
            script.setAttribute(attribute.name, attribute.value);
          });
          script.text = oldScript.textContent;
          oldScript.parentNode.replaceChild(script, oldScript);
        });
      }

      var topAds = doc.body.querySelectorAll('#bk-global-ad-728x90, #bk-global-ad-320x50');
      Array.prototype.forEach.call(topAds, function (wrap) {
        slot.appendChild(wrap);
        activateScripts(wrap);
      });

      var nativeAd = doc.body.querySelector('#bk-global-ad-nativebanner');
      if (nativeAd) {
        var bottomSlot = document.getElementById('bk-main-bottom-ad-slot');
        if (bottomSlot) bottomSlot.appendChild(nativeAd);
        else {
          var main = document.querySelector('main');
          if (main) main.appendChild(nativeAd);
          else document.body.appendChild(nativeAd);
        }
        activateScripts(nativeAd);
      }
    })
    .catch(function () {
      // Ads are optional content; never interrupt the page when the ad service is unavailable.
    });
})();