<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
if (is_file(__DIR__.'/.installed') && is_file(__DIR__.'/install.php')) { /* installer removal is an operator task */ }
$err='';
if (isset($_GET['logout'])) { $_SESSION=[]; session_destroy(); header('Location: index.php'); exit; }
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='login') {
 require_csrf();
 $s=$pdo->prepare('SELECT id,username,password_hash,display_name,role FROM users WHERE username=? AND active=1 LIMIT 1'); $s->execute([trim($_POST['username']??'')]); $u=$s->fetch();
 if ($u && password_verify((string)($_POST['password']??''),$u['password_hash'])) { session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user']=$u; header('Location: index.php'); exit; }
 $err='Invalid username or password.';
}
if (!current_user()) { ?><!doctype html><html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in</title><style>body{font:16px Arial;background:#f7f9fc;color:#111827}.box{max-width:380px;margin:12vh auto;background:white;padding:28px;border:1px solid #e5e7eb;border-radius:12px}input{width:100%;padding:12px;margin:8px 0 18px;box-sizing:border-box}button{background:#2563eb;color:white;border:0;padding:12px 20px;border-radius:6px}</style><form class="box" method="post"><h2>PointOfWear Books & POS</h2><?=h($err)?><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="login"><label>Username</label><input name="username" required><label>Password</label><input type="password" name="password" required><button>Sign in</button><p><a href="install.php">First-time setup</a></p></form></html><?php exit; }
require_login();
$action=$_POST['action']??'';
if ($_SERVER['REQUEST_METHOD']==='POST' && $action!=='login') {
 require_csrf();
 try {
  if ($action==='product_add') { require_role(['admin']); $name=trim($_POST['name']??''); if($name==='' || mb_strlen($name)>180) throw new RuntimeException('Product name is required and must be 180 characters or fewer.');
   $price=decimal_input($_POST['price']??'', 'Product price'); $stock=decimal_input($_POST['stock']??'', 'Opening stock');
   $sku=trim($_POST['sku']??''); if($sku!=='' && mb_strlen($sku)>80) throw new RuntimeException('SKU must be 80 characters or fewer.');
   $s=$pdo->prepare('INSERT INTO products(sku,name,price,stock_qty) VALUES(?,?,?,?)'); $s->execute([$sku?:null,$name,$price,$stock]); audit($pdo,'product_add','product',(int)$pdo->lastInsertId()); }
  if ($action==='customer_add') { require_role(['admin','cashier']); $name=trim($_POST['name']??''); if($name==='' || mb_strlen($name)>180) throw new RuntimeException('Customer name is required and must be 180 characters or fewer.');
   $phone=trim($_POST['phone']??''); $email=trim($_POST['email']??''); if(mb_strlen($phone)>40 || mb_strlen($email)>190 || ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL))) throw new RuntimeException('Enter a valid email and a phone number within the allowed length.');
   $s=$pdo->prepare('INSERT INTO customers(name,phone,email) VALUES(?,?,?)'); $s->execute([$name,$phone?:null,$email?:null]); audit($pdo,'customer_add','customer',(int)$pdo->lastInsertId()); }
  if ($action==='sale') {
   require_role(['admin','cashier']); $ids=$_POST['product_id']??[]; $qtys=$_POST['quantity']??[]; if (!$ids || count($ids)>3 || count($ids)!==count($qtys)) throw new RuntimeException('Add at least one valid item.');
   $pdo->beginTransaction(); $lines=[]; $subtotal=0; $reserved=[];
   foreach($ids as $i=>$id) { $q=decimal_input($qtys[$i]??'', 'Quantity', false); if ($q<=0) throw new RuntimeException('Quantity must be positive.'); $s=$pdo->prepare('SELECT id,name,price,stock_qty FROM products WHERE id=? AND active=1 FOR UPDATE'); $s->execute([(int)$id]); $p=$s->fetch(); if(!$p) throw new RuntimeException('Product unavailable.'); $pid=(int)$p['id']; $reserved[$pid]=($reserved[$pid]??0)+$q; if ((float)$p['stock_qty']<$reserved[$pid]) throw new RuntimeException('Insufficient stock for combined product quantity.'); $line=round((float)$p['price']*$q,2); $subtotal=round($subtotal+$line,2); $lines[]=[$p,$q,$line]; }
   $vatRate=(float)($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='vat_rate'")->fetchColumn() ?: 15); $vat=round($subtotal*$vatRate/100,2); $total=round($subtotal+$vat,2);
   $paid=round(decimal_input($_POST['amount_paid']??'', 'Amount received'),2); if($paid<0 || $paid>$total) throw new RuntimeException('Payment must be between zero and invoice total.');
   $customer=($_POST['customer_id']??'')!==''?(int)$_POST['customer_id']:null; $due=round($total-$paid,2); $status=$due<=0?'paid':($paid>0?'partial':'due'); $method=$_POST['payment_method']??'cash'; if(!in_array($method,['cash','card','bank','credit'],true)) throw new RuntimeException('Invalid payment method.');
   $invoice='PW-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
   $s=$pdo->prepare('INSERT INTO sales(invoice_no,customer_id,subtotal,vat_rate,vat_amount,total,amount_paid,amount_due,payment_method,status,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)'); $s->execute([$invoice,$customer,$subtotal,$vatRate,$vat,$total,$paid,$due,$method,$status,current_user()['id']]); $saleId=(int)$pdo->lastInsertId();
   foreach($lines as [$p,$q,$line]) { $pdo->prepare('INSERT INTO sale_items(sale_id,product_id,product_name,quantity,unit_price,line_total) VALUES(?,?,?,?,?,?)')->execute([$saleId,$p['id'],$p['name'],$q,$p['price'],$line]); $pdo->prepare('UPDATE products SET stock_qty=stock_qty-? WHERE id=?')->execute([$q,$p['id']]); }
   if($paid>0) $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'sale','in',?,'sale',?,?,?)")->execute([$paid,$saleId,'POS invoice '.$invoice,current_user()['id']]);
   audit($pdo,'sale_created','sale',$saleId,['invoice'=>$invoice,'subtotal'=>$subtotal,'vat'=>$vat,'total'=>$total,'paid'=>$paid]); $pdo->commit(); $_SESSION['flash']='Invoice '.$invoice.' created.';
  }

  if ($action==='expense_add') {
   require_role(['admin']); $category=trim($_POST['category']??''); $desc=trim($_POST['description']??''); $amount=round(decimal_input($_POST['amount']??'', 'Expense amount', false),2);
   if($category==='' || mb_strlen($category)>100 || $desc==='' || mb_strlen($desc)>255) throw new RuntimeException('Enter a valid expense category and description.');
   $pdo->beginTransaction(); $pdo->prepare('INSERT INTO expenses(expense_date,category,description,amount,created_by) VALUES(CURDATE(),?,?,?,?)')->execute([$category,$desc,$amount,current_user()['id']]); $eid=(int)$pdo->lastInsertId();
   $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'expense','out',?,'expense',?,?,?)")->execute([$amount,$eid,$desc,current_user()['id']]); audit($pdo,'expense_added','expense',$eid,['amount'=>$amount]); $pdo->commit();
  }
  if ($action==='technician_add') {
   require_role(['admin']); $name=trim($_POST['name']??''); $phone=trim($_POST['phone']??''); if($name==='' || mb_strlen($name)>160 || mb_strlen($phone)>40) throw new RuntimeException('Enter a valid technician name and phone.');
   $pdo->prepare('INSERT INTO technicians(name,phone) VALUES(?,?)')->execute([$name,$phone?:null]); audit($pdo,'technician_added','technician',(int)$pdo->lastInsertId());
  }
  if ($action==='job_assign') {
   require_role(['admin']); $saleId=(int)($_POST['sale_id']??0); $techId=(int)($_POST['technician_id']??0); $notes=trim($_POST['notes']??'');
   if($saleId<1 || $techId<1 || mb_strlen($notes)>2000) throw new RuntimeException('Choose a valid invoice and technician.');
   $pdo->prepare('INSERT INTO technician_jobs(sale_id,technician_id,notes,assigned_by) VALUES(?,?,?,?)')->execute([$saleId,$techId,$notes?:null,current_user()['id']]); audit($pdo,'job_assigned','technician_job',(int)$pdo->lastInsertId());
  }
  if ($action==='job_update') {
   require_role(['admin','technician']); $jobId=(int)($_POST['job_id']??0); $status=$_POST['status']??'';
   if(!in_array($status,['assigned','in_progress','completed','cancelled'],true)) throw new RuntimeException('Invalid job status.');
   $pdo->prepare('UPDATE technician_jobs SET status=? WHERE id=?')->execute([$status,$jobId]); audit($pdo,'job_status_updated','technician_job',$jobId,['status'=>$status]);
  }
  if ($action==='user_add') {
   require_role(['admin']); $username=trim($_POST['username']??''); $display=trim($_POST['display_name']??''); $password=(string)($_POST['password']??''); $role=$_POST['role']??'cashier';
   if(!preg_match('/^[A-Za-z0-9_.-]{3,80}$/',$username) || $display==='' || mb_strlen($display)>160 || strlen($password)<12 || !in_array($role,['admin','cashier','technician'],true)) throw new RuntimeException('Use a valid username, display name, role and password of at least 12 characters.');
   $pdo->prepare('INSERT INTO users(username,password_hash,display_name,role) VALUES(?,?,?,?)')->execute([$username,password_hash($password,PASSWORD_DEFAULT),$display,$role]); audit($pdo,'user_added','user',(int)$pdo->lastInsertId());
  }
  if ($action==='vat_update') {
   require_role(['admin']); $rate=decimal_input($_POST['vat_rate']??'', 'VAT rate'); if($rate>100) throw new RuntimeException('VAT rate cannot exceed 100%.');
   $pdo->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES('vat_rate',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([number_format($rate,2,'.','')]); audit($pdo,'vat_rate_updated','setting',null,['vat_rate'=>$rate]);
  }
  if ($action==='return_sale') {
   require_role(['admin']); $saleId=(int)($_POST['sale_id']??0); $reason=trim($_POST['reason']??''); if($reason==='' || mb_strlen($reason)>255) throw new RuntimeException('A return reason is required.');
   $pdo->beginTransaction(); $q=$pdo->prepare('SELECT * FROM sales WHERE id=? FOR UPDATE'); $q->execute([$saleId]); $sale=$q->fetch();
   if(!$sale || $sale['status']==='returned') throw new RuntimeException('Invoice not found or already returned.');
   $q=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=?'); $q->execute([$saleId]); $items=$q->fetchAll();
   foreach($items as $item){$lock=$pdo->prepare('SELECT id FROM products WHERE id=? FOR UPDATE');$lock->execute([$item['product_id']]);if(!$lock->fetch()) throw new RuntimeException('A returned product no longer exists.');$pdo->prepare('UPDATE products SET stock_qty=stock_qty+? WHERE id=?')->execute([$item['quantity'],$item['product_id']]);}
   $refund=round((float)$sale['amount_paid'],2); $pdo->prepare('INSERT INTO sale_returns(sale_id,refund_amount,reason,processed_by) VALUES(?,?,?,?)')->execute([$saleId,$refund,$reason,current_user()['id']]);
   $pdo->prepare("UPDATE sales SET amount_due=0,status='returned' WHERE id=?")->execute([$saleId]);
   if($refund>0)$pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'refund','out',?,'sale_return',?,?,?)")->execute([$refund,$saleId,'Refund '.$sale['invoice_no'],current_user()['id']]);
   audit($pdo,'sale_returned','sale',$saleId,['refund'=>$refund,'reason'=>$reason]); $pdo->commit();
  }
  if ($action==='collect_payment') {
   require_role(['admin','cashier']); $saleId=(int)$_POST['sale_id']; $amount=round(decimal_input($_POST['amount']??'', 'Payment amount', false),2); if($amount<=0) throw new RuntimeException('Payment must be positive.');
   $pdo->beginTransaction(); $s=$pdo->prepare('SELECT * FROM sales WHERE id=? FOR UPDATE'); $s->execute([$saleId]); $sale=$s->fetch(); if(!$sale || $amount>(float)$sale['amount_due']) throw new RuntimeException('Invoice not found or payment exceeds balance.');
   $newPaid=(float)$sale['amount_paid']+$amount; $newDue=round((float)$sale['total']-$newPaid,2); $pdo->prepare('UPDATE sales SET amount_paid=?,amount_due=?,status=? WHERE id=?')->execute([$newPaid,$newDue,$newDue<=0?'paid':'partial',$saleId]);
   $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'payment','in',?,'payment',?,?,?)")->execute([$amount,$saleId,'Balance payment '.$sale['invoice_no'],current_user()['id']]); audit($pdo,'payment_collected','sale',$saleId,['amount'=>$amount]); $pdo->commit();
  }
 } catch(Throwable $e) { if($pdo->inTransaction()) $pdo->rollBack(); $err=$e->getMessage(); }
}
$products=$pdo->query('SELECT * FROM products WHERE active=1 ORDER BY name')->fetchAll();
$customers=$pdo->query('SELECT * FROM customers ORDER BY name')->fetchAll();
$sales=$pdo->query('SELECT s.*,c.name customer_name FROM sales s LEFT JOIN customers c ON c.id=s.customer_id ORDER BY s.id DESC LIMIT 30')->fetchAll();
$vatRate=(float)($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='vat_rate'")->fetchColumn() ?: 15);
$technicians=$pdo->query('SELECT * FROM technicians WHERE active=1 ORDER BY name')->fetchAll();
$jobs=$pdo->query('SELECT j.*,t.name technician_name,s.invoice_no FROM technician_jobs j JOIN technicians t ON t.id=j.technician_id JOIN sales s ON s.id=j.sale_id ORDER BY j.id DESC LIMIT 30')->fetchAll();
$today=$pdo->query("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM daily_book_entries WHERE entry_date=CURDATE()")->fetchColumn();
?><!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PointOfWear Books & POS</title><style>
:root{--navy:#111827;--side:#172554;--blue:#2563eb;--bg:#f7f9fc;--line:#e5e7eb}*{box-sizing:border-box}body{margin:0;font:14px Arial;color:var(--navy);background:var(--bg)}header{background:var(--navy);color:white;padding:18px 24px;display:flex;justify-content:space-between}.wrap{max-width:1200px;margin:24px auto;padding:0 16px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.card{background:white;border:1px solid var(--line);border-radius:10px;padding:18px;margin-bottom:18px}input,select{padding:10px;border:1px solid var(--line);border-radius:6px;max-width:100%}button{background:var(--blue);color:white;border:0;padding:10px 14px;border-radius:6px;cursor:pointer}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:9px;border-bottom:1px solid var(--line)}.row{display:flex;gap:8px;flex-wrap:wrap;margin:8px 0}.muted{color:#64748b}.err{color:#b91c1c}.metric{font-size:24px;font-weight:bold}@media(max-width:760px){.grid{grid-template-columns:1fr}table{font-size:12px}}
</style><header><strong>PointOfWear Books & POS</strong><span><?=h(current_user()['display_name'])?> · <a style="color:white" href="?logout=1">Logout</a></span></header><main class="wrap">
<?php if($err) echo '<p class="err">'.h($err).'</p>'; if(!empty($_SESSION['flash'])) {echo '<p>'.h($_SESSION['flash']).'</p>';unset($_SESSION['flash']);} ?>
<div class="grid"><section class="card"><div class="muted">Today's net book movement</div><div class="metric">SAR <?=money($today)?></div></section><section class="card"><div class="muted">Recent invoices</div><div class="metric"><?=count($sales)?></div></section></div>
<div class="grid"><section class="card"><h3>New POS sale</h3><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="sale"><div class="row"><select name="customer_id"><option value="">Walk-in customer</option><?php foreach($customers as $c):?><option value="<?=$c['id']?>"><?=h($c['name'])?></option><?php endforeach;?></select><select name="payment_method"><option value="cash">Cash</option><option value="card">Card</option><option value="bank">Bank</option><option value="credit">Credit</option></select></div><?php for($i=0;$i<3;$i++):?><div class="row"><select name="product_id[]"><option value="">Select product</option><?php foreach($products as $p):?><option value="<?=$p['id']?>"><?=h($p['name'])?> · SAR <?=money($p['price'])?> (stock <?=h($p['stock_qty'])?>)</option><?php endforeach;?></select><input name="quantity[]" type="number" min="0.001" step="0.001" placeholder="Qty"></div><?php endfor;?><div class="row"><input name="amount_paid" type="number" min="0" step=".01" placeholder="Amount received (SAR)" required><button>Create invoice</button></div></form></section>
<section class="card"><h3>Add product</h3><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="product_add"><div class="row"><input name="sku" placeholder="SKU"><input name="name" placeholder="Product name" required></div><div class="row"><input name="price" type="number" min="0" step=".01" placeholder="Price" required><input name="stock" type="number" min="0" step=".001" placeholder="Opening stock" required><button>Add product</button></div></form><h3>Add customer</h3><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="customer_add"><div class="row"><input name="name" placeholder="Customer name" required><input name="phone" placeholder="Phone"><button>Add</button></div></form></section></div>
<section class="card"><h3>Recent sales & outstanding balances</h3><table><tr><th>Invoice</th><th>Customer</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th>Collect</th></tr><?php foreach($sales as $s):?><tr><td><?=h($s['invoice_no'])?></td><td><?=h($s['customer_name']??'Walk-in')?></td><td><?=money($s['total'])?></td><td><?=money($s['amount_paid'])?></td><td><?=money($s['amount_due'])?></td><td><?=h($s['status'])?></td><td><a href="?print=<?=$s['id']?>" target="_blank">Print</a> <?php if((float)$s['amount_due']>0):?><form method="post" class="row"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="collect_payment"><input type="hidden" name="sale_id" value="<?=$s['id']?>"><input name="amount" type="number" min=".01" max="<?=h($s['amount_due'])?>" step=".01" placeholder="SAR" required><button>Receive</button></form><?php endif;?></td></tr><?php endforeach;?></table></section>

<section class="grid">
<section class="card"><h3>Record expense</h3><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="expense_add"><div class="row"><input name="category" placeholder="Category" required><input name="description" placeholder="Description" required><input name="amount" type="number" min=".01" step=".01" placeholder="SAR" required><button>Save expense</button></div></form><?php endif;?></section>
<section class="card"><h3>VAT settings</h3><p>Current VAT: <?=money($vatRate)?>%</p><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="vat_update"><input name="vat_rate" type="number" min="0" max="100" step=".01" value="<?=h($vatRate)?>"><button>Update VAT</button></form><?php endif;?><small class="muted">Basic VAT calculation only; not ZATCA e-invoicing certification or integration.</small></section>
</section>
<section class="grid"><section class="card"><h3>Technicians and jobs</h3><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="technician_add"><input name="name" placeholder="Technician name" required><input name="phone" placeholder="Phone"><button>Add technician</button></form><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="job_assign"><select name="sale_id" required><?php foreach($sales as $s):?><option value="<?=$s['id']?>"><?=h($s['invoice_no'])?></option><?php endforeach;?></select><select name="technician_id" required><?php foreach($technicians as $t):?><option value="<?=$t['id']?>"><?=h($t['name'])?></option><?php endforeach;?></select><input name="notes" placeholder="Job notes"><button>Assign job</button></form><?php endif;?><table><tr><th>Invoice</th><th>Technician</th><th>Status</th></tr><?php foreach($jobs as $j):?><tr><td><?=h($j['invoice_no'])?></td><td><?=h($j['technician_name'])?></td><td><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="job_update"><input type="hidden" name="job_id" value="<?=$j['id']?>"><select name="status"><?php foreach(['assigned','in_progress','completed','cancelled'] as $st):?><option <?=$j['status']===$st?'selected':''?>><?=$st?></option><?php endforeach;?></select><button>Update</button></form></td></tr><?php endforeach;?></table></section>
<section class="card"><h3>User management</h3><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="user_add"><input name="username" placeholder="Username" required><input name="display_name" placeholder="Display name" required><input name="password" type="password" minlength="12" placeholder="Password (12+ chars)" required><select name="role"><option value="cashier">Cashier</option><option value="technician">Technician</option><option value="admin">Admin</option></select><button>Create user</button></form><?php endif;?></section></section>
<section class="card"><h3>Daily Book entries</h3><table><tr><th>Date</th><th>Type</th><th>Description</th><th>Direction</th><th>Amount</th></tr><?php foreach($pdo->query('SELECT * FROM daily_book_entries ORDER BY id DESC LIMIT 50')->fetchAll() as $e):?><tr><td><?=h($e['entry_date'])?></td><td><?=h($e['entry_type'])?></td><td><?=h($e['description'])?></td><td><?=h($e['direction'])?></td><td><?=money($e['amount'])?></td></tr><?php endforeach;?></table></section>

</main></html>
