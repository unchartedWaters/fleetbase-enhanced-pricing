import { MenuItem, ExtensionComponent } from '@fleetbase/ember-core/contracts';

const SERVICE_RATE_WRITES = ['create', 'update', 'delete'].map((action) => `fleet-ops ${action} service-rate`);

// The console's header item for the admin page. Its id is the extension's name, because the
// header shows an item only to users who can "{id} see extension" (ember-ui smart-nav-menu), and
// the extension's permissions are named extended-service-rates (server/src/Auth/Schemas). The Fleet-Ops
// sidebar item, the order form inputs and the order details card are registered below.
export default {
    setupExtension(app, universe) {
        const menuService = universe.getService('universe/menu-service');

        menuService.registerHeaderMenuItem(
            new MenuItem({
                id: 'extended-service-rates',
                slug: 'extended-service-rates',
                title: 'Extended Service Rates',
                route: 'console.extended-service-rates',
                icon: 'tags',
                priority: 5,
                description: 'Profiles, customer rate lists and overrides, subtotal fees and quote previews.',
                shortcuts: [
                    { id: 'extended-service-rates-profiles', title: 'Profiles', icon: 'tags', route: 'console.extended-service-rates.profiles' },
                    { id: 'extended-service-rates-preview', title: 'Quote preview', icon: 'calculator', route: 'console.extended-service-rates.preview' },
                ],
            })
        );

        // Next to Fleet-Ops' own Service Rates in its Operations sidebar. Its priority is 4 and the
        // sidebar sorts ascending. Fleet-Ops opens a registered item as a component, so this one
        // forwards to the page above.
        const sidebarItem = new MenuItem({
            id: 'extended-service-rates',
            slug: 'extended-service-rates',
            title: 'Extended Service Rates',
            section: 'operations',
            icon: 'tags',
            priority: 5,
            component: new ExtensionComponent('@unchartedwaters/extended-service-rates-engine', 'navigation/redirect-to-admin'),
        });
        // Fleet-Ops checks one permission per sidebar item, but the server lets in whoever may create,
        // update or delete Service Rates (server/src/Support/Authorizer). Fleet-Ops reads this when it
        // builds the sidebar: name one of the three the user holds (its ability check also accepts the
        // wildcards).
        Object.defineProperty(sidebarItem, 'permission', {
            enumerable: true,
            get: () => SERVICE_RATE_WRITES.find((permission) => app.lookup?.('service:abilities')?.can(permission)) ?? SERVICE_RATE_WRITES[1],
        });
        menuService.registerMenuItem('engine:fleet-ops', sidebarItem);

        // The inputs on the order form (the component receives @order).
        universe
            .getService('registry')
            .registerRenderableComponent(
                'fleet-ops:component:order:form:details',
                new ExtensionComponent('@unchartedwaters/extended-service-rates-engine', 'order-form/extended-service-rates-inputs')
            );

        // The rating card on the order details page (the component receives @resource, the order).
        universe
            .getService('registry')
            .registerRenderableComponent(
                'fleet-ops:component:order:details:after-details',
                new ExtensionComponent('@unchartedwaters/extended-service-rates-engine', 'order-details/extended-service-rates-rating')
            );
    },
};
