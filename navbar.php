<?php
// Barre de navigation commune
if (!isset($pdo)) {
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/auth.php';
    requireAuth();
}
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container-fluid">
        <a class="navbar-brand" href="../index.php">
            <i class="bi bi-envelope-paper"></i> <?php echo APP_NAME; ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <span class="navbar-text text-white me-3">
                        <i class="bi bi-person-circle"></i> 
                        <?php echo $_SESSION['user_prenom'] . ' ' . $_SESSION['user_nom']; ?>
                        <span class="badge bg-light text-dark ms-2"><?php echo ucfirst($_SESSION['user_role']); ?></span>
                    </span>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="../index.php">
                        <i class="bi bi-house"></i> Accueil
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="../logout.php">
                        <i class="bi bi-box-arrow-right"></i> Déconnexion
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

