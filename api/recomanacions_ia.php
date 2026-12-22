<?php
require __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
    echo json_encode(['ok' => false, 'msg' => 'Has d\'iniciar sessió com a candidat.']);
    exit;
}

$cid = (int) $_SESSION['usuari_id'];

// 1. Nom del candidat
$stmtUser = $pdo->prepare("SELECT nom FROM usuaris WHERE id = ?");
$stmtUser->execute([$cid]);
$nom_candidat = explode(' ', trim((string) $stmtUser->fetchColumn()))[0] ?: 'candidat';

// 2. Experiència laboral del candidat
$stmtExp = $pdo->prepare("
    SELECT carrec, empresa, funcions
    FROM experiencies
    WHERE candidat_id = ?
    ORDER BY actualment DESC, data_inici DESC
    LIMIT 5
");
$stmtExp->execute([$cid]);
$experiencies = $stmtExp->fetchAll(PDO::FETCH_ASSOC);

if (empty($experiencies)) {
    echo json_encode([
        'ok' => false,
        'msg' => "Hola $nom_candidat! Per poder recomanar-te ofertes personalitzades necessito que primer afegeixis la teva experiència laboral al teu perfil.",
        'ofertes' => []
    ]);
    exit;
}

// 3. Agafar totes les ofertes obertes i validades on NO estigui inscrit
$stmtOfertes = $pdo->prepare("
    SELECT o.id, o.titol, o.ubicacio, o.sou, o.descripcio, u.nom AS empresa_nom
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    WHERE o.validada = 1
      AND (o.data_tancament IS NULL OR o.data_tancament >= CURDATE())
      AND o.id NOT IN (SELECT oferta_id FROM candidatures WHERE candidat_id = :cid)
    ORDER BY o.creada_el DESC
    LIMIT 100
");
$stmtOfertes->execute([':cid' => $cid]);
$totes_ofertes = $stmtOfertes->fetchAll(PDO::FETCH_ASSOC);

if (empty($totes_ofertes)) {
    echo json_encode([
        'ok' => false,
        'msg' => "Hola $nom_candidat! Ara mateix no hi ha ofertes noves obertes on no t'hagis inscrit ja.",
        'ofertes' => []
    ]);
    exit;
}

// 4. Motor propi de detecció semàntica (agrupa sinònims per evitar errors com fullstack -> comptable)
$clusters = [
    'tech' => [
        'fullstack', 'full stack', 'frontend', 'front-end', 'backend', 'back-end',
        'desenvolupador', 'desarrollador', 'developer', 'programador', 'software',
        'web', 'php', 'javascript', 'typescript', 'python', 'java', 'react', 'vue',
        'angular', 'node', 'laravel', 'symfony', 'sql', 'mysql', 'api', 'html', 'css',
        'devops', 'sistemes', 'sistemas', 'informatic', 'informàtic', 'tecnic it',
        'helpdesk', 'suport', 'ciberseguretat', 'dades', 'data', 'engineer', 'enginyer'
    ],
    'admin_finances' => [
        'comptable', 'contable', 'comptabilitat', 'contabilidad', 'administratiu',
        'administrativa', 'administracio', 'finances', 'finanzas', 'facturacio',
        'fiscal', 'laboral', 'auditor', 'tresoreria', 'banca', 'assegurances',
        'rrhh', 'recursos humans', 'recepcionista', 'secretaria', 'secretari'
    ],
    'comerc_marqueting' => [
        'comercial', 'venedor', 'vendedor', 'dependent', 'dependienta', 'vendes',
        'ventas', 'marketing', 'màrqueting', 'community', 'seo', 'sem', 'social media',
        'disseny', 'diseño', 'grafic', 'gràfic', 'publicitat', 'atencio al client',
        'botiga', 'tienda', 'caixer', 'cajero', 'ecommerce', 'e-commerce'
    ],
    'hostaleria_turisme' => [
        'cambrer', 'camarero', 'cuiner', 'cocinero', 'cuina', 'cocina', 'hotel',
        'turisme', 'restaurant', 'bar', 'sala', 'xef', 'chef', 'recepcio hotel'
    ],
    'logistica_industria' => [
        'magatzem', 'almacen', 'carretiller', 'carretillero', 'logistica', 'repartidor',
        'conductor', 'xofer', 'chofer', 'mecanic', 'mecanico', 'electricista',
        'manteniment', 'mantenimiento', 'operari', 'operario', 'fabrica', 'produccio'
    ],
    'sanitat' => [
        'infermer', 'enfermero', 'auxiliar', 'metge', 'medico', 'farmacia', 'clinica',
        'salut', 'salud', 'geriatria', 'psicolog', 'fisioterapeuta', 'dentista'
    ],
    'educacio' => [
        'professor', 'profesor', 'mestre', 'maestro', 'docent', 'formador', 'escola',
        'academia', 'tutor', 'monitor'
    ]
];

function normalitzar(string $txt): string {
    $txt = mb_strtolower(strip_tags(html_entity_decode($txt)));
    $txt = strtr($txt, [
        'à'=>'a','á'=>'a','è'=>'e','é'=>'e','ì'=>'i','í'=>'i',
        'ò'=>'o','ó'=>'o','ù'=>'u','ú'=>'u','ü'=>'u','ï'=>'i','ç'=>'c','ñ'=>'n'
    ]);
    return preg_replace('/\s+/', ' ', $txt);
}

// Extreure text del perfil del candidat
$carrecs = [];
$text_perfil_raw = '';
foreach ($experiencies as $exp) {
    $carrecs[] = trim($exp['carrec']);
    $text_perfil_raw .= ' ' . $exp['carrec'] . ' ' . $exp['carrec'] . ' ' . $exp['funcions'];
}
$text_perfil = normalitzar($text_perfil_raw);

// Detectar quin(s) clúster(s) encaixen amb el candidat
$pes_clusters = [];
$tecnologies_candidat = [];
foreach ($clusters as $nom_cluster => $termes) {
    $punts_c = 0;
    foreach ($termes as $t) {
        $t_norm = normalitzar($t);
        if (str_contains($text_perfil, $t_norm)) {
            $punts_c++;
            $tecnologies_candidat[] = $t;
        }
    }
    if ($punts_c > 0) {
        $pes_clusters[$nom_cluster] = $punts_c;
    }
}
arsort($pes_clusters);
$cluster_principal = key($pes_clusters);

// 5. Puntuar cada oferta disponible
$puntuades = [];
foreach ($totes_ofertes as $of) {
    $titol_norm = normalitzar($of['titol']);
    $desc_norm  = normalitzar($of['descripcio']);
    $score = 0;
    $coincidencies = [];

    // Puntuació per clúster (el títol pesa molt més que la descripció)
    if ($cluster_principal !== null) {
        foreach ($clusters[$cluster_principal] as $t) {
            $t_norm = normalitzar($t);
            if (str_contains($titol_norm, $t_norm)) {
                $score += 10;
                $coincidencies[] = $t;
            } elseif (str_contains($desc_norm, $t_norm)) {
                $score += 2;
            }
        }
    }

    // Coincidència directa de paraules clau del perfil (mínim 4 lletres)
    $paraules_exp = array_unique(array_filter(
        preg_split('/[^a-z0-9]+/', $text_perfil),
        fn($p) => strlen($p) >= 4
    ));
    $stop_words = ['para','como','amb','per','els','les','del','dels','que','una','uns','mes','mes','seva','seu','sobre','equip','projectes','gestio','tasques','treball'];

    foreach ($paraules_exp as $pw) {
        if (in_array($pw, $stop_words, true)) continue;
        if (str_contains($titol_norm, $pw)) {
            $score += 8;
            $coincidencies[] = $pw;
        } elseif (str_contains($desc_norm, $pw)) {
            $score += 1;
        }
    }

    if ($score > 0) {
        $coincidencies = array_slice(array_unique($coincidencies), 0, 3);
        $motiu = "Encaixa amb la teva experiència com a «{$carrecs[0]}»";
        if (!empty($coincidencies)) {
            $motiu .= " per coincidència directa amb " . implode(', ', $coincidencies);
        }
        if (!empty($of['sou'])) {
            $motiu .= " i ofereix sou transparent ({$of['sou']})";
        }
        $motiu .= ".";

        $puntuades[] = [
            'id' => (int) $of['id'],
            'titol' => $of['titol'],
            'empresa_nom' => $of['empresa_nom'],
            'ubicacio' => $of['ubicacio'],
            'sou' => $of['sou'],
            'score' => $score,
            'per_que' => $motiu
        ];
    }
}

usort($puntuades, fn($a, $b) => $b['score'] <=> $a['score']);
$ofertes_finals = array_slice($puntuades, 0, 3);

if (empty($ofertes_finals)) {
    echo json_encode([
        'ok' => false,
        'msg' => "Hola $nom_candidat! He revisat les ofertes obertes però ara mateix no n'hi ha cap que encaixi amb la teva experiència com a «{$carrecs[0]}».",
        'ofertes' => []
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'resum' => "He analitzat la teva experiència com a {$carrecs[0]}. Aquestes són les " . count($ofertes_finals) . " ofertes obertes que millor encaixen amb el teu perfil:",
    'ofertes' => $ofertes_finals
]);