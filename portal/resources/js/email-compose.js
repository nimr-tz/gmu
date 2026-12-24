// Writing an email (admin/emails/edit). The server draws the email and counts who gets it as the
// form changes, so what shows here is what will be sent.
export default ({ url }) => ({
    count: null,
    optout: 0,
    unread: [],
    to: [],     // who it is for, in words
    html: '',
    subject: '',
    asking: false,
    dirty: false,
    leaving: false,
    init() {
        this.look();
        window.addEventListener('beforeunload', (e) => {
            if (this.dirty && ! this.leaving) e.preventDefault();
        });
    },
    people(n) {
        return n === 1 ? '1 person' : (n ?? 0) + ' people';
    },
    changed() {
        this.dirty = true;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.look(), 500);
    },
    async look() {
        clearTimeout(this.timer);
        const turn = this.turn = (this.turn ?? 0) + 1;
        const form = new FormData(this.$root);
        form.delete('_method');
        this.subject = form.get('subject');
        try {
            const answer = await fetch(url, { method: 'POST', body: form, headers: { Accept: 'application/json' } });
            if (! answer.ok) throw new Error(answer.status);
            const seen = await answer.json();
            if (turn === this.turn) Object.assign(this, seen);
        } catch {
            if (turn === this.turn) this.count = null; // unknown, so it cannot be sent on an old number
        }
    },
    // The number they agree to is a fresh one.
    async ask() {
        await this.look();
        if (! this.count) return;
        this.asking = true;
        this.$nextTick(() => this.$refs.no?.focus());
    },
});
