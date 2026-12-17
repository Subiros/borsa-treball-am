<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'empresa') {
    header("Location: auth.php");
    exit;
}

$empresa_id = (int) $_SESSION['usuari_id'];
$missatge = '';
$tipus_alerta = 'success';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'creada') $missatge = "Oferta publicada correctament!";
    if ($_GET['msg'] === 'pendent') $missatge = "Oferta enviada! Com que la teva empresa encara no està verificada, quedarà pendent de revisió per un administrador abans de fer-se pública.";
    if ($_GET['msg'] === 'editada') $missatge = "Oferta actualitzada correctament!";
    if ($_GET['msg'] === 'eliminada') $missatge = "Oferta eliminada permanentment.";
}
if (isset($_GET['tancada'])) {
    $missatge = "Selecció tancada correctament. Ja no s'admeten noves candidatures ni edicions en aquesta oferta.";
}
if (isset($_GET['error']) && $_GET['error'] === 'oferta_tancada') {
    $missatge = "Aquesta oferta té la selecció tancada i ja no es pot editar.";
    $tipus_alerta = 'error';
}

// Tancar selecció d'una oferta manualment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tancar_seleccio_id'])) {
    $oferta_tancar_id = (int) $_POST['tancar_seleccio_id'];
    $stmtTancar = $pdo->prepare("
        UPDATE ofertes
        SET estat = 'tancada',
            data_tancament = IF(data_tancament IS NULL OR data_tancament >= CURDATE(), DATE_SUB(CURDATE(), INTERVAL 1 DAY), data_tancament)
        WHERE id = ? AND empresa_id = ?
    ");
    $stmtTancar->execute([$oferta_tancar_id, $empresa_id]);
    header("Location: empresa.php?tancada=1");
    exit;
}

// Obtenir les ofertes d'aquesta empresa amb el recompte de candidats
$stmt = $pdo->prepare("
    SELECT o.*,
           (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_candidats
    FROM ofertes o
    WHERE o.empresa_id = ?
    ORDER BY o.creada_el DESC
");
$stmt->execute([$empresa_id]);
$les_meves_ofertes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panell d'Empresa - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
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
        .btn-close-sel {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
            padding: 6px 12px;
            font-size: 0.85rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-close-sel:hover {
            background: #fde68a;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">
    <div class="top-bar">
        <div>
            <h1 style="margin-bottom: 4px;">Les meves ofertes</h1>
            <p class="subtitle" style="margin-bottom: 0;">Gestiona les teves vacants i revisa els candidats.</p>
        </div>
        <a href="gestionar_oferta.php" class="btn">+ Nova oferta</a>
    </div>

    <?php if ($missatge): ?>
        <div class="alert" style="<?= $tipus_alerta === 'error' ? 'background: #fee2e2; color: #991b1b; border-color: #fecaca;' : '' ?>">
            <?= htmlspecialchars($missatge) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($les_meves_ofertes)): ?>
        <div class="card" style="text-align: center; padding: 40px 20px;">
            <p class="subtitle">Encara no has publicat cap oferta de feina.</p>
            <a href="gestionar_oferta.php" class="btn">Publicar la primera oferta</a>
        </div>
    <?php else: ?>
        <?php foreach ($les_meves_ofertes as $oferta): ?>
            <?php
            $tancada = (($oferta['estat'] ?? 'oberta') === 'tancada')
                || (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < date('Y-m-d'));
            ?>
            <div class="card" style="<?= $tancada ? 'opacity: 0.88;' : '' ?>">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h3 style="margin-bottom: 0;">
                                <a href="/oferta.php?id=<?= (int)$oferta['id'] ?>" style="color: inherit; text-decoration: none;">
                                    <?= htmlspecialchars($oferta['titol']) ?>
                                </a>
                            </h3>
                            <?php if (isset($oferta['validada']) && (int)$oferta['validada'] === 0): ?>
                                <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">⏳ Pendent de validar</span>
                            <?php elseif ($tancada): ?>
                                <span class="badge badge-closed">🔒 Selecció tancada</span>
                            <?php else: ?>
                                <span class="badge badge-open">Activa</span>
                            <?php endif; ?>
                        </div>
                        <p class="subtitle" style="margin-top: 4px;"><?= htmlspecialchars($oferta['ubicacio']) ?></p>
                    </div>

                    <!-- Accions de l'oferta -->
                    <div class="oferta-actions">
                        <?php if ($tancada): ?>
                            <span style="font-size: 0.84rem; color: var(--muted); font-weight: 600;">Procés finalitzat</span>
                        <?php else: ?>
                            <a href="gestionar_oferta.php?id=<?= (int)$oferta['id'] ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">Editar</a>
                            <form method="POST" onsubmit="return confirm('Segur que vols tancar la selecció d\'aquesta oferta? Un cop tancada no s\'hi podrà inscriure ningú més ni es podrà editar.');" style="display: inline; margin: 0;">
                                <input type="hidden" name="tancar_seleccio_id" value="<?= (int)$oferta['id'] ?>">
                                <button type="submit" class="btn-close-sel">Tancar selecció</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Peu de la targeta: nomès comptador i accés en nova pestanya -->
                <div style="margin-top: 15px; border-top: 1px solid var(--border); padding-top: 15px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <strong>Candidats inscrits: <?= (int)$oferta['total_candidats'] ?></strong>
                    <a href="/zona_empresa/candidats_oferta.php?id=<?= (int)$oferta['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 6px 14px; font-size: 0.85rem;">
                        Veure candidats ↗
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
        <?php include __DIR__ . '/../promo_empreses/cartell_empreses.php'; ?>
    <?php endif; ?>
</div>

</body>
</html>