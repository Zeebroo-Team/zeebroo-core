{{-- The script of guest-page-bill.blade.php, inside the script of guest-page.blade.php: it uses el, $, call, load and retry from there. --}}
  // ── My bill ─────────────────────────────────────────────────────────────
  const Bill = (() => {
    let loading = false, painted = '';

    /** Runs when the tab opens, and again with each automatic refresh while it is open. */
    async function open() {
      if (loading) return;
      loading = true;
      if (!painted) $('billlines').replaceChildren(el('p', { class: 'pad' }, 'Loading...'));
      const res = await call('/bill');
      loading = false;
      if (res.status === 403) { clear(); load(true); return; }
      if (res.status !== 200) { if (!painted) $('billlines').replaceChildren(...retry(res, open)); return; }
      const key = JSON.stringify(res.body.data);
      if (key === painted) return;
      painted = key;
      const { rooms, lines, sums, due } = res.body.data;
      const row = (name, amount, cls = '') => el('div', { class: `row ${cls}` }, el('span', {}, name), el('span', {}, amount));
      $('billrooms').hidden = !rooms;
      $('billrooms').textContent = rooms || '';
      $('billlines').replaceChildren(...lines.map(l => el('div', { class: 'row' }, el('div', {}, el('b', {}, l.name), l.text && el('small', {}, l.text)), el('span', {}, l.amount ?? 'Paid by your company'))));
      $('sums').hidden = !sums.length;
      $('sums').replaceChildren(...sums.map(s => row(s.name, s.amount, s.strong ? 'big' : '')));
      $('due').replaceChildren(row(due.name, due.amount));
      $('billend').hidden = false;
    }

    /** The next guest with this phone must not see it. */
    function clear() {
      painted = '';
      ['billlines', 'sums', 'due'].forEach(id => $(id).replaceChildren());
      $('billend').hidden = $('billrooms').hidden = true;
    }

    return { open, clear };
  })();
