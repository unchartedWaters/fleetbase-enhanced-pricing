import Route from '@ember/routing/route';
import { inject as service } from '@ember/service';

export default class ProfilesDetailsRoute extends Route {
    @service ratingApi;

    async model({ key }) {
        const [profile, form] = await Promise.all([this.ratingApi.get(`admin/profiles/${this.ratingApi.segment(key)}`), this.ratingApi.form()]);

        return { key, profile, form };
    }
}
