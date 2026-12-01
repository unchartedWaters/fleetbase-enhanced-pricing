import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { action, set } from '@ember/object';
import { addObserver, removeObserver } from '@ember/object/observers';
import { registerDestructor } from '@ember/destroyable';
import { inject as service } from '@ember/service';

// The extension's inputs on the order form's details panel (registry
// fleet-ops:component:order:form:details, which passes @order). They are stored in
// order.meta.extended_service_rates = { service_rate, row, attributes }, which the order and
// service-quotes/preliminary requests already carry as `meta`. The panel renders only when the
// company has the extension enabled, and removes the entry when it does not.
export default class OrderFormExtendedServiceRatesInputsComponent extends Component {
    @service pricingApi;

    @tracked options = null;
    @tracked serviceRate = '';
    @tracked row = '';
    @tracked attributes = {};

    #customer;
    #load = 0;

    constructor() {
        super(...arguments);
        this.#customer = this.customerUuid;
        // shortcut: an observer, because no render-modifier dependency is installed to react to the customer changing; swap for one if added
        // eslint-disable-next-line ember/no-observers
        addObserver(this.args.order, 'customer_uuid', this, this.customerChanged);
        registerDestructor(this, () => removeObserver(this.args.order, 'customer_uuid', this, this.customerChanged));
        this.load();
    }

    get customerUuid() {
        const { order } = this.args;

        return order?.customer_uuid ?? order?.customer?.uuid ?? null;
    }

    get enabled() {
        return this.options?.enabled === true;
    }

    get serviceRates() {
        return this.options?.service_rates ?? [];
    }

    get rows() {
        return this.options?.rows ?? [];
    }

    get optionAttributes() {
        return this.options?.attributes ?? [];
    }

    // The latest answer wins when the customer changes while a request is out.
    async load() {
        const load = ++this.#load;
        let options = null;
        try {
            options = await this.pricingApi.orderFormOptions(this.customerUuid);
        } catch {
            // shortcut: a failed request hides the panel without a message, add one if support asks
        }
        if (load !== this.#load || this.isDestroying || this.isDestroyed) {
            return;
        }
        this.options = options;
        if (this.options?.enabled !== true) {
            this.serviceRate = this.row = '';
            this.attributes = {};
        } else {
            const keys = this.serviceRates.map((rate) => rate.key);
            if (!keys.includes(this.serviceRate)) {
                this.serviceRate = keys.length === 1 ? keys[0] : '';
            }
            if (!this.rows.some((row) => row.uuid === this.row)) {
                this.row = '';
            }
        }
        this.write();
    }

    customerChanged() {
        if (this.customerUuid !== this.#customer) {
            this.#customer = this.customerUuid;
            this.load();
        }
    }

    write() {
        const { order } = this.args;
        if (!order) {
            return;
        }
        if (!order.meta || typeof order.meta !== 'object') {
            set(order, 'meta', {});
        }
        const entry = this.enabled && this.serviceRate !== '' ? { service_rate: this.serviceRate, row: this.row || null, attributes: { ...this.attributes } } : undefined;
        set(order.meta, 'extended_service_rates', entry);
    }

    @action setServiceRate(event) {
        this.serviceRate = event.target.value;
        this.write();
    }

    @action setRow(event) {
        this.row = event.target.value;
        this.write();
    }

    @action setAttribute(attribute, event) {
        const { value } = event.target;
        const next = { ...this.attributes };
        if (value === '') {
            delete next[attribute.key];
        } else {
            next[attribute.key] = attribute.type === 'number' ? Number(value) : value;
        }
        this.attributes = next;
        this.write();
    }
}
