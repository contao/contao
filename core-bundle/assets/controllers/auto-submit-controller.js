import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    submit({ currentTarget: { form } }) {
        const button = Object.assign(document.createElement('button'), {
            name: 'SUBMIT_TYPE',
            value: 'auto', // Skip empty mandatory fields on the server (see #4077)
            formNoValidate: true, // Skip empty mandatory fields in the browser
            hidden: true,
        });

        form.append(button);
        form.requestSubmit(button);
        button.remove();
    }
}
