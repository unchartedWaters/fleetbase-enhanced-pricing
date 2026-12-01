import Route from '@ember/routing/route';
import { inject as service } from '@ember/service';

export default class ProfilesIndexRoute extends Route {
    @service pricingApi;

    async model() {
        const [{ profiles }, settings] = await Promise.all([this.pricingApi.get('admin/profiles'), this.pricingApi.settings()]);

        return { profiles, settings };
    }
}
