<?php
function payStatus(float $fine,float $paid): string {
    if($fine==0) return 'No fine';
    if($paid==$fine) return 'Paid';
    return $paid>0 ? 'Partial':'Unpaid';
}
function penaltyAction(string $action,array $u): string {
    allow($u,OPERATORS);
    if($action==='restrict'||$action==='lift'){
        allow($u,['Administrator']);
        if($action==='lift') check(query("UPDATE privilege_restrictions SET restriction_status='Cancelled' WHERE restriction_id=? AND restriction_status='Active'",[positive('id')])->rowCount()===1,'No active restriction found.');
        else{
            $student=positive('student_id'); check((bool)one("SELECT user_id FROM users WHERE role='Student' AND user_id=? FOR UPDATE",[$student]),'Student not found.');
            $start=day(val('start_date')); $end=day(val('end_date')); check($end>=$start,'End date must follow the start date.');
            query('INSERT INTO privilege_restrictions(student_id,restriction_type,start_date,end_date,reason) VALUES(?,?,?,?,?)',[$student,choice('restriction_type',['Booking','Borrowing','Both']),$start,$end,val('reason')]);
        }
        return 'restrictions';
    }
    if($action==='issue'){
        $vid=(int)($_POST['violation_id']??0);
        if(!$vid){
            $student=positive('student_id'); $type=choice('violation_type',array_keys(POINTS)); $date=day(val('violation_date')); check($date<=date('Y-m-d'),'Violation date cannot be in the future.');
            check((bool)one("SELECT user_id FROM users WHERE role='Student' AND user_id=? FOR UPDATE",[$student]),'Student not found.');
            query('INSERT INTO violations(student_id,violation_type,violation_description,violation_date,recorded_by_id) VALUES(?,?,?,?,?)',[$student,$type,val('violation_description'),$date,$u['user_id']]); $vid=(int)db()->lastInsertId();
        }
        $v=one('SELECT * FROM violations WHERE violation_id=? FOR UPDATE',[$vid]); check(($v['violation_status']??'')==='Open','Select an open violation.');
        query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$v['student_id']]);
        $fine=money('fine_amount'); $due=day(val('payment_due_date')); check($due>=date('Y-m-d'),'Choose a current or future due date.');
        query('INSERT INTO penalties(violation_id,issued_by_id,fine_amount,demerit_points,issue_date,payment_due_date,payment_status,receipt_token) VALUES(?,?,?,?,CURDATE(),?,?,?)',[$vid,$u['user_id'],$fine,POINTS[$v['violation_type']],$due,payStatus((float)$fine,0),token()]);
        $pid=db()->lastInsertId(); query("UPDATE violations SET violation_status='Issued' WHERE violation_id=?",[$vid]);
        $threshold=(int)cfg('POINT_THRESHOLD','0'); $days=(int)cfg('RESTRICTION_DAYS','7');
        if($threshold>0 && scalar("SELECT SUM(demerit_points) FROM penalties JOIN violations USING(violation_id) WHERE student_id=? AND payment_status<>'Cancelled'",[$v['student_id']])>=$threshold){
            check($days>=1,'Check the restriction duration setting.');
            query("INSERT INTO privilege_restrictions(student_id,restriction_type,start_date,end_date,reason,source_penalty_id) VALUES(?,'Borrowing',CURDATE(),?,'Accumulated demerit points',?)",[$v['student_id'],date('Y-m-d',strtotime('+'.($days-1).' days')),$pid]);
        }
    }else{
        $id=positive('id'); $p=one('SELECT * FROM penalties WHERE penalty_id=? FOR UPDATE',[$id]); check($p && $p['payment_status']!=='Cancelled','Select an active penalty.');
        $fine=(float)$p['fine_amount']; $paid=(float)$p['amount_paid'];
        if($action==='cancel_penalty'){
            check($paid==0,'A penalty with recorded payments cannot be cancelled.');
            $student=(int)scalar('SELECT student_id FROM violations WHERE violation_id=?',[$p['violation_id']]);
            query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$student]);
            query("UPDATE penalties SET payment_status='Cancelled' WHERE penalty_id=?",[$id]); query("UPDATE violations SET violation_status='Cancelled' WHERE violation_id=?",[$p['violation_id']]);
            query("UPDATE privilege_restrictions SET restriction_status='Cancelled' WHERE source_penalty_id=? AND restriction_status='Active'",[$id]);
            $threshold=(int)cfg('POINT_THRESHOLD','0');
            if($threshold>0 && (int)scalar("SELECT SUM(demerit_points) FROM penalties JOIN violations USING(violation_id) WHERE student_id=? AND payment_status<>'Cancelled'",[$student])<$threshold){
                query("UPDATE privilege_restrictions SET restriction_status='Cancelled' WHERE student_id=? AND source_penalty_id IS NOT NULL AND reason IN ('Accumulated demerit points','Configured demerit threshold') AND restriction_status='Active'",[$student]);
            }
        } elseif($action==='payment'){
            $amount=(float)money('amount'); $new=round($amount+$paid,2); check($amount>0 && $new<=$fine,'Payment must be positive and within the outstanding balance.');
            query('INSERT INTO payment_records(penalty_id,amount,reference,recorded_by) VALUES(?,?,?,?)',[$id,$amount,val('payment_reference',80),$u['user_id']]);
            query('UPDATE penalties SET amount_paid=?,payment_status=? WHERE penalty_id=?',[$new,payStatus($fine,$new),$id]);
        }else{
            $fine=(float)money('fine_amount'); $due=day(val('payment_due_date')); check($fine>=$paid && $due>=$p['issue_date'],'Check the fine against recorded payments and the deadline against the issue date.');
            query('UPDATE penalties SET fine_amount=?,payment_due_date=?,payment_status=? WHERE penalty_id=?',[$fine,$due,payStatus($fine,$paid),$id]);
        }
    }
    return 'penalties';
}
