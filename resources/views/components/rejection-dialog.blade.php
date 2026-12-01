@once
<style>[data-review-remarks]{display:none!important}</style>
<script>
(() => {
    if (window.rejectionDialogReady) return;
    window.rejectionDialogReady = true;
    const replay = new WeakSet();
    let dialog, pending;
    function modal() {
        if (dialog) return dialog;
        dialog = document.createElement('dialog');
        dialog.setAttribute('aria-labelledby', 'rejection-dialog-title');
        dialog.className = 'm-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-slate-200 bg-white p-6 text-slate-900 shadow-2xl backdrop:bg-slate-900/60';
        dialog.innerHTML = `<form method="dialog"><h2 id="rejection-dialog-title" class="text-lg font-bold">Reject request</h2><label for="rejection-dialog-remarks" class="mt-4 block text-sm font-semibold">Remarks <span class="text-red-600">*</span></label><textarea id="rejection-dialog-remarks" required rows="4" class="mt-2 block w-full rounded-lg border-slate-300 text-sm" placeholder="Enter the reason for rejection"></textarea><div class="mt-5 flex justify-end gap-3"><button type="button" data-cancel class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Cancel</button><button type="submit" data-confirm class="rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white">Reject</button></div></form>`;
        document.body.appendChild(dialog);
        const text = dialog.querySelector('textarea');
        text.addEventListener('input', () => text.setCustomValidity(''));
        dialog.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());
        dialog.querySelector('form').addEventListener('submit', event => {
            event.preventDefault();
            const current = pending;
            if (!text.value.trim()) { text.setCustomValidity(current?.button.dataset.reviewAction === 'return' ? 'Remarks are required when returning a request.' : 'Remarks are required when rejecting a request.'); text.reportValidity(); return; }
            if (!current?.button.isConnected || !current.field.isConnected) { dialog.close(); return; }
            current.field.value = text.value.trim();
            current.field.setCustomValidity('');
            current.field.dispatchEvent(new Event('input', { bubbles: true }));
            replay.add(current.button);
            dialog.close();
            current.button.click();
        });
        dialog.addEventListener('close', () => { pending = null; });
        return dialog;
    }
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-review-action]');
        if (!button || button.disabled) return;
        if (replay.has(button)) { replay.delete(button); return; }
        const scope = button.dataset.reviewCard ? button.closest(button.dataset.reviewCard) : button.form;
        const field = button.dataset.reviewSource ? document.querySelector(button.dataset.reviewSource) : scope?.querySelector('[data-review-remarks]');
        if (!field) return;
        field.setCustomValidity('');
        if (button.dataset.reviewAction === 'approve') {
            field.required = false;
            field.value = '';
            field.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        const box = modal();
        pending = { button, field };
        const text = box.querySelector('textarea');
        const isReturn = button.dataset.reviewAction === 'return';
        box.querySelector('#rejection-dialog-title').textContent = isReturn ? 'Return request for correction' : 'Reject request';
        text.placeholder = isReturn ? 'Explain what the employee needs to revise' : 'Enter the reason for rejection';
        const confirm = box.querySelector('[data-confirm]');
        confirm.textContent = isReturn ? 'Return' : 'Reject';
        confirm.className = isReturn ? 'rounded-lg bg-amber-600 px-4 py-2 text-sm font-bold text-white' : 'rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white';
        text.value = '';
        text.maxLength = field.maxLength > 0 ? field.maxLength : 2000;
        text.setCustomValidity('');
        box.showModal();
        text.focus();
    }, true);
})();
</script>
@endonce
