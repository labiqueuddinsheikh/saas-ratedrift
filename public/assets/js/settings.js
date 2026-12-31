/* RateDrift Settings — Preferences, Live Refresh & Sign Out */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('settings-form');
    var errBanner = document.getElementById('settings-error');
    var errText = document.getElementById('settings-error-text');
    var okBanner = document.getElementById('settings-success');
    var okText = document.getElementById('settings-success-text');
    var refreshBtn = document.getElementById('settings-refresh-btn');
    var logoutBtn = document.getElementById('logout-btn');

    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        RD.hideBanner(errBanner);
        RD.hideBanner(okBanner);

        var homeCurrency = (document.getElementById('pref-home-currency') || {}).value || 'USD';
        var fiscalMonth = parseInt((document.getElementById('pref-fiscal-month') || {}).value || '1', 10);
        var preferredSource = (document.getElementById('pref-source') || {}).value || 'frankfurter';
        var saveBtn = document.getElementById('settings-save-btn');
        if (saveBtn) { saveBtn.disabled = true; }

        RD.apiFetch('/api/settings', {
          method: 'POST',
          body: {
            home_currency: homeCurrency,
            fiscal_start_month: fiscalMonth,
            preferred_source: preferredSource
          }
        }).then(function (res) {
          if (saveBtn) { saveBtn.disabled = false; }
          if (!res.ok || !res.data || !res.data.ok) {
            RD.showError(errBanner, errText, (res.data && res.data.error) || 'Could not save preferences.');
            return;
          }
          if (okBanner && okText) {
            okText.textContent = 'Preferences saved for this workspace.';
            okBanner.classList.remove('hidden');
          }
          RD.toast('Preferences saved.', 'success');
        }).catch(function () {
          if (saveBtn) { saveBtn.disabled = false; }
          RD.showError(errBanner, errText, 'Network error while saving preferences.');
        });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        var homeCurr = (document.getElementById('pref-home-currency') || {}).value || 'USD';
        RD.apiFetch('/api/fx/refresh', {
          method: 'POST',
          body: { base: homeCurr, quote: homeCurr === 'EUR' ? 'USD' : 'EUR' }
        }).then(function (res) {
          refreshBtn.disabled = false;
          if (!res.ok || !res.data || !res.data.ok) {
            RD.toast((res.data && res.data.error) || 'Live refresh returned an upstream error.', 'danger');
            return;
          }
          var f = res.data.freshness || {};
          var latestEl = document.getElementById('fresh-latest-date');
          var fetchedEl = document.getElementById('fresh-last-fetched');
          var totalEl = document.getElementById('fresh-total-rows');
          var immEl = document.getElementById('fresh-immutable-rows');
          var currEl = document.getElementById('fresh-currencies');
          if (latestEl && f.latest_effective_date) { latestEl.textContent = f.latest_effective_date; }
          if (fetchedEl && f.last_fetched_at) { fetchedEl.textContent = f.last_fetched_at; }
          if (totalEl && f.total_cached_rates !== undefined) { totalEl.textContent = String(f.total_cached_rates); }
          if (immEl && f.immutable_historical_rows !== undefined) { immEl.textContent = String(f.immutable_historical_rows); }
          if (currEl && f.total_currencies !== undefined) {
            currEl.textContent = f.total_currencies + ' (' + (f.ecb_currencies || 0) + ' official ECB)';
          }
          RD.toast('Live central bank rates refreshed.', 'success');
        }).catch(function () {
          refreshBtn.disabled = false;
          RD.toast('Network error while refreshing live rates.', 'danger');
        });
      });
    }

    if (logoutBtn) {
      logoutBtn.addEventListener('click', function () {
        logoutBtn.disabled = true;
        RD.apiFetch('/api/auth/logout', { method: 'POST', body: {} })
          .then(function () {
            RD.toast('Signed out of workspace.', 'success');
            window.setTimeout(function () { window.location.href = '/'; }, 300);
          })
          .catch(function () {
            logoutBtn.disabled = false;
            RD.toast('Could not sign out right now.', 'danger');
          });
      });
    }
  });
})();
