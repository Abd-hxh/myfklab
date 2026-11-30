<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kuala_Lumpur');
const ROOT = __DIR__.'/..';
function cfg(string $key,string $fallback=''): string {
    static $file;
    $file ??= is_file(ROOT.'/.env') ? parse_ini_file(ROOT.'/.env',false,INI_SCANNER_RAW) : [];
    $env = getenv($key);
    return $env === false ? (string)($file[$key] ?? $fallback) : $env;
}
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $dsn='mysql:host='.cfg('DB_HOST','127.0.0.1').';port='.cfg('DB_PORT','3306').';dbname='.cfg('DB_NAME','myfklab').';charset=utf8mb4';
        $pdo=new PDO($dsn,cfg('DB_USER'),cfg('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $pdo->exec("SET time_zone='+08:00'");
    }
    return $pdo;
}
function query(string $sql,array $args=[]): PDOStatement { $q=db()->prepare($sql); $q->execute($args); return $q; }
function rows(string $sql,array $args=[]): array { return query($sql,$args)->fetchAll(); }
function one(string $sql,array $args=[]): array { return query($sql,$args)->fetch() ?: []; }
function scalar(string $sql,array $args=[]): mixed { return query($sql,$args)->fetchColumn(); }
function check(bool $ok,string $message): void { if (!$ok) throw new DomainException($message); }
function val(string $key,int $max=255,bool $required=true): string {
    $v=$_POST[$key]??''; check(is_string($v),'Invalid field.'); $v=trim($v);
    check((!$required || $v!=='') && strlen($v)<=$max,'Check the '.str_replace('_',' ',$key).' field.'); return $v;
}
function choice(string $key,array $options): string { $v=val($key); check(in_array($v,$options,true),'Invalid '.str_replace('_',' ',$key).'.'); return $v; }
function day(string $v): string { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v); check($d && $d->format('Y-m-d')===$v,'Enter a valid date.'); return $v; }
function positive(string $key): int { $v=filter_var(val($key),FILTER_VALIDATE_INT); check($v!==false && $v>0,'Enter a positive '.str_replace('_',' ',$key).'.'); return $v; }
function token(): string { return bin2hex(random_bytes(24)); }
function currentUser(): array { return empty($_SESSION['uid']) ? [] : one("SELECT user_id,full_name,email,student_number,role,academic_program,phone,account_status FROM users WHERE user_id=? AND account_status='Approved'",[$_SESSION['uid']]); }
function allow(array $u,array $roles): void { check(in_array($u['role']??'',$roles,true),'Access denied.'); }
function tx(callable $work): mixed { db()->beginTransaction(); try { $v=$work(); db()->commit(); return $v; } catch(Throwable $e){db()->rollBack(); throw $e;} }
function restricted(int $uid,string $scope): bool { return (bool)scalar("SELECT COUNT(*) FROM privilege_restrictions WHERE student_id=? AND restriction_type IN (?,'Both') AND restriction_status='Active' AND CURDATE() BETWEEN start_date AND end_date",[$uid,$scope]); }
function eligible(int $uid): void {
    $student=one("SELECT role,account_status FROM users WHERE user_id=? FOR UPDATE",[$uid]);
    check(($student['role']??'')==='Student' && $student['account_status']==='Approved','An approved student account is required.');
    check(scalar('SELECT verification_status FROM student_verifications WHERE student_id=? ORDER BY verification_id DESC LIMIT 1',[$uid])==='Approved','Borrowing documents must be approved first.');
    check(!restricted($uid,'Borrowing'),'Borrowing privileges are restricted.');
}
function slot(string $date,string $start,string $end): void {
    day($date); foreach([$start,$end] as $t) check((bool)preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$t),'Enter a valid time.');
    check("$date $start">date('Y-m-d H:i') && $end>$start,'Choose a future start and a later end time.');
    check($start>=cfg('OPEN_TIME','08:00') && $end<=cfg('CLOSE_TIME','20:00'),'Select times within the displayed operating hours.');
}
function money(string $key): string { $v=val($key); check((bool)preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$v),'Enter a valid RM amount.'); return $v; }
const POINTS=['Late return'=>10,'Policy breach'=>15,'Damage or loss'=>20];
const OPERATORS=['Staff','Administrator'];
function storageDir(): string { return cfg('PRIVATE_STORAGE',ROOT.'/storage'); }
