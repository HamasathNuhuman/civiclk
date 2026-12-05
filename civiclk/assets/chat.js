(function () {
    'use strict';

    const root = document.getElementById('assistant-content');
    const panel = document.getElementById('assistant');
    const toggle = document.getElementById('assistant-toggle');
    const close = document.getElementById('assistant-close');
    const data = window.serviceRequirements;
    let current = null;
    let busy = false;
    let message = '';
    let draft = '';

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    async function request(payload) {
        if (busy) return;
        busy = true;
        message = '';
        render();
        scrollConversation();
        try {
            const response = await fetch('chat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            });
            let result;
            try {
                result = await response.json();
            } catch (error) {
                throw new Error('The assistant returned an invalid response. Please try again.');
            }
            if (!response.ok) throw new Error(result.error || 'The assistant request failed.');
            current = result;
            if (payload.action === 'message') draft = '';
        } catch (error) {
            message = error instanceof Error ? error.message : 'The assistant request failed.';
        } finally {
            busy = false;
            render();
            scrollConversation();
        }
    }

    function scrollConversation() {
        const scroll = panel.querySelector('.assistant-scroll');
        if (scroll && !panel.hidden) {
            requestAnimationFrame(() => { scroll.scrollTop = scroll.scrollHeight; });
        }
    }

    function renderStart() {
        const form = el('form', 'assistant-start');
        form.append(el('h3', '', 'What service would you like help with?'));
        const select = el('select', 'assistant-select');
        select.setAttribute('aria-label', 'Choose a service');
        select.required = true;
        select.disabled = busy;
        const placeholder = el('option', '', '— Select a service —');
        placeholder.value = '';
        select.append(placeholder);
        data.Services.forEach((service) => {
            const group = el('optgroup');
            group.label = service.service_name;
            data.Subcategories.filter((path) => path.service_id === service.service_id).forEach((path) => {
                const option = el('option', '', path.subcategory_name);
                option.value = path.subcategory_id;
                group.append(option);
            });
            select.append(group);
        });
        const button = el('button', 'assistant-button', 'Start conversation');
        button.type = 'submit';
        button.disabled = busy;
        form.append(select, button);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (select.value) request({ action: 'service-select', subcategory_id: select.value });
        });
        root.append(form);
    }

    function appendFormattedText(parent, text) {
        const parts = text.split(/(\*\*[^*\n]+\*\*)/g);
        parts.forEach((part) => {
            if (part.startsWith('**') && part.endsWith('**') && part.length > 4) {
                parent.append(el('strong', '', part.slice(2, -2)));
            } else {
                parent.append(document.createTextNode(part));
            }
        });
    }

    function formatAssistantResponse(bubble, text) {
        let list = null;
        text.split(/\r?\n/).forEach((line) => {
            const trimmed = line.trim();
            if (!trimmed) {
                list = null;
                return;
            }
            const item = trimmed.match(/^(?:[-*]\s+|(\d+)\.\s+)(.*)$/);
            if (item) {
                const tag = item[1] ? 'ol' : 'ul';
                if (!list || list.tagName.toLowerCase() !== tag) {
                    list = el(tag, 'assistant-list');
                    bubble.append(list);
                }
                const li = el('li', 'assistant-bullet');
                appendFormattedText(li, item[2]);
                list.append(li);
                return;
            }
            list = null;
            const heading = trimmed.match(/^(?:#{1,4}\s+(.+)|\*\*(.+)\*\*)$/);
            const paragraph = el(heading ? 'div' : 'p', heading ? 'assistant-section-header' : 'assistant-para');
            appendFormattedText(paragraph, heading ? (heading[1] || heading[2]) : trimmed);
            bubble.append(paragraph);
        });
    }

    function renderConversation() {
        const path = data.Subcategories.find((item) => item.subcategory_id === current.session.subcategory_id);
        const header = el('div', 'assistant-session-heading');
        const title = el('div');
        title.append(el('p', 'assistant-caption', 'SERVICE'), el('h3', '', path ? path.subcategory_name : current.session.subcategory_id));
        const reset = el('button', 'assistant-reset', '✕ End');
        reset.type = 'button';
        reset.disabled = busy;
        reset.addEventListener('click', () => {
            if (confirm('End this conversation?')) {
                current = null;
                draft = '';
                message = '';
                render();
            }
        });
        header.append(title, reset);
        root.append(header);

        const messages = el('div', 'assistant-messages');
        messages.append(el('div', 'assistant-bubble assistant-bot',
            "Hi! I'm here to help with " + (path ? path.subcategory_name : 'this service') + '. What would you like to know?'));
        current.conversation.forEach((msg) => {
            const exchange = el('div', 'assistant-exchange');
            const bubble = el('div', 'assistant-bubble ' + (msg.role === 'assistant' ? 'assistant-bot' : 'assistant-user'));
            if (msg.role === 'assistant') formatAssistantResponse(bubble, msg.text);
            else bubble.textContent = msg.text;
            exchange.append(bubble);
            messages.append(exchange);
        });
        if (busy) {
            const loading = el('div', 'assistant-bubble assistant-bot assistant-loading');
            loading.append(el('div', 'assistant-loading-spinner'), el('span', 'assistant-loading-text', 'Thinking...'));
            messages.append(loading);
        }
        root.append(messages);

        const form = el('form', 'assistant-input-form');
        form.setAttribute('aria-label', 'Send a message');
        const input = el('textarea', 'assistant-input');
        input.placeholder = 'Ask about documents, eligibility, or next steps...';
        input.setAttribute('aria-label', 'Message');
        input.rows = 2;
        input.maxLength = 4000;
        input.value = draft;
        input.disabled = busy;
        input.addEventListener('input', () => { draft = input.value; });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey && !busy) {
                event.preventDefault();
                form.requestSubmit();
            }
        });
        const button = el('button', 'assistant-submit assistant-button', 'Send');
        button.type = 'submit';
        button.disabled = busy;
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const text = draft.trim();
            if (text && !busy) {
                request({ action: 'message', text, session: current.session, conversation: current.conversation });
            }
        });
        form.append(input, button);
        root.append(form);
    }

    function render() {
        root.replaceChildren();
        root.setAttribute('aria-busy', String(busy));
        if (message) {
            const alert = el('p', 'assistant-alert', message);
            alert.setAttribute('role', 'status');
            root.append(alert);
        }
        if (current && current.session) renderConversation();
        else renderStart();
    }

    function setOpen(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) {
            render();
            close.focus();
            scrollConversation();
        } else {
            toggle.focus();
        }
    }

    toggle.addEventListener('click', () => setOpen(panel.hidden));
    close.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            event.preventDefault();
            setOpen(false);
        }
    });
}());
