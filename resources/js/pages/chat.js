import { request, routes } from '../lib/http.js';
import { spinner } from '../lib/ui.js';

/**
 * F15 — Chatbot por artículo. La respuesta llega como HTML ya sanitizado en el servidor
 * (App\Support\AcademicText escapa todo el texto del modelo).
 */
export default function initChat() {
    const log = document.getElementById('chat-messages');
    if (!log) return;

    const r = routes();
    const buttons = document.querySelectorAll('[data-chat-type]');

    buttons.forEach((button) => {
        button.addEventListener('click', async () => {
            const prompt = button.dataset.chatPrompt;
            addMessage('is-user', 'Tú', prompt);
            buttons.forEach((b) => { b.disabled = true; });
            const loading = addMessage('is-bot', 'Códice IA', 'Analizando la sección solicitada…', true);

            try {
                const data = await request(r.chatApi, { method: 'POST', json: { tipo: button.dataset.chatType, pregunta: prompt } });
                loading.remove();
                addHtmlMessage(data.respuestaHtml);
            } catch (error) {
                loading.remove();
                addMessage('is-error', 'Error', error.message);
            } finally {
                buttons.forEach((b) => { b.disabled = false; });
            }
        });
    });

    function addMessage(type, author, text, busy = false) {
        const item = document.createElement('div');
        item.className = `chat-message ${type}`;
        const strong = document.createElement('strong');
        strong.className = 'mb-1 block';
        strong.textContent = author;
        const p = document.createElement('p');
        p.className = 'whitespace-pre-wrap';
        if (busy) p.append(spinner(), document.createTextNode(' '));
        p.append(document.createTextNode(text));
        item.append(strong, p);
        log.append(item);
        log.scrollTop = log.scrollHeight;
        return item;
    }

    function addHtmlMessage(html) {
        const item = document.createElement('div');
        item.className = 'chat-message is-bot';
        const strong = document.createElement('strong');
        strong.className = 'mb-1 block';
        strong.textContent = 'Códice IA';
        const body = document.createElement('div');
        body.innerHTML = html; // HTML sanitizado por el servidor
        item.append(strong, body);
        log.append(item);
        log.scrollTop = log.scrollHeight;
    }
}
