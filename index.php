<?php
require 'config.php';
$missatge = '';

// Processar inscripció d'un candidat
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscriure'])) {
    if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
        $missatge = "Has d'iniciar sessió com a candidat per inscriure't.";
    } else {
        $oferta_id = $_POST['oferta_id'];
        $candidat_id = $_SESSION['usuari_id'];

        // Validar pujada de CV (només PDF)
        if (isset($_FILES['cv']) && $_FILES['cv']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['cv']['name'], PATHINFO_EXTENSION));
            if ($ext === 'pdf') {
                $nom_arxiu = 'cv_' . $candidat_id . '_' . $oferta_id . '_' . time() . '.pdf';
                $ruta_desti = 'uploads/' . $nom_arxiu;

                if (move_uploaded_file($_FILES['cv']['tmp_name'], $ruta_desti)) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO candidatures (oferta_id, candidat_id, cv_ruta) VALUES (?, ?, ?)");
                        $stmt->execute([$oferta_id, $candidat_id, $ruta_desti]);
                        $missatge = "T'has inscrit correctament a l'oferta!";
                    } catch (PDOException $e) {
                        $missatge = "Ja estàs inscrit en aquesta oferta.";
                    }
                } else {
                    $missatge = "Error al guardar l'arxiu. Comprova que la carpeta 'uploads' existeix.";
                }
            } else {
                $missatge = "El CV ha de ser obligatòriament en format PDF.";
            }
        } else {
            $missatge = "Si us plau, adjunta el teu CV en PDF.";
        }
    }
}

// Obtenir totes les ofertes amb el nom de l'empresa
$stmt = $pdo->query("SELECT o.*, u.nom AS empresa_nom FROM ofertes o JOIN usuaris u ON o.empresa_id = u.id ORDER BY o.creada_el DESC");
$ofertes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Si és candidat, saber a quines ja està inscrit
$inscrit_a = [];
if (isset($_SESSION['usuari_id']) && $_SESSION['rol'] === 'candidat') {
    $stmt = $pdo->prepare("SELECT oferta_id FROM candidatures WHERE candidat_id = ?");
    $stmt->execute([$_SESSION['usuari_id']]);
    $inscrit_a = $stmt->fetchAll(PDO::FETCH_COLUMN);
}
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
</head>
<body>

<header>
    <div class="container">
        <a href="index.php" class="logo">Borsa de Treball Aula Magna</a>
        <nav>
            <a href="index.php">Ofertes</a>
            <?php if (isset($_SESSION['usuari_id'])): ?>
                <?php if ($_SESSION['rol'] === 'admin'): ?>
                    <a href="admin.php" style="font-weight: 600; color: var(--text);">Panell Admin</a>
                <?php elseif ($_SESSION['rol'] === 'empresa'): ?>
                    <a href="empresa.php">Panell Empresa</a>
                <?php endif; ?>
                <a href="logout.php">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
            <?php else: ?>
                <a href="auth.php">Accedir / Registrar-se</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<div class="container">
    <h1>Ofertes disponibles</h1>
    <p class="subtitle">Troba la teva propera oportunitat laboral.</p>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <?php if (empty($ofertes)): ?>
        <div class="card"><p>Encara no hi ha ofertes publicades.</p></div>
    <?php else: ?>
        <?php foreach ($ofertes as $oferta): ?>
            <div class="card">
                <h3><?= htmlspecialchars($oferta['titol']) ?></h3>
                <p class="subtitle">
                    <strong><?= htmlspecialchars($oferta['empresa_nom']) ?></strong> · <?= htmlspecialchars($oferta['ubicacio']) ?>
                </p>
                <p style="margin-bottom: 20px;"><?= nl2br(htmlspecialchars($oferta['descripcio'])) ?></p>

                <!-- Accions segons el rol -->
                <?php if (!isset($_SESSION['usuari_id'])): ?>
                    <a href="auth.php" class="btn btn-outline">Inicia sessió per inscriure't</a>
                <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                    <?php if (in_array($oferta['id'], $inscrit_a)): ?>
                        <span style="color: green; font-weight: 500;">✓ Ja t'has inscrit a aquesta oferta</span>
                    <?php else: ?>
                        <form method="POST" enctype="multipart/form-data" style="border-top: 1px solid var(--border); padding-top: 15px;">
                            <input type="hidden" name="oferta_id" value="<?= $oferta['id'] ?>">
                            <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 5px;">Adjunta el teu CV (PDF):</label>
                            <div style="display: flex; gap: 10px; align-items: center;">
                                <input type="file" name="cv" accept=".pdf" required style="margin-bottom: 0;">
                                <button type="submit" name="inscriure">Inscriure'm</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>

