(() => {
    'use strict';

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const motion = reduceMotion ? 'auto' : 'smooth';

    let bootstrap = { page: 'overview', csrfToken: '', apiUrl: 'api/app.php', state: {} };
    const bootEl = document.getElementById('fl-bootstrap');
    if (bootEl) {
        try {
            bootstrap = JSON.parse(bootEl.textContent || '{}');
        } catch (_) {}
    }

    let appState = bootstrap.state || {};
    const page = bootstrap.page || document.body.dataset.page || 'overview';
    const csrfToken = bootstrap.csrfToken || '';
    const apiUrl = bootstrap.apiUrl || 'api/app.php';

    const escapeHtml = (val) => String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    /* Toast feedback (Law of Feedback) ----------------------------------- */
    const toastRegion = document.getElementById('toast-region');
    let toastTimer = null;

    const showToast = (message, isError = false) => {
        if (!toastRegion || !message) return;
        toastRegion.textContent = message;
        toastRegion.classList.toggle('is-error', Boolean(isError));
        toastRegion.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toastRegion.hidden = true;
        }, 3400);
    };

    /* API helpers -------------------------------------------------------- */
    const apiGet = async (action, params = {}) => {
        const qs = new URLSearchParams({ action, ...params });
        const res = await fetch(`${apiUrl}?${qs.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Request failed');
        }
        return data;
    };

    // Busy feedback: the button that triggered a request shows a spinner and
    // can't be pressed twice until the server answers.
    const markBusy = () => {
        const btn = document.activeElement?.closest?.('button, a.btn');
        if (!btn || btn.getAttribute('aria-busy') === 'true') return () => {};
        const wasDisabled = btn.disabled;
        btn.setAttribute('aria-busy', 'true');
        if (btn.tagName === 'BUTTON') btn.disabled = true;
        return () => {
            btn.removeAttribute('aria-busy');
            if (btn.tagName === 'BUTTON') btn.disabled = wasDisabled;
        };
    };

    const apiPost = async (action, payload = {}) => {
        const done = markBusy();
        try {
            return await apiPostRaw(action, payload);
        } finally {
            done();
        }
    };

    // Inline confirmation placed next to the control it affects.
    // Resolves true only when the named action button is pressed.
    const confirmInline = (anchor, { message, confirmLabel }) => new Promise((resolve) => {
        document.querySelectorAll('.inline-confirm').forEach((n) => n.remove());
        const box = document.createElement('div');
        box.className = 'inline-confirm';
        box.setAttribute('role', 'alertdialog');
        box.setAttribute('aria-live', 'assertive');
        box.innerHTML = `<p>${escapeHtml(message)}</p>
            <div class="inline-confirm-actions">
                <button type="button" class="btn btn-danger btn-sm" data-confirm>${escapeHtml(confirmLabel)}</button>
                <button type="button" class="btn btn-outline btn-sm" data-cancel>Cancel</button>
            </div>`;
        anchor.insertAdjacentElement('afterend', box);
        const finish = (ok) => {
            box.remove();
            anchor.focus();
            resolve(ok);
        };
        box.querySelector('[data-confirm]').addEventListener('click', (ev) => {
            ev.stopPropagation();
            box.remove();
            resolve(true);
        });
        box.querySelector('[data-cancel]').addEventListener('click', (ev) => {
            ev.stopPropagation();
            finish(false);
        });
        box.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape') finish(false);
        });
        box.querySelector('[data-cancel]').focus();
    });

    const apiPostRaw = async (action, payload = {}) => {
        const res = await fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-Token': csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ action, csrf_token: csrfToken, ...payload }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Action failed');
        }
        return data;
    };

    /* Account menu ------------------------------------------------------- */
    const accountTrigger = document.getElementById('account-trigger');
    const accountPopover = document.getElementById('account-popover');
    if (accountTrigger && accountPopover) {
        let lastFocus = null;
        const closeAccount = (restoreFocus = false) => {
            if (accountPopover.hidden) return;
            accountPopover.hidden = true;
            accountTrigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus && lastFocus) lastFocus.focus();
        };
        const openAccount = () => {
            lastFocus = document.activeElement;
            accountPopover.hidden = false;
            accountTrigger.setAttribute('aria-expanded', 'true');
            const first = accountPopover.querySelector('a, button');
            if (first) first.focus();
        };
        accountTrigger.addEventListener('click', () => (accountPopover.hidden ? openAccount() : closeAccount(true)));
        document.addEventListener('click', (event) => {
            if (!accountPopover.hidden && !accountPopover.contains(event.target) && !accountTrigger.contains(event.target)) {
                closeAccount();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !accountPopover.hidden) {
                event.preventDefault();
                closeAccount(true);
            }
        });
    }

    /* More sheet (mobile) ------------------------------------------------ */
    const sheet = document.getElementById('more-sheet');
    if (sheet) {
        let sheetTrigger = null;
        const closeSheet = () => { if (sheet.open) sheet.close(); };
        document.querySelectorAll('[data-open-sheet]').forEach((button) => {
            button.addEventListener('click', () => {
                sheetTrigger = button;
                if (typeof sheet.showModal === 'function') sheet.showModal();
                else sheet.setAttribute('open', '');
            });
        });
        sheet.querySelectorAll('[data-close-sheet]').forEach((b) => b.addEventListener('click', closeSheet));
        sheet.addEventListener('click', (e) => { if (e.target === sheet) closeSheet(); });
        sheet.addEventListener('close', () => { if (sheetTrigger) sheetTrigger.focus(); sheetTrigger = null; });
    }

    /* Generic modals ----------------------------------------------------- */
    document.querySelectorAll('dialog.modal-dialog').forEach((dlg) => {
        dlg.querySelectorAll('[data-close-modal]').forEach((btn) => btn.addEventListener('click', () => dlg.close()));
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    });

    /* Tabs --------------------------------------------------------------- */
    document.querySelectorAll('[role="tablist"]').forEach((tablist) => {
        const tabs = Array.from(tablist.querySelectorAll('[role="tab"]'));
        const urlTabs = tablist.hasAttribute('data-url-tabs');
        const activate = (tab) => {
            tabs.forEach((item) => {
                const selected = item === tab;
                item.setAttribute('aria-selected', selected ? 'true' : 'false');
                item.tabIndex = selected ? 0 : -1;
                const panel = document.getElementById(item.getAttribute('aria-controls'));
                if (panel) panel.hidden = !selected;
            });
            tab.focus();
            // Page-level tabs are deep-linkable: ?page=progress&tab=history
            if (urlTabs && tab.dataset.tabKey) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab.dataset.tabKey);
                window.history.replaceState(null, '', url);
            }
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', (event) => {
                let next = null;
                if (event.key === 'ArrowRight' || event.key === 'ArrowDown') next = tabs[(index + 1) % tabs.length];
                if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = tabs[(index - 1 + tabs.length) % tabs.length];
                if (event.key === 'Home') next = tabs[0];
                if (event.key === 'End') next = tabs[tabs.length - 1];
                if (next) {
                    event.preventDefault();
                    activate(next);
                }
            });
        });
    });

    /* Activity calendar (Overview) --------------------------------------- */
    const calendar = document.querySelector('.calendar');
    const dayDetail = document.getElementById('day-detail');
    if (calendar) {
        const days = Array.from(calendar.querySelectorAll('.day'));
        const describe = (day) => {
            const label = day.dataset.date || '';
            const count = Number(day.dataset.sessions || 0);
            const reps = Number(day.dataset.reps || 0);
            if (count > 0) return `${label}: ${count} session${count === 1 ? '' : 's'}, ${reps} reps`;
            return day.dataset.state === 'today' ? `${label} (today): no sessions yet.` : `${label}: no sessions recorded.`;
        };
        const setCurrent = (day) => {
            days.forEach((item) => { item.tabIndex = item === day ? 0 : -1; });
            if (dayDetail) dayDetail.textContent = describe(day);
        };
        const move = (current, offset) => {
            const next = days[days.indexOf(current) + offset];
            if (!next || next.disabled) return;
            setCurrent(next);
            next.focus();
        };
        days.forEach((day) => {
            day.addEventListener('focus', () => setCurrent(day));
            day.addEventListener('click', () => setCurrent(day));
            day.addEventListener('keydown', (event) => {
                const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
                if (offsets[event.key]) { event.preventDefault(); move(day, offsets[event.key]); }
            });
        });
    }

    /* Overview mobile deck ----------------------------------------------- */
    const deck = document.getElementById('overview-deck');
    if (deck) {
        const cards = Array.from(deck.querySelectorAll(':scope > .panel'));
        const dots = Array.from(document.querySelectorAll('[data-deck-dot]'));
        const prev = document.querySelector('[data-deck-prev]');
        const next = document.querySelector('[data-deck-next]');
        let frame = null;
        const activeIndex = () => {
            let best = 0; let dist = Infinity;
            cards.forEach((c, i) => {
                const d = Math.abs(c.offsetLeft - deck.offsetLeft - deck.scrollLeft);
                if (d < dist) { dist = d; best = i; }
            });
            return best;
        };
        const syncDots = () => {
            const idx = activeIndex();
            dots.forEach((d, i) => {
                d.classList.toggle('is-active', i === idx);
                d.setAttribute('aria-pressed', i === idx ? 'true' : 'false');
            });
        };
        const goTo = (idx) => {
            const card = cards[Math.max(0, Math.min(cards.length - 1, idx))];
            if (card) deck.scrollTo({ left: card.offsetLeft - deck.offsetLeft, behavior: motion });
        };
        prev?.addEventListener('click', () => goTo(activeIndex() - 1));
        next?.addEventListener('click', () => goTo(activeIndex() + 1));
        dots.forEach((d) => d.addEventListener('click', () => goTo(Number(d.dataset.deckDot) || 0)));
        deck.addEventListener('scroll', () => {
            if (!frame) frame = requestAnimationFrame(() => { frame = null; syncDots(); });
        });
        syncDots();
    }

    /* Participant switcher across pages ---------------------------------- */
    document.querySelectorAll('[data-participant-switch]').forEach((sel) => {
        sel.addEventListener('change', async () => {
            try {
                await apiPost('select_participant', { id: Number(sel.value) });
                window.location.reload();
            } catch (err) {
                showToast(err.message, true);
            }
        });
    });

    /* Topbar & live telemetry renderer ----------------------------------- */
    // Same paths as 'check' and 'alert' in includes/icons.php
    const STATUS_ICON_OK = '<path d="M20 6 9 17l-5-5"/>';
    const STATUS_ICON_ALERT = '<circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><path d="M12 16.5v.01"/>';
    const setStatusPill = (el, status, text) => {
        if (!el) return;
        el.classList.remove('is-ok', 'is-warn', 'is-fault', 'is-neutral');
        el.classList.add(status);
        const svg = el.querySelector('svg');
        if (svg) svg.innerHTML = (status === 'is-ok' || status === 'is-neutral') ? STATUS_ICON_OK : STATUS_ICON_ALERT;
        const span = el.querySelector('span:last-child');
        if (span) span.textContent = text;
    };

    // Grip channel is a binary touch sensor. Firmware sends fsr_pct 0/100
    // (older firmware: 0–65), so treat >= 50% as touched.
    const isTouched = (dev) => Number(dev?.live_fsr_pct || 0) >= 50;
    // Internal cause key stays "squeeze" for stored-history compatibility; show it as "touch".
    const causeLabel = (c) => (c === 'squeeze' ? 'touch' : c);
    // Keep in sync with fl_state_label() in includes/helpers.php
    const STATE_LABELS = {
        IDLE: 'Idle',
        READY: 'Get into position',
        HOLDING: 'Holding',
        CORRECTING: 'Paused, adjust form',
        RECOVERY: 'Rest',
        COMPLETE: 'Workout complete',
        STOPPED: 'Stopped',
        FAULT: 'Sensor problem',
    };
    const stateLabel = (s) => STATE_LABELS[String(s || 'IDLE').toUpperCase()] || 'Idle';
    const EVENT_LABELS = {
        state_change: 'State changed',
        rep_complete: 'Rep complete',
        episode_start: 'Paused to correct',
        episode_end: 'Resumed',
        cause_change: 'Correction changed',
        motor_settling: 'Buzz settling',
    };
    const eventLabel = (t) => EVENT_LABELS[t] || String(t).replace(/_/g, ' ');

    /* Sound cues --------------------------------------------------------- */
    // Plays a sound wherever the ring's vibration motor would buzz, with the same
    // on/off timings as MotorHaptics.PATTERNS in the firmware (sensors.py).
    // Generated with Web Audio (no files). Browsers only allow audio after a user
    // gesture, so the AudioContext is created/resumed on the first tap or key press.
    const soundCues = (() => {
        const PATTERNS = {
            start:       { hz: [660],             steps: [[1, 300]] },
            rep_done:    { hz: [880, 880],        steps: [[1, 220], [0, 120], [1, 220]] },
            complete:    { hz: [523, 659, 784],   steps: [[1, 250], [0, 120], [1, 250], [0, 120], [1, 450]] },
            squeeze:     { hz: [330],             steps: [[1, 320]] },
            compression: { hz: [392, 392],        steps: [[1, 280], [0, 140], [1, 280]] },
            tilt:        { hz: [294],             steps: [[1, 600]] },
            test_all:    { hz: [660, 660],        steps: [[1, 350], [0, 180], [1, 500]] },
            probe:       { hz: [440],             steps: [[1, 1000]] },
        };
        const KEY = 'fl-sound-cues';
        let ctx = null;
        let enabled = localStorage.getItem(KEY) !== 'off';

        const unlock = () => {
            try {
                if (!ctx) ctx = new (window.AudioContext || window.webkitAudioContext)();
                if (ctx.state === 'suspended') ctx.resume();
            } catch (_) { /* no Web Audio: stay silent */ }
        };
        ['pointerdown', 'keydown'].forEach((ev) => document.addEventListener(ev, unlock, { passive: true }));

        const play = (name) => {
            const pat = PATTERNS[name];
            if (!enabled || !pat) return;
            unlock();
            if (!ctx || ctx.state !== 'running') return;
            let t = ctx.currentTime + 0.02;
            let tone = 0;
            for (const [on, ms] of pat.steps) {
                const dur = ms / 1000;
                if (on) {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'triangle';
                    osc.frequency.value = pat.hz[Math.min(tone, pat.hz.length - 1)];
                    // short fade in/out so tones don't click
                    gain.gain.setValueAtTime(0.0001, t);
                    gain.gain.exponentialRampToValueAtTime(0.22, t + 0.015);
                    gain.gain.setValueAtTime(0.22, t + Math.max(0.02, dur - 0.03));
                    gain.gain.exponentialRampToValueAtTime(0.0001, t + dur);
                    osc.connect(gain).connect(ctx.destination);
                    osc.start(t);
                    osc.stop(t + dur + 0.02);
                    tone += 1;
                }
                t += dur;
            }
        };

        const setEnabled = (on) => {
            enabled = on;
            if (on) localStorage.removeItem(KEY); else localStorage.setItem(KEY, 'off');
            const btn = document.getElementById('wk-sound-btn');
            if (btn) {
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.title = on ? 'Sound cues on: tap to mute' : 'Sound cues off: tap to turn on';
                btn.querySelector('.wk-sound-on')?.toggleAttribute('hidden', !on);
                btn.querySelector('.wk-sound-off')?.toggleAttribute('hidden', on);
            }
        };

        // Detect the moments the firmware triggers the motor, from the polled live state.
        const ACTIVE = ['READY', 'HOLDING', 'CORRECTING', 'RECOVERY'];
        const CUE_COOLDOWN_MS = 1800;            // firmware CUE_COOLDOWN_MS
        let prev = null;
        let lastCueAt = 0;
        const pickCue = (dev) => {
            const cue = String(dev?.live_cue || '');
            if (['squeeze', 'compression', 'tilt'].includes(cue)) return cue;
            const causes = dev?.live_causes || [];
            return ['squeeze', 'compression', 'tilt'].find((c) => causes.includes(c)) || null;
        };
        const onLive = (dev) => {
            if (!dev) { prev = null; return; }
            const state = String(dev.live_state || 'IDLE').toUpperCase();
            const rep = Number(dev.live_rep || 0);
            const now = Date.now();
            if (prev) {   // never play on the first poll after page load
                if (state === 'COMPLETE' && prev.state !== 'COMPLETE') {
                    play('complete');
                } else if (ACTIVE.includes(state) && !ACTIVE.includes(prev.state)) {
                    play('start');
                } else if (state === 'RECOVERY' && prev.state !== 'RECOVERY') {
                    play('rep_done');
                } else if (ACTIVE.includes(state) && rep > prev.rep && prev.state !== 'RECOVERY') {
                    play('rep_done');   // RECOVERY was shorter than one poll
                }
                if (state === 'CORRECTING') {
                    const cue = pickCue(dev);
                    if (cue && (prev.state !== 'CORRECTING' || now - lastCueAt >= CUE_COOLDOWN_MS)) {
                        play(cue);
                        lastCueAt = now;
                    }
                }
            }
            prev = { state, rep };
        };

        return { play, onLive, setEnabled, isEnabled: () => enabled };
    })();

    const renderLiveTelemetry = () => {
        const dev = appState.primary_device;
        const freshness = dev?.freshness || { status: 'offline', label: 'Not paired' };
        const causes = dev?.live_causes || [];
        const tofOk = dev ? ((dev.live_tof_ok === undefined ? true : Number(dev.live_tof_ok) === 1) && !causes.includes('tof_missing')) : true;
        const imuOk = dev ? ((dev.live_imu_ok === undefined ? true : Number(dev.live_imu_ok) === 1) && !causes.includes('imu_missing')) : true;

        const topChip = document.getElementById('topbar-ring-chip');
        const topLbl = document.getElementById('topbar-ring-label');
        if (topChip && topLbl) {
            topChip.className = `ring-status-chip is-${freshness.status}`;
            topLbl.textContent = freshness.label;
        }

        // Overview live sensors
        const ovBadge = document.getElementById('ov-ring-status-pill');
        if (ovBadge) {
            ovBadge.className = `badge is-${freshness.status}`;
            ovBadge.textContent = freshness.status === 'online' ? 'Live' : (freshness.status === 'stale' ? 'Stale' : 'Offline');
        }
        if (dev) {
            const ovFsr = document.getElementById('ov-fsr');
            const ovTof = document.getElementById('ov-tof');
            const ovTilt = document.getElementById('ov-tilt');
            const ovState = document.getElementById('ov-live-state');
            if (ovFsr) ovFsr.textContent = isTouched(dev) ? 'On' : 'Off';
            if (ovTof) ovTof.textContent = tofOk ? `${Number(dev.live_tof_mm || 0)} mm` : '—';
            if (ovTilt) ovTilt.textContent = imuOk ? `${Number(dev.live_tilt_deg || 0).toFixed(1)}°` : '—';
            if (ovState) ovState.textContent = stateLabel(dev.live_state);
        }

        // Workout HUD
        if (page === 'workout') {
            const routineSel = document.getElementById('wk-routine');
            const selectedRoutine = (appState.routines || []).find((r) => String(r.id) === String(routineSel?.value)) || (appState.routines || [])[0];
            const syncBadge = document.getElementById('wk-sync-badge');
            const syncText = document.getElementById('wk-sync-text');
            if (syncBadge && syncText) {
                syncBadge.className = `badge is-${freshness.status}`;
                syncText.textContent = dev ? freshness.label : 'No ring paired';
            }

            if (selectedRoutine) {
                const fsrRange = document.getElementById('wk-fsr-range');
                const tofRange = document.getElementById('wk-tof-range');
                const imuRange = document.getElementById('wk-imu-range');
                if (fsrRange) fsrRange.textContent = 'Keep touching during each hold';
                if (tofRange) tofRange.textContent = `Target ${selectedRoutine.tof_min_mm}–${selectedRoutine.tof_max_mm} mm`;
                if (imuRange) imuRange.textContent = `Limit ±${selectedRoutine.tilt_max_deg}°`;
            }

            const participantId = Number(document.getElementById('wk-participant')?.value || 0);
            const routineCalibration = (appState.calibrations || []).find((cal) =>
                Number(cal.participant_id) === participantId &&
                Number(cal.routine_id) === Number(selectedRoutine?.id || 0) &&
                Number(cal.is_active) === 1
            );
            const workoutStartBtn = document.getElementById('wk-start-btn');
            const workoutGuidance = document.getElementById('wk-guidance');
            const workoutCalibrateLink = document.getElementById('wk-calibrate-link');
            if (workoutStartBtn) workoutStartBtn.disabled = !routineCalibration;
            if (workoutGuidance) {
                workoutGuidance.innerHTML = routineCalibration
                    ? `Calibration v${routineCalibration.version} is active. The hold timer only runs while touch, compression and tilt are all in range.`
                    : `<strong>Calibrate this exercise before starting.</strong> <a class="text-link" id="wk-calibrate-link" href="dashboard.php?page=calibration&routine_id=${selectedRoutine?.id || 0}">Calibrate this exercise</a>`;
            }

            const state = (dev?.live_state || 'IDLE').toUpperCase();
            const isActive = ['READY', 'HOLDING', 'CORRECTING', 'RECOVERY'].includes(state);
            const startBtn = document.getElementById('wk-start-btn');
            const stopBtn = document.getElementById('wk-stop-btn');
            if (startBtn && stopBtn) {
                startBtn.hidden = isActive;
                stopBtn.hidden = !isActive;
            }

            const statePill = document.getElementById('wk-state-pill');
            const stateLbl = document.getElementById('wk-state-label');
            if (statePill && stateLbl) {
                stateLbl.textContent = stateLabel(state);
                statePill.className = 'hud-state-pill ' + (
                    state === 'HOLDING' ? 'is-holding' :
                    state === 'CORRECTING' ? 'is-correcting' :
                    state === 'FAULT' ? 'is-fault' : 'is-idle'
                );
            }

            const holdSec = Number(dev?.live_hold_ms || 0) / 1000;
            const targetSec = Number(dev?.live_target_hold_ms || ((selectedRoutine?.hold_seconds || 5) * 1000)) / 1000;
            const timerEl = document.getElementById('wk-timer');
            const targetEl = document.getElementById('wk-target');
            const repEl = document.getElementById('wk-rep');
            if (timerEl) timerEl.innerHTML = `${holdSec.toFixed(1)}<small>s</small>`;
            if (targetEl) targetEl.textContent = `of ${targetSec.toFixed(1)} s`;
            if (repEl) {
                const curRep = Number(dev?.live_rep || 0);
                const maxRep = Number(dev?.live_target_reps || selectedRoutine?.reps || 5);
                repEl.textContent = `Rep ${curRep} of ${maxRep}`;
            }

            const gauge = document.getElementById('wk-gauge-circle');
            if (gauge) {
                const circ = 427.25;
                const pct = targetSec > 0 ? Math.max(0, Math.min(1, holdSec / targetSec)) : 0;
                gauge.setAttribute('stroke-dashoffset', (circ * (1 - pct)).toFixed(1));
            }

            const touched = isTouched(dev);
            const tofMm = Number(dev?.live_tof_mm || 0);
            const tiltDeg = Number(dev?.live_tilt_deg || 0);

            const fsrVal = document.getElementById('wk-fsr-val');
            const fsrBar = document.getElementById('wk-fsr-bar');
            const tofVal = document.getElementById('wk-tof-val');
            const tofBar = document.getElementById('wk-tof-bar');
            const imuVal = document.getElementById('wk-imu-val');
            const imuBar = document.getElementById('wk-imu-bar');
            if (fsrVal) fsrVal.textContent = touched ? 'On' : 'Off';
            if (fsrBar) fsrBar.style.width = touched ? '100%' : '0%';
            if (tofVal) tofVal.textContent = tofOk ? `${tofMm} mm` : '—';
            if (tofBar) {
                const compPct = (tofOk && tofMm > 0) ? Math.max(0, Math.min(100, ((320 - tofMm) / 180) * 100)) : 0;
                tofBar.style.width = `${compPct}%`;
            }
            if (imuVal) imuVal.textContent = imuOk ? `${tiltDeg.toFixed(1)}°` : '—';
            if (imuBar) {
                const lim = Number(selectedRoutine?.tilt_max_deg || 15);
                imuBar.style.width = imuOk ? `${Math.max(0, Math.min(100, (tiltDeg / lim) * 100))}%` : '0%';
            }

            const ellipse = document.getElementById('wk-ring-ellipse');
            if (ellipse && tofOk && tofMm > 0) {
                const rx = Math.max(28, Math.min(44, 42 - Math.max(0, 260 - tofMm) * 0.12));
                ellipse.setAttribute('rx', rx.toFixed(1));
            }

            // Explicit non-color-only sensor status labels
            const fsrSt = document.getElementById('wk-fsr-status');
            const tofSt = document.getElementById('wk-tof-status');
            const imuSt = document.getElementById('wk-imu-status');
            const genericFault = causes.includes('sensor_fault') && tofOk && imuOk;
            setStatusPill(
                fsrSt,
                genericFault ? 'is-fault' : (causes.includes('squeeze') ? 'is-warn' : (isActive ? 'is-ok' : 'is-neutral')),
                genericFault ? 'Fault' : (causes.includes('squeeze') ? 'Touch!' : (isActive ? 'OK' : 'Ready'))
            );
            setStatusPill(
                tofSt,
                (!tofOk || genericFault) ? 'is-fault' : (causes.includes('compression') ? 'is-warn' : (isActive ? 'is-ok' : 'is-neutral')),
                (!tofOk || genericFault) ? 'Fault' : (causes.includes('compression') ? 'Adjust' : (isActive ? 'OK' : 'Ready'))
            );
            setStatusPill(
                imuSt,
                (!imuOk || genericFault) ? 'is-fault' : (causes.includes('tilt') ? 'is-warn' : (isActive ? 'is-ok' : 'is-neutral')),
                (!imuOk || genericFault) ? 'Fault' : (causes.includes('tilt') ? 'Tilt!' : (isActive ? 'OK' : 'Ready'))
            );

            const guidanceEl = document.getElementById('wk-guidance');
            if (guidanceEl && dev && (isActive || (routineCalibration && ['COMPLETE', 'STOPPED', 'FAULT'].includes(state)))) {
                const msgByState = {
                    READY: 'Touch the sensor, compress the ring into range and hold steady to start the timer...',
                    HOLDING: 'In range — keep holding steady!',
                    CORRECTING: `Paused — adjust ${causes.map(causeLabel).join(', ') || 'form'} to resume.`,
                    RECOVERY: 'Rep complete! Let go of the touch sensor and recover for the next rep.',
                    COMPLETE: 'Workout complete! Session uploaded to Session history.',
                    STOPPED: 'Workout stopped. Partial session saved to Session history.',
                    FAULT: 'Sensor fault detected on ring. Check Ultrasonic / IMU wiring.',
                };
                if (msgByState[state]) {
                    guidanceEl.textContent = msgByState[state];
                }
            }
        }

        // Calibration live telemetry
        if (page === 'calibration' && dev) {
            const cFsr = document.getElementById('cal-live-fsr');
            const cTof = document.getElementById('cal-live-tof');
            const cAng = document.getElementById('cal-live-angle');
            if (cFsr) cFsr.textContent = isTouched(dev) ? 'Yes' : 'No';
            if (cTof) cTof.textContent = tofOk ? String(dev.live_tof_mm || 0) : '—';
            if (cAng) cAng.textContent = imuOk ? `${Number(dev.live_pitch_deg || 0).toFixed(1)}° / ${Number(dev.live_roll_deg || 0).toFixed(1)}°` : 'Missing (0x68)';
            const calEllipse = document.getElementById('cal-ellipse');
            if (calEllipse && tofOk && dev.live_tof_mm > 0) {
                const rx = Math.max(46, Math.min(72, 70 - Math.max(0, 270 - Number(dev.live_tof_mm)) * 0.2));
                calEllipse.setAttribute('rx', rx.toFixed(1));
            }
        }

        // Device page live telemetry
        if (page === 'device' && dev) {
            const dfBadge = document.getElementById('dev-freshness-badge');
            const dfText = document.getElementById('dev-freshness-text');
            if (dfBadge && dfText) {
                dfBadge.className = `badge is-${freshness.status}`;
                dfText.textContent = freshness.label;
            }
            const dFsr = document.getElementById('dev-fsr');
            const dTof = document.getElementById('dev-tof');
            const dImu = document.getElementById('dev-imu');
            const dRp = document.getElementById('dev-rp');
            const dSt = document.getElementById('dev-state');
            const dAck = document.getElementById('dev-ack-routine');
            const dFw = document.getElementById('dev-fw');
            if (dFsr) dFsr.textContent = isTouched(dev) ? 'Touched' : 'Not touched';
            if (dTof) dTof.textContent = tofOk ? `${Number(dev.live_tof_mm || 0)} mm` : '—';
            if (dImu) dImu.textContent = imuOk ? `${Number(dev.live_tilt_deg || 0).toFixed(1)}°` : '—';
            if (dRp) dRp.textContent = imuOk ? `Pitch ${Number(dev.live_pitch_deg || 0).toFixed(1)}°, roll ${Number(dev.live_roll_deg || 0).toFixed(1)}°` : 'Missing (check 0x68)';
            if (dSt) dSt.textContent = stateLabel(dev.live_state);
            if (dAck) dAck.textContent = dev.ack_routine_id ? `#${dev.ack_routine_id} v${dev.ack_routine_version}` : 'None yet';
            if (dFw) dFw.textContent = dev.firmware_version || '1.0.0';
        }

        if (page === 'workout') soundCues.onLive(dev);
    };

    /* Workout actions ---------------------------------------------------- */
    if (page === 'workout') {
        const startBtn = document.getElementById('wk-start-btn');
        const stopBtn = document.getElementById('wk-stop-btn');
        const routineSel = document.getElementById('wk-routine');
        const partSel = document.getElementById('wk-participant');

        routineSel?.addEventListener('change', renderLiveTelemetry);

        const soundBtn = document.getElementById('wk-sound-btn');
        if (soundBtn) {
            soundCues.setEnabled(soundCues.isEnabled());
            soundBtn.addEventListener('click', () => {
                const on = !soundCues.isEnabled();
                soundCues.setEnabled(on);
                if (on) soundCues.play('start');   // confirms sound works on this device
                showToast(on ? 'Sound cues on.' : 'Sound cues muted.');
            });
        }

        startBtn?.addEventListener('click', async () => {
            try {
                const res = await apiPost('queue_command', {
                    command_type: 'start_workout',
                    routine_id: Number(routineSel?.value || 0),
                    participant_id: Number(partSel?.value || 0),
                });
                showToast(res.message);
            } catch (err) {
                showToast(err.message, true);
            }
        });

        stopBtn?.addEventListener('click', async () => {
            try {
                const res = await apiPost('queue_command', { command_type: 'stop_workout' });
                showToast(res.message);
            } catch (err) {
                showToast(err.message, true);
            }
        });
    }

    /* Routines page ------------------------------------------------------ */
    if (page === 'routines') {
        const rtSelect = document.getElementById('rt-select');
        const moreBtn = document.getElementById('rt-more-btn');
        const moreMenu = document.getElementById('rt-more-menu');
        const modal = document.getElementById('routine-modal');
        const form = document.getElementById('routine-form');
        const errBox = document.getElementById('rf-error');

        const currentRoutine = () => (appState.routines || []).find((r) => String(r.id) === String(rtSelect?.value)) || (appState.routines || [])[0];

        const renderRoutineCard = () => {
            const r = currentRoutine();
            if (!r) return;
            document.getElementById('rt-title').textContent = r.name;
            document.getElementById('rt-desc').textContent = r.description || 'Guided stationary Pilates ring squeeze.';
            document.getElementById('rt-posture-cue').textContent = r.posture_cue || '';
            document.getElementById('rt-zone-badge').textContent = r.body_zone || 'Hands';
            document.getElementById('rt-calibration-badge').textContent = r.is_calibrated ? 'Calibrated' : 'Needs calibration';
            const calibrateBtn = document.getElementById('rt-calibrate-btn');
            if (calibrateBtn) {
                calibrateBtn.href = `dashboard.php?page=calibration&routine_id=${r.id}`;
                calibrateBtn.querySelector('span').textContent = r.is_calibrated ? 'Recalibrate' : 'Calibrate';
            }
            document.getElementById('rt-level-badge').textContent = r.level_label;
            document.getElementById('rt-version-pill').textContent = `v${r.version}`;
            document.getElementById('rt-cadence-hold').innerHTML = `Hold: <strong>${r.hold_seconds}s</strong>`;
            document.getElementById('rt-cadence-reps').textContent = `${r.reps} repetitions`;
            document.getElementById('rt-cadence-rest').innerHTML = `Recovery: <strong>${r.recovery_seconds}s</strong>`;
            const pct = Math.round((Number(r.hold_seconds) / (Number(r.hold_seconds) + Number(r.recovery_seconds))) * 100);
            document.getElementById('rt-cadence-bar').style.width = `${pct}%`;
            document.getElementById('rt-fsr-val').textContent = 'Required';
            document.getElementById('rt-tof-val').textContent = `${r.tof_min_mm}–${r.tof_max_mm} mm`;
            document.getElementById('rt-tilt-val').textContent = `±${r.tilt_max_deg}°`;
        };

        rtSelect?.addEventListener('change', renderRoutineCard);
        renderRoutineCard();

        moreBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = moreMenu.hidden;
            moreMenu.hidden = !open;
            moreBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', () => {
            if (moreMenu && !moreMenu.hidden) {
                moreMenu.hidden = true;
                moreBtn?.setAttribute('aria-expanded', 'false');
            }
        });

        const openRoutineModal = (routine = null) => {
            errBox.hidden = true;
            document.getElementById('rt-modal-title').textContent = routine ? 'Edit routine' : 'New routine';
            document.getElementById('rf-id').value = routine ? String(routine.id) : '';
            document.getElementById('rf-name').value = routine ? routine.name : '';
            document.getElementById('rf-level').value = routine ? routine.level_label : 'Beginner';
            document.getElementById('rf-desc').value = routine ? (routine.description || '') : '';
            document.getElementById('rf-reps').value = routine ? routine.reps : 5;
            document.getElementById('rf-hold').value = routine ? routine.hold_seconds : 5;
            document.getElementById('rf-rest').value = routine ? routine.recovery_seconds : 4;
            document.getElementById('rf-fsr-min').value = routine ? routine.fsr_min_pct : 25;
            document.getElementById('rf-fsr-max').value = routine ? routine.fsr_max_pct : 85;
            document.getElementById('rf-tof-min').value = routine ? routine.tof_min_mm : 165;
            document.getElementById('rf-tof-max').value = routine ? routine.tof_max_mm : 245;
            document.getElementById('rf-tilt').value = routine ? routine.tilt_max_deg : 15;
            modal.showModal();
        };

        document.getElementById('rt-new-btn')?.addEventListener('click', () => openRoutineModal(null));
        document.getElementById('rt-edit-btn')?.addEventListener('click', () => openRoutineModal(currentRoutine()));
        document.getElementById('rt-edit-inline-btn')?.addEventListener('click', () => openRoutineModal(currentRoutine()));

        form?.addEventListener('submit', async (e) => {
            e.preventDefault();
            errBox.hidden = true;
            const id = document.getElementById('rf-id').value;
            const payload = {
                id: id ? Number(id) : undefined,
                name: document.getElementById('rf-name').value.trim(),
                level_label: document.getElementById('rf-level').value,
                description: document.getElementById('rf-desc').value.trim(),
                reps: Number(document.getElementById('rf-reps').value),
                hold_seconds: Number(document.getElementById('rf-hold').value),
                recovery_seconds: Number(document.getElementById('rf-rest').value),
                fsr_min_pct: Number(document.getElementById('rf-fsr-min').value),
                fsr_max_pct: Number(document.getElementById('rf-fsr-max').value),
                tof_min_mm: Number(document.getElementById('rf-tof-min').value),
                tof_max_mm: Number(document.getElementById('rf-tof-max').value),
                tilt_max_deg: Number(document.getElementById('rf-tilt').value),
            };
            try {
                const res = await apiPost(id ? 'update_routine' : 'create_routine', payload);
                showToast(res.message);
                modal.close();
                window.location.reload();
            } catch (err) {
                errBox.textContent = err.message;
                errBox.hidden = false;
            }
        });

        document.getElementById('rt-delete-btn')?.addEventListener('click', async () => {
            const r = currentRoutine();
            if (!r) return;
            const ok = await confirmInline(document.getElementById('rt-delete-btn'), {
                message: `Delete "${r.name}"? Past sessions keep their own copy of it.`,
                confirmLabel: 'Delete routine',
            });
            if (!ok) return;
            try {
                const res = await apiPost('delete_routine', { id: Number(r.id) });
                showToast(res.message);
                window.location.reload();
            } catch (err) {
                showToast(err.message, true);
            }
        });

        const sendRoutine = async (andStart) => {
            const r = currentRoutine();
            if (!r) return;
            try {
                const res = await apiPost('queue_command', {
                    command_type: andStart ? 'start_workout' : 'apply_routine',
                    routine_id: Number(r.id),
                    participant_id: Number(appState.active_participant?.id || 0),
                });
                showToast(res.message);
                if (andStart) window.location.href = 'dashboard.php?page=workout';
            } catch (err) {
                showToast(err.message, true);
            }
        };

        document.getElementById('rt-sync-btn')?.addEventListener('click', () => sendRoutine(false));
        document.getElementById('rt-send-start-btn')?.addEventListener('click', () => sendRoutine(true));
    }

    /* Calibration 3-step wizard ------------------------------------------ */
    if (page === 'calibration') {
        const calRoutine = document.getElementById('cal-routine');
        calRoutine?.addEventListener('change', () => {
            const participantId = Number(document.getElementById('cal-participant')?.value || 0);
            const routineId = Number(calRoutine.value || 0);
            window.location.href = `dashboard.php?page=calibration&routine_id=${routineId}&participant_id=${participantId}`;
        });
        const steps = Array.from(document.querySelectorAll('[data-cal-step]'));
        const panes = [1, 2, 3].map((n) => document.getElementById(`cal-pane-${n}`));
        const goStep = (n) => {
            steps.forEach((s, i) => {
                s.classList.toggle('is-active', i + 1 === n);
                s.classList.toggle('is-done', i + 1 < n);
            });
            panes.forEach((p, i) => { if (p) p.hidden = (i + 1 !== n); });
            if (n === 3) syncCalSummary();
        };

        const syncCalSummary = () => {
            const rest = document.getElementById('cal-in-rest')?.value || '10';
            const comfort = document.getElementById('cal-in-comfort')?.value || '1600';
            const relaxed = document.getElementById('cal-in-relaxed')?.value || '280';
            const comp = document.getElementById('cal-in-compressed')?.value || '205';
            const pitch = document.getElementById('cal-in-pitch')?.value || '0.0';
            const roll = document.getElementById('cal-in-roll')?.value || '0.0';
            const fsrEl = document.getElementById('cal-sum-fsr');
            const tofEl = document.getElementById('cal-sum-tof');
            const angEl = document.getElementById('cal-sum-ang');
            if (fsrEl) fsrEl.textContent = `${rest} → ${comfort}`;
            if (tofEl) tofEl.textContent = `${relaxed} → ${comp}`;
            if (angEl) angEl.textContent = `${pitch}° / ${roll}°`;
        };

        const manualDialog = document.getElementById('cal-manual-dialog');
        document.getElementById('cal-toggle-manual')?.addEventListener('click', () => manualDialog?.showModal());
        manualDialog?.addEventListener('close', () => syncCalSummary());

        ['cal-in-rest', 'cal-in-comfort', 'cal-in-relaxed', 'cal-in-compressed', 'cal-in-pitch'].forEach((id) => {
            document.getElementById(id)?.addEventListener('input', syncCalSummary);
        });

        document.getElementById('cal-next-1')?.addEventListener('click', () => goStep(2));
        document.getElementById('cal-prev-2')?.addEventListener('click', () => goStep(1));
        document.getElementById('cal-next-2')?.addEventListener('click', () => goStep(3));
        document.getElementById('cal-prev-3')?.addEventListener('click', () => goStep(2));

        document.getElementById('cal-capture-1')?.addEventListener('click', () => {
            const dev = appState.primary_device;
            if (!dev || dev.freshness?.status !== 'online') {
                showToast('Ring is offline. Connect over Wi-Fi or adjust values manually in Step 3.', true);
                return;
            }
            document.getElementById('cal-in-rest').value = dev.live_fsr_raw;
            document.getElementById('cal-in-relaxed').value = dev.live_tof_mm;
            document.getElementById('cal-in-pitch').value = dev.live_pitch_deg;
            document.getElementById('cal-in-roll').value = dev.live_roll_deg;
            document.getElementById('cal-val-rest').textContent = dev.live_fsr_raw;
            document.getElementById('cal-val-relaxed').textContent = dev.live_tof_mm;
            document.getElementById('cal-val-ref').textContent = `${dev.live_pitch_deg}° / ${dev.live_roll_deg}°`;
            showToast('Captured relaxed baseline from ring.');
        });

        document.getElementById('cal-capture-2')?.addEventListener('click', () => {
            const dev = appState.primary_device;
            if (!dev || dev.freshness?.status !== 'online') {
                showToast('Ring is offline. Connect over Wi-Fi or adjust values manually in Step 3.', true);
                return;
            }
            if (!isTouched(dev)) {
                showToast('No touch detected. Keep your hand on the touch sensor, then capture again.', true);
                return;
            }
            document.getElementById('cal-in-comfort').value = dev.live_fsr_raw;
            document.getElementById('cal-in-compressed').value = dev.live_tof_mm;
            document.getElementById('cal-val-comfort').textContent = dev.live_fsr_raw;
            document.getElementById('cal-val-compressed').textContent = dev.live_tof_mm;
            showToast('Captured touch and compression from ring.');
        });

        document.getElementById('cal-save-btn')?.addEventListener('click', async () => {
            try {
                const res = await apiPost('save_calibration', {
                    participant_id: Number(document.getElementById('cal-participant')?.value || 0),
                    routine_id: Number(document.getElementById('cal-routine')?.value || 0),
                    device_id: appState.primary_device ? Number(appState.primary_device.id) : null,
                    mounting_version: document.getElementById('cal-in-mount').value.trim() || 'v1',
                    fsr_rest_raw: Number(document.getElementById('cal-in-rest').value),
                    fsr_comfort_raw: Number(document.getElementById('cal-in-comfort').value),
                    tof_relaxed_mm: Number(document.getElementById('cal-in-relaxed').value),
                    tof_compressed_mm: Number(document.getElementById('cal-in-compressed').value),
                    ref_pitch_deg: Number(document.getElementById('cal-in-pitch').value),
                    ref_roll_deg: Number(document.getElementById('cal-in-roll').value),
                });
                showToast(res.message);
                document.getElementById('cal-active-ver').textContent = `Active v${res.version}`;
                const routineId = Number(document.getElementById('cal-routine')?.value || 0);
                const calOpt = document.querySelector(`#cal-routine option[value="${routineId}"]`);
                if (calOpt) {
                    const baseName = calOpt.textContent.split(' (')[0].trim();
                    calOpt.textContent = `${baseName} (calibrated)`;
                }
                let practice = document.getElementById('cal-practice-link');
                if (!practice) {
                    practice = document.createElement('a');
                    practice.id = 'cal-practice-link';
                    practice.className = 'btn btn-outline btn-sm';
                    document.querySelector('.calibration-view .hud-actions')?.appendChild(practice);
                }
                practice.href = `dashboard.php?page=workout&routine_id=${routineId}`;
                practice.textContent = 'Practice this exercise';
            } catch (err) {
                showToast(err.message, true);
            }
        });
    }

    /* Session history detail loader -------------------------------------- */
    if (page === 'progress') {
        const sesList = document.getElementById('ses-list');
        const detail = document.getElementById('ses-detail');
        const showAll = document.getElementById('ses-show-all');
        const STATUS_TEXT = { completed: 'Completed', stopped: 'Stopped early', fault: 'Sensor problem', incomplete_reboot: 'Ring restarted' };
        const loadSessionDetail = async (id, open = false) => {
            if (!id) return;
            sesList?.querySelectorAll('.history-item').forEach((b) => b.setAttribute('aria-pressed', b.dataset.sessionId === String(id) ? 'true' : 'false'));
            try {
                const res = await apiGet('session_detail', { id });
                const s = res.session;
                document.getElementById('ses-detail-title').textContent = s.routine_name_snapshot || 'Set details';
                document.getElementById('ses-status-badge').textContent = STATUS_TEXT[s.status] || String(s.status || '');
                if (open) detail?.classList.add('is-open');

                const sumGrid = document.getElementById('ses-summary-grid');
                if (sumGrid) {
                    sumGrid.innerHTML = `
                        <div class="session-kpi-box"><span>Participant</span><strong>${escapeHtml(s.participant_name_snapshot)}</strong></div>
                        <div class="session-kpi-box"><span>Repetitions</span><strong class="mono-num">${Number(s.completed_reps)} / ${Number(s.planned_reps)}</strong></div>
                        <div class="session-kpi-box"><span>Time held in range</span><strong class="mono-num">${(Number(s.valid_hold_ms) / 1000).toFixed(1)}s</strong></div>
                        <div class="session-kpi-box"><span>Total time</span><strong class="mono-num">${(Number(s.elapsed_wall_ms) / 1000).toFixed(1)}s</strong></div>
                    `;
                }

                const cGrid = document.getElementById('ses-causes-grid');
                if (cGrid) {
                    const cc = s.cause_episode_counts || {};
                    cGrid.innerHTML = `
                        <div class="session-kpi-box"><span>Touch episodes</span><strong class="mono-num">${Number(cc.squeeze || 0)}</strong></div>
                        <div class="session-kpi-box"><span>Compression episodes</span><strong class="mono-num">${Number(cc.compression || 0)}</strong></div>
                        <div class="session-kpi-box"><span>Tilt episodes</span><strong class="mono-num">${Number(cc.tilt || 0)}</strong></div>
                        <div class="session-kpi-box"><span>Motor settling / faults</span><strong class="mono-num">${Number(s.motor_settling_count || 0)} / ${Number(cc.sensor_fault || 0)}</strong></div>
                    `;
                }

                const tList = document.getElementById('ses-timeline-list');
                if (tList) {
                    const events = s.events || [];
                    tList.innerHTML = events.length === 0
                        ? '<div class="timeline-row"><span>No detailed events logged for this session.</span></div>'
                        : events.map((ev) => {
                            const causes = escapeHtml((ev.causes || []).map(causeLabel).join(', ') || 'none');
                            return `<div class="timeline-row">
                                <span>+${(Number(ev.elapsed_ms) / 1000).toFixed(1)}s, rep ${Number(ev.rep_index)}: <strong>${escapeHtml(eventLabel(ev.event_type))}</strong>${causes !== 'none' ? ` (${causes})` : ''}</span>
                                <span>Touch ${Number(ev.fsr_pct) >= 50 ? 'on' : 'off'}, ${Number(ev.tof_mm)} mm, tilt ${Number(ev.tilt_deg)}°</span>
                            </div>`;
                        }).join('');
                }
            } catch (err) {
                showToast(err.message, true);
            }
        };

        sesList?.addEventListener('click', (ev) => {
            const btn = ev.target.closest('.history-item');
            if (btn) loadSessionDetail(btn.dataset.sessionId, true);
        });
        document.getElementById('ses-detail-close')?.addEventListener('click', () => detail?.classList.remove('is-open'));
        showAll?.addEventListener('change', () => {
            sesList?.querySelectorAll('li.is-interrupted').forEach((li) => { li.hidden = !showAll.checked; });
        });
        const first = sesList?.querySelector('li:not([hidden]) .history-item');
        if (first) loadSessionDetail(first.dataset.sessionId, false);

        document.getElementById('community-join-btn')?.addEventListener('click', async () => {
            try {
                await apiPost('set_community_visibility', { show: true });
                window.location.href = 'dashboard.php?page=progress&tab=community';
            } catch (err) {
                showToast(err.message, true);
            }
        });
    }

    /* Participants page -------------------------------------------------- */
    if (page === 'participants') {
        const ptSel = document.getElementById('pt-select');
        const modal = document.getElementById('participant-modal');
        const form = document.getElementById('participant-form');
        const errBox = document.getElementById('pf-error');

        document.getElementById('pt-new-btn')?.addEventListener('click', () => {
            errBox.hidden = true;
            form.reset();
            modal.showModal();
        });

        form?.addEventListener('submit', async (e) => {
            e.preventDefault();
            errBox.hidden = true;
            try {
                const res = await apiPost('create_participant', {
                    display_name: document.getElementById('pf-name').value.trim(),
                    notes: document.getElementById('pf-notes').value.trim(),
                });
                showToast(res.message);
                modal.close();
                window.location.reload();
            } catch (err) {
                errBox.textContent = err.message;
                errBox.hidden = false;
            }
        });

        document.getElementById('pt-activate-btn')?.addEventListener('click', async () => {
            try {
                const res = await apiPost('select_participant', { id: Number(ptSel.value) });
                showToast(res.message);
                window.location.reload();
            } catch (err) {
                showToast(err.message, true);
            }
        });

        document.getElementById('pt-archive-btn')?.addEventListener('click', async () => {
            const name = ptSel.options[ptSel.selectedIndex]?.textContent.trim() || 'this participant';
            const ok = await confirmInline(document.getElementById('pt-archive-btn'), {
                message: `Archive ${name}? Their past sessions stay in history.`,
                confirmLabel: 'Archive participant',
            });
            if (!ok) return;
            try {
                const res = await apiPost('archive_participant', { id: Number(ptSel.value) });
                showToast(res.message);
                window.location.reload();
            } catch (err) {
                showToast(err.message, true);
            }
        });
    }

    /* Device pairing & motor test ---------------------------------------- */
    if (page === 'device') {
        const modal = document.getElementById('device-modal');
        const form = document.getElementById('device-form');
        const errBox = document.getElementById('df-error');
        const tokenBox = document.getElementById('df-token-box');
        const snippetEl = document.getElementById('df-config-snippet');
        let pairedJustNow = false;

        document.getElementById('dev-pair-btn')?.addEventListener('click', () => {
            errBox.hidden = true;
            tokenBox.hidden = true;
            pairedJustNow = false;
            modal.showModal();
        });

        modal?.addEventListener('close', () => {
            if (pairedJustNow) window.location.reload();
        });

        form?.addEventListener('submit', async (e) => {
            e.preventDefault();
            errBox.hidden = true;
            try {
                const res = await apiPost('register_device', {
                    name: document.getElementById('df-name').value.trim(),
                    device_uid: document.getElementById('df-uid').value.trim(),
                });
                const baseDir = window.location.pathname.replace(/\/dashboard\.php$/, '');
                const isLoopback = ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname);
                const origin = (isLoopback && bootstrap.lanHost)
                    ? `${window.location.protocol}//${bootstrap.lanHost}`
                    : window.location.origin;
                const serverUrl = `${origin}${baseDir}/api/device.php`;
                const portSuffix = window.location.port ? `:${window.location.port}` : '';
                const cfg = [
                    'WIFI_SSID = "YOUR_WIFI_SSID"',
                    'WIFI_PASSWORD = "YOUR_WIFI_PASSWORD"',
                    'WIFI_BACKUP_NETWORKS = []',
                    `# If using laptop Hotspot, replace host with 10.42.0.1${portSuffix}`,
                    `SERVER_URL = "${serverUrl}"`,
                    `DEVICE_UID = "${res.device_uid}"`,
                    `DEVICE_TOKEN = "${res.plain_token}"`,
                    '',
                    '# AI-Thinker ESP32-CAM v03 pin map & low-power defaults',
                    'PIN_SDA = 14',
                    'PIN_SCL = 15',
                    'PIN_US_TRIG = 4',
                    'PIN_US_ECHO = 2',
                    'PIN_FSR = 12',
                    'PIN_MOTOR = 13',
                    'PIN_RED_LED = 33',
                    'LOW_POWER_MODE = True',
                ].join('\n');
                snippetEl.textContent = cfg;
                tokenBox.hidden = false;
                pairedJustNow = true;
                showToast(res.message);
            } catch (err) {
                errBox.textContent = err.message;
                errBox.hidden = false;
            }
        });

        document.getElementById('df-copy-btn')?.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(snippetEl.textContent || '');
                showToast('Copied config.py to clipboard.');
            } catch (_) {
                showToast('Select and copy the snippet manually.', true);
            }
        });

        document.getElementById('dev-motor-btn')?.addEventListener('click', async () => {
            try {
                soundCues.play('test_all');   // hear the pattern on this device too
                const res = await apiPost('queue_command', { command_type: 'test_motor' });
                showToast(res.message);
            } catch (err) {
                showToast(err.message, true);
            }
        });

        document.getElementById('dev-motor-probe-btn')?.addEventListener('click', async () => {
            try {
                soundCues.play('probe');   // hear the pattern on this device too
                const res = await apiPost('queue_command', { command_type: 'motor_probe' });
                showToast(res.message);
            } catch (err) {
                showToast(err.message, true);
            }
        });
    }

    /* Form guide (Routines > Form guide) --------------------------------- */
    const fgSelect = document.getElementById('fg-select');
    fgSelect?.addEventListener('change', () => {
        document.querySelectorAll('.fg-guide').forEach((g) => { g.hidden = g.dataset.guide !== fgSelect.value; });
        const url = new URL(window.location.href);
        url.searchParams.set('exercise', fgSelect.value);
        window.history.replaceState(null, '', url);
    });

    /* Settings ------------------------------------------------------------ */
    if (page === 'settings') {
        const setNames = (name) => document.querySelectorAll('[data-profile-name]').forEach((el) => { el.textContent = name; });

        // Profile: display name
        const profileForm = document.getElementById('profile-form');
        const nameInput = document.getElementById('pf-display-name');
        const nameErr = document.getElementById('pf-display-error');
        const NAME_RE = /^[\p{L}\p{N} .'\-_]{1,40}$/u;
        const checkName = () => {
            const v = nameInput.value.trim();
            const bad = v !== '' && !NAME_RE.test(v);
            nameErr.hidden = !bad;
            nameErr.textContent = bad ? "Use letters, numbers, spaces, or . ' - _ (up to 40)." : '';
            nameInput.setAttribute('aria-invalid', bad ? 'true' : 'false');
            return !bad;
        };
        nameInput?.addEventListener('input', checkName);
        profileForm?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            if (!checkName()) { nameInput.focus(); return; }
            try {
                const res = await apiPost('update_profile', { display_name: nameInput.value.trim() });
                setNames(res.name);
                showToast(res.message);
            } catch (err) {
                showToast(err.message, true);
            }
        });

        // Avatar: crop to a square and resize to 256×256 in the browser before upload
        const avatarInput = document.getElementById('avatar-input');
        const avatarRemove = document.getElementById('avatar-remove');
        const paintAvatars = (url) => {
            document.querySelectorAll('.avatar-btn, #avatar-preview, .sheet-account').forEach((host) => {
                const old = host.querySelector('.avatar');
                if (!old) return;
                let next;
                if (url) {
                    next = document.createElement('img');
                    next.src = url;
                    next.alt = '';
                } else {
                    next = document.createElement('span');
                    next.setAttribute('aria-hidden', 'true');
                    next.textContent = (document.querySelector('[data-profile-name]')?.textContent || '?').trim().charAt(0).toUpperCase();
                    next.classList.add('avatar-initial');
                }
                old.classList.forEach((c) => { if (c !== 'avatar-initial') next.classList.add(c); });
                old.replaceWith(next);
            });
        };
        const toSquareBlob = (file) => new Promise((resolve, reject) => {
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = () => {
                const side = Math.min(img.naturalWidth, img.naturalHeight);
                const canvas = document.createElement('canvas');
                canvas.width = 256;
                canvas.height = 256;
                canvas.getContext('2d').drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, 256, 256);
                URL.revokeObjectURL(url);
                canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('Could not process that image.'))), 'image/webp', 0.85);
            };
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('That file is not an image we can read.')); };
            img.src = url;
        });
        avatarInput?.addEventListener('change', async () => {
            const file = avatarInput.files?.[0];
            if (!file) return;
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { showToast('Use a JPG, PNG or WebP image.', true); return; }
            if (file.size > 15 * 1024 * 1024) { showToast('That image is too large. Try a smaller photo.', true); return; }
            const label = document.querySelector('label[for="avatar-input"]');
            label?.setAttribute('aria-busy', 'true');
            try {
                const blob = await toSquareBlob(file);
                const fd = new FormData();
                fd.append('action', 'upload_avatar');
                fd.append('csrf_token', csrfToken);
                fd.append('avatar', blob, 'avatar.webp');
                const res = await fetch(apiUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrfToken } });
                const data = await res.json();
                if (!res.ok || !data.ok) throw new Error(data.error || 'Upload failed.');
                paintAvatars(data.avatar_url);
                if (avatarRemove) avatarRemove.hidden = false;
                showToast(data.message);
            } catch (err) {
                showToast(err.message, true);
            } finally {
                label?.removeAttribute('aria-busy');
                avatarInput.value = '';
            }
        });
        avatarRemove?.addEventListener('click', async () => {
            const ok = await confirmInline(avatarRemove, { message: 'Remove your profile picture?', confirmLabel: 'Remove picture' });
            if (!ok) return;
            try {
                const res = await apiPost('delete_avatar');
                paintAvatars(null);
                avatarRemove.hidden = true;
                showToast(res.message);
            } catch (err) {
                showToast(err.message, true);
            }
        });

        // Appearance: applies instantly, then saves
        document.querySelectorAll('input[name="theme"]').forEach((radio) => {
            radio.addEventListener('change', async () => {
                const theme = radio.value;
                if (theme === 'system') delete document.documentElement.dataset.theme;
                else document.documentElement.dataset.theme = theme;
                try {
                    if (theme === 'system') localStorage.removeItem('fl-theme'); else localStorage.setItem('fl-theme', theme);
                } catch (e) { /* storage may be blocked */ }
                try {
                    const res = await apiPost('set_theme', { theme });
                    showToast(res.message);
                } catch (err) {
                    showToast(err.message, true);
                }
            });
        });

        // Body details (private)
        const bodyForm = document.getElementById('body-form');
        const hIn = document.getElementById('bd-height');
        const wIn = document.getElementById('bd-weight');
        const bodyErr = document.getElementById('bd-error');
        const bmiOut = document.getElementById('bmi-readout');
        const bmiBand = (v) => (v < 18.5 ? 'underweight' : v < 25 ? 'healthy range' : v < 30 ? 'overweight' : 'obesity range');
        const previewBmi = () => {
            const h = Number(hIn.value);
            const w = Number(wIn.value);
            if (h >= 100 && h <= 250 && w >= 25 && w <= 300) {
                const v = w / ((h / 100) ** 2);
                bmiOut.textContent = `BMI ${v.toFixed(1)}, ${bmiBand(v)}. General info, not medical advice.`;
            } else {
                bmiOut.textContent = 'Enter both to see your BMI.';
            }
        };
        hIn?.addEventListener('input', previewBmi);
        wIn?.addEventListener('input', previewBmi);
        const saveBody = async (height, weight) => {
            bodyErr.hidden = true;
            try {
                const res = await apiPost('save_body_metrics', { height_cm: height, weight_kg: weight });
                showToast(res.message);
            } catch (err) {
                bodyErr.textContent = err.message;
                bodyErr.hidden = false;
            }
        };
        bodyForm?.addEventListener('submit', (ev) => {
            ev.preventDefault();
            saveBody(hIn.value.trim(), wIn.value.trim());
        });
        document.getElementById('bd-clear')?.addEventListener('click', () => {
            hIn.value = '';
            wIn.value = '';
            previewBmi();
            saveBody('', '');
        });

        // Privacy: Community opt-in, saved on change
        const communityToggle = document.getElementById('community-toggle');
        communityToggle?.addEventListener('change', async () => {
            try {
                const res = await apiPost('set_community_visibility', { show: communityToggle.checked });
                showToast(res.message);
            } catch (err) {
                communityToggle.checked = !communityToggle.checked;
                showToast(err.message, true);
            }
        });
    }

    /* Live background polling (Doherty Threshold) ------------------------ */
    const pollIntervalMs = ['workout', 'calibration', 'device'].includes(page) ? 400 : 3000;
    let pollInFlight = false;

    setInterval(async () => {
        if (document.hidden || pollInFlight) return;
        pollInFlight = true;
        try {
            const res = await apiGet('state');
            if (res.data) {
                appState = res.data;
                renderLiveTelemetry();
            }
        } catch (_) {
            // Keep UI quiet during transient polling errors
        } finally {
            pollInFlight = false;
        }
    }, pollIntervalMs);

    renderLiveTelemetry();
})();
