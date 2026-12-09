<?php
require 'config.php';

if (!isset($_SESSION['usuari_id']) || !in_array($_SESSION['rol'], ['empresa', 'admin'])) {
    header("Location: index.php");
    exit;
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: empresa.php");
    exit;
}

$candidat_id = (int)$_GET['id'];
$missatge_estat = '';

// Obtenir dades del candidat
$stmt = $pdo->prepare("SELECT id, nom, email, foto_perfil, creat_el FROM usuaris WHERE id = ? AND rol = 'candidat'");
$stmt->execute([$candidat_id]);
$candidat = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$candidat) {
    header("Location: empresa.php");
    exit;
}

// Processar enviament de missatge directe al candidat
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_missatge'])) {
    $text_missatge = trim($_POST['missatge_text']);
    if ($text_missatge !== '') {
        $remitent = $_SESSION['nom'];
        $titol_notif = "Missatge de " . $remitent;
        $stmtNotif = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, NULL)");
        $stmtNotif->execute([$candidat_id, $titol_notif, $text_missatge]);
        $missatge_estat = "Missatge enviat! El candidat rebrà una notificació.";
    }
}

// Obtenir experiència laboral
$stmt = $pdo->prepare("SELECT * FROM experiencies WHERE candidat_id = ? ORDER BY actualment DESC, data_inici DESC");
$stmt->execute([$candidat_id]);
$experiencies = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfil de <?= htmlspecialchars($candidat['nom']) ?> - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header>
    <div class="container">
        <a href="index.php" class="logo">BorsaTreball.</a>
        <nav>
            <a href="<?= $_SESSION['rol'] === 'admin' ? 'admin.php' : 'empresa.php' ?>">← Tornar al Panell</a>
            <?php include 'notificacions_widget.php'; ?>
            <?php include 'notificacions_widget.php'; ?>
            <a href="logout.php">Sortir</a>
        </nav>
    </div>
</header>

<div class="container">
    <?php if ($missatge_estat): ?>
        <div class="alert"><?= htmlspecialchars($missatge_estat) ?></div>
    <?php endif; ?>

    <!-- Capçalera del candidat -->
    <div class="card">
        <div class="profile-header">
            <?php if (!empty($candidat['foto_perfil']) && file_exists($candidat['foto_perfil'])): ?>
                <img src="<?= htmlspecialchars($candidat['foto_perfil']) ?>" alt="Foto" class="avatar-large">
            <?php else: ?>
                <div class="avatar-large"><?= strtoupper(substr($candidat['nom'], 0, 1)) ?></div>
            <?php endif; ?>
            <div>
                <h1 style="margin-bottom: 4px;"><?= htmlspecialchars($candidat['nom']) ?></h1>
                <p class="subtitle" style="margin-bottom: 0;">
                    <a href="mailto:<?= htmlspecialchars($candidat['email']) ?>" style="color: var(--brand); text-decoration: none;">
                        <?= htmlspecialchars($candidat['email']) ?>
                    </a>
                </p>
            </div>
        </div>
    </div>

    <!-- Enviar missatge directe al candidat -->
    <div class="card">
        <h2>Enviar missatge al candidat</h2>
        <p class="subtitle">Li arribarà directament a la seva bústia de notificacions dins de la web.</p>
        <form method="POST">
            <textarea name="missatge_text" rows="3" placeholder="Hola <?= htmlspecialchars($candidat['nom']) ?>, ens agradaria concertar una entrevista amb tu..." required></textarea>
            <button type="submit" name="enviar_missatge">Enviar missatge</button>
        </form>
    </div>

    <!-- Experiència laboral -->
    <div class="card">
        <h2>Experiència Laboral</h2>
        <?php if (empty($experiencies)): ?>
            <p class="subtitle" style="margin-bottom: 0;">Aquest candidat encara no ha afegit experiència laboral al seu perfil.</p>
        <?php else: ?>
            <div style="margin-top: 16px;">
                <?php foreach ($experiencies as $exp): ?>
                    <div class="exp-item">
                        <h3 style="margin-bottom: 2px;"><?= htmlspecialchars($exp['carrec']) ?></h3>
                        <p style="font-weight: 500; font-size: 0.95rem;"><?= htmlspecialchars($exp['empresa']) ?></p>
                        <p class="subtitle" style="margin-bottom: 8px; font-size: 0.85rem;">
                            <?= date('m/Y', strtotime($exp['data_inici'])) ?> — 
                            <?= $exp['actualment'] ? 'Actualment' : date('m/Y', strtotime($exp['data_fi'])) ?>
                        </p>
                        <p style="font-size: 0.95rem; white-space: pre-line;"><?= htmlspecialchars($exp['funcions']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>