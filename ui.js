(function () {
  'use strict';
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (!reduceMotion) {
    document.querySelectorAll('.stat-num').forEach(function (element) {
      var target = parseInt(element.textContent, 10);
      if (!Number.isFinite(target) || target <= 0) return;
      var start = null;
      element.textContent = '0';
      function step(timestamp) {
        if (start === null) start = timestamp;
        var progress = Math.min((timestamp - start) / 650, 1);
        element.textContent = String(Math.round(target * (1 - Math.pow(1 - progress, 3))));
        if (progress < 1) window.requestAnimationFrame(step);
      }
      window.requestAnimationFrame(step);
    });

    document.querySelectorAll('.bar > span').forEach(function (bar) {
      var targetWidth = bar.style.width;
      if (!targetWidth) return;
      bar.style.width = '0';
      window.setTimeout(function () { bar.style.width = targetWidth; }, 80);
    });
  }

  document.querySelectorAll('.table tbody tr').forEach(function (row) {
    var link = row.querySelector('a[href*="student_view.php"]');
    if (!link) return;
    row.classList.add('row-link');
    row.addEventListener('click', function (event) {
      if (event.target.closest('a, button, form, input, select')) return;
      window.location.href = link.getAttribute('href');
    });
  });
})();
