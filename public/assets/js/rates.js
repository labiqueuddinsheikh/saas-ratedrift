/* RateDrift Live Rates, Interactive SVG Chart, 5-Source Comparison & Alerts */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  var state = {
    base: 'EUR',
    quote: 'USD',
    days: 90,
    confirmDeleteAlertId: null,
    seriesSeq: 0,
    sourcesSeq: 0,
    seriesAbort: null,
    sourcesAbort: null
  };

  function setSelectOption(sel, rawCode) {
    if (!sel) {
      return false;
    }
    var code = String(rawCode || '').toUpperCase();
    if (!/^[A-Z]{3}$/.test(code)) {
      return false;
    }
    for (var i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === code) {
        sel.value = code;
        return true;
      }
    }
    return false;
  }

  function renderSourcesSkeleton() {
    if (!sourcesMount) { return; }
    RD.clearNode(sourcesMount);
    sourcesMount.appendChild(
      RD.el('div', { className: 'card card-compact stack-sm', 'aria-label': 'Checking source health' },
        RD.el('div', { className: 'skeleton skeleton-line' }),
        RD.el('div', { className: 'skeleton skeleton-line' }),
        RD.el('div', { className: 'skeleton skeleton-line' })
      )
    );
  }

  var baseSel = document.getElementById('rates-base');
  var quoteSel = document.getElementById('rates-quote');
  var swapBtn = document.getElementById('rates-swap-btn');
  var refreshBtn = document.getElementById('refresh-sources-btn');
  var chartMount = document.getElementById('rates-chart-mount');
  var pairHeading = document.getElementById('rates-pair-heading');
  var sourceBadge = document.getElementById('rates-source-badge');
  var sourceLabel = document.getElementById('rates-source-label');
  var currentValEl = document.getElementById('rates-current-value');
  var rangeMetaEl = document.getElementById('rates-range-meta');
  var noteBanner = document.getElementById('rates-note-banner');
  var noteText = document.getElementById('rates-note-text');
  var errBanner = document.getElementById('rates-error-banner');
  var errText = document.getElementById('rates-error-text');

  var sourcesMount = document.getElementById('sources-table-mount');
  var sourcesSummaryBadge = document.getElementById('sources-summary-badge');

  var alertForm = document.getElementById('alert-form');
  var alertErrBanner = document.getElementById('alert-form-error');
  var alertErrText = document.getElementById('alert-form-error-text');
  var alertSubmitBtn = document.getElementById('alert-submit-btn');
  var alertsMount = document.getElementById('alerts-list-mount');
  var alertsCountBadge = document.getElementById('alerts-count-badge');

  function updateQuickChipHighlight() {
    document.querySelectorAll('[data-quick-base]').forEach(function (chip) {
      var active = chip.getAttribute('data-quick-base') === state.base && chip.getAttribute('data-quick-quote') === state.quote;
      chip.classList.toggle('is-active', active);
    });
  }

  function renderChartSkeleton() {
    RD.clearNode(chartMount);
    chartMount.appendChild(RD.el('div', { className: 'skeleton skeleton-chart' }));
  }

  function renderSvgChart(series, stats) {
    RD.clearNode(chartMount);
    if (!Array.isArray(series) || series.length === 0) {
      chartMount.appendChild(
        RD.el('div', { className: 'empty-state empty-state-inner' },
          RD.el('div', { className: 'empty-copy' },
            RD.el('h3', { className: 'title-3', text: 'No historical points cached yet' }),
            RD.el('p', { className: 'caption-2 text-muted', text: 'Query this pair later to build a verified snapshot series.' })
          )
        )
      );
      return;
    }

    var W = 800;
    var H = 264;
    var padL = 64;
    var padR = 24;
    var padT = 24;
    var padB = 36;
    var plotW = W - padL - padR;
    var plotH = H - padT - padB;

    var rates = series.map(function (pt) { return Number(pt.rate); });
    var minVal = Math.min.apply(null, rates);
    var maxVal = Math.max.apply(null, rates);
    var span = maxVal - minVal;
    if (span === 0) {
      var fallbackPad = Math.max(0.0001, Math.abs(minVal) * 0.01);
      minVal -= fallbackPad;
      maxVal += fallbackPad;
      span = maxVal - minVal;
    } else {
      minVal -= span * 0.08;
      maxVal += span * 0.08;
      span = maxVal - minVal;
    }

    function xAt(i) {
      if (series.length === 1) {
        return padL + plotW / 2;
      }
      return padL + (i / (series.length - 1)) * plotW;
    }

    function yAt(val) {
      return padT + plotH - ((val - minVal) / span) * plotH;
    }

    var svg = RD.svgEl('svg', {
      'class': 'rate-chart-svg',
      viewBox: '0 0 ' + W + ' ' + H,
      role: 'img',
      'aria-label': state.base + ' to ' + state.quote + ' historical exchange rate chart'
    });

    // Horizontal gridlines & Y labels (4 ticks)
    for (var g = 0; g <= 3; g++) {
      var tickVal = minVal + (span * g) / 3;
      var gy = yAt(tickVal);
      svg.appendChild(RD.svgEl('line', {
        x1: padL, y1: gy, x2: W - padR, y2: gy,
        stroke: '#DEDED5', 'stroke-width': '1'
      }));
      var yLabel = RD.svgEl('text', {
        x: padL - 8, y: gy + 4,
        'text-anchor': 'end',
        fill: '#596760',
        'font-family': 'Geist Mono, monospace',
        'font-size': '11'
      });
      yLabel.textContent = RD.fmtRate(tickVal, tickVal >= 100 ? 2 : 4);
      svg.appendChild(yLabel);
    }

    // High / low reference lines
    if (stats && stats.high !== undefined && stats.low !== undefined && series.length > 1) {
      var highY = yAt(Number(stats.high));
      var lowY = yAt(Number(stats.low));
      svg.appendChild(RD.svgEl('line', {
        x1: padL, y1: highY, x2: W - padR, y2: highY,
        stroke: '#146346', 'stroke-width': '1', 'stroke-dasharray': '4 4', 'stroke-opacity': '0.45'
      }));
      svg.appendChild(RD.svgEl('line', {
        x1: padL, y1: lowY, x2: W - padR, y2: lowY,
        stroke: '#A62C2B', 'stroke-width': '1', 'stroke-dasharray': '4 4', 'stroke-opacity': '0.45'
      }));
    }

    // X axis labels (start, mid, end)
    var xIndices = series.length === 1 ? [0] : [0, Math.floor((series.length - 1) / 2), series.length - 1];
    xIndices.forEach(function (idx, pos) {
      var anchor = pos === 0 ? 'start' : (pos === xIndices.length - 1 ? 'end' : 'middle');
      var xLabel = RD.svgEl('text', {
        x: xAt(idx), y: H - 10,
        'text-anchor': anchor,
        fill: '#596760',
        'font-family': 'Geist Mono, monospace',
        'font-size': '11'
      });
      xLabel.textContent = String(series[idx].date || '');
      svg.appendChild(xLabel);
    });

    // Main polyline (pure Sovereign Pine stroke, zero gradient fill)
    if (series.length > 1) {
      var dParts = series.map(function (pt, idx) {
        return (idx === 0 ? 'M' : 'L') + xAt(idx).toFixed(2) + ' ' + yAt(Number(pt.rate)).toFixed(2);
      });
      svg.appendChild(RD.svgEl('path', {
        d: dParts.join(' '),
        fill: 'none',
        stroke: '#164E3B',
        'stroke-width': '2.25',
        'stroke-linejoin': 'round',
        'stroke-linecap': 'round'
      }));
    }

    // Terminal marker dot(s)
    if (series.length <= 12) {
      series.forEach(function (pt, idx) {
        svg.appendChild(RD.svgEl('circle', {
          cx: xAt(idx), cy: yAt(Number(pt.rate)), r: '3.5',
          fill: '#164E3B', stroke: '#FFFFFF', 'stroke-width': '1.5'
        }));
      });
    } else {
      var lastIdx = series.length - 1;
      svg.appendChild(RD.svgEl('circle', {
        cx: xAt(lastIdx), cy: yAt(Number(series[lastIdx].rate)), r: '4',
        fill: '#164E3B', stroke: '#FFFFFF', 'stroke-width': '2'
      }));
    }

    // Interactive hover crosshair & tooltip group (SVG transform only — zero inline CSS style!)
    var hoverLine = RD.svgEl('line', {
      x1: padL, y1: padT, x2: padL, y2: padT + plotH,
      stroke: '#9A6700', 'stroke-width': '1', 'stroke-dasharray': '3 3',
      visibility: 'hidden'
    });
    var hoverDot = RD.svgEl('circle', {
      cx: padL, cy: padT, r: '5',
      fill: '#9A6700', stroke: '#FFFFFF', 'stroke-width': '2',
      visibility: 'hidden'
    });
    var tipGroup = RD.svgEl('g', { visibility: 'hidden' });
    var tipRect = RD.svgEl('rect', {
      x: 0, y: 0, width: 148, height: 52, rx: 6,
      fill: '#121E19', stroke: '#121E19'
    });
    var tipDate = RD.svgEl('text', {
      x: 10, y: 18, fill: '#DEDED5',
      'font-family': 'Geist Mono, monospace', 'font-size': '10'
    });
    var tipVal = RD.svgEl('text', {
      x: 10, y: 34, fill: '#FFFFFF',
      'font-family': 'Geist Mono, monospace', 'font-size': '12', 'font-weight': '600'
    });
    var tipDelta = RD.svgEl('text', {
      x: 10, y: 46, fill: '#E5BC63',
      'font-family': 'Geist Mono, monospace', 'font-size': '10'
    });
    tipGroup.appendChild(tipRect);
    tipGroup.appendChild(tipDate);
    tipGroup.appendChild(tipVal);
    tipGroup.appendChild(tipDelta);

    svg.appendChild(hoverLine);
    svg.appendChild(hoverDot);
    svg.appendChild(tipGroup);

    var overlay = RD.svgEl('rect', {
      x: padL, y: padT, width: plotW, height: plotH,
      fill: 'transparent', cursor: 'crosshair'
    });
    var startRate = Number(series[0].rate || 0);

    function showPoint(idx) {
      var pt = series[idx];
      var cx = xAt(idx);
      var cy = yAt(Number(pt.rate));
      var pct = startRate > 0 ? ((Number(pt.rate) - startRate) / startRate) * 100 : 0;

      hoverLine.setAttribute('x1', cx.toFixed(2));
      hoverLine.setAttribute('x2', cx.toFixed(2));
      hoverLine.setAttribute('visibility', 'visible');

      hoverDot.setAttribute('cx', cx.toFixed(2));
      hoverDot.setAttribute('cy', cy.toFixed(2));
      hoverDot.setAttribute('visibility', 'visible');

      tipDate.textContent = String(pt.date || '');
      tipVal.textContent = RD.fmtRate(pt.rate) + ' ' + state.quote;
      tipDelta.textContent = 'vs start ' + RD.fmtSignedPct(pct);

      var tx = cx + 12;
      if (tx + 152 > W - padR) {
        tx = cx - 160;
      }
      var ty = Math.max(padT, Math.min(cy - 26, padT + plotH - 54));
      tipGroup.setAttribute('transform', 'translate(' + tx.toFixed(1) + ',' + ty.toFixed(1) + ')');
      tipGroup.setAttribute('visibility', 'visible');
    }

    function hideTooltip() {
      hoverLine.setAttribute('visibility', 'hidden');
      hoverDot.setAttribute('visibility', 'hidden');
      tipGroup.setAttribute('visibility', 'hidden');
    }

    function onPointer(ev) {
      var rect = svg.getBoundingClientRect();
      if (!rect.width) {
        return;
      }
      var clientX = ev.touches ? ev.touches[0].clientX : ev.clientX;
      var localX = ((clientX - rect.left) / rect.width) * W;
      var ratio = (localX - padL) / Math.max(1, plotW);
      var idx = Math.round(ratio * (series.length - 1));
      idx = Math.max(0, Math.min(series.length - 1, idx));
      showPoint(idx);
    }

    overlay.addEventListener('mousemove', onPointer);
    overlay.addEventListener('touchstart', onPointer, { passive: true });
    overlay.addEventListener('touchmove', onPointer, { passive: true });
    overlay.addEventListener('mouseleave', hideTooltip);
    svg.appendChild(overlay);

    chartMount.appendChild(svg);
  }

  function loadSeries() {
    RD.hideBanner(errBanner);
    RD.hideBanner(noteBanner);
    var reqBase = state.base;
    var reqQuote = state.quote;
    var reqDays = state.days;
    var reqSeq = ++state.seriesSeq;
    if (state.seriesAbort && typeof state.seriesAbort.abort === 'function') {
      state.seriesAbort.abort();
    }
    var controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
    state.seriesAbort = controller;

    if (pairHeading) { pairHeading.textContent = reqBase + ' / ' + reqQuote; }
    updateQuickChipHighlight();
    renderChartSkeleton();

    var url = '/api/fx/series?base=' + encodeURIComponent(reqBase) +
              '&quote=' + encodeURIComponent(reqQuote) +
              '&days=' + encodeURIComponent(String(reqDays));

    RD.apiFetch(url, controller ? { signal: controller.signal } : {})
      .then(function (res) {
        if (reqSeq !== state.seriesSeq) {
          return;
        }
        if (!res.ok || !res.data || !res.data.ok) {
          RD.clearNode(chartMount);
          RD.showError(errBanner, errText, (res.data && res.data.error) || 'Could not load historical series.');
          return;
        }
        var d = res.data;
        var st = d.stats || {};
        var badgeText = RD.cleanLabel(d.source_badge || 'Reference');
        var isOfficial = badgeText.toLowerCase().indexOf('ecb') !== -1 || badgeText.toLowerCase().indexOf('cnb') !== -1;

        if (sourceBadge) {
          sourceBadge.textContent = badgeText;
          sourceBadge.className = 'badge ' + (isOfficial ? 'badge-official' : 'badge-brass') + ' caption-4';
        }
        if (sourceLabel) {
          sourceLabel.textContent = RD.cleanLabel(d.source_label || '');
        }
        if (currentValEl) {
          currentValEl.textContent = st.current !== undefined ? RD.fmtRate(st.current) + ' ' + reqQuote : '—';
        }
        if (rangeMetaEl) {
          rangeMetaEl.textContent = (st.effective_start || '') + ' to ' + (st.effective_end || '') + ' (' + (st.points || 0) + ' pts)';
        }

        if (d.note) {
          noteText.textContent = d.note;
          noteBanner.classList.remove('hidden');
        } else if (!d.supports_full_range) {
          noteText.textContent = 'Global market composite currency selected. Chart displays verified live and cached database points rather than synthesized history.';
          noteBanner.classList.remove('hidden');
        } else if (d.stale) {
          noteText.textContent = 'Upstream feed paused briefly. Displaying last cached official snapshot.';
          noteBanner.classList.remove('hidden');
        }

        var setEl = function (id, txt, cls) {
          var node = document.getElementById(id);
          if (!node) { return; }
          node.textContent = txt;
          if (cls) { node.className = cls; }
        };
        setEl('stat-high', RD.fmtRate(st.high));
        setEl('stat-low', RD.fmtRate(st.low));
        setEl('stat-median', RD.fmtRate(st.median));
        setEl('stat-percentile', st.percentile_rank !== undefined && st.percentile_rank !== null ? Number(st.percentile_rank).toFixed(1) + '%' : '—');
        var chg = st.delta_period_pct;
        setEl('stat-change', RD.fmtSignedPct(chg), 'body-4 mono-num ' + (Number(chg) > 0 ? 'text-success' : (Number(chg) < 0 ? 'text-danger' : '')));

        renderSvgChart(d.series || [], st);
      })
      .catch(function (err) {
        if ((err && err.name === 'AbortError') || reqSeq !== state.seriesSeq) {
          return;
        }
        RD.clearNode(chartMount);
        RD.showError(errBanner, errText, 'Network error while fetching historical series.');
      });
  }

  function loadSources() {
    if (!sourcesMount) { return; }
    var reqBase = state.base;
    var reqQuote = state.quote;
    var reqSeq = ++state.sourcesSeq;
    if (state.sourcesAbort && typeof state.sourcesAbort.abort === 'function') {
      state.sourcesAbort.abort();
    }
    var controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
    state.sourcesAbort = controller;

    if (sourcesSummaryBadge) {
      sourcesSummaryBadge.textContent = 'Checking';
      sourcesSummaryBadge.className = 'badge badge-neutral caption-3 mono-num';
    }
    renderSourcesSkeleton();

    var url = '/api/fx/sources?base=' + encodeURIComponent(reqBase) + '&quote=' + encodeURIComponent(reqQuote);
    RD.apiFetch(url, controller ? { signal: controller.signal } : {})
      .then(function (res) {
        if (reqSeq !== state.sourcesSeq) {
          return;
        }
        RD.clearNode(sourcesMount);
        if (!res.ok || !res.data || !Array.isArray(res.data.sources)) {
          if (sourcesSummaryBadge) {
            sourcesSummaryBadge.textContent = 'Unavailable';
            sourcesSummaryBadge.className = 'badge badge-danger caption-3 mono-num';
          }
          sourcesMount.appendChild(
            RD.el('div', { className: 'card card-compact' },
              RD.el('p', { className: 'body-6 text-danger', text: 'Could not retrieve cross source health telemetry.' })
            )
          );
          return;
        }
        var d = res.data;
        if (sourcesSummaryBadge) {
          var healthy = d.healthy_count || 0;
          var total = d.total_sources || 5;
          sourcesSummaryBadge.textContent = healthy + ' / ' + total + ' healthy';
          sourcesSummaryBadge.className = 'badge ' + (healthy === total ? 'badge-official' : (healthy > 0 ? 'badge-brass' : 'badge-danger')) + ' caption-3 mono-num';
        }

        var tbody = RD.el('tbody');
        d.sources.forEach(function (src) {
          var ok = src.status === 'ok';
          var stClass = ok ? 'badge-official' : (src.status === 'degraded' ? 'badge-brass' : 'badge-danger');
          var stText = ok ? 'Healthy' : (src.status === 'degraded' ? 'Degraded' : 'Error');
          var bps = src.spread_bps !== null && src.spread_bps !== undefined ? Number(src.spread_bps) : null;
          var bpsText = bps !== null ? (bps > 0 ? '+' : (bps < 0 ? RD.MINUS : '')) + Math.abs(bps).toFixed(1) + ' bps' : '—';

          tbody.appendChild(
            RD.el('tr', null,
              RD.el('td', null,
                RD.el('div', { className: 'cell-stack' },
                  RD.el('span', { className: 'body-4', text: RD.cleanLabel(src.label || src.source) }),
                  RD.el('span', { className: 'caption-5 text-subtle', text: RD.cleanLabel(src.badge || '') })
                )
              ),
              RD.el('td', null,
                RD.el('span', { className: 'badge ' + stClass + ' caption-4', text: stText + (src.http_status ? ' · ' + src.http_status : '') })
              ),
              RD.el('td', { className: 'body-5 mono-num text-right', text: src.latency_ms !== null && src.latency_ms !== undefined ? src.latency_ms + ' ms' : '—' }),
              RD.el('td', { className: 'caption-4 mono-num', text: src.effective_date || '—' }),
              RD.el('td', { className: 'body-4 mono-num text-right', text: src.rate !== null && src.rate !== undefined ? RD.fmtRate(src.rate) : '—' }),
              RD.el('td', { className: 'caption-4 mono-num text-right ' + (bps !== null && Math.abs(bps) > 10 ? 'text-brass' : 'text-muted'), text: bpsText })
            )
          );
        });

        sourcesMount.appendChild(
          RD.el('table', { className: 'data-table' },
            RD.el('thead', null,
              RD.el('tr', null,
                RD.el('th', { className: 'title-4', text: 'Provider' }),
                RD.el('th', { className: 'title-4', text: 'Status' }),
                RD.el('th', { className: 'title-4 text-right', text: 'Latency' }),
                RD.el('th', { className: 'title-4', text: 'Effective date' }),
                RD.el('th', { className: 'title-4 text-right', text: 'Rate' }),
                RD.el('th', { className: 'title-4 text-right', text: 'Spread vs ref' })
              )
            ),
            tbody
          )
        );
      })
      .catch(function (err) {
        if ((err && err.name === 'AbortError') || reqSeq !== state.sourcesSeq) {
          return;
        }
        if (sourcesSummaryBadge) {
          sourcesSummaryBadge.textContent = 'Error';
          sourcesSummaryBadge.className = 'badge badge-danger caption-3 mono-num';
        }
        RD.clearNode(sourcesMount);
        sourcesMount.appendChild(
          RD.el('div', { className: 'card card-compact' },
            RD.el('p', { className: 'body-6 text-danger', text: 'Network error while checking source health.' })
          )
        );
      });
  }

  function loadAlerts() {
    if (!alertsMount) { return; }
    RD.apiFetch('/api/alerts')
      .then(function (res) {
        RD.clearNode(alertsMount);
        if (!res.ok || !res.data || !Array.isArray(res.data.alerts)) {
          alertsMount.appendChild(
            RD.el('div', { className: 'card card-compact' },
              RD.el('p', { className: 'body-6 text-danger', text: 'Could not load watchlist alerts.' })
            )
          );
          return;
        }
        var alerts = res.data.alerts;
        if (alertsCountBadge) {
          alertsCountBadge.textContent = String(alerts.length);
        }
        if (alerts.length === 0) {
          alertsMount.appendChild(
            RD.el('div', { className: 'empty-state empty-state-inner' },
              RD.icon('bell', 28, 'text-muted'),
              RD.el('div', { className: 'empty-copy' },
                RD.el('h3', { className: 'title-3', text: 'No target alerts saved' }),
                RD.el('p', { className: 'caption-2 text-muted', text: 'Add a threshold pair on the left to track live distance from your target fixing.' })
              )
            )
          );
          return;
        }

        var tbody = RD.el('tbody');
        alerts.forEach(function (a) {
          var isArmed = state.confirmDeleteAlertId === a.id;
          var delBtn = RD.el('button', {
            type: 'button',
            className: 'btn ' + (isArmed ? 'btn-danger' : 'btn-danger-outline') + ' btn-compact button-xsm',
            text: isArmed ? 'Confirm' : 'Remove',
            onClick: function () {
              if (state.confirmDeleteAlertId !== a.id) {
                state.confirmDeleteAlertId = a.id;
                loadAlerts();
                window.setTimeout(function () {
                  if (state.confirmDeleteAlertId === a.id) {
                    state.confirmDeleteAlertId = null;
                    loadAlerts();
                  }
                }, 4000);
                return;
              }
              state.confirmDeleteAlertId = null;
              RD.apiFetch('/api/alerts/' + encodeURIComponent(a.id), { method: 'DELETE', body: {} })
                .then(function (r) {
                  if (r.ok && r.data && r.data.ok) {
                    RD.toast('Alert removed.', 'success');
                    loadAlerts();
                  } else {
                    RD.toast('Could not remove alert.', 'danger');
                  }
                });
            }
          });

          tbody.appendChild(
            RD.el('tr', null,
              RD.el('td', null,
                RD.el('div', { className: 'cell-stack' },
                  RD.el('span', { className: 'body-4 mono-num', text: a.base_currency + ' / ' + a.quote_currency }),
                  a.note ? RD.el('span', { className: 'caption-5 text-subtle', text: a.note }) : null
                )
              ),
              RD.el('td', { className: 'caption-4 mono-num' },
                RD.el('div', { className: 'cell-stack' },
                  RD.el('span', { text: (a.direction === 'above' ? 'Above ' : 'Below ') + RD.fmtRate(a.target_rate) }),
                  RD.el('span', { className: 'caption-5 text-subtle', text: 'Live ' + RD.fmtRate(a.current_rate) })
                )
              ),
              RD.el('td', null,
                RD.el('span', {
                  className: 'badge ' + (a.is_triggered ? 'badge-official' : 'badge-neutral') + ' caption-5',
                  text: a.is_triggered ? 'Triggered' : 'Watching'
                })
              ),
              RD.el('td', { className: 'text-right' }, delBtn)
            )
          );
        });

        alertsMount.appendChild(
          RD.el('div', { className: 'table-scroll' },
            RD.el('table', { className: 'data-table data-table-compact' },
              RD.el('thead', null,
                RD.el('tr', null,
                  RD.el('th', { className: 'title-4', text: 'Pair' }),
                  RD.el('th', { className: 'title-4', text: 'Target' }),
                  RD.el('th', { className: 'title-4', text: 'State' }),
                  RD.el('th', { className: 'title-4 text-right', text: 'Action' })
                )
              ),
              tbody
            )
          )
        );
      })
      .catch(function () {
        RD.clearNode(alertsMount);
        alertsMount.appendChild(
          RD.el('div', { className: 'card card-compact' },
            RD.el('p', { className: 'body-6 text-danger', text: 'Network error while loading alerts.' })
          )
        );
      });
  }

  function handleSaveAlert(e) {
    e.preventDefault();
    RD.hideBanner(alertErrBanner);
    var base = (document.getElementById('alert-base') || {}).value || 'EUR';
    var quote = (document.getElementById('alert-quote') || {}).value || 'USD';
    var direction = (document.getElementById('alert-direction') || {}).value || 'above';
    var targetVal = parseFloat((document.getElementById('alert-target') || {}).value || '0');
    var note = ((document.getElementById('alert-note') || {}).value || '').trim();

    if (base === quote) {
      RD.showError(alertErrBanner, alertErrText, 'Choose two different currencies for an alert.');
      return;
    }
    if (!targetVal || isNaN(targetVal) || targetVal <= 0) {
      RD.showError(alertErrBanner, alertErrText, 'Enter a positive target exchange rate.');
      return;
    }

    if (alertSubmitBtn) { alertSubmitBtn.disabled = true; }
    RD.apiFetch('/api/alerts', {
      method: 'POST',
      body: {
        base_currency: base,
        quote_currency: quote,
        direction: direction,
        target_rate: targetVal,
        note: note
      }
    }).then(function (res) {
      if (alertSubmitBtn) { alertSubmitBtn.disabled = false; }
      if (!res.ok || !res.data || !res.data.ok) {
        RD.showError(alertErrBanner, alertErrText, (res.data && res.data.error) || 'Could not save alert.');
        return;
      }
      alertForm.reset();
      RD.toast('Watchlist alert saved.', 'success');
      loadAlerts();
    }).catch(function () {
      if (alertSubmitBtn) { alertSubmitBtn.disabled = false; }
      RD.showError(alertErrBanner, alertErrText, 'Network error while saving alert.');
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var params = new URLSearchParams(window.location.search);
    var qBase = (params.get('base') || '').toUpperCase();
    var qQuote = (params.get('quote') || '').toUpperCase();

    setSelectOption(baseSel, qBase);
    setSelectOption(quoteSel, qQuote);

    state.base = baseSel ? baseSel.value : 'EUR';
    state.quote = quoteSel ? quoteSel.value : 'USD';

    if (baseSel) {
      baseSel.addEventListener('change', function () {
        state.base = baseSel.value;
        loadSeries();
        loadSources();
      });
    }
    if (quoteSel) {
      quoteSel.addEventListener('change', function () {
        state.quote = quoteSel.value;
        loadSeries();
        loadSources();
      });
    }
    if (swapBtn) {
      swapBtn.addEventListener('click', function () {
        var tmp = state.base;
        state.base = state.quote;
        state.quote = tmp;
        if (baseSel) { baseSel.value = state.base; }
        if (quoteSel) { quoteSel.value = state.quote; }
        loadSeries();
        loadSources();
      });
    }

    document.querySelectorAll('[data-days]').forEach(function (tab) {
      tab.addEventListener('click', function () {
        state.days = parseInt(tab.getAttribute('data-days') || '90', 10);
        document.querySelectorAll('[data-days]').forEach(function (t) {
          var isSel = t === tab;
          t.classList.toggle('is-active', isSel);
          t.setAttribute('aria-selected', isSel ? 'true' : 'false');
        });
        loadSeries();
      });
    });

    document.querySelectorAll('[data-quick-base]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var b = chip.getAttribute('data-quick-base');
        var q = chip.getAttribute('data-quick-quote');
        if (!setSelectOption(baseSel, b) || !setSelectOption(quoteSel, q)) {
          return;
        }
        state.base = baseSel.value;
        state.quote = quoteSel.value;
        loadSeries();
        loadSources();
      });
    });

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        RD.apiFetch('/api/fx/refresh', {
          method: 'POST',
          body: { base: state.base, quote: state.quote }
        }).then(function (res) {
          refreshBtn.disabled = false;
          if (!res.ok || !res.data || !res.data.ok) {
            RD.toast((res.data && res.data.error) || 'Refresh encountered an upstream issue.', 'danger');
            return;
          }
          RD.toast('All live rate sources refreshed.', 'success');
          loadSeries();
          loadSources();
          loadAlerts();
        }).catch(function () {
          refreshBtn.disabled = false;
          RD.toast('Network error while refreshing feeds.', 'danger');
        });
      });
    }

    if (alertForm) {
      alertForm.addEventListener('submit', handleSaveAlert);
    }

    loadSeries();
    loadSources();
    loadAlerts();
  });
})();
