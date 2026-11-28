import Controller from '@ember/controller';
import { inject as service } from '@ember/service';
import { action } from '@ember/object';
import { route } from '../../utils/route-names';

export default class CustomersDetailsController extends Controller {
    @service hostRouter;

    // The customer's price list grids that have unsaved edits; the route asks before leaving with any.
    grids = new Set();

    get dirty() {
        return this.grids.size > 0;
    }

    set dirty(value) {
        if (!value) {
            this.grids.clear();
        }
    }

    @action markDirty(grid, dirty) {
        this.grids[dirty ? 'add' : 'delete'](grid);
    }

    @action openProfile() {
        return this.hostRouter.transitionTo(route('profiles.details.customers'), this.model.profile.key);
    }

    @action refresh() {
        return this.hostRouter.refresh();
    }

    @action preview() {
        return this.hostRouter.transitionTo(route('preview'), { queryParams: { profile: this.model.profile.key, customer: this.model.uuid } });
    }
}
