import { setupRenderingTest } from 'dummy/tests/helpers';
import fixtures from 'dummy/tests/helpers/console-fixtures';

// The engine's components resolve inside the engine. A rendering test runs in the dummy app, so
// it registers the extension's own components, helpers and services there, as the engine would.
// The engine's namespace also holds the components its addons re-export; those are left alone.
const PREFIX = '@unchartedwaters/extended-service-rates-engine/';
const TYPES = {
    'components/rating/': 'component:rating/',
    'components/order-form/': 'component:order-form/',
    'components/order-details/': 'component:order-details/',
    'components/navigation/': 'component:navigation/',
    'helpers/rating-': 'helper:rating-',
    'services/rating-': 'service:rating-',
};

export function setupEngineRenderingTest(hooks) {
    setupRenderingTest(hooks);

    hooks.beforeEach(function () {
        for (const name of Object.keys(window.requirejs.entries)) {
            for (const [folder, type] of Object.entries(TYPES)) {
                const start = `${PREFIX}${folder}`;
                if (name.startsWith(start)) {
                    this.owner.register(`${type}${name.slice(start.length)}`, window.require(name).default);
                }
            }
        }
    });
}

// A deep copy, so a test can change a fixture without changing it for the next test.
export function fixture(name) {
    return JSON.parse(JSON.stringify(fixtures[name]));
}
