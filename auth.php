<?php
/**
 * Gestion de l'authentification
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

/**
 * Vérifie l'authentification et redirige si nécessaire
 */
function requireAuth() {
    if (!isLoggedIn()) {
        redirect('login.php', 'Veuillez vous connecter pour accéder à cette page.', 'warning');
    }
}

/**
 * Vérifie le rôle et redirige si nécessaire
 */
function requireRole($role) {
    requireAuth();
    if (!hasRole($role)) {
        redirect('index.php', 'Accès non autorisé.', 'danger');
    }
}

/**
 * Vérifie l'un des rôles et redirige si nécessaire
 */
function requireAnyRole($roles) {
    requireAuth();
    if (!hasAnyRole($roles)) {
        redirect('index.php', 'Accès non autorisé.', 'danger');
    }
}

/**
 * Connexion d'un utilisateur
 */
function login($email, $password, $pdo) {
    $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE email = ? AND actif = 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user && verifyPassword($password, $user['mot_de_passe'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_nom'] = $user['nom'];
        $_SESSION['user_prenom'] = $user['prenom'];
        $_SESSION['user_role'] = $user['role'];
        
        // Enregistrer la connexion dans l'historique
        $stmt = $pdo->prepare("INSERT INTO journal_connexions (utilisateur_id, date_connexion, ip) VALUES (?, NOW(), ?)");
        $stmt->execute([$user['id'], $_SERVER['REMOTE_ADDR'] ?? '']);
        
        return true;
    }
    
    return false;
}

/**
 * Déconnexion d'un utilisateur
 */
function logout() {
    $_SESSION = array();
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
    session_destroy();
}
?>

