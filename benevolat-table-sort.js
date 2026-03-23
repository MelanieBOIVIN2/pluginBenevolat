// [Admin wordpress] Function qui permet de trier le tableau des évènements
document.querySelectorAll('.sortable').forEach(header => {
    header.addEventListener('click', () => {
        const table = header.closest('table');
        const tbody = table.querySelector('tbody');
        const rows = Array.from(tbody.querySelectorAll('tr'));
        const index = Array.from(header.parentNode.children).indexOf(header);
        const ascending = header.classList.toggle('asc');

        rows.sort((a, b) => {
            const cellA = a.children[index].textContent.trim();
            const cellB = b.children[index].textContent.trim();
            return ascending ? cellA.localeCompare(cellB) : cellB.localeCompare(cellA);
        });

        rows.forEach(row => tbody.appendChild(row));

        // Mise à jour de l’indicateur visuel
        document.querySelectorAll('.sort-indicator').forEach(ind => ind.textContent = '⇅');
        header.querySelector('.sort-indicator').textContent = ascending ? '↑' : '↓';
    });
});
