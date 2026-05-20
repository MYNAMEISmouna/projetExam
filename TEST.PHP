<?php
require_once 'config/db.php';

echo "<h1>Diagnostic Connexion</h1>";

try {
    $pdo = getDB();
    
    // 1. Vérifier si l'utilisateur existe
    $email = 'walid.bouarifi@gmail.com';
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();
    
    if ($user) {
        echo "<p style='color:green'>✅ Utilisateur trouvé : " . $user['name'] . "</p>";
        echo "<p>ID: " . $user['id'] . "</p>";
        echo "<p>Email: " . $user['email'] . "</p>";
        echo "<p>Rôle: " . $user['role'] . "</p>";
        echo "<p>Hash du mot de passe: " . $user['password'] . "</p>";
        
        // Vérifier le mot de passe "password123"
        $password = 'password123';
        if (password_verify($password, $user['password'])) {
            echo "<p style='color:green'>✅ Mot de passe 'password123' VALIDE</p>";
        } else {
            echo "<p style='color:red'>❌ Mot de passe 'password123' INVALIDE</p>";
        }
    } else {
        echo "<p style='color:red'>❌ Utilisateur NON TROUVÉ : $email</p>";
        
        // 2. Proposer de créer l'utilisateur
        echo "<h2>Créer l'utilisateur :</h2>";
        $hash = password_hash('password123', PASSWORD_DEFAULT);
        echo "<pre>";
        echo "INSERT INTO users (name, email, password, role) VALUES\n";
        echo "('Walid Bouarifi', 'walid.bouarifi@gmail.com', '$hash', 'organizer');\n";
        echo "</pre>";
        
        // Exécuter automatiquement la création
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (name, email, password, role) 
                VALUES ('Walid Bouarifi', 'walid.bouarifi@gmail.com', :hash, 'organizer')
            ");
            $stmt->execute([':hash' => $hash]);
            echo "<p style='color:green'>✅ Utilisateur créé avec succès !</p>";
        } catch (PDOException $e) {
            echo "<p style='color:orange'>Erreur création: " . $e->getMessage() . "</p>";
        }
    }
    
    // 3. Afficher tous les utilisateurs
    echo "<h2>Tous les utilisateurs :</h2>";
    $stmt = $pdo->query("SELECT id, name, email, role FROM users");
    echo "<table border='1' cellpadding='8'>";
    echo "<tr><th>ID</th><th>Nom</th><th>Email</th><th>Rôle</th></tr>";
    while ($row = $stmt->fetch()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['name'] . "</td>";
        echo "<td>" . $row['email'] . "</td>";
        echo "<td>" . $row['role'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
} catch (Exception $e) {
    echo "<p style='color:red'>Erreur: " . $e->getMessage() . "</p>";
}
?>