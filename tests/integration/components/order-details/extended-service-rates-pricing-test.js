import { module, test } from 'qunit';
import { render, click } from '@ember/test-helpers';
import Service from '@ember/service';
import { hbs } from 'ember-cli-htmlbars';
import { setupEngineRenderingTest } from 'dummy/tests/helpers/engine';

const FAILED = { status: 'failed', quote: null, problem: { key: 'extended-service-rates.order.pricing-error', params: {} }, profile: null };
const PRICED = { status: 'priced', quote: { uuid: 'q1', amount: 12550, currency: 'USD' }, problem: null, profile: { key: 'std', version: 3 } };

module('Integration | Component | order-details/extended-service-rates-pricing', (hooks) => {
    setupEngineRenderingTest(hooks);

    hooks.beforeEach(function () {
        this.answer = { status: 'none', quote: null, problem: null, profile: null };
        this.retryAnswer = PRICED;
        this.calls = [];
        const test = this;
        this.owner.register(
            'service:pricing-api',
            class extends Service {
                async orderPricing(id) {
                    test.calls.push(['get', id]);
                    if (test.readError) {
                        const error = test.readError;
                        test.readError = test.readErrorOnce ? null : error;
                        throw error;
                    }

                    return test.answer;
                }

                async retryOrderPricing(id) {
                    test.calls.push(['retry', id]);

                    return test.retryAnswer;
                }
            }
        );
        this.order = { id: 'order_1', uuid: 'uuid-1' };
    });

    test('renders nothing when the order has no pricing', async function (assert) {
        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);

        assert.deepEqual(this.calls, [['get', 'uuid-1']]);
        assert.dom('[data-test-esr-pricing]').doesNotExist();
    });

    test('a priced order shows the total and the profile', async function (assert) {
        this.answer = PRICED;

        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);

        assert.dom('[data-test-esr-pricing-total]').includesText('$125.50');
        assert.dom('[data-test-esr-pricing-profile]').includesText('std').includesText('3');
        assert.dom('[data-test-esr-pricing-retry]').doesNotExist();
    });

    test('a failed order shows the message and retry prices it again', async function (assert) {
        this.answer = FAILED;

        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);

        assert.dom('[data-test-esr-pricing-message]').includesText('could not be priced');
        await click('[data-test-esr-pricing-retry]');

        assert.deepEqual(this.calls, [
            ['get', 'uuid-1'],
            ['retry', 'uuid-1'],
        ]);
        assert.dom('[data-test-esr-pricing-total]').includesText('$125.50');
        assert.dom('[data-test-esr-pricing-retry]').doesNotExist();
    });

    test('a skipped order offers retry only when pricing is off or no profile is chosen', async function (assert) {
        this.answer = { status: 'skipped', quote: null, problem: { key: 'extended-service-rates.order-pricing.no-profile', params: {} }, profile: null };
        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);
        assert.dom('[data-test-esr-pricing-retry]').exists();

        this.answer = { status: 'skipped', quote: null, problem: { key: 'extended-service-rates.order-pricing.already-purchased', params: {} }, profile: null };
        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);
        assert.dom('[data-test-esr-pricing-message]').exists();
        assert.dom('[data-test-esr-pricing-retry]').doesNotExist();
    });

    test('a refused retry shows the refusal', async function (assert) {
        this.answer = FAILED;
        this.retryAnswer = Promise.reject({ refused: 'forbidden' });
        this.retryAnswer.catch(() => {});

        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);
        await click('[data-test-esr-pricing-retry]');

        assert.dom('[data-test-esr-pricing-refusal]').exists();
        assert.dom('[data-test-esr-pricing-retry]').exists();
    });

    test('a failed read shows the reason and reading again recovers', async function (assert) {
        this.readError = { refused: 'error', message: 'offline' };
        this.readErrorOnce = true;
        this.answer = PRICED;

        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);

        assert.dom('[data-test-esr-pricing-failure]').includesText('offline');

        await click('[data-test-esr-pricing-reload]');

        assert.dom('[data-test-esr-pricing-failure]').doesNotExist();
        assert.dom('[data-test-esr-pricing-total]').exists();
    });

    test('a user without permission sees no card, not an error', async function (assert) {
        this.readError = { refused: 'forbidden' };

        await render(hbs`<OrderDetails::ExtendedServiceRatesPricing @resource={{this.order}} />`);

        assert.dom('[data-test-esr-pricing]').doesNotExist();
    });
});
