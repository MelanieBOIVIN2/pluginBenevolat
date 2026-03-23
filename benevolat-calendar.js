//[Côté bénévole] Fonction qui permet d'afficher le calendrier avec les évènements
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('calendar-volunteer');
    if (!calendarEl) return; 

    // --------- Popup modale pour les détails d'évènement ---------
    var modalEl = null;
    var modalContentEl = null;

    function createModalIfNeeded() {
        if (modalEl) return;

        modalEl = document.createElement('div');
        modalEl.id = 'benevolat-event-modal';
        modalEl.style.position = 'fixed';
        modalEl.style.top = '0';
        modalEl.style.left = '0';
        modalEl.style.width = '100%';
        modalEl.style.height = '100%';
        modalEl.style.backgroundColor = 'rgba(0,0,0,0.6)';
        modalEl.style.display = 'none';
        modalEl.style.justifyContent = 'center';
        modalEl.style.alignItems = 'center';
        modalEl.style.zIndex = '9999';

        modalContentEl = document.createElement('div');
        modalContentEl.style.backgroundColor = '#fff';
        modalContentEl.style.padding = '20px';
        modalContentEl.style.borderRadius = '8px';
        modalContentEl.style.maxWidth = '500px';
        modalContentEl.style.width = '90%';
        modalContentEl.style.maxHeight = '80vh';
        modalContentEl.style.overflowY = 'auto';
        modalContentEl.style.position = 'relative';

        var closeBtn = document.createElement('button');
        closeBtn.textContent = '×';
        closeBtn.style.position = 'absolute';
        closeBtn.style.top = '10px';
        closeBtn.style.right = '10px';
        closeBtn.style.border = 'none';
        closeBtn.style.background = 'none';
        closeBtn.style.fontSize = '1.4em';
        closeBtn.style.cursor = 'pointer';
        closeBtn.addEventListener('click', closeModal);

        modalContentEl.appendChild(closeBtn);
        modalEl.appendChild(modalContentEl);
        document.body.appendChild(modalEl);

        // Fermer en cliquant sur le fond sombre
        modalEl.addEventListener('click', function(e) {
        if (e.target === modalEl) {
            closeModal();
        }
        });

        // Fermer avec la touche Échap
        document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeModal();
        }
        });
    }

    function openModal(eventName, descriptionHtml, photoUrl) {
        createModalIfNeeded();

        // Nettoyer le contenu (sauf le bouton de fermeture)
        while (modalContentEl.childNodes.length > 1) {
        modalContentEl.removeChild(modalContentEl.lastChild);
        }

        // Titre
        var titleEl = document.createElement('h2');
        titleEl.textContent = eventName || 'Détails de l’évènement';
        modalContentEl.appendChild(titleEl);

        // Image si disponible
        if (photoUrl) {
        var imgEl = document.createElement('img');
        imgEl.src = photoUrl;
        imgEl.alt = eventName || '';
        imgEl.style.maxWidth = '100%';
        imgEl.style.height = 'auto';
        imgEl.style.borderRadius = '4px';
        imgEl.style.marginBottom = '10px';
        modalContentEl.appendChild(imgEl);
        }

        // Description (HTML)
        if (descriptionHtml) {
        var descEl = document.createElement('div');
        descEl.innerHTML = descriptionHtml;
        modalContentEl.appendChild(descEl);
        }

        modalEl.style.display = 'flex';
    }

    function closeModal() {
        if (modalEl) {
        modalEl.style.display = 'none';
        }
    }
    // -------------------------------------------------------------

    var calendar = new FullCalendar.Calendar(calendarEl, {
        locale: 'fr',
        initialView: 'dayGridMonth',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay'
        },
        buttonText: {
            today: 'Aujourd\'hui',
            month: 'Mois',
            week: 'Semaine',
            day: 'Jour',
            listMonth: 'Liste'
        },
        slotMinTime: '08:00:00',
        slotMaxTime: '19:00:00',
        allDaySlot: false,
        firstDay: 1,
        events: benevolatEvents,

        eventOrder: 'start',
        eventGroupLabelContent: function(arg) {
            return {
                html: `<strong style="font-size: 1.1em;">${arg.groupValue}</strong>`
            };
        },

        // clic sur un créneau = ouverture de la popup avec description et image
        eventClick: function(info) {
            var props = info.event.extendedProps || {};
            var eventName = props.eventName || info.event.groupId || info.event.title;
            var descriptionHtml = props.eventDescription || '';
            var photoUrl = props.eventPhoto || '';

            openModal(eventName, descriptionHtml, photoUrl);
        },


        eventDidMount: function(info) {
            const eventName = info.event.groupId;
            const viewType = info.view.type;
            const isFree = info.event.extendedProps.isFree;


            // VUE MOIS : afficher nom + plage horaire globale, sans doublon ni couleur
            if (viewType === 'dayGridMonth') {
                // Récupère tous les créneaux de ce groupId pour ce jour
                const allEvents = info.view.calendar.getEvents();
                const sameGroupEvents = allEvents.filter(e =>
                    e.groupId === eventName &&
                    e.start.toDateString() === info.event.start.toDateString()
                );

                // Afficher UNIQUEMENT pour le créneau ayant le start le plus tôt
                const minStart = Math.min(...sameGroupEvents.map(e => e.start.getTime()));
                if (info.event.start.getTime() !== minStart) {
                    info.el.style.display = 'none';
                    return;
                }

                // Calcul de la plage horaire globale
                const maxEnd = new Date(Math.max(...sameGroupEvents.map(e => e.end.getTime())));
                const formatTime = (date) => date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });

                // Affichage du nom de l'évènement + plage horaire globale
                const titleEl = info.el.querySelector('.fc-event-title');
                if (titleEl) {
                    titleEl.innerHTML = `
                        <div style="font-weight:bold;">${eventName}</div>
                        <div>${formatTime(new Date(minStart))} - ${formatTime(maxEnd)}</div>
                    `;
                }

                // Supprimer la couleur de fond et de bordure
                info.el.style.backgroundColor = 'transparent';
                info.el.style.borderColor = 'transparent';
                //masquer le point coloré
                const pointColore = info.el.querySelector('.fc-daygrid-event-dot');
                if (pointColore) {
                    pointColore.style.display = 'none';
                }

            }

            // Vues semaine/jour : masquer horaires
            if ((viewType === 'timeGridWeek' || viewType === 'timeGridDay' || viewType === 'dayGridMonth')) {
                const timeEl = info.el.querySelector('.fc-event-time');
                if (timeEl) {
                    timeEl.style.display = 'none';
                }
                const titleEl = info.el.querySelector('.fc-event-title');
                if (titleEl && eventName) {
                    // Ajoute le nom de l'évènement au-dessus du prénom du bénévole
                    titleEl.innerHTML = `
                    <div style="font-size: 0.85em; font-weight: bold;">${eventName}</div>
                    <div>${titleEl.innerHTML}</div>
                    `;
                }

            }
           

        }
    });

    calendar.render();
});