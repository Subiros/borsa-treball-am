<?php
require 'config.php';

// Només accessible per a empreses i administradors
if (!isset($_SESSION['usuari_id']) || !in_array($_SESSION['rol'], ['empresa', 'admin'])) {
    header("Location: index.php");
    exit;
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: empresa.php");
    exit;
}

$candidat_id = (int) $_GET['id'];

// Obtenir dades del candidat
$stmt = $pdo->prepare("SELECT id, nom, email, foto_perfil, creat_el FROM usuaris WHERE id = ? AND rol = 'candidat'");
$stmt->execute([$candidat_id]);
$candidat = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$candidat) {
    header("Location: empresa.php");
    exit;
}

// Obtenir la seva experiència laboral
$stmt = $pdo->prepare("SELECT * FROM experiencies WHERE candidat_id = ? ORDER BY actualment DESC, data_inici DESC");
$stmt->execute([$candidat_id]);
$experiencies = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfil de
        <?= htmlspecialchars($candidat['nom']) ?> - Borsa de Treball
    </title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <div class="container">
            <a href="index.php" class="logo">BorsaTreball.</a>
            <nav>
                <a href="<?= $_SESSION['rol'] === 'admin' ? 'admin.php' : 'empresa.php' ?>">← Tornar al Panell</a>
                <a href="logout.php">Sortir</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <div class="card">
            <div class="profile-header">
                <?php if (!empty($candidat['foto_perfil']) && file_exists($candidat['foto_perfil'])): ?>
                    <img src="<?= htmlspecialchars($candidat['foto_perfil']) ?>" alt="Foto" class="avatar-large">
                <?php else: ?>
                    <div class="avatar-large">
                        <?= strtoupper(substr($candidat['nom'], 0, 1)) ?>
                    </div>
                <?php endif; ?>
                <div>
                    <h1 style="margin-bottom: 4px;">
                        <?= htmlspecialchars($candidat['nom']) ?>
                    </h1>
                    <p class="subtitle" style="margin-bottom: 0;">
                        <a href="mailto:<?= htmlspecialchars($candidat['email']) ?>"
                            style="color: var(--brand); text-decoration: none;">
                            <?= htmlspecialchars($candidat['email']) ?>
                        </a>
                    </p>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Experiència Laboral</h2>
            <?php if (empty($experiencies)): ?>
                <p class="subtitle" style="margin-bottom: 0;">Aquest candidat encara no ha afegit experiència laboral al seu
                    perfil.</p>
            <?php else: ?>
                <div style="margin-top: 16px;">
                    <?php foreach ($experiencies as $exp): ?>
                        <div class="exp-item">
                            <h3 style="margin-bottom: 2px;">
                                <?= htmlspecialchars($exp['carrec']) ?>
                            </h3>
                            <p style="font-weight: 500; font-size: 0.95rem;">
                                <?= htmlspecialchars($exp['empresa']) ?>
                            </p>
                            <p class="subtitle" style="margin-bottom: 8px; font-size: 0.85rem;">
                                <?= date('m/Y', strtotime($exp['data_inici'])) ?> —
                                <?= $exp['actualment'] ? 'Actualment' : date('m/Y', strtotime($exp['data_fi'])) ?>
                            </p>
                            <p style="font-size: 0.95rem; white-space: pre-line;">
                                <?= htmlspecialchars($exp['funcions']) ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</body>

</html>