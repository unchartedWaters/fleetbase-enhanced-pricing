import { module, test } from 'qunit';
import { render } from '@ember/test-helpers';
import Service from '@ember/service';
import { hbs } from 'ember-cli-htmlbars';
import { setupEngineRenderingTest } from 'dummy/tests/helpers/engine';

module('Integration | Component | navigation/redirect-to-admin', (hooks) => {
    setupEngineRenderingTest(hooks);

    test("replaces the Fleet-Ops sidebar's virtual page with the extension's page", async function (assert) {
        const calls = [];
        this.owner.register(
            'service:host-router',
            class extends Service {
                replaceWith(...args) {
                    calls.push(args);
                }
            }
        );

        await render(hbs`<Navigation::RedirectToAdmin />`);

        // replaceWith, so Back does not return to the virtual page and bounce forward again.
        assert.deepEqual(calls, [['console.extended-service-rates']]);
    });
});
