document.querySelectorAll('[data-copy-target]').forEach(button => {
    const target = document.getElementById(button.dataset.copyTarget);
    if (!target) return;
    const status = button.parentElement.querySelector('[role="status"]');
    let timeout;
    button.hidden = false;

    button.addEventListener('click', async () => {
        let copied = false;
        try {
            await navigator.clipboard.writeText(target.textContent.trim());
            copied = true;
        } catch {
            // Local network browsers may deny clipboard access. Select the displayed value for copying.
            const selection = window.getSelection();
            if (selection) {
                const range = document.createRange();
                range.selectNodeContents(target);
                selection.removeAllRanges();
                selection.addRange(range);
                try { copied = document.execCommand('copy'); } catch { }
                if (copied) selection.removeAllRanges();
            }
        }
        button.textContent = copied ? 'Copied' : 'Copy manually';
        if (status) status.textContent = copied ? 'Copied to clipboard.' : 'Use your device’s Copy command to copy the selected text.';
        clearTimeout(timeout);
        timeout = setTimeout(() => {
            button.textContent = 'Copy';
            if (status) status.textContent = '';
        }, 3000);
    });
});
