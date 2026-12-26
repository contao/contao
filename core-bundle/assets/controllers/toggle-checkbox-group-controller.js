import { Controller } from '@hotwired/stimulus';
import { request } from '../modules/request';

export default class extends Controller {
    static targets = ['toggle', 'group'];
    static classes = ['open'];

    toggleTargetConnected(toggle) {
        this.#setState(toggle, toggle.classList.contains(this.openClass));
    }

    toggle({ currentTarget }) {
        const state = !this.#isOpen(currentTarget);

        this.#setState(currentTarget, state);
        this.#storeState(currentTarget, state);
    }

    #isOpen(toggle) {
        return toggle.ariaExpanded === 'true';
    }

    #getGroup(toggle) {
        return this.groupTargets[this.toggleTargets.indexOf(toggle)];
    }

    #setState(toggle, state) {
        const group = this.#getGroup(toggle);

        group.style.display = state ? '' : 'none';
        toggle.classList.toggle(this.openClass, state);
        toggle.setAttribute('aria-controls', group.id);
        toggle.setAttribute('aria-expanded', String(state));
    }

    #storeState(toggle, state) {
        request(window.location.href, {
            params: {
                action: 'toggleCheckboxGroup',
                id: this.#getGroup(toggle).id,
                state: state ? 1 : 0,
            },
        });
    }
}
