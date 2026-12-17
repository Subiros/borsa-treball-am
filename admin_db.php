<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['usuari_id']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    header("Location: /auth.php");
    exit;
}

if (empty($_SESSION['csrf_admin_db'])) {
    $_SESSION['csrf_admin_db'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_admin_db'];

// Llistar totes les taules reals de la BD
$taules = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

$taula_activa = $_GET['table'] ?? ($taules[0] ?? '');
if ($taula_activa !== '' && !in_array($taula_activa, $taules, true)) {
    $taula_activa = $taules[0] ?? '';
}

$vista = $_GET['view'] ?? 'browse'; // browse | insert | edit | sql
$missatge = '';
$error = '';
$sql_executat = $_POST['sql_query'] ?? '';
$sql_resultats = null;
$sql_columnes = [];
$sql_afectades = null;

// Funció auxiliar per obtenir la clau primària d'una taula
function obtenirPK(PDO $pdo, string $taula): ?string
{
    $stmt = $pdo->query("SHOW KEYS FROM `{$taula}` WHERE Key_name = 'PRIMARY'");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row['Column_name'] ?? null;
}

// Columnes de la taula activa
$columnes_info = [];
$pk_col = null;
if ($taula_activa !== '') {
    $columnes_info = $pdo->query("SHOW FULL COLUMNS FROM `{$taula_activa}`")->fetchAll(PDO::FETCH_ASSOC);
    $pk_col = obtenirPK($pdo, $taula_activa);
}

// Processar accions POST amb verificació CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token_enviat = $_POST['csrf'] ?? '';
    if (!hash_equals($csrf, $token_enviat)) {
        $error = "Token de seguretat invàlid. Recarrega la pàgina.";
    } else {
        // A) Executar consulta SQL lliure
        if (isset($_POST['executar_sql'])) {
            $vista = 'sql';
            $sql = trim($_POST['sql_query'] ?? '');
            if ($sql === '') {
                $error = "Escriu una consulta SQL abans d'executar-la.";
            } else {
                try {
                    $stmtSql = $pdo->query($sql);
                    if ($stmtSql->columnCount() > 0) {
                        $sql_resultats = $stmtSql->fetchAll(PDO::FETCH_ASSOC);
                        $sql_columnes = !empty($sql_resultats) ? array_keys($sql_resultats[0]) : [];
                        $missatge = "Consulta executada correctament (" . count($sql_resultats) . " files retornades).";
                    } else {
                        $sql_afectades = $stmtSql->rowCount();
                        $missatge = "Consulta executada correctament ({$sql_afectades} files afectades).";
                        // Refrescar llista de taules per si s'ha creat/esborrat alguna
                        $taules = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    }
                } catch (PDOException $e) {
                    $error = "Error SQL: " . $e->getMessage();
                }
            }
        }

        // B) Eliminar fila
        if (isset($_POST['delete_row']) && $taula_activa !== '' && $pk_col !== null) {
            $pk_val = $_POST['pk_val'] ?? '';
            try {
                $stmtDel = $pdo->prepare("DELETE FROM `{$taula_activa}` WHERE `{$pk_col}` = ? LIMIT 1");
                $stmtDel->execute([$pk_val]);
                $missatge = "Registre eliminat correctament de `{$taula_activa}`.";
            } catch (PDOException $e) {
                $error = "No s'ha pogut eliminar: " . $e->getMessage();
            }
        }

        // C) Inserir nova fila
        if (isset($_POST['insert_row']) && $taula_activa !== '') {
            $camps = [];
            $vals = [];
            $placeholders = [];
            foreach ($columnes_info as $col) {
                $nom = $col['Field'];
                $es_auto = str_contains($col['Extra'], 'auto_increment');
                if ($es_auto && (($_POST['col'][$nom] ?? '') === '')) {
                    continue;
                }
                if (isset($_POST['is_null'][$nom])) {
                    $camps[] = "`{$nom}`";
                    $placeholders[] = "NULL";
                } elseif (array_key_exists($nom, $_POST['col'] ?? [])) {
                    $camps[] = "`{$nom}`";
                    $placeholders[] = "?";
                    $vals[] = $_POST['col'][$nom];
                }
            }
            if (!empty($camps)) {
                try {
                    $sqlIns = "INSERT INTO `{$taula_activa}` (" . implode(', ', $camps) . ") VALUES (" . implode(', ', $placeholders) . ")";
                    $pdo->prepare($sqlIns)->execute($vals);
                    $missatge = "Nou registre inserit correctament a `{$taula_activa}`.";
                    $vista = 'browse';
                } catch (PDOException $e) {
                    $error = "Error en inserir: " . $e->getMessage();
                    $vista = 'insert';
                }
            }
        }

        // D) Actualitzar fila existent
        if (isset($_POST['update_row']) && $taula_activa !== '' && $pk_col !== null) {
            $pk_val = $_POST['pk_val'] ?? '';
            $sets = [];
            $vals = [];
            foreach ($columnes_info as $col) {
                $nom = $col['Field'];
                if (isset($_POST['is_null'][$nom])) {
                    $sets[] = "`{$nom}` = NULL";
                } elseif (array_key_exists($nom, $_POST['col'] ?? [])) {
                    $sets[] = "`{$nom}` = ?";
                    $vals[] = $_POST['col'][$nom];
                }
            }
            $vals[] = $pk_val;
            try {
                $sqlUpd = "UPDATE `{$taula_activa}` SET " . implode(', ', $sets) . " WHERE `{$pk_col}` = ? LIMIT 1";
                $pdo->prepare($sqlUpd)->execute($vals);
                $missatge = "Registre actualitzat correctament a `{$taula_activa}`.";
                $vista = 'browse';
            } catch (PDOException $e) {
                $error = "Error en actualitzar: " . $e->getMessage();
                $vista = 'edit';
            }
        }
    }
}

// Dades per a mode EDIT
$fila_edit = null;
if ($vista === 'edit' && $taula_activa !== '' && $pk_col !== null && isset($_GET['pk'])) {
    $stmtEd = $pdo->prepare("SELECT * FROM `{$taula_activa}` WHERE `{$pk_col}` = ? LIMIT 1");
    $stmtEd->execute([$_GET['pk']]);
    $fila_edit = $stmtEd->fetch(PDO::FETCH_ASSOC);
    if (!$fila_edit) {
        $error = "No s'ha trobat el registre seleccionat.";
        $vista = 'browse';
    }
}

// Dades per a mode BROWSE (paginació de 50)
$files = [];
$total_files = 0;
$per_pagina = 50;
$pagina = max(1, (int)($_GET['page'] ?? 1));
$total_pagines = 1;

if ($vista === 'browse' && $taula_activa !== '') {
    $total_files = (int) $pdo->query("SELECT COUNT(*) FROM `{$taula_activa}`")->fetchColumn();
    $total_pagines = max(1, (int) ceil($total_files / $per_pagina));
    $pagina = min($pagina, $total_pagines);
    $offset = ($pagina - 1) * $per_pagina;
    $order = $pk_col ? "ORDER BY `{$pk_col}` DESC" : "";
    $files = $pdo->query("SELECT * FROM `{$taula_activa}` {$order} LIMIT {$per_pagina} OFFSET {$offset}")->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestor BD (Admin) - Aula Magna</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .db-layout {
            display: grid;
            grid-template-columns: 230px 1fr;
            gap: 18px;
            align-items: start;
        }

        @media (max-width: 820px) {
            .db-layout {
                grid-template-columns: 1fr;
            }
        }

        .db-sidebar {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 12px;
        }

        .db-sidebar a {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 7px 10px;
            border-radius: 7px;
            text-decoration: none;
            color: inherit;
            font-size: 0.86rem;
            margin-bottom: 2px;
        }

        .db-sidebar a:hover {
            background: #f1f5f9;
        }

        .db-sidebar a.active {
            background: var(--brand, #10213b);
            color: #fff;
            font-weight: 600;
        }

        .db-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .table-scroll {
            overflow-x: auto;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: #fff;
        }

        .db-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
        }

        .db-table th,
        .db-table td {
            padding: 8px 10px;
            border-bottom: 1px solid var(--border);
            border-right: 1px solid #f1f5f9;
            text-align: left;
            max-width: 240px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .db-table th {
            background: #f8fafc;
            font-weight: 700;
            position: sticky;
            top: 0;
        }

        .sql-box {
            width: 100%;
            min-height: 150px;
            font-family: monospace;
            font-size: 0.9rem;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .paginacio {
            display: flex;
            gap: 6px;
            justify-content: center;
            margin-top: 16px;
            font-size: 0.85rem;
        }

        .paginacio a {
            padding: 5px 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            text-decoration: none;
            color: inherit;
            background: #fff;
        }

        .paginacio a.active {
            background: var(--brand, #10213b);
            color: #fff;
            border-color: var(--brand, #10213b);
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="container" style="max-width: 1320px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
            <div>
                <h1 style="margin-bottom: 2px;">🗄️ Gestor de Base de Dades</h1>
                <p class="subtitle" style="margin: 0;">Exploració, edició CRUD i consola SQL directa (només administradors).</p>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="/admin.php" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.84rem;">← Panell Admin</a>
                <a href="/admin_dashboard.php" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.84rem;">📊 Dashboard Global</a>
            </div>
        </div>

        <?php if ($missatge): ?>
            <div class="alert"><?= htmlspecialchars($missatge) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="db-layout">
            <!-- Barra lateral de taules -->
            <aside class="db-sidebar">
                <div style="font-size: 0.78rem; font-weight: 700; color: var(--muted); text-transform: uppercase; padding: 4px 10px 8px;">
                    Taules (<?= count($taules) ?>)
                </div>
                <?php foreach ($taules as $t): ?>
                    <?php $cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn(); ?>
                    <a href="?table=<?= urlencode($t) ?>&view=browse" class="<?= ($t === $taula_activa && $vista !== 'sql') ? 'active' : '' ?>">
                        <span><?= htmlspecialchars($t) ?></span>
                        <span style="opacity: 0.7; font-size: 0.76rem;"><?= $cnt ?></span>
                    </a>
                <?php endforeach; ?>
            </aside>

            <!-- Contingut principal -->
            <main>
                <div class="db-tabs">
                    <a href="?table=<?= urlencode($taula_activa) ?>&view=browse" class="btn <?= $vista === 'browse' ? '' : 'btn-outline' ?>" style="padding: 6px 12px; font-size: 0.84rem;">📋 Explorar</a>
                    <a href="?table=<?= urlencode($taula_activa) ?>&view=insert" class="btn <?= $vista === 'insert' ? '' : 'btn-outline' ?>" style="padding: 6px 12px; font-size: 0.84rem;">➕ Inserir fila</a>
                    <a href="?table=<?= urlencode($taula_activa) ?>&view=sql" class="btn <?= $vista === 'sql' ? '' : 'btn-outline' ?>" style="padding: 6px 12px; font-size: 0.84rem;">⚡ Consola SQL</a>
                </div>

                <?php if ($vista === 'sql'): ?>
                    <div class="card">
                        <h2 style="margin-bottom: 10px;">Executar consulta SQL</h2>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <textarea name="sql_query" class="sql-box" placeholder="SELECT * FROM ofertes LIMIT 20;"><?= htmlspecialchars($sql_executat) ?></textarea>
                            <button type="submit" name="executar_sql" style="width: auto; margin: 0;">▶ Executar SQL</button>
                        </form>
                    </div>

                    <?php if ($sql_resultats !== null): ?>
                        <div class="table-scroll" style="margin-top: 14px;">
                            <table class="db-table">
                                <thead>
                                    <tr>
                                        <?php foreach ($sql_columnes as $col): ?>
                                            <th><?= htmlspecialchars($col) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sql_resultats as $row): ?>
                                        <tr>
                                            <?php foreach ($row as $val): ?>
                                                <td title="<?= htmlspecialchars((string)$val) ?>">
                                                    <?= $val === null ? '<em style="color:#94a3b8;">NULL</em>' : htmlspecialchars(mb_strimwidth((string)$val, 0, 80, '…')) ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                <?php elseif ($vista === 'insert' || ($vista === 'edit' && $fila_edit)): ?>
                    <div class="card">
                        <h2 style="margin-bottom: 12px;">
                            <?= $vista === 'insert' ? "Inserir nova fila a `{$taula_activa}`" : "Editar fila de `{$taula_activa}`" ?>
                        </h2>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <?php if ($vista === 'edit' && $pk_col): ?>
                                <input type="hidden" name="pk_val" value="<?= htmlspecialchars((string)$fila_edit[$pk_col]) ?>">
                            <?php endif; ?>

                            <?php foreach ($columnes_info as $col): ?>
                                <?php
                                $nom = $col['Field'];
                                $tipus = $col['Type'];
                                $val_actual = ($vista === 'edit') ? ($fila_edit[$nom] ?? null) : null;
                                $es_text_llarg = str_contains($tipus, 'text') || str_contains($tipus, 'json');
                                ?>
                                <div style="margin-bottom: 12px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                        <label style="font-size: 0.85rem; font-weight: 700;">
                                            <?= htmlspecialchars($nom) ?>
                                            <span style="font-weight: 400; color: var(--muted);">(<?= htmlspecialchars($tipus) ?>)</span>
                                        </label>
                                        <?php if ($col['Null'] === 'YES'): ?>
                                            <label style="font-size: 0.78rem; color: var(--muted); cursor: pointer;">
                                                <input type="checkbox" name="is_null[<?= htmlspecialchars($nom) ?>]" value="1" <?= ($vista === 'edit' && $val_actual === null) ? 'checked' : '' ?> style="width: auto; margin: 0;"> NULL
                                            </label>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($es_text_llarg): ?>
                                        <textarea name="col[<?= htmlspecialchars($nom) ?>]" rows="3" style="margin: 0;"><?= htmlspecialchars((string)$val_actual) ?></textarea>
                                    <?php else: ?>
                                        <input type="text" name="col[<?= htmlspecialchars($nom) ?>]" value="<?= htmlspecialchars((string)$val_actual) ?>" style="margin: 0;">
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>

                            <div style="display: flex; gap: 10px; margin-top: 16px;">
                                <button type="submit" name="<?= $vista === 'insert' ? 'insert_row' : 'update_row' ?>" style="width: auto; margin: 0;">
                                    <?= $vista === 'insert' ? 'Inserir registre' : 'Desar canvis' ?>
                                </button>
                                <a href="?table=<?= urlencode($taula_activa) ?>&view=browse" class="btn btn-outline">Cancel·lar</a>
                            </div>
                        </form>
                    </div>

                <?php else: ?>
                    <div class="table-scroll">
                        <table class="db-table">
                            <thead>
                                <tr>
                                    <?php if ($pk_col): ?><th>Accions</th><?php endif; ?>
                                    <?php foreach ($columnes_info as $col): ?>
                                        <th><?= htmlspecialchars($col['Field']) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($files)): ?>
                                    <tr>
                                        <td colspan="<?= count($columnes_info) + 1 ?>" style="text-align: center; padding: 20px; color: var(--muted);">Taula buida.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($files as $row): ?>
                                        <tr>
                                            <?php if ($pk_col): ?>
                                                <td>
                                                    <a href="?table=<?= urlencode($taula_activa) ?>&view=edit&pk=<?= urlencode((string)$row[$pk_col]) ?>" style="margin-right: 6px; text-decoration: none;" title="Editar">✏️</a>
                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Segur que vols eliminar aquest registre?');">
                                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                                        <input type="hidden" name="pk_val" value="<?= htmlspecialchars((string)$row[$pk_col]) ?>">
                                                        <button type="submit" name="delete_row" style="background: none; border: none; padding: 0; width: auto; margin: 0; cursor: pointer;" title="Eliminar">🗑️</button>
                                                    </form>
                                                </td>
                                            <?php endif; ?>
                                            <?php foreach ($columnes_info as $col): ?>
                                                <?php $v = $row[$col['Field']] ?? null; ?>
                                                <td title="<?= htmlspecialchars((string)$v) ?>">
                                                    <?= $v === null ? '<em style="color:#94a3b8;">NULL</em>' : htmlspecialchars(mb_strimwidth((string)$v, 0, 50, '…')) ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($total_pagines > 1): ?>
                        <div class="paginacio">
                            <?php for ($p = 1; $p <= $total_pagines; $p++): ?>
                                <a href="?table=<?= urlencode($taula_activa) ?>&view=browse&page=<?= $p ?>" class="<?= $p === $pagina ? 'active' : '' ?>"><?= $p ?></a>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
        </div>
    </div>

</body>

</html>