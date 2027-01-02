import { Controller } from '@hotwired/stimulus';
import * as Modal from '../modules/modal';
import { request } from '../modules/request';

export default class extends Controller {
    static targets = ['input', 'button'];

    static values = {
        title: String,
        query: String,
        reloadAction: String,
    };

    open() {
        const url = new URL(this.element.href);

        for (const [name, value] of new URLSearchParams(this.queryValue)) {
            url.searchParams.set(name, value);
        }

        Modal.open({ title: this.titleValue, url });
    }

    pick() {
        if (this.#isBusy) {
            return;
        }

        Modal.open({
            title: this.titleValue,
            url: `${this.buttonTarget.href}${encodeURIComponent(this.inputTarget.value)}`,
            list: 'tl_listing',
            callback: (_table, values) => this.#reloadWidget(values),
        });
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

    buttonTargetConnected(button) {
        button.removeAttribute('aria-busy');
    }

    get #isBusy() {
        return this.buttonTarget.ariaBusy === 'true';
    }

    #setBusy(state) {
        this.buttonTarget.setAttribute('aria-busy', String(state));
    }

    async #reloadWidget(values) {
        const html = await this.#fetchWidget(values);

        if (html === null) {
            return;
        }

        const widget = document.createRange().createContextualFragment(html);
        const input = widget.querySelector(`[data-${this.identifier}-target="input"]`);
        const button = widget.querySelector(`[data-${this.identifier}-target="button"]`);
        const hasFocus = document.activeElement === this.buttonTarget;

        this.element.replaceWith(widget);

        if (button) {
            if (hasFocus) {
                button.focus();
            }

            this.dispatch('reload', { target: button });
        }

        setTimeout(() => input?.dispatchEvent(new Event('change', { bubbles: true })));
    }

    async #fetchWidget(values) {
        this.#setBusy(true);

        try {
            const response = await request(window.location.href, {
                params: {
                    action: this.reloadActionValue,
                    name: this.inputTarget.name,
                    value: values.join('\t'),
                },
            });

            return response?.ok ? await response.text() : null;
        } catch {
            return null;
        } finally {
            this.#setBusy(false);
        }
    }
}
