import Route from '@ember/routing/route';
import { inject as service } from '@ember/service';
import { action } from '@ember/object';
import { confirmLeaving } from '../../utils/unsaved';

export default class CustomersDetailsRoute extends Route {
    @service pricingApi;
    @service intl;

    model({ uuid }) {
        return this.pricingApi.get(`admin/price-lists/${this.pricingApi.segment(uuid)}`);
    }

    // Leaving with edited grid cells asks first. A refresh of this same customer (after a save)
    // keeps the open grids, so it isn't leaving.
    @action willTransition(transition) {
        const { from, to } = transition;
        if (from && to && from.name === to.name && from.params.uuid === to.params.uuid) {
            return;
        }
        confirmLeaving(this.controller, transition, this.intl);
    }
}
