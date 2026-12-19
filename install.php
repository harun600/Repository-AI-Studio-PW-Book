<?php
declare(strict_types=1);
$configPath=__DIR__.'/config.php';
if (is_file(__DIR__.'/.installed')) { http_response_code(403); exit('Installer is locked. Remove this file only when intentionally reinstalling on a backed-up database.'); }
if (!is_file($configPath)) { exit('First copy config.example.php to config.php and edit database credentials.'); }
$c=require $configPath;
$dsn='mysql:host='.$c['db_host'].';dbname='.$c['db_name'].';charset=utf8mb4';
try {
 $db=new PDO($dsn,$c['db_user'],$c['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  $schema=file_get_contents(__DIR__.'/database/schema.sql');
  foreach (array_filter(array_map('trim',explode(';',$schema))) as $sql) $db->exec($sql);
  $q=$db->prepare('SELECT COUNT(*) FROM users'); $q->execute();
  if ((int)$q->fetchColumn()===0) {
   $u=trim($_POST['username']??''); $p=(string)($_POST['password']??''); $n=trim($_POST['display_name']??'');
   if ($u==='' || strlen($p)<12 || $n==='') throw new RuntimeException('Enter a username, display name and password of at least 12 characters.');
   $s=$db->prepare("INSERT INTO users(username,password_hash,display_name,role) VALUES(?,?,?,'admin')");
   $s->execute([$u,password_hash($p,PASSWORD_DEFAULT),$n]);
  }
  file_put_contents(__DIR__.'/.installed','Installed '.gmdate('c'));
  echo 'Installation complete. Delete install.php now. Keep the hidden .installed lock file, then sign in at index.php.'; exit;
 }
} catch(Throwable $e) { $error=$e->getMessage(); }
?><!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Install PointOfWear Books</title><style>body{font:16px Arial;background:#f7f9fc;padding:30px;color:#111827}.box{max-width:480px;margin:5vh auto;background:white;padding:28px;border:1px solid #e5e7eb;border-radius:12px}input{width:100%;padding:12px;margin:8px 0 16px;box-sizing:border-box}button{background:#2563eb;color:white;border:0;padding:12px 20px;border-radius:6px}</style><div class="box"><h2>PointOfWear Books & POS setup</h2><?php if(!empty($error)) echo '<p>'.htmlspecialchars($error,ENT_QUOTES,'UTF-8').'</p>'; ?><form method="post"><label>Admin username</label><input name="username" required><label>Display name</label><input name="display_name" required><label>Admin password (minimum 12 characters)</label><input type="password" name="password" minlength="12" required><button>Install database</button></form></div></html>
