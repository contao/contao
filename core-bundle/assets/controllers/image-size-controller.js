import { Controller } from '@hotwired/stimulus';
import * as Modal from '../modules/modal';

export default class extends Controller {
    static targets = ['select', 'button', 'image', 'width', 'height'];

    static values = {
        config: Object,
    };

    connect() {
        this.#updateWizard();
        this.#updateInputs();
    }

    widthTargetDisconnected(input) {
        this.#resetInput(input);
    }

    heightTargetDisconnected(input) {
        this.#resetInput(input);
    }

    update() {
        this.#updateWizard();
        this.#updateInputs();
    }

    openModal() {
        Modal.open({
            title: this.configValue.title,
            url: `${this.configValue.href}&id=${this.selectTarget.value}`,
        });
    }

    #updateWizard() {
        if (this.#canEdit()) {
            this.buttonTarget.title = this.configValue.title;
            this.buttonTarget.disabled = false;

            for (const img of this.imageTargets) {
                img.src = this.configValue.icon;
            }
        } else {
            this.buttonTarget.title = '';
            this.buttonTarget.disabled = true;

            for (const img of this.imageTargets) {
                img.src = this.configValue.iconDisabled;
            }
        }
    }

    #updateInputs() {
        const select = this.selectTarget;
        const value = select.value;

        if (value === '' || value.startsWith('_') || String(Number.parseInt(value, 10)) === value) {
            let dimensions = select.options[select.selectedIndex].text;
            dimensions = dimensions.split('(');
            dimensions = dimensions.length > 1 ? dimensions.at(-1).split(')')[0].split('x') : ['', ''];

            this.widthTarget.readOnly = true;
            this.heightTarget.readOnly = true;
            this.widthTarget.value = '';
            this.heightTarget.value = '';
            this.widthTarget.setAttribute('placeholder', dimensions[0] * 1 || '');
            this.heightTarget.setAttribute('placeholder', dimensions[1] * 1 || '');
        } else {
            this.widthTarget.readOnly = false;
            this.heightTarget.readOnly = false;
            this.widthTarget.removeAttribute('placeholder');
            this.heightTarget.removeAttribute('placeholder');
        }
    }

    #resetInput(input) {
        input.value = '';
        input.removeAttribute('placeholder');
        input.readOnly = false;
    }

    #canEdit() {
        return this.configValue.ids.includes(Number(this.selectTarget.value));
    }
}
