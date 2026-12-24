// People in a call, on the email form (admin/emails/partials/calls): find a call, then tick the
// groups in it to write to. A call stays on the form, named, until it is taken off.
export default ({ calls, picked }) => ({
    calls,
    picked,             // ["12:applied", …], as the form sends them
    chosen: [],         // ids of the calls on the form
    open: false,
    find: '',
    names: {},          // group key => its people, once asked for
    showing: null,
    init() {
        const known = this.calls.flatMap((c) => c.groups.map((g) => g.key));
        this.picked = this.picked.filter((key) => known.includes(key));
        this.chosen = [...new Set(this.picked.map((key) => Number(key.split(':')[0])))];
    },
    get onForm() {
        return this.chosen.map((id) => this.calls.find((c) => c.id === id));
    },
    // What the search leaves, under its headings: running calls, then each closed year.
    get parts() {
        const words = this.find.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const parts = [];
        this.calls.filter((c) => ! this.chosen.includes(c.id) && words.every((w) => c.find.includes(w))).forEach((c) => {
            if (parts.at(-1)?.name !== c.part) parts.push({ name: c.part, calls: [] });
            parts.at(-1).calls.push(c);
        });
        return parts;
    },
    look() {
        this.open = ! this.open;
        if (this.open) this.$nextTick(() => this.$refs.find.focus());
    },
    add(call) {
        this.chosen.push(call.id);
        if (call.applied) this.picked.push(call.id + ':applied');
        this.open = false;
        this.find = '';
        this.$nextTick(() => { this.$refs.opener.focus(); this.changed(); });
    },
    // Enter picks the call when the search leaves only one.
    only() {
        const left = this.parts.flatMap((p) => p.calls);
        if (left.length === 1) this.add(left[0]);
    },
    remove(call) {
        this.chosen = this.chosen.filter((id) => id !== call.id);
        this.picked = this.picked.filter((key) => ! key.startsWith(call.id + ':'));
        this.$nextTick(() => { this.$refs.opener.focus(); this.changed(); });
    },
    async see(group) {
        this.showing = this.showing === group.key ? null : group.key;
        if (! this.showing || Array.isArray(this.names[group.key])) return;
        this.names[group.key] = null;
        try {
            const answer = await fetch(group.names, { headers: { Accept: 'application/json' } });
            if (! answer.ok) throw new Error(answer.status);
            this.names[group.key] = await answer.json();
        } catch {
            this.names[group.key] = 'failed';
        }
    },
});
