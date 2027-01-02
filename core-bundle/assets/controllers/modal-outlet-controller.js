import { Controller } from '@hotwired/stimulus';

const defaultWidth = 900;

export default class extends Controller {
    static targets = ['template', 'modal'];

    #callbacks = new WeakMap();

    open({ detail: { callback, width, ...values } }) {
        const modal = this.templateTarget.content.firstElementChild.cloneNode(true);

        for (const [name, value] of Object.entries(values)) {
            modal.setAttribute(`data-contao--modal-${name}-value`, value ?? '');
        }

        modal.setAttribute(`data-${this.identifier}-target`, 'modal');
        modal.style.setProperty('--modal-width', `${this.#getWidth(width)}px`);

        this.#callbacks.set(modal, callback);
        this.element.append(modal);
    }

    apply({ target, detail: { table, values } }) {
        this.#callbacks.get(target)(table, values);
    }

    #getWidth(width) {
        const openWidths = this.modalTargets.map((modal) => modal.offsetWidth);

        return Math.max(Number.parseInt(width, 10) || defaultWidth, ...openWidths);
    }
}
