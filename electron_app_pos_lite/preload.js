'use strict';

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('electronAPI', {
  // Config (token, business_id, user) persisted to userData/config.json
  getConfig: () => ipcRenderer.invoke('config-get'),
  setConfig: (patch) => ipcRenderer.invoke('config-set', patch),

  // Window flow
  authSuccess: () => ipcRenderer.invoke('auth-success'), // auth window -> main window
  logout: () => ipcRenderer.invoke('logout'),            // main window -> auth window
  restartApp: () => ipcRenderer.invoke('app-restart'),   // quit + relaunch the whole app
  toggleFullscreen: () => ipcRenderer.invoke('toggle-fullscreen'), // F11 shortcut

  // Onboarding payment step: opens Stripe Checkout in the system browser,
  // then listens for the zeebroopos://payment deep link it returns via (see main.js).
  openExternal: (url) => ipcRenderer.invoke('open-external', url),
  onPaymentDeepLink: (cb) => ipcRenderer.on('payment-deep-link', (_e, payload) => cb(payload)),

  // Google sign-in: opens the system browser; the result comes back via
  // onGoogleAuthResult as { code, state } or { error } (zeebroopos://oauth, see main.js).
  startGoogleSignIn: () => ipcRenderer.invoke('google-sign-in-start'),
  onGoogleAuthResult: (cb) => ipcRenderer.on('google-auth-result', (_e, payload) => cb(payload)),

  // Laravel POS API (Modules/Pos/routes/api.php, prefix /api/v1/pos)
  apiRequest: (method, path, body) => ipcRenderer.invoke('api-request', { method, path, body }),

  // Offline mode - local catalog + queued sales and changes (offline.js).
  // The status pill and Offline & Sync window live in js/offline-sync.js.
  offlineStatus:   ()     => ipcRenderer.invoke('offline-status'),
  offlineOutbox:   ()     => ipcRenderer.invoke('offline-outbox'),
  offlineSync:     (opts) => ipcRenderer.invoke('offline-sync', opts),
  offlineRetry:    (id)   => ipcRenderer.invoke('offline-retry', id),
  offlineDiscard:  (id)   => ipcRenderer.invoke('offline-discard', id),
  offlineEvents:   ()     => ipcRenderer.invoke('offline-events'),
  onOfflineStatus: (cb)   => {
    const handler = (_e, s) => cb(s);
    ipcRenderer.on('offline-status', handler);
    return () => ipcRenderer.removeListener('offline-status', handler);
  },

  // Binary download (e.g. a billing receipt PDF) -> native "Save As" dialog
  downloadFile: (path, suggestedFilename) => ipcRenderer.invoke('api-download-file', { path, suggestedFilename }),

  // Sale receipt / invoice: open the OS print dialog on a built HTML document,
  // or render it to a PDF and let the user save it (js/pos.js sale-completed modal).
  printHtml: (html) => ipcRenderer.invoke('print-html', { html }),
  savePdf: (html, suggestedFilename) => ipcRenderer.invoke('save-html-as-pdf', { html, suggestedFilename }),
  // Stage updates while savePdf runs: 'loading' | 'rendering' | 'saving-dialog' | 'writing'
  onPdfProgress: (cb) => {
    const handler = (_e, stage) => cb(stage);
    ipcRenderer.on('save-html-as-pdf-progress', handler);
    return () => ipcRenderer.removeListener('save-html-as-pdf-progress', handler);
  },

  // Thermal printer (Settings → Printer) — stored in local config.json, per device
  getPrinters: () => ipcRenderer.invoke('get-printers'),
  getPrinterConfig: () => ipcRenderer.invoke('get-printer-config'),
  setPrinterConfig: (cfg) => ipcRenderer.invoke('set-printer-config', cfg),
  printReceiptEscpos: (opts) => ipcRenderer.invoke('print-receipt-escpos', opts),
  printReceiptSilent: (opts) => ipcRenderer.invoke('print-receipt-silent', opts),
  previewReceiptPdf: (opts) => ipcRenderer.invoke('preview-receipt-pdf', opts),

  // App updates (js/navbar.js "Check for updates") — latest Lite release from
  // /api/releases/latest?app=lite, installer download with % progress.
  platform: process.platform,
  arch: process.arch, // 'arm64' on Apple Silicon, 'x64' on Intel Macs
  checkForUpdate: () => ipcRenderer.invoke('check-for-update'),
  downloadUpdate: (opts) => ipcRenderer.invoke('download-update', opts),
  onDownloadProgress: (cb) => {
    const handler = (_e, pct) => cb(pct);
    ipcRenderer.on('download-progress', handler);
    return () => ipcRenderer.removeListener('download-progress', handler);
  },
  openPath: (filePath) => ipcRenderer.invoke('open-path', filePath),
  showInFolder: (filePath) => ipcRenderer.invoke('show-in-folder', filePath),
  quit: () => ipcRenderer.invoke('app-quit'),

  // File upload (product images) + native "choose file" dialog
  apiUpload: (apiPath, filePath) => ipcRenderer.invoke('api-upload', { path: apiPath, filePath }),
  showOpenDialog: (options) => ipcRenderer.invoke('show-open-dialog', options),
});
