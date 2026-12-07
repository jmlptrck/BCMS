const dialog = document.querySelector('#confirmation-dialog');
let confirmationPending = false;

export function confirmAction(message, label) {
    if (typeof dialog?.showModal !== 'function') {
        return Promise.resolve(window.confirm(message));
    }

    if (dialog.open || confirmationPending) {
        return Promise.resolve(false);
    }

    dialog.querySelector('#confirmation-message').textContent = message;
    dialog.querySelector('[data-confirm-action]').textContent = label;
    dialog.returnValue = '';
    dialog.showModal();
    confirmationPending = true;

    return new Promise((resolve) => {
        dialog.addEventListener('close', () => {
            confirmationPending = false;
            resolve(dialog.returnValue === 'confirm');
        }, { once: true });
    });
}
