import { MenuItem, ExtensionComponent } from '@fleetbase/ember-core/contracts';

// The console's header item for the admin page. Its id is the extension's name, because the
// header shows an item only to users who can "{id} see extension" (ember-ui smart-nav-menu), and
// the extension's permissions are named extended-service-rates (server/src/Auth/Schemas). The order
// form inputs are registered below; the order details panel arrives later.
export default {
    setupExtension(app, universe) {
        const menuService = universe.getService('universe/menu-service');

        menuService.registerHeaderMenuItem(
            new MenuItem({
                id: 'extended-service-rates',
                slug: 'extended-service-rates',
                title: 'Pricing',
                route: 'console.extended-service-rates',
                icon: 'tags',
                priority: 5,
                description: 'Pricing profiles, customer rate lists and overrides, subtotal fees and quote previews.',
                shortcuts: [
                    { id: 'extended-service-rates-profiles', title: 'Pricing profiles', icon: 'tags', route: 'console.extended-service-rates.profiles' },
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
    },
};
