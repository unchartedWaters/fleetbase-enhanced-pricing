import Route from '@ember/routing/route';
import { inject as service } from '@ember/service';

export default class ProfilesDetailsCustomersRoute extends Route {
    @service pricingApi;

    queryParams = { page: { refreshModel: true }, q: { refreshModel: true }, stale: { refreshModel: true }, sort: { refreshModel: true } };

    async model({ page, q, stale, sort }) {
        const parent = this.modelFor('profiles.details');
        const query = { profile: parent.key, page: page ?? 1 };
        if (q) {
            query.q = q;
        }
        if (stale) {
            query.stale = 1;
        }
        if (sort === '-name') {
            query.sort = sort;
        }
        const customers = await this.pricingApi.get('admin/price-lists', query);

        return { ...parent, customers, q, stale, sort };
    }
}
