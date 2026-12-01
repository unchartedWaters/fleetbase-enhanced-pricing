// The engine is mounted at console.extended-service-rates (package.json, fleetbase.route). Transitions
// go through the host router, so they use the full route name.
export const ROOT = 'console.extended-service-rates';

export function route(name) {
    return `${ROOT}.${name}`;
}
