/* Client picker: searches real clients through api_clients.php and lets the person choose them. */
(function () {
  function debounce(fn, ms) { let t; return function () { clearTimeout(t); const a = arguments; t = setTimeout(() => fn.apply(null, a), ms); }; }

  document.querySelectorAll('.picker').forEach(function (box) {
    const multi = box.dataset.mode === 'multi';
    const api = box.dataset.api;
    const selected = box.querySelector('.picker__selected');
    const input = box.querySelector('.picker__search');
    const results = box.querySelector('.picker__results');
    const form = box.closest('form');
    const submit = form ? form.querySelector('[data-picker-submit]') : null;

    function chosenIds() { return Array.from(selected.querySelectorAll('.picker__row')).map(r => r.dataset.id); }
    function refresh() { if (submit) { submit.disabled = chosenIds().length === 0; } }

    function addRow(c) {
      if (chosenIds().includes(String(c.id))) { return; }
      if (!multi) { selected.innerHTML = ''; }
      const row = document.createElement('div');
      row.className = 'picker__row';
      row.dataset.id = c.id;
      const hid = document.createElement('input'); hid.type = 'hidden'; hid.name = multi ? 'client_id[]' : 'client_id'; hid.value = c.id;
      const label = document.createElement('div'); label.className = 'picker__name';
      const strong = document.createElement('strong'); strong.textContent = c.name; label.appendChild(strong);
      if (c.contact) { const s = document.createElement('small'); s.className = 'muted small'; s.style.marginLeft = '8px'; s.textContent = c.contact; label.appendChild(s); }
      const role = document.createElement('input'); role.className = 'input input--sm picker__role';
      role.name = multi ? 'party_role[]' : 'party_role'; role.maxLength = 50; role.placeholder = 'Role (optional)'; role.setAttribute('aria-label', 'Role of ' + c.name);
      const rm = document.createElement('button'); rm.type = 'button'; rm.className = 'btn btn--sm btn--danger-outline picker__remove'; rm.textContent = 'Remove';
      row.append(hid, label, role, rm); selected.appendChild(row); refresh();
    }

    selected.addEventListener('click', function (ev) {
      const btn = ev.target.closest('.picker__remove');
      if (btn) { btn.closest('.picker__row').remove(); refresh(); }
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
            const b = document.createElement('button'); b.type = 'button'; b.className = 'list__item list__item--action';
            b.textContent = c.name + (c.contact ? '  ·  ' + c.contact : '');
            b.addEventListener('click', function () { addRow(c); input.value = ''; results.hidden = true; results.innerHTML = ''; input.focus(); });
            results.appendChild(b);
          });
          if (!results.children.length) { const n = document.createElement('div'); n.className = 'list__item muted'; n.textContent = 'No matching clients'; results.appendChild(n); }
          results.hidden = false;
        })
        .catch(function () { results.innerHTML = '<div class="list__item text-danger">Search failed. Reload the page.</div>'; results.hidden = false; });
    }, 220);

    input.addEventListener('input', search);
    input.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); } if (ev.key === 'Escape') { results.hidden = true; } });
    document.addEventListener('click', function (ev) { if (!box.contains(ev.target)) { results.hidden = true; } });
    refresh();
  });
})();
