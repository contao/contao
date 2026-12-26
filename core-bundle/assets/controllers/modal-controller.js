import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['title', 'body', 'iframe', 'footer', 'apply'];

    static values = {
        title: String,
        url: String,
        content: String,
        list: String,
        dismissible: Boolean,
    };

    connect() {
        this.element.setAttribute('aria-label', this.titleValue);
        this.titleTarget.textContent = this.titleValue;
        this.footerTarget.hidden = !this.hasListValue;

        if (this.hasUrlValue) {
            this.iframeTarget.title = this.titleValue;
            this.iframeTarget.src = this.urlValue;
        } else {
            this.bodyTarget.replaceChildren(document.createRange().createContextualFragment(this.contentValue));
        }

        this.element.showModal();
        this.#dispatchLegacyEvent('show');
    }

    close() {
        this.element.close();
    }

    dismiss({ target }) {
        if (this.dismissibleValue && target === this.element) {
            this.close();
        }
    }

    async remove() {
        this.#dispatchLegacyEvent('hide');

        await Promise.allSettled(this.element.getAnimations().map((animation) => animation.finished));

        this.element.remove();
    }

    iframeLoaded() {
        const { contentDocument } = this.iframeTarget;

        this.#updateApplyButton();

        // Actions cannot listen to events inside an iframe
        contentDocument?.addEventListener('turbo:load', () => this.#updateApplyButton());
        contentDocument?.addEventListener('keydown', (event) => this.#closeOnEscape(event));
    }

    apply() {
        const list = this.iframeTarget.contentDocument.getElementById(this.listValue);

        if (!list) {
            return;
        }

        this.close();

        this.dispatch('apply', {
            detail: {
                table: list.dataset.table,
                values: this.#getValues(list),
            },
        });
    }

    /**
     * @deprecated Deprecated since Contao 6.1, to be removed in Contao 7.
     */
    #dispatchLegacyEvent(name) {
        if (this.hasListValue) {
            document.dispatchEvent(new CustomEvent(`contao--simple-modal:${name}`));
        }
    }

    #getValues(list) {
        const values = new Set(JSON.parse(list.dataset.pickerValue || '[]'));

        for (const input of list.querySelectorAll('input:not([id^="check_all_"], [id^="reset_"])')) {
            if (input.checked) {
                values.add(input.value);
            } else {
                values.delete(input.value);
            }
        }

        return [...values];
    }

    #updateApplyButton() {
        const { contentDocument } = this.iframeTarget;
        const isSelectMode = contentDocument?.location.search.includes('act=select');
        const hasOptions = contentDocument?.querySelector('.tl_tree_checkbox, .tl_tree_radio');

        this.applyTarget.disabled = isSelectMode || !hasOptions;
    }

    #closeOnEscape(event) {
        const hasOpenDialog = this.iframeTarget.contentDocument.querySelector('dialog[open]');

        if (event.key === 'Escape' && !event.defaultPrevented && !hasOpenDialog) {
            this.close();
        }
    }
}
