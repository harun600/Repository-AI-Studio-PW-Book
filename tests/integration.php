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

 // Exercise expense and whole-invoice return ledger paths in this disposable database.
 $pdo->beginTransaction();
 $pdo->prepare('INSERT INTO expenses(expense_date,category,description,amount,created_by) VALUES(CURDATE(),?,?,?,?)')->execute(['Supplies','CI test expense',7.50,$uid]);
 $expenseId=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'expense','out',?,'expense',?,?,?)")->execute([7.50,$expenseId,'CI test expense',$uid]);
 $q=$pdo->prepare('SELECT * FROM sales WHERE id=? FOR UPDATE');$q->execute([$sid]);$returnedSale=$q->fetch();
 $q=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=?');$q->execute([$sid]);$returnItems=$q->fetchAll();
 foreach($returnItems as $item)$pdo->prepare('UPDATE products SET stock_qty=stock_qty+? WHERE id=?')->execute([$item['quantity'],$item['product_id']]);
 $refund=(float)$returnedSale['amount_paid'];
 $pdo->prepare('INSERT INTO sale_returns(sale_id,refund_amount,reason,processed_by) VALUES(?,?,?,?)')->execute([$sid,$refund,'CI test return',$uid]);
 $pdo->prepare("UPDATE sales SET amount_due=0,status='returned' WHERE id=?")->execute([$sid]);
 $pdo->prepare("INSERT INTO daily_book_entries(entry_date,entry_type,direction,amount,reference_type,reference_id,description,created_by) VALUES(CURDATE(),'refund','out',?,'sale_return',?,?,?)")->execute([$refund,$sid,'CI test refund',$uid]);
 $pdo->commit();
 $q=$pdo->prepare('SELECT stock_qty FROM products WHERE id=?');$q->execute([$pid]);
 if((float)$q->fetchColumn()!==5.0)throw new RuntimeException('return stock restoration mismatch');
 $q=$pdo->prepare('SELECT status FROM sales WHERE id=?');$q->execute([$sid]);
 if($q->fetchColumn()!=='returned')throw new RuntimeException('return status mismatch');
 $q=$pdo->prepare('SELECT COUNT(*) FROM sale_returns WHERE sale_id=?');$q->execute([$sid]);
 if((int)$q->fetchColumn()!==1)throw new RuntimeException('return record mismatch');
 $q=$pdo->prepare("SELECT COUNT(*) FROM daily_book_entries WHERE entry_type='expense' AND reference_id=?");$q->execute([$expenseId]);
 if((int)$q->fetchColumn()!==1)throw new RuntimeException('expense cashbook entry mismatch');
 $q=$pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='vat_rate'");
 if((float)$q->fetchColumn()!==15.0)throw new RuntimeException('default VAT setting mismatch');
 $q=$pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='vat_enabled'");
 if((int)$q->fetchColumn()!==1)throw new RuntimeException('VAT must be enabled by default');
 // Exercise independent books, custom columns, opening balance and manual ledger entries.
 $pdo->prepare("INSERT INTO books(name,description,opening_balance,opening_date,categories_json,custom_fields_json,created_by) VALUES(?,?,?,?,?,?,?)")->execute(['CI Bank Book','Test bank ledger',100.00,date('Y-m-d'),json_encode(['Transfer','Fees']),json_encode(['Reference','Department']),$uid]);
 $bookId=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO daily_book_entries(book_id,entry_date,entry_type,category,direction,amount,reference_type,reference_id,description,custom_data,created_by) VALUES(?,CURDATE(),'manual','Transfer','in',25.50,NULL,NULL,'CI transfer',?,?)")->execute([$bookId,json_encode(['Reference'=>'TRX-001','Department'=>'Office']),$uid]);
 $q=$pdo->prepare("SELECT opening_balance + COALESCE((SELECT SUM(CASE WHEN direction='in' THEN amount ELSE -amount END) FROM daily_book_entries WHERE book_id=? AND entry_date>=?),0) FROM books WHERE id=?");$q->execute([$bookId,date('Y-m-d'),$bookId]);
 if((float)$q->fetchColumn()!==125.50)throw new RuntimeException('multi-book opening balance or ledger total mismatch');
 $q=$pdo->prepare('SELECT custom_data FROM daily_book_entries WHERE book_id=?');$q->execute([$bookId]);$custom=json_decode($q->fetchColumn(),true);
 if(($custom['Reference']??'')!=='TRX-001' || ($custom['Department']??'')!=='Office')throw new RuntimeException('custom book columns were not saved');
 $q=$pdo->prepare('SELECT COUNT(*) FROM daily_book_entries WHERE book_id=1');$q->execute();
 if((int)$q->fetchColumn()<1)throw new RuntimeException('default Daily Book legacy ledger was not retained');
 echo "Database integration checks passed: schema, sales, payments, stock, expenses, returns, VAT setting, cashbook and multi-book ledger.\n";
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
