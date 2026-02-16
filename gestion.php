<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAnyRole([ROLE_ADMIN, ROLE_SECRETARIAT]);

// Récupérer la liste des utilisateurs actifs pour le select destinataire
$stmtUsers = $pdo->prepare("SELECT id, prenom, nom FROM utilisateurs WHERE actif = 1 ORDER BY nom, prenom");
$stmtUsers->execute();
$usersList = $stmtUsers->fetchAll();

$message = '';
$error = '';

// Traitement du formulaire d'ajout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $type = sanitize($_POST['type'] ?? '');
    $objet = sanitize($_POST['objet'] ?? '');
    $expediteur = sanitize($_POST['expediteur'] ?? '');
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
    if (empty($destinataire)) {
        if (isset($_POST['destinataire_autre'])) {
            $destinataire = sanitize($_POST['destinataire_autre'] ?? '');
        } else {
            $destinataire = sanitize($_POST['destinataire'] ?? '');
        }
    }
    $date_reception = $_POST['date_reception'] ?? null;
    $date_envoi = $_POST['date_envoi'] ?? null;
    $mode_envoi = sanitize($_POST['mode_envoi'] ?? '');
    $priorite = sanitize($_POST['priorite'] ?? 'normale');
    $description = sanitize($_POST['description'] ?? '');
    
    if (empty($type) || empty($objet)) {
        $error = 'Le type et l\'objet sont obligatoires.';
    } else {
        try {
            $maxRetries = 3;
            $retryCount = 0;
            $inserted = false;
            
            while ($retryCount < $maxRetries && !$inserted) {
                try {
                    $numero = generateCourrierNumber($type, $pdo);
                    
                    $stmt = $pdo->prepare("INSERT INTO courriers (numero, type, objet, expediteur, destinataire, service, date_reception, date_envoi, mode_envoi, priorite, description, cree_par) 
                                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$numero, $type, $objet, $expediteur, $destinataire, $service, $date_reception, $date_envoi, $mode_envoi, $priorite, $description, $_SESSION['user_id']]);
                    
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
            $stmt->execute([$courrierId, $_SESSION['user_id'], "Création du courrier $numero"]);
            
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
            
            $message = "Courrier créé avec succès (Numéro: $numero)";
        } catch (Exception $e) {
            $error = "Erreur lors de la création : " . $e->getMessage();
        }
    }
}

// Récupérer tous les courriers
$search = $_GET['search'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$statutFilter = $_GET['statut'] ?? '';

$sql = "SELECT c.*, u.prenom, u.nom FROM courriers c LEFT JOIN utilisateurs u ON c.cree_par = u.id WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (c.numero LIKE ? OR c.objet LIKE ? OR c.expediteur LIKE ? OR c.destinataire LIKE ? OR c.service LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
}

if (!empty($typeFilter)) {
    $sql .= " AND c.type = ?";
    $params[] = $typeFilter;
}

if (!empty($statutFilter)) {
    $sql .= " AND c.statut = ?";
    $params[] = $statutFilter;
}

$sql .= " ORDER BY c.date_creation DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$courriers = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des courriers - <?php echo APP_NAME; ?></title>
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
                    <h2><i class="bi bi-envelope"></i> Gestion des courriers</h2>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourrierModal">
                        <i class="bi bi-plus-circle"></i> Nouveau courrier
                    </button>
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
                
                <!-- Filtres -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" placeholder="Numéro, objet, expéditeur, destinataire, service..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="type">
                                    <option value="">Tous les types</option>
                                    <option value="entrant" <?php echo $typeFilter === 'entrant' ? 'selected' : ''; ?>>Entrant</option>
                                    <option value="sortant" <?php echo $typeFilter === 'sortant' ? 'selected' : ''; ?>>Sortant</option>
                                    <option value="interne" <?php echo $typeFilter === 'interne' ? 'selected' : ''; ?>>Interne</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="statut">
                                    <option value="">Tous les statuts</option>
                                    <option value="en_attente" <?php echo $statutFilter === 'en_attente' ? 'selected' : ''; ?>>En attente</option>
                                    <option value="en_cours" <?php echo $statutFilter === 'en_cours' ? 'selected' : ''; ?>>En cours</option>
                                    <option value="traite" <?php echo $statutFilter === 'traite' ? 'selected' : ''; ?>>Traité</option>
                                    <option value="archive" <?php echo $statutFilter === 'archive' ? 'selected' : ''; ?>>Archivé</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-primary w-100">
                                    <i class="bi bi-search"></i> Filtrer
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Liste des courriers -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Numéro</th>
                                        <th>Type</th>
                                        <th>Objet</th>
                                        <th>Expéditeur/Service/Destinataire</th>
                                        <th>Date</th>
                                        <th>Statut</th>
                                        <th>Priorité</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($courriers)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted">Aucun courrier trouvé.</td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($courriers as $courrier): ?>
                                    <tr>
                                        <td><strong><?php echo $courrier['numero']; ?></strong></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $courrier['type'] === 'entrant' ? 'primary' : 
                                                    ($courrier['type'] === 'sortant' ? 'success' : 'info'); 
                                            ?>">
                                                <?php echo ucfirst($courrier['type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($courrier['objet']); ?></td>
                                        <td>
                                            <?php 
                                            if ($courrier['type'] === 'entrant') {
                                                echo htmlspecialchars($courrier['expediteur'] ?? '-');
                                            } elseif ($courrier['type'] === 'sortant') {
                                                if (!empty($courrier['service'])) {
                                                    $s = $courrier['service'];
                                                    $serviceMap = [
                                                        'DEREG' => 'DEREG',
                                                        'dsc' => 'DSC',
                                                        'DAF' => 'DAF',
                                                        'PPP' => 'PPP'
                                                    ];
                                                    $displayService = isset($serviceMap[$s]) ? $serviceMap[$s] : $s;
                                                    echo htmlspecialchars($displayService) . '<br>';
                                                }
                                                echo htmlspecialchars($courrier['destinataire'] ?? '-');
                                            } else {
                                                echo '-';
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo formatDate($courrier['date_reception'] ?? $courrier['date_envoi'] ?? $courrier['date_creation'], 'd/m/Y'); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $courrier['statut'] === 'en_attente' ? 'warning' : 
                                                    ($courrier['statut'] === 'en_cours' ? 'info' : 
                                                    ($courrier['statut'] === 'traite' ? 'success' : 'secondary')); 
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $courrier['statut'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $courrier['priorite'] === 'urgente' ? 'danger' : 
                                                    ($courrier['priorite'] === 'haute' ? 'warning' : 'secondary'); 
                                            ?>">
                                                <?php echo ucfirst($courrier['priorite']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="details.php?id=<?php echo $courrier['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <a href="edit.php?id=<?php echo $courrier['id']; ?>" class="btn btn-sm btn-outline-secondary">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal Ajout courrier -->
    <div class="modal fade" id="addCourrierModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Nouveau courrier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Type de courrier *</label>
                                <select class="form-select" name="type" required>
                                    <option value="">Sélectionner...</option>
                                    <option value="entrant">Entrant</option>
                                    <option value="sortant">Sortant</option>
                                    <option value="interne">Interne</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Priorité</label>
                                <select class="form-select" name="priorite">
                                    <option value="normale">Normale</option>
                                    <option value="basse">Basse</option>
                                    <option value="haute">Haute</option>
                                    <option value="urgente">Urgente</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Objet *</label>
                            <input type="text" class="form-control" name="objet" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Expéditeur</label>
                                <input type="text" class="form-control" name="expediteur" id="expediteur">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Service / Destinataire</label>
                                <div class="row">
                                    <div class="col-md-6">
                                        <select class="form-select" name="service" id="service-select">
                                            <option value="">-- Sélectionnez le service --</option>
                                            <option value="DEREG">DEREG</option>
                                            <option value="dsc">dsc</option>
                                            <option value="DAF">DAF</option>
                                            <option value="PPP">PPP</option>
                                            <option value="AUTRE">Autre (saisir)</option>
                                        </select>
                                        <div class="mt-2" id="service-autre-group" style="display:none;">
                                            <input type="text" class="form-control" name="service_autre" id="service-autre" placeholder="Saisir le service">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <select class="form-select" name="destinataire" id="destinataire-select">
                                            <option value="">-- Sélectionnez un utilisateur --</option>
                                            <?php foreach ($usersList as $u): ?>
                                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['nom'] . ' ' . $u['prenom']); ?></option>
                                            <?php endforeach; ?>
                                            <option value="AUTRE">Autre (saisir)</option>
                                        </select>
                                        <div class="mt-2" id="destinataire-autre-group" style="display:none;">
                                            <input type="text" class="form-control" name="destinataire_autre" id="destinataire-autre" placeholder="Saisir le destinataire">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Date de réception</label>
                                <input type="date" class="form-control" name="date_reception">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Date d'envoi</label>
                                <input type="date" class="form-control" name="date_envoi">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mode d'envoi</label>
                            <input type="text" class="form-control" name="mode_envoi" placeholder="Ex: Email, Poste, Courrier express">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Pièces jointes</label>
                            <input type="file" class="form-control" name="pieces_jointes[]" multiple>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Afficher/masquer les champs selon le type
        document.querySelector('select[name="type"]').addEventListener('change', function() {
            const type = this.value;
            const expediteur = document.getElementById('expediteur').closest('.col-md-6');
            var destContainer = document.getElementById('service-select').closest('.col-md-6');
            
            if (type === 'entrant') {
                expediteur.style.display = 'block';
                destContainer.style.display = 'none';
            } else if (type === 'sortant') {
                expediteur.style.display = 'none';
                destContainer.style.display = 'block';
            } else {
                expediteur.style.display = 'none';
                destContainer.style.display = 'none';
            }
        });
        // Gérer l'affichage des champs 'Autre' dans le modal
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

