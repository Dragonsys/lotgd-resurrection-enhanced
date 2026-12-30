/*
  Resurrection UI: forms (Phase 5 task 9). Replaces the inline scripts 1.1.2 printed into its forms; none of this
  file's markup carries an event handler.

  Tabs: showform() prints its sections' tab list hidden, with the first section's tab aria-selected, and every
  section shown. This script shows the list, shows only the chosen section, and keeps aria-selected, the tab order
  and showFormTabIndex in step: a hidden field the script adds to the form, as 1.1.2's script did, so a save returns
  to the same section. Click a tab, or use Left, Right, Home and End on the focused tab.
  Without the script the list stays hidden and every section stays shown, so the form still works.

  The module settings editor (lib/typed_editor.php, Phase 5 task 11) uses the same tabs, without the index field: its
  form takes only the settings it declares. Game Settings has no tabs since Maintenance task 11 (below).

  Resize: a resizeable textarea's + and - buttons (data-rz-resize, data-rz-step) change its rows, between 4 and 49
  as 1.1.2's increase() did.

  Confirm: nothing here asks in the browser. Phase 6 task 3 moved a button's question to assets/ui/behaviors.js, and
  maintenance task 21 removed it there: an action that cannot be undone asks on a page from the server.

  Check all (Phase 5 task 11, the mail inbox): a button with data-rz-checkall ticks every checkbox of that name in its
  form, as 1.1.2's inline Check All did.

  Game Settings (Maintenance task 11, lib/game_settings.php, data-rz-settings). The find box filters the settings as
  you type, by each one's label, help and key: a group or heading with nothing left is hidden, a group with a match is
  opened, and a line says when no setting matches. The save bar counts the settings changed since the page loaded
  (against the stored value, data-rz-stored, where the page shows values that were not saved), marks each changed
  setting with the word Unsaved, and has Save and Discard. Leaving the page with unsaved changes asks first (the
  browser's own question). On a phone every group starts closed, and a link to a group or a setting opens it. Without
  the script the find box and the save bar stay hidden, every group stays open, and each group's own Save button and the
  one at the end save the form.
*/
(function () {
  'use strict';

  function setUpTabs(list) {
    var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
    if (tabs.length === 0) { return; }
    // A form that takes only its declared fields (the settings editors, data-rz-tabs-noindex) gets no index field.
    var index = null;
    if (!list.hasAttribute('data-rz-tabs-noindex')) {
      index = document.createElement('input');
      index.type = 'hidden';
      index.name = 'showFormTabIndex';
      list.parentNode.insertBefore(index, list.nextSibling);
    }
    var panels = tabs.map(function (tab) { return document.getElementById(tab.getAttribute('aria-controls')); });

    function select(chosen, focus) {
      tabs.forEach(function (tab, n) {
        var on = n === chosen;
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
        tab.tabIndex = on ? 0 : -1;
        if (panels[n]) { panels[n].hidden = !on; }
      });
      if (index) { index.value = tabs[chosen].getAttribute('data-rz-tab'); }
      if (focus) { tabs[chosen].focus(); }
    }

    var current = 0;
    tabs.forEach(function (tab, n) {
      if (tab.getAttribute('aria-selected') === 'true') { current = n; }
      tab.addEventListener('click', function () { select(n, false); });
      tab.addEventListener('keydown', function (e) {
        var next = -1;
        if (e.key === 'ArrowRight') { next = (n + 1) % tabs.length; }
        else if (e.key === 'ArrowLeft') { next = (n - 1 + tabs.length) % tabs.length; }
        else if (e.key === 'Home') { next = 0; }
        else if (e.key === 'End') { next = tabs.length - 1; }
        if (next < 0) { return; }
        e.preventDefault();
        select(next, true);
      });
    });
    list.hidden = false;
    select(current, false);
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-tabs]'), setUpTabs);

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-resize]'), function (button) {
    button.addEventListener('click', function () {
      var box = document.getElementById(button.getAttribute('data-rz-resize'));
      var step = Number.parseInt(button.getAttribute('data-rz-step'), 10) || 0;
      if (box && box.rows + step > 3 && box.rows + step < 50) { box.rows = box.rows + step; }
    });
  });

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-checkall]'), function (button) {
    button.addEventListener('click', function () {
      var name = button.getAttribute('data-rz-checkall');
      var scope = button.form || document;
      Array.prototype.forEach.call(scope.querySelectorAll('input[type="checkbox"]'), function (box) {
        if (box.name === name) { box.checked = true; }
      });
    });
  });

  function setUpSettings(page) {
    // The marked form, not the first form: the update status above holds forms of its own (check now, download).
    var form = page.querySelector('form[data-rz-settings-form]');
    if (!form) { return; }
    var groups = Array.prototype.slice.call(page.querySelectorAll('details.rz-settings-group'));
    var rows = Array.prototype.slice.call(page.querySelectorAll('.rz-set, .rz-settings-note'));
    var subs = Array.prototype.slice.call(page.querySelectorAll('.rz-settings-sub'));
    var words = rows.map(function (row) {
      var parts = row.querySelectorAll('.rz-set-label, .rz-set-help, .rz-set-key');
      var text = parts.length ? Array.prototype.map.call(parts, function (part) { return part.textContent; }).join(' ') : row.textContent;
      return text.toLowerCase().replace(/\s+/g, ' ');
    });

    // The find box.
    var find = page.querySelector('[data-rz-settings-find]');
    var box = find ? find.querySelector('input') : null;
    var nomatch = page.querySelector('[data-rz-settings-nomatch]');
    var opened = null;
    function filter() {
      var query = box.value.trim().toLowerCase().replace(/\s+/g, ' ');
      if (query !== '' && opened === null) { opened = groups.map(function (group) { return group.open; }); }
      var shown = 0;
      rows.forEach(function (row, n) {
        var match = query === '' || words[n].indexOf(query) !== -1;
        row.hidden = !match;
        if (match && row.classList.contains('rz-set')) { shown += 1; }
      });
      subs.forEach(function (sub) { sub.hidden = query !== '' && !sub.querySelector('.rz-set:not([hidden]), .rz-settings-note:not([hidden])'); });
      groups.forEach(function (group, n) {
        var any = !!group.querySelector('.rz-set:not([hidden]), .rz-settings-note:not([hidden])');
        group.hidden = query !== '' && !any;
        if (query !== '' && any) { group.open = true; }
        if (query === '' && opened !== null) { group.open = opened[n]; }
      });
      if (query === '') { opened = null; }
      if (nomatch) { nomatch.hidden = query === '' || shown > 0; }
    }
    if (find && box) {
      find.hidden = false;
      box.addEventListener('input', filter);
      box.addEventListener('search', filter);
    }

    // The save bar: the controls that differ from their stored value.
    var controls = Array.prototype.filter.call(form.elements, function (control) {
      return control.name && !control.disabled && control.type !== 'hidden' && control.type !== 'submit' && control.type !== 'button';
    });
    function stored(control) {
      if (control.hasAttribute('data-rz-stored')) { return control.getAttribute('data-rz-stored'); }
      if (control.tagName === 'SELECT') {
        var chosen = Array.prototype.filter.call(control.options, function (option) { return option.defaultSelected; });
        return chosen.length ? chosen[0].value : (control.options.length ? control.options[0].value : '');
      }
      return control.defaultValue;
    }
    function changed(control) { return control.value !== stored(control); }
    var bar = page.querySelector('[data-rz-savebar]');
    var count = bar ? bar.querySelector('[data-rz-savebar-count]') : null;
    var discard = bar ? bar.querySelector('[data-rz-savebar-discard]') : null;
    var saving = false;
    var dirty = 0;
    function mark(control, on) {
      var row = control.closest('.rz-set');
      if (!row) { return; }
      var word = row.querySelector('.rz-set-unsaved');
      if (on && !word) {
        word = document.createElement('span');
        word.className = 'rz-set-unsaved';
        word.textContent = 'Unsaved';
        var label = row.querySelector('.rz-set-label');
        if (label) { label.insertAdjacentElement('afterend', word); }
      }
      if (word) { word.hidden = !on; }
      row.classList.toggle('rz-set-changed', on);
    }
    function recount() {
      dirty = 0;
      controls.forEach(function (control) {
        var on = changed(control);
        if (on) { dirty += 1; }
        mark(control, on);
      });
      if (count) { count.textContent = dirty === 0 ? 'No unsaved changes' : (dirty === 1 ? '1 unsaved change' : dirty + ' unsaved changes'); }
      if (bar) {
        Array.prototype.forEach.call(bar.querySelectorAll('button'), function (button) { button.disabled = dirty === 0; });
      }
    }
    if (bar) {
      bar.hidden = false;
      form.addEventListener('input', recount);
      form.addEventListener('change', recount);
      if (discard) {
        discard.addEventListener('click', function () {
          controls.forEach(function (control) { control.value = stored(control); });
          recount();
        });
      }
      window.addEventListener('pageshow', recount);
      recount();
    }

    // Leaving with unsaved changes asks first; saving does not.
    form.addEventListener('submit', function () { saving = true; });
    window.addEventListener('beforeunload', function (event) {
      if (saving || dirty === 0) { return; }
      event.preventDefault();
      event.returnValue = '';
    });

    // A phone starts with every group closed. A link to a group or to a setting inside one opens it first.
    if (window.matchMedia && window.matchMedia('(max-width: 600px)').matches && !window.location.hash) {
      groups.forEach(function (group) { group.open = false; });
    }
    function reveal(id) {
      var target = id ? document.getElementById(id) : null;
      if (!target || !page.contains(target)) { return; }
      var group = target.closest('details.rz-settings-group');
      if (group) { group.open = true; }
      if (target !== group) {
        var details = target.closest('details');
        if (details) { details.open = true; }
      }
    }
    page.addEventListener('click', function (event) {
      // A link to a part of this page: the game writes the page's own address before the # (the page has a base element).
      var link = event.target.closest('a[href*="#"]');
      if (link && link.hash && link.pathname === window.location.pathname) { reveal(decodeURIComponent(link.hash.slice(1))); }
    });
    window.addEventListener('hashchange', function () { reveal(decodeURIComponent(window.location.hash.slice(1))); });
    if (window.location.hash) { reveal(decodeURIComponent(window.location.hash.slice(1))); }
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-settings]'), setUpSettings);
}());
