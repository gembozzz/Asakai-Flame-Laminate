const FX_CONFIG = {
    storageKey: 'dashboard-production-fx-mode',
    soundStorageKey: 'dashboard-production-fx-sound',
    durations: {
        ping: 600,
        rowEnter: 300,
        rowHighlight: 2000,
        countUp: 600,
        chip: 1200,
        valueFlash: 600,
        slide: 350,
        stagger: 70,
        progress: 600,
        badgePop: 300,
        warningPulse: 1600,
        livePulse: 2000,
        pollingPulse: 3000,
        targetBanner: 6000,
        confetti: 2500,
    },
    easing: {
        countUp: 'cubic-bezier(0.22, 1, 0.36, 1)',
        slide: 'cubic-bezier(0.2, 0.8, 0.2, 1)',
    },
    thresholds: {
        staleScanMinutes: 5,
        achievementAmber: 80,
        achievementGreen: 100,
        scanBatchMs: 900,
        scanSoundThrottle: 400,
        warningSoundThrottle: 300000,
        demoScanMin: 4000,
        demoScanMax: 8000,
    },
};

const VALID_MODES = ['full', 'lite', 'off'];

export default class DashboardFx {
    constructor(root, settings = {}) {
        this.root = root;
        this.config = FX_CONFIG;
        this.settings = settings;
        this.frames = new Map();
        this.timers = new Set();
        this.secondaryLoop = null;
        this.confettiFrame = null;
        this.frameSamples = [];
        this.sound = {
            enabled: false,
            waiting: false,
            volume: Number(settings.soundVolume ?? 0.25),
            type: 'all',
            context: null,
            lastScanAt: 0,
            lastWarningAt: 0,
        };
        this.urlMode = new URLSearchParams(window.location.search).get('fx');
        if (!VALID_MODES.includes(this.urlMode)) this.urlMode = null;
        this.savedMode = this.readStorage(FX_CONFIG.storageKey);
        if (!VALID_MODES.includes(this.savedMode)) this.savedMode = null;
        this.forcedMode = Boolean(this.urlMode || this.savedMode);
        this.preference = this.urlMode || this.savedMode || 'full';
        this.reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)') || null;
        this.mode = this.reducedMotion?.matches && !this.forcedMode ? 'off' : this.preference;

        this.applyMode();
        this.bindModeControl();
        this.bindSoundControls();
        this.bindVisibility();
        this.bindReducedMotion();
        this.setupSkeleton();
    }

    readStorage(key) {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    }

    writeStorage(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            return;
        }
    }

    bindModeControl() {
        const button = document.getElementById('dashboardFxToggle');
        button?.addEventListener('click', () => {
            const next = VALID_MODES[(VALID_MODES.indexOf(this.mode) + 1) % VALID_MODES.length];
            this.forcedMode = true;
            this.preference = next;
            this.writeStorage(FX_CONFIG.storageKey, next);
            this.setMode(next);
            this.showModeNotice();
        });
    }

    bindReducedMotion() {
        if (!this.reducedMotion) return;
        const onChange = event => {
            if (this.forcedMode) return;
            this.setMode(event.matches ? 'off' : this.preference);
        };
        if (this.reducedMotion.addEventListener) this.reducedMotion.addEventListener('change', onChange);
        else this.reducedMotion.addListener(onChange);
    }

    applyMode() {
        this.root.dataset.fxMode = this.mode;
        this.root.dataset.fxUserForced = String(this.forcedMode);
        const button = document.getElementById('dashboardFxToggle');
        const labels = { full: 'Penuh', lite: 'Ringan', off: 'Mati' };
        if (button) {
            const nextMode = VALID_MODES[(VALID_MODES.indexOf(this.mode) + 1) % VALID_MODES.length];
            const label = 'Efek visual: ' + labels[this.mode] + '. Klik untuk ' + labels[nextMode] + '.';
            button.setAttribute('aria-label', label);
            button.title = label;
        }
        if (this.mode === 'off') {
            this.clearSecondaryLoop();
            this.cancelTransientEffects();
        }
    }

    showModeNotice() {
        const messages = {
            full: 'Semua efek visual berbasis kejadian data aktif.',
            lite: 'Hanya count-up angka, sorot scan baru, dan titik koneksi yang aktif.',
            off: 'Semua animasi visual dimatikan.',
        };
        const labels = { full: 'Penuh', lite: 'Ringan', off: 'Mati' };
        this.root.dispatchEvent(new CustomEvent('dashboardcontrolnotice', {
            detail: { message: 'Efek ' + labels[this.mode] + '. ' + messages[this.mode] },
        }));
    }

    setMode(mode) {
        if (!VALID_MODES.includes(mode)) return;
        const previousMode = this.mode;
        this.mode = mode;
        if (previousMode === 'full' && mode === 'lite') this.cancelTransientEffects();
        if (mode !== 'full') this.clearSecondaryLoop();
        this.applyMode();
        this.root.dispatchEvent(new CustomEvent('dashboardfxchange', {
            detail: { mode: this.mode },
        }));
    }

    isFull() {
        return this.mode === 'full' && !document.hidden;
    }

    canCountUp() {
        return this.mode !== 'off' && !document.hidden;
    }

    setupSkeleton() {
        if (this.settings.skeleton && this.mode === 'full') {
            this.root.classList.add('dashboard-fx-skeleton');
        }
    }

    finishSkeleton() {
        this.root.classList.remove('dashboard-fx-skeleton');
    }

    bindVisibility() {
        document.addEventListener('visibilitychange', () => {
            this.root.classList.toggle('fx-paused', document.hidden);
            if (document.hidden) {
                this.cancelTransientEffects();
                this.clearSecondaryLoop();
                this.finishConfetti();
            }
            this.root.dispatchEvent(new CustomEvent('dashboardfxvisibility', {
                detail: { hidden: document.hidden },
            }));
        });
    }

    schedule(callback, delay) {
        if (document.hidden || this.mode === 'off') return null;
        const timer = window.setTimeout(() => {
            this.timers.delete(timer);
            if (!document.hidden && this.mode !== 'off') callback();
        }, delay);
        this.timers.add(timer);
        return timer;
    }

    cancelTransientEffects() {
        this.timers.forEach(timer => window.clearTimeout(timer));
        this.timers.clear();
        this.frames.forEach(({ frame, element, to, format }) => {
            cancelAnimationFrame(frame);
            element.textContent = format(to);
        });
        this.frames.clear();
        this.root.querySelectorAll(
            '.dashboard-fx-delta, .dashboard-fx-direction, .fx-scan-enter, .fx-scan-highlight, ' +
            '.fx-updated-flash, .fx-value-up, .fx-value-down, .fx-complete, .fx-badge-pop, ' +
            '.fx-late-badge, .fx-apex-ping, .fx-hour-check-pop, .fx-target-card, .fx-ping, .fx-offline-change',
        ).forEach(element => {
            element.classList.remove(
                'fx-scan-enter',
                'fx-scan-highlight',
                'fx-updated-flash',
                'fx-value-up',
                'fx-value-down',
                'fx-complete',
                'fx-badge-pop',
                'fx-late-badge',
                'fx-apex-ping',
                'fx-hour-check-pop',
                'fx-target-card',
                'fx-ping',
                'fx-offline-change',
            );
            if (element.matches('.dashboard-fx-delta, .dashboard-fx-direction')) element.remove();
        });
        const targetBanner = document.getElementById('productionTargetBanner');
        if (targetBanner) {
            targetBanner.hidden = true;
            targetBanner.classList.remove('fx-banner-enter', 'fx-banner-exit');
        }
        this.root.querySelectorAll('.fx-one-shot').forEach(element => {
            element.classList.remove('fx-one-shot');
        });
    }

    countUp(element, from, to, format) {
        const start = Number(from) || 0;
        const end = Number(to) || 0;
        const existing = this.frames.get(element);
        if (existing) cancelAnimationFrame(existing.frame);
        if (!this.canCountUp() || start === end) {
            element.textContent = format(end);
            return;
        }

        const startedAt = performance.now();
        const frameState = { frame: 0, element, to: end, format };
        const step = now => {
            if (document.hidden || this.mode === 'off') {
                element.textContent = format(end);
                this.frames.delete(element);
                return;
            }
            const elapsed = Math.min(1, (now - startedAt) / FX_CONFIG.durations.countUp);
            const eased = 1 - Math.pow(1 - elapsed, 3);
            element.textContent = format(start + (end - start) * eased);
            if (elapsed < 1) {
                frameState.frame = requestAnimationFrame(step);
                if (this.frameSamples[this.frameSamples.length - 1] !== now) {
                    this.frameSamples.push(now);
                    if (this.frameSamples.length > 120) this.frameSamples.shift();
                }
            } else {
                element.textContent = format(end);
                this.frames.delete(element);
            }
        };
        frameState.frame = requestAnimationFrame(step);
        this.frames.set(element, frameState);
    }

    addEffect(element, className, duration, allowedInLite = false) {
        if (!element || document.hidden || (this.mode !== 'full' && !(allowedInLite && this.mode === 'lite'))) {
            return;
        }
        element.classList.remove(className);
        void element.offsetWidth;
        element.classList.add(className, 'fx-one-shot');
        this.schedule(() => element.classList.remove(className, 'fx-one-shot'), duration);
    }

    pingConnection() {
        this.addEffect(document.getElementById('productionConnection'), 'fx-ping', FX_CONFIG.durations.ping, true);
    }

    highlightLatestRow(row) {
        this.addEffect(row, 'fx-scan-enter', FX_CONFIG.durations.rowEnter);
        if (row && this.mode !== 'off') {
            this.schedule(() => {
                row.classList.add('fx-scan-highlight', 'fx-one-shot');
                this.schedule(() => row.classList.remove('fx-scan-highlight', 'fx-one-shot'), FX_CONFIG.durations.rowHighlight);
            }, 100);
        }
    }

    flashValue(element, direction = 'up') {
        this.addEffect(element, direction === 'up' ? 'fx-value-up' : 'fx-value-down', FX_CONFIG.durations.valueFlash);
    }

    showDeltaChip(element, value) {
        if (!element || !this.isFull()) return;
        const chip = document.createElement('span');
        chip.className = 'dashboard-fx-delta fx-one-shot';
        chip.textContent = value;
        element.appendChild(chip);
        this.schedule(() => chip.remove(), FX_CONFIG.durations.chip);
    }

    showDirection(element, direction) {
        if (!element || !this.isFull()) return;
        const arrow = document.createElement('span');
        arrow.className = 'dashboard-fx-direction fx-one-shot ' +
            (direction > 0 ? 'is-positive' : 'is-negative');
        arrow.textContent = direction > 0 ? '↑' : '↓';
        arrow.setAttribute('aria-hidden', 'true');
        element.appendChild(arrow);
        this.schedule(() => arrow.remove(), FX_CONFIG.durations.badgePop);
    }

    setSecondaryLoop(element, className) {
        if (this.secondaryLoop?.element === element && this.secondaryLoop?.className === className) return;
        this.clearSecondaryLoop();
        if (!element || !className || !this.isFull()) return;
        element.classList.add(className);
        this.secondaryLoop = { element, className };
    }

    clearSecondaryLoop(element = null) {
        if (!this.secondaryLoop) return;
        if (element && this.secondaryLoop.element !== element) return;
        this.secondaryLoop.element.classList.remove(this.secondaryLoop.className);
        this.secondaryLoop = null;
    }

    getAverageFrameMs() {
        if (this.frameSamples.length < 2) return null;
        const intervals = this.frameSamples.slice(1).map((sample, index) => sample - this.frameSamples[index]);
        return intervals.reduce((sum, frame) => sum + frame, 0) / intervals.length;
    }

    resetFrameSamples() {
        this.frameSamples = [];
    }

    finishConfetti() {
        if (this.confettiFrame !== null) cancelAnimationFrame(this.confettiFrame);
        this.confettiFrame = null;
        document.getElementById('dashboardFxConfetti')?.remove();
    }

    celebrate() {
        const banner = document.getElementById('productionTargetBanner');
        if (this.isFull() && banner) {
            banner.hidden = false;
            this.addEffect(banner, 'fx-banner-enter', FX_CONFIG.durations.targetBanner);
            this.schedule(() => {
                banner.classList.add('fx-banner-exit', 'fx-one-shot');
                this.schedule(() => {
                    banner.hidden = true;
                    banner.classList.remove('fx-banner-enter', 'fx-banner-exit', 'fx-one-shot');
                }, 300);
            }, FX_CONFIG.durations.targetBanner);
        }
        if (this.settings.confetti && this.isFull()) this.triggerConfetti();
    }

    triggerConfetti() {
        this.finishConfetti();
        const canvas = document.createElement('canvas');
        canvas.id = 'dashboardFxConfetti';
        canvas.className = 'dashboard-fx-confetti';
        canvas.width = window.innerWidth * (window.devicePixelRatio || 1);
        canvas.height = window.innerHeight * (window.devicePixelRatio || 1);
        const context = canvas.getContext('2d');
        if (!context) return;
        context.scale(window.devicePixelRatio || 1, window.devicePixelRatio || 1);
        document.body.appendChild(canvas);
        const particles = Array.from({ length: 36 }, () => ({
            x: Math.random() * window.innerWidth,
            y: -Math.random() * 100,
            speed: 1.5 + Math.random() * 2,
            rotation: Math.random() * Math.PI,
            color: '#12b76a',
        }));
        const startedAt = performance.now();
        const draw = now => {
            if (document.hidden || now - startedAt > FX_CONFIG.durations.confetti) {
                this.finishConfetti();
                return;
            }
            context.clearRect(0, 0, window.innerWidth, window.innerHeight);
            const opacity = Math.max(0, 1 - (now - startedAt) / FX_CONFIG.durations.confetti);
            particles.forEach(particle => {
                particle.y += particle.speed;
                particle.rotation += 0.025;
                context.save();
                context.globalAlpha = opacity;
                context.fillStyle = particle.color;
                context.translate(particle.x, particle.y);
                context.rotate(particle.rotation);
                context.fillRect(-3, -5, 6, 10);
                context.restore();
            });
            this.confettiFrame = requestAnimationFrame(draw);
        };
        this.confettiFrame = requestAnimationFrame(draw);
    }

    bindSoundControls() {
        const button = document.getElementById('dashboardSoundButton');
        const popover = document.getElementById('dashboardSoundPopover');
        const enabled = document.getElementById('dashboardSoundEnabled');
        const volume = document.getElementById('dashboardSoundVolume');
        const type = document.getElementById('dashboardSoundType');
        if (!button || !popover || !enabled || !volume || !type) return;

        let saved = null;
        try {
            saved = JSON.parse(window.localStorage.getItem(FX_CONFIG.soundStorageKey) || 'null');
        } catch {
            saved = null;
        }
        this.sound.enabled = typeof saved?.enabled === 'boolean'
            ? saved.enabled
            : Boolean(this.settings.soundDefault);
        this.sound.volume = Number.isFinite(Number(saved?.volume))
            ? Number(saved.volume)
            : Number(this.settings.soundVolume ?? 0.25);
        this.sound.type = saved?.type === 'warnings' ? 'warnings' : 'all';
        this.sound.waiting = this.sound.enabled;
        enabled.checked = this.sound.enabled;
        volume.value = String(this.sound.volume);
        type.value = this.sound.type;
        this.updateSoundButton();

        button.addEventListener('click', event => {
            event.stopPropagation();
            popover.hidden = !popover.hidden;
            button.setAttribute('aria-expanded', String(!popover.hidden));
        });
        enabled.addEventListener('change', () => {
            this.sound.enabled = enabled.checked;
            this.sound.waiting = this.sound.enabled;
            this.saveSoundSettings();
            this.updateSoundButton();
            if (this.sound.enabled) this.unlockSound();
        });
        volume.addEventListener('input', () => {
            this.sound.volume = Number(volume.value);
            document.getElementById('dashboardSoundVolumeValue').textContent =
                Math.round(this.sound.volume * 100) + '%';
            this.saveSoundSettings();
        });
        document.getElementById('dashboardSoundVolumeValue').textContent =
            Math.round(this.sound.volume * 100) + '%';
        type.addEventListener('change', () => {
            this.sound.type = type.value;
            this.saveSoundSettings();
        });
        document.getElementById('dashboardSoundTest')?.addEventListener('click', () => {
            this.unlockSound().then(() => this.playToneSequence([{ frequency: 660, duration: 0.11 }]));
        });
        document.addEventListener('click', event => {
            if (!popover.hidden && !popover.contains(event.target) && event.target !== button) {
                popover.hidden = true;
                button.setAttribute('aria-expanded', 'false');
            }
        });

        if (this.sound.waiting) {
            const unlock = () => {
                this.unlockSound();
                window.removeEventListener('pointerdown', unlock);
                window.removeEventListener('keydown', unlock);
            };
            window.addEventListener('pointerdown', unlock, { once: true });
            window.addEventListener('keydown', unlock, { once: true });
        }
    }

    saveSoundSettings() {
        this.writeStorage(FX_CONFIG.soundStorageKey, JSON.stringify({
            enabled: this.sound.enabled,
            volume: this.sound.volume,
            type: this.sound.type,
        }));
    }

    updateSoundButton() {
        const button = document.getElementById('dashboardSoundButton');
        if (!button) return;
        const label = this.sound.waiting
            ? 'Suara menunggu klik'
            : this.sound.enabled ? 'Suara aktif' : 'Suara mati';
        const controlLabel = 'Pengaturan suara; saat ini ' + label.toLowerCase() + '.';
        button.setAttribute('aria-label', controlLabel);
        button.title = controlLabel;
        button.querySelector('.dashboard-sound-waves').toggleAttribute('hidden', !this.sound.enabled);
        button.querySelector('.dashboard-sound-muted').toggleAttribute('hidden', this.sound.enabled);
        button.classList.toggle('is-sound-waiting', this.sound.waiting);
        button.classList.toggle('is-sound-enabled', this.sound.enabled && !this.sound.waiting);
    }

    async unlockSound() {
        if (!this.sound.enabled) return;
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) return;
        try {
            this.sound.context ||= new AudioContext();
            await this.sound.context.resume();
            this.sound.waiting = false;
            this.updateSoundButton();
        } catch (error) {
            console.warn('Audio dashboard tidak dapat diaktifkan.', error);
        }
    }

    playToneSequence(notes) {
        if (!this.sound.enabled || document.hidden || !this.sound.context || this.sound.context.state !== 'running') return;
        const context = this.sound.context;
        const volume = Math.max(0, Math.min(1, this.sound.volume)) * 0.12;
        let offset = 0;
        notes.forEach(note => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            const duration = note.duration;
            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(note.frequency, context.currentTime + offset);
            gain.gain.setValueAtTime(0.0001, context.currentTime + offset);
            gain.gain.linearRampToValueAtTime(volume, context.currentTime + offset + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, context.currentTime + offset + duration);
            oscillator.connect(gain);
            gain.connect(context.destination);
            oscillator.start(context.currentTime + offset);
            oscillator.stop(context.currentTime + offset + duration);
            offset += duration + 0.04;
        });
    }

    playSound(eventName, force = false) {
        if (!this.sound.enabled || document.hidden) return;
        if (!force && this.sound.type === 'warnings' && !['warning', 'downtime'].includes(eventName)) return;
        const now = Date.now();
        if (eventName === 'scan') {
            if (now - this.sound.lastScanAt < FX_CONFIG.thresholds.scanSoundThrottle) return;
            this.sound.lastScanAt = now;
        }
        if (eventName === 'warning') {
            if (now - this.sound.lastWarningAt < FX_CONFIG.thresholds.warningSoundThrottle) return;
            this.sound.lastWarningAt = now;
        }
        const notes = {
            scan: [{ frequency: 880, duration: 0.08 }],
            complete: [{ frequency: 660, duration: 0.1 }, { frequency: 880, duration: 0.12 }],
            target: [{ frequency: 523, duration: 0.12 }, { frequency: 659, duration: 0.14 }, { frequency: 784, duration: 0.18 }],
            warning: [{ frequency: 440, duration: 0.25 }],
            downtime: [{ frequency: 587, duration: 0.12 }, { frequency: 440, duration: 0.12 }],
        }[eventName];
        if (notes) this.playToneSequence(notes);
    }
}
