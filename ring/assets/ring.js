/*
 * FormLoop ring dashboard: polls api/live.php, then updates the gauge, chart, stats and tables.
 * No libraries; the site's Content-Security-Policy only allows scripts from this server.
 */
(function () {
    'use strict';

    var root = document.getElementById('ring-dashboard');
    if (!root) {
        return;
    }

    var POLL_MS = 500;
    var SVG_NS = 'http://www.w3.org/2000/svg';

    var state = {
        lastId: 0,
        readings: [],          // {id, ms, f, p, r}
        target: 60,
        tiltLimit: 15,
        chartSeconds: 30,
        clockOffset: 0,        // server time minus browser time
        connected: false,
        hoverMs: null,
        failures: 0
    };

    var el = function (id) { return document.getElementById(id); };

    /* ---------- helpers ---------- */

    function tiltOf(reading) {
        return Math.max(Math.abs(reading.p), Math.abs(reading.r));
    }

    function serverNow() {
        return Date.now() + state.clockOffset;
    }

    function parseServerDate(text) {
        // "2026-11-26 17:40:12.345" in the server's local time (XAMPP runs on this laptop).
        return new Date(text.replace(' ', 'T'));
    }

    function formatTime(text) {
        return parseServerDate(text).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
    }

    function formatDateTime(text) {
        var date = parseServerDate(text);
        var today = new Date();
        var sameDay = date.toDateString() === today.toDateString();
        var time = date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        return sameDay ? 'Today ' + time : date.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ', ' + time;
    }

    function percent(part, whole) {
        return whole > 0 ? Math.round((part / whole) * 100) + '%' : '–';
    }

    function ago(seconds) {
        if (seconds < 60) { return Math.round(seconds) + ' s ago'; }
        if (seconds < 3600) { return Math.round(seconds / 60) + ' min ago'; }
        if (seconds < 86400) { return Math.round(seconds / 3600) + ' h ago'; }
        return Math.round(seconds / 86400) + ' days ago';
    }

    function cell(row, text, className) {
        var td = document.createElement('td');
        td.textContent = text;
        if (className) { td.className = className; }
        row.appendChild(td);
        return td;
    }

    function badge(td, good, goodText, badText) {
        var span = document.createElement('span');
        span.className = 'badge ' + (good ? 'badge-good' : 'badge-warn');
        var icon = document.createElement('span');
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = good ? '✓ ' : '! ';
        span.appendChild(icon);
        span.appendChild(document.createTextNode(good ? goodText : badText));
        td.appendChild(span);
    }

    function svg(name, attrs, parent) {
        var node = document.createElementNS(SVG_NS, name);
        Object.keys(attrs).forEach(function (key) { node.setAttribute(key, attrs[key]); });
        if (parent) { parent.appendChild(node); }
        return node;
    }

    /* ---------- connection ---------- */

    function renderConnection(data) {
        var box = el('connection');
        var text;
        if (data.connected) {
            text = 'Ring connected';
        } else if (data.seconds_since_seen === null) {
            text = 'Waiting for the ring. Turn it on and check its Wi-Fi settings.';
        } else {
            text = 'Ring offline, last seen ' + ago(data.seconds_since_seen);
        }
        box.classList.toggle('is-online', !!data.connected);
        el('connection-text').textContent = text;
    }

    /* ---------- gauge ---------- */

    function renderGauge() {
        var latest = state.readings[state.readings.length - 1];
        var live = latest && state.connected;
        var force = live ? latest.f : 0;
        var tilt = live ? tiltOf(latest) : 0;
        var roll = live ? latest.r : 0;

        el('gauge-fill').setAttribute('stroke-dasharray', force + ' ' + (100 - force));
        el('gauge-fill').classList.toggle('at-target', force >= state.target);
        el('gauge-target').setAttribute('transform', 'rotate(' + (state.target * 3.6) + ' 130 130)');
        // The drawn ring leans with the real one so tilt is visible at a glance.
        el('gauge-tilt').setAttribute('transform', 'rotate(' + Math.max(-45, Math.min(45, roll)) + ' 130 130)');
        el('gauge-value').textContent = force + '%';
        el('gauge-caption-text').textContent = 'Squeeze ' + force + '%, target ' + state.target + '%';

        var level = tilt <= state.tiltLimit;
        var readout = el('tilt-readout');
        readout.classList.toggle('is-warn', !level);
        el('tilt-icon').textContent = level ? '✓' : '!';
        el('tilt-text').textContent = 'Tilt ' + Math.round(tilt) + '°, ' + (level ? 'level' : 'straighten the ring');
    }

    /* ---------- session stats + tables ---------- */

    function renderSession(data) {
        var current = data.sessions[0];
        var active = current && current.active;
        el('stat-reps').textContent = active ? current.reps : 0;
        el('stat-target').textContent = active ? current.on_target : 0;
        el('stat-form').textContent = active ? percent(current.good_form, current.reps) : '–';
        el('stat-peak').textContent = active ? current.peak + '%' : '–';
        el('session-note').textContent = active
            ? 'Started ' + formatTime(current.started_at) + '. Rest 2 minutes to end the session.'
            : (current ? 'Last session ended ' + formatDateTime(current.last_rep_at) + '. Squeeze to start a new one.'
                : 'A session starts with your first squeeze and ends after 2 minutes of rest.');

        el('target-label').textContent = data.target;
        el('tilt-limit-label').textContent = data.tilt_limit;
    }

    function renderReps(reps) {
        var body = el('reps-body');
        body.textContent = '';
        if (reps.length === 0) {
            var empty = document.createElement('tr');
            cell(empty, 'Squeeze the ring to log your first rep.', 'empty-cell').colSpan = 5;
            body.appendChild(empty);
            return;
        }
        reps.forEach(function (rep) {
            var row = document.createElement('tr');
            cell(row, formatTime(rep.at));
            cell(row, rep.peak + '%', 'numeric');
            cell(row, (rep.duration_ms / 1000).toFixed(1) + ' s', 'numeric');
            cell(row, rep.tilt + '°', 'numeric');
            var result = cell(row, '');
            badge(result, rep.on_target, 'On target', 'Below target');
            if (!rep.good_form) {
                result.appendChild(document.createTextNode(' '));
                badge(result, false, '', 'Tilted');
            }
            body.appendChild(row);
        });
    }

    function renderSessions(sessions) {
        var body = el('sessions-body');
        body.textContent = '';
        if (sessions.length === 0) {
            var empty = document.createElement('tr');
            cell(empty, 'No sessions yet.', 'empty-cell').colSpan = 4;
            body.appendChild(empty);
            return;
        }
        sessions.forEach(function (session) {
            var row = document.createElement('tr');
            cell(row, formatDateTime(session.started_at) + (session.active ? ' (now)' : ''));
            cell(row, session.reps, 'numeric');
            cell(row, percent(session.on_target, session.reps), 'numeric');
            cell(row, percent(session.good_form, session.reps), 'numeric');
            body.appendChild(row);
        });
    }

    /* ---------- chart ---------- */

    var chart = el('force-chart');
    var tooltip = el('chart-tooltip');
    var layout = null;

    function renderChart() {
        var width = chart.clientWidth || 600;
        var height = 220;
        var m = { top: 14, right: 14, bottom: 28, left: 42 };
        var innerW = width - m.left - m.right;
        var innerH = height - m.top - m.bottom;
        var end = serverNow();
        var start = end - state.chartSeconds * 1000;
        var x = function (ms) { return m.left + ((ms - start) / (end - start)) * innerW; };
        var y = function (f) { return m.top + innerH - (f / 100) * innerH; };
        layout = { start: start, end: end, x: x, y: y, m: m, innerW: innerW, innerH: innerH };

        chart.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
        chart.setAttribute('height', height);
        chart.textContent = '';

        [0, 25, 50, 75, 100].forEach(function (tick) {
            svg('line', { x1: m.left, x2: width - m.right, y1: y(tick), y2: y(tick), class: 'chart-grid' }, chart);
            svg('text', { x: m.left - 8, y: y(tick) + 4, 'text-anchor': 'end', class: 'chart-axis' }, chart).textContent = tick + '%';
        });
        [30, 20, 10, 0].forEach(function (secondsAgo) {
            var label = secondsAgo === 0 ? 'now' : secondsAgo + ' s ago';
            var anchor = secondsAgo === 0 ? 'end' : (secondsAgo === 30 ? 'start' : 'middle');
            svg('text', { x: x(end - secondsAgo * 1000), y: height - 8, 'text-anchor': anchor, class: 'chart-axis' }, chart).textContent = label;
        });

        // Target reference line with a direct label.
        svg('line', { x1: m.left, x2: width - m.right, y1: y(state.target), y2: y(state.target), class: 'chart-target' }, chart);
        // Label on the left: new readings arrive on the right, so it stays clear of the live line.
        svg('text', { x: m.left + 6, y: y(state.target) - 6, 'text-anchor': 'start', class: 'chart-target-label' }, chart).textContent = 'Target ' + state.target + '%';

        // Break the line wherever the ring went quiet for more than a second.
        var visible = state.readings.filter(function (r) { return r.ms >= start; });
        var d = '';
        var previous = null;
        visible.forEach(function (r) {
            d += (previous === null || r.ms - previous > 1000 ? 'M' : 'L') + x(r.ms).toFixed(1) + ' ' + y(r.f).toFixed(1) + ' ';
            previous = r.ms;
        });
        if (d) {
            svg('path', { d: d, class: 'chart-line' }, chart);
        } else {
            svg('text', { x: m.left + innerW / 2, y: m.top + innerH / 2, 'text-anchor': 'middle', class: 'chart-empty' }, chart)
                .textContent = 'No readings in the last 30 seconds';
        }

        renderHover(visible);
    }

    function nearestReading(list, ms) {
        var best = null;
        list.forEach(function (r) {
            if (best === null || Math.abs(r.ms - ms) < Math.abs(best.ms - ms)) { best = r; }
        });
        return best && Math.abs(best.ms - ms) < 1500 ? best : null;
    }

    function renderHover(visible) {
        if (state.hoverMs === null || !layout) {
            tooltip.hidden = true;
            return;
        }
        var point = nearestReading(visible, state.hoverMs);
        if (!point) {
            tooltip.hidden = true;
            return;
        }
        var px = layout.x(point.ms);
        var py = layout.y(point.f);
        svg('line', { x1: px, x2: px, y1: layout.m.top, y2: layout.m.top + layout.innerH, class: 'chart-crosshair' }, chart);
        svg('circle', { cx: px, cy: py, r: 5, class: 'chart-point' }, chart);

        var secondsAgo = Math.max(0, (layout.end - point.ms) / 1000);
        tooltip.textContent = '';
        var strong = document.createElement('strong');
        strong.textContent = point.f + '% squeeze';
        tooltip.appendChild(strong);
        tooltip.appendChild(document.createElement('br'));
        tooltip.appendChild(document.createTextNode('Tilt ' + Math.round(tiltOf(point)) + '°, ' + secondsAgo.toFixed(1) + ' s ago'));
        tooltip.hidden = false;
        var left = Math.min(px + 12, chart.clientWidth - tooltip.offsetWidth - 4);
        tooltip.style.left = Math.max(4, left) + 'px';
        tooltip.style.top = Math.max(0, py - tooltip.offsetHeight - 10) + 'px';
    }

    chart.addEventListener('pointermove', function (event) {
        if (!layout) { return; }
        var rect = chart.getBoundingClientRect();
        var px = event.clientX - rect.left;
        var ratio = (px - layout.m.left) / layout.innerW;
        state.hoverMs = ratio < 0 || ratio > 1 ? null : layout.start + ratio * (layout.end - layout.start);
        renderChart();
    });
    chart.addEventListener('pointerleave', function () {
        state.hoverMs = null;
        renderChart();
    });
    window.addEventListener('resize', renderChart);

    /* ---------- polling ---------- */

    function apply(data) {
        state.clockOffset = data.server_ms - Date.now();
        state.target = data.target;
        state.tiltLimit = data.tilt_limit;
        state.chartSeconds = data.chart_seconds;
        state.connected = data.connected;

        data.readings.forEach(function (r) {
            state.readings.push(r);
            state.lastId = Math.max(state.lastId, r.id);
        });
        var cutoff = data.server_ms - state.chartSeconds * 1000 - 2000;
        state.readings = state.readings.filter(function (r) { return r.ms >= cutoff; });

        renderConnection(data);
        renderGauge();
        renderSession(data);
        renderReps(data.latest_reps);
        renderSessions(data.sessions);
        renderChart();
    }

    function poll() {
        fetch(root.dataset.liveUrl + '?after=' + state.lastId, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) {
                if (response.status === 401) {
                    window.location.href = '../auth-system/login.php';
                    throw new Error('logged out');
                }
                return response.json();
            })
            .then(function (data) {
                state.failures = 0;
                if (!data.error) { apply(data); }
            })
            .catch(function () {
                state.failures += 1;
                if (state.failures >= 3) {
                    el('connection').classList.remove('is-online');
                    el('connection-text').textContent = 'Can’t reach the website. Check that Apache and MySQL are running.';
                }
            })
            .then(function () {
                // Poll slower while the tab is hidden.
                window.setTimeout(poll, document.hidden ? 5000 : POLL_MS);
            });
    }

    /* ---------- buzz ---------- */

    el('buzz-button').addEventListener('click', function () {
        var button = this;
        var status = el('buzz-status');
        button.disabled = true;
        status.textContent = 'Sending…';
        fetch(root.dataset.buzzUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': root.dataset.csrf }
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data.ok) { throw new Error(data.error || 'failed'); }
                status.textContent = state.connected
                    ? 'Buzz sent. The ring vibrates within a second.'
                    : 'Buzz sent, but the ring is offline. It is dropped if the ring doesn’t reconnect within 10 seconds.';
            })
            .catch(function (error) {
                status.textContent = error.message && error.message !== 'failed' ? error.message : 'The buzz could not be sent. Try again.';
            })
            .then(function () {
                window.setTimeout(function () { button.disabled = false; }, 1000);
            });
    });

    renderChart();
    poll();
}());
