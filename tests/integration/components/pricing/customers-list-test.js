import { module, test } from 'qunit';
import { render, click, fillIn, triggerKeyEvent } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import { setupEngineRenderingTest, fixture } from 'dummy/tests/helpers/engine';

module('Integration | Component | pricing/customers-list', (hooks) => {
    setupEngineRenderingTest(hooks);

    test('each customer shows its overrides, rate lists and whether it is stale', async function (assert) {
        this.page = fixture('customers');
        this.page.customers[1].problems = [{ path: 'fees.heavy.minimum', key: 'extended-service-rates.profile.unknown-override', params: { path: 'fees.heavy.minimum' } }];
        this.opened = [];
        this.open = (uuid) => this.opened.push(uuid);

        await render(hbs`<Pricing::CustomersList @page={{this.page}} @onOpen={{this.open}} />`);

        const [first, second] = this.page.customers;
        assert.dom(`[data-test-customer="${first.uuid}"]`).includesText('Customer a 1');
        assert.dom(`[data-test-customer="${first.uuid}"] [data-test-overrides]`).hasText('2');
        assert.dom(`[data-test-customer="${first.uuid}"] [data-test-rate-lists]`).hasText('1');
        assert.dom(`[data-test-customer="${first.uuid}"] [data-test-stale]`).doesNotExist();
        assert.dom(`[data-test-customer="${second.uuid}"] [data-test-stale]`).hasText('Needs attention');

        await click(`[data-test-customer="${first.uuid}"] [data-test-open]`);

        assert.deepEqual(this.opened, [first.uuid]);
    });

    test('a customer on the default profile is badged', async function (assert) {
        this.page = fixture('customers');
        this.page.customers[0].uses_default = true;

        await render(hbs`<Pricing::CustomersList @page={{this.page}} />`);

        const [first, second] = this.page.customers;
        assert.dom(`[data-test-customer="${first.uuid}"] [data-test-default-profile]`).hasText('Default profile');
        assert.dom(`[data-test-customer="${second.uuid}"] [data-test-default-profile]`).doesNotExist();
    });

    test('a long list is paged', async function (assert) {
        this.page = { ...fixture('customers'), total: 120, page: 2, per_page: 50 };
        this.pages = [];
        this.go = (page) => this.pages.push(page);

        await render(hbs`<Pricing::CustomersList @page={{this.page}} @onPage={{this.go}} />`);

        assert.dom('[data-test-paging]').includesText('51–100 of 120');
        await click('[data-test-next]');
        await click('[data-test-previous]');

        assert.deepEqual(this.pages, [3, 1]);
    });

    test('a search applies after typing stops, or on Enter, and a filter and the sort apply at once', async function (assert) {
        this.page = fixture('customers');
        this.changes = [];
        this.filter = (changes) => this.changes.push(changes);

        await render(hbs`<Pricing::CustomersList @page={{this.page}} @onFilter={{this.filter}} @sort="name" />`);
        await fillIn('[data-test-search]', ' ann ');
        // Typed, and Enter before the delay ends: it applies once, at once.
        this.element.querySelector('[data-test-search]').value = 'bob';
        this.element.querySelector('[data-test-search]').dispatchEvent(new Event('input'));
        await triggerKeyEvent('[data-test-search]', 'keydown', 'Enter');
        await click('[data-test-stale-only]');
        await click('[data-test-sort]');

        assert.deepEqual(this.changes, [{ q: 'ann' }, { q: 'bob' }, { stale: true }, { sort: '-name' }]);
    });

    test('a page past the last still has its paging and a way back', async function (assert) {
        this.page = { customers: [], total: 120, page: 9, per_page: 50 };
        this.pages = [];
        this.go = (page) => this.pages.push(page);

        await render(hbs`<Pricing::CustomersList @page={{this.page}} @onPage={{this.go}} />`);

        assert.dom('[data-test-past-end]').exists();
        assert.dom('[data-test-previous]').hasAttribute('aria-label', 'Previous page');
        assert.dom('[data-test-next]').hasAttribute('aria-label', 'Next page');
        await click('[data-test-first]');
        assert.deepEqual(this.pages, [1]);
    });

    test('no match for a filter says so, with no paging', async function (assert) {
        this.page = { customers: [], total: 0, page: 1, per_page: 50 };

        await render(hbs`<Pricing::CustomersList @page={{this.page}} @query="zed" />`);

        assert.dom('[data-test-empty]').hasText('No customers match.');
        assert.dom('[data-test-paging]').doesNotExist();
    });
});
