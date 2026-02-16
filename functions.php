<?php
/**
 * Fonctions utilitaires de l'application
 */

/**
 * Vérifie si l'utilisateur est connecté
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Vérifie si l'utilisateur a un rôle spécifique
 */
function hasRole($role) {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Vérifie si l'utilisateur a l'un des rôles spécifiés
 */
function hasAnyRole($roles) {
    if (!isLoggedIn()) return false;
    return in_array($_SESSION['user_role'], $roles);
}

/**
 * Redirige vers une page avec un message
 */
function redirect($url, $message = null, $type = 'info') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header("Location: " . $url);
    exit();
}

/**
 * Affiche et supprime le message flash
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'info';
        unset($_SESSION['flash_message']);
        unset($_SESSION['flash_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

/**
 * Hash un mot de passe
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}

/**
 * Vérifie un mot de passe
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Nettoie les données d'entrée
 */
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Génère un numéro unique pour un courrier
 */
function generateCourrierNumber($type, $pdo) {
    $prefix = '';
    switch ($type) {
        case TYPE_ENTRANT:
            $prefix = 'ENT';
            break;
        case TYPE_SORTANT:
            $prefix = 'SOR';
            break;
        case TYPE_INTERNE:
            $prefix = 'INT';
            break;
    }
    
    $year = date('Y');
    
    // Récupérer le dernier numéro utilisé pour ce type et cette année
    $stmt = $pdo->prepare("SELECT numero FROM courriers WHERE type = ? AND YEAR(date_creation) = ? ORDER BY numero DESC LIMIT 1");
    $stmt->execute([$type, $year]);
    $lastCourrier = $stmt->fetch();
    
    if ($lastCourrier) {
        // Extraire le numéro séquentiel du dernier courrier
        $parts = explode('-', $lastCourrier['numero']);
        $lastNumber = intval(end($parts));
        $nextNumber = $lastNumber + 1;
    } else {
        // Premier courrier de l'année
        $nextNumber = 1;
    }
    
    // Vérifier l'unicité et incrémenter si nécessaire
    $maxAttempts = 100;
    $attempt = 0;
    
    do {
        $number = str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
        $numero = $prefix . '-' . $year . '-' . $number;
        
        // Vérifier si ce numéro existe déjà
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM courriers WHERE numero = ?");
        $stmt->execute([$numero]);
        $exists = $stmt->fetch()['count'] > 0;
        
        if (!$exists) {
            return $numero;
        }
        
        $nextNumber++;
        $attempt++;
    } while ($attempt < $maxAttempts);
    
    // En cas d'échec après plusieurs tentatives, utiliser un timestamp
    return $prefix . '-' . $year . '-' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT) . '-' . time();
}

/**
 * Formate une date pour l'affichage
 */
function formatDate($date, $format = 'd/m/Y H:i') {
    if (empty($date)) return '';
    $dateObj = new DateTime($date);
    return $dateObj->format($format);
}

/**
 * Calcule le nombre de jours entre deux dates
 */
function daysBetween($date1, $date2) {
    $d1 = new DateTime($date1);
    $d2 = new DateTime($date2);
    $diff = $d1->diff($d2);
    return $diff->days;
}

/**
 * Récupère le nom d'un utilisateur par son ID
 */
function getUserName($userId, $pdo) {
    $stmt = $pdo->prepare("SELECT nom, prenom FROM utilisateurs WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    return $user ? $user['prenom'] . ' ' . $user['nom'] : 'Utilisateur inconnu';
}

/**
 * Récupère tous les utilisateurs actifs
 */
function getActiveUsers($pdo, $role = null) {
    $sql = "SELECT id, nom, prenom, email, role FROM utilisateurs WHERE actif = 1";
    if ($role) {
        $sql .= " AND role = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$role]);
    } else {
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    }
    return $stmt->fetchAll();
}

/**
 * Vérifie si un fichier est une image
 */
function isImage($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
}

/**
 * Upload un fichier
 */
function uploadFile($file, $destination) {
    if (!file_exists($destination)) {
        mkdir($destination, 0777, true);
    }
    
    $filename = uniqid() . '_' . basename($file['name']);
    $target = $destination . '/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $target)) {
        return $filename;
    }
    return false;
}

/**
 * Supprime un fichier
 */
function deleteFile($filepath) {
    if (file_exists($filepath)) {
        return unlink($filepath);
    }
    return false;
}
?>

