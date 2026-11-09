/*
 * Vista incorporata (/e/…, 10.3, ADR-0022).
 * - `isEmbed`: la pagina è servita come vista da incorporare (flag del server su #app);
 * - `reportHeight()`: comunica alla pagina che incorpora l'altezza del contenuto, così lo script
 *   /embed.js adatta l'iframe ed evita la doppia barra di scorrimento. Il messaggio contiene solo un
 *   numero, nessun dato: per questo può andare a qualsiasi origine (la pagina del gestore non è nota).
 */
export const HEIGHT_MESSAGE = 'booking-engine:height';

export const isEmbed = document.getElementById('app')?.dataset.embed === '1';

export function reportHeight(): void {
    if (!isEmbed || window.parent === window) {
        return;
    }

    let last = 0;
    const send = () => {
        // Altezza del contenuto (body senza min-height), non della finestra dell'iframe: così l'iframe
        // può anche ridursi quando si torna a una pagina più corta.
        const height = Math.ceil(document.body.getBoundingClientRect().height);

        if (height !== last) {
            last = height;
            window.parent.postMessage({ type: HEIGHT_MESSAGE, height }, '*');
        }
    };

    new ResizeObserver(send).observe(document.body);
    window.addEventListener('load', send);
    send();
}
