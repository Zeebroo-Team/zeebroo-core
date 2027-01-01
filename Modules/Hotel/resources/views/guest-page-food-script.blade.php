{{-- The script of guest-page-food.blade.php, inside the script of guest-page.blade.php: it uses el, $, call, say, send and errorOf from there. --}}
  // ── Order food ──────────────────────────────────────────────────────────
  const Food = (() => {
    const FRESH_MS = 60000, FEW = 6; // a short menu needs no search
    let menu = null, at = 0, loading = false, stale = false;
    let basket = []; // { dish, n, optionIds, picks, words, price }
    let parts = []; // the groups on screen: { box, chip, rows: [[dish, row]] }
    let seen = false; // the order is on screen, so the button that goes to it is not needed

    const money = v => `${menu.money.before}${v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${menu.money.after}`;
    const dishes = () => menu.groups.flatMap(g => g.items);
    const inBasket = id => basket.filter(l => l.dish.id === id).reduce((n, l) => n + l.n, 0);
    const mostOf = dish => Math.min(menu.most, dish.left ?? menu.most);
    const extra = v => v ? ` (${v > 0 ? '+' : '-'}${money(Math.abs(v))})` : '';

    /** Runs when the tab opens, and after an order that was refused: the menu may be another one now. */
    async function open(force = false) {
      if (loading || (!force && menu && Date.now() - at < FRESH_MS)) return;
      loading = true;
      if (!menu) $('dishes').replaceChildren(el('p', { class: 'msg' }, 'Loading the menu...'));
      const res = await call('/menu');
      loading = false;
      if (res.status === 403) { load(true); return; }
      if (res.status !== 200) {
        if (menu) return; // keep the last one on screen
        const again = el('button', { type: 'button', class: 'main' }, 'Try again');
        again.addEventListener('click', () => open(true));
        $('dishes').replaceChildren(el('p', { class: 'msg bad' }, errorOf(res)), again);
        return;
      }
      at = Date.now();
      const same = JSON.stringify(menu) === JSON.stringify(res.body.data);
      menu = res.body.data;
      if (!same) { recheck(); paint(); }
    }

    /** Dishes that are gone, or have another price or other choices, leave the order. The guest is told. */
    function recheck() {
      const gone = [];
      basket = basket.filter(l => {
        const now = dishes().find(d => d.id === l.dish.id);
        const ok = now && ['price', 'options', 'combo'].every(k => JSON.stringify(now[k]) === JSON.stringify(l.dish[k]));
        if (ok) l.dish = now; else gone.push(l.dish.name);
        return ok;
      });
      if (gone.length) say(`Changed on the menu, so it is not in your order any more: ${gone.join(', ')}.`, 'bad');
    }

    function paint() {
      const all = dishes().length;
      $('cats').hidden = menu.groups.length < 2;
      $('search').hidden = all <= FEW;
      if ($('search').hidden) $('search').value = '';
      $('find').hidden = !all || ($('cats').hidden && $('search').hidden);
      if (!all) {
        parts = [];
        $('dishes').replaceChildren(el('div', { class: 'card pad' }, el('b', {}, 'No food can be ordered right now.'), ...menu.next.map(t => el('p', {}, t))));
      } else {
        parts = menu.groups.map(g => {
          const rows = g.items.map(d => [d, row(d)]);
          const box = el('section', { class: 'grp' }, el('h2', {}, g.name), el('div', { class: 'card' }, ...rows.map(r => r[1])));
          const chip = el('button', { type: 'button', class: 'chip' }, g.name);
          chip.addEventListener('click', () => {
            $('search').value = '';
            filter();
            const top = box.getBoundingClientRect().top - $('find').getBoundingClientRect().bottom;
            $('body').scrollBy({ top, behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' });
          });
          return { box, chip, rows };
        });
        $('cats').replaceChildren(...parts.map(p => p.chip));
        $('dishes').replaceChildren(...parts.map(p => p.box), el('p', { class: 'msg', id: 'nofood', hidden: true }, 'No dish with this name.'));
        filter();
      }
      paintBasket();
    }

    /** Only the dishes with the words of the search box. */
    function filter() {
      const words = $('search').value.toLowerCase().split(/\s+/).filter(Boolean);
      parts.forEach(({ box, rows }) => {
        rows.forEach(([d, r]) => { const text = `${d.name} ${d.text || ''}`.toLowerCase(); r.hidden = !words.every(w => text.includes(w)); });
        box.hidden = rows.every(r => r[1].hidden);
      });
      if ($('nofood')) $('nofood').hidden = parts.some(p => !p.box.hidden);
      mark();
    }

    /** Mark the group that is on screen. */
    function mark() {
      if ($('food').hidden || $('cats').hidden || !parts.length) return;
      const line = $('find').getBoundingClientRect().bottom + 40, shown = parts.filter(p => !p.box.hidden);
      const atEnd = !basket.length && $('body').scrollTop > 0 && $('body').scrollTop + $('body').clientHeight >= $('body').scrollHeight - 2;
      const now = atEnd ? shown.at(-1) : shown.filter(p => p.box.getBoundingClientRect().top <= line).at(-1) || shown[0];
      parts.forEach(p => {
        const on = p === now;
        if (on && !p.chip.classList.contains('on')) $('cats').scrollLeft = p.chip.offsetLeft - ($('cats').clientWidth - p.chip.offsetWidth) / 2;
        p.chip.classList.toggle('on', on);
      });
    }

    function row(dish) {
      const choose = dish.options.length || dish.combo.length;
      const buy = el('button', { type: 'button', class: 'buy', 'aria-label': `${choose ? 'Choose' : 'Add'} ${dish.name}` }, choose ? 'Choose' : 'Add');
      const box = el('div', { class: 'row dish' },
        el('div', { class: 'what' }, el('b', {}, dish.name), dish.text && el('small', {}, dish.text), el('div', { class: 'foot' }, el('span', {}, money(dish.price)), buy)));
      if (dish.image) {
        const pic = el('img', { class: 'pic', src: dish.image, alt: '', loading: 'lazy' });
        pic.addEventListener('error', () => pic.remove());
        box.prepend(pic);
      }
      buy.addEventListener('click', () => {
        const form = box.querySelector('.pick');
        if (form) form.remove();
        else if (choose) box.append(picker(dish, box, buy));
        else if (add(dish, [], [], '', dish.price)) added(buy);
      });
      return box;
    }

    /** Size, extras, or the dishes of a set menu. */
    function picker(dish, box, buy) {
      const groups = dish.combo.length
        ? dish.combo.map(g => ({ id: g.id, name: g.name, min: 1, max: 1, options: g.choices.map(c => ({ id: c.menu_item_id, name: c.name, price: c.price })) }))
        : dish.options;
      const sets = groups.map((g, i) => {
        const one = g.max === 1 && g.min === 1;
        const hint = one ? '' : g.min ? ` - choose ${g.min === g.max ? g.min : `at least ${g.min}`}` : g.max ? ` - up to ${g.max}` : ' - if you like';
        return el('fieldset', {}, el('legend', {}, g.name, el('span', {}, hint)), ...g.options.map(o => el('label', {},
          el('input', { type: one ? 'radio' : 'checkbox', name: `g${dish.id}-${i}`, value: String(o.id), checked: one && g.options.length === 1 }), el('span', {}, o.name + extra(o.price)))));
      });
      const done = el('button', { type: 'button', class: 'main' }, 'Add to order');
      done.addEventListener('click', () => {
        const chosen = groups.map((g, i) => {
          const ids = [...sets[i].querySelectorAll('input:checked')].map(x => x.value);
          return g.options.filter(o => ids.includes(String(o.id)));
        });
        const bad = groups.findIndex((g, i) => chosen[i].length < g.min || (g.max && chosen[i].length > g.max));
        if (bad >= 0) {
          const g = groups[bad];
          say(chosen[bad].length < g.min ? `Choose ${g.min > 1 ? `at least ${g.min} for ` : ''}${g.name}.` : `Choose up to ${g.max} for ${g.name}.`, 'bad');
          return;
        }
        const flat = chosen.flat();
        const price = Math.max(0, Math.round((dish.price + flat.reduce((n, o) => n + o.price, 0)) * 100) / 100);
        const picks = dish.combo.length ? groups.map((g, i) => ({ group_id: g.id, menu_item_id: chosen[i][0].id })) : [];
        if (add(dish, dish.combo.length ? [] : flat.map(o => o.id), picks, flat.map(o => o.name).join(', '), price)) { box.querySelector('.pick').remove(); added(buy); }
      });
      return el('div', { class: 'pick' }, ...sets, done);
    }

    function add(dish, optionIds, picks, words, price) {
      if (inBasket(dish.id) >= mostOf(dish)) { say(`You cannot order more ${dish.name}.`, 'bad'); return false; }
      const same = basket.find(l => l.dish.id === dish.id && l.words === words && JSON.stringify([l.optionIds, l.picks]) === JSON.stringify([optionIds, picks]));
      if (same) same.n++; else basket.push({ dish, n: 1, optionIds, picks, words, price });
      paintBasket();
      say('');
      return true;
    }

    /** The button says it for a moment. The bar below shows the number and the total. */
    function added(buy) {
      buy.dataset.text ??= buy.textContent;
      buy.textContent = 'Added';
      clearTimeout(buy.timer);
      buy.timer = setTimeout(() => { buy.textContent = buy.dataset.text; }, 1200);
    }

    function paintBasket() {
      $('basket').hidden = !basket.length;
      const total = basket.reduce((n, l) => n + l.price * l.n, 0);
      $('lines').replaceChildren(...basket.map(l => {
        const less = el('button', { type: 'button', 'aria-label': `Less ${l.dish.name}` }, '-');
        const more = el('button', { type: 'button', 'aria-label': `More ${l.dish.name}`, disabled: inBasket(l.dish.id) >= mostOf(l.dish) }, '+');
        less.addEventListener('click', () => { if (!--l.n) basket.splice(basket.indexOf(l), 1); say(''); paintBasket(); });
        more.addEventListener('click', () => { l.n++; say(''); paintBasket(); });
        return el('div', { class: 'row' }, el('div', {}, el('b', {}, l.dish.name), l.words && el('small', {}, l.words), el('small', {}, money(l.price * l.n))),
          el('div', { class: 'step' }, less, el('output', {}, String(l.n)), more));
      }), el('div', { class: 'row', id: 'sum' }, el('span', {}, 'Total'), el('span', {}, basket.length ? money(total) : '')));
      $('gobasket').hidden = !basket.length || seen;
      const n = basket.reduce((sum, l) => sum + l.n, 0);
      $('gobasket').replaceChildren(...(n ? [el('span', {}, `See your order (${n})`), el('b', {}, money(total))] : []));
      $('foodcost').textContent = `${menu.extra ? 'Service charge and tax are added to this price. ' : ''}You can pay with your room bill.`;
    }

    $('search').addEventListener('input', () => { $('body').scrollTop = 0; filter(); });
    $('search').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); e.target.blur(); } }); // not: send the order
    $('body').addEventListener('scroll', mark, { passive: true });
    $('gobasket').addEventListener('click', () => $('basket').scrollIntoView({ behavior: 'smooth' }));
    new IntersectionObserver(([x]) => { seen = x.isIntersecting; $('gobasket').hidden = !basket.length || seen; }, { root: $('body') }).observe($('basket'));

    $('food').addEventListener('submit', async e => {
      e.preventDefault();
      if (!basket.length || busy) return;
      let sent = false;
      await send(e.target, '/food', {
        items: basket.map(l => ({ id: l.dish.id, quantity: l.n, option_ids: l.optionIds, combo_picks: l.picks })), note: $('wish').value.trim() || null,
      }, () => {
        sent = true;
        basket = [];
        $('wish').value = '';
        shown = '';
        paintBasket();
        say('Sent. You see in My requests when the hotel accepts your order.', 'ok');
      });
      if (!sent && data) open(true);
    });

    return { open };
  })();
