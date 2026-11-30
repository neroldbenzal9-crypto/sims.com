(function () {
  'use strict';
  var root = document.documentElement;
  var savedTheme = null;
  try { savedTheme = localStorage.getItem('sims-theme'); } catch (e) {}
  var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  root.setAttribute('data-theme', savedTheme === 'dark' || savedTheme === 'light' ? savedTheme : (prefersDark ? 'dark' : 'light'));

  var themeButton = document.createElement('button');
  themeButton.type = 'button';
  themeButton.className = 'theme-toggle';
  themeButton.setAttribute('aria-label', 'Switch to dark theme');
  themeButton.setAttribute('title', 'Switch theme');
  function updateThemeButton() {
    var dark = root.getAttribute('data-theme') === 'dark';
    themeButton.textContent = dark ? '\u2600' : '\u263e';
    themeButton.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
    themeButton.setAttribute('title', dark ? 'Switch to light theme' : 'Switch to dark theme');
  }
  updateThemeButton();
  themeButton.addEventListener('click', function () {
    var nextTheme = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', nextTheme);
    try { localStorage.setItem('sims-theme', nextTheme); } catch (e) {}
    updateThemeButton();
  });
  document.body.appendChild(themeButton);

  var menuButton = document.querySelector('.menu-toggle');
  var primaryNavigation = document.getElementById('primary-navigation');
  if (menuButton && primaryNavigation) {
    menuButton.addEventListener('click', function () {
      var isOpen = primaryNavigation.classList.toggle('open');
      menuButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      menuButton.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
    });
  }

  var toastWrap = document.createElement('div');
  toastWrap.className = 'toast-wrap';
  toastWrap.setAttribute('aria-live', 'polite');
  toastWrap.setAttribute('aria-relevant', 'additions');
  document.body.appendChild(toastWrap);

  document.querySelectorAll('.alert').forEach(function (alert) {
    if (alert.closest('.login-card, form, .card, .sm-top-error')) return;
    alert.classList.add('toast');
    alert.setAttribute('role', alert.classList.contains('alert-error') ? 'alert' : 'status');
    var closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'x';
    closeButton.textContent = '\u00d7';
    closeButton.setAttribute('aria-label', 'Dismiss notification');
    function dismiss() {
      alert.classList.add('hide');
      window.setTimeout(function () {
        if (alert.parentNode) alert.remove();
      }, 200);
    }
    closeButton.addEventListener('click', dismiss);
    alert.appendChild(closeButton);
    toastWrap.appendChild(alert);
    window.setTimeout(dismiss, alert.classList.contains('alert-error') ? 8000 : 5500);
  });

  document.querySelectorAll('.table-wrap .table').forEach(function (table) {
    var headings = table.querySelectorAll('thead th');
    headings.forEach(function (heading, columnIndex) {
      if (heading.classList.contains('right') || !heading.textContent.trim()) return;
      heading.classList.add('sortable');
      heading.setAttribute('aria-sort', 'none');
      heading.tabIndex = 0;
      function sort() {
        var direction = heading.getAttribute('data-dir') === 'asc' ? 'desc' : 'asc';
        headings.forEach(function (other) {
          other.removeAttribute('data-dir');
          other.setAttribute('aria-sort', 'none');
        });
        heading.setAttribute('data-dir', direction);
        heading.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
        var body = table.tBodies[0];
        if (!body) return;
        var rows = Array.prototype.slice.call(body.rows).filter(function (row) {
          return row.cells.length === headings.length;
        });
        rows.sort(function (a, b) {
          var left = a.cells[columnIndex].getAttribute('data-sort-value') || a.cells[columnIndex].textContent.trim();
          var right = b.cells[columnIndex].getAttribute('data-sort-value') || b.cells[columnIndex].textContent.trim();
          var result = left.localeCompare(right, undefined, { numeric: true, sensitivity: 'base' });
          return direction === 'asc' ? result : -result;
        });
        rows.forEach(function (row) { body.appendChild(row); });
      }
      heading.addEventListener('click', sort);
      heading.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          sort();
        }
      });
    });
  });

  document.querySelectorAll('[data-table-search]').forEach(function (input) {
    var table = document.getElementById(input.getAttribute('data-table-search'));
    if (!table || !table.tBodies[0]) return;
    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    var empty = table.querySelector('[data-empty-row]');
    input.addEventListener('input', function () {
      var query = input.value.trim().toLocaleLowerCase();
      var visible = 0;
      rows.forEach(function (row) {
        if (row === empty) return;
        var matches = row.textContent.toLocaleLowerCase().indexOf(query) !== -1;
        row.hidden = !matches;
        if (matches) visible++;
      });
      if (empty) empty.hidden = visible > 0;
    });
  });

  document.querySelectorAll('input[type="password"]').forEach(function (input) {
    if (input.closest('.pw-wrap')) return;
    var wrapper = document.createElement('span');
    wrapper.className = 'pw-wrap';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);
    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'pw-toggle';
    toggle.textContent = 'Show';
    toggle.setAttribute('aria-label', 'Show password');
    toggle.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      toggle.textContent = show ? 'Hide' : 'Show';
      toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
    wrapper.appendChild(toggle);
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    var button = form.querySelector('button[type="submit"]');
    if (!button) return;
    window.setTimeout(function () {
      if (event.defaultPrevented) return;
      button.classList.add('loading');
      button.disabled = true;
    }, 0);
  });
  window.addEventListener('pageshow', function (event) {
    if (!event.persisted) return;
    document.querySelectorAll('.btn.loading').forEach(function (button) {
      button.classList.remove('loading');
      button.disabled = false;
    });
  });
})();
