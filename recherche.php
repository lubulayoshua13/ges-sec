<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAuth();

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

// Paramètres de recherche
$search = $_GET['search'] ?? '';
$type = $_GET['type'] ?? '';
$statut = $_GET['statut'] ?? '';
$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';
$priorite = $_GET['priorite'] ?? '';

// Construction de la requête
$sql = "SELECT DISTINCT c.*, u.prenom, u.nom 
        FROM courriers c 
        LEFT JOIN utilisateurs u ON c.cree_par = u.id";

// Si l'utilisateur n'est pas admin/secrétariat, filtrer par ses affectations
if (!hasAnyRole([ROLE_ADMIN, ROLE_SECRETARIAT])) {
    $sql .= " INNER JOIN affectations a ON c.id = a.courrier_id WHERE a.utilisateur_id = ?";
    $params = [$userId];
} else {
    $sql .= " WHERE 1=1";
    $params = [];
}

// Ajout des filtres
if (!empty($search)) {
    $sql .= " AND (c.numero LIKE ? OR c.objet LIKE ? OR c.expediteur LIKE ? OR c.destinataire LIKE ? OR c.service LIKE ? OR c.description LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
}

if (!empty($type)) {
    $sql .= " AND c.type = ?";
    $params[] = $type;
}

if (!empty($statut)) {
    $sql .= " AND c.statut = ?";
    $params[] = $statut;
}

if (!empty($priorite)) {
    $sql .= " AND c.priorite = ?";
    $params[] = $priorite;
}

if (!empty($dateDebut)) {
    $sql .= " AND DATE(c.date_creation) >= ?";
    $params[] = $dateDebut;
}

if (!empty($dateFin)) {
    $sql .= " AND DATE(c.date_creation) <= ?";
    $params[] = $dateFin;
}

$sql .= " ORDER BY c.date_creation DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$resultats = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recherche - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4 fade-in">
        <div class="row">
            <div class="col-12">
                <h2><i class="bi bi-search"></i> Recherche de courriers</h2>
                
                <!-- Formulaire de recherche -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Recherche textuelle</label>
                                <input type="text" class="form-control" name="search" 
                                       placeholder="Numéro, objet, expéditeur, destinataire, service..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Type</label>
                                <select class="form-select" name="type">
                                    <option value="">Tous</option>
                                    <option value="entrant" <?php echo $type === 'entrant' ? 'selected' : ''; ?>>Entrant</option>
                                    <option value="sortant" <?php echo $type === 'sortant' ? 'selected' : ''; ?>>Sortant</option>
                                    <option value="interne" <?php echo $type === 'interne' ? 'selected' : ''; ?>>Interne</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Statut</label>
                                <select class="form-select" name="statut">
                                    <option value="">Tous</option>
                                    <option value="en_attente" <?php echo $statut === 'en_attente' ? 'selected' : ''; ?>>En attente</option>
                                    <option value="en_cours" <?php echo $statut === 'en_cours' ? 'selected' : ''; ?>>En cours</option>
                                    <option value="traite" <?php echo $statut === 'traite' ? 'selected' : ''; ?>>Traité</option>
                                    <option value="archive" <?php echo $statut === 'archive' ? 'selected' : ''; ?>>Archivé</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Priorité</label>
                                <select class="form-select" name="priorite">
                                    <option value="">Toutes</option>
                                    <option value="basse" <?php echo $priorite === 'basse' ? 'selected' : ''; ?>>Basse</option>
                                    <option value="normale" <?php echo $priorite === 'normale' ? 'selected' : ''; ?>>Normale</option>
                                    <option value="haute" <?php echo $priorite === 'haute' ? 'selected' : ''; ?>>Haute</option>
                                    <option value="urgente" <?php echo $priorite === 'urgente' ? 'selected' : ''; ?>>Urgente</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Date début</label>
                                <input type="date" class="form-control" name="date_debut" value="<?php echo htmlspecialchars($dateDebut); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Date fin</label>
                                <input type="date" class="form-control" name="date_fin" value="<?php echo htmlspecialchars($dateFin); ?>">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-search"></i> Rechercher
                                </button>
                                <a href="recherche.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-x-circle"></i> Réinitialiser
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Résultats -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            Résultats de la recherche 
                            <span class="badge bg-primary"><?php echo count($resultats); ?></span>
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($resultats)): ?>
                            <p class="text-muted text-center">Aucun résultat trouvé.</p>
                        <?php else: ?>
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
                                        <?php foreach ($resultats as $courrier): ?>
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
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

