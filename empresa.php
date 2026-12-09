<?php
require 'config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'empresa') {
    header("Location: auth.php");
    exit;
}

$empresa_id = $_SESSION['usuari_id'];
$missatge = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'creada') $missatge = "Oferta publicada correctament!";
    if ($_GET['msg'] === 'editada') $missatge = "Oferta actualitzada correctament!";
}

// Eliminar oferta (i els CVs associats per no deixar brossa al servidor)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_oferta'])) {
    $oferta_id = (int)$_POST['oferta_id'];

    // Comprovar que pertany a l'empresa
    $stmt = $pdo->prepare("SELECT id FROM ofertes WHERE id = ? AND empresa_id = ?");
    $stmt->execute([$oferta_id, $empresa_id]);
    if ($stmt->fetch()) {
        // Esborrar fitxers PDF dels candidats d'aquesta oferta
        $stmtCvs = $pdo->prepare("SELECT cv_ruta FROM candidatures WHERE oferta_id = ?");
        $stmtCvs->execute([$oferta_id]);
        foreach ($stmtCvs->fetchAll(PDO::FETCH_COLUMN) as $ruta) {
            if (file_exists($ruta)) unlink($ruta);
        }

        // Eliminar oferta
        $stmtDel = $pdo->prepare("DELETE FROM ofertes WHERE id = ?");
        $stmtDel->execute([$oferta_id]);
        $missatge = "Oferta eliminada correctament.";
    }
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
    <style>
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }
        .oferta-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }
        .btn-danger-outline {
            background: transparent;
            color: #dc2626;
            border: 1px solid #fecaca;
            padding: 6px 12px;
            font-size: 0.85rem;
        }
        .btn-danger-outline:hover { background: #fef2f2; }
        .respostes-box {
            margin-top: 8px;
            padding: 10px 12px;
            background: var(--bg);
            border-radius: 6px;
            font-size: 0.88rem;
        }
    </style>
</head>
<body>

<header>
    <div class="container">
        <a href="index.php" class="logo">BorsaTreball.</a>
        <nav>
            <a href="index.php">Veure Web Pública</a>
            <?php include 'notificacions_widget.php'; ?>
            <a href="logout.php">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
        </nav>
    </div>
</header>

<div class="container">
    <div class="top-bar">
        <div>
            <h1 style="margin-bottom: 4px;">Les meves ofertes</h1>
            <p class="subtitle" style="margin-bottom: 0;">Gestiona les teves vacants i revisa els candidats.</p>
        </div>
        <a href="gestionar_oferta.php" class="btn">+ Nova oferta</a>
    </div>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <?php if (empty($les_meves_ofertes)): ?>
        <div class="card" style="text-align: center; padding: 40px 20px;">
            <p class="subtitle">Encara no has publicat cap oferta de feina.</p>
            <a href="gestionar_oferta.php" class="btn">Publicar la primera oferta</a>
        </div>
    <?php else: ?>
        <?php foreach ($les_meves_ofertes as $oferta): ?>
            <?php $tancada = (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < date('Y-m-d')); ?>
            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h3 style="margin-bottom: 0;">
                                <a href="oferta.php?id=<?= $oferta['id'] ?>" style="color: inherit; text-decoration: none;">
                                    <?= htmlspecialchars($oferta['titol']) ?>
                                </a>
                            </h3>
                            <?php if ($tancada): ?>
                                <span class="badge badge-closed">Tancada</span>
                            <?php else: ?>
                                <span class="badge badge-open">Activa</span>
                            <?php endif; ?>
                        </div>
                        <p class="subtitle" style="margin-top: 4px;"><?= htmlspecialchars($oferta['ubicacio']) ?></p>
                    </div>

                    <!-- Botons Editar / Eliminar -->
                    <div class="oferta-actions">
                        <a href="gestionar_oferta.php?id=<?= $oferta['id'] ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">Editar</a>
                        <form method="POST" onsubmit="return confirm('Segur que vols eliminar aquesta oferta i tots els seus candidats?');" style="display: inline;">
                            <input type="hidden" name="oferta_id" value="<?= $oferta['id'] ?>">
                            <button type="submit" name="eliminar_oferta" class="btn-danger-outline">Eliminar</button>
                        </form>
                    </div>
                </div>
                
                <?php
                $stmt = $pdo->prepare("
                    SELECT c.cv_ruta, c.respostes, c.data_inscripcio, u.id AS candidat_id, u.nom, u.email 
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
                        <p class="subtitle" style="margin-top: 5px; margin-bottom: 0;">Cap candidat inscrit de moment.</p>
                    <?php else: ?>
                        <ul style="list-style: none; margin-top: 10px;">
                            <?php foreach ($candidats as $cand): ?>
                                <?php $respostes = !empty($cand['respostes']) ? json_decode($cand['respostes'], true) : []; ?>
                                <li style="padding: 12px 0; border-bottom: 1px solid #f4f4f5;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                                        <div>
                                            <strong><?= htmlspecialchars($cand['nom']) ?></strong> 
                                            <span style="color: var(--muted); font-size: 0.9rem;">(<?= htmlspecialchars($cand['email']) ?>)</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                            <a href="veure_perfil.php?id=<?= $cand['candidat_id'] ?>" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.85rem;">Veure perfil</a>
                                            <a href="<?= htmlspecialchars($cand['cv_ruta']) ?>" target="_blank" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.85rem;">Veure CV (PDF)</a>
                                        </div>
                                    </div>

                                    <!-- Mostrar respostes a les preguntes si n'hi ha -->
                                    <?php if (!empty($respostes)): ?>
                                        <div class="respostes-box">
                                            <?php foreach ($respostes as $r): ?>
                                                <div style="margin-bottom: 4px;">
                                                    <span style="color: var(--muted);"><?= htmlspecialchars($r['pregunta']) ?>:</span> 
                                                    <strong><?= htmlspecialchars($r['resposta']) ?></strong>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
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