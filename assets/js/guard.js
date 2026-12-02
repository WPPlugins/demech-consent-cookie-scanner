/* Demech Consent early dynamic-asset guard. Best-effort known-signature enforcement, not an all-purpose browser firewall. */
(() => {
  'use strict';
  const config = window.DemechConsentGuardConfig || window.PrivacyGateGuardConfig;
  if (!config || window.DemechConsentEarlyGuard || window.PrivacyGateEarlyGuard) return;
  const services = (config.services || []).filter(s => s.enabled && s.category && Array.isArray(s.patterns));
  const blockedPixel = 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=';
  const nativeSet = Element.prototype.setAttribute;
  const nativeRemove = Element.prototype.removeAttribute;

  function allowed(category) {
    if (category === 'necessary') return true;
    try {
      const entries = document.cookie.split(';').map(s => s.trim());
      const primary = config.cookieName + '=';
      const legacy = config.legacyCookieName ? config.legacyCookieName + '=' : '';
      const entry = entries.find(s => s.startsWith(primary)) ||
        (legacy ? entries.find(s => s.startsWith(legacy)) : null);
      if (!entry) return false;
      const matchedName = entry.startsWith(primary) ? primary : legacy;
      const data = JSON.parse(decodeURIComponent(entry.slice(matchedName.length)));
      return data && data.version === config.policyVersion && data.categories?.necessary === true && data.categories?.[category] === true;
    } catch (_) { return false; }
  }

  function find(url) {
    if (!url || typeof url !== 'string') return null;
    const value = url.toLowerCase();
    for (const service of services) {
      if (service.patterns.some(pattern => typeof pattern === 'string' && pattern && value.includes(pattern.toLowerCase()))) return service;
    }
    return null;
  }

  const signatures = [
    ['google-tag-manager', 'gtm.start'], ['meta-pixel', "fbq('init'"],
    ['meta-pixel', 'fbq("init"'], ['hotjar', 'hj.q=hj.q||[]'],
    ['microsoft-clarity', 'clarity.q=clarity.q||[]']
  ];
  function inlineMatch(code) {
    if (!code) return null;
    const signature = signatures.find(pair => code.includes(pair[1]));
    return signature ? services.find(s => s.id === signature[0]) : null;
  }
  function mark(element, attribute, original, service) {
    nativeSet.call(element, 'data-pg-category', service.category);
    nativeSet.call(element, 'data-pg-' + attribute, original);
  }

  function guard(element) {
    if (!element || element.nodeType !== 1 || element.hasAttribute('data-pg-essential') || element.hasAttribute('data-pg-category')) return;
    const tag = element.tagName;
    if (tag === 'SCRIPT') {
      const source = element.getAttribute('src');
      const service = find(source) || (!source ? inlineMatch(element.textContent) : null);
      if (!service || allowed(service.category)) return;
      nativeSet.call(element, 'data-pg-category', service.category);
      if (source) { nativeSet.call(element, 'data-pg-src', source); nativeRemove.call(element, 'src'); }
      const type = element.getAttribute('type');
      if (type) nativeSet.call(element, 'data-pg-orig-type', type);
      nativeSet.call(element, 'type', 'text/plain');
    } else if (tag === 'IMG' || tag === 'IFRAME') {
      const source = element.getAttribute('src');
      const service = find(source) || (tag === 'IMG' ? find(element.getAttribute('srcset')) : null);
      if (!service || allowed(service.category)) return;
      mark(element, 'src', source || '', service);
      nativeSet.call(element, 'src', tag === 'IMG' ? blockedPixel : 'about:blank');
      if (tag === 'IMG' && element.hasAttribute('srcset')) {
        nativeSet.call(element, 'data-pg-srcset', element.getAttribute('srcset'));
        nativeRemove.call(element, 'srcset');
      }
    } else if (tag === 'LINK') {
      const href = element.getAttribute('href');
      const service = find(href);
      if (!service || allowed(service.category)) return;
      nativeSet.call(element, 'data-pg-category', service.category);
      nativeSet.call(element, 'data-pg-href', href);
      nativeSet.call(element, 'data-pg-original-rel', element.rel);
      nativeRemove.call(element, 'href');
      nativeSet.call(element, 'rel', 'alternate');
    }
  }

  function guardTree(node) {
    if (!node || !(node.nodeType === 1 || node.nodeType === 11)) return;
    if (node.nodeType === 1) guard(node);
    if (typeof node.querySelectorAll === 'function') node.querySelectorAll('script,iframe[src],img[src],img[srcset],link[href]').forEach(guard);
  }

  // Intercept common DOM insertion paths *before* the browser activates newly inserted script elements.
  for (const method of ['appendChild', 'insertBefore', 'replaceChild']) {
    const original = Node.prototype[method];
    Node.prototype[method] = function (...args) { guardTree(args[0]); return original.apply(this, args); };
  }
  for (const method of ['append', 'prepend', 'before', 'after', 'replaceWith']) {
    const original = Element.prototype[method];
    if (!original) continue;
    Element.prototype[method] = function (...args) { args.forEach(guardTree); return original.apply(this, args); };
  }
  // HTML-string insertion is a common way to introduce pixels and embeds; prepare a safe template first.
  const innerHTML = Object.getOwnPropertyDescriptor(Element.prototype, 'innerHTML');
  if (innerHTML?.set && innerHTML?.get && innerHTML.configurable) {
    function sanitizedHTML(value) {
      const input = String(value);
      if (!find(input) && !inlineMatch(input)) return input;
      const template = document.createElement('template');
      innerHTML.set.call(template, input);
      guardTree(template.content);
      return innerHTML.get.call(template);
    }
    Object.defineProperty(Element.prototype, 'innerHTML', {
      configurable: true, enumerable: innerHTML.enumerable, get: innerHTML.get,
      set(value) { innerHTML.set.call(this, sanitizedHTML(value)); }
    });
    const nativeInsertHTML = Element.prototype.insertAdjacentHTML;
    if (nativeInsertHTML) {
      Element.prototype.insertAdjacentHTML = function (position, value) {
        return nativeInsertHTML.call(this, position, sanitizedHTML(value));
      };
    }
  }
  const originalAdjacentElement = Element.prototype.insertAdjacentElement;
  if (originalAdjacentElement) {
    Element.prototype.insertAdjacentElement = function (position, element) { guardTree(element); return originalAdjacentElement.call(this, position, element); };
  }
  Element.prototype.setAttribute = function (name, value) {
    const attr = String(name).toLowerCase();
    const tag = this.tagName;
    if ((attr === 'src' && ['SCRIPT', 'IMG', 'IFRAME'].includes(tag)) || (attr === 'href' && tag === 'LINK') || (attr === 'srcset' && tag === 'IMG')) {
      const service = find(String(value));
      if (service && !allowed(service.category) && !this.hasAttribute('data-pg-essential')) {
        mark(this, attr, String(value), service);
        if (tag === 'SCRIPT') { nativeSet.call(this, 'type', 'text/plain'); nativeRemove.call(this, 'src'); return; }
        if (attr === 'srcset' && tag === 'IMG') { nativeRemove.call(this, 'srcset'); return; }
        if (tag === 'LINK') { nativeSet.call(this, 'data-pg-original-rel', this.rel); nativeSet.call(this, 'rel', 'alternate'); nativeRemove.call(this, 'href'); return; }
        return nativeSet.call(this, 'src', tag === 'IMG' ? blockedPixel : 'about:blank');
      }
    }
    return nativeSet.call(this, name, value);
  };

  // For images and iframes, assigning .src can initiate a request even before DOM insertion.
  for (const [constructor, tag] of [[window.HTMLImageElement, 'IMG'], [window.HTMLIFrameElement, 'IFRAME'], [window.HTMLScriptElement, 'SCRIPT']]) {
    if (!constructor) continue;
    const descriptor = Object.getOwnPropertyDescriptor(constructor.prototype, 'src');
    if (!descriptor?.get || !descriptor?.set || !descriptor.configurable) continue;
    Object.defineProperty(constructor.prototype, 'src', {
      configurable: true, enumerable: descriptor.enumerable, get: descriptor.get,
      set(value) {
        const service = find(String(value));
        if (service && !allowed(service.category) && !this.hasAttribute('data-pg-essential')) {
          mark(this, 'src', String(value), service);
          if (tag === 'SCRIPT') {
            nativeSet.call(this, 'type', 'text/plain');
            nativeRemove.call(this, 'src');
            return;
          }
          descriptor.set.call(this, tag === 'IMG' ? blockedPixel : 'about:blank');
          return;
        }
        descriptor.set.call(this, value);
      }
    });
  }

  // Optional requests sent by arbitrary inline code can still be caught if they use these browser APIs.
  if (typeof window.fetch === 'function') {
    const originalFetch = window.fetch;
    window.fetch = function (resource, ...rest) {
      const service = find(typeof resource === 'string' ? resource : resource?.url);
      if (service && !allowed(service.category)) return Promise.reject(new DOMException('Blocked by privacy preferences', 'NotAllowedError'));
      return originalFetch.call(this, resource, ...rest);
    };
  }
  if (window.XMLHttpRequest?.prototype) {
    const originalOpen = XMLHttpRequest.prototype.open;
    const originalSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url, ...rest) {
      this.__pgBlockedCategory = find(String(url))?.category || null;
      return originalOpen.call(this, method, url, ...rest);
    };
    XMLHttpRequest.prototype.send = function (...args) {
      if (this.__pgBlockedCategory && !allowed(this.__pgBlockedCategory)) { this.abort(); return; }
      return originalSend.apply(this, args);
    };
  }
  if (typeof navigator.sendBeacon === 'function') {
    const originalBeacon = navigator.sendBeacon.bind(navigator);
    navigator.sendBeacon = function (url, ...args) {
      const service = find(String(url));
      return service && !allowed(service.category) ? false : originalBeacon(url, ...args);
    };
  }
  // One deliberately chosen embed can load without granting broad category consent.
  // Only real user clicks on the plugin's load control may call this bypass.
  // It does NOT grant permission for other scripts, images or future visits.
  function loadEmbedOnClick(event, frame, source) {
    if (!event?.isTrusted || !(frame instanceof HTMLIFrameElement) ||
        !(event.target instanceof Element) || !event.target.closest('[data-pg-load-embed]')) return false;
    const service = find(source);
    if (!service || !['google-maps', 'youtube', 'vimeo'].includes(service.id)) return false;
    let host;
    try {
      const parsed = new URL(source, location.href);
      if (parsed.protocol !== 'https:') return false;
      host = parsed.hostname.toLowerCase();
    } catch (_) { return false; }
    const hosts = {
      'google-maps': ['google.com', 'maps.google.com'],
      youtube: ['youtube.com', 'youtube-nocookie.com'],
      vimeo: ['vimeo.com']
    };
    if (!hosts[service.id].some(domain => host === domain || host.endsWith('.' + domain))) return false;
    nativeSet.call(frame, 'src', source);
    return true;
  }
  window.DemechConsentEarlyGuard = Object.freeze({ match: find, allowed, guardTree, loadEmbedOnClick });
  window.PrivacyGateEarlyGuard = window.DemechConsentEarlyGuard;
})();
