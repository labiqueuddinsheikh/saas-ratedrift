/* RateDrift shared frontend helpers — CSP strict, safe DOM builders only. */
(function () {
  'use strict';

  var SVG_NS = 'http://www.w3.org/2000/svg';
  var MINUS = '\u2212';

  var ICON_SHAPES = {
    'check-circle': [
      ['circle', { cx: 12, cy: 12, r: 9 }],
      ['polyline', { points: '8.5 12.25 10.75 14.5 15.5 9.75' }]
    ],
    'x-circle': [
      ['circle', { cx: 12, cy: 12, r: 9 }],
      ['line', { x1: 9, y1: 9, x2: 15, y2: 15 }],
      ['line', { x1: 15, y1: 9, x2: 9, y2: 15 }]
    ],
    'warning': [
      ['circle', { cx: 12, cy: 12, r: 9 }],
      ['line', { x1: 12, y1: 8, x2: 12, y2: 12.5 }],
      ['circle', { cx: 12, cy: 16, r: 0.85, fill: 'currentColor', stroke: 'none' }]
    ],
    'info': [
      ['circle', { cx: 12, cy: 12, r: 9 }],
      ['line', { x1: 12, y1: 11, x2: 12, y2: 16 }],
      ['circle', { cx: 12, cy: 8, r: 0.85, fill: 'currentColor', stroke: 'none' }]
    ],
    'calendar': [
      ['rect', { x: 3.5, y: 5, width: 17, height: 15.5, rx: 2 }],
      ['line', { x1: 8, y1: 3, x2: 8, y2: 7 }],
      ['line', { x1: 16, y1: 3, x2: 16, y2: 7 }],
      ['line', { x1: 3.5, y1: 10, x2: 20.5, y2: 10 }]
    ],
    'copy': [
      ['rect', { x: 8.5, y: 8.5, width: 11, height: 11, rx: 2 }],
      ['path', { d: 'M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5' }]
    ],
    'external': [
      ['path', { d: 'M14 4h6v6' }],
      ['line', { x1: 10, y1: 14, x2: 20, y2: 4 }],
      ['path', { d: 'M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5' }]
    ],
    'link': [
      ['path', { d: 'M10 14a4.5 4.5 0 0 0 6.36 0l2.12-2.12a4.5 4.5 0 0 0-6.36-6.36L10.8 6.84' }],
      ['path', { d: 'M14 10a4.5 4.5 0 0 0-6.36 0L5.52 12.12a4.5 4.5 0 0 0 6.36 6.36l1.32-1.32' }]
    ],
    'edit': [
      ['path', { d: 'M4 20h4l10.2-10.2a1.8 1.8 0 0 0 0-2.55l-1.45-1.45a1.8 1.8 0 0 0-2.55 0L4 16v4z' }],
      ['line', { x1: 12.5, y1: 7.5, x2: 16.5, y2: 11.5 }]
    ],
    'trash': [
      ['polyline', { points: '4.5 7 19.5 7' }],
      ['path', { d: 'M9 7V4.5h6V7' }],
      ['path', { d: 'M6.5 7l1 12.5a1.5 1.5 0 0 0 1.5 1.5h6a1.5 1.5 0 0 0 1.5-1.5L17.5 7' }],
      ['line', { x1: 10.25, y1: 11, x2: 10.5, y2: 16.5 }],
      ['line', { x1: 13.75, y1: 11, x2: 13.5, y2: 16.5 }]
    ],
    'bell': [
      ['path', { d: 'M18 16v-5a6 6 0 1 0-12 0v5l-2 2.5h16L18 16z' }],
      ['path', { d: 'M9.8 18.5a2.2 2.2 0 0 0 4.4 0' }]
    ],
    'plus': [
      ['line', { x1: 12, y1: 5, x2: 12, y2: 19 }],
      ['line', { x1: 5, y1: 12, x2: 19, y2: 12 }]
    ],
    'shield-check': [
      ['path', { d: 'M12 3l7.5 3v5.5c0 4.5-3 8.2-7.5 9.5-4.5-1.3-7.5-5-7.5-9.5V6L12 3z' }],
      ['polyline', { points: '8.75 12 11 14.25 15.5 9.75' }]
    ],
    'check': [
      ['polyline', { points: '4.5 12.5 9.5 17.5 19.5 6.5' }]
    ],
    'ledger': [
      ['rect', { x: 4, y: 3, width: 16, height: 18, rx: 2 }],
      ['line', { x1: 8, y1: 3, x2: 8, y2: 21 }],
      ['line', { x1: 11.5, y1: 8, x2: 16.5, y2: 8 }],
      ['line', { x1: 11.5, y1: 12, x2: 16.5, y2: 12 }],
      ['line', { x1: 11.5, y1: 16, x2: 14.5, y2: 16 }]
    ]
  };

  function getCsrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  function setCsrf(token) {
    if (!token) {
      return;
    }
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) {
      meta = document.createElement('meta');
      meta.setAttribute('name', 'csrf-token');
      document.head.appendChild(meta);
    }
    meta.setAttribute('content', String(token));
  }

  function el(tag, attrs) {
    var node = document.createElement(tag);
    if (attrs && typeof attrs === 'object') {
      Object.keys(attrs).forEach(function (k) {
        var val = attrs[k];
        if (val === null || val === undefined || val === false) {
          return;
        }
        if (k === 'className') {
          node.className = String(val);
        } else if (k === 'text') {
          node.textContent = String(val);
        } else if (k === 'dataset' && typeof val === 'object') {
          Object.keys(val).forEach(function (dk) {
            node.dataset[dk] = String(val[dk]);
          });
        } else if (k.indexOf('on') === 0 && typeof val === 'function') {
          node.addEventListener(k.slice(2).toLowerCase(), val);
        } else {
          node.setAttribute(k, val === true ? '' : String(val));
        }
      });
    }
    for (var i = 2; i < arguments.length; i++) {
      appendChild(node, arguments[i]);
    }
    return node;
  }

  function appendChild(parent, child) {
    if (child === null || child === undefined || child === false) {
      return;
    }
    if (Array.isArray(child)) {
      child.forEach(function (c) { appendChild(parent, c); });
      return;
    }
    if (typeof child === 'string' || typeof child === 'number') {
      parent.appendChild(document.createTextNode(String(child)));
      return;
    }
    parent.appendChild(child);
  }

  function svgEl(tag, attrs) {
    var node = document.createElementNS(SVG_NS, tag);
    if (attrs && typeof attrs === 'object') {
      Object.keys(attrs).forEach(function (k) {
        var val = attrs[k];
        if (val === null || val === undefined || val === false) {
          return;
        }
        node.setAttribute(k, String(val));
      });
    }
    for (var i = 2; i < arguments.length; i++) {
      appendChild(node, arguments[i]);
    }
    return node;
  }

  function icon(name, size, extraClass) {
    var s = size || 18;
    var cls = 'rd-icon' + (extraClass ? ' ' + extraClass : '');
    var shapes = ICON_SHAPES[name] || ICON_SHAPES.info;
    var svg = svgEl('svg', {
      'class': cls,
      width: s,
      height: s,
      viewBox: '0 0 24 24',
      fill: 'none',
      stroke: 'currentColor',
      'stroke-width': '1.75',
      'stroke-linecap': 'round',
      'stroke-linejoin': 'round',
      'aria-hidden': 'true',
      focusable: 'false'
    });
    shapes.forEach(function (pair) {
      svg.appendChild(svgEl(pair[0], pair[1]));
    });
    return svg;
  }

  function clearNode(node) {
    while (node && node.firstChild) {
      node.removeChild(node.firstChild);
    }
  }

  function apiFetch(url, options) {
    var opts = options || {};
    var method = String(opts.method || 'GET').toUpperCase();
    var headers = Object.assign({ Accept: 'application/json' }, opts.headers || {});
    var fetchOpts = {
      method: method,
      credentials: 'same-origin',
      headers: headers
    };
    if (opts.signal) {
      fetchOpts.signal = opts.signal;
    }

    if (method !== 'GET' && method !== 'HEAD') {
      headers['X-CSRF-Token'] = getCsrf();
      if (opts.body !== undefined) {
        headers['Content-Type'] = 'application/json';
        fetchOpts.body = typeof opts.body === 'string' ? opts.body : JSON.stringify(opts.body);
      }
    }

    return fetch(url, fetchOpts).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try {
          data = text ? JSON.parse(text) : {};
        } catch (_err) {
          data = { ok: false, error: 'Unexpected server response.' };
        }
        if (data && data.csrf_token) {
          setCsrf(data.csrf_token);
        }
        return {
          status: res.status,
          ok: res.ok,
          data: data
        };
      });
    });
  }

  function fmtMoney(val, currency, decimals, showSign) {
    if (val === null || val === undefined || val === '' || isNaN(Number(val))) {
      return '—';
    }
    var num = Number(val);
    var dec = typeof decimals === 'number' ? decimals : 2;
    var sign = '';
    if (num < 0) {
      sign = MINUS;
    } else if (showSign && num > 0) {
      sign = '+';
    }
    var formatted = Math.abs(num).toLocaleString('en-US', {
      minimumFractionDigits: dec,
      maximumFractionDigits: dec
    });
    return sign + formatted + (currency ? ' ' + String(currency).toUpperCase() : '');
  }

  function fmtSignedPct(val, decimals) {
    if (val === null || val === undefined || val === '' || isNaN(Number(val))) {
      return '—';
    }
    var num = Number(val);
    var dec = typeof decimals === 'number' ? decimals : 2;
    var sign = num < 0 ? MINUS : (num > 0 ? '+' : '');
    return sign + Math.abs(num).toLocaleString('en-US', {
      minimumFractionDigits: dec,
      maximumFractionDigits: dec
    }) + '%';
  }

  function fmtRate(val, decimals) {
    if (val === null || val === undefined || val === '' || isNaN(Number(val))) {
      return '—';
    }
    var num = Number(val);
    var dec = typeof decimals === 'number' ? decimals : (num >= 100 ? 4 : 6);
    return num.toLocaleString('en-US', {
      minimumFractionDigits: dec,
      maximumFractionDigits: dec
    });
  }

  function cleanLabel(text) {
    return String(text || '').replace(/[-_]+/g, ' ').trim();
  }

  function toast(message, kind) {
    var region = document.getElementById('toast-region');
    if (!region) {
      return;
    }
    var type = kind || 'neutral';
    var cls = 'toast caption-1';
    var iconName = 'info';
    if (type === 'success') {
      cls += ' toast-success';
      iconName = 'check-circle';
    } else if (type === 'danger') {
      cls += ' toast-danger';
      iconName = 'x-circle';
    }

    var node = el('div', { className: cls, role: 'status' },
      icon(iconName, 18),
      el('span', { text: String(message) })
    );
    region.appendChild(node);

    window.requestAnimationFrame(function () {
      node.classList.add('is-visible');
    });

    window.setTimeout(function () {
      node.classList.remove('is-visible');
      window.setTimeout(function () {
        if (node.parentNode) {
          node.parentNode.removeChild(node);
        }
      }, 320);
    }, 3600);
  }

  function copyText(text, successMessage) {
    var str = String(text || '');
    var doneMsg = successMessage || 'Copied to clipboard.';
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      return navigator.clipboard.writeText(str).then(function () {
        toast(doneMsg, 'success');
        return true;
      }).catch(function () {
        return fallbackCopy(str, doneMsg);
      });
    }
    return Promise.resolve(fallbackCopy(str, doneMsg));
  }

  function fallbackCopy(str, doneMsg) {
    try {
      var ta = document.createElement('textarea');
      ta.value = str;
      ta.setAttribute('readonly', '');
      ta.className = 'sr-only';
      document.body.appendChild(ta);
      ta.select();
      var ok = document.execCommand('copy');
      document.body.removeChild(ta);
      if (ok) {
        toast(doneMsg, 'success');
      } else {
        toast('Select and copy the link manually.', 'danger');
      }
      return ok;
    } catch (_err) {
      toast('Select and copy the link manually.', 'danger');
      return false;
    }
  }

  function showError(bannerEl, textEl, msg) {
    if (!bannerEl || !textEl) {
      return;
    }
    textEl.textContent = String(msg || 'Unable to complete request.');
    bannerEl.classList.remove('hidden');
  }

  function hideBanner(bannerEl) {
    if (bannerEl) {
      bannerEl.classList.add('hidden');
    }
  }

  var lastModalTrigger = null;

  function openModal(id) {
    var backdrop = document.getElementById(id);
    if (!backdrop) {
      return;
    }
    lastModalTrigger = document.activeElement;
    backdrop.classList.add('is-open');
    backdrop.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    var firstInput = backdrop.querySelector('input:not([type="hidden"]), select, textarea, button:not([data-modal-close])');
    if (firstInput && typeof firstInput.focus === 'function') {
      window.setTimeout(function () { firstInput.focus(); }, 60);
    }
  }

  function closeModal(id) {
    var backdrop = document.getElementById(id);
    if (!backdrop) {
      return;
    }
    backdrop.classList.remove('is-open');
    backdrop.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal-backdrop.is-open')) {
      document.body.classList.remove('modal-open');
    }
    if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
      lastModalTrigger.focus();
      lastModalTrigger = null;
    }
  }

  function initModals() {
    document.addEventListener('click', function (e) {
      var closer = e.target.closest('[data-modal-close]');
      if (closer) {
        closeModal(closer.getAttribute('data-modal-close'));
        return;
      }
      if (e.target.classList && e.target.classList.contains('modal-backdrop') && e.target.id) {
        closeModal(e.target.id);
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        var openBackdrop = document.querySelector('.modal-backdrop.is-open');
        if (openBackdrop && openBackdrop.id) {
          closeModal(openBackdrop.id);
        }
      }
    });
  }

  function initMobileDrawer() {
    var toggle = document.getElementById('mobile-menu-toggle');
    var closeBtn = document.getElementById('mobile-menu-close');
    var drawer = document.getElementById('mobile-drawer');
    if (!toggle || !drawer) {
      return;
    }

    function setOpen(open) {
      drawer.classList.toggle('is-open', open);
      drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
      if (open && closeBtn) {
        window.setTimeout(function () { closeBtn.focus(); }, 60);
      } else if (!open) {
        toggle.focus();
      }
    }

    toggle.addEventListener('click', function () {
      var isOpen = drawer.classList.contains('is-open');
      setOpen(!isOpen);
    });

    if (closeBtn) {
      closeBtn.addEventListener('click', function () { setOpen(false); });
    }

    drawer.querySelectorAll('a').forEach(function (link) {
      link.addEventListener('click', function () {
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        toggle.setAttribute('aria-expanded', 'false');
      });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && drawer.classList.contains('is-open')) {
        setOpen(false);
      }
    });
  }

  function initScrollReveals() {
    var sections = Array.prototype.slice.call(document.querySelectorAll('.reveal-section'));
    if (!sections.length) {
      return;
    }
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || typeof window.IntersectionObserver !== 'function') {
      sections.forEach(function (s) { s.classList.add('is-visible'); });
      return;
    }

    var obs = new window.IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });

    sections.forEach(function (s) { obs.observe(s); });
  }

  function initTaglineReveal() {
    var container = document.querySelector('[data-tagline-reveal]');
    if (!container) {
      return;
    }
    var words = Array.prototype.slice.call(container.querySelectorAll('.reveal-word'));
    if (!words.length) {
      return;
    }
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) {
      words.forEach(function (w) { w.classList.add('is-lit'); });
      return;
    }

    var ticking = false;
    function updateWords() {
      ticking = false;
      var rect = container.getBoundingClientRect();
      var vh = window.innerHeight || document.documentElement.clientHeight;
      var startLine = vh * 0.86;
      var endLine = vh * 0.34;
      var progress = (startLine - rect.top) / Math.max(1, startLine - endLine + rect.height * 0.35);
      if (progress < 0) {
        progress = 0;
      } else if (progress > 1) {
        progress = 1;
      }
      var litCount = Math.round(progress * words.length);
      for (var i = 0; i < words.length; i++) {
        if (i < litCount) {
          words[i].classList.add('is-lit');
        } else {
          words[i].classList.remove('is-lit');
        }
      }
    }

    function scheduleUpdate() {
      if (!ticking) {
        ticking = true;
        window.requestAnimationFrame(updateWords);
      }
    }

    window.addEventListener('scroll', scheduleUpdate, { passive: true });
    window.addEventListener('resize', scheduleUpdate, { passive: true });
    updateWords();
  }

  function initFocusAmountTriggers() {
    document.querySelectorAll('[data-focus-amount]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        var input = document.getElementById('audit-amount');
        if (!input) {
          return;
        }
        e.preventDefault();
        var card = document.getElementById('auditor-workbench');
        if (card && typeof card.scrollIntoView === 'function') {
          card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        window.setTimeout(function () { input.focus(); }, 250);
      });
    });
  }

  window.RD = {
    MINUS: MINUS,
    getCsrf: getCsrf,
    setCsrf: setCsrf,
    el: el,
    svgEl: svgEl,
    icon: icon,
    clearNode: clearNode,
    apiFetch: apiFetch,
    fmtMoney: fmtMoney,
    fmtSignedPct: fmtSignedPct,
    fmtRate: fmtRate,
    cleanLabel: cleanLabel,
    toast: toast,
    copyText: copyText,
    showError: showError,
    hideBanner: hideBanner,
    openModal: openModal,
    closeModal: closeModal
  };

  document.addEventListener('DOMContentLoaded', function () {
    initMobileDrawer();
    initModals();
    initScrollReveals();
    initTaglineReveal();
    initFocusAmountTriggers();
  });
})();
