<?php
session_start();
require_once __DIR__ . '/../config/db.php';

$error = '';
$debug = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    $debug .= "Email saisi: " . $email . "<br>";
    $debug .= "Mot de passe saisi: " . $password . "<br>";
    
    if ($email && $password) {
        try {
            $pdo = getDB();
            
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();
            
            $debug .= "Utilisateur trouvé: " . ($user ? 'OUI' : 'NON') . "<br>";
            
            if ($user) {
                $debug .= "ID: " . $user['id'] . "<br>";
                $debug .= "Nom: " . $user['name'] . "<br>";
                $debug .= "Role: " . $user['role'] . "<br>";
                
                // Vérification du mot de passe
                $passwordValid = password_verify($password, $user['password']);
                $debug .= "Mot de passe valide: " . ($passwordValid ? 'OUI' : 'NON') . "<br>";
                
                if ($passwordValid) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    
                    $debug .= "Session créée avec succès!<br>";
                    $debug .= "Redirection vers dashboard...<br>";
                    
                    // Redirection
                    header('Location: /eventhub/eventhub_mvp/dashboard/organizer.php');
                    exit;
                } else {
                    $error = 'Mot de passe incorrect';
                }
            } else {
                $error = 'Email non trouvé dans la base de données';
            }
        } catch (PDOException $e) {
            $error = 'Erreur de connexion: ' . $e->getMessage();
            $debug .= "PDO Error: " . $e->getMessage() . "<br>";
        }
    } else {
        $error = 'Veuillez remplir tous les champs';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion - EventHub Pro</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .login-box {
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 500px;
        }
        h1 {
            text-align: center;
            color: #333;
            margin-bottom: 30px;
        }
        .input-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            color: #555;
        }
        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
        }
        button {
            width: 100%;
            padding: 12px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
        }
        button:hover {
            background: #5a67d8;
        }
        .error {
            background: #fee;
            color: #c00;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
        .debug {
            background: #f0f0f0;
            color: #333;
            padding: 10px;
            border-radius: 8px;
            margin-top: 20px;
            font-size: 12px;
            font-family: monospace;
            word-break: break-all;
        }
        .info {
            margin-top: 20px;
            padding: 15px;
            background: #e3f2fd;
            border-radius: 8px;
            text-align: center;
            font-size: 14px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="login-box">
        <h1>🔐 EventHub Pro</h1>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="input-group">
                <label>📧 Email</label>
                <input type="email" name="email" required value="walid.bouarifi@gmail.com">
            </div>
            
            <div class="input-group">
                <label>🔒 Mot de passe</label>
                <input type="password" name="password" required value="password123">
            </div>
            
            <button type="submit">Se connecter</button>
        </form>
        
        <div class="info">
            <strong>Identifiants de test :</strong><br>
            Email: walid.bouarifi@gmail.com<br>
            Mot de passe: password123
        </div>
        
        <?php if ($debug): ?>
            <div class="debug">
                <strong>🔍 Debug :</strong><br>
                <?= $debug ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>