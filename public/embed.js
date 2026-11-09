/*
 * Calendario di prenotazione incorporato (10.3, ADR-0022). Da incollare accanto all'iframe:
 *   <iframe src="https://…/e/{tenant}/{struttura}" data-booking-engine …></iframe>
 *   <script src="https://…/embed.js" async></script>
 * Adatta l'altezza dell'iframe al contenuto. Accetta solo messaggi che arrivano dalla nostra origine
 * (quella di questo script) e da un iframe marcato data-booking-engine; il messaggio contiene solo un
 * numero. Nessuna dipendenza, nessun cookie, nessun dato inviato.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script || !script.src || window.__bookingEngineEmbed) {
        return;
    }
    window.__bookingEngineEmbed = true;

    var origin = new URL(script.src).origin;

    window.addEventListener('message', function (event) {
        var data = event.data;
        if (event.origin !== origin || !data || data.type !== 'booking-engine:height' || typeof data.height !== 'number') {
            return;
        }

        var frames = document.querySelectorAll('iframe[data-booking-engine]');
        for (var i = 0; i < frames.length; i++) {
            if (frames[i].contentWindow === event.source) {
                var height = Math.max(200, Math.min(Math.round(data.height), 20000));
                frames[i].style.height = height + 'px';
                return;
            }
        }
    });
})();
