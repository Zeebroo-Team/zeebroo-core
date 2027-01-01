{{-- The script of guest-page-tour.blade.php, inside the script of guest-page.blade.php: it uses el, $, call, say, send, retry and errorOf from there. --}}
  // ── Book a tour or taxi ─────────────────────────────────────────────────
  const Tour = (() => {
    const FRESH_MS = 60000;
    let data = null, at = 0, loading = false, picked = null, people = 1;

    const money = v => `${data.money.before}${v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${data.money.after}`;
    const service = () => data?.services.find(s => s.id === picked);
    const total = () => Math.round(service().price * (service().per_person ? people : 1) * 100) / 100;

    /** Runs when the tab opens, and after a request that was refused: a price or a day may be another one now. */
    async function open(force = false) {
      if (loading || (!force && data && Date.now() - at < FRESH_MS)) return;
      loading = true;
      if (!data) $('trips').replaceChildren(el('p', { class: 'pad' }, 'Loading...'));
      const res = await call('/tours');
      loading = false;
      if (res.status === 403) { load(true); return; }
      if (res.status !== 200) { if (!data) $('trips').replaceChildren(...retry(res, () => open(true))); return; }
      at = Date.now();
      const first = !data, same = JSON.stringify(data) === JSON.stringify(res.body.data);
      if (same) return;
      data = res.body.data;
      if (first) people = data.people;
      if (!service()) picked = data.services.length === 1 ? data.services[0].id : null;
      paint();
    }

    function paint() {
      $('trips').replaceChildren(...data.services.map(s => {
        const input = el('input', { type: 'radio', name: 'trip', value: String(s.id), checked: s.id === picked });
        input.addEventListener('change', () => { picked = s.id; say(''); paintForm(); });
        return el('label', { class: 'row' }, input, el('div', {}, el('b', {}, s.name)), el('span', {}, s.price > 0 ? `${money(s.price)}${s.per_person ? ' per person' : ''}` : 'Free'));
      }));
      const day = $('tripday').value;
      $('tripday').replaceChildren(...data.days.map(d => el('option', { value: d.value, selected: d.value === day }, d.label)));
      paintForm();
    }

    function paintForm() {
      $('tripform').hidden = !service();
      if (!service()) return;
      $('trippeople').textContent = people;
      $('tripless').disabled = people <= 1;
      $('tripmore').disabled = people >= data.most;
      $('triptotal').lastElementChild.textContent = total() > 0 ? money(total()) : 'Free';
    }

    [['tripless', -1], ['tripmore', 1]].forEach(([id, by]) => $(id).addEventListener('click', () => { people += by; say(''); paintForm(); }));
    $('tour').addEventListener('submit', async e => {
      e.preventDefault();
      if (busy || !service()) return;
      if (!$('triptime').value) { say('Choose the time.', 'bad'); return; }
      let sent = false;
      await send(e.target, '/tours', {
        service_id: picked, date: $('tripday').value, time: $('triptime').value.slice(0, 5), people, price: total(), pickup: $('trippick').value.trim() || null, note: $('tripnote').value.trim() || null,
      }, () => {
        sent = true;
        picked = null;
        ['triptime', 'trippick', 'tripnote'].forEach(id => { $(id).value = ''; });
        shown = '';
        paint();
        say('Sent. Reception will answer soon - you can see it below.', 'ok');
      });
      if (!sent) open(true);
    });

    return { open };
  })();
