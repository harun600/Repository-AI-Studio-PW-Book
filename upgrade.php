<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
require_login();
require_role(['admin']);
if (!is_file(__DIR__.'/.installed')) { http_response_code(409); exit('This database is not marked as installed. Use the installer for a fresh setup.'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
 ?><!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Upgrade PointOfWear Books</title><style>body{font:16px Arial;background:#f7f9fc;color:#111827;padding:28px}.box{max-width:560px;margin:8vh auto;background:white;border:1px solid #e5e7eb;border-radius:14px;padding:28px}button{background:#2563eb;color:white;border:0;border-radius:8px;padding:12px 18px}</style><div class="box"><h2>Upgrade Books & POS</h2><p>This safe migration adds multiple books and custom ledger fields. Existing users, products, sales and book entries are retained.</p><p>Take a full database backup before continuing.</p><form method="post"><input type="hidden" name="_csrf" value="<?=h(csrf_token())?>"><button type="submit">Run database upgrade</button></form></div></html><?php exit;
}
require_csrf();
try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS books (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NULL,
  opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
  opening_date DATE NOT NULL,
  categories_json LONGTEXT NULL,
  custom_fields_json LONGTEXT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_books_name(name), INDEX idx_books_active(active),
  CONSTRAINT fk_books_user FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 $pdo->exec("INSERT INTO books(id,name,description,opening_balance,opening_date,active) VALUES(1,'Daily Book','Default cashbook',0,CURDATE(),1) ON DUPLICATE KEY UPDATE id=id");
 $has=function(string $table,string $column)use($pdo):bool{$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$q->execute([$table,$column]);return (int)$q->fetchColumn()>0;};
 if(!$has('daily_book_entries','book_id'))$pdo->exec('ALTER TABLE daily_book_entries ADD COLUMN book_id BIGINT UNSIGNED NOT NULL DEFAULT 1 AFTER id');
 if(!$has('daily_book_entries','category'))$pdo->exec('ALTER TABLE daily_book_entries ADD COLUMN category VARCHAR(100) NULL AFTER entry_type');
 if(!$has('daily_book_entries','custom_data'))$pdo->exec('ALTER TABLE daily_book_entries ADD COLUMN custom_data LONGTEXT NULL AFTER description');
 $pdo->exec("ALTER TABLE daily_book_entries MODIFY entry_type ENUM('sale','payment','expense','refund','adjustment','manual') NOT NULL");
 $pdo->exec('ALTER TABLE daily_book_entries MODIFY reference_type VARCHAR(40) NULL, MODIFY reference_id BIGINT UNSIGNED NULL');
 $pdo->exec("UPDATE books SET opening_date=COALESCE((SELECT MIN(entry_date) FROM daily_book_entries WHERE book_id=1),CURDATE()) WHERE id=1");
 $q=$pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_book_entries' AND INDEX_NAME='idx_book_ledger'");
 if(!(int)$q->fetchColumn())$pdo->exec('ALTER TABLE daily_book_entries ADD INDEX idx_book_ledger(book_id,entry_date)');
 $q=$pdo->prepare("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='daily_book_entries' AND CONSTRAINT_NAME='fk_book_ledger'");
 if(!(int)$q->fetchColumn())$pdo->exec('ALTER TABLE daily_book_entries ADD CONSTRAINT fk_book_ledger FOREIGN KEY(book_id) REFERENCES books(id)');
 $pdo->exec("INSERT INTO app_settings(setting_key,setting_value) VALUES('dashboard_theme','modern-navy') ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key)");
 audit($pdo,'multi_book_upgrade','system',null,['migration'=>'002_multi_book_ledger']);
 echo 'Upgrade complete. Your existing records were retained. Delete upgrade.php now.';
} catch(Throwable $e) { http_response_code(500); echo 'Upgrade failed: '.h($e->getMessage()); }
