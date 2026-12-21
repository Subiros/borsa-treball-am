<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuari_id'])) {
    $redirect = urlencode($_SERVER['REQUEST_URI']);
    header("Location: /auth?redirect=" . $redirect);
    exit;
}