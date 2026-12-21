// GMU's ranking (seed/ranking). Picking a rung opens it beside the ladder: its panel is fetched once and
// then kept, so a note half written on one is still there after looking at another. On full proposals the
// ticks move the money: what is left, and the line on the ladder where it ends.
export default ({ open, show, stage, panels, sign, on, money }) => ({
    open, show, sign, on, money,
    loading: false,
    get ticked() {
        return this.sign.filter((p) => this.on.includes(p.id)).reduce((sum, p) => sum + p.amount, 0);
    },
    get left() {
        return (this.money ?? 0) - this.ticked;
    },
    // The first proposal, best first, that the money no longer covers. One left out above the last tick was
    // left out on purpose, so it takes no money; those below the last tick show how far the rest would go.
    get line() {
        if (this.money === null) return null;
        const last = this.sign.findLastIndex((p) => this.on.includes(p.id));
        let left = this.money;
        for (const [i, p] of this.sign.entries()) {
            if (! this.on.includes(p.id) && i < last) continue;
            left -= p.amount;
            if (left < 0) return p.id;
        }
        return null;
    },
    short(amount) {
        return Math.round(amount / 1e5) / 10 + 'M';
    },
    tick(id) {
        this.on = this.on.includes(id) ? this.on.filter((other) => other !== id) : [...this.on, id];
    },
    // Narrow the ladder to one need and open the first of them.
    only(show, first) {
        this.show = show;
        const url = new URL(window.location);
        if (show === 'all') url.searchParams.delete('show');
        else url.searchParams.set('show', show);
        window.history.replaceState(null, '', url);
        if (first) this.pick(first);
    },
    async pick(id) {
        const url = new URL(window.location);
        url.searchParams.set('stage', stage);
        url.searchParams.set('open', id);
        if (! this.$refs.panels.querySelector(`[data-panel="${id}"]`)) {
            this.open = id;
            this.loading = true;
            try {
                const answer = await fetch(`${panels}/${id}?stage=${stage}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (! answer.ok || answer.redirected) throw new Error(answer.status);
                const panel = document.createElement('div');
                panel.dataset.panel = id;
                panel.setAttribute('x-show', `open === ${id}`);
                panel.innerHTML = await answer.text();
                this.$refs.panels.append(panel);
            } catch {
                window.location = url;   // signed out, or the connection dropped: open it the plain way
                return;
            }
            // A later pick may still be on its way.
            this.loading = ! this.$refs.panels.querySelector(`[data-panel="${this.open}"]`);
        } else {
            this.open = id;
            this.loading = false;
        }
        if (this.open !== id) return;
        window.history.replaceState(null, '', url);
        // On a small screen the panel sits under the ladder.
        if (window.matchMedia('(max-width: 1279px)').matches) this.$refs.panels.scrollIntoView({ behavior: 'smooth' });
    },
});
