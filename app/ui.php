<?php
function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function linkTo(string $p,array $args=[]): string {return '?'.http_build_query(['p'=>$p]+$args);}
function linkBtn(string $text,string $p,array $args=[]): string {return '<a class="action" href="'.e(linkTo($p,$args)).'">'.e($text).'</a>';}
function field(string $key,string $label,string $type='text',mixed $value='',bool $required=true): void {
    echo '<label>'.e($label).'<input type="'.e($type).'" name="'.e($key).'" value="'.e($value).'" '.($required?'required':'').' '.($type==='file'?'accept=".pdf,.jpg,.jpeg,.png"':'').'></label>';
}
function selectBox(string $key,string $label,array $options,mixed $selected='',bool $map=false): void{
    echo '<label>'.e($label).'<select name="'.e($key).'">';foreach($options as $k=>$v){$keyval=$map?$k:$v;echo '<option value="'.e($keyval).'" '.((string)$keyval===(string)$selected?'selected':'').'>'.e($v===''?'All':$v).'</option>'; }echo '</select></label>';
}
function hidden(string $k,mixed $v): void {echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';}
function form(string $action,string $title='',int $id=0,bool $confirm=false): void {
    echo '<form method="post" enctype="multipart/form-data" class="panel form-grid" '.($confirm?'data-confirm="1"':'').'>'; if($title) echo '<h2>'.e($title).'</h2>';
    hidden('action',$action);hidden('csrf',$_SESSION['csrf']);if($id) hidden('id',$id);
}
function finish(string $button): void {echo '<div class="form-action"><button>'.e($button).'</button></div></form>';}
function filterForm(string $page): void {echo '<form method="get" class="panel form-grid">';hidden('p',$page);}
function filterEnd(string $page,array $args=[],string $label='Search'): void {echo '<div class="form-action"><button>'.e($label).'</button><a class="action secondary" href="'.e(linkTo($page,$args)).'">Reset</a></div></form>';}
function arg(string $k): string {return is_string($_GET[$k]??null)?trim($_GET[$k]):'';}
function panel(string $title): void {echo '<section class="panel"><h2>'.e($title).'</h2>';}
function tableView(array $records,array $columns,?callable $action=null,string $empty='No matching records.',bool $stackOnMobile=false): void {
    if(!$records){echo '<p class="empty">'.e($empty).'</p>';return;}
    echo '<div class="scroll'.($stackOnMobile?' stack-table':'').'"><table role="table"><thead role="rowgroup"><tr role="row">';
    foreach($columns as $label)echo '<th scope="col" role="columnheader">'.e($label).'</th>';
    if($action)echo '<th scope="col" role="columnheader">Actions</th>';
    echo '</tr></thead><tbody role="rowgroup">';
    foreach($records as $r){
        echo '<tr role="row">';
        foreach($columns as $key=>$label){
            $value=$r[$key]??'—';
            echo '<td role="cell">'.($stackOnMobile?'<span class="mobile-label" aria-hidden="true">'.e($label).'</span>':'')
                .'<span>'.(str_contains($key,'status')?statusLabel($value):displayValue($key,$value)).'</span></td>';
        }
        if($action)echo '<td role="cell" class="row-action">'.$action($r).'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
function displayValue(string $key,mixed $value): string {
    if(is_string($value)){
        if((str_ends_with($key,'_date') || str_ends_with($key,'_at') || in_array($key,['requested_pickup','closure_start','closure_end'],true))
            && preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D',$value)){
            return '<time datetime="'.e(str_replace(' ','T',$value)).'">'.e(date(strlen($value)>10?'j M Y, H:i':'j M Y',strtotime($value))).'</time>';
        }
        if(in_array($key,['start_time','end_time','opens_at','closes_at'],true) && preg_match('/^\d{2}:\d{2}:\d{2}$/D',$value)){
            return '<time datetime="'.e($value).'">'.e(substr($value,0,5)).'</time>';
        }
    }
    return e($value);
}
function statusLabel(string $value): string {
    $tone=match($value){
        'Open','Available','Approved','Confirmed','Paid','Returned','Completed'=>'ready',
        'Pending','Reserved','Borrowed','Partial','Unpaid','Maintenance','Scheduled'=>'attention',
        'Rejected','Disabled','Closed','Cancelled'=>'blocked',
        default=>'neutral',
    };
    return '<span class="status" data-tone="'.$tone.'">'.e($value).'</span>';
}
function stats(array $metrics): void {echo '<div class="metrics">';foreach($metrics as $label=>$value)echo '<article><span>'.e($label).'</span><strong>'.e($value??0).'</strong></article>';echo '</div>';}
function details(array $row,array $cols): void {echo '<dl>';foreach($cols as $k=>$label) echo '<div><dt>'.e($label).'</dt><dd>'.displayValue($k,$row[$k]??'—').'</dd></div>';echo '</dl>';}
function qr(string $ref): void {echo '<details class="qr"><summary>View QR code</summary><canvas data-qr="'.e($ref).'"></canvas><code>'.e($ref).'</code></details>';}
function chart(string $title,string $type,array $data): void {
    panel($title);if(!$data)echo '<p class="empty">No activity in this period.</p>';
    else{echo '<canvas data-chart="'.e($type).'" data-series="'.e(json_encode($data)).'"></canvas><details><summary>View chart data</summary>';tableView($data,['label'=>'Period or category','value'=>'Total']);echo '</details>';}echo '</section>';
}
function maps(string $sql): array {return array_column(rows($sql),'name','id');}
function iconScan(): void {
    echo '<div class="qr-scanner"><button type="button" class="secondary scan">Scan QR with camera</button><video playsinline muted hidden></video><small role="status"></small></div>';
}
function pages(array $u): array {
    $role=$u['role']??'';
    if(!$role)return ['login'=>'Sign in','register'=>'Student registration'];
    $p=['dashboard'=>'Overview','profile'=>'My profile','verification'=>'Borrowing eligibility'];
    if($role==='Administrator')$p+=['users'=>'User accounts','labs'=>'Labs & workstations'];
    if($role!=='Administrator')$p['availability']='Find a space';
    $p['bookings']=$role==='Student'?'My bookings':'Reservation records';
    if($role==='Student')$p['catalogue']='Equipment catalogue';
    if($role!=='Student')$p['inventory']='Equipment management';
    if($role!=='Administrator')$p['loans']=$role==='Student'?'My borrowings':'Borrowing requests';
    $p+=['penalties'=>$role==='Student'?'My penalties':'Penalty records','restrictions'=>'Privilege restrictions','scanner'=>'Scan QR'];
    if($role!=='Student')$p['reports']='Reports';
    return $p;
}

function pageGroups(array $nav): array {
    $groups=[];
    foreach([
        'Dashboard'=>['dashboard','reports'],
        'Reservations'=>['availability','bookings','labs'],
        'Equipment'=>['catalogue','inventory','loans'],
        'Penalties'=>['penalties','restrictions'],
        'Accounts'=>['profile','users','verification'],
    ] as $label=>$keys){
        foreach($keys as $key)if(isset($nav[$key]))$groups[$label][$key]=$nav[$key];
    }
    return $groups;
}
