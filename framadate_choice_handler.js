//Permet de cliquer sur un créneau pour un évènement. A chaque clic on alterne entre les différents statuts : inscription confirmée, optionnelle, refusée ou non répondu

document.addEventListener("DOMContentLoaded", function() {
    const STATES = [
        {status: 'confirmed', symbol: '🟢'},
        {status: 'optional', symbol: '🟠'},
        {status: 'declined', symbol: '🔴'},
        {status: 'unknown', symbol: '❓'}
    ];

    const cells = document.querySelectorAll(".choice-cell");
    const choicesInput = document.getElementById("benevolat_choices");

    // Initialisation des choix à partir du DOM
    let choices = {};
    cells.forEach(cell => {
        const slotId = cell.dataset.slot;
        const currentStatus = cell.dataset.status;
        choices[slotId] = currentStatus;
    });
    if (choicesInput) {
        choicesInput.value = JSON.stringify(choices);
    }

    // Gestion du clic pour cycler les états
    cells.forEach(cell => {
        cell.addEventListener("click", function() {
            const slotId = cell.dataset.slot;
            let currentStatus = cell.dataset.status;
            let idx = STATES.findIndex(s => s.status === currentStatus);
            let nextIdx = (idx + 1) % STATES.length;
            let nextState = STATES[nextIdx];

            // Met à jour le symbole et le data-status
            cell.innerHTML = nextState.symbol;
            cell.dataset.status = nextState.status;

            // Met à jour le choix dans l'objet
            choices[slotId] = nextState.status;

            // Met à jour le champ caché JSON
            if (choicesInput) {
                choicesInput.value = JSON.stringify(choices);
            }
        });
    });
});