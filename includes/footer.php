            </main>
            <?php if ($authRole === 'pacient'): ?>
            <div class="clinic-chat" data-clinic-chat data-chat-role="pacient" data-chat-api="<?= h(APP_BASE_URL) ?>/api/chatbot.php">
                <section class="clinic-chat-panel" id="clinic-chat-panel" aria-label="Asistenti i klinikës" hidden>
                    <header class="clinic-chat-header"><div><strong>Asistenti i klinikës</strong><small>Mjekë, shërbime, orare dhe ndihmë</small></div><button class="clinic-chat-close" type="button" data-chat-close aria-label="Mbyll bisedën">×</button></header>
                    <div class="clinic-chat-messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions"><p class="clinic-chat-message is-assistant">Përshëndetje! Mund të pyesni për mjekët, shërbimet, terminet, oraret, faturat ose analizat. Pyetjet jashtë klinikës nuk i trajtoj.</p></div>
                    <div class="clinic-chat-prompts" aria-label="Pyetje të shpejta"><button type="button" data-chat-question="Cili është statusi i termineve të mia?">Terminet</button><button type="button" data-chat-question="Sa kam paguar dhe sa më ka mbetur?">Faturat</button><button type="button" data-chat-question="Si rezervoj një termin?">Rezervimi</button><button type="button" data-chat-question="Cili është orari i klinikës?">Orari</button><button type="button" data-chat-question="Cilët mjekë punojnë në klinikë?">Mjekët</button><button type="button" data-chat-question="Cilat shërbime ofron klinika dhe sa kushtojnë?">Shërbimet</button><button type="button" data-chat-question="Cili është statusi i analizave të mia?">Analizat</button></div>
                    <form class="clinic-chat-form" data-chat-form><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><label class="clinic-chat-sr-only" for="clinic-chat-input">Shkruani pyetjen</label><input id="clinic-chat-input" name="question" type="text" maxlength="1000" autocomplete="off" placeholder="Shkruani pyetjen…" required><button class="button button-primary button-sm" type="submit">Dërgo</button></form>
                </section>
                <button class="clinic-chat-toggle" type="button" data-chat-toggle aria-controls="clinic-chat-panel" aria-expanded="false"><span aria-hidden="true">✦</span> Ndihmë</button>
            </div>
            <?php elseif ($authRole === 'recepsionist'): ?>
            <?php
            $openChatCount = 0;
            if (isset($pdo) && $pdo instanceof PDO) {
                try { $openChatCount = (int) $pdo->query("SELECT COUNT(*) FROM biseda WHERE statusi = 'hapur' AND kerkon_recepcionista = 1")->fetchColumn(); } catch (Throwable $exception) { $openChatCount = 0; }
            }
            ?>
            <div class="clinic-chat" data-clinic-chat data-chat-role="recepsionist">
                <section class="clinic-chat-panel" id="clinic-chat-panel" aria-label="Bisedat e pacientëve" hidden>
                    <header class="clinic-chat-header"><div><strong>Bisedat e pacientëve</strong><small><?= h($openChatCount) ?> kërkojnë përgjigje</small></div><button class="clinic-chat-close" type="button" data-chat-close aria-label="Mbyll panelin">×</button></header>
                    <div class="clinic-chat-messages"><p class="clinic-chat-message is-assistant">Shihni mesazhet e pacientëve, historikun, përgjigjuni dhe mbyllni bisedat nga inbox-i i recepsionit.</p></div>
                    <div class="clinic-chat-prompts"><a class="button button-primary button-sm" href="<?= h(APP_BASE_URL) ?>/bisedat/lista.php?statusi=hapur">Hap inbox-in<?= $openChatCount > 0 ? ' · ' . h($openChatCount) : '' ?></a></div>
                </section>
                <button class="clinic-chat-toggle" type="button" data-chat-toggle aria-controls="clinic-chat-panel" aria-expanded="false"><span aria-hidden="true">✦</span> Bisedat<?= $openChatCount > 0 ? ' · ' . h($openChatCount) : '' ?></button>
            </div>
            <?php endif; ?>
            <footer class="site-footer">
                <div class="footer-inner">
                    <span><strong>Klinika</strong> · Sistem i integruar për menaxhimin e klinikave mjekësore</span>
                    <span>© <?= date('Y') ?> · Prototip edukativ PHP / MySQL</span>
                </div>
            </footer>
        </div>
    </div>
    <script src="<?= h(APP_BASE_URL) ?>/assets/js/app.js" defer></script>
    <script src="<?= h(APP_BASE_URL) ?>/assets/js/charts.js" defer></script>
    <script src="<?= h(APP_BASE_URL) ?>/assets/js/billing.js" defer></script>
    <script src="<?= h(APP_BASE_URL) ?>/assets/js/calendar.js" defer></script>
</body>
</html>
