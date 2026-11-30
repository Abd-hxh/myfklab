<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/core.php';
if(cfg('APP_ENV')!=='development')exit("Set APP_ENV=development for the demo.\n");
$usersOnly=($argv[1]??'')==='--users-only';
$accounts=tx(function() use ($usersOnly){
    if(!$usersOnly)check(!scalar("SELECT COUNT(*) FROM users WHERE email IN ('student@demo.invalid','staff@demo.invalid','admin@demo.invalid','restricted@demo.invalid')"),'Demo accounts already exist. Existing passwords and records were preserved.');
    $ids=[];$credentials=[];
    foreach(['admin'=>['Administrator','Nora Demo'],'staff'=>['Staff','Amir Demo'],'student'=>['Student','Aina Demo'],'restricted'=>['Student','Daniel Demo']] as $key=>[$role,$name]){
        if($usersOnly && $key==='restricted')continue;
        $email=$key.'@demo.invalid';
        if($usersOnly && $id=scalar('SELECT user_id FROM users WHERE email=?',[$email])){
            $ids[$key]=(int)$id;
            continue;
        }
        $pw=bin2hex(random_bytes(10));$number=match($key){'student'=>'DEMO1001','restricted'=>'DEMO1002',default=>null};
        query("INSERT INTO users(full_name,email,password_hash,student_number,role,academic_program,account_status,verified_by_id) VALUES(?,?,?,?,?,?,'Approved',?)",[$name,$email,password_hash($pw,PASSWORD_DEFAULT),$number,$role,$number?'Software Engineering':null,$ids['admin']??null]);$ids[$key]=(int)db()->lastInsertId();$credentials[]="$role   $email   $pw";
    }
    if($usersOnly)return $credentials;
    $labs=array_column(rows('SELECT lab_code,lab_id FROM labs'),'lab_id','lab_code');check(count(array_intersect(['NET','IOT','SWE','SEC'],array_keys($labs)))===4,'Import database/seed.sql first.');
    if(!is_dir(storageDir()))check(mkdir(storageDir(),0700,true),'Private storage unavailable.');
    foreach(['student','restricted'] as $key){
        $docs=[];foreach(['Student ID','Enrollment'] as $label){
            $name=token().'.txt';check(file_put_contents(storageDir().'/'.$name,"Fictional demo fixture only: $label for $key.")!==false,'Cannot write demo document.');$docs[]=$name;
        }
        query("INSERT INTO student_verifications(student_id,student_document,enrollment_document,verification_status,reviewed_at,reviewed_by_id) VALUES(?,?,?,'Approved',NOW(),?)",[$ids[$key],...$docs,$ids['admin']]);
    }
    $assets=[];
    foreach([['IOT','ESP32 development kit','IoT Kits'],['SWE','VR training headset','VR Headsets'],['SWE','Mobile workstation','Laptops'],['NET','Managed lab switch','Networking Equipment'],['SEC','Cable tester','Testing Tools']] as $i=>[$lab,$name,$cat]){
        query("INSERT INTO equipment(asset_code,equipment_name,category,owner_name,description,availability_status,lab_id,approved_by_id,qr_token) VALUES(?,?,?,'Demo Faculty Store',?,'Available',?,?,?)",['DEMO-'.($i+1),$name,$cat,'Teaching equipment sample.',$labs[$lab],$ids['staff'],token()]);$assets[]=(int)db()->lastInsertId();
    }
    $space=scalar("SELECT space_id FROM spaces WHERE lab_id=? AND space_type='Workstation' LIMIT 1",[$labs['NET']]);check((bool)$space,'Import demonstration spaces first.');
    query("INSERT INTO lab_reservations(booking_date,start_time,end_time,booking_qr_code,booking_purpose,user_id,space_id) VALUES(DATE_ADD(CURDATE(),INTERVAL 1 DAY),'10:00','11:00',?,'Demo network practical',?,?)",[token(),$ids['student'],$space]);
    query("INSERT INTO borrowing(request_date,requested_pickup,pickup_date,expected_return_date,borrowing_purpose,borrowing_qr_token,student_id,equipment_id,borrowing_status) VALUES(NOW(),CURDATE(),NOW(),DATE_ADD(CURDATE(),INTERVAL 2 DAY),'Demo network project',?,?,?,'Borrowed')",[token(),$ids['student'],$assets[3]]);
    query("UPDATE equipment SET availability_status='Borrowed' WHERE equipment_id=?",[$assets[3]]);
    query("INSERT INTO violations(violation_type,violation_date,violation_status,violation_description,student_id,recorded_by_id) VALUES('Policy breach',CURDATE(),'Issued','Fictional demonstration incident',?,?)",[$ids['restricted'],$ids['staff']]);$v=db()->lastInsertId();
    query("INSERT INTO penalties(fine_amount,demerit_points,issue_date,payment_due_date,payment_status,amount_paid,violation_id,issued_by_id,receipt_token) VALUES(12.00,15,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 7 DAY),'Partial',2.00,?,?,?)",[$v,$ids['staff'],token()]);$p=db()->lastInsertId();
    query("INSERT INTO payment_records(penalty_id,amount,reference,recorded_by) VALUES(?,2.00,'DEMO-PAY-01',?)",[$p,$ids['staff']]);
    query("INSERT INTO privilege_restrictions(student_id,restriction_type,start_date,end_date,reason,source_penalty_id) VALUES(?,'Borrowing',CURDATE(),DATE_ADD(CURDATE(),INTERVAL 3 DAY),'Manual demo restriction',?)",[$ids['restricted'],$p]);return $credentials;
});
if(!$accounts)exit("Demo users already exist. Existing passwords were preserved.\n");
echo implode(PHP_EOL,$accounts),PHP_EOL,"Store these temporary passwords privately. They are shown once.",PHP_EOL;
