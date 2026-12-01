@once
<script>
(() => {
    if (window.simpleApprovalConfirmationReady) return;
    window.simpleApprovalConfirmationReady = true;
    const replay = new WeakSet();
    let dialog, pending;
    function getDialog() {
        if (dialog) return dialog;
        dialog = document.createElement('dialog');
        dialog.setAttribute('aria-labelledby', 'simple-approval-title');
        dialog.className = 'm-auto w-[calc(100%-2rem)] max-w-xs overflow-hidden rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-900/60';
        dialog.innerHTML = `<div class="px-5 py-6 text-center"><h2 id="simple-approval-title" class="text-base font-black"></h2></div><div class="flex justify-between gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3"><button type="button" data-cancel class="rounded-lg border border-orange-300 bg-white px-3 py-2 text-[11px] font-black uppercase tracking-widest text-orange-600 transition hover:bg-orange-50">Cancel</button><button type="button" data-confirm class="rounded-lg bg-blue-900 px-3 py-2 text-[11px] font-black uppercase tracking-widest text-white"></button></div>`;
        document.body.appendChild(dialog);
        dialog.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
        dialog.addEventListener('close', () => { pending = null; });
        dialog.querySelector('[data-confirm]').addEventListener('click', () => {
            const button = pending;
            dialog.close();
            if (!button?.isConnected || button.disabled) return;
            replay.add(button);
            button.click();
        });
        return dialog;
    }
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-approval-question]');
        if (!button || button.disabled) return;
        if (replay.has(button)) { replay.delete(button); return; }
        event.preventDefault();
        event.stopImmediatePropagation();
        const modal = getDialog();
        pending = button;
        modal.querySelector('h2').textContent = button.dataset.approvalQuestion;
        modal.querySelector('[data-confirm]').textContent = button.dataset.approvalLabel || 'Approve';
        modal.showModal();
        modal.querySelector('[data-cancel]').focus();
    }, true);
})();
</script>
@endonce
