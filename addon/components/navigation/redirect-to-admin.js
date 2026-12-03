import Component from '@glimmer/component';
import { inject as service } from '@ember/service';
import { ROOT } from '../../utils/route-names';

// Fleet-Ops opens an item that an extension adds to its sidebar as a component inside its own
// page, never as a route of another engine. The Operations item for this extension therefore
// renders this component, which forwards to the extension's page.
export default class NavigationRedirectToAdminComponent extends Component {
    @service hostRouter;

    constructor(owner, args) {
        super(owner, args);
        this.hostRouter.replaceWith(ROOT);
    }
}
