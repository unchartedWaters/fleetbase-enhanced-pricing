import Controller from '@ember/controller';
import { inject as service } from '@ember/service';
import { action } from '@ember/object';
import { route } from '../../utils/route-names';

export default class ProfilesIndexController extends Controller {
    @service hostRouter;
    @service pricingApi;
    @service notifications;
    @service intl;

    @action async saveSettings(body) {
        await this.pricingApi.saveSettings(body);
        this.notifications.success(this.intl.t('extended-service-rates.settings.saved'));

        return this.hostRouter.refresh();
    }

    @action open(key) {
        return this.hostRouter.transitionTo(route('profiles.details'), key);
    }

    @action create() {
        return this.hostRouter.transitionTo(route('new-profile'));
    }
}
