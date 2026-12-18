<?php
declare(strict_types=1);
$name=getenv('TEST_DB_NAME') ?: '';
if (!str_starts_with($name,'test_')) { fwrite(STDERR,"Refusing integration tests unless TEST_DB_NAME starts with test_.\n"); exit(2); }
$pdo=new PDO('mysql:host='.(getenv('TEST_DB_HOST')?:'127.0.0.1').';dbname='.$name.';charset=utf8mb4',getenv('TEST_DB_USER')?:'root',getenv('TEST_DB_PASS')?:'',[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false
]);
$schema=file_get_contents(__DIR__.'/../database/schema.sql');
foreach(array_filter(array_map('trim',explode(';',$schema))) as $sql) $pdo->exec($sql);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach(['audit_log','technician_jobs','technicians','daily_book_entries','sale_items','sales','products','customers','users'] as $t) $pdo->exec('TRUNCATE TABLE '.$t);
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$pdo->beginTransaction();
try {
 $pdo->prepare("INSERT INTO users(username,password_hash,display_name,role) VALUES(?,?,?,'admin')")->execute(['ci-admin',password_hash('test-password-123',PASSWORD_DEFAULT),'CI Admin']);
 $uid=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO customers(name) VALUES(?)')->execute(['CI Customer']); $cid=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO products(sku,name,price,stock_qty) VALUES(?,?,?,?)')->execute(['CI-1','Test Item',25.00,5]); $pid=(int)$pdo->lastInsertId();
 $q=$pdo->prepare('SELECT * FROM products WHERE id=? FOR UPDATE'); $q->execute([$pid]); $product=$q->fetch();
 if (!$product || (float)$product['stock_qty']<2) throw new RuntimeException('stock check failed');
 $pdo->prepare('UPDATE products SET stock_qty=stock_qty-2 WHERE id=?')->execute([$pid]);
 $invoice='CI-'.bin2hex(random_bytes(4));
 $pdo->prepare("INSERT INTO sales(invoice_no,customer_id,subtotal,total,amount_paid,amount_due,payment_method,status,created_by) VALUES(?,?,50,50,20,30,'cash','partial',?)")->execute([$invoice,$cid,$uid]);
 $sid=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO sale_items(sale_id,product_id,product_name,quantity,unit_price,line_total) VALUES(?,?,?,?,?,?)')->execute([$sid,$pid,'Test Item',2,25,50]);
 $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'sale','in',20,'sale',?,?,?)")->execute([$sid,'CI invoice '.$invoice,$uid]);
 $q=$pdo->prepare('SELECT * FROM sales WHERE id=? FOR UPDATE'); $q->execute([$sid]); $sale=$q->fetch();
 $payment=10.00; if ($payment<=0 || $payment>(float)$sale['amount_due']) throw new RuntimeException('payment validation failed');
 $paid=(float)$sale['amount_paid']+$payment; $due=round((float)$sale['total']-$paid,2);
 $pdo->prepare('UPDATE sales SET amount_paid=?,amount_due=?,status=? WHERE id=?')->execute([$paid,$due,$due===0.0?'paid':'partial',$sid]);
 $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'payment','in',?,'payment',?,?,?)")->execute([$payment,$sid,'CI balance payment',$uid]);
 $pdo->commit();
 $q=$pdo->prepare('SELECT amount_due FROM sales WHERE id=?');$q->execute([$sid]);
 if ((float)$q->fetchColumn()!==20.0) throw new RuntimeException('balance calculation mismatch');
 $q=$pdo->prepare('SELECT stock_qty FROM products WHERE id=?');$q->execute([$pid]);
 if ((float)$q->fetchColumn()!==3.0) throw new RuntimeException('stock deduction mismatch');
 $q=$pdo->prepare('SELECT SUM(amount) FROM daily_book_entries WHERE reference_id=?');$q->execute([$sid]);
 if ((float)$q->fetchColumn()!==30.0) throw new RuntimeException('Daily Book cash total mismatch');
 echo "Database integration checks passed: schema, sale transaction, stock deduction, partial payment, balance, Daily Book entries.\n";
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
