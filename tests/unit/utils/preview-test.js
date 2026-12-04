import { module, test } from 'qunit';
import { distanceToMeters, defaultWeightUnit } from '@unchartedwaters/extended-service-rates-engine/utils/preview';

// The preview takes a distance in the profile's unit and sends whole meters.
module('Unit | Utility | preview', () => {
    test("a distance in the profile's unit becomes whole meters", (assert) => {
        assert.deepEqual(distanceToMeters('12.5', 'km'), { value: 12500 });
        assert.deepEqual(distanceToMeters('0.001', 'km'), { value: 1 });
        assert.deepEqual(distanceToMeters('1', 'mi'), { value: 1609 });
        assert.deepEqual(distanceToMeters('', 'km'), { value: null });
        assert.strictEqual(distanceToMeters('-1', 'km').error, 'extended-service-rates.console.input.distance-invalid');
        assert.strictEqual(distanceToMeters('1.0005', 'km').error, 'extended-service-rates.console.input.distance-invalid');
    });

    test("an entity's weight unit follows the first weight parcel fee, else kg", (assert) => {
        const fee = (unit, basis = 'weight') => ({ kind: 'parcel', unit, basis });

        assert.strictEqual(defaultWeightUnit({ fees: [{ kind: 'peak_hours' }, fee('lb'), fee('kg')] }), 'lb');
        assert.strictEqual(defaultWeightUnit({ fees: [fee('ft3', 'volume'), fee('oz')] }), 'oz', 'a volume fee is no weight unit');
        assert.strictEqual(defaultWeightUnit({ fees: [{ kind: 'peak_hours' }] }), 'kg');
        assert.strictEqual(defaultWeightUnit({}), 'kg');
        assert.strictEqual(defaultWeightUnit(undefined), 'kg');
    });
});
