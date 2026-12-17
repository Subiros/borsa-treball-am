<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id'])) {
    header("Location: /auth?redirect=/zona_empresa/dashboard_inteligent.php");
    exit;
}

$es_admin = ($_SESSION['rol'] === 'admin');
if ($_SESSION['rol'] !== 'empresa' && !$es_admin) {
    header("Location: /ofertes");
    exit;
}

$empresa_id = ($es_admin && isset($_GET['empresa_id']))
    ? (int) $_GET['empresa_id']
    : (int) $_SESSION['usuari_id'];

$stmtEmp = $pdo->prepare("SELECT id, nom, feat_dashboard_inteligent, creat_el FROM usuaris WHERE id = ?");
$stmtEmp->execute([$empresa_id]);
$empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC);

if (!$empresa) {
    header("Location: " . ($es_admin ? '/admin' : '/empresa'));
    exit;
}

$te_acces = $es_admin || ((int)($empresa['feat_dashboard_inteligent'] ?? 0) === 1);
if (!$te_acces) {
    header("Location: /empresa");
    exit;
}

// =========================================================
// FILTRES TEMPORALS I OBJECTIUS MENSUALS (Cookie / GET)
// =========================================================
$periode = $_GET['periode'] ?? 'tot';
$periodes_valids = ['7d' => 'Últims 7 dies', '30d' => 'Últims 30 dies', '90d' => 'Últims 90 dies', 'any' => 'Aquest any', 'tot' => 'Tot l\'històric'];
if (!isset($periodes_valids[$periode])) {
    $periode = 'tot';
}

// Objectius mensuals configurables per l'empresa (persistits via cookie o POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_objectius'])) {
    $obj_ofertes = max(1, (int)($_POST['obj_ofertes'] ?? 5));
    $obj_candidats = max(1, (int)($_POST['obj_candidats'] ?? 30));
    setcookie("di_obj_{$empresa_id}", json_encode(['ofertes' => $obj_ofertes, 'candidats' => $obj_candidats]), time() + 86400 * 180, '/');
    header("Location: ?periode=" . urlencode($periode) . ($es_admin && isset($_GET['empresa_id']) ? "&empresa_id={$empresa_id}" : ""));
    exit;
}

$objectius = ['ofertes' => 5, 'candidats' => 30];
if (!empty($_COOKIE["di_obj_{$empresa_id}"])) {
    $dec = json_decode($_COOKIE["di_obj_{$empresa_id}"], true);
    if (is_array($dec)) {
        $objectius['ofertes'] = max(1, (int)($dec['ofertes'] ?? 5));
        $objectius['candidats'] = max(1, (int)($dec['candidats'] ?? 30));
    }
}

// Detectar columnes reals a `ofertes` i `candidatures` per evitar errors de nom
$colsOfertes = $pdo->query("SHOW COLUMNS FROM ofertes")->fetchAll(PDO::FETCH_COLUMN);
$te_col_estat = in_array('estat', $colsOfertes, true);
$te_col_updated = in_array('actualitzada_el', $colsOfertes, true);

$colsCands = $pdo->query("SHOW COLUMNS FROM candidatures")->fetchAll(PDO::FETCH_COLUMN);
$col_data_cand = null;
foreach (['creada_el', 'creat_el', 'data_candidatura', 'data_inscripcio', 'created_at', 'data'] as $candidata) {
    if (in_array($candidata, $colsCands, true)) {
        $col_data_cand = $candidata;
        break;
    }
}
$expr_primer_cand = $col_data_cand
    ? "(SELECT MIN(c.`{$col_data_cand}`) FROM candidatures c WHERE c.oferta_id = o.id)"
    : "NULL";

// Condició de filtre temporal per a consultes filtrables
$data_limit = null;
if ($periode === '7d') $data_limit = date('Y-m-d 00:00:00', strtotime('-7 days'));
elseif ($periode === '30d') $data_limit = date('Y-m-d 00:00:00', strtotime('-30 days'));
elseif ($periode === '90d') $data_limit = date('Y-m-d 00:00:00', strtotime('-90 days'));
elseif ($periode === 'any') $data_limit = date('Y-01-01 00:00:00');

$avui = date('Y-m-d');
$inici_mes_actual = date('Y-m-01 00:00:00');
$inici_mes_anterior = date('Y-m-01 00:00:00', strtotime('first day of last month'));
$fi_mes_anterior = date('Y-m-t 23:59:59', strtotime('last month'));
$inici_setmana = date('Y-m-d 00:00:00', strtotime('monday this week'));

// =========================================================
// 1 & 2. ESTADÍSTIQUES GENERALS I D'OFERTES
// =========================================================
$sqlOfertesAll = "
    SELECT o.*,
           (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_cands,
           {$expr_primer_cand} AS primer_cand_el
    FROM ofertes o
    WHERE o.empresa_id = ?
    ORDER BY o.creada_el DESC
";
$stmtOf = $pdo->prepare($sqlOfertesAll);
$stmtOf->execute([$empresa_id]);
$totes_ofertes = $stmtOf->fetchAll(PDO::FETCH_ASSOC);

// Aplicar filtre temporal a la llista de treball si s'ha seleccionat un període
$ofertes_filtrades = array_filter($totes_ofertes, function ($o) use ($data_limit) {
    if (!$data_limit) return true;
    return ($o['creada_el'] >= $data_limit);
});

$total_ofertes_historic = count($totes_ofertes);
$ofertes_actives = 0;
$ofertes_tancades = 0;
$ofertes_caducades = 0;
$ofertes_esborrany = 0;
$ofertes_mes_actual = 0;
$ofertes_mes_anterior = 0;
$ofertes_modificades = 0;
$dies_publicacio_suma = 0;
$hores_primer_cand = [];

foreach ($totes_ofertes as $o) {
    $es_esborrany = ($te_col_estat && ($o['estat'] ?? '') === 'esborrany');
    $es_tancada_manual = ($te_col_estat && ($o['estat'] ?? '') === 'tancada');
    $es_caducada = (!empty($o['data_tancament']) && $o['data_tancament'] < $avui);

    if ($es_esborrany) {
        $ofertes_esborrany++;
    } elseif ($es_caducada) {
        $ofertes_caducades++;
    } elseif ($es_tancada_manual) {
        $ofertes_tancades++;
    } elseif ((int)$o['validada'] === 1) {
        $ofertes_actives++;
    } else {
        $ofertes_esborrany++; // Pendents de validar / no publicades encara
    }

    if ($o['creada_el'] >= $inici_mes_actual) $ofertes_mes_actual++;
    if ($o['creada_el'] >= $inici_mes_anterior && $o['creada_el'] <= $fi_mes_anterior) $ofertes_mes_anterior++;

    if ($te_col_updated && !empty($o['actualitzada_el']) && $o['actualitzada_el'] > $o['creada_el']) {
        $ofertes_modificades++;
    }

    // Dies publicada
    $data_fi_calc = (!empty($o['data_tancament']) && $o['data_tancament'] < $avui) ? strtotime($o['data_tancament']) : time();
    $dies_publicacio_suma += max(1, (int)round(($data_fi_calc - strtotime($o['creada_el'])) / 86400));

    // Temps fins al primer candidat (en hores)
    if (!empty($o['primer_cand_el'])) {
        $diff_h = max(0.1, (strtotime($o['primer_cand_el']) - strtotime($o['creada_el'])) / 3600);
        $hores_primer_cand[] = $diff_h;
    }
}

$mitjana_dies_publicada = $total_ofertes_historic > 0 ? round($dies_publicacio_suma / $total_ofertes_historic, 1) : 0;
$hores_mitjana_primer_cand = count($hores_primer_cand) > 0 ? round(array_sum($hores_primer_cand) / count($hores_primer_cand), 1) : null;

// Mesos d'activitat per mitjana d'ofertes al mes
$mesos_actius = 1;
if (!empty($totes_ofertes)) {
    $primera_oferta = $totes_ofertes[array_key_last($totes_ofertes)];
    $primera_oferta_ts = strtotime($primera_oferta['creada_el']);
    $mesos_actius = max(1, (int)ceil((time() - $primera_oferta_ts) / (86400 * 30)));
}
$mitjana_ofertes_mes = round($total_ofertes_historic / $mesos_actius, 1);

// =========================================================
// 3 & 4. ESTADÍSTIQUES DE CANDIDATS, RENDIMENT I CONVERSIÓ
// =========================================================
$select_data_cand = $col_data_cand ? "c.`{$col_data_cand}` AS creada_el" : "NOW() AS creada_el";
$order_data_cand  = $col_data_cand ? "c.`{$col_data_cand}` DESC" : "c.id DESC";

$sqlCands = "
    SELECT c.id, c.oferta_id, c.estat, {$select_data_cand}, o.titol AS oferta_titol, u.nom AS candidat_nom
    FROM candidatures c
    JOIN ofertes o ON c.oferta_id = o.id
    JOIN usuaris u ON c.candidat_id = u.id
    WHERE o.empresa_id = ?
    ORDER BY {$order_data_cand}
";
$stmtC = $pdo->prepare($sqlCands);
$stmtC->execute([$empresa_id]);
$totes_candidatures = $stmtC->fetchAll(PDO::FETCH_ASSOC);

$candidatures_filtrades = array_filter($totes_candidatures, function ($c) use ($data_limit) {
    if (!$data_limit) return true;
    return ($c['creada_el'] >= $data_limit);
});

$total_candidats_historic = count($totes_candidatures);
$cands_acceptats = 0;
$cands_rebutjats = 0;
$cands_pendents = 0;
$cands_mes_actual = 0;
$cands_mes_anterior = 0;
$cands_setmana_actual = 0;

foreach ($totes_candidatures as $c) {
    $est = strtolower(trim((string)($c['estat'] ?? 'pendent')));
    if (in_array($est, ['acceptada', 'acceptat', 'seleccionat'], true)) {
        $cands_acceptats++;
    } elseif (in_array($est, ['rebutjada', 'rebutjat', 'descartat'], true)) {
        $cands_rebutjats++;
    } else {
        $cands_pendents++;
    }

    if ($c['creada_el'] >= $inici_mes_actual) $cands_mes_actual++;
    if ($c['creada_el'] >= $inici_mes_anterior && $c['creada_el'] <= $fi_mes_anterior) $cands_mes_anterior++;
    if ($c['creada_el'] >= $inici_setmana) $cands_setmana_actual++;
}

// Mitjana de candidats rebuts al dia
$dies_activitat_totals = 1;
if (!empty($totes_ofertes)) {
    $primera_oferta = $totes_ofertes[array_key_last($totes_ofertes)];
    $dies_activitat_totals = max(1, (int)ceil((time() - strtotime($primera_oferta['creada_el'])) / 86400));
}
$mitjana_cands_dia = round($total_candidats_historic / $dies_activitat_totals, 2);
$mitjana_cands_per_oferta = $total_ofertes_historic > 0 ? round($total_candidats_historic / $total_ofertes_historic, 1) : 0;

// Ofertes amb candidats vs sense candidats + Oferta amb més i menys candidats
$ofertes_amb_cands = 0;
$ofertes_sense_cands = 0;
$oferta_mes_cands = null;
$oferta_menys_cands = null;

foreach ($totes_ofertes as $o) {
    $n = (int)$o['total_cands'];
    if ($n > 0) $ofertes_amb_cands++;
    else $ofertes_sense_cands++;

    if ($oferta_mes_cands === null || $n > (int)$oferta_mes_cands['total_cands']) {
        $oferta_mes_cands = $o;
    }
    if ($oferta_menys_cands === null || $n < (int)$oferta_menys_cands['total_cands']) {
        $oferta_menys_cands = $o;
    }
}

$pct_ofertes_amb_cands = $total_ofertes_historic > 0 ? round(($ofertes_amb_cands / $total_ofertes_historic) * 100, 1) : 0;
$pct_ofertes_sense_cands = $total_ofertes_historic > 0 ? round(($ofertes_sense_cands / $total_ofertes_historic) * 100, 1) : 0;
$pct_cands_acceptats = $total_candidats_historic > 0 ? round(($cands_acceptats / $total_candidats_historic) * 100, 1) : 0;
$pct_cands_rebutjats = $total_candidats_historic > 0 ? round(($cands_rebutjats / $total_candidats_historic) * 100, 1) : 0;
$taxa_conversio = $pct_cands_acceptats;
$mitjana_cands_per_dia_pub = $dies_publicacio_suma > 0 ? round($total_candidats_historic / $dies_publicacio_suma, 2) : 0;

// =========================================================
// 5. ACTIVITAT DE L'EMPRESA I COMPARATIVES
// =========================================================
$ultima_oferta = $totes_ofertes[0] ?? null;
$ultim_candidat = $totes_candidatures[0] ?? null;
$dies_des_ultima_pub = $ultima_oferta ? max(0, (int)floor((time() - strtotime($ultima_oferta['creada_el'])) / 86400)) : null;

$activitat_mes_actual = $ofertes_mes_actual + $cands_mes_actual;
$activitat_mes_anterior = $ofertes_mes_anterior + $cands_mes_anterior;

function calcularVariacio(int|float $actual, int|float $anterior): array
{
    if ($anterior == 0) {
        return ['pct' => $actual > 0 ? 100 : 0, 'signe' => $actual > 0 ? '+' : ''];
    }
    $diff = round((($actual - $anterior) / $anterior) * 100, 1);
    return ['pct' => $diff, 'signe' => $diff > 0 ? '+' : ''];
}

$var_ofertes = calcularVariacio($ofertes_mes_actual, $ofertes_mes_anterior);
$var_cands = calcularVariacio($cands_mes_actual, $cands_mes_anterior);
$var_activitat = calcularVariacio($activitat_mes_actual, $activitat_mes_anterior);

// =========================================================
// 6. PREPARACIÓ DE DADES PER A LES 6 GRÀFIQUES (Chart.js)
// =========================================================
// A) Evolució diària de candidatures (últims 14 dies)
$labels_dies = [];
$serie_cands_dia = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $labels_dies[] = date('d/m', strtotime($d));
    $serie_cands_dia[$d] = 0;
}
foreach ($totes_candidatures as $c) {
    $d = substr($c['creada_el'], 0, 10);
    if (isset($serie_cands_dia[$d])) $serie_cands_dia[$d]++;
}

// B) Evolució mensual (últims 6 mesos): ofertes, candidatures i activitat global
$mesos_noms = ['01' => 'Gen', '02' => 'Feb', '03' => 'Mar', '04' => 'Abr', '05' => 'Mai', '06' => 'Jun', '07' => 'Jul', '08' => 'Ago', '09' => 'Set', '10' => 'Oct', '11' => 'Nov', '12' => 'Des'];
$labels_mesos = [];
$serie_ofertes_mes = [];
$serie_cands_mes = [];
$serie_activitat_mes = [];

for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $m_num = substr($ym, 5, 2);
    $labels_mesos[] = $mesos_noms[$m_num] . ' ' . substr($ym, 2, 2);
    $serie_ofertes_mes[$ym] = 0;
    $serie_cands_mes[$ym] = 0;
    $serie_activitat_mes[$ym] = 0;
}
foreach ($totes_ofertes as $o) {
    $ym = substr($o['creada_el'], 0, 7);
    if (isset($serie_ofertes_mes[$ym])) {
        $serie_ofertes_mes[$ym]++;
        $serie_activitat_mes[$ym]++;
    }
}
foreach ($totes_candidatures as $c) {
    $ym = substr($c['creada_el'], 0, 7);
    if (isset($serie_cands_mes[$ym])) {
        $serie_cands_mes[$ym]++;
        $serie_activitat_mes[$ym]++;
    }
}

// =========================================================
// 7. RÀNQUINGS, NOTIFICACIONS INTEL·LIGENTS I CALENDARI
// =========================================================
// Rànquing 1: Ofertes amb més candidats
$ranking_volum = $totes_ofertes;
usort($ranking_volum, fn($a, $b) => (int)$b['total_cands'] <=> (int)$a['total_cands']);
$ranking_volum = array_slice($ranking_volum, 0, 5);

// Rànquing 2: Millor rendiment (candidats per dia publicada + bonus si té sou)
$ranking_rendiment = $totes_ofertes;
foreach ($ranking_rendiment as &$ro) {
    $dies_o = max(1, (int)round((time() - strtotime($ro['creada_el'])) / 86400));
    $ratio_diari = (int)$ro['total_cands'] / $dies_o;
    $bonus_sou = !empty($ro['sou']) ? 1.15 : 1.0;
    $ro['score_rendiment'] = round($ratio_diari * 10 * $bonus_sou, 1);
}
unset($ro);
usort($ranking_rendiment, fn($a, $b) => $b['score_rendiment'] <=> $a['score_rendiment']);
$ranking_rendiment = array_slice($ranking_rendiment, 0, 5);

// Notificacions sobre canvis importants en les estadístiques
$notificacions_ia = [];
if ($cands_pendents > 0) {
    $notificacions_ia[] = [
        'tipus' => 'warning',
        'titol' => "{$cands_pendents} candidatures pendents de revisió",
        'text'  => "Tens candidats esperant resposta. Revisar-los ràpidament augmenta la taxa d'acceptació."
    ];
}
if ($var_cands['pct'] >= 20 && $cands_mes_actual > 0) {
    $notificacions_ia[] = [
        'tipus' => 'success',
        'titol' => "Creixement del +{$var_cands['pct']}% en candidatures",
        'text'  => "Aquest mes has rebut {$cands_mes_actual} candidats respecte als {$cands_mes_anterior} del mes passat."
    ];
}
if ($ofertes_sense_cands > 0) {
    $notificacions_ia[] = [
        'tipus' => 'info',
        'titol' => "{$ofertes_sense_cands} " . ($ofertes_sense_cands === 1 ? 'oferta sense candidats' : 'ofertes sense candidats'),
        'text'  => "Revisa el títol o afegeix el rang salarial per millorar-ne la visibilitat."
    ];
}
if ($dies_des_ultima_pub !== null && $dies_des_ultima_pub >= 21) {
    $notificacions_ia[] = [
        'tipus' => 'warning',
        'titol' => "Fa {$dies_des_ultima_pub} dies que no publiques cap oferta",
        'text'  => "Publicar noves vacants manté el perfil d'empresa actiu a les cerques."
    ];
}
if (empty($notificacions_ia)) {
    $notificacions_ia[] = [
        'tipus' => 'success',
        'titol' => "Rendiment estable i òptim",
        'text'  => "Totes les mètriques d'activitat i resposta es mantenen dins dels paràmetres ideals."
    ];
}

// Calendari del mes actual amb dates de publicació
$dies_mes_actual = (int)date('t');
$primer_dia_setmana = (int)date('N', strtotime(date('Y-m-01'))); // 1 (Dl) a 7 (Dg)
$publicacions_per_dia = [];
foreach ($totes_ofertes as $o) {
    if (substr($o['creada_el'], 0, 7) === date('Y-m')) {
        $dia_num = (int)substr($o['creada_el'], 8, 2);
        $publicacions_per_dia[$dia_num][] = $o['titol'];
    }
}

// =========================================================
// EXPORTACIÓ A EXCEL (CSV amb BOM UTF-8 per a Excel)
// =========================================================
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dashboard_inteligent_' . preg_replace('/[^a-z0-9]/i', '_', $empresa['nom']) . '_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8

    fputcsv($out, ['INFORME DASHBOARD INTEL·LIGENT - ' . strtoupper($empresa['nom']), 'Data: ' . date('d/m/Y H:i')], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['INDICADOR', 'VALOR'], ';');
    fputcsv($out, ['Ofertes publicades (total històric)', $total_ofertes_historic], ';');
    fputcsv($out, ['Ofertes actives actualment', $ofertes_actives], ';');
    fputcsv($out, ['Ofertes tancades', $ofertes_tancades], ';');
    fputcsv($out, ['Ofertes caducades', $ofertes_caducades], ';');
    fputcsv($out, ['Ofertes en esborrany / pendents', $ofertes_esborrany], ';');
    fputcsv($out, ['Ofertes publicades aquest mes', $ofertes_mes_actual], ';');
    fputcsv($out, ['Mitjana d\'ofertes al mes', $mitjana_ofertes_mes], ';');
    fputcsv($out, ['Mitjana de dies publicada', $mitjana_dies_publicada], ';');
    fputcsv($out, ['Candidats totals (històric)', $total_candidats_historic], ';');
    fputcsv($out, ['Candidats aquest mes', $cands_mes_actual], ';');
    fputcsv($out, ['Candidats aquesta setmana', $cands_setmana_actual], ';');
    fputcsv($out, ['Mitjana candidats al dia', $mitjana_cands_dia], ';');
    fputcsv($out, ['Candidats acceptats', $cands_acceptats . " ({$pct_cands_acceptats}%)"], ';');
    fputcsv($out, ['Candidats rebutjats', $cands_rebutjats . " ({$pct_cands_rebutjats}%)"], ';');
    fputcsv($out, ['Candidats pendents', $cands_pendents], ';');
    fputcsv($out, ['Mitjana candidats per oferta', $mitjana_cands_per_oferta], ';');
    fputcsv($out, ['Percentatge ofertes amb candidats', $pct_ofertes_amb_cands . '%'], ';');
    fputcsv($out, ['Taxa de conversió', $taxa_conversio . '%'], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['DETALL D\'OFERTES', 'UBICACIÓ', 'SOU', 'DATA PUBLICACIÓ', 'CANDIDATS'], ';');
    foreach ($totes_ofertes as $o) {
        fputcsv($out, [
            $o['titol'],
            $o['ubicacio'],
            $o['sou'] ?: 'No indicat',
            date('d/m/Y', strtotime($o['creada_el'])),
            $o['total_cands']
        ], ';');
    }
    fclose($out);
    exit;
}

$pct_obj_ofertes = min(100, round(($ofertes_mes_actual / $objectius['ofertes']) * 100));
$pct_obj_cands = min(100, round(($cands_mes_actual / $objectius['candidats']) * 100));

function diIcon(string $name): string
{
    $paths = [
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-5 5"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5h6a1.5 1.5 0 0 0-3-1.5 1.5 1.5 0 0 0-3 1.5ZM8 10h8M8 14h8M8 18h5"/>',
        'pin' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'scale' => '<path d="M12 3v18M5 6h14M5 6l-3 6h6L5 6Zm14 0-3 6h6l-3-6ZM7 21h10"/>',
        'rocket' => '<path d="M5 14c-2 1-3 3-3 5 2 0 4-1 5-3M9 15l-1-5a16 16 0 0 1 11-8c0 5-2 9-8 12l-2 1Z"/><path d="M14 7h.01M5 19l-2 2"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'trophy' => '<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4ZM7 6H4v2a4 4 0 0 0 4 4M17 6h3v2a4 4 0 0 1-4 4"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'hourglass' => '<path d="M5 3h14M5 21h14M7 3c0 5 5 5 5 9s-5 4-5 9M17 3c0 5-5 5-5 9s5 4 5 9"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'x' => '<path d="m18 6-12 12M6 6l12 12"/>',
        'pie' => '<path d="M12 3v9h9A9 9 0 1 1 12 3Z"/><path d="M16 3.5A9 9 0 0 1 20.5 8H16V3.5Z"/>',
    ];
    $path = $paths[$name] ?? $paths['chart'];
    return '<svg class="di-icon" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panell de control · <?= htmlspecialchars($empresa['nom']) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        :root {
            --kb-bg: #f5f7fa;
            --kb-col-bg: #ffffff;
            --kb-border: #e7ebf0;
            --kb-navy: #182b45;
            --kb-blue: #315f91;
        }

        .di-wrapper {
            max-width: 1420px;
            margin: 0 auto;
            padding: 24px 20px 60px;
        }

        /* Capçalera superior del Dashboard */
        .di-topbar {
            background: #182b45;
            color: #ffffff;
            border-radius: 12px;
            padding: 25px 28px;
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            box-shadow: 0 4px 14px rgba(24, 43, 69, 0.08);
        }

        .di-topbar h1 {
            color: #ffffff;
            margin: 6px 0 4px;
            font-size: 1.65rem;
        }

        .di-topbar p {
            color: rgba(255, 255, 255, 0.8);
            margin: 0;
            font-size: 0.92rem;
        }

        .di-kicker {
            display: inline-block;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.28);
            color: #fde047;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 0;
            border-radius: 0;
            text-transform: uppercase;
            letter-spacing: 0.09em;
        }

        .di-icon {
            display: inline-block;
            vertical-align: -3px;
            flex: 0 0 auto;
        }

        .kanban-col-header>span:first-child {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .di-btn-export:focus-visible,
        .di-controls select:focus-visible,
        a:focus-visible,
        button:focus-visible {
            outline: 2px solid #93c5fd;
            outline-offset: 2px;
        }

        .kb-card,
        .metric-row,
        .rank-item,
        .notif-card {
            transition: border-color .15s ease, box-shadow .15s ease;
        }

        .kb-card:hover,
        .metric-row:hover,
        .rank-item:hover {
            border-color: #cbd5e1;
        }

        .di-controls {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .di-controls select,
        .di-btn-export {
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 0.86rem;
            font-weight: 600;
            border: 1px solid rgba(255, 255, 255, 0.25);
            background: rgba(255, 255, 255, 0.12);
            color: #ffffff;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 0;
            width: auto;
        }

        .di-controls select option {
            color: #10213b;
            background: #ffffff;
        }

        .di-btn-export:hover {
            background: rgba(255, 255, 255, 0.22);
        }

        /* Títols de secció */
        .di-section {
            margin-bottom: 30px;
        }

        .di-section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            gap: 10px;
        }

        .di-section-head h2 {
            font-size: 1.15rem;
            color: var(--kb-navy);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sec-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 6px;
            background: var(--kb-navy);
            color: #fff;
            font-size: 0.78rem;
            font-weight: 700;
        }

        /* Tauler Kanban responsiu */
        .kanban-board {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 16px;
            align-items: start;
        }

        .kanban-col {
            background: var(--kb-col-bg);
            border: 1px solid var(--kb-border);
            border-radius: 11px;
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .kanban-col-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--kb-border);
            font-weight: 700;
            font-size: 0.92rem;
            color: var(--kb-navy);
        }

        .kanban-count {
            background: #e2e8f0;
            color: #334155;
            font-size: 0.76rem;
            padding: 2px 8px;
            border-radius: 999px;
            font-weight: 700;
        }

        /* Targetes KPI dins Kanban */
        .kpi-mini-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }

        .kb-card {
            background: #ffffff;
            border: 1px solid var(--kb-border);
            border-radius: 9px;
            padding: 14px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        }

        .kb-card-label {
            font-size: 0.78rem;
            color: #64748b;
            margin-bottom: 4px;
            line-height: 1.3;
        }

        .kb-card-val {
            font-size: 1.45rem;
            font-weight: 800;
            color: var(--kb-navy);
            line-height: 1.15;
        }

        .kb-card-sub {
            font-size: 0.76rem;
            color: #64748b;
            margin-top: 4px;
        }

        /* Llistes de mètriques estil fila Kanban */
        .metric-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 9px 12px;
            background: #ffffff;
            border: 1px solid var(--kb-border);
            border-radius: 8px;
            font-size: 0.86rem;
            gap: 10px;
        }

        .metric-row strong {
            color: var(--kb-navy);
            font-weight: 700;
            text-align: right;
        }

        /* Contenidor de gràfiques */
        .chart-box {
            position: relative;
            height: 220px;
            width: 100%;
            background: #ffffff;
            border: 1px solid var(--kb-border);
            border-radius: 10px;
            padding: 10px;
        }

        /* Estats de candidatures Kanban */
        .status-pill-green {
            background: #dcfce7;
            color: #166534;
        }

        .status-pill-red {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-pill-amber {
            background: #fef3c7;
            color: #92400e;
        }

        /* Barres de progrés (Objectius i Percentatges) */
        .progress-track {
            width: 100%;
            height: 9px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 6px;
        }

        .progress-fill {
            height: 100%;
            background: #315f91;
            border-radius: 999px;
            transition: width 0.4s ease;
        }

        /* Avisos */
        .notif-card {
            padding: 11px 13px;
            border-radius: 9px;
            border-left: 4px solid #1d4ed8;
            background: #ffffff;
            border-top: 1px solid var(--kb-border);
            border-right: 1px solid var(--kb-border);
            border-bottom: 1px solid var(--kb-border);
            font-size: 0.84rem;
        }

        .notif-card.warning {
            border-left-color: #d97706;
        }

        .notif-card.success {
            border-left-color: #16a34a;
        }

        .notif-card strong {
            display: block;
            margin-bottom: 2px;
            color: var(--kb-navy);
        }

        /* Mini Calendari mensual */
        .mini-cal-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 4px;
            text-align: center;
            font-size: 0.76rem;
        }

        .cal-head {
            font-weight: 700;
            color: #64748b;
            padding: 4px 0;
        }

        .cal-day {
            background: #ffffff;
            border: 1px solid var(--kb-border);
            border-radius: 6px;
            padding: 6px 2px;
            color: #334155;
        }

        .cal-day.has-pub {
            background: #315f91;
            color: #ffffff;
            font-weight: 700;
            border-color: #10213b;
            cursor: help;
        }

        .cal-day.empty {
            background: transparent;
            border-color: transparent;
        }

        /* Rànquing */
        .rank-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: #ffffff;
            border: 1px solid var(--kb-border);
            border-radius: 8px;
            padding: 9px 12px;
            font-size: 0.85rem;
        }

        .rank-pos {
            width: 22px;
            height: 22px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #10213b;
            font-weight: 800;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .rank-item:first-child .rank-pos {
            background: #fde047;
            color: #713f12;
        }

        @media (max-width: 640px) {
            .di-wrapper {
                padding: 14px 12px 40px;
            }

            .di-topbar {
                padding: 18px;
            }

            .kanban-board {
                grid-template-columns: 1fr;
            }

            .kpi-mini-grid {
                grid-template-columns: 1fr 1fr;
            }

            .di-topbar h1 {
                font-size: 1.35rem;
            }

            .di-controls {
                width: 100%;
            }

            .di-controls form,
            .di-controls select,
            .di-btn-export {
                flex: 1;
            }
        }

        /* Estils d'impressió per a exportar a PDF netament */
        @media print {

            header,
            .di-controls,
            .no-print {
                display: none !important;
            }

            body {
                background: #fff !important;
            }

            .di-wrapper {
                max-width: 100%;
                padding: 0;
            }

            .di-topbar {
                background: #10213b !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .kanban-board {
                grid-template-columns: repeat(2, 1fr) !important;
            }

            .kanban-col,
            .kb-card {
                break-inside: avoid;
            }
        }

        /* Acabat corporatiu del tauler Kanban */
        .kanban-board {
            gap: 18px;
            align-items: stretch;
        }

        .kanban-col {
            position: relative;
            background: #f8fafc;
            border: 1px solid #dfe5ec;
            border-radius: 8px;
            padding: 15px;
            gap: 11px;
            box-shadow: none;
        }

        .kanban-col::before {
            content: "";
            position: absolute;
            top: -1px;
            left: 14px;
            right: 14px;
            height: 3px;
            border-radius: 0 0 2px 2px;
            background: #315f91;
        }

        .kanban-col-header {
            min-height: 34px;
            padding: 2px 0 11px;
            border-bottom: 1px solid #dfe5ec;
            color: #23364d;
            font-size: .88rem;
            letter-spacing: .01em;
        }

        .kanban-count {
            border: 1px solid #d9e1ea;
            background: #edf2f7;
            color: #34465c;
            border-radius: 5px;
            padding: 3px 8px;
            font-size: .72rem;
            font-weight: 650;
            white-space: nowrap;
        }

        .kb-card {
            background: #fff;
            border: 1px solid #e0e6ed;
            border-radius: 6px;
            padding: 13px 14px;
            box-shadow: none;
        }

        .kb-card:hover,
        .metric-row:hover,
        .rank-item:hover {
            border-color: #b8c6d6;
            box-shadow: 0 2px 7px rgba(31, 48, 69, .045);
        }

        .kb-card-label {
            color: #68778a;
            font-size: .74rem;
            font-weight: 550;
            letter-spacing: .015em;
        }

        .kb-card-val {
            color: #1d3552;
            font-size: 1.38rem;
            font-weight: 700;
            letter-spacing: -.025em;
        }

        .kb-card-sub {
            color: #718096;
            font-size: .74rem;
            line-height: 1.45;
        }

        .metric-row {
            background: #fff;
            border: 1px solid #e2e8ef;
            border-radius: 6px;
            padding: 10px 11px;
            color: #475569;
            font-size: .82rem;
        }

        .metric-row strong {
            color: #233b57;
        }

        .chart-box {
            background: #fff;
            border: 1px solid #e0e6ed;
            border-radius: 6px;
            box-shadow: none;
        }

        .status-pill-green {
            background: #edf6f0;
            color: #286344;
            border-color: #d7e9dd;
        }

        .status-pill-red {
            background: #fbefef;
            color: #994343;
            border-color: #efdada;
        }

        .status-pill-amber {
            background: #faf4e8;
            color: #896322;
            border-color: #eee2c8;
        }

        .progress-track {
            background: #e8edf2;
            border-radius: 3px;
        }

        .progress-fill {
            background: #416b96;
            border-radius: 3px;
        }

        .notif-card {
            border-radius: 6px;
            border-left-width: 3px;
            box-shadow: none;
        }

        @media (max-width: 700px) {
            .kanban-board {
                gap: 12px;
            }

            .kanban-col {
                padding: 13px;
            }

            .kpi-mini-grid {
                gap: 8px;
            }

            .kb-card {
                padding: 11px;
            }
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="di-wrapper">
        <!-- CAPÇALERA PRINCIPAL AMB FILTRE TEMPORAL I EXPORTACIÓ -->
        <div class="di-topbar">
            <div>
                <span class="di-kicker">ANÀLISI D’ACTIVITAT</span>
                <h1>Panell de control · <?= htmlspecialchars($empresa['nom']) ?></h1>
                <p>Resum de publicacions, candidatures i activitat de l’empresa.</p>
            </div>

            <div class="di-controls no-print">
                <form method="GET" style="margin: 0;">
                    <?php if ($es_admin && isset($_GET['empresa_id'])): ?>
                        <input type="hidden" name="empresa_id" value="<?= (int)$empresa_id ?>">
                    <?php endif; ?>
                    <select name="periode" onchange="this.form.submit()" aria-label="Filtre temporal">
                        <?php foreach ($periodes_valids as $clau => $etiqueta): ?>
                            <option value="<?= $clau ?>" <?= $periode === $clau ? 'selected' : '' ?>><?= $etiqueta ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <a href="?export=excel&periode=<?= urlencode($periode) ?><?= ($es_admin && isset($_GET['empresa_id'])) ? '&empresa_id=' . (int)$empresa_id : '' ?>" class="di-btn-export">
                    <?= diIcon('chart') ?> Excel (CSV)
                </a>
                <button type="button" onclick="window.print()" class="di-btn-export">
                    <?= diIcon('file') ?> Exportar PDF
                </button>
            </div>
        </div>

        <!-- =========================================================
         SECCIÓ 1: RESUM GENERAL AMB TARGETES KPI (ESTIL KANBAN)
         ========================================================= -->
        <section class="di-section">
            <div class="di-section-head">
                <h2><span class="sec-num">1</span> Resum General · Estat d'Ofertes i Candidats</h2>
            </div>

            <div class="kanban-board">
                <!-- Columna Kanban 1: Estat de les ofertes -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('clipboard') ?> Estat de les Ofertes</span>
                        <span class="kanban-count"><?= $total_ofertes_historic ?> total</span>
                    </div>
                    <div class="kpi-mini-grid">
                        <div class="kb-card">
                            <div class="kb-card-label">Publicades (Històric)</div>
                            <div class="kb-card-val"><?= $total_ofertes_historic ?></div>
                        </div>
                        <div class="kb-card">
                            <div class="kb-card-label">Actives actualment</div>
                            <div class="kb-card-val" style="color: #166534;"><?= $ofertes_actives ?></div>
                        </div>
                        <div class="kb-card">
                            <div class="kb-card-label">Tancades</div>
                            <div class="kb-card-val"><?= $ofertes_tancades ?></div>
                        </div>
                        <div class="kb-card">
                            <div class="kb-card-label">Caducades</div>
                            <div class="kb-card-val" style="color: #b91c1c;"><?= $ofertes_caducades ?></div>
                        </div>
                    </div>
                    <div class="metric-row">
                        <span>Ofertes en esborrany / pendents</span>
                        <strong><?= $ofertes_esborrany ?></strong>
                    </div>
                </div>

                <!-- Columna Kanban 2: Volum i ritme de candidats -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('users') ?> Captació de Candidats</span>
                        <span class="kanban-count"><?= $total_candidats_historic ?> total</span>
                    </div>
                    <div class="kpi-mini-grid">
                        <div class="kb-card">
                            <div class="kb-card-label">Candidats totals</div>
                            <div class="kb-card-val"><?= $total_candidats_historic ?></div>
                        </div>
                        <div class="kb-card">
                            <div class="kb-card-label">Mitjana al dia</div>
                            <div class="kb-card-val"><?= $mitjana_cands_dia ?></div>
                        </div>
                        <div class="kb-card">
                            <div class="kb-card-label">Rebuts aquest mes</div>
                            <div class="kb-card-val"><?= $cands_mes_actual ?></div>
                        </div>
                        <div class="kb-card">
                            <div class="kb-card-label">Aquesta setmana</div>
                            <div class="kb-card-val"><?= $cands_setmana_actual ?></div>
                        </div>
                    </div>
                    <div class="metric-row">
                        <span>Pendents de revisar</span>
                        <strong style="color: #b45309;"><?= $cands_pendents ?></strong>
                    </div>
                </div>

                <!-- Columna Kanban 3: Indicadors detallats d'ofertes -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('pin') ?> Mètriques d'Ofertes</span>
                        <span class="kanban-count">Mensual i històric</span>
                    </div>
                    <div class="metric-row">
                        <span>Ofertes publicades aquest mes</span>
                        <strong><?= $ofertes_mes_actual ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Mitjana d'ofertes al mes</span>
                        <strong><?= $mitjana_ofertes_mes ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Mitjana de dies publicada</span>
                        <strong><?= $mitjana_dies_publicada ?> dies</strong>
                    </div>
                    <div class="metric-row">
                        <span>Ofertes sense cap candidat</span>
                        <strong><?= $ofertes_sense_cands ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Oferta amb més candidats</span>
                        <strong><?= $oferta_mes_cands ? htmlspecialchars(mb_strimwidth($oferta_mes_cands['titol'], 0, 22, '…')) . ' (' . $oferta_mes_cands['total_cands'] . ')' : '—' ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Oferta amb menys candidats</span>
                        <strong><?= $oferta_menys_cands ? htmlspecialchars(mb_strimwidth($oferta_menys_cands['titol'], 0, 22, '…')) . ' (' . $oferta_menys_cands['total_cands'] . ')' : '—' ?></strong>
                    </div>
                </div>
            </div>
        </section>

        <!-- =========================================================
         SECCIÓ 2: GRÀFIQUES D'EVOLUCIÓ D'OFERTES I CANDIDATS
         ========================================================= -->
        <section class="di-section">
            <div class="di-section-head">
                <h2><span class="sec-num">2</span> Evolució de l’activitat</h2>
            </div>

            <div class="kanban-board">
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('chart') ?> Candidats per dia (14 dies)</span>
                    </div>
                    <div class="chart-box">
                        <canvas id="chartCandsDia"></canvas>
                    </div>
                </div>

                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('chart') ?> Candidats per mes (6 mesos)</span>
                    </div>
                    <div class="chart-box">
                        <canvas id="chartCandsMes"></canvas>
                    </div>
                </div>

                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('clipboard') ?> Ofertes publicades per mes</span>
                    </div>
                    <div class="chart-box">
                        <canvas id="chartOfertesMes"></canvas>
                    </div>
                </div>

                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('scale') ?> Comparativa Ofertes vs Candidatures</span>
                    </div>
                    <div class="chart-box">
                        <canvas id="chartComparativa"></canvas>
                    </div>
                </div>

                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('rocket') ?> Evolució general d'activitat</span>
                    </div>
                    <div class="chart-box">
                        <canvas id="chartActivitatGeneral"></canvas>
                    </div>
                </div>
            </div>
        </section>

        <!-- =========================================================
         SECCIÓ 3: ESTAT DE LES CANDIDATURES (KANBAN PIPELINE)
         ========================================================= -->
        <section class="di-section">
            <div class="di-section-head">
                <h2><span class="sec-num">3</span> Estat de les Candidatures i Distribució</h2>
            </div>

            <div class="kanban-board">
                <!-- Columna Kanban: Pendents -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('hourglass') ?> Pendents de revisar</span>
                        <span class="kanban-count status-pill-amber"><?= $cands_pendents ?></span>
                    </div>
                    <div class="kb-card">
                        <div class="kb-card-val" style="color: #b45309;"><?= $cands_pendents ?></div>
                        <div class="kb-card-sub">Mitjana de <?= $mitjana_cands_per_oferta ?> candidats per oferta</div>
                    </div>
                    <?php
                    $llista_pendents = array_filter($totes_candidatures, fn($c) => !in_array(strtolower((string)$c['estat']), ['acceptada', 'acceptat', 'rebutjada', 'rebutjat'], true));
                    foreach (array_slice($llista_pendents, 0, 3) as $cp):
                    ?>
                        <div class="metric-row">
                            <span><?= htmlspecialchars($cp['candidat_nom']) ?></span>
                            <span style="color: #64748b; font-size: 0.78rem;"><?= htmlspecialchars(mb_strimwidth($cp['oferta_titol'], 0, 20, '…')) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Columna Kanban: Acceptats -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('check') ?> Candidats Acceptats</span>
                        <span class="kanban-count status-pill-green"><?= $cands_acceptats ?> (<?= $pct_cands_acceptats ?>%)</span>
                    </div>
                    <div class="kb-card">
                        <div class="kb-card-val" style="color: #166534;"><?= $cands_acceptats ?></div>
                        <div class="kb-card-sub">Taxa de conversió global: <?= $taxa_conversio ?>%</div>
                    </div>
                    <?php
                    $llista_acceptats = array_filter($totes_candidatures, fn($c) => in_array(strtolower((string)$c['estat']), ['acceptada', 'acceptat'], true));
                    foreach (array_slice($llista_acceptats, 0, 3) as $ca):
                    ?>
                        <div class="metric-row">
                            <span><?= htmlspecialchars($ca['candidat_nom']) ?></span>
                            <span style="color: #166534; font-size: 0.78rem;"><?= htmlspecialchars(mb_strimwidth($ca['oferta_titol'], 0, 20, '…')) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Columna Kanban: Rebutjats -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('x') ?> Candidats Rebutjats</span>
                        <span class="kanban-count status-pill-red"><?= $cands_rebutjats ?> (<?= $pct_cands_rebutjats ?>%)</span>
                    </div>
                    <div class="kb-card">
                        <div class="kb-card-val" style="color: #991b1b;"><?= $cands_rebutjats ?></div>
                        <div class="kb-card-sub">Representa el <?= $pct_cands_rebutjats ?>% del total</div>
                    </div>
                    <?php
                    $llista_rebutjats = array_filter($totes_candidatures, fn($c) => in_array(strtolower((string)$c['estat']), ['rebutjada', 'rebutjat'], true));
                    foreach (array_slice($llista_rebutjats, 0, 3) as $cr):
                    ?>
                        <div class="metric-row">
                            <span><?= htmlspecialchars($cr['candidat_nom']) ?></span>
                            <span style="color: #64748b; font-size: 0.78rem;"><?= htmlspecialchars(mb_strimwidth($cr['oferta_titol'], 0, 20, '…')) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Columna Kanban: Gràfica d'estats -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('pie') ?> Gràfica d'Estats</span>
                    </div>
                    <div class="chart-box">
                        <canvas id="chartEstatsCands"></canvas>
                    </div>
                </div>
            </div>
        </section>

        <!-- =========================================================
         SECCIÓ 4: RENDIMENT DE LES OFERTES I RÀNQUINGS
         ========================================================= -->
        <section class="di-section">
            <div class="di-section-head">
                <h2><span class="sec-num">4</span> Rendiment, Conversió i Rànquings d'Ofertes</h2>
            </div>

            <div class="kanban-board">
                <!-- Columna 1: KPIs de rendiment i conversió -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('target') ?> Ràtios de Rendiment</span>
                    </div>
                    <div class="metric-row">
                        <span>Ofertes que reben candidats</span>
                        <strong><?= $pct_ofertes_amb_cands ?>%</strong>
                    </div>
                    <div class="metric-row">
                        <span>Ofertes sense candidats</span>
                        <strong><?= $pct_ofertes_sense_cands ?>%</strong>
                    </div>
                    <div class="metric-row">
                        <span>Percentatge acceptats</span>
                        <strong style="color: #166534;"><?= $pct_cands_acceptats ?>%</strong>
                    </div>
                    <div class="metric-row">
                        <span>Percentatge rebutjats</span>
                        <strong style="color: #991b1b;"><?= $pct_cands_rebutjats ?>%</strong>
                    </div>
                    <div class="metric-row">
                        <span>Taxa de conversió</span>
                        <strong><?= $taxa_conversio ?>%</strong>
                    </div>
                    <div class="metric-row">
                        <span>Temps mitjà al 1r candidat</span>
                        <strong><?= $hores_mitjana_primer_cand !== null ? $hores_mitjana_primer_cand . ' h' : 'Sense dades' ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Mitjana candidats / dia pub.</span>
                        <strong><?= $mitjana_cands_per_dia_pub ?></strong>
                    </div>
                </div>

                <!-- Columna 2: Rànquing ofertes amb més candidats -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('trophy') ?> Top Ofertes (Més candidats)</span>
                        <span class="kanban-count">Top <?= count($ranking_volum) ?></span>
                    </div>
                    <?php if (empty($ranking_volum)): ?>
                        <div class="kb-card">
                            <div class="kb-card-label">Encara no hi ha ofertes publicades.</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($ranking_volum as $idx => $rv): ?>
                            <div class="rank-item">
                                <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                                    <span class="rank-pos"><?= $idx + 1 ?></span>
                                    <a href="/oferta.php?id=<?= (int)$rv['id'] ?>" style="color: var(--kb-navy); font-weight: 600; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        <?= htmlspecialchars($rv['titol']) ?>
                                    </a>
                                </div>
                                <strong style="flex-shrink: 0;"><?= (int)$rv['total_cands'] ?> cands.</strong>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Columna 3: Rànquing ofertes amb millor rendiment -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('chart') ?> Millor Rendiment (Velocitat)</span>
                        <span class="kanban-count">Índex de rendiment</span>
                    </div>
                    <?php if (empty($ranking_rendiment)): ?>
                        <div class="kb-card">
                            <div class="kb-card-label">Encara no hi ha dades suficients.</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($ranking_rendiment as $idx => $rr): ?>
                            <div class="rank-item">
                                <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                                    <span class="rank-pos"><?= $idx + 1 ?></span>
                                    <span style="font-weight: 600; color: var(--kb-navy); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        <?= htmlspecialchars($rr['titol']) ?>
                                    </span>
                                </div>
                                <strong style="color: #1d4ed8; flex-shrink: 0;"><?= $rr['score_rendiment'] ?> pts</strong>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- =========================================================
         SECCIÓ 5: ACTIVITAT RECENT, ALERTES I CALENDARI
         ========================================================= -->
        <section class="di-section">
            <div class="di-section-head">
                <h2><span class="sec-num">5</span> Activitat de l'Empresa, Alertes i Calendari</h2>
            </div>

            <div class="kanban-board">
                <!-- Columna 1: Pols d'activitat de l'empresa -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('clock') ?> Registre d'Activitat</span>
                    </div>
                    <div class="metric-row">
                        <span>Última oferta publicada</span>
                        <strong><?= $ultima_oferta ? date('d/m/Y', strtotime($ultima_oferta['creada_el'])) : 'Cap' ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Últim candidat rebut</span>
                        <strong><?= $ultim_candidat ? date('d/m/Y H:i', strtotime($ultim_candidat['creada_el'])) : 'Cap' ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Dies des de l'última pub.</span>
                        <strong><?= $dies_des_ultima_pub !== null ? $dies_des_ultima_pub . ' dies' : '—' ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Ofertes modificades</span>
                        <strong><?= $te_col_updated ? $ofertes_modificades : 'N/D' ?></strong>
                    </div>
                    <div class="metric-row">
                        <span>Activitat aquest mes</span>
                        <strong><?= $activitat_mes_actual ?> accions</strong>
                    </div>
                    <div class="metric-row">
                        <span>Respecte al mes anterior</span>
                        <strong style="color: <?= $var_activitat['pct'] >= 0 ? '#166534' : '#b91c1c' ?>;">
                            <?= $var_activitat['signe'] . $var_activitat['pct'] ?>%
                        </strong>
                    </div>
                </div>

                <!-- Columna 2: Avisos -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('bell') ?> Avisos</span>
                        <span class="kanban-count"><?= count($notificacions_ia) ?></span>
                    </div>
                    <?php foreach ($notificacions_ia as $n): ?>
                        <div class="notif-card <?= htmlspecialchars($n['tipus']) ?>">
                            <strong><?= htmlspecialchars($n['titol']) ?></strong>
                            <span><?= htmlspecialchars($n['text']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Columna 3: Calendari mensual de publicacions -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('calendar') ?> Calendari (<?= $mesos_noms[date('m')] . ' ' . date('Y') ?>)</span>
                        <span class="kanban-count"><?= $ofertes_mes_actual ?> pub.</span>
                    </div>
                    <div class="mini-cal-grid">
                        <div class="cal-head">Dl</div>
                        <div class="cal-head">Dt</div>
                        <div class="cal-head">Dc</div>
                        <div class="cal-head">Dj</div>
                        <div class="cal-head">Dv</div>
                        <div class="cal-head">Ds</div>
                        <div class="cal-head">Dg</div>

                        <?php for ($b = 1; $b < $primer_dia_setmana; $b++): ?>
                            <div class="cal-day empty"></div>
                        <?php endfor; ?>

                        <?php for ($d = 1; $d <= $dies_mes_actual; $d++): ?>
                            <?php $te_pub = isset($publicacions_per_dia[$d]); ?>
                            <div class="cal-day <?= $te_pub ? 'has-pub' : '' ?>"
                                <?php if ($te_pub): ?>title="<?= htmlspecialchars(implode(' | ', $publicacions_per_dia[$d])) ?>" <?php endif; ?>>
                                <?= $d ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                    <div class="kb-card-sub" style="margin-top: 4px;">Els dies marcats en blau fosc indiquen ofertes publicades (passa el ratolí per veure el títol).</div>
                </div>
            </div>
        </section>

        <!-- =========================================================
         SECCIÓ 6: COMPARATIVES, OBJECTIUS MENSUALS I EXPORTACIÓ
         ========================================================= -->
        <section class="di-section">
            <div class="di-section-head">
                <h2><span class="sec-num">6</span> Comparativa Mensual, Objectius i Informes</h2>
            </div>

            <div class="kanban-board">
                <!-- Columna 1: Comparativa Mes Actual vs Mes Anterior -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('chart') ?> Mes Actual vs Mes Anterior</span>
                    </div>
                    <div class="kb-card">
                        <div class="kb-card-label">Ofertes publicades</div>
                        <div style="display: flex; justify-content: space-between; align-items: baseline;">
                            <span class="kb-card-val"><?= $ofertes_mes_actual ?> <small style="font-size: 0.8rem; font-weight: 500; color: #64748b;">vs <?= $ofertes_mes_anterior ?></small></span>
                            <strong style="color: <?= $var_ofertes['pct'] >= 0 ? '#166534' : '#b91c1c' ?>;"><?= $var_ofertes['signe'] . $var_ofertes['pct'] ?>%</strong>
                        </div>
                    </div>

                    <div class="kb-card">
                        <div class="kb-card-label">Candidatures rebudes</div>
                        <div style="display: flex; justify-content: space-between; align-items: baseline;">
                            <span class="kb-card-val"><?= $cands_mes_actual ?> <small style="font-size: 0.8rem; font-weight: 500; color: #64748b;">vs <?= $cands_mes_anterior ?></small></span>
                            <strong style="color: <?= $var_cands['pct'] >= 0 ? '#166534' : '#b91c1c' ?>;"><?= $var_cands['signe'] . $var_cands['pct'] ?>%</strong>
                        </div>
                    </div>
                </div>

                <!-- Columna 2: Sistema d'Objectius Mensuals -->
                <div class="kanban-col">
                    <div class="kanban-col-header">
                        <span><?= diIcon('target') ?> Objectius Mensuals</span>
                    </div>
                    <div class="kb-card">
                        <div style="display: flex; justify-content: space-between; font-size: 0.84rem;">
                            <span>Objectiu d'ofertes</span>
                            <strong><?= $ofertes_mes_actual ?> / <?= $objectius['ofertes'] ?> (<?= $pct_obj_ofertes ?>%)</strong>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?= $pct_obj_ofertes ?>%;"></div>
                        </div>
                    </div>

                    <div class="kb-card">
                        <div style="display: flex; justify-content: space-between; font-size: 0.84rem;">
                            <span>Objectiu de candidatures</span>
                            <strong><?= $cands_mes_actual ?> / <?= $objectius['candidats'] ?> (<?= $pct_obj_cands ?>%)</strong>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?= $pct_obj_cands ?>%;"></div>
                        </div>
                    </div>

                    <form method="POST" class="no-print" style="display: flex; gap: 8px; align-items: flex-end; margin-top: 4px;">
                        <div style="flex: 1;">
                            <label style="font-size: 0.74rem; color: #64748b; display: block;">Meta ofertes</label>
                            <input type="number" name="obj_ofertes" min="1" value="<?= $objectius['ofertes'] ?>" style="margin: 0; padding: 6px 8px; font-size: 0.85rem;">
                        </div>
                        <div style="flex: 1;">
                            <label style="font-size: 0.74rem; color: #64748b; display: block;">Meta cands.</label>
                            <input type="number" name="obj_candidats" min="1" value="<?= $objectius['candidats'] ?>" style="margin: 0; padding: 6px 8px; font-size: 0.85rem;">
                        </div>
                        <button type="submit" name="guardar_objectius" style="width: auto; margin: 0; padding: 7px 12px; font-size: 0.82rem;">Desar</button>
                    </form>
                </div>

                <!-- Columna 3: Exportació d’informes -->
                <div class="kanban-col no-print">
                    <div class="kanban-col-header">
                        <span><?= diIcon('download') ?> Exportació de Dades</span>
                    </div>
                    <div class="kb-card">
                        <div class="kb-card-label">Descarrega tot el resum executiu i el detall de vacants per compartir amb direcció o recursos humans.</div>
                        <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 12px;">
                            <a href="?export=excel&periode=<?= urlencode($periode) ?><?= ($es_admin && isset($_GET['empresa_id'])) ? '&empresa_id=' . (int)$empresa_id : '' ?>" class="btn" style="text-align: center; justify-content: center;">
                                <?= diIcon('chart') ?> Descarregar full Excel (.CSV)
                            </a>
                            <button type="button" onclick="window.print()" class="btn btn-outline" style="width: 100%; margin: 0;">
                                <?= diIcon('file') ?> Generar informe PDF / Imprimir
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const labelsDies = <?= json_encode($labels_dies) ?>;
            const dataCandsDia = <?= json_encode(array_values($serie_cands_dia)) ?>;

            const labelsMesos = <?= json_encode($labels_mesos) ?>;
            const dataOfertesMes = <?= json_encode(array_values($serie_ofertes_mes)) ?>;
            const dataCandsMes = <?= json_encode(array_values($serie_cands_mes)) ?>;
            const dataActivitatMes = <?= json_encode(array_values($serie_activitat_mes)) ?>;

            const estatsData = [<?= $cands_acceptats ?>, <?= $cands_rebutjats ?>, <?= $cands_pendents ?>];

            const baseOptions = {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            };

            // 1. Gràfica d'evolució de candidats per dia
            new Chart(document.getElementById('chartCandsDia'), {
                type: 'line',
                data: {
                    labels: labelsDies,
                    datasets: [{
                        label: 'Candidats',
                        data: dataCandsDia,
                        borderColor: '#1d4ed8',
                        backgroundColor: 'rgba(29, 78, 216, 0.12)',
                        fill: true,
                        tension: 0.35
                    }]
                },
                options: baseOptions
            });

            // 2. Gràfica d'evolució de candidats per mes
            new Chart(document.getElementById('chartCandsMes'), {
                type: 'bar',
                data: {
                    labels: labelsMesos,
                    datasets: [{
                        label: 'Candidats',
                        data: dataCandsMes,
                        backgroundColor: '#10213b',
                        borderRadius: 6
                    }]
                },
                options: baseOptions
            });

            // 3. Gràfica d'ofertes publicades per mes
            new Chart(document.getElementById('chartOfertesMes'), {
                type: 'bar',
                data: {
                    labels: labelsMesos,
                    datasets: [{
                        label: 'Ofertes',
                        data: dataOfertesMes,
                        backgroundColor: '#2563eb',
                        borderRadius: 6
                    }]
                },
                options: baseOptions
            });

            // 4. Gràfica comparativa d'ofertes i candidatures
            new Chart(document.getElementById('chartComparativa'), {
                type: 'bar',
                data: {
                    labels: labelsMesos,
                    datasets: [{
                            label: 'Ofertes',
                            data: dataOfertesMes,
                            backgroundColor: '#93c5fd',
                            borderRadius: 5
                        },
                        {
                            label: 'Candidatures',
                            data: dataCandsMes,
                            backgroundColor: '#10213b',
                            borderRadius: 5
                        }
                    ]
                },
                options: {
                    ...baseOptions,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom'
                        }
                    }
                }
            });

            // 5. Gràfica d'evolució general de l'activitat empresarial
            new Chart(document.getElementById('chartActivitatGeneral'), {
                type: 'line',
                data: {
                    labels: labelsMesos,
                    datasets: [{
                        label: 'Activitat total (Ofertes + Candidats)',
                        data: dataActivitatMes,
                        borderColor: '#0f766e',
                        backgroundColor: 'rgba(15, 118, 110, 0.14)',
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: baseOptions
            });

            // 6. Gràfica d'estats dels candidats
            new Chart(document.getElementById('chartEstatsCands'), {
                type: 'doughnut',
                data: {
                    labels: ['Acceptats', 'Rebutjats', 'Pendents'],
                    datasets: [{
                        data: estatsData,
                        backgroundColor: ['#16a34a', '#dc2626', '#f59e0b'],
                        borderWidth: 2,
                        borderColor: '#ffffff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        });
    </script>

</body>

</html>