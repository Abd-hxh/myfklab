<?php
function dashboardPage(array $u): void {
    $id=$u['user_id'];
    if($u['role']==='Student'){
        studentDashboard($id);
        return;
    }

    $staff=$u['role']==='Staff';
    $queue=$staff?[
        ['Pending requests','loans',['status'=>'Pending'],scalar("SELECT COUNT(*) FROM borrowing WHERE borrowing_status='Pending'")],
        ['Ready for pickup','loans',['status'=>'Approved'],scalar("SELECT COUNT(*) FROM borrowing WHERE borrowing_status='Approved'")],
        ['Checked-out equipment','loans',['status'=>'Borrowed'],scalar("SELECT COUNT(*) FROM borrowing WHERE borrowing_status='Borrowed'")],
    ]:[
        ['Pending accounts','users',['status'=>'Pending'],scalar("SELECT COUNT(*) FROM users WHERE account_status='Pending'")],
        ['Equipment awaiting approval','inventory',['status'=>'Pending'],scalar("SELECT COUNT(*) FROM equipment WHERE availability_status='Pending'")],
        ['Rooms and workstations','labs',[],scalar('SELECT COUNT(*) FROM spaces')],
    ];

    echo '<div class="dashboard-grid"><section class="dashboard-section"><h2>Work queue</h2><ul class="work-list">';
    foreach($queue as [$label,$page,$args,$count]){
        echo '<li><a href="'.e(linkTo($page,$args)).'"><span>'.e($label).'</span><strong>'.e($count).'</strong><span aria-hidden="true">&rarr;</span></a></li>';
    }
    echo '</ul></section>';
    if($staff){
        dashboardActions('At the lab counter',[
            ['Scan borrowing QR','scanner',['scope'=>'loan']],
            ['Scan reservation QR','scanner',['scope'=>'booking']],
            ['Scan equipment QR','scanner',['scope'=>'equipment']],
        ]);
    }else{
        dashboardActions('Administration',[
            ['Create an account','users',['mode'=>'new']],
            ['Register equipment','inventory',['mode'=>'new']],
            ['View reports','reports',[]],
        ]);
    }
    echo '</div>';

    $metrics=[
        'Due for inspection'=>"SELECT COUNT(*) FROM borrowing WHERE borrowing_status='Borrowed' AND expected_return_date<=CURDATE()",
        'Damaged or missing'=>"SELECT COUNT(*) FROM equipment WHERE equipment_condition<>'Good'",
        'Active reservations'=>"SELECT COUNT(*) FROM lab_reservations WHERE booking_status='Confirmed' AND TIMESTAMP(booking_date,end_time)>NOW()",
        'Outstanding fines (RM)'=>"SELECT COALESCE(SUM(fine_amount-amount_paid),0) FROM penalties WHERE payment_status<>'Cancelled'",
    ];
    if(!$staff)$metrics+=['Registered students'=>"SELECT COUNT(*) FROM users WHERE role='Student'",'Laboratories'=>'SELECT COUNT(*) FROM labs','Equipment items'=>'SELECT COUNT(*) FROM equipment'];
    panel('Lab activity');
    stats(array_map(fn($sql)=>scalar($sql),$metrics));
    echo '</section>';
    panel('Recent violations');
    tableView(rows('SELECT v.*,student_number FROM violations v JOIN users ON student_id=user_id ORDER BY violation_id DESC LIMIT 10'),
        ['student_number'=>'Student','violation_type'=>'Violation','violation_date'=>'Date','violation_status'=>'Status'],null,'No violations recorded.');
    echo '</section>';
}

function dashboardActions(string $title,array $links): void {
    echo '<section class="dashboard-actions"><h2>'.e($title).'</h2><ul>';
    foreach($links as [$label,$page,$args]){
        echo '<li><a href="'.e(linkTo($page,$args)).'">'.e($label).'<span aria-hidden="true">&rarr;</span></a></li>';
    }
    echo '</ul></section>';
}

function studentDashboard(int $id): void {
    $bookings=rows("SELECT b.*,s.space_code,l.lab_name FROM lab_reservations b JOIN spaces s USING(space_id) JOIN labs l USING(lab_id) WHERE user_id=? AND booking_status='Confirmed' AND TIMESTAMP(booking_date,end_time)>NOW() ORDER BY booking_date,start_time",[$id]);
    $loans=rows("SELECT b.*,equipment_name FROM borrowing b JOIN equipment USING(equipment_id)
        WHERE student_id=? AND borrowing_status IN ('Approved','Borrowed')
        ORDER BY CASE WHEN borrowing_status='Approved' THEN requested_pickup ELSE expected_return_date END,borrowing_id LIMIT 1",[$id]);
    $verification=scalar('SELECT verification_status FROM student_verifications WHERE student_id=? ORDER BY verification_id DESC LIMIT 1',[$id])?:'Not submitted';

    echo '<div class="dashboard-grid"><section class="dashboard-section"><h2>Coming up</h2><ul class="work-list">';
    if($bookings){
        $next=$bookings[0];
        $date=date('D, j M',strtotime($next['booking_date']));
        echo '<li><a href="'.e(linkTo('bookings',['id'=>$next['reservation_id']])).'"><span><strong>'.e($next['lab_name']).'</strong><small>'.e($next['space_code'].' · '.$date.' · '.substr($next['start_time'],0,5)).'</small></span><span aria-hidden="true">&rarr;</span></a></li>';
    }else echo '<li class="queue-empty">No upcoming reservations</li>';
    if($loans){
        $next=$loans[0];
        $pickup=$next['borrowing_status']==='Approved';
        $date=date('D, j M',strtotime($next[$pickup?'requested_pickup':'expected_return_date']));
        echo '<li><a href="'.e(linkTo('loans',['id'=>$next['borrowing_id']])).'"><span><strong>'.e($next['equipment_name']).'</strong><small>'.e(($pickup?'Pickup ':'Return due ').$date).'</small></span><span aria-hidden="true">&rarr;</span></a></li>';
    }else echo '<li class="queue-empty">No equipment pickups or returns due</li>';
    echo '</ul></section>';
    dashboardActions('Book or borrow',[
        ['Find a lab space','availability',[]],
        ['Browse equipment','catalogue',[]],
        ['Borrowing eligibility · '.$verification,'verification',[]],
    ]);
    echo '</div>';

    panel('Current reservations');tableView($bookings,['lab_name'=>'Laboratory','space_code'=>'Space','booking_date'=>'Date','start_time'=>'Start','end_time'=>'End'],fn($r)=>linkBtn('Open reservation','bookings',['id'=>$r['reservation_id']]),'No current reservations.',true);echo '</section>';
    panel('Borrowing activity');tableView(rows('SELECT b.*,equipment_name FROM borrowing b JOIN equipment USING(equipment_id) WHERE student_id=? ORDER BY borrowing_id DESC LIMIT 10',[$id]),['equipment_name'=>'Equipment','pickup_date'=>'Checkout','expected_return_date'=>'Due','borrowing_status'=>'Status'],fn($r)=>linkBtn('Open borrowing','loans',['id'=>$r['borrowing_id']]),'No borrowing activity.',true);echo '</section>';

    $summary=one("SELECT COUNT(CASE WHEN borrowing_status='Borrowed' THEN 1 END) active,COUNT(CASE WHEN borrowing_status='Returned' THEN 1 END) completed,ROUND(SUM(TIMESTAMPDIFF(MINUTE,pickup_date,COALESCE(actual_return_date,NOW())))/60,1) hours FROM borrowing WHERE student_id=?",[$id]);
    panel('Borrowing summary');
    stats(['Active borrowings'=>$summary['active'],'Completed loans'=>$summary['completed'],'Borrowing hours'=>$summary['hours'],'Active restrictions'=>activeRestrictions($id),'Demerit points'=>scalar("SELECT SUM(demerit_points) FROM penalties JOIN violations USING(violation_id) WHERE student_id=? AND payment_status<>'Cancelled'",[$id])]);
    echo '</section><div class="charts">';
    chart('Monthly borrowings','bar',rows("SELECT DATE_FORMAT(request_date,'%Y-%m') label,COUNT(*) value FROM borrowing WHERE student_id=? GROUP BY label ORDER BY label",[$id]));
    chart('Borrowings by category','pie',rows('SELECT category label,COUNT(*) value FROM borrowing JOIN equipment USING(equipment_id) WHERE student_id=? GROUP BY category',[$id]));
    echo '</div>';
}
function reportsPage(): void {
    $date=day(arg('report_date')?:date('Y-m-d'));
    $range=arg('range')?:'Monthly';
    check(in_array($range,['Daily','Weekly','Monthly'],true),'Choose a reporting period.');
    $selected=new DateTimeImmutable($date);
    $from=match($range){
        'Daily'=>$selected,
        'Weekly'=>$selected->modify('monday this week'),
        'Monthly'=>$selected->modify('first day of this month'),
    };
    $until=$from->modify(match($range){'Daily'=>'+1 day','Weekly'=>'+1 week','Monthly'=>'+1 month'});
    $period=[$from->format('Y-m-d'),$until->format('Y-m-d')];
    filterForm('reports');selectBox('range','Period',['Daily','Weekly','Monthly'],$range);
    field('report_date','Date in reporting period','date',$date);filterEnd('reports');
    echo '<p>'.e($from->format('d M Y').' – '.$until->modify('-1 day')->format('d M Y')).'</p>';
    $r=one("SELECT COUNT(*) total,SUM(fine_amount) fine,SUM(amount_paid) paid,SUM(fine_amount-amount_paid) balance FROM penalties WHERE payment_status<>'Cancelled' AND issue_date>=? AND issue_date<?",$period);
    stats(['Penalties issued'=>$r['total'],'Fines issued (RM)'=>$r['fine'],'Paid on these fines (RM)'=>$r['paid'],'Outstanding on these fines (RM)'=>$r['balance']]);
    echo '<div class="charts">';
    chart('Reserved hours by laboratory','bar',rows("SELECT lab_name label,ROUND(SUM(TIME_TO_SEC(TIMEDIFF(end_time,start_time)))/3600,1) value FROM lab_reservations JOIN spaces USING(space_id) JOIN labs USING(lab_id) WHERE booking_status IN ('Confirmed','Completed') AND booking_date>=? AND booking_date<? GROUP BY lab_id,lab_name ORDER BY lab_name",$period));
    chart('Borrowings by category','bar',rows("SELECT category label,COUNT(*) value FROM borrowing JOIN equipment USING(equipment_id) WHERE pickup_date>=? AND pickup_date<? GROUP BY category ORDER BY category",$period));
    chart('Violation types','pie',rows("SELECT violation_type label,COUNT(*) value FROM violations WHERE violation_status<>'Cancelled' AND violation_date>=? AND violation_date<? GROUP BY violation_type",$period));
    echo '</div>';
}
