<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAuth();

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $affectationId = $_POST['affectation_id'] ?? 0;
    
    if ($action === 'accepter') {
        $stmt = $pdo->prepare("UPDATE affectations SET statut = 'en_cours' WHERE id = ? AND utilisateur_id = ?");
        $stmt->execute([$affectationId, $userId]);
        
        // Mettre à jour le statut du courrier
        $stmt = $pdo->prepare("UPDATE courriers c 
                               INNER JOIN affectations a ON c.id = a.courrier_id 
                               SET c.statut = 'en_cours' 
                               WHERE a.id = ?");
        $stmt->execute([$affectationId]);
        
        redirect('mes-courriers.php', 'Courrier accepté et en cours de traitement.', 'success');
    } elseif ($action === 'traiter') {
        $commentaire = sanitize($_POST['commentaire'] ?? '');
        
        $stmt = $pdo->prepare("UPDATE affectations SET statut = 'traite', traite_le = NOW(), commentaire = ? WHERE id = ? AND utilisateur_id = ?");
        $stmt->execute([$commentaire, $affectationId, $userId]);
        
        // Vérifier si tous les courriers sont traités
        $stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN statut = 'traite' THEN 1 ELSE 0 END) as traites 
                              FROM affectations WHERE courrier_id = (SELECT courrier_id FROM affectations WHERE id = ?)");
        $stmt->execute([$affectationId]);
        $result = $stmt->fetch();
        
        if ($result['total'] == $result['traites']) {
            $stmt = $pdo->prepare("UPDATE courriers SET statut = 'traite' WHERE id = (SELECT courrier_id FROM affectations WHERE id = ?)");
            $stmt->execute([$affectationId]);
        }
        
        redirect('mes-courriers.php', 'Courrier marqué comme traité.', 'success');
    }
}

// Filtre par statut
$statutFilter = $_GET['statut'] ?? '';

$sql = "SELECT a.*, c.numero, c.type, c.objet, c.expediteur, c.destinataire, c.date_reception, c.date_envoi, c.priorite, c.statut as courrier_statut
        FROM affectations a
        INNER JOIN courriers c ON a.courrier_id = c.id
        WHERE a.utilisateur_id = ?";

$params = [$userId];

if (!empty($statutFilter)) {
    $sql .= " AND a.statut = ?";
    $params[] = $statutFilter;
}

$sql .= " ORDER BY a.date_affectation DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$mesCourriers = $stmt->fetchAll();

// Statistiques personnelles
$stmt = $pdo->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN statut = 'en_attente' THEN 1 ELSE 0 END) as en_attente,
    SUM(CASE WHEN statut = 'en_cours' THEN 1 ELSE 0 END) as en_cours,
    SUM(CASE WHEN statut = 'traite' THEN 1 ELSE 0 END) as traites
    FROM affectations WHERE utilisateur_id = ?");
$stmt->execute([$userId]);
$stats = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes courriers - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4 fade-in">
        <div class="row">
            <div class="col-12">
                <h2><i class="bi bi-inbox"></i> Mon espace de travail</h2>
                
                <!-- Statistiques personnelles -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <div class="card border-primary h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">Total</h5>
                                <h2 class="mb-0 text-primary"><?php echo $stats['total']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card border-warning h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">En attente</h5>
                                <h2 class="mb-0 text-warning"><?php echo $stats['en_attente']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card border-info h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">En cours</h5>
                                <h2 class="mb-0 text-info"><?php echo $stats['en_cours']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card border-success h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">Traités</h5>
                                <h2 class="mb-0 text-success"><?php echo $stats['traites']; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filtres -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <select class="form-select" name="statut">
                                    <option value="">Tous les statuts</option>
                                    <option value="en_attente" <?php echo $statutFilter === 'en_attente' ? 'selected' : ''; ?>>En attente</option>
                                    <option value="en_cours" <?php echo $statutFilter === 'en_cours' ? 'selected' : ''; ?>>En cours</option>
                                    <option value="traite" <?php echo $statutFilter === 'traite' ? 'selected' : ''; ?>>Traités</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-primary w-100">
                                    <i class="bi bi-filter"></i> Filtrer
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
                                        <th>Date d'affectation</th>
                                        <th>Date limite</th>
                                        <th>Statut</th>
                                        <th>Priorité</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($mesCourriers)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted">Aucun courrier assigné.</td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($mesCourriers as $affectation): ?>
                                    <tr>
                                        <td><strong><?php echo $affectation['numero']; ?></strong></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $affectation['type'] === 'entrant' ? 'primary' : 
                                                    ($affectation['type'] === 'sortant' ? 'success' : 'info'); 
                                            ?>">
                                                <?php echo ucfirst($affectation['type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($affectation['objet']); ?></td>
                                        <td><?php echo formatDate($affectation['date_affectation'], 'd/m/Y H:i'); ?></td>
                                        <td>
                                            <?php 
                                            if ($affectation['date_limite']) {
                                                $days = daysBetween(date('Y-m-d'), $affectation['date_limite']);
                                                $class = $days < 0 ? 'text-danger' : ($days <= 2 ? 'text-warning' : 'text-muted');
                                                echo '<span class="' . $class . '">' . formatDate($affectation['date_limite'], 'd/m/Y') . '</span>';
                                            } else {
                                                echo '-';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $affectation['statut'] === 'en_attente' ? 'warning' : 
                                                    ($affectation['statut'] === 'en_cours' ? 'info' : 'success'); 
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $affectation['statut'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $affectation['priorite'] === 'urgente' ? 'danger' : 
                                                    ($affectation['priorite'] === 'haute' ? 'warning' : 'secondary'); 
                                            ?>">
                                                <?php echo ucfirst($affectation['priorite']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="../courriers/details.php?id=<?php echo $affectation['courrier_id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <?php if ($affectation['statut'] === 'en_attente'): ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Accepter ce courrier ?');">
                                                <input type="hidden" name="action" value="accepter">
                                                <input type="hidden" name="affectation_id" value="<?php echo $affectation['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success">
                                                    <i class="bi bi-check-circle"></i>
                                                </button>
                                            </form>
                                            <?php elseif ($affectation['statut'] === 'en_cours'): ?>
                                            <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#traiterModal<?php echo $affectation['id']; ?>">
                                                <i class="bi bi-check2-all"></i>
                                            </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    
                                    <!-- Modal Traiter -->
                                    <?php if ($affectation['statut'] === 'en_cours'): ?>
                                    <div class="modal fade" id="traiterModal<?php echo $affectation['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Marquer comme traité</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="traiter">
                                                    <input type="hidden" name="affectation_id" value="<?php echo $affectation['id']; ?>">
                                                    <div class="modal-body">
                                                        <div class="mb-3">
                                                            <label class="form-label">Commentaire (optionnel)</label>
                                                            <textarea class="form-control" name="commentaire" rows="3" placeholder="Ajouter un commentaire sur le traitement..."></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                                                        <button type="submit" class="btn btn-success">Marquer comme traité</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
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
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

