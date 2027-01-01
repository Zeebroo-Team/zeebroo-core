'use strict';

const path = require('path');
const fs   = require('fs');
const { app, BrowserWindow, ipcMain, dialog, shell, clipboard, nativeImage } = require('electron');
const { API_BASE_URL } = require('./config');
const { createOffline } = require('./offline');

let CONFIG_PATH;

function getConfigPath() {
  if (!CONFIG_PATH) CONFIG_PATH = path.join(app.getPath('userData'), 'config.json');
  return CONFIG_PATH;
}

function loadConfig() {
  try {
    const p = getConfigPath();
    if (fs.existsSync(p)) return JSON.parse(fs.readFileSync(p, 'utf8'));
  } catch (_) {}
  return {
    device_name: 'pos-desktop-1',
    token: null,
    business_id: null,
    branch_id: null,
    dark_mode: false,
    pos_layout: 'default', // 'default' | 'touch' (Touch POS layout)
  };
}

function saveConfig(data) {
  fs.writeFileSync(getConfigPath(), JSON.stringify(data, null, 2), 'utf8');
}

let mainWindow;
let editorWindow       = null;
let editorDesign       = null;
let automationWindow   = null;
let kdsWindow          = null;
let config;

function createWindow() {
  const alreadyLoggedIn = !!(config.token && config.business_id);
  authNarrow = !alreadyLoggedIn;

  mainWindow = new BrowserWindow({
    width:     alreadyLoggedIn ? 1280 : 440,
    height:    alreadyLoggedIn ? 800  : 720,
    minWidth:  alreadyLoggedIn ? 960  : 440,
    minHeight: alreadyLoggedIn ? 600  : 720,
    resizable: alreadyLoggedIn,
    center: true,
    frame: false,
    backgroundColor: config.dark_mode ? '#1a1a2e' : '#f0f2f5',
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
    },
    show: false,
  });

  mainWindow.loadFile(path.join(__dirname, 'renderer', 'index.html'));

  mainWindow.once('ready-to-show', () => {
    mainWindow.show();
  });

  // A Google sign-in link that arrived while the window was (re)loading.
  mainWindow.webContents.on('did-finish-load', () => {
    if (!queuedGoogleResult) return;
    const payload = queuedGoogleResult;
    queuedGoogleResult = null;
    // Give app.js a moment to register its listener after the DOM loads.
    setTimeout(() => mainWindow?.webContents.send('google-auth-result', payload), 500);
  });

  // Grant microphone permission for the Voice Listening Worker (Web Speech API).
  // Without this handler Electron denies 'media' by default, causing SpeechRecognition
  // to fire onerror:'not-allowed' and stop immediately.
  mainWindow.webContents.session.setPermissionRequestHandler((_wc, permission, callback) => {
    callback(permission === 'media');
  });
  mainWindow.webContents.session.setPermissionCheckHandler((_wc, permission) => {
    return permission === 'media';
  });

  mainWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[renderer:${prefix}] ${msg}`);
  });

  mainWindow.on('maximize',   () => mainWindow.webContents.send('window-state', 'maximized'));
  mainWindow.on('unmaximize', () => mainWindow.webContents.send('window-state', 'normal'));
  mainWindow.on('closed', () => { mainWindow = null; });
}

// ── Deep-link: socibiz://auth?token=…&business_id=… ─────────────────────
//            or socibiz://payment?status=success|cancel|failed&payment_id=… ─
// Running unpackaged (`electron .` via scripts/start.js), Electron sets
// process.defaultApp — without passing execPath + the app dir explicitly,
// Windows registers the protocol as bare "electron.exe %1", so the OS hands
// the socibiz:// URL to Electron as if it were the app path to launch
// ("Unable to find Electron app at ...socibiz:\..."). Packaged builds don't
// need this — the installer's own exe path is already correct.
if (process.defaultApp) {
  if (process.argv.length >= 2) {
    app.setAsDefaultProtocolClient('socibiz', process.execPath, [path.resolve(process.argv[1])]);
  }
} else {
  app.setAsDefaultProtocolClient('socibiz');
}

// ── Google sign-in (system browser → socibiz://oauth?code=…&state=…) ─────
// The renderer asks main to start; main makes a random `state`, opens
// {web}/auth/google/desktop?state=… in the default browser, and remembers the
// state. When the browser hands back socibiz://oauth, only a link carrying that
// same state is forwarded to the renderer, which swaps code + state for a token
// at POST /auth/google/exchange. The token itself never travels in a URL.
const crypto = require('crypto');
const GOOGLE_STATE_TTL_MS = 10 * 60 * 1000;
let pendingGoogleState = null;   // { state, at }
let queuedGoogleResult = null;   // deep link that arrived before the renderer was ready

function webBaseUrl() {
  return API_BASE_URL.replace(/\/+$/, '').replace(/\/api\/v1\/pos$/, '');
}

function rememberGoogleState(state) {
  pendingGoogleState = { state, at: Date.now() };
  // Also on disk, so a link that cold-launches the app (app was closed) still matches.
  try {
    const c = loadConfig();
    c.google_oauth_state = pendingGoogleState;
    saveConfig(c);
    if (config) config.google_oauth_state = pendingGoogleState;
  } catch (_) {}
}

function takeGoogleState() {
  let pending = pendingGoogleState;
  if (!pending) {
    try { pending = loadConfig().google_oauth_state || null; } catch (_) {}
  }
  pendingGoogleState = null;
  try {
    const c = loadConfig();
    if (c.google_oauth_state) { delete c.google_oauth_state; saveConfig(c); }
    if (config) delete config.google_oauth_state;
  } catch (_) {}
  if (!pending || Date.now() - pending.at > GOOGLE_STATE_TTL_MS) return null;
  return pending.state;
}

function sendGoogleResult(payload) {
  if (mainWindow && !mainWindow.webContents.isLoading()) {
    if (mainWindow.isMinimized()) mainWindow.restore();
    mainWindow.focus();
    mainWindow.webContents.send('google-auth-result', payload);
  } else {
    queuedGoogleResult = payload;
    if (!mainWindow && app.isReady()) createWindow();
  }
}

function handleGoogleDeepLink(parsed) {
  const state = parsed.searchParams.get('state') || '';
  const code  = parsed.searchParams.get('code');
  const error = parsed.searchParams.get('error');
  const expected = takeGoogleState();
  const matches = !!expected && state.length === expected.length
    && crypto.timingSafeEqual(Buffer.from(state), Buffer.from(expected));

  if (!matches) {
    sendGoogleResult({ error: 'This Google sign-in was not started from this app or has expired. Please try again.' });
    return;
  }
  if (error || !code) {
    sendGoogleResult({ error: error || 'Google sign-in did not complete. Please try again.' });
    return;
  }
  sendGoogleResult({ code, state });
}

ipcMain.handle('google-sign-in-start', async () => {
  const state = crypto.randomBytes(32).toString('hex');
  rememberGoogleState(state);
  const url = `${webBaseUrl()}/auth/google/desktop?state=${encodeURIComponent(state)}`;
  try {
    await shell.openExternal(url);
    return { ok: true };
  } catch (e) {
    return { ok: false, message: e.message };
  }
});

function handleDeepLink(url) {
  try {
    const parsed = new URL(url);
    if (parsed.host === 'payment') { handlePaymentDeepLink(parsed); return; }
    if (parsed.host === 'oauth')   { handleGoogleDeepLink(parsed); return; }
    if (parsed.host !== 'auth') return;
    const token      = parsed.searchParams.get('token');
    const businessId = parsed.searchParams.get('business_id');
    if (!token) return;
    config = loadConfig();
    config.token       = token;
    config.business_id = businessId ? Number(businessId) : (config.business_id ?? null);
    config.branch_id   = config.branch_id ?? null;
    saveConfig(config);
    if (mainWindow) {
      if (mainWindow.isMinimized()) mainWindow.restore();
      mainWindow.focus();
      mainWindow.webContents.reload();
    } else {
      createWindow();
    }
  } catch (e) { console.error('[deep-link]', e); }
}

// Fired after the user finishes (or cancels) Stripe Checkout in the system
// browser during desktop signup. The wizard is sitting on a "waiting for
// payment" screen with in-memory state that a reload would destroy, so this
// just forwards the result to the renderer via IPC instead of reloading —
// app.js re-verifies the actual payment status against the API before
// trusting it. If the app isn't open, the account/token were already saved
// to config at registration time, so a normal boot logs the user straight in.
function handlePaymentDeepLink(parsed) {
  const status    = parsed.searchParams.get('status');
  const paymentId = parsed.searchParams.get('payment_id');
  if (mainWindow) {
    if (mainWindow.isMinimized()) mainWindow.restore();
    mainWindow.focus();
    mainWindow.webContents.send('payment-deep-link', {
      status,
      paymentId: paymentId ? Number(paymentId) : null,
    });
  } else {
    createWindow();
  }
}

app.on('open-url', (event, url) => { event.preventDefault(); handleDeepLink(url); });

const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', (_event, argv) => {
    const deepUrl = argv.find(a => a.startsWith('socibiz://'));
    if (deepUrl) handleDeepLink(deepUrl);
    if (mainWindow) { if (mainWindow.isMinimized()) mainWindow.restore(); mainWindow.focus(); }
  });
}

app.whenReady().then(() => {
  config = loadConfig();
  // Cold-launch deep link (Windows/Linux passes URL as argv)
  if (process.platform !== 'darwin') {
    const deepUrl = process.argv.find(a => a.startsWith('socibiz://'));
    if (deepUrl) {
      try {
        const p = new URL(deepUrl);
        if (p.host === 'oauth') {
          // Queued; delivered once the window has loaded (see createWindow).
          handleGoogleDeepLink(p);
          if (!mainWindow) createWindow();
          return;
        }
        const token = p.searchParams.get('token');
        if (token) {
          config.token       = token;
          config.business_id = p.searchParams.get('business_id') ? Number(p.searchParams.get('business_id')) : (config.business_id ?? null);
          saveConfig(config);
        }
      } catch (_) {}
    }
  }
  createWindow();
});
app.on('window-all-closed', () => { if (process.platform !== 'darwin') app.quit(); });
app.on('activate', () => { if (!mainWindow) createWindow(); });

// IPC: renderer requests current app version
ipcMain.handle('app-version', () => app.getVersion());

// ── Window controls ───────────────────────────────────────────────────────
ipcMain.on('window-minimize',  () => mainWindow?.minimize());
// True while the auth window is in its fixed 440x720 sign-in size.
let authNarrow = false; // set in createWindow()

ipcMain.on('window-maximize',  () => {
  if (!mainWindow) return;
  if (mainWindow.isMaximized()) {
    mainWindow.unmaximize();
    if (authNarrow) mainWindow.setResizable(false);
  } else {
    // The narrow sign-in window is non-resizable, which blocks maximize on Windows.
    mainWindow.setResizable(true);
    mainWindow.maximize();
  }
});
ipcMain.on('window-close',     () => mainWindow?.close());
ipcMain.on('window-fullscreen',(_e, flag) => mainWindow?.setFullScreen(flag));

// setSize is ignored while maximized, so leave maximized state before resizing.
function leaveMaximized() {
  if (mainWindow?.isMaximized()) mainWindow.unmaximize();
}

ipcMain.on('window-expand', () => {
  if (!mainWindow) return;
  authNarrow = false;
  leaveMaximized();
  mainWindow.setResizable(true);
  mainWindow.setMinimumSize(960, 600);
  mainWindow.setSize(1280, 820, true);
  mainWindow.center();
});

ipcMain.on('window-wide-auth', () => {
  if (!mainWindow) return;
  authNarrow = false;
  leaveMaximized();
  mainWindow.setResizable(true);
  mainWindow.setMinimumSize(900, 680);
  mainWindow.setSize(1000, 740, true);
  mainWindow.center();
});

ipcMain.on('window-narrow-auth', () => {
  if (!mainWindow) return;
  authNarrow = true;
  leaveMaximized();
  mainWindow.setMinimumSize(440, 720);
  mainWindow.setSize(440, 720, true);
  mainWindow.setResizable(false);
  mainWindow.center();
});

// ── Config ────────────────────────────────────────────────────────────────
// Always include the compiled-in API URL so the renderer can display/debug it
ipcMain.handle('config-get', () => ({ ...config, api_base_url: API_BASE_URL, app_version: app.getVersion() }));
ipcMain.handle('open-external', (_e, url) => shell.openExternal(url));
// navigator.clipboard is blocked by the permission handler above (only 'media' is granted),
// so renderer code copies via this IPC bridge to Electron's native clipboard instead.
ipcMain.handle('clipboard-write-text', (_e, text) => clipboard.writeText(String(text ?? '')));
ipcMain.handle('check-for-update', () => new Promise(resolve => {
  const https = require('https');
  const http  = require('http');
  const origin = new URL(API_BASE_URL).origin;
  const url    = new URL(origin + '/api/releases/latest');
  const lib   = url.protocol === 'https:' ? https : http;
  lib.get(url.toString(), { headers: { Accept: 'application/json' } }, res => {
    let d = '';
    res.on('data', c => { d += c; });
    res.on('end', () => {
      try { resolve({ status: res.statusCode, body: JSON.parse(d) }); }
      catch (_) { resolve({ status: res.statusCode, body: null }); }
    });
  }).on('error', () => resolve({ status: 0, body: null }));
}));

// ── Update download with progress ─────────────────────────────────────────
ipcMain.handle('download-update', async (_e, { url, filename }) => {
  const https = require('https');
  const http  = require('http');

  const dest = path.join(app.getPath('downloads'), filename);

  return new Promise((resolve) => {
    const file = fs.createWriteStream(dest);

    function fetch(currentUrl, redirectsLeft) {
      const lib = currentUrl.startsWith('https') ? https : http;

      const request = lib.get(currentUrl, (res) => {
        if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location) {
          if (redirectsLeft <= 0) {
            file.close(() => fs.unlink(dest, () => {}));
            resolve({ error: 'Too many redirects' });
            return;
          }
          // Follow redirect on the same request/promise
          const nextUrl = new URL(res.headers.location, currentUrl).toString();
          fetch(nextUrl, redirectsLeft - 1);
          return;
        }

        if (res.statusCode >= 400) {
          file.close(() => fs.unlink(dest, () => {}));
          resolve({ error: `Server responded with ${res.statusCode}` });
          return;
        }

        const total = parseInt(res.headers['content-length'] || '0', 10);
        let received = 0;
        res.on('data', chunk => {
          received += chunk.length;
          if (total > 0) {
            const pct = Math.round((received / total) * 100);
            _e.sender.send('download-progress', pct);
          }
          file.write(chunk);
        });
        res.on('end', () => {
          file.end();
          resolve({ path: dest });
        });
      });

      request.on('error', (err) => {
        file.close(() => fs.unlink(dest, () => {}));
        resolve({ error: err.message });
      });
    }

    fetch(url, 5);
  });
});

ipcMain.handle('open-path', (_e, filePath) => shell.openPath(filePath));
ipcMain.handle('show-in-folder', (_e, filePath) => shell.showItemInFolder(filePath));
ipcMain.handle('app-quit', () => app.quit());
ipcMain.handle('restart-app', () => { app.relaunch(); app.exit(0); });
ipcMain.handle('config-set', (_e, patch) => {
  config = { ...config, ...patch };
  saveConfig(config);
  if (patch?.kitchen_display) {
    kdsSyncAwake();
    if (kdsOpen()) kdsWindow.webContents.send('kds-message', { type: 'local', local: config.kitchen_display });
  }
  return config;
});

// ── Receipt printing ──────────────────────────────────────────────────────
ipcMain.handle('print-receipt', (e) => {
  const win = BrowserWindow.fromWebContents(e.sender);
  if (!win) return { success: false };
  return new Promise(resolve => {
    win.webContents.print(
      { silent: false, printBackground: false },
      (success, failureReason) => resolve({ success, failureReason: failureReason || null })
    );
  });
});

// ── Thermal printer support ───────────────────────────────────────────────
ipcMain.handle('get-printers', async (e) => {
  const win = BrowserWindow.fromWebContents(e.sender);
  if (!win) return [];
  try {
    const list = await win.webContents.getPrintersAsync();
    return list.map(p => ({
      name:        p.name,
      displayName: p.displayName || p.name,
      isDefault:   p.isDefault || false,
    }));
  } catch (_) { return []; }
});

ipcMain.handle('get-printer-config', () => {
  config = loadConfig();
  const tp = config.thermalPrinter || {};
  return {
    name:        tp.name || '',
    silent:      tp.silent !== false,
    paperWidth:  tp.paperWidth || 80,
    mode:        tp.mode || 'escpos',
    showPreview: tp.showPreview !== false,
  };
});

ipcMain.handle('set-printer-config', (_e, cfg) => {
  config = loadConfig();
  config.thermalPrinter = {
    name:       String(cfg.name       || ''),
    silent:     cfg.silent !== false,
    paperWidth: cfg.paperWidth === 58 ? 58 : 80,
    mode:       cfg.mode === 'html' ? 'html' : 'escpos',
    showPreview: cfg.showPreview !== false,
  };
  saveConfig(config);
  return true;
});

// User-set receipt margins (mm) from the Receipt Layout Editor — each side clamped to 0–20.
const RECEIPT_MARGIN_MAX_MM = 20;
function _receiptMargins(m = {}) {
  const v = (x) => Math.min(RECEIPT_MARGIN_MAX_MM, Math.max(0, parseFloat(x) || 0));
  return { top: v(m.top), right: v(m.right), bottom: v(m.bottom), left: v(m.left) };
}

// Printer's default code page is plain ASCII — swap common typographic characters
// for ASCII look-alikes so they don't print as '?'.
const _ESCPOS_ASCII = {
  '—': '-', '–': '-', '−': '-', '‘': "'", '’': "'",
  '“': '"', '”': '"', '•': '*', '…': '...', ' ': ' ', '×': 'x',
};
function _escposAscii(s) {
  return String(s || '').replace(/[—–−‘’“”•… ×]/g, (ch) => _ESCPOS_ASCII[ch]);
}

// ── Receipt logo → 1-bit raster for ESC/POS (GS v 0) ─────────────────────────
// Same footprint as the HTML receipt's logo (max 100×48 CSS px ≈ 26×13 mm at 203 dpi),
// scaled by the Logo size setting (50–300 %) and capped to the print head width.
const LOGO_MAX_W_DOTS = 208;
const LOGO_MAX_H_DOTS = 104;

async function _loadLogoRaster(url, sizePct = 100, maxWidthDots = 576) {
  if (!url) return null;
  try {
    let buf;
    if (url.startsWith('data:')) {
      buf = Buffer.from(url.slice(url.indexOf(',') + 1), 'base64');
    } else {
      const abs = /^https?:\/\//i.test(url) ? url : new URL(url, API_BASE_URL).href;
      const res = await fetch(abs);
      if (!res.ok) return null;
      buf = Buffer.from(await res.arrayBuffer());
    }
    let img = nativeImage.createFromBuffer(buf);  // PNG / JPEG
    if (img.isEmpty()) return null;

    const pct   = Number.isFinite(parseFloat(sizePct)) ? Math.min(300, Math.max(50, parseFloat(sizePct))) : 100;
    const maxW  = Math.min(maxWidthDots, Math.round(LOGO_MAX_W_DOTS * pct / 100));
    const maxH  = Math.round(LOGO_MAX_H_DOTS * pct / 100);
    const src   = img.getSize();
    const scale = Math.min(1, maxW / src.width, maxH / src.height);
    const w     = Math.max(1, Math.round(src.width  * scale));
    const h     = Math.max(1, Math.round(src.height * scale));
    img = img.resize({ width: w, height: h, quality: 'best' });

    const size = img.getSize();
    const bgra = img.toBitmap();  // BGRA, row-major
    if (bgra.length < size.width * size.height * 4) return null;

    const bytesPerRow = Math.ceil(size.width / 8);
    const bits = Buffer.alloc(bytesPerRow * size.height);
    for (let y = 0; y < size.height; y++) {
      for (let x = 0; x < size.width; x++) {
        const i = (y * size.width + x) * 4;
        const a = bgra[i + 3] / 255;
        // Composite onto white paper, then threshold the luminance
        const lum = (0.114 * bgra[i] + 0.587 * bgra[i + 1] + 0.299 * bgra[i + 2]) * a + 255 * (1 - a);
        if (lum < 160) bits[y * bytesPerRow + (x >> 3)] |= 0x80 >> (x & 7);
      }
    }
    return { width: size.width, height: size.height, bytesPerRow, bits };
  } catch (_) {
    return null;  // a broken logo must never block the receipt
  }
}

// ── ESC/POS builder — pure Node.js, no native modules ────────────────────────
function _escposBuffer(receipt, paperWidth, margins = {}, logo = null) {
  // Font A is 12 dots wide (1.5 mm at 203 dpi): 80mm heads print 576 dots (48 cols), 58mm heads 384 dots (32 cols)
  const MM_PER_COL = 1.5;
  const DOTS_PER_MM = 8;
  const mg   = _receiptMargins(margins);
  const LPAD = Math.round(mg.left  / MM_PER_COL);  // left margin, in columns
  const RPAD = Math.round(mg.right / MM_PER_COL);  // right margin, in columns
  const COL  = Math.max(20, (paperWidth === 58 ? 32 : 48) - LPAD - RPAD);
  const QTYF = 4;                              // qty column
  const PRCF = paperWidth === 58 ?  0 : 10;  // price column (skipped on 58mm)
  const TOTF = paperWidth === 58 ? 12 : 10;  // total column
  const NAMW = Math.max(6, COL - QTYF - PRCF - TOTF);  // item name column takes what's left

  const buf = [];
  const push    = (...b)  => buf.push(...b);
  const text    = (s) => {
    for (const ch of _escposAscii(s)) {
      const c = ch.charCodeAt(0);
      buf.push(c < 128 ? c : 0x3F);  // remaining non-ASCII → '?'
    }
  };
  const println = (s = '') => { text(' '.repeat(LPAD) + s); push(0x0A); };

  // ESC/POS commands
  // Centering is done with spaces (ctr) inside the margin-reduced width, so the printer
  // always stays left-aligned — ESC a 1 would re-centre the already padded line.
  const alignL  = () => push(0x1B, 0x61, 0x00);
  const alignC  = alignL;
  const boldOn  = () => push(0x1B, 0x45, 0x01);
  const boldOff = () => push(0x1B, 0x45, 0x00);
  const feed    = (n = 1) => push(0x1B, 0x64, n);
  const feedMm  = (mm) => { const d = Math.round(mm * DOTS_PER_MM); if (d > 0) push(0x1B, 0x4A, Math.min(255, d)); };
  const cut     = ()       => push(0x1D, 0x56, 0x42, 0x03);  // partial cut + 3-line feed

  // Layout helpers
  const line  = () => println('-'.repeat(COL));
  const dline = () => println('='.repeat(COL));
  const ctr   = (s) => {
    s = String(s || '').slice(0, COL);
    const pad = Math.max(0, Math.floor((COL - s.length) / 2));
    return ' '.repeat(pad) + s;
  };
  const rowLR = (left, right) => {
    left  = String(left  || '');
    right = String(right || '');
    const gap = COL - left.length - right.length;
    if (gap <= 0) {
      println(left.slice(0, Math.max(0, COL - right.length - 1)) + ' ' + right);
    } else {
      println(left + ' '.repeat(gap) + right);
    }
  };

  // ── Build receipt ──────────────────────────────────────────────────────────
  push(0x1B, 0x40);  // ESC @ — initialize printer
  feedMm(mg.top);

  // 1-bit raster image ({ width, height, bytesPerRow, bits }), centred inside the margins
  // by left-padding each raster row with blank bytes (GS v 0)
  const headDots = paperWidth === 58 ? 384 : 576;
  const raster = (img) => {
    const areaL    = LPAD * 12;
    const areaW    = headDots - LPAD * 12 - RPAD * 12;
    const padBytes = Math.max(0, Math.floor((areaL + Math.max(0, (areaW - img.width) / 2)) / 8));
    const rowBytes = Math.min(Math.ceil(headDots / 8), padBytes + img.bytesPerRow);
    const copy     = rowBytes - padBytes;
    push(0x1D, 0x76, 0x30, 0x00, rowBytes & 0xFF, rowBytes >> 8, img.height & 0xFF, img.height >> 8);
    for (let y = 0; y < img.height; y++) {
      for (let p = 0; p < padBytes; p++) buf.push(0);
      for (let b = 0; b < copy; b++) buf.push(img.bits[y * img.bytesPerRow + b]);
    }
  };

  // Logo
  if (logo) {
    raster(logo);
    const gap = Math.min(20, Math.max(0, parseFloat(receipt.logoGap)));
    feedMm(Number.isFinite(gap) ? gap : 2);
  }

  // Header
  if (receipt.businessName) {
    alignC(); boldOn();
    println(ctr(receipt.businessName));
    boldOff();
  }
  if (receipt.address) {
    alignC();
    for (const l of receipt.address.split('\n')) {
      if (l.trim()) println(ctr(l.trim()));
    }
  }
  if (receipt.header) { alignC(); println(ctr(receipt.header)); }

  alignL(); line();

  // Document title, e.g. a repair job ticket: "JOB TICKET - CUSTOMER COPY"
  if (receipt.title) {
    alignC(); boldOn(); println(ctr(String(receipt.title))); boldOff();
    alignL(); line();
  }

  // Large number at double width and height, e.g. a restaurant order number on the customer copy
  if (receipt.bigNumber) {
    const big = _escposAscii(String(receipt.bigNumber)).replace(/[^\x20-\x7E]/g, '').slice(0, Math.floor(COL / 2));
    const pad = Math.max(0, Math.floor((COL - big.length * 2) / 2));
    text(' '.repeat(LPAD + pad));
    push(0x1D, 0x21, 0x11); boldOn();
    text(big);
    boldOff(); push(0x1D, 0x21, 0x00, 0x0A);
    line();
  }

  // Metadata
  rowLR(receipt.numberLabel || 'Receipt No.:', String(receipt.saleNumber || ''));
  // Printed while offline: the number on the customer's first receipt
  if (receipt.offlineRef) rowLR('Offline No.:', String(receipt.offlineRef));
  rowLR('Date:',        String(receipt.date        || ''));
  if (receipt.customer) rowLR('Customer:', String(receipt.customer));
  if (receipt.cashier)  rowLR('Cashier:',  String(receipt.cashier));
  // Extra label / value rows (job ticket: phone, device details, promised date…)
  for (const row of (receipt.extraRows || [])) {
    const label = String(row[0] || '') + ':';
    const value = String(row[1] ?? '');
    if (label.length + value.length + 1 <= COL) rowLR(label, value);
    else { println(label.slice(0, COL)); for (let i = 0; i < value.length; i += COL - 2) println('  ' + value.slice(i, i + COL - 2)); }
  }

  line();

  // CODE128 barcode (GS k, function B), centred, with the text printed under it
  const barcode = (data) => {
    const s = _escposAscii(String(data || '')).replace(/[^\x20-\x7E]/g, '').slice(0, 60);
    if (!s) return;
    push(0x1B, 0x61, 0x01);                       // centre (the code is one block, not a padded text line)
    push(0x1D, 0x68, 60);                         // height in dots
    push(0x1D, 0x77, paperWidth === 58 ? 2 : 3);  // module width
    push(0x1D, 0x48, 0x02);                       // human-readable text below
    const payload = '{B' + s;
    push(0x1D, 0x6B, 73, payload.length);
    for (const ch of payload) push(ch.charCodeAt(0));
    push(0x0A);
    alignL();
  };

  // QR code as a raster image, so it prints on any ESC/POS printer (not every model has
  // the native GS ( k QR command). qr: { size: n, dark: '0101…' (n × n, row-major), text }
  const qrCode = (qr) => {
    const n = parseInt(qr?.size, 10);
    const dark = String(qr?.dark || '');
    if (!n || n < 21 || n > 177 || dark.length !== n * n) return;
    // ≈21 / 26 mm at 8 dots per mm, times the size % set in the layout editor (50–200),
    // never wider than the printable area inside the margins
    const scale  = Math.min(2, Math.max(0.5, (parseFloat(qr.sizePct) || 100) / 100));
    const areaW  = headDots - LPAD * 12 - RPAD * 12;
    const target = Math.min(areaW, Math.round((paperWidth === 58 ? 168 : 208) * scale));
    const m = Math.max(2, Math.min(16, Math.floor(target / n)));
    const width = n * m;
    const bytesPerRow = Math.ceil(width / 8);
    const bits = Buffer.alloc(bytesPerRow * width);
    for (let r = 0; r < n; r++) {
      for (let c = 0; c < n; c++) {
        if (dark.charCodeAt(r * n + c) !== 49) continue;     // '1'
        for (let dy = 0; dy < m; dy++) {
          const row = (r * m + dy) * bytesPerRow;
          for (let dx = 0; dx < m; dx++) {
            const x = c * m + dx;
            bits[row + (x >> 3)] |= 0x80 >> (x & 7);
          }
        }
      }
    }
    feedMm(2);
    raster({ width, height: width, bytesPerRow, bits });
    feedMm(1);
    const txt = _escposAscii(String(qr.text || '')).trim();
    for (let i = 0; i < txt.length; i += COL) { alignC(); println(ctr(txt.slice(i, i + COL))); }
  };

  // A ticket (repair job intake) has no item table: free text lines, a few totals and a barcode.
  if (receipt.ticket) {
    for (const l of (receipt.ticketLines || [])) {
      const txt = String(l || '');
      if (!txt) { println(''); continue; }
      for (let i = 0; i < txt.length; i += COL) println(txt.slice(i, i + COL));
    }
    const tMoney = (amount) => {
      const num = parseFloat(amount || 0).toFixed(2);
      if (!receipt.currency) return num;
      return receipt.currencyPosition === 'before' ? `${receipt.currency} ${num}` : `${num} ${receipt.currency}`;
    };
    if ((receipt.ticketTotals || []).length) {
      line();
      for (const [label, amount, bold] of receipt.ticketTotals) {
        if (bold) boldOn();
        rowLR(String(label) + (amount === '' ? '' : ':'), typeof amount === 'number' ? tMoney(amount) : String(amount ?? ''));
        if (bold) boldOff();
      }
    }
    if (receipt.barcode) { feed(1); barcode(receipt.barcode); }
    feed(1);
    alignC(); boldOn();
    for (const l of String(receipt.footer || '').split('\n')) println(ctr(l));
    boldOff();
    feed(3);
    feedMm(mg.bottom);
    cut();
    return Buffer.from(buf);
  }

  // Items header
  const ih = 'ITEM'.padEnd(NAMW) + 'QTY'.padStart(QTYF) +
             (PRCF ? 'PRICE'.padStart(PRCF) : '') + 'TOTAL'.padStart(TOTF);
  boldOn(); println(ih.slice(0, COL)); boldOff();
  line();

  for (const item of (receipt.items || [])) {
    const name  = String(item.name || '').slice(0, NAMW).padEnd(NAMW);
    const qtyN  = parseFloat(item.qty) || 0;
    const qty   = (qtyN % 1 === 0 ? String(Math.round(qtyN)) : qtyN.toFixed(2)).padStart(QTYF);
    const price = PRCF ? parseFloat(item.price).toFixed(2).padStart(PRCF) : '';
    const total = parseFloat(item.total).toFixed(2).padStart(TOTF);
    println((name + qty + price + total).slice(0, COL));
    if (parseFloat(item.discount) > 0) {
      const was = item.origPrice != null ? 'Was ' + parseFloat(item.origPrice).toFixed(2) + ' ' : '';
      const pct = parseFloat(item.discountPct) > 0 ? '-' + item.discountPct + '% ' : '';
      const save = 'Save ' + parseFloat(item.discount).toFixed(2);
      const one  = '  ' + was + pct + save;
      if (one.length <= COL) println(one);
      else { println(('  ' + was + pct).trimEnd().slice(0, COL)); println(('  ' + save).slice(0, COL)); }
    }
  }

  line();

  // Totals
  const money = (amount) => {
    const num = parseFloat(amount || 0).toFixed(2);
    if (!receipt.currency) return num;
    return receipt.currencyPosition === 'before' ? `${receipt.currency} ${num}` : `${num} ${receipt.currency}`;
  };
  rowLR('Subtotal:', money(receipt.subtotal));
  if (parseFloat(receipt.discount) > 0) {
    const dl = 'Discount' + (receipt.discountPct ? ' (' + receipt.discountPct + '%)' : '') + ':';
    rowLR(dl, '-' + money(receipt.discount));
  }
  if (parseFloat(receipt.couponDiscount) > 0.005) {
    rowLR('Coupon' + (receipt.couponCode ? ' ' + receipt.couponCode : '') + ':', '-' + money(receipt.couponDiscount));
  }
  for (const tax of (receipt.taxes || [])) {
    rowLR(String(tax.name) + ':', '+' + money(tax.amount));
  }

  dline();
  boldOn();
  rowLR('TOTAL:', money(receipt.total));
  boldOff();

  if (parseFloat(receipt.giftCardAmount) > 0.005) {
    rowLR('Gift card' + (receipt.giftCardCode ? ' ' + receipt.giftCardCode : '') + ':', '-' + money(receipt.giftCardAmount));
    if (receipt.giftCardBalance != null) rowLR('Gift card balance:', money(receipt.giftCardBalance));
  }
  // Repair job advance paid when the job was taken in
  if (parseFloat(receipt.jobAdvanceAmount) > 0.005) {
    rowLR('Advance paid:', '-' + money(receipt.jobAdvanceAmount));
  }
  // An unpaid bill (restaurant "Preview Bill") has no payment lines
  if (!receipt.unpaid) {
    rowLR('Paid (' + (receipt.paymentMethod || 'Cash') + '):', money(receipt.paid));
    if (parseFloat(receipt.change) > 0.005) {
      rowLR('Change:', money(receipt.change));
    }
  }

  // Notes
  if (receipt.notes) {
    line();
    alignL();
    for (const l of receipt.notes.split('\n')) println(l.slice(0, COL));
  }

  // QR code (and optionally its link) above the thank-you line
  if (receipt.qr) qrCode(receipt.qr);

  // Footer
  feed(1);
  alignC(); boldOn();
  println(ctr(String(receipt.footer || 'Thank you for your purchase!')));
  boldOff();
  println(ctr('[ ' + String(receipt.paymentMethod || 'CASH').toUpperCase() + ' ]'));

  feed(3);
  feedMm(mg.bottom);
  cut();

  return Buffer.from(buf);
}

// ── Send raw ESC/POS bytes to a printer ──────────────────────────────────────
// Windows: PowerShell → winspool.drv RAW datatype (bypasses GDI completely)
// Mac/Linux: lp -o raw
async function _sendRawToPrinter(printerName, buffer) {
  const os            = require('os');
  const { execFile }  = require('child_process');

  const tmpBin = path.join(os.tmpdir(), `escpos-${Date.now()}.bin`);
  fs.writeFileSync(tmpBin, buffer);

  return new Promise((resolve) => {
    const cleanup = (psFile) => {
      try { fs.unlinkSync(tmpBin); } catch (_) {}
      if (psFile) try { fs.unlinkSync(psFile); } catch (_) {}
    };

    if (process.platform === 'win32') {
      // Inline C# P/Invoke calls winspool.drv with RAW datatype —
      // driver passes bytes straight to the printer, no GDI rendering at all.
      const psScript = `param([string]$N, [string]$F)
$ErrorActionPreference = 'Stop'
try {
  $b = [IO.File]::ReadAllBytes($F)
  Add-Type -TypeDefinition @"
using System; using System.Runtime.InteropServices;
[StructLayout(LayoutKind.Sequential, CharSet = CharSet.Ansi)]
public struct DOCINFOA { public string pDocName; public string pOutputFile; public string pDataType; }
public static class WP {
  [DllImport("winspool.drv", CharSet=CharSet.Ansi, ExactSpelling=true)]
  public static extern bool OpenPrinterA(string n, out IntPtr h, IntPtr d);
  [DllImport("winspool.drv")] public static extern bool ClosePrinter(IntPtr h);
  [DllImport("winspool.drv", CharSet=CharSet.Ansi, ExactSpelling=true)]
  public static extern int StartDocPrinterA(IntPtr h, int lv, ref DOCINFOA di);
  [DllImport("winspool.drv")] public static extern bool EndDocPrinter(IntPtr h);
  [DllImport("winspool.drv")] public static extern bool StartPagePrinter(IntPtr h);
  [DllImport("winspool.drv")] public static extern bool EndPagePrinter(IntPtr h);
  [DllImport("winspool.drv")] public static extern bool WritePrinter(IntPtr h, byte[] b, int n, out int w);
}
"@
  $h = [IntPtr]::Zero
  if (-not [WP]::OpenPrinterA($N, [ref]$h, [IntPtr]::Zero)) { throw "Cannot open printer '$N'" }
  $di = New-Object DOCINFOA; $di.pDocName = 'Receipt'; $di.pDataType = 'RAW'
  if ([WP]::StartDocPrinterA($h, 1, [ref]$di) -le 0) { [WP]::ClosePrinter($h); throw 'StartDocPrinter failed' }
  [WP]::StartPagePrinter($h)  | Out-Null
  $w = 0; [WP]::WritePrinter($h, $b, $b.Length, [ref]$w) | Out-Null
  [WP]::EndPagePrinter($h)   | Out-Null
  [WP]::EndDocPrinter($h)    | Out-Null
  [WP]::ClosePrinter($h)     | Out-Null
  Write-Output "OK:$w"
} catch { Write-Output "ERR:$($_.Exception.Message)"; exit 1 }`;

      const tmpPs = path.join(os.tmpdir(), `escpos-${Date.now()}.ps1`);
      fs.writeFileSync(tmpPs, psScript, 'utf8');

      execFile(
        'powershell.exe',
        ['-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', tmpPs, '-N', printerName, '-F', tmpBin],
        { timeout: 12000 },
        (err, stdout) => {
          cleanup(tmpPs);
          if (err) return resolve({ success: false, error: err.message });
          const out = String(stdout || '').trim();
          if (out.startsWith('ERR:')) return resolve({ success: false, error: out.slice(4) });
          resolve({ success: true });
        }
      );
    } else {
      // macOS / Linux
      execFile('lp', ['-d', printerName, '-o', 'raw', tmpBin], { timeout: 10000 }, (err) => {
        cleanup(null);
        if (err) return resolve({ success: false, error: err.message });
        resolve({ success: true });
      });
    }
  });
}

ipcMain.handle('print-receipt-escpos', async (_e, opts = {}) => {
  const { receipt, name, paperWidth = 80, margins = {} } = opts;
  if (!name) return { success: false, error: 'No printer name specified' };
  try {
    const mg     = _receiptMargins(margins);
    const head   = paperWidth === 58 ? 384 : 576;
    // Keep the logo inside the left/right margins — same column rounding as _escposBuffer (12 dots per col)
    const maxW   = Math.max(8, head - (Math.round(mg.left / 1.5) + Math.round(mg.right / 1.5)) * 12);
    const logo   = await _loadLogoRaster(receipt?.logoUrl, receipt?.logoSize, maxW);
    const buffer = _escposBuffer(receipt, paperWidth, margins, logo);
    return await _sendRawToPrinter(name, buffer);
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  }
});

// ── Kitchen tickets (restaurant) ─────────────────────────────────────────────
// Each kitchen station (Kitchen, Bar...) can print to its own printer. Which
// printer is a per-computer choice, so it lives here, not on the server:
// config.kitchenPrinters = { [stationId]: { name, paperWidth } }.
ipcMain.handle('get-kitchen-printers', () => {
  config = loadConfig();
  const kp = config.kitchenPrinters;
  return kp && typeof kp === 'object' ? kp : {};
});

ipcMain.handle('set-kitchen-printers', (_e, map) => {
  config = loadConfig();
  const out = {};
  for (const [id, p] of Object.entries(map && typeof map === 'object' ? map : {})) {
    const key  = String(id).replace(/[^A-Za-z0-9_-]/g, '').slice(0, 36);
    const name = String(p?.name || '').slice(0, 200);
    if (key && name) out[key] = { name, paperWidth: p?.paperWidth === 58 ? 58 : 80 };
  }
  config.kitchenPrinters = out;
  saveConfig(config);
  return out;
});

// A kitchen ticket: no prices, big item lines the cook can read at arm's length.
// ticket: { station, title, orderNumber, time, customer, server, note, reprint, added,
//           items: [{ qty, name, options, notes }] }
function _kitchenTicketBuffer(ticket, paperWidth) {
  const COL  = paperWidth === 58 ? 32 : 48;
  const buf  = [];
  const push = (...b) => buf.push(...b);
  const text = (s) => {
    for (const ch of _escposAscii(String(s ?? ''))) {
      const c = ch.charCodeAt(0);
      buf.push(c < 128 ? c : 0x3F);
    }
  };
  const size    = (n) => push(0x1D, 0x21, n);  // 0x00 normal, 0x01 tall, 0x11 tall + wide
  const boldOn  = () => push(0x1B, 0x45, 0x01);
  const boldOff = () => push(0x1B, 0x45, 0x00);
  const nl      = () => push(0x0A);
  // Wrap to `width` columns, continuation lines indented by `indent`.
  const wrap = (s, width, indent = '') => {
    const words = String(s ?? '').split(/\s+/).filter(Boolean);
    const lines = [];
    let cur = '';
    for (const w of words) {
      const pre = lines.length ? indent : '';
      if (!cur) cur = pre + w;
      else if ((cur + ' ' + w).length <= width) cur += ' ' + w;
      else { lines.push(cur); cur = indent + w; }
      while (cur.length > width) { lines.push(cur.slice(0, width)); cur = indent + cur.slice(width); }
    }
    if (cur) lines.push(cur);
    return lines;
  };
  const ctr = (s, width) => { s = String(s || '').slice(0, width); return ' '.repeat(Math.max(0, Math.floor((width - s.length) / 2))) + s; };
  const rowLR = (l, r) => {
    l = String(l || ''); r = String(r || '');
    const gap = COL - l.length - r.length;
    text(gap > 0 ? l + ' '.repeat(gap) + r : (l.slice(0, Math.max(0, COL - r.length - 1)) + ' ' + r)); nl();
  };
  const rule = (ch = '-') => { text(ch.repeat(COL)); nl(); };

  push(0x1B, 0x40);       // initialise
  push(0x1B, 0x61, 0x00); // left (centring is done with spaces)

  // Station, double size (half the columns)
  boldOn(); size(0x11);
  text(ctr(String(ticket.station || 'KITCHEN').toUpperCase(), COL / 2)); nl();
  size(0x00); boldOff();
  if (ticket.cancelled) { // 'order' = the whole order, true = only these dishes
    const whole = ticket.cancelled === 'order';
    boldOn(); size(0x11);
    text(ctr(whole ? 'ORDER CANCELLED' : 'CANCELLED', COL / 2)); nl();
    size(0x00);
    text(ctr(whole ? 'Do not make or serve' : 'Do not make these', COL)); nl();
    boldOff();
  }
  if (ticket.moved) { boldOn(); size(0x11); text(ctr('TABLE CHANGED', COL / 2)); nl(); size(0x00); boldOff(); }
  if (ticket.reprint || ticket.added) { text(ctr(ticket.reprint ? '** REPRINT **' : '** ADDED ITEMS **', COL)); nl(); }
  rule('=');

  // Table / type, tall
  boldOn(); size(0x01);
  for (const l of wrap(ticket.title, COL)) { text(l); nl(); }
  size(0x00); boldOff();
  if (ticket.moved) { // can be several orders
    for (const l of wrap('Order: ' + String(ticket.orderNumber || ''), COL, '  ')) { text(l); nl(); }
    text(String(ticket.time || '')); nl();
  } else {
    rowLR('Order: ' + String(ticket.orderNumber || ''), String(ticket.time || ''));
  }
  if (ticket.customer) { for (const l of wrap('Customer: ' + ticket.customer, COL, '  ')) { text(l); nl(); } }
  if (ticket.server)   { text(('By: ' + ticket.server).slice(0, COL)); nl(); }
  if (!ticket.moved || ticket.note) rule();

  for (const it of (ticket.items || [])) {
    const qty = parseFloat(it.qty) || 0;
    const q   = (qty % 1 === 0 ? String(Math.round(qty)) : qty.toFixed(2)) + ' x ';
    boldOn(); size(0x01);
    for (const l of wrap(q + String(it.name || ''), COL, ' '.repeat(q.length))) { text(l); nl(); }
    size(0x00); boldOff();
    if (it.options) for (const l of wrap('+ ' + it.options, COL - 3, '  ')) { text('   ' + l); nl(); }
    if (it.notes)   { boldOn(); for (const l of wrap('* ' + it.notes, COL - 3, '  ')) { text('   ' + l); nl(); } boldOff(); }
  }

  if (ticket.note) {
    rule();
    for (const l of wrap('Note: ' + ticket.note, COL, '  ')) { text(l); nl(); }
  }
  rule();
  push(0x1B, 0x64, 4);            // feed 4 lines
  push(0x1D, 0x56, 0x42, 0x03);   // partial cut
  return Buffer.from(buf);
}

ipcMain.handle('print-kitchen-ticket', async (_e, opts = {}) => {
  const { name, paperWidth = 80, ticket } = opts;
  if (!name)   return { success: false, error: 'No printer chosen for this station' };
  if (!ticket) return { success: false, error: 'Nothing to print' };
  try {
    return await _sendRawToPrinter(String(name), _kitchenTicketBuffer(ticket, paperWidth === 58 ? 58 : 80));
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  }
});

// Build a fully self-contained, clean HTML page for the thermal printer.
// Running in a dedicated hidden window avoids all main-app CSS interference.
const THERMAL_MARGIN_MM = 3;
// Thermal heads print narrower than the roll: 80mm → 72mm (576 dots), 58mm → 48mm (384 dots).
// Keep content inside that with a little slack for the driver's left offset, so the right edge isn't clipped.
const THERMAL_SAFE_MM = { 80: 68, 58: 45 };
// Left-aligned direct print starts at the print head's left edge, so it can use the full head width.
const THERMAL_HEAD_MM = { 80: 72, 58: 48 };
// leftAlign: pin the receipt to the page's left edge instead of centring it. Used for
// direct printing — the driver's page may be wider than the roll (A4 / Letter default),
// and a centred receipt would then land outside the print head's area.
function _thermalHtml(html, paperWidth, margins = {}, { leftAlign = false } = {}) {
  const paperMm   = paperWidth === 58 ? 58 : 80;
  const contentMm = (leftAlign ? THERMAL_HEAD_MM : THERMAL_SAFE_MM)[paperMm];
  // User margins pad the safe area: top/bottom add blank paper, left/right shift and narrow the content
  const mg        = _receiptMargins(margins);
  // Direct print: thermal drivers' "Paper Reduction" trims blank paper at the top / bottom
  // of the page, which would swallow a blank top/bottom margin. Build those margins as
  // spacers ending in a 0.5 mm dot so the driver sees printed content and keeps the feed.
  const vSpacers  = leftAlign;
  const padV      = (v) => (vSpacers ? 0 : v);
  return `<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Receipt</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }
  html { width:100%; background:#fff; }
  body {
    width:100%; margin:${leftAlign ? '0' : '0 auto'};
    /* Left-aligned: the left margin shifts the receipt over the print head; the right margin narrows it */
    max-width: ${leftAlign ? contentMm + mg.left : contentMm}mm;
    padding: ${padV(mg.top)}mm ${mg.right}mm ${padV(mg.bottom)}mm ${mg.left}mm;
    background: #fff; color: #000;
    font-family: 'Courier New', Courier, monospace;
    font-size: 10pt; line-height: 1.45;
    overflow-wrap:anywhere;
  }
  @page { margin: 0; }
  .rcpt-paper { width:100%; }
  .rcpt-logo-wrap    { text-align:center; margin-bottom:8px; }
  .rcpt-logo-img     { max-width:min(100%, calc(100px * var(--rcpt-logo-scale, 1))); max-height:calc(48px * var(--rcpt-logo-scale, 1)); object-fit:contain; display:block; margin:0 auto; }
  .rcpt-biz-name     { text-align:center; font-size:12pt; font-weight:700; margin-bottom:2px; }
  .rcpt-biz-sub      { text-align:center; font-size:8.5pt; color:#555; margin-bottom:8px; }
  .rcpt-divider      { border:none; border-top:1px dashed #999; margin:6px 0; }
  .rcpt-divider-solid{ border:none; border-top:1px solid #555; margin:6px 0; }
  .rcpt-meta         { display:flex; justify-content:space-between; gap:6px; font-size:8.5pt; color:#333; margin:1px 0; }
  .rcpt-meta > *:last-child, .rcpt-customer > *:last-child, .rcpt-total-row > *:last-child { text-align:right; min-width:0; }
  .rcpt-doc-title    { text-align:center; font-weight:700; font-size:9pt; letter-spacing:.06em; margin:2px 0; }
  .rcpt-big-number   { text-align:center; font-weight:800; font-size:15pt; line-height:1.2; margin:2px 0 4px; letter-spacing:0; word-break:normal; overflow-wrap:anywhere; }
  .rcpt-items-header { display:flex; font-size:8pt; font-weight:700; text-transform:uppercase; color:#333; padding:3px 0; border-top:1px dashed #aaa; border-bottom:1px dashed #aaa; margin:4px 0; }
  .rcpt-items-header .ih-name  { flex:1; min-width:0; }
  .rcpt-items-header .ih-qty   { width:28px; text-align:right; flex-shrink:0; }
  .rcpt-items-header .ih-price { width:52px; text-align:right; flex-shrink:0; }
  .rcpt-items-header .ih-total { width:58px; text-align:right; flex-shrink:0; }
  .rcpt-item         { display:flex; align-items:center; padding:2px 0; border-bottom:1px dotted #ccc; }
  .rcpt-item:last-child { border-bottom:none; }
  .rcpt-item .ri-name  { flex:1; font-size:9pt; padding-right:4px; min-width:0; overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
  .rcpt-item .ri-qty   { width:28px; text-align:right; font-size:8.5pt; flex-shrink:0; }
  .rcpt-item .ri-price { width:52px; text-align:right; font-size:8.5pt; flex-shrink:0; }
  .rcpt-item .ri-total { width:58px; text-align:right; font-size:9pt; font-weight:600; flex-shrink:0; }
  .rcpt-totals       { margin-top:4px; }
  .rcpt-total-row    { display:flex; justify-content:space-between; padding:1px 0; font-size:9pt; }
  .rcpt-total-row.grand  { font-size:11pt; font-weight:700; padding:4px 0 3px; border-top:1px solid #555; }
  .rcpt-total-row.change { color:#000; font-weight:700; }
  .rcpt-payment-badge{ display:inline-block; padding:1px 8px; border:1px solid #333; font-size:8.5pt; font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
  .rcpt-footer       { text-align:center; font-size:8pt; color:#555; margin-top:10px; line-height:1.5; }
  .rcpt-thank        { text-align:center; font-size:10pt; font-weight:700; margin:8px 0 3px; }
  .rcpt-qr           { text-align:center; margin:8px 0 2px; }
  .rcpt-qr-img       { display:block; width:min(100%, calc(${paperMm === 58 ? 22 : 26}mm * var(--rcpt-qr-scale, 1))); aspect-ratio:1; height:auto; margin:0 auto; image-rendering:pixelated; }
  .rcpt-qr-url       { font-size:8pt; margin-top:2px; word-break:break-all; }
  .rcpt-note        { font-size:8.5pt; color:#444; margin:4px 0; font-style:italic; white-space:pre-wrap; }
  .rcpt-customer     { display:flex; justify-content:space-between; gap:6px; font-size:8.5pt; color:#333; margin:1px 0; }
  .rcpt-item-disc    { display:flex; font-size:8pt; font-style:italic; padding:0 0 2px 8px; }
  .rcpt-item-disc .rid-label { flex:1; }
  .rcpt-item-disc .rid-per   { width:52px; text-align:right; }
  .rcpt-item-disc .rid-total { width:58px; text-align:right; }
  ${paperMm === 58 ? `
  html, body { font-size:9pt; }
  .ih-price, .ri-price, .rid-per { display:none; }
  .ih-qty, .ri-qty { width:22px; }` : ''}
  .mg-spacer { position:relative; }
  /* Centred — a dot at the left edge can fall outside the print head and be trimmed as blank */
  .mg-spacer::after { content:''; position:absolute; left:50%; width:0.5mm; height:0; border-top:0.5mm solid #000; }
  .mg-spacer.top::after    { top:0; }
  .mg-spacer.bottom::after { bottom:0; }
</style>
</head>
<body>${vSpacers && mg.top ? `<div class="mg-spacer top" style="height:${mg.top}mm"></div>` : ''}${html}${vSpacers && mg.bottom ? `<div class="mg-spacer bottom" style="height:${mg.bottom}mm"></div>` : ''}</body>
</html>`;
}

// Wait (max 3 s) for the receipt's images (logo) to load, then return the
// rendered receipt height in px (body, not documentElement — the latter is never
// shorter than the hidden window).
function _thermalContentHeightPx(win) {
  return win.webContents.executeJavaScript(`
    Promise.race([
      Promise.all([...document.images].map(img => img.complete ? null
        : new Promise(r => { img.onload = img.onerror = r; }))),
      new Promise(r => setTimeout(r, 3000)),
    ]).then(() => document.fonts ? document.fonts.ready : null)
      .then(() => Math.ceil(document.body.getBoundingClientRect().height))
  `);
}

ipcMain.handle('print-receipt-thermal', async (_e, opts = {}) => {
  const { html = '', name = '', silent = true, paperWidth = 80, margins = {} } = opts;

  const thermalWin = new BrowserWindow({
    width: 400, height: 600,
    show: false,
    skipTaskbar: true,
    webPreferences: {
      nodeIntegration: false,
      contextIsolation: true,
      sandbox: true,
    },
  });

  try {
    await thermalWin.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(_thermalHtml(html, paperWidth, margins, { leftAlign: true })));
    await _thermalContentHeightPx(thermalWin);  // wait for the logo / fonts before printing

    // No pageSize — print on the driver's own paper. Thermal drivers (e.g. EPSON
    // TM-T81III) don't accept a custom paper length; Chromium then centres the smaller
    // page on the driver's paper, leaving a big top gap and clipping the left edge.
    // The receipt is left-aligned (above) so it sits under the print head on any page width.
    const printOpts = {
      silent,
      printBackground: false,
      // 'printableArea' is accepted by every Windows driver; 'none' causes errors
      margins: { marginType: 'printableArea' },
    };
    if (name) printOpts.deviceName = name;

    return await new Promise((resolve) => {
      // Guard only silent jobs against a hung driver — with the system dialog open the
      // cashier may take as long as they like, and destroying the window would kill it.
      const guard = silent
        ? setTimeout(() => resolve({ success: false, error: 'Print timeout - printer not responding' }), 20000)
        : null;
      thermalWin.webContents.print(printOpts, (success, failureReason) => {
        if (guard) clearTimeout(guard);
        // Electron reports a closed dialog as 'cancelled' or 'Print job canceled'
        const cancelled = !success && /cancel/i.test(String(failureReason || ''));
        resolve({
          success,
          error: success ? null
            : (cancelled ? 'Print cancelled' : (failureReason || 'Print failed')),
          cancelled,
        });
      });
    });
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  } finally {
    if (!thermalWin.isDestroyed()) thermalWin.destroy();
  }
});

// Windows' system print dialog can't preview Electron pages ("This app doesn't
// support print preview"), so when no printer is configured we render the receipt
// to a PDF at the exact roll width and open it in Chromium's PDF viewer, which
// shows a true-size preview and has its own Print button.
ipcMain.handle('preview-receipt-pdf', async (_e, opts = {}) => {
  const { html = '', paperWidth = 80, margins = {} } = opts;
  const os      = require('os');
  const paperMm = paperWidth === 58 ? 58 : 80;
  const MM_PER_IN = 25.4;

  const renderWin = new BrowserWindow({
    width: 400, height: 600, show: false, skipTaskbar: true,
    webPreferences: { nodeIntegration: false, contextIsolation: true, sandbox: true },
  });
  try {
    await renderWin.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(_thermalHtml(html, paperWidth, margins)));
    // Roll paper has no fixed length — size the page to the receipt's content height
    const contentPx = await _thermalContentHeightPx(renderWin);
    const heightMm  = (contentPx * MM_PER_IN / 96) + THERMAL_MARGIN_MM * 2 + 2;
    const marginIn  = THERMAL_MARGIN_MM / MM_PER_IN;

    const pdf = await renderWin.webContents.printToPDF({
      pageSize:        { width: paperMm / MM_PER_IN, height: heightMm / MM_PER_IN },
      margins:         { top: marginIn, bottom: marginIn, left: marginIn, right: marginIn },
      printBackground: true,
    });

    const pdfPath = path.join(os.tmpdir(), `zeebroo-receipt-${Date.now()}.pdf`);
    fs.writeFileSync(pdfPath, pdf);

    const previewWin = new BrowserWindow({
      width: 520, height: 820, title: `Receipt preview - ${paperMm} mm`,
      parent: BrowserWindow.fromWebContents(_e.sender) || undefined,
      autoHideMenuBar: true,
      webPreferences: { plugins: true, nodeIntegration: false, contextIsolation: true, sandbox: true },
    });
    previewWin.on('page-title-updated', (ev) => ev.preventDefault());  // keep our title, not the file path
    previewWin.once('closed', () => { try { fs.unlinkSync(pdfPath); } catch (_) {} });
    await previewWin.loadFile(pdfPath);
    return { success: true };
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  } finally {
    if (!renderWin.isDestroyed()) renderWin.destroy();
  }
});

// Renders a self-contained HTML report (e.g. Finance → Sales Reports) to an A4 PDF,
// asks where to save it, then opens it in the default PDF viewer.
ipcMain.handle('save-html-pdf', async (e, opts = {}) => {
  const { html = '', filename = 'report.pdf', landscape = false } = opts;
  const os      = require('os');
  const tmpHtml = path.join(os.tmpdir(), `zeebroo-report-${Date.now()}.html`);
  // printToPDF has no progress callback — report stages so the UI can show it's working
  const stage = (s) => { if (!e.sender.isDestroyed()) e.sender.send('save-html-pdf-progress', s); };

  const renderWin = new BrowserWindow({
    width: 1000, height: 1400, show: false, skipTaskbar: true,
    webPreferences: { nodeIntegration: false, contextIsolation: true, sandbox: true, javascript: false },
  });
  try {
    // A file instead of a data: URL — reports with many transaction rows get large
    stage('loading');
    fs.writeFileSync(tmpHtml, html, 'utf8');
    await renderWin.loadFile(tmpHtml);

    stage('rendering');
    const pdf = await renderWin.webContents.printToPDF({
      pageSize: 'A4',
      landscape: !!landscape,
      printBackground: true,
      margins: { top: 0.45, bottom: 0.55, left: 0.45, right: 0.45 },
      displayHeaderFooter: true,
      headerTemplate: '<div></div>',
      footerTemplate: '<div style="font-size:8px;color:#9ca3af;width:100%;text-align:center;font-family:Segoe UI,Arial,sans-serif">Page <span class="pageNumber"></span> of <span class="totalPages"></span></div>',
    });

    stage('saving-dialog');
    const parent = BrowserWindow.fromWebContents(e.sender) || mainWindow;
    const { canceled, filePath } = await dialog.showSaveDialog(parent, {
      defaultPath: filename,
      filters: [{ name: 'PDF document', extensions: ['pdf'] }],
    });
    if (canceled || !filePath) return { success: false, canceled: true };

    stage('writing');
    fs.writeFileSync(filePath, pdf);
    shell.openPath(filePath);
    return { success: true, path: filePath };
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  } finally {
    if (!renderWin.isDestroyed()) renderWin.destroy();
    try { fs.unlinkSync(tmpHtml); } catch (_) {}
  }
});

// ── Document PDF (invoice / quotation / POS sale) — save + share ──────────
// Renders a print document (the same HTML the preview shows) to a PDF at its own
// paper size. widthPx/heightPx are CSS px at 96 dpi; a missing height means
// continuous roll paper, so the page is sized to the content.
const DOC_PDF_COLOR_CSS = '<style>*,*::before,*::after{-webkit-print-color-adjust:exact !important;print-color-adjust:exact !important;}</style>';

function _docPdfFilename(name) {
  const base = String(name || 'document').replace(/\.pdf$/i, '').replace(/[\\/:*?"<>|]+/g, '-').trim() || 'document';
  return base.slice(0, 120) + '.pdf';
}

async function _renderDocPdf(html, widthPx, heightPx) {
  const os      = require('os');
  const tmpHtml = path.join(os.tmpdir(), `zeebroo-doc-${Date.now()}.html`);
  const w       = Number(widthPx) || 794;
  const doc     = /<\/head>/i.test(html) ? html.replace(/<\/head>/i, DOC_PDF_COLOR_CSS + '</head>') : DOC_PDF_COLOR_CSS + html;

  const renderWin = new BrowserWindow({
    width: Math.max(400, Math.round(w)), height: 1200, show: false, skipTaskbar: true,
    webPreferences: { nodeIntegration: false, contextIsolation: true, sandbox: true },
  });
  try {
    // A file instead of a data: URL — letterhead images make the HTML large
    fs.writeFileSync(tmpHtml, doc, 'utf8');
    await renderWin.loadFile(tmpHtml);
    // Web fonts can arrive after the page has loaded
    await renderWin.webContents.executeJavaScript(
      'Promise.race([document.fonts.ready.then(() => 0), new Promise(r => setTimeout(r, 3000, 0))])');
    let h = Number(heightPx) || 0;
    if (!h) {
      const contentPx = await renderWin.webContents.executeJavaScript(`
        Promise.race([
          Promise.all([...document.images].map(img => img.complete ? null
            : new Promise(r => { img.onload = img.onerror = r; }))),
          new Promise(r => setTimeout(r, 3000)),
        ]).then(() => document.fonts ? document.fonts.ready : null)
          .then(() => Math.ceil(document.documentElement.scrollHeight))
      `);
      h = (contentPx || 1123) + 4;
    }
    return await renderWin.webContents.printToPDF({
      pageSize:          { width: w / 96, height: h / 96 },
      margins:           { top: 0, bottom: 0, left: 0, right: 0 },
      printBackground:   true,
      // Paper documents carry their own @page size; roll paper uses the measured height
      preferCSSPageSize: !!Number(heightPx),
    });
  } finally {
    if (!renderWin.isDestroyed()) renderWin.destroy();
    try { fs.unlinkSync(tmpHtml); } catch (_) {}
  }
}

// Puts the file itself on the clipboard (not its text), so Ctrl+V in WhatsApp,
// Messenger, Telegram, an email or a folder attaches the PDF.
function _copyFileToClipboard(filePath) {
  const { execFile } = require('child_process');
  return new Promise((resolve) => {
    if (process.platform === 'win32') {
      const ps = `Set-Clipboard -LiteralPath '${filePath.replace(/'/g, "''")}'`;
      execFile('powershell.exe', ['-NoProfile', '-NonInteractive', '-Command', ps], { windowsHide: true },
        (err) => resolve(!err));
    } else if (process.platform === 'darwin') {
      const as = `set the clipboard to (POSIX file "${filePath.replace(/(["\\])/g, '\\$1')}")`;
      execFile('osascript', ['-e', as], (err) => resolve(!err));
    } else {
      resolve(false);
    }
  });
}

ipcMain.handle('save-doc-pdf', async (e, opts = {}) => {
  const { html = '', filename = 'document.pdf', width, height } = opts;
  try {
    const pdf    = await _renderDocPdf(html, width, height);
    const parent = BrowserWindow.fromWebContents(e.sender) || mainWindow;
    const { canceled, filePath } = await dialog.showSaveDialog(parent, {
      title:       'Save as PDF',
      defaultPath: path.join(app.getPath('documents'), _docPdfFilename(filename)),
      filters:     [{ name: 'PDF document', extensions: ['pdf'] }],
    });
    if (canceled || !filePath) return { success: false, canceled: true };
    fs.writeFileSync(filePath, pdf);
    return { success: true, path: filePath };
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  }
});

// Renders HTML of a fixed size to a JPG. scale 4 = 384 dpi, sharp enough to print.
// Uses the DevTools screenshot because capturePage stops at the screen's own size.
// offscreen is required: a hidden window never paints, so the screenshot would hang.
async function _renderDocJpg(html, width, height, scale = 4) {
  const os      = require('os');
  const tmpHtml = path.join(os.tmpdir(), `zeebroo-doc-${Date.now()}.html`);
  const renderWin = new BrowserWindow({
    width: Math.max(400, width), height, show: false, skipTaskbar: true,
    webPreferences: { nodeIntegration: false, contextIsolation: true, sandbox: true, offscreen: true },
  });
  try {
    fs.writeFileSync(tmpHtml, html, 'utf8');
    await renderWin.loadFile(tmpHtml);
    await renderWin.webContents.executeJavaScript(
      'Promise.race([document.fonts.ready.then(() => 0), new Promise(r => setTimeout(r, 3000, 0))])');
    const dbg = renderWin.webContents.debugger;
    dbg.attach('1.3');
    await dbg.sendCommand('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: scale, mobile: false });
    const { data } = await dbg.sendCommand('Page.captureScreenshot', { format: 'jpeg', quality: 95 });
    return Buffer.from(data, 'base64');
  } finally {
    if (!renderWin.isDestroyed()) renderWin.destroy();
    try { fs.unlinkSync(tmpHtml); } catch (_) {}
  }
}

ipcMain.handle('save-doc-jpg', async (e, opts = {}) => {
  const { html = '', filename = 'image.jpg', width, height } = opts;
  try {
    const jpg    = await _renderDocJpg(html, width, height);
    const parent = BrowserWindow.fromWebContents(e.sender) || mainWindow;
    const name   = _docPdfFilename(String(filename).replace(/\.jpe?g$/i, '')).replace(/\.pdf$/, '.jpg');
    const { canceled, filePath } = await dialog.showSaveDialog(parent, {
      title:       'Save as JPG',
      defaultPath: path.join(app.getPath('pictures'), name),
      filters:     [{ name: 'JPG image', extensions: ['jpg', 'jpeg'] }],
    });
    if (canceled || !filePath) return { success: false, canceled: true };
    fs.writeFileSync(filePath, jpg);
    return { success: true, path: filePath };
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  }
});

// target: whatsapp | messenger | email | copy | folder
ipcMain.handle('share-doc-pdf', async (_e, opts = {}) => {
  const { html = '', filename = 'document.pdf', width, height, target = 'copy', subject = '' } = opts;
  const os = require('os');
  try {
    const pdf = await _renderDocPdf(html, width, height);
    // A readable name, since that is what the person receiving it sees
    const dir = path.join(os.tmpdir(), 'Zeebroo Share');
    fs.mkdirSync(dir, { recursive: true });
    const filePath = path.join(dir, _docPdfFilename(filename));
    fs.writeFileSync(filePath, pdf);

    if (target === 'folder') { shell.showItemInFolder(filePath); return { success: true, path: filePath, copied: false }; }

    const copied = await _copyFileToClipboard(filePath);
    let opened = '';
    if (target === 'whatsapp') {
      const hasApp = !!(app.getApplicationNameForProtocol && app.getApplicationNameForProtocol('whatsapp://'));
      if (hasApp) { await shell.openExternal('whatsapp://send'); opened = 'app'; }
      else        { await shell.openExternal('https://web.whatsapp.com/'); opened = 'web'; }
    } else if (target === 'messenger') {
      await shell.openExternal('https://www.messenger.com/'); opened = 'web';
    } else if (target === 'email') {
      const subj = subject || _docPdfFilename(filename).replace(/\.pdf$/i, '');
      await shell.openExternal(`mailto:?subject=${encodeURIComponent(subj)}&body=${encodeURIComponent('Please find the attached ' + subj + '.')}`);
      opened = 'app';
    }
    // Browsers can't always take a pasted file, so also show it for drag and drop
    if (opened === 'web' || !copied) shell.showItemInFolder(filePath);
    return { success: true, path: filePath, copied, opened };
  } catch (err) {
    return { success: false, error: err.message || String(err) };
  }
});

// ── API proxy (avoids CORS in renderer) ──────────────────────────────────
const https = require('https');
const http  = require('http');

function apiRequest(method, path_, body, token, businessId, branchId, timeoutMs = 120000, extraHeaders = {}) {
  return new Promise((resolve, reject) => {
    const base = API_BASE_URL.replace(/\/$/, '');
    const url  = new URL(base + path_);
    const isHttps = url.protocol === 'https:';
    const lib  = isHttps ? https : http;

    const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', ...extraHeaders };
    if (token)      headers['Authorization'] = `Bearer ${token}`;
    if (businessId) headers['X-Business-Id'] = String(businessId);
    if (branchId)   headers['X-Branch-Id']   = String(branchId);

    const payload = body ? JSON.stringify(body) : null;
    if (payload) headers['Content-Length'] = Buffer.byteLength(payload);

    const req = lib.request({
      hostname: url.hostname,
      port: url.port || (isHttps ? 443 : 80),
      path: url.pathname + url.search,
      method,
      headers,
      timeout: timeoutMs,
    }, (res) => {
      let data = '';
      res.on('data', chunk => { data += chunk; });
      res.on('end', () => {
        try { resolve({ status: res.statusCode, body: JSON.parse(data) }); }
        catch (_) { resolve({ status: res.statusCode, body: data }); }
      });
    });

    req.on('timeout', () => { req.destroy(new Error(`Request timed out after ${Math.round(timeoutMs / 1000)}s`)); });
    req.on('error', reject);
    if (payload) req.write(payload);
    req.end();
  });
}

// ── Offline mode (see offline.js) ─────────────────────────────────────────
// Every renderer API call goes through it: pass-through while online, local
// catalog + queued sales while the internet is down.
let offline = null;
function getOffline() {
  if (!offline) {
    offline = createOffline({
      userDataDir: app.getPath('userData'),
      getConfig:   () => config,
      request: (method, p, body, opts = {}) => apiRequest(
        method, p, body, config.token,
        opts.businessId ?? config.business_id,
        opts.branchId !== undefined ? opts.branchId : config.branch_id,
        opts.timeout,
        // Exactly-once writes for the offline queue (Modules\Pos\Http\Middleware\PosIdempotency)
        opts.idempotencyKey ? { 'Idempotency-Key': opts.idempotencyKey } : {},
      ),
      notify: (status) => {
        if (mainWindow && !mainWindow.isDestroyed()) mainWindow.webContents.send('offline-status', status);
      },
    });
  }
  return offline;
}

app.whenReady().then(() => getOffline().start());
app.on('before-quit', () => offline?.stop());

ipcMain.handle('api-request', async (_e, { method, path: p, body, idempotencyKey }) => {
  try {
    return await getOffline().handle(method, p, body, { idempotencyKey });
  } catch (err) {
    return { status: 0, body: { message: err.message } };
  }
});

ipcMain.handle('offline-status',  () => getOffline().status());
ipcMain.handle('offline-outbox',  () => getOffline().listOutbox());
ipcMain.handle('offline-sync',    (_e, opts) => getOffline().syncNow(opts || {}));
ipcMain.handle('offline-retry',   (_e, clientUuid) => getOffline().retryEntry(clientUuid));
ipcMain.handle('offline-discard', (_e, clientUuid) => getOffline().discardEntry(clientUuid));
ipcMain.handle('offline-events',  () => getOffline().listEvents());

// Downloads a binary file (e.g. a PDF receipt) from the API and lets the user
// save it to disk — apiRequest() always JSON.parses the response, which isn't
// usable for binary payloads, so this builds the request separately.
function apiDownloadFile(path_, token, businessId, branchId) {
  return new Promise((resolve, reject) => {
    const base = API_BASE_URL.replace(/\/$/, '');
    const url  = new URL(base + path_);
    const isHttps = url.protocol === 'https:';
    const lib  = isHttps ? https : http;

    const headers = { Accept: 'application/pdf' };
    if (token)      headers['Authorization'] = `Bearer ${token}`;
    if (businessId) headers['X-Business-Id'] = String(businessId);
    if (branchId)   headers['X-Branch-Id']   = String(branchId);

    const req = lib.request({
      hostname: url.hostname,
      port: url.port || (isHttps ? 443 : 80),
      path: url.pathname + url.search,
      method: 'GET',
      headers,
      timeout: 120000,
    }, (res) => {
      const chunks = [];
      res.on('data', chunk => chunks.push(chunk));
      res.on('end', () => resolve({ status: res.statusCode, buffer: Buffer.concat(chunks), contentType: res.headers['content-type'] || '' }));
    });

    req.on('timeout', () => { req.destroy(new Error('Request timed out after 120s')); });
    req.on('error', reject);
    req.end();
  });
}

ipcMain.handle('api-download-file', async (_e, { path: p, suggestedFilename }) => {
  try {
    const res = await apiDownloadFile(p, config.token, config.business_id, config.branch_id);
    if (res.status !== 200) {
      let message = `Download failed (HTTP ${res.status}).`;
      try { message = JSON.parse(res.buffer.toString('utf8'))?.message || message; } catch (_) {}
      return { status: res.status, message };
    }

    const { canceled, filePath } = await dialog.showSaveDialog(mainWindow, {
      defaultPath: suggestedFilename || 'download.pdf',
    });
    if (canceled || !filePath) {
      return { status: 0, canceled: true };
    }

    fs.writeFileSync(filePath, res.buffer);
    return { status: 200, savedPath: filePath };
  } catch (err) {
    return { status: 0, message: err.message };
  }
});

// Fetches an authenticated file (e.g. an uploaded image) and returns it as a data: URL so the
// renderer can show an inline preview without exposing the API token to <img> requests.
const PREVIEW_MAX_BYTES = 25 * 1024 * 1024;
ipcMain.handle('api-fetch-data-url', async (_e, { path: p }) => {
  try {
    const res = await apiDownloadFile(p, config.token, config.business_id, config.branch_id);
    if (res.status !== 200) return { status: res.status, message: `Preview failed (HTTP ${res.status}).` };
    if (res.buffer.length > PREVIEW_MAX_BYTES) return { status: 413, message: 'File is too large to preview.' };
    let mime = String(res.contentType).split(';')[0].trim();
    if (!mime || mime === 'application/octet-stream') mime = extMime(p);
    return { status: 200, dataUrl: `data:${mime};base64,${res.buffer.toString('base64')}` };
  } catch (err) {
    return { status: 0, message: err.message };
  }
});

// Fetch a static JSON file from the configured server (for template loading)
ipcMain.handle('fetch-json', async (_e, url) => {
  return new Promise((resolve, reject) => {
    try {
      const parsed = new URL(url);
      const lib = parsed.protocol === 'https:' ? https : http;
      const req = lib.request({
        hostname: parsed.hostname,
        port:     parsed.port || (parsed.protocol === 'https:' ? 443 : 80),
        path:     parsed.pathname + parsed.search,
        method:   'GET',
        headers:  { 'Accept': 'application/json' },
      }, (res) => {
        let data = '';
        res.on('data', chunk => { data += chunk; });
        res.on('end', () => {
          try { resolve({ status: res.statusCode, body: JSON.parse(data) }); }
          catch (_) { resolve({ status: res.statusCode, body: data }); }
        });
      });
      req.on('error', (err) => resolve({ status: 0, body: { message: err.message } }));
      req.end();
    } catch (err) {
      resolve({ status: 0, body: { message: err.message } });
    }
  });
});

// ── Multipart file upload ─────────────────────────────────────────────────
const MIME_EXT = {
  jpg:'image/jpeg', jpeg:'image/jpeg', png:'image/png', gif:'image/gif', webp:'image/webp', svg:'image/svg+xml', bmp:'image/bmp', pdf:'application/pdf',
  doc:'application/msword', docx:'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  xls:'application/vnd.ms-excel', xlsx:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  ppt:'application/vnd.ms-powerpoint', pptx:'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  odt:'application/vnd.oasis.opendocument.text', ods:'application/vnd.oasis.opendocument.spreadsheet',
  txt:'text/plain', csv:'text/csv', rtf:'application/rtf', zip:'application/zip', rar:'application/vnd.rar', '7z':'application/x-7z-compressed',
  mp4:'video/mp4', webm:'video/webm',
};
function extMime(filePath) {
  const ext = path.extname(filePath).slice(1).toLowerCase();
  return MIME_EXT[ext] || 'application/octet-stream';
}
function buildMultipart(boundary, files) {
  const CRLF = '\r\n';
  const parts = [];
  for (const { fieldName, filePath, fileName, mime } of files) {
    parts.push(Buffer.from(`--${boundary}${CRLF}Content-Disposition: form-data; name="${fieldName}"; filename="${String(fileName).replace(/["\r\n]/g, '')}"${CRLF}Content-Type: ${mime}${CRLF}${CRLF}`));
    parts.push(fs.readFileSync(filePath));
    parts.push(Buffer.from(CRLF));
  }
  parts.push(Buffer.from(`--${boundary}--${CRLF}`));
  return Buffer.concat(parts);
}
ipcMain.handle('api-upload', async (_e, { path: apiPath, filePath }) => {
  try {
    const base = API_BASE_URL.replace(/\/$/, '');
    const url  = new URL(base + apiPath);
    const lib  = url.protocol === 'https:' ? https : http;
    const boundary = 'PosBoundary' + Date.now();
    const fileName = path.basename(filePath);
    const body = buildMultipart(boundary, [{ fieldName: 'files[]', filePath, fileName, mime: extMime(filePath) }]);
    const headers = {
      'Content-Type': `multipart/form-data; boundary=${boundary}`,
      'Content-Length': body.length,
      'Accept': 'application/json',
    };
    if (config.token)       headers['Authorization'] = `Bearer ${config.token}`;
    if (config.business_id) headers['X-Business-Id'] = String(config.business_id);
    if (config.branch_id)   headers['X-Branch-Id']   = String(config.branch_id);
    return await new Promise((resolve, reject) => {
      const req = lib.request({ hostname: url.hostname, port: url.port || (url.protocol === 'https:' ? 443 : 80), path: url.pathname + url.search, method: 'POST', headers }, (res) => {
        let data = '';
        res.on('data', c => { data += c; });
        res.on('end', () => { try { resolve({ status: res.statusCode, body: JSON.parse(data) }); } catch (_) { resolve({ status: res.statusCode, body: data }); } });
      });
      req.on('error', reject);
      req.write(body);
      req.end();
    });
  } catch (err) {
    return { status: 0, body: { message: err.message } };
  }
});

ipcMain.handle('show-open-dialog', async (_e, options) => {
  if (!mainWindow) return { canceled: true, filePaths: [] };
  return dialog.showOpenDialog(mainWindow, options);
});

ipcMain.handle('read-text-file', async (_e, filePath) => {
  try {
    return { ok: true, content: fs.readFileSync(filePath, 'utf8') };
  } catch (err) {
    return { ok: false, error: err.message };
  }
});

// ── Database Backup & Import ──────────────────────────────────────────────
// Backup zips can be hundreds of MB, so they are streamed to/from disk here in
// the main process (never buffered through IPC). Progress is pushed to the
// renderer on 'backup-transfer-progress' as { kind, done, total }.
function backupHeaders(extra) {
  const headers = { Accept: 'application/json', ...extra };
  if (config.token)       headers['Authorization'] = `Bearer ${config.token}`;
  if (config.business_id) headers['X-Business-Id'] = String(config.business_id);
  if (config.branch_id)   headers['X-Branch-Id']   = String(config.branch_id);
  return headers;
}

function backupProgress(sender, kind, done, total) {
  if (!sender.isDestroyed()) sender.send('backup-transfer-progress', { kind, done, total });
}

// JSON request with a long timeout — export and validate run for minutes on big businesses.
ipcMain.handle('backup-api', async (_e, { method, path: p, body }) => {
  try {
    const url  = new URL(API_BASE_URL.replace(/\/$/, '') + p);
    const lib  = url.protocol === 'https:' ? https : http;
    const payload = body ? JSON.stringify(body) : null;
    const headers = backupHeaders({ 'Content-Type': 'application/json' });
    if (payload) headers['Content-Length'] = Buffer.byteLength(payload);
    return await new Promise((resolve, reject) => {
      const req = lib.request({ hostname: url.hostname, port: url.port || (url.protocol === 'https:' ? 443 : 80), path: url.pathname + url.search, method, headers, timeout: 15 * 60 * 1000 }, (res) => {
        let data = '';
        res.on('data', c => { data += c; });
        res.on('end', () => { try { resolve({ status: res.statusCode, body: JSON.parse(data) }); } catch (_) { resolve({ status: res.statusCode, body: data }); } });
      });
      req.on('timeout', () => req.destroy(new Error('The server took too long to respond.')));
      req.on('error', reject);
      if (payload) req.write(payload);
      req.end();
    });
  } catch (err) {
    return { status: 0, body: { message: err.message } };
  }
});

ipcMain.handle('backup-pick-zip', async () => {
  const { canceled, filePaths } = await dialog.showOpenDialog(mainWindow, {
    title: 'Choose a Zeebroo backup',
    properties: ['openFile'],
    filters: [{ name: 'Zeebroo backup (.zip)', extensions: ['zip'] }],
  });
  if (canceled || !filePaths[0]) return { canceled: true };
  const st = fs.statSync(filePaths[0]);
  return { canceled: false, path: filePaths[0], name: path.basename(filePaths[0]), size: st.size };
});

// Streams an API download straight to a file the user picks.
ipcMain.handle('backup-download', async (e, { path: p, suggestedFilename }) => {
  const { canceled, filePath } = await dialog.showSaveDialog(mainWindow, {
    title: 'Save backup',
    defaultPath: suggestedFilename || 'zeebroo-backup.zip',
    filters: [{ name: 'Zip archive', extensions: ['zip'] }],
  });
  if (canceled || !filePath) return { status: 0, canceled: true };

  try {
    const url = new URL(API_BASE_URL.replace(/\/$/, '') + p);
    const lib = url.protocol === 'https:' ? https : http;
    return await new Promise((resolve) => {
      const req = lib.request({ hostname: url.hostname, port: url.port || (url.protocol === 'https:' ? 443 : 80), path: url.pathname + url.search, method: 'GET', headers: backupHeaders({ Accept: 'application/zip, application/json' }), timeout: 15 * 60 * 1000 }, (res) => {
        if (res.statusCode !== 200) {
          let data = '';
          res.on('data', c => { data += c; });
          res.on('end', () => { let message = `Download failed (HTTP ${res.statusCode}).`; try { message = JSON.parse(data).message || message; } catch (_) {} resolve({ status: res.statusCode, message }); });
          return;
        }
        const total = Number(res.headers['content-length'] || 0);
        let done = 0;
        const out = fs.createWriteStream(filePath);
        res.on('data', (c) => { done += c.length; backupProgress(e.sender, 'download', done, total); });
        res.pipe(out);
        out.on('finish', () => resolve({ status: 200, savedPath: filePath, size: done }));
        out.on('error', (err) => resolve({ status: 0, message: err.message }));
      });
      req.on('timeout', () => req.destroy(new Error('Download timed out.')));
      req.on('error', (err) => { try { fs.unlinkSync(filePath); } catch (_) {} resolve({ status: 0, message: err.message }); });
      req.end();
    });
  } catch (err) {
    return { status: 0, message: err.message };
  }
});

// Uploads a local zip to /backup/imports/{id}/chunk in sequential raw chunks.
ipcMain.handle('backup-upload', async (e, { importId, filePath, chunkBytes, startIndex }) => {
  const size  = fs.statSync(filePath).size;
  const chunk = Math.max(256 * 1024, Math.min(Number(chunkBytes) || 4 * 1024 * 1024, 8 * 1024 * 1024));
  const fd    = fs.openSync(filePath, 'r');
  const base  = API_BASE_URL.replace(/\/$/, '');
  let index   = Number(startIndex) || 0;
  let offset  = index * chunk;
  let last    = null;
  try {
    while (offset < size) {
      const len = Math.min(chunk, size - offset);
      const buf = Buffer.alloc(len);
      fs.readSync(fd, buf, 0, len, offset);
      const url = new URL(`${base}/backup/imports/${importId}/chunk?index=${index}`);
      const lib = url.protocol === 'https:' ? https : http;
      last = await new Promise((resolve, reject) => {
        const req = lib.request({ hostname: url.hostname, port: url.port || (url.protocol === 'https:' ? 443 : 80), path: url.pathname + url.search, method: 'POST', headers: backupHeaders({ 'Content-Type': 'application/octet-stream', 'Content-Length': len }), timeout: 5 * 60 * 1000 }, (res) => {
          let data = '';
          res.on('data', c => { data += c; });
          res.on('end', () => { try { resolve({ status: res.statusCode, body: JSON.parse(data) }); } catch (_) { resolve({ status: res.statusCode, body: data }); } });
        });
        req.on('timeout', () => req.destroy(new Error('Upload timed out.')));
        req.on('error', reject);
        req.write(buf);
        req.end();
      });
      if (last.status !== 200) return last;
      offset += len;
      index++;
      backupProgress(e.sender, 'upload', offset, size);
    }
    return last || { status: 0, body: { message: 'The file is empty.' } };
  } catch (err) {
    return { status: 0, body: { message: err.message } };
  } finally {
    fs.closeSync(fd);
  }
});

// ── Design Studio editor window ───────────────────────────────────────────
ipcMain.handle('open-editor', (_e, design) => {
  editorDesign = design;

  if (editorWindow && !editorWindow.isDestroyed()) {
    editorDesign = design;
    editorWindow.webContents.send('design-changed', design);
    editorWindow.focus();
    return;
  }

  editorWindow = new BrowserWindow({
    width: 1440,
    height: 900,
    minWidth: 1024,
    minHeight: 640,
    frame: true,
    title: (design && design.title) ? design.title + ' — Design Studio' : 'Design Studio',
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
    },
    show: false,
  });

  editorWindow.loadFile(path.join(__dirname, 'renderer', 'editor.html'));

  editorWindow.once('ready-to-show', () => {
    editorWindow.show();
  });

  editorWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[editor:${prefix}] ${msg}`);
  });

  editorWindow.on('closed', () => {
    editorWindow = null;
    editorDesign = null;
  });
});

ipcMain.handle('get-editor-design', () => editorDesign);

// ── Build a minimal single-page PDF containing one JPEG image ─────────────
function buildPdfFromJpeg(jpegBuf, imgW, imgH, pageWidthPt, pageHeightPt) {
  const pW = pageWidthPt.toFixed(2);
  const pH = pageHeightPt.toFixed(2);
  const cs = `q ${pW} 0 0 ${pH} 0 0 cm /Im0 Do Q`;

  const chunks = [];
  const off    = {};
  let pos = 0;

  const wr = (s) => {
    const b = Buffer.isBuffer(s) ? s : Buffer.from(s, 'binary');
    chunks.push(b);
    pos += b.length;
  };
  const obj = (n, body) => {
    off[n] = pos;
    wr(`${n} 0 obj\n${body}\nendobj\n`);
  };

  wr('%PDF-1.4\n');
  obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
  obj(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
  obj(3, `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pW} ${pH}] /Contents 4 0 R /Resources << /XObject << /Im0 5 0 R >> >> >>`);
  obj(4, `<< /Length ${cs.length} >>\nstream\n${cs}\nendstream`);

  off[5] = pos;
  wr(`5 0 obj\n<< /Type /XObject /Subtype /Image /Width ${imgW} /Height ${imgH} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpegBuf.length} >>\nstream\n`);
  wr(jpegBuf);
  wr('\nendstream\nendobj\n');

  const xref = pos;
  wr('xref\n0 6\n');
  wr('0000000000 65535 f \n');
  [1, 2, 3, 4, 5].forEach(n => wr(String(off[n]).padStart(10, '0') + ' 00000 n \n'));
  wr(`trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`);

  return Buffer.concat(chunks);
}

// ── Render a design (canvas_json) to a base64 PDF ─────────────────────────
ipcMain.handle('render-design-to-pdf', async (_e, { canvasJson, width, height }) => {
  const os = require('os');

  const w = width  || 800;
  const h = height || 600;

  const fabricSrc = path.join(__dirname, 'renderer', 'js', 'fabric.min.js');
  if (!fs.existsSync(fabricSrc)) return null;
  const fabricCode = fs.readFileSync(fabricSrc, 'utf8');

  // Escape </script> so the HTML parser doesn't close the script block early
  const canvasData = JSON.stringify(canvasJson || {})
    .replace(/<\/script>/gi, '<\\/script>');

  const html = `<!DOCTYPE html>
<html><head><meta charset="UTF-8">
<style>
  * { margin:0; padding:0; box-sizing:border-box; overflow:hidden }
  html, body { width:${w}px; height:${h}px; background:#fff }
  canvas { display:block }
</style>
</head>
<body>
<canvas id="c" width="${w}" height="${h}"></canvas>
<script>${fabricCode}</script>
<script>
try {
  var raw  = ${canvasData};
  var data = typeof raw === 'string' ? JSON.parse(raw) : raw;
  var c = new fabric.StaticCanvas('c');
  c.setWidth(${w});
  c.setHeight(${h});
  c.loadFromJSON(data, function () {
    c.renderAll();
    document.title = '__ready__';
  });
} catch (e) {
  document.title = '__error__';
}
</script>
</body></html>`;

  const tmpFile = path.join(os.tmpdir(), 'sbiz-ds-' + Date.now() + '.html');
  fs.writeFileSync(tmpFile, html, 'utf8');

  return new Promise((resolve) => {
    const cleanup = () => { try { fs.unlinkSync(tmpFile); } catch (_) {} };

    let done = false;
    const finish = (val) => {
      if (done) return;
      done = true;
      cleanup();
      if (!win.isDestroyed()) win.destroy();
      resolve(val);
    };

    const win = new BrowserWindow({
      show: false,
      webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: false },
    });
    win.setContentSize(w, h);
    win.loadFile(tmpFile);

    const exportPdf = () => {
      // Read pixels directly from the canvas DOM element via executeJavaScript.
      // capturePage/printToPDF both rely on the GPU compositor which doesn't flush
      // canvas textures for hidden windows on macOS — giving a blank result.
      // canvas.toDataURL() reads from the canvas buffer in JS memory, bypassing
      // the compositor entirely, so it always returns the actual rendered pixels.
      // Composite the fabric canvas onto a white background before JPEG export,
      // otherwise transparent pixels become black in JPEG (no alpha channel).
      win.webContents.executeJavaScript(
        "(function(){ var src=document.getElementById('c'); if(!src) return null; var t=document.createElement('canvas'); t.width=src.width; t.height=src.height; var ctx=t.getContext('2d'); ctx.fillStyle='#ffffff'; ctx.fillRect(0,0,t.width,t.height); ctx.drawImage(src,0,0); return t.toDataURL('image/jpeg',0.92); })()"
      ).then(dataUrl => {
        if (typeof dataUrl !== 'string' || !dataUrl.startsWith('data:image/jpeg;base64,')) {
          finish(null);
          return;
        }
        const jpegBuf = Buffer.from(dataUrl.slice('data:image/jpeg;base64,'.length), 'base64');
        const pW = w * 72 / 96;
        const pH = h * 72 / 96;
        const pdfBuf = buildPdfFromJpeg(jpegBuf, w, h, pW, pH);
        finish(pdfBuf.toString('base64'));
      }).catch(() => finish(null));
    };

    // __ready__ = fabric rendered; __error__ = something threw in the page
    win.webContents.on('page-title-updated', (_ev, title) => {
      if      (title === '__ready__') setTimeout(exportPdf, 150);
      else if (title === '__error__') finish(null);
    });

    // Hard timeout — fail cleanly; never export a blank page
    win.webContents.once('did-finish-load', () => {
      setTimeout(() => { if (!done) finish(null); }, 5000);
    });

    win.webContents.on('did-fail-load', () => finish(null));
  });
});

// ── Render a Fabric.js canvas_json to a high-res PNG data URL ─────────────
ipcMain.handle('render-canvas-to-dataurl', async (_e, { canvasJson, width, height, scale }) => {
  const w  = width  || 794;
  const h  = height || 1123;
  // Render at sc× resolution so the embedded image is sharp (default 2×)
  const sc = Math.max(1, Math.min(4, parseFloat(scale) || 2));
  const pw = Math.round(w * sc); // pixel canvas width
  const ph = Math.round(h * sc); // pixel canvas height

  const fabricSrc = path.join(__dirname, 'renderer', 'js', 'fabric.min.js');
  if (!fs.existsSync(fabricSrc)) return null;
  const fabricCode = fs.readFileSync(fabricSrc, 'utf8');

  const canvasData = JSON.stringify(canvasJson || {})
    .replace(/<\/script>/gi, '<\\/script>');

  const html = `<!DOCTYPE html>
<html><head><meta charset="UTF-8">
<style>*{margin:0;padding:0;box-sizing:border-box;overflow:hidden}html,body{width:${w}px;height:${h}px;background:transparent}canvas{display:block;width:${w}px;height:${h}px}</style>
</head><body>
<canvas id="c" width="${pw}" height="${ph}"></canvas>
<script>${fabricCode}</script>
<script>
try{
  var raw=${canvasData};
  var data=typeof raw==='string'?JSON.parse(raw):raw;
  var c=new fabric.Canvas('c',{width:${pw},height:${ph},enableRetinaScaling:false});
  c.loadFromJSON(data,function(){
    c.setZoom(${sc});
    c.setWidth(${pw});
    c.setHeight(${ph});
    c.renderAll();
    var maxY=0;
    (data.objects||[]).forEach(function(o){
      var bottom=(o.top||0)+(o.height||0)*(o.scaleY||1);
      if(bottom>maxY) maxY=bottom;
    });
    window.__lhContentHeight=maxY;
    document.title='__ready__';
  });
}catch(e){document.title='__error__';}
</script>
</body></html>`;

  const tmpFile = path.join(require('os').tmpdir(), 'sbiz-lh-' + Date.now() + '.html');
  fs.writeFileSync(tmpFile, html, 'utf8');

  return new Promise((resolve) => {
    const cleanup = () => { try { fs.unlinkSync(tmpFile); } catch (_) {} };
    let done = false;
    const finish = (val) => {
      if (done) return;
      done = true;
      cleanup();
      if (!win.isDestroyed()) win.destroy();
      resolve(val);
    };

    const win = new BrowserWindow({
      show: false,
      webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: false },
    });
    win.setContentSize(w, h);
    win.loadFile(tmpFile);

    const getDataUrl = () => {
      win.webContents.executeJavaScript(
        "(function(){var c=document.getElementById('c');if(!c)return null;return {dataUrl:c.toDataURL('image/png'),contentHeight:(window.__lhContentHeight||0)};})()"
      ).then(result => {
        const ok = result && typeof result.dataUrl === 'string' && result.dataUrl.startsWith('data:image/png;base64,');
        finish(ok ? { dataUrl: result.dataUrl, contentHeight: result.contentHeight || 0 } : null);
      }).catch(() => finish(null));
    };

    win.webContents.on('page-title-updated', (_ev, title) => {
      if      (title === '__ready__') setTimeout(getDataUrl, 200);
      else if (title === '__error__') finish(null);
    });
    win.webContents.once('did-finish-load', () => setTimeout(() => { if (!done) finish(null); }, 8000));
    win.webContents.on('did-fail-load', () => finish(null));
  });
});

// ── Render arbitrary HTML to a JPEG (used by Design Studio invoice import) ──
ipcMain.handle('render-html-to-jpeg', async (_e, { html, width, height }) => {
  const os = require('os');
  // Write to a temp file so embedded data: URIs load correctly and URL length is unlimited
  const tmpFile = path.join(os.tmpdir(), 'sbiz-inv-' + Date.now() + '.html');
  fs.writeFileSync(tmpFile, html, 'utf8');

  return new Promise((resolve) => {
    const cleanup = () => { try { fs.unlinkSync(tmpFile); } catch (_) {} };

    const win = new BrowserWindow({
      show: false,
      webPreferences: {
        contextIsolation: true,
        nodeIntegration: false,
        sandbox: false,
      },
    });

    // Force the content area to be exactly width × height (no chrome offset)
    win.setContentSize(width, height);

    win.loadFile(tmpFile);

    win.webContents.once('did-finish-load', () => {
      // Wait for images (letterhead data: URI) and paint to complete
      setTimeout(() => {
        win.webContents.capturePage({ x: 0, y: 0, width, height })
          .then(image => {
            cleanup();
            // Resize to target px in case of HiDPI/Retina display
            const out = image.resize({ width, height, quality: 'best' });
            resolve(out.toJPEG(92).toString('base64'));
            win.destroy();
          })
          .catch(() => { cleanup(); resolve(null); win.destroy(); });
      }, 500);
    });

    win.webContents.on('did-fail-load', () => { cleanup(); resolve(null); win.destroy(); });
  });
});

// ── Automation Editor window ──────────────────────────────────────────────
ipcMain.handle('open-automation', (_e, flow) => {
  if (automationWindow && !automationWindow.isDestroyed()) {
    automationWindow.webContents.send('automation-flow-changed', flow);
    automationWindow.focus();
    return;
  }

  automationWindow = new BrowserWindow({
    width: 1440,
    height: 900,
    minWidth: 1100,
    minHeight: 680,
    frame: true,
    title: flow?.name ? flow.name + ' — Automation Editor' : 'Automation Editor',
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
    },
    show: false,
  });

  automationWindow._flowData = flow || null;
  automationWindow.loadFile(path.join(__dirname, 'renderer', 'automation.html'));

  automationWindow.once('ready-to-show', () => { automationWindow.show(); });

  automationWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[automation:${prefix}] ${msg}`);
  });

  automationWindow.on('closed', () => { automationWindow = null; });
});

ipcMain.handle('get-automation-flow', e => {
  const win = BrowserWindow.fromWebContents(e.sender);
  return win?._flowData || null;
});

// ── Quotation print window ────────────────────────────────────────────────
let printQuoteWindow = null;
let printQuoteData   = null;

ipcMain.handle('open-quote-print', (_e, data) => {
  printQuoteData = data;

  if (printQuoteWindow && !printQuoteWindow.isDestroyed()) {
    printQuoteWindow.webContents.send('quote-print-refresh', data);
    printQuoteWindow.focus();
    return;
  }

  printQuoteWindow = new BrowserWindow({
    width:     860,
    height:    1060,
    minWidth:  600,
    minHeight: 700,
    title:     'Print Quotation',
    webPreferences: {
      preload:          path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration:  false,
      sandbox:          false,
    },
    show: false,
  });

  printQuoteWindow.loadFile(path.join(__dirname, 'renderer', 'print-quote.html'));

  printQuoteWindow.once('ready-to-show', () => { printQuoteWindow.show(); });

  printQuoteWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[print-quote:${prefix}] ${msg}`);
  });

  printQuoteWindow.on('closed', () => {
    printQuoteWindow = null;
    printQuoteData   = null;
  });
});

ipcMain.handle('get-quote-print-data', () => printQuoteData);

// ── Invoice print window (template-based layout) ──────────────────────────
let printInvWindow = null;
let printInvData   = null;

ipcMain.handle('open-invoice-print', (_e, data) => {
  printInvData = data;

  if (printInvWindow && !printInvWindow.isDestroyed()) {
    printInvWindow.webContents.send('invoice-print-refresh', data);
    printInvWindow.focus();
    return;
  }

  printInvWindow = new BrowserWindow({
    width:     900,
    height:    1060,
    minWidth:  620,
    minHeight: 700,
    title:     'Print Invoice',
    webPreferences: {
      preload:          path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration:  false,
      sandbox:          false,
    },
    show: false,
  });

  printInvWindow.loadFile(path.join(__dirname, 'renderer', 'print-invoice.html'));
  printInvWindow.once('ready-to-show', () => { printInvWindow.show(); });
  printInvWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[print-invoice:${prefix}] ${msg}`);
  });
  printInvWindow.on('closed', () => { printInvWindow = null; printInvData = null; });
});

ipcMain.handle('get-invoice-print-data', () => printInvData);

// ── Purchase Order print window ───────────────────────────────────────────
let printPoWindow = null;
let printPoData   = null;

ipcMain.handle('open-po-print', (_e, data) => {
  printPoData = data;

  if (printPoWindow && !printPoWindow.isDestroyed()) {
    printPoWindow.webContents.send('po-print-refresh', data);
    printPoWindow.focus();
    return;
  }

  printPoWindow = new BrowserWindow({
    width:     860,
    height:    1060,
    minWidth:  600,
    minHeight: 700,
    title:     'Print Purchase Order',
    webPreferences: {
      preload:          path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration:  false,
      sandbox:          false,
    },
    show: false,
  });

  printPoWindow.loadFile(path.join(__dirname, 'renderer', 'print-po.html'));
  printPoWindow.once('ready-to-show', () => { printPoWindow.show(); });
  printPoWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[print-po:${prefix}] ${msg}`);
  });
  printPoWindow.on('closed', () => { printPoWindow = null; printPoData = null; });
});

ipcMain.handle('get-po-print-data', () => printPoData);

// ── Goods Receive Note print window ──────────────────────────────────────
let printGrnWindow = null;
let printGrnData   = null;

ipcMain.handle('open-grn-print', (_e, data) => {
  printGrnData = data;

  if (printGrnWindow && !printGrnWindow.isDestroyed()) {
    printGrnWindow.webContents.send('grn-print-refresh', data);
    printGrnWindow.focus();
    return;
  }

  printGrnWindow = new BrowserWindow({
    width:     860,
    height:    1060,
    minWidth:  600,
    minHeight: 700,
    title:     'Print Goods Receive Note',
    webPreferences: {
      preload:          path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration:  false,
      sandbox:          false,
    },
    show: false,
  });

  printGrnWindow.loadFile(path.join(__dirname, 'renderer', 'print-grn.html'));
  printGrnWindow.once('ready-to-show', () => { printGrnWindow.show(); });
  printGrnWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[print-grn:${prefix}] ${msg}`);
  });
  printGrnWindow.on('closed', () => { printGrnWindow = null; printGrnData = null; });
});

ipcMain.handle('get-grn-print-data', () => printGrnData);

// ── Kitchen Display window ────────────────────────────────────────────────
// Which monitor, full screen, station and sound are this PC's own
// (config.kitchen_display); the look and rules are business settings that
// kitchen.html loads from the server. js/kitchen-display-manager.js edits both.
let kdsAwakeId = null;
let kdsShownOn = null; // monitor id, kept because an unplugged monitor's windows are moved at once

const kdsOpen = () => !!(kdsWindow && !kdsWindow.isDestroyed());

// The saved monitor, else a second monitor the customer display does not use,
// else the main screen (as a window).
function kdsTargetDisplay() {
  const { screen } = require('electron');
  const all     = screen.getAllDisplays();
  const primary = screen.getPrimaryDisplay();
  const saved   = all.find(d => String(d.id) === String(config.kitchen_display?.display_id));
  if (saved) return saved;
  const second  = all.filter(d => d.id !== primary.id);
  const cdOpen  = cdWindow && !cdWindow.isDestroyed();
  const cdId    = cdOpen ? screen.getDisplayMatching(cdWindow.getBounds()).id : config.customer_display?.display_id;
  return second.find(d => String(d.id) !== String(cdId)) || (cdOpen ? primary : second[0]) || primary;
}

function kdsStatus() {
  const { screen } = require('electron');
  return {
    open: kdsOpen(),
    displayId: kdsOpen() ? screen.getDisplayMatching(kdsWindow.getBounds()).id : null,
    targetId: kdsTargetDisplay().id,
    displays: cdDisplays(),
  };
}

function kdsNotify() {
  const st = kdsStatus();
  kdsShownOn = st.displayId;
  cdNotifyPos('kds-status-changed', st);
}

// Put the open window on its monitor (after the monitor or full screen setting changed)
function kdsPlace() {
  if (!kdsOpen()) return;
  const { screen } = require('electron');
  const target = kdsTargetDisplay();
  const onMain = target.id === screen.getPrimaryDisplay().id;
  kdsWindow.setFullScreen(false);
  kdsWindow.setBounds(target.workArea);
  if (!onMain && config.kitchen_display?.fullscreen !== false) kdsWindow.setFullScreen(true);
}

// Nobody touches the kitchen screen for long stretches: keep it from going to sleep
function kdsSyncAwake() {
  const { powerSaveBlocker } = require('electron');
  const want = kdsOpen() && config.kitchen_display?.keep_awake !== false;
  if (want && kdsAwakeId === null) kdsAwakeId = powerSaveBlocker.start('prevent-display-sleep');
  else if (!want && kdsAwakeId !== null) { powerSaveBlocker.stop(kdsAwakeId); kdsAwakeId = null; }
}

ipcMain.handle('kds-status', () => kdsStatus());

// opts.move: put an open window on the picked monitor; opts.quiet: leave the focus on the POS
ipcMain.handle('open-kds', (_e, opts = {}) => {
  if (kdsOpen()) {
    if (opts?.move) kdsPlace();
    if (!opts?.quiet) kdsWindow.focus();
    kdsNotify();
    return kdsStatus();
  }

  const { screen } = require('electron');
  const target = kdsTargetDisplay();
  const onMain = target.id === screen.getPrimaryDisplay().id;
  const { x, y, width, height } = target.workArea;

  kdsWindow = new BrowserWindow({
    x, y, width, height,
    minWidth:  800,
    minHeight: 500,
    frame:     false,
    backgroundColor: '#0f172a',
    webPreferences: {
      preload:          path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration:  false,
      sandbox:          false,
      // The new order sound plays without anyone touching the screen first,
      // and orders keep refreshing while another window is in front
      autoplayPolicy:   'no-user-gesture-required',
      backgroundThrottling: false,
    },
    show: false,
  });

  kdsWindow.loadFile(path.join(__dirname, 'renderer', 'kitchen.html'));
  kdsWindow.once('ready-to-show', () => {
    if (!kdsOpen()) return;
    if (opts?.quiet) kdsWindow.showInactive();
    else kdsWindow.show();
    if (!onMain && config.kitchen_display?.fullscreen !== false) kdsWindow.setFullScreen(true);
    if (opts?.quiet && mainWindow && !mainWindow.isDestroyed()) mainWindow.focus();
    kdsNotify();
  });
  kdsWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[kds:${prefix}] ${msg}`);
  });
  kdsWindow.on('closed', () => { kdsWindow = null; kdsSyncAwake(); kdsNotify(); });
  kdsSyncAwake();
  return kdsStatus();
});

ipcMain.handle('kds-close-window', () => { if (kdsOpen()) kdsWindow.close(); });

// Settings window -> kitchen screen (new settings)
ipcMain.on('kds-send', (_e, msg) => { if (kdsOpen()) kdsWindow.webContents.send('kds-message', msg); });

ipcMain.on('kds-minimize',   e => { BrowserWindow.fromWebContents(e.sender)?.minimize(); });
ipcMain.on('kds-close',      e => { BrowserWindow.fromWebContents(e.sender)?.close(); });
ipcMain.on('kds-fullscreen', (e, flag) => { BrowserWindow.fromWebContents(e.sender)?.setFullScreen(flag); });
ipcMain.handle('kds-is-fullscreen', e => BrowserWindow.fromWebContents(e.sender)?.isFullScreen() ?? false);

// ── Customer display (second monitor facing the customer) ─────────────────
// The POS window (js/customer-display-manager.js) owns the state: it sends the
// design, cart and screens here and they are passed on to the display window
// (customer-display.html). In self order mode the display sends orders back.
// Which monitor and "open on start" are this PC's own (config.customer_display).
let cdWindow = null;
let cdIdentifyWins = [];

function cdDisplays() {
  const { screen } = require('electron');
  const primaryId = screen.getPrimaryDisplay().id;
  return screen.getAllDisplays().map((d, i) => ({
    id: d.id,
    index: i + 1,
    label: d.label || `Monitor ${i + 1}`,
    primary: d.id === primaryId,
    width: d.size.width,
    height: d.size.height,
    x: d.bounds.x,
    y: d.bounds.y,
    scale: d.scaleFactor,
    touch: d.touchSupport === 'available',
    internal: !!d.internal,
  }));
}

// The saved monitor, else the first one that is not the main screen, else the main screen
function cdTargetDisplay(displayId) {
  const { screen } = require('electron');
  const all = screen.getAllDisplays();
  const primary = screen.getPrimaryDisplay();
  return all.find(d => String(d.id) === String(displayId))
    || all.find(d => d.id !== primary.id && String(d.id) !== String(config.kitchen_display?.display_id))
    || all.find(d => d.id !== primary.id)
    || primary;
}

function cdNotifyPos(channel, payload) {
  if (mainWindow && !mainWindow.isDestroyed()) mainWindow.webContents.send(channel, payload);
}

function cdStatus() {
  const open = !!(cdWindow && !cdWindow.isDestroyed());
  let displayId = null;
  if (open) {
    const { screen } = require('electron');
    displayId = screen.getDisplayMatching(cdWindow.getBounds()).id;
  }
  return { open, displayId, displays: cdDisplays() };
}

ipcMain.handle('cd-displays', () => cdDisplays());
ipcMain.handle('cd-status', () => cdStatus());

ipcMain.handle('cd-open', (_e, opts = {}) => {
  const { screen } = require('electron');
  const target = cdTargetDisplay(opts.displayId);
  const onMain = target.id === screen.getPrimaryDisplay().id;
  const fullscreen = opts.fullscreen !== false && !onMain;
  const { x, y, width, height } = target.bounds;

  if (cdWindow && !cdWindow.isDestroyed()) {
    // Already open: move it to the picked monitor
    cdWindow.setFullScreen(false);
    if (onMain) cdWindow.setBounds({ x: x + 60, y: y + 60, width: Math.min(1280, width - 120), height: Math.min(760, height - 120) });
    else cdWindow.setBounds({ x, y, width, height });
    if (fullscreen) cdWindow.setFullScreen(true);
    cdWindow.showInactive();
    return { ...cdStatus(), onMain };
  }

  cdWindow = new BrowserWindow({
    // With one monitor it opens as a normal window on the main screen (to try it out)
    ...(onMain
      ? { x: x + 60, y: y + 60, width: Math.min(1280, width - 120), height: Math.min(760, height - 120) }
      : { x, y, width, height }),
    minWidth: 640,
    minHeight: 400,
    frame: onMain,
    autoHideMenuBar: true,
    title: 'Customer Display',
    backgroundColor: '#0f172a',
    // Never take the focus away from the cashier's window
    focusable: true,
    skipTaskbar: !onMain,
    webPreferences: {
      preload:          path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration:  false,
      sandbox:          false,
      autoplayPolicy:   'no-user-gesture-required',
      backgroundThrottling: false,
    },
    show: false,
  });

  // As a window on the main screen (one monitor / trying it out) the mouse pointer stays visible
  cdWindow.loadFile(path.join(__dirname, 'renderer', 'customer-display.html'), onMain ? { query: { windowed: '1' } } : {});
  cdWindow.once('ready-to-show', () => {
    if (!cdWindow || cdWindow.isDestroyed()) return;
    cdWindow.showInactive();
    if (fullscreen) cdWindow.setFullScreen(true);
    // Keep the cashier working in the POS window
    if (mainWindow && !mainWindow.isDestroyed()) mainWindow.focus();
  });
  cdWindow.webContents.on('console-message', (_e, level, msg) => {
    const prefix = ['VERBOSE','INFO','WARN','ERROR'][level] || level;
    console.log(`[customer-display:${prefix}] ${msg}`);
  });
  cdWindow.on('closed', () => { cdWindow = null; cdNotifyPos('cd-closed', cdStatus()); });
  return { ...cdStatus(), open: true, onMain };
});

ipcMain.handle('cd-close', () => {
  if (cdWindow && !cdWindow.isDestroyed()) cdWindow.close();
  return { open: false };
});

// Big monitor numbers on every screen for a few seconds, to tell them apart
ipcMain.handle('cd-identify', () => {
  cdIdentifyWins.forEach(w => { if (!w.isDestroyed()) w.close(); });
  cdIdentifyWins = cdDisplays().map(d => {
    const w = new BrowserWindow({
      x: d.x + 40, y: d.y + 40, width: 360, height: 240,
      frame: false, transparent: true, alwaysOnTop: true, skipTaskbar: true,
      focusable: false, resizable: false, hasShadow: false,
      webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true },
    });
    const html = `<!DOCTYPE html><html><body style="margin:0;font-family:Segoe UI,system-ui,sans-serif;background:transparent">
      <div style="margin:10px;height:220px;border-radius:24px;background:rgba(15,23,42,.92);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;box-shadow:0 10px 40px rgba(0,0,0,.4)">
        <div style="font-size:110px;font-weight:800;line-height:1">${d.index}</div>
        <div style="font-size:16px;opacity:.8;margin-top:8px">${String(d.label).replace(/[<>&"]/g, '')}${d.primary ? ' - main screen' : ''}</div>
        <div style="font-size:13px;opacity:.6">${d.width} x ${d.height}</div>
      </div></body></html>`;
    w.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
    w.showInactive();
    return w;
  });
  setTimeout(() => {
    cdIdentifyWins.forEach(w => { if (!w.isDestroyed()) w.close(); });
    cdIdentifyWins = [];
  }, 3500);
  return true;
});

// POS window -> display window
ipcMain.on('cd-send', (_e, msg) => {
  if (cdWindow && !cdWindow.isDestroyed()) cdWindow.webContents.send('cd-message', msg);
});
// Display window -> POS window (ready, self order placed, ...)
ipcMain.on('cd-to-pos', (_e, msg) => cdNotifyPos('cd-from-display', msg));

// Monitor plugged in / out: let the manager redraw; a display on a removed monitor closes
function cdWatchScreens() {
  const { screen } = require('electron');
  screen.on('display-added',   (_e, added) => {
    cdNotifyPos('cd-displays-changed', cdStatus());
    // The kitchen monitor is back (cable, power): the kitchen screen returns to it
    if (String(added.id) === String(config.kitchen_display?.display_id)) kdsPlace();
    kdsNotify();
  });
  screen.on('display-removed', (_e, old) => {
    // The kitchen screen stays open: it moves to a monitor that is still there
    if (kdsOpen() && String(old.id) === String(kdsShownOn)) kdsPlace();
    kdsNotify();
    if (cdWindow && !cdWindow.isDestroyed()) {
      const b = cdWindow.getBounds();
      const ob = old.bounds;
      const inside = b.x >= ob.x && b.x < ob.x + ob.width && b.y >= ob.y && b.y < ob.y + ob.height;
      if (inside) cdWindow.close();
    }
    cdNotifyPos('cd-displays-changed', cdStatus());
  });
}
app.whenReady().then(cdWatchScreens);

// Slideshow pictures and videos are copied to this PC, so the display keeps
// playing them without the internet and a video is not downloaded on every loop.
const CD_CACHE_MAX_BYTES = 150 * 1024 * 1024;
const cdCacheDir = () => path.join(app.getPath('userData'), 'customer-display-cache');
const cdCacheJobs = new Map();

function cdCacheFile(url) {
  const ext = (path.extname(new URL(url).pathname) || '').toLowerCase().replace(/[^.a-z0-9]/g, '').slice(0, 6);
  return path.join(cdCacheDir(), crypto.createHash('sha1').update(url).digest('hex') + ext);
}

async function cdDownload(url) {
  const file = cdCacheFile(url);
  if (fs.existsSync(file)) return file;
  if (cdCacheJobs.has(url)) return cdCacheJobs.get(url);
  const job = (async () => {
    const { net } = require('electron');
    const res = await net.fetch(url);
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const size = Number(res.headers.get('content-length') || 0);
    if (size > CD_CACHE_MAX_BYTES) throw new Error('Too large to keep on this PC');
    const buf = Buffer.from(await res.arrayBuffer());
    fs.mkdirSync(cdCacheDir(), { recursive: true });
    const tmp = file + '.part';
    fs.writeFileSync(tmp, buf);
    fs.renameSync(tmp, file);
    return file;
  })().finally(() => cdCacheJobs.delete(url));
  cdCacheJobs.set(url, job);
  return job;
}

// urls -> { url: 'file:///...' } for every one that is (or now is) on this PC.
// Files no longer in the list are removed.
ipcMain.handle('cd-cache-media', async (_e, urls = []) => {
  const list = [...new Set((urls || []).filter(u => /^https?:\/\//i.test(String(u))))].slice(0, 60);
  const out = {};
  await Promise.all(list.map(async url => {
    try { out[url] = require('url').pathToFileURL(await cdDownload(url)).href; } catch (_) { /* played from the web */ }
  }));
  try {
    const keep = new Set(list.map(u => path.basename(cdCacheFile(u))));
    for (const f of fs.readdirSync(cdCacheDir())) if (!keep.has(f) && !f.endsWith('.part')) fs.unlinkSync(path.join(cdCacheDir(), f));
  } catch (_) {}
  return out;
});
