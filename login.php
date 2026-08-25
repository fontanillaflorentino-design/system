<?php
require 'config.php';
if (!database_exists()) redirect('setup.php');
if (is_logged_in()) redirect('index.php');
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $stmt = db()->prepare('SELECT * FROM users WHERE username=? AND is_active=1 LIMIT 1');
        $stmt->execute([trim($_POST['username'] ?? '')]);
        $user = $stmt->fetch();
        if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
            $_SESSION['user'] = [
                'id'=>$user['id'],
                'name'=>$user['full_name'],
                'username'=>$user['username'],
                'role'=>$user['role'],
                'customer_id'=>$user['customer_id'] ?? null,
            ];
            audit('Logged in','Authentication',(int)$user['id']);
            redirect('index.php');
        }
        $error='Invalid username or password.';
    } catch (Throwable $e) {
        $error='The system database is not ready. Please run setup.php.';
    }
}
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>NDF Login</title><link rel="stylesheet" href="assets/styles.css"></head>
<body class="login-body">
<form method="post" class="login-card">
<h1>NDF Electrical Supply</h1>
<p>Centralized Cost, Inventory, Sales & Online Ordering System</p>
<?php if($error): ?><div class="alert danger"><?=e($error)?></div><?php endif; ?>
<label>Username<input name="username" required autofocus></label>
<label>Password<input type="password" name="password" required></label>
<button class="btn wide">Login</button>
<p class="center muted">Customer? <a href="register.php">Create an online account</a></p>
</form>
</body></html>
