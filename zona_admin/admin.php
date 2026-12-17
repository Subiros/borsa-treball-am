<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id'])) {
    header("Location: /zona_candidat/auth");
    exit;
}

if (($_SESSION['rol'] ?? '') !== 'admin') {
    header("Location: /ofertes");
    exit;
}

$admin_actual_id = (int)$_SESSION['usuari_id'];
$missatge = isset($_GET['ok']) ? "Canvis desats correctament!" : '';
$per_pagina = 10;

// Detectar columnes opcionals per compatibilitat defensiva
$colsOfertes = $pdo->query("SHOW COLUMNS FROM ofertes")->fetchAll(PDO::FETCH_COLUMN);
$colsCands   = $pdo->query("SHOW COLUMNS FROM candidatures")->fetchAll(PDO::FETCH_COLUMN);
$colsUsuaris = $pdo->query("SHOW COLUMNS FROM usuaris")->fetchAll(PDO::FETCH_COLUMN);

$te_validada = in_array('validada', $colsOfertes, true);
$te_estat_of = in_array('estat', $colsOfertes, true);
$te_verif    = in_array('verificada', $colsUsuaris, true);
$te_feat_ia  = in_array('feat_dashboard_inteligent', $colsUsuaris, true);
$te_creat_el = in_array('creat_el', $colsUsuaris, true);
$te_estat_c  = in_array('estat', $colsCands, true);

// =========================================================
// ACCIONS POST D'ADMINISTRACIÓ
// =========================================================

// 1. Eliminar usuari o empresa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_usuari'])) {
    $del_id = (int)$_POST['usuari_id'];
    if ($del_id !== $admin_actual_id) {
        $pdo->prepare("DELETE FROM usuaris WHERE id = ?")->execute([$del_id]);
        $missatge = "Compte eliminat correctament.";
    }
}

// 2. Eliminar oferta des d'admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_oferta'])) {
    $oferta_del_id = (int)$_POST['oferta_id'];
    $pdo->prepare("DELETE FROM ofertes WHERE id = ?")->execute([$oferta_del_id]);
    $missatge = "Oferta eliminada correctament.";
}

// 3. Verificar o treure verificació d'una empresa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_verificada']) && $te_verif) {
    $emp_id = (int)$_POST['usuari_id'];
    $nou_estat_verif = (int)$_POST['nou_estat_verif'];
    $pdo->prepare("UPDATE usuaris SET verificada = ? WHERE id = ? AND rol = 'empresa'")
        ->execute([$nou_estat_verif, $emp_id]);
    $missatge = $nou_estat_verif === 1 ? "Empresa marcada com a verificada." : "S'ha retirat la verificació de l'empresa.";
}

// 4. Validar i publicar una oferta pendent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validar_oferta']) && $te_validada) {
    $oferta_val_id = (int)$_POST['oferta_id'];

    $stmtInfo = $pdo->prepare("
        SELECT o.*, u.nom AS empresa_nom, u.email AS empresa_email
        FROM ofertes o
        JOIN usuaris u ON o.empresa_id = u.id
        WHERE o.id = ?
    ");
    $stmtInfo->execute([$oferta_val_id]);
    $infoOf = $stmtInfo->fetch(PDO::FETCH_ASSOC);

    if ($infoOf) {
        $pdo->prepare("UPDATE ofertes SET validada = 1 WHERE id = ?")->execute([$oferta_val_id]);

        $titol_av = "Oferta validada i publicada: " . $infoOf['titol'];
        $cos_av = "Hola " . $infoOf['empresa_nom'] . ",\n\n"
                . "La teva oferta «" . $infoOf['titol'] . "» ha estat revisada i aprovada per l'administrador. Ja és visible públicament per a tots els candidats.\n\n"
                . "Pots veure-la aquí: https://borsa.aulamagna.es/oferta?id=" . $oferta_val_id;

        $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)")
            ->execute([$infoOf['empresa_id'], $titol_av, $cos_av, "oferta.php?id=" . $oferta_val_id]);

        $remitent = "efren@aulamagna.es";
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/plain; charset=UTF-8\r\n";
        $headers .= "From: Borsa de Treball Aula Magna <" . $remitent . ">\r\n";
        @mail($infoOf['empresa_email'], '=?UTF-8?B?' . base64_encode($titol_av) . '?=', $cos_av, $headers, "-f" . $remitent);

        $missatge = "L'oferta «" . $infoOf['titol'] . "» s'ha validat i publicat automàticament.";
    }
}

// 5. Activar / Desactivar funcionalitats de pagament (PRO / Dashboard IA)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_feature'])) {
    $target_uid = (int) ($_POST['usuari_id'] ?? 0);
    $feature = $_POST['toggle_feature'];
    $nou_estat = (int) ($_POST['nou_estat'] ?? 0);
    $features_permeses = ['feat_dashboard_inteligent'];

    if ($target_uid > 0 && in_array($feature, $features_permeses, true) && in_array($feature, $colsUsuaris, true)) {
        $stmtFeat = $pdo->prepare("
            UPDATE usuaris
            SET `$feature` = ?,
                pla_empresa = IF(? = 1, 'pro', 'gratuit'),
                data_activacio_pro = IF(? = 1, NOW(), NULL)
            WHERE id = ? AND rol = 'empresa'
        ");
        $stmtFeat->execute([$nou_estat, $nou_estat, $nou_estat, $target_uid]);
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }
}

// 6. Activar / Desactivar mode manteniment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_manteniment'])) {
    $actiu = isset($_POST['manteniment_actiu']) ? 1 : 0;
    $hora  = trim($_POST['manteniment_hora'] ?? '');
    $hora_db = ($hora !== '') ? $hora : null;

    $pdo->prepare("UPDATE configuracio_web SET manteniment_actiu = ?, manteniment_hora = ? WHERE id = 1")
        ->execute([$actiu, $hora_db]);

    $missatge = $actiu
        ? "Mode manteniment ACTIVAT" . ($hora_db ? " (tornada prevista: $hora_db)." : ".")
        : "Mode manteniment DESACTIVAT. La web torna a ser pública.";
}

// =========================================================
// MÈTRIQUES EXECUTIVES (VISIÓ CEO)
// =========================================================
$total_usuaris_global = (int) $pdo->query("SELECT COUNT(*) FROM usuaris")->fetchColumn();
$total_candidats      = (int) $pdo->query("SELECT COUNT(*) FROM usuaris WHERE rol = 'candidat'")->fetchColumn();
$total_empreses       = (int) $pdo->query("SELECT COUNT(*) FROM usuaris WHERE rol = 'empresa'")->fetchColumn();
$empreses_verif       = $te_verif ? (int) $pdo->query("SELECT COUNT(*) FROM usuaris WHERE rol = 'empresa' AND verificada = 1")->fetchColumn() : 0;
$empreses_pro         = $te_feat_ia ? (int) $pdo->query("SELECT COUNT(*) FROM usuaris WHERE rol = 'empresa' AND feat_dashboard_inteligent = 1")->fetchColumn() : 0;
$nous_usuaris_30d     = $te_creat_el ? (int) $pdo->query("SELECT COUNT(*) FROM usuaris WHERE creat_el >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn() : 0;

$total_ofertes_global = (int) $pdo->query("SELECT COUNT(*) FROM ofertes")->fetchColumn();
$cond_tancada = $te_estat_of
    ? "(estat = 'tancada' OR (data_tancament IS NOT NULL AND data_tancament < CURDATE()))"
    : "(data_tancament IS NOT NULL AND data_tancament < CURDATE())";
$ofertes_tancades = (int) $pdo->query("SELECT COUNT(*) FROM ofertes WHERE {$cond_tancada}")->fetchColumn();
$ofertes_actives  = $total_ofertes_global - $ofertes_tancades;

$total_candidatures = (int) $pdo->query("SELECT COUNT(*) FROM candidatures")->fetchColumn();
$cands_per_estat = [];
if ($te_estat_c) {
    $rows = $pdo->query("SELECT COALESCE(NULLIF(TRIM(estat), ''), 'pendent') AS est, COUNT(*) AS total FROM candidatures GROUP BY est")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $cands_per_estat[strtolower($r['est'])] = (int) $r['total'];
    }
}

$top_ofertes = $pdo->query("
    SELECT o.id, o.titol, u.nom AS empresa_nom, COUNT(c.id) AS total_cands
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    LEFT JOIN candidatures c ON c.oferta_id = o.id
    GROUP BY o.id, o.titol, u.nom
    ORDER BY total_cands DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// Ofertes pendents de validació
$ofertes_pendents = [];
if ($te_validada) {
    $ofertes_pendents = $pdo->query("
        SELECT o.*, u.nom AS empresa_nom
        FROM ofertes o
        JOIN usuaris u ON o.empresa_id = u.id
        WHERE o.validada = 0
        ORDER BY o.creada_el DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

// =========================================================
// PAGINACIÓ I FILTRES D'USUARIS I EMPRESES
// =========================================================
$filtre_rol = $_GET['rol'] ?? '';
$cerca_usuari = trim($_GET['cerca'] ?? '');
$pag_u = max(1, (int)($_GET['pag_u'] ?? 1));
$pag_o = max(1, (int)($_GET['pag_o'] ?? 1));

$whereUsers = " WHERE 1=1";
$paramsUsers = [];

if (in_array($filtre_rol, ['candidat', 'empresa', 'admin'], true)) {
    $whereUsers .= " AND rol = :rol";
    $paramsUsers[':rol'] = $filtre_rol;
}
if ($cerca_usuari !== '') {
    $whereUsers .= " AND (nom LIKE :cerca OR email LIKE :cerca)";
    $paramsUsers[':cerca'] = '%' . $cerca_usuari . '%';
}

$stmtCountU = $pdo->prepare("SELECT COUNT(*) FROM usuaris" . $whereUsers);
$stmtCountU->execute($paramsUsers);
$total_usuaris_filtrats = (int)$stmtCountU->fetchColumn();
$total_pags_u = max(1, (int)ceil($total_usuaris_filtrats / $per_pagina));
if ($pag_u > $total_pags_u) $pag_u = $total_pags_u;
$offset_u = ($pag_u - 1) * $per_pagina;

$select_feat = $te_feat_ia ? ", feat_dashboard_inteligent" : "";
$select_verif = $te_verif ? ", verificada" : "";
$sqlUsers = "SELECT id, nom, email, rol{$select_verif}{$select_feat}, creat_el FROM usuaris" . $whereUsers . " ORDER BY creat_el DESC LIMIT :limit OFFSET :offset";
$stmtUsers = $pdo->prepare($sqlUsers);
foreach ($paramsUsers as $k => $v) {
    $stmtUsers->bindValue($k, $v);
}
$stmtUsers->bindValue(':limit', $per_pagina, PDO::PARAM_INT);
$stmtUsers->bindValue(':offset', $offset_u, PDO::PARAM_INT);
$stmtUsers->execute();
$usuaris = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

// =========================================================
// PAGINACIÓ D'OFERTES PUBLICADES
// =========================================================
$total_pags_o = max(1, (int)ceil($total_ofertes_global / $per_pagina));
if ($pag_o > $total_pags_o) $pag_o = $total_pags_o;
$offset_o = ($pag_o - 1) * $per_pagina;

$order_of = $te_validada ? "o.validada ASC, o.creada_el DESC" : "o.creada_el DESC";
$sel_val_of = $te_validada ? ", o.validada" : "";
$stmtOf = $pdo->prepare("
    SELECT o.id, o.titol, o.ubicacio, o.creada_el{$sel_val_of}, u.nom AS empresa_nom
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    ORDER BY {$order_of}
    LIMIT :limit OFFSET :offset
");
$stmtOf->bindValue(':limit', $per_pagina, PDO::PARAM_INT);
$stmtOf->bindValue(':offset', $offset_o, PDO::PARAM_INT);
$stmtOf->execute();
$ofertes = $stmtOf->fetchAll(PDO::FETCH_ASSOC);

// Llegir estat de manteniment
$stmtGetMaint = $pdo->query("SELECT manteniment_actiu, manteniment_hora FROM configuracio_web WHERE id = 1");
$estat_maint = $stmtGetMaint->fetch(PDO::FETCH_ASSOC) ?: ['manteniment_actiu' => 0, 'manteniment_hora' => ''];

function urlPaginacioAdmin(array $nous_params): string {
    $actuals = $_GET;
    foreach ($nous_params as $clau => $valor) {
        $actuals[$clau] = $valor;
    }
    return 'admin.php?' . http_build_query($actuals);
}
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centre de Control (CEO) - Aula Magna</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .ceo-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 14px;
            margin-bottom: 22px;
        }
        .ceo-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(195px, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        .kpi-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px 18px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .kpi-label {
            font-size: 0.76rem;
            color: var(--muted);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .kpi-val {
            font-size: 1.9rem;
            font-weight: 800;
            margin: 6px 0 3px;
            color: var(--brand, #10213b);
            line-height: 1.1;
        }
        .kpi-sub {
            font-size: 0.8rem;
            color: var(--muted);
        }
        .ceo-grid-2 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        .bar-track {
            width: 100%;
            height: 8px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 5px;
        }
        .bar-fill {
            height: 100%;
            background: var(--brand, #10213b);
            border-radius: 999px;
        }
        .mini-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.87rem;
        }
        .mini-table th, .mini-table td {
            text-align: left;
            padding: 8px 6px;
            border-bottom: 1px solid var(--border);
        }
        .mini-table th {
            font-size: 0.75rem;
            text-transform: uppercase;
            color: var(--muted);
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container" style="max-width: 1240px;">
    <div class="ceo-header">
        <div>
            <h1 style="margin-bottom: 4px;">Centre de Control Executiu</h1>
            <p class="subtitle" style="margin: 0;">Mètriques globals, operacions i gestió integral d'Aula Magna.</p>
        </div>
        <div class="ceo-actions">
            <a href="/zona_admin/admin_db.php" class="btn btn-outline" style="padding: 8px 14px; font-size: 0.88rem;">🗄️ Gestor BD (SQL)</a>
            <a href="admin_correu.php" class="btn btn-outline" style="padding: 8px 14px; font-size: 0.88rem;">✉ Enviar correu</a>
            <a href="admin_usuari.php" class="btn" style="padding: 8px 16px; font-size: 0.88rem;">+ Crear usuari / empresa</a>
        </div>
    </div>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <!-- =========================================================
         KPIs EXECUTIUS
         ========================================================= -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Usuaris Totals</div>
            <div class="kpi-val"><?= $total_usuaris_global ?></div>
            <div class="kpi-sub">
                <?= $total_candidats ?> candidats · <?= $total_empreses ?> empreses
                <?php if ($te_creat_el): ?><br><strong>+<?= $nous_usuaris_30d ?></strong> últims 30 dies<?php endif; ?>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Empreses Verificades</div>
            <div class="kpi-val" style="color: #166534;"><?= $empreses_verif ?></div>
            <div class="kpi-sub">
                <?= $total_empreses > 0 ? round(($empreses_verif / $total_empreses) * 100) : 0 ?>% del total d'empreses
            </div>
        </div>

        <?php if ($te_feat_ia): ?>
            <div class="kpi-card" style="border-color: #c7d2fe; background: #eef2ff;">
                <div class="kpi-label" style="color: #3730a3;">Empreses PRO (IA)</div>
                <div class="kpi-val" style="color: #3730a3;"><?= $empreses_pro ?></div>
                <div class="kpi-sub" style="color: #4338ca;">Amb Dashboard Intel·ligent actiu</div>
            </div>
        <?php endif; ?>

        <div class="kpi-card">
            <div class="kpi-label">Ofertes Totals</div>
            <div class="kpi-val"><?= $total_ofertes_global ?></div>
            <div class="kpi-sub"><?= $ofertes_actives ?> actives · <?= $ofertes_tancades ?> tancades</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-label">Candidatures</div>
            <div class="kpi-val" style="color: #1d4ed8;"><?= $total_candidatures ?></div>
            <div class="kpi-sub">Mitjana: <strong><?= $total_ofertes_global > 0 ? number_format($total_candidatures / $total_ofertes_global, 1) : '0' ?></strong> per oferta</div>
        </div>

        <?php if ($te_validada): ?>
            <div class="kpi-card" style="border-color: <?= count($ofertes_pendents) > 0 ? '#fde68a' : 'var(--border)' ?>; background: <?= count($ofertes_pendents) > 0 ? '#fffbeb' : '#fff' ?>;">
                <div class="kpi-label">Pendents de Validar</div>
                <div class="kpi-val" style="color: <?= count($ofertes_pendents) > 0 ? '#b45309' : 'var(--brand)' ?>;"><?= count($ofertes_pendents) ?></div>
                <div class="kpi-sub">Requereixen aprovació</div>
            </div>
        <?php endif; ?>
    </div>

    <!-- =========================================================
         ANALÍTICA: EMBUT DE CANDIDATURES + TOP OFERTES
         ========================================================= -->
    <div class="ceo-grid-2">
        <div class="card" style="margin-bottom: 0;">
            <h2 style="margin-bottom: 12px;">Embut de selecció global</h2>
            <?php if (empty($cands_per_estat)): ?>
                <p class="subtitle" style="margin: 0;">Encara no hi ha dades d'estats de candidatures.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($cands_per_estat as $est => $num): ?>
                        <?php $pct = $total_candidatures > 0 ? round(($num / $total_candidatures) * 100, 1) : 0; ?>
                        <div>
                            <div style="display: flex; justify-content: space-between; font-size: 0.86rem; font-weight: 600;">
                                <span><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $est))) ?></span>
                                <span><?= $num ?> (<?= $pct ?>%)</span>
                            </div>
                            <div class="bar-track">
                                <div class="bar-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card" style="margin-bottom: 0;">
            <h2 style="margin-bottom: 12px;">Top 5 ofertes amb més tracció</h2>
            <table class="mini-table">
                <thead>
                    <tr>
                        <th>Oferta</th>
                        <th>Empresa</th>
                        <th>Inscrits</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($top_ofertes as $o): ?>
                        <tr>
                            <td><a href="/oferta.php?id=<?= (int)$o['id'] ?>" target="_blank" style="color: inherit; font-weight: 600; text-decoration: none;"><?= htmlspecialchars($o['titol']) ?></a></td>
                            <td style="color: var(--muted);"><?= htmlspecialchars($o['empresa_nom']) ?></td>
                            <td><strong><?= (int)$o['total_cands'] ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- =========================================================
         MODE MANTENIMENT
         ========================================================= -->
    <div class="card" style="border-left: 4px solid <?= (int)$estat_maint['manteniment_actiu'] === 1 ? '#d97706' : '#16a34a' ?>;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
            <div>
                <h2 style="margin-bottom: 2px;">Estat de la web (Mode Manteniment)</h2>
                <p class="subtitle" style="margin-bottom: 0;">Quan estigui activat, els visitants veuran l'avís de manteniment mentre tu pots continuar gestionant el web.</p>
            </div>
            <?php if ((int)$estat_maint['manteniment_actiu'] === 1): ?>
                <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">🟠 En manteniment</span>
            <?php else: ?>
                <span class="badge" style="background: #dcfce7; color: #166534;">🟢 Web operativa</span>
            <?php endif; ?>
        </div>

        <form method="POST" style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
            <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; cursor: pointer; margin: 0;">
                <input type="checkbox" name="manteniment_actiu" value="1" <?= (int)$estat_maint['manteniment_actiu'] === 1 ? 'checked' : '' ?> style="width: auto; margin: 0;">
                Activar pàgina en manteniment
            </label>
            <input type="text" name="manteniment_hora" value="<?= htmlspecialchars($estat_maint['manteniment_hora'] ?? '') ?>" placeholder="Missatge personalitzat (opcional)" style="width: auto; min-width: 260px; margin: 0;">
            <button type="submit" name="guardar_manteniment" style="width: auto; margin: 0;">Guardar estat</button>
        </form>
    </div>     

    <!-- =========================================================
         GESTIÓ D'USUARIS I EMPRESES
         ========================================================= -->
    <div class="card">
        <h2>Usuaris i Empreses (<?= $total_usuaris_filtrats ?>)</h2>

        <form method="GET" style="display: flex; gap: 8px; flex-wrap: wrap; margin: 14px 0 18px 0;">
            <input type="hidden" name="pag_o" value="<?= $pag_o ?>">
            <input type="text" name="cerca" value="<?= htmlspecialchars($cerca_usuari) ?>" placeholder="Cerca per nom o email..." style="flex: 1; min-width: 180px; margin-bottom: 0;">
            <select name="rol" style="width: auto; margin-bottom: 0;" onchange="this.form.submit()">
                <option value="">Tots els rols</option>
                <option value="empresa" <?= $filtre_rol === 'empresa' ? 'selected' : '' ?>>Empreses</option>
                <option value="candidat" <?= $filtre_rol === 'candidat' ? 'selected' : '' ?>>Candidats</option>
                <option value="admin" <?= $filtre_rol === 'admin' ? 'selected' : '' ?>>Administradors</option>
            </select>
            <button type="submit" style="width: auto; padding: 8px 16px; margin: 0;">Filtrar</button>
            <?php if ($filtre_rol !== '' || $cerca_usuari !== ''): ?>
                <a href="admin.php" class="btn btn-outline" style="padding: 8px 12px;">Netejar</a>
            <?php endif; ?>
        </form>

        <?php if (empty($usuaris)): ?>
            <p class="subtitle" style="margin-bottom: 0;">No s'ha trobat cap compte amb aquests criteris.</p>
        <?php else: ?>
            <ul style="list-style: none;">
                <?php foreach ($usuaris as $u): ?>
                    <li style="display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--border); gap: 12px; flex-wrap: wrap;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <strong><?= htmlspecialchars($u['nom']) ?></strong>
                                <span class="badge" style="background: <?= $u['rol'] === 'empresa' ? '#dbeafe' : ($u['rol'] === 'admin' ? '#fef3c7' : '#f3f4f6') ?>; color: <?= $u['rol'] === 'empresa' ? '#1e40af' : ($u['rol'] === 'admin' ? '#92400e' : '#374151') ?>;">
                                    <?= ucfirst($u['rol']) ?>
                                </span>
                                <?php if ($u['rol'] === 'empresa' && $te_verif && (int)($u['verificada'] ?? 0) === 1): ?>
                                    <?php include __DIR__ . '/../includes/badge_verificada.php'; ?>
                                <?php endif; ?>
                                <?php if ($u['rol'] === 'empresa' && $te_feat_ia && (int)($u['feat_dashboard_inteligent'] ?? 0) === 1): ?>
                                    <span class="badge" style="background: #eef2ff; color: #3730a3;">PRO ★</span>
                                <?php endif; ?>
                            </div>
                            <span style="font-size: 0.85rem; color: var(--muted);">
                                <?= htmlspecialchars($u['email']) ?> · Alta: <?= date('d/m/Y', strtotime($u['creat_el'])) ?>
                            </span>
                        </div>

                        <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                            <?php if ($u['rol'] === 'empresa'): ?>
                                <a href="/zona_empresa/perfil_empresa.php?id=<?= (int)$u['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.8rem;">Perfil</a>

                                <?php if ($te_verif): ?>
                                    <form method="POST" style="margin: 0;">
                                        <input type="hidden" name="usuari_id" value="<?= (int)$u['id'] ?>">
                                        <input type="hidden" name="nou_estat_verif" value="<?= (int)($u['verificada'] ?? 0) === 1 ? 0 : 1 ?>">
                                        <button type="submit" name="toggle_verificada" class="btn-outline" style="padding: 5px 10px; font-size: 0.8rem; margin: 0;">
                                            <?= (int)($u['verificada'] ?? 0) === 1 ? 'Treure verif.' : '✓ Verificar' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($te_feat_ia): ?>
                                    <form method="POST" style="margin: 0;">
                                        <input type="hidden" name="usuari_id" value="<?= (int)$u['id'] ?>">
                                        <input type="hidden" name="toggle_feature" value="feat_dashboard_inteligent">
                                        <input type="hidden" name="nou_estat" value="<?= (int)($u['feat_dashboard_inteligent'] ?? 0) === 1 ? 0 : 1 ?>">
                                        <button type="submit" style="padding: 5px 10px; font-size: 0.8rem; margin: 0; background: <?= (int)($u['feat_dashboard_inteligent'] ?? 0) === 1 ? '#4f46e5' : '#e0e7ff' ?>; color: <?= (int)($u['feat_dashboard_inteligent'] ?? 0) === 1 ? '#fff' : '#3730a3' ?>; border: none;">
                                            <?= (int)($u['feat_dashboard_inteligent'] ?? 0) === 1 ? 'PRO Actiu ★' : '+ Activar PRO' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($u['rol'] === 'candidat'): ?>
                                <a href="/veure_perfil.php?id=<?= (int)$u['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.8rem;">Perfil</a>
                            <?php endif; ?>

                            <a href="admin_usuari.php?id=<?= (int)$u['id'] ?>" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.8rem;">Editar</a>

                            <?php if ((int)$u['id'] !== $admin_actual_id): ?>
                                <form method="POST" style="margin: 0;" onsubmit="return confirm('Segur que vols eliminar aquest compte i totes les seves dades?');">
                                    <input type="hidden" name="usuari_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" name="eliminar_usuari" class="btn-outline" style="padding: 5px 10px; font-size: 0.8rem; color: #dc2626; margin: 0;">Eliminar</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($total_pags_u > 1): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px; flex-wrap: wrap; gap: 10px;">
                    <span style="font-size: 0.85rem; color: var(--muted);">Pàgina <?= $pag_u ?> de <?= $total_pags_u ?></span>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <?php if ($pag_u > 1): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_u' => $pag_u - 1])) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">← Anterior</a>
                        <?php endif; ?>
                        <?php for ($i = 1; $i <= $total_pags_u; $i++): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_u' => $i])) ?>" class="btn <?= $i === $pag_u ? '' : 'btn-outline' ?>" style="padding: 6px 11px; font-size: 0.85rem;"><?= $i ?></a>
                        <?php endfor; ?>
                        <?php if ($pag_u < $total_pags_u): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_u' => $pag_u + 1])) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">Següent →</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- =========================================================
         GESTIÓ D'OFERTES PUBLICADES
         ========================================================= -->
    <div class="card">
        <h2>Ofertes publicades (<?= $total_ofertes_global ?>)</h2>
        <?php if (empty($ofertes)): ?>
            <p class="subtitle" style="margin-bottom: 0;">Encara no hi ha cap oferta publicada.</p>
        <?php else: ?>
            <ul style="list-style: none;">
                <?php foreach ($ofertes as $of): ?>
                    <li style="display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--border); gap: 12px; flex-wrap: wrap;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <a href="/oferta.php?id=<?= (int)$of['id'] ?>" target="_blank" style="font-weight: 600; color: var(--text); text-decoration: none;">
                                    <?= htmlspecialchars($of['titol']) ?>
                                </a>
                                <?php if (isset($of['validada']) && (int)$of['validada'] === 0): ?>
                                    <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">⏳ Pendent de validar</span>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 0.85rem; color: var(--muted);">
                                <?= htmlspecialchars($of['empresa_nom']) ?> · <?= htmlspecialchars($of['ubicacio']) ?> · <?= date('d/m/Y', strtotime($of['creada_el'])) ?>
                            </div>
                        </div>

                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <?php if (isset($of['validada']) && (int)$of['validada'] === 0): ?>
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="oferta_id" value="<?= (int)$of['id'] ?>">
                                    <button type="submit" name="validar_oferta" style="background: #16a34a; padding: 5px 10px; font-size: 0.84rem; margin: 0;">✓ Validar</button>
                                </form>
                            <?php endif; ?>
                            <a href="/oferta.php?id=<?= (int)$of['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.84rem;">Veure</a>
                            <form method="POST" style="margin: 0;" onsubmit="return confirm('Eliminar aquesta oferta?');">
                                <input type="hidden" name="oferta_id" value="<?= (int)$of['id'] ?>">
                                <button type="submit" name="eliminar_oferta" class="btn-outline" style="padding: 5px 10px; font-size: 0.84rem; color: #dc2626; margin: 0;">Eliminar</button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($total_pags_o > 1): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px; flex-wrap: wrap; gap: 10px;">
                    <span style="font-size: 0.85rem; color: var(--muted);">Pàgina <?= $pag_o ?> de <?= $total_pags_o ?></span>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <?php if ($pag_o > 1): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_o' => $pag_o - 1])) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">← Anterior</a>
                        <?php endif; ?>
                        <?php for ($i = 1; $i <= $total_pags_o; $i++): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_o' => $i])) ?>" class="btn <?= $i === $pag_o ? '' : 'btn-outline' ?>" style="padding: 6px 11px; font-size: 0.85rem;"><?= $i ?></a>
                        <?php endfor; ?>
                        <?php if ($pag_o < $total_pags_o): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_o' => $pag_o + 1])) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">Següent →</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

</body>
</html>