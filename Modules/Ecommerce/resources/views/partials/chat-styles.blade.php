/* ── Chat box (chat-*): floating helper. Fonts and corners come from the look (tpl-*); the colour is the
   chat colour (--cc, brand colour unless the owner picks one), with readable text on it (--cc-on) and the
   icon colour (--cc-ic). Sizes: btn-* button, win-* window; shapes: shape-*. ── */
.sf-chat{--chat-r:max(10px,var(--radius));--btn:58px;--win-w:370px;--win-h:580px;--cc-ic:var(--cc-icx,var(--cc-on));--cc-ink:color-mix(in srgb,var(--cc) 72%,var(--text));position:fixed;right:18px;bottom:calc(18px + env(safe-area-inset-bottom));z-index:46;font-family:var(--font);display:flex;flex-direction:column;align-items:flex-end}
.sf-chat.pos-left{right:auto;left:18px;align-items:flex-start}
.sf-chat.btn-sm{--btn:48px}
.sf-chat.btn-lg{--btn:68px}
.sf-chat.win-sm{--win-w:330px;--win-h:480px}
.sf-chat.win-lg{--win-w:430px;--win-h:680px}
.sf-chat.box-circle{--chat-r:22px}
.sf-chat.box-square{--chat-r:4px}
.sf-chat-btn{position:relative;display:flex;align-items:center;justify-content:center;gap:9px;height:var(--btn);min-width:var(--btn);padding:0 calc(var(--btn) * .3);border:0;border-radius:999px;background:var(--cc);color:var(--cc-ic);font:inherit;font-weight:700;font-size:calc(var(--btn) * .26);cursor:pointer;box-shadow:0 10px 28px color-mix(in srgb,var(--cc) 38%,rgba(0,0,0,.22));transition:transform .15s,box-shadow .15s}
.shape-rounded .sf-chat-btn{border-radius:calc(var(--btn) * .3)}
.shape-square .sf-chat-btn{border-radius:6px}
.sf-chat-btn:hover{transform:translateY(-2px)}
.sf-chat-btn .fa{font-size:calc(var(--btn) * .38)}
.sf-chat-btn .ic-x,.sf-chat.open .sf-chat-btn .ic-open,.sf-chat.open .sf-chat-btn .sf-chat-lbl,.sf-chat-lbl:empty{display:none}
.sf-chat.open .sf-chat-btn .ic-x{display:inline-block}
.sf-chat.open .sf-chat-btn{padding:0;width:var(--btn)}
.sf-chat-ping{position:absolute;top:1px;right:1px;width:14px;height:14px;border-radius:50%;background:#ef4444;border:2px solid #fff;display:none}
.sf-chat.ping:not(.open) .sf-chat-ping{display:block}
.sf-chat-teaser{position:relative;margin-bottom:12px;max-width:min(270px,calc(100vw - 36px));background:var(--card);color:var(--text);border:1px solid var(--border);border-radius:var(--chat-r);border-bottom-right-radius:4px;padding:12px 32px 12px 14px;font-size:14px;line-height:1.45;box-shadow:0 14px 36px rgba(0,0,0,.18);cursor:pointer;animation:sfChatIn .3s ease both}
.pos-left .sf-chat-teaser{border-bottom-right-radius:var(--chat-r);border-bottom-left-radius:4px}
.sf-chat-teaser b{display:block;font-family:var(--font-head);font-weight:var(--head-weight);margin-bottom:2px}
.sf-chat-teaser .sf-chat-tx{position:absolute;top:4px;right:6px;border:0;background:none;color:var(--muted);font-size:18px;line-height:1;cursor:pointer;padding:4px}
.sf-chat.open .sf-chat-teaser{display:none}
/* Window */
.sf-chat-win{position:absolute;bottom:calc(var(--btn) + 16px);right:0;width:min(var(--win-w),calc(100vw - 36px));height:min(var(--win-h),calc(100vh - var(--btn) - 60px));height:min(var(--win-h),calc(100dvh - var(--btn) - 60px));display:flex;flex-direction:column;background:var(--card);color:var(--text);border:1px solid var(--border);border-radius:var(--chat-r);box-shadow:0 24px 64px rgba(0,0,0,.24);overflow:hidden;opacity:0;visibility:hidden;pointer-events:none;transform:translateY(14px) scale(.98);transform-origin:bottom right;transition:opacity .18s,transform .18s,visibility 0s .18s}
.pos-left .sf-chat-win{right:auto;left:0;transform-origin:bottom left}
.sf-chat.open .sf-chat-win{opacity:1;visibility:visible;pointer-events:auto;transform:none;transition:opacity .18s,transform .18s}
.sf-chat-head{display:flex;align-items:center;flex-wrap:wrap;gap:11px;padding:13px 12px 13px 16px;background:var(--cc);color:var(--cc-on);flex-shrink:0}
.sf-chat-av{width:40px;height:40px;border-radius:50%;background:color-mix(in srgb,var(--cc-on) 18%,transparent);color:var(--cc-ic);display:grid;place-items:center;font-size:18px;flex-shrink:0;overflow:hidden}
.sf-chat-av img,.sf-chat-mav img{width:100%;height:100%;object-fit:contain;background:#fff;padding:3px}
.sf-chat-who{flex:1;min-width:0;line-height:1.3}
.sf-chat-who b{display:block;font-family:var(--font-head);font-weight:var(--head-weight);font-size:15.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sf-chat-who small{display:flex;align-items:center;gap:6px;font-size:12px;opacity:.85}
.sf-chat-who small i{width:7px;height:7px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 2px rgba(34,197,94,.3)}
.sf-chat-x{width:34px;height:34px;border:0;border-radius:50%;background:none;color:inherit;font-size:24px;line-height:1;cursor:pointer;opacity:.85;flex-shrink:0}
.sf-chat-x:hover{background:color-mix(in srgb,currentColor 14%,transparent);opacity:1}
.sf-chat-hello{display:none}
.sf-chat-body{flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:16px 14px 10px;display:flex;flex-direction:column;gap:10px;background:color-mix(in srgb,var(--text) 3%,var(--card))}
.sf-chat-msg{position:relative;max-width:86%;padding:10px 13px;border-radius:calc(var(--chat-r) * .9);font-size:14px;line-height:1.5;overflow-wrap:anywhere;animation:sfChatIn .22s ease both}
.sf-chat-msg.bot{align-self:flex-start;background:var(--card);color:var(--text);border:1px solid var(--border);border-bottom-left-radius:4px}
.sf-chat-msg.me{align-self:flex-end;background:var(--cc);color:var(--cc-on);border-bottom-right-radius:4px}
.sf-chat-msg p{margin:0}
.sf-chat-msg p+p{margin-top:6px}
.sf-chat-msg a{color:var(--cc-ink);font-weight:600}
.sf-chat-msg.me a{color:inherit}
.sf-chat-msg ul{margin:4px 0 0;padding-left:18px}
.sf-chat-mav{display:none}
.sf-chat-acts{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
.sf-chat .sf-chat-act{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border:0;border-radius:var(--btn-radius);background:var(--cc);color:var(--cc-on);font:inherit;font-size:12.5px;font-weight:600;text-decoration:none;cursor:pointer}
.sf-chat .sf-chat-act.alt{background:transparent;color:var(--cc-ink);border:1px solid color-mix(in srgb,var(--cc) 45%,var(--border))}
.sf-chat .sf-chat-act.wa{background:#25d366;color:#fff}
.sf-chat-typing{display:flex;gap:4px;padding:14px}
.sf-chat-typing i{width:7px;height:7px;border-radius:50%;background:var(--muted);animation:sfChatDot 1s ease-in-out infinite}
.sf-chat-typing i:nth-child(2){animation-delay:.15s}
.sf-chat-typing i:nth-child(3){animation-delay:.3s}
.sf-chat-contact{display:grid;gap:6px;margin-top:10px}
.sf-chat .sf-chat-contact>*{display:flex;gap:10px;align-items:flex-start;padding:8px 10px;border:1px solid var(--border);border-radius:calc(var(--chat-r) * .7);background:color-mix(in srgb,var(--text) 2%,var(--card));color:var(--text);font-size:13px;font-weight:400;text-decoration:none;line-height:1.4}
.sf-chat .sf-chat-contact a:hover{border-color:color-mix(in srgb,var(--cc) 55%,var(--border))}
.sf-chat-contact i{width:16px;flex-shrink:0;text-align:center;color:var(--cc-ink);margin-top:2px}
.sf-chat-contact .fa-whatsapp{color:#25d366}
.sf-chat-contact b{display:block;font-size:11.5px;color:var(--muted);font-weight:600}
.sf-chat-prods{display:grid;gap:6px;margin-top:10px}
.sf-chat .sf-chat-prod{display:flex;gap:10px;align-items:center;padding:6px;border:1px solid var(--border);border-radius:calc(var(--chat-r) * .7);background:var(--card);color:var(--text);font-weight:400;text-decoration:none}
.sf-chat .sf-chat-prod:hover{border-color:color-mix(in srgb,var(--cc) 55%,var(--border))}
.sf-chat-prod-img{width:46px;height:46px;flex-shrink:0;border-radius:calc(var(--chat-r) * .5);background:color-mix(in srgb,var(--text) 6%,var(--card)) center/cover no-repeat;display:grid;place-items:center;color:var(--muted)}
.sf-chat-prod span{min-width:0}
.sf-chat-prod b{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:13px;line-height:1.3}
.sf-chat-prod small{font-size:12.5px;color:var(--cc-ink);font-weight:700}
.sf-chat-prod small em{font-style:normal;font-weight:500;color:var(--muted)}
/* Suggested questions: wrap onto two rows (scroll if there are more), never cut off */
.sf-chat-sugg{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px 6px;max-height:84px;overflow-y:auto;flex-shrink:0;background:color-mix(in srgb,var(--text) 3%,var(--card));border-top:1px solid color-mix(in srgb,var(--border) 60%,transparent)}
.sf-chat-sugg:empty{display:none}
.sf-chat-chip{max-width:100%;padding:6px 12px;border-radius:999px;border:1px solid color-mix(in srgb,var(--cc) 35%,var(--border));background:color-mix(in srgb,var(--cc) 7%,var(--card));color:var(--text);font:inherit;font-size:12.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:pointer;transition:background .12s,color .12s,border-color .12s}
.sf-chat .sf-chat-chip:hover,.sf-chat .sf-chat-chip:focus-visible{background:var(--cc);border-color:var(--cc);color:var(--cc-on)}
.sf-chat-qcards{display:grid;gap:7px;animation:sfChatIn .22s ease both}
.sf-chat-qcards>b{font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin:4px 2px 0}
.sf-chat-qcard{display:flex;align-items:center;gap:10px;width:100%;padding:11px 13px;border:1px solid var(--border);border-radius:calc(var(--chat-r) * .8);background:var(--card);color:var(--text);font:inherit;font-size:13.5px;font-weight:600;text-align:left;cursor:pointer;transition:border-color .12s,transform .12s}
.sf-chat-qcard:hover{border-color:var(--cc);transform:translateX(2px)}
.sf-chat-qcard i{color:var(--cc-ink);margin-left:auto;font-size:12px}
.sf-chat-form{display:flex;gap:8px;padding:10px 12px 12px;border-top:1px solid var(--border);background:var(--card);flex-shrink:0}
.sf-chat-form input{flex:1;min-width:0;padding:10px 15px;border:1px solid var(--border);border-radius:999px;background:color-mix(in srgb,var(--text) 3%,var(--card));color:var(--text);font:inherit;font-size:16px;outline:none}
@media (min-width:561px){.sf-chat-form input{font-size:14px}}
.sf-chat-form input::placeholder{color:var(--muted)}
.sf-chat-form input:focus{border-color:var(--cc)}
.sf-chat-form button{width:42px;height:42px;flex-shrink:0;border:0;border-radius:50%;background:var(--cc);color:var(--cc-ic);font-size:15px;cursor:pointer}

/* Welcome card: a big greeting header with the contact buttons, question cards in the chat */
.chat-card .sf-chat{--win-w:380px}
.chat-card .sf-chat.win-sm{--win-w:340px}
.chat-card .sf-chat.win-lg{--win-w:440px}
.chat-card .sf-chat-head{padding:16px 14px 18px 18px;background:linear-gradient(145deg,var(--cc),color-mix(in srgb,var(--cc) 55%,#000))}
.chat-card .sf-chat-hello{display:block;flex-basis:100%;padding-top:4px}
.chat-card .sf-chat-hello b{display:block;font-family:var(--font-head);font-weight:var(--head-weight);font-size:24px;line-height:1.2}
.chat-card .sf-chat-hello p{margin:5px 0 0;font-size:13.5px;opacity:.9;line-height:1.45}
.chat-card .sf-chat-hello .sf-chat-acts{margin-top:12px}
.chat-card .sf-chat .sf-chat-hello .sf-chat-act{background:color-mix(in srgb,var(--cc-on) 16%,transparent);color:var(--cc-on)}

/* Minimal: light header and button, thin lines */
.chat-minimal .sf-chat-btn{background:var(--card);color:var(--cc-icx,var(--cc-ink));border:1px solid var(--border);box-shadow:0 8px 24px rgba(0,0,0,.12)}
.chat-minimal .sf-chat-win{box-shadow:0 16px 44px rgba(0,0,0,.14)}
.chat-minimal .sf-chat-head{background:var(--card);color:var(--text);border-bottom:1px solid var(--border)}
.chat-minimal .sf-chat-av{background:color-mix(in srgb,var(--cc) 12%,var(--card));color:var(--cc-icx,var(--cc-ink))}
.chat-minimal .sf-chat-body,.chat-minimal .sf-chat-sugg{background:var(--card)}
.chat-minimal .sf-chat-msg.bot{background:color-mix(in srgb,var(--text) 5%,var(--card));border-color:transparent}

/* Side panel: full height from the side of the screen */
.chat-side .sf-chat-win{position:fixed;top:0;bottom:0;right:0;width:min(calc(var(--win-w) + 40px),100vw);height:auto;border-radius:0;border-width:0 0 0 1px;transform:translateX(100%);box-shadow:-20px 0 60px rgba(0,0,0,.2)}
.chat-side .sf-chat.pos-left .sf-chat-win{right:auto;left:0;border-width:0 1px 0 0;transform:translateX(-100%)}
.chat-side .sf-chat.open .sf-chat-win{transform:none}
.chat-side .sf-chat.open .sf-chat-btn{display:none}

/* Messenger: pill bubbles and the helper's picture beside each answer */
.chat-messenger .sf-chat-win{border-radius:max(18px,var(--chat-r))}
.chat-messenger .sf-chat-head{background:var(--card);color:var(--text);border-bottom:1px solid var(--border)}
.chat-messenger .sf-chat-av{background:var(--cc);color:var(--cc-ic)}
.chat-messenger .sf-chat-body,.chat-messenger .sf-chat-sugg{background:var(--card)}
.chat-messenger .sf-chat-msg{border-radius:20px;padding:9px 14px}
.chat-messenger .sf-chat-msg.bot{margin-left:34px;max-width:calc(86% - 34px);background:color-mix(in srgb,var(--text) 6%,var(--card));border:0;border-bottom-left-radius:6px}
.chat-messenger .sf-chat-msg.me{border-bottom-right-radius:6px}
.chat-messenger .sf-chat-mav{display:grid;place-items:center;position:absolute;left:-34px;bottom:0;width:26px;height:26px;border-radius:50%;overflow:hidden;background:var(--cc);color:var(--cc-ic);font-size:12px}
.chat-messenger .sf-chat-sugg{justify-content:center}

/* Gradient: colour-fade header with a soft curve, glowing button, colourful replies */
.chat-gradient .sf-chat{--cc-grad:linear-gradient(135deg,var(--cc),color-mix(in srgb,var(--cc) 50%,#ec4899))}
.chat-gradient .sf-chat-btn,.chat-gradient .sf-chat-form button,.chat-gradient .sf-chat-msg.me{background:var(--cc-grad)}
.chat-gradient .sf-chat-btn{animation:sfChatGlow 2.6s ease-in-out infinite}
.chat-gradient .sf-chat-head{background:var(--cc-grad);padding-bottom:24px;border-radius:0 0 50% 50% / 0 0 22px 22px;position:relative;z-index:1}
.chat-gradient .sf-chat-body{margin-top:-14px;padding-top:26px}
.chat-gradient .sf-chat-msg.bot{border:0;box-shadow:0 2px 10px rgba(0,0,0,.06)}

/* Dark: a dark window with the chat colour as the highlight */
.chat-dark .sf-chat-win,.chat-dark .sf-chat-teaser{--card:#161823;--text:#e8e9f3;--muted:#9aa0bd;--border:#2a2d40;--cc-ink:color-mix(in srgb,var(--cc) 65%,#fff);color-scheme:dark}
.chat-dark .sf-chat-head{background:#1d2030;color:#e8e9f3;border-bottom:3px solid var(--cc)}
.chat-dark .sf-chat-av{background:var(--cc);color:var(--cc-ic)}
.chat-dark .sf-chat-body,.chat-dark .sf-chat-sugg{background:#11131c}
.chat-dark .sf-chat-msg.bot{background:#1f2231}
.chat-dark .sf-chat-btn{box-shadow:0 10px 28px rgba(0,0,0,.4)}

/* Bold outline: thick lines and hard shadows */
.chat-outline .sf-chat-win{border:2px solid var(--text);box-shadow:6px 6px 0 var(--text)}
.chat-outline .sf-chat-btn{border:2px solid var(--text);box-shadow:4px 4px 0 var(--text)}
.chat-outline .sf-chat-btn:hover{transform:translate(-1px,-1px);box-shadow:5px 5px 0 var(--text)}
.chat-outline .sf-chat-head{border-bottom:2px solid var(--text)}
.chat-outline .sf-chat-msg{border:2px solid var(--text)}
.chat-outline .sf-chat-msg.me{box-shadow:3px 3px 0 var(--text)}
.chat-outline .sf-chat-chip,.chat-outline .sf-chat-form input,.chat-outline .sf-chat-qcard{border:2px solid var(--text)}
.chat-outline .sf-chat-form{border-top:2px solid var(--text)}
/* Message box shape set by the store owner wins over the design's own corners */
.chat-messenger .sf-chat.box-circle .sf-chat-win,.chat-messenger .sf-chat.box-square .sf-chat-win{border-radius:var(--chat-r)}
.chat-messenger .sf-chat.box-square .sf-chat-msg{border-radius:var(--chat-r)}

/* Tablets and small laptops: keep the window clear of the screen edges */
@media (max-width:900px){.sf-chat.win-lg{--win-w:400px;--win-h:620px}}
/* Phones: the chat opens as a full-width sheet; the button hides while it is open */
@media (max-width:560px){
  .sf-chat{right:14px;bottom:calc(14px + env(safe-area-inset-bottom))}
  .sf-chat.pos-left{left:14px}
  .sf-chat.btn-lg{--btn:60px}
  .sf-chat-win,.chat-side .sf-chat-win{position:fixed;left:8px;right:8px;top:auto;bottom:calc(8px + env(safe-area-inset-bottom));width:auto;height:calc(100vh - 16px);height:calc(100dvh - 16px - env(safe-area-inset-bottom));border-width:1px;border-radius:var(--chat-r)}
  .sf-chat.win-sm .sf-chat-win{height:min(520px,calc(100dvh - 16px))}
  .chat-side .sf-chat-win{inset:0;height:auto;border:0;border-radius:0;transform:translateY(100%)}
  .pos-left .sf-chat-win{left:8px}
  .sf-chat.open .sf-chat-btn{display:none}
  .sf-chat-msg{max-width:90%}
  .chat-card .sf-chat-hello b{font-size:21px}
}
/* Short screens (landscape phones): smaller header, more room for messages */
@media (max-height:520px){
  .sf-chat-head{padding-top:8px;padding-bottom:8px}
  .chat-card .sf-chat-hello p,.chat-card .sf-chat-hello .sf-chat-acts{display:none}
  .sf-chat-sugg{max-height:44px}
}
@keyframes sfChatIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
@keyframes sfChatDot{0%,80%,100%{transform:translateY(0);opacity:.45}40%{transform:translateY(-4px);opacity:1}}
@keyframes sfChatGlow{0%,100%{box-shadow:0 8px 24px color-mix(in srgb,var(--cc) 40%,transparent)}50%{box-shadow:0 8px 34px color-mix(in srgb,var(--cc) 75%,transparent),0 0 0 6px color-mix(in srgb,var(--cc) 14%,transparent)}}
@media (prefers-reduced-motion:reduce){.sf-chat *{animation:none!important;transition:none!important}}
