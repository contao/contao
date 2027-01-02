import { Controller } from '@hotwired/stimulus';
import * as Modal from '../modules/modal';

export default class extends Controller {
    static values = {
        title: String,
        query: String,
    };

    open() {
        const url = new URL(this.element.href);

        for (const [name, value] of new URLSearchParams(this.queryValue)) {
            url.searchParams.set(name, value);
        }

        Modal.open({ title: this.titleValue, url });
    }

    dcapicker(e) {
        const input = document.getElementById(`ctrl_${this.element.id.substring(3)}`);

        if (!input) {
            return;
        }

        e.preventDefault();

        Modal.open({
            title: this.titleValue,
            url: `${this.element.href}&value=${encodeURIComponent(input.value)}`,
            list: 'tl_listing',
            callback: (_table, values) => {
                input.value = values.join(',');
                input.dispatchEvent(new Event('change', { bubbles: true }));
            },
        });
    }
}
