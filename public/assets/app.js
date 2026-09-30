/**
 * The dashboard is server-rendered; this only covers small interactions
 * that would otherwise need a round trip, plus the entrance choreography.
 */
(function () {
  'use strict';

  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Page-to-page fades are skipped when navigating quickly; that's expected,
  // so don't let the browser report it as an unhandled error.
  function quietTransition(event) {
    var vt = event.viewTransition;
    if (!vt) return;
    [vt.ready, vt.finished, vt.updateCallbackDone].forEach(function (p) {
      if (p && p.catch) p.catch(function () {});
    });
  }
  window.addEventListener('pageswap', quietTransition);
  window.addEventListener('pagereveal', quietTransition);

  // Chips are checkboxes styled as pills. `:has()` handles the visual state in
  // CSS, but we mirror it onto the class for browsers that lack support.
  document.querySelectorAll('.chip input[type="checkbox"]').forEach(function (box) {
    box.addEventListener('change', function () {
      box.closest('.chip').classList.toggle('selected', box.checked);
    });
  });

  // Any destructive action carries data-confirm with the message to show.
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (event) {
      if (!window.confirm(el.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  // Switching the patient in a phase page's picker reloads that phase for them.
  document.querySelectorAll('[data-patient-switcher]').forEach(function (select) {
    select.addEventListener('change', function () {
      select.form.submit();
    });
  });

  // ---- Navigation drawer (narrow screens) ----------------------------------

  var toggle = document.querySelector('[data-nav-toggle]');
  var sidebar = document.getElementById('sidebar');

  function setNav(open) {
    document.body.classList.toggle('nav-open', open);
    if (toggle) {
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    }
    if (open && sidebar) {
      var current = sidebar.querySelector('.nav-button.active') || sidebar.querySelector('a, button');
      if (current) current.focus({ preventScroll: true });
    }
  }

  if (toggle) {
    toggle.addEventListener('click', function () {
      setNav(!document.body.classList.contains('nav-open'));
    });
  }

  document.querySelectorAll('[data-nav-close]').forEach(function (el) {
    el.addEventListener('click', function () { setNav(false); });
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && document.body.classList.contains('nav-open')) {
      setNav(false);
      if (toggle) toggle.focus();
    }
  });

  // Keep the active nav item in view inside a long, scrolling sidebar.
  var activeNav = document.querySelector('.sidebar .nav-button.active');
  if (activeNav && sidebar && sidebar.scrollHeight > sidebar.clientHeight) {
    var top = activeNav.offsetTop - sidebar.clientHeight / 2;
    if (top > 0) sidebar.scrollTop = top;
  }

  // ---- Topbar hairline once the page scrolls -------------------------------

  var topbar = document.querySelector('.topbar');
  if (topbar) {
    var onScroll = function () {
      topbar.classList.toggle('is-scrolled', window.scrollY > 4);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  // ---- Cursor glow on cards ------------------------------------------------

  if (finePointer && !reduceMotion) {
    document.addEventListener('pointermove', function (event) {
      var card = event.target.closest && event.target.closest('.card, .metric');
      if (!card) return;
      var rect = card.getBoundingClientRect();
      card.style.setProperty('--mx', (event.clientX - rect.left) + 'px');
      card.style.setProperty('--my', (event.clientY - rect.top) + 'px');
    }, { passive: true });
  }

  // ---- Stage donut ---------------------------------------------------------

  document.querySelectorAll('[data-donut]').forEach(function (stage) {
    var card = stage.closest('.card-body');
    var legend = card && card.querySelector('.legend');
    var rows = legend ? Array.prototype.slice.call(legend.querySelectorAll('[data-segment]')) : [];
    var hl = stage.querySelector('.donut-hl');
    var center = stage.querySelector('.donut-center');
    var valueEl = stage.querySelector('[data-donut-value]');
    var labelEl = stage.querySelector('[data-donut-label]');
    var idle = { value: valueEl.textContent, label: labelEl.textContent };
    var current = null;

    function show(row) {
      if (row === current) return;
      current = row;
      rows.forEach(function (r) { r.classList.toggle('is-active', r === row); });
      legend.classList.toggle('has-focus', !!row);
      stage.classList.toggle('is-active', !!row);

      if (row) {
        var from = parseFloat(row.dataset.from);
        var to = parseFloat(row.dataset.to);
        // Wash out everything except the hovered slice.
        hl.style.background = 'conic-gradient(rgba(255,255,255,0.72) 0 ' + from + '%, transparent ' + from + '% ' + to + '%, rgba(255,255,255,0.72) ' + to + '% 100%)';
        valueEl.textContent = row.dataset.pct + '%';
        labelEl.textContent = row.dataset.label + ' · ' + row.dataset.count;
      } else {
        valueEl.textContent = idle.value;
        labelEl.textContent = idle.label;
      }
      center.classList.remove('swap');
      void center.offsetWidth;
      center.classList.add('swap');
    }

    // Map a pointer position on the ring to the slice under it.
    function rowAt(event) {
      var rect = stage.getBoundingClientRect();
      var x = event.clientX - rect.left - rect.width / 2;
      var y = event.clientY - rect.top - rect.height / 2;
      var radius = Math.sqrt(x * x + y * y);
      if (radius < rect.width / 2 - 28 || radius > rect.width / 2) return null;
      var pct = ((Math.atan2(x, -y) * 180 / Math.PI + 360) % 360) / 3.6;
      for (var i = 0; i < rows.length; i++) {
        if (pct >= parseFloat(rows[i].dataset.from) && pct < parseFloat(rows[i].dataset.to)) return rows[i];
      }
      return null;
    }

    stage.addEventListener('pointermove', function (event) { show(rowAt(event)); });
    stage.addEventListener('pointerleave', function () { show(null); });
    stage.addEventListener('click', function (event) {
      var row = rowAt(event);
      if (row && row.href) window.location.href = row.href;
    });

    rows.forEach(function (row) {
      if (row.tagName === 'A') {
        var go = document.createElement('span');
        go.className = 'go';
        go.setAttribute('aria-hidden', 'true');
        go.textContent = '→';
        row.querySelector('.legend-key').appendChild(go);
      }
      row.addEventListener('pointerenter', function () { show(row); });
      row.addEventListener('focus', function () { show(row); });
    });
    legend.addEventListener('pointerleave', function () { show(null); });
    legend.addEventListener('focusout', function () { show(null); });
  });

  // ---- Kaplan–Meier crosshair & series toggles ------------------------------

  document.querySelectorAll('svg[data-km]').forEach(function (svg) {
    var data;
    try { data = JSON.parse(svg.getAttribute('data-km')); } catch (e) { return; }
    var ns = 'http://www.w3.org/2000/svg';
    var plotW = data.w - data.ml - data.mr;
    var plotH = data.h - data.mt - data.mb;
    var hidden = {};

    var wrap = document.createElement('div');
    wrap.className = 'km-wrap';
    svg.parentNode.insertBefore(wrap, svg);
    wrap.appendChild(svg);

    var cross = document.createElementNS(ns, 'g');
    cross.setAttribute('class', 'km-cross');
    var line = document.createElementNS(ns, 'line');
    line.setAttribute('y1', data.mt);
    line.setAttribute('y2', data.mt + plotH);
    cross.appendChild(line);
    var dots = data.series.map(function (s) {
      var c = document.createElementNS(ns, 'circle');
      c.setAttribute('r', 4.5);
      c.setAttribute('fill', s.color);
      cross.appendChild(c);
      return c;
    });
    svg.appendChild(cross);

    var tip = document.createElement('div');
    tip.className = 'km-tip';
    tip.setAttribute('aria-hidden', 'true');
    wrap.appendChild(tip);

    // Survival is a step function: the last value at or before this month.
    function survivalAt(points, month) {
      var value = null;
      for (var i = 0; i < points.length; i++) {
        if (points[i][0] <= month) value = points[i][1]; else break;
      }
      return value;
    }

    function move(event) {
      var rect = svg.getBoundingClientRect();
      var scale = rect.width / data.w;
      var vx = (event.clientX - rect.left) / scale;
      var month = Math.max(0, Math.min(data.max, ((vx - data.ml) / plotW) * data.max));
      var x = data.ml + (month / data.max) * plotW;

      line.setAttribute('x1', x);
      line.setAttribute('x2', x);

      var html = '<b>Month ' + Math.round(month) + '</b>';
      data.series.forEach(function (s, i) {
        var v = survivalAt(s.points, month);
        var dot = dots[i];
        if (v === null || hidden[i]) { dot.style.display = 'none'; return; }
        dot.style.display = '';
        dot.setAttribute('cx', x);
        dot.setAttribute('cy', data.mt + (1 - v) * plotH);
        html += '<div><span><i style="background:' + s.color + '"></i>' + s.label.replace(/</g, '&lt;') + '</span><span>' + Math.round(v * 100) + '%</span></div>';
      });
      tip.innerHTML = html;

      var px = x * scale;
      var left = px + 14;
      if (left + tip.offsetWidth > rect.width) left = px - tip.offsetWidth - 14;
      tip.style.transform = 'translate3d(' + left + 'px, ' + (data.mt * scale + 4) + 'px, 0)';
      wrap.classList.add('is-hover');
    }

    svg.addEventListener('pointermove', move);
    svg.addEventListener('pointerdown', move);
    svg.addEventListener('pointerleave', function () { wrap.classList.remove('is-hover'); });

    var card = svg.closest('.card-body');
    if (!card) return;
    card.querySelectorAll('[data-km-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var i = btn.getAttribute('data-km-toggle');
        hidden[i] = !hidden[i];
        btn.setAttribute('aria-pressed', hidden[i] ? 'false' : 'true');
        var path = svg.querySelector('.km-line[data-series="' + i + '"]');
        if (path) path.classList.toggle('is-off', !!hidden[i]);
      });
    });
  });

  // ---- Sortable tables -----------------------------------------------------
  // Tables that are paginated server-side are left alone: sorting one page of
  // many would mislead.

  function cellValue(cell) {
    var text = (cell ? cell.textContent : '').trim();
    if (text === '' || text === '—' || text === '-') return { empty: true };
    if (/^\d{4}-\d{2}-\d{2}/.test(text)) return { num: Date.parse(text.slice(0, 10)) };
    // Leading figures such as "42", "18d", "7%", "120 days", "1,204".
    var n = text.replace(/,/g, '').match(/^-?\d+(\.\d+)?(?=\s*(%|d\b|days?\b|\(|$))/);
    if (n) return { num: parseFloat(n[0]) };
    return { text: text.toLowerCase() };
  }

  document.querySelectorAll('.card table').forEach(function (table) {
    var card = table.closest('.card');
    if (card && card.querySelector('.pagination')) return;
    var body = table.tBodies[0];
    if (!body || body.rows.length < 3) return;
    var heads = table.tHead ? table.tHead.rows[0].cells : [];

    Array.prototype.forEach.call(heads, function (th, col) {
      if (th.textContent.trim() === '') return;
      th.setAttribute('data-sort', '');
      th.tabIndex = 0;
      th.title = 'Sort by ' + th.textContent.trim().toLowerCase();

      function sort() {
        var dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
        Array.prototype.forEach.call(heads, function (h) { h.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', dir);
        var sign = dir === 'ascending' ? 1 : -1;
        var rows = Array.prototype.slice.call(body.rows);
        rows.sort(function (a, b) {
          var x = cellValue(a.cells[col]);
          var y = cellValue(b.cells[col]);
          if (x.empty || y.empty) return x.empty && y.empty ? 0 : x.empty ? 1 : -1;
          if (x.num !== undefined && y.num !== undefined) return (x.num - y.num) * sign;
          return String(x.text || x.num).localeCompare(String(y.text || y.num), undefined, { numeric: true }) * sign;
        });
        body.classList.remove('is-sorting');
        rows.forEach(function (row, i) {
          row.style.setProperty('--r', String(Math.min(i, 12)));
          body.appendChild(row);
        });
        if (!reduceMotion) {
          void body.offsetWidth;
          body.classList.add('is-sorting');
        }
      }

      th.addEventListener('click', sort);
      th.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); sort(); }
      });
    });
  });

  // ---- Toasts ---------------------------------------------------------------

  var toastRegion = null;
  var live = document.createElement('div');
  live.className = 'sr-only';
  live.setAttribute('aria-live', 'assertive');
  document.body.appendChild(live);

  function announce(message) {
    live.textContent = '';
    setTimeout(function () { live.textContent = message; }, 30);
  }

  function toast(html, options) {
    options = options || {};
    if (!toastRegion) {
      toastRegion = document.createElement('div');
      toastRegion.className = 'toast-region';
      toastRegion.setAttribute('role', 'status');
      toastRegion.setAttribute('aria-live', 'polite');
      document.body.appendChild(toastRegion);
    }
    // One at a time keeps undo unambiguous.
    Array.prototype.forEach.call(toastRegion.children, function (old) { old.remove(); });

    var el = document.createElement('div');
    el.className = 'toast' + (options.error ? ' error' : '');
    el.innerHTML = '<span>' + html + '</span>';
    var timer;

    function dismiss() {
      clearTimeout(timer);
      el.classList.add('is-leaving');
      setTimeout(function () { el.remove(); }, reduceMotion ? 0 : 200);
    }

    if (options.action) {
      var button = document.createElement('button');
      button.type = 'button';
      button.textContent = options.action.label;
      button.addEventListener('click', function () { dismiss(); options.action.run(); });
      el.appendChild(button);
    }

    toastRegion.appendChild(el);
    timer = setTimeout(dismiss, options.error ? 7000 : 6000);
    el.addEventListener('pointerenter', function () { clearTimeout(timer); });
    el.addEventListener('pointerleave', function () { timer = setTimeout(dismiss, 2500); });
  }

  // ---- Patient Flow board: drag and drop ------------------------------------

  document.querySelectorAll('[data-flow-board]').forEach(function (board) {
    var endpoint = board.getAttribute('data-endpoint');
    var csrf = board.getAttribute('data-csrf');
    var lanes = Array.prototype.slice.call(board.querySelectorAll('.lane[data-lane-status]'));

    function cardsIn(lane) {
      return Array.prototype.slice.call(lane.querySelectorAll('.patient-mini'));
    }

    // "Surgery planned" lives in the Treatment due lane, so it already belongs there.
    function belongs(status, lane) {
      var laneStatus = lane.getAttribute('data-lane-status');
      return status === laneStatus || (laneStatus === 'Treatment due' && status === 'Surgery planned');
    }

    function refreshLane(lane, delta) {
      var count = lane.querySelector('.lane-count');
      if (count && delta) {
        count.textContent = String(Math.max(0, parseInt(count.textContent, 10) + delta));
        count.classList.remove('bump');
        void count.offsetWidth;
        count.classList.add('bump');
      }
      var empty = lane.querySelector('.lane-empty');
      if (empty) empty.hidden = cardsIn(lane).length > 0;
    }

    function placeIn(lane, card, before) {
      var anchor = before || lane.querySelector('.lane-more');
      lane.insertBefore(card, anchor || null);
    }

    function laneName(lane) { return lane.getAttribute('data-lane-name'); }

    function escapeText(text) {
      return String(text).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
    }

    function post(card, status) {
      var body = new URLSearchParams();
      body.set('csrf_token', csrf);
      body.set('patient_id', card.getAttribute('data-patient-id'));
      body.set('care_status', status);
      return fetch(endpoint, {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      }).then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (json) {
          if (res.ok && json.ok) return json;
          var message = json.error ||
            (res.status === 419 ? 'Your session expired. Reload the page and try again.' :
             res.status === 403 ? 'Your account is read-only, so the status was not changed.' :
             'The status could not be saved. Try again.');
          throw new Error(message);
        });
      });
    }

    /**
     * Save a move that has already been made on screen. On failure the card
     * goes back where it came from.
     */
    function commit(card, fromLane, fromNext, isUndo) {
      var toLane = card.closest('.lane');
      var previous = card.getAttribute('data-status');
      var target = isUndo ? isUndo.status : toLane.getAttribute('data-lane-status');
      var mrn = card.getAttribute('data-mrn');

      refreshLane(fromLane, -1);
      refreshLane(toLane, +1);
      card.classList.add('is-saving');

      post(card, target).then(function () {
        card.classList.remove('is-saving');
        card.setAttribute('data-status', target);
        card.classList.remove('just-landed');
        void card.offsetWidth;
        card.classList.add('just-landed');

        if (isUndo) {
          toast('Moved <strong>' + escapeText(mrn) + '</strong> back to ' + escapeText(laneName(toLane)) + '.');
          announce(mrn + ' moved back to ' + laneName(toLane) + '.');
          return;
        }

        announce(mrn + ' moved to ' + laneName(toLane) + '. Care status is now ' + target + '.');
        toast('<strong>' + escapeText(mrn) + '</strong> → ' + escapeText(target), {
          action: {
            label: 'Undo',
            run: function () {
              var back = card.closest('.lane');
              placeIn(fromLane, card, fromNext && fromNext.parentNode === fromLane ? fromNext : null);
              commit(card, back, null, { status: previous });
            }
          }
        });
      }).catch(function (error) {
        card.classList.remove('is-saving');
        placeIn(fromLane, card, fromNext && fromNext.parentNode === fromLane ? fromNext : null);
        refreshLane(toLane, -1);
        refreshLane(fromLane, +1);
        toast(escapeText(error.message), { error: true });
        announce(error.message);
      });
    }

    // -- Pointer dragging --------------------------------------------------

    var drag = null;
    var suppressClick = false;

    board.addEventListener('dragstart', function (event) { event.preventDefault(); });

    // While a card is being carried on touch, the finger moves the card, not the page.
    document.addEventListener('touchmove', function (event) {
      if (drag) event.preventDefault();
    }, { passive: false });

    board.addEventListener('click', function (event) {
      if (suppressClick) {
        event.preventDefault();
        event.stopPropagation();
        suppressClick = false;
      }
    }, true);

    board.addEventListener('pointerdown', function (event) {
      var card = event.target.closest('.patient-mini');
      if (!card || event.button !== 0 || drag || grabbed) return;

      var pending = {
        card: card,
        pointerId: event.pointerId,
        startX: event.clientX,
        startY: event.clientY,
        touch: event.pointerType !== 'mouse',
        timer: null
      };

      // Touch needs a short press-and-hold, so a swipe still scrolls the page.
      if (pending.touch) {
        pending.timer = setTimeout(function () {
          if (pending) startDrag(pending, pending.startX, pending.startY);
        }, 260);
      }

      function onMove(e) {
        if (e.pointerId !== pending.pointerId) return;
        var dx = e.clientX - pending.startX;
        var dy = e.clientY - pending.startY;
        if (drag) return;
        if (pending.touch) {
          if (Math.abs(dx) > 8 || Math.abs(dy) > 8) cleanup();
        } else if (Math.abs(dx) + Math.abs(dy) > 5) {
          startDrag(pending, e.clientX, e.clientY);
        }
      }

      function cleanup() {
        clearTimeout(pending.timer);
        window.removeEventListener('pointermove', onMove);
        window.removeEventListener('pointerup', cleanup);
        window.removeEventListener('pointercancel', cleanup);
      }

      window.addEventListener('pointermove', onMove);
      window.addEventListener('pointerup', cleanup);
      window.addEventListener('pointercancel', cleanup);
      pending.cleanup = cleanup;
    });

    function startDrag(pending, x, y) {
      pending.cleanup();
      var card = pending.card;
      var rect = card.getBoundingClientRect();

      var ghost = card.cloneNode(true);
      ghost.classList.add('flow-ghost');
      ghost.removeAttribute('href');
      ghost.setAttribute('aria-hidden', 'true');
      ghost.style.width = rect.width + 'px';
      document.body.appendChild(ghost);

      drag = {
        card: card,
        ghost: ghost,
        pointerId: pending.pointerId,
        offsetX: x - rect.left,
        offsetY: y - rect.top,
        fromLane: card.closest('.lane'),
        fromNext: card.nextElementSibling,
        x: x,
        y: y,
        overLane: null,
        raf: null
      };

      card.classList.add('is-placeholder');
      document.body.classList.add('flow-dragging');
      if (navigator.vibrate && pending.touch) navigator.vibrate(8);

      positionGhost(1.04, -1.5);
      requestAnimationFrame(function () { ghost.classList.add('is-lifted'); });

      window.addEventListener('pointermove', onDragMove, { passive: false });
      window.addEventListener('pointerup', onDrop);
      window.addEventListener('pointercancel', onCancel);
      window.addEventListener('keydown', onDragKey, true);
      loop();
    }

    function positionGhost(scale, rotate) {
      drag.ghost.style.transform = 'translate3d(' + (drag.x - drag.offsetX) + 'px,' + (drag.y - drag.offsetY) + 'px,0) rotate(' + rotate + 'deg) scale(' + scale + ')';
    }

    function onDragMove(event) {
      if (!drag || event.pointerId !== drag.pointerId) return;
      event.preventDefault();
      drag.x = event.clientX;
      drag.y = event.clientY;
      positionGhost(1.04, -1.5);

      var under = document.elementFromPoint(drag.x, drag.y);
      var lane = under && under.closest ? under.closest('.lane') : null;
      if (lane && !board.contains(lane)) lane = null;

      if (lane !== drag.overLane) {
        if (drag.overLane) drag.overLane.classList.remove('is-over');
        if (lane) lane.classList.add('is-over');
        drag.overLane = lane;
      }
      if (!lane) return;

      // Slot the placeholder where the pointer is within the lane.
      var before = null;
      var cards = cardsIn(lane).filter(function (c) { return c !== drag.card; });
      for (var i = 0; i < cards.length; i++) {
        var r = cards[i].getBoundingClientRect();
        if (drag.y < r.top + r.height / 2) { before = cards[i]; break; }
      }
      if (drag.card.parentNode !== lane || drag.card.nextElementSibling !== (before || lane.querySelector('.lane-more'))) {
        placeIn(lane, drag.card, before);
        lanes.forEach(function (l) {
          var empty = l.querySelector('.lane-empty');
          if (empty) empty.hidden = cardsIn(l).length > 0;
        });
      }
    }

    // Scroll the board sideways, and the page vertically, near the edges.
    function loop() {
      if (!drag) return;
      var rect = board.getBoundingClientRect();
      var edge = 48;
      if (drag.x < rect.left + edge) board.scrollLeft -= 10;
      else if (drag.x > rect.right - edge) board.scrollLeft += 10;
      if (drag.y < 70) window.scrollBy(0, -10);
      else if (drag.y > window.innerHeight - 50) window.scrollBy(0, 10);
      drag.raf = requestAnimationFrame(loop);
    }

    function endDrag() {
      cancelAnimationFrame(drag.raf);
      window.removeEventListener('pointermove', onDragMove);
      window.removeEventListener('pointerup', onDrop);
      window.removeEventListener('pointercancel', onCancel);
      window.removeEventListener('keydown', onDragKey, true);
      document.body.classList.remove('flow-dragging');
      if (drag.overLane) drag.overLane.classList.remove('is-over');
      suppressClick = true;
      setTimeout(function () { suppressClick = false; }, 0);
    }

    // Glide the ghost into the card's final slot, then swap it back in.
    function settle(state, done) {
      var target = state.card.getBoundingClientRect();
      var ghost = state.ghost;
      ghost.classList.add('is-settling');
      ghost.style.transform = 'translate3d(' + target.left + 'px,' + target.top + 'px,0) rotate(0deg) scale(1)';
      var finished = false;
      function finish() {
        if (finished) return;
        finished = true;
        ghost.remove();
        state.card.classList.remove('is-placeholder');
        done();
      }
      ghost.addEventListener('transitionend', finish);
      setTimeout(finish, reduceMotion ? 0 : 320);
    }

    function onDrop(event) {
      if (!drag || event.pointerId !== drag.pointerId) return;
      var state = drag;
      endDrag();
      drag = null;

      var toLane = state.card.closest('.lane');
      settle(state, function () {
        if (toLane !== state.fromLane && !belongs(state.card.getAttribute('data-status'), toLane)) {
          commit(state.card, state.fromLane, state.fromNext);
        } else if (toLane !== state.fromLane) {
          refreshLane(state.fromLane, -1);
          refreshLane(toLane, +1);
        }
      });
    }

    function onCancel() {
      if (!drag) return;
      var state = drag;
      endDrag();
      drag = null;
      placeIn(state.fromLane, state.card, state.fromNext && state.fromNext.parentNode === state.fromLane ? state.fromNext : null);
      lanes.forEach(function (l) { refreshLane(l, 0); });
      settle(state, function () {});
    }

    function onDragKey(event) {
      if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); onCancel(); }
    }

    // -- Keyboard moving ---------------------------------------------------

    var grabbed = null;

    board.addEventListener('keydown', function (event) {
      var card = event.target.closest('.patient-mini');
      if (!card) return;

      if (!grabbed) {
        if (event.key === ' ') {
          event.preventDefault();
          grabbed = { card: card, fromLane: card.closest('.lane'), fromNext: card.nextElementSibling };
          card.classList.add('is-grabbed');
          announce('Picked up ' + card.getAttribute('data-mrn') + ' in ' + laneName(grabbed.fromLane) + '. Use left and right arrows to choose a column, Space to drop, Escape to cancel.');
        }
        return;
      }

      if (card !== grabbed.card) return;
      var lane = card.closest('.lane');
      var index = lanes.indexOf(lane);

      if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
        event.preventDefault();
        var next = lanes[index + (event.key === 'ArrowRight' ? 1 : -1)];
        if (!next) return;
        placeIn(next, card, cardsIn(next).filter(function (c) { return c !== card; })[0] || null);
        lanes.forEach(function (l) { refreshLane(l, 0); });
        card.focus({ preventScroll: true });
        card.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        announce(laneName(next) + '.');
      } else if (event.key === ' ' || event.key === 'Enter') {
        event.preventDefault();
        var state = grabbed;
        grabbed = null;
        card.classList.remove('is-grabbed');
        var toLane = card.closest('.lane');
        if (toLane !== state.fromLane && !belongs(card.getAttribute('data-status'), toLane)) {
          commit(card, state.fromLane, state.fromNext);
        } else {
          if (toLane !== state.fromLane) { refreshLane(state.fromLane, -1); refreshLane(toLane, +1); }
          announce('Dropped in ' + laneName(toLane) + '. No change.');
        }
      } else if (event.key === 'Escape' || event.key === 'Tab') {
        if (event.key === 'Escape') event.preventDefault();
        placeIn(grabbed.fromLane, card, grabbed.fromNext && grabbed.fromNext.parentNode === grabbed.fromLane ? grabbed.fromNext : null);
        lanes.forEach(function (l) { refreshLane(l, 0); });
        card.classList.remove('is-grabbed');
        grabbed = null;
        card.focus({ preventScroll: true });
        announce('Move cancelled.');
      }
    });
  });

  // ---- Saved forms: view first, pen to edit one card -------------------------

  var CONTROLS = 'input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea';
  var PEN_ICON = '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M13.6 3.6a2 2 0 0 1 2.8 2.8l-8.9 8.9-3.6.8.8-3.6 8.9-8.9z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M12.2 5l2.8 2.8" stroke="currentColor" stroke-width="1.6"/></svg>';

  function formatDate(value) {
    var parts = value.split('-');
    if (parts.length !== 3) return value;
    var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return parseInt(parts[2], 10) + ' ' + months[parseInt(parts[1], 10) - 1] + ' ' + parts[0];
  }

  function describe(control) {
    if (control.tagName === 'SELECT') {
      var option = control.options[control.selectedIndex];
      return option && control.value !== '' ? option.text.trim() : '';
    }
    if (control.type === 'checkbox' || control.type === 'radio') return control.checked ? 'Yes' : 'No';
    if (control.type === 'date' && control.value) return formatDate(control.value);
    return control.value.trim();
  }

  function resetControl(control) {
    if (control.tagName === 'SELECT') {
      Array.prototype.forEach.call(control.options, function (o) { o.selected = o.defaultSelected; });
    } else if (control.type === 'checkbox' || control.type === 'radio') {
      control.checked = control.defaultChecked;
      var chip = control.closest('.chip');
      if (chip) chip.classList.toggle('selected', control.checked);
    } else {
      control.value = control.defaultValue;
    }
  }

  function isDirty(control) {
    if (control.tagName === 'SELECT') {
      return Array.prototype.some.call(control.options, function (o) { return o.selected !== o.defaultSelected; });
    }
    if (control.type === 'checkbox' || control.type === 'radio') return control.checked !== control.defaultChecked;
    return control.value !== control.defaultValue;
  }

  var anyDirty = function () { return false; };

  document.querySelectorAll('form[data-lockable]').forEach(function (form) {
    var canEdit = form.hasAttribute('data-can-edit');
    var units = form.matches('.card') ? [form] : Array.prototype.filter.call(
      form.querySelectorAll('.card'),
      function (card) { return card.querySelector(CONTROLS); }
    );
    if (!units.length) return;

    form.classList.add('is-lockable');
    var submitting = false;

    units.forEach(function (unit) {
      var displays = [];
      unit.classList.add('lock-unit', 'is-locked');

      // One text rendering per control (or per chip group).
      unit.querySelectorAll('.chips').forEach(function (chips) {
        var view = document.createElement('div');
        view.className = 'lock-value lock-chips';
        chips.parentNode.insertBefore(view, chips.nextSibling);
        displays.push(function () {
          var picked = Array.prototype.filter.call(chips.querySelectorAll('input'), function (i) { return i.checked; })
            .map(function (i) { return i.closest('.chip').textContent.trim(); });
          view.innerHTML = picked.length
            ? picked.map(function (t) { return '<span>' + t.replace(/</g, '&lt;') + '</span>'; }).join('')
            : '—';
          view.classList.toggle('is-empty', !picked.length);
        });
      });

      unit.querySelectorAll(CONTROLS).forEach(function (control) {
        if (control.closest('.chips')) return;
        var view = document.createElement('div');
        view.className = 'lock-value' + (control.tagName === 'TEXTAREA' ? ' is-long' : '');
        control.parentNode.insertBefore(view, control.nextSibling);
        displays.push(function () {
          var text = describe(control);
          view.textContent = text || '—';
          view.classList.toggle('is-empty', !text);
        });
      });

      function refresh() { displays.forEach(function (fn) { fn(); }); }
      refresh();

      if (!canEdit) return;

      var heading = unit.querySelector('h3');
      var name = heading ? heading.textContent.trim() : 'this section';

      var pen = document.createElement('button');
      pen.type = 'button';
      pen.className = 'lock-pen';
      pen.innerHTML = PEN_ICON;
      pen.setAttribute('aria-label', 'Edit ' + name);
      pen.title = 'Edit ' + name;
      unit.classList.add('has-pen');
      unit.appendChild(pen);

      var bar = document.createElement('div');
      bar.className = 'lock-actions';
      bar.innerHTML = '<button type="submit" class="button primary">Save changes</button>' +
                      '<button type="button" class="button ghost" data-lock-cancel>Cancel</button>';
      unit.appendChild(bar);

      function lock() {
        unit.classList.remove('is-editing');
        unit.classList.add('is-locked');
        form.classList.toggle('has-editing', !!form.querySelector('.lock-unit.is-editing'));
        refresh();
      }

      pen.addEventListener('click', function () {
        unit.classList.remove('is-locked');
        unit.classList.add('is-editing');
        form.classList.add('has-editing');
        var first = unit.querySelector(CONTROLS + ':not([disabled])');
        if (first) first.focus({ preventScroll: true });
      });

      bar.querySelector('[data-lock-cancel]').addEventListener('click', function () {
        unit.querySelectorAll(CONTROLS).forEach(resetControl);
        lock();
        pen.focus({ preventScroll: true });
      });

      unit.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && unit.classList.contains('is-editing')) {
          event.preventDefault();
          bar.querySelector('[data-lock-cancel]').click();
        }
      });
    });

    form.addEventListener('submit', function () { submitting = true; });

    var previous = anyDirty;
    anyDirty = function () {
      if (previous()) return true;
      if (submitting) return false;
      return Array.prototype.some.call(form.querySelectorAll('.lock-unit.is-editing'), function (unit) {
        return Array.prototype.some.call(unit.querySelectorAll(CONTROLS), isDirty);
      });
    };
  });

  window.addEventListener('beforeunload', function (event) {
    if (anyDirty()) {
      event.preventDefault();
      event.returnValue = '';
    }
  });

  // ---- Quick jump palette (⌘K / Ctrl+K / "/") -------------------------------

  var searchForm = document.querySelector('.searchbox');
  var navLinks = Array.prototype.map.call(document.querySelectorAll('.sidebar .nav-button'), function (a) {
    var group = a.closest('.nav-group');
    var title = group ? group.querySelector('.nav-title') : null;
    var icon = a.querySelector('.nav-icon');
    return {
      label: a.textContent.trim().replace(/^\d{2}\s*/, ''),
      href: a.getAttribute('href'),
      group: title ? title.textContent.trim() : '',
      icon: icon && icon.textContent.trim() ? icon.textContent.trim() : '•'
    };
  });

  var palette = null;

  function escapeHtml(text) {
    return text.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }

  function highlight(label, query) {
    if (!query) return escapeHtml(label);
    var i = label.toLowerCase().indexOf(query.toLowerCase());
    if (i < 0) return escapeHtml(label);
    return escapeHtml(label.slice(0, i)) + '<mark>' + escapeHtml(label.slice(i, i + query.length)) + '</mark>' + escapeHtml(label.slice(i + query.length));
  }

  function openPalette() {
    if (palette || !navLinks.length) return;
    var opener = document.activeElement;

    var scrim = document.createElement('div');
    scrim.className = 'palette-scrim';
    scrim.innerHTML =
      '<div class="palette" role="dialog" aria-modal="true" aria-label="Quick jump">' +
        '<div class="palette-input">' +
          '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="9" cy="9" r="5.5" stroke="currentColor" stroke-width="1.6"/><path d="M13.5 13.5L17 17" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>' +
          '<input type="text" placeholder="Jump to a page or search patients…" aria-label="Jump to a page or search patients" role="combobox" aria-expanded="true" aria-controls="palette-list" autocomplete="off" spellcheck="false">' +
        '</div>' +
        '<ul class="palette-list" id="palette-list" role="listbox"></ul>' +
        '<div class="palette-foot"><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>↵</kbd> open</span><span><kbd>esc</kbd> close</span></div>' +
      '</div>';
    document.body.appendChild(scrim);

    var input = scrim.querySelector('input');
    var list = scrim.querySelector('.palette-list');
    var items = [];
    var active = 0;

    function render() {
      var q = input.value.trim();
      var matches = navLinks.filter(function (link) {
        return !q || (link.label + ' ' + link.group).toLowerCase().indexOf(q.toLowerCase()) !== -1;
      });
      items = [];
      var html = '';
      if (q && searchForm) {
        items.push({ search: q });
        html += '<li class="palette-group">Patients</li>' +
          '<li class="palette-item" role="option" data-i="0"><span class="ico">⌕</span><span>Search patients for “' + escapeHtml(q) + '”</span><span class="hint">MRN, name, site…</span></li>';
      }
      var lastGroup = null;
      matches.forEach(function (link) {
        if (link.group !== lastGroup) {
          html += '<li class="palette-group">' + escapeHtml(link.group) + '</li>';
          lastGroup = link.group;
        }
        html += '<li class="palette-item" role="option" data-i="' + items.length + '"><span class="ico">' + escapeHtml(link.icon) + '</span><span>' + highlight(link.label, q) + '</span></li>';
        items.push(link);
      });
      if (!items.length) html = '<li class="palette-empty">No pages match. Press Enter to search patients instead.</li>';
      list.innerHTML = html;
      active = 0;
      paint();
    }

    function paint() {
      list.querySelectorAll('.palette-item').forEach(function (el) {
        var on = Number(el.dataset.i) === active;
        el.classList.toggle('is-active', on);
        el.setAttribute('aria-selected', on ? 'true' : 'false');
        if (on) el.scrollIntoView({ block: 'nearest' });
      });
    }

    function choose(item) {
      if (!item) return;
      if (item.search !== undefined) {
        searchForm.querySelector('input[name="q"]').value = item.search;
        searchForm.submit();
      } else {
        window.location.href = item.href;
      }
    }

    function close() {
      if (!palette) return;
      palette = null;
      document.removeEventListener('keydown', onKey, true);
      scrim.classList.add('is-closing');
      setTimeout(function () { scrim.remove(); }, reduceMotion ? 0 : 140);
      if (opener && opener.focus) opener.focus();
    }

    function onKey(event) {
      if (event.key === 'Escape') { event.preventDefault(); close(); }
      else if (event.key === 'ArrowDown') { event.preventDefault(); active = Math.min(items.length - 1, active + 1); paint(); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); active = Math.max(0, active - 1); paint(); }
      else if (event.key === 'Enter') {
        event.preventDefault();
        if (items.length) choose(items[active]);
        else if (input.value.trim()) choose({ search: input.value.trim() });
      } else if (event.key === 'Tab') { event.preventDefault(); input.focus(); }
    }

    input.addEventListener('input', render);
    list.addEventListener('pointermove', function (event) {
      var el = event.target.closest('.palette-item');
      if (el && Number(el.dataset.i) !== active) { active = Number(el.dataset.i); paint(); }
    });
    list.addEventListener('click', function (event) {
      var el = event.target.closest('.palette-item');
      if (el) choose(items[Number(el.dataset.i)]);
    });
    scrim.addEventListener('pointerdown', function (event) { if (event.target === scrim) close(); });
    document.addEventListener('keydown', onKey, true);

    palette = scrim;
    render();
    input.focus();
  }

  document.querySelectorAll('[data-palette-open]').forEach(function (btn) {
    btn.addEventListener('click', openPalette);
  });

  document.addEventListener('keydown', function (event) {
    var typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName) || document.activeElement.isContentEditable;
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault();
      openPalette();
    } else if (event.key === '/' && !typing) {
      event.preventDefault();
      openPalette();
    }
  });

  // ---- Count-up for headline figures ---------------------------------------

  var easeOutExpo = function (t) { return t === 1 ? 1 : 1 - Math.pow(2, -10 * t); };

  function countUp(el) {
    if (el.dataset.counted) return;
    el.dataset.counted = '1';

    // Only animate simple "prefix 123 suffix" figures, e.g. 42, 18d, 7%, 3.5.
    var text = el.textContent.trim();
    var match = text.match(/^([^\d-]*)(\d+(?:\.\d+)?)([^\d]*)$/);
    if (!match || reduceMotion) return;

    var prefix = match[1];
    var target = parseFloat(match[2]);
    var suffix = match[3];
    var decimals = (match[2].split('.')[1] || '').length;
    var duration = 1100;
    var start = null;

    el.setAttribute('aria-label', text);

    function frame(now) {
      if (start === null) start = now;
      var t = Math.min(1, (now - start) / duration);
      el.textContent = prefix + (target * easeOutExpo(t)).toFixed(decimals) + suffix;
      if (t < 1) {
        requestAnimationFrame(frame);
      } else {
        el.textContent = text;
        el.removeAttribute('aria-label');
      }
    }

    el.textContent = prefix + (0).toFixed(decimals) + suffix;
    requestAnimationFrame(frame);
  }

  // ---- Entrance choreography -----------------------------------------------
  // Blocks rise in as they scroll into view, staggered within each batch.

  var section = document.querySelector('.section');
  if (!section) return;

  var targets = [];
  var seen = new Set();

  function collect(list) {
    list.forEach(function (el) {
      if (seen.has(el) || el.offsetParent === null) return;
      seen.add(el);
      targets.push(el);
    });
  }

  // Grids and stacks reveal their children one by one; other blocks reveal whole.
  Array.prototype.forEach.call(section.children, function (child) {
    if (child.matches('.grid, .stack, .split')) {
      collect(Array.prototype.slice.call(child.children));
    } else if (child.getAttribute('style') && /height:\s*\d+px/.test(child.getAttribute('style')) && !child.children.length) {
      // Spacer divs stay put.
    } else {
      collect([child]);
    }
  });
  collect(Array.prototype.slice.call(section.querySelectorAll('.tl-item')));

  function reveal(el, index) {
    el.style.setProperty('--i', String(Math.min(index, 8)));
    el.classList.add('in');
    el.querySelectorAll('.metric-value, .tl-metric strong').forEach(function (value) {
      setTimeout(function () { countUp(value); }, 120 + Math.min(index, 8) * 55);
    });
  }

  if (reduceMotion || !('IntersectionObserver' in window)) {
    section.querySelectorAll('.metric-value, .tl-metric strong').forEach(countUp);
    return;
  }

  targets.forEach(function (el) { el.classList.add('reveal'); });

  var observer = new IntersectionObserver(function (entries) {
    var batch = 0;
    entries.forEach(function (entry) {
      if (!entry.isIntersecting) return;
      reveal(entry.target, batch++);
      observer.unobserve(entry.target);
    });
  }, { rootMargin: '0px 0px -24px 0px', threshold: 0 });

  targets.forEach(function (el) { observer.observe(el); });

  // Never leave content hidden for print.
  window.addEventListener('beforeprint', function () {
    targets.forEach(function (el) { el.classList.add('in'); });
  });
})();
