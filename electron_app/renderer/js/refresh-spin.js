'use strict';

// Spins the icon of every Refresh / Reload button while the click is loading data.
// Most click handlers do not say when they are done, so this follows the GET requests that
// start after the click (API reports them to track()) and stops once they have all finished.
// A new refresh button is covered when its id ends in "-refresh", "-reload" or "-refresh-btn".
window.RefreshSpin = (() => {
  const MIN_MS = 600;     // a fast answer still shows one turn
  const SETTLE_MS = 200;  // a follow-up request often starts right after the first one
  const MAX_MS = 20000;   // never spin forever
  const ID = /(^|-)(refresh|reload)(-btn)?$|^btn-refresh-/;
  const OTHER = '#crm-dash-apply, [data-act="refresh"], [data-tpos="refresh"], [data-inq-refresh-report]';
  const runs = new Set();

  // Some windows redraw themselves on refresh, which replaces the button
  function paint(run) {
    if (!run.btn.isConnected && run.btn.id) run.btn = document.getElementById(run.btn.id) || run.btn;
    run.btn.classList.add('is-refreshing');
  }

  function stop(run) {
    clearTimeout(run.timer);
    clearTimeout(run.limit);
    runs.delete(run);
    run.btn.classList.remove('is-refreshing');
  }

  function settle(run) {
    clearTimeout(run.timer);
    if (run.pending || !runs.has(run)) return;
    run.timer = setTimeout(() => stop(run), Math.max(SETTLE_MS, run.start + MIN_MS - Date.now()));
  }

  function start(btn) {
    runs.forEach(run => { if (run.btn === btn) stop(run); });
    const run = { btn, pending: 0, start: Date.now(), timer: 0, limit: 0 };
    runs.add(run);
    run.limit = setTimeout(() => stop(run), MAX_MS);
    paint(run);
    settle(run);
  }

  /** Called by API for each GET request. */
  function track(promise) {
    runs.forEach(run => {
      run.pending++;
      clearTimeout(run.timer);
      paint(run);
      const done = () => { run.pending--; settle(run); };
      promise.then(done, done);
    });
  }

  // Capture: runs before the button's own handler, so its first request is counted
  window.addEventListener('click', e => {
    const btn = e.target.closest?.('button');
    if (btn && !btn.disabled && (ID.test(btn.id) || btn.matches(OTHER))) start(btn);
  }, true);

  return { track };
})();
