/*
  Resurrection UI: the nav hotkeys (Phase 5 task 6).

  The page carries its key map as data, in this script element's data-rz-keys attribute (Phase 6 task 3; until then
  a <script type="application/json" id="rz-keys"> element), written by resurrection_nav_script() in
  lib/pageparts.php: a list of [key, action, url, ...], the key uppercase. This file does
  what 1.1.2's inline document.onkeypress script did with the same keys:

  - "go": follow the link (window.location);
  - "open": open the link in a new window (window.open(url));
  - "popup": open it as popup() does (window.open(url, name, features).focus()).

  Like 1.1.2, a key does nothing while typing in an input or a textarea, or with Alt or Ctrl held, and a key that
  goes somewhere is not also typed. A "go" key whose link a form on the page stands for (its data-rz-nav mark, maintenance
  task 45) sends that form, as a click on the link does (assets/ui/behaviors.js). Every nav is a real link, so the game works the same without this file.
*/
(function () {
  'use strict';

  var data = document.querySelector('script[data-rz-keys]');
  if (!data) { return; }
  var keys = {};
  try {
    var list = JSON.parse(data.getAttribute('data-rz-keys'));
    for (var i = 0; i < list.length; i++) {
      // A key the page used twice goes where the later one does, as in 1.1.2's map.
      keys[list[i][0]] = list[i].slice(1);
    }
  } catch (e) {
    return;
  }

  // A link that a form on the page stands for (maintenance task 45): the form whose data-rz-nav names the link's page
  // and query, the c= counter aside. Following such a link would show a page with that one button; this sends the
  // form instead, so the nav or its hotkey acts in one step.
  function navKey(href) {
    var url;
    try { url = new URL(href, window.location.href); } catch (e) { return ''; }
    if (url.origin !== window.location.origin) { return ''; }
    var query = url.search.replace(/([?&])c=[0-9-]+(&|$)/, function (match, before, after) { return after ? before : ''; });
    return url.pathname.replace(/^.*\//, '') + query;
  }

  function navForm(href) {
    var key = navKey(href);
    if (!key) { return null; }
    var marks = document.querySelectorAll('form [data-rz-nav]');
    for (var i = 0; i < marks.length; i++) {
      if (navKey(marks[i].getAttribute('data-rz-nav')) === key) { return marks[i].closest('form'); }
    }
    return null;
  }

  function sendNavForm(href) {
    var form = navForm(href);
    var button = form && form.querySelector('button, input[type="submit"]');
    if (!button || button.disabled) { return false; }
    button.click();
    return true;
  }

  document.addEventListener('keypress', function (e) {
    var target = e.target;
    var name = target && target.nodeName ? String(target.nodeName).toUpperCase() : '';
    if (name === 'INPUT' || name === 'TEXTAREA' || e.altKey || e.ctrlKey) { return; }
    var c = (typeof e.key === 'string' && e.key.length === 1) ? e.key : String.fromCharCode(e.charCode || e.keyCode || 0);
    c = c.toUpperCase();
    if (!Object.prototype.hasOwnProperty.call(keys, c)) { return; }
    var action = keys[c];
    e.preventDefault();
    if (action[0] === 'go') {
      if (!sendNavForm(action[1])) { window.location = action[1]; }
    } else if (action[0] === 'open') {
      window.open(action[1]);
    } else if (action[0] === 'popup') {
      var popup = window.open(action[1], action[2], action[3]);
      if (popup) { popup.focus(); }
    }
  });
}());
