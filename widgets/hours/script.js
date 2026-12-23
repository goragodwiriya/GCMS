/**
 * Opening hours widget — "Open now" / "Closed now" and today's row, in the website's time zone (data-tz = minutes
 * from UTC, written by the server), so a visitor abroad sees the shop's own time.
 * Rows carry data-days (0 = Sunday), data-open / data-close (minutes from midnight; '' = closed or not readable;
 * close < open = past midnight). The same rule as sites.in.th (runtime/hours.js).
 * Widgets added later (the Designer injects HTML with innerHTML) are picked up by a MutationObserver.
 *
 * @filesource widgets/hours/script.js
 */
(function() {
  'use strict';

  var SELECTOR = '[data-widget-hours]';
  var seen = typeof WeakSet === 'function' ? new WeakSet() : null;

  function update(box) {
    var tz = parseInt(box.getAttribute('data-tz'), 10) || 0;
    var now = new Date(Date.now() + tz * 60000);
    var day = now.getUTCDay();
    var min = now.getUTCHours() * 60 + now.getUTCMinutes();
    var open = false;
    var known = false;
    box.querySelectorAll('[data-days]').forEach(function(row) {
      var days = (row.getAttribute('data-days') || '').split(',').filter(Boolean).map(Number);
      var o = row.getAttribute('data-open');
      var c = row.getAttribute('data-close');
      var today = days.indexOf(day) >= 0;
      row.classList.toggle('is-today', today);
      if (today) known = true;
      if (o === '' || c === '' || o === null || c === null) return;
      o = +o;
      c = +c;
      if (c > o) {
        if (today && min >= o && min < c) open = true;
      } else {
        // past midnight, e.g. 17:00 – 02:00
        if (today && min >= o) open = true;
        if (days.indexOf((day + 6) % 7) >= 0 && min < c) {
          open = true;
          known = true;
        }
      }
    });
    var badge = box.querySelector('.widget-hours__now');
    if (!badge) return;
    if (!known) {
      badge.hidden = true;
      return;
    }
    badge.textContent = box.getAttribute(open ? 'data-open-text' : 'data-closed-text') || '';
    badge.classList.toggle('is-open', open);
    badge.classList.toggle('is-closed', !open);
    badge.hidden = false;
  }

  function init(root) {
    (root || document).querySelectorAll(SELECTOR).forEach(function(box) {
      if (seen) {
        if (seen.has(box)) return;
        seen.add(box);
      }
      update(box);
    });
  }

  function start() {
    init(document);
    // the hour passes while the page is open
    setInterval(function() {
      document.querySelectorAll(SELECTOR).forEach(update);
    }, 60000);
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

  window.GcmsHours = {init: init};
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
