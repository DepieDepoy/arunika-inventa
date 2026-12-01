/*
 * Pilihan cabang dua langkah untuk Multi-PT: pilih PT (holding / anak perusahaan)
 * dulu, lalu cabangnya.
 *
 * Pakai: <select data-branch-tree> dengan <option data-entity="ID" data-entity-name="Nama PT">.
 * Select PT dibuat otomatis di atasnya. Hanya aktif bila ada lebih dari satu PT.
 * Saat nilai cabang diubah lewat kode, panggil: $(select).trigger('branch-tree:sync').
 */
(function () {
    function enhance(select) {
        if (select.dataset.branchTreeReady) return;

        const options = Array.from(select.options).filter(o => o.value !== '' && o.dataset.entity);
        const groups = [];
        options.forEach(o => {
            if (!groups.some(g => g.id === o.dataset.entity)) {
                groups.push({ id: o.dataset.entity, name: o.dataset.entityName || o.dataset.entity });
            }
        });
        if (groups.length < 2) return;

        select.dataset.branchTreeReady = '1';

        const pt = document.createElement('select');
        pt.className = select.className.replace('branch-tree-target', '') + ' mb-2';
        pt.setAttribute('aria-label', select.dataset.entityLabel || 'PT');
        groups.forEach(g => pt.add(new Option(g.name, g.id)));
        select.parentNode.insertBefore(pt, select);

        function filter(keepValue) {
            const entity = pt.value;
            let first = null;
            options.forEach(o => {
                const show = o.dataset.entity === entity;
                o.hidden = !show;
                o.disabled = !show;
                if (show && !first) first = o;
            });
            const current = select.selectedOptions[0];
            // Placeholder / "Semua cabang" (tanpa PT) dipertahankan saat sinkron awal.
            const isPlaceholder = current && !current.dataset.entity;
            if (!keepValue ? true : (!current || (!isPlaceholder && current.dataset.entity !== entity))) {
                select.value = first ? first.value : '';
            }
        }

        function sync() {
            const current = select.selectedOptions[0];
            if (current && current.dataset.entity) pt.value = current.dataset.entity;
            // Select readonly (cabang asal tetap) ikut dikunci.
            if (select.hasAttribute('readonly')) pt.style.pointerEvents = 'none';
            pt.disabled = select.disabled;
            filter(true);
        }

        pt.addEventListener('change', () => { filter(false); select.dispatchEvent(new Event('change', { bubbles: true })); });
        select.addEventListener('branch-tree:sync', sync);
        if (window.jQuery) window.jQuery(select).on('branch-tree:sync', sync);
        sync();
    }

    window.BranchTree = {
        init(root) {
            (root || document).querySelectorAll('select[data-branch-tree]').forEach(enhance);
        },
        sync(select) {
            if (window.jQuery) window.jQuery(select).trigger('branch-tree:sync');
            else select.dispatchEvent(new Event('branch-tree:sync'));
        },
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.BranchTree.init());
    } else {
        window.BranchTree.init();
    }
})();
