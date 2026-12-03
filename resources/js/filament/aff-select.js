const PANEL_CLASS = 'aff-select-panel';

let openSelect = null;
let openTrigger = null;
let panel = null;
let activeIndex = 0;

function optionList(select) {
    return Array.from(select.options).filter((option) => ! option.hidden);
}

function selectedLabel(select) {
    const option = select.options[select.selectedIndex];

    return (option?.textContent ?? '').trim();
}

function isCustomizableSelect(select) {
    if (! (select instanceof HTMLSelectElement) || select.multiple || select.size > 1) {
        return false;
    }

    if (select.dataset.affNative === '1' || select.closest('.aff-select-panel')) {
        return false;
    }

    if (select.parentElement?.classList.contains('aff-select')) {
        return true;
    }

    const style = window.getComputedStyle(select);

    if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0) {
        return false;
    }

    const rect = select.getBoundingClientRect();

    return rect.width >= 8 && rect.height >= 8;
}

function closePanel() {
    panel?.remove();
    panel = null;
    openTrigger?.classList.remove('is-open');
    openSelect = null;
    openTrigger = null;
}

function eventHitsPanel(event) {
    if (! panel) {
        return false;
    }

    const target = event.target;

    if (target instanceof Node && (target === panel || panel.contains(target))) {
        return true;
    }

    if (typeof event.clientX !== 'number' || typeof event.clientY !== 'number') {
        return false;
    }

    const rect = panel.getBoundingClientRect();

    return event.clientX >= rect.left
        && event.clientX <= rect.right
        && event.clientY >= rect.top
        && event.clientY <= rect.bottom;
}

function viewportInsets() {
    const topbar = document.querySelector('.fi-topbar');
    const topbarBottom = topbar instanceof HTMLElement ? topbar.getBoundingClientRect().bottom : 0;

    return {
        top: Math.max(8, Math.ceil(topbarBottom) + 6),
        right: 8,
        bottom: 8,
        left: 8,
    };
}

function positionPanel(anchor) {
    if (! panel) {
        return;
    }

    const rect = anchor.getBoundingClientRect();
    const inset = viewportInsets();
    const gap = 6;
    const width = Math.max(rect.width, 12 * 16);
    const spaceBelow = Math.max(0, window.innerHeight - inset.bottom - rect.bottom - gap);
    const spaceAbove = Math.max(0, rect.top - inset.top - gap);
    const wanted = Math.min(18 * 16, Math.max(panel.scrollHeight, 4.5 * 16));
    const openBelow = spaceBelow >= Math.min(wanted, 5.5 * 16) || spaceBelow >= spaceAbove;
    const available = openBelow ? spaceBelow : spaceAbove;
    const maxHeight = Math.max(0, Math.min(18 * 16, available));

    panel.style.position = 'fixed';
    panel.style.zIndex = '200';
    panel.style.minWidth = `${width}px`;
    panel.style.maxHeight = `${maxHeight}px`;
    panel.style.left = `${Math.max(inset.left, Math.min(rect.left, window.innerWidth - inset.right - width))}px`;
    panel.style.bottom = 'auto';

    if (openBelow) {
        panel.style.top = `${rect.bottom + gap}px`;
    } else {
        panel.style.top = `${Math.max(inset.top, rect.top - gap - maxHeight)}px`;
        panel.style.maxHeight = `${Math.max(0, rect.top - gap - Number.parseFloat(panel.style.top))}px`;
    }

    const panelRect = panel.getBoundingClientRect();

    if (panelRect.right > window.innerWidth - inset.right) {
        panel.style.left = `${Math.max(inset.left, window.innerWidth - inset.right - panelRect.width)}px`;
    }
}

function highlightOption(index) {
    if (! panel) {
        return;
    }

    const buttons = Array.from(panel.querySelectorAll('[data-aff-option]'));

    activeIndex = Math.max(0, Math.min(index, buttons.length - 1));

    buttons.forEach((button, i) => {
        button.classList.toggle('is-active', i === activeIndex);
    });

    const button = buttons[activeIndex];

    if (! (button instanceof HTMLElement)) {
        return;
    }

    const buttonRect = button.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();

    if (buttonRect.top < panelRect.top) {
        panel.scrollTop -= panelRect.top - buttonRect.top;
    }

    if (buttonRect.bottom > panelRect.bottom) {
        panel.scrollTop += buttonRect.bottom - panelRect.bottom;
    }
}

function syncTrigger(select) {
    const trigger = select.parentElement?.querySelector('.aff-select__trigger');

    if (trigger instanceof HTMLButtonElement) {
        trigger.textContent = selectedLabel(select) || 'Chọn';
    }
}

function applyValue(select, value) {
    if (select.value !== value) {
        select.value = value;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    syncTrigger(select);
    closePanel();
}

function openPanel(select, trigger) {
    if (openSelect === select && panel) {
        closePanel();

        return;
    }

    closePanel();

    const options = optionList(select);

    panel = document.createElement('div');
    panel.className = PANEL_CLASS;
    panel.setAttribute('role', 'listbox');

    options.forEach((option, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('role', 'option');
        button.dataset.affOption = option.value;
        button.className = 'aff-select-option';
        button.textContent = option.textContent ?? '';
        button.disabled = option.disabled;

        if (option.selected) {
            button.classList.add('is-selected');
            activeIndex = index;
        }

        button.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            event.stopPropagation();
            applyValue(select, option.value);
        });

        panel.appendChild(button);
    });

    document.body.appendChild(panel);
    openSelect = select;
    openTrigger = trigger;
    trigger.classList.add('is-open');
    positionPanel(trigger);
    highlightOption(activeIndex);
}

function bindSelect(select) {
    if (! isCustomizableSelect(select) || select.dataset.affSelectBound === '1') {
        return;
    }

    select.dataset.affSelectBound = '1';

    let shell = select.parentElement;

    if (! shell?.classList.contains('aff-select')) {
        shell = document.createElement('span');
        shell.className = 'aff-select';
        select.parentNode?.insertBefore(shell, select);
        shell.appendChild(select);
    }

    select.classList.add('aff-select__native');

    let trigger = shell.querySelector('.aff-select__trigger');

    if (! (trigger instanceof HTMLButtonElement)) {
        trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'aff-select__trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        shell.appendChild(trigger);
    }

    syncTrigger(select);

    trigger.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        openPanel(select, trigger);
    });

    select.addEventListener('change', () => syncTrigger(select));

    trigger.addEventListener('keydown', (event) => {
        if (! [' ', 'Enter', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
            return;
        }

        if (! panel || openSelect !== select) {
            event.preventDefault();
            openPanel(select, trigger);

            return;
        }

        event.preventDefault();

        if (event.key === 'ArrowDown') {
            highlightOption(activeIndex + 1);
        }

        if (event.key === 'ArrowUp') {
            highlightOption(activeIndex - 1);
        }

        if (event.key === 'Enter' || event.key === ' ') {
            const current = panel.querySelectorAll('[data-aff-option]')[activeIndex];

            if (current instanceof HTMLButtonElement && ! current.disabled) {
                applyValue(select, current.dataset.affOption ?? '');
            }
        }
    });
}

function bindSelects() {
    document.querySelectorAll('select').forEach((select) => bindSelect(select));
}

let bindFrame = 0;

function scheduleBind() {
    if (bindFrame) {
        return;
    }

    bindFrame = requestAnimationFrame(() => {
        bindFrame = 0;
        bindSelects();
    });
}

function registerLivewireHooks() {
    if (! window.Livewire || window.__affSelectHooked) {
        return;
    }

    window.__affSelectHooked = true;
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

document.addEventListener('pointerdown', (event) => {
    if (! panel) {
        return;
    }

    const target = event.target;

    if (eventHitsPanel(event) || (target instanceof Node && openTrigger?.contains(target))) {
        return;
    }

    closePanel();
}, true);

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closePanel();
    }
});

window.addEventListener('resize', () => {
    if (openTrigger) {
        positionPanel(openTrigger);
    }
});

window.addEventListener('scroll', (event) => {
    if (! panel || eventHitsPanel(event)) {
        return;
    }

    if (openTrigger) {
        positionPanel(openTrigger);
    }
}, true);

if (document.body) {
    new MutationObserver(scheduleBind).observe(document.body, { childList: true, subtree: true });
} else {
    document.addEventListener('DOMContentLoaded', () => {
        new MutationObserver(scheduleBind).observe(document.body, { childList: true, subtree: true });
    });
}
