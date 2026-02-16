<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

requireAuth();

// Récupérer les statistiques pour le tableau de bord
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

// Statistiques selon le rôle
if ($userRole === ROLE_ADMIN) {
    // Admin voit tout
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM courriers");
    $totalCourriers = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM courriers WHERE statut = 'en_attente'");
    $enAttente = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM courriers WHERE statut = 'en_cours'");
    $enCours = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM utilisateurs WHERE actif = 1");
    $totalUsers = $stmt->fetch()['total'];
} elseif ($userRole === ROLE_SECRETARIAT) {
    // Secrétariat voit tous les courriers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM courriers");
    $totalCourriers = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM courriers WHERE statut = 'en_attente'");
    $enAttente = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM courriers WHERE statut = 'en_cours'");
    $enCours = $stmt->fetch()['total'];
    
    $totalUsers = 0;
} else {
    // Agent et Responsable voient leurs courriers
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM affectations WHERE utilisateur_id = ?");
    $stmt->execute([$userId]);
    $totalCourriers = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM affectations WHERE utilisateur_id = ? AND statut = 'en_attente'");
    $stmt->execute([$userId]);
    $enAttente = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM affectations WHERE utilisateur_id = ? AND statut = 'en_cours'");
    $stmt->execute([$userId]);
    $enCours = $stmt->fetch()['total'];
    
    $totalUsers = 0;
}

// Récupérer les courriers récents
if ($userRole === ROLE_ADMIN || $userRole === ROLE_SECRETARIAT) {
    $stmt = $pdo->query("SELECT c.*, u.prenom, u.nom 
                         FROM courriers c 
                         LEFT JOIN utilisateurs u ON c.cree_par = u.id 
                         ORDER BY c.date_creation DESC 
                         LIMIT 10");
} else {
    $stmt = $pdo->prepare("SELECT c.*, a.statut as affectation_statut, a.date_affectation
                          FROM courriers c
                          INNER JOIN affectations a ON c.id = a.courrier_id
                          WHERE a.utilisateur_id = ?
                          ORDER BY a.date_affectation DESC
                          LIMIT 10");
    $stmt->execute([$userId]);
}
$recentCourriers = $stmt->fetchAll();

// Récupérer les notifications non lues
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM notifications WHERE utilisateur_id = ? AND lu = 0");
$stmt->execute([$userId]);
$notificationsCount = $stmt->fetch()['total'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="includes/style.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 sidebar p-0">
                <div class="p-3">
                    <h4 class="mb-4">
                        <i class="bi bi-envelope-paper"></i> <?php echo APP_NAME; ?>
                    </h4>
                    <p class="text-white-50 small mb-3">
                        <i class="bi bi-person-circle"></i> 
                        <?php echo $_SESSION['user_prenom'] . ' ' . $_SESSION['user_nom']; ?>
                        <br>
                        <span class="badge bg-light text-dark"><?php echo ucfirst($userRole); ?></span>
                    </p>
                </div>
                
                <ul class="nav flex-column px-3">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">
                            <i class="bi bi-speedometer2"></i> Tableau de bord
                        </a>
                    </li>
                    <?php if (hasAnyRole([ROLE_ADMIN, ROLE_SECRETARIAT])): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="courriers/gestion.php">
                            <i class="bi bi-envelope"></i> Gestion des courriers
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link" href="user/mes-courriers.php">
                            <i class="bi bi-inbox"></i> Mes courriers
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="user/envoyer-courrier.php">
                            <i class="bi bi-send"></i> Envoyer un courrier
                        </a>
                    </li>
                    <?php if (hasAnyRole([ROLE_ADMIN, ROLE_RESPONSABLE])): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="courriers/affectation.php">
                            <i class="bi bi-person-plus"></i> Affectation
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link" href="courriers/recherche.php">
                            <i class="bi bi-search"></i> Recherche
                        </a>
                    </li>
                    <?php if (hasRole(ROLE_ADMIN)): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="admin/utilisateurs.php">
                            <i class="bi bi-people"></i> Utilisateurs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admin/rapports.php">
                            <i class="bi bi-graph-up"></i> Rapports
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item mt-3">
                        <a class="nav-link" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Déconnexion
                        </a>
                    </li>
                </ul>
            </nav>
            
            <!-- Main content -->
            <main class="col-md-9 col-lg-10 ms-sm-auto px-md-4 py-4">
                <?php
                $flash = getFlashMessage();
                if ($flash):
                ?>
                <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show" role="alert">
                    <?php echo $flash['message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="bi bi-speedometer2"></i> Tableau de bord</h2>
                    <?php if ($notificationsCount > 0): ?>
                    <a href="user/notifications.php" class="btn btn-outline-primary position-relative">
                        <i class="bi bi-bell"></i> Notifications
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                            <?php echo $notificationsCount; ?>
                        </span>
                    </a>
                    <?php endif; ?>
                </div>
                
                <!-- Statistiques -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card primary h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">Total courriers</h5>
                                <h2 class="mb-0"><?php echo $totalCourriers; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card warning h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">En attente</h5>
                                <h2 class="mb-0"><?php echo $enAttente; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card info h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">En cours</h5>
                                <h2 class="mb-0"><?php echo $enCours; ?></h2>
                            </div>
                        </div>
                    </div>
                    <?php if ($totalUsers > 0): ?>
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card success h-100">
                            <div class="card-body">
                                <h5 class="card-title text-muted">Utilisateurs</h5>
                                <h2 class="mb-0"><?php echo $totalUsers; ?></h2>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Courriers récents -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-clock-history"></i> Courriers récents</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recentCourriers)): ?>
                            <p class="text-muted">Aucun courrier récent.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Numéro</th>
                                            <th>Type</th>
                                            <th>Objet</th>
                                            <th>Statut</th>
                                            <th>Date</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentCourriers as $courrier): ?>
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
                                                <span class="badge bg-<?php 
                                                    echo $courrier['statut'] === 'en_attente' ? 'warning' : 
                                                        ($courrier['statut'] === 'en_cours' ? 'info' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $courrier['statut'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo formatDate($courrier['date_creation'], 'd/m/Y'); ?></td>
                                            <td>
                                                <a href="courriers/details.php?id=<?php echo $courrier['id']; ?>" class="btn btn-sm btn-outline-primary">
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
            </main>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

