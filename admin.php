<?php
require 'config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$admin_actual_id = (int)$_SESSION['usuari_id'];
$missatge = isset($_GET['ok']) ? "Canvis desats correctament!" : '';

// Eliminar usuari o empresa (i en cascada les seves ofertes/candidatures segons la BD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_usuari'])) {
    $del_id = (int)$_POST['usuari_id'];
    if ($del_id !== $admin_actual_id) {
        $stmtDel = $pdo->prepare("DELETE FROM usuaris WHERE id = ?");
        $stmtDel->execute([$del_id]);
        $missatge = "Compte eliminat correctament.";
    }
}

// Eliminar oferta des d'admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_oferta'])) {
    $oferta_del_id = (int)$_POST['oferta_id'];
    $stmtDelOf = $pdo->prepare("DELETE FROM ofertes WHERE id = ?");
    $stmtDelOf->execute([$oferta_del_id]);
    $missatge = "Oferta eliminada correctament.";
}

// Verificar o treure verificació d'una empresa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_verificada'])) {
    $emp_id = (int)$_POST['usuari_id'];
    $nou_estat_verif = (int)$_POST['nou_estat_verif'];
    $stmtVerif = $pdo->prepare("UPDATE usuaris SET verificada = ? WHERE id = ? AND rol = 'empresa'");
    $stmtVerif->execute([$nou_estat_verif, $emp_id]);
    $missatge = $nou_estat_verif === 1 ? "Empresa marcada com a verificada." : "S'ha retirat la verificació de l'empresa.";
}

// Filtre d'usuaris
$filtre_rol = $_GET['rol'] ?? '';
$cerca_usuari = trim($_GET['cerca'] ?? '');

$sqlUsers = "SELECT id, nom, email, rol, verificada, creat_el FROM usuaris WHERE 1=1";
$paramsUsers = [];

if (in_array($filtre_rol, ['candidat', 'empresa', 'admin'])) {
    $sqlUsers .= " AND rol = :rol";
    $paramsUsers[':rol'] = $filtre_rol;
}

if ($cerca_usuari !== '') {
    $sqlUsers .= " AND (nom LIKE :cerca OR email LIKE :cerca)";
    $paramsUsers[':cerca'] = '%' . $cerca_usuari . '%';
}

$sqlUsers .= " ORDER BY creat_el DESC";
$stmtUsers = $pdo->prepare($sqlUsers);
$stmtUsers->execute($paramsUsers);
$usuaris = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

// Llista d'ofertes publicades
$ofertes = $pdo->query("
    SELECT o.id, o.titol, o.ubicacio, o.creada_el, u.nom AS empresa_nom
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    ORDER BY o.creada_el DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panell d'Administració - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php include 'header.php'; ?>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin-bottom: 4px;">Panell d'Administració</h1>
            <p class="subtitle" style="margin-bottom: 0;">Gestió global d'usuaris, empreses i ofertes.</p>
        </div>

        <a href="admin_usuari.php" class="btn">+ Crear usuari / empresa</a>
    </div>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <!-- GESTIÓ D'USUARIS I EMPRESES -->
    <div class="card">
        <h2>Usuaris i Empreses (<?= count($usuaris) ?>)</h2>

        <!-- Filtre ràpid -->
        <form method="GET" style="display: flex; gap: 8px; flex-wrap: wrap; margin: 14px 0 18px 0;">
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
                                    <?php include 'badge_verificada.php'; ?>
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
        <?php endif; ?>
    </div>

    <!-- GESTIÓ D'OFERTES PUBLICADES -->
    <div class="card">
        <h2>Ofertes publicades (<?= count($ofertes) ?>)</h2>
        <?php if (empty($ofertes)): ?>
            <p class="subtitle" style="margin-bottom: 0;">Encara no hi ha cap oferta publicada.</p>
        <?php else: ?>
            <ul style="list-style: none;">
                <?php foreach ($ofertes as $of): ?>
                    <li style="display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--border); gap: 12px; flex-wrap: wrap;">
                        <div>
                            <a href="oferta.php?id=<?= $of['id'] ?>" style="font-weight: 600; color: var(--text); text-decoration: none;">
                                <?= htmlspecialchars($of['titol']) ?>
                            </a>
                            <div style="font-size: 0.85rem; color: var(--muted);">
                                <?= htmlspecialchars($of['empresa_nom']) ?> · <?= htmlspecialchars($of['ubicacio']) ?> · <?= date('d/m/Y', strtotime($of['creada_el'])) ?>
                            </div>
                        </div>

                        <div style="display: flex; gap: 8px; align-items: center;">
                            <a href="oferta.php?id=<?= $of['id'] ?>" class="btn btn-outline" style="padding: 5px 10px; font-size: 0.84rem;">Veure</a>
                            <form method="POST" style="margin: 0;" onsubmit="return confirm('Eliminar aquesta oferta?');">
                                <input type="hidden" name="oferta_id" value="<?= $of['id'] ?>">
                                <button type="submit" name="eliminar_oferta" class="btn-outline" style="padding: 5px 10px; font-size: 0.84rem; color: #dc2626;">Eliminar</button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

</body>
</html>