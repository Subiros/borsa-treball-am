<?php
require 'config.php';

if (!isset($_SESSION['usuari_id'])) {
    header("Location: auth.php");
    exit;
}

$usuari_id = (int)$_SESSION['usuari_id'];
$notif_seleccionada = null;
$missatge_feedback = '';

// 1. Si venim de clicar "Veure" a una notificació concreta
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $notif_id = (int)$_GET['id'];

    $stmtMark = $pdo->prepare("UPDATE notificacions SET llegida = 1 WHERE id = ? AND usuari_id = ?");
    $stmtMark->execute([$notif_id, $usuari_id]);

    $stmtOne = $pdo->prepare("SELECT * FROM notificacions WHERE id = ? AND usuari_id = ?");
    $stmtOne->execute([$notif_id, $usuari_id]);
    $notif_seleccionada = $stmtOne->fetch(PDO::FETCH_ASSOC);
}

// 2. Enviar report d'error / correu intern a l'Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_admin'])) {
    $assumpte = trim($_POST['assumpte']);
    $descripcio_error = trim($_POST['descripcio_error']);

    if ($assumpte !== '' && $descripcio_error !== '') {
        // Obtenir dades del remitent
        $stmtUser = $pdo->prepare("SELECT nom, email, rol FROM usuaris WHERE id = ?");
        $stmtUser->execute([$usuari_id]);
        $remitent = $stmtUser->fetch(PDO::FETCH_ASSOC);

        // Buscar tots els administradors del sistema
        $admins = $pdo->query("SELECT id FROM usuaris WHERE rol = 'admin'")->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($admins)) {
            $titol_notif = "[Incidència / Contacte] " . $assumpte;
            $cos_notif = "Usuari: " . $remitent['nom'] . " (" . $remitent['email'] . " - Rol: " . $remitent['rol'] . ")\n\n" . $descripcio_error;

            $stmtInsert = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, 'admin.php')");
            foreach ($admins as $admin_id) {
                $stmtInsert->execute([$admin_id, $titol_notif, $cos_notif]);
            }
            $missatge_feedback = "Missatge enviat correctament a l'administrador. Et respondrem aviat!";
        } else {
            $missatge_feedback = "Ara mateix no hi ha cap administrador configurat al sistema.";
        }
    }
}

// 3. Eliminar una notificació
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_notif'])) {
    $del_id = (int)$_POST['notif_id'];
    $stmtDel = $pdo->prepare("DELETE FROM notificacions WHERE id = ? AND usuari_id = ?");
    $stmtDel->execute([$del_id, $usuari_id]);
    header("Location: notificacions.php");
    exit;
}

// Obtenir totes les notificacions de l'usuari
$stmtAll = $pdo->prepare("SELECT * FROM notificacions WHERE usuari_id = ? ORDER BY creada_el DESC");
$stmtAll->execute([$usuari_id]);
$totes_notifs = $stmtAll->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificacions - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header>
    <div class="container">
        <a href="index.php" class="logo">BorsaTreball.</a>
        <nav>
            <a href="index.php">Ofertes</a>
            <?php if ($_SESSION['rol'] === 'empresa'): ?>
                <a href="empresa.php">Panell Empresa</a>
            <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                <a href="perfil.php">El meu perfil</a>
            <?php elseif ($_SESSION['rol'] === 'admin'): ?>
                <a href="admin.php">Panell Admin</a>
            <?php endif; ?>
            <?php include 'notificacions_widget.php'; ?>
            <a href="logout.php">Sortir</a>
        </nav>
    </div>
</header>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin-bottom: 4px;">Les meves notificacions</h1>
            <p class="subtitle" style="margin-bottom: 0;">Bústia d'avisos i missatges rebuts.</p>
        </div>

        <?php if ($_SESSION['rol'] !== 'admin'): ?>
            <button type="button" class="btn btn-outline" onclick="toggleFormAdmin()">
                Reportar error / Contactar Admin
            </button>
        <?php endif; ?>
    </div>

    <?php if ($missatge_feedback): ?>
        <div class="alert"><?= htmlspecialchars($missatge_feedback) ?></div>
    <?php endif; ?>

    <!-- FORMULARI DESPLEGABLE PER ENVIAR UN ERROR / CORREU A L'ADMIN -->
    <?php if ($_SESSION['rol'] !== 'admin'): ?>
        <div id="box-contacte-admin" class="card" style="display: none; border-top-color: #dc2626;">
            <h2>Enviar incidència o consulta a l'Administrador</h2>
            <p class="subtitle">Explica quin error has trobat o en què et podem ajudar. Li arribarà directament a la bústia de l'admin.</p>
            <form method="POST">
                <input type="text" name="assumpte" placeholder="Assumpte (ex: Error en pujar el CV / Problema amb una oferta) *" required>
                <textarea name="descripcio_error" rows="4" placeholder="Detalla què ha passat..." required></textarea>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="submit" name="enviar_admin">Enviar a l'Administrador</button>
                    <button type="button" class="btn btn-outline" onclick="toggleFormAdmin()">Cancel·lar</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- NOTIFICACIÓ OBERTA EN DETALL -->
    <?php if ($notif_seleccionada): ?>
        <div class="card" style="background: var(--brand-light); border-left: 4px solid var(--brand);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap;">
                <div>
                    <span style="font-size: 0.8rem; color: var(--muted);">
                        Rebut el <?= date('d/m/Y \a \l\e\s H:i', strtotime($notif_seleccionada['creada_el'])) ?>
                    </span>
                    <h2 style="margin-top: 4px;"><?= htmlspecialchars($notif_seleccionada['titol']) ?></h2>
                </div>
                <a href="notificacions.php" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.85rem; background: #fff;">Tancar lectura</a>
            </div>

            <p style="margin: 16px 0 22px 0; white-space: pre-line; font-size: 1rem;">
                <?= htmlspecialchars($notif_seleccionada['missatge']) ?>
            </p>

            <?php if (!empty($notif_seleccionada['enllac']) && $notif_seleccionada['enllac'] !== 'perfil.php'): ?>
                <a href="<?= htmlspecialchars($notif_seleccionada['enllac']) ?>" class="btn">Anar a l'enllaç relacionat →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- HISTORIAL COMPLET DE NOTIFICACIONS -->
    <div class="card">
        <h2>Historial complet (<?= count($totes_notifs) ?>)</h2>
        <?php if (empty($totes_notifs)): ?>
            <p class="subtitle" style="margin-bottom: 0;">No tens cap notificació a la bústia.</p>
        <?php else: ?>
            <div style="margin-top: 12px;">
                <?php foreach ($totes_notifs as $n): ?>
                    <div style="padding: 14px 0; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                        <div style="flex: 1; min-width: 220px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <?php if ($n['llegida'] == 0): ?>
                                    <span style="width: 8px; height: 8px; border-radius: 50%; background: #dc2626; display: inline-block;"></span>
                                <?php endif; ?>
                                <a href="notificacions.php?id=<?= $n['id'] ?>" style="font-weight: 600; color: var(--text); text-decoration: none;">
                                    <?= htmlspecialchars($n['titol']) ?>
                                </a>
                            </div>
                            <p style="font-size: 0.9rem; color: var(--muted); margin-top: 4px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= htmlspecialchars($n['missatge']) ?>
                            </p>
                            <span style="font-size: 0.78rem; color: var(--muted);">
                                <?= date('d/m/Y H:i', strtotime($n['creada_el'])) ?>
                            </span>
                        </div>

                        <div style="display: flex; gap: 8px; align-items: center;">
                            <a href="notificacions.php?id=<?= $n['id'] ?>" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.85rem;">Llegir</a>
                            <form method="POST" style="margin: 0;" onsubmit="return confirm('Eliminar aquesta notificació?');">
                                <input type="hidden" name="notif_id" value="<?= $n['id'] ?>">
                                <button type="submit" name="eliminar_notif" class="btn-outline" style="padding: 5px 10px; font-size: 0.85rem; color: #dc2626;">✕</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleFormAdmin() {
    const box = document.getElementById('box-contacte-admin');
    box.style.display = (box.style.display === 'none') ? 'block' : 'none';
}
</script>

</body>
</html>