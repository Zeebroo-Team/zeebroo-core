      // ── Chat box (chat-*): greets the customer by the time of day, suggests questions and answers
      // them from the owner's questions, the FAQ section, Store Setup (delivery, payment, hours,
      // location, tracking, returns) and the product list. All in the page - nothing is sent anywhere.
      // Shared by the built-in design (storefront.blade.php) and the chat box added to a custom
      // template (extras-script.blade.php). The page around it defines: $, esc, money, CHAT, STORE,
      // PREVIEW, KEY, SHIP, MIN, PAY, POLICY, PRODUCTS, CATS and CHAT_LINK(what, id) - the address
      // of the shop, a product, order tracking or a policy page on that website.
      const chatEl = $('#sf-chat');
      let chatStarted = false;
      let chatIntro = () => {}; // set below when the chat box is on
      function chatOpen(on) {
        if (!chatEl) return;
        chatEl.classList.toggle('open', on);
        chatEl.classList.remove('ping');
        $('#sf-chat-btn').setAttribute('aria-expanded', String(on));
        chatEl.querySelector('.sf-chat-teaser')?.remove();
        chatSeen();
        if (on && !chatStarted) { chatStarted = true; chatIntro(); }
        if (on && !PREVIEW && matchMedia('(min-width:561px)').matches) setTimeout(() => $('#sf-chat-in')?.focus(), 200);
      }
      const chatSeen = () => { if (!PREVIEW) try { sessionStorage.setItem(KEY.replace('sf-cart-', 'sf-chat-'), '1'); } catch (_) {} };
      const chatWasSeen = () => { try { return !!sessionStorage.getItem(KEY.replace('sf-cart-', 'sf-chat-')); } catch (_) { return false; } };

      if (CHAT && chatEl) (function () {
        const C = CHAT.contact || {};
        const body = $('#sf-chat-body');
        const MSG_AV = chatEl.closest('.chat-messenger') ? chatEl.querySelector('.sf-chat-av')?.innerHTML || '' : '';
        const hour = new Date().getHours();
        const daypart = hour >= 5 && hour < 12 ? 'Good morning' : hour >= 12 && hour < 17 ? 'Good afternoon' : 'Good evening';
        const hello = (CHAT.greeting ? daypart : 'Hi there') + '!';
        const textHtml = t => esc(t).split(/\n{2,}/).map(p => '<p>' + p.replace(/\n/g, '<br>').replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>') + '</p>').join('');
        const hasContact = !!(C.phone || C.wa || C.email || C.address || C.hours);
        const act = (href, label, icon, cls = '', blank = false) => `<a class="sf-chat-act ${cls}" href="${esc(href)}"${blank ? ' target="_blank" rel="noopener"' : ''}><i class="${icon}"></i> ${esc(label)}</a>`;

        function contactHtml() {
          const rows = [];
          if (C.tel)   rows.push(`<a href="tel:${esc(C.tel)}"><i class="fa fa-phone"></i><span><b>Call us</b>${esc(C.phone)}</span></a>`);
          if (C.wa)    rows.push(`<a href="${esc(C.wa)}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><span><b>WhatsApp</b>${esc(C.waNo)}</span></a>`);
          if (C.email) rows.push(`<a href="mailto:${esc(C.email)}"><i class="fa fa-envelope"></i><span><b>Email</b>${esc(C.email)}</span></a>`);
          if (C.address) rows.push(C.map
            ? `<a href="${esc(C.map)}" target="_blank" rel="noopener"><i class="fa fa-location-dot"></i><span><b>Visit us</b>${esc(C.address)}</span></a>`
            : `<div><i class="fa fa-location-dot"></i><span><b>Visit us</b>${esc(C.address)}</span></div>`);
          if (C.hours) rows.push(`<div><i class="fa fa-clock"></i><span><b>Opening hours</b>${esc(C.hours)}</span></div>`);
          return rows.length ? `<div class="sf-chat-contact">${rows.join('')}</div>` : '';
        }

        // ── What the helper knows. Each entry: q (shown as a suggestion), a() (the answer as HTML),
        // and the words it is found by (its question, plus key words for the automatic answers).
        const STOP = new Set('a an the is are am was do does did can could i im you your we us our my me to of for in on at it its this that and or with what whats how much many please pls any have has there be will would should about from by get got tell know want need just so if some'.split(' '));
        const stem = w => w.length > 4 ? w.replace(/(ings|ing|ies|es|ed|s)$/, '') : w;
        const toks = t => String(t || '').toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, ' ').split(/\s+/).filter(w => w && !STOP.has(w)).map(stem);
        const KB = [];
        const add = (q, a, words = '', weight = 1, extra = null) => KB.push({ q, a, weight, extra, t: new Set(toks(q + ' ' + words)), ta: new Set(typeof a === 'string' ? toks(a) : []) });

        (CHAT.questions || []).forEach(x => add(x.q, x.a, '', 1.15));
        (CHAT.faq || []).forEach(x => add(x.q, x.a, '', 1));

        if (CHAT.smart) {
          const shipHtml = () => {
            const out = [];
            if (SHIP.towns.length) out.push(`Delivery to ${esc(SHIP.towns.join(', '))} is <b>${SHIP.local > 0 ? money(SHIP.local) : 'free'}</b>. Everywhere else it is <b>${SHIP.flat > 0 ? money(SHIP.flat) : 'free'}</b>.`);
            else out.push(SHIP.flat > 0 ? `Delivery is <b>${money(SHIP.flat)}</b> per order.` : 'Delivery is <b>free</b>.');
            if (SHIP.freeOver) out.push(`Free delivery on orders over <b>${money(SHIP.freeOver)}</b>.`);
            if (MIN) out.push(`The minimum order is <b>${money(MIN)}</b>.`);
            return '<p>' + out.join(' ') + '</p>' + (POLICY.shipping ? `<div class="sf-chat-acts">${act(CHAT_LINK('page', 'shipping'), 'Delivery details', 'fa fa-truck', 'alt')}</div>` : '');
          };
          add('How much is delivery?', shipHtml, 'delivery deliver shipping ship courier postage charge fee cost send dispatch free minimum island');
          if (PAY.length) add('How can I pay?', () => `<p>You can pay by:</p><ul>${PAY.map(p => `<li>${esc(p.label)}</li>`).join('')}</ul>`, 'pay payment card cash cod bank transfer visa master online method credit debit delivery');
          if (C.hours) add('What are your opening hours?', () => `<p>We are open <b>${esc(C.hours)}</b>.</p>`, 'open opening hour time close closing today weekend sunday saturday holiday');
          if (C.address || C.map) add('Where are you located?', () => (C.address ? `<p>You can find us at <b>${esc(C.address)}</b>.</p>` : '<p>Here is how to find us.</p>')
            + (C.map ? `<div class="sf-chat-acts">${act(C.map, 'Open in Maps', 'fa fa-map-location-dot', '', true)}</div>` : ''), 'where location locate address shop visit map direction branch outlet near');
          add('How do I track my order?', () => `<p>Open <b>Track order</b> and enter your order number and phone number to see where your order is.</p><div class="sf-chat-acts">${act(CHAT_LINK('track'), 'Track my order', 'fa fa-truck-fast')}</div>`, 'track tracking order status where parcel package arrive receive delivered late');
          if (POLICY.returns) add('Can I return an item?', () => `<p>Yes - here is our ${esc(POLICY.returns.toLowerCase())} policy.</p><div class="sf-chat-acts">${act(CHAT_LINK('page', 'returns'), POLICY.returns, 'fa fa-rotate-left', 'alt')}</div>`, 'return refund exchange replace replacement damage damaged wrong broken warranty');
        }
        if (hasContact) add('How can I contact you?', () => '<p>Here is how to reach us:</p>' + contactHtml(), 'contact call phone number email mail whatsapp talk speak human person agent reach support someone', 1, 'contact');

        // Best match for a typed question: shared words (and close word forms) with each entry.
        const overlap = (qt, set) => qt.reduce((n, w) => n + (set.has(w) ? 1 : w.length >= 4 && [...set].some(e => e.length >= 4 && (e.startsWith(w) || w.startsWith(e))) ? .6 : 0), 0);
        function bestEntry(qt) {
          let best = null, top = 0;
          KB.forEach(e => {
            const s = (overlap(qt, e.t) + overlap(qt, e.ta) * .25) * e.weight;
            if (s > top) { top = s; best = e; }
          });
          return best && top >= 1 && top / qt.length >= .34 ? best : null;
        }
        const catName = Object.fromEntries(CATS.map(c => [c.id, c.name]));
        const prodToks = PRODUCTS.map(p => new Set(toks([p.title, p.brand?.name, ...(p.category_ids || []).map(id => catName[id])].join(' '))));
        function findProducts(qt) {
          const need = Math.max(1, qt.length * .5);
          return PRODUCTS.map((p, i) => [p, overlap(qt, prodToks[i])])
            .filter(([, s]) => s >= need).sort((a, b) => b[1] - a[1] || b[0].in_stock - a[0].in_stock).slice(0, 3).map(([p]) => p);
        }
        const prodHtml = list => `<div class="sf-chat-prods">${list.map(p => `
          <a class="sf-chat-prod" href="${esc(CHAT_LINK('product', p.id))}">
            <span class="sf-chat-prod-img"${p.image_url ? ` style="background-image:url('${esc(p.image_url).replace(/'/g, '%27')}')"` : ''}>${p.image_url ? '' : '<i class="fa fa-image"></i>'}</span>
            <span><b>${esc(p.title)}</b><small>${money(p.price)} <em>- ${p.in_stock ? 'In stock' : 'Out of stock'}</em></small></span>
          </a>`).join('')}</div>`;

        // ── Messages
        function say(html, who = 'bot') {
          const m = document.createElement('div');
          m.className = 'sf-chat-msg ' + who;
          m.innerHTML = html;
          // Messenger design: the helper's picture beside each answer.
          if (who === 'bot' && MSG_AV) m.insertAdjacentHTML('afterbegin', `<span class="sf-chat-mav">${MSG_AV}</span>`);
          body.appendChild(m);
          body.scrollTop = body.scrollHeight;
          return m;
        }
        function reply(html, then) {
          const t = say('<span class="sf-chat-typing"><i></i><i></i><i></i></span>');
          t.style.padding = '0';
          setTimeout(() => { t.style.padding = ''; t.innerHTML = (MSG_AV ? `<span class="sf-chat-mav">${MSG_AV}</span>` : '') + html; body.scrollTop = body.scrollHeight; then?.(); }, PREVIEW ? 250 : 550 + Math.min(600, html.length));
        }

        // Suggested questions: the owner's first, then the automatic ones, then the FAQ.
        let asked = new Set();
        function suggestions(n) { return KB.filter(e => !asked.has(e)).slice(0, n); }
        function renderChips() {
          $('#sf-chat-sugg').innerHTML = suggestions(8).map(e => `<button type="button" class="sf-chat-chip" title="${esc(e.q)}" data-chat-q="${KB.indexOf(e)}">${esc(e.q)}</button>`).join('');
        }
        const answerOf = e => typeof e.a === 'function' ? e.a() : textHtml(e.a);

        chatIntro = function () {
          const welcome = CHAT.welcome ? textHtml(CHAT.welcome) : '';
          if (chatEl.closest('.chat-card')) {
            // Welcome card: the greeting and contact buttons sit in the header, the questions as cards.
            const acts = [C.wa && act(C.wa, 'WhatsApp', 'fa-brands fa-whatsapp', '', true), C.tel && act('tel:' + C.tel, 'Call', 'fa fa-phone'), C.email && act('mailto:' + C.email, 'Email', 'fa fa-envelope')].filter(Boolean);
            $('#sf-chat-hello').innerHTML = `<b>${esc(hello)} &#128075;</b>${welcome ? `<p>${esc(CHAT.welcome)}</p>` : ''}${CHAT.showContact && acts.length ? `<div class="sf-chat-acts">${acts.join('')}</div>` : ''}`;
            const list = suggestions(5);
            if (list.length) {
              const cards = document.createElement('div');
              cards.className = 'sf-chat-qcards';
              cards.innerHTML = '<b>Popular questions</b>' + list.map(e => `<button type="button" class="sf-chat-qcard" data-chat-q="${KB.indexOf(e)}">${esc(e.q)}<i class="fa fa-chevron-right"></i></button>`).join('');
              body.appendChild(cards);
            }
            if (CHAT.showContact && (C.hours || C.address)) say(`<p>${C.hours ? `We are open <b>${esc(C.hours)}</b>.` : ''} ${C.address ? `Find us at ${esc(C.address)}.` : ''}</p>`);
            renderChips();
            return;
          }
          say(`<p><b>${esc(hello)}</b> Welcome to ${esc(STORE)}. &#128075;</p>${welcome}`);
          if (CHAT.showContact && hasContact) setTimeout(() => say('<p>You can also reach us directly:</p>' + contactHtml()), PREVIEW ? 0 : 350);
          renderChips();
        };

        function ask(text, entry) {
          text = String(text || '').trim();
          if (!text) return;
          say(textHtml(text), 'me');
          $('#sf-chat-body .sf-chat-qcards')?.remove();
          if (entry) { asked.add(entry); reply(answerOf(entry), renderChips); return; }

          const qt = toks(text);
          const raw = text.toLowerCase();
          if (/^(hi+|hello|hey|hai|good (morning|afternoon|evening)|ayubowan|vanakkam)\b/.test(raw) && qt.length <= 3) {
            reply(`<p>${esc(hello)} How can we help you today?</p>`, renderChips); return;
          }
          if (/\b(thanks?|thank you|thx|ty)\b/.test(raw) && qt.length <= 4) { reply('<p>You are welcome! Anything else we can help with?</p>', renderChips); return; }
          if (!qt.length) { reply('<p>Could you tell me a little more? You can also pick a question below.</p>', renderChips); return; }

          const e = bestEntry(qt);
          const found = CHAT.products ? findProducts(qt) : [];
          let html = '';
          if (e) { asked.add(e); html = answerOf(e); }
          if (found.length) html += (e ? '<p>I also found these:</p>' : `<p>Here ${found.length === 1 ? 'is what' : 'are the products'} I found:</p>`) + prodHtml(found);
          if (!html) {
            html = textHtml(CHAT.fallback || 'Sorry, I do not have an answer for that yet.')
              + (hasContact ? contactHtml() : '')
              + (CHAT.products && PRODUCTS.length ? `<div class="sf-chat-acts">${act(CHAT_LINK('shop'), 'Browse all products', 'fa fa-bag-shopping', 'alt')}</div>` : '');
          }
          reply(html, renderChips);
        }

        // ── Events
        $('#sf-chat-btn').addEventListener('click', () => chatOpen(!chatEl.classList.contains('open')));
        $('#sf-chat-x').addEventListener('click', () => chatOpen(false));
        $('#sf-chat-form').addEventListener('submit', ev => { ev.preventDefault(); const i = $('#sf-chat-in'); ask(i.value); i.value = ''; });
        chatEl.addEventListener('click', ev => {
          const q = ev.target.closest('[data-chat-q]');
          if (q) { const entry = KB[Number(q.dataset.chatQ)]; if (entry) ask(entry.q, entry); return; }
          // A link to a page of the shop: show it, and on phones close the chat so the page is visible.
          const a = ev.target.closest('.sf-chat-body a[href^="#"], .sf-chat-hello a[href^="#"]');
          if (a && !matchMedia('(min-width:561px)').matches) chatOpen(false);
        });
        document.addEventListener('keydown', ev => { if (ev.key === 'Escape' && chatEl.classList.contains('open')) chatOpen(false); });

        // Greeting bubble next to the button after a few seconds (once per visit).
        if (CHAT.teaser && !PREVIEW && !chatWasSeen()) setTimeout(() => {
          if (chatEl.classList.contains('open') || chatStarted) return;
          const t = document.createElement('div');
          t.className = 'sf-chat-teaser';
          t.setAttribute('role', 'status');
          t.innerHTML = `<b>${esc(hello)} &#128075;</b>Need help? Ask us anything.<button type="button" class="sf-chat-tx" aria-label="Hide">&times;</button>`;
          t.addEventListener('click', ev => { if (ev.target.closest('.sf-chat-tx')) { t.remove(); chatSeen(); return; } chatOpen(true); });
          chatEl.insertBefore(t, $('#sf-chat-btn'));
          chatEl.classList.add('ping');
        }, 4000);
      })();
