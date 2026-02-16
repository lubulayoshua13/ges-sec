<?php
/**
 * Configuration de l'application de gestion de courrier
 */

// Configuration de la base de données
define('DB_HOST', 'localhost');
define('DB_NAME', 'gestion_courriers');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Configuration de l'application
define('APP_NAME', 'Gestion de Courrier');
define('APP_VERSION', '1.0.0');
define('BASE_URL', 'http://localhost/gestion-courriers/');

// Configuration de sécurité
define('SESSION_LIFETIME', 3600); // 1 heure
define('PASSWORD_MIN_LENGTH', 8);

// Rôles utilisateurs
define('ROLE_ADMIN', 'admin');
define('ROLE_SECRETARIAT', 'secretariat');
define('ROLE_RESPONSABLE', 'responsable');
define('ROLE_AGENT', 'agent');

// Statuts des courriers
define('STATUS_EN_ATTENTE', 'en_attente');
define('STATUS_EN_COURS', 'en_cours');
define('STATUS_TRAITE', 'traite');
define('STATUS_ARCHIVE', 'archive');

// Types de courriers
define('TYPE_ENTRANT', 'entrant');
define('TYPE_SORTANT', 'sortant');
define('TYPE_INTERNE', 'interne');

// Démarrer la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Connexion à la base de données
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    die("Erreur de connexion à la base de données : " . $e->getMessage());
}
?>

