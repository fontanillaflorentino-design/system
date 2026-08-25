<?php
require 'config.php';
require_login();
check_csrf();
$pdo=db();
$action=$_POST['action'] ?? '';

try {
    switch($action){
        case 'add_customer':
            require_permission('customers',true);
            $stmt=$pdo->prepare('INSERT INTO customers(name,company_name,address,phone,email) VALUES(?,?,?,?,?)');
            $stmt->execute([trim($_POST['name']),trim($_POST['company_name']),trim($_POST['address']),trim($_POST['phone']),trim($_POST['email'])]);
            audit('Added customer','Customers',(int)$pdo->lastInsertId());
            flash('Customer added.');
            break;

        case 'add_supplier':
            require_permission('suppliers',true);
            $stmt=$pdo->prepare('INSERT INTO suppliers(name,contact_person,address,phone,email) VALUES(?,?,?,?,?)');
            $stmt->execute([trim($_POST['name']),trim($_POST['contact_person']),trim($_POST['address']),trim($_POST['phone']),trim($_POST['email'])]);
            audit('Added supplier','Suppliers',(int)$pdo->lastInsertId());
            flash('Supplier added.');
            break;

        case 'add_material':
            require_permission('inventory',true);
            $stmt=$pdo->prepare('INSERT INTO materials(name,description,unit,quantity,minimum_stock,unit_cost,supplier_id) VALUES(?,?,?,0,?,?,?)');
            $stmt->execute([trim($_POST['name']),trim($_POST['description']),trim($_POST['unit']),(float)$_POST['minimum_stock'],(float)$_POST['unit_cost'],$_POST['supplier_id'] ?: null]);
            audit('Added material','Inventory',(int)$pdo->lastInsertId());
            flash('Material added.');
            break;

        case 'adjust_stock':
            require_permission('inventory',true);
            $materialId=(int)$_POST['material_id']; $qty=(float)$_POST['quantity']; $type=$_POST['type'];
            if($qty<=0) throw new Exception('Quantity must be greater than zero.');
            if(!in_array($type,['Adjustment-In','Adjustment-Out'],true)) throw new Exception('Invalid adjustment type.');
            $delta=$type==='Adjustment-In'?$qty:-$qty;
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('SELECT quantity FROM materials WHERE id=? FOR UPDATE'); $stmt->execute([$materialId]); $current=$stmt->fetchColumn();
            if($current===false) throw new Exception('Material not found.');
            if((float)$current+$delta<0) throw new Exception('Insufficient stock.');
            $pdo->prepare('UPDATE materials SET quantity=quantity+? WHERE id=?')->execute([$delta,$materialId]);
            $pdo->prepare('INSERT INTO inventory_transactions(material_id,type,quantity,unit_cost,reference_no,remarks,user_id) VALUES(?,?,?,?,?,?,?)')->execute([$materialId,$type,$qty,0,trim($_POST['reference_no']),trim($_POST['remarks']),current_user_id()]);
            $pdo->commit(); audit('Adjusted stock: '.$type,'Inventory',$materialId); flash('Inventory updated.');
            break;

        case 'add_product':
            require_permission('products',true);
            $stmt=$pdo->prepare('INSERT INTO products(name,description,standard_price,is_available) VALUES(?,?,?,?)');
            $stmt->execute([trim($_POST['name']),trim($_POST['description']),(float)$_POST['standard_price'],isset($_POST['is_available'])?1:0]);
            audit('Added customer-facing product','Products',(int)$pdo->lastInsertId()); flash('Product added.');
            break;

        case 'toggle_product':
            require_permission('products',true);
            $id=(int)$_POST['product_id'];
            $pdo->prepare('UPDATE products SET is_available=IF(is_available=1,0,1) WHERE id=?')->execute([$id]);
            audit('Changed product availability','Products',$id); flash('Product availability updated.');
            break;

        case 'add_order':
            require_permission('orders',true);
            $stmt=$pdo->prepare("INSERT INTO customer_orders(customer_id,product_id,order_date,product_description,quantity,selling_price,expected_completion_date,status,source) VALUES(?,?,?,?,?,?,?,?,'Internal')");
            $stmt->execute([(int)$_POST['customer_id'],$_POST['product_id'] ?: null,$_POST['order_date'],trim($_POST['product_description']),(int)$_POST['quantity'],(float)$_POST['selling_price'],$_POST['expected_completion_date'] ?: null,$_POST['status']]);
            $id=(int)$pdo->lastInsertId(); audit('Added customer order #'.$id,'Orders',$id); flash('Customer order #'.$id.' added.');
            break;

        case 'customer_place_order':
            if(!is_customer() || !current_customer_id()) throw new Exception('Customer account required.');
            $productId=(int)$_POST['product_id']; $qty=(int)$_POST['quantity'];
            if($qty<1) throw new Exception('Quantity must be at least 1.');
            $stmt=$pdo->prepare('SELECT * FROM products WHERE id=? AND is_available=1'); $stmt->execute([$productId]); $product=$stmt->fetch();
            if(!$product) throw new Exception('Selected product is not currently available.');
            $total=(float)$product['standard_price']*$qty;
            $desc=$product['name'];
            $notes=trim($_POST['specifications'] ?? ''); if($notes!=='') $desc.=' - '.$notes;
            $stmt=$pdo->prepare("INSERT INTO customer_orders(customer_id,product_id,order_date,product_description,quantity,selling_price,status,source) VALUES(?,?,CURDATE(),?,?,?,'Pending','Customer Portal')");
            $stmt->execute([current_customer_id(),$productId,$desc,$qty,$total]);
            $id=(int)$pdo->lastInsertId(); audit('Submitted online order #'.$id,'Orders',$id); flash('Order #'.$id.' submitted successfully. You can track it under My Orders.');
            break;

        case 'update_order_status':
            require_permission('orders',true);
            $id=(int)$_POST['order_id'];
            $allowed=['Pending','Approved','In Production','Completed','Sold','Cancelled'];
            $status=$_POST['status']; if(!in_array($status,$allowed,true)) throw new Exception('Invalid order status.');
            $pdo->prepare('UPDATE customer_orders SET status=?, expected_completion_date=? WHERE id=?')->execute([$status,$_POST['expected_completion_date'] ?: null,$id]);
            audit('Updated order status to '.$status,'Orders',$id); flash('Order status updated.');
            break;

        case 'add_project':
            require_permission('projects',true);
            $orderId=(int)$_POST['order_id']; $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO projects(order_id,start_date,status,notes) VALUES(?,?,?,?)');
            $stmt->execute([$orderId,$_POST['start_date'],'Active',trim($_POST['notes'])]); $id=(int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE customer_orders SET status='In Production' WHERE id=?")->execute([$orderId]); $pdo->commit();
            audit('Created project #'.$id,'Projects',$id); flash('Project #'.$id.' created.');
            break;

        case 'complete_project':
            require_permission('projects',true);
            $projectId=(int)$_POST['project_id']; $date=$_POST['completion_date'] ?: date('Y-m-d'); $pdo->beginTransaction();
            $pdo->prepare("UPDATE projects SET status='Completed',completion_date=? WHERE id=? AND status='Active'")->execute([$date,$projectId]);
            $pdo->prepare("UPDATE customer_orders o JOIN projects p ON p.order_id=o.id SET o.status='Completed' WHERE p.id=?")->execute([$projectId]); $pdo->commit();
            audit('Completed project #'.$projectId,'Projects',$projectId); flash('Project marked completed.');
            break;

        case 'use_material':
            require_permission('projects',true);
            if(!has_permission('inventory',true)) throw new Exception('Inventory management permission is also required to issue materials.');
            $projectId=(int)$_POST['project_id']; $materialId=(int)$_POST['material_id']; $qty=(float)$_POST['quantity'];
            if($qty<=0) throw new Exception('Quantity must be greater than zero.');
            $pdo->beginTransaction(); $stmt=$pdo->prepare('SELECT quantity,unit_cost FROM materials WHERE id=? FOR UPDATE'); $stmt->execute([$materialId]); $m=$stmt->fetch();
            if(!$m || (float)$m['quantity']<$qty) throw new Exception('Insufficient stock for this material.');
            $unitCost=(float)$m['unit_cost']; $total=$qty*$unitCost;
            $pdo->prepare('UPDATE materials SET quantity=quantity-? WHERE id=?')->execute([$qty,$materialId]);
            $pdo->prepare('INSERT INTO project_materials(project_id,material_id,quantity,unit_cost,total_cost) VALUES(?,?,?,?,?)')->execute([$projectId,$materialId,$qty,$unitCost,$total]);
            $pdo->prepare("INSERT INTO inventory_transactions(material_id,project_id,type,quantity,unit_cost,reference_no,remarks,user_id) VALUES(?,?,'Stock-Out',?,?,?, ?,?)")->execute([$materialId,$projectId,$qty,$unitCost,'Project #'.$projectId,'Material issued to project',current_user_id()]);
            $pdo->commit(); audit('Issued material to project #'.$projectId,'Projects',$projectId); flash('Material issued to project and inventory updated automatically.');
            break;

        case 'add_purchase':
            require_permission('purchases',true);
            if(!has_permission('inventory',true)) throw new Exception('Inventory management permission is also required to receive purchases.');
            $supplierId=(int)$_POST['supplier_id']; $materialId=(int)$_POST['material_id']; $qty=(float)$_POST['quantity']; $unitCost=(float)$_POST['unit_cost'];
            if($qty<=0) throw new Exception('Quantity must be greater than zero.'); if($unitCost<0) throw new Exception('Unit cost cannot be negative.'); $total=$qty*$unitCost;
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO purchases(supplier_id,purchase_date,receipt_no,payment_status) VALUES(?,?,?,?)'); $stmt->execute([$supplierId,$_POST['purchase_date'],trim($_POST['receipt_no']),$_POST['payment_status']]); $purchaseId=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO purchase_items(purchase_id,material_id,quantity,unit_cost,total_cost) VALUES(?,?,?,?,?)')->execute([$purchaseId,$materialId,$qty,$unitCost,$total]);
            $pdo->prepare('UPDATE materials SET quantity=quantity+?,unit_cost=? WHERE id=?')->execute([$qty,$unitCost,$materialId]);
            $pdo->prepare("INSERT INTO inventory_transactions(material_id,type,quantity,unit_cost,reference_no,remarks,user_id) VALUES(?,'Stock-In',?,?,?,'Purchase received',?)")->execute([$materialId,$qty,$unitCost,'Purchase #'.$purchaseId,current_user_id()]);
            $pdo->commit(); audit('Recorded purchase #'.$purchaseId,'Purchases',$purchaseId); flash('Purchase #'.$purchaseId.' recorded and inventory updated automatically.');
            break;

        case 'add_expense':
            require_permission('expenses',true);
            $stmt=$pdo->prepare('INSERT INTO expenses(project_id,category,description,amount,expense_date,receipt_no,created_by) VALUES(?,?,?,?,?,?,?)');
            $stmt->execute([(int)$_POST['project_id'],$_POST['category'],trim($_POST['description']),(float)$_POST['amount'],$_POST['expense_date'],trim($_POST['receipt_no']),current_user_id()]);
            audit('Added project expense','Expenses',(int)$pdo->lastInsertId()); flash('Expense added.');
            break;

        case 'add_sale':
            require_permission('sales',true);
            $projectId=(int)$_POST['project_id']; $sellingPrice=(float)$_POST['selling_price']; $amountPaid=(float)$_POST['amount_paid'];
            if($sellingPrice<0 || $amountPaid<0) throw new Exception('Amounts cannot be negative.'); if($amountPaid>$sellingPrice) throw new Exception('Amount paid cannot be greater than selling price.');
            $paymentStatus=$amountPaid<=0?'Unpaid':($amountPaid<$sellingPrice?'Partially Paid':'Paid'); $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO sales(project_id,sale_date,selling_price,amount_paid,payment_status,payment_method,reference_no) VALUES(?,?,?,?,?,?,?)');
            $stmt->execute([$projectId,$_POST['sale_date'],$sellingPrice,$amountPaid,$paymentStatus,trim($_POST['payment_method']),trim($_POST['reference_no'])]); $saleId=(int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE projects SET status='Sold',completion_date=COALESCE(completion_date,?) WHERE id=?")->execute([$_POST['sale_date'],$projectId]);
            $pdo->prepare("UPDATE customer_orders o JOIN projects p ON p.order_id=o.id SET o.status='Sold' WHERE p.id=?")->execute([$projectId]); $pdo->commit();
            audit('Recorded sale #'.$saleId,'Sales',$saleId); flash('Sale #'.$saleId.' recorded. Profit/loss is calculated automatically.');
            break;

        case 'add_user':
            if(!is_owner()) throw new Exception('Only the owner can create internal user accounts.');
            $role=$_POST['role']; if(!in_array($role,['manager','staff'],true)) throw new Exception('Invalid internal role.');
            if(strlen($_POST['password'] ?? '')<6) throw new Exception('Password must contain at least 6 characters.');
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO users(full_name,username,password_hash,role) VALUES(?,?,?,?)');
            $stmt->execute([trim($_POST['full_name']),trim($_POST['username']),password_hash($_POST['password'],PASSWORD_DEFAULT),$role]); $userId=(int)$pdo->lastInsertId();
            if($role==='staff'){
                $perm=$pdo->prepare('INSERT INTO user_permissions(user_id,module_name,can_view,can_manage) VALUES(?,?,?,?)');
                foreach(module_labels() as $module=>$label){
                    $view=isset($_POST['perm_view'][$module])?1:0; $manage=isset($_POST['perm_manage'][$module])?1:0; if($manage) $view=1;
                    $perm->execute([$userId,$module,$view,$manage]);
                }
            }
            $pdo->commit(); audit('Created '.$role.' user','Users',$userId); flash('User account created with assigned access.');
            break;

        case 'update_staff_permissions':
            if(!is_owner()) throw new Exception('Only the owner can change staff permissions.');
            $userId=(int)$_POST['user_id']; $stmt=$pdo->prepare("SELECT role FROM users WHERE id=?"); $stmt->execute([$userId]); if($stmt->fetchColumn()!=='staff') throw new Exception('Selected user is not a staff account.');
            $pdo->beginTransaction(); $pdo->prepare('DELETE FROM user_permissions WHERE user_id=?')->execute([$userId]);
            $perm=$pdo->prepare('INSERT INTO user_permissions(user_id,module_name,can_view,can_manage) VALUES(?,?,?,?)');
            foreach(module_labels() as $module=>$label){ $view=isset($_POST['perm_view'][$module])?1:0; $manage=isset($_POST['perm_manage'][$module])?1:0; if($manage)$view=1; $perm->execute([$userId,$module,$view,$manage]); }
            $pdo->commit(); audit('Updated staff permissions','Users',$userId); flash('Staff permissions updated.');
            break;

        default: throw new Exception('Unknown action.');
    }
} catch(Throwable $e){
    if($pdo->inTransaction()) $pdo->rollBack();
    flash($e->getMessage(),'danger');
}
$back=$_POST['back'] ?? 'index.php'; redirect($back);
