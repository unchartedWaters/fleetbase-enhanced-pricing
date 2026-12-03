import Route from '@ember/routing/route';
import { inject as service } from '@ember/service';

export default class ProfilesIndexRoute extends Route {
    @service ratingApi;

    async model() {
        const [{ profiles }, settings] = await Promise.all([this.ratingApi.get('admin/profiles'), this.ratingApi.settings()]);

        return { profiles, settings };
    }
}
