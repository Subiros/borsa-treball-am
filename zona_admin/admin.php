<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id'])) {
    header("Location: /zona_candidat/auth");
    exit;
}

if ($_SESSION['rol'] !== 'admin') {
    header("Location: /ofertes");
    exit;
}

$admin_actual_id = (int)$_SESSION['usuari_id'];
$missatge = isset($_GET['ok']) ? "Canvis desats correctament!" : '';
$per_pagina = 10;

// 1. Eliminar usuari o empresa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_usuari'])) {
    $del_id = (int)$_POST['usuari_id'];
    if ($del_id !== $admin_actual_id) {
        $stmtDel = $pdo->prepare("DELETE FROM usuaris WHERE id = ?");
        $stmtDel->execute([$del_id]);
        $missatge = "Compte eliminat correctament.";
    }
}

// 2. Eliminar oferta des d'admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_oferta'])) {
    $oferta_del_id = (int)$_POST['oferta_id'];
    $stmtDelOf = $pdo->prepare("DELETE FROM ofertes WHERE id = ?");
    $stmtDelOf->execute([$oferta_del_id]);
    $missatge = "Oferta eliminada correctament.";
}

// 3. Verificar o treure verificació d'una empresa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_verificada'])) {
    $emp_id = (int)$_POST['usuari_id'];
    $nou_estat_verif = (int)$_POST['nou_estat_verif'];
    $stmtVerif = $pdo->prepare("UPDATE usuaris SET verificada = ? WHERE id = ? AND rol = 'empresa'");
    $stmtVerif->execute([$nou_estat_verif, $emp_id]);
    $missatge = $nou_estat_verif === 1 ? "Empresa marcada com a verificada." : "S'ha retirat la verificació de l'empresa.";
}

// 4. Validar i publicar una oferta pendent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validar_oferta'])) {
    $oferta_val_id = (int)$_POST['oferta_id'];

    $stmtInfo = $pdo->prepare("
        SELECT o.titol, o.empresa_id, u.nom AS empresa_nom, u.email AS empresa_email
        FROM ofertes o
        JOIN usuaris u ON o.empresa_id = u.id
        WHERE o.id = ?
    ");
    $stmtInfo->execute([$oferta_val_id]);
    $infoOf = $stmtInfo->fetch(PDO::FETCH_ASSOC);

    if ($infoOf) {
        $pdo->prepare("UPDATE ofertes SET validada = 1 WHERE id = ?")->execute([$oferta_val_id]);

        // Avisar l'empresa (notificació interna + correu electrònic)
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

// =========================================================
// OFERTES PENDENTS DE VALIDACIÓ (validada = 0)
// =========================================================
$stmtPendents = $pdo->query("
    SELECT o.id, o.titol, o.ubicacio, o.creada_el, u.nom AS empresa_nom, u.email AS empresa_email
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    WHERE o.validada = 0
    ORDER BY o.creada_el ASC
");
$ofertes_pendents = $stmtPendents->fetchAll(PDO::FETCH_ASSOC);

// =========================================================
// PAGINACIÓ I FILTRES D'USUARIS I EMPRESES (10 per pàgina)
// =========================================================
$filtre_rol = $_GET['rol'] ?? '';
$cerca_usuari = trim($_GET['cerca'] ?? '');
$pag_u = max(1, (int)($_GET['pag_u'] ?? 1));
$pag_o = max(1, (int)($_GET['pag_o'] ?? 1));

$whereUsers = " WHERE 1=1";
$paramsUsers = [];

if (in_array($filtre_rol, ['candidat', 'empresa', 'admin'])) {
    $whereUsers .= " AND rol = :rol";
    $paramsUsers[':rol'] = $filtre_rol;
}

if ($cerca_usuari !== '') {
    $whereUsers .= " AND (nom LIKE :cerca OR email LIKE :cerca)";
    $paramsUsers[':cerca'] = '%' . $cerca_usuari . '%';
}

// Total d'usuaris amb els filtres actuals
$stmtCountU = $pdo->prepare("SELECT COUNT(*) FROM usuaris" . $whereUsers);
$stmtCountU->execute($paramsUsers);
$total_usuaris = (int)$stmtCountU->fetchColumn();
$total_pags_u = max(1, (int)ceil($total_usuaris / $per_pagina));
if ($pag_u > $total_pags_u) $pag_u = $total_pags_u;
$offset_u = ($pag_u - 1) * $per_pagina;

// Consulta paginada d'usuaris
$sqlUsers = "SELECT id, nom, email, rol, verificada, creat_el FROM usuaris" . $whereUsers . " ORDER BY creat_el DESC LIMIT :limit OFFSET :offset";
$stmtUsers = $pdo->prepare($sqlUsers);
foreach ($paramsUsers as $k => $v) {
    $stmtUsers->bindValue($k, $v);
}
$stmtUsers->bindValue(':limit', $per_pagina, PDO::PARAM_INT);
$stmtUsers->bindValue(':offset', $offset_u, PDO::PARAM_INT);
$stmtUsers->execute();
$usuaris = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

// =========================================================
// PAGINACIÓ D'OFERTES PUBLICADES (10 per pàgina)
// =========================================================
$total_ofertes = (int)$pdo->query("SELECT COUNT(*) FROM ofertes")->fetchColumn();
$total_pags_o = max(1, (int)ceil($total_ofertes / $per_pagina));
if ($pag_o > $total_pags_o) $pag_o = $total_pags_o;
$offset_o = ($pag_o - 1) * $per_pagina;

$stmtOf = $pdo->prepare("
    SELECT o.id, o.titol, o.ubicacio, o.creada_el, o.validada, u.nom AS empresa_nom
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    ORDER BY o.creada_el DESC
    LIMIT :limit OFFSET :offset
");
$stmtOf->bindValue(':limit', $per_pagina, PDO::PARAM_INT);
$stmtOf->bindValue(':offset', $offset_o, PDO::PARAM_INT);
$stmtOf->execute();
$ofertes = $stmtOf->fetchAll(PDO::FETCH_ASSOC);

// ACTIVAR / DESACTIVAR MODE MANTENIMENT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_manteniment'])) {
    $actiu = isset($_POST['manteniment_actiu']) ? 1 : 0;
    $hora  = trim($_POST['manteniment_hora'] ?? '');
    $hora_db = ($hora !== '') ? $hora : null;

    $stmtUpdMaint = $pdo->prepare("UPDATE configuracio_web SET manteniment_actiu = ?, manteniment_hora = ? WHERE id = 1");
    $stmtUpdMaint->execute([$actiu, $hora_db]);

    $missatge = $actiu
        ? "Mode manteniment ACTIVAT" . ($hora_db ? " (tornada prevista: $hora_db)." : ".")
        : "Mode manteniment DESACTIVAT. La web torna a ser pública.";
}

// Llegir estat actual per mostrar-lo al formulari
$stmtGetMaint = $pdo->query("SELECT manteniment_actiu, manteniment_hora FROM configuracio_web WHERE id = 1");
$estat_maint = $stmtGetMaint->fetch(PDO::FETCH_ASSOC) ?: ['manteniment_actiu' => 0, 'manteniment_hora' => ''];

// Funció auxiliar per construir enllaços de paginació conservant filtres i l'altra pàgina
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
    <title>Panell d'Administració - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin-bottom: 4px;">Panell d'Administració</h1>
            <a href="admin_correu.php" class="btn" style="padding: 8px 16px; font-size: 0.9rem;">✉ Enviar correu als usuaris</a>
            <p class="subtitle" style="margin-bottom: 0;">Gestió global d'usuaris, empreses i ofertes.</p>
        </div>

        <a href="admin_usuari.php" class="btn">+ Crear usuari / empresa</a>
    </div>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <div class="card" style="border-left: 4px solid <?= (int)$estat_maint['manteniment_actiu'] === 1 ? '#d97706' : '#16a34a' ?>;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
            <div>
                <h2 style="margin-bottom: 2px;">Estat de la web (Mode Manteniment)</h2>
                <p class="subtitle" style="margin-bottom: 0;">
                    Quan estigui activat, els visitants veuran l'avís de manteniment mentre tu pots continuar gestionant el web.
                </p>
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

            <input type="text" name="manteniment_hora"
                value="<?= htmlspecialchars($estat_maint['manteniment_hora'] ?? '') ?>"
                placeholder="Hora de tornada (ex: 18:30h) - opcional"
                style="width: auto; min-width: 260px; margin: 0;">

            <button type="submit" name="guardar_manteniment" style="width: auto;">Guardar estat</button>
        </form>
    </div>

    <!-- =========================================================
         OFERTES PENDENTS DE VALIDAR (només es mostra si n'hi ha)
         ========================================================= -->
    <?php if (!empty($ofertes_pendents)): ?>
        <div class="card" style="border-top: 3px solid #d97706; background: #fffbeb;">
            <h2 style="color: #92400e;">⏳ Ofertes pendents de validació (<?= count($ofertes_pendents) ?>)</h2>
            <p class="subtitle">Aquestes ofertes pertanyen a empreses no verificades i no són visibles al públic fins que les aprovis.</p>

            <?php foreach ($ofertes_pendents as $op): ?>
                <div style="background: #ffffff; border: 1px solid #fde68a; border-radius: 6px; padding: 14px; margin-bottom: 10px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <div>
                            <strong style="font-size: 1.02rem;"><?= htmlspecialchars($op['titol']) ?></strong>
                            <div style="font-size: 0.86rem; color: var(--muted); margin-top: 2px;">
                                Empresa: <strong><?= htmlspecialchars($op['empresa_nom']) ?></strong> (<?= htmlspecialchars($op['empresa_email']) ?>) ·
                                <?= htmlspecialchars($op['ubicacio']) ?> · <?= date('d/m/Y H:i', strtotime($op['creada_el'])) ?>
                            </div>
                        </div>

                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="oferta.php?id=<?= $op['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">Previsualitzar</a>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="oferta_id" value="<?= $op['id'] ?>">
                                <button type="submit" name="validar_oferta" style="background: #16a34a; padding: 6px 14px; font-size: 0.85rem;">✓ Validar i publicar</button>
                            </form>
                            <form method="POST" style="margin: 0;" onsubmit="return confirm('Segur que vols rebutjar i eliminar aquesta oferta?');">
                                <input type="hidden" name="oferta_id" value="<?= $op['id'] ?>">
                                <button type="submit" name="eliminar_oferta" class="btn-outline" style="padding: 6px 12px; font-size: 0.85rem; color: #dc2626;">Rebutjar</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- =========================================================
         GESTIÓ D'USUARIS I EMPRESES
         ========================================================= -->
    <div class="card">
        <h2>Usuaris i Empreses (<?= $total_usuaris ?>)</h2>

        <!-- Filtre ràpid -->
        <form method="GET" style="display: flex; gap: 8px; flex-wrap: wrap; margin: 14px 0 18px 0;">
            <input type="hidden" name="pag_o" value="<?= $pag_o ?>">
            <input type="text" name="cerca" value="<?= htmlspecialchars($cerca_usuari) ?>" placeholder="Cerca per nom o email..." style="flex: 1; min-width: 180px; margin-bottom: 0;">
            <select name="rol" style="width: auto; margin-bottom: 0;" onchange="this.form.submit()">
                <option value="">Tots els rols</option>
                <option value="empresa" <?= $filtre_rol === 'empresa' ? 'selected' : '' ?>>Empreses</option>
                <option value="candidat" <?= $filtre_rol === 'candidat' ? 'selected' : '' ?>>Candidats</option>
                <option value="admin" <?= $filtre_rol === 'admin' ? 'selected' : '' ?>>Administradors</option>
            </select>
            <button type="submit" style="width: auto; padding: 8px 16px;">Filtrar</button>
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
                                <?php if ($u['rol'] === 'empresa' && $u['verificada'] == 1): ?>
                                    <?php include __DIR__ . '/../includes/badge_verificada.php'; ?>
                                <?php endif; ?>
                            </div>
                            <span style="font-size: 0.85rem; color: var(--muted);">
                                <?= htmlspecialchars($u['email']) ?> · Alta: <?= date('d/m/Y', strtotime($u['creat_el'])) ?>
                            </span>
                        </div>

                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <?php if ($u['rol'] === 'empresa'): ?>
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="usuari_id" value="<?= $u['id'] ?>">
                                    <input type="hidden" name="nou_estat_verif" value="<?= $u['verificada'] == 1 ? '0' : '1' ?>">
                                    <button type="submit" name="toggle_verificada" class="btn-outline" style="padding: 5px 10px; font-size: 0.84rem; <?= $u['verificada'] == 1 ? 'color: #b45309;' : 'color: #166534;' ?>">
                                        <?= $u['verificada'] == 1 ? 'Treure verificació' : '✓ Verificar empresa' ?>
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if ($u['rol'] === 'candidat'): ?>
                                <a href="veure_perfil.php?id=<?= $u['id'] ?>" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.84rem;">Perfil</a>
                            <?php endif; ?>

                            <a href="admin_usuari.php?id=<?= $u['id'] ?>" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem;">Editar</a>

                            <?php if ((int)$u['id'] !== $admin_actual_id): ?>
                                <form method="POST" style="margin: 0;" onsubmit="return confirm('Segur que vols eliminar aquest compte i totes les seves dades?');">
                                    <input type="hidden" name="usuari_id" value="<?= $u['id'] ?>">
                                    <button type="submit" name="eliminar_usuari" class="btn-outline" style="padding: 5px 10px; font-size: 0.84rem; color: #dc2626;">Eliminar</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <!-- Paginació d'usuaris -->
            <?php if ($total_pags_u > 1): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px; flex-wrap: wrap; gap: 10px;">
                    <span style="font-size: 0.85rem; color: var(--muted);">
                        Pàgina <?= $pag_u ?> de <?= $total_pags_u ?>
                    </span>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <?php if ($pag_u > 1): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_u' => $pag_u - 1])) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">← Anterior</a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_pags_u; $i++): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_u' => $i])) ?>" class="btn <?= $i === $pag_u ? '' : 'btn-outline' ?>" style="padding: 6px 11px; font-size: 0.85rem;">
                                <?= $i ?>
                            </a>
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
        <h2>Ofertes publicades (<?= $total_ofertes ?>)</h2>
        <?php if (empty($ofertes)): ?>
            <p class="subtitle" style="margin-bottom: 0;">Encara no hi ha cap oferta publicada.</p>
        <?php else: ?>
            <ul style="list-style: none;">
                <?php foreach ($ofertes as $of): ?>
                    <li style="display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--border); gap: 12px; flex-wrap: wrap;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <a href="oferta.php?id=<?= $of['id'] ?>" style="font-weight: 600; color: var(--text); text-decoration: none;">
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
                                    <input type="hidden" name="oferta_id" value="<?= $of['id'] ?>">
                                    <button type="submit" name="validar_oferta" style="background: #16a34a; padding: 5px 10px; font-size: 0.84rem;">✓ Validar</button>
                                </form>
                            <?php endif; ?>
                            <a href="oferta.php?id=<?= $of['id'] ?>" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.84rem;">Veure</a>
                            <form method="POST" style="margin: 0;" onsubmit="return confirm('Eliminar aquesta oferta?');">
                                <input type="hidden" name="oferta_id" value="<?= $of['id'] ?>">
                                <button type="submit" name="eliminar_oferta" class="btn-outline" style="padding: 5px 10px; font-size: 0.84rem; color: #dc2626;">Eliminar</button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <!-- Paginació d'ofertes -->
            <?php if ($total_pags_o > 1): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px; flex-wrap: wrap; gap: 10px;">
                    <span style="font-size: 0.85rem; color: var(--muted);">
                        Pàgina <?= $pag_o ?> de <?= $total_pags_o ?>
                    </span>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <?php if ($pag_o > 1): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_o' => $pag_o - 1])) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.85rem;">← Anterior</a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_pags_o; $i++): ?>
                            <a href="<?= htmlspecialchars(urlPaginacioAdmin(['pag_o' => $i])) ?>" class="btn <?= $i === $pag_o ? '' : 'btn-outline' ?>" style="padding: 6px 11px; font-size: 0.85rem;">
                                <?= $i ?>
                            </a>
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