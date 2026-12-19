<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
if (is_file(__DIR__.'/.installed') && is_file(__DIR__.'/install.php')) { /* installer removal is an operator task */ }
$err='';

if(isset($_GET['print']) && current_user()){
 $sid=(int)$_GET['print']; $q=$pdo->prepare('SELECT s.*,c.name customer_name,c.phone customer_phone,u.display_name cashier FROM sales s LEFT JOIN customers c ON c.id=s.customer_id JOIN users u ON u.id=s.created_by WHERE s.id=?');$q->execute([$sid]);$inv=$q->fetch();
 if(!$inv){http_response_code(404);exit('Invoice not found');}
 $q=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=?');$q->execute([$sid]);$its=$q->fetchAll();
 ?><!doctype html><html><meta charset="utf-8"><title><?=h($inv['invoice_no'])?></title><style>body{font:14px Arial;max-width:760px;margin:30px auto;color:#111}table{width:100%;border-collapse:collapse}td,th{padding:9px;border-bottom:1px solid #ddd;text-align:left}.right{text-align:right}@media print{button{display:none}}</style><h1>PointOfWear</h1><h2>Tax Invoice</h2><p>Invoice: <?=h($inv['invoice_no'])?><br>Date: <?=h($inv['created_at'])?><br>Customer: <?=h($inv['customer_name']??'Walk-in')?><br>Cashier: <?=h($inv['cashier'])?></p><table><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr><?php foreach($its as $it):?><tr><td><?=h($it['product_name'])?></td><td><?=h($it['quantity'])?></td><td><?=money($it['unit_price'])?></td><td><?=money($it['line_total'])?></td></tr><?php endforeach;?></table><p class="right">Subtotal: SAR <?=money($inv['subtotal'])?><br>VAT (<?=money($inv['vat_rate'])?>%): SAR <?=money($inv['vat_amount'])?><br><strong>Total: SAR <?=money($inv['total'])?></strong><br>Paid: SAR <?=money($inv['amount_paid'])?><br>Due: SAR <?=money($inv['amount_due'])?></p><button onclick="window.print()">Print</button></html><?php exit;
}

if (isset($_GET['logout'])) { if(!hash_equals($_SESSION['_csrf']??'',$_GET['_csrf']??'')){http_response_code(419);exit('Invalid security token.');} $_SESSION=[]; session_destroy(); header('Location: index.php'); exit; }
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='login') {
 require_csrf();
 $s=$pdo->prepare('SELECT id,username,password_hash,display_name,role FROM users WHERE username=? AND active=1 LIMIT 1'); $s->execute([trim($_POST['username']??'')]); $u=$s->fetch();
 if ($u && password_verify((string)($_POST['password']??''),$u['password_hash'])) { session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user']=$u; header('Location: index.php'); exit; }
 $err='Invalid username or password.';
}
if (!current_user()) { ?><!doctype html><html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in</title><style>body{font:16px Arial;background:#f7f9fc;color:#111827}.box{max-width:380px;margin:12vh auto;background:white;padding:28px;border:1px solid #e5e7eb;border-radius:12px}input{width:100%;padding:12px;margin:8px 0 18px;box-sizing:border-box}button{background:#2563eb;color:white;border:0;padding:12px 20px;border-radius:6px}</style><form class="box" method="post"><h2>PointOfWear Books & POS</h2><?=h($err)?><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="login"><label>Username</label><input name="username" required><label>Password</label><input type="password" name="password" required><button>Sign in</button><p><a href="install.php">First-time setup</a></p></form></html><?php exit; }
require_login();
if(isset($_GET['live']) && $_GET['live']==='1') {
 header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
 $liveBook=max(1,(int)($_GET['book_id']??1));$q=$pdo->prepare('SELECT id,opening_balance FROM books WHERE id=? AND active=1');$q->execute([$liveBook]);$book=$q->fetch();if(!$book){http_response_code(404);echo json_encode(['error'=>'Book not found']);exit;}
 $q=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM daily_book_entries WHERE book_id=? AND entry_date=CURDATE()");$q->execute([$liveBook]);$todayNet=(float)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE 0 END),0) total_in,COALESCE(SUM(CASE WHEN direction='out' THEN amount ELSE 0 END),0) total_out,COUNT(*) entries FROM daily_book_entries WHERE book_id=? AND entry_date BETWEEN ? AND ?");$q->execute([$liveBook,date('Y-m-01'),date('Y-m-d')]);$summary=$q->fetch();
 $q=$pdo->prepare("SELECT opening_balance + COALESCE((SELECT SUM(CASE WHEN direction='in' THEN amount ELSE -amount END) FROM daily_book_entries WHERE book_id=?),0) FROM books WHERE id=?");$q->execute([$liveBook,$liveBook]);$balance=(float)$q->fetchColumn();
 $q=$pdo->prepare('SELECT entry_date,category,description,direction,amount,custom_data FROM daily_book_entries WHERE book_id=? ORDER BY entry_date DESC,id DESC LIMIT 200');$q->execute([$liveBook]);$rows=$q->fetchAll();
 echo json_encode(['updated_at'=>date(DATE_ATOM),'today_net'=>$todayNet,'total_in'=>(float)$summary['total_in'],'total_out'=>(float)$summary['total_out'],'net'=>(float)$summary['total_in']-(float)$summary['total_out'],'entries'=>(int)$summary['entries'],'balance'=>$balance,'rows'=>$rows],JSON_UNESCAPED_UNICODE);exit;
}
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
   $vatEnabled=(int)$pdo->query("SELECT COALESCE((SELECT setting_value FROM app_settings WHERE setting_key='vat_enabled' LIMIT 1),'1')")->fetchColumn()===1; $vatRate=(float)($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='vat_rate'")->fetchColumn() ?: 15);
$vatEnabled=(int)$pdo->query("SELECT COALESCE((SELECT setting_value FROM app_settings WHERE setting_key='vat_enabled' LIMIT 1),'1')")->fetchColumn()===1;
$dashboardTheme=(string)($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='dashboard_theme'")->fetchColumn() ?: 'modern-navy');
if(!in_array($dashboardTheme,['modern-navy','clean-light','executive-dark','soft-business'],true)) $dashboardTheme='modern-navy';
$books=$pdo->query('SELECT * FROM books WHERE active=1 ORDER BY id')->fetchAll();
$selectedBookId=max(1,(int)($_GET['book_id']??1));
$bookQuery=$pdo->prepare('SELECT * FROM books WHERE id=? AND active=1');$bookQuery->execute([$selectedBookId]);$selectedBook=$bookQuery->fetch();
if(!$selectedBook){$selectedBook=$books[0]??null;$selectedBookId=(int)($selectedBook['id']??1);}
if(!$selectedBook) throw new RuntimeException('No active book is configured. Run the database upgrade.'); if(!$vatEnabled) $vatRate=0.0; $vat=round($subtotal*$vatRate/100,2); $total=round($subtotal+$vat,2);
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
  if ($action==='book_create') {
   require_role(['admin']); $name=trim($_POST['book_name']??''); $description=trim($_POST['book_description']??''); $opening=round(decimal_input($_POST['opening_balance']??'0','Opening balance'),2);
   if($name==='' || mb_strlen($name)>120 || mb_strlen($description)>255) throw new RuntimeException('Enter a book name (up to 120 characters) and a short description.');
   $categories=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)($_POST['categories']??''))),fn($v)=>$v!=='' && mb_strlen($v)<=100)));
   $fields=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)($_POST['custom_fields']??''))),fn($v)=>$v!=='' && mb_strlen($v)<=60)));
   if(count($categories)>30 || count($fields)>10) throw new RuntimeException('Use up to 30 categories and 10 custom fields.');
   $q=$pdo->prepare('INSERT INTO books(name,description,opening_balance,opening_date,categories_json,custom_fields_json,created_by) VALUES(?,?,?,?,?,?,?)');
   $q->execute([$name,$description?:null,$opening,$_POST['opening_date']??date('Y-m-d'),json_encode($categories,JSON_UNESCAPED_UNICODE),json_encode($fields,JSON_UNESCAPED_UNICODE),current_user()['id']]);
   $bookId=(int)$pdo->lastInsertId(); audit($pdo,'book_created','book',$bookId,['name'=>$name]); $_SESSION['flash']='New book created.';
  }
  if ($action==='book_update') {
   require_role(['admin']); $bookId=(int)($_POST['book_id']??0); $name=trim($_POST['book_name']??''); $description=trim($_POST['book_description']??'');
   if($bookId<1 || $name==='' || mb_strlen($name)>120 || mb_strlen($description)>255) throw new RuntimeException('Enter a valid book name and description.');
   $categories=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)($_POST['categories']??''))),fn($v)=>$v!=='' && mb_strlen($v)<=100)));
   $fields=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)($_POST['custom_fields']??''))),fn($v)=>$v!=='' && mb_strlen($v)<=60)));
   if(count($categories)>30 || count($fields)>10) throw new RuntimeException('Use up to 30 categories and 10 custom fields.');
   $q=$pdo->prepare('UPDATE books SET name=?,description=?,categories_json=?,custom_fields_json=? WHERE id=? AND active=1');$q->execute([$name,$description?:null,json_encode($categories,JSON_UNESCAPED_UNICODE),json_encode($fields,JSON_UNESCAPED_UNICODE),$bookId]);
   audit($pdo,'book_updated','book',$bookId,['name'=>$name]); $_SESSION['flash']='Book settings saved.';
  }
  if ($action==='book_entry_add') {
   require_role(['admin','cashier']); $bookId=(int)($_POST['book_id']??0); $date=$_POST['entry_date']??date('Y-m-d'); $direction=$_POST['direction']??''; $category=trim($_POST['category']??''); $description=trim($_POST['description']??''); $amount=round(decimal_input($_POST['amount']??'','Amount',false),2);
   if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/',$date) || !in_array($direction,['in','out'],true) || $category==='' || mb_strlen($category)>100 || $description==='' || mb_strlen($description)>255) throw new RuntimeException('Enter a valid date, category, direction, amount and description.');
   $q=$pdo->prepare('SELECT custom_fields_json FROM books WHERE id=? AND active=1');$q->execute([$bookId]);$fieldJson=$q->fetchColumn();if($fieldJson===false)throw new RuntimeException('Selected book is unavailable.');
   $fields=json_decode((string)$fieldJson,true)?:[];$custom=[];$submitted=$_POST['custom_field']??[];
   foreach($fields as $field){$value=trim((string)($submitted[$field]??''));if($value!=='' && mb_strlen($value)>255)throw new RuntimeException('Custom field values must be 255 characters or fewer.');if($value!=='')$custom[$field]=$value;}
   $q=$pdo->prepare("INSERT INTO daily_book_entries(book_id,entry_date,entry_type,category,direction,amount,reference_type,reference_id,description,custom_data,created_by) VALUES(?,?,'manual',?,?,?,NULL,NULL,?,?,?)");
   $q->execute([$bookId,$date,$category,$direction,$amount,$category,$description,json_encode($custom,JSON_UNESCAPED_UNICODE),current_user()['id']]);
   $entryId=(int)$pdo->lastInsertId();audit($pdo,'book_entry_added','book_entry',$entryId,['book_id'=>$bookId,'amount'=>$amount,'direction'=>$direction]);$_SESSION['flash']='Book entry saved.';
  }
  if ($action==='book_archive') {
   require_role(['admin']);$bookId=(int)($_POST['book_id']??0);if($bookId===1)throw new RuntimeException('The original Daily Book cannot be archived.');$pdo->prepare('UPDATE books SET active=0 WHERE id=?')->execute([$bookId]);audit($pdo,'book_archived','book',$bookId);$_SESSION['flash']='Book archived. Existing entries were retained.';
  }
  if ($action==='theme_update') {
   require_role(['admin']); $theme=$_POST['theme']??'modern-navy'; if(!in_array($theme,['modern-navy','clean-light','executive-dark','soft-business'],true)) throw new RuntimeException('Invalid dashboard design.');
   $pdo->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES('dashboard_theme',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$theme]); audit($pdo,'dashboard_theme_updated','setting',null,['theme'=>$theme]); $_SESSION['flash']='Dashboard design saved.';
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
$reportFrom = (isset($_GET['from']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $_GET['from'])) ? $_GET['from'] : date('Y-m-01');
$reportTo = (isset($_GET['to']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $_GET['to'])) ? $_GET['to'] : date('Y-m-d');
if ($reportFrom > $reportTo) { $tmp=$reportFrom; $reportFrom=$reportTo; $reportTo=$tmp; }
$bookStmt=$pdo->prepare('SELECT * FROM daily_book_entries WHERE book_id=? AND entry_date BETWEEN ? AND ? ORDER BY entry_date DESC,id DESC LIMIT 200');
$bookStmt->execute([$selectedBookId,$reportFrom,$reportTo]); $bookRows=$bookStmt->fetchAll();
$bookTotals=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE 0 END),0) AS total_in, COALESCE(SUM(CASE WHEN direction='out' THEN amount ELSE 0 END),0) AS total_out, COUNT(*) AS entries FROM daily_book_entries WHERE book_id=? AND entry_date BETWEEN ? AND ?");
$bookTotals->execute([$selectedBookId,$reportFrom,$reportTo]); $bookSummary=$bookTotals->fetch();
$balanceQuery=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM daily_book_entries WHERE book_id=?");$balanceQuery->execute([$selectedBookId]);$bookBalance=(float)$selectedBook['opening_balance']+(float)$balanceQuery->fetchColumn();
$categories=json_decode((string)$selectedBook['categories_json'],true)?:[];$customFields=json_decode((string)$selectedBook['custom_fields_json'],true)?:[];
?><!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PointOfWear Books & POS</title><link rel="stylesheet" href="assets/dashboard-themes.css"><style>
:root{--navy:#111827;--side:#172554;--blue:#2563eb;--bg:#f7f9fc;--line:#e5e7eb}*{box-sizing:border-box}body{margin:0;font:14px Arial;color:var(--navy);background:var(--bg)}header{background:var(--navy);color:white;padding:18px 24px;display:flex;justify-content:space-between}.wrap{max-width:1200px;margin:24px auto;padding:0 16px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.card{background:white;border:1px solid var(--line);border-radius:10px;padding:18px;margin-bottom:18px}input,select{padding:10px;border:1px solid var(--line);border-radius:6px;max-width:100%}button{background:var(--blue);color:white;border:0;padding:10px 14px;border-radius:6px;cursor:pointer}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:9px;border-bottom:1px solid var(--line)}.row{display:flex;gap:8px;flex-wrap:wrap;margin:8px 0}.muted{color:#64748b}.err{color:#b91c1c}.metric{font-size:24px;font-weight:bold}@media(max-width:760px){.grid{grid-template-columns:1fr}table{font-size:12px}}
</style><body data-role="<?=h(current_user()['role'])?>" data-theme="<?=h($dashboardTheme)?>" data-csrf="<?=h(csrf_token())?>"><header><strong>PointOfWear Books & POS</strong><span><?=h(current_user()['display_name'])?> · <a style="color:white" href="?logout=1&_csrf=<?=h(csrf_token())?>">Logout</a></span></header><main class="wrap">
<?php if($err) echo '<p class="err">'.h($err).'</p>'; if(!empty($_SESSION['flash'])) {echo '<p>'.h($_SESSION['flash']).'</p>';unset($_SESSION['flash']);} ?>
<div class="grid"><section class="card"><div class="muted">Today's net book movement</div><div class="metric">SAR <?=money($today)?></div></section><section class="card"><div class="muted">Recent invoices</div><div class="metric"><?=count($sales)?></div></section></div>
<div class="grid"><section class="card"><h3>New POS sale</h3><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="sale"><div class="row"><select name="customer_id"><option value="">Walk-in customer</option><?php foreach($customers as $c):?><option value="<?=$c['id']?>"><?=h($c['name'])?></option><?php endforeach;?></select><select name="payment_method"><option value="cash">Cash</option><option value="card">Card</option><option value="bank">Bank</option><option value="credit">Credit</option></select></div><?php for($i=0;$i<3;$i++):?><div class="row"><select name="product_id[]"><option value="">Select product</option><?php foreach($products as $p):?><option value="<?=$p['id']?>"><?=h($p['name'])?> · SAR <?=money($p['price'])?> (stock <?=h($p['stock_qty'])?>)</option><?php endforeach;?></select><input name="quantity[]" type="number" min="0.001" step="0.001" placeholder="Qty"></div><?php endfor;?><div class="row"><input name="amount_paid" type="number" min="0" step=".01" placeholder="Amount received (SAR)" required><button>Create invoice</button></div></form></section>
<section class="card"><h3>Add product</h3><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="product_add"><div class="row"><input name="sku" placeholder="SKU"><input name="name" placeholder="Product name" required></div><div class="row"><input name="price" type="number" min="0" step=".01" placeholder="Price" required><input name="stock" type="number" min="0" step=".001" placeholder="Opening stock" required><button>Add product</button></div></form><h3>Add customer</h3><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="customer_add"><div class="row"><input name="name" placeholder="Customer name" required><input name="phone" placeholder="Phone"><button>Add</button></div></form></section></div>
<section class="card"><h3>Recent sales & outstanding balances</h3><table><tr><th>Invoice</th><th>Customer</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th>Collect</th></tr><?php foreach($sales as $s):?><tr><td><?=h($s['invoice_no'])?></td><td><?=h($s['customer_name']??'Walk-in')?></td><td><?=money($s['total'])?></td><td><?=money($s['amount_paid'])?></td><td><?=money($s['amount_due'])?></td><td><?=h($s['status'])?></td><td><a href="?print=<?=$s['id']?>" target="_blank">Print</a> <?php if(current_user()['role']==='admin' && $s['status']!=='returned'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="return_sale"><input type="hidden" name="sale_id" value="<?=$s['id']?>"><input name="reason" placeholder="Return reason" required><button>Return full invoice</button></form><?php endif;?><?php if((float)$s['amount_due']>0):?><form method="post" class="row"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="collect_payment"><input type="hidden" name="sale_id" value="<?=$s['id']?>"><input name="amount" type="number" min=".01" max="<?=h($s['amount_due'])?>" step=".01" placeholder="SAR" required><button>Receive</button></form><?php endif;?></td></tr><?php endforeach;?></table></section>

<section class="grid">
<section class="card"><h3>Record expense</h3><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="expense_add"><div class="row"><input name="category" placeholder="Category" required><input name="description" placeholder="Description" required><input name="amount" type="number" min=".01" step=".01" placeholder="SAR" required><button>Save expense</button></div></form><?php endif;?></section>
<section class="card"><h3>VAT settings</h3><p>VAT status: <strong><?= $vatEnabled?'Enabled':'Disabled' ?></strong> · Rate: <?=money($vatRate)?>%</p><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="vat_update"><input type="hidden" name="vat_enabled" value="0"><label><input type="checkbox" name="vat_enabled" value="1" <?=$vatEnabled?'checked':''?>> Enable VAT on new sales</label><div class="row"><label>VAT rate (%) <input name="vat_rate" type="number" min="0" max="100" step=".01" value="<?=h($vatRate ?: 15)?>"></label><button>Save VAT settings</button></div></form><?php endif;?><small class="muted">Basic VAT calculation only; not ZATCA e-invoicing certification or integration.</small></section>
</section>
<section class="grid"><section class="card"><h3>Technicians and jobs</h3><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="technician_add"><input name="name" placeholder="Technician name" required><input name="phone" placeholder="Phone"><button>Add technician</button></form><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="job_assign"><select name="sale_id" required><?php foreach($sales as $s):?><option value="<?=$s['id']?>"><?=h($s['invoice_no'])?></option><?php endforeach;?></select><select name="technician_id" required><?php foreach($technicians as $t):?><option value="<?=$t['id']?>"><?=h($t['name'])?></option><?php endforeach;?></select><input name="notes" placeholder="Job notes"><button>Assign job</button></form><?php endif;?><table><tr><th>Invoice</th><th>Technician</th><th>Status</th></tr><?php foreach($jobs as $j):?><tr><td><?=h($j['invoice_no'])?></td><td><?=h($j['technician_name'])?></td><td><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="job_update"><input type="hidden" name="job_id" value="<?=$j['id']?>"><select name="status"><?php foreach(['assigned','in_progress','completed','cancelled'] as $st):?><option <?=$j['status']===$st?'selected':''?>><?=$st?></option><?php endforeach;?></select><button>Update</button></form></td></tr><?php endforeach;?></table></section>
<section class="card"><h3>User management</h3><?php if(current_user()['role']==='admin'):?><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="user_add"><input name="username" placeholder="Username" required><input name="display_name" placeholder="Display name" required><input name="password" type="password" minlength="12" placeholder="Password (12+ chars)" required><select name="role"><option value="cashier">Cashier</option><option value="technician">Technician</option><option value="admin">Admin</option></select><button>Create user</button></form><?php endif;?></section></section>
<section class="card" id="reports"><h3>Reports overview</h3><p class="muted">Cashbook movement for the selected date range.</p><form class="pw-date-filter" method="get"><label>From<input type="date" name="from" value="<?=h($reportFrom)?>"></label><label>To<input type="date" name="to" value="<?=h($reportTo)?>"></label><button type="submit">Apply dates</button></form><div class="pw-report-grid"><div class="pw-report-tile"><small>Money received</small><strong>SAR <?=money($bookSummary["total_in"])?></strong></div><div class="pw-report-tile"><small>Money paid out</small><strong>SAR <?=money($bookSummary["total_out"])?></strong></div><div class="pw-report-tile"><small>Net movement</small><strong>SAR <?=money((float)$bookSummary["total_in"]-(float)$bookSummary["total_out"])?></strong></div><div class="pw-report-tile"><small>Book entries</small><strong><?=number_format((int)$bookSummary["entries"])?></strong></div></div></section>
<section class="card" id="daily-book"><h3>Daily Book entries</h3><p class="muted">Showing <?=h($reportFrom)?> to <?=h($reportTo)?> · up to 200 entries.</p><table><tr><th>Date</th><th>Type</th><th>Description</th><th>Direction</th><th>Amount</th></tr><?php foreach($bookRows as $e):?><tr><td><?=h($e['entry_date'])?></td><td><?=h($e['entry_type'])?></td><td><?=h($e['description'])?></td><td><?=h($e['direction'])?></td><td><?=money($e['amount'])?></td></tr><?php endforeach;?></table></section>

</main><script src="assets/dashboard-themes.js"></script></body></html>
