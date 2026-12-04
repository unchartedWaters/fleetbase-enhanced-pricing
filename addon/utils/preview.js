// The quote preview takes a distance in the profile's unit; the server takes whole meters.

const METERS_PER_MILE = 1609.344;

export function distanceToMeters(input, unit) {
    const error = 'extended-service-rates.console.input.distance-invalid';
    const text = String(input ?? '').trim();
    if (text === '') {
        return { value: null };
    }
    if (unit === 'mi') {
        if (!/^(\d+(\.\d+)?|\.\d+)$/.test(text)) {
            return { error };
        }
        const meters = Math.round(Number(text) * METERS_PER_MILE);

        return Number.isSafeInteger(meters) ? { value: meters } : { error };
    }
    const match = /^(\d*)(?:\.(\d{1,3}))?$/.exec(text);
    if (!match || (match[1] === '' && match[2] === undefined)) {
        return { error };
    }
    const meters = Number(`${match[1] || '0'}${(match[2] ?? '').padEnd(3, '0')}`);

    return Number.isSafeInteger(meters) ? { value: meters } : { error };
}

export const WEIGHT_UNITS = ['kg', 'g', 'lb', 'oz'];

// The unit a sample entity's weight is typed in: the unit of the profile's first parcel fee
// measured in weight (a volume fee's cm3 is no weight unit), else kg.
export function defaultWeightUnit(definition) {
    const fee = (definition?.fees ?? []).find((item) => item.kind === 'parcel' && WEIGHT_UNITS.includes(item.unit));

    return fee ? fee.unit : 'kg';
}
