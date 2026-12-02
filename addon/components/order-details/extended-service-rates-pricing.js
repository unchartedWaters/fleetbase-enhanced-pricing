import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';

// The card on the order details page (registry fleet-ops:component:order:details:after-details,
// which passes @resource, the order) showing how the extension priced the order. The server's
// answer (GET admin/orders/{order}/pricing) is { status: priced|failed|skipped|none, quote, problem,
// profile }; "none" renders nothing. A failed read shows its reason with a button to read again,
// except for a user without the extension's permissions, who just has no card.
export default class OrderDetailsExtendedServiceRatesPricingComponent extends Component {
    @service pricingApi;

    @tracked pricing = null;
    @tracked refusal = null;
    @tracked failure = null;
    @tracked retrying = false;

    constructor(owner, args) {
        super(owner, args);
        this.load();
    }

    get orderId() {
        const { resource } = this.args;

        return resource?.uuid ?? resource?.id ?? null;
    }

    get status() {
        return this.pricing?.status ?? 'none';
    }

    get visible() {
        return this.failure !== null || ['priced', 'failed', 'skipped'].includes(this.status);
    }

    // A skip because pricing is off or no profile is chosen can be fixed and retried; the other
    // reasons (already purchased, unsupported customer) can't. The reason is the last segment of
    // the problem's key.
    get canRetry() {
        const reason = String(this.pricing?.problem?.key ?? '')
            .split('.')
            .pop();

        return this.status === 'failed' || (this.status === 'skipped' && ['disabled', 'no-profile'].includes(reason));
    }

    @action async load() {
        this.failure = null;
        try {
            this.pricing = await this.pricingApi.orderPricing(this.orderId);
        } catch (refusal) {
            this.failure = refusal?.refused === 'forbidden' ? null : refusal;
        }
    }

    @action async retry() {
        if (this.retrying) {
            return;
        }
        this.retrying = true;
        this.refusal = null;
        try {
            this.pricing = await this.pricingApi.retryOrderPricing(this.orderId);
        } catch (refusal) {
            this.refusal = refusal;
        } finally {
            this.retrying = false;
        }
    }
}
