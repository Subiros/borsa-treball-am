<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'empresa') {
    header("Location: /auth");
    exit;
}

$empresa_id = (int) $_SESSION['usuari_id'];
$oferta_id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;
$missatge = '';
$error = '';

$stmt = $pdo->prepare("SELECT * FROM ofertes WHERE id = ? AND empresa_id = ?");
$stmt->execute([$oferta_id, $empresa_id]);
$oferta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$oferta) {
    header("Location: /empresa");
    exit;
}

function obtenirFasesOferta($proces_nom_raw): array
{
    if (empty($proces_nom_raw)) return [];
    $dec = json_decode($proces_nom_raw, true);
    if (is_array($dec)) return $dec;
    return [trim($proces_nom_raw)];
}

$fases_oferta = obtenirFasesOferta($oferta['proces_nom']);
$fase_actual_nom = !empty($fases_oferta) ? end($fases_oferta) : '';

// 1. VALORAR CANDIDAT EN LA FASE ACTUAL (Segueix en procés / Descartat)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['canviar_estat_candidat'])) {
    $candidatura_id = (int) $_POST['candidatura_id'];
    $candidat_id = (int) $_POST['candidat_id'];
    $nou_estat = $_POST['nou_estat'] ?? '';

    $stmtCheck = $pdo->prepare("SELECT id, estat, fases_passades FROM candidatures WHERE id = ? AND oferta_id = ? AND candidat_id = ?");
    $stmtCheck->execute([$candidatura_id, $oferta_id, $candidat_id]);
    $cand_row = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($cand_row && $fase_actual_nom !== '' && $cand_row['estat'] !== 'descartat') {
        $passades = !empty($cand_row['fases_passades']) ? json_decode($cand_row['fases_passades'], true) : [];
        if (!is_array($passades)) $passades = [];

        if (!in_array($fase_actual_nom, $passades, true)) {
            $titol_notif = "Canvi d'estat de l'oferta: " . $oferta['titol'];

            if ($nou_estat === 'en_proces') {
                $passades[] = $fase_actual_nom;
                $passades_json = json_encode($passades, JSON_UNESCAPED_UNICODE);

                $pdo->prepare("UPDATE candidatures SET estat = 'en_proces', fases_passades = ? WHERE id = ?")
                    ->execute([$passades_json, $candidatura_id]);

                $cos_notif = "L'empresa " . $_SESSION['nom'] . " ha actualitzat el teu estat a l'oferta \"" . $oferta['titol'] . "\".\n\nNou estat: Has superat la fase \"" . $fase_actual_nom . "\" i segueixes en procés.";
                $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)")
                    ->execute([$candidat_id, $titol_notif, $cos_notif, "oferta.php?id=" . $oferta_id]);

                $missatge = "Candidat aprovat a la fase \"" . $fase_actual_nom . "\" i notificat.";
            } elseif ($nou_estat === 'descartat') {
                $pdo->prepare("UPDATE candidatures SET estat = 'descartat' WHERE id = ?")
                    ->execute([$candidatura_id]);

                $cos_notif = "L'empresa " . $_SESSION['nom'] . " ha actualitzat el teu estat a l'oferta \"" . $oferta['titol'] . "\".\n\nNou estat: Descartat a la fase \"" . $fase_actual_nom . "\".";
                $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)")
                    ->execute([$candidat_id, $titol_notif, $cos_notif, "oferta.php?id=" . $oferta_id]);

                $missatge = "El candidat ha estat marcat com a descartat i notificat.";
            }
        }
    }
}

// 2. AFEGIR UNA NOVA FASE (només si tots els candidats actius ja estan valorats a la fase actual)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['afegir_fase'])) {
    $nova_fase = trim($_POST['nova_fase']);
    if ($nova_fase !== '') {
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

            $pdo->prepare("UPDATE ofertes SET proces_actiu = 1, proces_nom = ? WHERE id = ? AND empresa_id = ?")
                ->execute([$nou_json, $oferta_id, $empresa_id]);

            $oferta['proces_actiu'] = 1;
            $oferta['proces_nom'] = $nou_json;
            $fases_oferta = $fases_llista;
            $fase_actual_nom = $nova_fase;
            $missatge = "Nova fase afegida al procés: \"" . $nova_fase . "\".";
        }
    }
}

// 3. CARREGAR I ORDENAR TOTS ELS CANDIDATS (Pendents -> Valorats -> Descartats en gris)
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

$pendents_de_valorar = 0;
foreach ($raw_candidats as &$c) {
    $passades = !empty($c['fases_passades']) ? json_decode($c['fases_passades'], true) : [];
    if (!is_array($passades)) $passades = [];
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

// 4. PAGINACIÓ MINIMALISTA DE 50
$per_pagina = 50;
$total_candidats = count($raw_candidats);
$total_pagines = max(1, (int) ceil($total_candidats / $per_pagina));
$pagina_actual = max(1, min($total_pagines, (int) ($_GET['page'] ?? 1)));
$offset = ($pagina_actual - 1) * $per_pagina;
$candidats_pagina = array_slice($raw_candidats, $offset, $per_pagina);

$pot_afegir_fase = ($fase_actual_nom === '' || $pendents_de_valorar === 0);
$avui = date('Y-m-d');
$tancada = (($oferta['estat'] ?? 'oberta') === 'tancada') || (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidats · <?= htmlspecialchars($oferta['titol']) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .paginacio {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            margin-top: 24px;
            font-size: 0.88rem;
        }
        .paginacio a {
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid var(--border);
            text-decoration: none;
            color: inherit;
            background: #fff;
        }
        .paginacio a.active {
            background: var(--brand, #10213b);
            color: #fff;
            border-color: var(--brand, #10213b);
            font-weight: 700;
        }
        .paginacio a.disabled {
            opacity: 0.4;
            pointer-events: none;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">
    <div style="margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <a href="/empresa" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.88rem;">← Tornar a les meves ofertes</a>
        <a href="/oferta.php?id=<?= $oferta_id ?>" target="_blank" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.88rem;">Veure oferta pública ↗</a>
    </div>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- RESUM DE L'OFERTA (NOMÉS LECTURA) -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px;">
            <div>
                <h1 style="margin: 0 0 4px; font-size: 1.5rem;"><?= htmlspecialchars($oferta['titol']) ?></h1>
                <p class="subtitle" style="margin: 0;">
                    <?= htmlspecialchars($oferta['ubicacio']) ?>
                    <?php if (!empty($oferta['sou'])): ?> · <?= htmlspecialchars($oferta['sou']) ?><?php endif; ?>
                    <?php if (!empty($oferta['horari'])): ?> · <?= htmlspecialchars($oferta['horari']) ?><?php endif; ?>
                </p>
            </div>
            <?php if ($tancada): ?>
                <span class="badge badge-closed">Selecció tancada</span>
            <?php else: ?>
                <span class="badge badge-open">Activa</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- BLOC 1: AFEGIR FASES AL PROCÉS DE SELECCIÓ -->
    <div class="card" style="border-top: 3px solid var(--brand);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 8px;">
            <h2 style="margin-bottom: 0;">Procés de selecció</h2>
            <?php if (!empty($fases_oferta)): ?>
                <span class="badge" style="background: #dcfce7; color: #166534;">
                    <?= count($fases_oferta) ?> <?= count($fases_oferta) === 1 ? 'fase' : 'fases' ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if (empty($fases_oferta)): ?>
            <p class="subtitle">Afegeix la primera fase del procés per poder valorar si cada candidat segueix endavant o queda descartat.</p>
        <?php else: ?>
            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0 16px 0;">
                <?php foreach ($fases_oferta as $idx => $f_nom): ?>
                    <?php $es_ultima = ($idx === count($fases_oferta) - 1); ?>
                    <span style="padding: 5px 12px; border-radius: 6px; font-size: 0.86rem; font-weight: 600; background: <?= $es_ultima ? '#dbeafe' : '#f3f4f6' ?>; color: <?= $es_ultima ? '#1e40af' : '#4b5563' ?>; border: 1px solid <?= $es_ultima ? '#93c5fd' : 'var(--border)' ?>;">
                        <?= ($idx + 1) ?>. <?= htmlspecialchars($f_nom) ?> <?= $es_ultima ? '(Fase actual)' : '' ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($pot_afegir_fase): ?>
            <form method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <input type="text" name="nova_fase" placeholder="Nom de la nova fase (ex: Revisió CV, Entrevista, Prova tècnica...)" style="flex: 1; min-width: 220px; margin-bottom: 0;" required>
                <button type="submit" name="afegir_fase" style="width: auto; margin: 0;">+ Afegir fase</button>
            </form>
        <?php else: ?>
            <div style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 10px 14px; border-radius: 6px; font-size: 0.88rem;">
                Valora els <strong><?= $pendents_de_valorar ?></strong>
                <?= $pendents_de_valorar === 1 ? 'candidat pendent' : 'candidats pendents' ?> de la fase actual
                (<strong><?= htmlspecialchars($fase_actual_nom) ?></strong>) per poder afegir una nova fase.
            </div>
        <?php endif; ?>
    </div>

    <!-- BLOC 2: CANDIDATS INSCRITS -->
    <div class="card">
        <h2>Candidats inscrits (<?= $total_candidats ?>)</h2>

        <?php if (empty($candidats_pagina)): ?>
            <p class="subtitle" style="margin-bottom: 0;">Encara no hi ha candidats inscrits en aquesta oferta.</p>
        <?php else: ?>
            <div>
                <?php foreach ($candidats_pagina as $c): ?>
                    <?php
                    $respostes_cand = !empty($c['respostes']) ? json_decode($c['respostes'], true) : [];
                    if (!is_array($respostes_cand)) $respostes_cand = [];

                    $respostes_text = [];
                    $documents_adjunts = [];
                    foreach ($respostes_cand as $resp_item) {
                        $valor_resp = trim($resp_item['resposta'] ?? '');
                        $es_document = (($resp_item['tipus'] ?? '') === 'file')
                                    || (str_contains($valor_resp, '/uploads/') && str_ends_with(strtolower($valor_resp), '.pdf'));
                        if ($es_document && $valor_resp !== '') {
                            $documents_adjunts[] = [
                                'pregunta' => $resp_item['pregunta'],
                                'ruta' => $valor_resp
                            ];
                        } else {
                            $respostes_text[] = $resp_item;
                        }
                    }

                    $passades_cand = $c['_passades'];
                    $es_descartat = $c['_es_descartat'];
                    $ja_valorat_actual = $c['_ja_valorat'];
                    ?>
                    <div style="padding: 16px; margin: 0 -16px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; <?= $es_descartat ? 'background: #f3f4f6; opacity: 0.62; color: #6b7280;' : '' ?>">
                        <div style="flex: 1; min-width: 240px;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                                <?php if ($es_descartat): ?>
                                    <span style="font-weight: 700; font-size: 1.05rem; color: #6b7280;">
                                        <?= htmlspecialchars($c['nom']) ?>
                                    </span>
                                    <span class="badge" style="background: #e5e7eb; color: #4b5563;">Descartat</span>
                                <?php else: ?>
                                    <a href="/veure_perfil.php?id=<?= (int)$c['candidat_id'] ?>" target="_blank" style="font-weight: 700; font-size: 1.05rem; color: var(--brand); text-decoration: none;">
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
                                        <span style="display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 0.8rem; font-weight: 600; <?= ($superada && !$es_descartat) ? 'background: #dcfce7; color: #166534; border: 1px solid #86efac;' : 'background: #e5e7eb; color: #6b7280; border: 1px solid var(--border);' ?>">
                                            <?= $superada ? '✓' : '○' ?> <?= htmlspecialchars($f_nom) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Respostes a les preguntes de text/número -->
                            <?php if (!empty($respostes_text)): ?>
                                <div style="background: var(--bg); padding: 10px 14px; border-radius: 6px; margin-bottom: 10px; font-size: 0.9rem;">
                                    <?php foreach ($respostes_text as $resp_item): ?>
                                        <div style="margin-bottom: 6px;">
                                            <strong style="color: <?= $es_descartat ? '#6b7280' : 'var(--text)' ?>;"><?= htmlspecialchars($resp_item['pregunta']) ?>:</strong>
                                            <span style="color: var(--muted);"><?= htmlspecialchars($resp_item['resposta']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Botons de perfil i documents adjunts -->
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <?php if ($es_descartat): ?>
                                    <span class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem; pointer-events: none; color: #9ca3af; border-color: #d1d5db;">Veure perfil</span>
                                    <?php foreach ($documents_adjunts as $doc): ?>
                                        <span class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem; pointer-events: none; color: #9ca3af; border-color: #d1d5db;"><?= htmlspecialchars($doc['pregunta']) ?> (PDF)</span>
                                    <?php endforeach; ?>
                                    <?php if (empty($documents_adjunts) && !empty($c['cv_ruta'])): ?>
                                        <span class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem; pointer-events: none; color: #9ca3af; border-color: #d1d5db;">CV (PDF)</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="/veure_perfil.php?id=<?= (int)$c['candidat_id'] ?>" target="_blank" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem;">Veure perfil</a>
                                    <?php foreach ($documents_adjunts as $doc): ?>
                                        <a href="<?= htmlspecialchars($doc['ruta']) ?>" target="_blank" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem;"><?= htmlspecialchars($doc['pregunta']) ?> (PDF)</a>
                                    <?php endforeach; ?>
                                    <?php if (empty($documents_adjunts) && !empty($c['cv_ruta'])): ?>
                                        <a href="<?= htmlspecialchars($c['cv_ruta']) ?>" target="_blank" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem;">Veure CV (PDF)</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Botons de valoració de la fase actual -->
                        <?php if (!$es_descartat && $fase_actual_nom !== '' && !$ja_valorat_actual): ?>
                            <form method="POST" style="display: flex; flex-direction: column; gap: 8px; min-width: 170px;">
                                <input type="hidden" name="candidatura_id" value="<?= (int)$c['candidatura_id'] ?>">
                                <input type="hidden" name="candidat_id" value="<?= (int)$c['candidat_id'] ?>">
                                <button type="submit" name="nou_estat" value="en_proces" style="margin: 0; padding: 8px 12px; font-size: 0.84rem; background: #166534;">
                                    Passar fase
                                </button>
                                <input type="hidden" name="canviar_estat_candidat" value="1">
                                <button type="submit" name="nou_estat" value="descartat" style="margin: 0; padding: 8px 12px; font-size: 0.84rem; background: #dc2626;" onclick="return confirm('Segur que vols descartar aquest candidat?');">
                                    Descartar
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Paginació minimalista de 50 -->
            <?php if ($total_pagines > 1): ?>
                <div class="paginacio">
                    <a href="?id=<?= $oferta_id ?>&page=<?= $pagina_actual - 1 ?>" class="<?= $pagina_actual <= 1 ? 'disabled' : '' ?>">← Anterior</a>
                    <?php for ($p = 1; $p <= $total_pagines; $p++): ?>
                        <a href="?id=<?= $oferta_id ?>&page=<?= $p ?>" class="<?= $p === $pagina_actual ? 'active' : '' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <a href="?id=<?= $oferta_id ?>&page=<?= $pagina_actual + 1 ?>" class="<?= $pagina_actual >= $total_pagines ? 'disabled' : '' ?>">Següent →</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

</body>
</html>