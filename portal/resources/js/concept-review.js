/*
 * A reviewer marking a concept note (seed/review-concept). The marks and comments live
 * here; the hidden form on the page is filled from them to submit.
 *
 * Everything saves by itself a moment after it changes. Until the portal has it, it is also
 * kept on this device, and put back if the page is opened again after a lost connection.
 *
 * The applicant reads one text. Here it is an overall comment plus one comment per answer,
 * each written beside that answer; compose() joins them and split() takes them apart again.
 */
const text = (v) => String(v ?? '');

export default (config) => ({
    marks: {}, notes: {}, overall: '', confidential: '',
    questions: config.questions,        // [{ key, section, max, criterion }], in the note's order
    criteria: config.criteria,          // [{ key, max }]
    sections: config.sections,          // { problem: 'B1 Research problem and justification', … }
    codes: config.codes,                // { problem: 'B1', … }
    editable: config.editable,
    looks: config.looks,                // each criterion's classes: { on, under, over, ink }
    guide: true, declining: false,
    hover: {}, open: {},
    tried: false, confirm: false, leaving: false,
    saveState: config.savedAt ? 'saved' : 'new', savedAt: config.savedAt ?? '', dirty: false, saving: false, settled: null,
    size: 1,

    init() {
        this.questions.forEach((q) => { this.marks[q.key] = config.marks[q.key] ?? null; this.hover[q.key] = null; });
        this.confidential = text(config.confidential);
        this.split(text(config.comments));
        try {
            this.size = Number(localStorage.getItem('review-text-size') ?? 1);
            this.guide = localStorage.getItem('review-guide') !== 'hidden';
        } catch { /* private window */ }

        if (this.editable) this.restore();
        else this.forget();
        Object.keys(this.sections).forEach((s) => { this.open[s] = !! this.notes[s]; });

        if (! this.editable) return;
        ['marks', 'notes', 'overall', 'confidential'].forEach((what) => this.$watch(what, () => this.changed()));
        window.addEventListener('beforeunload', (e) => { if (this.dirty && ! this.leaving) e.preventDefault(); });
        window.addEventListener('online', () => { if (this.dirty) this.save(); });
    },

    // ── Marks ──────────────────────────────────────────────────────────────

    question(key) { return this.questions.find((q) => q.key === key); },
    has(key) { return this.marks[key] !== null && this.marks[key] !== undefined; },
    get done() { return this.questions.filter((q) => this.has(q.key)).length; },
    get left() { return this.questions.length - this.done; },
    get total() { return this.questions.reduce((sum, q) => sum + (this.marks[q.key] ?? 0), 0); },
    earned(criterion) { return this.questions.filter((q) => q.criterion === criterion).reduce((sum, q) => sum + (this.marks[q.key] ?? 0), 0); },
    started(criterion) { return this.questions.some((q) => q.criterion === criterion && this.has(q.key)); },
    marked(section) {
        const mine = this.questions.filter((q) => q.section === section);
        return mine.length > 0 && mine.every((q) => this.has(q.key));
    },

    set(key, value) {
        if (! this.editable) return;
        const max = this.question(key).max;
        this.marks[key] = value === null ? null : Math.max(0, Math.min(max, Math.round(value * 2) / 2));
        this.settled = null;
        this.$nextTick(() => { this.settled = key; });
    },
    half(key) {
        const v = this.marks[key];
        if (v === null) return this.set(key, 0.5);
        this.set(key, v % 1 ? Math.floor(v) : (v + 0.5 <= this.question(key).max ? v + 0.5 : v - 0.5));
    },

    // How one step of a mark looks: chosen, under the chosen one, under the pointer, or waiting.
    step(key, n) {
        const v = this.marks[key], h = this.hover[key], look = this.looks[this.question(key).criterion];
        if (h !== null && h !== undefined && h !== Math.floor(v ?? -1)) return n <= h ? look.over : 'bg-card text-gray-500';
        if (v === null || v === undefined) return 'bg-card text-gray-800';
        if (n === Math.floor(v)) return look.on;
        return n < v ? look.under : 'bg-card text-gray-400';
    },
    // The marking guide's three steps, said as the mark is chosen.
    says(key) {
        const v = this.marks[key];
        if (v === null || v === undefined) return '';
        if (v === 0) return 'Missing or off the question';
        return v >= this.question(key).max ? 'Clear and credible' : 'Partly there';
    },

    // Arrows move by half a mark; typing 12 or 12.5 sets it; Enter goes to the next answer.
    typed: '', typedAt: 0,
    key(e, key) {
        if (! this.editable || e.ctrlKey || e.metaKey || e.altKey) return;
        const v = this.marks[key], max = this.question(key).max;
        const moves = { ArrowRight: 0.5, ArrowUp: 0.5, ArrowLeft: -0.5, ArrowDown: -0.5, PageUp: 1, PageDown: -1 };
        if (e.key in moves) this.set(key, (v ?? 0) + (v === null && moves[e.key] < 0 ? 0 : moves[e.key]));
        else if (e.key === 'Home') this.set(key, 0);
        else if (e.key === 'End') this.set(key, max);
        else if (e.key === 'Backspace' || e.key === 'Delete') { this.typed = ''; this.set(key, null); }
        else if (e.key === 'Enter') this.next(key);
        else if (/^[0-9.,]$/.test(e.key)) {
            const now = Date.now();
            this.typed = (now - this.typedAt < 1200 ? this.typed : '') + e.key.replace(',', '.');
            this.typedAt = now;
            if (! (Number(this.typed) <= max)) this.typed = e.key.replace(',', '.');
            if (this.typed !== '.' && Number(this.typed) <= max) this.set(key, Number(this.typed));
        } else return;
        e.preventDefault();
    },

    // ── Moving through the note ────────────────────────────────────────────

    // The next answer with no mark: after this one, else the first; with none left, the last part.
    get upNext() { return this.questions.find((q) => ! this.has(q.key)) ?? null; },
    next(from = null) {
        const at = this.questions.findIndex((q) => q.key === from);
        const q = this.questions.slice(at + 1).find((x) => ! this.has(x.key)) ?? this.upNext;
        this.go(q ? 'mark-' + q.key : 'finish');
    },
    // A mark already in view stays put; another answer opens at its first line, to be read first.
    go(id) {
        const el = document.getElementById(id);
        if (! el) return;
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const { top, bottom } = el.getBoundingClientRect();
        if (top < 90 || bottom > window.innerHeight - 70) {
            (id.startsWith('mark-') ? el.closest('section') : el).scrollIntoView({ block: 'start', behavior: calm ? 'auto' : 'smooth' });
        }
        this.focus(id, true);
    },
    // Alpine shows a hidden part a moment later, so the cursor waits for it.
    focus(id, still = false) { setTimeout(() => document.getElementById(id)?.focus({ preventScroll: still }), 40); },
    showGuide(on) {
        this.guide = on;
        try { localStorage.setItem('review-guide', on ? 'shown' : 'hidden'); } catch { /* private window */ }
    },
    resize(to) {
        this.size = to;
        try { localStorage.setItem('review-text-size', String(to)); } catch { /* private window */ }
    },

    // ── Comments ───────────────────────────────────────────────────────────

    comment(section) {
        this.open[section] = true;
        this.focus('note-on-' + section);
    },
    get noted() { return Object.keys(this.sections).filter((s) => text(this.notes[s]).trim()); },
    get comments() {
        return [this.overall.trim(), ...this.noted.map((s) => this.sections[s] + ': ' + this.notes[s].trim())].filter(Boolean).join('\n\n');
    },
    split(whole) {
        const parts = { '': [] };
        let at = '';
        whole.split('\n').forEach((line) => {
            const s = Object.keys(this.sections).find((k) => line.startsWith(this.sections[k] + ':'));
            if (s) { at = s; line = line.slice(this.sections[s].length + 1).trimStart(); }
            (parts[at] ??= []).push(line);
        });
        this.overall = parts[''].join('\n').trim();
        Object.keys(this.sections).forEach((s) => { this.notes[s] = (parts[s] ?? []).join('\n').trim(); });
    },

    // ── Saving ─────────────────────────────────────────────────────────────

    data() { return { marks: { ...this.marks }, comments: this.comments, confidential_note: this.confidential }; },
    changed() {
        this.dirty = true;
        this.saveState = 'waiting';
        try { localStorage.setItem(config.keep, JSON.stringify(this.data())); } catch { /* no room: the portal still gets it */ }
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 900);
    },
    async save() {
        clearTimeout(this.timer);
        if (this.saving || this.leaving) { this.again = true; return; }
        this.saving = true; this.again = false; this.saveState = 'saving';
        const sent = JSON.stringify(this.data());
        try {
            const answer = await fetch(config.url, {
                method: 'PUT', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.token },
                body: JSON.stringify({ ...this.data(), action: 'draft' }),
            });
            if (answer.ok) {
                this.savedAt = (await answer.json()).saved_at;
                if (sent === JSON.stringify(this.data())) { this.dirty = false; this.saveState = 'saved'; this.forget(); }
                else this.again = true;
            } else if ([401, 419].includes(answer.status)) this.saveState = 'signedout';
            else if (answer.status === 410) return this.timeUp();
            else if (answer.status === 422) {
                this.problem = Object.values((await answer.json()).errors ?? {})[0]?.[0] ?? '';
                this.saveState = 'refused';
            } else throw new Error(answer.status);
        } catch {
            this.saveState = 'offline';
            this.timer = setTimeout(() => this.save(), 10000);
        }
        this.saving = false;
        if (this.again && ! this.leaving) this.save();
    },
    // "Save draft": the same save, asked for, and answered on the button itself.
    asked: false,
    async saveDraft() {
        clearTimeout(this.askedFor);
        this.asked = true;
        while (this.saving) await new Promise((wait) => { setTimeout(wait, 50); });
        if (this.dirty || ! this.savedAt) await this.save();
        this.askedFor = setTimeout(() => { this.asked = false; }, 4000);
    },
    get draftLabel() {
        if (! this.asked) return 'Save draft';
        return { waiting: 'Saving…', saving: 'Saving…', saved: 'Draft saved' }[this.saveState] ?? 'Not saved yet';
    },
    problem: '',
    // Their time ran out: the note is back with GMU, and My reviews says so.
    timeUp() {
        this.leaving = true;
        clearTimeout(this.timer);
        this.forget();
        setTimeout(() => { window.location.href = config.url; }, 1200);
    },
    restore() {
        try {
            const kept = JSON.parse(localStorage.getItem(config.keep) ?? 'null');
            if (! kept) return;
            this.questions.forEach((q) => { this.marks[q.key] = kept.marks?.[q.key] ?? null; });
            this.confidential = text(kept.confidential_note);
            this.split(text(kept.comments));
            this.$nextTick(() => this.changed());
        } catch { this.forget(); }
    },
    forget() { try { localStorage.removeItem(config.keep); } catch { /* nothing kept */ } },

    // ── Finishing ──────────────────────────────────────────────────────────

    get missing() {
        const m = [];
        if (this.left) m.push({ text: this.left === 1 ? 'Mark the last answer.' : 'Mark the ' + this.left + ' answers left.', to: 'mark-' + this.upNext.key });
        if (! this.comments) m.push({ text: 'Write at least one comment for the applicant.', to: 'overall' });
        return m;
    },
    finish() {
        this.tried = true;
        if (this.missing.length) return this.go('finish');
        this.confirm = true;
        this.focus('confirm-submit', true);
    },
    async send() {
        this.leaving = true;
        clearTimeout(this.timer);
        // A save already on its way lands first, so it can't cross the submission.
        while (this.saving) await new Promise((wait) => { setTimeout(wait, 50); });
        this.$nextTick(() => this.$refs.form.submit());
    },
});
