<style>
.pl-wrap{max-width:1080px;margin:0 auto;padding:clamp(12px,4vh,40px) 4px 40px;}
.pl-eyebrow{display:inline-flex;align-items:center;gap:7px;padding:5px 13px;border-radius:999px;margin-bottom:12px;font-size:11.5px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;
    background:color-mix(in srgb,var(--primary) 10%,transparent);color:var(--primary);border:1px solid color-mix(in srgb,var(--primary) 30%,transparent);}
.pl-eyebrow--bad{background:color-mix(in srgb,#ef4444 10%,transparent);color:#b91c1c;border-color:color-mix(in srgb,#ef4444 30%,transparent);}
.pl-title{margin:0;font-size:clamp(24px,3.2vw,32px);font-weight:800;letter-spacing:-.03em;color:var(--text);}
.pl-sub{margin:6px 0 22px;font-size:14px;color:var(--muted);max-width:680px;line-height:1.5;}
.pl-err{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:13px;font-weight:600;color:#b91c1c;
    border:1px solid color-mix(in srgb,#ef4444 38%,var(--border));background:color-mix(in srgb,#ef4444 8%,var(--card));}
.pl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;}
.pl-card{border:1px solid var(--border);border-radius:14px;background:var(--card);padding:18px;display:flex;flex-direction:column;gap:10px;}
.pl-card--rec{border-color:color-mix(in srgb,#16a34a 55%,var(--border));box-shadow:0 0 0 3px color-mix(in srgb,#16a34a 12%,transparent);}
.pl-card-name{margin:0;font-size:17px;font-weight:800;}
.pl-price{font-size:22px;font-weight:800;letter-spacing:-.02em;}
.pl-price small{font-size:12px;font-weight:600;color:var(--muted);}
.pl-strike{font-size:12px;color:var(--muted);text-decoration:line-through;margin-left:6px;}
.pl-chips{display:flex;flex-wrap:wrap;gap:5px;}
.pl-chip{font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px;border:1px solid var(--border);color:var(--muted);}
.pl-btn{margin-top:auto;display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 16px;border-radius:10px;border:none;
    background:var(--btn-bg);color:#fff;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;text-decoration:none;}
.pl-btn:hover{background:var(--btn-hover);color:#111827;}
.pl-btn--ghost{background:transparent;color:var(--text);border:1px solid var(--border);}
.pl-btn--danger{background:#dc2626;}
.pl-btn[disabled]{opacity:.45;cursor:not-allowed;}
.pl-box{border:1px solid var(--border);border-radius:14px;background:var(--card);padding:18px 20px;margin-bottom:16px;}
.pl-box h3{margin:0 0 6px;font-size:15px;font-weight:800;}
.pl-box p{margin:0 0 10px;font-size:13px;color:var(--muted);line-height:1.5;}
.pl-trial-offer{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px;border-color:color-mix(in srgb,#16a34a 45%,var(--border));background:color-mix(in srgb,#16a34a 7%,var(--card));}
.pl-trial-offer p,.pl-trial-offer form{margin:0;}
.pl-warn{border-color:color-mix(in srgb,#f59e0b 50%,var(--border));background:color-mix(in srgb,#f59e0b 7%,var(--card));}
.pl-loss{display:flex;gap:10px;align-items:flex-start;padding:10px 0;border-top:1px solid var(--border);font-size:13px;}
.pl-loss:first-of-type{border-top:none;}
.pl-loss i{color:#d97706;margin-top:2px;}
.pl-member{display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid var(--border);border-radius:10px;margin-bottom:6px;font-size:13px;cursor:pointer;}
.pl-member input{width:15px;height:15px;accent-color:var(--primary);}
.pl-member small{color:var(--muted);}
.pl-input{width:100%;max-width:260px;box-sizing:border-box;padding:10px 13px;border-radius:10px;border:1px solid var(--border);background:var(--card);color:var(--text);font-size:14px;font-family:inherit;}
.pl-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px;}


/* Choose-plan page - same card design as the setup wizard's package step */
.pl-wrap--choose{max-width:1200px;padding-top:0;padding-bottom:120px;}

/* Full-width app bar (cancels the 28px page padding so it runs edge to edge) */
.pl-appbar{margin:-28px -28px 0;border-bottom:1px solid var(--border);background:var(--card);}
.pl-appbar-inner{max-width:1200px;margin:0 auto;padding:12px 28px;display:flex;align-items:center;justify-content:space-between;gap:12px;}
.pl-top-biz{display:flex;align-items:center;gap:10px;min-width:0;}
.pl-top-avatar{width:30px;height:30px;flex:none;border-radius:8px;display:grid;place-items:center;font-weight:800;font-size:13px;color:#fff;background:var(--primary);}
.pl-top-text{display:flex;flex-direction:column;min-width:0;line-height:1.2;}
.pl-top-text strong{font-size:13.5px;font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.pl-top-text small{font-size:11.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.pl-signout{display:inline-flex;align-items:center;gap:7px;padding:7px 12px;border-radius:8px;border:0;background:transparent;
    color:var(--muted);font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;transition:background .15s ease,color .15s ease;}
.pl-signout:hover{background:color-mix(in srgb,var(--text) 6%,transparent);color:var(--text);}

/* Heading: centred, compact, sits right above the cards */
.pl-header{text-align:center;padding:clamp(28px,5vh,48px) 0 clamp(22px,3.5vh,32px);}
.pl-header-title{margin:14px 0 0;font-size:clamp(24px,2.8vw,32px);font-weight:800;letter-spacing:-.025em;line-height:1.15;color:var(--text);}
.pl-header-sub{margin:10px auto 0;max-width:560px;font-size:14.5px;line-height:1.55;color:var(--muted);}
.pl-status{display:inline-flex;align-items:center;gap:7px;padding:4px 11px 4px 9px;border-radius:999px;font-size:12px;font-weight:600;
    background:color-mix(in srgb,var(--primary) 10%,transparent);color:color-mix(in srgb,var(--primary) 80%,#000);}
.pl-status-dot{width:6px;height:6px;border-radius:50%;background:currentColor;}
.pl-status--bad{background:#fef2f2;color:#b91c1c;}
.pl-header-points{list-style:none;margin:16px 0 0;padding:0;display:flex;flex-wrap:wrap;justify-content:center;gap:6px 20px;}
.pl-header-points li{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;color:var(--muted);}
.pl-header-points i{font-size:12px;color:#16a34a;}

.pl-owner-only{max-width:560px;margin:0 auto;}

.pl-pkg-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;padding:3px;align-items:stretch;}
.pl-pkg-card{position:relative;display:flex;flex-direction:column;overflow:hidden;border-radius:20px;border:2px solid var(--border);background:var(--card);
    transition:border-color .18s ease,box-shadow .18s ease,transform .18s ease;}
.pl-pkg-card:hover{transform:translateY(-2px);border-color:color-mix(in srgb,var(--primary) 55%,var(--border));box-shadow:0 10px 28px -14px color-mix(in srgb,var(--primary) 45%,transparent);}
/* Each card spans two grid rows (header + body) shared with its neighbours, so headers line up */
@supports (grid-template-rows:subgrid){
    .pl-pkg-card{display:grid;grid-row:span 2;grid-template-rows:subgrid;row-gap:0;}
}

.pl-pkg-head{position:relative;overflow:hidden;padding:20px 22px 18px;color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.12);
    background:linear-gradient(160deg,color-mix(in srgb,var(--primary) 62%,#fff),var(--primary));}
.pl-pkg-head::after{content:"";position:absolute;right:-40px;bottom:-70px;width:150px;height:150px;border-radius:50%;background:rgba(255,255,255,.22);pointer-events:none;}
.pl-pkg-head-top{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;}
.pl-pkg-name{font-size:19px;font-weight:800;letter-spacing:-.01em;line-height:1.2;color:#fff;}
.pl-pkg-save{flex-shrink:0;padding:3px 9px;border-radius:999px;background:#fff;color:var(--primary);text-shadow:none;
    font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap;}
.pl-pkg-price-row{position:relative;z-index:1;display:flex;align-items:baseline;flex-wrap:wrap;gap:4px 6px;margin-top:14px;}
.pl-pkg-price{font-size:28px;font-weight:800;letter-spacing:-.02em;line-height:1;color:#fff;}
.pl-pkg-price-suffix{font-size:12.5px;font-weight:600;color:rgba(255,255,255,.88);}
.pl-pkg-price-strike{position:relative;z-index:1;display:block;margin-top:6px;font-size:12px;color:rgba(255,255,255,.8);text-decoration:line-through;}
.pl-pkg-users{position:relative;z-index:1;display:inline-flex;align-items:center;flex-wrap:wrap;gap:2px 6px;margin-top:12px;padding:4px 10px;
    border-radius:999px;background:rgba(255,255,255,.22);font-size:11.5px;font-weight:700;color:#fff;}
.pl-pkg-users i{font-size:10.5px;}
.pl-pkg-users-extra{flex-basis:100%;padding-left:17px;font-weight:500;color:rgba(255,255,255,.8);}

.pl-pkg-body{display:flex;flex-direction:column;flex:1;padding:18px 22px 20px;gap:12px;}
.pl-pkg-desc{font-size:12.5px;color:var(--muted);line-height:1.5;margin:0;}
.pl-pkg-card .pl-pkg-desc{display:-webkit-box;-webkit-line-clamp:3;line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}
.pl-pkg-mod-title{font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);}
.pl-pkg-mods{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:9px;}
.pl-pkg-mods li{display:flex;align-items:center;gap:10px;font-size:13px;color:var(--text);line-height:1.3;}
.pl-pkg-mods li::before{content:"\2713";flex-shrink:0;width:18px;height:18px;border-radius:50%;display:grid;place-items:center;box-sizing:border-box;
    background:#fff;color:var(--primary);font-size:10px;font-weight:800;border:1.5px solid color-mix(in srgb,var(--primary) 55%,transparent);}
.pl-pkg-more{align-self:flex-start;padding:0 0 1px;background:none;border:0;border-bottom:2px solid var(--primary);border-radius:0;
    font-family:inherit;font-size:12px;font-weight:700;color:var(--text);cursor:pointer;}
.pl-pkg-more:hover{color:var(--primary);}

.pl-pkg-actions{margin-top:auto;padding-top:6px;display:flex;gap:8px;align-items:stretch;}
.pl-pkg-select{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 16px;border-radius:999px;white-space:nowrap;
    background:var(--card);color:var(--text);border:1.5px solid color-mix(in srgb,var(--primary) 55%,var(--border));text-decoration:none;
    font-size:13px;font-weight:700;transition:background .18s ease,color .18s ease,border-color .18s ease;}
.pl-pkg-select i{color:var(--primary);font-size:12px;}
.pl-pkg-select:hover{background:var(--primary);border-color:var(--primary);color:#fff;}
.pl-pkg-select:hover i{color:#fff;}
.pl-pkg-details-btn{flex-shrink:0;padding:10px 16px;border-radius:999px;border:1.5px solid var(--border);background:var(--card);white-space:nowrap;
    color:var(--text);font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;transition:border-color .18s ease;}
.pl-pkg-details-btn:hover{border-color:var(--text);}
.pl-pkg-foot-note{margin:14px 0 0;font-size:12px;color:var(--muted);text-align:center;}

/* Package details popup */
.pl-modal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;}
.pl-modal[hidden]{display:none;}
.pl-modal__backdrop{position:absolute;inset:0;background:rgba(0,0,0,.55);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);}
.pl-modal__box{position:relative;z-index:1;width:100%;max-width:560px;max-height:calc(100vh - 40px);display:flex;flex-direction:column;overflow:hidden;
    border-radius:20px;background:var(--card);box-shadow:0 28px 72px -16px rgba(0,0,0,.5);animation:plModalIn .3s cubic-bezier(.32,1.25,.4,1);}
.pl-modal__box:focus{outline:none;}
@keyframes plModalIn{from{opacity:0;transform:translateY(12px) scale(.96);}to{opacity:1;transform:none;}}
.pl-modal .pl-pkg-head{padding:26px 26px 22px;flex-shrink:0;}
.pl-modal .pl-pkg-head-top{padding-right:44px;align-items:center;}
.pl-modal .pl-pkg-name{font-size:22px;}
.pl-modal__close{position:absolute;top:24px;right:22px;z-index:3;width:30px;height:30px;padding:0;margin:0;border-radius:50%;border:0;
    display:grid;place-items:center;background:rgba(0,0,0,.16);color:#fff;cursor:pointer;font-size:13px;line-height:1;
    box-shadow:none;outline:none;transition:background .15s ease;}
.pl-modal__close:hover{background:rgba(0,0,0,.28);color:#fff;}
.pl-modal__close:focus{outline:none;box-shadow:none;}
.pl-modal__close:focus-visible{box-shadow:0 0 0 3px rgba(255,255,255,.6);}
.pl-modal__body{overflow-y:auto;padding:20px 26px 22px;flex:1;min-height:0;display:flex;flex-direction:column;gap:14px;}
.pl-modal .pl-pkg-mods{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;}
.pl-modal__footer{display:flex;justify-content:flex-end;gap:10px;padding:14px 22px;border-top:1px solid var(--border);}
.pl-modal__primary{display:inline-flex;align-items:center;gap:8px;padding:10px 20px;border-radius:999px;background:var(--primary);color:#fff;
    font-size:13px;font-weight:700;text-decoration:none;}
.pl-modal__primary:hover{background:color-mix(in srgb,var(--primary) 88%,#000);color:#fff;}

/* Confirm-plan page: centred checkout sheet */
.pl-wrap--review{max-width:600px;padding-top:0;padding-bottom:120px;}
.pl-back{display:inline-flex;align-items:center;gap:7px;margin-top:22px;padding:6px 10px 6px 8px;border-radius:8px;
    font-size:13px;font-weight:600;color:var(--muted);text-decoration:none;transition:background .15s ease,color .15s ease;}
.pl-back:hover{background:color-mix(in srgb,var(--text) 6%,transparent);color:var(--text);}
.pl-header--review{padding:10px 0 22px;}
.pl-header--review .pl-header-title{margin-top:0;}
.pl-checkout{border:1px solid var(--border);border-radius:20px;background:var(--card);overflow:hidden;
    box-shadow:0 18px 44px -24px rgba(0,0,0,.22);}
.pl-checkout-head{padding:22px 24px 20px;}
.pl-checkout-body{padding:20px 24px;display:flex;flex-direction:column;gap:16px;}
.pl-rows{border:1px solid var(--border);border-radius:14px;overflow:hidden;}
.pl-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 14px;font-size:13.5px;}
.pl-row + .pl-row{border-top:1px solid var(--border);}
.pl-row span{color:var(--muted);}
.pl-row strong{font-weight:600;color:var(--text);text-align:right;}
.pl-row-strike{text-decoration:line-through;color:var(--muted) !important;font-weight:500 !important;}
.pl-row--total{background:color-mix(in srgb,var(--primary) 6%,transparent);}
.pl-row--total span{color:var(--text);font-weight:700;}
.pl-row--total strong{font-size:16px;font-weight:800;}
.pl-modlist summary{display:inline-flex;align-items:center;gap:7px;cursor:pointer;list-style:none;font-size:13px;font-weight:700;color:var(--primary);}
.pl-modlist summary::-webkit-details-marker{display:none;}
.pl-modlist summary i{font-size:10px;transition:transform .2s ease;}
.pl-modlist[open] summary i{transform:rotate(180deg);}
.pl-modlist .pl-pkg-mods{margin-top:12px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px 16px;}
.pl-note{border:1px solid var(--border);border-radius:14px;padding:14px 16px;}
.pl-note p{margin:6px 0 10px;font-size:13px;line-height:1.5;color:var(--muted);}
.pl-note-title{display:flex;align-items:center;gap:8px;font-size:13.5px;font-weight:700;color:var(--text);}
.pl-note--warn{border-color:color-mix(in srgb,#f59e0b 45%,var(--border));background:color-mix(in srgb,#f59e0b 6%,var(--card));}
.pl-note--warn .pl-note-title i{color:#d97706;}
.pl-note .pl-loss span{color:var(--muted);}
.pl-keep-hint{margin:8px 0 0 !important;font-weight:600;}
.pl-recs{display:flex;flex-direction:column;gap:8px;margin-top:10px;}
.pl-rec{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 14px;border:1px solid var(--border);border-radius:12px;
    text-decoration:none;color:var(--text);transition:border-color .15s ease,background .15s ease;}
.pl-rec:hover{border-color:#16a34a;background:color-mix(in srgb,#16a34a 5%,transparent);color:var(--text);}
.pl-rec-main{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px;min-width:0;}
.pl-rec-main strong{font-size:13.5px;}
.pl-rec-main small{flex-basis:100%;font-size:12px;color:var(--muted);}
.pl-rec-tag{font-size:10px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;padding:2px 7px;border-radius:999px;background:#dcfce7;color:#15803d;}
.pl-rec-price{display:inline-flex;align-items:center;gap:8px;white-space:nowrap;font-weight:800;font-size:14px;}
.pl-rec-price small{font-weight:600;color:var(--muted);font-size:11.5px;}
.pl-rec-price i{font-size:11px;color:var(--muted);}
.pl-checkout-foot{display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:14px 24px;border-top:1px solid var(--border);
    background:color-mix(in srgb,var(--text) 2%,var(--card));}
.pl-secure{margin-right:auto;display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--muted);}
.pl-secure i{color:#16a34a;}
.pl-checkout-foot .pl-pkg-details-btn{text-decoration:none;display:inline-flex;align-items:center;}
.pl-modal__primary{border:0;cursor:pointer;font-family:inherit;white-space:nowrap;}
.pl-modal__primary[disabled]{opacity:.45;cursor:not-allowed;}
.pl-primary--danger{background:#dc2626;}
.pl-primary--danger:hover{background:#b91c1c;}
.pl-spin{display:none;width:13px;height:13px;border-radius:50%;border:2px solid rgba(255,255,255,.45);border-top-color:#fff;animation:plSpin .7s linear infinite;}
.pl-modal__primary.is-busy .pl-spin{display:inline-block;}
.pl-modal__primary.is-busy i{display:none;}
@keyframes plSpin{to{transform:rotate(360deg);}}

@media (max-width:560px){
    .pl-top-text small{display:none;}
    .pl-modlist .pl-pkg-mods{grid-template-columns:1fr;}
    .pl-checkout-foot{flex-wrap:wrap;}
    .pl-secure{flex-basis:100%;justify-content:center;margin:0 0 4px;}
    .pl-modal .pl-pkg-mods{grid-template-columns:1fr;}
}
@media (prefers-reduced-motion:reduce){
    .pl-pkg-card,.pl-pkg-select{transition:none;}
    .pl-pkg-card:hover{transform:none;}
    .pl-modal__box{animation:none;}
}
</style>
