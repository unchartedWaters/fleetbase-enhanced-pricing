import { module, test } from 'qunit';
import { setupTest } from 'dummy/tests/helpers';
import extension from '@unchartedwaters/extended-service-rates-engine/extension';
import { MenuItem } from '@fleetbase/ember-core/contracts';

module('Unit | extension', (hooks) => {
    setupTest(hooks);

    test("setupExtension registers the header item under the extension's own id", (assert) => {
        const calls = [];
        const menu = {
            registerHeaderMenuItem: (item) => calls.push(['header', item]),
            registerAdminMenuPanel: () => calls.push(['admin-panel']),
            registerSettingsMenuItem: () => calls.push(['settings-item']),
        };
        const registry = { registerRenderableComponent: (name, component) => calls.push(['component', name, component]) };
        const universe = { getService: (name) => ({ 'universe/menu-service': menu, registry })[name] ?? null };

        extension.setupExtension({ lookup: () => null }, universe);

        assert.strictEqual(calls.length, 3, 'the header item, the order form inputs and the order details card');
        const [kind, item] = calls[0];
        assert.strictEqual(kind, 'header');
        assert.true(item instanceof MenuItem);
        // The header shows the item only to users who can "{id} see extension".
        assert.strictEqual(item.id, 'extended-service-rates');
        assert.strictEqual(item.route, 'console.extended-service-rates');
        assert.deepEqual(
            item.shortcuts.map((shortcut) => shortcut.route),
            ['console.extended-service-rates.profiles', 'console.extended-service-rates.preview']
        );
    });

    test('the order form inputs are registered on the order form details registry', (assert) => {
        const calls = [];
        const menu = { registerHeaderMenuItem: () => {} };
        const registry = { registerRenderableComponent: (name, component) => calls.push([name, component]) };
        const universe = { getService: (name) => (name === 'registry' ? registry : menu) };

        extension.setupExtension({ lookup: () => null }, universe);

        assert.strictEqual(calls[0][0], 'fleet-ops:component:order:form:details');
        assert.strictEqual(calls[0][1].path, 'order-form/extended-service-rates-inputs');
    });

    test('the pricing card is registered on the order details after-details registry', (assert) => {
        const calls = [];
        const menu = { registerHeaderMenuItem: () => {} };
        const registry = { registerRenderableComponent: (name, component) => calls.push([name, component]) };
        const universe = { getService: (name) => (name === 'registry' ? registry : menu) };

        extension.setupExtension({ lookup: () => null }, universe);

        assert.strictEqual(calls[1][0], 'fleet-ops:component:order:details:after-details');
        assert.strictEqual(calls[1][1].path, 'order-details/extended-service-rates-pricing');
    });
});
