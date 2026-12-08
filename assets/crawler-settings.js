(function () {
    'use strict';

    const mode = document.getElementById('rwc-bot-mode');
    if (!mode) return;

    const list = document.getElementById('rwc-bot-list');
    const edit = document.getElementById('rwc-bot-edit');
    const reset = document.getElementById('rwc-bot-reset');
    const status = document.getElementById('rwc-bot-status');

    function displayMode() {
        const useDefaults = mode.value === 'default';
        list.readOnly = useDefaults;
        if (useDefaults) list.value = list.dataset.default;
        status.textContent = mode.selectedOptions[0].textContent;
        edit.hidden = !useDefaults;
        reset.hidden = useDefaults;
    }

    mode.hidden = true;
    edit.addEventListener('click', function () {
        mode.value = 'custom';
        displayMode();
        list.focus();
    });
    reset.addEventListener('click', function () {
        mode.value = 'default';
        displayMode();
        edit.focus();
    });
    displayMode();
}());
