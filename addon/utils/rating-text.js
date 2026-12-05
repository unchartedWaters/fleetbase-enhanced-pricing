// Words for a stored problem and for a refused request. The slot components on Fleet-Ops pages
// (order form inputs, order rating card) render in the host console, which has none of the engine's
// helpers or components, so they use these functions; the engine's helper and component do too.

// A stored problem or rating failure in words. Its key is under extended-service-rates (profile,
// rating, store, admin); an {expected} detail is a type code and a {kind} detail a kind code,
// each shown with its own text (translations/en-us.yaml).
export function ratingMessage(intl, message) {
    if (!message || typeof message.key !== 'string') {
        return '';
    }
    const params = { ...message.params };
    for (const [name, folder] of [
        ['expected', 'types'],
        ['kind', 'kinds'],
    ]) {
        const key = `extended-service-rates.${folder}.${params[name]}`;
        if (typeof params[name] === 'string' && intl.exists(key)) {
            params[name] = intl.t(key);
        }
    }
    for (const [name, value] of Object.entries(params)) {
        if (value !== null && typeof value === 'object') {
            params[name] = JSON.stringify(value);
        }
    }

    return intl.exists(message.key) ? intl.t(message.key, params) : message.key;
}

// A refusal that isn't about a field, in one line: who may not do this, a record that is gone,
// the problems the server listed, or a failure on the way.
export function refusalText(intl, refusal) {
    const kind = refusal?.refused;
    if (['forbidden', 'unauthenticated', 'not-found'].includes(kind)) {
        return intl.t(`extended-service-rates.console.refused.${kind}`);
    }
    if (refusal?.problems?.length) {
        return refusal.problems.map((problem) => ratingMessage(intl, problem)).join(' ');
    }

    return [intl.t('extended-service-rates.console.refused.error'), refusal?.message].filter(Boolean).join(' ');
}
