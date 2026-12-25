import { Controller } from '@hotwired/stimulus';

const submitType = { type: 'hidden', name: 'SUBMIT_TYPE', value: 'auto' };

export default class extends Controller {
    static targets = ['input'];

    submit({ target }) {
        if (!this.inputTargets.includes(target)) {
            return;
        }

        window.dispatchEvent(new Event('store-scroll-offset'));

        target.form.append(Object.assign(document.createElement('input'), submitType));
        target.form.noValidate = true;
        target.form.requestSubmit();
    }
}
