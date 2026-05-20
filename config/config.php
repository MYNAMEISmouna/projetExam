<?php
/**
 * config/config.php
 * Constantes globales du projet
 */

// Base de données
define('DB_HOST', 'localhost');
define('DB_NAME', 'eventhub_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// URLs
define('BASE_URL', 'http://localhost/eventhub_mvc/public');
define('ASSETS_URL', BASE_URL . '/assets');

// Chemins
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');

// Email
define('SMTP_HOST', 'sandbox.smtp.mailtrap.io');
define('SMTP_PORT', 2525);
define('SMTP_USER', 'ton_user');
define('SMTP_PASS', 'ton_pass');
define('SMTP_FROM_NAME', 'EventHub Pro');