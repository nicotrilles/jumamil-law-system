/* Print page: opens the browser's print window. The attempt itself is recorded by the server first. */
(function () {
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  if (document.getElementById('autoprint')) { window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); }); }
})();
