/* RateDrift Home — FX Slippage Auditor, Live Strip & Health Snapshot */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  var form = document.getElementById('audit-form');
  var amountInput = document.getElementById('audit-amount');
  var actualInput = document.getElementById('audit-actual');
  var labelInput = document.getElementById('audit-label');
  var invCurrencySelect = document.getElementById('audit-invoice-currency');
  var homeCurrencySelect = document.getElementById('audit-home-currency');
  var swapBtn = document.getElementById('audit-swap-currencies');
  var issueDateInput = document.getElementById('audit-issue-date');
  var paidDateInput = document.getElementById('audit-paid-date');
  var isOpenCheckbox = document.getElementById('audit-is-open');
  var errorBanner = document.getElementById('audit-error');
  var errorText = document.getElementById('audit-error-text');
  var submitBtn = document.getElementById('audit-submit-btn');
  var saveBtn = document.getElementById('audit-save-btn');
  var mount = document.getElementById('audit-results-mount');

  function readPayload() {
    return {
      reference_label: labelInput ? labelInput.value.trim() : '',
      invoice_amount: amountInput ? parseFloat(amountInput.value) : 0,
      invoice_currency: invCurrencySelect ? invCurrencySelect.value : 'EUR',
      home_currency: homeCurrencySelect ? homeCurrencySelect.value : 'USD',
      issue_date: issueDateInput ? issueDateInput.value : '',
      paid_date: (isOpenCheckbox && isOpenCheckbox.checked) ? '' : (paidDateInput ? paidDateInput.value : ''),
      is_open: Boolean(isOpenCheckbox && isOpenCheckbox.checked),
      actual_received_home: (isOpenCheckbox && isOpenCheckbox.checked) || !actualInput || actualInput.value.trim() === ''
        ? null
        : parseFloat(actualInput.value)
    };
  }

  function validatePayload(payload) {
    if (!payload.invoice_amount || isNaN(payload.invoice_amount) || payload.invoice_amount <= 0) {
      return 'Enter an invoice amount greater than zero before running the audit.';
    }
    if (!payload.issue_date) {
      return 'Select an invoice issue date.';
    }
    if (!payload.is_open && !payload.paid_date) {
      return 'Select a payment date or mark this invoice as still unpaid.';
    }
    if (!payload.is_open && payload.paid_date < payload.issue_date) {
      return 'Payment date cannot be earlier than the invoice issue date.';
    }
    if (payload.actual_received_home !== null && (isNaN(payload.actual_received_home) || payload.actual_received_home < 0)) {
      return 'Actual received amount must be zero or positive.';
    }
    return null;
  }

  function renderSkeleton() {
    RD.clearNode(mount);
    var box = RD.el('div', { className: 'audit-results skeleton-stack', 'aria-label': 'Calculating audit' },
      RD.el('div', { className: 'audit-kpi-grid' },
        RD.el('div', { className: 'skeleton skeleton-box' }),
        RD.el('div', { className: 'skeleton skeleton-box' }),
        RD.el('div', { className: 'skeleton skeleton-box' }),
        RD.el('div', { className: 'skeleton skeleton-box' })
      ),
      RD.el('div', { className: 'skeleton skeleton-line' }),
      RD.el('div', { className: 'skeleton skeleton-line-sm' })
    );
    mount.appendChild(box);
  }

  function buildResultMetaRow(label, rate, invCurr, homeCurr, effDate, badge, isFallback) {
    var isOfficial = String(badge || '').toLowerCase().indexOf('ecb') !== -1 || String(badge || '').toLowerCase().indexOf('cnb') !== -1;
    var badges = RD.el('div', { className: 'row-wrap' },
      RD.el('span', { className: 'badge ' + (isOfficial ? 'badge-official' : 'badge-brass') + ' caption-5', text: RD.cleanLabel(badge || 'Reference') })
    );
    if (isFallback) {
      badges.appendChild(
        RD.el('span', { className: 'badge badge-brass caption-5', text: 'Prior business day' })
      );
    }
    return RD.el('div', { className: 'audit-meta-row' },
      RD.el('div', { className: 'stack-sm' },
        RD.el('span', { className: 'caption-4 text-muted', text: label }),
        RD.el('span', { className: 'caption-4 mono-num', text: '1 ' + invCurr + ' = ' + RD.fmtRate(rate) + ' ' + homeCurr + ' · ' + effDate })
      ),
      badges
    );
  }

  function renderAuditResult(audit, shareInfo) {
    RD.clearNode(mount);
    var home = audit.home_currency || 'USD';
    var inv = audit.invoice_currency || 'EUR';
    var drift = Number(audit.market_fx_delta || 0);
    var spread = audit.processor_spread_amount === null || audit.processor_spread_amount === undefined
      ? null
      : Number(audit.processor_spread_amount);

    var spreadTileClass = 'audit-kpi-tile' + (spread !== null && spread < 0 ? ' audit-kpi-tile-brass' : '');
    var spreadValueClass = 'title-2 mono-num ' + (spread !== null && spread < 0 ? 'text-brass' : (spread !== null ? 'text-success' : 'text-muted'));

    var kpiGrid = RD.el('div', { className: 'audit-kpi-grid' },
      RD.el('div', { className: 'audit-kpi-tile' },
        RD.el('span', { className: 'caption-5 text-muted', text: 'Tax basis at issue date' }),
        RD.el('span', { className: 'title-2 mono-num', text: RD.fmtMoney(audit.expected_home_issue, home) }),
        RD.el('span', { className: 'caption-5 mono-num text-subtle', text: audit.issue_effective_date || audit.issue_date })
      ),
      RD.el('div', { className: 'audit-kpi-tile' },
        RD.el('span', { className: 'caption-5 text-muted', text: audit.is_open ? 'Latest mark to market' : 'Official value at payment' }),
        RD.el('span', { className: 'title-2 mono-num', text: RD.fmtMoney(audit.expected_home_paid, home) }),
        RD.el('span', { className: 'caption-5 mono-num text-subtle', text: audit.paid_effective_date || audit.paid_date })
      ),
      RD.el('div', { className: 'audit-kpi-tile' },
        RD.el('span', { className: 'caption-5 text-muted', text: 'Market FX drift' }),
        RD.el('span', {
          className: 'title-2 mono-num ' + (drift >= 0 ? 'text-success' : 'text-danger'),
          text: RD.fmtMoney(drift, home, 2, true)
        }),
        RD.el('span', { className: 'caption-5 mono-num text-subtle', text: RD.fmtSignedPct(audit.market_fx_delta_pct) })
      ),
      RD.el('div', { className: spreadTileClass },
        RD.el('span', { className: 'caption-5 ' + (spread !== null && spread < 0 ? 'text-brass' : 'text-muted'), text: 'Hidden processor spread' }),
        RD.el('span', {
          className: spreadValueClass,
          text: spread !== null ? RD.fmtMoney(spread, home, 2, true) : 'Add actual received'
        }),
        RD.el('span', {
          className: 'caption-5 mono-num text-subtle',
          text: spread !== null
            ? RD.fmtSignedPct(audit.processor_spread_pct) + (audit.annualized_spread_pct !== null ? ' · ' + RD.fmtSignedPct(audit.annualized_spread_pct) + ' ann.' : '')
            : 'Optional payout comparison'
        })
      )
    );

    var metaList = RD.el('div', { className: 'audit-meta-list' },
      buildResultMetaRow(
        'Issue rate source',
        audit.issue_rate,
        inv,
        home,
        audit.issue_effective_date || audit.issue_date,
        audit.issue_rate_source_badge,
        audit.is_weekend_issue_fallback
      ),
      buildResultMetaRow(
        audit.is_open ? 'Latest rate source' : 'Payment rate source',
        audit.paid_rate,
        inv,
        home,
        audit.paid_effective_date || audit.paid_date,
        audit.paid_rate_source_badge,
        audit.is_weekend_paid_fallback
      )
    );

    if (audit.effective_net_rate !== null && audit.effective_net_rate !== undefined) {
      metaList.appendChild(
        RD.el('div', { className: 'audit-meta-row' },
          RD.el('span', { className: 'caption-4 text-muted', text: 'Effective net conversion rate' }),
          RD.el('span', { className: 'caption-3 mono-num', text: '1 ' + inv + ' = ' + RD.fmtRate(audit.effective_net_rate) + ' ' + home })
        )
      );
    }

    var box = RD.el('div', { className: 'audit-results' }, kpiGrid, metaList);

    if (audit.mixed_sources) {
      box.appendChild(
        RD.el('div', { className: 'banner banner-brass' },
          RD.icon('warning', 16),
          RD.el('p', { className: 'caption-2', text: 'Issue and payment dates used different reference feeds due to source availability.' })
        )
      );
    }

    if (audit.issue_stale || audit.paid_stale) {
      box.appendChild(
        RD.el('div', { className: 'banner banner-brass' },
          RD.icon('info', 16),
          RD.el('p', { className: 'caption-2', text: 'Upstream feed paused briefly. Showing the last cached official snapshot.' })
        )
      );
    }

    var shareUrl = (shareInfo && shareInfo.share_url) || audit.share_url || null;
    if (shareUrl) {
      var absoluteUrl = window.location.origin + shareUrl;
      box.appendChild(
        RD.el('div', { className: 'audit-share-bar' },
          RD.el('div', { className: 'stack-sm' },
            RD.el('span', { className: 'caption-3 text-accent', text: 'Shareable receipt created' }),
            RD.el('span', { className: 'caption-5 mono-num text-muted', text: shareUrl })
          ),
          RD.el('div', { className: 'row-wrap' },
            RD.el('button', {
              type: 'button',
              className: 'btn btn-secondary btn-compact button-xsm',
              onClick: function () { RD.copyText(absoluteUrl, 'Receipt link copied to clipboard.'); }
            }, RD.icon('copy', 14), RD.el('span', { text: 'Copy link' })),
            RD.el('a', {
              href: shareUrl,
              className: 'btn btn-primary btn-compact button-xsm'
            }, RD.el('span', { text: 'Open receipt' }))
          )
        )
      );
    } else {
      box.appendChild(
        RD.el('div', { className: 'row-between' },
          RD.el('span', { className: 'caption-5 text-subtle', text: 'Window: ' + (audit.days_elapsed || 0) + ' days elapsed' }),
          RD.el('button', {
            type: 'button',
            className: 'btn btn-secondary btn-compact button-xsm',
            onClick: function () { executeAudit(true); }
          }, RD.icon('link', 14), RD.el('span', { text: 'Save and create share receipt' }))
        )
      );
    }

    mount.appendChild(box);
  }

  function setBusy(busy) {
    if (submitBtn) {
      submitBtn.disabled = busy;
    }
    if (saveBtn) {
      saveBtn.disabled = busy;
    }
  }

  function executeAudit(saveReceipt) {
    RD.hideBanner(errorBanner);
    var payload = readPayload();
    var validationMsg = validatePayload(payload);
    if (validationMsg) {
      RD.showError(errorBanner, errorText, validationMsg);
      return;
    }

    setBusy(true);
    renderSkeleton();

    var endpoint = saveReceipt ? '/api/audit/save' : '/api/audit/calculate';
    RD.apiFetch(endpoint, { method: 'POST', body: payload })
      .then(function (res) {
        setBusy(false);
        if (!res.ok || !res.data || !res.data.ok) {
          RD.clearNode(mount);
          RD.showError(errorBanner, errorText, (res.data && res.data.error) || 'Could not calculate exchange rates right now.');
          return;
        }
        var auditData = saveReceipt ? res.data.receipt : res.data.audit;
        renderAuditResult(auditData, saveReceipt ? res.data : null);
        if (saveReceipt && res.data.share_url) {
          RD.toast('Shareable audit receipt saved.', 'success');
        }
      })
      .catch(function () {
        setBusy(false);
        RD.clearNode(mount);
        RD.showError(errorBanner, errorText, 'Network request failed. Check your connection and try again.');
      });
  }

  function syncOpenToggle() {
    if (!isOpenCheckbox) {
      return;
    }
    var isOpen = isOpenCheckbox.checked;
    if (paidDateInput) {
      paidDateInput.disabled = isOpen;
    }
    if (actualInput) {
      actualInput.disabled = isOpen;
      if (isOpen) {
        actualInput.value = '';
      }
    }
  }

  function refreshLiveStrip() {
    var grid = document.getElementById('live-rate-strip');
    if (!grid) {
      return;
    }
    var base = homeCurrencySelect ? homeCurrencySelect.value : 'USD';
    var quotes = base === 'USD' ? 'EUR,GBP,JPY,CAD,PKR' : 'USD,EUR,GBP,JPY,CAD';
    RD.apiFetch('/api/fx/latest?base=' + encodeURIComponent(base) + '&quotes=' + encodeURIComponent(quotes))
      .then(function (res) {
        if (!res.ok || !res.data || !res.data.ok || !Array.isArray(res.data.rates)) {
          return;
        }
        var badgeBase = document.getElementById('strip-base-badge');
        var dateEl = document.getElementById('strip-effective-date');
        if (badgeBase) {
          badgeBase.textContent = 'Base ' + res.data.base;
        }
        if (dateEl && res.data.effective_date) {
          dateEl.textContent = res.data.effective_date;
        }
        RD.clearNode(grid);
        res.data.rates.slice(0, 5).forEach(function (row) {
          var badge = String(row.source_badge || 'Reference');
          var isOfficial = badge.toLowerCase().indexOf('ecb') !== -1 || badge.toLowerCase().indexOf('cnb') !== -1;
          var compactBadge = badge.toLowerCase().indexOf('composite') !== -1 ? 'Composite' : RD.cleanLabel(badge);
          grid.appendChild(
            RD.el('a', {
              className: 'rate-tile',
              href: '/rates?base=' + encodeURIComponent(res.data.base) + '&quote=' + encodeURIComponent(row.quote)
            },
            RD.el('div', { className: 'rate-tile-top' },
              RD.el('span', { className: 'body-4 mono-num rate-tile-pair', text: res.data.base + ' / ' + row.quote }),
              RD.el('span', { className: 'badge ' + (isOfficial ? 'badge-official' : 'badge-brass') + ' caption-5', text: compactBadge })
            ),
            RD.el('span', { className: 'heading-6 mono-num', text: row.ok ? RD.fmtRate(row.rate) : 'Unavailable' }),
            RD.el('span', { className: 'caption-5 text-subtle mono-num', text: row.effective_date || 'Pending' })
            )
          );
        });
      })
      .catch(function () {
        /* Keep SSR strip intact */
      });
  }

  function hydrateHealthSnapshot() {
    var grid = document.getElementById('home-health-grid');
    if (!grid) {
      return;
    }
    RD.apiFetch('/api/fx/sources?base=EUR&quote=USD')
      .then(function (res) {
        if (!res.ok || !res.data || !Array.isArray(res.data.sources)) {
          return;
        }
        var cards = Array.prototype.slice.call(grid.querySelectorAll('[data-source-card]'));
        res.data.sources.forEach(function (src) {
          var srcKey = String(src && src.source ? src.source : '');
          if (!/^[a-z0-9_]+$/.test(srcKey)) {
            return;
          }
          var card = null;
          for (var i = 0; i < cards.length; i++) {
            if (cards[i].getAttribute('data-source-card') === srcKey) {
              card = cards[i];
              break;
            }
          }
          if (!card) {
            return;
          }
          var dot = card.querySelector('.status-dot');
          if (dot) {
            dot.className = 'status-dot ' + (src.status === 'ok' ? 'status-dot-ok' : (src.status === 'degraded' ? 'status-dot-degraded' : 'status-dot-error'));
          }
          var stLabel = src.status === 'ok' ? 'Healthy' : (src.status === 'degraded' ? 'Degraded' : 'Error');
          var stEl = card.querySelector('[data-health-status]');
          var latEl = card.querySelector('[data-health-latency]');
          var dateEl = card.querySelector('[data-health-date]');
          if (stEl) {
            stEl.textContent = stLabel + (src.http_status ? ' · HTTP ' + src.http_status : '');
          }
          if (latEl) {
            latEl.textContent = src.latency_ms !== null && src.latency_ms !== undefined ? src.latency_ms + ' ms' : 'Cached';
          }
          if (dateEl && src.effective_date) {
            dateEl.textContent = src.effective_date;
          }
        });
      })
      .catch(function () {
        /* Keep SSR health cards intact */
      });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        executeAudit(false);
      });
    }
    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        executeAudit(true);
      });
    }
    if (swapBtn && invCurrencySelect && homeCurrencySelect) {
      swapBtn.addEventListener('click', function () {
        var tmp = invCurrencySelect.value;
        invCurrencySelect.value = homeCurrencySelect.value;
        homeCurrencySelect.value = tmp;
      });
    }
    if (isOpenCheckbox) {
      isOpenCheckbox.addEventListener('change', syncOpenToggle);
      syncOpenToggle();
    }

    refreshLiveStrip();
    hydrateHealthSnapshot();
  });
})();
