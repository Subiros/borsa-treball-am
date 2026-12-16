<?php
session_start();

$host = 'localhost';
$db   = 'aulamagna_borsa';
$user = 'BorsaRoot'; 
$pass = 'I1Lrj4P5*yrfd?qg';

define('BASE_URL', '/borsa-Treball2/');
define('RUTA_UPLOADS_FISICA', __DIR__ . '/uploads/');
define('RUTA_UPLOADS_WEB', '/uploads/');

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Error de connexió a la base de dades: " . $e->getMessage());
}

function netejarHtmlOferta(?string $html): string {
    if (empty($html)) return '';

    // Permetre només etiquetes de format segures
    $permeses = '<p><br><b><strong><i><em><u><ul><ol><li><h2><h3><h4><div><span>';
    $net = strip_tags($html, $permeses);

    // Eliminar qualsevol atribut d'events (onload, onclick, etc.) o estils externs
    $net = preg_replace('/<([a-z][a-z0-9]*)[^>]*?(\/?)>/i', '<$1$2>', $net);

    return trim($net);
}

// COMPROVACIÓ DE MODE MANTENIMENT
$script_actual = basename($_SERVER['SCRIPT_NAME']);
$pagines_excloses = ['inici.php', 'auth.php', 'admin.php']; // inici.php carrega igual, i auth/admin permeten entrar l'administrador
$es_admin_connectat = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin');

if (!$es_admin_connectat && !in_array($script_actual, $pagines_excloses, true)) {
    try {
        $stmtMaint = $pdo->query("SELECT manteniment_actiu, manteniment_hora FROM configuracio_web WHERE id = 1");
        $config_web = $stmtMaint->fetch(PDO::FETCH_ASSOC);

        if ($config_web && (int)$config_web['manteniment_actiu'] === 1) {
            $hora_manteniment = $config_web['manteniment_hora'];
            http_response_code(503);
            header('Retry-After: 1800');
            require __DIR__ . '/includes/manteniment.php';
            exit;
        }
    } catch (PDOException $e) {
        // Si la taula encara no existeix, no bloqueja el web
    }
}
?>