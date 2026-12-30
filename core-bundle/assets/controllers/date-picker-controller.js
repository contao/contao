import { computePosition, flip, offset, shift } from '@floating-ui/dom';
import { Controller } from '@hotwired/stimulus';
import AirDatepicker from 'air-datepicker';
import { format, isValid, parse } from 'date-fns';

// Convert the PHP date format to the JavaScript format of date-fns
const dateFormats = {
    d: 'dd',
    j: 'd',
    m: 'MM',
    n: 'M',
    y: 'yy',
    Y: 'yyyy',
    H: 'HH',
    G: 'H',
    h: 'hh',
    g: 'h',
    i: 'mm',
    s: 'ss',
    a: 'aaa',
    A: 'a',
};

const convertFormat = (phpFormat) => phpFormat.replace(/[a-z]/gi, (char) => dateFormats[char] ?? `'${char}'`);

const getNames = (options, dates) => {
    const formatter = new Intl.DateTimeFormat(document.documentElement.lang, options);

    return dates.map((date) => formatter.format(date));
};

const getLocale = () => {
    const days = Array.from({ length: 7 }, (_, i) => new Date(2023, 0, i + 1));
    const months = Array.from({ length: 12 }, (_, i) => new Date(2023, i, 1));

    return {
        days: getNames({ weekday: 'long' }, days),
        daysShort: getNames({ weekday: 'short' }, days),
        daysMin: getNames({ weekday: 'short' }, days),
        months: getNames({ month: 'long' }, months),
        monthsShort: getNames({ month: 'short' }, months),
    };
};

const pickerOptions = { keyboardNav: false, visible: true };

export default class extends Controller {
    static values = {
        input: String,
        type: String,
        format: String,
        firstDay: Number,
        options: Object,
    };

    #picker = null;
    #listeners = null;

    connect() {
        this.#setState(false);
    }

    disconnect() {
        this.#destroy();
    }

    keepFocus(event) {
        if (this.#picker) {
            event.preventDefault();
        }
    }

    closeOnEscape(event) {
        if (!this.#picker) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        this.#picker.hide();
    }

    toggle() {
        if (this.#picker) {
            this.#picker.hide();
            return;
        }

        const input = document.getElementById(this.inputValue);
        const dateFormat = convertFormat(this.formatValue);
        const selectedDate = this.#parseDate(input.value, dateFormat);
        const selectedTime = selectedDate?.getTime();
        const previousValue = input.value;
        const hasTime = ['datim', 'time'].includes(this.typeValue);

        input.focus();

        this.#listeners = new AbortController();
        // Air Datepicker sends its own change events, we only send one when it closes
        input.addEventListener('change', (event) => event.stopImmediatePropagation(), {
            capture: true,
            signal: this.#listeners.signal,
        });

        this.#picker = new AirDatepicker(input, {
            locale: getLocale(),
            firstDay: this.firstDayValue,
            timeFormat: /[aAgh]/.test(this.formatValue) ? 'hh:mm aa' : 'HH:mm',
            ...this.optionsValue,
            ...pickerOptions,
            dateFormat: (date) => (date.getTime() === selectedTime ? previousValue : format(date, dateFormat)),
            timepicker: hasTime,
            onlyTimepicker: 'time' === this.typeValue,
            selectedDates: selectedDate ? [selectedDate] : [],
            startDate: selectedDate ?? new Date(),
            autoClose: !hasTime,
            toggleSelected: ({ datepicker }) => this.#keepSelected(datepicker, hasTime),
            buttons: hasTime && { content: Contao.lang.apply, onClick: (picker) => this.#apply(picker) },
            position: ({ $datepicker }) => this.#setPosition($datepicker),
            onHide: () => setTimeout(() => this.#close(input, previousValue)),
        });

        this.#picker.$datepicker.dataset.turboTemporary = '';
        this.#setState(true);
    }

    #destroy() {
        this.#listeners?.abort();
        this.#picker?.destroy();
        this.#picker = null;
        this.#setState(false);
    }

    #setState(state) {
        this.element.setAttribute('aria-expanded', String(state));
    }

    #parseDate(value, dateFormat) {
        const date = parse(value.trim(), dateFormat, new Date());

        return isValid(date) ? date : null;
    }

    #keepSelected(picker, hasTime) {
        if (!hasTime) {
            picker.hide();
        }

        return false;
    }

    async #apply(picker) {
        if (!picker.selectedDates.length && !picker.$el.value) {
            await picker.selectDate(new Date(), { updateTime: true });
        }

        picker.hide();
    }

    #close(input, previousValue) {
        if (!this.#picker) {
            return;
        }

        this.#destroy();

        if (document.activeElement === document.body) {
            this.element.focus();
        }

        if (input.value !== previousValue) {
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    #setPosition(popup) {
        computePosition(this.element, popup, {
            placement: 'bottom-end',
            middleware: [offset(6), flip(), shift({ padding: 8 })],
        }).then(({ x, y }) => {
            popup.style.left = `${x}px`;
            popup.style.top = `${y}px`;
        });
    }
}
