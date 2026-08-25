<?php
require 'config.php';
try {
    $server=server_db();
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo=db();
    $sql=<<<SQL
CREATE TABLE IF NOT EXISTS customers (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 company_name VARCHAR(120),
 address VARCHAR(255),
 phone VARCHAR(50),
 email VARCHAR(120),
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(120) NOT NULL,
 username VARCHAR(60) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('owner','manager','staff','customer') NOT NULL DEFAULT 'staff',
 customer_id INT NULL UNIQUE,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_user_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS user_permissions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 module_name VARCHAR(40) NOT NULL,
 can_view TINYINT(1) NOT NULL DEFAULT 1,
 can_manage TINYINT(1) NOT NULL DEFAULT 0,
 UNIQUE KEY uq_user_module(user_id,module_name),
 CONSTRAINT fk_perm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS suppliers (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 contact_person VARCHAR(120),
 address VARCHAR(255),
 phone VARCHAR(50),
 email VARCHAR(120),
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS materials (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 description VARCHAR(255),
 unit VARCHAR(30) NOT NULL,
 quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
 minimum_stock DECIMAL(12,2) NOT NULL DEFAULT 0,
 unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
 supplier_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_material_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS products (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(150) NOT NULL,
 description TEXT,
 standard_price DECIMAL(12,2) NOT NULL DEFAULT 0,
 is_available TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS customer_orders (
 id INT AUTO_INCREMENT PRIMARY KEY,
 customer_id INT NOT NULL,
 product_id INT NULL,
 order_date DATE NOT NULL,
 product_description VARCHAR(255) NOT NULL,
 quantity INT NOT NULL DEFAULT 1,
 selling_price DECIMAL(12,2) NOT NULL DEFAULT 0,
 expected_completion_date DATE NULL,
 status ENUM('Pending','Approved','In Production','Completed','Sold','Cancelled') NOT NULL DEFAULT 'Pending',
 source ENUM('Internal','Customer Portal') NOT NULL DEFAULT 'Internal',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
 CONSTRAINT fk_order_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS projects (
 id INT AUTO_INCREMENT PRIMARY KEY,
 order_id INT NOT NULL UNIQUE,
 start_date DATE NOT NULL,
 completion_date DATE NULL,
 status ENUM('Active','Completed','Sold','Cancelled') NOT NULL DEFAULT 'Active',
 notes TEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_project_order FOREIGN KEY (order_id) REFERENCES customer_orders(id)
);
CREATE TABLE IF NOT EXISTS purchases (
 id INT AUTO_INCREMENT PRIMARY KEY,
 supplier_id INT NOT NULL,
 purchase_date DATE NOT NULL,
 receipt_no VARCHAR(80),
 payment_status ENUM('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
);
CREATE TABLE IF NOT EXISTS purchase_items (
 id INT AUTO_INCREMENT PRIMARY KEY,
 purchase_id INT NOT NULL,
 material_id INT NOT NULL,
 quantity DECIMAL(12,2) NOT NULL,
 unit_cost DECIMAL(12,2) NOT NULL,
 total_cost DECIMAL(12,2) NOT NULL,
 CONSTRAINT fk_pi_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
 CONSTRAINT fk_pi_material FOREIGN KEY (material_id) REFERENCES materials(id)
);
CREATE TABLE IF NOT EXISTS project_materials (
 id INT AUTO_INCREMENT PRIMARY KEY,
 project_id INT NOT NULL,
 material_id INT NOT NULL,
 quantity DECIMAL(12,2) NOT NULL,
 unit_cost DECIMAL(12,2) NOT NULL,
 total_cost DECIMAL(12,2) NOT NULL,
 used_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_pm_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
 CONSTRAINT fk_pm_material FOREIGN KEY (material_id) REFERENCES materials(id)
);
CREATE TABLE IF NOT EXISTS inventory_transactions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 material_id INT NOT NULL,
 project_id INT NULL,
 type ENUM('Stock-In','Stock-Out','Adjustment-In','Adjustment-Out') NOT NULL,
 quantity DECIMAL(12,2) NOT NULL,
 unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
 reference_no VARCHAR(80),
 remarks VARCHAR(255),
 user_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_it_material FOREIGN KEY (material_id) REFERENCES materials(id),
 CONSTRAINT fk_it_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
 CONSTRAINT fk_it_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS expenses (
 id INT AUTO_INCREMENT PRIMARY KEY,
 project_id INT NOT NULL,
 category ENUM('Labor','Transportation','Production','Utilities','Equipment/Tools','Other') NOT NULL,
 description VARCHAR(255) NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 expense_date DATE NOT NULL,
 receipt_no VARCHAR(80),
 created_by INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_exp_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
 CONSTRAINT fk_exp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS sales (
 id INT AUTO_INCREMENT PRIMARY KEY,
 project_id INT NOT NULL UNIQUE,
 sale_date DATE NOT NULL,
 selling_price DECIMAL(12,2) NOT NULL,
 amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0,
 payment_status ENUM('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
 payment_method VARCHAR(60),
 reference_no VARCHAR(80),
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sale_project FOREIGN KEY (project_id) REFERENCES projects(id)
);
CREATE TABLE IF NOT EXISTS audit_logs (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NULL,
 action VARCHAR(255) NOT NULL,
 module VARCHAR(80) NOT NULL,
 record_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
SQL;
    foreach(array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/',$sql))) as $statement){ $pdo->exec($statement); }

    $count=(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if($count===0){
        $stmt=$pdo->prepare("INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,'owner')");
        $stmt->execute(['System Owner','owner',password_hash('owner123',PASSWORD_DEFAULT)]);
    }
    $pcount=(int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if($pcount===0){
        $stmt=$pdo->prepare('INSERT INTO products(name,description,standard_price,is_available) VALUES(?,?,?,1)');
        $stmt->execute(['Custom Electrical Transformer','Transformer unit available for customer inquiry and order submission. Final specifications and pricing may be confirmed by NDF Electrical Supply.',0]);
    }
    $ok=true; $message='Database and tables are ready.';
} catch(Throwable $e){ $ok=false; $message=$e->getMessage(); }
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>NDF Setup</title><link rel="stylesheet" href="assets/styles.css"></head>
<body class="login-body"><div class="login-card wide-card"><h1>NDF System Setup</h1>
<?php if($ok): ?><div class="alert">Setup complete. <?=e($message)?></div>
<p>This 100%-aligned version includes inventory, purchasing, expenses, project costing, sales, automatic profit/loss, reports, audit history, record search, low-stock monitoring, customer product viewing, online ordering, order tracking, and role/permission-based access.</p>
<p>No customer, supplier, material, order, project, purchase, or sale codes are manually entered. Database record numbers are generated automatically.</p>
<p><b>Owner Username:</b> owner<br><b>Password:</b> owner123</p>
<a class="btn wide" href="login.php">Go to Login</a>
<?php else: ?><div class="alert danger"><b>Setup failed:</b><br><?=e($message)?></div><p>Make sure MySQL is running in XAMPP, then refresh this page.</p><?php endif; ?>
</div></body></html>
