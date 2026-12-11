<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id'])) {
    header("Location: auth.php");
    exit;
}

$usuari_id = (int)$_SESSION['usuari_id'];
$notif_seleccionada = null;
$missatge_feedback = '';

// 1. Alternar estat Llegit / No llegit des de la llista
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_llegida'])) {
    $target_id = (int)$_POST['notif_id'];
    $nou_estat = (int)$_POST['nou_estat'];
    $stmtToggle = $pdo->prepare("UPDATE notificacions SET llegida = ? WHERE id = ? AND usuari_id = ?");
    $stmtToggle->execute([$nou_estat, $target_id, $usuari_id]);
    header("Location: notificacions.php");
    exit;
}

// 2. Eliminar una notificació
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_notif'])) {
    $del_id = (int)$_POST['notif_id'];
    $stmtDel = $pdo->prepare("DELETE FROM notificacions WHERE id = ? AND usuari_id = ?");
    $stmtDel->execute([$del_id, $usuari_id]);
    header("Location: notificacions.php");
    exit;
}

// 3. Respondre a un missatge directe (Empresa <-> Candidat) conservant l'historial
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['respondre_missatge'])) {
    $destinatari_id = (int)$_POST['destinatari_id'];
    $assumpte_original = trim($_POST['assumpte_original']);
    $text_resposta = trim($_POST['text_resposta']);
    $notif_actual_id = (int)$_POST['notif_actual_id'];

    if ($destinatari_id > 0 && $text_resposta !== '') {
        // Obtenir el cos del missatge actual per arrossegar l'historial
        $stmtOrig = $pdo->prepare("SELECT missatge, creada_el FROM notificacions WHERE id = ? AND usuari_id = ?");
        $stmtOrig->execute([$notif_actual_id, $usuari_id]);
        $orig = $stmtOrig->fetch(PDO::FETCH_ASSOC);

        $meu_nom = $_SESSION['nom'];
        $titol_resp = "Re: " . preg_replace('/^Re:\s*/i', '', $assumpte_original);

        // Construir el cos amb la nova resposta a dalt i l'historial citat a sota
        $cos_complet = $text_resposta;
        if ($orig) {
            $data_orig = date('d/m/Y H:i', strtotime($orig['creada_el']));
            $cos_complet .= "\n\n----------------------------------------\nMissatge anterior (" . $data_orig . "):\n" . $orig['missatge'];
        }

        // 1) Enviar la notificació al destinatari amb tot l'historial
        $stmtResp = $pdo->prepare("INSERT INTO notificacions (usuari_id, remitent_id, titol, missatge, enllac) VALUES (?, ?, ?, ?, NULL)");
        $stmtResp->execute([$destinatari_id, $usuari_id, $titol_resp, $cos_complet]);

        // 2) Guardar també la meva resposta dins del meu propi missatge perquè em quedi constància
        $nou_cos_propi = $orig['missatge'] . "\n\n----------------------------------------\nLa teva resposta (" . date('d/m/Y H:i') . "):\n" . $text_resposta;
        $stmtUpdatePropi = $pdo->prepare("UPDATE notificacions SET missatge = ? WHERE id = ? AND usuari_id = ?");
        $stmtUpdatePropi->execute([$nou_cos_propi, $notif_actual_id, $usuari_id]);

        $missatge_feedback = "Resposta enviada i desada a l'historial!";
    }
}

// 4. Enviar report d'error / correu intern a l'Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_admin'])) {
    $assumpte = trim($_POST['assumpte']);
    $descripcio_error = trim($_POST['descripcio_error']);

    if ($assumpte !== '' && $descripcio_error !== '') {
        $stmtUser = $pdo->prepare("SELECT nom, email, rol FROM usuaris WHERE id = ?");
        $stmtUser->execute([$usuari_id]);
        $remitent = $stmtUser->fetch(PDO::FETCH_ASSOC);

        $admins = $pdo->query("SELECT id FROM usuaris WHERE rol = 'admin'")->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($admins)) {
            $titol_notif = "[Incidència / Contacte] " . $assumpte;
            $cos_notif = "Usuari: " . $remitent['nom'] . " (" . $remitent['email'] . " - Rol: " . $remitent['rol'] . ")\n\n" . $descripcio_error;

            $stmtInsert = $pdo->prepare("INSERT INTO notificacions (usuari_id, remitent_id, titol, missatge, enllac) VALUES (?, ?, ?, ?, 'admin.php')");
            foreach ($admins as $admin_id) {
                $stmtInsert->execute([$admin_id, $usuari_id, $titol_notif, $cos_notif]);
            }
            $missatge_feedback = "Missatge enviat correctament a l'administrador.";
        }
    }
}

// 5. Si estem obrint un correu concret (?id=X)
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $notif_id = (int)$_GET['id'];

    // Marcar-lo com a llegit automàticament en entrar
    $stmtMark = $pdo->prepare("UPDATE notificacions SET llegida = 1 WHERE id = ? AND usuari_id = ?");
    $stmtMark->execute([$notif_id, $usuari_id]);

    // Carregar el missatge i les dades de qui l'ha enviat
    $stmtOne = $pdo->prepare("
        SELECT n.*, u.nom AS remitent_nom
        FROM notificacions n
        LEFT JOIN usuaris u ON n.remitent_id = u.id
        WHERE n.id = ? AND n.usuari_id = ?
    ");
    $stmtOne->execute([$notif_id, $usuari_id]);
    $notif_seleccionada = $stmtOne->fetch(PDO::FETCH_ASSOC);

    if (!$notif_seleccionada) {
        header("Location: notificacions.php");
        exit;
    }
} else {
    // Si estem a la safata general, carregar la llista
    $stmtAll = $pdo->prepare("SELECT * FROM notificacions WHERE usuari_id = ? ORDER BY creada_el DESC");
    $stmtAll->execute([$usuari_id]);
    $totes_notifs = $stmtAll->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $notif_seleccionada ? htmlspecialchars($notif_seleccionada['titol']) : 'Notificacions' ?> - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">

    <?php if ($missatge_feedback): ?>
        <div class="alert"><?= htmlspecialchars($missatge_feedback) ?></div>
    <?php endif; ?>

    <?php if ($notif_seleccionada): ?>
        <!-- =========================================================
             PÀGINA DE LECTURA DEL MISSATGE (NOMÉS AQUEST MISSATGE)
             ========================================================= -->
        <div style="margin-bottom: 16px;">
            <a href="notificacions.php" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.88rem;">← Tornar a la bústia</a>
        </div>

        <div class="card">
            <div style="border-bottom: 1px solid var(--border); padding-bottom: 14px; margin-bottom: 18px;">
                <span style="font-size: 0.82rem; color: var(--muted);">
                    <?= date('d/m/Y \a \l\e\s H:i', strtotime($notif_seleccionada['creada_el'])) ?>
                    <?php if (!empty($notif_seleccionada['remitent_nom'])): ?>
                        · Enviat per <strong><?= htmlspecialchars($notif_seleccionada['remitent_nom']) ?></strong>
                    <?php endif; ?>
                </span>
                <h1 style="margin-top: 6px; margin-bottom: 0; font-size: 1.45rem;">
                    <?= htmlspecialchars($notif_seleccionada['titol']) ?>
                </h1>
            </div>

            <?php
            // Separar el missatge nou de l'historial citat
            $parts_missatge = explode("\n\n----------------------------------------\n", $notif_seleccionada['missatge']);
            $missatge_principal = array_shift($parts_missatge);
            ?>

            <p style="white-space: pre-line; font-size: 1rem; line-height: 1.65; margin-bottom: 22px;">
                <?= htmlspecialchars($missatge_principal) ?>
            </p>

            <?php if (!empty($parts_missatge)): ?>
                <div style="margin-bottom: 22px; display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($parts_missatge as $bloc_historial): ?>
                        <div style="background: var(--bg); border-left: 3px solid var(--border); padding: 12px 16px; border-radius: 0 6px 6px 0; font-size: 0.92rem; color: var(--muted); white-space: pre-line;">
                            <?= htmlspecialchars($bloc_historial) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($notif_seleccionada['enllac']) && $notif_seleccionada['enllac'] !== 'perfil.php'): ?>
                <div style="margin-bottom: 16px;">
                    <a href="<?= htmlspecialchars($notif_seleccionada['enllac']) ?>" class="btn">Veure usuari relacionat →</a>
                </div>
            <?php endif; ?>

            <!-- Formulari de resposta si el missatge l'ha enviat un usuari (empresa o candidat) -->
            <?php if (!empty($notif_seleccionada['remitent_id'])): ?>
                <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border);">
                    <h3 style="margin-bottom: 8px;">Respondre a <?= htmlspecialchars($notif_seleccionada['remitent_nom']) ?></h3>
                    <form method="POST">
                        <input type="hidden" name="notif_actual_id" value="<?= (int)$notif_seleccionada['id'] ?>">
                        <input type="hidden" name="destinatari_id" value="<?= (int)$notif_seleccionada['remitent_id'] ?>">
                        <input type="hidden" name="assumpte_original" value="<?= htmlspecialchars($notif_seleccionada['titol']) ?>">
                        <textarea name="text_resposta" rows="4" placeholder="Escriu la teva resposta aquí..." required></textarea>
                        <button type="submit" name="respondre_missatge">Enviar resposta</button>
                    </form>
                </div>
            <?php else: ?>
                <div style="margin-top: 20px; padding-top: 14px; border-top: 1px solid var(--border); font-size: 0.85rem; color: var(--muted);">
                    Notificació informativa del sistema (no admet resposta).
                </div>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <!-- =========================================================
             LLISTA GENERAL DE NOTIFICACIONS
             ========================================================= -->
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
            <div>
                <h1 style="margin-bottom: 4px;">Les meves notificacions</h1>
                <p class="subtitle" style="margin-bottom: 0;">Fes clic sobre qualsevol missatge per obrir-lo i llegir-lo.</p>
            </div>

            <?php if ($_SESSION['rol'] !== 'admin'): ?>
                <button type="button" class="btn btn-outline" onclick="toggleFormAdmin()">
                    Reportar error / Contactar Admin
                </button>
            <?php endif; ?>
        </div>

        <!-- Formulari desplegable per contactar amb l'Admin -->
        <?php if ($_SESSION['rol'] !== 'admin'): ?>
            <div id="box-contacte-admin" class="card" style="display: none; border-top-color: #dc2626;">
                <h2>Enviar incidència o consulta a l'Administrador</h2>
                <p class="subtitle">Explica quin error has trobat o en què et podem ajudar.</p>
                <form method="POST">
                    <input type="text" name="assumpte" placeholder="Assumpte *" required>
                    <textarea name="descripcio_error" rows="4" placeholder="Detalla què ha passat..." required></textarea>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="submit" name="enviar_admin">Enviar a l'Administrador</button>
                        <button type="button" class="btn btn-outline" onclick="toggleFormAdmin()">Cancel·lar</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <?php if (empty($totes_notifs)): ?>
                <p class="subtitle" style="margin-bottom: 0;">No tens cap notificació a la bústia.</p>
            <?php else: ?>
                <div>
                    <?php foreach ($totes_notifs as $n): ?>
                        <?php $es_llegida = ($n['llegida'] == 1); ?>
                        <div style="padding: 14px 0; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                            
                            <!-- Clicar a sobre obre la pàgina neta del missatge -->
                            <a href="notificacions.php?id=<?= $n['id'] ?>" style="flex: 1; min-width: 220px; text-decoration: none; color: inherit; display: block;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <?php if (!$es_llegida): ?>
                                        <span style="width: 8px; height: 8px; border-radius: 50%; background: #dc2626; flex-shrink: 0;"></span>
                                    <?php endif; ?>
                                    <span style="font-weight: <?= $es_llegida ? '500' : '700' ?>; color: var(--text);">
                                        <?= htmlspecialchars($n['titol']) ?>
                                    </span>
                                </div>
                                <p style="font-size: 0.9rem; color: var(--muted); margin-top: 3px; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden;">
                                    <?= htmlspecialchars($n['missatge']) ?>
                                </p>
                                <span style="font-size: 0.78rem; color: var(--muted);">
                                    <?= date('d/m/Y H:i', strtotime($n['creada_el'])) ?>
                                </span>
                            </a>

                            <!-- Botó alternatiu Llegit/No llegit + Eliminar -->
                            <div style="display: flex; gap: 8px; align-items: center; flex-shrink: 0;">
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="notif_id" value="<?= $n['id'] ?>">
                                    <input type="hidden" name="nou_estat" value="<?= $es_llegida ? '0' : '1' ?>">
                                    <button type="submit" name="toggle_llegida" class="btn-outline" style="padding: 5px 10px; font-size: 0.82rem;">
                                        <?= $es_llegida ? 'Marcar com a no llegit' : 'Marcar com a llegit' ?>
                                    </button>
                                </form>

                                <form method="POST" style="margin: 0;" onsubmit="return confirm('Eliminar aquesta notificació?');">
                                    <input type="hidden" name="notif_id" value="<?= $n['id'] ?>">
                                    <button type="submit" name="eliminar_notif" class="btn-outline" style="padding: 5px 9px; font-size: 0.82rem; color: #dc2626;">✕</button>
                                </form>
                            </div>

                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <script>
        function toggleFormAdmin() {
            const box = document.getElementById('box-contacte-admin');
            box.style.display = (box.style.display === 'none') ? 'block' : 'none';
        }
        </script>
    <?php endif; ?>

</div>

</body>
</html>