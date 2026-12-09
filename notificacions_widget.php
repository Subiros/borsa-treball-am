<?php
if (isset($_SESSION['usuari_id'])):
    $uid_notif = (int) $_SESSION['usuari_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['marcar_llegides'])) {
        $stmtMark = $pdo->prepare("UPDATE notificacions SET llegida = 1 WHERE usuari_id = ?");
        $stmtMark->execute([$uid_notif]);
    }

    $stmtNotif = $pdo->prepare("SELECT * FROM notificacions WHERE usuari_id = ? ORDER BY creada_el DESC LIMIT 10");
    $stmtNotif->execute([$uid_notif]);
    $llista_notifs = $stmtNotif->fetchAll(PDO::FETCH_ASSOC);

    $no_llegides = 0;
    foreach ($llista_notifs as $n) {
        if ($n['llegida'] == 0)
            $no_llegides++;
    }
    ?>
    <div class="notif-wrapper">
        <button type="button" class="notif-bell-btn" onclick="toggleNotifPopup(event)" aria-label="Notificacions">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
            </svg>
            <?php if ($no_llegides > 0): ?>
                <span class="notif-badge"><?= $no_llegides ?></span>
            <?php endif; ?>
        </button>

        <div id="notif-popup" class="notif-popup">
            <div class="notif-popup-header">
                <strong>Notificacions</strong>
                <?php if ($no_llegides > 0): ?>
                    <form method="POST" style="margin: 0;">
                        <button type="submit" name="marcar_llegides" class="notif-mark-btn">Marcar llegides</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="notif-popup-body">
                <?php if (empty($llista_notifs)): ?>
                    <p class="notif-empty">No tens cap notificació encara.</p>
                <?php else: ?>
                    <?php foreach ($llista_notifs as $n): ?>
                        <div class="notif-item <?= $n['llegida'] == 0 ? 'unread' : '' ?>">
                            <div class="notif-title"><?= htmlspecialchars($n['titol']) ?></div>
                            <div class="notif-msg"
                                style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= htmlspecialchars($n['missatge']) ?>
                            </div>
                            <div class="notif-footer">
                                <span><?= date('d/m/Y H:i', strtotime($n['creada_el'])) ?></span>
                                <a href="notificacions.php?id=<?= $n['id'] ?>">Veure →</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div style="padding: 10px; text-align: center; background: var(--bg); border-top: 1px solid var(--border);">
                <a href="notificacions.php"
                    style="font-size: 0.85rem; font-weight: 600; color: var(--brand); text-decoration: none;">
                    Obrir la bústia completa
                </a>
            </div>
        </div>
    </div>

    <script>
        function toggleNotifPopup(e) {
            e.stopPropagation();
            const popup = document.getElementById('notif-popup');
            popup.classList.toggle('open');
        }
        document.addEventListener('click', function (e) {
            const popup = document.getElementById('notif-popup');
            if (popup && !popup.contains(e.target)) {
                popup.classList.remove('open');
            }
        });
    </script>
<?php endif; ?>