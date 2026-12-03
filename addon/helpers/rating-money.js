import { helper } from '@ember/component/helper';
import { formatMoney } from '../utils/money';

export default helper(function ratingMoney([amount, currency]) {
    return formatMoney(amount, currency);
});
