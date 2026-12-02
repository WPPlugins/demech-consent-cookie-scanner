/* global DemechConsentConfig */
(() => {
  'use strict';
  const cfg = window.DemechConsentConfig || window.PrivacyGateConfig;
  if (!cfg) return;
  const preview = cfg.previewMode === true;
  const optional = ['preferences', 'analytics', 'marketing'];
  const denied = () => ({ necessary: true, preferences: false, analytics: false, marketing: false });
  const allowed = () => ({ necessary: true, preferences: true, analytics: true, marketing: true });
  const cookieName = cfg.cookieName + '=';
  const legacyCookieName = cfg.legacyCookieName ? cfg.legacyCookieName + '=' : null;
  const root = document.documentElement;
  let storedReceipt = preview ? null : readCookie();
  // A full site reset must not reuse the old visitor identifier or receipt,
  // although a normal policy-text change can retain consent history continuity.
  if (storedReceipt?.version !== cfg.policyVersion && String(cfg.policyVersion).startsWith('reset-')) {
    storedReceipt = null;
  }
  let choices = storedReceipt?.version === cfg.policyVersion ? storedReceipt : null;
  let lastFocus = null;
  let processing = false;
  let uiScope = document;
  let originalRootOverflow = null;

  function lockPageScroll(locked) {
    if (locked) {
      if (originalRootOverflow === null) {
        originalRootOverflow = {
          value: root.style.getPropertyValue('overflow'),
          priority: root.style.getPropertyPriority('overflow')
        };
      }
      root.style.setProperty('overflow', 'hidden', 'important');
    } else if (originalRootOverflow !== null) {
      if (originalRootOverflow.value) root.style.setProperty('overflow', originalRootOverflow.value, originalRootOverflow.priority);
      else root.style.removeProperty('overflow');
      originalRootOverflow = null;
    }
  }

  function queryUI(selector) { return uiScope.querySelector(selector); }
  function queryAllUI(selector) { return uiScope.querySelectorAll(selector); }

  function mountUI() {
    const host = document.querySelector('[data-pg-ui-host]');
    if (!host) return;
    // Old browsers still receive the ordinary CSS-backed interface.
    if (typeof host.attachShadow === 'function') {
      const shadow = host.attachShadow({ mode: 'open' });
      if (cfg.shadowStyleUrl) {
        const stylesheet = document.createElement('link');
        stylesheet.rel = 'stylesheet';
        stylesheet.href = cfg.shadowStyleUrl;
        stylesheet.dataset.dmecShadowStyle = '1';
        shadow.appendChild(stylesheet);
      }
      [...host.children].forEach(child => shadow.appendChild(child));
      uiScope = shadow;
    }
    // Move it directly under body: transformed theme wrappers must not change
    // the positioning of the fixed dialog or floating button.
    if (host.parentNode !== document.body) document.body.appendChild(host);
    host.hidden = false;
    host.style.setProperty('display', 'contents', 'important');
  }

  function readCookie() {
    try {
      const cookies = document.cookie.split(';').map(v => v.trim());
      const value = cookies.find(v => v.startsWith(cookieName)) ||
        (legacyCookieName ? cookies.find(v => v.startsWith(legacyCookieName)) : null);
      if (!value) return null;
      const matchedName = value.startsWith(cookieName) ? cookieName : legacyCookieName;
      const record = JSON.parse(decodeURIComponent(value.substring(matchedName.length)));
      if (!record.categories || !optional.every(k => typeof record.categories[k] === 'boolean') || record.categories.necessary !== true) return null;
      if (!/^[a-f0-9-]{36}$/i.test(record.id || '')) return null;
      return record;
    } catch (_) { return null; }
  }

  function receiptSecret() {
    if (storedReceipt?.receipt && /^[a-f0-9]{64}$/i.test(storedReceipt.receipt)) return storedReceipt.receipt;
    if (!window.crypto?.getRandomValues) return null;
    const bytes = new Uint8Array(32);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
  }

  function visitorId() {
    if (storedReceipt?.id) return storedReceipt.id;
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    const bytes = new Uint8Array(16);
    if (window.crypto?.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
  }

  function writeCookie(record) {
    const suffix = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${cookieName}${encodeURIComponent(JSON.stringify(record))}; Path=/; Max-Age=${180 * 86400}; SameSite=Lax${suffix}`;
    if (legacyCookieName) document.cookie = `${legacyCookieName}; Path=/; Max-Age=0; SameSite=Lax${suffix}`;
  }

  function clearConsentCookie() {
    const suffix = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${cookieName}; Path=/; Max-Age=0; SameSite=Lax${suffix}`;
    if (legacyCookieName) document.cookie = `${legacyCookieName}; Path=/; Max-Age=0; SameSite=Lax${suffix}`;
  }

  function rememberMessage(message) {
    try { window.sessionStorage.setItem('dmec_history_message', message); } catch (_) {}
  }

  function showNotice(message) {
    if (!message) return;
    const shell = queryUI('[data-pg-root]');
    if (!shell) return;
    const target = choices ? uiScope : queryUI('[data-pg-banner]');
    if (!target) return;
    let notice = target.querySelector('[data-pg-history-notice]');
    if (!notice) {
      notice = document.createElement('p');
      notice.className = choices ? 'pg-history-toast' : 'pg-history-notice';
      notice.setAttribute('data-pg-history-notice', '');
      notice.setAttribute('role', 'status');
      if (choices) target.append(notice);
      else target.prepend(notice);
    }
    notice.textContent = message;
  }

  function consumeNotice() {
    try {
      const message = window.sessionStorage.getItem('dmec_history_message');
      if (message) {
        window.sessionStorage.removeItem('dmec_history_message');
        showNotice(message);
      }
    } catch (_) {}
  }

  function resetLocalConsent(message) {
    // History erasure is separate from third-party data. Deny all optional
    // processing immediately and reload to unload existing optional SDKs.
    choices = null;
    storedReceipt = null;
    clearConsentCookie();
    googleUpdate();
    notifyWordPress();
    document.dispatchEvent(new CustomEvent('privacygate:consent-changed', { detail: { categories: denied() } }));
    rememberMessage(message || cfg.receiptMessages?.reset || 'Your cookie choice has been reset.');
    lockPageScroll(false);
    window.location.reload();
  }

  function current() { return choices?.categories || denied(); }
  function permitted(category) { return category === 'necessary' || current()[category] === true; }

  function googleUpdate() {
    const state = current();
    if (typeof window.gtag === 'function') {
      window.gtag('consent', 'update', {
        analytics_storage: state.analytics ? 'granted' : 'denied',
        ad_storage: state.marketing ? 'granted' : 'denied',
        ad_user_data: state.marketing ? 'granted' : 'denied',
        ad_personalization: state.marketing ? 'granted' : 'denied',
        personalization_storage: state.preferences ? 'granted' : 'denied'
      });
    }
  }

  function notifyWordPress() {
    window.wp_consent_type = 'optin';
    document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
    if (typeof window.wp_set_consent !== 'function') return;
    const state = current();
    const map = {
      functional: true,
      preferences: state.preferences,
      statistics: state.analytics,
      'statistics-anonymous': state.analytics,
      marketing: state.marketing
    };
    Object.entries(map).forEach(([category, granted]) => {
      window.wp_set_consent(category, granted ? 'allow' : 'deny');
    });
  }

  function prepareEmbedPlaceholders() {
    document.querySelectorAll('.pg-embed[data-pg-embed-src]').forEach(host => {
      // Declarative Shadow DOM is used on modern browsers. Hydrate the same
      // template in older engines that support attachShadow but not DSD.
      if (!host.shadowRoot && typeof host.attachShadow === 'function') {
        const template = host.querySelector('template[data-pg-embed-template]');
        if (template?.content) {
          const shadow = host.attachShadow({ mode: 'open' });
          shadow.appendChild(template.content.cloneNode(true));
          template.remove();
        }
      }
      if (!host.shadowRoot || host.dataset.pgEmbedBound === '1') return;
      // WordPress enqueues the same external CSS; link it inside the isolated
      // ShadowRoot because document-level styles do not cross this boundary.
      if (cfg.embedStyleUrl && !host.shadowRoot.querySelector('[data-dmec-embed-style]')) {
        const stylesheet = document.createElement('link');
        stylesheet.rel = 'stylesheet';
        stylesheet.href = cfg.embedStyleUrl;
        stylesheet.dataset.dmecEmbedStyle = '1';
        host.shadowRoot.prepend(stylesheet);
      }
      host.dataset.pgEmbedBound = '1';
      host.shadowRoot.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof Element)) return;
        if (target.closest('[data-pg-open]')) { openPanel(target); return; }
        if (!target.closest('[data-pg-load-embed]') || host.classList.contains('pg-embed-loaded')) return;
        const src = host.dataset.pgEmbedSrc;
        if (!src || !event.isTrusted) return;
        const iframe = document.createElement('iframe');
        iframe.title = host.dataset.pgEmbedTitle || 'External content';
        iframe.loading = 'lazy';
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        iframe.allowFullscreen = true;
        iframe.className = 'dmec-embed-frame';
        iframe.slot = 'pg-embed-content';
        const guard = window.DemechConsentEarlyGuard || window.PrivacyGateEarlyGuard;
        // When the early guard is active, use its restricted trusted-click path.
        // It does not change the visitor's saved category consent.
        if (guard && typeof guard.loadEmbedOnClick === 'function') {
          if (!guard.loadEmbedOnClick(event, iframe, src)) return;
        } else {
          iframe.src = src;
        }
        host.replaceChildren(iframe);
        host.classList.add('pg-embed-loaded');
      });
    });
  }

  async function activateDeferred() {
    if (processing) return;
    processing = true;
    try {
      const nodes = [...document.querySelectorAll('script[data-pg-category]:not([data-pg-done]),img[data-pg-category]:not([data-pg-done]),link[data-pg-href]:not([data-pg-done]),.pg-embed[data-pg-category]:not([data-pg-done]),iframe[data-pg-src]:not([data-pg-done])')];
      for (const node of nodes) {
        const category = node.dataset.pgCategory;
        if (!permitted(category) || !node.isConnected) continue;
        node.dataset.pgDone = '1';
        if (node.tagName === 'IFRAME') {
          node.src = node.dataset.pgSrc;
          continue;
        }
        if (node.tagName === 'LINK') {
          node.rel = node.dataset.pgOriginalRel || 'stylesheet';
          node.href = node.dataset.pgHref;
          continue;
        }
        if (node.tagName === 'IMG') {
          if (node.dataset.pgSrcset) node.srcset = node.dataset.pgSrcset;
          if (node.dataset.pgSrc) node.src = node.dataset.pgSrc;
          else node.removeAttribute('src');
          continue;
        }
        if (node.classList.contains('pg-embed')) {
          const iframe = document.createElement('iframe');
          iframe.title = node.dataset.pgEmbedTitle || 'External content';
          iframe.loading = 'lazy';
          iframe.referrerPolicy = 'strict-origin-when-cross-origin';
          iframe.allowFullscreen = true;
          iframe.className = 'dmec-embed-frame';
          if (node.shadowRoot) iframe.slot = 'pg-embed-content';
          // Add the iframe after building its attributes; the early guard still
          // checks the source against the visitor's stored consent.
          iframe.src = node.dataset.pgEmbedSrc;
          node.replaceChildren(iframe);
          node.classList.add('pg-embed-loaded');
          continue;
        }
        const script = document.createElement('script');
        [...node.attributes].forEach(attr => {
          if (attr.name === 'type' || attr.name.startsWith('data-pg-') || attr.name === 'src') return;
          script.setAttribute(attr.name, attr.value);
        });
        if (node.dataset.pgOrigType) script.type = node.dataset.pgOrigType;
        if (node.dataset.pgSrc) {
          // Load known external dependencies in DOM order, then execute their inline followers.
          script.async = false;
          const loaded = new Promise(resolve => {
            script.onload = resolve;
            script.onerror = resolve;
          });
          script.src = node.dataset.pgSrc;
          node.replaceWith(script);
          await loaded;
        } else {
          script.textContent = node.textContent;
          node.replaceWith(script);
        }
      }
    } finally {
      processing = false;
      // Process tags inserted while an earlier external script was loading.
      if ([...document.querySelectorAll('script[data-pg-category]:not([data-pg-done]),img[data-pg-category]:not([data-pg-done]),link[data-pg-href]:not([data-pg-done]),.pg-embed[data-pg-category]:not([data-pg-done]),iframe[data-pg-src]:not([data-pg-done])')].some(n => permitted(n.dataset.pgCategory))) {
        queueMicrotask(() => { void activateDeferred(); });
      }
    }
  }

  function save(categories, decision) {
    if (preview) {
      choices = { version: cfg.policyVersion, categories: { necessary: true, ...categories } };
      hideAll();
      return; // Never persist, track or reload from the admin preview.
    }
    const record = {
      id: visitorId(), version: cfg.policyVersion, timestamp: new Date().toISOString(),
      ...(cfg.receiptEnabled ? { receipt: receiptSecret() } : {}),
      categories: { necessary: true, ...categories }
    };
    const previous = choices?.categories;
    choices = record;
    storedReceipt = record;
    writeCookie(record);
    googleUpdate();
    notifyWordPress();
    document.dispatchEvent(new CustomEvent('privacygate:consent-changed', { detail: { categories: record.categories } }));
    // Consent is effective immediately, independently from the audit endpoint.
    // Unlike older releases, audit errors are never silently mistaken for success.
    const logChoice = async () => {
      if (cfg.receiptEnabled && !record.receipt) throw new Error('missing-crypto');
      const payload = JSON.stringify({ visitorId: record.id, receipt: record.receipt, policyVersion: record.version, categories: record.categories, decision });
      const headers = { 'Content-Type': 'application/json' };
      if (cfg.authNonce) headers['X-WP-Nonce'] = cfg.authNonce;
      const response = await fetch(cfg.consentEndpoint, { method: 'POST', headers, body: payload, credentials: 'same-origin', keepalive: true });
      if (!response.ok) {
        const error = new Error(`consent-log-${response.status}`);
        error.status = response.status;
        throw error;
      }
      const result = await response.json();
      if (result?.saved !== true) throw new Error('invalid-consent-response');
    };
    // Retry a temporary network/server failure, not validation or permission errors.
    let completed = false;
    const logging = logChoice().catch(async error => {
      if (typeof error.status === 'number' && error.status < 500) throw error;
      await new Promise(resolve => setTimeout(resolve, 300));
      return logChoice();
    }).then(() => { completed = true; }).catch(() => {
      completed = true;
      rememberMessage(cfg.receiptMessages?.saveFailed || 'Your choice was saved, but consent history could not be recorded.');
    });
    hideAll();
    if (!previous || optional.some(key => previous[key] !== record.categories[key])) {
      Promise.race([logging, new Promise(resolve => setTimeout(resolve, 3500))]).finally(() => {
        if (!completed) rememberMessage(cfg.receiptMessages?.saveFailed || 'Unable to confirm consent history was saved.');
        window.location.reload();
      });
    } else {
      // If no reload is required, surface a failed audit attempt on this page.
      logging.then(() => {
        try {
          const message = sessionStorage.getItem('dmec_history_message');
          if (message) { sessionStorage.removeItem('dmec_history_message'); showNotice(message); }
        } catch (_) {}
      });
    }
  }

  function hideAll() {
    const shell = queryUI('[data-pg-root]');
    if (!shell) return;
    shell.querySelector('[data-pg-banner]').hidden = !!choices;
    shell.querySelector('[data-pg-panel]').hidden = true;
    shell.querySelector('[data-pg-backdrop]').hidden = true;
    shell.hidden = !!choices;
    const reopen = queryUI('.pg-reopen');
    if (reopen) reopen.hidden = !choices;
    root.classList.remove('pg-modal-open');
    lockPageScroll(false);
    if (lastFocus && lastFocus.isConnected) lastFocus.focus();
  }

  function openPanel(trigger) {
    const shell = queryUI('[data-pg-root]');
    if (!shell) return;
    lastFocus = trigger || document.activeElement;
    shell.hidden = false;
    shell.querySelector('[data-pg-banner]').hidden = true;
    shell.querySelector('[data-pg-panel]').hidden = false;
    shell.querySelector('[data-pg-backdrop]').hidden = false;
    optional.forEach(key => {
      const input = shell.querySelector(`[data-pg-category="${key}"]`);
      if (input) input.checked = current()[key];
    });
    const receiptTools = shell.querySelector('[data-pg-receipt-tools]');
    if (receiptTools) receiptTools.hidden = !choices?.receipt;
    root.classList.add('pg-modal-open');
    lockPageScroll(true);
    shell.querySelector('[data-pg-close]')?.focus();
  }

  function initUI() {
    const shell = queryUI('[data-pg-root]');
    if (!shell) return;
    const reopen = queryUI('.pg-reopen');
    if (reopen) reopen.hidden = !choices;
    if (!choices) {
      shell.hidden = false;
      shell.querySelector('[data-pg-banner]').hidden = false;
    }
    if (!preview) consumeNotice();
    const onUIClick = event => {
      const element = event.target;
      const trigger = element instanceof Element ? element.closest('[data-pg-open],[data-pg-reject],[data-pg-accept],[data-pg-customize],[data-pg-save],[data-pg-close],[data-pg-receipt-view],[data-pg-receipt-export],[data-pg-receipt-erase]') : null;
      if (!trigger) return;
      if (trigger.matches('[data-pg-open],[data-pg-customize]')) openPanel(trigger);
      else if (trigger.matches('[data-pg-reject]')) save(denied(), choices ? 'withdraw' : 'reject');
      else if (trigger.matches('[data-pg-accept]')) save(allowed(), 'accept');
      else if (trigger.matches('[data-pg-save]')) {
        const selected = denied();
        optional.forEach(k => { selected[k] = !!shell.querySelector(`[data-pg-category="${k}"]`)?.checked; });
        save(selected, 'custom');
      } else if (trigger.matches('[data-pg-close]')) hideAll();
      else if (trigger.matches('[data-pg-receipt-view]')) { void receiptAction('view'); }
      else if (trigger.matches('[data-pg-receipt-export]')) { void receiptAction('export'); }
      else if (trigger.matches('[data-pg-receipt-erase]')) { void receiptAction('erase'); }
    };
    // A native click outside the Shadow DOM (for example, a shortcode link)
    // continues to open the same preferences panel.
    document.addEventListener('click', onUIClick);
    if (uiScope !== document) uiScope.addEventListener('click', onUIClick);
    shell.querySelector('[data-pg-backdrop]')?.addEventListener('click', hideAll);
    document.addEventListener('keydown', event => {
      const panel = shell.querySelector('[data-pg-panel]');
      if (panel.hidden) return;
      if (event.key === 'Escape') { event.preventDefault(); hideAll(); }
      if (event.key === 'Tab') {
        const focusable = [...panel.querySelectorAll('button:not(:disabled),input:not(:disabled),a[href]')].filter(el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
        if (!focusable.length) return;
        const first = focusable[0], last = focusable[focusable.length - 1];
        const activeElement = uiScope !== document ? uiScope.activeElement : document.activeElement;
        if (event.shiftKey && activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && activeElement === last) { event.preventDefault(); first.focus(); }
      }
    });
  }

  function renderHistory(result) {
    const container = queryUI('[data-pg-receipt-events]');
    if (!container) return;
    container.replaceChildren();
    const events = Array.isArray(result.events) ? result.events : [];
    for (const item of events) {
      const row = document.createElement('div');
      row.className = 'pg-receipt-event';
      const title = document.createElement('strong');
      title.textContent = cfg.receiptMessages?.decisions?.[item.decision] || String(item.decision || 'Choice');
      const meta = document.createElement('small');
      meta.textContent = String(item.timestampUtc || '') + ' UTC';
      const categories = document.createElement('span');
      const selected = Object.entries(item.categories || {}).filter(([key, active]) => key !== 'necessary' && active === true).map(([key]) => key);
      categories.textContent = selected.length
        ? selected.map(key => cfg.receiptMessages?.categoryLabels?.[key] || key).join(', ')
        : (cfg.receiptMessages?.necessaryOnly || 'Necessary only');
      row.append(title, meta, categories);
      container.appendChild(row);
    }
    container.hidden = events.length === 0;
  }

  async function receiptAction(action) {
    const status = queryUI('[data-pg-receipt-status]');
    if (!choices?.id || !choices?.receipt || !cfg.receiptEnabled) {
      if (status) status.textContent = cfg.receiptMessages?.unavailable || 'No consent history receipt is available.';
      return;
    }
    if (action === 'erase' && !window.confirm(cfg.receiptMessages?.confirm || 'Erase your history?')) return;
    const buttons = [...queryAllUI('[data-pg-receipt-view],[data-pg-receipt-export],[data-pg-receipt-erase]')];
    buttons.forEach(button => { button.disabled = true; });
    if (status) status.textContent = '';
    try {
      const url = action === 'erase' ? cfg.receiptEraseEndpoint : cfg.receiptExportEndpoint;
      const response = await fetch(url, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', ...(cfg.authNonce ? { 'X-WP-Nonce': cfg.authNonce } : {}) },
        body: JSON.stringify({ visitorId: choices.id, receipt: choices.receipt })
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok) {
        const error = new Error(result.code || `http-${response.status}`);
        error.code = result.code;
        throw error;
      }
      if (action === 'erase') {
        if (result.erased !== true || !Number.isInteger(result.count) || result.count < 1) throw new Error('empty-erasure');
        resetLocalConsent(cfg.receiptMessages?.reset);
        return;
      }
      if (!Array.isArray(result.events)) throw new Error('invalid-history');
      if (action === 'view') {
        renderHistory(result);
        if (status) status.textContent = result.events.length
          ? (cfg.receiptMessages?.viewed || 'Your recorded history is shown below.')
          : (cfg.receiptMessages?.empty || 'No recorded decisions.');
      } else {
        const blob = new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'demech-consent-cookie-scanner-consent-history.json';
        document.body.appendChild(link);
        link.click();
        link.remove();
        // Revoking immediately may cancel downloads in Firefox and Safari.
        setTimeout(() => URL.revokeObjectURL(url), 30000);
        if (status) status.textContent = cfg.receiptMessages?.exported || 'Your history has been downloaded.';
      }
    } catch (error) {
      if (action === 'erase' && error.code === 'dmec_no_receipt') {
        // Nothing proved by this browser could be deleted on the server.
        // Reset only the local choice and explain the limitation to the visitor.
        resetLocalConsent(cfg.receiptMessages?.resetNoRecords);
        return;
      }
      if (status) status.textContent = error.code === 'dmec_no_receipt'
        ? (cfg.receiptMessages?.notFound || 'No matching server history was found.')
        : error.code === 'dmec_rate_limited'
          ? (cfg.receiptMessages?.tooMany || 'Too many requests.')
          : (cfg.receiptMessages?.error || 'The request failed.');
    } finally {
      buttons.forEach(button => { button.disabled = false; });
    }
  }

  async function browserProbe() {
    if (!cfg.probeEndpoint || !cfg.probeNonce) return;
    const cookies = document.cookie.split(';').map(s => s.trim().split('=')[0]).filter(Boolean);
    const storage = [];
    try { for (let i = 0; i < localStorage.length; i++) storage.push(localStorage.key(i)); } catch (_) {}
    const resources = performance.getEntriesByType('resource').map(entry => {
      try { const u = new URL(entry.name); return u.origin + u.pathname; } catch (_) { return ''; }
    }).filter(Boolean);
    let message = cfg.scannerMessages?.success || 'Browser check saved.';
    try {
      const response = await fetch(cfg.probeEndpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.probeNonce }, body: JSON.stringify({ cookies, storage, resources, consent: current(), page: location.href }) });
      if (!response.ok) throw new Error('Scan could not be saved');
    } catch (_) { message = cfg.scannerMessages?.error || 'Browser check could not be saved.'; }
    const toast = document.createElement('div');
    toast.className = 'pg-probe-toast';
    toast.textContent = message + ' ' + (cfg.scannerMessages?.review || 'Review results in Demech Consent → Cookie scanner.');
    document.body.appendChild(toast);
  }

  if (preview) {
    // This runs in a sandboxed iframe. Only messages from its embedding admin
    // document may change the demo; no data is sent or stored.
    window.addEventListener('message', event => {
      if (event.source !== window.parent || !event.data || typeof event.data !== 'object') return;
      const shell = queryUI('[data-pg-root]');
      if (!shell) return;
      if (event.data.type === 'pg:preview:theme') {
        const settings = event.data.theme || {};
        const panel = queryUI('[data-pg-root]');
        if (panel) {
          const colors = { accent: '--pg-accent', surface: '--pg-surface', text: '--pg-text-color' };
          Object.entries(colors).forEach(([key, property]) => {
            if (typeof settings[key] === 'string' && /^#[0-9a-fA-F]{6}$/.test(settings[key])) {
              panel.style.setProperty(property, settings[key]);
              document.querySelector('[data-pg-ui-host]')?.style.setProperty(property, settings[key]);
            }
          });
          if (/^(bottom|top|center)$/.test(settings.position || '')) panel.dataset.pgThemePosition = settings.position;
          if (/^(left|right)$/.test(settings.floating || '')) {
            panel.dataset.pgFloatingPosition = settings.floating;
            const host = document.querySelector('[data-pg-ui-host]');
            if (host) host.dataset.pgFloatingPosition = settings.floating;
          }
          if (/^\d{1,2}$/.test(String(settings.radius)) && Number(settings.radius) <= 28) panel.style.setProperty('--pg-radius', `${Number(settings.radius)}px`);
          if (/^\d{2,3}$/.test(String(settings.scale)) && Number(settings.scale) >= 90 && Number(settings.scale) <= 120) panel.style.setProperty('--pg-text-scale', String(Number(settings.scale) / 100));
        }
      }
      if (event.data.type === 'pg:preview:language') {
        const p = event.data.phrases || {};
        const mapping = {
          'Privacy policy': '.pg-banner-copy a', 'Cookie settings': '.pg-eyebrow',
          'Choose which cookies to allow': '#pg-panel-title',
          'Only essential cookies are always on. Choose which other cookies you want to allow.': '.pg-panel-intro',
          'Always active': '.pg-required', 'Privacy': '.pg-reopen span',
          'Your consent history': '.pg-receipt-tools summary',
          'View my history': '[data-pg-receipt-view]',
          'Download my history': '[data-pg-receipt-export]',
          'Erase my history': '[data-pg-receipt-erase]'
        };
        for (const [key, selector] of Object.entries(mapping)) {
          if (typeof p[key] === 'string') queryAllUI(selector).forEach(el => { el.textContent = p[key]; });
        }
        const choices = [...queryAllUI('.pg-choice')];
        const groups = [
          ['Necessary', 'Required to keep the website working.'],
          ['Preferences', 'Remember your optional site settings.'],
          ['Analytics', 'See how visitors use our website so we can improve it.'],
          ['Marketing', 'Show relevant ads and measure ad results.']
        ];
        groups.forEach(([name, description], index) => {
          if (!choices[index]) return;
          const strong = choices[index].querySelector('strong');
          const small = choices[index].querySelector('small');
          if (strong && typeof p[name] === 'string') strong.textContent = p[name];
          if (small && typeof p[description] === 'string') small.textContent = p[description];
        });
      }
      if (event.data.type === 'pg:preview:text') {
        const labels = event.data.copy || {};
        const targets = {
          banner_title: ['#pg-title'], banner_description: ['#pg-description'],
          reject_label: ['[data-pg-reject]'], accept_label: ['[data-pg-accept]'],
          customize_label: ['[data-pg-customize]'], save_label: ['[data-pg-save]']
        };
        Object.keys(targets).forEach(key => {
          if (typeof labels[key] !== 'string') return;
          targets[key].forEach(selector => queryAllUI(selector).forEach(node => { node.textContent = labels[key]; }));
        });
      }
      if (event.data.type === 'pg:preview:banner') {
        choices = null;
        root.classList.remove('pg-modal-open');
        lockPageScroll(false);
        shell.hidden = false;
        shell.querySelector('[data-pg-banner]').hidden = false;
        shell.querySelector('[data-pg-panel]').hidden = true;
        shell.querySelector('[data-pg-backdrop]').hidden = true;
        const button = queryUI('.pg-reopen');
        if (button) button.hidden = true;
      }
      if (event.data.type === 'pg:preview:preferences') openPanel(null);
      if (event.data.type === 'pg:preview:floating') {
        choices = { version: cfg.policyVersion, categories: denied() };
        hideAll();
      }
    });
  }

  window.DemechConsent = Object.freeze({
    hasConsent: permitted,
    getConsent: () => ({ ...current() }),
    openSettings: () => openPanel(document.activeElement)
  });
  // Compatibility with integrations written against earlier plugin releases.
  window.PrivacyGate = window.DemechConsent;
  // Set consent before any deferred tracking code is activated.
  googleUpdate();
  notifyWordPress();
  // Observe deferred tags inserted by the HTML parser on return visits.
  if (choices) {
    const observer = new MutationObserver(() => { void activateDeferred(); });
    observer.observe(document, { childList: true, subtree: true });
  }
  function onReady() {
    mountUI();
    initUI();
    prepareEmbedPlaceholders();
    // Elementor and other page builders may insert map widgets after load.
    // Hydration only adds placeholder UI; consent enforcement remains in the guard.
    const placeholderObserver = new MutationObserver(prepareEmbedPlaceholders);
    placeholderObserver.observe(document.body, { childList: true, subtree: true });
    notifyWordPress();
    if (choices) void activateDeferred();
    if (cfg.probeEndpoint) {
      if (document.readyState === 'complete') setTimeout(browserProbe, 900);
      else window.addEventListener('load', () => setTimeout(browserProbe, 900), { once: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReady, { once: true });
  else onReady();
})();
