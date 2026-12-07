document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('app-sidebar');
    const toggleBtn = document.querySelector('[data-sidebar-toggle]');
    const closeBtn = document.querySelector('[data-sidebar-close]');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');

    function setSidebarOpen(open) {
        if (!sidebar) {
            return;
        }
        sidebar.classList.toggle('is-open', open);
        if (backdrop) {
            backdrop.hidden = !open;
        }
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            const isOpen = sidebar ? !sidebar.classList.contains('is-open') : false;
            setSidebarOpen(isOpen);
        });
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            setSidebarOpen(false);
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', function () {
            setSidebarOpen(false);
        });
    }

    const notificationWidget = document.querySelector('[data-notifications]');
    if (notificationWidget) {
        const notificationToggle = notificationWidget.querySelector('[data-notifications-toggle]');
        const notificationPanel = notificationWidget.querySelector('[data-notifications-panel]');
        function setNotificationsOpen(open) {
            notificationPanel.hidden = !open;
            notificationToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        notificationToggle.addEventListener('click', function () {
            setNotificationsOpen(notificationPanel.hidden);
        });
        document.addEventListener('click', function (event) {
            if (!notificationWidget.contains(event.target)) { setNotificationsOpen(false); }
        });
        notificationWidget.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setNotificationsOpen(false);
                notificationToggle.focus();
            }
        });
    }

    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            const targetId = button.getAttribute('data-password-toggle');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? 'Fshih' : 'Shfaq';
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const message = form.getAttribute('data-confirm') || 'A jeni të sigurt?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-print-trigger]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            window.print();
        });
    });

    document.querySelectorAll('.admin-role-form').forEach(function (form) {
        const roleSelect = form.querySelector('select[name="role"]');
        if (!roleSelect) {
            return;
        }
        const linkFields = form.querySelectorAll('[data-role-link]');
        function syncRoleLinks() {
            const selectedRole = roleSelect.value;
            linkFields.forEach(function (field) {
                const targetRole = field.getAttribute('data-role-link');
                const visible = targetRole === selectedRole;
                field.classList.toggle('is-hidden', !visible);
                const innerSelect = field.tagName === 'SELECT' ? field : field.querySelector('select');
                if (innerSelect) {
                    innerSelect.disabled = !visible;
                }
            });
        }
        roleSelect.addEventListener('change', syncRoleLinks);
        syncRoleLinks();
    });

    const clinicChat = document.querySelector('[data-clinic-chat]');
    if (clinicChat) {
        const toggle = clinicChat.querySelector('[data-chat-toggle]');
        const close = clinicChat.querySelector('[data-chat-close]');
        const panel = clinicChat.querySelector('.clinic-chat-panel');
        const messages = clinicChat.querySelector('[data-chat-messages]');
        const form = clinicChat.querySelector('[data-chat-form]');
        const input = clinicChat.querySelector('#clinic-chat-input');
        const api = clinicChat.getAttribute('data-chat-api');

        function setChatOpen(open) {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open && input) {
                input.focus();
            } else if (!open) {
                toggle.focus();
            }
        }

        function addChatMessage(message, kind) {
            if (!messages) {
                return;
            }
            const bubble = document.createElement('p');
            bubble.className = 'clinic-chat-message ' + (kind === 'user' ? 'is-user' : 'is-assistant');
            if (kind === 'reception') { bubble.classList.add('is-reception'); }
            bubble.textContent = (kind === 'reception' ? 'Recepsioni: ' : '') + message;
            messages.appendChild(bubble);
            messages.scrollTop = messages.scrollHeight;
        }

        async function loadPatientChat() {
            if (!api || !messages) {
                return;
            }
            try {
                const response = await fetch(api, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.error || 'Biseda nuk u lexua.');
                }
                messages.replaceChildren();
                if (!Array.isArray(data.messages) || data.messages.length === 0) {
                    addChatMessage('Përshëndetje! Mund të pyesni për mjekët, shërbimet, terminet, oraret, faturat ose analizat. Pyetjet jashtë klinikës nuk i trajtoj.', 'assistant');
                } else {
                    data.messages.forEach(function (message) {
                        const kind = message.roli_derguesit === 'pacient' ? 'user' : (message.roli_derguesit === 'recepsionist' ? 'reception' : 'assistant');
                        addChatMessage(message.mesazhi || '', kind);
                    });
                }
                if (data.conversation && data.conversation.statusi === 'mbyllur') {
                    addChatMessage('Kjo bisedë është mbyllur. Mesazhi i ri do të hapë një bisedë të re.', 'assistant');
                }
            } catch (error) {
                if (messages.childElementCount === 0) {
                    addChatMessage('Biseda nuk mund të ngarkohet tani. Provoni përsëri pas pak.', 'assistant');
                }
            }
        }

        toggle.addEventListener('click', function () {
            setChatOpen(panel.hidden);
            if (!panel.hidden) {
                loadPatientChat();
            }
        });
        if (close) {
            close.addEventListener('click', function () { setChatOpen(false); });
        }
        if (form && input && api) {
            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (!input.value.trim()) { return; }
                const sendButton = form.querySelector('button[type="submit"]');
                if (sendButton) { sendButton.disabled = true; }
                const formData = new FormData(form);
                try {
                    const response = await fetch(api, { method: 'POST', body: formData, credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
                    const data = await response.json();
                    if (!response.ok) { throw new Error(data.error || 'Mesazhi nuk u dërgua.'); }
                    input.value = '';
                    await loadPatientChat();
                } catch (error) {
                    addChatMessage(error.message || 'Mesazhi nuk u dërgua. Provoni përsëri.', 'assistant');
                } finally {
                    if (sendButton) { sendButton.disabled = false; }
                    input.focus();
                }
            });
        }
        if (panel) {
            clinicChat.querySelectorAll('[data-chat-question]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (input && form) {
                        input.value = button.getAttribute('data-chat-question') || '';
                        form.requestSubmit();
                    }
                });
            });
            panel.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { setChatOpen(false); }
            });
            window.setInterval(function () {
                if (!panel.hidden && clinicChat.getAttribute('data-chat-role') === 'pacient') { loadPatientChat(); }
            }, 8000);
        }
    }
});
