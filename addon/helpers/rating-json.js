import { helper } from '@ember/component/helper';

export default helper(function ratingJson([value]) {
    return value === undefined ? '' : JSON.stringify(value);
});
