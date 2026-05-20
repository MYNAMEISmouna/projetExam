<?php
/**
 * core/Router.php
 * Routeur - Dispatch les requêtes vers les contrôleurs
 */

class Router
{
    private $routes = [];
    
    public function add($method, $path, $controller, $action)
    {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'controller' => $controller,
            'action' => $action
        ];
    }
    
    public function dispatch($uri, $method)
    {
        // Nettoyer l'URI
        $uri = parse_url($uri, PHP_URL_PATH);
        $uri = str_replace('/eventhub_mvc/public', '', $uri);
        $uri = $uri ?: '/';
        
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['path'] === $uri) {
                $controllerName = $route['controller'];
                $actionName = $route['action'];
                
                require_once __DIR__ . "/../app/Controllers/{$controllerName}.php";
                $controller = new $controllerName();
                $controller->$actionName();
                return;
            }
        }
        
        // Route non trouvée
        http_response_code(404);
        echo "404 - Page non trouvée";
    }
}