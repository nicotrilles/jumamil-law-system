/* Small interface behaviours: pop-up windows (modals) and dismissible messages. No libraries.
   Open a modal:  <button data-modal-open="myModal">   Close:  <button data-modal-close>   */
(function () {
  const focusable = 'a[href], button:not([disabled]), textarea, input:not([type=hidden]), select';

  function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) { return; }
    modal.dataset.opener = '';
    modal._opener = document.activeElement;
    modal.classList.add('is-open');
    modal.removeAttribute('aria-hidden');
    document.body.classList.add('modal-open');
    const first = modal.querySelector('textarea, input:not([type=hidden]), select') || modal.querySelector('.modal__dialog button');
    if (first) { first.focus(); }
  }
  function closeModal(modal) {
    if (!modal) { return; }
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal.is-open')) { document.body.classList.remove('modal-open'); }
    if (modal._opener && modal._opener.focus) { modal._opener.focus(); }
  }

  document.addEventListener('click', function (ev) {
    const sidebarButton = ev.target.closest('[data-sidebar-toggle]');
    if (sidebarButton) {
        ev.preventDefault();

        if (sidebar.classList.contains('is-open')) {
            closeSidebar();
        } else {
            openSidebar();
        }

        return;
    }

    if (ev.target.closest('[data-sidebar-close]')) {
        closeSidebar();
        return;
    }
    const opener = ev.target.closest('[data-modal-open]');
    if (opener) { ev.preventDefault(); openModal(opener.dataset.modalOpen); return; }
    const closer = ev.target.closest('[data-modal-close]');
    if (closer) { closeModal(closer.closest('.modal')); return; }
    if (ev.target.classList && ev.target.classList.contains('modal')) { closeModal(ev.target); return; }   // click on the dark background
    const alertClose = ev.target.closest('[data-alert-close]');
    if (alertClose) { const box = alertClose.closest('.alert'); if (box) { box.remove(); } }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && sidebar?.classList.contains('is-open')) {
      closeSidebar();
      return;
    }
    const open = document.querySelector('.modal.is-open');
    if (!open) { return; }
    if (ev.key === 'Escape') { closeModal(open); return; }
    if (ev.key === 'Tab') {                                   // keep keyboard focus inside the window
      const items = Array.from(open.querySelectorAll(focusable));
      if (!items.length) { return; }
      const first = items[0], last = items[items.length - 1];
      if (ev.shiftKey && document.activeElement === first) { ev.preventDefault(); last.focus(); }
      else if (!ev.shiftKey && document.activeElement === last) { ev.preventDefault(); first.focus(); }
    }
  });
})();

const sidebar = document.getElementById('app-sidebar');
const sidebarBackdrop = document.querySelector('.sidebar-backdrop');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');

function openSidebar() {
    if (!sidebar || !sidebarBackdrop || !sidebarToggle) return;

    sidebar.classList.add('is-open');
    sidebarBackdrop.classList.add('is-visible');
    document.body.classList.add('sidebar-open');

    sidebarToggle.setAttribute('aria-expanded', 'true');
    sidebarToggle.setAttribute('aria-label', 'Close navigation');
}

function closeSidebar() {
    if (!sidebar || !sidebarBackdrop || !sidebarToggle) return;

    sidebar.classList.remove('is-open');
    sidebarBackdrop.classList.remove('is-visible');
    document.body.classList.remove('sidebar-open');

    sidebarToggle.setAttribute('aria-expanded', 'false');
    sidebarToggle.setAttribute('aria-label', 'Open navigation');
}