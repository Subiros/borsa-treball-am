<?php
require 'config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'empresa') {
    header("Location: auth.php");
    exit;
}

$empresa_id = $_SESSION['usuari_id'];
$editant = false;
$oferta = [
    'titol' => '',
    'ubicacio' => '',
    'sou' => '',
    'horari' => '',
    'data_tancament' => '',
    'descripcio' => '',
    'preguntes' => '[]'
];

// Si passem un ID per URL, comprovem que l'oferta sigui d'aquesta empresa
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM ofertes WHERE id = ? AND empresa_id = ?");
    $stmt->execute([(int) $_GET['id'], $empresa_id]);
    $trobat = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($trobat) {
        $editant = true;
        $oferta = $trobat;
    } else {
        header("Location: empresa.php");
        exit;
    }
}

// Guardar oferta (Crear o Actualitzar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titol = trim($_POST['titol']);
    $ubicacio = trim($_POST['ubicacio']);
    $sou = trim($_POST['sou']) ?: null;
    $horari = trim($_POST['horari']) ?: null;
    $data_tancament = !empty($_POST['data_tancament']) ? $_POST['data_tancament'] : null;
    $descripcio = trim($_POST['descripcio']);

    // Recollir les preguntes personalitzades
    $preguntes_arr = [];
    if (!empty($_POST['pregunta_text']) && is_array($_POST['pregunta_text'])) {
        foreach ($_POST['pregunta_text'] as $idx => $p_text) {
            $p_text = trim($p_text);
            $p_tipus = $_POST['pregunta_tipus'][$idx] ?? 'text';
            if ($p_text !== '') {
                $preguntes_arr[] = [
                    'text' => $p_text,
                    'tipus' => ($p_tipus === 'number') ? 'number' : 'text'
                ];
            }
        }
    }
    $preguntes_json = !empty($preguntes_arr) ? json_encode($preguntes_arr, JSON_UNESCAPED_UNICODE) : null;

    if ($editant) {
        $stmt = $pdo->prepare("
            UPDATE ofertes 
            SET titol = ?, ubicacio = ?, sou = ?, horari = ?, data_tancament = ?, descripcio = ?, preguntes = ?
            WHERE id = ? AND empresa_id = ?
        ");
        $stmt->execute([$titol, $ubicacio, $sou, $horari, $data_tancament, $descripcio, $preguntes_json, $oferta['id'], $empresa_id]);
        header("Location: empresa.php?msg=editada");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO ofertes (empresa_id, titol, ubicacio, sou, horari, data_tancament, descripcio, preguntes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$empresa_id, $titol, $ubicacio, $sou, $horari, $data_tancament, $descripcio, $preguntes_json]);
        header("Location: empresa.php?msg=creada");
    }
    exit;
}

$preguntes_actuals = !empty($oferta['preguntes']) ? json_decode($oferta['preguntes'], true) : [];
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editant ? 'Editar Oferta' : 'Nova Oferta' ?> - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .pregunta-row {
            display: flex;
            gap: 10px;
            margin-bottom: 10px;
            align-items: center;
        }

        .pregunta-row input {
            margin-bottom: 0;
            flex: 1;
        }

        .pregunta-row select {
            margin-bottom: 0;
            width: 140px;
        }

        .btn-remove {
            background: #fee2e2;
            color: #991b1b;
            padding: 10px 14px;
        }

        .btn-remove:hover {
            background: #fecaca;
        }

        @media (max-width: 650px) {
            .pregunta-row {
                flex-direction: column;
                align-items: stretch;
            }

            .pregunta-row select {
                width: 100%;
            }
        }
    </style>
</head>

<body>

    <header>
        <div class="container">
            <a href="index.php" class="logo">Gestionar Oferta - Borsa de Treball</a>
            <nav>
                <a href="empresa.php">← Tornar al Panell</a>
                <?php include 'notificacions_widget.php'; ?>
                <a href="logout.php">Sortir</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <h1><?= $editant ? 'Editar oferta' : 'Publicar nova oferta' ?></h1>
        <p class="subtitle">Omple les dades del lloc de treball i afegeix preguntes si vols filtrar candidats.</p>

        <div class="card">
            <form method="POST">
                <input type="text" name="titol" value="<?= htmlspecialchars($oferta['titol']) ?>"
                    placeholder="Títol del lloc (ex: Desenvolupador Web) *" required>
                <input type="text" name="ubicacio" value="<?= htmlspecialchars($oferta['ubicacio']) ?>"
                    placeholder="Ubicació (ex: Tarragona / Remot) *" required>

                <div class="grid-2" style="gap: 12px; margin-bottom: 0;">
                    <input type="text" name="sou" value="<?= htmlspecialchars($oferta['sou'] ?? '') ?>"
                        placeholder="Sou (opcional, ex: 24.000€ - 28.000€)">
                    <input type="text" name="horari" value="<?= htmlspecialchars($oferta['horari'] ?? '') ?>"
                        placeholder="Horari (opcional, ex: Dilluns a divendres 9h-17h)">
                </div>

                <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 5px;">
                    Data límit d'inscripció (opcional - es tancarà automàticament):
                </label>
                <input type="date" name="data_tancament"
                    value="<?= htmlspecialchars($oferta['data_tancament'] ?? '') ?>">

                <textarea name="descripcio" rows="5"
                    placeholder="Descripció completa de l'oferta, requisits, funcions... *"
                    required><?= htmlspecialchars($oferta['descripcio']) ?></textarea>

                <!-- SECCIÓ DE PREGUNTES PERSONALITZADES -->
                <div
                    style="border-top: 1px solid var(--border); padding-top: 20px; margin-top: 10px; margin-bottom: 24px;">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 10px;">
                        <div>
                            <h3 style="margin-bottom: 2px;">Preguntes per als candidats (opcional)</h3>
                            <p class="subtitle" style="margin-bottom: 0;">El candidat les haurà de respondre en pujar el
                                seu CV.</p>
                        </div>
                        <button type="button" class="btn-outline" onclick="afegirPregunta()">+ Afegir pregunta</button>
                    </div>

                    <div id="llista-preguntes">
                        <?php foreach ($preguntes_actuals as $p): ?>
                            <div class="pregunta-row">
                                <input type="text" name="pregunta_text[]" value="<?= htmlspecialchars($p['text']) ?>"
                                    placeholder="Escriu la pregunta (ex: Anys d'experiència?)" required>
                                <select name="pregunta_tipus[]">
                                    <option value="text" <?= $p['tipus'] === 'text' ? 'selected' : '' ?>>Text lliure</option>
                                    <option value="number" <?= $p['tipus'] === 'number' ? 'selected' : '' ?>>Número</option>
                                </select>
                                <button type="button" class="btn-remove" onclick="this.parentElement.remove()">✕</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="submit"><?= $editant ? 'Guardar canvis' : 'Publicar Oferta' ?></button>
                    <a href="empresa.php" class="btn btn-outline">Cancel·lar</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        function afegirPregunta() {
            const contenidor = document.getElementById('llista-preguntes');
            const fila = document.createElement('div');
            fila.className = 'pregunta-row';
            fila.innerHTML = `
        <input type="text" name="pregunta_text[]" placeholder="Escriu la pregunta (ex: Tens carnet de conduir?)" required>
        <select name="pregunta_tipus[]">
            <option value="text">Text lliure</option>
            <option value="number">Número</option>
        </select>
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">✕</button>
    `;
            contenidor.appendChild(fila);
        }
    </script>

</body>

</html>