/* global DemechConsentBrowserWalk */
(() => {
  'use strict';
  const cfg = window.DemechConsentBrowserWalk || window.PrivacyGateBrowserWalk;
  if (!cfg || !cfg.runId) return;

  // This script is only inserted for logged-in administrators on the scanned
  // public page itself. No iframe, no unrelated tabs, and no cookie values.
  const host = document.createElement('div');
  host.id = 'dmec-browser-scan-control';
  const root = host.attachShadow({ mode: 'closed' });
  const stylesheet = document.createElement('link');
  stylesheet.rel = 'stylesheet';
  stylesheet.href = cfg.styleUrl;
  root.innerHTML = `<section class="scan" role="status" aria-live="polite"><div class="layout"><div>
    <strong data-title></strong><p data-progress></p><p data-message></p>
    </div><div class="controls"><button type="button" data-retry hidden></button><a data-cancel></a></div></div></section>`;
  root.prepend(stylesheet);
  const title = root.querySelector('[data-title]');
  const progress = root.querySelector('[data-progress]');
  const message = root.querySelector('[data-message]');
  const retry = root.querySelector('[data-retry]');
  const cancel = root.querySelector('[data-cancel]');
  title.textContent = cfg.title;
  progress.textContent = cfg.progress.replace('%1$d', String(cfg.index + 1)).replace('%2$d', String(cfg.total));
  message.textContent = cfg.info;
  retry.textContent = cfg.retry;
  cancel.textContent = cfg.cancel;
  cancel.href = cfg.returnUrl;
  const ready = () => { document.body.append(host); };
  if (document.body) ready(); else document.addEventListener('DOMContentLoaded', ready, { once: true });

  function readPage() {
    const record = { url: cfg.url, cookies: [], storage: [], resources: [], consent: {} };
    record.cookies = document.cookie.split(';').map(part => part.trim().split('=')[0]).filter(Boolean).slice(0, 100);
    try {
      for (let i = 0; i < Math.min(localStorage.length, 100); i++) {
        const key = localStorage.key(i);
        if (key) record.storage.push(key);
      }
    } catch (_) { /* Storage may be restricted. */ }
    try {
      record.resources = performance.getEntriesByType('resource').map(entry => {
        try {
          const url = new URL(entry.name);
          if (!['http:', 'https:'].includes(url.protocol)) return '';
          let safe = (url.origin + url.pathname).slice(0, 400);
          if (/googletagmanager\.com$/i.test(url.hostname) && /\/gtag\/js$/i.test(url.pathname)) {
            const family = (url.searchParams.get('id') || '').match(/^(G|GT|AW|DC)-/i)?.[1];
            if (family) safe += '?id=' + family.toUpperCase() + '-REDACTED';
          }
          return safe;
        } catch (_) { return ''; }
      }).filter(Boolean).slice(0, 200);
    } catch (_) { /* Some resource timings are not visible. */ }
    try {
      const consentCfg = window.DemechConsentConfig || window.PrivacyGateConfig;
      if (consentCfg?.cookieName && consentCfg.policyVersion) {
        const raw = document.cookie.split(';').map(part => part.trim())
          .find(part => part.startsWith(consentCfg.cookieName + '='));
        let stored = raw ? JSON.parse(decodeURIComponent(raw.slice(consentCfg.cookieName.length + 1))) : null;
        if (!stored || stored.version !== consentCfg.policyVersion) stored = null;
        const categories = stored?.categories || {};
        ['analytics', 'marketing', 'preferences'].forEach(key => { record.consent[key] = categories[key] === true; });
      }
    } catch (_) { /* Unknown consent is not asserted. */ }
    return record;
  }

  let busy = false;
  async function sendPage() {
    if (busy) return;
    busy = true;
    retry.hidden = true;
    message.textContent = cfg.saving;
    message.classList.remove('error');
    try {
      const fields = new FormData();
      fields.append('action', 'dmec_browser_walk_step');
      fields.append('nonce', cfg.nonce);
      fields.append('run_id', cfg.runId);
      fields.append('index', String(cfg.index));
      fields.append('page', JSON.stringify(readPage()));
      fields.append('return_to', new URL(cfg.returnUrl).searchParams.get('tab') === 'overview' ? 'overview' : 'scanner');
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), 20000);
      let response;
      try {
        response = await fetch(cfg.ajaxUrl, { method: 'POST', body: fields, credentials: 'same-origin', signal: controller.signal });
      } finally { clearTimeout(timer); }
      const result = await response.json();
      if (!response.ok || !result.success || !result.data) throw new Error(result.data?.message || cfg.error);
      window.location.assign(result.data.complete ? result.data.returnUrl : result.data.nextUrl);
    } catch (error) {
      message.textContent = `${cfg.error} ${error?.message || ''}`;
      message.classList.add('error');
      retry.hidden = false;
    } finally { busy = false; }
  }
  retry.addEventListener('click', sendPage);
  let started = false;
  const start = () => {
    if (started) return;
    started = true;
    setTimeout(sendPage, 1700);
  };
  if (document.readyState === 'complete') start();
  else {
    window.addEventListener('load', start, { once: true });
    // Some themes embed resources that never finish loading. Still inspect the
    // page after a bounded delay rather than leaving the admin stranded.
    const fallback = () => setTimeout(start, 6000);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fallback, { once: true });
    else fallback();
  }
})();
