/**
 * Countdown widget — ticks every second to data-date (ISO 8601 with the website's offset, written by the server);
 * at zero the boxes give way to the "done" text. Same rule as sites.in.th (runtime/countdown.js).
 * Widgets added later (the Designer injects HTML with innerHTML) are picked up by a MutationObserver.
 *
 * @filesource widgets/countdown/script.js
 */
(function() {
  'use strict';

  var SELECTOR = '[data-widget-countdown]';
  var seen = typeof WeakSet === 'function' ? new WeakSet() : null;

  function run(el) {
    var end = Date.parse(el.getAttribute('data-date'));
    if (isNaN(end)) return;
    var boxes = el.querySelector('.widget-countdown__boxes');
    var done = el.querySelector('.widget-countdown__done');
    var tick = function() {
      if (!el.isConnected) return;
      var s = Math.max(0, Math.floor((end - Date.now()) / 1000));
      var v = {d: Math.floor(s / 86400), h: Math.floor(s % 86400 / 3600), m: Math.floor(s % 3600 / 60), s: s % 60};
      Object.keys(v).forEach(function(k) {
        var n = el.querySelector('[data-unit="' + k + '"]');
        if (n) n.textContent = k === 'd' ? String(v[k]) : String(v[k]).padStart(2, '0');
      });
      if (s === 0) {
        if (boxes) boxes.hidden = true;
        if (done) done.hidden = false;
        return;
      }
      setTimeout(tick, 1000 - Date.now() % 1000);
    };
    tick();
  }

  function init(root) {
    (root || document).querySelectorAll(SELECTOR).forEach(function(el) {
      if (seen) {
        if (seen.has(el)) return;
        seen.add(el);
      }
      run(el);
    });
  }

  function start() {
    init(document);
    if (typeof MutationObserver === 'function') {
      new MutationObserver(function(list) {
        list.forEach(function(m) {
          m.addedNodes.forEach(function(n) {
            if (n.nodeType === 1) init(n.matches && n.matches(SELECTOR) ? n.parentNode : n);
          });
        });
      }).observe(document.documentElement, {childList: true, subtree: true});
    }
  }

  window.GcmsCountdown = {init: init};
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
