<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAuth();

$courrierId = $_GET['id'] ?? 0;

if (!$courrierId) {
    redirect('../index.php', 'Courrier introuvable.', 'danger');
}

// Récupérer les détails du courrier
$stmt = $pdo->prepare("SELECT c.*, u.prenom, u.nom, u.email 
                       FROM courriers c 
                       LEFT JOIN utilisateurs u ON c.cree_par = u.id 
                       WHERE c.id = ?");
$stmt->execute([$courrierId]);
$courrier = $stmt->fetch();

if (!$courrier) {
    redirect('../index.php', 'Courrier introuvable.', 'danger');
}

// Vérifier les permissions
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

if (!hasAnyRole([ROLE_ADMIN, ROLE_SECRETARIAT])) {
    // Vérifier si l'utilisateur a accès à ce courrier (affecté ou créé par lui)
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM affectations WHERE courrier_id = ? AND utilisateur_id = ?");
    $stmt->execute([$courrierId, $userId]);
    $hasAccess = $stmt->fetch()['count'] > 0;
    
    // Vérifier si l'utilisateur a créé ce courrier
    if (!$hasAccess && $courrier['cree_par'] != $userId && $userRole !== ROLE_RESPONSABLE) {
        redirect('../index.php', 'Accès non autorisé à ce courrier.', 'danger');
    }
}

// Récupérer les pièces jointes
$stmt = $pdo->prepare("SELECT * FROM pieces_jointes WHERE courrier_id = ?");
$stmt->execute([$courrierId]);
$piecesJointes = $stmt->fetchAll();

// Récupérer les affectations
$stmt = $pdo->prepare("SELECT a.*, u.nom, u.prenom, u.email 
                      FROM affectations a 
                      INNER JOIN utilisateurs u ON a.utilisateur_id = u.id 
                      WHERE a.courrier_id = ? 
                      ORDER BY a.date_affectation DESC");
$stmt->execute([$courrierId]);
$affectations = $stmt->fetchAll();

// Récupérer les commentaires
$stmt = $pdo->prepare("SELECT c.*, u.nom, u.prenom 
                      FROM commentaires c 
                      INNER JOIN utilisateurs u ON c.utilisateur_id = u.id 
                      WHERE c.courrier_id = ? 
                      ORDER BY c.date_creation DESC");
$stmt->execute([$courrierId]);
$commentaires = $stmt->fetchAll();

// Récupérer l'historique
$stmt = $pdo->prepare("SELECT h.*, u.nom, u.prenom 
                      FROM historique_actions h 
                      INNER JOIN utilisateurs u ON h.utilisateur_id = u.id 
                      WHERE h.courrier_id = ? 
                      ORDER BY h.date_action DESC");
$stmt->execute([$courrierId]);
$historique = $stmt->fetchAll();

// Ajouter un commentaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_comment') {
    $commentaire = sanitize($_POST['commentaire'] ?? '');
    $interne = isset($_POST['interne']) ? 1 : 0;
    
    if (!empty($commentaire)) {
        $stmt = $pdo->prepare("INSERT INTO commentaires (courrier_id, utilisateur_id, commentaire, interne) VALUES (?, ?, ?, ?)");
        $stmt->execute([$courrierId, $userId, $commentaire, $interne]);
        
        redirect("details.php?id=$courrierId", 'Commentaire ajouté avec succès.', 'success');
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails du courrier - <?php echo APP_NAME; ?></title>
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
                    <h2><i class="bi bi-envelope-open"></i> Détails du courrier</h2>
                    <a href="javascript:history.back()" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Retour
                    </a>
                </div>
                
                <div class="row">
                    <div class="col-md-8">
                        <!-- Informations principales -->
                        <div class="card mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">Informations du courrier</h5>
                            </div>
                            <div class="card-body">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <strong>Numéro :</strong> <?php echo $courrier['numero']; ?>
                                    </div>
                                    <div class="col-md-6">
                                        <strong>Type :</strong> 
                                        <span class="badge bg-<?php 
                                            echo $courrier['type'] === 'entrant' ? 'primary' : 
                                                ($courrier['type'] === 'sortant' ? 'success' : 'info'); 
                                        ?>">
                                            <?php echo ucfirst($courrier['type']); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <strong>Statut :</strong> 
                                        <span class="badge bg-<?php 
                                            echo $courrier['statut'] === 'en_attente' ? 'warning' : 
                                                ($courrier['statut'] === 'en_cours' ? 'info' : 
                                                ($courrier['statut'] === 'traite' ? 'success' : 'secondary')); 
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $courrier['statut'])); ?>
                                        </span>
                                    </div>
                                    <div class="col-md-6">
                                        <strong>Priorité :</strong> 
                                        <span class="badge bg-<?php 
                                            echo $courrier['priorite'] === 'urgente' ? 'danger' : 
                                                ($courrier['priorite'] === 'haute' ? 'warning' : 'secondary'); 
                                        ?>">
                                            <?php echo ucfirst($courrier['priorite']); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <strong>Objet :</strong>
                                    <p><?php echo nl2br(htmlspecialchars($courrier['objet'])); ?></p>
                                </div>
                                <?php if ($courrier['type'] === 'entrant' && $courrier['expediteur']): ?>
                                <div class="mb-3">
                                    <strong>Expéditeur :</strong> <?php echo htmlspecialchars($courrier['expediteur']); ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($courrier['type'] === 'sortant'): ?>
                                <div class="mb-3">
                                    <?php if (!empty($courrier['service'])): ?>
                                        <strong>Service :</strong>
                                        <?php
                                            $s = $courrier['service'];
                                            $serviceMap = [
                                                'DEREG' => 'DEREG',
                                                'dsc' => 'DSC',
                                                'DAF' => 'DAF',
                                                'PPP' => 'PPP'
                                            ];
                                            $displayService = isset($serviceMap[$s]) ? $serviceMap[$s] : $s;
                                            echo ' ' . htmlspecialchars($displayService);
                                        ?>
                                    <?php endif; ?>

                                    <?php if (!empty($courrier['destinataire'])): ?>
                                        <br>
                                        <strong>Destinataire :</strong> <?php echo htmlspecialchars($courrier['destinataire']); ?>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($courrier['date_reception']): ?>
                                <div class="mb-3">
                                    <strong>Date de réception :</strong> <?php echo formatDate($courrier['date_reception'], 'd/m/Y'); ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($courrier['date_envoi']): ?>
                                <div class="mb-3">
                                    <strong>Date d'envoi :</strong> <?php echo formatDate($courrier['date_envoi'], 'd/m/Y'); ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($courrier['mode_envoi']): ?>
                                <div class="mb-3">
                                    <strong>Mode d'envoi :</strong> <?php echo htmlspecialchars($courrier['mode_envoi']); ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($courrier['description']): ?>
                                <div class="mb-3">
                                    <strong>Description :</strong>
                                    <p class="text-muted"><?php echo nl2br(htmlspecialchars($courrier['description'])); ?></p>
                                </div>
                                <?php endif; ?>
                                <div class="mb-3">
                                    <strong>Créé par :</strong> 
                                    <?php echo $courrier['prenom'] . ' ' . $courrier['nom']; ?>
                                    <small class="text-muted">(<?php echo formatDate($courrier['date_creation'], 'd/m/Y H:i'); ?>)</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Pièces jointes -->
                        <?php if (!empty($piecesJointes)): ?>
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-paperclip"></i> Pièces jointes</h5>
                            </div>
                            <div class="card-body">
                                <ul class="list-group">
                                    <?php foreach ($piecesJointes as $pj): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span>
                                            <i class="bi bi-file-earmark"></i> <?php echo htmlspecialchars($pj['nom_fichier']); ?>
                                            <small class="text-muted">(<?php echo number_format($pj['taille'] / 1024, 2); ?> KB)</small>
                                        </span>
                                        <a href="../uploads/courriers/<?php echo $courrierId; ?>/<?php echo basename($pj['chemin_fichier']); ?>" 
                                           class="btn btn-sm btn-outline-primary" download>
                                            <i class="bi bi-download"></i> Télécharger
                                        </a>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Commentaires -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-chat-dots"></i> Commentaires</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($commentaires)): ?>
                                    <p class="text-muted">Aucun commentaire.</p>
                                <?php else: ?>
                                    <?php foreach ($commentaires as $comment): ?>
                                    <div class="border-start border-3 ps-3 mb-3">
                                        <div class="d-flex justify-content-between">
                                            <strong><?php echo $comment['prenom'] . ' ' . $comment['nom']; ?></strong>
                                            <small class="text-muted"><?php echo formatDate($comment['date_creation'], 'd/m/Y H:i'); ?></small>
                                        </div>
                                        <?php if ($comment['interne']): ?>
                                        <span class="badge bg-secondary">Interne</span>
                                        <?php endif; ?>
                                        <p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($comment['commentaire'])); ?></p>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                
                                <hr>
                                <form method="POST">
                                    <input type="hidden" name="action" value="add_comment">
                                    <div class="mb-3">
                                        <textarea class="form-control" name="commentaire" rows="3" placeholder="Ajouter un commentaire..." required></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="interne" id="interne" checked>
                                            <label class="form-check-label" for="interne">
                                                Commentaire interne
                                            </label>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-send"></i> Ajouter un commentaire
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <!-- Affectations -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-people"></i> Affectations</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($affectations)): ?>
                                    <p class="text-muted">Aucune affectation.</p>
                                <?php else: ?>
                                    <?php foreach ($affectations as $aff): ?>
                                    <div class="border-start border-3 ps-3 mb-3">
                                        <strong><?php echo $aff['prenom'] . ' ' . $aff['nom']; ?></strong>
                                        <br>
                                        <small class="text-muted">
                                            Affecté le : <?php echo formatDate($aff['date_affectation'], 'd/m/Y H:i'); ?>
                                        </small>
                                        <br>
                                        <span class="badge bg-<?php 
                                            echo $aff['statut'] === 'en_attente' ? 'warning' : 
                                                ($aff['statut'] === 'en_cours' ? 'info' : 'success'); 
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $aff['statut'])); ?>
                                        </span>
                                        <?php if ($aff['traite_le']): ?>
                                        <br>
                                        <small class="text-success">
                                            Traité le : <?php echo formatDate($aff['traite_le'], 'd/m/Y H:i'); ?>
                                        </small>
                                        <?php endif; ?>
                                        <?php if ($aff['commentaire']): ?>
                                        <p class="mt-2 mb-0 small"><?php echo nl2br(htmlspecialchars($aff['commentaire'])); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Historique -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Historique</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($historique)): ?>
                                    <p class="text-muted">Aucun historique.</p>
                                <?php else: ?>
                                    <div class="timeline">
                                        <?php foreach ($historique as $hist): ?>
                                        <div class="mb-3">
                                            <small class="text-muted"><?php echo formatDate($hist['date_action'], 'd/m/Y H:i'); ?></small>
                                            <br>
                                            <strong><?php echo $hist['prenom'] . ' ' . $hist['nom']; ?></strong>
                                            <br>
                                            <span class="badge bg-secondary"><?php echo ucfirst($hist['action']); ?></span>
                                            <?php if ($hist['description']): ?>
                                            <p class="small mb-0 mt-1"><?php echo htmlspecialchars($hist['description']); ?></p>
                                            <?php endif; ?>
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
</body>
</html>

