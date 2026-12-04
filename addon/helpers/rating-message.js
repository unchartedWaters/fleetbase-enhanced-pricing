import Helper from '@ember/component/helper';
import { inject as service } from '@ember/service';
import { ratingMessage } from '../utils/rating-text';

export default class RatingMessageHelper extends Helper {
    @service intl;

    compute([message]) {
        return ratingMessage(this.intl, message);
    }
}
