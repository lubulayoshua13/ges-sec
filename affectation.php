<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAnyRole([ROLE_ADMIN, ROLE_RESPONSABLE, ROLE_SECRETARIAT]);

$message = '';
$error = '';

// Traitement de l'affectation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'affecter') {
    $courrierId = $_POST['courrier_id'] ?? 0;
    $utilisateurId = $_POST['utilisateur_id'] ?? 0;
    $dateLimite = $_POST['date_limite'] ?? null;
    $commentaire = sanitize($_POST['commentaire'] ?? '');
    
    if (empty($courrierId) || empty($utilisateurId)) {
        $error = 'Veuillez sélectionner un courrier et un utilisateur.';
    } else {
        try {
            // Vérifier si l'affectation existe déjà
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM affectations WHERE courrier_id = ? AND utilisateur_id = ? AND statut != 'traite'");
            $stmt->execute([$courrierId, $utilisateurId]);
            $exists = $stmt->fetch()['count'] > 0;
            
            if ($exists) {
                $error = 'Ce courrier est déjà affecté à cet utilisateur.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO affectations (courrier_id, utilisateur_id, date_limite, commentaire) VALUES (?, ?, ?, ?)");
                $stmt->execute([$courrierId, $utilisateurId, $dateLimite, $commentaire]);
                
                // Mettre à jour le statut du courrier
                $stmt = $pdo->prepare("UPDATE courriers SET statut = 'en_attente' WHERE id = ?");
                $stmt->execute([$courrierId]);
                
                // Créer une notification
                $stmt = $pdo->prepare("INSERT INTO notifications (utilisateur_id, courrier_id, type, message) VALUES (?, ?, 'affectation', ?)");
                $courrierNum = $pdo->prepare("SELECT numero, objet FROM courriers WHERE id = ?");
                $courrierNum->execute([$courrierId]);
                $courrierInfo = $courrierNum->fetch();
                $messageNotif = "Nouveau courrier assigné : " . $courrierInfo['numero'] . " - " . $courrierInfo['objet'];
                $stmt->execute([$utilisateurId, $courrierId, $messageNotif]);
                
                // Enregistrer dans l'historique
                $stmt = $pdo->prepare("INSERT INTO historique_actions (courrier_id, utilisateur_id, action, description) VALUES (?, ?, 'affectation', ?)");
                $userName = getUserName($utilisateurId, $pdo);
                $stmt->execute([$courrierId, $_SESSION['user_id'], "Affectation à $userName"]);
                
                $message = 'Courrier affecté avec succès.';
            }
        } catch (Exception $e) {
            $error = "Erreur lors de l'affectation : " . $e->getMessage();
        }
    }
}

// Réaffectation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reaffecter') {
    $affectationId = $_POST['affectation_id'] ?? 0;
    $nouvelUtilisateurId = $_POST['nouvel_utilisateur_id'] ?? 0;
    
    if (empty($affectationId) || empty($nouvelUtilisateurId)) {
        $error = 'Veuillez sélectionner une affectation et un utilisateur.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT courrier_id FROM affectations WHERE id = ?");
            $stmt->execute([$affectationId]);
            $affectation = $stmt->fetch();
            
            if ($affectation) {
                // Mettre à jour l'affectation
                $stmt = $pdo->prepare("UPDATE affectations SET utilisateur_id = ?, statut = 'en_attente', date_affectation = NOW() WHERE id = ?");
                $stmt->execute([$nouvelUtilisateurId, $affectationId]);
                
                // Créer une notification
                $stmt = $pdo->prepare("INSERT INTO notifications (utilisateur_id, courrier_id, type, message) VALUES (?, ?, 'reaffectation', ?)");
                $courrierNum = $pdo->prepare("SELECT numero, objet FROM courriers WHERE id = ?");
                $courrierNum->execute([$affectation['courrier_id']]);
                $courrierInfo = $courrierNum->fetch();
                $messageNotif = "Courrier réaffecté : " . $courrierInfo['numero'] . " - " . $courrierInfo['objet'];
                $stmt->execute([$nouvelUtilisateurId, $affectation['courrier_id'], $messageNotif]);
                
                $message = 'Courrier réaffecté avec succès.';
            }
        } catch (Exception $e) {
            $error = "Erreur lors de la réaffectation : " . $e->getMessage();
        }
    }
}

// Récupérer les courriers disponibles pour affectation
$stmt = $pdo->query("SELECT c.* FROM courriers c 
                    WHERE c.statut IN ('en_attente', 'en_cours') 
                    ORDER BY c.date_creation DESC");
$courriersDisponibles = $stmt->fetchAll();

// Récupérer les utilisateurs actifs (agents et responsables)
$stmt = $pdo->prepare("SELECT id, nom, prenom, email, role, service FROM utilisateurs WHERE actif = 1 AND role IN ('agent', 'responsable') ORDER BY nom, prenom");
$stmt->execute();
$utilisateurs = $stmt->fetchAll();

// Récupérer les affectations en cours
$stmt = $pdo->query("SELECT a.*, c.numero, c.objet, u.nom, u.prenom 
                    FROM affectations a 
                    INNER JOIN courriers c ON a.courrier_id = c.id 
                    INNER JOIN utilisateurs u ON a.utilisateur_id = u.id 
                    WHERE a.statut != 'traite' 
                    ORDER BY a.date_affectation DESC");
$affectationsEnCours = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Affectation des courriers - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4 fade-in">
        <div class="row">
            <div class="col-12">
                <h2><i class="bi bi-person-plus"></i> Affectation des courriers</h2>
                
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
                
                <ul class="nav nav-tabs mb-4" id="affectationTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="nouvelle-tab" data-bs-toggle="tab" data-bs-target="#nouvelle" type="button">
                            <i class="bi bi-plus-circle"></i> Nouvelle affectation
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="reaffectation-tab" data-bs-toggle="tab" data-bs-target="#reaffectation" type="button">
                            <i class="bi bi-arrow-repeat"></i> Réaffectation
                        </button>
                    </li>
                </ul>
                
                <div class="tab-content" id="affectationTabContent">
                    <!-- Nouvelle affectation -->
                    <div class="tab-pane fade show active" id="nouvelle" role="tabpanel">
                        <div class="card">
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="action" value="affecter">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Courrier *</label>
                                            <select class="form-select" name="courrier_id" required>
                                                <option value="">Sélectionner un courrier...</option>
                                                <?php foreach ($courriersDisponibles as $courrier): ?>
                                                <option value="<?php echo $courrier['id']; ?>">
                                                    <?php echo $courrier['numero']; ?> - <?php echo htmlspecialchars($courrier['objet']); ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Utilisateur *</label>
                                            <select class="form-select" name="utilisateur_id" required>
                                                <option value="">Sélectionner un utilisateur...</option>
                                                <?php foreach ($utilisateurs as $user): ?>
                                                <option value="<?php echo $user['id']; ?>">
                                                    <?php echo $user['prenom'] . ' ' . $user['nom']; ?> 
                                                    (<?php echo ucfirst($user['role']); ?>)
                                                    <?php if ($user['service']): ?>
                                                    - <?php echo $user['service']; ?>
                                                    <?php endif; ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Date limite</label>
                                            <input type="date" class="form-control" name="date_limite">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Commentaire</label>
                                            <textarea class="form-control" name="commentaire" rows="2" placeholder="Instructions ou commentaires..."></textarea>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-circle"></i> Affecter
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Réaffectation -->
                    <div class="tab-pane fade" id="reaffectation" role="tabpanel">
                        <div class="card">
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Courrier</th>
                                                <th>Utilisateur actuel</th>
                                                <th>Date d'affectation</th>
                                                <th>Statut</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($affectationsEnCours)): ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted">Aucune affectation en cours.</td>
                                            </tr>
                                            <?php else: ?>
                                            <?php foreach ($affectationsEnCours as $aff): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo $aff['numero']; ?></strong><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($aff['objet']); ?></small>
                                                </td>
                                                <td><?php echo $aff['prenom'] . ' ' . $aff['nom']; ?></td>
                                                <td><?php echo formatDate($aff['date_affectation'], 'd/m/Y H:i'); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $aff['statut'] === 'en_attente' ? 'warning' : 'info'; 
                                                    ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $aff['statut'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#reaffectModal<?php echo $aff['id']; ?>">
                                                        <i class="bi bi-arrow-repeat"></i> Réaffecter
                                                    </button>
                                                </td>
                                            </tr>
                                            
                                            <!-- Modal Réaffectation -->
                                            <div class="modal fade" id="reaffectModal<?php echo $aff['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Réaffecter le courrier</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <form method="POST">
                                                            <input type="hidden" name="action" value="reaffecter">
                                                            <input type="hidden" name="affectation_id" value="<?php echo $aff['id']; ?>">
                                                            <div class="modal-body">
                                                                <p><strong>Courrier :</strong> <?php echo $aff['numero']; ?></p>
                                                                <p><strong>Actuellement affecté à :</strong> <?php echo $aff['prenom'] . ' ' . $aff['nom']; ?></p>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Nouvel utilisateur *</label>
                                                                    <select class="form-select" name="nouvel_utilisateur_id" required>
                                                                        <option value="">Sélectionner...</option>
                                                                        <?php foreach ($utilisateurs as $user): ?>
                                                                        <?php if ($user['id'] != $aff['utilisateur_id']): ?>
                                                                        <option value="<?php echo $user['id']; ?>">
                                                                            <?php echo $user['prenom'] . ' ' . $user['nom']; ?>
                                                                        </option>
                                                                        <?php endif; ?>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                                                                <button type="submit" class="btn btn-primary">Réaffecter</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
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
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

