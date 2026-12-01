import { MenuItem, ExtensionComponent } from '@fleetbase/ember-core/contracts';

// The console's header item for the admin page. Its id is the extension's name, because the
// header shows an item only to users who can "{id} see extension" (ember-ui smart-nav-menu), and
// the extension's permissions are named extended-service-rates (server/src/Auth/Schemas). The order
// form inputs and the order details card are registered below.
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

        // The inputs on the order form (the component receives @order).
        universe
            .getService('registry')
            .registerRenderableComponent(
                'fleet-ops:component:order:form:details',
                new ExtensionComponent('@unchartedwaters/extended-service-rates-engine', 'order-form/extended-service-rates-inputs')
            );

        // The pricing card on the order details page (the component receives @resource, the order).
        universe
            .getService('registry')
            .registerRenderableComponent(
                'fleet-ops:component:order:details:after-details',
                new ExtensionComponent('@unchartedwaters/extended-service-rates-engine', 'order-details/extended-service-rates-pricing')
            );
    },
};
