<style>
    .reseller-pages {display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:10px;margin:16px auto;font:13px Arial,sans-serif;color:#203659}
    .reseller-pages small {width:100%;text-align:center;color:#526685}
    .reseller-pages button {padding:6px 12px;color:#2448a3;background:white;border:1px solid #2448a3;border-radius:6px;cursor:pointer}
    .reseller-pages button:disabled {opacity:.45;cursor:default}
    @media screen { .reseller-off-page {display:none!important} }
    @media print { .reseller-pages {display:none!important} }
</style>
<script>
    document.querySelectorAll('table.items, .receipt-list').forEach(list => {
        const rows = Array.from(list.matches('table') ? list.tBodies[0].rows : list.children);
        const pages = Math.ceil(rows.length / 10);
        if (pages <= 1) return;
        const nav = document.createElement('nav');
        nav.className = 'reseller-pages';
        nav.setAttribute('aria-label', list.matches('table') ? 'Halaman produk' : 'Halaman bukti transaksi');
        nav.innerHTML = '<small aria-live="polite"></small><button type="button">‹ Previous</button><span></span><button type="button">Next ›</button>';
        const [previous, next] = nav.querySelectorAll('button');
        function show(page) {
            const start = (page - 1) * 10;
            rows.forEach((row, i) => row.classList.toggle('reseller-off-page', i < start || i >= start + 10));
            nav.querySelector('small').textContent = (start + 1) + '–' + Math.min(start + 10, rows.length) + ' dari ' + rows.length + ' baris';
            nav.querySelector('span').textContent = page + ' / ' + pages;
            previous.disabled = page === 1;
            next.disabled = page === pages;
            previous.onclick = () => show(page - 1);
            next.onclick = () => show(page + 1);
        }
        list.after(nav);
        show(1);
    });
</script>
