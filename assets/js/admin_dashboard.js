document.addEventListener('DOMContentLoaded', () => {
    const feedback = document.getElementById('adminOverviewFeedback');
    if (feedback && !feedback.open) {
        feedback.showModal();
    }
    const section = document.getElementById('adminAttention');
    if (!section) return;
    const items = section.querySelector('[data-attention-items]');
    const status = section.querySelector('[data-attention-status]');
    let busy = false;
    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const response = await fetch('attention_stats.php', {cache:'no-store', credentials:'same-origin'});
            if (!response.ok) throw new Error('Refresh unavailable');
            const data = await response.json();
            if (!Array.isArray(data.items)) throw new Error('Invalid response');
            for (const item of data.items) {
                let link = Array.from(items.querySelectorAll('[data-attention-link]')).find(a => a.getAttribute('href') === item.href);
                if (!link) {
                    link = document.createElement('a');
                    link.className = 'admin-quick-link';
                    link.href = item.href;
                    link.dataset.attentionLink = '';
                    const count = document.createElement('span');
                    count.dataset.attentionCount = '';
                    link.append(count, document.createTextNode(' ' + item.label));
                    items.append(link);
                }
                link.querySelector('[data-attention-count]').textContent = item.count;
            }
            status.textContent = 'Counts up to date';
        } catch {
            status.textContent = 'Refresh unavailable. Showing last saved counts.';
        } finally { busy = false; }
    }
    section.querySelector('[data-attention-refresh]').addEventListener('click', refresh);
    window.setInterval(refresh, 15000);
    window.addEventListener('focus', refresh);
});
