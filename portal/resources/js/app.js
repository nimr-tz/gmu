import './bootstrap';

import Alpine from 'alpinejs';
import conceptReview from './concept-review';
import ranking from './ranking';
import shortlistRelease from './shortlist-release';
import emailCompose from './email-compose';
import emailCalls from './email-calls';
import emailList from './email-list';

window.Alpine = Alpine;

// A live countdown to a deadline (x-countdown), as a timer: 03:10:59:58, or 10:59:58 inside
// the last day, stopping at 00:00:00. The server sends its own clock so a
// device whose clock is wrong still counts down to the right moment. With hours set it counts
// in hours only (47:32:10), as a reviewer's 48 hours do.
const digits = (seconds, hours) => {
    const two = (n) => String(n).padStart(2, '0');
    const d = hours ? 0 : Math.floor(seconds / 86400);
    return (d ? two(d) + ':' : '') + two(Math.floor((hours ? seconds : seconds % 86400) / 3600)) + ':' + two(Math.floor(seconds % 3600 / 60)) + ':' + two(seconds % 60);
};
Alpine.data('countdown', (to, serverNow, hours = false) => ({
    text: '',
    running: false,
    level: 0,   // 0 time to spare, 1 the last 12 hours, 2 the last 3 (x-countdown's tones)
    skew: serverNow - Date.now(),
    init() {
        this.tick();
        this.timer = setInterval(() => this.tick(), 1000);
    },
    destroy() {
        clearInterval(this.timer);
    },
    tick() {
        const left = Math.max(0, Math.floor((to - (Date.now() + this.skew)) / 1000));
        if (left === 0) {
            clearInterval(this.timer);
            // Only when it runs out in front of someone, so a page that reloads on it can't loop.
            if (this.running) this.$dispatch('countdown-done');
        }
        this.running = left > 0;
        this.level = left <= 3 * 3600 ? 2 : (left <= 12 * 3600 ? 1 : 0);
        this.text = digits(left, hours);
    },
}));

// The list on My reviews (seed/reviews-index): sorted and narrowed in place, so the page never jumps.
// Each row carries its place in every order. The address keeps the choice for a reload or the back button.
Alpine.data('reviewList', (sort, show) => ({
    sort, show, open: false,
    by(sort) {
        this.sort = sort;
        this.open = false;
        const place = (row) => JSON.parse(row.dataset.places)[sort];
        [...this.$refs.list.children].sort((a, b) => place(a) - place(b)).forEach((row) => this.$refs.list.append(row));
        this.$refs.sorter.focus();
        this.keep();
    },
    only(show) {
        this.show = show;
        this.keep();
    },
    keep() {
        const url = new URL(window.location);
        [['sort', this.sort, 'time'], ['show', this.show, 'all']].forEach(([name, value, usual]) => {
            if (value === usual) url.searchParams.delete(name);
            else url.searchParams.set(name, value);
        });
        window.history.replaceState(null, '', url);
    },
}));
Alpine.data('conceptReview', conceptReview);
Alpine.data('ranking', ranking);
Alpine.data('release', shortlistRelease);
Alpine.data('emailCompose', emailCompose);
Alpine.data('emailCalls', emailCalls);
Alpine.data('emailList', emailList);
Alpine.start();

// Charts load only on pages that have one, so other pages stay light.
if (document.querySelector('[data-chart]')) {
    import('./charts').then(({ mountCharts }) => mountCharts());
}
