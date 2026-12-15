import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

// A live countdown to a deadline (x-countdown). The server sends its own clock so a
// device whose clock is wrong still counts down to the right moment.
Alpine.data('countdown', (to, serverNow) => ({
    text: '',
    skew: serverNow - Date.now(),
    init() {
        this.tick();
        this.timer = setInterval(() => this.tick(), 1000);
    },
    destroy() {
        clearInterval(this.timer);
    },
    tick() {
        const left = Math.floor((to - (Date.now() + this.skew)) / 1000);
        if (left <= 0) {
            this.text = 'Closed';
            clearInterval(this.timer);
            return;
        }
        const d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
        const two = (n) => String(n).padStart(2, '0');
        this.text = (d ? d + 'd ' : '') + two(h) + 'h ' + two(m) + 'm ' + two(s) + 's';
    },
}));
Alpine.start();

// Charts load only on pages that have one, so other pages stay light.
if (document.querySelector('[data-chart]')) {
    import('./charts').then(({ mountCharts }) => mountCharts());
}
