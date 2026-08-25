<?php
require 'config.php';
if (!database_exists()) redirect('setup.php');
if (is_logged_in()) redirect('index.php');
$error='';
$success='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) throw new Exception('Invalid form token. Please refresh and try again.');
        $name=trim($_POST['name'] ?? '');
        $username=trim($_POST['username'] ?? '');
        $password=$_POST['password'] ?? '';
        if ($name==='' || $username==='') throw new Exception('Name and username are required.');
        if (strlen($password)<6) throw new Exception('Password must contain at least 6 characters.');
        $pdo=db();
        $pdo->beginTransaction();
        $stmt=$pdo->prepare('INSERT INTO customers(name,company_name,address,phone,email) VALUES(?,?,?,?,?)');
        $stmt->execute([$name,trim($_POST['company_name'] ?? ''),trim($_POST['address'] ?? ''),trim($_POST['phone'] ?? ''),trim($_POST['email'] ?? '')]);
        $customerId=(int)$pdo->lastInsertId();
        $stmt=$pdo->prepare("INSERT INTO users(full_name,username,password_hash,role,customer_id) VALUES(?,?,?,'customer',?)");
        $stmt->execute([$name,$username,password_hash($password,PASSWORD_DEFAULT),$customerId]);
        $pdo->commit();
        $success='Account created successfully. You may now log in and place orders online.';
    } catch(Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $error = str_contains(strtolower($e->getMessage()), 'duplicate') ? 'That username is already in use.' : $e->getMessage();
    }
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Customer Registration</title><link rel="stylesheet" href="assets/styles.css"></head>
<body class="login-body"><form method="post" class="login-card wide-card">
<h1>Customer Registration</h1><p>Create an account to view products, order online, and track order status.</p>
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<?php if($error): ?><div class="alert danger"><?=e($error)?></div><?php endif; ?>
<?php if($success): ?><div class="alert"><?=e($success)?></div><a class="btn wide" href="login.php">Go to Login</a><?php else: ?>
<div class="formgrid"><input name="name" placeholder="Customer Name" required><input name="company_name" placeholder="Company Name"><input name="phone" placeholder="Contact Number"><input name="email" type="email" placeholder="Email"><input name="address" placeholder="Address"><input name="username" placeholder="Username" required><input name="password" type="password" minlength="6" placeholder="Password (minimum 6 characters)" required></div>
<button class="btn wide">Create Customer Account</button><?php endif; ?>
<p class="center"><a href="login.php">Back to login</a></p>
</form></body></html>
