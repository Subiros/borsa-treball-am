<?php require __DIR__ . '/../config.php'; ?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avís Legal - Aula Magna</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>

<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="container" style="max-width: 860px;">
        <div class="card">
            <h1>Avís Legal</h1>
            <p class="subtitle">Última actualització: <?= date('d/m/Y') ?></p>

            <h3>1. Dades identificatives</h3>
            <p>En compliment de la Llei 34/2002, d'11 de juliol, de serveis de la societat de la informació i de comerç electrònic (LSSI-CE), s'informa que el lloc web <strong>borsa.aulamagna.es</strong> és titularitat d'<strong>Aula Magna</strong>.</p>
            <ul>
                <li><strong>Correu de contacte:</strong> oriolsubiros@gmail.com</li>
                <li><strong>Domini:</strong> https://borsa.aulamagna.es</li>
            </ul>

            <h3>2. Objecte del portal</h3>
            <p>Aquesta plataforma actua com a borsa de treball i punt de trobada entre empreses que publiquen ofertes laborals i candidats que hi presenten les seves candidatures.</p>

            <h3>3. Ús i responsabilitats</h3>
            <p>Les persones usuàries es comprometen a fer un ús lícit i responsable del portal, facilitant dades veraces tant en el registre com en les ofertes i candidatures publicades. Aula Magna es reserva el dret de validar, suspendre o eliminar comptes i ofertes que incompleixin aquestes normes.</p>

            <h3>4. Propietat intel·lectual</h3>
            <p>Els dissenys, logotips, codi font i continguts del portal són titularitat d'Aula Magna o s'utilitzen amb autorització expressa. Queda prohibida la seva reproducció no autoritzada.</p>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>

</html>