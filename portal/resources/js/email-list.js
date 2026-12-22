// Bringing in a list (admin/emails/add). The server reads the file or the paste; the rows are kept
// here, fifty on the page at a time, until the person has checked them and saves.
const PAGE = 50;
const ADDRESS = /[^\s<>()[\],;:"@]+@[^\s<>()[\],;:"@]+\.[^\s<>()[\],;:"@.]{2,}/g;

export default ({ readUrl, saveUrl, draft, list }) => ({
    text: '',
    rows: [],
    columns: [],
    page: 0,
    only: false,
    typed: false,
    busy: false,
    over: false,
    error: '',
    list,
    title: '',
    good: 0,
    bad: 0,
    twice: 0,
    init() {
        window.addEventListener('beforeunload', (e) => {
            if (this.rows.some((r) => r.cells.some(Boolean)) && ! this.leaving) e.preventDefault();
        });
    },
    number: (n) => n.toLocaleString('en-GB'),
    people(n) {
        return n === 1 ? '1 person' : this.number(n) + ' people';
    },
    hint: (holds) => ({ email: 'name@example.org', name: 'Full name', organisation: 'Organisation' })[holds] ?? '',
    get shown() {
        return this.only ? this.rows.filter((r) => r.held) : this.rows;
    },
    get pages() {
        return Math.max(1, Math.ceil(this.shown.length / PAGE));
    },
    get seen() {
        const from = Math.min(this.page, this.pages - 1) * PAGE;
        return this.shown.slice(from, from + PAGE);
    },
    // Rows being put right stay in sight until the filter is pressed again.
    hold() {
        this.rows.forEach((r) => r.held = ! r.ok);
    },
    async open(file) {
        if (! file) return;
        const form = new FormData();
        form.append('file', file);
        if (await this.read(form)) this.title ||= file.name.replace(/\.[^.]+$/, '').slice(0, 80);
    },
    async paste() {
        const form = new FormData();
        form.append('text', this.text);
        await this.read(form);
    },
    async read(form) {
        const found = await this.post(readUrl, form);
        if (! found) return false;
        this.typed = false;
        this.columns = found.columns;
        this.rows = found.rows.map((cells, i) => this.row(cells, i + 1));
        this.start();
        return true;
    },
    type() {
        this.typed = true;
        this.columns = ['name', 'email', 'organisation'];
        this.rows = [1, 2, 3, 4, 5].map((n) => this.row(['', '', ''], n));
        this.start();
        this.$nextTick(() => this.$root.querySelector('tbody input')?.focus());
    },
    start() {
        this.page = 0;
        this.only = false;
        this.error = '';
        this.count();
    },
    row(cells, n) {
        return { id: this.ids = (this.ids ?? 0) + 1, n, cells, ok: true, held: false };
    },
    name(c, holds) {
        // Each kind once: the column that had it is left out.
        this.columns = this.columns.map((was, i) => i === c ? holds : (holds && was === holds ? '' : was));
        this.count();
    },
    check(row) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.count(), 250);
    },
    count() {
        const at = this.columns.indexOf('email');
        const once = new Set();
        let bad = 0, all = 0;
        for (const row of this.rows) {
            const found = at < 0 ? [] : String(row.cells[at] ?? '').toLowerCase().match(ADDRESS) ?? [];
            row.ok = found.length > 0 || row.cells.every((v) => ! String(v).trim()); // an empty row is no mistake
            if (! row.ok) bad++;
            all += found.length;
            found.forEach((a) => once.add(a));
        }
        this.good = once.size;
        this.twice = all - once.size;
        this.bad = bad;
        this.error = at < 0 ? 'Say which column holds the email addresses.' : '';
    },
    add() {
        this.only = false;
        this.rows.push(this.row(this.columns.map(() => ''), (this.rows.at(-1)?.n ?? 0) + 1));
        this.page = this.pages - 1;
        this.$nextTick(() => this.$root.querySelector('tbody tr:last-of-type input')?.focus());
    },
    next(row, c) {
        const i = this.seen.findIndex((r) => r.id === row.id);
        if (i === this.seen.length - 1 && ! this.only && this.page >= this.pages - 1) return this.add();
        this.$root.querySelectorAll('tbody tr')[i + 1]?.querySelectorAll('input')[c]?.focus();
    },
    // Cells copied from a spreadsheet and pasted into the table fill it from here.
    spill(event, row, c) {
        const text = event.clipboardData.getData('text').replace(/[\r\n]+$/, '');
        if (! /[\t\n]/.test(text)) return;
        event.preventDefault();
        let at = this.rows.findIndex((r) => r.id === row.id);
        for (const line of text.split(/\r?\n/)) {
            if (! this.rows[at]) this.rows.push(this.row(this.columns.map(() => ''), (this.rows.at(-1)?.n ?? 0) + 1));
            line.split('\t').forEach((value, i) => {
                if (c + i < this.columns.length) this.rows[at].cells[c + i] = value.trim();
            });
            at++;
        }
        this.count();
    },
    remove(row) {
        this.rows = this.rows.filter((r) => r.id !== row.id);
        this.count();
    },
    again() {
        if (this.rows.some((r) => r.cells.some(Boolean)) && ! confirm('Start again? What is in the table is not saved.')) return;
        this.rows = [];
        this.title = '';
        this.error = '';
    },
    async save(what) {
        clearTimeout(this.timer);
        this.count();
        if (! this.good) return;
        const form = new FormData();
        form.append('rows', JSON.stringify(this.rows.map((r) => r.cells)));
        this.columns.forEach((holds) => form.append('columns[]', holds));
        form.append('do', what);
        if (draft) form.append('email', draft);
        this.list ? form.append('list', this.list) : form.append('new_list', this.title.trim());
        const done = await this.post(saveUrl, form);
        if (done) {
            this.leaving = true;
            window.location = done.to;
        }
    },
    async post(url, form) {
        this.busy = true;
        this.error = '';
        try {
            // The cookie's token, not the page's: it still holds after signing in again in another tab.
            const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');
            const answer = await fetch(url, { method: 'POST', body: form, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
            const said = await answer.json().catch(() => ({}));
            if (answer.ok) return said;
            this.error = answer.status === 422 ? Object.values(said.errors ?? {})[0]?.[0] ?? said.message
                : [401, 419].includes(answer.status) ? 'You have been signed out. Sign in again in another tab, then come back here.'
                : answer.status === 413 ? 'This file is too large. Split it into smaller ones.'
                : 'Something went wrong and nothing was saved. Try again.';
        } catch {
            this.error = 'No connection. Nothing was saved. Try again.';
        } finally {
            this.busy = false;
        }
        return null;
    },
});
