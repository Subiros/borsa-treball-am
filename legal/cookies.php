<?php require __DIR__ . '/../config.php'; ?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Política de Cookies - Aula Magna</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>

<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="container" style="max-width: 860px;">
        <div class="card">
            <h1>Política de Cookies</h1>
            <p class="subtitle">Informació sobre les cookies i l'emmagatzematge local utilitzats a borsa.aulamagna.es.</p>

            <h3>1. Què són les cookies?</h3>
            <p>Les cookies són petits fitxers que el navegador desa al dispositiu per recordar informació tècnica essencial (com la sessió iniciada) o preferències de navegació.</p>

            <h3>2. Tipus de cookies que utilitzem</h3>
            <ul>
                <li><strong>Cookies tècniques (necessàries):</strong> com `PHPSESSID`, imprescindibles per mantenir la sessió iniciada, protegir formularis i garantir el funcionament correcte del portal. No requereixen consentiment.</li>
                <li><strong>Emmagatzematge local de preferències:</strong> `cookies_aulamagna`, per recordar la teva decisió sobre les cookies, i `nav_line_prev`, utilitzat únicament per a l'animació visual del menú.</li>
                <li><strong>Cookies d'analítica (opcionals):</strong> només s'activen si l'usuari dona el seu consentiment exprés.</li>
            </ul>

            <h3>3. Com gestionar o revocar el consentiment</h3>
            <p>Pots modificar la teva decisió en qualsevol moment fent clic al botó següent o des del peu de pàgina del web:</p>
            <button type="button" class="btn" style="width: auto; margin-top: 8px;" onclick="obrirConfigCookies()">Configurar les meves cookies</button>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>

</html>