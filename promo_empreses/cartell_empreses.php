<?php
// Processament del formulari de contacte des de cartell_empreses.php
$estat_sollicitud = '';
$missatge_feedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_consulta_funcionalitats'])) {
    // Si cartell_empreses.php encara no ha carregat config.php, el carreguem
    if (!isset($pdo) && file_exists(__DIR__ . '/../config.php')) {
        require_once __DIR__ . '/../config.php';
    }

    $nom_contacte = trim($_POST['nom_empresa_contacte'] ?? ($_SESSION['nom'] ?? ''));
    $email_contacte = trim($_POST['email_empresa_contacte'] ?? ($_SESSION['email'] ?? ''));
    $consulta = trim($_POST['missatge_funcionalitats'] ?? '');

    if ($nom_contacte === '' || $email_contacte === '' || $consulta === '') {
        $estat_sollicitud = 'error';
        $missatge_feedback = "Omple tots els camps abans d'enviar la consulta.";
    } elseif (!filter_var($email_contacte, FILTER_VALIDATE_EMAIL)) {
        $estat_sollicitud = 'error';
        $missatge_feedback = "Introdueix un correu electrònic vàlid.";
    } else {
        $titol_notif = "Sol·licitud de funcionalitats: " . $nom_contacte;
        $cos_notif = "Empresa / Contacte: " . $nom_contacte . "\n"
                   . "Correu electrònic: " . $email_contacte . "\n\n"
                   . "Missatge:\n" . $consulta;

        $email_desti_admin = "efren@aulamagna.es";

        // 1. Si tenim connexió a BD, busquem l'admin i li deixem notificació interna
        if (isset($pdo)) {
            $stmtAdmin = $pdo->query("SELECT id, email FROM usuaris WHERE rol = 'admin' ORDER BY id ASC LIMIT 1");
            $admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);
            if ($admin) {
                $email_desti_admin = $admin['email'];
                $stmtNotif = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)");
                $stmtNotif->execute([$admin['id'], $titol_notif, $cos_notif, "admin_correu.php"]);
            }
        }

        // 2. Enviem correu directe a l'administrador
        $remitent = "efren@aulamagna.es";
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/plain; charset=UTF-8\r\n";
        $headers .= "From: Borsa de Treball Aula Magna <" . $remitent . ">\r\n";
        $headers .= "Reply-To: " . $email_contacte . "\r\n";

        $assumpte_cod = '=?UTF-8?B?' . base64_encode($titol_notif) . '?=';
        @mail($email_desti_admin, $assumpte_cod, $cos_notif, $headers, "-f" . $remitent);

        $estat_sollicitud = 'ok';
        $missatge_feedback = "Consulta enviada correctament! L'administrador et respondrà ben aviat.";
    }
}
?>

<style>
.company-extra {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 15px 16px;
  margin-top: 20px;
  background: #f8f9fb;
  border: 1px solid #e9edf2;
  border-radius: 9px;
}

.company-extra-icon {
  color: #3975bd;
  font-size: 17px;
  padding-top: 2px;
}

.company-extra-content {
  flex: 1;
}

.company-extra-title {
  margin: 0 0 4px;
  color: #263445;
  font-size: 13.5px;
  font-weight: 600;
}

.company-extra-description {
  margin: 0 0 10px;
  color: #64748b;
  font-size: 12.5px;
  line-height: 1.5;
}

.company-extra-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: #ffffff;
  color: #1e3a5f;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 6px 12px;
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  transition: all 0.15s ease;
}

.company-extra-btn:hover {
  background: #1e3a5f;
  color: #ffffff;
  border-color: #1e3a5f;
}

.company-extra-form {
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px solid #e2e8f0;
}

.company-extra-form input,
.company-extra-form textarea {
  width: 100%;
  box-sizing: border-box;
  padding: 8px 10px;
  margin-bottom: 8px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  font-size: 13px;
  font-family: inherit;
  background: #ffffff;
  color: #18181b;
}

.company-extra-form input:focus,
.company-extra-form textarea:focus {
  outline: none;
  border-color: #1e3a5f;
}

.company-extra-submit {
  background: #1e3a5f;
  color: #ffffff;
  border: none;
  border-radius: 6px;
  padding: 8px 14px;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
}

.company-extra-submit:hover {
  background: #02163E;
}

.company-extra-alert {
  padding: 9px 12px;
  border-radius: 6px;
  font-size: 12.5px;
  margin-top: 10px;
}
.company-extra-alert.ok {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #bbf7d0;
}
.company-extra-alert.error {
  background: #fee2e2;
  color: #991b1b;
  border: 1px solid #fecaca;
}
</style>

<div class="company-extra">
  <div class="company-extra-icon">
    <i class="fa-regular fa-lightbulb"></i>
  </div>

  <div class="company-extra-content">
    <p class="company-extra-title">
      Necessites més funcionalitats?
    </p>

    <p class="company-extra-description">
      Podem adaptar la plataforma a les necessitats de la teva empresa. Descarrega el dossier informatiu o escriu-nos directament.
    </p>

    <a href="../funcionalitats_empreses.pdf"
       download="funcionalitats_empreses.pdf.pdf"
       class="company-extra-btn"
       onclick="obrirFormulariExtra()">
       <i class="fa-regular fa-file-pdf"></i> Informació i dossier
    </a>

    <?php if ($missatge_feedback !== ''): ?>
      <div class="company-extra-alert <?= $estat_sollicitud ?>">
        <?= htmlspecialchars($missatge_feedback) ?>
      </div>
    <?php endif; ?>

    <!-- Formulari desplegable cap a l'administrador -->
    <div id="company-extra-form" class="company-extra-form" style="display: <?= ($estat_sollicitud === 'error') ? 'block' : 'none' ?>;">
      <form method="POST">
        <input type="text"
               name="nom_empresa_contacte"
               placeholder="Nom de l'empresa o persona de contacte *"
               value="<?= htmlspecialchars($_SESSION['nom'] ?? ($_POST['nom_empresa_contacte'] ?? '')) ?>"
               required>

        <input type="email"
               name="email_empresa_contacte"
               placeholder="Correu electrònic de resposta *"
               value="<?= htmlspecialchars($_SESSION['email'] ?? ($_POST['email_empresa_contacte'] ?? '')) ?>"
               required>

        <textarea name="missatge_funcionalitats"
                  rows="3"
                  placeholder="Escriu aquí el teu missatge per a l'administrador (ex: funcionalitats que t'interessen, dubtes...)"
                  required><?= htmlspecialchars($_POST['missatge_funcionalitats'] ?? '') ?></textarea>

        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
          <button type="submit" name="enviar_consulta_funcionalitats" class="company-extra-submit">
            Enviar a l'administrador
          </button>
          <button type="button" onclick="tancarFormulariExtra()" style="background: transparent; border: none; color: #64748b; font-size: 12px; cursor: pointer;">
            Cancel·lar
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function obrirFormulariExtra() {
  const formBox = document.getElementById('company-extra-form');
  if (formBox) {
    formBox.style.display = 'block';
  }
}
function tancarFormulariExtra() {
  const formBox = document.getElementById('company-extra-form');
  if (formBox) {
    formBox.style.display = 'none';
  }
}
</script>