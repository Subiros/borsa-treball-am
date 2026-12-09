<?php
require 'config.php';

// Protegir la pàgina perquè només hi entrin empreses
if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'empresa') {
    header("Location: auth.php");
    exit;
}

$empresa_id = $_SESSION['usuari_id'];
$missatge = '';

// Publicar nova oferta
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publicar'])) {
    $titol = trim($_POST['titol']);
    $ubicacio = trim($_POST['ubicacio']);
    $descripcio = trim($_POST['descripcio']);

    $stmt = $pdo->prepare("INSERT INTO ofertes (empresa_id, titol, ubicacio, descripcio) VALUES (?, ?, ?, ?)");
    $stmt->execute([$empresa_id, $titol, $ubicacio, $descripcio]);
    $missatge = "Oferta publicada correctament!";
}

// Obtenir les ofertes d'aquesta empresa
$stmt = $pdo->prepare("SELECT * FROM ofertes WHERE empresa_id = ? ORDER BY creada_el DESC");
$stmt->execute([$empresa_id]);
$les_meves_ofertes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panell d'Empresa - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header>
    <div class="container">
        <a href="index.php" class="logo">BorsaTreball.</a>
        <nav>
            <a href="index.php">Veure Web Pública</a>
            <a href="logout.php">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
        </nav>
    </div>
</header>

<div class="container">
    <h1>Panell d'Empresa</h1>
    <p class="subtitle">Gestiona les teves ofertes i revisa els candidats.</p>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <!-- Formulari per crear oferta -->
    <div class="card">
        <h2>Publicar nova oferta</h2>
        <form method="POST">
            <input type="text" name="titol" placeholder="Títol del lloc (ex: Desenvolupador Web)" required>
            <input type="text" name="ubicacio" placeholder="Ubicació (ex: Tarragona / Remot)" required>
            <textarea name="descripcio" rows="4" placeholder="Descripció de l'oferta, requisits, salari..." required></textarea>
            <button type="submit" name="publicar">Publicar Oferta</button>
        </form>
    </div>

    <!-- Llistat d'ofertes i candidats -->
    <h2 style="margin-top: 40px;">Les meves ofertes publicades</h2>
    <?php if (empty($les_meves_ofertes)): ?>
        <p class="subtitle">Encara no has publicat cap oferta.</p>
    <?php else: ?>
        <?php foreach ($les_meves_ofertes as $oferta): ?>
            <div class="card">
                <h3><?= htmlspecialchars($oferta['titol']) ?></h3>
                <p class="subtitle"><?= htmlspecialchars($oferta['ubicacio']) ?></p>
                
                <?php
                // Buscar candidats d'aquesta oferta
                $stmt = $pdo->prepare("
                    SELECT c.cv_ruta, c.data_inscripcio, u.nom, u.email 
                    FROM candidatures c 
                    JOIN usuaris u ON c.candidat_id = u.id 
                    WHERE c.oferta_id = ? 
                    ORDER BY c.data_inscripcio DESC
                ");
                $stmt->execute([$oferta['id']]);
                $candidats = $stmt->fetchAll(PDO::FETCH_ASSOC);
                ?>

                <div style="margin-top: 15px; border-top: 1px solid var(--border); padding-top: 15px;">
                    <strong>Candidats inscrits (<?= count($candidats) ?>):</strong>
                    <?php if (empty($candidats)): ?>
                        <p class="subtitle" style="margin-top: 5px;">Cap candidat inscrit de moment.</p>
                    <?php else: ?>
                        <ul style="list-style: none; margin-top: 10px;">
                            <?php foreach ($candidats as $cand): ?>
                                <li style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid #f4f4f5;">
                                    <div>
                                        <strong><?= htmlspecialchars($cand['nom']) ?></strong> 
                                        <span style="color: var(--muted); font-size: 0.9rem;">(<?= htmlspecialchars($cand['email']) ?>)</span>
                                    </div>
                                    <a href="<?= htmlspecialchars($cand['cv_ruta']) ?>" target="_blank" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.85rem;">Veure CV (PDF)</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>