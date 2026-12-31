/* RateDrift Invoice Audit Ledger — Full CRUD, Filters, Rollups & Modals */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  var state = {
    entries: [],
    pendingDeleteId: null
  };

  var filterForm = document.getElementById('ledger-filter-form');
  var yearSel = document.getElementById('filter-year');
  var quarterSel = document.getElementById('filter-quarter');
  var statusSel = document.getElementById('filter-status');
  var currencySel = document.getElementById('filter-currency');
  var resetBtn = document.getElementById('ledger-reset-filters');
  var exportBtn = document.getElementById('ledger-export-btn');
  var addBtn = document.getElementById('ledger-add-btn');
  var mount = document.getElementById('ledger-content-mount');
  var metaEl = document.getElementById('ledger-table-meta');
  var errBanner = document.getElementById('ledger-error');
  var errText = document.getElementById('ledger-error-text');
  var mixedBanner = document.getElementById('ledger-mixed-warning');

  var invForm = document.getElementById('invoice-form');
  var invIdInput = document.getElementById('inv-id');
  var invNumber = document.getElementById('inv-number');
  var invStatus = document.getElementById('inv-status');
  var invClient = document.getElementById('inv-client');
  var invVat = document.getElementById('inv-vat');
  var invAmount = document.getElementById('inv-amount');
  var invCurrency = document.getElementById('inv-currency');
  var invHomeCurrency = document.getElementById('inv-home-currency');
  var invIssueDate = document.getElementById('inv-issue-date');
  var invDueDate = document.getElementById('inv-due-date');
  var invPaidFields = document.getElementById('inv-paid-fields');
  var invPaidDate = document.getElementById('inv-paid-date');
  var invActual = document.getElementById('inv-actual');
  var invNotes = document.getElementById('inv-notes');
  var invReceipt = document.getElementById('inv-create-receipt');
  var invModalTitle = document.getElementById('invoice-modal-title');
  var invErrBanner = document.getElementById('inv-form-error');
  var invErrText = document.getElementById('inv-form-error-text');
  var invSubmitBtn = document.getElementById('inv-submit-btn');

  var mpForm = document.getElementById('mark-paid-form');
  var mpId = document.getElementById('mp-id');
  var mpSummary = document.getElementById('mp-summary');
  var mpPaidDate = document.getElementById('mp-paid-date');
  var mpActual = document.getElementById('mp-actual');
  var mpHomeLabel = document.getElementById('mp-home-label');
  var mpErrBanner = document.getElementById('mp-error');
  var mpErrText = document.getElementById('mp-error-text');
  var mpSubmitBtn = document.getElementById('mp-submit-btn');

  var deleteCopy = document.getElementById('delete-modal-copy');
  var deleteConfirmBtn = document.getElementById('delete-confirm-btn');

  function buildQueryParams() {
    var qs = new URLSearchParams();
    if (yearSel && yearSel.value) { qs.set('year', yearSel.value); }
    if (quarterSel && quarterSel.value) { qs.set('quarter', quarterSel.value); }
    if (statusSel && statusSel.value) { qs.set('status', statusSel.value); }
    if (currencySel && currencySel.value) { qs.set('currency', currencySel.value); }
    var str = qs.toString();
    if (exportBtn) {
      exportBtn.setAttribute('href', '/api/ledger/export' + (str ? '?' + str : ''));
    }
    return str;
  }

  function syncPaidFieldsVisibility() {
    if (!invStatus || !invPaidFields) {
      return;
    }
    var isPaid = invStatus.value === 'paid';
    invPaidFields.classList.toggle('hidden', !isPaid);
  }

  function updateKpis(summary) {
    var home = summary.home_currency || '';
    var totalEl = document.getElementById('kpi-total-basis');
    var noteEl = document.getElementById('kpi-count-note');
    var realizedEl = document.getElementById('kpi-realized-drift');
    var spreadEl = document.getElementById('kpi-total-spread');
    var avgEl = document.getElementById('kpi-avg-spread');
    var mtmEl = document.getElementById('kpi-open-mtm');

    var count = Number(summary.total_count || 0);
    if (totalEl) {
      totalEl.textContent = count > 0 ? RD.fmtMoney(summary.total_invoiced_home_basis, home) : '0.00';
    }
    if (noteEl) {
      noteEl.textContent = count + (count === 1 ? ' entry' : ' entries') +
        ' (' + (summary.open_count || 0) + ' open, ' + (summary.paid_count || 0) + ' paid)';
    }
    if (realizedEl) {
      var rVal = Number(summary.realized_fx_delta || 0);
      realizedEl.textContent = count > 0 ? RD.fmtMoney(rVal, home, 2, true) : '—';
      realizedEl.className = 'heading-6 mono-num ' + (rVal > 0 ? 'text-success' : (rVal < 0 ? 'text-danger' : ''));
    }
    if (spreadEl) {
      var sVal = Number(summary.total_processor_spread || 0);
      spreadEl.textContent = count > 0 ? RD.fmtMoney(sVal, home, 2, true) : '—';
      spreadEl.className = 'heading-6 mono-num ' + (sVal < 0 ? 'text-brass' : (sVal > 0 ? 'text-success' : ''));
    }
    if (avgEl) {
      var aVal = summary.avg_processor_spread_pct;
      avgEl.textContent = (aVal !== null && aVal !== undefined) ? RD.fmtSignedPct(aVal) : '—';
      avgEl.className = 'heading-6 mono-num ' + (aVal !== null && Number(aVal) < 0 ? 'text-brass' : '');
    }
    if (mtmEl) {
      var mVal = Number(summary.open_mtm_delta || 0);
      mtmEl.textContent = (summary.open_count || 0) > 0 ? RD.fmtMoney(mVal, home, 2, true) : '—';
      mtmEl.className = 'heading-6 mono-num ' + (mVal > 0 ? 'text-success' : (mVal < 0 ? 'text-danger' : ''));
    }
    if (mixedBanner) {
      mixedBanner.classList.toggle('hidden', !summary.mixed_home_currencies);
    }
  }

  function renderEmptyState() {
    RD.clearNode(mount);
    var illu = RD.svgEl('svg', { width: 72, height: 56, viewBox: '0 0 72 56', fill: 'none', 'aria-hidden': 'true' },
      RD.svgEl('rect', { x: 6, y: 6, width: 60, height: 44, rx: 8, fill: '#FAFAF6', stroke: '#C6C6BA', 'stroke-width': '1.5' }),
      RD.svgEl('line', { x1: 16, y1: 18, x2: 44, y2: 18, stroke: '#8A8A7D', 'stroke-width': '1.5', 'stroke-linecap': 'round' }),
      RD.svgEl('line', { x1: 16, y1: 27, x2: 54, y2: 27, stroke: '#DEDED5', 'stroke-width': '1.5', 'stroke-linecap': 'round' }),
      RD.svgEl('line', { x1: 16, y1: 36, x2: 38, y2: 36, stroke: '#DEDED5', 'stroke-width': '1.5', 'stroke-linecap': 'round' }),
      RD.svgEl('circle', { cx: 54, cy: 38, r: 9, fill: '#E8F0EC', stroke: '#164E3B', 'stroke-width': '1.5' }),
      RD.svgEl('line', { x1: 54, y1: 34, x2: 54, y2: 42, stroke: '#164E3B', 'stroke-width': '1.5', 'stroke-linecap': 'round' }),
      RD.svgEl('line', { x1: 50, y1: 38, x2: 58, y2: 38, stroke: '#164E3B', 'stroke-width': '1.5', 'stroke-linecap': 'round' })
    );

    mount.appendChild(
      RD.el('div', { className: 'empty-state empty-state-inner' },
        illu,
        RD.el('div', { className: 'empty-copy' },
          RD.el('h3', { className: 'heading-6', text: 'No invoices recorded yet' }),
          RD.el('p', { className: 'body-6 text-muted', text: 'Record an invoice or run your first official rate check to build a clean tax audit trail.' })
        ),
        RD.el('div', { className: 'row-wrap' },
          RD.el('button', {
            type: 'button',
            className: 'btn btn-primary button-sm',
            onClick: function () { openCreateModal(); }
          }, RD.icon('plus', 16), RD.el('span', { text: 'Record an invoice' })),
          RD.el('a', {
            className: 'btn btn-secondary button-sm',
            href: '/'
          }, RD.el('span', { text: 'Audit your first invoice' }))
        )
      )
    );
  }

  function renderTable(entries) {
    RD.clearNode(mount);
    var tbody = RD.el('tbody');

    entries.forEach(function (entry) {
      var st = String(entry.status || 'open');
      var badgeCls = st === 'paid' ? 'badge-official' : (st === 'void' ? 'badge-neutral' : 'badge-brass');
      var home = entry.home_currency || 'USD';
      var invCurr = entry.invoice_currency || 'EUR';

      var driftVal = st === 'open' ? entry.mtm_fx_delta : entry.market_fx_delta;
      var driftClass = 'body-4 mono-num text-right ' + (driftVal !== null && Number(driftVal) > 0 ? 'text-success' : (driftVal !== null && Number(driftVal) < 0 ? 'text-danger' : 'text-muted'));

      var spreadVal = entry.processor_spread_amount;
      var spreadClass = 'body-4 mono-num text-right ' + (spreadVal !== null && Number(spreadVal) < 0 ? 'text-brass' : (spreadVal !== null && Number(spreadVal) > 0 ? 'text-success' : 'text-muted'));

      var actions = RD.el('div', { className: 'row-actions' });
      if (st === 'open') {
        actions.appendChild(
          RD.el('button', {
            type: 'button',
            className: 'btn btn-primary btn-compact button-xsm',
            onClick: function () { openMarkPaidModal(entry); }
          }, RD.el('span', { text: 'Mark paid' }))
        );
      }
      if (entry.share_url) {
        actions.appendChild(
          RD.el('button', {
            type: 'button',
            className: 'btn btn-secondary btn-icon-sm',
            title: 'Copy share receipt link',
            'aria-label': 'Copy share receipt link for ' + entry.invoice_number,
            onClick: function () { RD.copyText(window.location.origin + entry.share_url, 'Receipt link copied to clipboard.'); }
          }, RD.icon('copy', 14))
        );
      }
      actions.appendChild(
        RD.el('button', {
          type: 'button',
          className: 'btn btn-secondary btn-icon-sm',
          title: 'Edit invoice',
          'aria-label': 'Edit ' + entry.invoice_number,
          onClick: function () { openEditModal(entry); }
        }, RD.icon('edit', 14))
      );
      actions.appendChild(
        RD.el('button', {
          type: 'button',
          className: 'btn btn-danger-outline btn-icon-sm',
          title: 'Delete invoice',
          'aria-label': 'Delete ' + entry.invoice_number,
          onClick: function () { openDeleteModal(entry); }
        }, RD.icon('trash', 14))
      );

      var tr = RD.el('tr', null,
        RD.el('td', null,
          RD.el('div', { className: 'cell-stack' },
            RD.el('span', { className: 'body-4 mono-num', text: entry.invoice_number }),
            RD.el('span', { className: 'caption-4 text-muted', text: entry.client_name })
          )
        ),
        RD.el('td', null,
          RD.el('span', { className: 'badge ' + badgeCls + ' caption-4', text: st.charAt(0).toUpperCase() + st.slice(1) })
        ),
        RD.el('td', { className: 'text-right' },
          RD.el('div', { className: 'cell-stack' },
            RD.el('span', { className: 'body-4 mono-num', text: RD.fmtMoney(entry.invoice_amount, invCurr) }),
            RD.el('span', { className: 'caption-5 mono-num text-subtle', text: 'Basis ' + RD.fmtMoney(entry.expected_home_issue, home) })
          )
        ),
        RD.el('td', null,
          RD.el('div', { className: 'cell-stack' },
            RD.el('span', { className: 'caption-4 mono-num', text: 'Issued ' + entry.issue_date }),
            RD.el('span', { className: 'caption-5 mono-num text-subtle', text: entry.paid_date ? 'Paid ' + entry.paid_date : (entry.mtm_effective_date ? 'Mark ' + entry.mtm_effective_date : 'Open') })
          )
        ),
        RD.el('td', { className: driftClass, text: driftVal !== null && driftVal !== undefined ? RD.fmtMoney(driftVal, home, 2, true) : '—' }),
        RD.el('td', { className: spreadClass },
          RD.el('div', { className: 'cell-stack' },
            RD.el('span', { text: spreadVal !== null && spreadVal !== undefined ? RD.fmtMoney(spreadVal, home, 2, true) : '—' }),
            entry.processor_spread_pct !== null && entry.processor_spread_pct !== undefined
              ? RD.el('span', { className: 'caption-5 mono-num text-subtle', text: RD.fmtSignedPct(entry.processor_spread_pct) })
              : null
          )
        ),
        RD.el('td', { className: 'text-right' }, actions)
      );

      tbody.appendChild(tr);
    });

    var table = RD.el('table', { className: 'data-table' },
      RD.el('thead', null,
        RD.el('tr', null,
          RD.el('th', { className: 'title-4', text: 'Invoice and client' }),
          RD.el('th', { className: 'title-4', text: 'Status' }),
          RD.el('th', { className: 'title-4 text-right', text: 'Amount' }),
          RD.el('th', { className: 'title-4', text: 'Dates' }),
          RD.el('th', { className: 'title-4 text-right', text: 'FX drift' }),
          RD.el('th', { className: 'title-4 text-right', text: 'Spread' }),
          RD.el('th', { className: 'title-4 text-right', text: 'Actions' })
        )
      ),
      tbody
    );

    mount.appendChild(RD.el('div', { className: 'table-scroll' }, table));
  }

  function loadLedger() {
    RD.hideBanner(errBanner);
    var qs = buildQueryParams();
    var url = '/api/ledger' + (qs ? '?' + qs : '');

    RD.apiFetch(url)
      .then(function (res) {
        if (!res.ok || !res.data || !res.data.ok) {
          RD.showError(errBanner, errText, (res.data && res.data.error) || 'Failed to load invoice ledger.');
          return;
        }
        state.entries = Array.isArray(res.data.entries) ? res.data.entries : [];
        var summary = res.data.summary || {};
        updateKpis(summary);
        if (metaEl) {
          metaEl.textContent = state.entries.length + (state.entries.length === 1 ? ' row' : ' rows');
        }
        if (state.entries.length === 0) {
          renderEmptyState();
        } else {
          renderTable(state.entries);
        }
      })
      .catch(function () {
        RD.showError(errBanner, errText, 'Network error while loading invoice ledger.');
      });
  }

  function openCreateModal() {
    RD.hideBanner(invErrBanner);
    invIdInput.value = '';
    invModalTitle.textContent = 'Record invoice';
    invForm.reset();
    invIssueDate.value = new Date().toISOString().slice(0, 10);
    invStatus.value = 'open';
    syncPaidFieldsVisibility();
    RD.openModal('invoice-modal');
  }

  function openEditModal(entry) {
    RD.hideBanner(invErrBanner);
    invIdInput.value = String(entry.id);
    invModalTitle.textContent = 'Edit invoice ' + entry.invoice_number;
    invNumber.value = entry.invoice_number || '';
    invStatus.value = entry.status || 'open';
    invClient.value = entry.client_name || '';
    invVat.value = entry.client_vat_number || '';
    invAmount.value = entry.invoice_amount !== null ? String(entry.invoice_amount) : '';
    invCurrency.value = entry.invoice_currency || 'EUR';
    invHomeCurrency.value = entry.home_currency || 'USD';
    invIssueDate.value = entry.issue_date || '';
    invDueDate.value = entry.due_date || '';
    invPaidDate.value = entry.paid_date || '';
    invActual.value = entry.actual_received_home !== null && entry.actual_received_home !== undefined ? String(entry.actual_received_home) : '';
    invNotes.value = entry.notes || '';
    invReceipt.checked = Boolean(entry.share_token);
    syncPaidFieldsVisibility();
    RD.openModal('invoice-modal');
  }

  function openMarkPaidModal(entry) {
    RD.hideBanner(mpErrBanner);
    mpId.value = String(entry.id);
    mpSummary.textContent = entry.invoice_number + ' · ' + entry.client_name + ' · ' + RD.fmtMoney(entry.invoice_amount, entry.invoice_currency);
    mpPaidDate.value = new Date().toISOString().slice(0, 10);
    mpPaidDate.setAttribute('min', entry.issue_date || '');
    mpActual.value = '';
    if (mpHomeLabel) {
      mpHomeLabel.textContent = entry.home_currency || 'Home currency';
    }
    RD.openModal('mark-paid-modal');
  }

  function openDeleteModal(entry) {
    state.pendingDeleteId = entry.id;
    if (deleteCopy) {
      deleteCopy.textContent = 'Remove invoice ' + entry.invoice_number + ' for ' + entry.client_name + ' from this workspace ledger. This action cannot be undone.';
    }
    RD.openModal('delete-modal');
  }

  function handleSaveInvoice(e) {
    e.preventDefault();
    RD.hideBanner(invErrBanner);

    var amount = parseFloat(invAmount.value);
    if (!invNumber.value.trim()) {
      RD.showError(invErrBanner, invErrText, 'Enter an invoice number.');
      return;
    }
    if (!invClient.value.trim()) {
      RD.showError(invErrBanner, invErrText, 'Enter the client name.');
      return;
    }
    if (!amount || isNaN(amount) || amount <= 0) {
      RD.showError(invErrBanner, invErrText, 'Enter an invoice amount greater than zero.');
      return;
    }
    if (!invIssueDate.value) {
      RD.showError(invErrBanner, invErrText, 'Select an issue date.');
      return;
    }
    if (invStatus.value === 'paid' && invPaidDate.value && invPaidDate.value < invIssueDate.value) {
      RD.showError(invErrBanner, invErrText, 'Payment date cannot be earlier than the issue date.');
      return;
    }

    var payload = {
      invoice_number: invNumber.value.trim(),
      status: invStatus.value,
      client_name: invClient.value.trim(),
      client_vat_number: invVat.value.trim(),
      invoice_amount: amount,
      invoice_currency: invCurrency.value,
      home_currency: invHomeCurrency.value,
      issue_date: invIssueDate.value,
      due_date: invDueDate.value || '',
      paid_date: invStatus.value === 'paid' ? invPaidDate.value : '',
      actual_received_home: (invStatus.value === 'paid' && invActual.value.trim() !== '') ? parseFloat(invActual.value) : null,
      notes: invNotes.value.trim(),
      create_receipt: Boolean(invReceipt.checked)
    };

    var id = invIdInput.value;
    var url = id ? '/api/ledger/' + encodeURIComponent(id) : '/api/ledger';
    var method = id ? 'PUT' : 'POST';

    if (invSubmitBtn) { invSubmitBtn.disabled = true; }
    RD.apiFetch(url, { method: method, body: payload })
      .then(function (res) {
        if (invSubmitBtn) { invSubmitBtn.disabled = false; }
        if (!res.ok || !res.data || !res.data.ok) {
          RD.showError(invErrBanner, invErrText, (res.data && res.data.error) || 'Could not save invoice.');
          return;
        }
        RD.closeModal('invoice-modal');
        RD.toast(id ? 'Invoice updated with refreshed official rates.' : 'Invoice recorded with official rates.', 'success');
        loadLedger();
      })
      .catch(function () {
        if (invSubmitBtn) { invSubmitBtn.disabled = false; }
        RD.showError(invErrBanner, invErrText, 'Network error while saving invoice.');
      });
  }

  function handleMarkPaid(e) {
    e.preventDefault();
    RD.hideBanner(mpErrBanner);
    var id = mpId.value;
    if (!id) {
      return;
    }
    if (!mpPaidDate.value) {
      RD.showError(mpErrBanner, mpErrText, 'Select the payment settlement date.');
      return;
    }
    var payload = {
      status: 'paid',
      paid_date: mpPaidDate.value,
      actual_received_home: mpActual.value.trim() !== '' ? parseFloat(mpActual.value) : null
    };

    if (mpSubmitBtn) { mpSubmitBtn.disabled = true; }
    RD.apiFetch('/api/ledger/' + encodeURIComponent(id), { method: 'PUT', body: payload })
      .then(function (res) {
        if (mpSubmitBtn) { mpSubmitBtn.disabled = false; }
        if (!res.ok || !res.data || !res.data.ok) {
          RD.showError(mpErrBanner, mpErrText, (res.data && res.data.error) || 'Could not mark invoice as paid.');
          return;
        }
        RD.closeModal('mark-paid-modal');
        RD.toast('Invoice settled and spread calculated.', 'success');
        loadLedger();
      })
      .catch(function () {
        if (mpSubmitBtn) { mpSubmitBtn.disabled = false; }
        RD.showError(mpErrBanner, mpErrText, 'Network error while updating invoice.');
      });
  }

  function handleConfirmDelete() {
    var id = state.pendingDeleteId;
    if (!id) {
      return;
    }
    deleteConfirmBtn.disabled = true;
    RD.apiFetch('/api/ledger/' + encodeURIComponent(id), { method: 'DELETE', body: {} })
      .then(function (res) {
        deleteConfirmBtn.disabled = false;
        if (!res.ok || !res.data || !res.data.ok) {
          RD.closeModal('delete-modal');
          RD.toast((res.data && res.data.error) || 'Could not remove invoice.', 'danger');
          return;
        }
        state.pendingDeleteId = null;
        RD.closeModal('delete-modal');
        RD.toast('Invoice removed from ledger.', 'success');
        loadLedger();
      })
      .catch(function () {
        deleteConfirmBtn.disabled = false;
        RD.closeModal('delete-modal');
        RD.toast('Network error while deleting invoice.', 'danger');
      });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (addBtn) {
      addBtn.addEventListener('click', openCreateModal);
    }
    if (invStatus) {
      invStatus.addEventListener('change', syncPaidFieldsVisibility);
    }
    if (invForm) {
      invForm.addEventListener('submit', handleSaveInvoice);
    }
    if (mpForm) {
      mpForm.addEventListener('submit', handleMarkPaid);
    }
    if (deleteConfirmBtn) {
      deleteConfirmBtn.addEventListener('click', handleConfirmDelete);
    }
    if (filterForm) {
      [yearSel, quarterSel, statusSel, currencySel].forEach(function (sel) {
        if (sel) {
          sel.addEventListener('change', loadLedger);
        }
      });
    }
    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        if (yearSel) { yearSel.value = ''; }
        if (quarterSel) { quarterSel.value = ''; }
        if (statusSel) { statusSel.value = ''; }
        if (currencySel) { currencySel.value = ''; }
        loadLedger();
      });
    }

    loadLedger();
  });
})();
