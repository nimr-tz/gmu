import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

// A live countdown to a deadline (x-countdown), as a timer: 03:10:59:58, or 10:59:58 inside
// the last day, stopping at 00:00:00. The server sends its own clock so a
// device whose clock is wrong still counts down to the right moment.
// With hours set it counts in hours only (71:32:10), as a reviewer's 72 hours do.
Alpine.data('countdown', (to, serverNow, hours = false) => ({
    text: '',
    done: false,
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
            // Tells the page around it, so a card can turn red the moment time runs out.
            if (! this.done) this.$dispatch('countdown-done');
            this.done = true;
        }
        const d = hours ? 0 : Math.floor(left / 86400), h = Math.floor((hours ? left : left % 86400) / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
        const two = (n) => String(n).padStart(2, '0');
        this.text = (d ? two(d) + ':' : '') + two(h) + ':' + two(m) + ':' + two(s);
    },
}));
Alpine.start();

// Charts load only on pages that have one, so other pages stay light.
if (document.querySelector('[data-chart]')) {
    import('./charts').then(({ mountCharts }) => mountCharts());
}
