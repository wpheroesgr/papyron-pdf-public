/* Close the Papyron tools dropdown and preserve keyboard focus on Escape. */
(function () {
    'use strict';

    const menu = document.querySelector('.papyron-appbar__menu');
    if (menu) {
        document.addEventListener('click', (event) => {
            if (menu.open && !menu.contains(event.target)) {
                menu.open = false;
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.open && menu.contains(event.target)) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    }

    document.querySelectorAll('.papyron-migration-table-wrap table').forEach((table) => {
        const labels = Array.from(table.querySelectorAll('thead th'), (heading) => heading.textContent.trim());
        table.querySelectorAll('tbody tr').forEach((row) => {
            Array.from(row.cells).forEach((cell, index) => {
                if (cell.tagName === 'TD' && cell.colSpan === 1 && labels[index]) {
                    cell.dataset.label = labels[index];
                }
            });
        });
        table.classList.add('papyron-responsive-table');
    });
})();
