import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { formatMoney, formatValue } from '../../utils/money';

// One customer of a profile. Overrides are read-only (they change only through a loader); each is
// shown in its unit next to the profile's own value and the dated change in effect. Each price list's
// rows are shown with money columns in the profile's currency, and edited in a grid per price table.
export default class PricingCustomerDetailsComponent extends Component {
    @service pricingApi;

    @tracked newPriceList = '';
    @tracked priceListProblems = [];
    @tracked priceListRefusal = null;

    get tables() {
        return this.args.customer?.profile?.tables ?? [];
    }

    // A price list is made by saving its first table with no rows; the grids then fill it.
    @action async addPriceList() {
        const label = this.newPriceList.trim();
        if (label === '' || this.tables.length === 0) {
            return;
        }
        this.priceListProblems = [];
        this.priceListRefusal = null;
        try {
            await this.pricingApi.put(`admin/price-lists/${this.pricingApi.segment(this.args.customer.uuid)}/rows`, {
                price_list: label,
                table: this.tables[0].key,
                rows: [],
                replace: true,
            });
            this.newPriceList = '';
            await this.args.onChanged?.();
        } catch (refusal) {
            this.priceListProblems = refusal.problems ?? [];
            this.priceListRefusal = refusal.problems?.length ? null : refusal;
        }
    }

    @action typePriceList(event) {
        this.newPriceList = event.target.value;
    }

    get currency() {
        return this.args.customer?.profile?.currency;
    }

    get overrides() {
        return (this.args.customer?.overrides ?? []).map((override) => ({
            path: override.path,
            value: formatValue(override.path, override.value, this.currency),
            default: override.default === null || override.default === undefined ? null : formatValue(override.path, override.default, this.currency),
            change: override.change ? { value: formatValue(override.path, override.change.value, this.currency), from: override.change.effective_from } : null,
        }));
    }

    get priceLists() {
        const columns = this.args.customer?.profile?.columns ?? {};
        const names = Object.fromEntries(this.tables.flatMap((table) => table.columns.filter((column) => column.name).map((column) => [`${table.key}.${column.key}`, column.name])));

        return (this.args.customer?.price_lists ?? []).map((priceList) => ({
            ...priceList,
            rows: priceList.rows.map((row) => ({
                ...row,
                key: row.key_values.join(' · '),
                cells: Object.entries(row.values ?? {}).map(([column, value]) => ({
                    column,
                    name: names[`${row.table_key}.${column}`] ?? column,
                    value: columns[row.table_key]?.[column] === 'money' && Number.isInteger(value) ? formatMoney(value, this.currency) : value === null ? '' : String(value),
                })),
            })),
        }));
    }
}
