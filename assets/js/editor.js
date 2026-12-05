/* Simple document editor: a editable area with a formatting toolbar. No outside libraries. */
(function () {
  const form = document.getElementById('editor-form');
  const editor = document.getElementById('editor');
  const field = document.getElementById('content-field');
  const note = document.getElementById('dirty-note');
  if (!form || !editor) { return; }
  let dirty = false, submitting = false;

  document.querySelectorAll('.editor__toolbar [data-cmd]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (ev) { ev.preventDefault(); });          // keep the text selection
    btn.addEventListener('click', function () {
      editor.focus();
      document.execCommand(btn.dataset.cmd, false, btn.dataset.value || null);
      markDirty();
    });
  });

  function markDirty() {
    if (!dirty) { dirty = true; if (note) { note.textContent = 'You have unsaved changes.'; note.classList.add('text-danger'); } }
  }
  editor.addEventListener('input', markDirty);

  // Paste as plain text so no hidden formatting from other programs comes along.
  editor.addEventListener('paste', function (ev) {
    ev.preventDefault();
    const text = (ev.clipboardData || window.clipboardData).getData('text/plain');
    document.execCommand('insertText', false, text);
  });

  form.addEventListener('submit', function () { submitting = true; field.value = editor.innerHTML; });

  document.addEventListener('keydown', function (ev) {
    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') { ev.preventDefault(); form.requestSubmit(form.querySelector('button[value="stay"]')); }
  });
  window.addEventListener('beforeunload', function (ev) {
    if (dirty && !submitting) { ev.preventDefault(); ev.returnValue = ''; }
  });
})();
