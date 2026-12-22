@extends('theme::layouts.app', ['title' => 'Developer Tools', 'heading' => 'Developer Tools'])

@section('content')
<style>
.dev-lead{margin:0 0 20px;font-size:14px;line-height:1.55;color:var(--muted);}

.dev-section{border:1px solid var(--border);border-radius:14px;background:var(--card);margin-bottom:20px;overflow:hidden;}
.dev-section__head{padding:16px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;border-bottom:1px solid var(--border);}
.dev-section__titles{flex:1;min-width:200px;}
.dev-section__title{margin:0 0 3px;font-size:15px;font-weight:800;color:var(--text);letter-spacing:-.02em;}
.dev-section__desc{margin:0;font-size:12.5px;color:var(--muted);line-height:1.4;}
.dev-section__body{padding:18px 20px;}

.dev-new-btn{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border-radius:10px;background:var(--primary);color:#fff;font-size:13px;font-weight:800;border:none;cursor:pointer;text-decoration:none;transition:background .15s;white-space:nowrap;}
.dev-new-btn:hover{background:color-mix(in srgb,var(--primary) 85%,#000);color:#fff;}

.dev-grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));}
.dev-card{border:1px solid var(--border);border-radius:12px;background:var(--bg);padding:16px;display:flex;flex-direction:column;gap:10px;}
.dev-card-hdr{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;}
.dev-card-title{font-size:14px;font-weight:800;color:var(--text);margin:0 0 3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.dev-card-sub{font-size:11.5px;color:var(--muted);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;word-break:break-all;}
.dev-card-meta{display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:11px;color:var(--muted);}
.dev-status{display:inline-flex;align-items:center;gap:5px;font-size:10.5px;font-weight:700;padding:2px 9px;border-radius:20px;flex-shrink:0;}
.dev-status--on{background:#d1fae5;color:#065f46;}
.dev-status--off{background:color-mix(in srgb,var(--text) 8%,var(--card));color:var(--muted);}
.dev-events{display:flex;flex-wrap:wrap;gap:5px;}
.dev-event-chip{font-size:10.5px;font-weight:650;padding:2px 8px;border-radius:20px;background:color-mix(in srgb,var(--primary) 12%,var(--card));color:var(--primary);border:1px solid color-mix(in srgb,var(--primary) 30%,var(--border));}
.dev-card-actions{display:flex;gap:6px;margin-top:auto;padding-top:4px;flex-wrap:wrap;}
.dev-action{flex:1;padding:6px 8px;border-radius:6px;border:1px solid var(--border);background:transparent;color:var(--muted);font-size:11.5px;font-weight:700;cursor:pointer;text-align:center;transition:all .15s;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:5px;min-width:0;}
.dev-action:hover{background:var(--border);color:var(--text);}
.dev-action--del{color:#ef4444;}
.dev-action--del:hover{background:rgba(239,68,68,.1);border-color:rgba(239,68,68,.4);}
.dev-toggle{position:relative;width:34px;height:19px;flex-shrink:0;border-radius:20px;border:none;background:var(--border);cursor:pointer;transition:background .15s;}
.dev-toggle::after{content:'';position:absolute;top:2px;left:2px;width:15px;height:15px;border-radius:50%;background:#fff;transition:transform .15s;}
.dev-toggle.on{background:#16a34a;}
.dev-toggle.on::after{transform:translateX(15px);}

.dev-secret-row{display:flex;align-items:center;gap:6px;}
.dev-secret-row input{flex:1;min-width:0;border:1px solid var(--border);border-radius:6px;padding:6px 8px;background:var(--card);color:var(--text);font-size:11.5px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;}
.dev-icon-btn{border:1px solid var(--border);background:transparent;color:var(--muted);border-radius:6px;padding:6px 9px;cursor:pointer;flex-shrink:0;}
.dev-icon-btn:hover{background:var(--border);color:var(--text);}

.dev-empty{text-align:center;padding:36px 24px;border:1.5px dashed var(--border);border-radius:12px;}
.dev-empty i{font-size:26px;color:var(--muted);margin-bottom:10px;display:block;}
.dev-empty p{margin:0;font-size:13px;color:var(--muted);}

.dev-alert{margin:0 0 16px;padding:10px 14px;border-radius:10px;font-size:13px;line-height:1.5;border:1px solid;}
.dev-alert--ok{border-color:color-mix(in srgb,#22c55e 45%,var(--border));background:color-mix(in srgb,#22c55e 10%,transparent);color:color-mix(in srgb,#16a34a 80%,var(--text));}
.dev-alert--err{border-color:color-mix(in srgb,#f87171 45%,var(--border));background:color-mix(in srgb,#f87171 10%,transparent);color:color-mix(in srgb,#dc2626 80%,var(--text));}
.dev-alert--token{border-color:color-mix(in srgb,#f59e0b 45%,var(--border));background:color-mix(in srgb,#f59e0b 10%,transparent);color:color-mix(in srgb,#b45309 85%,var(--text));}

/* Modal */
.dev-modal-backdrop{position:fixed;inset:0;z-index:1050;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.55);backdrop-filter:blur(3px);opacity:0;visibility:hidden;transition:all .2s;padding:16px;}
.dev-modal-backdrop.open{opacity:1;visibility:visible;}
.dev-modal-panel{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:24px;width:min(100%,480px);box-shadow:0 24px 60px rgba(0,0,0,.3);transform:scale(.95);transition:transform .2s;max-height:90vh;overflow-y:auto;}
.dev-modal-backdrop.open .dev-modal-panel{transform:scale(1);}
.dev-modal-title{font-size:17px;font-weight:800;letter-spacing:-.02em;margin:0 0 18px;}
.dev-field{display:flex;flex-direction:column;gap:5px;margin-bottom:14px;}
.dev-field label{font-size:11px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.04em;}
.dev-field input{border:1px solid var(--border);border-radius:8px;padding:9px 10px;background:var(--bg);color:var(--text);outline:none;font-size:13px;font-family:inherit;}
.dev-field input:focus{border-color:var(--primary);}
.dev-field-hint{margin:0;font-size:11px;color:var(--muted);}
.dev-checklist{display:flex;flex-direction:column;gap:8px;max-height:340px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:10px;}
.dev-checklist label{display:flex;align-items:center;gap:8px;font-size:12.5px;color:var(--text);font-weight:500;cursor:pointer;}
.dev-ev-search{width:100%;margin-bottom:8px;}
.dev-ev-group{display:flex;flex-direction:column;gap:6px;padding-bottom:8px;border-bottom:1px solid var(--border);}
.dev-ev-group:last-child{border-bottom:0;padding-bottom:0;}
.dev-ev-group-hdr{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);}
.dev-ev-group-hdr i{color:var(--primary);width:14px;text-align:center;}
.dev-ev-group-hdr .dev-ev-count{font-weight:600;text-transform:none;letter-spacing:0;}
.dev-ev-group-hdr button{margin-left:auto;background:none;border:0;color:var(--primary);font-size:11.5px;font-weight:600;cursor:pointer;padding:0;}
.dev-ev-items{display:grid;grid-template-columns:1fr 1fr;gap:6px 12px;}
.dev-ev-empty{font-size:12.5px;color:var(--muted);padding:6px 0;display:none;}
.dev-deliv{border-top:1px solid var(--border);padding-top:8px;font-size:12.5px;}
.dev-deliv > summary{cursor:pointer;font-weight:600;color:var(--text);list-style:none;display:flex;align-items:center;gap:6px;}
.dev-deliv > summary::-webkit-details-marker{display:none;}
.dev-deliv-n{font-size:11px;font-weight:600;color:var(--muted);}
.dev-deliv-empty{margin:8px 0 0;color:var(--muted);}
.dev-deliv-list{display:flex;flex-direction:column;margin-top:8px;max-height:320px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;}
.dev-deliv-row{border-bottom:1px solid var(--border);}
.dev-deliv-row:last-child{border-bottom:0;}
.dev-deliv-row > summary{display:flex;align-items:center;gap:8px;padding:7px 10px;cursor:pointer;list-style:none;}
.dev-deliv-row > summary::-webkit-details-marker{display:none;}
.dev-deliv-row > summary:hover{background:color-mix(in srgb,var(--primary) 6%,transparent);}
.dev-deliv-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0;background:#94a3b8;}
.dev-deliv-dot--success{background:#16a34a;}
.dev-deliv-dot--failed{background:#dc2626;}
.dev-deliv-dot--pending{background:#f59e0b;}
.dev-deliv-ev{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.dev-deliv-code{font-family:ui-monospace,monospace;font-size:11.5px;color:var(--muted);}
.dev-deliv-time{font-size:11.5px;color:var(--muted);white-space:nowrap;}
.dev-deliv-body{padding:4px 10px 10px;display:flex;flex-direction:column;gap:4px;}
.dev-deliv-body label{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);margin-top:4px;}
.dev-deliv-body pre{margin:0;max-height:200px;overflow:auto;padding:8px;border-radius:6px;background:color-mix(in srgb,var(--text) 5%,transparent);font-size:11.5px;white-space:pre-wrap;word-break:break-word;}
.dev-deliv-err{margin:0;color:#dc2626;font-weight:600;}
.dev-deliv-meta{margin:0;color:var(--muted);font-size:11.5px;}
.dev-event-chip--paused{background:var(--card);color:var(--muted);border-style:dashed;}
.dev-modal-actions{display:flex;gap:8px;margin-top:16px;justify-content:flex-end;}
.dev-modal-btn{padding:9px 18px;border-radius:8px;font-size:13px;font-weight:700;border:1px solid var(--border);background:transparent;color:var(--text);cursor:pointer;transition:all .15s;}
.dev-modal-btn:hover{background:var(--border);}
.dev-modal-btn--primary{background:var(--primary);border-color:var(--primary);color:#fff;}
.dev-modal-btn--primary:hover{background:color-mix(in srgb,var(--primary) 85%,#000);}
.dev-how-root .dev-seg{display: inline-flex; align-self: flex-start; gap: 2px; padding: 3px; border-radius: 9px; background: var(--card); box-shadow: inset 0 0 0 1px var(--border);}
.dev-how-root .dev-seg button{border: 0; background: transparent; font: inherit; font-size: 12.5px; padding: 4px 14px; border-radius: 6px; color: var(--muted); cursor: pointer;}
.dev-how-root .dev-seg button:hover:not(.active){color: var(--text);}
.dev-how-root .dev-seg button.active{background: var(--primary); color: #fff; font-weight: 600;}
.dev-how-root .dev-how-nav{position: sticky; top: -1px; z-index: 2; display: flex; justify-content: center; padding: 10px 0; margin: -6px 0 -6px; background: var(--card); border-bottom: 1px solid var(--border);}
.dev-how-root .dev-how-seg{display: inline-flex; flex-wrap: wrap; justify-content: center; gap: 1px; padding: 2px; border-radius: 8px; background: rgba(118, 118, 128, 0.12);}
.dev-how-root .dev-how-nav button{padding: 4px 14px; border: 0; border-radius: 6px; background: transparent; font: inherit; font-size: 12px; font-weight: 500; line-height: 1.4; color: var(--text); cursor: pointer; white-space: nowrap; transition: background-color .15s ease, box-shadow .15s ease;}
.dev-how-root .dev-how-nav button:hover:not(.active){background: rgba(118, 118, 128, 0.1);}
.dev-how-root .dev-how-nav button.active{background: var(--card); box-shadow: 0 1px 2px rgba(0, 0, 0, 0.12), 0 0 0 0.5px rgba(0, 0, 0, 0.06);}
.dev-how-root .dev-how-nav button:focus-visible{outline: 2px solid var(--primary); outline-offset: 1px;}
.dev-how-root .dev-how-page{display: none; flex-direction: column; gap: 20px;}
.dev-how-root .dev-how-page.is-on{display: flex;}
.dev-how-root .dev-how-pager{display: flex; justify-content: space-between; gap: 10px; padding-top: 4px;}
.dev-how-root .dev-how-pager button{display: inline-flex; align-items: center; gap: 8px;}
.dev-how-root .dev-how-step{display: flex; align-items: flex-start; gap: 12px; padding: 12px 16px;}
.dev-how-root .dev-how-step + .dev-how-step{border-top: 1px solid var(--border);}
.dev-how-root .dev-how-step b{display: block; font-size: 13px; font-weight: 600; color: var(--text);}
.dev-how-root .dev-how-step small{display: block; margin-top: 2px; font-size: 12px; color: var(--muted);}
.dev-how-root .dev-how-num{flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 11.5px; font-weight: 700; color: var(--primary); background: color-mix(in srgb, var(--primary) 12%, transparent);}
.dev-how-root .dev-code{margin: 0; padding: 12px 14px; border-radius: 10px; background: color-mix(in srgb,var(--text) 5%,transparent); box-shadow: 0 0 0 1px var(--border); font: 12px/1.55 ui-monospace, Consolas, monospace; color: var(--text); white-space: pre; overflow-x: auto; user-select: text;}
.dev-how-root .dev-seg--sm button{font-size: 12px; padding: 3px 12px;}
.dev-how-root .dev-how-text{padding: 14px 16px; font-size: 13px; line-height: 1.6; color: var(--text);}
.dev-how-root .dev-how-text p{margin: 0 0 10px;}
.dev-how-root .dev-how-text p:last-child{margin-bottom: 0;}
.dev-how-root .dev-how-sub{margin: -4px 0 0 2px; font-size: 12px; color: var(--muted);}
.dev-how-root .dev-how-ol{margin: 0; padding-left: 20px;}
.dev-how-root .dev-how-ol li{margin: 4px 0;}
.dev-how-root .dev-ic{padding: 1px 5px; border-radius: 4px; background: color-mix(in srgb,var(--text) 5%,transparent); font: 12px ui-monospace, Consolas, monospace; user-select: text;}
.dev-how-root .dev-flow{display: flex; align-items: center; justify-content: center; gap: 10px; margin-top: 14px; padding: 16px; border-radius: 10px; background: color-mix(in srgb,var(--text) 5%,transparent);}
.dev-how-root .dev-flow-box{display: flex; flex-direction: column; align-items: center; gap: 2px; min-width: 170px; padding: 12px 14px; border-radius: 10px; background: var(--card); box-shadow: 0 0 0 1px var(--border); text-align: center;}
.dev-how-root .dev-flow-box i{font-size: 18px; color: var(--primary); margin-bottom: 4px;}
.dev-how-root .dev-flow-box b{font-size: 13px;}
.dev-how-root .dev-flow-box small{font-size: 11.5px; color: var(--muted);}
.dev-how-root .dev-flow-arrow{display: flex; flex-direction: column; align-items: center; font-size: 11px; color: var(--muted);}
.dev-how-root .dev-flow-arrow{padding: 0 6px; line-height: 1.3;}
.dev-how-root .dev-flow-arrow i{font-size: 20px; color: var(--primary);}
.dev-how-root .dev-flow-arrow i.is-back{margin-top: 6px; color: #12b76a;}
.dev-how-root .dev-code-wrap{display: flex; flex-direction: column; border-radius: 10px; box-shadow: 0 0 0 1px var(--border); overflow: hidden;}
.dev-how-root .dev-code-wrap .dev-code{border-radius: 0; box-shadow: none; max-height: 420px; overflow: auto;}
.dev-how-root .dev-code-hd{display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 6px 8px 6px 14px; font-size: 11.5px; color: var(--muted); background: var(--card); border-bottom: 1px solid var(--border);}
.dev-how-root .dev-code-copy{border: 0; background: transparent; font: inherit; font-size: 11.5px; padding: 3px 8px; border-radius: 6px; color: var(--primary); cursor: pointer;}
.dev-how-root .dev-code-copy:hover{background: color-mix(in srgb,var(--text) 5%,transparent);}
.dev-how-root .dev-code-tabs{display: flex; flex-direction: column; gap: 10px;}
.dev-how-root .dev-how-events{display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 12px;}
.dev-how-root .dev-how-evgroup{border-radius: 12px; box-shadow: 0 0 0 1px var(--border); background: var(--card); overflow: hidden;}
.dev-how-root .dev-how-evgroup-hd{display: flex; align-items: center; gap: 8px; padding: 9px 14px; font-size: 12.5px; font-weight: 600; border-bottom: 1px solid var(--border);}
.dev-how-root .dev-how-evgroup-hd i{color: var(--primary); width: 16px; text-align: center;}
.dev-how-root .dev-how-ev{display: flex; flex-direction: column; gap: 1px; padding: 7px 14px; font-size: 12px;}
.dev-how-root .dev-how-ev + .dev-how-ev{border-top: 1px solid var(--border);}
.dev-how-root .dev-how-ev code{font: 11.5px ui-monospace, Consolas, monospace; color: var(--primary); user-select: text;}
.dev-how-root .dev-copy-mini{display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; margin: 0 2px 0 4px; padding: 0; border: 1px solid var(--border); border-radius: 6px; background: var(--card); color: var(--primary); font-size: 11px; cursor: pointer; vertical-align: middle; opacity: 1; transition: opacity .12s, background .12s, color .12s;}
.dev-how-root .dev-copy-mini:hover{opacity: 1; background: color-mix(in srgb,var(--primary) 8%,transparent); color: var(--primary);}
.dev-how-root .dev-how-ev{position: relative; padding-right: 36px;}
.dev-how-root .dev-how-ev .dev-copy-mini{position: absolute; top: 6px; right: 8px; margin: 0;}
.dev-how-root .dev-how-copyrows .mac-row-label .dev-copy-mini{margin-left: 6px;}
.dev-how-root .dev-how-ev span{color: var(--muted);}
.dev-how-root .dev-flow{flex-wrap: wrap;}
.dev-how-root .dev-flow-box{min-width: 0; flex: 0 1 200px;}
.dev-how-root .dev-flow-box small{overflow-wrap: anywhere;}
.dev-how-root .dev-flow-arrow{flex-shrink: 0; white-space: nowrap;}
.dev-how-root .dev-how-events{grid-template-columns: repeat(auto-fill, minmax(min(380px, 100%), 1fr));}
.dev-how-root .dev-how-evgroup-hd span{min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;}
.dev-how-root .dev-how-evgroup-hd i{flex-shrink: 0;}
.dev-how-root .dev-code-hd span{min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;}
.dev-how-root .dev-code-copy{flex-shrink: 0; min-width: 72px; white-space: nowrap;}
.dev-how-root .dev-code-tabs .dev-seg{flex-wrap: wrap;}
.dev-how-root .dev-code-tabs .dev-seg button{white-space: nowrap;}
/* Webhooks: tabs (Your webhooks / How it works) */
.dev-wh-tabs{display:flex;gap:2px;margin:12px 20px 0;padding:3px;border-radius:9px;background:color-mix(in srgb,var(--text) 6%,var(--card));width:max-content;max-width:calc(100% - 40px);}
.dev-wh-tabs button{border:0;background:transparent;color:var(--muted);font-size:12.5px;font-weight:700;padding:6px 14px;border-radius:7px;cursor:pointer;}
.dev-wh-tabs button:hover:not(.active){color:var(--text);}
.dev-wh-tabs button.active{background:var(--card);color:var(--text);box-shadow:0 1px 3px rgba(0,0,0,.12);}
/* Delivery detail */
.dev-deliv-lbl{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:4px;}
.dev-deliv-lbl label{margin-top:0 !important;}
.dev-deliv-copy{border:1px solid var(--border);background:transparent;color:var(--muted);border-radius:5px;padding:2px 7px;font-size:10.5px;font-weight:700;cursor:pointer;}
.dev-deliv-copy:hover{background:var(--border);color:var(--text);}
.dev-deliv-actions{display:flex;justify-content:flex-end;margin-top:6px;}
.dev-deliv-actions .dev-action{flex:0 0 auto;padding:6px 12px;}
/* How it works: web versions of the desktop building blocks */
.dev-how-root{display:flex;flex-direction:column;gap:16px;}
.dev-how-root .dev-how-page{flex-direction:column;gap:16px;}
.dev-how-root .mac-section{display:flex;flex-direction:column;gap:8px;}
.dev-how-root .mac-section-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);padding:0 2px;}
.dev-how-root .mac-group{border:1px solid var(--border);border-radius:10px;background:var(--card);overflow:hidden;}
.dev-how-root .mac-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 14px;font-size:13px;color:var(--text);}
.dev-how-root .mac-row + .mac-row{border-top:1px solid var(--border);}
.dev-how-root .mac-row-label{display:flex;flex-direction:column;gap:2px;font-weight:600;color:var(--text);min-width:0;}
.dev-how-root .mac-row-label small{font-weight:400;font-size:12px;color:var(--muted);}
.dev-how-root .dev-how-copyrows .mac-row-label{flex-direction:row;flex-wrap:wrap;align-items:center;column-gap:4px;}
.dev-how-root .dev-how-copyrows .mac-row-label small{flex-basis:100%;}
.dev-how-root .dev-group{display:flex;flex-direction:column;}
.dev-how-root .cwa-note{display:flex;gap:10px;align-items:flex-start;padding:10px 14px;border-radius:10px;font-size:12.5px;line-height:1.5;color:var(--text);border:1px solid color-mix(in srgb,var(--primary) 30%,var(--border));background:color-mix(in srgb,var(--primary) 8%,transparent);}
.dev-how-root .cwa-note > i{color:var(--primary);margin-top:2px;}
.dev-how-root .cwa-note--warn{border-color:color-mix(in srgb,#f59e0b 45%,var(--border));background:color-mix(in srgb,#f59e0b 10%,transparent);}
.dev-how-root .cwa-note--warn > i{color:#d97706;}
.dev-how-root .dev-how-pager .dev-modal-btn{display:inline-flex;align-items:center;gap:6px;}
@media (prefers-reduced-motion: reduce){.dev-how-root *{transition:none !important;animation:none !important;}}
</style>

<p class="dev-lead">
    Manage API keys and webhooks so third-party tools can read and write data for <strong style="color:var(--text);">{{ $business->name }}</strong>. Keys and webhooks are used by the Electron desktop app and any external integrations you build.
</p>

@if(session('status'))
    <div class="dev-alert dev-alert--ok"><i class="fa fa-circle-check"></i> {{ session('status') }}</div>
@endif
@if($errors->any())
    <div class="dev-alert dev-alert--err"><i class="fa fa-triangle-exclamation"></i> {{ $errors->first() }}</div>
@endif
@if($newToken)
    <div class="dev-alert dev-alert--token">
        <strong><i class="fa fa-key"></i> Copy your new API key now</strong> - for security, it will not be shown again.
        <div class="dev-secret-row" style="margin-top:8px;">
            <input type="text" readonly value="{{ $newToken }}" id="dev-new-token-input" onclick="this.select();">
            <button type="button" class="dev-icon-btn" onclick="devCopy('dev-new-token-input')" title="Copy"><i class="fa fa-copy"></i></button>
        </div>
    </div>
@endif

{{-- ── API Keys ─────────────────────────────────────────────────────── --}}
<div class="dev-section">
    <div class="dev-section__head">
        <div class="dev-section__titles">
            <h2 class="dev-section__title">API Keys</h2>
            <p class="dev-section__desc">Tokens third-party apps use to authenticate against the API.</p>
        </div>
        <button type="button" class="dev-new-btn" onclick="devOpenModal('devNewKeyModal')">
            <i class="fa fa-plus"></i> New API Key
        </button>
    </div>
    <div class="dev-section__body">
        @if($keys->isEmpty())
            <div class="dev-empty">
                <i class="fa fa-key"></i>
                <p>No API keys yet. Create one to let an external app authenticate as this business.</p>
            </div>
        @else
            <div class="dev-grid">
                @foreach($keys as $key)
                    <div class="dev-card" id="dev-key-card-{{ $key->id }}">
                        <div class="dev-card-hdr">
                            <div style="min-width:0;flex:1;">
                                <p class="dev-card-title" title="{{ $key->name }}">{{ $key->name }}</p>
                                <p class="dev-card-sub">{{ $key->token_prefix }}</p>
                            </div>
                            <button type="button" class="dev-toggle {{ $key->is_active ? 'on' : '' }}" id="dev-key-toggle-{{ $key->id }}" onclick="devToggleKey({{ $key->id }})" title="{{ $key->is_active ? 'Active - click to turn off' : 'Off - click to turn on' }}"></button>
                        </div>
                        <div class="dev-card-meta">
                            <span class="dev-status {{ $key->is_active ? 'dev-status--on' : 'dev-status--off' }}" id="dev-key-status-{{ $key->id }}">{{ $key->is_active ? 'Active' : 'Inactive' }}</span>
                            @if($key->expires_at)
                                <span><i class="fa fa-hourglass-half"></i> Expires {{ $key->expires_at->toFormattedDateString() }}</span>
                            @endif
                            <span><i class="fa fa-clock-rotate-left"></i> {{ $key->last_used_at ? 'Used '.$key->last_used_at->diffForHumans() : 'Never used' }}</span>
                        </div>
                        <div class="dev-card-actions">
                            <form action="{{ route('developers.keys.destroy', $key->id) }}" method="POST" onsubmit="return confirm('Delete this API key? Any integration using it will stop working.')" style="flex:1;display:contents;">
                                @csrf @method('DELETE')
                                <button type="submit" class="dev-action dev-action--del">
                                    <i class="fa fa-trash"></i> Delete
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

{{-- ── Webhooks ─────────────────────────────────────────────────────── --}}
<div class="dev-section">
    <div class="dev-section__head">
        <div class="dev-section__titles">
            <h2 class="dev-section__title">Webhooks</h2>
            <p class="dev-section__desc">Get an HTTP POST whenever something happens in your business.</p>
        </div>
        <button type="button" class="dev-new-btn" onclick="devOpenModal('devNewWebhookModal'); devWhTab('hooks')">
            <i class="fa fa-plus"></i> New Webhook
        </button>
    </div>
    <div class="dev-wh-tabs" role="tablist">
        <button type="button" class="active" data-wh-tab="hooks" onclick="devWhTab('hooks')">Your webhooks</button>
        <button type="button" data-wh-tab="how" onclick="devWhTab('how')">How it works</button>
    </div>
    <div class="dev-section__body dev-how-root" data-wh-pane="how" style="display:none">
        @include('developers::partials.how-it-works')
    </div>
    <div class="dev-section__body" data-wh-pane="hooks">
        @if($webhooks->isEmpty())
            <div class="dev-empty">
                <i class="fa fa-tower-broadcast"></i>
                <p>No webhooks yet. Add one to notify an external URL when business events occur.</p>
            </div>
        @else
            <div class="dev-grid">
                @foreach($webhooks as $webhook)
                    <div class="dev-card" id="dev-webhook-card-{{ $webhook->id }}">
                        <div class="dev-card-hdr">
                            <div style="min-width:0;flex:1;">
                                <p class="dev-card-title" title="{{ $webhook->name }}">{{ $webhook->name }}</p>
                                <p class="dev-card-sub" title="{{ $webhook->url }}">{{ $webhook->url }}</p>
                            </div>
                            <button type="button" class="dev-toggle {{ $webhook->is_active ? 'on' : '' }}" id="dev-webhook-toggle-{{ $webhook->id }}" onclick="devToggleWebhook({{ $webhook->id }})" title="{{ $webhook->is_active ? 'Active - click to turn off' : 'Off - click to turn on' }}"></button>
                        </div>
                        <div class="dev-events">
                            @foreach($webhook->events as $event)
                                @if(\Modules\Developers\Support\WebhookEvents::isEnabledFor($event, $business))
                                    <span class="dev-event-chip">{{ $availableEvents[$event] ?? $event }}</span>
                                @else
                                    <span class="dev-event-chip dev-event-chip--paused" title="This feature is turned off, so this event is not sent">{{ $availableEvents[$event] ?? $event }} - Feature off</span>
                                @endif
                            @endforeach
                        </div>
                        <div class="dev-card-meta">
                            <span class="dev-status {{ $webhook->is_active ? 'dev-status--on' : 'dev-status--off' }}" id="dev-webhook-status-{{ $webhook->id }}">{{ $webhook->is_active ? 'Active' : 'Inactive' }}</span>
                            @if($webhook->failure_count > 0)
                                <span style="color:#dc2626;"><i class="fa fa-triangle-exclamation"></i> {{ $webhook->failure_count }} failed {{ $webhook->failure_count === 1 ? 'delivery' : 'deliveries' }}</span>
                            @endif
                            <span>{{ $webhook->last_triggered_at ? 'Last sent '.$webhook->last_triggered_at->diffForHumans() : 'Never triggered' }}</span>
                        </div>
                        <div class="dev-secret-row">
                            <input type="password" readonly value="{{ $webhook->secret }}" id="dev-webhook-secret-{{ $webhook->id }}">
                            <button type="button" class="dev-icon-btn" onclick="devToggleSecretVisibility('dev-webhook-secret-{{ $webhook->id }}', this)" title="Show/hide secret"><i class="fa fa-eye"></i></button>
                            <button type="button" class="dev-icon-btn" onclick="devCopy('dev-webhook-secret-{{ $webhook->id }}')" title="Copy secret"><i class="fa fa-copy"></i></button>
                        </div>
                        <div class="dev-card-actions">
                            <button type="button" class="dev-action" onclick="devSendTest(this, '{{ route('developers.webhooks.test', $webhook->id) }}')">
                                <i class="fa fa-paper-plane"></i> Send test
                            </button>
                            <form action="{{ route('developers.webhooks.regenerate-secret', $webhook->id) }}" method="POST" onsubmit="return confirm('Regenerate this webhook secret? Existing signatures will stop validating.')" style="flex:1;display:contents;">
                                @csrf
                                <button type="submit" class="dev-action">
                                    <i class="fa fa-rotate"></i> Regenerate secret
                                </button>
                            </form>
                            <form action="{{ route('developers.webhooks.destroy', $webhook->id) }}" method="POST" onsubmit="return confirm('Delete this webhook?')" style="flex:0 0 auto;display:contents;">
                                @csrf @method('DELETE')
                                <button type="submit" class="dev-action dev-action--del" style="flex:0 0 auto;width:auto;padding:6px 12px;">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </form>
                        </div>
                        @php($deliveries = $recentDeliveries[$webhook->id] ?? collect())
                        <details class="dev-deliv">
                            <summary><i class="fa fa-list-check"></i> Recent deliveries <span class="dev-deliv-n">{{ $deliveries->count() }}</span></summary>
                            @if($deliveries->isEmpty())
                                <p class="dev-deliv-empty">Nothing sent yet. Deliveries are kept for {{ \Modules\Developers\Models\WebhookDelivery::KEEP_DAYS }} days.</p>
                            @else
                                <div class="dev-deliv-list">
                                    @foreach($deliveries as $d)
                                        <details class="dev-deliv-row">
                                            <summary>
                                                <span class="dev-deliv-dot dev-deliv-dot--{{ $d->status }}" title="{{ ucfirst($d->status) }}"></span>
                                                <span class="dev-deliv-ev">{{ $d->event === 'webhook.test' ? 'Test event' : ($availableEvents[$d->event] ?? $d->event) }}</span>
                                                <span class="dev-deliv-code">{{ $d->http_status ?: '-' }}</span>
                                                <span class="dev-deliv-time" title="{{ $d->created_at }}">{{ $d->created_at?->diffForHumans() }}</span>
                                            </summary>
                                            <div class="dev-deliv-body">
                                                @if($d->error)<p class="dev-deliv-err">{{ $d->error }}</p>@endif
                                                <p class="dev-deliv-meta">{{ $d->attempts }} {{ $d->attempts === 1 ? 'try' : 'tries' }}{{ $d->duration_ms !== null ? ' - '.$d->duration_ms.' ms' : '' }} - {{ $d->delivery_uuid }}</p>
                                                @if(!empty($d->request_headers))
                                                    <div class="dev-deliv-lbl"><label>Headers sent</label><button type="button" class="dev-deliv-copy" onclick="devCopyPre(this)"><i class="fa fa-copy"></i> Copy</button></div>
                                                    <pre>{{ collect($d->request_headers)->map(fn ($v, $k) => $k.': '.$v)->implode("\n") }}</pre>
                                                @endif
                                                <div class="dev-deliv-lbl"><label>JSON sent</label><button type="button" class="dev-deliv-copy" onclick="devCopyPre(this)"><i class="fa fa-copy"></i> Copy</button></div>
                                                <pre>{{ json_encode($d->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                                <div class="dev-deliv-lbl"><label>Reply from your server</label><button type="button" class="dev-deliv-copy" onclick="devCopyPre(this)"><i class="fa fa-copy"></i> Copy</button></div>
                                                <pre>{{ $d->response_body !== null && $d->response_body !== '' ? $d->response_body : '-' }}</pre>
                                                <div class="dev-deliv-actions">
                                                    <button type="button" class="dev-action" onclick="devSendAgain(this, '{{ route('developers.webhooks.deliveries.redeliver', [$webhook->id, $d->id]) }}')"><i class="fa fa-paper-plane"></i> Send again</button>
                                                </div>
                                            </div>
                                        </details>
                                    @endforeach
                                </div>
                            @endif
                        </details>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

{{-- New API Key Modal --}}
<div class="dev-modal-backdrop" id="devNewKeyModal">
    <div class="dev-modal-panel">
        <h3 class="dev-modal-title"><i class="fa fa-key" style="color:var(--primary);margin-right:8px;"></i>New API Key</h3>
        <form action="{{ route('developers.keys.store') }}" method="POST">
            @csrf
            <div class="dev-field">
                <label>Name</label>
                <input type="text" name="name" placeholder="e.g. Accounting sync" required maxlength="100">
            </div>
            <div class="dev-field">
                <label>Expires on (optional)</label>
                <input type="date" name="expires_at" min="{{ now()->addDay()->toDateString() }}">
                <p class="dev-field-hint">Leave blank for a key that never expires.</p>
            </div>
            <div class="dev-modal-actions">
                <button type="button" class="dev-modal-btn" onclick="devCloseModal('devNewKeyModal')">Cancel</button>
                <button type="submit" class="dev-modal-btn dev-modal-btn--primary"><i class="fa fa-plus"></i> Create Key</button>
            </div>
        </form>
    </div>
</div>

{{-- New Webhook Modal --}}
<div class="dev-modal-backdrop" id="devNewWebhookModal">
    <div class="dev-modal-panel">
        <h3 class="dev-modal-title"><i class="fa fa-tower-broadcast" style="color:var(--primary);margin-right:8px;"></i>New Webhook</h3>
        <form action="{{ route('developers.webhooks.store') }}" method="POST">
            @csrf
            <div class="dev-field">
                <label>Name</label>
                <input type="text" name="name" placeholder="e.g. Order alerts" required maxlength="100">
            </div>
            <div class="dev-field">
                <label>URL</label>
                <input type="url" name="url" placeholder="https://example.com/webhooks/socibiz" required maxlength="500">
            </div>
            <div class="dev-field">
                <label>Events</label>
                @if(empty($eventGroups))
                    <p class="dev-field-hint">Turn on a feature in Feature Manager to get events for it.</p>
                @else
                    <input type="search" class="dev-ev-search" id="devEvSearch" placeholder="Search events" oninput="devFilterEvents(this.value)">
                    <div class="dev-checklist" id="devEvList">
                        @foreach($eventGroups as $group)
                            <div class="dev-ev-group" data-group="{{ $group['feature'] }}">
                                <div class="dev-ev-group-hdr">
                                    <i class="fa {{ $group['icon'] }}"></i>
                                    <span>{{ $group['label'] }}</span>
                                    <span class="dev-ev-count">0 of {{ count($group['events']) }}</span>
                                    <button type="button" onclick="devToggleGroup(this)">Select all</button>
                                </div>
                                <div class="dev-ev-items">
                                    @foreach($group['events'] as $ev)
                                        <label title="{{ $ev['description'] }}" data-search="{{ strtolower($group['label'].' '.$ev['label'].' '.$ev['description'].' '.$ev['key']) }}">
                                            <input type="checkbox" name="events[]" value="{{ $ev['key'] }}" onchange="devCountGroup(this.closest('.dev-ev-group'))">
                                            {{ $ev['label'] }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        <div class="dev-ev-empty" id="devEvEmpty">No events match your search.</div>
                    </div>
                @endif
            </div>
            <div class="dev-modal-actions">
                <button type="button" class="dev-modal-btn" onclick="devCloseModal('devNewWebhookModal')">Cancel</button>
                <button type="submit" class="dev-modal-btn dev-modal-btn--primary"><i class="fa fa-plus"></i> Create Webhook</button>
            </div>
        </form>
    </div>
</div>

<script>
function devCountGroup(group) {
    if (!group) return;
    const boxes = group.querySelectorAll('input[type=checkbox]');
    const on = [...boxes].filter(b => b.checked).length;
    group.querySelector('.dev-ev-count').textContent = on + ' of ' + boxes.length;
    group.querySelector('.dev-ev-group-hdr button').textContent = on === boxes.length ? 'Clear' : 'Select all';
}
function devToggleGroup(btn) {
    const group = btn.closest('.dev-ev-group');
    const boxes = [...group.querySelectorAll('.dev-ev-items label')].filter(l => l.style.display !== 'none').map(l => l.querySelector('input'));
    const allOn = boxes.every(b => b.checked);
    boxes.forEach(b => { b.checked = !allOn; });
    devCountGroup(group);
}
function devFilterEvents(q) {
    q = (q || '').trim().toLowerCase();
    let any = false;
    document.querySelectorAll('#devEvList .dev-ev-group').forEach(g => {
        let shown = 0;
        g.querySelectorAll('.dev-ev-items label').forEach(l => {
            const hit = !q || l.dataset.search.includes(q);
            l.style.display = hit ? '' : 'none';
            if (hit) shown++;
        });
        g.style.display = shown ? '' : 'none';
        if (shown) any = true;
    });
    const empty = document.getElementById('devEvEmpty');
    if (empty) empty.style.display = any ? 'none' : 'block';
}
function devOpenModal(id) { document.getElementById(id).classList.add('open'); }
function devCloseModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.dev-modal-backdrop').forEach(function (el) {
    el.addEventListener('click', function (e) { if (e.target === this) devCloseModal(this.id); });
});

function devCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function devCopy(inputId) {
    const input = document.getElementById(inputId);
    const text = input.value;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () { window.showToast && window.showToast('Copied to clipboard.', 'success'); });
    } else {
        input.select();
        document.execCommand('copy');
        window.showToast && window.showToast('Copied to clipboard.', 'success');
    }
}

function devToggleSecretVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btn.querySelector('i').className = isHidden ? 'fa fa-eye-slash' : 'fa fa-eye';
}

async function devToggleKey(id) {
    const btn = document.getElementById('dev-key-toggle-' + id);
    const nextState = !btn.classList.contains('on');
    try {
        const res = await fetch(`{{ url('settings/developers/keys') }}/${id}/toggle`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': devCsrfToken() },
        });
        if (!res.ok) throw new Error('Request failed');
        btn.classList.toggle('on', nextState);
        btn.title = nextState ? 'Active - click to turn off' : 'Off - click to turn on';
        const status = document.getElementById('dev-key-status-' + id);
        status.textContent = nextState ? 'Active' : 'Inactive';
        status.className = 'dev-status ' + (nextState ? 'dev-status--on' : 'dev-status--off');
    } catch (e) {
        window.showToast ? window.showToast('Could not update API key status.', 'error') : alert('Could not update API key status.');
    }
}

async function devToggleWebhook(id) {
    const btn = document.getElementById('dev-webhook-toggle-' + id);
    const nextState = !btn.classList.contains('on');
    try {
        const res = await fetch(`{{ url('settings/developers/webhooks') }}/${id}/toggle`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': devCsrfToken() },
        });
        if (!res.ok) throw new Error('Request failed');
        btn.classList.toggle('on', nextState);
        btn.title = nextState ? 'Active - click to turn off' : 'Off - click to turn on';
        const status = document.getElementById('dev-webhook-status-' + id);
        status.textContent = nextState ? 'Active' : 'Inactive';
        status.className = 'dev-status ' + (nextState ? 'dev-status--on' : 'dev-status--off');
    } catch (e) {
        window.showToast ? window.showToast('Could not update webhook status.', 'error') : alert('Could not update webhook status.');
    }
}

// ── Webhooks: tabs, Send test, Send again, copy ─────────────────────────────
function devWhTab(tab) {
    document.querySelectorAll('[data-wh-tab]').forEach(b => b.classList.toggle('active', b.dataset.whTab === tab));
    document.querySelectorAll('[data-wh-pane]').forEach(p => { p.style.display = p.dataset.whPane === tab ? '' : 'none'; });
}
function devFlash(msg, type) {
    if (window.showToast) window.showToast(msg, type);
}
function devCopyText(text, btn) {
    const done = () => {
        devFlash('Copied to clipboard.', 'success');
        if (btn) { btn.classList.add('is-copied'); setTimeout(() => btn.classList.remove('is-copied'), 1200); }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(() => devFlash('Could not copy.', 'error'));
    } else {
        const ta = document.createElement('textarea');
        ta.value = text; document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); done(); } catch (e) { devFlash('Could not copy.', 'error'); }
        ta.remove();
    }
}
function devCopyPre(btn) {
    let el = btn.closest('.dev-deliv-lbl')?.nextElementSibling;
    while (el && el.tagName !== 'PRE') el = el.nextElementSibling;
    if (el) devCopyText(el.textContent, btn);
}
async function devPostAction(btn, url, busyText) {
    if (btn.disabled) return;
    const html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> ' + busyText;
    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': devCsrfToken() },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || 'Your server did not accept the webhook.');
        devFlash(data.message || 'Sent.', 'success');
        // Reload so Recent deliveries shows the new row
        setTimeout(() => window.location.reload(), window.showToast ? 900 : 0);
    } catch (e) {
        devFlash(e.message || 'Could not send.', 'error');
        if (!window.showToast) {
            const note = document.createElement('p');
            note.className = 'dev-deliv-err';
            note.textContent = e.message || 'Could not send.';
            btn.closest('.dev-card, .dev-deliv-body')?.appendChild(note);
        }
        btn.disabled = false;
        btn.innerHTML = html;
    }
}
function devSendTest(btn, url) { return devPostAction(btn, url, 'Sending...'); }
function devSendAgain(btn, url) { return devPostAction(btn, url, 'Sending...'); }

// ── How it works: pages, Back / Next, code tabs, copy buttons ───────────────
(function () {
    const pane = document.querySelector('[data-wh-pane="how"]');
    if (!pane) return;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const mini = text => `<button type="button" class="dev-copy-mini" data-copy-text="${esc(text)}" title="Copy ${esc(text)}"><i class="fa fa-copy"></i></button>`;
    const pages = [...pane.querySelectorAll('.dev-how-page')];
    const name = id => pane.querySelector(`.dev-how-nav [data-how-go="${id}"]`)?.textContent.trim() || id;

    function go(page) {
        if (!pages.some(p => p.dataset.howPage === page)) page = pages[0]?.dataset.howPage;
        pages.forEach(p => p.classList.toggle('is-on', p.dataset.howPage === page));
        pane.querySelectorAll('.dev-how-nav [data-how-go]').forEach(b => {
            const on = b.dataset.howGo === page;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        const nav = pane.querySelector('.dev-how-nav');
        if (nav && nav.getBoundingClientRect().top < 0) nav.scrollIntoView({ block: 'start' });
    }

    pages.forEach((p, i) => {
        const prev = pages[i - 1]?.dataset.howPage, next = pages[i + 1]?.dataset.howPage;
        p.insertAdjacentHTML('beforeend', `<div class="dev-how-pager">
            ${prev ? `<button type="button" class="dev-modal-btn" data-how-go="${prev}"><i class="fa fa-chevron-left"></i> ${esc(name(prev))}</button>` : '<span></span>'}
            ${next ? `<button type="button" class="dev-modal-btn dev-modal-btn--primary" data-how-go="${next}">${esc(name(next))} <i class="fa fa-chevron-right"></i></button>` : ''}
        </div>`);
    });

    // Header rows: copy the header name (not "Method")
    pane.querySelectorAll('.dev-how-copyrows .mac-row-label').forEach(label => {
        const text = [...label.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join('').trim();
        if (text && text !== 'Method' && !label.querySelector('.dev-copy-mini') && label.firstChild) {
            label.firstChild.after(document.createRange().createContextualFragment(mini(text)));
        }
    });
    // Inline code
    pane.querySelectorAll('code.dev-ic').forEach(code => {
        if (!code.nextElementSibling?.classList.contains('dev-copy-mini')) code.insertAdjacentHTML('afterend', mini(code.textContent.trim()));
    });

    pane.addEventListener('click', e => {
        const goBtn = e.target.closest('[data-how-go]');
        if (goBtn) { go(goBtn.dataset.howGo); return; }
        const lang = e.target.closest('[data-code-lang]');
        if (lang) {
            const box = lang.closest('.dev-how-page') || pane;
            box.querySelectorAll('[data-code-lang]').forEach(b => b.classList.toggle('active', b === lang));
            box.querySelectorAll('[data-code-pane]').forEach(p => { p.style.display = p.dataset.codePane === lang.dataset.codeLang ? '' : 'none'; });
            return;
        }
        const copy = e.target.closest('.dev-code-copy');
        if (copy) {
            const pre = copy.closest('.dev-code-wrap')?.querySelector('pre');
            if (pre) devCopyText(pre.textContent, copy);
            return;
        }
        const small = e.target.closest('.dev-copy-mini');
        if (small) { e.preventDefault(); devCopyText(small.dataset.copyText || '', small); }
    });
}());

@if($newToken)
window.showToast && window.showToast('API key created - copy the token now.', 'success');
@endif
</script>
@endsection
