import { helper } from '@ember/component/helper';
import { formatPercent } from '../utils/money';

export default helper(function ratingPercent([points]) {
    return formatPercent(points);
});
