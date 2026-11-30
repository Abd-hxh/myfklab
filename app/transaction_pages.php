<?php
function loansPage(array $u): void {
    $student=$u['role']==='Student';$id=(int)arg('id');$q='%'.arg('q').'%';$status=arg('status');
    if(!$student && !$id)echo '<div class="quick">'.linkBtn('Scan borrowing QR','scanner',['scope'=>'loan']).'</div>';
    if(!$id){filterForm('loans');field('q',$student?'Equipment':'Student or equipment','search',arg('q'),false);selectBox('status','Request status',['','Pending','Approved','Rejected','Borrowed','Returned','Cancelled'],$status);filterEnd('loans');}
    $sql="SELECT b.*,u.full_name,u.academic_program,u.student_number,e.equipment_name,e.asset_code FROM borrowing b JOIN users u ON u.user_id=b.student_id JOIN equipment e USING(equipment_id) WHERE (?=0 OR b.student_id=?) AND (?=0 OR borrowing_id=?) AND (?='' OR borrowing_status=?) AND (u.full_name LIKE ? OR student_number LIKE ? OR equipment_name LIKE ?) ORDER BY borrowing_id DESC";
    $list=rows($sql,[(int)$student,$u['user_id'],$id,$id,$status,$status,$q,$q,$q]);
    if(!$id){
        panel('Borrowing history');tableView($list,['borrowing_id'=>'Reference','student_number'=>'Student','equipment_name'=>'Equipment','requested_pickup'=>'Requested pickup','expected_return_date'=>'Return deadline','borrowing_status'=>'Status'],fn($r)=>linkBtn('Details','loans',['id'=>$r['borrowing_id']]));echo '</section>';
        return;
    }
    check((bool)$list,'Borrowing record not found.');
    $r=$list[0];$s=$r['borrowing_status'];panel($r['equipment_name'].' · #'.$id);details($r,['borrowing_status'=>'Status','full_name'=>'Borrower','student_number'=>'Student ID','academic_program'=>'Programme','asset_code'=>'Asset','borrowing_purpose'=>'Purpose','request_date'=>'Requested','requested_pickup'=>'Requested pickup','pickup_date'=>'Checked out','expected_return_date'=>'Due','actual_return_date'=>'Returned','return_condition'=>'Inspection','inspection_remarks'=>'Remarks']);
    if(in_array($s,['Approved','Borrowed','Returned'],true))qr($r['borrowing_qr_token']);echo '</section>';
    if($student){
        if($s==='Pending'){
            form('edit_loan','Edit request',$id);field('requested_pickup','Pickup date','date',$r['requested_pickup']);field('expected_return_date','Expected return','date',$r['expected_return_date']);field('borrowing_purpose','Borrowing purpose','text',$r['borrowing_purpose']);finish('Save request');
            form('cancel_loan','',$id,true);finish('Cancel request');
        }
        return;
    }
    if($s==='Pending'){foreach(['approve_loan'=>'Approve request','reject_loan'=>'Reject request'] as $key=>$name){form($key,'',$id,true);finish($name);}}
    if($s==='Approved'){form('reject_loan','Release an uncollected item',$id,true);finish('Withdraw approval');}
    if($s==='Approved'||$s==='Borrowed'){form($s==='Approved'?'checkout':'return',$s==='Approved'?'Verify and check out':'Return inspection',$id);field('reference','Scan or enter the borrowing QR reference','text',arg('ref'));iconScan();
        if($s==='Borrowed'){selectBox('return_condition','Return condition',['Good','Minor Damage','Severe Damage','Missing']);field('inspection_remarks','Inspection remarks','text','',false);}finish($s==='Approved'?'Confirm checkout':'Confirm return and submit inspection');}
}
function scannerPage(array $u,string $scope): void {
    $scopes=match($u['role']){
        'Student'=>['booking'],
        'Staff'=>['equipment','loan','booking','penalty'],
        default=>['equipment','penalty'],
    };
    check(in_array($scope,$scopes,true),'This scanner is unavailable for your role.');
    filterForm('scanner');hidden('scope',$scope);field('ref','QR reference','text',arg('ref'));iconScan();finish('Find record');
    if(!$ref=arg('ref'))return;
    check((bool)preg_match('/^[a-f0-9]{48}$/D',$ref),'Enter a valid MyFKLab QR reference.');
    if($scope!=='booking'){
        [$sql,$page,$label]=match($scope){
            'equipment'=>["SELECT equipment_id FROM equipment WHERE qr_token=? AND approved_by_id IS NOT NULL",'inventory','View equipment'],
            'loan'=>['SELECT borrowing_id FROM borrowing WHERE borrowing_qr_token=?','loans','Open borrowing'],
            'penalty'=>['SELECT penalty_id FROM penalties WHERE receipt_token=?','penalties','Open penalty receipt'],
        };
        $id=scalar($sql,[$ref]);check((bool)$id,'No matching QR record.');
        echo '<div class="quick">'.linkBtn($label,$page,['id'=>$id,'ref'=>$ref]).'</div>';
        return;
    }
    $r=one('SELECT b.*,s.space_code,l.lab_name,u.full_name FROM lab_reservations b JOIN spaces s USING(space_id) JOIN labs l USING(lab_id) JOIN users u USING(user_id) WHERE booking_qr_code=? AND (?=0 OR b.user_id=?)',[$ref,(int)($u['role']==='Student'),$u['user_id']]);
    check((bool)$r,'No matching reservation.');panel('Reservation #'.$r['reservation_id']);details($r,['full_name'=>'Reserved by','lab_name'=>'Laboratory','space_code'=>'Space','booking_date'=>'Date','start_time'=>'Start','end_time'=>'End','booking_status'=>'Status','checked_in_at'=>'Checked in']);echo '</section>';
    if($r['booking_status']==='Confirmed' && !$r['checked_in_at']){
        form('checkin');hidden('reference',$ref);finish('Confirm check-in');
    }elseif($r['booking_status']==='Confirmed' && $r['checked_in_at']){
        echo '<div class="quick">'.linkBtn('View session','bookings',['id'=>$r['reservation_id']]).'</div>';
    }
}
function studentOptions(): array{return maps("SELECT user_id id,CONCAT(full_name,' · ',COALESCE(student_number,'')) name FROM users WHERE role='Student' ORDER BY full_name");}
function penaltiesPage(array $u): void{
    $student=$u['role']==='Student';$id=(int)arg('id');
    if(!$student && !$id){
        echo '<div class="quick">'.linkBtn('Scan penalty receipt','scanner',['scope'=>'penalty']).'</div>';
        $open=maps("SELECT violation_id id,CONCAT('#',violation_id,' · ',student_number,' · ',violation_type) name FROM violations JOIN users ON student_id=user_id WHERE violation_status='Open'");
        form('issue','Issue a penalty');selectBox('violation_id','Incident',[0=>'New violation']+$open,'',true);selectBox('student_id','Student',[''=>'Select a student']+studentOptions(),'',true);
        selectBox('violation_type','Violation type',array_keys(POINTS));field('violation_date','Incident date','date',date('Y-m-d'));field('violation_description','Incident description','text','',false);field('fine_amount','Fine amount (RM)','text','0.00');field('payment_due_date','Payment due date','date',date('Y-m-d'));finish('Issue penalty');
    }
    filterForm('penalties');field('id','Penalty ID','number',$id?:'',false);if(!$student)field('q','Student number','search',arg('q'),false);
    selectBox('status','Payment status',['','Unpaid','Partial','Paid','No fine','Cancelled'],arg('status'));filterEnd('penalties');
    $list=rows("SELECT p.*,v.violation_type,v.violation_description,v.violation_date,v.student_id,u.full_name,u.student_number FROM penalties p JOIN violations v USING(violation_id) JOIN users u ON u.user_id=v.student_id WHERE (?=0 OR v.student_id=?) AND (?=0 OR p.penalty_id=?) AND (?='' OR p.payment_status=?) AND COALESCE(student_number,'') LIKE ? ORDER BY p.penalty_id DESC",[(int)$student,$u['user_id'],$id,$id,arg('status'),arg('status'),'%'.arg('q').'%']);
    if($student){$s=one("SELECT COALESCE(SUM(demerit_points),0) points,COALESCE(SUM(fine_amount-amount_paid),0) balance FROM penalties JOIN violations USING(violation_id) WHERE student_id=? AND payment_status<>'Cancelled'",[$u['user_id']]);stats(['Total demerit points'=>$s['points'],'Outstanding (RM)'=>$s['balance'],'Active restrictions'=>activeRestrictions($u['user_id'])]);}
    panel('Penalty history');tableView($list,['penalty_id'=>'ID','student_number'=>'Student','violation_type'=>'Violation','demerit_points'=>'Points','fine_amount'=>'Fine (RM)','amount_paid'=>'Paid (RM)','issue_date'=>'Issued','payment_status'=>'Status'],fn($r)=>linkBtn('Receipt','penalties',['id'=>$r['penalty_id']]));echo '</section>';
    if(!$id||!$list)return;$r=$list[0];panel('Penalty receipt #'.$id);details($r,['full_name'=>'Student','violation_type'=>'Violation','violation_description'=>'Description','violation_date'=>'Incident date','fine_amount'=>'Fine (RM)','amount_paid'=>'Paid (RM)','payment_due_date'=>'Payment due','payment_status'=>'Status']);qr($r['receipt_token']);tableView(rows('SELECT amount,reference,recorded_at FROM payment_records WHERE penalty_id=? ORDER BY payment_id',[$id]),['amount'=>'Amount (RM)','reference'=>'Payment reference','recorded_at'=>'Recorded']);
    echo '</section>';if($student||$r['payment_status']==='Cancelled')return;
    form('adjust','Adjust fine',$id);field('fine_amount','Fine amount (RM)','text',$r['fine_amount']);field('payment_due_date','Payment due date','date',$r['payment_due_date']);finish('Update penalty');
    if($r['fine_amount']>$r['amount_paid']){form('payment','Record payment',$id);field('amount','Amount received (RM)');field('payment_reference','Unique payment reference');finish('Record payment');}
    if((float)$r['amount_paid']===0.0){form('cancel_penalty','Cancel penalty',$id,true);finish('Cancel penalty');}
}
function activeRestrictions(int $id): int{return (int)scalar("SELECT COUNT(*) FROM privilege_restrictions WHERE student_id=? AND restriction_status='Active' AND CURDATE() BETWEEN start_date AND end_date",[$id]);}
function restrictionsPage(array $u): void {
    $admin=$u['role']==='Administrator';$student=$u['role']==='Student';
    if($admin){form('restrict','Add a restriction');selectBox('student_id','Student',studentOptions(),'',true);selectBox('restriction_type','Affected privilege',['Borrowing','Booking','Both']);field('start_date','Start date','date',date('Y-m-d'));field('end_date','End date','date');field('reason','Reason');finish('Add restriction');}
    $list=rows("SELECT r.*,u.full_name,CASE WHEN restriction_status='Active' AND end_date<CURDATE() THEN 'Expired' WHEN restriction_status='Active' AND start_date>CURDATE() THEN 'Scheduled' ELSE restriction_status END display_status FROM privilege_restrictions r JOIN users u ON student_id=user_id ".($student?'WHERE student_id=? ':'').'ORDER BY restriction_id DESC',$student?[$u['user_id']]:[]);
    panel('Restriction records');tableView($list,['restriction_id'=>'ID','full_name'=>'Student','restriction_type'=>'Privilege','start_date'=>'Start','end_date'=>'End','display_status'=>'Status','reason'=>'Reason']);echo '</section>';
    if($admin)foreach($list as $r)if(in_array($r['display_status'],['Scheduled','Active'],true)){form('lift','Restriction #'.$r['restriction_id'].' · '.$r['full_name'],$r['restriction_id'],true);finish('Cancel restriction');}
}
