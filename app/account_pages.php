<?php
function authPage(string $page): void {
    $reg=$page==='register';
    form($page); if($reg){field('full_name','Full name');field('student_number','Student number');field('academic_program','Academic programme');}
    field('email','University email','email');field('password',$reg?'Password (10 to 128 characters)':'Password','password');
    if($reg)field('confirm_password','Confirm password','password');
    echo '<label class="toggle"><input type="checkbox" id="show-password"> Show password</label>';finish($reg?'Submit registration':'Sign in');
    echo $reg?linkBtn('Back to sign in','login'):linkBtn('Register a student account','register');
}
function profilePage(array $u): void {
    panel('Profile summary');details($u,['full_name'=>'Full name','student_number'=>'Student number','academic_program'=>'Programme','email'=>'Email','phone'=>'Phone','account_status'=>'Account status']);
    if($u['role']==='Student'){ $status=scalar('SELECT verification_status FROM student_verifications WHERE student_id=? ORDER BY verification_id DESC LIMIT 1',[$u['user_id']])?:'Not submitted';stats(['Borrowing eligibility'=>restricted($u['user_id'],'Borrowing')?'Restricted':$status]);echo linkBtn('View verification or submit documents','verification');}echo '</section>';
    form('profile','Edit profile');field('full_name','Full name','text',$u['full_name']);field('email','Email','email',$u['email']);field('academic_program','Programme','text',$u['academic_program'],false);field('phone','Phone','tel',$u['phone'],false);finish('Save profile');
    form('delete_profile','',$u['user_id'],true);finish('Delete profile');
}
function verificationPage(array $u): void {
    $student=$u['role']==='Student';
    if($student){form('upload','Submit eligibility documents');field('student_document','Student identification · PDF, PNG or JPG, 3 MB','file');field('enrollment_document','Enrollment document · PDF, PNG or JPG, 3 MB','file');finish('Submit for review');}
    $records=rows('SELECT v.*,u.student_number,u.full_name FROM student_verifications v JOIN users u ON u.user_id=v.student_id '.($student?'WHERE student_id=? ':'').'ORDER BY verification_id DESC',$student?[$u['user_id']]:[]);
    foreach($records as $r){
        panel($r['full_name'].' · '.$r['verification_status']);details($r,['student_number'=>'Student number','submitted_at'=>'Submitted','reviewed_at'=>'Reviewed','feedback'=>'Review feedback']);
        foreach(['student_document'=>'Student ID','enrollment_document'=>'Enrollment'] as $k=>$label)echo linkBtn($label,'document',['id'=>$r['verification_id'],'kind'=>$k]);echo '</section>';
        if(!$student && $r['verification_status']==='Pending'){form('review','Review submission #'.$r['verification_id'],$r['verification_id']);selectBox('decision','Decision',['Approved','Rejected']);field('feedback','Review feedback','text','',false);finish('Record decision');}
    }
    if(!$records)echo '<p class="empty">No verification submissions yet.</p>';
}
function usersPage(): void {
    $id=(int)arg('id');
    if(!$id && arg('mode')==='new'){
        form('create_user','Create account');field('full_name','Full name');field('email','Email','email');
        field('password','Temporary password (10 to 128 characters)','password');
        selectBox('role','Role',['Staff','Administrator','Student']);
        field('student_number','Student number','text','',false);field('academic_program','Programme','text','',false);
        finish('Create account');return;
    }
    if($id){
        $r=one('SELECT user_id,full_name,email,role,account_status,academic_program,student_number FROM users WHERE user_id=?',[$id]);check((bool)$r,'User not found.');
        form('user','Review account · '.($r['student_number']?:$r['full_name']),$id,true);field('full_name','Full name','text',$r['full_name']);field('email','Email','email',$r['email']);field('academic_program','Programme','text',$r['academic_program'],false);selectBox('role','Role',['Student','Staff','Administrator'],$r['role']);selectBox('account_status','Account decision',['Pending','Approved','Rejected','Disabled'],$r['account_status']);finish('Save account decision');
        form('delete_user','',$id,true);finish('Delete account');return;
    }
    echo '<div class="quick">'.linkBtn('Create account','users',['mode'=>'new']).'</div>';
    filterForm('users');field('q','Name, email or student number','search',arg('q'),false);selectBox('role','Role',['','Student','Staff','Administrator'],arg('role'));selectBox('status','Account status',['','Pending','Approved','Rejected','Disabled'],arg('status'));filterEnd('users');
    $q='%'.arg('q').'%';$r=rows("SELECT * FROM users WHERE (full_name LIKE ? OR email LIKE ? OR student_number LIKE ?) AND (?='' OR role=?) AND (?='' OR account_status=?) ORDER BY user_id DESC",[$q,$q,$q,arg('role'),arg('role'),arg('status'),arg('status')]);
    panel('Registered accounts');tableView($r,['full_name'=>'Name','student_number'=>'Student no.','email'=>'Email','role'=>'Role','account_status'=>'Status'],fn($r)=>linkBtn('Review','users',['id'=>$r['user_id']]));echo '</section>';
}
