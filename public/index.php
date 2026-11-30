<?php
declare(strict_types=1);
require __DIR__.'/../app/core.php';
foreach(['accounts','resources','penalties','ui','account_pages','resource_pages','transaction_pages','dashboard'] as $file)require ROOT.'/app/'.$file.'.php';
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','path'=>'/']);
session_start();header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');
if(isset($_SESSION['last']) && time()-$_SESSION['last']>1800){$_SESSION=[];session_regenerate_id(true);}
$_SESSION['last']=time();$_SESSION['csrf']??=token();$u=[];$error='';$page=arg('p');$message=$_SESSION['notice']??'';unset($_SESSION['notice']);
function dispatch(string $action,array $u): string {
    if(in_array($action,['login','register','logout'],true))return authenticate($action);
    check((bool)$u,'Please sign in.');return tx(function()use($action,$u){
        $fresh=one("SELECT user_id,role FROM users WHERE user_id=? AND account_status='Approved' FOR UPDATE",[$u['user_id']]);
        check($fresh && $fresh['role']===$u['role'],'Account permissions changed. Reload and sign in again.');
        return match($action){
            'user','profile','review','upload','create_user','delete_user','delete_profile'=>accountAction($action,$u),
            'lab','space','equipment','delete_lab','delete_space','delete_equipment'=>resourceAction($action,$u),
            'book','cancel_booking','checkin','end_booking'=>bookingAction($action,$u),
            'borrow','approve_loan','reject_loan','checkout','return','edit_loan','cancel_loan'=>loanAction($action,$u),
            'issue','adjust','payment','cancel_penalty','restrict','lift'=>penaltyAction($action,$u),
            default=>throw new DomainException('Unknown action.')
        };
    });
}
function displayError(Throwable $err): string {
    if($err instanceof DomainException)return $err->getMessage();
    if($err instanceof PDOException && ($err->errorInfo[1]??0)==1062)return 'This email, student number, asset code or reference already exists.';
    error_log(get_class($err).' · '.$err->getCode().' · '.$err->getFile().':'.$err->getLine());
    return 'The operation could not be completed. Please try again.';
}
try{
    $u=currentUser();
    if(!$u && !empty($_SESSION['uid']))unset($_SESSION['uid']);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check(is_string($_POST['csrf']??null) && hash_equals($_SESSION['csrf'],$_POST['csrf']),'This form expired. Reload the page and try again.');
        $act=val('action');$dest=dispatch($act,$u);
        if($act==='delete_profile'){unset($_SESSION['uid']);session_regenerate_id(true);}
        if(!in_array($act,['register','login','logout'],true))$_SESSION['notice']??='Changes saved.';
        header('Location: '.linkTo($dest),true,303);exit;
    }
    if($page==='document'){
        allow($u,['Student','Staff','Administrator']);$kind=arg('kind');check(in_array($kind,['student_document','enrollment_document'],true),'Invalid document.');
        $r=one("SELECT student_id,$kind FROM student_verifications WHERE verification_id=?",[(int)arg('id')]);check($r && ($u['role']!=='Student'||$r['student_id']==$u['user_id']),'Access denied.');
        $path=storageDir().'/'.basename($r[$kind]);check(is_file($path),'Document unavailable.');header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.$kind.'.'.pathinfo($path,PATHINFO_EXTENSION).'"');readfile($path);exit;
    }
}catch(Throwable $err){$error=displayError($err);http_response_code($err instanceof DomainException?422:503);}
$nav=pages($u);$page=$page?:($u?'dashboard':'login');
if(!isset($nav[$page])){
    if(!$u && !$error){header('Location: ?p=login');exit;}
    $error=$error?:'Access denied.';http_response_code(403);$page=$u?'dashboard':'login';
}
$groups=$u?pageGroups($nav):[];
$scope=arg('scope');
$groupPage=$page==='scanner'?match($scope){
    'booking'=>'bookings','loan'=>'loans','penalty'=>'penalties',
    default=>isset($nav['inventory'])?'inventory':'catalogue',
}:$page;
$activeGroup=[];
foreach($groups as $group)if(isset($group[$groupPage]))$activeGroup=$group;
$title=$page==='dashboard'?$u['role'].' dashboard':$nav[$page];
if($page==='scanner')$title=match($scope){
    'booking'=>'Scan reservation QR','loan'=>'Scan borrowing QR',
    'penalty'=>'Scan penalty receipt',default=>'Scan equipment QR',
};
ob_start();
try{
    match($page){
        'login','register'=>authPage($page),'dashboard'=>dashboardPage($u),'reports'=>reportsPage(),'profile'=>profilePage($u),'verification'=>verificationPage($u),
        'users'=>usersPage(),'labs'=>labsPage(),'availability'=>availabilityPage($u),'bookings'=>bookingsPage($u),'catalogue','inventory'=>equipmentPage($page,$u),
        'loans'=>loansPage($u),'scanner'=>scannerPage($u,$scope),'penalties'=>penaltiesPage($u),'restrictions'=>restrictionsPage($u)
    };
}catch(Throwable $err){$error=displayError($err);http_response_code($err instanceof DomainException?422:503);}
$body=ob_get_clean();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> · MyFKLab</title>
<link rel="stylesheet" href="assets/app.css">
<script defer src="assets/libraries/qrcode.js"></script><script defer src="assets/libraries/chart.umd.js"></script>
<script defer src="assets/libraries/jsQR.js"></script><script defer src="assets/app.js"></script></head>
<body class="<?=$u?'workspace':'auth'?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<?php if($u):?>
<aside id="sidebar">
    <a class="brand" href="<?=e(linkTo('dashboard'))?>"><b>FK</b><span>MyFKLab<small>Faculty of Computing</small></span></a>
    <nav aria-label="Main navigation">
    <?php foreach($groups as $label=>$group):?>
        <a href="<?=e(linkTo(array_key_first($group)))?>" <?=$group===$activeGroup?'class="current"':''?> <?=$page===array_key_first($group)?'aria-current="page"':''?>><?=e($label)?></a>
    <?php endforeach;?>
    </nav>
</aside>
<div class="workspace-main">
    <header class="topbar">
        <time datetime="<?=date('Y-m-d')?>"><?=date('D, j M Y')?></time>
        <div class="identity"><?=e($u['full_name'])?> <small><?=e($u['role'])?></small></div>
        <form method="post"><?php hidden('action','logout');hidden('csrf',$_SESSION['csrf']);?><button class="secondary">Sign out</button></form>
    </header>
<?php else:?>
<div class="auth-frame">
    <aside class="cover">
        <div class="brand"><b>FK</b><span>MyFKLab<small>Faculty of Computing</small></span></div>
        <div class="cover-title">Lab equipment<br>and space<br>reservations</div>
        <p>Universiti Malaysia Pahang Al-Sultan Abdullah</p>
    </aside>
<?php endif;?>
<main id="main-content" class="<?=$u?'content':'auth-main'?>" tabindex="-1">
    <h1><?=e($title)?></h1>
    <?php if(count($activeGroup)>1 || $page==='scanner'):?>
        <nav class="section-nav" aria-label="Section navigation">
        <?php foreach($activeGroup as $key=>$label):?>
            <a href="<?=e(linkTo($key))?>" <?=$page===$key?'aria-current="page"':''?>><?=e($label)?></a>
        <?php endforeach;if($page==='scanner'):?>
            <a href="<?=e(linkTo('scanner',['scope'=>$scope]))?>" aria-current="page">Scan QR</a>
        <?php endif;?>
        </nav>
    <?php endif;?>
    <?php if($error):?><p class="notice error" role="alert"><?=e($error)?></p><?php endif;?>
    <?php if($message):?><p class="notice" role="status"><?=e($message)?></p><?php endif;?>
    <?=$body?>
</main>
</div>
</body></html>
