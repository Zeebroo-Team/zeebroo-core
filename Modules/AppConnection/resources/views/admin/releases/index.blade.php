@extends('theme::layouts.app', ['title' => 'App Releases', 'heading' => 'App Releases'])

@section('content')
<style>
/* ── layout ── */
.arl-wrap{max-width:1100px;margin:0 auto;}
.arl-header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px;flex-wrap:wrap;}
.arl-title{margin:0;font-size:22px;font-weight:800;letter-spacing:-.025em;}
.arl-sub{margin:4px 0 0;font-size:13px;color:var(--muted);}

/* ── flash ── */
.arl-msg{display:flex;align-items:center;gap:10px;padding:13px 16px;border-radius:12px;margin-bottom:20px;
    font-size:13px;font-weight:600;border:1px solid color-mix(in srgb,#16a34a 38%,var(--border));
    background:color-mix(in srgb,#16a34a 9%,var(--card));}
.arl-msg-err{border-color:color-mix(in srgb,#ef4444 38%,var(--border));background:color-mix(in srgb,#ef4444 9%,var(--card));color:#b91c1c;}

/* ── app tabs ── */
.arl-tabs{display:flex;gap:6px;margin-bottom:16px;padding:5px;border:1px solid var(--border);border-radius:14px;
    background:var(--card);width:fit-content;max-width:100%;overflow-x:auto;}
.arl-tab{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:10px;font-size:13px;font-weight:700;
    color:var(--muted);text-decoration:none;white-space:nowrap;transition:.14s;}
.arl-tab:hover{color:var(--text);background:color-mix(in srgb,var(--primary) 6%,transparent);}
.arl-tab.is-active{color:var(--text);background:color-mix(in srgb,var(--primary) 13%,transparent);}
.arl-tab.is-active i{color:var(--primary);}
.arl-tab-count{padding:1px 8px;border-radius:999px;font-size:11px;background:color-mix(in srgb,var(--border) 70%,transparent);color:var(--muted);}

/* ── table card ── */
.arl-card{border:1px solid var(--border);border-radius:16px;overflow:hidden;background:var(--card);}
.arl-table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;}
.arl-table{width:100%;min-width:760px;border-collapse:collapse;}
.arl-table th{padding:11px 16px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;
    color:var(--muted);background:color-mix(in srgb,var(--card) 88%,var(--border));text-align:left;
    border-bottom:1px solid var(--border);}
.arl-table td{padding:13px 16px;font-size:13.5px;border-bottom:1px solid color-mix(in srgb,var(--border) 60%,transparent);vertical-align:middle;}
.arl-table tr:last-child td{border-bottom:none;}
.arl-table tr:hover td{background:color-mix(in srgb,var(--primary) 3%,transparent);}

/* ── version chip ── */
.arl-ver{display:inline-flex;align-items:center;gap:7px;font-weight:800;font-size:14.5px;letter-spacing:-.01em;}
.arl-latest-star{color:#f59e0b;font-size:12px;}

/* ── channel badge ── */
.arl-ch{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;gap:5px;}
.arl-ch--stable{background:color-mix(in srgb,#22c55e 14%,transparent);color:#16a34a;}
.arl-ch--beta{background:color-mix(in srgb,#3b82f6 14%,transparent);color:#2563eb;}
.arl-ch--alpha{background:color-mix(in srgb,#a855f7 14%,transparent);color:#9333ea;}
.arl-ch--rc{background:color-mix(in srgb,#f59e0b 14%,transparent);color:#d97706;}

/* ── latest badge ── */
.arl-latest-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;
    font-size:11px;font-weight:700;background:color-mix(in srgb,#22c55e 14%,transparent);color:#15803d;}

/* ── mandatory badge ── */
.arl-mandatory-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;
    font-size:11px;font-weight:700;background:color-mix(in srgb,#ef4444 14%,transparent);color:#dc2626;}

/* ── platform links ── */
.arl-plat{display:flex;gap:6px;flex-wrap:wrap;}
.arl-plat-link{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:8px;
    font-size:12px;font-weight:600;text-decoration:none;border:1px solid var(--border);color:var(--muted);transition:.14s;}
.arl-plat-link:hover{border-color:color-mix(in srgb,var(--primary) 45%,var(--border));color:var(--primary);}
.arl-plat-none{font-size:12px;color:var(--muted);}

/* ── notes ── */
.arl-notes{font-size:12px;color:var(--muted);margin:0;padding:0;list-style:disc inside;}
.arl-notes li{margin-bottom:2px;}

/* ── action buttons ── */
.arl-act{display:flex;gap:6px;flex-wrap:wrap;}
.arl-btn{padding:5px 11px;border-radius:8px;border:1px solid var(--border);background:transparent;
    color:var(--text);font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;white-space:nowrap;
    display:inline-flex;align-items:center;gap:5px;transition:.14s;}
.arl-btn:hover{border-color:color-mix(in srgb,var(--primary) 45%,var(--border));background:color-mix(in srgb,var(--primary) 7%,transparent);}
.arl-btn--star:hover{border-color:color-mix(in srgb,#f59e0b 55%,var(--border));background:color-mix(in srgb,#f59e0b 10%,transparent);color:#d97706;}
.arl-btn--del:hover{border-color:color-mix(in srgb,#ef4444 45%,var(--border));background:color-mix(in srgb,#ef4444 7%,transparent);color:#b91c1c;}
.arl-add-btn{display:inline-flex;align-items:center;gap:7px;padding:10px 18px;border-radius:11px;
    border:1px solid color-mix(in srgb,var(--btn-bg) 55%,var(--border));background:var(--btn-bg);
    color:#fff;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;transition:.15s ease;}
.arl-add-btn:hover{background:var(--btn-hover);color:#111827;}

/* ── empty ── */
.arl-empty{padding:52px 24px;text-align:center;}
.arl-empty-icon{width:52px;height:52px;border-radius:14px;margin:0 auto 14px;display:grid;place-items:center;
    font-size:22px;background:color-mix(in srgb,var(--primary) 10%,transparent);color:var(--primary);}
.arl-empty-title{margin:0 0 6px;font-size:16px;font-weight:700;}
.arl-empty-sub{margin:0;font-size:13px;color:var(--muted);}

/* ── modal ── */
.arl-modal-overlay{position:fixed;inset:0;z-index:340;display:none;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;}
.arl-modal-overlay.is-open{display:flex;}
.arl-modal-backdrop{position:fixed;inset:0;background:rgba(2,6,23,.55);backdrop-filter:blur(4px);cursor:pointer;}
:is(html[data-theme="light"],html[data-theme="light_blue"]) .arl-modal-backdrop{background:rgba(17,24,39,.42);}
.arl-modal-shell{position:relative;z-index:1;width:100%;max-width:960px;max-height:calc(100vh - 40px);max-height:calc(100dvh - 40px);
    display:flex;flex-direction:column;overflow:hidden;border-radius:18px;border:1px solid var(--border);
    background:var(--card);box-shadow:0 24px 56px rgba(0,0,0,.28);}
.arl-modal-shell form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;margin:0;}
.arl-modal-head{flex-shrink:0;padding:14px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:12px;}
.arl-modal-title{margin:0 0 3px;font-size:18px;font-weight:800;letter-spacing:-.02em;}
.arl-modal-sub{margin:0;font-size:13px;color:var(--muted);}
.arl-modal-close{width:34px;height:34px;border-radius:10px;border:1px solid var(--border);background:transparent;
    color:var(--text);cursor:pointer;display:grid;place-items:center;font-size:18px;line-height:1;padding:0;font-family:inherit;flex-shrink:0;}
.arl-modal-close:hover{background:color-mix(in srgb,#ef4444 8%,transparent);border-color:color-mix(in srgb,#ef4444 35%,var(--border));}
.arl-modal-body{flex:1 1 auto;min-height:0;overflow-y:auto;padding:20px 22px;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.1fr);gap:26px;}
.arl-modal-foot{flex-shrink:0;padding:12px 22px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:10px;}
.arl-field{min-width:0;}
.arl-field label{display:block;font-size:13px;font-weight:600;text-transform:none;letter-spacing:0;color:var(--text);margin-bottom:6px;}
.arl-field input,.arl-field select,.arl-field textarea{width:100%;box-sizing:border-box;padding:10px 13px;border-radius:11px;
    border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);color:var(--text);font-size:14px;font-family:inherit;}
.arl-field input:focus,.arl-field select:focus,.arl-field textarea:focus{outline:none;
    border-color:color-mix(in srgb,var(--primary) 55%,var(--border));box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 14%,transparent);}
.arl-field textarea{resize:vertical;min-height:72px;}
.arl-field-hint{margin:5px 0 0;font-size:11.5px;color:var(--muted);}
.arl-field-err{margin:5px 0 0;font-size:12px;font-weight:600;color:#ef4444;}
.arl-col{display:flex;flex-direction:column;gap:16px;min-width:0;}
.arl-pair{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px;}
.arl-field input,.arl-field select{height:42px;}
.arl-notes-field{display:flex;flex-direction:column;flex:1 1 auto;}
.arl-notes-field textarea{flex:1 1 auto;min-height:120px;resize:none;}
.arl-group-title{margin:0 0 6px;font-size:13px;font-weight:600;color:var(--text);}
.arl-group{border:1px solid var(--border);border-radius:12px;overflow:hidden;background:color-mix(in srgb,var(--card) 94%,transparent);}
.arl-cancel-btn{padding:9px 18px;border-radius:10px;border:1px solid var(--border);background:transparent;
    color:var(--text);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;}
.arl-cancel-btn:hover{background:color-mix(in srgb,var(--border) 40%,transparent);}
.arl-submit-btn{padding:9px 22px;border-radius:10px;border:none;background:var(--btn-bg);color:#fff;
    font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:7px;}
.arl-submit-btn:hover{background:var(--btn-hover);color:#111827;}
.arl-opt{display:flex;align-items:center;gap:14px;margin:0;padding:10px 14px;cursor:pointer;}
.arl-opt + .arl-opt,.arl-link + .arl-link{border-top:1px solid color-mix(in srgb,var(--border) 70%,transparent);}
.arl-opt:hover{background:color-mix(in srgb,var(--border) 22%,transparent);}
.arl-opt-main{flex:1 1 auto;min-width:0;}
.arl-opt-title{display:block;font-size:13.5px;font-weight:600;color:var(--text);}
.arl-opt-text{display:block;margin-top:1px;font-size:12px;line-height:1.4;font-weight:400;color:var(--muted);}
.arl-opt-text a{color:var(--primary);}
.arl-opt input[type=checkbox]{appearance:none;-webkit-appearance:none;position:relative;flex-shrink:0;width:38px;height:22px;margin:0;padding:0;
    border:none;border-radius:999px;background:color-mix(in srgb,var(--muted) 40%,var(--card));cursor:pointer;transition:background .16s;}
.arl-opt input[type=checkbox]::after{content:"";position:absolute;top:2px;left:2px;width:18px;height:18px;border-radius:50%;
    background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .16s;}
.arl-opt input[type=checkbox]:checked{background:var(--primary);}
.arl-opt input[type=checkbox]:checked::after{transform:translateX(16px);}
.arl-opt input[type=checkbox]:focus-visible{outline:2px solid var(--primary);outline-offset:2px;}

.arl-link{display:grid;grid-template-columns:190px minmax(0,1fr);align-items:center;}
.arl-link label{display:flex;align-items:center;gap:9px;margin:0;padding:0 0 0 14px;font-size:13px;font-weight:600;color:var(--text);white-space:nowrap;}
.arl-link label i{width:16px;text-align:center;font-size:15px;color:var(--muted);}
.arl-link label small{display:block;margin-top:1px;font-size:11.5px;font-weight:400;color:var(--muted);}
.arl-link-guide{display:flex;gap:8px;margin:0 0 8px;font-size:12px;line-height:1.45;color:var(--muted);}
.arl-link-guide i{margin-top:2px;color:var(--primary);}
.arl-link input{width:100%;height:48px;box-sizing:border-box;margin:0;padding:0 14px;border:none;border-radius:0;background:transparent;
    color:var(--text);font-size:13px;font-family:inherit;outline:none;box-shadow:none;}
.arl-link:focus-within{background:color-mix(in srgb,var(--primary) 7%,transparent);box-shadow:inset 3px 0 0 var(--primary);}
.arl-link .arl-field-err{grid-column:1 / -1;margin:0;padding:0 14px 9px;}
@media (prefers-reduced-motion:reduce){.arl-opt input[type=checkbox],.arl-opt input[type=checkbox]::after{transition:none;}}

/* ── responsive ── */
@media (max-width:820px){
  .arl-modal-body{grid-template-columns:minmax(0,1fr);gap:18px;}
}
@media (max-width:640px){
  .arl-wrap{max-width:100%;}
  .arl-header{gap:12px;}
  .arl-add-btn{width:100%;justify-content:center;}
  .arl-link{grid-template-columns:minmax(0,1fr);}
  .arl-link label{padding-top:9px;}
  .arl-link input{height:36px;padding-left:39px;}
  .arl-modal-overlay{padding:12px;}
  .arl-modal-shell{max-height:calc(100vh - 24px);max-height:calc(100dvh - 24px);}
  .arl-modal-body{padding:16px;}
  .arl-modal-head{padding:12px 16px;}
  .arl-modal-foot{padding:12px 16px;flex-wrap:wrap;}
  .arl-modal-foot button{flex:1;justify-content:center;white-space:nowrap;}
}
@media (max-width:360px){
  .arl-pair{grid-template-columns:minmax(0,1fr);}
}
</style>

<div class="arl-wrap">

  {{-- Header --}}
  <div class="arl-header">
    <div>
      <h1 class="arl-title"><i class="fa fa-rocket" style="color:var(--primary);margin-right:8px"></i>App Releases</h1>
      <p class="arl-sub">Manage desktop app versions per app. The latest stable release of each app is shown to its users checking for updates.</p>
    </div>
    <button class="arl-add-btn" id="arl-open-create">
      <i class="fa fa-plus"></i> New Release
    </button>
  </div>

  {{-- Flash messages --}}
  @if(session('success'))
    <div class="arl-msg"><i class="fa fa-circle-check"></i> {{ session('success') }}</div>
  @endif
  @if($errors->any())
    <div class="arl-msg arl-msg-err"><i class="fa fa-triangle-exclamation"></i> {{ $errors->first() }}</div>
  @endif

  {{-- App tabs --}}
  <nav class="arl-tabs" aria-label="App">
    @foreach($apps as $appKey => $appLabel)
      <a href="{{ route('admin.releases.index', ['app' => $appKey]) }}" class="arl-tab {{ $app === $appKey ? 'is-active' : '' }}">
        <i class="fa {{ $appKey === 'lite' ? 'fa-feather' : 'fa-desktop' }}"></i> {{ $appLabel }}
        <span class="arl-tab-count">{{ $counts[$appKey] ?? 0 }}</span>
      </a>
    @endforeach
  </nav>

  {{-- Releases table --}}
  <div class="arl-card">
    @if($releases->isEmpty())
      <div class="arl-empty">
        <div class="arl-empty-icon"><i class="fa fa-rocket"></i></div>
        <h3 class="arl-empty-title">No {{ $apps[$app] }} releases yet</h3>
        <p class="arl-empty-sub">Click <strong>New Release</strong> to publish your first version.</p>
      </div>
    @else
      <div class="arl-table-scroll">
      <table class="arl-table">
        <thead>
          <tr>
            <th>Version</th>
            <th>Channel</th>
            <th>Release Date</th>
            <th>Downloads</th>
            <th>Release Notes</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @foreach($releases as $release)
          <tr>
            {{-- Version --}}
            <td>
              <div class="arl-ver">
                v{{ $release->version }}
                @if($release->is_latest)
                  <i class="fa fa-star arl-latest-star" title="Latest on {{ $release->channel }}"></i>
                @endif
              </div>
              @if($release->is_latest)
                <div style="margin-top:4px">
                  <span class="arl-latest-pill"><i class="fa fa-circle-check" style="font-size:10px"></i> Latest</span>
                </div>
              @endif
              @if($release->is_mandatory)
                <div style="margin-top:4px">
                  <span class="arl-mandatory-pill" title="Older apps are stopped until they update"><i class="fa fa-lock" style="font-size:10px"></i> Mandatory</span>
                </div>
              @endif
            </td>

            {{-- Channel --}}
            <td>
              <span class="arl-ch arl-ch--{{ $release->channel }}">
                {{ ucfirst($release->channel) }}
              </span>
            </td>

            {{-- Date --}}
            <td style="white-space:nowrap;font-size:13px;">
              {{ $release->release_date?->format('d M Y') }}
              <div style="font-size:11px;color:var(--muted);margin-top:1px">{{ $release->release_date?->diffForHumans() }}</div>
            </td>

            {{-- Download links --}}
            <td>
              @if($release->windows_url || $release->macos_url || $release->macos_intel_url || $release->linux_url)
                <div class="arl-plat">
                  @if($release->windows_url)
                    <a href="{{ $release->windows_url }}" target="_blank" class="arl-plat-link" title="Windows">
                      <i class="fa fa-brands fa-windows"></i> Win
                    </a>
                  @endif
                  @if($release->macos_url)
                    <a href="{{ $release->macos_url }}" target="_blank" class="arl-plat-link" title="macOS — Apple Silicon (M1/M2/M3/M4)">
                      <i class="fa fa-brands fa-apple"></i> Mac M-series
                    </a>
                  @endif
                  @if($release->macos_intel_url)
                    <a href="{{ $release->macos_intel_url }}" target="_blank" class="arl-plat-link" title="macOS — Intel">
                      <i class="fa fa-brands fa-apple"></i> Mac Intel
                    </a>
                  @endif
                  @if($release->linux_url)
                    <a href="{{ $release->linux_url }}" target="_blank" class="arl-plat-link" title="Linux">
                      <i class="fa fa-brands fa-linux"></i> Linux
                    </a>
                  @endif
                </div>
              @else
                <span class="arl-plat-none">—</span>
              @endif
            </td>

            {{-- Notes --}}
            <td style="max-width:260px;">
              @if(!empty($release->notes))
                <ul class="arl-notes">
                  @foreach(array_slice($release->notes, 0, 3) as $note)
                    <li>{{ $note }}</li>
                  @endforeach
                  @if(count($release->notes) > 3)
                    <li style="list-style:none;color:var(--muted);font-style:italic">+{{ count($release->notes) - 3 }} more…</li>
                  @endif
                </ul>
              @else
                <span style="font-size:12px;color:var(--muted)">—</span>
              @endif
            </td>

            {{-- Actions --}}
            <td>
              <div class="arl-act">
                <button type="button" class="arl-btn arl-edit-btn"
                        data-id="{{ $release->id }}"
                        data-app="{{ $release->app }}"
                        data-version="{{ $release->version }}"
                        data-release-date="{{ $release->release_date?->toDateString() }}"
                        data-channel="{{ $release->channel }}"
                        data-is-latest="{{ $release->is_latest ? '1' : '0' }}"
                        data-is-mandatory="{{ $release->is_mandatory ? '1' : '0' }}"
                        data-notified="{{ $release->users_notified_at ? '1' : '0' }}"
                        data-notes="{{ implode("\n", $release->notes ?? []) }}"
                        data-windows-url="{{ $release->windows_url }}"
                        data-macos-url="{{ $release->macos_url }}"
                        data-macos-intel-url="{{ $release->macos_intel_url }}"
                        data-linux-url="{{ $release->linux_url }}">
                  <i class="fa fa-pen"></i> Edit
                </button>
                @unless($release->is_latest)
                  <form method="POST" action="{{ route('admin.releases.set-latest', $release) }}">
                    @csrf
                    <button type="submit" class="arl-btn arl-btn--star" title="Mark as latest">
                      <i class="fa fa-star"></i> Set Latest
                    </button>
                  </form>
                @endunless
                <form method="POST" action="{{ route('admin.releases.destroy', $release) }}"
                      onsubmit="return confirm('Delete {{ $apps[$release->app] ?? '' }} v{{ $release->version }}? This cannot be undone.')">
                  @csrf @method('DELETE')
                  <button type="submit" class="arl-btn arl-btn--del">
                    <i class="fa fa-trash"></i> Delete
                  </button>
                </form>
              </div>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
      </div>
    @endif
  </div>

</div>

@php
  $arlIsEditReopen = old('_method') === 'PUT' && old('_release_id');
  $arlFormAction = $arlIsEditReopen ? url('/admin/releases/'.old('_release_id')) : route('admin.releases.store');
@endphp

{{-- ── Create / Edit Release Modal ─────────────────────────────────────── --}}
<div class="arl-modal-overlay @if($errors->any()) is-open @endif" id="arl-modal">
  <div class="arl-modal-backdrop" id="arl-modal-backdrop"></div>
  <div class="arl-modal-shell">
    <div class="arl-modal-head">
      <div>
        <h2 class="arl-modal-title" id="arl-modal-title">{{ $arlIsEditReopen ? 'Edit Release' : 'New Release' }}</h2>
        <p class="arl-modal-sub" id="arl-modal-sub">{{ $arlIsEditReopen ? 'Update this desktop app version.' : 'Publish a new desktop app version.' }}</p>
      </div>
      <button class="arl-modal-close" type="button" id="arl-modal-close" title="Close" aria-label="Close">
        <i class="fa fa-xmark"></i>
      </button>
    </div>

    <form method="POST" action="{{ $arlFormAction }}" id="arl-form">
      @csrf
      <input type="hidden" name="_method" id="arl-form-method" value="{{ old('_method', 'POST') }}">
      <input type="hidden" name="_release_id" id="arl-form-release-id" value="{{ old('_release_id') }}">
      <div class="arl-modal-body">

        {{-- Left: details --}}
        <div class="arl-col">
          <div class="arl-pair">
            <div class="arl-field">
              <label for="arl-f-app">App <span style="color:#ef4444">*</span></label>
              <select name="app" id="arl-f-app">
                @foreach($apps as $appKey => $appLabel)
                  <option value="{{ $appKey }}" {{ old('app', $app) === $appKey ? 'selected' : '' }}>{{ $appLabel }}</option>
                @endforeach
              </select>
              @error('app')<p class="arl-field-err">{{ $message }}</p>@enderror
            </div>
            <div class="arl-field">
              <label for="arl-f-channel">Channel <span style="color:#ef4444">*</span></label>
              <select name="channel" id="arl-f-channel">
                @foreach(['stable','beta','alpha','rc'] as $ch)
                  <option value="{{ $ch }}" {{ old('channel','stable') === $ch ? 'selected' : '' }}>{{ ucfirst($ch) }}</option>
                @endforeach
              </select>
              @error('channel')<p class="arl-field-err">{{ $message }}</p>@enderror
            </div>
          </div>
          <div class="arl-pair">
            <div class="arl-field">
              <label for="arl-f-version">Version <span style="color:#ef4444">*</span></label>
              <input type="text" name="version" id="arl-f-version" value="{{ old('version', '5.0.0') }}" placeholder="e.g. 5.1.0" required>
              @error('version')<p class="arl-field-err">{{ $message }}</p>@enderror
            </div>
            <div class="arl-field">
              <label for="arl-f-release-date">Release date <span style="color:#ef4444">*</span></label>
              <input type="date" name="release_date" id="arl-f-release-date" value="{{ old('release_date', now()->toDateString()) }}" required>
              @error('release_date')<p class="arl-field-err">{{ $message }}</p>@enderror
            </div>
          </div>
          <div class="arl-field arl-notes-field">
            <label for="arl-f-notes">Release notes</label>
            <textarea name="notes" id="arl-f-notes" rows="4"
                      placeholder="Write one note per line">{{ old('notes') }}</textarea>
            <p class="arl-field-hint">Each line is shown as a point in the app's update window.</p>
            @error('notes')<p class="arl-field-err">{{ $message }}</p>@enderror
          </div>
        </div>

        {{-- Right: switches + download links --}}
        <div class="arl-col">
          <div>
            <p class="arl-group-title">Options</p>
            <div class="arl-group">
              <label class="arl-opt">
                <span class="arl-opt-main">
                  <span class="arl-opt-title">Mark as latest</span>
                  <span class="arl-opt-text">Shown to users in "Check for Updates"</span>
                </span>
                <input type="checkbox" role="switch" name="is_latest" id="arl-f-is-latest" value="1" {{ old('is_latest',1) ? 'checked' : '' }}>
              </label>
              <label class="arl-opt">
                <span class="arl-opt-main">
                  <span class="arl-opt-title">Mandatory update</span>
                  <span class="arl-opt-text">App stops until updated. Stable channel with a download link only</span>
                </span>
                <input type="checkbox" role="switch" name="is_mandatory" id="arl-f-is-mandatory" value="1" {{ old('is_mandatory') ? 'checked' : '' }}>
              </label>
              <label class="arl-opt" id="arl-notify-field">
                <span class="arl-opt-main">
                  <span class="arl-opt-title">Email users</span>
                  <span class="arl-opt-text">Sent once, using the <a href="{{ route('admin.automated-emails.edit', 'new_release') }}" target="_blank">New release</a> template</span>
                </span>
                <input type="checkbox" role="switch" name="notify_users" id="arl-f-notify" value="1" {{ old('notify_users', $arlIsEditReopen ? 0 : 1) ? 'checked' : '' }}>
              </label>
            </div>
          </div>
          <div>
            <p class="arl-group-title">Download links</p>
            <p class="arl-link-guide" id="arl-link-guide"><i class="fa fa-circle-info"></i>
              <span>Upload the installer file online, then paste its <strong>direct download link</strong> here. The app downloads the update from it. Leave a row empty if you have no file for it.</span></p>
            <div class="arl-group">
              <div class="arl-link">
                <label for="arl-f-windows-url"><i class="fa fa-brands fa-windows"></i> <span>Windows<small>File ends with .exe</small></span></label>
                <input type="url" name="windows_url" id="arl-f-windows-url" value="{{ old('windows_url') }}" placeholder="Paste link here, https://...">
                @error('windows_url')<p class="arl-field-err">{{ $message }}</p>@enderror
              </div>
              <div class="arl-link">
                <label for="arl-f-macos-url"><i class="fa fa-brands fa-apple"></i> <span>Mac M-series<small>M1 or newer, -arm64.zip</small></span></label>
                <input type="url" name="macos_url" id="arl-f-macos-url" value="{{ old('macos_url') }}" placeholder="Paste link here, https://...">
                @error('macos_url')<p class="arl-field-err">{{ $message }}</p>@enderror
              </div>
              <div class="arl-link">
                <label for="arl-f-macos-intel-url"><i class="fa fa-brands fa-apple"></i> <span>Mac Intel<small>Older Macs, -x64.zip</small></span></label>
                <input type="url" name="macos_intel_url" id="arl-f-macos-intel-url" value="{{ old('macos_intel_url') }}" placeholder="Paste link here, https://...">
                @error('macos_intel_url')<p class="arl-field-err">{{ $message }}</p>@enderror
              </div>
              <div class="arl-link">
                <label for="arl-f-linux-url"><i class="fa fa-brands fa-linux"></i> <span>Linux<small>File ends with .AppImage</small></span></label>
                <input type="url" name="linux_url" id="arl-f-linux-url" value="{{ old('linux_url') }}" placeholder="Paste link here, https://...">
                @error('linux_url')<p class="arl-field-err">{{ $message }}</p>@enderror
              </div>
            </div>
          </div>
        </div>

      </div>
      <div class="arl-modal-foot">
        <button type="button" class="arl-cancel-btn" id="arl-modal-cancel">Cancel</button>
        <button type="submit" class="arl-submit-btn" id="arl-submit-btn">
          <i class="fa fa-rocket" id="arl-submit-icon"></i> <span id="arl-submit-label">{{ $arlIsEditReopen ? 'Save Changes' : 'Publish Release' }}</span>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  var modal      = document.getElementById('arl-modal');
  var backdrop   = document.getElementById('arl-modal-backdrop');
  var closeBtn   = document.getElementById('arl-modal-close');
  var cancelBtn  = document.getElementById('arl-modal-cancel');
  var openBtn    = document.getElementById('arl-open-create');
  var form       = document.getElementById('arl-form');
  var methodEl   = document.getElementById('arl-form-method');
  var releaseIdEl= document.getElementById('arl-form-release-id');
  var title      = document.getElementById('arl-modal-title');
  var sub        = document.getElementById('arl-modal-sub');
  var submitLabel= document.getElementById('arl-submit-label');
  var submitIcon = document.getElementById('arl-submit-icon');

  var appEl         = document.getElementById('arl-f-app');
  var currentApp    = @json($app);
  var defaultVersion = { main: '5.0.0', lite: '1.0.0' };
  var versionEl     = document.getElementById('arl-f-version');
  var releaseDateEl = document.getElementById('arl-f-release-date');
  var channelEl     = document.getElementById('arl-f-channel');
  var isLatestEl    = document.getElementById('arl-f-is-latest');
  var isMandatoryEl = document.getElementById('arl-f-is-mandatory');
  var notifyEl      = document.getElementById('arl-f-notify');
  var notifyField   = document.getElementById('arl-notify-field');
  var notesEl       = document.getElementById('arl-f-notes');
  var windowsEl     = document.getElementById('arl-f-windows-url');
  var macosEl       = document.getElementById('arl-f-macos-url');
  var macosIntelEl  = document.getElementById('arl-f-macos-intel-url');
  var linuxEl       = document.getElementById('arl-f-linux-url');

  function openModal() { modal.classList.add('is-open'); modal.querySelector('.arl-modal-body').scrollTop = 0; document.body.style.overflow = 'hidden'; }
  function closeModal() { modal.classList.remove('is-open'); document.body.style.overflow = ''; }

  function setCreateMode() {
    methodEl.value = 'POST';
    releaseIdEl.value = '';
    form.action = '{{ route('admin.releases.store') }}';
    title.textContent = 'New Release';
    sub.textContent = 'Publish a new desktop app version.';
    submitLabel.textContent = 'Publish Release';
    submitIcon.className = 'fa fa-rocket';

    appEl.value = currentApp;
    versionEl.value = defaultVersion[currentApp] || '1.0.0';
    releaseDateEl.value = new Date().toISOString().slice(0, 10);
    channelEl.value = 'stable';
    isLatestEl.checked = true;
    isMandatoryEl.checked = false;
    notifyField.style.display = '';
    notifyEl.checked = true;
    notesEl.value = '';
    windowsEl.value = '';
    macosEl.value = '';
    macosIntelEl.value = '';
    linuxEl.value = '';
  }

  openBtn.addEventListener('click', function () { setCreateMode(); openModal(); });
  // Switching app while creating: swap the untouched default version too (5.0.0 ↔ 1.0.0)
  appEl.addEventListener('change', function () {
    if (methodEl.value !== 'POST') return;
    var isDefault = Object.keys(defaultVersion).some(function (k) { return defaultVersion[k] === versionEl.value; });
    if (isDefault) versionEl.value = defaultVersion[appEl.value] || versionEl.value;
  });
  closeBtn.addEventListener('click', closeModal);
  cancelBtn.addEventListener('click', closeModal);
  backdrop.addEventListener('click', closeModal);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
  });

  document.querySelectorAll('.arl-edit-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-id');

      methodEl.value = 'PUT';
      releaseIdEl.value = id;
      form.action = '{{ url('/admin/releases') }}/' + id;
      title.textContent = 'Edit Release';
      sub.textContent = 'Update v' + btn.getAttribute('data-version') + '.';
      submitLabel.textContent = 'Save Changes';
      submitIcon.className = 'fa fa-floppy-disk';

      appEl.value = btn.getAttribute('data-app');
      versionEl.value = btn.getAttribute('data-version');
      releaseDateEl.value = btn.getAttribute('data-release-date');
      channelEl.value = btn.getAttribute('data-channel');
      isLatestEl.checked = btn.getAttribute('data-is-latest') === '1';
      isMandatoryEl.checked = btn.getAttribute('data-is-mandatory') === '1';
      // Already announced releases can't be emailed again.
      notifyField.style.display = btn.getAttribute('data-notified') === '1' ? 'none' : '';
      notifyEl.checked = false;
      notesEl.value = btn.getAttribute('data-notes');
      windowsEl.value = btn.getAttribute('data-windows-url');
      macosEl.value = btn.getAttribute('data-macos-url');
      macosIntelEl.value = btn.getAttribute('data-macos-intel-url');
      linuxEl.value = btn.getAttribute('data-linux-url');

      openModal();
    });
  });
})();
</script>
@endsection
