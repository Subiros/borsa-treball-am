<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
    header("Location: auth.php");
    exit;
}

$candidat_id = (int) $_SESSION['usuari_id'];

$stmt = $pdo->prepare("SELECT nom, email, foto_perfil FROM usuaris WHERE id = ?");
$stmt->execute([$candidat_id]);
$usuari = $stmt->fetch(PDO::FETCH_ASSOC);

$stmtExp = $pdo->prepare("SELECT * FROM experiencies WHERE candidat_id = ? ORDER BY actualment DESC, data_inici DESC");
$stmtExp->execute([$candidat_id]);
$experiencies = $stmtExp->fetchAll(PDO::FETCH_ASSOC);

$foto_existeix = !empty($usuari['foto_perfil']) && file_exists(dirname(__DIR__) . '/' . ltrim($usuari['foto_perfil'], '/'));
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CV - <?= htmlspecialchars($usuari['nom']) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .cv-toolbar {
            max-width: 820px;
            margin: 20px auto 0;
            padding: 0 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .cv-sheet {
            max-width: 820px;
            margin: 20px auto 40px;
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 45px 50px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
        }
        .cv-header {
            display: flex;
            align-items: center;
            gap: 22px;
            border-bottom: 2px solid #172f53;
            padding-bottom: 22px;
            margin-bottom: 26px;
        }
        .cv-photo {
            width: 86px;
            height: 86px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #e2e8f0;
        }
        .cv-section-title {
            color: #172f53;
            font-size: 1.05rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 6px;
            margin: 24px 0 16px;
        }
        .cv-exp-item {
            margin-bottom: 18px;
        }
        .cv-exp-top {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 12px;
            flex-wrap: wrap;
        }
        @media print {
            body { background: #ffffff !important; }
            header, nav, .cv-toolbar { display: none !important; }
            .cv-sheet {
                margin: 0 !important;
                padding: 15mm !important;
                border: none !important;
                box-shadow: none !important;
                max-width: 100% !important;
            }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="cv-toolbar">
    <a href="perfil.php" class="btn btn-outline">← Tornar al meu perfil</a>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <button type="button" onclick="window.print()" class="btn">Descarregar / Guardar com a PDF</button>
    </div>
</div>

<div class="cv-sheet">
    <div class="cv-header">
        <?php if ($foto_existeix): ?>
            <img src="<?= htmlspecialchars($usuari['foto_perfil']) ?>" alt="Foto" class="cv-photo">
        <?php endif; ?>
        <div>
            <h1 style="margin: 0 0 4px; color: #142541; font-size: 1.9rem;"><?= htmlspecialchars($usuari['nom']) ?></h1>
            <p style="margin: 0; color: #475569; font-size: 0.98rem;"><?= htmlspecialchars($usuari['email']) ?></p>
        </div>
    </div>

    <?php if (!empty($_GET['resum'])): ?>
        <h2 class="cv-section-title">Perfil Professional</h2>
        <p style="line-height: 1.65; color: #334155; white-space: pre-line;"><?= htmlspecialchars($_GET['resum']) ?></p>
    <?php endif; ?>

    <h2 class="cv-section-title">Experiència Laboral</h2>

    <?php if (empty($experiencies)): ?>
        <p style="color: #64748b;">Encara no s'ha afegit experiència laboral al perfil.</p>
    <?php else: ?>
        <?php foreach ($experiencies as $exp): ?>
            <div class="cv-exp-item">
                <div class="cv-exp-top">
                    <strong style="font-size: 1.05rem; color: #0f172a;"><?= htmlspecialchars($exp['carrec']) ?> — <span style="color: #284b7a;"><?= htmlspecialchars($exp['empresa']) ?></span></strong>
                    <span style="font-size: 0.86rem; color: #64748b; font-weight: 600;">
                        <?= date('m/Y', strtotime($exp['data_inici'])) ?> — <?= $exp['actualment'] ? 'Actualment' : date('m/Y', strtotime($exp['data_fi'])) ?>
                    </span>
                </div>
                <p style="margin: 6px 0 0; font-size: 0.94rem; color: #334155; line-height: 1.55; white-space: pre-line;">
                    <?= htmlspecialchars($exp['funcions']) ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>