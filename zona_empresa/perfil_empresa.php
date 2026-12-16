<?php
require __DIR__ . '/../config.php';

$empresa_id = (int) ($_GET['id'] ?? 0);
if ($empresa_id <= 0) {
    http_response_code(404);
    require dirname(__DIR__) . '/error.php';
    exit;
}

// 1. Dades de l'empresa
$stmt = $pdo->prepare("
    SELECT id, nom, email, verificada, foto_perfil, banner_perfil, descripcio_empresa, web_empresa, ubicacio_empresa, creat_el
    FROM usuaris
    WHERE id = ? AND rol = 'empresa'
");
$stmt->execute([$empresa_id]);
$empresa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$empresa) {
    http_response_code(404);
    require dirname(__DIR__) . '/error.php';
    exit;
}

// 2. Ofertes validades d'aquesta empresa
$candidat_actual_id = (isset($_SESSION['usuari_id']) && $_SESSION['rol'] === 'candidat') ? (int)$_SESSION['usuari_id'] : 0;

$stmtOf = $pdo->prepare("
    SELECT o.*,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_inscrits,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id AND c.candidat_id = :cid) AS ja_inscrit
    FROM ofertes o
    WHERE o.empresa_id = :eid AND o.validada = 1
    ORDER BY o.creada_el DESC
");
$stmtOf->execute([':cid' => $candidat_actual_id, ':eid' => $empresa_id]);
$ofertes = $stmtOf->fetchAll(PDO::FETCH_ASSOC);

$es_propietari = (isset($_SESSION['usuari_id'], $_SESSION['rol']) && $_SESSION['rol'] === 'empresa' && (int)$_SESSION['usuari_id'] === $empresa_id);
$inicial = mb_strtoupper(mb_substr($empresa['nom'], 0, 1));
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($empresa['nom']) ?> · Perfil d'Empresa</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .company-profile-card {
            background: var(--surface, #fff);
            border: 1px solid var(--border, #e2e8f0);
            border-radius: 16px;
            overflow: hidden;
            margin-bottom: 26px;
            box-shadow: 0 4px 20px rgba(16, 33, 59, 0.06);
        }
        /* Banner superior estil LinkedIn */
        .company-banner {
            width: 100%;
            height: 220px;
            background: linear-gradient(135deg, #10213b 0%, #234373 60%, #345783 100%);
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .company-header-body {
            padding: 0 28px 28px;
            position: relative;
        }
        .company-top-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 16px;
            margin-top: -58px;
            margin-bottom: 18px;
        }
        /* Logo / Foto de perfil superposada */
        .company-avatar {
            width: 116px;
            height: 116px;
            border-radius: 18px;
            border: 4px solid #ffffff;
            background: #172f53;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.6rem;
            font-weight: 800;
            overflow: hidden;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.14);
            flex-shrink: 0;
        }
        .company-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .company-title-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }
        .company-title-wrap h1 {
            margin: 0;
            font-size: 1.75rem;
        }
        .company-meta {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            color: var(--muted, #64748b);
            font-size: 0.92rem;
            margin-bottom: 16px;
        }
        .company-meta a {
            color: #172f53;
            font-weight: 600;
            text-decoration: none;
        }
        .company-meta a:hover {
            text-decoration: underline;
        }
        .company-about {
            border-top: 1px solid var(--border, #e2e8f0);
            padding-top: 18px;
            margin-top: 14px;
            color: var(--text, #1e293b);
            line-height: 1.7;
            white-space: pre-line;
        }
        @media (max-width: 640px) {
            .company-banner { height: 150px; }
            .company-header-body { padding: 0 18px 22px; }
            .company-avatar { width: 92px; height: 92px; font-size: 2rem; }
            .company-top-row { margin-top: -46px; }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container" style="max-width: 1040px;">
    <div style="margin-bottom: 14px;">
        <a href="/ofertes" style="color: var(--muted); text-decoration: none; font-size: 0.9rem; font-weight: 600;">&larr; Tornar a les ofertes</a>
    </div>

    <!-- TARGETA PRINCIPAL DE PERFIL D'EMPRESA -->
    <section class="company-profile-card">
        <div class="company-banner" <?php if (!empty($empresa['banner_perfil'])): ?>style="background-image: url('<?= htmlspecialchars($empresa['banner_perfil']) ?>');"<?php endif; ?>></div>

        <div class="company-header-body">
            <div class="company-top-row">
                <div class="company-avatar">
                    <?php if (!empty($empresa['foto_perfil'])): ?>
                        <img src="<?= htmlspecialchars($empresa['foto_perfil']) ?>" alt="Logo de <?= htmlspecialchars($empresa['nom']) ?>">
                    <?php else: ?>
                        <?= htmlspecialchars($inicial) ?>
                    <?php endif; ?>
                </div>

                <?php if ($es_propietari): ?>
                    <a href="/zona_empresa/editar_perfil_empresa.php" class="btn">Editar perfil d'empresa</a>
                <?php endif; ?>
            </div>

            <div class="company-title-wrap">
                <h1><?= htmlspecialchars($empresa['nom']) ?></h1>
                <?php if ((int)$empresa['verificada'] === 1): ?>
                    <?php include __DIR__ . '/../includes/badge_verificada.php'; ?>
                <?php endif; ?>
            </div>

            <div class="company-meta">
                <?php if (!empty($empresa['ubicacio_empresa'])): ?>
                    <span>📍 <?= htmlspecialchars($empresa['ubicacio_empresa']) ?></span>
                <?php endif; ?>

                <?php if (!empty($empresa['web_empresa'])): ?>
                    <?php
                    $url_web = preg_match('~^https?://~i', $empresa['web_empresa']) ? $empresa['web_empresa'] : 'https://' . $empresa['web_empresa'];
                    ?>
                    <a href="<?= htmlspecialchars($url_web) ?>" target="_blank" rel="noopener noreferrer">🌐 Lloc web oficial</a>
                <?php endif; ?>

                <span>💼 <?= count($ofertes) ?> <?= count($ofertes) === 1 ? 'oferta activa' : 'ofertes actives' ?></span>
            </div>

            <?php if (!empty($empresa['descripcio_empresa'])): ?>
                <div class="company-about">
                    <h3 style="margin-bottom: 8px; font-size: 1.05rem;">Sobre l'empresa</h3>
                    <?= htmlspecialchars($empresa['descripcio_empresa']) ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- LLISTAT D'OFERTES D'AQUESTA EMPRESA -->
    <h2 style="margin-bottom: 6px;">Ofertes publicades per <?= htmlspecialchars($empresa['nom']) ?></h2>
    <p class="subtitle" style="margin-bottom: 18px;">Vacants disponibles actualment a la companyia.</p>

    <?php if (empty($ofertes)): ?>
        <div class="card" style="text-align: center; padding: 32px 20px;">
            <p class="subtitle" style="margin: 0;">Aquesta empresa no té cap oferta activa en aquest moment.</p>
        </div>
    <?php else: ?>
        <?php foreach ($ofertes as $oferta): ?>
            <?php
            $avui = date('Y-m-d');
            $tancada = (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);
            ?>
            <div class="card card-clickable" onclick="window.location.href='/oferta.php?id=<?= (int)$oferta['id'] ?>'">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                    <div>
                        <h3>
                            <a href="/oferta.php?id=<?= (int)$oferta['id'] ?>" style="color: inherit; text-decoration: none;">
                                <?= htmlspecialchars($oferta['titol']) ?>
                            </a>
                        </h3>
                        <p class="subtitle" style="margin-bottom: 10px;">
                            <?= htmlspecialchars($oferta['ubicacio']) ?><?= !empty($oferta['sou']) ? ' · ' . htmlspecialchars($oferta['sou']) : '' ?>
                        </p>
                    </div>
                    <?php if ($tancada): ?>
                        <span class="badge badge-closed">Inscripció tancada</span>
                    <?php endif; ?>
                </div>

                <p class="text-clamp-3">
                    <?php
                    $resum_pla = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($oferta['descripcio']))));
                    echo htmlspecialchars(mb_strimwidth($resum_pla, 0, 200, '...'));
                    ?>
                </p>

                <div class="card-footer">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <span style="font-size: 0.88rem; color: var(--muted);">
                            <?= (int)$oferta['total_inscrits'] ?> <?= (int)$oferta['total_inscrits'] === 1 ? 'candidat inscrit' : 'candidats inscrits' ?>
                        </span>
                        <?php if ((int)$oferta['ja_inscrit'] > 0): ?>
                            <span style="color: #166534; font-size: 0.85rem; font-weight: 600;">✓ Ja inscrit</span>
                        <?php endif; ?>
                    </div>
                    <a href="/oferta.php?id=<?= (int)$oferta['id'] ?>" class="btn btn-outline" style="padding: 8px 16px;">Veure oferta</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>