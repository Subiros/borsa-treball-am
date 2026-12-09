<?php
require 'config.php';

// Obtenir totes les ofertes, el nom de l'empresa i el recompte d'inscrits
$stmt = $pdo->query("
    SELECT o.*, u.nom AS empresa_nom,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_inscrits
    FROM ofertes o 
    JOIN usuaris u ON o.empresa_id = u.id 
    ORDER BY o.creada_el DESC
");
$ofertes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <div class="container">
            <a href="index.php" class="logo">Borsa de Treball Aula Magna</a>
            <nav>
                <a href="index.php">Ofertes</a>
                <?php if (isset($_SESSION['usuari_id'])): ?>
                    <?php if ($_SESSION['rol'] === 'admin'): ?>
                        <a href="admin.php" style="font-weight: 600;">Panell Admin</a>
                    <?php elseif ($_SESSION['rol'] === 'empresa'): ?>
                        <a href="empresa.php">Panell Empresa</a>
                    <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                        <a href="perfil.php" class="nav-profile">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            Perfil
                        </a>
                    <?php endif; ?>
                    <?php include 'notificacions_widget.php'; ?>
                    <a href="logout.php">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
                <?php else: ?>
                    <a href="auth.php">Accedir / Registrar-se</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <div class="container">
        <h1>Ofertes disponibles</h1>
        <p class="subtitle">Explora les vacants i entra a cada oferta per veure'n els detalls i inscriure't.</p>

        <?php if (empty($ofertes)): ?>
            <div class="card">
                <p>Encara no hi ha ofertes publicades.</p>
            </div>
        <?php else: ?>
            <?php foreach ($ofertes as $oferta): ?>
                <?php
                $avui = date('Y-m-d');
                $tancada = (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);
                ?>
                <div class="card card-clickable" cursor="pointer"
                    onclick="window.location.href='oferta.php?id=<?= $oferta['id'] ?>'">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                        <div>
                            <h3>
                                <a href="oferta.php?id=<?= $oferta['id'] ?>" style="color: inherit; text-decoration: none;">
                                    <?= htmlspecialchars($oferta['titol']) ?>
                                </a>
                            </h3>
                            <p class="subtitle" style="margin-bottom: 12px;">
                                <strong><?= htmlspecialchars($oferta['empresa_nom']) ?></strong> ·
                                <?= htmlspecialchars($oferta['ubicacio']) ?>
                                <?= !empty($oferta['sou']) ? ' · ' . htmlspecialchars($oferta['sou']) : '' ?>
                            </p>
                        </div>
                        <?php if ($tancada): ?>
                            <span class="badge badge-closed">Inscripció tancada</span>
                        <?php endif; ?>
                    </div>

                    <!-- Màxim 3 línies de descripció -->
                    <!-- <p class="text-clamp-3"><?= htmlspecialchars($oferta['descripcio']) ?></p>  -->

                    <div class="card-footer">
                        <span style="font-size: 0.88rem; color: var(--muted);">
                            <?= $oferta['total_inscrits'] ?>
                            <?= $oferta['total_inscrits'] == 1 ? 'candidat inscrit' : 'candidats inscrits' ?>
                        </span>
                        <a href="oferta.php?id=<?= $oferta['id'] ?>" class="btn btn-outline" style="padding: 8px 16px;">Veure
                            oferta</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</body>

</html>