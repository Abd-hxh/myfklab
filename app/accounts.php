<?php
function credentials(): string { $email=val('email',190); check((bool)filter_var($email,FILTER_VALIDATE_EMAIL),'Enter a valid email address.'); return strtolower($email); }
function accountPasswordHash(string $password): string {
    $length=preg_match_all('/./us',$password);
    check($length!==false && $length>=10 && $length<=128,'Use a password between 10 and 128 characters.');
    return password_hash($password,PASSWORD_ARGON2ID);
}
function authenticate(string $action): string {
    if ($action==='logout') {
        $_SESSION=[]; session_destroy(); setcookie(session_name(),'',time()-3600,'/'); return 'login';
    }
    $email=credentials(); $password=$_POST['password']??''; check(is_string($password),'Invalid password.');
    if ($action==='register') {
        check($password===($_POST['confirm_password']??null),'The passwords do not match.');
        query('INSERT INTO users(full_name,email,password_hash,student_number,academic_program) VALUES(?,?,?,?,?)',[val('full_name',120),$email,accountPasswordHash($password),val('student_number',40),val('academic_program',120)]);
        $_SESSION['notice']='Registration submitted. An administrator will review your account.'; return 'login';
    }
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    check($u && password_verify($password,$u['password_hash']),'Incorrect email or password.');
    check($u['account_status']==='Approved','Account status: '.$u['account_status'].'. Contact the laboratory office for review.');
    session_regenerate_id(true); $_SESSION=['uid'=>$u['user_id'],'csrf'=>token()]; return 'dashboard';
}
function accountAction(string $action,array $u): string {
    if($action==='create_user'){
        allow($u,['Administrator']);
        $role=choice('role',['Student','Staff','Administrator']);
        $password=$_POST['password']??null;check(is_string($password),'Enter a password.');
        $number=val('student_number',40,$role==='Student');
        query("INSERT INTO users(full_name,email,password_hash,student_number,role,academic_program,account_status,verified_by_id) VALUES(?,?,?,?,?,?,'Approved',?)",
            [val('full_name',120),credentials(),accountPasswordHash($password),$number?:null,$role,val('academic_program',120,false),$u['user_id']]);
        return 'users';
    }
    if($action==='delete_profile'||$action==='delete_user'){
        $self=$action==='delete_profile';$id=(int)$u['user_id'];
        if(!$self){allow($u,['Administrator']);$id=positive('id');check($id!=(int)$u['user_id'],'Use My profile to delete your own account.');}
        $target=one('SELECT role,account_status FROM users WHERE user_id=? FOR UPDATE',[$id]);
        check((bool)$target,'Account not found.');
        if($target['role']==='Administrator' && $target['account_status']==='Approved'){
            check((bool)one("SELECT user_id FROM users WHERE role='Administrator' AND account_status='Approved' AND user_id<>? LIMIT 1 FOR UPDATE",[$id]),'At least one approved administrator is required.');
        }
        try{
            check(query('DELETE FROM users WHERE user_id=?',[$id])->rowCount()===1,'Account not found.');
        }catch(PDOException $error){
            if((int)($error->errorInfo[1]??0)!==1451)throw $error;
            query("UPDATE users SET account_status='Disabled' WHERE user_id=?",[$id]);
            $_SESSION['notice']='Account disabled because it has linked records.';
        }
        return $self?'login':'users';
    }
    if ($action==='profile') {
        query('UPDATE users SET full_name=?,academic_program=?,phone=?,email=? WHERE user_id=?',[val('full_name',120),val('academic_program',120,false),val('phone',40,false),credentials(),$u['user_id']]); return 'profile';
    }
    if ($action==='user') {
        allow($u,['Administrator']); $id=positive('id'); check($id!=$u['user_id'],'Manage your own contact details through My profile.');
        $role=choice('role',['Student','Staff','Administrator']); $status=choice('account_status',['Pending','Approved','Rejected','Disabled']);
        check((bool)one('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$id]),'Account not found.');
        query('UPDATE users SET full_name=?,email=?,academic_program=?,role=?,account_status=?,verified_by_id=? WHERE user_id=?',[val('full_name',120),credentials(),val('academic_program',120,false),$role,$status,$u['user_id'],$id]); return 'users';
    }
    if ($action==='review') {
        allow($u,OPERATORS);
        $id=positive('id'); $v=one('SELECT student_id FROM student_verifications WHERE verification_id=?',[$id]); check((bool)$v,'Submission not found.');
        query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$v['student_id']]);
        check(query("UPDATE student_verifications SET verification_status=?,feedback=?,reviewed_by_id=?,reviewed_at=NOW() WHERE verification_id=? AND verification_status='Pending'",[choice('decision',['Approved','Rejected']),val('feedback',255,false),$u['user_id'],$id])->rowCount()===1,'Submission already reviewed.'); return 'verification';
    }
    allow($u,['Student']); query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$u['user_id']]);
    check(!scalar("SELECT COUNT(*) FROM student_verifications WHERE student_id=? AND verification_status='Pending'",[$u['user_id']]),'Your submission is under review.');
    $paths=[];
    try {
        foreach(['student_document','enrollment_document'] as $key){
            $f=$_FILES[$key]??[]; check(($f['error']??1)===UPLOAD_ERR_OK && $f['size']<=3*1024*1024,'Upload both documents, up to 3 MB each.');
            $type=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $ext=['image/png'=>'png','image/jpeg'=>'jpg','application/pdf'=>'pdf'][$type]??'';
            check($ext!=='','Choose a PDF, PNG or JPEG document.'); $name=token().'.'.$ext;
            if(!is_dir(storageDir())) check(mkdir(storageDir(),0700,true),'Private storage unavailable.');
            check(move_uploaded_file($f['tmp_name'],storageDir().'/'.$name),'Upload failed.'); $paths[]=$name;
        }
        query('INSERT INTO student_verifications(student_id,student_document,enrollment_document) VALUES(?,?,?)',[$u['user_id'],...$paths]);
    } catch(Throwable $e){ foreach($paths as $name) unlink(storageDir().'/'.$name); throw $e; }
    return 'verification';
}
