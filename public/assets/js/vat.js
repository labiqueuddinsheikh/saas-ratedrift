/* RateDrift EU / UK VAT Checker & Scoped Audit Log */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  var form = document.getElementById('vat-form');
  var countrySel = document.getElementById('vat-country');
  var vatInput = document.getElementById('vat-number');
  var forceChk = document.getElementById('vat-force-refresh');
  var submitBtn = document.getElementById('vat-submit-btn');
  var errBanner = document.getElementById('vat-form-error');
  var errText = document.getElementById('vat-form-error-text');
  var resultCard = document.getElementById('vat-result-card');
  var quotaBadge = document.getElementById('vat-quota-badge');
  var historyMount = document.getElementById('vat-history-mount');
  var historyCount = document.getElementById('vat-history-count');

  function formatMode(mode) {
    var map = {
      live_vies: 'EU VIES live',
      fallback_vatcomply: 'VATComply mirror',
      checkvat: 'CheckVAT live',
      format_only: 'Format only',
      unavailable: 'Unavailable'
    };
    return map[mode] || RD.cleanLabel(mode || 'Unknown');
  }

  function statusInfo(status) {
    if (status === 'valid') {
      return { label: 'Valid', badge: 'badge-official', icon: 'check-circle', banner: 'banner-success' };
    }
    if (status === 'invalid') {
      return { label: 'Invalid', badge: 'badge-danger', icon: 'x-circle', banner: 'banner-danger' };
    }
    if (status === 'format_only') {
      return { label: 'Format only', badge: 'badge-brass', icon: 'info', banner: 'banner-brass' };
    }
    return { label: 'Upstream unavailable', badge: 'badge-neutral', icon: 'warning', banner: 'banner-brass' };
  }

  function renderResultSkeleton() {
    RD.clearNode(resultCard);
    resultCard.appendChild(
      RD.el('div', { className: 'skeleton-stack' },
        RD.el('div', { className: 'skeleton skeleton-title' }),
        RD.el('div', { className: 'skeleton skeleton-line' }),
        RD.el('div', { className: 'vat-result-grid' },
          RD.el('div', { className: 'skeleton skeleton-box' }),
          RD.el('div', { className: 'skeleton skeleton-box' }),
          RD.el('div', { className: 'skeleton skeleton-box' }),
          RD.el('div', { className: 'skeleton skeleton-box' })
        )
      )
    );
  }

  function renderResult(data) {
    RD.clearNode(resultCard);
    var st = statusInfo(data.status);

    var head = RD.el('div', { className: 'row-between' },
      RD.el('div', { className: 'stack-sm' },
        RD.el('span', { className: 'caption-4 text-muted', text: 'Verification result' }),
        RD.el('h2', { className: 'heading-5 mono-num', text: data.normalized_vat || '—' })
      ),
      RD.el('span', { className: 'badge ' + st.badge + ' caption-3', text: st.label })
    );

    var msgBanner = RD.el('div', { className: 'banner ' + st.banner },
      RD.icon(st.icon, 18),
      RD.el('p', { className: 'body-6', text: data.message || 'Check completed.' })
    );

    var grid = RD.el('div', { className: 'vat-result-grid' },
      RD.el('div', { className: 'vat-field-box' },
        RD.el('span', { className: 'caption-5 text-muted', text: 'Registered trader name' }),
        RD.el('span', { className: 'body-4', text: data.trader_name || 'Not returned by registry' })
      ),
      RD.el('div', { className: 'vat-field-box' },
        RD.el('span', { className: 'caption-5 text-muted', text: 'Official consultation ID' }),
        RD.el('span', { className: 'body-4 mono-num', text: data.consultation_number || 'None issued' }),
        !data.consultation_number
          ? RD.el('span', { className: 'caption-5 text-subtle', text: 'Public EC VIES lookups omit an ID unless a requester VAT number is provided.' })
          : null
      ),
      RD.el('div', { className: 'vat-field-box' },
        RD.el('span', { className: 'caption-5 text-muted', text: 'Registered address' }),
        RD.el('span', { className: 'body-6', text: data.trader_address || 'Not returned by registry' })
      ),
      RD.el('div', { className: 'vat-field-box' },
        RD.el('span', { className: 'caption-5 text-muted', text: 'Source and cache status' }),
        RD.el('span', { className: 'body-5', text: formatMode(data.check_mode) + (data.cached ? ' (cached)' : ' (fresh)') }),
        RD.el('span', { className: 'caption-5 mono-num text-subtle', text: 'Checked ' + (data.checked_at || '') + ' UTC' }),
        data.expires_at
          ? RD.el('span', { className: 'caption-5 mono-num text-subtle', text: 'Expires ' + data.expires_at + ' UTC' })
          : null
      )
    );

    resultCard.appendChild(head);
    resultCard.appendChild(msgBanner);
    resultCard.appendChild(grid);

    if (data.checkvat_remaining_hourly !== undefined && quotaBadge) {
      quotaBadge.textContent = 'CheckVAT fallback quota ' + data.checkvat_remaining_hourly + ' / 18 hourly';
    }
  }

  function renderHistory(history) {
    if (!historyMount) { return; }
    RD.clearNode(historyMount);
    if (historyCount) {
      historyCount.textContent = String(history.length);
    }
    if (!history.length) {
      return;
    }

    var tbody = RD.el('tbody');
    history.forEach(function (item) {
      var st = statusInfo(item.status);
      tbody.appendChild(
        RD.el('tr', null,
          RD.el('td', { className: 'body-4 mono-num', text: item.normalized_vat || '' }),
          RD.el('td', null, RD.el('span', { className: 'badge ' + st.badge + ' caption-4', text: st.label })),
          RD.el('td', { className: 'caption-4 text-muted', text: formatMode(item.check_mode) }),
          RD.el('td', { className: 'body-6', text: item.trader_name || '—' }),
          RD.el('td', { className: 'caption-5 mono-num text-subtle', text: item.consultation_number || '—' }),
          RD.el('td', { className: 'caption-5 mono-num text-subtle', text: item.checked_at || '' })
        )
      );
    });

    historyMount.appendChild(
      RD.el('div', { className: 'table-scroll' },
        RD.el('table', { className: 'data-table' },
          RD.el('thead', null,
            RD.el('tr', null,
              RD.el('th', { className: 'title-4', text: 'VAT number' }),
              RD.el('th', { className: 'title-4', text: 'Status' }),
              RD.el('th', { className: 'title-4', text: 'Mode' }),
              RD.el('th', { className: 'title-4', text: 'Trader name' }),
              RD.el('th', { className: 'title-4', text: 'Consultation ID' }),
              RD.el('th', { className: 'title-4', text: 'Checked UTC' })
            )
          ),
          tbody
        )
      )
    );
  }

  function refreshHistory() {
    RD.apiFetch('/api/vat/history')
      .then(function (res) {
        if (!res.ok || !res.data || !res.data.ok) {
          return;
        }
        if (Array.isArray(res.data.history) && res.data.history.length > 0) {
          renderHistory(res.data.history);
        }
        if (res.data.checkvat_remaining_hourly !== undefined && quotaBadge) {
          quotaBadge.textContent = 'CheckVAT fallback quota ' + res.data.checkvat_remaining_hourly + ' / 18 hourly';
        }
      })
      .catch(function () {
        /* Preserve existing SSR log */
      });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (!form) { return; }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      RD.hideBanner(errBanner);

      var raw = vatInput ? vatInput.value.trim().toUpperCase().replace(/[\s.\-_]+/g, '') : '';
      var hint = countrySel ? countrySel.value.trim().toUpperCase() : '';
      if (!raw) {
        RD.showError(errBanner, errText, 'Enter a VAT registration number before verifying.');
        return;
      }
      if (hint && !/^[A-Z]{2}/.test(raw)) {
        raw = hint + raw;
      }

      if (submitBtn) { submitBtn.disabled = true; }
      renderResultSkeleton();

      RD.apiFetch('/api/vat/check', {
        method: 'POST',
        body: {
          vat_number: raw,
          force_refresh: Boolean(forceChk && forceChk.checked)
        }
      }).then(function (res) {
        if (submitBtn) { submitBtn.disabled = false; }
        var data = res.data || {};
        if (res.status === 422 || data.status === 'invalid_input') {
          RD.clearNode(resultCard);
          RD.showError(errBanner, errText, data.message || data.error || 'Enter a valid two letter country code followed by the VAT number.');
          return;
        }
        renderResult(data);
        if (data.status === 'valid' || data.status === 'format_only') {
          RD.toast('VAT check completed.', 'success');
        }
        refreshHistory();
      }).catch(function () {
        if (submitBtn) { submitBtn.disabled = false; }
        RD.showError(errBanner, errText, 'Network error while reaching the VAT registry.');
      });
    });
  });
})();
