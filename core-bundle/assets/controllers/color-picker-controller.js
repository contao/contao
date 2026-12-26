import { Controller } from '@hotwired/stimulus';
import Pickr from '@simonwep/pickr';

const pickerOptions = {
    swatches: [
        '#A0AEC0',
        '#F56565',
        '#ED8936',
        '#ECC94B',
        '#48BB78',
        '#38B2AC',
        '#4299E1',
        '#667EEA',
        '#9F7AEA',
        '#ED64A6',
    ],
    components: {
        preview: true,
        hue: true,
        interaction: {
            input: true,
            clear: true,
            save: true,
        },
    },
};

export default class extends Controller {
    static targets = ['button', 'input'];

    static values = {
        theme: {
            type: String,
            default: 'classic',
        },
        options: Object,
    };

    connect() {
        const { value } = this.inputTarget;

        this.picker = Pickr.create({
            ...pickerOptions,
            ...this.optionsValue,
            components: this.#getComponents(this.optionsValue.components),
            el: this.buttonTarget,
            theme: this.themeValue,
            default: /^[0-9a-f]{3,6}$/i.test(value) ? `#${value}` : value,
        });

        this.picker.on('save', (color) => this.onSave(color));
        this.picker.on('change', (color) => this.updateInteractionResult(color));

        // Reapply the button target to the element as it got replaced by not using `useAsButton` (see #9985)
        this.picker.getRoot().root.setAttribute(`data-${this.identifier}-target`, 'button');
    }

    disconnect() {
        this.picker.destroy();
    }

    onSave(color) {
        this.inputTarget.value = color ? color.toHEXA().toString().replace('#', '').toLowerCase() : '';
        this.picker.hide();
    }

    updateInteractionResult(color) {
        // Updates the interactive result on change (see #9985)
        this.picker.getRoot().interaction.result.value = color ? color.toHEXA().toString() : '';
    }

    #getComponents(options) {
        const { components } = pickerOptions;

        return {
            ...components,
            ...options,
            interaction: { ...components.interaction, ...options?.interaction },
        };
    }
}
