import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { action } from '@ember/object';

// Which profile prices every order, and whether orders are priced automatically. Automatic pricing
// needs a default profile, so the toggle stays off until one is chosen.
export default class PricingSettingsPanelComponent extends Component {
    @tracked defaultProfile = this.args.settings?.default_profile ?? '';
    @tracked enabled = Boolean(this.args.settings?.order_pricing_enabled && this.args.settings?.default_profile);
    @tracked saving = false;
    @tracked refusal = null;

    get profiles() {
        return this.args.settings?.profiles ?? [];
    }

    get noProfile() {
        return this.defaultProfile === '';
    }

    @action chooseProfile(event) {
        this.defaultProfile = event.target.value;
        if (this.noProfile) {
            this.enabled = false;
        }
    }

    @action toggleEnabled(event) {
        this.enabled = event.target.checked;
    }

    @action async save() {
        this.saving = true;
        this.refusal = null;
        try {
            await this.args.onSave?.({ default_profile: this.noProfile ? null : this.defaultProfile, order_pricing_enabled: this.enabled });
        } catch (refusal) {
            this.refusal = refusal;
        } finally {
            this.saving = false;
        }
    }
}
