import Controller from '@ember/controller';
import { inject as service } from '@ember/service';
import { route } from '../utils/route-names';

export default class ApplicationController extends Controller {
    @service intl;

    get navigationItems() {
        return [
            {
                label: this.intl.t('extended-service-rates.console.nav.profiles'),
                description: this.intl.t('extended-service-rates.console.nav.profiles-help'),
                icon: 'tags',
                route: route('profiles.index'),
                keywords: ['pricing', 'rate lists', 'versions', 'customers', 'subtotal fees'],
            },
            {
                label: this.intl.t('extended-service-rates.console.nav.preview'),
                description: this.intl.t('extended-service-rates.console.nav.preview-help'),
                icon: 'calculator',
                route: route('preview'),
                keywords: ['quote', 'price', 'test'],
            },
        ];
    }
}
