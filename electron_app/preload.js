'use strict';

const { contextBridge, ipcRenderer, webUtils } = require('electron');

contextBridge.exposeInMainWorld('electronAPI', {
  // Window controls
  minimize:     () => ipcRenderer.send('window-minimize'),
  maximize:     () => ipcRenderer.send('window-maximize'),
  close:        () => ipcRenderer.send('window-close'),
  fullscreen:   (flag) => ipcRenderer.send('window-fullscreen', flag),
  expandWindow: () => ipcRenderer.send('window-expand'),
  wideAuth:     () => ipcRenderer.send('window-wide-auth'),
  narrowAuth:   () => ipcRenderer.send('window-narrow-auth'),
  onWindowState: (cb) => ipcRenderer.on('window-state', (_e, state) => cb(state)),
  onPaymentDeepLink: (cb) => ipcRenderer.on('payment-deep-link', (_e, payload) => cb(payload)),
  // Google sign-in: opens the system browser; the result comes back via onGoogleAuthResult
  // as { code, state } or { error }.
  startGoogleSignIn:  ()   => ipcRenderer.invoke('google-sign-in-start'),
  onGoogleAuthResult: (cb) => ipcRenderer.on('google-auth-result', (_e, payload) => cb(payload)),

  // Platform
  platform: process.platform,
  arch:     process.arch, // 'arm64' on Apple Silicon, 'x64' on Intel Macs

  // Config
  getConfig: ()       => ipcRenderer.invoke('config-get'),
  setConfig: (patch)  => ipcRenderer.invoke('config-set', patch),

  // API
  apiRequest:      (method, path, body, opts) => ipcRenderer.invoke('api-request', { method, path, body, idempotencyKey: opts?.idempotencyKey }),
  downloadFile:    (path, suggestedFilename) => ipcRenderer.invoke('api-download-file', { path, suggestedFilename }),
  fetchDataUrl:    (path)               => ipcRenderer.invoke('api-fetch-data-url', { path }),
  printReceipt:    ()                   => ipcRenderer.invoke('print-receipt'),
  getPrinters:         ()      => ipcRenderer.invoke('get-printers'),
  getPrinterConfig:    ()      => ipcRenderer.invoke('get-printer-config'),
  setPrinterConfig:    (cfg)   => ipcRenderer.invoke('set-printer-config', cfg),
  printReceiptThermal: (opts)  => ipcRenderer.invoke('print-receipt-thermal', opts),
  printReceiptEscpos:  (opts)  => ipcRenderer.invoke('print-receipt-escpos', opts),
  // Restaurant kitchen tickets: printer per station, saved on this computer
  getKitchenPrinters:  ()      => ipcRenderer.invoke('get-kitchen-printers'),
  setKitchenPrinters:  (map)   => ipcRenderer.invoke('set-kitchen-printers', map),
  printKitchenTicket:  (opts)  => ipcRenderer.invoke('print-kitchen-ticket', opts),
  previewReceiptPdf:   (opts)  => ipcRenderer.invoke('preview-receipt-pdf', opts),
  saveHtmlPdf:         (opts)  => ipcRenderer.invoke('save-html-pdf', opts),
  saveDocPdf:          (opts)  => ipcRenderer.invoke('save-doc-pdf', opts),
  saveDocJpg:          (opts)  => ipcRenderer.invoke('save-doc-jpg', opts),
  shareDocPdf:         (opts)  => ipcRenderer.invoke('share-doc-pdf', opts),
  // Stage updates while save-html-pdf runs: 'loading' | 'rendering' | 'saving-dialog' | 'writing'
  onPdfProgress: (cb) => {
    const fn = (_e, stage) => cb(stage);
    ipcRenderer.on('save-html-pdf-progress', fn);
    return () => ipcRenderer.removeListener('save-html-pdf-progress', fn);
  },
  fetchJson:       (url)                => ipcRenderer.invoke('fetch-json', url),
  apiUpload:       (apiPath, filePath)  => ipcRenderer.invoke('api-upload', { path: apiPath, filePath }),
  // Local path of a File dropped from Explorer / Finder (File.path is gone in recent Electron)
  pathForFile:     (file)               => webUtils.getPathForFile(file),
  showOpenDialog:  (options)            => ipcRenderer.invoke('show-open-dialog', options),
  readTextFile:    (filePath)           => ipcRenderer.invoke('read-text-file', filePath),

  // Database Backup & Import (profile menu)
  backupApi:       (method, path, body) => ipcRenderer.invoke('backup-api', { method, path, body }),
  backupPickZip:   ()                   => ipcRenderer.invoke('backup-pick-zip'),
  backupDownload:  (path, suggestedFilename) => ipcRenderer.invoke('backup-download', { path, suggestedFilename }),
  backupUpload:    (opts)               => ipcRenderer.invoke('backup-upload', opts),
  onBackupProgress: (cb) => {
    const fn = (_e, p) => cb(p);
    ipcRenderer.on('backup-transfer-progress', fn);
    return () => ipcRenderer.removeListener('backup-transfer-progress', fn);
  },
  checkForUpdate:   ()                    => ipcRenderer.invoke('check-for-update'),
  downloadUpdate:   (opts)               => ipcRenderer.invoke('download-update', opts),
  onDownloadProgress: (cb)              => ipcRenderer.on('download-progress', (_e, pct) => cb(pct)),
  openPath:         (p)                  => ipcRenderer.invoke('open-path', p),
  showInFolder:     (p)                  => ipcRenderer.invoke('show-in-folder', p),
  quit:             ()                   => ipcRenderer.invoke('app-quit'),
  restartApp:       ()                   => ipcRenderer.invoke('restart-app'),
  openExternal:    (url)                => ipcRenderer.invoke('open-external', url),
  copyToClipboard: (text)               => ipcRenderer.invoke('clipboard-write-text', text),

  // Design Studio editor window
  openEditor:        (design)            => ipcRenderer.invoke('open-editor', design),
  getEditorDesign:   ()                  => ipcRenderer.invoke('get-editor-design'),
  onDesignChanged:   (cb)                => ipcRenderer.on('design-changed', (_e, design) => cb(design)),
  renderHtmlToJpeg:     (html, w, h)       => ipcRenderer.invoke('render-html-to-jpeg', { html, width: w, height: h }),
  renderDesignToPdf:    (canvasJson, w, h) => ipcRenderer.invoke('render-design-to-pdf', { canvasJson, width: w, height: h }),
  renderCanvasToDataUrl:(canvasJson, w, h, scale) => ipcRenderer.invoke('render-canvas-to-dataurl', { canvasJson, width: w, height: h, scale: scale || 2 }),

  // Automation Editor window
  openAutomation:      (flow) => ipcRenderer.invoke('open-automation', flow),
  getAutomationFlow:   ()     => ipcRenderer.invoke('get-automation-flow'),
  onAutomationChanged: (cb)   => ipcRenderer.on('automation-flow-changed', (_e, flow) => cb(flow)),

  // Quotation print window
  openQuotePrint:    (data) => ipcRenderer.invoke('open-quote-print', data),
  getQuotePrintData: ()     => ipcRenderer.invoke('get-quote-print-data'),
  onQuotePrintRefresh: (cb) => ipcRenderer.on('quote-print-refresh', (_e, data) => cb(data)),

  // Invoice print window (renders full template layout)
  openInvoicePrint:     (data) => ipcRenderer.invoke('open-invoice-print', data),
  getInvoicePrintData:  ()     => ipcRenderer.invoke('get-invoice-print-data'),
  onInvoicePrintRefresh:(cb)   => ipcRenderer.on('invoice-print-refresh', (_e, data) => cb(data)),

  // Purchase Order print window
  openPoPrint:       (data) => ipcRenderer.invoke('open-po-print', data),
  getPoPrintData:    ()     => ipcRenderer.invoke('get-po-print-data'),
  onPoPrintRefresh:  (cb)   => ipcRenderer.on('po-print-refresh', (_e, data) => cb(data)),

  // Goods Receive Note print window
  openGrnPrint:      (data) => ipcRenderer.invoke('open-grn-print', data),
  getGrnPrintData:   ()     => ipcRenderer.invoke('get-grn-print-data'),
  onGrnPrintRefresh: (cb)   => ipcRenderer.on('grn-print-refresh', (_e, data) => cb(data)),

  // Kitchen Display window
  openKds:          (opts)   => ipcRenderer.invoke('open-kds', opts),
  kdsStatus:        ()       => ipcRenderer.invoke('kds-status'),
  kdsCloseWindow:   ()       => ipcRenderer.invoke('kds-close-window'),
  kdsSend:          (msg)    => ipcRenderer.send('kds-send', msg),       // settings window -> kitchen screen
  onKdsMessage:     (cb)     => ipcRenderer.on('kds-message', (_e, m) => cb(m)),
  onKdsStatus:      (cb)     => ipcRenderer.on('kds-status-changed', (_e, s) => cb(s)),
  kdsMinimize:      ()       => ipcRenderer.send('kds-minimize'),
  kdsClose:         ()       => ipcRenderer.send('kds-close'),
  kdsFullscreen:    (flag)   => ipcRenderer.send('kds-fullscreen', flag),
  kdsIsFullScreen:  ()       => ipcRenderer.invoke('kds-is-fullscreen'),

  // Customer display (second monitor facing the customer)
  cdDisplays:      ()     => ipcRenderer.invoke('cd-displays'),
  cdStatus:        ()     => ipcRenderer.invoke('cd-status'),
  cdOpen:          (opts) => ipcRenderer.invoke('cd-open', opts),
  cdClose:         ()     => ipcRenderer.invoke('cd-close'),
  cdIdentify:      ()     => ipcRenderer.invoke('cd-identify'),
  cdCacheMedia:    (urls) => ipcRenderer.invoke('cd-cache-media', urls),
  cdSend:          (msg)  => ipcRenderer.send('cd-send', msg),          // POS -> display
  cdToPos:         (msg)  => ipcRenderer.send('cd-to-pos', msg),        // display -> POS
  onCdMessage:     (cb)   => ipcRenderer.on('cd-message', (_e, m) => cb(m)),
  onCdFromDisplay: (cb)   => ipcRenderer.on('cd-from-display', (_e, m) => cb(m)),
  onCdClosed:      (cb)   => ipcRenderer.on('cd-closed', (_e, s) => cb(s)),
  onCdDisplaysChanged: (cb) => ipcRenderer.on('cd-displays-changed', (_e, s) => cb(s)),

  // Offline mode — local catalog + queued sales (offline.js)
  offlineStatus:   ()     => ipcRenderer.invoke('offline-status'),
  offlineOutbox:   ()     => ipcRenderer.invoke('offline-outbox'),
  offlineSync:     (opts) => ipcRenderer.invoke('offline-sync', opts),
  offlineRetry:    (uuid) => ipcRenderer.invoke('offline-retry', uuid),
  offlineDiscard:  (uuid) => ipcRenderer.invoke('offline-discard', uuid),
  offlineEvents:   ()     => ipcRenderer.invoke('offline-events'),
  onOfflineStatus: (cb)   => ipcRenderer.on('offline-status', (_e, s) => cb(s)),

  // App version (shown in About modal, compared in Check for Updates)
  appVersion: () => ipcRenderer.invoke('app-version'),
});
