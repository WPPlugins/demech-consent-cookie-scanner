/* global PGAdmin */
(() => {
  'use strict';
  const config = window.DMECAdmin;
  if (!config) return;

  // Scan public HTML in batches first. An explicitly approved browser check
  // then moves to the actual website (top-level navigation, not a hidden iframe).
  async function scanRequest(action, fields = {}) {
    const data = new FormData();
    data.append('action', action);
    data.append('nonce', config.nonce);
    Object.entries(fields).forEach(([key, value]) => data.append(key, value));
    const response = await fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data });
    const result = await response.json();
    if (!response.ok || !result.success) {
      throw new Error(result.data?.message || config.scanError || 'Scan failed');
    }
    return result.data;
  }

  const formatScan = (template, first, second) => template.replace('%1$d', String(first)).replace('%2$d', String(second));

  async function scanWebsite(onProgress = () => {}, browserAccess = false, returnTo = 'scanner') {
    let progress = await scanRequest('dmec_scan_start', { browser_access: browserAccess ? '1' : '0' });
    const maxBatches = 600;
    let attempts = 0;
    while (progress.active && attempts++ < maxBatches) {
      onProgress(formatScan(config.scanPagesProgress || 'Checking pages: %1$d of %2$d', progress.checked, progress.total));
      progress = await scanRequest('dmec_scan_batch', { scan_id: progress.id, dmec_origin: returnTo });
    }
    if (progress.active || !progress.complete) throw new Error('The scan did not finish. Try again to resume.');
    if (browserAccess && (!Array.isArray(progress.sample) || !progress.sample.length)) {
      throw new Error(config.browserNoPages || 'No public pages were available to inspect in the browser.');
    }
    if (browserAccess && Array.isArray(progress.sample) && progress.sample.length && !progress.browserVisitUrl) {
      throw new Error(config.browserOriginError || 'Browser inspection could not start because the public site and admin addresses differ.');
    }
    if (browserAccess && progress.browserVisitUrl) {
      window.location.assign(progress.browserVisitUrl);
      return { redirected: true };
    }
    return { pages: progress.checked, summary: progress.summary || { pages: progress.checked, cookies: 0, attention: [] }, redirected: false };
  }

  const scanForm = document.querySelector('.pg-scan-form');
  if (scanForm) {
    scanForm.addEventListener('submit', async event => {
      event.preventDefault();
      const button = scanForm.querySelector('button');
      if (!button || button.disabled) return;
      const original = button.innerHTML;
      const status = scanForm.querySelector('.pg-scan-live-status');
      button.disabled = true;
      button.textContent = config.scanInProgress || 'Scanning public pages…';
      try {
        const allowBrowser = Boolean(scanForm.querySelector('[data-pg-browser-access]')?.checked);
        const result = await scanWebsite(text => { if (status) status.textContent = text; }, allowBrowser);
        if (!result.redirected) window.location.reload();
      } catch (error) {
        button.disabled = false;
        button.innerHTML = original;
        const alert = document.createElement('div');
        alert.className = 'pg-flash';
        alert.setAttribute('role', 'alert');
        alert.textContent = (config.scanErrorPrefix || 'Scan could not complete: ') + error.message;
        scanForm.insertAdjacentElement('beforebegin', alert);
      }
    });
  }

  // Site-wide setup state is stored in WordPress; the three steps are purely UI.
  // Existing websites won't be interrupted by upgrading. Reset explicitly reopens it.
  const wizard = document.querySelector('[data-pg-setup]');
  if (wizard) {
    const dialog = wizard.querySelector('[role="dialog"]');
    const pages = [...wizard.querySelectorAll('[data-pg-setup-step]')];
    const labels = [...wizard.querySelectorAll('[data-pg-setup-step-label]')];
    const summaryContainer = wizard.querySelector('[data-pg-setup-summary]');
    const message = wizard.querySelector('[data-pg-setup-message]');
    const scanButton = wizard.querySelector('[data-pg-setup-scan]');
    let currentStep = 1;

    function renderSummary(source) {
      summaryContainer.replaceChildren();
      const data = source || {};
      const pagesChecked = Number.isFinite(Number(data.pages)) ? Number(data.pages) : 0;
      const cookiesFound = Number.isFinite(Number(data.cookies)) ? Number(data.cookies) : 0;
      const description = document.createElement('p');
      if (pagesChecked === 0) {
        description.textContent = config.wizardNoScan || 'No pages have been scanned yet.';
      } else {
        description.textContent = (config.wizardCounts || 'Pages checked: %1$d · Cookies found: %2$d')
          .replace('%1$d', String(pagesChecked)).replace('%2$d', String(cookiesFound));
      }
      summaryContainer.append(description);
      const items = Array.isArray(data.attention) ? data.attention : [];
      if (items.length === 0 && pagesChecked > 0) {
        const message = document.createElement('p');
        message.textContent = config.wizardNoFlags || 'No findings currently need review. This does not prove compliance.';
        summaryContainer.append(message);
      }
      if (items.length > 0) {
        const list = document.createElement('ul');
        list.className = 'pg-wizard-findings';
        items.slice(0, 8).forEach(item => {
          if (!item || typeof item.title !== 'string') return;
          const entry = document.createElement('li');
          const heading = document.createElement('strong');
          heading.textContent = item.title;
          entry.append(heading);
          if (typeof item.description === 'string') {
            const detail = document.createElement('p');
            detail.textContent = item.description;
            entry.append(detail);
          }
          if (['scanner', 'declaration'].includes(item.tab)) {
            const link = document.createElement('a');
            link.href = `${config.adminBase}&tab=${item.tab}`;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = config.wizardReview || 'Review';
            entry.append(link);
          }
          list.append(entry);
        });
        summaryContainer.append(list);
      }
    }

    function showStep(step) {
      currentStep = Math.max(1, Math.min(3, step));
      pages.forEach(page => { page.hidden = Number(page.dataset.pgSetupStep) !== currentStep; });
      labels.forEach(label => {
        if (Number(label.dataset.pgSetupStepLabel) === currentStep) label.setAttribute('aria-current', 'step');
        else label.removeAttribute('aria-current');
      });
      const title = pages.find(page => !page.hidden)?.querySelector('h3');
      if (title) { title.tabIndex = -1; title.focus({ preventScroll: true }); }
    }

    wizard.querySelectorAll('[data-pg-setup-next]').forEach(button => {
      button.addEventListener('click', () => showStep(currentStep + 1));
    });
    wizard.querySelectorAll('[data-pg-setup-back]').forEach(button => {
      button.addEventListener('click', () => showStep(currentStep - 1));
    });
    scanButton?.addEventListener('click', async () => {
      if (scanButton.disabled) return;
      scanButton.disabled = true;
      wizard.setAttribute('aria-busy', 'true');
      const original = scanButton.textContent;
      scanButton.textContent = config.scanInProgress || 'Scanning public pages…';
      message.textContent = '';
      try {
        const allowBrowser = Boolean(wizard.querySelector('[data-pg-browser-access]')?.checked);
        const result = await scanWebsite(text => { message.textContent = text; }, allowBrowser, 'overview');
        if (result.redirected) return;
        renderSummary(result.summary);
        message.textContent = config.wizardScanDone || 'Scan completed.';
        showStep(2);
      } catch (error) {
        message.textContent = (config.scanErrorPrefix || 'Scan could not complete: ') + error.message;
        message.setAttribute('role', 'alert');
      } finally {
        scanButton.disabled = false;
        scanButton.textContent = original;
        wizard.removeAttribute('aria-busy');
      }
    });

    // Keep focus inside the modal, including keyboard-only operation.
    wizard.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        event.preventDefault();
        wizard.querySelector('.pg-wizard-dismiss')?.requestSubmit();
        return;
      }
      if (event.key !== 'Tab') return;
      const tabbable = [...dialog.querySelectorAll('button:not([disabled]), a[href], select, input:not([type="hidden"])')]
        .filter(node => node.getClientRects().length > 0);
      if (!tabbable.length) return;
      const first = tabbable[0];
      const last = tabbable[tabbable.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    renderSummary(config.wizardSummary);
    if (config.browserReturned) showStep(2);
    document.body.classList.add('pg-wizard-open');
    scanButton?.focus({ preventScroll: true });
  }

  const editor = document.querySelector('.pg-banner-form');
  const frame = document.querySelector('[data-pg-preview-frame]');
  if (!editor || !frame) return;

  // Built-in languages are preview-only. No redundant custom translation editor.
  const languageSelect = document.querySelector('[data-pg-preview-language]');
  const stage = document.querySelector('[data-pg-preview-stage]');
  const keys = ['banner_title', 'banner_description', 'accept_label', 'reject_label', 'customize_label', 'save_label'];
  const names = {
    en: 'English', el: 'Ελληνικά', fr: 'Français', de: 'Deutsch', es: 'Español',
    it: 'Italiano', pt: 'Português', nl: 'Nederlands', pl: 'Polski',
    ro: 'Română', tr: 'Türkçe', uk: 'Українська'
  };
  const supported = Object.keys(config.previewCopies || {});
  supported.forEach(language => {
    const option = new Option(names[language] || language, language);
    languageSelect?.add(option);
  });
  let previewMode = 'banner';
  const field = key => editor.elements.namedItem(`pg[${key}]`);
  const themeControls = [...editor.querySelectorAll('[data-pg-theme-control]')];
  const themeField = key => editor.elements.namedItem(`pg[${key}]`);

  function send(type, data = {}) {
    frame.contentWindow?.postMessage({ type: `pg:preview:${type}`, ...data }, '*');
  }
  function updatePreview() {
    const locale = languageSelect?.value || 'base';
    const language = locale === 'base' ? config.baseLanguage : locale;
    const builtIn = (config.previewCopies || {})[language] || config.defaultCopy || {};
    const text = {};
    keys.forEach(key => { text[key] = locale === 'base' ? (field(key)?.value || builtIn[key] || '') : (builtIn[key] || ''); });
    send('language', { phrases: (config.previewStrings || {})[language] || {} });
    send('text', { copy: text });
    send('theme', { theme: {
      accent: themeField('theme_accent')?.value,
      surface: themeField('theme_surface')?.value,
      text: themeField('theme_text')?.value,
      position: themeField('theme_position')?.value,
      floating: themeField('theme_floating')?.value,
      radius: themeField('theme_radius')?.value,
      scale: themeField('theme_scale')?.value
    } });
  }

  function switchView(view) {
    previewMode = view;
    document.querySelectorAll('[data-pg-preview-mode]').forEach(button => {
      const active = button.dataset.pgPreviewMode === view;
      button.classList.toggle('pg-current', active);
      button.setAttribute('aria-pressed', String(active));
    });
    send(view);
    updatePreview();
  }
  document.querySelectorAll('[data-pg-preview-mode]').forEach(button => {
    button.addEventListener('click', () => switchView(button.dataset.pgPreviewMode));
  });
  document.querySelectorAll('[data-pg-preview-device]').forEach(button => {
    button.addEventListener('click', () => {
      const mobile = button.dataset.pgPreviewDevice === 'mobile';
      stage?.classList.toggle('pg-preview-mobile', mobile);
      document.querySelectorAll('[data-pg-preview-device]').forEach(item => {
        const active = item === button;
        item.classList.toggle('pg-current', active);
        item.setAttribute('aria-pressed', String(active));
      });
    });
  });
  // Selecting a preset sets a coherent accessible palette, still editable.
  const palettes = {
    minimal: { accent: '#263A5B', surface: '#FFFFFF', text: '#162643' },
    soft: { accent: '#135B69', surface: '#F3FAFA', text: '#173B47' },
    dark: { accent: '#325A97', surface: '#1B2637', text: '#F2F5FC' }
  };
  themeField('theme_preset')?.addEventListener('change', () => {
    const colors = palettes[themeField('theme_preset').value];
    if (colors) {
      Object.entries(colors).forEach(([name, value]) => {
        const target = themeField(`theme_${name}`);
        if (target) target.value = value;
      });
    }
    updatePreview();
    checkThemeContrast();
  });
  function contrast(first, second) {
    function lightness(hex) {
      const channels = [1, 3, 5].map(index => parseInt(hex.slice(index, index + 2), 16) / 255)
        .map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4);
      return channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722;
    }
    const a = lightness(first), b = lightness(second);
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
  }
  function checkThemeContrast() {
    const accent = themeField('theme_accent')?.value || '#263A5B';
    const surface = themeField('theme_surface')?.value || '#FFFFFF';
    const text = themeField('theme_text')?.value || '#162643';
    const good = contrast(accent, '#FFFFFF') >= 4.5 && contrast(text, surface) >= 4.5;
    const warning = editor.querySelector('[data-pg-contrast-warning]');
    if (warning) {
      warning.classList.toggle('pg-contrast-error', !good);
      warning.dataset.invalid = good ? 'false' : 'true';
    }
    const save = editor.querySelector('button[type="submit"]');
    if (save) save.disabled = !good;
  }
  themeControls.forEach(control => {
    control.addEventListener('input', () => { updatePreview(); checkThemeContrast(); });
    control.addEventListener('change', () => { updatePreview(); checkThemeContrast(); });
  });
  editor.addEventListener('input', event => {
    if (event.target.matches('input[type="text"],textarea')) updatePreview();
  });
  languageSelect?.addEventListener('change', updatePreview);
  frame.addEventListener('load', () => { send(previewMode); updatePreview(); });
  updatePreview();
  checkThemeContrast();
})();
