import { Controller } from '@hotwired/stimulus';
import { cache } from '@hotwired/turbo';
import { request } from '../modules/request';

export default class extends Controller {
    static values = {
        rowIcon: Boolean,
    };

    async toggle() {
        if (this.#isBusy) {
            return;
        }

        if (await this.#storeState()) {
            this.#setState(!this.#isEnabled);
        }
    }

    async #storeState() {
        this.#setBusy(true);
        cache.clear();
        cache.exemptPageFromCache();

        try {
            const response = await request(this.element.href, { followRedirects: false });

            return response !== null && response.status < 400;
        } catch {
            return false;
        } finally {
            this.#setBusy(false);
            cache.resetCacheControl();
        }
    }

    get #isBusy() {
        return this.element.ariaBusy === 'true';
    }

    get #isEnabled() {
        return this.element.querySelector('img').dataset.state === '1';
    }

    get #operations() {
        const href = CSS.escape(this.element.getAttribute('href'));

        return this.element
            .closest('.operations')
            .querySelectorAll(`[data-controller~="${this.identifier}"][href="${href}"]`);
    }

    #setBusy(state) {
        for (const operation of this.#operations) {
            operation.setAttribute('aria-busy', String(state));
        }
    }

    #setState(state) {
        for (const operation of this.#operations) {
            this.#updateImages(operation, state);
            this.#updateTexts(operation, state);
        }

        if (this.rowIconValue) {
            this.#updateRow(state);
        }
    }

    #updateImages(operation, state) {
        for (const image of operation.querySelectorAll('img')) {
            this.#setIcon(image, state);
            image.dataset.state = state ? '1' : '0';

            if (image.alt) {
                image.alt = state ? image.dataset.alt : image.dataset.altDisabled;
            }
        }
    }

    #updateTexts(operation, state) {
        const title = state ? operation.dataset.title : operation.dataset.titleDisabled;
        const label = state ? operation.dataset.label : operation.dataset.labelDisabled;

        if (operation.title && title) {
            operation.title = title;
        }

        this.#setLabel(operation, label || title);
    }

    #setLabel(operation, label) {
        const textNode = Array.from(operation.childNodes).find(
            (node) => node.nodeType === Node.TEXT_NODE && node.nodeValue.trim(),
        );

        if (textNode && label) {
            textNode.nodeValue = label;
        }
    }

    #updateRow(state) {
        const row = this.element.closest('.tl_right, .tl_content_right, td')?.parentElement;

        if (!row) {
            return;
        }

        for (const image of row.querySelectorAll('.tl_left img')) {
            this.#setIcon(image, state);
        }

        for (const el of row.querySelectorAll('.list_icon[data-icon], .list_icon_new[data-icon]')) {
            el.style.backgroundImage = `url("${this.#getIcon(el, state)}")`;
        }

        for (const el of row.querySelectorAll('.cte_type')) {
            el.classList.toggle('published', state);
            el.classList.toggle('unpublished', !state);
        }
    }

    #getIcon(el, state) {
        return state ? el.dataset.icon : el.dataset.iconDisabled;
    }

    #setIcon(image, state) {
        const icon = this.#getIcon(image, state);

        if (icon) {
            image.src = icon.includes('/') ? icon : new URL(icon, image.src).href;
        }
    }
}
