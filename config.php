<?php
session_start();

$host = 'localhost';
$db   = 'aulamagna_borsa';
$user = 'rootBorsa'; 
$pass = 'G7Lp*Dmbz5z!vwo3';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Error de connexió a la base de dades: " . $e->getMessage());
}
?>