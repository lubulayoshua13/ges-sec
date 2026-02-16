<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

requireAuth();

$userId = $_SESSION['user_id'];

// Marquer comme lu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'marquer_lu') {
    $notifId = $_POST['notif_id'] ?? 0;
    $stmt = $pdo->prepare("UPDATE notifications SET lu = 1 WHERE id = ? AND utilisateur_id = ?");
    $stmt->execute([$notifId, $userId]);
    redirect('notifications.php', 'Notification marquée comme lue.', 'success');
}

// Marquer toutes comme lues
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tout_marquer_lu') {
    $stmt = $pdo->prepare("UPDATE notifications SET lu = 1 WHERE utilisateur_id = ? AND lu = 0");
    $stmt->execute([$userId]);
    redirect('notifications.php', 'Toutes les notifications ont été marquées comme lues.', 'success');
}

// Récupérer les notifications
$stmt = $pdo->prepare("SELECT n.*, c.numero, c.objet 
                       FROM notifications n 
                       LEFT JOIN courriers c ON n.courrier_id = c.id 
                       WHERE n.utilisateur_id = ? 
                       ORDER BY n.date_creation DESC");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes notifications - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="bi bi-bell"></i> Mes notifications</h2>
                    <?php if (count($notifications) > 0): ?>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="tout_marquer_lu">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-check-all"></i> Tout marquer comme lu
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
                
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($notifications)): ?>
                            <p class="text-muted text-center">Aucune notification.</p>
                        <?php else: ?>
                            <div class="list-group">
                                <?php foreach ($notifications as $notif): ?>
                                <div class="list-group-item <?php echo !$notif['lu'] ? 'list-group-item-primary' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <div class="d-flex align-items-center mb-2">
                                                <?php if (!$notif['lu']): ?>
                                                <span class="badge bg-primary me-2">Nouveau</span>
                                                <?php endif; ?>
                                                <span class="badge bg-secondary me-2"><?php echo ucfirst($notif['type']); ?></span>
                                                <small class="text-muted"><?php echo formatDate($notif['date_creation'], 'd/m/Y H:i'); ?></small>
                                            </div>
                                            <p class="mb-1"><?php echo htmlspecialchars($notif['message']); ?></p>
                                            <?php if ($notif['courrier_id']): ?>
                                            <a href="../courriers/details.php?id=<?php echo $notif['courrier_id']; ?>" class="btn btn-sm btn-outline-primary mt-2">
                                                <i class="bi bi-eye"></i> Voir le courrier
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!$notif['lu']): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="marquer_lu">
                                            <input type="hidden" name="notif_id" value="<?php echo $notif['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success">
                                                <i class="bi bi-check"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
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
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

