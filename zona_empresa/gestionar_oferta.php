<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'empresa') {
    header("Location: index.php");
    exit;
}

$empresa_id = (int) $_SESSION['usuari_id'];
$oferta_id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;
$es_edicio = ($oferta_id > 0);
$missatge = isset($_GET['ok']) ? "Canvis desats correctament!" : '';
$error = '';

$oferta = [
    'id' => 0,
    'titol' => '',
    'ubicacio' => '',
    'sou' => '',
    'horari' => '',
    'data_tancament' => '',
    'descripcio' => '',
    'preguntes' => '[]',
    'proces_actiu' => 0,
    'proces_nom' => '[]'
];

// Si venim amb ?id=X, carreguem l'oferta existent
if ($es_edicio) {
    $stmt = $pdo->prepare("SELECT * FROM ofertes WHERE id = ? AND empresa_id = ?");
    $stmt->execute([$oferta_id, $empresa_id]);
    $trobada = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$trobada) {
        header("Location: empresa.php");
        exit;
    }
    $oferta = $trobada;
}

function processarPreguntesPost(): ?string
{
    $textos = $_POST['pregunta_text'] ?? [];
    $tipus = $_POST['pregunta_tipus'] ?? [];
    $resultat = [];

    foreach ($textos as $i => $txt) {
        $txt = trim($txt);
        if ($txt !== '') {
            $t = (isset($tipus[$i]) && $tipus[$i] === 'number') ? 'number' : 'text';
            $resultat[] = [
                'text' => $txt,
                'tipus' => $t
            ];
        }
    }

    return !empty($resultat) ? json_encode($resultat, JSON_UNESCAPED_UNICODE) : null;
}

function obtenirFasesOferta($proces_nom_raw): array
{
    if (empty($proces_nom_raw))
        return [];
    $dec = json_decode($proces_nom_raw, true);
    if (is_array($dec))
        return $dec;
    return [trim($proces_nom_raw)];
}

// Un cop carregada $oferta des de la BD (quan s'està editant):
$avui = date('Y-m-d');
$esta_tancada = (($oferta['estat'] ?? 'oberta') === 'tancada') || (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);

if ($esta_tancada) {
    // Si la selecció està tancada, no permetem editar ni eliminar
    header("Location: empresa.php?error=oferta_tancada");
    exit;
}

// Processar l'eliminació de l'oferta des de dins d'editar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_oferta']) && $es_edicio) {
    // Esborrem primer candidatures associades si no tens ON DELETE CASCADE
    $pdo->prepare("DELETE FROM candidatures WHERE oferta_id = ?")->execute([$oferta['id']]);
    $pdo->prepare("DELETE FROM ofertes WHERE id = ? AND empresa_id = ?")->execute([$oferta['id'], $empresa_id]);

    header("Location: empresa.php?eliminada=1");
    exit;
}

// 1. CREAR NOVA OFERTA
if (!$es_edicio && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_oferta'])) {
    $titol = trim($_POST['titol']);
    $ubicacio = trim($_POST['ubicacio']);
    $sou = trim($_POST['sou']);
    $horari = trim($_POST['horari']);
    $data_tancament = !empty($_POST['data_tancament']) ? $_POST['data_tancament'] : null;
    $descripcio = netejarHtmlOferta($_POST['descripcio'] ?? '');
    $preguntes_json = processarPreguntesPost();

    if ($titol === '' || $ubicacio === '' || $descripcio === '') {
        $error = "Omple el títol, la ubicació i la descripció.";
        $oferta['titol'] = $titol;
        $oferta['ubicacio'] = $ubicacio;
        $oferta['sou'] = $sou;
        $oferta['horari'] = $horari;
        $oferta['data_tancament'] = $data_tancament ?? '';
        $oferta['descripcio'] = $descripcio;
        $oferta['preguntes'] = $preguntes_json ?? '[]';
    } else {
        // Comprovar si l'empresa està verificada
        $stmtEmp = $pdo->prepare("SELECT verificada, nom, email FROM usuaris WHERE id = ?");
        $stmtEmp->execute([$empresa_id]);
        $emp_info = $stmtEmp->fetch(PDO::FETCH_ASSOC);

        $es_verificada = ($emp_info && (int)$emp_info['verificada'] === 1) ? 1 : 0;

        $stmtIns = $pdo->prepare("
            INSERT INTO ofertes (empresa_id, titol, ubicacio, sou, horari, data_tancament, descripcio, preguntes, proces_actiu, proces_nom, validada)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, NULL, ?)
        ");
        $stmtIns->execute([$empresa_id, $titol, $ubicacio, $sou, $horari, $data_tancament, $descripcio, $preguntes_json, $es_verificada]);

        if ($es_verificada === 0) {
            // Notificar i enviar correu a l'administrador
            $stmtAdmin = $pdo->query("SELECT id, email FROM usuaris WHERE rol = 'admin' ORDER BY id ASC LIMIT 1");
            $admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

            if ($admin) {
                $titol_notif = "Nova oferta pendent de validar: " . $titol;
                $cos_notif = "L'empresa no verificada «" . ($emp_info['nom'] ?? $_SESSION['nom']) . "» ha creat una nova oferta que requereix la teva aprovació:\n\n"
                           . "Títol: " . $titol . "\n"
                           . "Ubicació: " . $ubicacio . "\n\n"
                           . "Revisa-la i valida-la al Panell d'Administració: https://borsa.aulamagna.es/admin";

                $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)")
                    ->execute([$admin['id'], $titol_notif, $cos_notif, "admin.php"]);

                $remitent = "efren@aulamagna.es";
                $headers  = "MIME-Version: 1.0\r\n";
                $headers .= "Content-type: text/plain; charset=UTF-8\r\n";
                $headers .= "From: Borsa de Treball Aula Magna <" . $remitent . ">\r\n";
                @mail($admin['email'], '=?UTF-8?B?' . base64_encode($titol_notif) . '?=', $cos_notif, $headers, "-f" . $remitent);
            }

            header("Location: empresa.php?msg=pendent");
            exit;
        }

        header("Location: empresa.php?msg=creada");
        exit;
    }
}

// 2. ACTUALITZAR DADES DE L'OFERTA EXISTENT
if ($es_edicio && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualitzar_oferta'])) {
    $titol = trim($_POST['titol']);
    $ubicacio = trim($_POST['ubicacio']);
    $sou = trim($_POST['sou']);
    $horari = trim($_POST['horari']);
    $data_tancament = !empty($_POST['data_tancament']) ? $_POST['data_tancament'] : null;
    $descripcio = netejarHtmlOferta($_POST['descripcio'] ?? '');
    $preguntes_json = processarPreguntesPost();

    if ($titol === '' || $ubicacio === '' || $descripcio === '') {
        $error = "El títol, la ubicació i la descripció són obligatoris.";
    } else {
        $stmtEdit = $pdo->prepare("
            UPDATE ofertes 
            SET titol = ?, ubicacio = ?, sou = ?, horari = ?, data_tancament = ?, descripcio = ?, preguntes = ? 
            WHERE id = ? AND empresa_id = ?
        ");
        $stmtEdit->execute([$titol, $ubicacio, $sou, $horari, $data_tancament, $descripcio, $preguntes_json, $oferta_id, $empresa_id]);

        $oferta['titol'] = $titol;
        $oferta['ubicacio'] = $ubicacio;
        $oferta['sou'] = $sou;
        $oferta['horari'] = $horari;
        $oferta['data_tancament'] = $data_tancament;
        $oferta['descripcio'] = $descripcio;
        $oferta['preguntes'] = $preguntes_json ?? '[]';
        $missatge = "Dades i preguntes de l'oferta actualitzades.";
    }
}

// Carreguem fases actuals abans de processar accions del procés
$fases_oferta = obtenirFasesOferta($oferta['proces_nom']);
$fase_actual_nom = !empty($fases_oferta) ? end($fases_oferta) : '';

// 3. VALORAR CANDIDAT EN LA FASE ACTUAL (Segueix en procés / Descartat en gris)
if ($es_edicio && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['canviar_estat_candidat'])) {
    $candidatura_id = (int) $_POST['candidatura_id'];
    $candidat_id = (int) $_POST['candidat_id'];
    $nou_estat = $_POST['nou_estat'] ?? '';

    $stmtCheck = $pdo->prepare("SELECT id, estat, fases_passades FROM candidatures WHERE id = ? AND oferta_id = ? AND candidat_id = ?");
    $stmtCheck->execute([$candidatura_id, $oferta_id, $candidat_id]);
    $cand_row = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($cand_row && $fase_actual_nom !== '' && $cand_row['estat'] !== 'descartat') {
        $passades = !empty($cand_row['fases_passades']) ? json_decode($cand_row['fases_passades'], true) : [];
        if (!is_array($passades))
            $passades = [];

        if (!in_array($fase_actual_nom, $passades, true)) {
            $titol_notif = "Canvi d'estat de l'oferta: " . $oferta['titol'];

            if ($nou_estat === 'en_proces') {
                $passades[] = $fase_actual_nom;
                $passades_json = json_encode($passades, JSON_UNESCAPED_UNICODE);

                $stmtUpd = $pdo->prepare("UPDATE candidatures SET estat = 'en_proces', fases_passades = ? WHERE id = ?");
                $stmtUpd->execute([$passades_json, $candidatura_id]);

                $cos_notif = "L'empresa " . $_SESSION['nom'] . " ha actualitzat el teu estat a l'oferta \"" . $oferta['titol'] . "\".\n\nNou estat: Has superat la fase \"" . $fase_actual_nom . "\" i segueixes en procés.";
                $stmtNotif = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)");
                $stmtNotif->execute([$candidat_id, $titol_notif, $cos_notif, "oferta.php?id=" . $oferta_id]);

                $missatge = "Candidat aprovat a la fase \"" . $fase_actual_nom . "\" i notificat.";
            } elseif ($nou_estat === 'descartat') {
                // Marcar com a descartat (sense eliminar-lo de la BD) i notificar
                $stmtUpd = $pdo->prepare("UPDATE candidatures SET estat = 'descartat' WHERE id = ?");
                $stmtUpd->execute([$candidatura_id]);

                $cos_notif = "L'empresa " . $_SESSION['nom'] . " ha actualitzat el teu estat a l'oferta \"" . $oferta['titol'] . "\".\n\nNou estat: Descartat a la fase \"" . $fase_actual_nom . "\".";
                $stmtNotif = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)");
                $stmtNotif->execute([$candidat_id, $titol_notif, $cos_notif, "oferta.php?id=" . $oferta_id]);

                $missatge = "El candidat ha estat marcat com a descartat i notificat.";
            }
        }
    }
}

// 4. AFEGIR UNA NOVA FASE (només si tots els candidats actius ja estan valorats a la fase actual)
if ($es_edicio && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['afegir_fase'])) {
    $nova_fase = trim($_POST['nova_fase']);
    if ($nova_fase !== '') {
        // Comprovar si hi ha candidats actius (no descartats) pendents de valorar a la fase actual
        $pendents_actual = 0;
        if ($fase_actual_nom !== '') {
            $stmtActius = $pdo->prepare("SELECT fases_passades FROM candidatures WHERE oferta_id = ? AND estat != 'descartat'");
            $stmtActius->execute([$oferta_id]);
            foreach ($stmtActius->fetchAll(PDO::FETCH_ASSOC) as $act) {
                $p_arr = !empty($act['fases_passades']) ? json_decode($act['fases_passades'], true) : [];
                if (!is_array($p_arr) || !in_array($fase_actual_nom, $p_arr, true)) {
                    $pendents_actual++;
                }
            }
        }

        if ($pendents_actual > 0) {
            $error = "No pots afegir una fase nova fins que valoris tots els candidats actius de la fase actual (\"" . $fase_actual_nom . "\").";
        } else {
            $fases_llista = obtenirFasesOferta($oferta['proces_nom']);
            $fases_llista[] = $nova_fase;
            $nou_json = json_encode($fases_llista, JSON_UNESCAPED_UNICODE);

            $stmtProc = $pdo->prepare("UPDATE ofertes SET proces_actiu = 1, proces_nom = ? WHERE id = ? AND empresa_id = ?");
            $stmtProc->execute([$nou_json, $oferta_id, $empresa_id]);

            $oferta['proces_actiu'] = 1;
            $oferta['proces_nom'] = $nou_json;
            $fases_oferta = $fases_llista;
            $fase_actual_nom = $nova_fase;
            $missatge = "Nova fase afegida al procés: \"" . $nova_fase . "\".";
        }
    }
}

$preguntes_actuals = !empty($oferta['preguntes']) ? json_decode($oferta['preguntes'], true) : [];
if (!is_array($preguntes_actuals)) {
    $preguntes_actuals = [];
}

// 5. CARREGAR I ORDENAR CANDIDATS INSCRITS
$candidats = [];
$pendents_de_valorar = 0;

if ($es_edicio) {
    $stmtCand = $pdo->prepare("
        SELECT c.id AS candidatura_id, c.estat, c.fases_passades, c.cv_ruta, c.respostes,
               u.id AS candidat_id, u.nom, u.email
        FROM candidatures c
        JOIN usuaris u ON c.candidat_id = u.id
        WHERE c.oferta_id = ?
        ORDER BY c.id DESC
    ");
    $stmtCand->execute([$oferta_id]);
    $raw_candidats = $stmtCand->fetchAll(PDO::FETCH_ASSOC);

    // Preparem metadades i ordenem:
    // Prioritat 1: No valorats en la fase actual (a dalt de tot)
    // Prioritat 2: Ja valorats en la fase actual (en procés)
    // Prioritat 3: Descartats (a baix de tot, en gris)
    foreach ($raw_candidats as &$c) {
        $passades = !empty($c['fases_passades']) ? json_decode($c['fases_passades'], true) : [];
        if (!is_array($passades))
            $passades = [];
        $c['_passades'] = $passades;

        $es_descartat = ($c['estat'] === 'descartat');
        $ja_valorat = (!$es_descartat && $fase_actual_nom !== '' && in_array($fase_actual_nom, $passades, true));

        $c['_es_descartat'] = $es_descartat;
        $c['_ja_valorat'] = $ja_valorat;

        if ($es_descartat) {
            $c['_prioritat'] = 3;
        } elseif ($ja_valorat) {
            $c['_prioritat'] = 2;
        } else {
            $c['_prioritat'] = 1;
            if ($fase_actual_nom !== '') {
                $pendents_de_valorar++;
            }
        }
    }
    unset($c);

    usort($raw_candidats, function ($a, $b) {
        if ($a['_prioritat'] !== $b['_prioritat']) {
            return $a['_prioritat'] <=> $b['_prioritat'];
        }
        return $b['candidatura_id'] <=> $a['candidatura_id'];
    });

    $candidats = $raw_candidats;
}

$pot_afegir_fase = ($fase_actual_nom === '' || $pendents_de_valorar === 0);
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $es_edicio ? 'Gestionar Oferta' : 'Publicar Nova Oferta' ?> - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="container">
        <div
            style="margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <a href="empresa.php" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.88rem;">← Tornar a les
                meves ofertes</a>
            <?php if ($es_edicio): ?>
                <a href="oferta.php?id=<?= $oferta_id ?>" class="btn btn-outline"
                    style="padding: 7px 14px; font-size: 0.88rem;">Veure oferta pública ↗</a>
            <?php endif; ?>
        </div>

        <?php if ($missatge): ?>
            <div class="alert"><?= htmlspecialchars($missatge) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if (!$es_edicio): ?>
            <!-- =========================================================
             MODE CREACIÓ: PUBLICAR UNA OFERTA NOVA
             ========================================================= -->
            <div class="card">
                <h1>Publicar nova oferta</h1>
                <p class="subtitle">Omple les dades de la vacant i afegeix preguntes per als candidats si ho necessites.</p>

                <form method="POST" style="margin-top: 14px;">
                    <input type="text" name="titol" value="<?= htmlspecialchars($oferta['titol']) ?>"
                        placeholder="Títol del lloc de treball *" required>
                    <input type="text" name="ubicacio" value="<?= htmlspecialchars($oferta['ubicacio']) ?>"
                        placeholder="Ubicació (ex: Tarragona, Híbrid, Remot...) *" required>
                    <input type="text" name="sou" value="<?= htmlspecialchars($oferta['sou']) ?>"
                        placeholder="Sou orientatiu (opcional, ex: 24.000€ - 28.000€)">
                    <input type="text" name="horari" value="<?= htmlspecialchars($oferta['horari']) ?>"
                        placeholder="Horari (opcional, ex: Jornada completa, 9h a 17h...)">
                    <label style="display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 4px;">Data límit
                        d'inscripció (opcional)</label>
                    <input type="date" name="data_tancament" value="<?= htmlspecialchars($oferta['data_tancament']) ?>">
                    <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">Descripció del
                        lloc, requisits i condicions *</label>
                    <div class="editor-wrapper">
                        <div class="editor-toolbar">
                            <select onchange="aplicarFormat('formatBlock', this.value); this.selectedIndex=0;"
                                title="Mida del text">
                                <option value="" disabled selected>Mida / Títol</option>
                                <option value="P">Text normal</option>
                                <option value="H3">Subtítol (Mitjà)</option>
                                <option value="H2">Títol gran</option>
                            </select>

                            <span class="editor-separator"></span>

                            <button type="button" onclick="aplicarFormat('bold')"
                                title="Negreta"><strong>B</strong></button>
                            <button type="button" onclick="aplicarFormat('italic')" title="Cursiva"><em>I</em></button>
                            <button type="button" onclick="aplicarFormat('underline')" title="Subratllat"><u>U</u></button>

                            <span class="editor-separator"></span>

                            <button type="button" onclick="aplicarFormat('insertUnorderedList')" title="Llista amb punts">•
                                Llista</button>
                            <button type="button" onclick="aplicarFormat('insertOrderedList')" title="Llista numerada">1.
                                Numerada</button>

                            <span class="editor-separator"></span>

                            <button type="button" onclick="aplicarFormat('removeFormat')" title="Netejar format"
                                style="color: var(--muted);">Netejar</button>
                        </div>

                        <div id="editor-descripcio" class="editor-area" contenteditable="true"
                            data-placeholder="Descriu les funcions, requisits, beneficis de l'empresa...">
                            <?= netejarHtmlOferta($oferta['descripcio']) ?></div>
                    </div>
                    <textarea name="descripcio" id="input-descripcio-ocult" style="display: none;"></textarea>

                    <!-- Secció de preguntes personalitzades -->
                    <div
                        style="border-top: 1px solid var(--border); padding-top: 16px; margin-top: 8px; margin-bottom: 18px;">
                        <div
                            style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                            <div>
                                <h3 style="margin-bottom: 2px;">Preguntes per als candidats (opcional)</h3>
                                <p class="subtitle" style="margin-bottom: 0; font-size: 0.85rem;">Els candidats hauran de
                                    respondre-les obligatòriament en inscriure's.</p>
                            </div>
                            <button type="button" class="btn btn-outline"
                                style="width: auto; padding: 6px 12px; font-size: 0.85rem;" onclick="afegirPregunta()">+
                                Afegir pregunta</button>
                        </div>

                        <div id="llista-preguntes" style="display: flex; flex-direction: column; gap: 8px;">
                            <?php foreach ($preguntes_actuals as $p): ?>
                                <div class="pregunta-row" style="display: flex; gap: 8px; align-items: center;">
                                    <input type="text" name="pregunta_text[]" value="<?= htmlspecialchars($p['text']) ?>"
                                        placeholder="Escriu la pregunta..." style="flex: 1; margin-bottom: 0;" required>
                                    <select name="pregunta_tipus[]" style="width: auto; margin-bottom: 0;">
                                        <option value="text" <?= ($p['tipus'] ?? 'text') === 'text' ? 'selected' : '' ?>>Text
                                        </option>
                                        <option value="number" <?= ($p['tipus'] ?? '') === 'number' ? 'selected' : '' ?>>Número
                                        </option>
                                    </select>
                                    <button type="button" class="btn btn-outline"
                                        style="width: auto; padding: 8px 11px; color: #dc2626;"
                                        onclick="this.parentElement.remove()">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <button type="submit" name="crear_oferta">Publicar oferta</button>
                </form>
            </div>

        <?php else: ?>
            <!-- =========================================================
             MODE GESTIÓ: PROCÉS, CANDIDATS I EDICIÓ DE L'OFERTA
             ========================================================= -->

            <!-- BLOC 1: AFEGIR FASES AL PROCÉS DE SELECCIÓ -->
            <div class="card" style="border-top: 3px solid var(--brand);">
                <div
                    style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 8px;">
                    <h2 style="margin-bottom: 0;">Procés de selecció</h2>
                    <?php if (!empty($fases_oferta)): ?>
                        <span class="badge" style="background: #dcfce7; color: #166534;"><?= count($fases_oferta) ?>
                            <?= count($fases_oferta) === 1 ? 'fase' : 'fases' ?></span>
                    <?php endif; ?>
                </div>

                <?php if (empty($fases_oferta)): ?>
                    <p class="subtitle">Afegeix la primera fase del procés per poder valorar si cada candidat segueix endavant o
                        queda descartat.</p>
                <?php else: ?>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0 16px 0;">
                        <?php foreach ($fases_oferta as $idx => $f_nom): ?>
                            <?php $es_ultima = ($idx === count($fases_oferta) - 1); ?>
                            <span
                                style="padding: 5px 12px; border-radius: 6px; font-size: 0.86rem; font-weight: 600; background: <?= $es_ultima ? '#dbeafe' : '#f3f4f6' ?>; color: <?= $es_ultima ? '#1e40af' : '#4b5563' ?>; border: 1px solid <?= $es_ultima ? '#93c5fd' : 'var(--border)' ?>;">
                                <?= ($idx + 1) ?>. <?= htmlspecialchars($f_nom) ?>             <?= $es_ultima ? '(Fase actual)' : '' ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($pot_afegir_fase): ?>
                    <form method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                        <input type="text" name="nova_fase"
                            placeholder="Nom de la nova fase (ex: Revisió CV, Entrevista, Prova tècnica...)"
                            style="flex: 1; min-width: 220px; margin-bottom: 0;" required>
                        <button type="submit" name="afegir_fase" style="width: auto;">+ Afegir fase</button>
                    </form>
                <?php else: ?>
                    <div
                        style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 10px 14px; border-radius: 6px; font-size: 0.88rem;">
                        Valora els <strong><?= $pendents_de_valorar ?></strong>
                        <?= $pendents_de_valorar === 1 ? 'candidat pendent' : 'candidats pendents' ?> de la fase actual
                        (<strong><?= htmlspecialchars($fase_actual_nom) ?></strong>) per poder afegir una nova fase.
                    </div>
                <?php endif; ?>
            </div>

            <!-- BLOC 2: CANDIDATS INSCRITS (ORDENATS: PENDENTS A DALT -> VALORATS -> DESCARTATS EN GRIS) -->
            <div class="card">
                <h2>Candidats inscrits (<?= count($candidats) ?>)</h2>

                <?php if (empty($candidats)): ?>
                    <p class="subtitle" style="margin-bottom: 0;">Encara no hi ha candidats inscrits en aquesta oferta.</p>
                <?php else: ?>
                    <div>
                        <?php foreach ($candidats as $c): ?>
                            <?php
                            $respostes_cand = !empty($c['respostes']) ? json_decode($c['respostes'], true) : [];
                            if (!is_array($respostes_cand))
                                $respostes_cand = [];

                            $passades_cand = $c['_passades'];
                            $es_descartat = $c['_es_descartat'];
                            $ja_valorat_actual = $c['_ja_valorat'];
                            ?>
                            <div
                                style="padding: 16px; margin: 0 -16px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; <?= $es_descartat ? 'background: #f3f4f6; opacity: 0.62; color: #6b7280;' : '' ?>">
                                <div style="flex: 1; min-width: 240px;">
                                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                                        <?php if ($es_descartat): ?>
                                            <span style="font-weight: 700; font-size: 1.05rem; color: #6b7280;">
                                                <?= htmlspecialchars($c['nom']) ?>
                                            </span>
                                            <span class="badge" style="background: #e5e7eb; color: #4b5563;">✕ Descartat</span>
                                        <?php else: ?>
                                            <a href="veure_perfil.php?id=<?= $c['candidat_id'] ?>"
                                                style="font-weight: 700; font-size: 1.05rem; color: var(--brand); text-decoration: none;">
                                                <?= htmlspecialchars($c['nom']) ?>
                                            </a>
                                            <?php if (!$ja_valorat_actual && $fase_actual_nom !== ''): ?>
                                                <span class="badge" style="background: #fef3c7; color: #92400e;">Pendent de valorar</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div style="font-size: 0.85rem; color: var(--muted); margin-bottom: 10px;">
                                        <?= htmlspecialchars($c['email']) ?>
                                    </div>

                                    <!-- Ticks de les fases del procés -->
                                    <?php if (!empty($fases_oferta)): ?>
                                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px;">
                                            <?php foreach ($fases_oferta as $f_nom): ?>
                                                <?php $superada = in_array($f_nom, $passades_cand, true); ?>
                                                <span
                                                    style="display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 0.8rem; font-weight: 600; <?= ($superada && !$es_descartat) ? 'background: #dcfce7; color: #166534; border: 1px solid #86efac;' : 'background: #e5e7eb; color: #6b7280; border: 1px solid var(--border);' ?>">
                                                    <?= $superada ? '✓' : '○' ?>                     <?= htmlspecialchars($f_nom) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Respostes a les preguntes de l'empresa -->
                                    <?php if (!empty($respostes_cand)): ?>
                                        <div
                                            style="background: var(--bg); padding: 10px 14px; border-radius: 6px; margin-bottom: 10px; font-size: 0.9rem;">
                                            <?php foreach ($respostes_cand as $resp_item): ?>
                                                <div style="margin-bottom: 6px;">
                                                    <strong
                                                        style="color: <?= $es_descartat ? '#6b7280' : 'var(--text)' ?>;"><?= htmlspecialchars($resp_item['pregunta']) ?>:</strong>
                                                    <span
                                                        style="color: var(--muted);"><?= htmlspecialchars($resp_item['resposta']) ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                        <?php if ($es_descartat): ?>
                                            <span class="btn btn-outline"
                                                style="padding: 5px 12px; font-size: 0.84rem; pointer-events: none; color: #9ca3af; border-color: #d1d5db;">Veure
                                                perfil</span>
                                            <?php if (!empty($c['cv_ruta'])): ?>
                                                <span class="btn btn-outline"
                                                    style="padding: 5px 12px; font-size: 0.84rem; pointer-events: none; color: #9ca3af; border-color: #d1d5db;">CV
                                                    (PDF)</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <a href="veure_perfil.php?id=<?= $c['candidat_id'] ?>" class="btn btn-outline"
                                                style="padding: 5px 12px; font-size: 0.84rem;">Veure perfil</a>
                                            <?php if (!empty($c['cv_ruta'])): ?>
                                                <a href="<?= htmlspecialchars($c['cv_ruta']) ?>" target="_blank" class="btn btn-outline"
                                                    style="padding: 5px 12px; font-size: 0.84rem;">Descarregar CV (PDF)</a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Acció de valoració per a la fase actual -->
                                <?php if (!empty($fases_oferta)): ?>
                                    <div style="flex-shrink: 0;">
                                        <?php if ($es_descartat): ?>
                                            <span class="badge"
                                                style="background: #e5e7eb; color: #6b7280; padding: 6px 12px; font-size: 0.85rem;">
                                                Procés finalitzat
                                            </span>
                                        <?php elseif ($ja_valorat_actual): ?>
                                            <span class="badge"
                                                style="background: #dcfce7; color: #166534; padding: 6px 12px; font-size: 0.85rem;">
                                                ✓ Valorat a "<?= htmlspecialchars($fase_actual_nom) ?>"
                                            </span>
                                        <?php else: ?>
                                            <form method="POST" style="display: flex; align-items: center; gap: 8px; margin: 0;"
                                                onsubmit="return confirmarCanviEstat(this);">
                                                <input type="hidden" name="candidatura_id" value="<?= $c['candidatura_id'] ?>">
                                                <input type="hidden" name="candidat_id" value="<?= $c['candidat_id'] ?>">
                                                <input type="hidden" name="candidat_nom" value="<?= htmlspecialchars($c['nom']) ?>">

                                                <select name="nou_estat"
                                                    style="width: auto; margin-bottom: 0; padding: 7px 10px; font-size: 0.88rem;" required>
                                                    <option value="" disabled selected>Valorar fase...</option>
                                                    <option value="en_proces">Segueix en procés</option>
                                                    <option value="descartat">Descartat</option>
                                                </select>

                                                <button type="submit" name="canviar_estat_candidat"
                                                    style="width: auto; padding: 7px 14px; font-size: 0.88rem;">Aplicar</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- BLOC 3: EDITAR DADES I PREGUNTES DE L'OFERTA -->
            <div class="card">
                <h2>Editar dades de l'oferta</h2>
                <form method="POST" style="margin-top: 12px;">
                    <input type="text" name="titol" value="<?= htmlspecialchars($oferta['titol']) ?>"
                        placeholder="Títol de l'oferta *" required>
                    <input type="text" name="ubicacio" value="<?= htmlspecialchars($oferta['ubicacio']) ?>"
                        placeholder="Ubicació *" required>
                    <input type="text" name="sou" value="<?= htmlspecialchars($oferta['sou'] ?? '') ?>"
                        placeholder="Sou (opcional)">
                    <input type="text" name="horari" value="<?= htmlspecialchars($oferta['horari'] ?? '') ?>"
                        placeholder="Horari (opcional)">
                    <label style="display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 4px;">Data límit
                        d'inscripció (opcional)</label>
                    <input type="date" name="data_tancament"
                        value="<?= htmlspecialchars($oferta['data_tancament'] ?? '') ?>">
                    <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">Descripció del lloc, requisits i condicions *</label>
                    <div class="editor-wrapper">
                        <div class="editor-toolbar">
                            <select onchange="aplicarFormat('formatBlock', this.value); this.selectedIndex=0;" title="Mida del text">
                                <option value="" disabled selected>Mida / Títol</option>
                                <option value="P">Text normal</option>
                                <option value="H3">Subtítol (Mitjà)</option>
                                <option value="H2">Títol gran</option>
                            </select>

                            <span class="editor-separator"></span>

                            <button type="button" onclick="aplicarFormat('bold')" title="Negreta"><strong>B</strong></button>
                            <button type="button" onclick="aplicarFormat('italic')" title="Cursiva"><em>I</em></button>
                            <button type="button" onclick="aplicarFormat('underline')" title="Subratllat"><u>U</u></button>

                            <span class="editor-separator"></span>

                            <button type="button" onclick="aplicarFormat('insertUnorderedList')" title="Llista amb punts">• Llista</button>
                            <button type="button" onclick="aplicarFormat('insertOrderedList')" title="Llista numerada">1. Numerada</button>

                            <span class="editor-separator"></span>

                            <button type="button" onclick="aplicarFormat('removeFormat')" title="Netejar format" style="color: var(--muted);">Netejar</button>
                        </div>

                        <div id="editor-descripcio"
                            class="editor-area"
                            contenteditable="true"
                            data-placeholder="Descriu les funcions, requisits, beneficis de l'empresa..."><?= netejarHtmlOferta($oferta['descripcio']) ?></div>
                    </div>
                    <textarea name="descripcio" id="input-descripcio-ocult" style="display: none;"></textarea>

                    <!-- Gestió de preguntes personalitzades -->
                    <div
                        style="border-top: 1px solid var(--border); padding-top: 16px; margin-top: 8px; margin-bottom: 18px;">
                        <div
                            style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                            <div>
                                <h3 style="margin-bottom: 2px;">Preguntes per als candidats</h3>
                                <p class="subtitle" style="margin-bottom: 0; font-size: 0.85rem;">Modifica o afegeix
                                    preguntes per a les noves inscripcions.</p>
                            </div>
                            <button type="button" class="btn btn-outline"
                                style="width: auto; padding: 6px 12px; font-size: 0.85rem;" onclick="afegirPregunta()">+
                                Afegir pregunta</button>
                        </div>

                        <div id="llista-preguntes" style="display: flex; flex-direction: column; gap: 8px;">
                            <?php foreach ($preguntes_actuals as $p): ?>
                                <div class="pregunta-row" style="display: flex; gap: 8px; align-items: center;">
                                    <input type="text" name="pregunta_text[]" value="<?= htmlspecialchars($p['text']) ?>"
                                        placeholder="Escriu la pregunta..." style="flex: 1; margin-bottom: 0;" required>
                                    <select name="pregunta_tipus[]" style="width: auto; margin-bottom: 0;">
                                        <option value="text" <?= ($p['tipus'] ?? 'text') === 'text' ? 'selected' : '' ?>>Text
                                        </option>
                                        <option value="number" <?= ($p['tipus'] ?? '') === 'number' ? 'selected' : '' ?>>Número
                                        </option>
                                    </select>
                                    <button type="button" class="btn btn-outline"
                                        style="width: auto; padding: 8px 11px; color: #dc2626;"
                                        onclick="this.parentElement.remove()">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <button type="submit" name="actualitzar_oferta">Guardar canvis de l'oferta</button>
                </form>
            </div>
            <?php if ($es_edicio): ?>
            <div style="margin-top: 32px; padding: 18px; border: 1px solid #fecaca; background: #fef2f2; border-radius: 12px;">
                <h3 style="color: #991b1b; margin: 0 0 6px; font-size: 1rem;">Eliminar oferta</h3>
                <p style="font-size: 0.88rem; color: #7f1d1d; margin-bottom: 14px;">
                    Si elimines aquesta oferta s'esborraran permanentment les seves dades i totes les candidatures rebudes. Aquesta acció no es pot desfer.
                </p>
                <form method="POST" onsubmit="return confirm('Estàs segur que vols ELIMINAR permanentment aquesta oferta i les seves candidatures?');">
                    <button type="submit" name="eliminar_oferta" style="background: #dc2626; color: #ffffff; border: none; padding: 9px 16px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                        Eliminar oferta definitivament
                    </button>
                </form>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
        function afegirPregunta() {
            const contenidor = document.getElementById('llista-preguntes');
            const fila = document.createElement('div');
            fila.className = 'pregunta-row';
            fila.style.cssText = 'display: flex; gap: 8px; align-items: center;';
            fila.innerHTML = `
        <input type="text" name="pregunta_text[]" placeholder="Escriu la pregunta..." style="flex: 1; margin-bottom: 0;" required>
        <select name="pregunta_tipus[]" style="width: auto; margin-bottom: 0;">
            <option value="text">Text</option>
            <option value="number">Número</option>
        </select>
        <button type="button" class="btn btn-outline" style="width: auto; padding: 8px 11px; color: #dc2626;" onclick="this.parentElement.remove()">✕</button>
    `;
            contenidor.appendChild(fila);
        }

        function confirmarCanviEstat(form) {
            const select = form.querySelector('select[name="nou_estat"]');
            const nom = form.querySelector('input[name="candidat_nom"]').value;

            if (!select.value) {
                alert("Selecciona primer un estat per al candidat.");
                return false;
            }

            if (select.value === 'descartat') {
                return confirm("Estàs segur que vols DESCARTAR a " + nom + "?\n\nSe li enviarà una notificació de canvi d'estat i quedarà bloquejat en gris dins d'aquesta oferta.");
            }

            return true;
        }

        function aplicarFormat(comanda, valor = null) {
            const editor = document.getElementById('editor-descripcio');
            editor.focus();
            document.execCommand(comanda, false, valor);
        }

        // Sincronitzar el contingut de l'editor visual amb el camp ocult abans d'enviar
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function(e) {
                const editor = this.querySelector('#editor-descripcio');
                const hiddenInput = this.querySelector('#input-descripcio-ocult');
                if (editor && hiddenInput) {
                    const textPla = editor.innerText.trim();
                    if (textPla === '') {
                        e.preventDefault();
                        alert("Si us plau, escriu la descripció de l'oferta.");
                        editor.focus();
                        return;
                    }
                    hiddenInput.value = editor.innerHTML;
                }
            });
        });
    </script>

</body>

</html>