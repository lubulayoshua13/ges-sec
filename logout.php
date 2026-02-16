<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

logout();
redirect('login.php', 'Vous avez été déconnecté avec succès.', 'success');
?>

