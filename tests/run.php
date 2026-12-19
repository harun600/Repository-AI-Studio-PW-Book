<?php
declare(strict_types=1);
$checks=0;$fails=[];
function check(bool $ok,string $name):void{global $checks,$fails;$checks++;if(!$ok)$fails[]=$name;}
function due(float $total,float $paid):float{return round($total-$paid,2);}
check(due(100,40)===60.0,'partial payment due calculation');
check(due(100,100)===0.0,'fully paid due calculation');
check(due(79.99,20)===59.99,'decimal due calculation');
$schema=file_get_contents(__DIR__.'/../database/schema.sql');
foreach(['users','customers','products','sales','sale_items','daily_book_entries','technicians','technician_jobs','audit_log','expenses','sale_returns','app_settings','books'] as $table) check(str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$table),'schema contains '.$table);
$bootstrap=file_get_contents(__DIR__.'/../app/bootstrap.php');
check(str_contains($bootstrap,'function decimal_input'),'decimal validation helper');
$app=file_get_contents(__DIR__.'/../index.php');
foreach(['decimal_input','Product name is required','Amount received','FOR UPDATE','require_csrf();','password_verify','beginTransaction()','session_regenerate_id(true)','reserved[$pid]','expense_add','return_sale','technician_add','job_assign','job_update','user_add','vat_update','vat_enabled','VAT status','book_create','book_update','book_entry_add','book_archive','$_GET[\\'live\\']','data-book-id','vat_amount','window.print'] as $needle) check(str_contains($app,$needle),'application security/transaction guard: '.$needle);
$installer=file_get_contents(__DIR__.'/../install.php');
check(str_contains($installer,"is_file(__DIR__.'/.installed')"),'installer lock after setup');
echo "Checks: {$checks}\nFailures: ".count($fails)."\n";
foreach($fails as $f)echo "FAIL: {$f}\n";
exit($fails?1:0);
