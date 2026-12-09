<?php
require 'config.php';

// Seguretat: Només accessible per a usuaris amb rol 'admin'
if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$missatge = '';

// ACCIONS DE GESTIÓ (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Eliminar usuari (evitant que l'admin s'esborri a si mateix)
    if (isset($_POST['eliminar_usuari'])) {
        $id = (int) $_POST['usuari_id'];
        if ($id !== (int) $_SESSION['usuari_id']) {
            $stmt = $pdo->prepare("DELETE FROM usuaris WHERE id = ?");
            $stmt->execute([$id]);
            $missatge = "Usuari eliminat correctament (juntament amb les seves dades associades).";
        } else {
            $missatge = "No pots eliminar el teu propi compte d'administrador.";
        }
    }

    // 2. Canviar rol d'un usuari
    if (isset($_POST['canviar_rol'])) {
        $id = (int) $_POST['usuari_id'];
        $nou_rol = $_POST['nou_rol'];
        if (in_array($nou_rol, ['candidat', 'empresa', 'admin']) && $id !== (int) $_SESSION['usuari_id']) {
            $stmt = $pdo->prepare("UPDATE usuaris SET rol = ? WHERE id = ?");
            $stmt->execute([$nou_rol, $id]);
            $missatge = "Rol actualitzat correctament.";
        }
    }

    // 3. Eliminar oferta
    if (isset($_POST['eliminar_oferta'])) {
        $id = (int) $_POST['oferta_id'];
        $stmt = $pdo->prepare("DELETE FROM ofertes WHERE id = ?");
        $stmt->execute([$id]);
        $missatge = "Oferta eliminada.";
    }

    // 4. Eliminar candidatura i el seu fitxer PDF
    if (isset($_POST['eliminar_candidatura'])) {
        $id = (int) $_POST['candidatura_id'];
        $stmt = $pdo->prepare("SELECT cv_ruta FROM candidatures WHERE id = ?");
        $stmt->execute([$id]);
        $cand = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($cand && file_exists($cand['cv_ruta'])) {
            unlink($cand['cv_ruta']); // Esborra l'arxiu físic de la carpeta uploads
        }

        $stmt = $pdo->prepare("DELETE FROM candidatures WHERE id = ?");
        $stmt->execute([$id]);
        $missatge = "Candidatura i CV eliminats.";
    }
}

// CONSULTES PER OMPLIR EL PANELL
$usuaris = $pdo->query("SELECT id, nom, email, rol, creat_el FROM usuaris ORDER BY creat_el DESC")->fetchAll(PDO::FETCH_ASSOC);

$ofertes = $pdo->query("
    SELECT o.*, u.nom AS empresa_nom,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_candidats
    FROM ofertes o 
    JOIN usuaris u ON o.empresa_id = u.id 
    ORDER BY o.creada_el DESC
")->fetchAll(PDO::FETCH_ASSOC);

$candidatures = $pdo->query("
    SELECT c.id, c.cv_ruta, c.data_inscripcio, u.nom AS candidat_nom, u.email, o.titol AS oferta_titol
    FROM candidatures c
    JOIN usuaris u ON c.candidat_id = u.id
    JOIN ofertes o ON c.oferta_id = o.id
    ORDER BY c.data_inscripcio DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administració - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* Estils específics per a les taules i pestanyes d'admin */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-box {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px;
            text-align: center;
        }

        .stat-num {
            font-size: 1.8rem;
            font-weight: 700;
            display: block;
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--muted);
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 10px;
            overflow-x: auto;
        }

        .tab-btn {
            background: transparent;
            color: var(--muted);
            border: 1px solid transparent;
            padding: 8px 14px;
            font-size: 0.9rem;
        }

        .tab-btn.active {
            background: var(--surface);
            color: var(--text);
            border-color: var(--border);
            font-weight: 600;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }

        th,
        td {
            text-align: left;
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
        }

        th {
            color: var(--muted);
            font-weight: 600;
            font-size: 0.82rem;
            text-transform: uppercase;
        }

        .btn-danger {
            background: #fee2e2;
            color: #991b1b;
            padding: 6px 10px;
            font-size: 0.82rem;
        }

        .btn-danger:hover {
            background: #fecaca;
        }

        .select-mini {
            padding: 5px 8px;
            margin-bottom: 0;
            font-size: 0.85rem;
            width: auto;
        }

        @media (max-width: 650px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <header>
        <div class="container">
            <a href="index.php" class="logo">Panel d'administrador Borsa de Treball<span
                    style="font-size: 0.75rem; font-weight: 400; color: var(--muted);">ADMIN</span></a>
            <nav>
                <a href="index.php">Veure Web Pública</a>
                <?php include 'notificacions_widget.php'; ?>
                <a href="logout.php">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <h1>Gestió del Sistema</h1>
        <p class="subtitle">Control global d'usuaris, ofertes i candidatures.</p>

        <?php if ($missatge): ?>
            <div class="alert"><?= htmlspecialchars($missatge) ?></div>
        <?php endif; ?>

        <!-- Resum numèric -->
        <div class="stats-grid">
            <div class="stat-box">
                <span class="stat-num"><?= count($usuaris) ?></span>
                <span class="stat-label">Usuaris registrats</span>
            </div>
            <div class="stat-box">
                <span class="stat-num"><?= count($ofertes) ?></span>
                <span class="stat-label">Ofertes actives</span>
            </div>
            <div class="stat-box">
                <span class="stat-num"><?= count($candidatures) ?></span>
                <span class="stat-label">Candidatures enviades</span>
            </div>
        </div>

        <!-- Pestanyes de navegació -->
        <div class="tabs">
            <button class="tab-btn active" onclick="obrirTab('tab-usuaris', this)">Usuaris
                (<?= count($usuaris) ?>)</button>
            <button class="tab-btn" onclick="obrirTab('tab-ofertes', this)">Ofertes (<?= count($ofertes) ?>)</button>
            <button class="tab-btn" onclick="obrirTab('tab-candidatures', this)">Candidatures
                (<?= count($candidatures) ?>)</button>
        </div>

        <!-- SECCIÓ 1: USUARIS -->
        <div id="tab-usuaris" class="card tab-content">
            <h2>Usuaris del sistema</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Email</th>
                            <th>Rol</th>
                            <th>Accions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuaris as $u): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($u['nom']) ?></strong></td>
                                <td><?= htmlspecialchars($u['email']) ?></td>
                                <td>
                                    <?php if ($u['id'] == $_SESSION['usuari_id']): ?>
                                        <span>admin (Tu)</span>
                                    <?php else: ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="usuari_id" value="<?= $u['id'] ?>">
                                            <input type="hidden" name="canviar_rol" value="1">
                                            <select name="nou_rol" class="select-mini" onchange="this.form.submit()">
                                                <option value="candidat" <?= $u['rol'] === 'candidat' ? 'selected' : '' ?>>Candidat
                                                </option>
                                                <option value="empresa" <?= $u['rol'] === 'empresa' ? 'selected' : '' ?>>Empresa
                                                </option>
                                                <option value="admin" <?= $u['rol'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                            </select>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($u['id'] != $_SESSION['usuari_id']): ?>
                                        <form method="POST"
                                            onsubmit="return confirm('Segur que vols eliminar aquest usuari i totes les seves ofertes/candidatures?');"
                                            style="display: inline;">
                                            <input type="hidden" name="usuari_id" value="<?= $u['id'] ?>">
                                            <button type="submit" name="eliminar_usuari" class="btn-danger">Eliminar</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- SECCIÓ 2: OFERTES -->
        <div id="tab-ofertes" class="card tab-content" style="display: none;">
            <h2>Totes les ofertes publicades</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Títol</th>
                            <th>Empresa</th>
                            <th>Ubicació</th>
                            <th>Inscrits</th>
                            <th>Accions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ofertes as $o): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($o['titol']) ?></strong></td>
                                <td><?= htmlspecialchars($o['empresa_nom']) ?></td>
                                <td><?= htmlspecialchars($o['ubicacio']) ?></td>
                                <td><?= $o['total_candidats'] ?></td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Eliminar aquesta oferta?');"
                                        style="display: inline;">
                                        <input type="hidden" name="oferta_id" value="<?= $o['id'] ?>">
                                        <button type="submit" name="eliminar_oferta" class="btn-danger">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- SECCIÓ 3: CANDIDATURES -->
        <div id="tab-candidatures" class="card tab-content" style="display: none;">
            <h2>Totes les candidatures i CVs</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Candidat</th>
                            <th>Oferta</th>
                            <th>Data</th>
                            <th>Accions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($candidatures as $c): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($c['candidat_nom']) ?></strong><br>
                                    <span
                                        style="font-size: 0.8rem; color: var(--muted);"><?= htmlspecialchars($c['email']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($c['oferta_titol']) ?></td>
                                <td><?= date('d/m/Y', strtotime($c['data_inscripcio'])) ?></td>
                                <td style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <a href="<?= htmlspecialchars($c['cv_ruta']) ?>" target="_blank" class="btn btn-outline"
                                        style="padding: 5px 10px; font-size: 0.82rem;">CV</a>
                                    <form method="POST"
                                        onsubmit="return confirm('Eliminar aquesta candidatura i el PDF del servidor?');"
                                        style="display: inline;">
                                        <input type="hidden" name="candidatura_id" value="<?= $c['id'] ?>">
                                        <button type="submit" name="eliminar_candidatura"
                                            class="btn-danger">Esborrar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function obrirTab(tabId, btn) {
            document.querySelectorAll('.tab-content').forEach(el => el.style.display = 'none');
            document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));

            document.getElementById(tabId).style.display = 'block';
            btn.classList.add('active');
        }
    </script>

</body>

</html>