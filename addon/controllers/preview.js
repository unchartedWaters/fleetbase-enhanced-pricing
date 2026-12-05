import Controller from '@ember/controller';
import { inject as service } from '@ember/service';
import { action } from '@ember/object';

export default class PreviewController extends Controller {
    @service ratingApi;
    @service hostRouter;

    queryParams = ['profile', 'customer'];
    profile = null;
    customer = null;

    @action chooseProfile(event) {
        return this.hostRouter.transitionTo({ queryParams: { profile: event.target.value, customer: null } });
    }

    @action loadCustomer(uuid) {
        return this.ratingApi.get(`admin/rate-lists/${this.ratingApi.segment(uuid)}`);
    }

    @action searchCustomers(profile, q) {
        return this.ratingApi.get('admin/rate-lists', { profile, q, page: 1 });
    }

    @action price(input) {
        return this.ratingApi.post('admin/preview', input);
    }
}
