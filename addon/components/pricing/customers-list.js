import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { action } from '@ember/object';
import { cancel, debounce } from '@ember/runloop';

// How long typing must stop before the search applies.
const SEARCH_DELAY = 300;

// The customers of a profile, a page at a time, each with its override and rate list counts and
// whether it still fits the profile's current version.
export default class PricingCustomersListComponent extends Component {
    @tracked text = this.args.query ?? '';

    willDestroy(...args) {
        super.willDestroy(...args);
        // eslint-disable-next-line ember/no-runloop -- see search
        cancel(this.searchTimer);
    }

    get descending() {
        return this.args.sort === '-name';
    }

    get filtered() {
        return Boolean(this.args.query) || Boolean(this.args.stale);
    }

    // Past the last page there are no customers on the page but the paging stays, to go back.
    get showPaging() {
        return this.page.page > 1 || this.page.total > 0;
    }

    @action search(event) {
        this.text = event.target.value;
        // eslint-disable-next-line ember/no-runloop -- ember-lifeline is not in the 0.9 console, so a runtime engine cannot import it
        this.searchTimer = debounce(this, this.apply, SEARCH_DELAY);
    }

    @action searchKey(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            // eslint-disable-next-line ember/no-runloop -- see search
            cancel(this.searchTimer);
            this.apply();
        }
    }

    apply() {
        const q = this.text.trim();
        if (q !== (this.args.query ?? '')) {
            this.args.onFilter?.({ q });
        }
    }

    @action toggleStale(event) {
        this.args.onFilter?.({ stale: event.target.checked });
    }

    @action toggleSort() {
        this.args.onFilter?.({ sort: this.descending ? 'name' : '-name' });
    }

    get page() {
        return this.args.page ?? { customers: [], total: 0, page: 1, per_page: 50 };
    }

    get from() {
        return this.page.total === 0 ? 0 : (this.page.page - 1) * this.page.per_page + 1;
    }

    get to() {
        return Math.min(this.page.page * this.page.per_page, this.page.total);
    }

    get hasPrevious() {
        return this.page.page > 1;
    }

    get hasNext() {
        return this.to < this.page.total;
    }

    get previous() {
        return this.page.page - 1;
    }

    get next() {
        return this.page.page + 1;
    }
}
