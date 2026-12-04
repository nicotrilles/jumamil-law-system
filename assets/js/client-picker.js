/* Client picker: searches real clients through api_clients.php and lets the person choose them. */
(function () {
  function debounce(fn, ms) { let t; return function () { clearTimeout(t); const a = arguments; t = setTimeout(() => fn.apply(null, a), ms); }; }

  document.querySelectorAll('.client-picker').forEach(function (box) {
    const multi = box.dataset.mode === 'multi';
    const api = box.dataset.api;
    const selected = box.querySelector('.picker-selected');
    const input = box.querySelector('.picker-search');
    const results = box.querySelector('.picker-results');
    const form = box.closest('form');
    const submit = form ? form.querySelector('[data-picker-submit]') : null;

    function chosenIds() { return Array.from(selected.querySelectorAll('.picker-row')).map(r => r.dataset.id); }
    function refresh() { if (submit) { submit.disabled = chosenIds().length === 0; } }

    function addRow(c) {
      if (chosenIds().includes(String(c.id))) { return; }
      if (!multi) { selected.innerHTML = ''; }
      const row = document.createElement('div');
      row.className = 'picker-row d-flex align-items-center gap-2 border rounded p-2 mb-2';
      row.dataset.id = c.id;
      const hid = document.createElement('input'); hid.type = 'hidden'; hid.name = multi ? 'client_id[]' : 'client_id'; hid.value = c.id;
      const label = document.createElement('div'); label.className = 'flex-grow-1';
      const strong = document.createElement('strong'); strong.textContent = c.name; label.appendChild(strong);
      if (c.contact) { const s = document.createElement('small'); s.className = 'text-muted ms-2'; s.textContent = c.contact; label.appendChild(s); }
      const role = document.createElement('input'); role.className = 'form-control form-control-sm'; role.style.maxWidth = '190px';
      role.name = multi ? 'party_role[]' : 'party_role'; role.maxLength = 50; role.placeholder = 'Role (optional)'; role.setAttribute('aria-label', 'Role of ' + c.name);
      const rm = document.createElement('button'); rm.type = 'button'; rm.className = 'btn btn-sm btn-outline-danger picker-remove'; rm.textContent = 'Remove';
      row.append(hid, label, role, rm); selected.appendChild(row); refresh();
    }

    selected.addEventListener('click', function (ev) {
      const btn = ev.target.closest('.picker-remove');
      if (btn) { btn.closest('.picker-row').remove(); refresh(); }
    });

    const search = debounce(function () {
      const q = input.value.trim();
      if (q.length < 1) { results.hidden = true; results.innerHTML = ''; return; }
      fetch(api + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(r => r.ok ? r.json() : Promise.reject())
        .then(list => {
          results.innerHTML = '';
          const ids = chosenIds();
          list.filter(c => !ids.includes(String(c.id))).forEach(function (c) {
            const b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action';
            b.textContent = c.name + (c.contact ? '  ·  ' + c.contact : '');
            b.addEventListener('click', function () { addRow(c); input.value = ''; results.hidden = true; results.innerHTML = ''; input.focus(); });
            results.appendChild(b);
          });
          if (!results.children.length) { const n = document.createElement('div'); n.className = 'list-group-item text-muted'; n.textContent = 'No matching clients'; results.appendChild(n); }
          results.hidden = false;
        })
        .catch(function () { results.innerHTML = '<div class="list-group-item text-danger">Search failed. Reload the page.</div>'; results.hidden = false; });
    }, 220);

    input.addEventListener('input', search);
    input.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); } if (ev.key === 'Escape') { results.hidden = true; } });
    document.addEventListener('click', function (ev) { if (!box.contains(ev.target)) { results.hidden = true; } });
    refresh();
  });
})();
