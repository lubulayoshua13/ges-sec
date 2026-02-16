<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAuth();

// Récupérer la liste des utilisateurs actifs pour le select destinataire
$stmtUsers = $pdo->prepare("SELECT id, prenom, nom FROM utilisateurs WHERE actif = 1 ORDER BY nom, prenom");
$stmtUsers->execute();
$usersList = $stmtUsers->fetchAll();

$message = '';
$error = '';

// Traitement du formulaire d'envoi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'envoyer') {
    $type = 'sortant'; // Les utilisateurs ne peuvent envoyer que des courriers sortants
    $objet = sanitize($_POST['objet'] ?? '');
    $service = sanitize($_POST['service'] ?? '');
    $destinataire = '';
    $dest_user_id = intval($_POST['destinataire'] ?? 0);
    if ($dest_user_id > 0) {
        $uStmt = $pdo->prepare("SELECT prenom, nom FROM utilisateurs WHERE id = ? AND actif = 1");
        $uStmt->execute([$dest_user_id]);
        $uRow = $uStmt->fetch();
        if ($uRow) {
            $destinataire = $uRow['prenom'] . ' ' . $uRow['nom'];
        }
    }
    // If no user selected or user not found, allow free-text
    if (empty($destinataire)) {
        if (isset($_POST['destinataire_autre'])) {
            $destinataire = sanitize($_POST['destinataire_autre'] ?? '');
        } else {
            $destinataire = sanitize($_POST['destinataire'] ?? '');
        }
    }
    // Si l'utilisateur choisit "Autre", prendre la valeur libre
    if ($destinataire === 'AUTRE') {
        $destinataire = sanitize($_POST['destinataire_autre'] ?? '');
    }
    $date_envoi = $_POST['date_envoi'] ?? date('Y-m-d');
    $mode_envoi = sanitize($_POST['mode_envoi'] ?? '');
    $priorite = sanitize($_POST['priorite'] ?? 'normale');
    $description = sanitize($_POST['description'] ?? '');
    
    if (empty($objet) || empty($destinataire)) {
        $error = 'L\'objet et le destinataire sont obligatoires.';
    } else {
        try {
            $maxRetries = 3;
            $retryCount = 0;
            $inserted = false;
            
            while ($retryCount < $maxRetries && !$inserted) {
                try {
                    $numero = generateCourrierNumber($type, $pdo);
                    
                    $stmt = $pdo->prepare("INSERT INTO courriers (numero, type, objet, destinataire, service, date_envoi, mode_envoi, priorite, description, cree_par, statut) 
                                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'en_attente')");
                    $stmt->execute([$numero, $type, $objet, $destinataire, $service, $date_envoi, $mode_envoi, $priorite, $description, $_SESSION['user_id']]);
                    
                    $courrierId = $pdo->lastInsertId();
                    $inserted = true;
                } catch (PDOException $e) {
                    // Si c'est une erreur de duplication, réessayer avec un nouveau numéro
                    if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        $retryCount++;
                        if ($retryCount >= $maxRetries) {
                            throw new Exception("Impossible de générer un numéro unique après plusieurs tentatives. Veuillez réessayer.");
                        }
                        // Attendre un peu avant de réessayer (évite les collisions)
                        usleep(100000); // 0.1 seconde
                    } else {
                        throw $e;
                    }
                }
            }
            
            if (!$inserted) {
                throw new Exception("Erreur lors de la création du courrier.");
            }
            
            // Enregistrer dans l'historique
            $stmt = $pdo->prepare("INSERT INTO historique_actions (courrier_id, utilisateur_id, action, description) VALUES (?, ?, 'creation', ?)");
            $stmt->execute([$courrierId, $_SESSION['user_id'], "Création du courrier sortant $numero"]);
            
            // Gestion des pièces jointes
            if (!empty($_FILES['pieces_jointes']['name'][0])) {
                $uploadDir = '../uploads/courriers/' . $courrierId . '/';
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                
                foreach ($_FILES['pieces_jointes']['name'] as $key => $filename) {
                    if ($_FILES['pieces_jointes']['error'][$key] === UPLOAD_ERR_OK) {
                        $tmpName = $_FILES['pieces_jointes']['tmp_name'][$key];
                        $filePath = $uploadDir . uniqid() . '_' . basename($filename);
                        
                        if (move_uploaded_file($tmpName, $filePath)) {
                            $stmt = $pdo->prepare("INSERT INTO pieces_jointes (courrier_id, nom_fichier, chemin_fichier, taille, type_mime) VALUES (?, ?, ?, ?, ?)");
                            $stmt->execute([
                                $courrierId,
                                $filename,
                                $filePath,
                                $_FILES['pieces_jointes']['size'][$key],
                                $_FILES['pieces_jointes']['type'][$key]
                            ]);
                        }
                    }
                }
            }
            
            $message = "Courrier sortant créé avec succès (Numéro: $numero)";
            
            // Réinitialiser le formulaire
            $_POST = [];
        } catch (Exception $e) {
            $error = "Erreur lors de l'envoi : " . $e->getMessage();
        }
    }
}

// Récupérer les courriers sortants créés par l'utilisateur
$stmt = $pdo->prepare("SELECT c.* FROM courriers c WHERE c.cree_par = ? AND c.type = 'sortant' ORDER BY c.date_creation DESC LIMIT 20");
$stmt->execute([$_SESSION['user_id']]);
$mesCourriersSortants = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Envoyer un courrier - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4 fade-in">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="bi bi-send"></i> Envoyer un courrier</h2>
                </div>
                
                <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <div class="row">
                    <!-- Formulaire d'envoi -->
                    <div class="col-lg-8 mb-4">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="bi bi-envelope-paper"></i> Nouveau courrier sortant</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="envoyer">
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Priorité</label>
                                            <select class="form-select" name="priorite">
                                                <option value="normale">Normale</option>
                                                <option value="basse">Basse</option>
                                                <option value="haute">Haute</option>
                                                <option value="urgente">Urgente</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Date d'envoi *</label>
                                            <input type="date" class="form-control" name="date_envoi" value="<?php echo date('Y-m-d'); ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Objet *</label>
                                        <input type="text" class="form-control" name="objet" required placeholder="Objet du courrier">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Destinataire *</label>
                                        <?php $sel = $_POST['destinataire'] ?? ''; $selService = $_POST['service'] ?? ''; ?>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <select class="form-select" name="service" id="service-select" required>
                                                    <option value="">-- Sélectionnez le service --</option>
                                                    <option value="DEREG" <?php echo $selService === 'DEREG' ? 'selected' : ''; ?>>DEREG</option>
                                                    <option value="dsc" <?php echo $selService === 'dsc' ? 'selected' : ''; ?>>dsc</option>
                                                    <option value="DAF" <?php echo $selService === 'DAF' ? 'selected' : ''; ?>>DAF</option>
                                                    <option value="PPP" <?php echo $selService === 'PPP' ? 'selected' : ''; ?>>PPP</option>
                                                    <option value="AUTRE" <?php echo $selService === 'AUTRE' ? 'selected' : ''; ?>>Autre (saisir)</option>
                                                </select>
                                                <div class="mt-2" id="service-autre-group" style="display: <?php echo ($selService === 'AUTRE') ? 'block' : 'none'; ?>;">
                                                    <input type="text" class="form-control" name="service_autre" id="service-autre" placeholder="Saisir le service" value="<?php echo htmlspecialchars($_POST['service_autre'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <select class="form-select" name="destinataire" id="destinataire-select">
                                                    <option value="">-- Sélectionnez un utilisateur --</option>
                                                    <?php foreach ($usersList as $u): ?>
                                                    <option value="<?php echo $u['id']; ?>" <?php echo ($sel == $u['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($u['nom'] . ' ' . $u['prenom']); ?></option>
                                                    <?php endforeach; ?>
                                                    <option value="AUTRE" <?php echo $sel === 'AUTRE' ? 'selected' : ''; ?>>Autre (saisir)</option>
                                                </select>
                                                <div class="mt-2" id="destinataire-autre-group" style="display: <?php echo ($sel === 'AUTRE') ? 'block' : 'none'; ?>;">
                                                    <input type="text" class="form-control" name="destinataire_autre" id="destinataire-autre" placeholder="Saisir le destinataire" value="<?php echo htmlspecialchars($_POST['destinataire_autre'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Mode d'envoi</label>
                                        <input type="text" class="form-control" name="mode_envoi" placeholder="Ex: Email, Poste, Courrier express">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea class="form-control" name="description" rows="4" placeholder="Contenu du courrier..."></textarea>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Pièces jointes</label>
                                        <input type="file" class="form-control" name="pieces_jointes[]" multiple>
                                        <small class="form-text text-muted">Vous pouvez sélectionner plusieurs fichiers</small>
                                    </div>
                                    
                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-primary btn-lg">
                                            <i class="bi bi-send"></i> Envoyer le courrier
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Mes courriers sortants -->
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Mes courriers envoyés</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($mesCourriersSortants)): ?>
                                    <p class="text-muted">Aucun courrier envoyé pour le moment.</p>
                                <?php else: ?>
                                    <div class="list-group">
                                        <?php foreach ($mesCourriersSortants as $courrier): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex w-100 justify-content-between">
                                                <h6 class="mb-1"><?php echo htmlspecialchars($courrier['objet']); ?></h6>
                                                <small><?php echo formatDate($courrier['date_creation'], 'd/m/Y'); ?></small>
                                            </div>
                                            <p class="mb-1 small text-muted">
                                                <strong>N°:</strong> <?php echo $courrier['numero']; ?><br>
                                                <?php if (!empty($courrier['service'])): ?>
                                                    <strong>Service:</strong> <?php
                                                        $s = $courrier['service'];
                                                        $serviceMap = [
                                                            'DEREG' => 'DEREG',
                                                            'dsc' => 'DSC',
                                                            'DAF' => 'DAF',
                                                            'PPP' => 'PPP'
                                                        ];
                                                        $displayService = isset($serviceMap[$s]) ? $serviceMap[$s] : $s;
                                                        echo htmlspecialchars($displayService);
                                                    ?>
                                                    <br>
                                                <?php endif; ?>
                                                <strong>Destinataire:</strong> <?php
                                                    $d = $courrier['destinataire'] ?? '-';
                                                    $destMap = [
                                                        'DEREG' => 'DEREG',
                                                        'dsc' => 'DSC',
                                                        'DAF' => 'DAF',
                                                        'PPP' => 'PPP'
                                                    ];
                                                    $displayDest = ($d === '-') ? '-' : (isset($destMap[$d]) ? $destMap[$d] : $d);
                                                    echo htmlspecialchars($displayDest);
                                                ?>
                                            </p>
                                            <div>
                                                <span class="badge bg-<?php 
                                                    echo $courrier['statut'] === 'en_attente' ? 'warning' : 
                                                        ($courrier['statut'] === 'en_cours' ? 'info' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $courrier['statut'])); ?>
                                                </span>
                                                <a href="../courriers/details.php?id=<?php echo $courrier['id']; ?>" class="btn btn-sm btn-outline-primary float-end">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function(){
            var destSelect = document.getElementById('destinataire-select');
            var destOther = document.getElementById('destinataire-autre-group');
            var serviceSelect = document.getElementById('service-select');
            var serviceOther = document.getElementById('service-autre-group');
            function toggleDest(){
                if (!destSelect) return;
                if (destSelect.value === 'AUTRE') {
                    destOther.style.display = 'block';
                    document.getElementById('destinataire-autre').setAttribute('required','required');
                } else {
                    destOther.style.display = 'none';
                    var el = document.getElementById('destinataire-autre'); if(el) el.removeAttribute('required');
                }
            }
            function toggleService(){
                if (!serviceSelect) return;
                if (serviceSelect.value === 'AUTRE') {
                    serviceOther.style.display = 'block';
                    document.getElementById('service-autre').setAttribute('required','required');
                } else {
                    serviceOther.style.display = 'none';
                    var el = document.getElementById('service-autre'); if(el) el.removeAttribute('required');
                }
            }
            if (destSelect) destSelect.addEventListener('change', toggleDest);
            if (serviceSelect) serviceSelect.addEventListener('change', toggleService);
            toggleDest(); toggleService();
        })();
    </script>
</body>
</html>

