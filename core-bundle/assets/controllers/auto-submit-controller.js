import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    #isAutoSubmit = false;

    submit() {
        this.#isAutoSubmit = true; // Skip empty mandatory fields on the server (see #4077)
        this.element.noValidate = true; // Skip empty mandatory fields in the browser
        this.element.requestSubmit();
    }

    addSubmitType({ formData }) {
        if (this.#isAutoSubmit) {
            formData.set('SUBMIT_TYPE', 'auto');
        }
    }
}
