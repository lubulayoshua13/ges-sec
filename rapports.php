<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireRole(ROLE_ADMIN);

// Paramètres de période
$dateDebut = $_GET['date_debut'] ?? date('Y-m-01'); // Début du mois
$dateFin = $_GET['date_fin'] ?? date('Y-m-d'); // Aujourd'hui

// Statistiques générales
$stmt = $pdo->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN type = 'entrant' THEN 1 ELSE 0 END) as entrants,
    SUM(CASE WHEN type = 'sortant' THEN 1 ELSE 0 END) as sortants,
    SUM(CASE WHEN type = 'interne' THEN 1 ELSE 0 END) as internes,
    SUM(CASE WHEN statut = 'en_attente' THEN 1 ELSE 0 END) as en_attente,
    SUM(CASE WHEN statut = 'en_cours' THEN 1 ELSE 0 END) as en_cours,
    SUM(CASE WHEN statut = 'traite' THEN 1 ELSE 0 END) as traites,
    SUM(CASE WHEN statut = 'archive' THEN 1 ELSE 0 END) as archives
    FROM courriers 
    WHERE DATE(date_creation) BETWEEN ? AND ?");
$stmt->execute([$dateDebut, $dateFin]);
$stats = $stmt->fetch();

// Courriers par service (via affectations)
$stmt = $pdo->prepare("SELECT u.service, COUNT(DISTINCT a.courrier_id) as nombre
                       FROM affectations a
                       INNER JOIN utilisateurs u ON a.utilisateur_id = u.id
                       INNER JOIN courriers c ON a.courrier_id = c.id
                       WHERE DATE(c.date_creation) BETWEEN ? AND ?
                       AND u.service IS NOT NULL
                       GROUP BY u.service
                       ORDER BY nombre DESC");
$stmt->execute([$dateDebut, $dateFin]);
$parService = $stmt->fetchAll();

// Courriers par utilisateur
$stmt = $pdo->prepare("SELECT u.nom, u.prenom, 
                       COUNT(a.id) as total_affectes,
                       SUM(CASE WHEN a.statut = 'traite' THEN 1 ELSE 0 END) as traites
                       FROM affectations a
                       INNER JOIN utilisateurs u ON a.utilisateur_id = u.id
                       INNER JOIN courriers c ON a.courrier_id = c.id
                       WHERE DATE(c.date_creation) BETWEEN ? AND ?
                       GROUP BY u.id, u.nom, u.prenom
                       ORDER BY total_affectes DESC");
$stmt->execute([$dateDebut, $dateFin]);
$parUtilisateur = $stmt->fetchAll();

// Temps moyen de traitement
$stmt = $pdo->prepare("SELECT AVG(DATEDIFF(a.traite_le, a.date_affectation)) as temps_moyen
                       FROM affectations a
                       INNER JOIN courriers c ON a.courrier_id = c.id
                       WHERE a.statut = 'traite' 
                       AND a.traite_le IS NOT NULL
                       AND DATE(c.date_creation) BETWEEN ? AND ?");
$stmt->execute([$dateDebut, $dateFin]);
$tempsMoyen = $stmt->fetch()['temps_moyen'] ?? 0;

// Courriers par priorité
$stmt = $pdo->prepare("SELECT priorite, COUNT(*) as nombre
                       FROM courriers
                       WHERE DATE(date_creation) BETWEEN ? AND ?
                       GROUP BY priorite
                       ORDER BY 
                       CASE priorite
                           WHEN 'urgente' THEN 1
                           WHEN 'haute' THEN 2
                           WHEN 'normale' THEN 3
                           WHEN 'basse' THEN 4
                       END");
$stmt->execute([$dateDebut, $dateFin]);
$parPriorite = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports et statistiques - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../includes/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4 fade-in">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="bi bi-graph-up"></i> Rapports et statistiques</h2>
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-success dropdown-toggle" data-bs-toggle="dropdown">
                            <i class="bi bi-download"></i> Télécharger le rapport
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="export.php?format=excel&date_debut=<?php echo urlencode($dateDebut); ?>&date_fin=<?php echo urlencode($dateFin); ?>">
                                <i class="bi bi-file-earmark-spreadsheet"></i> Excel (CSV)
                            </a></li>
                            <li><a class="dropdown-item" href="export.php?format=pdf&date_debut=<?php echo urlencode($dateDebut); ?>&date_fin=<?php echo urlencode($dateFin); ?>">
                                <i class="bi bi-file-pdf"></i> PDF
                            </a></li>
                            <li><a class="dropdown-item" href="export.php?format=doc&date_debut=<?php echo urlencode($dateDebut); ?>&date_fin=<?php echo urlencode($dateFin); ?>">
                                <i class="bi bi-file-word"></i> Word (DOC)
                            </a></li>
                            <li><a class="dropdown-item" href="export.php?format=image&date_debut=<?php echo urlencode($dateDebut); ?>&date_fin=<?php echo urlencode($dateFin); ?>">
                                <i class="bi bi-file-image"></i> Image (PNG)
                            </a></li>
                        </ul>
                    </div>
                </div>
                
                <!-- Filtre de période -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Date début</label>
                                <input type="date" class="form-control" name="date_debut" value="<?php echo $dateDebut; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Date fin</label>
                                <input type="date" class="form-control" name="date_fin" value="<?php echo $dateFin; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">&nbsp;</label>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-filter"></i> Filtrer
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Statistiques générales -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <div class="card border-primary h-100">
                            <div class="card-body text-center">
                                <h5 class="text-muted">Total courriers</h5>
                                <h2 class="text-primary"><?php echo $stats['total']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card border-info h-100">
                            <div class="card-body text-center">
                                <h5 class="text-muted">Traités</h5>
                                <h2 class="text-info"><?php echo $stats['traites']; ?></h2>
                                <small class="text-muted">
                                    <?php echo $stats['total'] > 0 ? round(($stats['traites'] / $stats['total']) * 100, 1) : 0; ?>%
                                </small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card border-warning h-100">
                            <div class="card-body text-center">
                                <h5 class="text-muted">En attente</h5>
                                <h2 class="text-warning"><?php echo $stats['en_attente']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card border-success h-100">
                            <div class="card-body text-center">
                                <h5 class="text-muted">Temps moyen</h5>
                                <h2 class="text-success"><?php echo round($tempsMoyen, 1); ?></h2>
                                <small class="text-muted">jours</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <!-- Répartition par type -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Répartition par type</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="typeChart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Répartition par statut -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Répartition par statut</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="statutChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <!-- Courriers par service -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Courriers par service</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($parService)): ?>
                                    <p class="text-muted">Aucune donnée disponible.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Service</th>
                                                    <th>Nombre</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($parService as $service): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($service['service']); ?></td>
                                                    <td><strong><?php echo $service['nombre']; ?></strong></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Performance par utilisateur -->
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Performance par utilisateur</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($parUtilisateur)): ?>
                                    <p class="text-muted">Aucune donnée disponible.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Utilisateur</th>
                                                    <th>Affectés</th>
                                                    <th>Traités</th>
                                                    <th>Taux</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($parUtilisateur as $user): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($user['prenom'] . ' ' . $user['nom']); ?></td>
                                                    <td><?php echo $user['total_affectes']; ?></td>
                                                    <td><?php echo $user['traites']; ?></td>
                                                    <td>
                                                        <?php 
                                                        $taux = $user['total_affectes'] > 0 ? round(($user['traites'] / $user['total_affectes']) * 100, 1) : 0;
                                                        $color = $taux >= 80 ? 'success' : ($taux >= 50 ? 'warning' : 'danger');
                                                        ?>
                                                        <span class="badge bg-<?php echo $color; ?>"><?php echo $taux; ?>%</span>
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
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Graphique par type
        const typeCtx = document.getElementById('typeChart').getContext('2d');
        new Chart(typeCtx, {
            type: 'doughnut',
            data: {
                labels: ['Entrants', 'Sortants', 'Internes'],
                datasets: [{
                    data: [<?php echo $stats['entrants']; ?>, <?php echo $stats['sortants']; ?>, <?php echo $stats['internes']; ?>],
                    backgroundColor: ['#0d6efd', '#198754', '#0dcaf0']
                }]
            }
        });
        
        // Graphique par statut
        const statutCtx = document.getElementById('statutChart').getContext('2d');
        new Chart(statutCtx, {
            type: 'bar',
            data: {
                labels: ['En attente', 'En cours', 'Traités', 'Archivés'],
                datasets: [{
                    label: 'Nombre de courriers',
                    data: [<?php echo $stats['en_attente']; ?>, <?php echo $stats['en_cours']; ?>, <?php echo $stats['traites']; ?>, <?php echo $stats['archives']; ?>],
                    backgroundColor: ['#ffc107', '#0dcaf0', '#198754', '#6c757d']
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    </script>
</body>
</html>

