import { Controller } from '@hotwired/stimulus';
import { cache } from '@hotwired/turbo';
import { request } from '../modules/request';

export default class extends Controller {
    static classes = ['loading'];

    static values = {
        id: String,
        field: String,
    };

    #blockedSubmit = null;

    connect() {
        this.element.setAttribute('aria-controls', this.idValue);
        this.#setState(this.element.checked);
    }

    async toggle() {
        const subpalette = document.getElementById(this.idValue);

        if (subpalette) {
            await this.#toggleSubpalette(subpalette, this.element.checked);
        } else {
            await this.#loadSubpalette();
        }
    }

    preventToggle(event) {
        if (this.#isLoading) {
            event.preventDefault();
        }
    }

    preventSubmit(event) {
        if (this.#isLoading && event.target === this.element.form) {
            event.preventDefault();
            this.#blockedSubmit = event;
        }
    }

    get #isLoading() {
        return this.element.ariaBusy === 'true';
    }

    #setLoading(state) {
        this.element.classList.toggle(this.loadingClass, state);
        this.element.setAttribute('aria-busy', String(state));
    }

    #setState(state) {
        this.element.checked = state;
        this.element.setAttribute('aria-expanded', String(state));
    }

    async #toggleSubpalette(subpalette, state) {
        this.#setState(state);
        this.#updateRequiredFields(subpalette, state);
        subpalette.style.display = state ? '' : 'none';

        const response = await this.#request({ state: state ? 1 : 0 });

        if (response?.ok) {
            this.#updateVersionNumber(this.#createFragment(await response.text()));
        }
    }

    async #loadSubpalette() {
        const html = await this.#fetchSubpalette();

        this.#setState(html !== null);

        if (html !== null) {
            this.#insertSubpalette(this.#createFragment(html));
        }

        this.#resumeSubmit(html !== null);
    }

    #resumeSubmit(isLoaded) {
        const event = this.#blockedSubmit;

        if (!event) {
            return;
        }

        this.#blockedSubmit = null;

        if (!isLoaded || event.submitter) {
            this.#cancelAutoSubmit();
        }

        if (isLoaded) {
            this.#submit(event.submitter);
        }
    }

    #submit(submitter) {
        const { form } = this.element;
        const isDetached = submitter?.isConnected === false;

        if (isDetached) {
            form.append(submitter);
        }

        form.requestSubmit(submitter);

        if (isDetached) {
            submitter.remove();
        }
    }

    #cancelAutoSubmit() {
        const { form } = this.element;

        for (const input of form.querySelectorAll('input[name="SUBMIT_TYPE"]')) {
            input.remove();
        }

        form.noValidate = false;
    }

    async #fetchSubpalette() {
        this.#setLoading(true);
        cache.clear();
        cache.exemptPageFromCache();

        try {
            const response = await this.#request({ load: 1, state: 1 });

            return response?.ok ? await response.text() : null;
        } catch {
            return null;
        } finally {
            this.#setLoading(false);
            cache.resetCacheControl();
        }
    }

    #insertSubpalette(fragment) {
        this.#updateVersionNumber(fragment);

        const subpalette = document.createElement('div');
        subpalette.id = this.idValue;
        subpalette.className = 'subpal widget-group';
        subpalette.append(fragment);

        this.element.closest('.widget').after(subpalette);

        document.dispatchEvent(new CustomEvent('ajax_change', { bubbles: true }));
        window.fireEvent?.('ajax_change');
    }

    #createFragment(html) {
        return document.createRange().createContextualFragment(html);
    }

    #updateRequiredFields(subpalette, state) {
        for (const el of subpalette.querySelectorAll(state ? '[data-required]' : '[required]')) {
            el.toggleAttribute('required', state);
            el.toggleAttribute('data-required', !state);
        }
    }

    #updateVersionNumber(fragment) {
        const version = fragment.querySelector('input[name="VERSION_NUMBER"]');

        if (!version) {
            return;
        }

        for (const input of this.element.form.querySelectorAll('input[name="VERSION_NUMBER"]')) {
            input.value = version.value;
        }
    }

    #request(params) {
        return request(window.location.href, {
            params: {
                action: 'toggleSubpalette',
                id: this.idValue,
                field: this.fieldValue,
                ...params,
            },
        });
    }
}
