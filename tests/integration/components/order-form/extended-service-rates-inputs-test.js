import { module, test } from 'qunit';
import { render, fillIn, click, settled } from '@ember/test-helpers';
import Service from '@ember/service';
import { set } from '@ember/object';
import { hbs } from 'ember-cli-htmlbars';
import { setupEngineRenderingTest } from 'dummy/tests/helpers/engine';

const OPTIONS = {
    enabled: true,
    service_rates: [
        { key: 'std', name: 'Standard' },
        { key: 'exp', name: 'Express' },
    ],
    rows: [{ uuid: 'row-1', label: 'Calgary to Edmonton' }],
    attributes: [{ key: 'pallets', label: 'Pallets', type: 'number' }],
};

module('Integration | Component | order-form/extended-service-rates-inputs', (hooks) => {
    setupEngineRenderingTest(hooks);

    hooks.beforeEach(function () {
        this.options = OPTIONS;
        this.calls = [];
        const test = this;
        this.owner.register(
            'service:rating-api',
            class extends Service {
                async orderFormOptions(customer) {
                    test.calls.push(customer);
                    if (test.readError) {
                        const error = test.readError;
                        test.readError = test.readErrorOnce ? null : error;
                        throw error;
                    }

                    return test.options;
                }
            }
        );
        this.order = { meta: {}, customer_uuid: 'c1' };
    });

    test('renders nothing when the extension is disabled', async function (assert) {
        this.options = { enabled: false, service_rates: [], rows: [], attributes: [] };

        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);

        assert.dom('[data-test-esr-inputs]').doesNotExist();
        assert.strictEqual(this.order.meta.extended_service_rates, undefined);
    });

    test('writes the meta on change', async function (assert) {
        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);

        assert.deepEqual(this.calls, ['c1']);
        assert.dom('[data-test-esr-row]').exists();
        assert.strictEqual(this.order.meta.extended_service_rates, undefined, 'no service rate chosen yet');

        await fillIn('[data-test-esr-service-rate]', 'exp');
        await fillIn('[data-test-esr-row]', 'row-1');
        await fillIn('[data-test-esr-attribute="pallets"]', '3');

        assert.deepEqual(this.order.meta.extended_service_rates, { service_rate: 'exp', row: 'row-1', attributes: { pallets: 3 } });
    });

    test('blocks saving until one of several service rates is chosen', async function (assert) {
        const rules = {};
        this.owner.register(
            'service:order-creation',
            class extends Service {
                setOrderValidationRule(key, fn) {
                    rules[key] = fn;
                }
                clearOrderValidationRule(key) {
                    delete rules[key];
                }
            }
        );

        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);

        assert.dom('[data-test-esr-service-rate-required]').exists();
        assert.false(rules['extended-service-rates'](this.order), 'save is blocked');

        await fillIn('[data-test-esr-service-rate]', 'exp');

        assert.dom('[data-test-esr-service-rate-required]').doesNotExist();
        assert.true(rules['extended-service-rates'](this.order), 'save is allowed');
    });

    test('does not warn or block with one rate or with pricing off', async function (assert) {
        this.options = { ...OPTIONS, service_rates: [OPTIONS.service_rates[0]] };
        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);
        assert.dom('[data-test-esr-service-rate-required]').doesNotExist();
    });

    test('a single service rate is chosen and its select is hidden', async function (assert) {
        this.options = { ...OPTIONS, service_rates: [OPTIONS.service_rates[0]], rows: [] };

        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);

        assert.dom('[data-test-esr-service-rate]').doesNotExist();
        assert.dom('[data-test-esr-row]').doesNotExist();
        assert.deepEqual(this.order.meta.extended_service_rates, { service_rate: 'std', row: null, attributes: {} });
    });

    test('clears the meta when the panel becomes disabled', async function (assert) {
        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);
        await fillIn('[data-test-esr-service-rate]', 'std');
        assert.ok(this.order.meta.extended_service_rates);

        this.options = { enabled: false, service_rates: [], rows: [], attributes: [] };
        set(this.order, 'customer_uuid', 'c2');
        await settled();

        assert.deepEqual(this.calls, ['c1', 'c2'], 'the options are asked for again when the customer changes');
        assert.dom('[data-test-esr-inputs]').doesNotExist();
        assert.strictEqual(this.order.meta.extended_service_rates, undefined);
    });

    test('a failed request shows the reason and trying again loads the panel', async function (assert) {
        this.readError = { refused: 'error', message: 'offline' };
        this.readErrorOnce = true;

        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);

        assert.dom('[data-test-esr-inputs-failure]').includesText('offline');
        assert.dom('[data-test-esr-inputs]').doesNotExist();

        await click('[data-test-esr-inputs-reload]');

        assert.dom('[data-test-esr-inputs-failure]').doesNotExist();
        assert.dom('[data-test-esr-inputs]').exists();
    });

    test('a user without permission sees no panel, not an error', async function (assert) {
        this.readError = { refused: 'forbidden' };

        await render(hbs`<OrderForm::ExtendedServiceRatesInputs @order={{this.order}} />`);

        assert.dom('[data-test-esr-inputs-failure]').doesNotExist();
        assert.dom('[data-test-esr-inputs]').doesNotExist();
    });
});
