/*
  Resurrection UI: page behaviors (Phase 6 task 3, S1; docs/PHASE6-TASK3-HARDENING-20261106.md).

  Every page and popup loads this file. It does what 1.1.2's inline scripts and inline event handlers (onclick,
  onchange, onsubmit, onkeyup) did, so the pages pass a Content Security Policy that runs only the game's own files.
  The markup carries data attributes instead, and this file reads them. Nothing here asks in the browser: since
  maintenance task 21 an action that cannot be undone asks on a page from the server, and one that can be undone does
  not ask (docs/UI-DESIGN-SPEC.md), so the browser question that 1.1.2's confirm calls became in Phase 6 task 3 (two
  data attributes on a link, button or form, read here) is gone.

  - data-rz-popup="WxH": the link opens as popup() opened it, a window named after the page with everything but
    letters and digits removed (popup_window()). data-rz-popup-media="desktop" does that only on a desktop with a
    mouse (the header controls); anywhere else, or if the window is blocked, the link is followed.
  - data-rz-focus="id" (a hidden marker): the field with that id gets the focus.
  - data-rz-autosubmit: a select sends its form when it changes.
  - data-rz-copy-to="id": a field copies its value to another when it changes.
  - data-rz-uncheck-other="id": a checkbox disables the other one while it is ticked and unticks it (the companion
    editor's fighter and defender).
  - data-rz-reveal-area: hidden when the page loads; data-rz-reveal="id" shows it again (the clan's Edit Clan Info).
  - data-rz-fill="id", data-rz-fill-value, data-rz-fill-check="id": a link writes the value into a field and ticks a
    radio button (the ban form's "Use this filter").
  - data-rz-append="id", data-rz-append-html: a link adds the markup to the end of an element (the MoTD poll's
    Add Poll Item).
  - data-rz-userinfo="id": a link loads its own XML list of names and writes them into the element (the ban list's
    and the mount editor's owners).
  - data-rz-close-window (a hidden marker): the popup closes itself (the translator tool after a save).
  - data-rz-mail-warnings='["login", ...]' on the mail form's warning: shown while the recipient (data-rz-mail-to)
    is one of those players.
  - data-rz-points-left="N" on the dragon point form: the "points left to spend" counter (data-rz-points-target,
    data-rz-points-text).
  - data-rz-preview="name" on a text field: previewfield()'s live preview of the color codes and the characters left.
  - data-rz-copy="id" on a button (hidden in the markup): shown when the page loads; a click copies the value of the
    field with that id to the clipboard, and the button says data-rz-copied for a moment (Game Settings' web
    maintenance address, Phase 6 task 5a). Without this file the field stays readonly and selectable.
  - data-rz-nav="url" on a hidden element in a form: a click on a link to that URL (the c= counter aside) sends the form instead
    (maintenance task 45: the forest's searches and fight buttons; the menu's link then acts in one step).
  - data-rz-busy="id" on a form (setup.php's long steps, Phase 6 task 5b): when it is sent, its submit buttons are
    disabled, the hidden note with that id is shown, and a second press sends nothing. Without this file the form is
    sent as any other; the server refuses a second install or upgrade on its own.
  - data-rz-continue on a form (setup.php's install in parts, maintenance task 74): sent by itself a moment after the
    page loads, as if its button were pressed. Without this file the host presses Continue.

  Every one of these was an enhancement in 1.1.2 too: the game works without this file.

  The address bar (maintenance task 42): a nav link carries c=<page count>-<time> (addnav() in lib/output.php), and the
  page's allowed links are stored with it, so reloading or reopening an old address cannot repeat an action: it is not
  an allowed link any more and the game shows the current page again (badnav.php). Once the page has loaded, its
  address is shown without c=, as cmd_sanitize() (lib/sanitize.php) removes it; the request already carried it. A reload
  of the shorter address is refused the same way, since the allowed links carry the counter.
*/
(function () {
  'use strict';

  (function hideCounter() {
    var search = window.location.search;
    var shorter = search.replace(/([?&])c=[0-9-]+(&|$)/, function (match, before, after) { return after ? before : ''; });
    if (shorter === search || !window.history || !window.history.replaceState) { return; }
    try {
      window.history.replaceState(window.history.state, '', window.location.pathname + shorter + window.location.hash);
    } catch (e) { /* the address stays as it was */ }
  }());

  function byId(id) { return id ? document.getElementById(id) : null; }

  function closest(node, selector) {
    while (node && node.nodeType === 1) {
      if (node.matches(selector)) { return node; }
      node = node.parentNode;
    }
    return null;
  }

  function each(selector, fn) { Array.prototype.forEach.call(document.querySelectorAll(selector), fn); }

  // A popup window, as popup() and popup_window() in lib/pageparts.php name and size it.
  function openPopup(link) {
    var size = String(link.getAttribute('data-rz-popup') || '550x300').split('x');
    var name = String(link.getAttribute('href') || '').replace(/[^A-Za-z0-9]/g, '');
    var features = 'scrollbars=yes,resizable=yes,width=' + size[0] + ',height=' + size[1];
    var popup = window.open(link.href, name, features);
    if (popup) { popup.focus(); }
    return popup;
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

  var DESKTOP = '(min-width: 900px) and (hover: hover) and (pointer: fine)';

  document.addEventListener('click', function (e) {
    var target = e.target;

    var link = closest(target, 'a[data-rz-popup]');
    if (link) {
      var media = link.getAttribute('data-rz-popup-media');
      if (media === 'desktop' && !(window.matchMedia && window.matchMedia(DESKTOP).matches)) { return; }
      if (openPopup(link)) { e.preventDefault(); }
      return;
    }

    var navLink = closest(target, 'a[href]');
    if (navLink && e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey && !navLink.target &&
        !closest(navLink, 'form') && sendNavForm(navLink.getAttribute('href'))) {
      e.preventDefault();
      return;
    }

    var reveal = closest(target, '[data-rz-reveal]');
    if (reveal) {
      var area = byId(reveal.getAttribute('data-rz-reveal'));
      if (area) {
        area.style.visibility = 'visible';
        area.style.display = 'inline';
      }
      e.preventDefault();
      return;
    }

    var fill = closest(target, '[data-rz-fill]');
    if (fill) {
      var input = byId(fill.getAttribute('data-rz-fill'));
      var check = byId(fill.getAttribute('data-rz-fill-check'));
      if (input) { input.value = fill.getAttribute('data-rz-fill-value'); }
      if (check) { check.checked = true; }
      e.preventDefault();
      return;
    }

    var append = closest(target, '[data-rz-append]');
    if (append) {
      var into = byId(append.getAttribute('data-rz-append'));
      if (into) { into.insertAdjacentHTML('beforeend', append.getAttribute('data-rz-append-html') || ''); }
      e.preventDefault();
      return;
    }

    var info = closest(target, 'a[data-rz-userinfo]');
    if (info) {
      var box = byId(info.getAttribute('data-rz-userinfo'));
      if (!box) { return; }
      e.preventDefault();
      var request = new XMLHttpRequest();
      request.onload = function () {
        var xml = request.responseXML;
        if (!xml || !xml.documentElement) { return; }
        var names = '';
        for (var x = 0; x < xml.documentElement.childNodes.length; x++) {
          var node = xml.documentElement.childNodes[x];
          if (node.nodeType !== 1) { continue; }
          names += unescape(String(node.getAttribute('name')).replace(/\+/g, ' ')) + '<br>';
        }
        box.innerHTML = names;
      };
      request.open('GET', info.href);
      request.send();
      return;
    }

    var copier = closest(target, 'button[data-rz-copy]');
    if (copier) {
      var source = byId(copier.getAttribute('data-rz-copy'));
      if (!source) { return; }
      e.preventDefault();
      var label = copier.getAttribute('data-rz-label') || copier.textContent;
      copier.setAttribute('data-rz-label', label);
      var done = function () {
        copier.textContent = copier.getAttribute('data-rz-copied') || label;
        setTimeout(function () { copier.textContent = label; }, 2000);
      };
      var fallback = function () {
        source.focus();
        source.select();
        try { if (document.execCommand('copy')) { done(); } } catch (err) { /* the field stays selected */ }
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(source.value).then(done, fallback);
      } else {
        fallback();
      }
      return;
    }

    var toggle = closest(target, 'input[data-rz-uncheck-other]');
    if (toggle) {
      var other = byId(toggle.getAttribute('data-rz-uncheck-other'));
      if (other) {
        other.disabled = toggle.checked;
        if (other.disabled) { other.checked = false; }
      }
    }
  });

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.nodeName === 'FORM' && form.hasAttribute('data-rz-busy')) {
      if (form.hasAttribute('data-rz-busy-sent')) { e.preventDefault(); return; }
      form.setAttribute('data-rz-busy-sent', '1');
      var note = byId(form.getAttribute('data-rz-busy'));
      if (note) { note.hidden = false; }
      // After this event, so the pressed button's own name and value still go with the form.
      setTimeout(function () {
        Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])'),
          function (button) { button.disabled = true; });
      }, 0);
    }
  });

  // A page restored from the back/forward cache gets its busy forms back.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) { return; }
    each('form[data-rz-busy-sent]', function (form) {
      form.removeAttribute('data-rz-busy-sent');
      var note = byId(form.getAttribute('data-rz-busy'));
      if (note) { note.hidden = true; }
      Array.prototype.forEach.call(form.querySelectorAll('button, input[type="submit"]'), function (button) { button.disabled = false; });
    });
  });

  document.addEventListener('change', function (e) {
    var target = e.target;
    if (!target || target.nodeType !== 1) { return; }
    if (target.hasAttribute('data-rz-autosubmit') && target.form) { target.form.submit(); }
    var copy = byId(target.getAttribute('data-rz-copy-to'));
    if (copy) { copy.value = target.value; }
  });

  // previewfield() in lib/forms.php: 1.1.2's previewtext<name>() for each field, the same output.
  var COLORS = {
    '1': 'colDkBlue', '2': 'colDkGreen', '3': 'colDkCyan', '4': 'colDkRed', '5': 'colDkMagenta', '6': 'colDkYellow',
    '7': 'colDkWhite', 'q': 'colDkOrange', '!': 'colLtBlue', '@': 'colLtGreen', '#': 'colLtCyan', '$': 'colLtRed',
    '%': 'colLtMagenta', '^': 'colLtYellow', '&': 'colLtWhite', 'Q': 'colLtOrange', ')': 'colLtBlack', 'r': 'colRose',
    'R': 'colRose', 'v': 'coliceviolet', 'V': 'colBlueViolet', 'g': 'colXLtGreen', 'G': 'colXLtGreen',
    'T': 'colDkBrown', 't': 'colLtBrown', '~': 'colBlack', 'j': 'colMdGrey', 'J': 'colMdBlue', 'e': 'colDkRust',
    'E': 'colLtRust', 'l': 'colDkLinkBlue', 'L': 'colLtLinkBlue', 'x': 'colburlywood', 'X': 'colbeige', 'y': 'colkhaki',
    'Y': 'coldarkkhaki', 'k': 'colaquamarine', 'K': 'coldarkseagreen', 'p': 'collightsalmon', 'P': 'colsalmon',
    'm': 'colwheat', 'M': 'coltan'
  };

  function preview(field) {
    var name = field.getAttribute('data-rz-preview');
    var data = function (key) { return field.getAttribute('data-rz-preview-' + key) || ''; };
    var t = field.value;
    var l = parseInt(data('limit'), 10) || 200;
    var out = "<span class='colLtWhite'>" + data('start') + ' ';
    var end = '</span>';
    var x = 0;
    if (data('talk') === '1') {
      if (t.substr(0, 2) === '::') {
        x = 2;
        out += "</span><span class='colLtWhite'>";
      } else if (t.substr(0, 1) === ':') {
        x = 1;
        out += "</span><span class='colLtWhite'>";
      } else if (t.substr(0, 3) === '/me') {
        x = 3;
        out += "</span><span class='colLtWhite'>";
      } else if (data('gm') === '1' && t.substr(0, 5) === '/game') {
        x = 5;
        out = "<span class='colLtWhite'>";
      } else {
        out += "</span><span class='colDkCyan'>" + data('talkline') + ", \"</span><span class='colLtCyan'>";
        end += "</span><span class='colDkCyan'>\"";
      }
    }
    if (data('chars') === '1') {
      if (x !== 0) {
        if (field.maxLength !== 200) { field.maxLength = 200; }
        l = 200;
      } else {
        field.maxLength = l;
      }
      var charsleft = '';
      if (l - t.length < 0) { charsleft += "<span class='colLtRed'>"; }
      charsleft += data('youhave') + (l - t.length) + data('charsleft') + '<br>';
      if (l - t.length < 0) { charsleft += '</span>'; }
      var counter = byId('charsleft' + name);
      if (counter) { counter.innerHTML = charsleft + '<br/>'; }
    }
    for (; x < t.length; x++) {
      var y = t.substr(x, 1);
      if (y === '<') {
        out += '&lt;';
      } else if (y === '>') {
        out += '&gt;';
      } else if (y === '\n') {
        out += '<br />';
      } else if (y === '`') {
        if (x < t.length - 1) {
          var z = t.substr(x + 1, 1);
          if (z === '0') {
            out += '</span>';
          } else if (Object.prototype.hasOwnProperty.call(COLORS, z)) {
            out += "</span><span class='" + COLORS[z] + "'>";
          }
          x++;
        }
      } else {
        out += y;
      }
    }
    var shown = byId('previewtext' + name);
    if (shown) { shown.innerHTML = out + end + '<br/>'; }
  }

  document.addEventListener('keyup', function (e) {
    var field = e.target;
    if (field && field.nodeType === 1 && field.hasAttribute('data-rz-preview')) { preview(field); }
  });

  function ready() {
    each('[data-rz-reveal-area]', function (area) {
      area.style.visibility = 'hidden';
      area.style.display = 'none';
    });

    each('[data-rz-mail-warnings]', function (warning) {
      var logins;
      try { logins = JSON.parse(warning.getAttribute('data-rz-mail-warnings')); } catch (err) { return; }
      var to = byId(warning.getAttribute('data-rz-mail-to'));
      if (!to || !Array.isArray(logins)) { return; }
      var update = function () { warning.hidden = logins.indexOf(to.value) < 0; };
      to.addEventListener('change', update);
      update();
    });

    each('form[data-rz-points-left]', function (form) {
      var counter = byId(form.getAttribute('data-rz-points-target'));
      var text = form.getAttribute('data-rz-points-text') || '';
      var update = function () {
        var left = Number(form.getAttribute('data-rz-points-left')) || 0;
        Array.prototype.forEach.call(form.querySelectorAll('input[type=number]'), function (input) {
          left -= Number(input.value) || 0;
        });
        if (counter) { counter.textContent = left + text; }
      };
      form.addEventListener('input', update);
      form.addEventListener('reset', function () { setTimeout(update, 0); });
      update();
    });

    each('button[data-rz-copy]', function (button) { button.hidden = false; });

    each('[data-rz-focus]', function (marker) {
      var field = byId(marker.getAttribute('data-rz-focus'));
      if (field && field.focus) { field.focus(); }
    });

    if (document.querySelector('[data-rz-close-window]')) { window.close(); }

    each('form[data-rz-continue]', function (form) {
      setTimeout(function () {
        if (form.hasAttribute('data-rz-busy-sent')) { return; }
        if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
      }, 500);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ready);
  } else {
    ready();
  }
}());
