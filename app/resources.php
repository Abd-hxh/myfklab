<?php
function resourceAction(string $action,array $u): string {
    $id=(int)($_POST['id']??0);
    if($action==='delete_equipment'){
        allow($u,OPERATORS);
        $asset=one('SELECT availability_status FROM equipment WHERE equipment_id=? FOR UPDATE',[positive('id')]);
        check($asset && !in_array($asset['availability_status'],['Reserved','Borrowed'],true),'Only equipment without an open loan can be removed.');
        if(scalar('SELECT 1 FROM borrowing WHERE equipment_id=? LIMIT 1',[$id])){
            query("UPDATE equipment SET availability_status='Inactive' WHERE equipment_id=?",[$id]);
            $_SESSION['notice']='Equipment deactivated to preserve borrowing history.';
        }else query('DELETE FROM equipment WHERE equipment_id=?',[$id]);
        return 'inventory';
    }
    if($action==='equipment'){
        allow($u,OPERATORS);
        $args=[val('asset_code',40),val('equipment_name',120),val('category',80),val('owner_name',120),val('description',255,false),positive('lab_id')];
        if(!$id) query('INSERT INTO equipment(asset_code,equipment_name,category,owner_name,description,lab_id,qr_token) VALUES(?,?,?,?,?,?,?)',[...$args,token()]);
        else {
            $old=one('SELECT * FROM equipment WHERE equipment_id=? FOR UPDATE',[$id]); check((bool)$old,'Item not found.');
            check(!in_array($old['availability_status'],['Borrowed','Reserved'],true),'Complete the open lending transaction before editing the asset.');
            $status=choice('availability_status',['Available','Pending','Maintenance','Inactive']); $condition=choice('equipment_condition',['Good','Minor Damage','Severe Damage','Missing']);
            check($status!=='Available' || $condition==='Good','Only serviceable equipment may be available.');
            query('UPDATE equipment SET asset_code=?,equipment_name=?,category=?,owner_name=?,description=?,lab_id=?,availability_status=?,equipment_condition=?,approved_by_id=? WHERE equipment_id=?',[...$args,$status,$condition,$status==='Pending'?null:$u['user_id'],$id]);
        }
        return 'inventory';
    }
    allow($u,['Administrator']);
    if($action==='delete_lab'||$action==='delete_space'){
        $lab=$action==='delete_lab';$table=$lab?'labs':'spaces';$key=$lab?'lab_id':'space_id';
        $id=positive('id');
        check((bool)one("SELECT $key FROM $table WHERE $key=? FOR UPDATE",[$id]),'Record not found.');
        try {
            query("DELETE FROM $table WHERE $key=?",[$id]);
        }catch(PDOException $error){
            if((int)($error->errorInfo[1]??0)!==1451)throw $error;
            query("UPDATE $table SET ".($lab?'lab_status':'space_status')."='Inactive' WHERE $key=?",[$id]);
            $_SESSION['notice']='Record deactivated because it has linked records.';
        }
        return 'labs';
    }
    $lab=$action==='lab'; $status=choice('status',['Open','Closed','Inactive']); $reason=val('closure_reason',255,false);
    check($status==='Open'||$reason!=='','Give a closure reason.');
    $from=$status==='Closed'?val('closure_start',10,false):'';
    $until=$status==='Closed'?val('closure_end',10,false):'';
    if($from!=='' || $until!=='')check(day($until)>=day($from),'The closure end date must follow the start date.');
    $closure=[$from?:null,$until?:null];
    if($lab){
        $args=[val('lab_code',40),val('lab_name',120),val('location',120),positive('capacity'),$status,$reason,val('description',255,false),...$closure];
        if($id) check((bool)one('SELECT lab_id FROM labs WHERE lab_id=? FOR UPDATE',[$id]),'Laboratory not found.');
        if($id) query('UPDATE labs SET lab_code=?,lab_name=?,location=?,capacity=?,lab_status=?,closure_reason=?,description=?,closure_start=?,closure_end=? WHERE lab_id=?',[...$args,$id]);
        else query('INSERT INTO labs(lab_code,lab_name,location,capacity,lab_status,closure_reason,description,closure_start,closure_end) VALUES(?,?,?,?,?,?,?,?,?)',$args);
    }else{
        $opens=val('opens_at',5);$closes=val('closes_at',5);
        slot(date('Y-m-d',strtotime('tomorrow')),$opens,$closes);
        $args=[val('space_code',40),choice('space_type',['Room','Workstation']),positive('capacity'),$status,$reason,positive('lab_id'),$opens,$closes,...$closure];
        if($id) check((bool)one('SELECT space_id FROM spaces WHERE space_id=? FOR UPDATE',[$id]),'Space not found.');
        if($id) query('UPDATE spaces SET space_code=?,space_type=?,capacity=?,space_status=?,closure_reason=?,lab_id=?,opens_at=?,closes_at=?,closure_start=?,closure_end=? WHERE space_id=?',[...$args,$id]);
        else query('INSERT INTO spaces(space_code,space_type,capacity,space_status,closure_reason,lab_id,opens_at,closes_at,closure_start,closure_end) VALUES(?,?,?,?,?,?,?,?,?,?)',$args);
    }
    return 'labs';
}
function venueOpenSql(string $date): string {
    return "(s.space_status='Open' OR (s.space_status='Closed' AND $date NOT BETWEEN s.closure_start AND s.closure_end))
        AND (l.lab_status='Open' OR (l.lab_status='Closed' AND $date NOT BETWEEN l.closure_start AND l.closure_end))";
}
function bookingAction(string $action,array $u): string {
    if($action==='book'){
        allow($u,['Student','Staff']); $space=positive('space_id'); $date=day(val('booking_date')); $start=val('start_time'); $end=val('end_time'); slot($date,$start,$end);
        $id=(int)($_POST['id']??0);
        if($id){
            $booking=one('SELECT * FROM lab_reservations WHERE reservation_id=? AND user_id=? FOR UPDATE',[$id,$u['user_id']]);
            check($booking && canChangeBooking($booking),'This reservation cannot be rescheduled.');
        }
        query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$u['user_id']]);
        check(!restricted($u['user_id'],'Booking'),'Booking privileges are restricted.');
        $open=venueOpenSql('requested.booking_date');
        $s=one("SELECT ($open) AS available,s.opens_at,s.closes_at FROM spaces s JOIN labs l USING(lab_id) CROSS JOIN (SELECT CAST(? AS DATE) AS booking_date) requested WHERE s.space_id=? FOR UPDATE",[$date,$space]);
        check(!empty($s['available']),'This space or laboratory is closed.');
        check((!$s['opens_at'] || $start.':00'>=$s['opens_at']) && (!$s['closes_at'] || $end.':00'<=$s['closes_at']),'This time is outside the space’s booking hours.');
        check(!one("SELECT reservation_id FROM lab_reservations WHERE space_id=? AND booking_date=? AND booking_status IN ('Confirmed','Pending') AND start_time<? AND end_time>? AND reservation_id<>? FOR UPDATE",[$space,$date,$end,$start,$id]),'This slot is already reserved.');
        if($id)query('UPDATE lab_reservations SET space_id=?,booking_date=?,start_time=?,end_time=?,booking_purpose=? WHERE reservation_id=?',[$space,$date,$start,$end,val('booking_purpose'),$id]);
        else query('INSERT INTO lab_reservations(space_id,user_id,booking_date,start_time,end_time,booking_purpose,booking_qr_code) VALUES(?,?,?,?,?,?,?)',[$space,$u['user_id'],$date,$start,$end,val('booking_purpose'),token()]);
    } elseif($action==='cancel_booking'){
        $b=one('SELECT * FROM lab_reservations WHERE reservation_id=? FOR UPDATE',[positive('id')]); check($b && ($b['user_id']==$u['user_id']||$u['role']==='Administrator'),'Access denied.');
        check(canChangeBooking($b),'This reservation cannot be cancelled.');
        query("UPDATE lab_reservations SET booking_status='Cancelled' WHERE reservation_id=?",[$b['reservation_id']]);
    }elseif($action==='end_booking'){
        allow($u,['Student','Staff']);
        check(query("UPDATE lab_reservations SET booking_status='Completed' WHERE reservation_id=? AND (?=0 OR user_id=?) AND booking_status='Confirmed' AND checked_in_at IS NOT NULL AND TIMESTAMP(booking_date,end_time)>NOW()",[positive('id'),(int)($u['role']==='Student'),$u['user_id']])->rowCount()===1,'This session is no longer active.');
    }else{
        allow($u,['Student','Staff']);
        $open=venueOpenSql('CURDATE()');
        check(query("UPDATE lab_reservations r JOIN spaces s USING(space_id) JOIN labs l USING(lab_id) SET r.checked_in_at=NOW(),r.checked_in_by=? WHERE r.booking_qr_code=? AND (?=0 OR r.user_id=?) AND r.booking_status='Confirmed' AND r.checked_in_at IS NULL AND r.booking_date=CURDATE() AND CURTIME()>=r.start_time AND CURTIME()<r.end_time AND $open",[$u['user_id'],val('reference',48),(int)($u['role']==='Student'),$u['user_id']])->rowCount()===1,'Check-in requires an unused QR code for a current reservation.');
    }
    return 'bookings';
}
function canChangeBooking(array $booking): bool {
    return $booking['booking_status']==='Confirmed' && !$booking['checked_in_at']
        && $booking['booking_date'].' '.$booking['start_time']>date('Y-m-d H:i:s');
}
function loanAction(string $action,array $u): string {
    if($action==='edit_loan'||$action==='cancel_loan'){
        allow($u,['Student']);
        $id=positive('id');
        $loan=one('SELECT * FROM borrowing WHERE borrowing_id=? AND student_id=? FOR UPDATE',[$id,$u['user_id']]);
        check($loan && $loan['borrowing_status']==='Pending','Only your pending requests can be changed.');
        if($action==='cancel_loan'){
            query("UPDATE borrowing SET borrowing_status='Cancelled' WHERE borrowing_id=?",[$id]);
            query("UPDATE equipment SET availability_status='Available' WHERE equipment_id=? AND availability_status='Reserved'",[$loan['equipment_id']]);
        }else{
            eligible($u['user_id']);
            $from=day(val('requested_pickup'));$due=day(val('expected_return_date'));
            check($from>=date('Y-m-d') && $due>=$from,'Choose a pickup today or later and a valid return deadline.');
            query('UPDATE borrowing SET requested_pickup=?,expected_return_date=?,borrowing_purpose=? WHERE borrowing_id=?',[$from,$due,val('borrowing_purpose'),$id]);
        }
        return 'loans';
    }
    if($action==='borrow'){
        allow($u,['Student']); eligible($u['user_id']); $id=positive('equipment_id'); $from=day(val('requested_pickup')); $due=day(val('expected_return_date'));
        check($from>=date('Y-m-d') && $due>=$from,'Choose a pickup today or later and a valid return deadline.');
        check(query("UPDATE equipment SET availability_status='Reserved' WHERE equipment_id=? AND availability_status='Available' AND approved_by_id IS NOT NULL",[$id])->rowCount()===1,'This item is unavailable.');
        query('INSERT INTO borrowing(student_id,equipment_id,requested_pickup,expected_return_date,borrowing_purpose,borrowing_qr_token) VALUES(?,?,?,?,?,?)',[$u['user_id'],$id,$from,$due,val('borrowing_purpose'),token()]); return 'loans';
    }
    allow($u,['Staff']); $b=one('SELECT * FROM borrowing WHERE borrowing_id=? FOR UPDATE',[positive('id')]); check((bool)$b,'Borrowing not found.');
    $id=$b['borrowing_id']; $asset=$b['equipment_id'];
    if($action==='approve_loan'||$action==='reject_loan'){
        check($b['borrowing_status']==='Pending' || ($action==='reject_loan' && $b['borrowing_status']==='Approved'),'This request was already processed.');
        if($action==='approve_loan'){eligible($b['student_id']); $status='Approved';}
        else { $status='Rejected'; query("UPDATE equipment SET availability_status='Available' WHERE equipment_id=?",[$asset]); }
        query('UPDATE borrowing SET borrowing_status=? WHERE borrowing_id=?',[$status,$id]); return 'loans';
    }
    check(hash_equals($b['borrowing_qr_token'],val('reference',48)),'The borrowing reference does not match.');
    if($action==='checkout'){
        check($b['borrowing_status']==='Approved' && $b['requested_pickup']<=date('Y-m-d') && $b['expected_return_date']>=date('Y-m-d'),'Checkout requires an approved request within its pickup window.');
        eligible($b['student_id']); query("UPDATE borrowing SET borrowing_status='Borrowed',pickup_date=NOW() WHERE borrowing_id=?",[$id]);
        query("UPDATE equipment SET availability_status='Borrowed' WHERE equipment_id=?",[$asset]);
    }else{
        check($b['borrowing_status']==='Borrowed','Only a checked-out item can be returned.');
        $condition=choice('return_condition',['Good','Minor Damage','Severe Damage','Missing']); $remarks=val('inspection_remarks',255,false);
        query("UPDATE borrowing SET borrowing_status='Returned',actual_return_date=NOW(),return_condition=?,inspection_remarks=?,inspected_by_id=? WHERE borrowing_id=?",[$condition,$remarks,$u['user_id'],$id]);
        query('UPDATE equipment SET equipment_condition=?,availability_status=? WHERE equipment_id=?',[$condition,$condition==='Good'?'Available':'Maintenance',$asset]);
        $incidents=[]; if($b['expected_return_date']<date('Y-m-d')) $incidents[]='Late return'; if($condition!=='Good') $incidents[]='Damage or loss';
        foreach($incidents as $type) query('INSERT INTO violations(violation_type,violation_date,violation_description,student_id,borrowing_id,recorded_by_id) VALUES(?,CURDATE(),?,?,?,?)',[$type,$remarks?:$type,$b['student_id'],$id,$u['user_id']]);
    }
    return 'loans';
}
