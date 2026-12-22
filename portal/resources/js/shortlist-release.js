// Releasing the concept note results (seed/shortlist-release): the deadline GMU picks, in words and in
// days from today, so the letters on the page show it as the applicants will read it.
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export default ({ due, today }) => ({
    due: due ?? '',
    needs: false,
    asked: false,
    sure: false,
    get days() {
        return this.due ? Math.round((Date.parse(this.due) - Date.parse(today)) / 864e5) : 0;
    },
    get ok() {
        return this.days > 0;
    },
    get words() {
        const [year, month, day] = this.due.split('-').map(Number);
        return month ? `${day} ${MONTHS[month - 1]} ${year}` : '';
    },
});
