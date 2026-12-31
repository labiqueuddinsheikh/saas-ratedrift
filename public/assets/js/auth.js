/* RateDrift Workspace Auth — Tabbed Sign In & Registration */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var tabSignIn = document.getElementById('tab-signin');
    var tabRegister = document.getElementById('tab-register');
    var formSignIn = document.getElementById('panel-signin');
    var formRegister = document.getElementById('panel-register');
    var errBanner = document.getElementById('auth-error');
    var errText = document.getElementById('auth-error-text');

    if (!tabSignIn || !tabRegister || !formSignIn || !formRegister) {
      return;
    }

    function selectTab(mode) {
      RD.hideBanner(errBanner);
      var isLogin = mode === 'login';
      tabSignIn.classList.toggle('is-active', isLogin);
      tabSignIn.setAttribute('aria-selected', isLogin ? 'true' : 'false');
      tabRegister.classList.toggle('is-active', !isLogin);
      tabRegister.setAttribute('aria-selected', isLogin ? 'false' : 'true');
      formSignIn.classList.toggle('hidden', !isLogin);
      formRegister.classList.toggle('hidden', isLogin);
    }

    tabSignIn.addEventListener('click', function () { selectTab('login'); });
    tabRegister.addEventListener('click', function () { selectTab('register'); });

    formSignIn.addEventListener('submit', function (e) {
      e.preventDefault();
      RD.hideBanner(errBanner);
      var email = (document.getElementById('login-email') || {}).value || '';
      var password = (document.getElementById('login-password') || {}).value || '';
      if (!email.trim() || !password) {
        RD.showError(errBanner, errText, 'Enter both your email address and password.');
        return;
      }

      var btn = document.getElementById('login-submit-btn');
      if (btn) { btn.disabled = true; }

      RD.apiFetch('/api/auth/login', {
        method: 'POST',
        body: { email: email.trim(), password: password }
      }).then(function (res) {
        if (btn) { btn.disabled = false; }
        if (!res.ok || !res.data || !res.data.ok) {
          RD.showError(errBanner, errText, (res.data && res.data.error) || 'Invalid email or password.');
          return;
        }
        RD.toast('Signed in. Loading your ledger.', 'success');
        window.setTimeout(function () { window.location.href = '/ledger'; }, 350);
      }).catch(function () {
        if (btn) { btn.disabled = false; }
        RD.showError(errBanner, errText, 'Network error while signing in.');
      });
    });

    formRegister.addEventListener('submit', function (e) {
      e.preventDefault();
      RD.hideBanner(errBanner);
      var name = (document.getElementById('reg-name') || {}).value || '';
      var email = (document.getElementById('reg-email') || {}).value || '';
      var password = (document.getElementById('reg-password') || {}).value || '';
      var homeCurrency = (document.getElementById('reg-home-currency') || {}).value || 'USD';

      if (name.trim().length < 2) {
        RD.showError(errBanner, errText, 'Enter your name with at least two characters.');
        return;
      }
      if (!email.trim() || email.indexOf('@') === -1) {
        RD.showError(errBanner, errText, 'Enter a valid email address.');
        return;
      }
      if (password.length < 8) {
        RD.showError(errBanner, errText, 'Password must be at least eight characters long.');
        return;
      }

      var btn = document.getElementById('reg-submit-btn');
      if (btn) { btn.disabled = true; }

      RD.apiFetch('/api/auth/register', {
        method: 'POST',
        body: {
          name: name.trim(),
          email: email.trim(),
          password: password,
          home_currency: homeCurrency
        }
      }).then(function (res) {
        if (btn) { btn.disabled = false; }
        if (!res.ok || !res.data || !res.data.ok) {
          RD.showError(errBanner, errText, (res.data && res.data.error) || 'Could not create workspace.');
          return;
        }
        RD.toast('Workspace created and guest rows migrated.', 'success');
        window.setTimeout(function () { window.location.href = '/ledger'; }, 400);
      }).catch(function () {
        if (btn) { btn.disabled = false; }
        RD.showError(errBanner, errText, 'Network error while creating workspace.');
      });
    });
  });
})();
