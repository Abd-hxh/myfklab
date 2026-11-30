<?php
function labOptions(): array {return maps('SELECT lab_id id,lab_name name FROM labs ORDER BY lab_name');}
function labsPage(): void {
    $labs=rows('SELECT * FROM labs ORDER BY lab_code');$spaces=rows('SELECT s.*,l.lab_code FROM spaces s JOIN labs l USING(lab_id) ORDER BY lab_code,space_code');
    foreach(['lab'=>$labs,'space'=>$spaces] as $kind=>$list){
        $isLab=$kind==='lab';$idKey=$kind.'_id';$statusKey=$kind.'_status';$codeKey=$kind.'_code';$r=[];
        if(arg('kind')===$kind && arg('id')){$matches=array_column($list,null,$idKey);$r=$matches[(int)arg('id')]??[];}
        if(arg('kind')!==$kind){
            if(arg('kind')!=='')continue;
            echo '<div class="quick">'.linkBtn($isLab?'Add laboratory':'Add room or workstation','labs',['kind'=>$kind]).'</div>';
            panel($isLab?'Laboratories':'Rooms and workstations');tableView($list,[$codeKey=>'Code',($isLab?'lab_name':'lab_code')=>'Laboratory',($isLab?'location':'space_type')=>($isLab?'Location':'Type'),'capacity'=>'Seats',$statusKey=>'Status','closure_start'=>'Closure starts','closure_end'=>'Closure ends','closure_reason'=>'Closure reason'],fn($v)=>linkBtn('Edit','labs',['kind'=>$kind,'id'=>$v[$idKey]]),$isLab?'No laboratories yet.':'No rooms or workstations yet.',true);echo '</section>';
            continue;
        }
        form($kind,($r?'Edit ':'Add ').($isLab?'laboratory':'space'),$r[$idKey]??0);field($codeKey,'Code','text',$r[$codeKey]??'');
        if($isLab){field('lab_name','Laboratory name','text',$r['lab_name']??'');field('location','Location','text',$r['location']??'');field('description','Description','text',$r['description']??'',false);}
        else{
            selectBox('lab_id','Laboratory',labOptions(),$r['lab_id']??'',true);selectBox('space_type','Type',['Room','Workstation'],$r['space_type']??'');
            field('opens_at','First booking time','time',substr($r['opens_at']??cfg('OPEN_TIME','08:00'),0,5));
            field('closes_at','Last booking end','time',substr($r['closes_at']??cfg('CLOSE_TIME','20:00'),0,5));
        }
        field('capacity','Capacity','number',$r['capacity']??1);selectBox('status','Status',['Open','Closed','Inactive'],$r[$statusKey]??'Open');field('closure_reason','Closure reason','text',$r['closure_reason']??'',false);field('closure_start','Closure start date','date',$r['closure_start']??'',false);
        field('closure_end','Closure end date','date',$r['closure_end']??'',false);
        finish($isLab?'Save laboratory':'Save space');
        if($r){form('delete_'.$kind,'',$r[$idKey],true);finish($isLab?'Delete laboratory':'Delete space');}
    }
}
function availabilityPage(array $u): void {
    $change=(int)arg('change');$booking=[];
    if($change){
        $booking=one('SELECT * FROM lab_reservations WHERE reservation_id=? AND user_id=?',[$change,$u['user_id']]);
        check($booking && canChangeBooking($booking),'This reservation cannot be rescheduled.');
    }
    $date=arg('booking_date')?:date('Y-m-d',strtotime('tomorrow'));$start=arg('start_time')?:cfg('OPEN_TIME','08:00');$end=arg('end_time')?:date('H:i',strtotime($start.' +1 hour'));$lab=(int)arg('lab_id');
    filterForm('availability');if($change)hidden('change',$change);selectBox('lab_id','Laboratory',[0=>'All laboratories']+labOptions(),$lab,true);field('booking_date','Booking date','date',$date);field('start_time','Start time','time',$start);field('end_time','End time','time',$end);filterEnd('availability',$change?['change'=>$change]:[],'Check availability');
    echo '<p>Operating hours '.e(cfg('OPEN_TIME','08:00')).'–'.e(cfg('CLOSE_TIME','20:00')).' · Kuala Lumpur time</p>';slot($date,$start,$end);
    $open=venueOpenSql('requested.booking_date');
    $r=rows("SELECT s.*,l.lab_name,l.location,l.lab_code FROM spaces s JOIN labs l USING(lab_id) CROSS JOIN (SELECT CAST(? AS DATE) AS booking_date) requested WHERE (?=0 OR l.lab_id=?) AND $open AND (s.opens_at IS NULL OR s.opens_at<=?) AND (s.closes_at IS NULL OR s.closes_at>=?) AND NOT EXISTS(SELECT 1 FROM lab_reservations b WHERE b.space_id=s.space_id AND b.booking_date=? AND b.booking_status IN ('Confirmed','Pending') AND b.start_time<? AND b.end_time>? AND b.reservation_id<>?) ORDER BY l.lab_code,s.space_code",[$date,$lab,$lab,$start,$end,$date,$end,$start,$change]);
    $args=['booking_date'=>$date,'start_time'=>$start,'end_time'=>$end,'lab_id'=>$lab];if($change)$args['change']=$change;
    foreach($r as $s)if($s['space_id']==arg('space_id')){
        form('book',($change?'Reschedule to ':'Reserve ').$s['lab_name'].' · '.$s['space_code'],$change);
        hidden('space_id',$s['space_id']);
        foreach(['booking_date','start_time','end_time'] as $k)hidden($k,$args[$k]);
        echo '<p>'.e("$date · $start – $end").'</p>';
        field('booking_purpose','Booking purpose','text',$booking['booking_purpose']??'');
        finish($change?'Save new time':'Confirm reservation');
    }
    panel('Available spaces');
    echo '<p class="slot-summary">'.e(date('D, j M Y',strtotime($date)).' · '.$start.'–'.$end.' · '.count($r).' '.(count($r)===1?'space':'spaces')).'</p>';
    tableView($r,['lab_name'=>'Laboratory','space_code'=>'Space','space_type'=>'Type','capacity'=>'Seats','location'=>'Location'],
        fn($space)=>linkBtn($space['space_id']==arg('space_id')?'Selected space':'Select space','availability',$args+['space_id'=>$space['space_id']]),
        'No spaces are available for this time. Try a different date or time.',true);
    echo '</section>';
}
function bookingsPage(array $u): void {
    $student=$u['role']==='Student';$id=(int)arg('id');
    if($u['role']!=='Administrator' && !$id)echo '<div class="quick">'.linkBtn('Scan check-in QR','scanner',['scope'=>'booking']).'</div>';
    $sql="SELECT b.*,s.space_code,l.lab_name,u.full_name,
        CASE WHEN booking_status='Confirmed' AND TIMESTAMP(booking_date,end_time)<=NOW() THEN 'Completed' ELSE booking_status END display_status,
        TIMESTAMP(booking_date,end_time)>NOW() AS within_session
        FROM lab_reservations b JOIN spaces s USING(space_id) JOIN labs l USING(lab_id) JOIN users u USING(user_id)
        WHERE (?=0 OR b.user_id=?) AND (?=0 OR reservation_id=?)";
    $rs=rows($sql.' ORDER BY booking_date DESC,start_time DESC',[(int)$student,$u['user_id'],$id,$id]);
    if(!$id){
        panel('Reservation history');
        tableView($rs,['reservation_id'=>'Reference','full_name'=>'Reserved by','lab_name'=>'Laboratory','space_code'=>'Space','booking_date'=>'Date','start_time'=>'Start','end_time'=>'End','display_status'=>'Status'],fn($r)=>linkBtn('Details','bookings',['id'=>$r['reservation_id']]));
        echo '</section>';return;
    }
    check((bool)$rs,'Reservation not found.');
    $r=$rs[0];panel('Reservation #'.$id);
    details($r,['lab_name'=>'Laboratory','space_code'=>'Space','full_name'=>'Reserved by','booking_date'=>'Date','start_time'=>'Start','end_time'=>'End','display_status'=>'Status','booking_purpose'=>'Purpose','checked_in_at'=>'Checked in']);
    if($r['display_status']==='Confirmed')qr($r['booking_qr_code']);
    echo '</section>';
    if($r['user_id']==$u['user_id'] && canChangeBooking($r)){
        echo '<div class="quick">'.linkBtn('Reschedule','availability',['change'=>$id]).'</div>';
        form('cancel_booking','',$id,true);finish('Cancel reservation');
    }
    if($u['role']!=='Administrator' && $r['display_status']==='Confirmed' && $r['checked_in_at'] && $r['within_session']){
        form('end_booking','',$id,true);finish('End session');
    }
}
function equipmentPage(string $page,array $u): void {
    $manage=$page==='inventory';$id=(int)arg('id');$r=$id?one('SELECT e.*,l.lab_name,l.location FROM equipment e JOIN labs l USING(lab_id) WHERE equipment_id=?',[$id]):[];
    if($id){check($r && ($manage || ($r['approved_by_id'] && $r['availability_status']!=='Inactive')),'Asset not found.');panel($r['equipment_name']);details($r,['asset_code'=>'Asset code','category'=>'Category','owner_name'=>'Owner','description'=>'Description','lab_name'=>'Laboratory','location'=>'Location','equipment_condition'=>'Condition','availability_status'=>'Availability']);if($r['approved_by_id'])qr($r['qr_token']);echo '</section>';}
    if($manage && !$id && arg('mode')!=='new'){
        echo '<div class="quick">'.linkBtn('Register equipment','inventory',['mode'=>'new']).linkBtn('Scan equipment QR','scanner',['scope'=>'equipment']).'</div>';
    }
    if($manage && ($id || arg('mode')==='new')){
        if($r && in_array($r['availability_status'],['Reserved','Borrowed'],true))return;
        form('equipment',$r?'Edit asset':'Register equipment',$id);foreach(['asset_code'=>'Asset code','equipment_name'=>'Equipment name','category'=>'Category','owner_name'=>'Owner','description'=>'Description'] as $k=>$v)field($k,$v,'text',$r[$k]??'',$k!=='description');
        selectBox('lab_id','Laboratory',labOptions(),$r['lab_id']??'',true);
        if($id){selectBox('availability_status','Approval / availability',['Pending','Available','Maintenance','Inactive'],$r['availability_status']);selectBox('equipment_condition','Condition',['Good','Minor Damage','Severe Damage','Missing'],$r['equipment_condition']);}finish($id?'Save equipment':'Register for approval');
        if($r){form('delete_equipment','',$id,true);finish('Delete equipment');}
        return;
    }elseif($r && $u['role']==='Student' && $r['availability_status']==='Available'){
        form('borrow','Request this equipment');hidden('equipment_id',$id);field('requested_pickup','Pickup date','date',date('Y-m-d'));field('expected_return_date','Expected return','date');field('borrowing_purpose','Borrowing purpose');finish('Submit borrowing request');
    }
    if($id)return;
    filterForm($page);field('q','Equipment or asset code','search',arg('q'),false);selectBox('category','Category',array_merge([''],array_column(rows('SELECT DISTINCT category FROM equipment ORDER BY category'),'category')),arg('category'));
    selectBox('lab_id','Laboratory',[0=>'All laboratories']+labOptions(),(int)arg('lab_id'),true);selectBox('status','Availability',['','Available','Pending','Reserved','Borrowed','Maintenance','Inactive'],arg('status'));filterEnd($page);
    $q='%'.arg('q').'%';$lab=(int)arg('lab_id');$list=rows("SELECT e.*,l.lab_name FROM equipment e JOIN labs l USING(lab_id) WHERE (equipment_name LIKE ? OR asset_code LIKE ?) AND (?='' OR category=?) AND (?='' OR availability_status=?) AND (?=0 OR lab_id=?) AND (?=1 OR (approved_by_id IS NOT NULL AND availability_status<>'Inactive')) ORDER BY equipment_name",[$q,$q,arg('category'),arg('category'),arg('status'),arg('status'),$lab,$lab,(int)$manage]);
    panel('Equipment records');tableView($list,['asset_code'=>'Asset','equipment_name'=>'Equipment','category'=>'Category','lab_name'=>'Laboratory','availability_status'=>'Availability'],fn($v)=>linkBtn('View details',$page,['id'=>$v['equipment_id']]));echo '</section>';
}
