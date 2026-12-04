import LitepickerModule from 'litepicker';

const Litepicker = LitepickerModule.default ?? LitepickerModule;

function findLivewireComponent(element) {
    if (! window.Livewire?.find) {
        return null;
    }

    let node = element;

    while (node instanceof HTMLElement) {
        const id = node.getAttribute('wire:id');

        if (id) {
            return window.Livewire.find(id);
        }

        node = node.parentElement;
    }

    return null;
}

function isCompactViewport() {
    return window.matchMedia('(max-width: 719px)').matches;
}

function isMobileViewport() {
    return window.matchMedia('(max-width: 639px)').matches;
}

function displayToIso(value) {
    const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(String(value ?? '').trim());

    return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

function isoToDisplay(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value ?? '').trim());

    return match ? `${match[3]}/${match[2]}/${match[1]}` : '';
}

function bindNativePeriodRange(root, fromInput, untilInput) {
    root.dataset.affBound = '1';
    root.classList.add('aff-period-filter__range--native');

    for (const input of [fromInput, untilInput]) {
        const iso = displayToIso(input.value);

        input.readOnly = false;
        input.type = 'date';

        if (iso !== '') {
            input.value = iso;
        }
    }

    const apply = () => {
        const from = isoToDisplay(fromInput.value);
        const until = isoToDisplay(untilInput.value);

        if (from === '' || until === '') {
            return;
        }

        const component = findLivewireComponent(root);
        const result = component?.call('applyCustomPeriod', from, until);

        if (! result || typeof result.then !== 'function') {
            return;
        }

        result.then(() => {
            const nextFrom = displayToIso(component.get('dateFrom'));
            const nextUntil = displayToIso(component.get('dateUntil'));

            if (nextFrom !== '') {
                fromInput.value = nextFrom;
            }

            if (nextUntil !== '') {
                untilInput.value = nextUntil;
            }
        });
    };

    fromInput.addEventListener('change', apply);
    untilInput.addEventListener('change', apply);
}

function layoutOptions() {
    const compact = isCompactViewport();

    return {
        numberOfMonths: compact ? 1 : 2,
        numberOfColumns: compact ? 1 : 2,
        splitView: ! compact,
        mobileFriendly: true,
    };
}

function fitInViewport(ui) {
    if (! (ui instanceof HTMLElement) || ui.hidden || ui.style.display === 'none') {
        return;
    }

    const pad = 8;

    ui.style.position = 'fixed';
    ui.style.right = 'auto';
    ui.style.bottom = 'auto';
    ui.style.maxWidth = `${Math.max(0, window.innerWidth - pad * 2)}px`;
    ui.style.maxHeight = `${Math.max(0, window.innerHeight - pad * 2)}px`;

    const rect = ui.getBoundingClientRect();
    let left = rect.left;
    let top = rect.top;

    if (left + rect.width > window.innerWidth - pad) {
        left = Math.max(pad, window.innerWidth - pad - rect.width);
    }

    if (left < pad) {
        left = pad;
    }

    if (top + rect.height > window.innerHeight - pad) {
        top = Math.max(pad, window.innerHeight - pad - rect.height);
    }

    if (top < pad) {
        top = pad;
    }

    ui.style.left = `${left}px`;
    ui.style.top = `${top}px`;
}

function pickerIsOpen(picker) {
    const ui = picker?.ui;

    if (! (ui instanceof HTMLElement) || picker.__affClosed || ui.hidden) {
        return false;
    }

    const style = window.getComputedStyle(ui);

    return style.display !== 'none' && style.visibility !== 'hidden';
}

function hidePicker(picker) {
    if (! picker || picker.__affHiding) {
        return;
    }

    picker.__affHiding = true;
    picker.__affClosed = true;

    if (typeof picker.hide === 'function') {
        picker.hide();
    }

    if (picker.ui instanceof HTMLElement) {
        picker.ui.hidden = true;
        picker.ui.setAttribute('hidden', '');
        picker.ui.style.display = 'none';
    }

    picker.__affHiding = false;
}

function revealPicker(picker) {
    if (! picker) {
        return;
    }

    picker.__affClosed = false;

    if (picker.ui instanceof HTMLElement) {
        picker.ui.hidden = false;
        picker.ui.removeAttribute('hidden');
        picker.ui.style.removeProperty('display');
    }
}

function scheduleFit(picker) {
    requestAnimationFrame(() => {
        if (pickerIsOpen(picker)) {
            fitInViewport(picker.ui);
        }
    });
}

function bindPeriodRangePickers() {
    document.querySelectorAll('[data-aff-period-range]').forEach((root) => {
        if (! (root instanceof HTMLElement) || root.dataset.affBound === '1') {
            return;
        }

        const fromInput = root.querySelector('[data-aff-range-from]');
        const untilInput = root.querySelector('[data-aff-range-until]');

        if (! (fromInput instanceof HTMLInputElement) || ! (untilInput instanceof HTMLInputElement)) {
            return;
        }

        root.dataset.affBound = '1';

        if (isMobileViewport()) {
            bindNativePeriodRange(root, fromInput, untilInput);

            return;
        }

        const picker = new Litepicker({
            element: fromInput,
            elementEnd: untilInput,
            parentEl: document.body,
            startDate: fromInput.value || undefined,
            endDate: untilInput.value || undefined,
            singleMode: false,
            autoApply: false,
            format: 'DD/MM/YYYY',
            lang: 'vi-VN',
            firstDay: 1,
            zIndex: 120,
            showTooltip: true,
            tooltipText: { one: 'ngày', other: 'ngày' },
            buttonText: {
                apply: 'Áp dụng',
                cancel: 'Hủy',
                previousMonth: '‹',
                nextMonth: '›',
                reset: 'Đặt lại',
            },
            ...layoutOptions(),
            setup: (instance) => {
                instance.on('show', () => {
                    revealPicker(instance);
                    instance.setOptions(layoutOptions());
                    scheduleFit(instance);
                });
                instance.on('render', () => {
                    if (! instance.__affClosed) {
                        revealPicker(instance);
                    }

                    scheduleFit(instance);
                });
                instance.on('hide', () => {
                    instance.__affClosed = true;

                    if (instance.ui instanceof HTMLElement) {
                        instance.ui.hidden = true;
                        instance.ui.setAttribute('hidden', '');
                        instance.ui.style.display = 'none';
                    }
                });
                instance.on('button:cancel', () => hidePicker(instance));
                instance.on('button:apply', (start, end) => {
                    if (start && end) {
                        findLivewireComponent(root)?.call(
                            'applyCustomPeriod',
                            start.format('DD/MM/YYYY'),
                            end.format('DD/MM/YYYY'),
                        );
                    }

                    hidePicker(instance);
                });

                instance.ui?.addEventListener('click', (event) => {
                    const target = event.target;

                    if (target instanceof Element && target.closest('.button-cancel')) {
                        hidePicker(instance);
                    }
                });
            },
        });

        root._affPicker = picker;
        hidePicker(picker);
    });
}

let bindFrame = 0;

function scheduleBind() {
    if (bindFrame) {
        return;
    }

    bindFrame = requestAnimationFrame(() => {
        bindFrame = 0;
        bindPeriodRangePickers();
    });
}

function registerLivewireHooks() {
    if (! window.Livewire || window.__affPeriodRangeHooked) {
        return;
    }

    window.__affPeriodRangeHooked = true;
    window.Livewire.hook('morphed', scheduleBind);
}

if (window.Livewire) {
    registerLivewireHooks();
} else {
    document.addEventListener('livewire:init', registerLivewireHooks);
}

document.addEventListener('livewire:navigated', scheduleBind);
document.addEventListener('DOMContentLoaded', scheduleBind);
scheduleBind();

window.addEventListener('resize', () => {
    document.querySelectorAll('[data-aff-period-range]').forEach((root) => {
        const picker = root._affPicker;

        if (! pickerIsOpen(picker)) {
            return;
        }

        picker.setOptions(layoutOptions());
        scheduleFit(picker);
    });
});

document.addEventListener('pointerdown', (event) => {
    const target = event.target;

    if (! (target instanceof Node)) {
        return;
    }

    document.querySelectorAll('[data-aff-period-range]').forEach((root) => {
        const picker = root._affPicker;

        if (! pickerIsOpen(picker)) {
            return;
        }

        const fromInput = root.querySelector('[data-aff-range-from]');
        const untilInput = root.querySelector('[data-aff-range-until]');

        if (
            picker.ui.contains(target)
            || fromInput?.contains(target)
            || untilInput?.contains(target)
        ) {
            return;
        }

        hidePicker(picker);
    });
}, true);

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    document.querySelectorAll('[data-aff-period-range]').forEach((root) => {
        hidePicker(root._affPicker);
    });
});

if (document.body) {
    new MutationObserver(scheduleBind).observe(document.body, { childList: true, subtree: true });
} else {
    document.addEventListener('DOMContentLoaded', () => {
        new MutationObserver(scheduleBind).observe(document.body, { childList: true, subtree: true });
    });
}
