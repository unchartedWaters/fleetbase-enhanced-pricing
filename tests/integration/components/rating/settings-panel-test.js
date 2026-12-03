import { module, test } from 'qunit';
import { render, click, select } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import { setupEngineRenderingTest } from 'dummy/tests/helpers/engine';

module('Integration | Component | rating/settings-panel', (hooks) => {
    setupEngineRenderingTest(hooks);

    hooks.beforeEach(function () {
        this.settings = { default_profile: null, order_rating_enabled: false, profiles: [{ key: 'main', name: 'Main' }] };
        this.saved = [];
        this.save = (body) => {
            this.saved.push(body);

            return this.fail ? Promise.reject({ refused: 'forbidden' }) : Promise.resolve();
        };
    });

    test('automatic rating stays off until a default profile is chosen', async function (assert) {
        await render(hbs`<Rating::SettingsPanel @settings={{this.settings}} @onSave={{this.save}} />`);

        assert.dom('[data-test-rating-enabled]').isDisabled();
        assert.dom('[data-test-choose-first]').exists();

        await select('[data-test-default-profile]', 'main');

        assert.dom('[data-test-rating-enabled]').isNotDisabled();
        assert.dom('[data-test-choose-first]').doesNotExist();
    });

    test('saving sends the chosen profile and the toggle', async function (assert) {
        await render(hbs`<Rating::SettingsPanel @settings={{this.settings}} @onSave={{this.save}} />`);
        await select('[data-test-default-profile]', 'main');
        await click('[data-test-rating-enabled]');
        await click('[data-test-save-settings]');

        assert.deepEqual(this.saved, [{ default_profile: 'main', order_rating_enabled: true }]);
    });

    test('choosing None turns automatic rating off and saves a null profile', async function (assert) {
        this.settings = { ...this.settings, default_profile: 'main', order_rating_enabled: true };

        await render(hbs`<Rating::SettingsPanel @settings={{this.settings}} @onSave={{this.save}} />`);
        assert.dom('[data-test-rating-enabled]').isChecked();
        await select('[data-test-default-profile]', '');
        await click('[data-test-save-settings]');

        assert.deepEqual(this.saved, [{ default_profile: null, order_rating_enabled: false }]);
    });

    test('a refused save is shown', async function (assert) {
        this.fail = true;

        await render(hbs`<Rating::SettingsPanel @settings={{this.settings}} @onSave={{this.save}} />`);
        await click('[data-test-save-settings]');

        assert.dom('[data-test-settings-refusal]').exists();
    });
});
