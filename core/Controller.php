<?php
/**
 * core/Controller.php
 * Contrôleur de base - Tous les contrôleurs héritent de cette classe
 */

abstract class Controller
{
    protected $pdo;
    protected $data = [];
    protected $view = '';
    
    public function __construct()
    {
        $db = Database::getInstance();
        $this->pdo = $db->getConnection();
        session_start();
    }
    
    /**
     * Rendu d'une vue
     */
    protected function render($view, $data = [])
    {
        extract($data);
        require_once __DIR__ . '/../app/Views/layouts/header.php';
        require_once __DIR__ . '/../app/Views/' . $view . '.php';
        require_once __DIR__ . '/../app/Views/layouts/footer.php';
        exit;
    }
    
    /**
     * Redirection
     */
    protected function redirect($url)
    {
        header("Location: $url");
        exit;
    }
    
    /**
     * Réponse JSON
     */
    protected function json($data, $statusCode = 200)
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
    
    /**
     * Vérifie si l'utilisateur est organisateur
     */
    protected function isOrganizer()
    {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'organizer';
    }
    
    /**
     * Vérifie si l'utilisateur est connecté
     */
    protected function isAuthenticated()
    {
        return isset($_SESSION['user_id']);
    }
}