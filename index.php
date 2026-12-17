<?php
declare(strict_types=1);
session_start();
require __DIR__.'/config.php';
$pdo=db();
$page=is_string($_GET['page']??null)?$_GET['page']:'home';

if ($page==='logout') { session_destroy(); session_start(); flash('You have signed out.'); go('?'); }
if ($page==='register' && $_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf(); $name=trim($_POST['full_name']??''); $email=strtolower(trim($_POST['email']??'')); $phone=trim($_POST['phone']??''); $pass=$_POST['password']??''; $confirmation=$_POST['password_confirmation']??'';
    $pass=is_string($pass)?$pass:''; $confirmation=is_string($confirmation)?$confirmation:'';
    if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || $phone==='') { flash('Enter valid name, email, and phone details.','error'); go('?page=register'); }
    $validPassword=mb_strlen($pass,'UTF-8')>=8 && preg_match('/[a-z]/',$pass)===1 && preg_match('/[A-Z]/',$pass)===1 && preg_match('/[^a-zA-Z0-9\s]/',$pass)===1;
    if (!$validPassword) { flash('Password must contain at least 8 characters, an uppercase and lowercase letter, and a symbol such as @.','error'); go('?page=register'); }
    if (!hash_equals($pass,$confirmation)) { flash('Passwords do not match.','error'); go('?page=register'); }
    try { $s=$pdo->prepare("INSERT INTO users(full_name,email,phone,password_hash,role) VALUES(?,?,?,?,'customer')"); $s->execute([$name,$email,$phone,password_hash($pass,PASSWORD_DEFAULT)]); flash('Account created. Sign in to search and reserve a car.'); go('?page=login'); }
    catch(PDOException $e) { flash($e->getCode()==='23000'?'That email is already registered.':'Could not create the account.','error'); go('?page=register'); }
}
if ($page==='login' && $_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf(); $s=$pdo->prepare('SELECT user_id,full_name,email,phone,password_hash,role FROM users WHERE email=?'); $s->execute([strtolower(trim($_POST['email']??''))]); $u=$s->fetch();
    if ($u && password_verify($_POST['password']??'',$u['password_hash'])) { session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user']=$u; flash('Welcome, '.$u['full_name'].'.'); go($u['role']==='admin'?'?page=admin':'?page=search'); }
    flash('Email or password is incorrect.','error'); go('?page=login');
}

if ($page==='reserve' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role('customer'); verify_csrf();
    $start=$_POST['start_date']??''; $end=$_POST['end_date']??''; $carId=(int)($_POST['car_id']??0); $pickup=(int)($_POST['pickup_branch']??0); $ret=(int)($_POST['return_branch']??0);
    if (!date_ok($start,$end)) { flash('Choose a future pickup date and a later return date.','error'); go('?page=search'); }
    try {
        $pdo->beginTransaction();
        $s=$pdo->prepare("SELECT daily_price FROM cars WHERE car_id=? AND status='active' FOR UPDATE"); $s->execute([$carId]); $car=$s->fetch();
        $over=$pdo->prepare("SELECT reservation_id FROM reservations WHERE car_id=? AND status IN ('confirmed','active') AND start_date < ? AND end_date > ? LIMIT 1"); $over->execute([$carId,$end,$start]);
        if (!$car || $over->fetch()) throw new RuntimeException('This car is no longer available for those dates.');
        $b=$pdo->prepare('SELECT COUNT(*) FROM branches WHERE branch_id IN (?,?)'); $b->execute([$pickup,$ret]); if ((int)$b->fetchColumn() !== count(array_unique([$pickup,$ret]))) throw new RuntimeException('Choose valid pickup and return branches.');
        $days=(new DateTime($start))->diff(new DateTime($end))->days; $total=$days*(float)$car['daily_price'];
        $s=$pdo->prepare("INSERT INTO reservations(user_id,car_id,pickup_branch,return_branch,start_date,end_date,daily_rate,total_amount,status) VALUES(?,?,?,?,?,?,?,?,'confirmed')");
        $s->execute([user()['user_id'],$carId,$pickup,$ret,$start,$end,$car['daily_price'],$total]); $pdo->commit(); flash('Reservation confirmed. Estimated total: '.number_format($total,2).' EGP.'); go('?page=my-bookings');
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); flash($e instanceof RuntimeException?$e->getMessage():'Could not reserve the car.','error'); go('?page=search'); }
}
if ($page==='car-save' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role('admin'); verify_csrf();
    $readPost=static function(string $key): string { $value=$_POST[$key]??''; return is_string($value)?trim($value):''; };
    $rawId=$readPost('car_id'); $id=$rawId===''?0:filter_var($rawId,FILTER_VALIDATE_INT);
    $branchId=filter_var($readPost('branch_id'),FILTER_VALIDATE_INT);
    $year=filter_var($readPost('model_year'),FILTER_VALIDATE_INT);
    $seats=filter_var($readPost('seats'),FILTER_VALIDATE_INT);
    $dailyPrice=filter_var($readPost('daily_price'),FILTER_VALIDATE_FLOAT);
    $brand=$readPost('brand'); $model=$readPost('model'); $plate=$readPost('plate_id'); $color=$readPost('color');
    $transmission=$readPost('transmission'); $status=$readPost('status');
    if ($id===false || $id<0 || $branchId===false || $branchId<1 || $year===false || $year<1990 || $year>(int)date('Y') || $seats===false || $seats<1 || $seats>12 || $dailyPrice===false || $dailyPrice<=0 || $brand==='' || $model==='' || $plate==='' || $color==='' || !in_array($transmission,['automatic','manual'],true) || !in_array($status,['active','out_of_service','inactive'],true)) {
        flash('Enter valid car details and try again.','error'); go('?page=cars');
    }
    $data=[$branchId,$brand,$model,$year,$plate,$color,$transmission,$seats,$dailyPrice,$status];
    try {
        $pdo->beginTransaction();
        $branch=$pdo->prepare('SELECT 1 FROM branches WHERE branch_id=?'); $branch->execute([$branchId]);
        if (!$branch->fetchColumn()) throw new RuntimeException('Choose a valid office.');
        if ($id>0) {
            $current=$pdo->prepare('SELECT status FROM cars WHERE car_id=? FOR UPDATE'); $current->execute([$id]); $oldStatus=$current->fetchColumn();
            if ($oldStatus===false) throw new RuntimeException('Car was not found.');
            $q=$pdo->prepare('UPDATE cars SET branch_id=?,brand=?,model=?,model_year=?,plate_id=?,color=?,transmission=?,seats=?,daily_price=?,status=? WHERE car_id=?');
            $q->execute([...$data,$id]);
        } else {
            $q=$pdo->prepare('INSERT INTO cars(branch_id,brand,model,model_year,plate_id,color,transmission,seats,daily_price,status) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute($data); $id=(int)$pdo->lastInsertId(); $oldStatus=null;
        }
        $history=$pdo->prepare('SELECT status FROM car_status_history WHERE car_id=? AND to_date IS NULL ORDER BY from_date DESC LIMIT 1 FOR UPDATE');
        $history->execute([$id]); $currentHistory=$history->fetchColumn();
        if ($currentHistory===false) {
            $pdo->prepare('INSERT INTO car_status_history(car_id,status,changed_by,note) VALUES(?,?,?,?)')->execute([$id,$status,user()['user_id'],'Initial status']);
        } elseif ($currentHistory!==$status) {
            $pdo->prepare('UPDATE car_status_history SET to_date=NOW() WHERE car_id=? AND to_date IS NULL')->execute([$id]);
            $pdo->prepare('INSERT INTO car_status_history(car_id,status,changed_by,note) VALUES(?,?,?,?)')->execute([$id,$status,user()['user_id'],'Status updated']);
        }
        $pdo->commit();
        flash('Car details saved.');
    } catch(RuntimeException $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error');
    } catch(PDOException $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        error_log($e->getMessage());
        flash($e->getCode()==='23000'?'That plate ID is already in use.':'Could not save the car.','error');
    }
    go('?page=cars');
}
if ($page==='rental-action' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role('admin'); verify_csrf(); $rid=(int)$_POST['reservation_id']; $action=$_POST['action']??'';
    try {
        $pdo->beginTransaction(); $s=$pdo->prepare('SELECT * FROM reservations WHERE reservation_id=? FOR UPDATE');$s->execute([$rid]);$r=$s->fetch();if(!$r)throw new RuntimeException('Reservation was not found.');
        if($action==='pickup' && $r['status']==='confirmed'){
            $pdo->prepare("UPDATE reservations SET status='active',picked_up_at=NOW() WHERE reservation_id=?")->execute([$rid]);
        } elseif($action==='return' && $r['status']==='active'){
            $method=$_POST['payment_method']??''; if(!is_string($method) || !in_array($method,['cash','card','bank_transfer'],true))throw new RuntimeException('Choose a valid payment method.');
            $paid=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id=? AND payment_status='paid'");$paid->execute([$rid]);$balance=(float)$r['total_amount']-(float)$paid->fetchColumn();
            if($balance>0.009)$pdo->prepare("INSERT INTO payments(reservation_id,amount,payment_method,received_by) VALUES(?,?,?,?)")->execute([$rid,$balance,$method,user()['user_id']]);
            $pdo->prepare("UPDATE reservations SET status='completed',returned_at=NOW() WHERE reservation_id=?")->execute([$rid]);
        } elseif($action==='cancel' && $r['status']==='confirmed'){
            $pdo->prepare("UPDATE reservations SET status='cancelled' WHERE reservation_id=?")->execute([$rid]);
        } else throw new RuntimeException('That action is not allowed for the current reservation status.');
        $pdo->commit(); flash($action==='return'?'Car returned; outstanding balance recorded as paid.':'Reservation updated.');
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash($e instanceof RuntimeException?$e->getMessage():'Could not update reservation.','error');}
    go('?page=reservations');
}
if ($page==='cancel' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role('customer'); verify_csrf();$s=$pdo->prepare("UPDATE reservations SET status='cancelled' WHERE reservation_id=? AND user_id=? AND status='confirmed'");$s->execute([(int)$_POST['reservation_id'],user()['user_id']]);flash($s->rowCount()?'Reservation cancelled.':'This reservation can no longer be cancelled.',$s->rowCount()?'success':'error');go('?page=my-bookings');
}

page_start(ucwords(str_replace('-',' ',$page)));
switch($page){
case 'home':
    echo '<section class="hero"><div><p class="eyebrow">YOUR JOURNEY STARTS HERE</p><h1>Find the right car.<br><em>Make the trip yours.</em></h1><p>Search cars across our Alexandria, Cairo and Giza offices, reserve online, and pick up where it suits you.</p><a class="button" href="'.(user()?'?page=search':'?page=register').'">Explore available cars</a></div></section><section class="stats"><div><strong>3</strong><span>Convenient offices</span></div><div><strong>24/7</strong><span>Online reservations</span></div><div><strong>4 steps</strong><span>Search, reserve, drive, return</span></div></section>';
    break;
case 'register':
    echo '<section class="form-card narrow"><p class="eyebrow">GET STARTED</p><h1>Create your account</h1><form method="post">';csrf_input();field('Full name','full_name','text','', 'required maxlength="120"');field('Email address','email','email','', 'required');field('Phone number','phone','tel','', 'required');field('Password (8+ chars, upper/lowercase and symbol)','password','password','', 'required minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[^A-Za-z0-9\\s]).{8,}" title="Use 8+ characters with uppercase, lowercase, and a symbol such as @."');field('Confirm password','password_confirmation','password','', 'required');echo '<button class="button">Create account</button></form><p>Already registered? <a href="?page=login">Sign in</a></p></section>';
    break;
case 'login':
    echo '<section class="form-card narrow"><p class="eyebrow">WELCOME BACK</p><h1>Sign in</h1><form method="post">';csrf_input();field('Email address','email','email','', 'required');field('Password','password','password','', 'required');echo '<button class="button">Sign in</button></form><p>New to us? <a href="?page=register">Create an account</a></p></section>';
    break;
case 'search':
    require_role('customer');$branches=$pdo->query('SELECT branch_id,branch_name,city FROM branches ORDER BY city')->fetchAll();$from=$_GET['start_date']??'';$to=$_GET['end_date']??'';$cars=[];$searched=isset($_GET['search']);
    if($searched && date_ok($from,$to)){$sql="SELECT c.*,b.branch_name,b.city FROM cars c JOIN branches b ON b.branch_id=c.branch_id WHERE c.status='active' AND NOT EXISTS(SELECT 1 FROM reservations r WHERE r.car_id=c.car_id AND r.status IN ('confirmed','active') AND r.start_date < ? AND r.end_date > ?)";$args=[$to,$from];foreach(['brand'=>'c.brand','model'=>'c.model','color'=>'c.color'] as $k=>$col){if(trim($_GET[$k]??'')!==''){$sql.=" AND $col LIKE ?";$args[]='%'.trim($_GET[$k]).'%';}}if(!empty($_GET['year'])){$sql.=' AND c.model_year=?';$args[]=(int)$_GET['year'];}if(!empty($_GET['max_price'])){$sql.=' AND c.daily_price<=?';$args[]=(float)$_GET['max_price'];}if(!empty($_GET['transmission']) && in_array($_GET['transmission'],['automatic','manual'],true)){$sql.=' AND c.transmission=?';$args[]=$_GET['transmission'];}if(!empty($_GET['min_seats'])){$sql.=' AND c.seats>=?';$args[]=(int)$_GET['min_seats'];}if(!empty($_GET['branch_id'])){$sql.=' AND c.branch_id=?';$args[]=(int)$_GET['branch_id'];}$sql.=' ORDER BY c.daily_price,c.brand,c.model';$s=$pdo->prepare($sql);$s->execute($args);$cars=$s->fetchAll();}
    echo '<div class="section-head"><div><p class="eyebrow">FIND YOUR RIDE</p><h1>Search available cars</h1></div></div><form class="filter-grid" method="get"><input type="hidden" name="page" value="search"><input type="hidden" name="search" value="1">';field('Pick-up date','start_date','date',$from,'required min="'.date('Y-m-d').'"');field('Return date','end_date','date',$to,'required min="'.date('Y-m-d',strtotime('+1 day')).'"');field('Brand','brand','text',$_GET['brand']??'');field('Model','model','text',$_GET['model']??'');field('Color','color','text',$_GET['color']??'');field('Year','year','number',$_GET['year']??'','min="1990" max="'.date('Y').'"');field('Max daily price (EGP)','max_price','number',$_GET['max_price']??'','min="1" step="0.01"');field('Minimum seats','min_seats','number',$_GET['min_seats']??'','min="1" max="12"');echo '<label>Transmission<select name="transmission"><option value="">Any type</option><option value="automatic" '.(($_GET['transmission']??'')==='automatic'?'selected':'').'>Automatic</option><option value="manual" '.(($_GET['transmission']??'')==='manual'?'selected':'').'>Manual</option></select></label><label>Office<select name="branch_id"><option value="">Any office</option>';foreach($branches as $b)echo '<option value="'.$b['branch_id'].'" '.((string)($_GET['branch_id']??'')===(string)$b['branch_id']?'selected':'').'>'.h($b['branch_name'].' · '.$b['city']).'</option>';echo '</select></label><button class="button">Search cars</button></form>';
    if($searched && !date_ok($from,$to))echo '<div class="notice error">Select a future pick-up date and a later return date.</div>';
    if($searched && date_ok($from,$to)){echo '<h2 class="subhead">'.count($cars).' cars found</h2><div class="car-grid">';foreach($cars as $c){echo '<article class="car-card"><div class="car-art">'.h(strtoupper(substr($c['brand'],0,1))).'<span>'.h(strtoupper($c['transmission'])).'</span></div><div class="car-body"><p class="eyebrow">'.h($c['brand']).' · '.h($c['model_year']).'</p><h2>'.h($c['model']).'</h2><p>'.h($c['color']).' · '.h($c['seats']).' seats · '.h($c['city']).'</p><p class="plate">Plate '.h($c['plate_id']).'</p><div class="price">'.number_format((float)$c['daily_price'],2).' <small>EGP / day</small></div><form method="post" action="?page=reserve">';csrf_input();echo '<input type="hidden" name="car_id" value="'.$c['car_id'].'"><input type="hidden" name="start_date" value="'.h($from).'"><input type="hidden" name="end_date" value="'.h($to).'"><label>Pick-up office<select name="pickup_branch" required>';foreach($branches as $b)echo '<option value="'.$b['branch_id'].'" '.((int)$b['branch_id']===(int)$c['branch_id']?'selected':'').'>'.h($b['branch_name'].' · '.$b['city']).'</option>';echo '</select></label><label>Return office<select name="return_branch" required>';foreach($branches as $b)echo '<option value="'.$b['branch_id'].'">'.h($b['branch_name'].' · '.$b['city']).'</option>';echo '</select></label><button class="button full">Reserve car</button></form></div></article>'; } if(!$cars)echo '<p class="empty">No cars match those dates and filters. Try a different office or date range.</p>';echo '</div>';}
    break;
case 'my-bookings':
    require_role('customer');$s=$pdo->prepare("SELECT r.*,c.brand,c.model,c.plate_id,b.branch_name AS pickup_name,br.branch_name AS return_name,COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.reservation_id=r.reservation_id AND p.payment_status='paid'),0) AS paid FROM reservations r JOIN cars c ON c.car_id=r.car_id JOIN branches b ON b.branch_id=r.pickup_branch JOIN branches br ON br.branch_id=r.return_branch WHERE r.user_id=? ORDER BY r.created_at DESC");$s->execute([user()['user_id']]);$rows=$s->fetchAll();echo '<p class="eyebrow">YOUR TRIPS</p><h1>My reservations</h1>';if(!$rows)echo '<p class="empty">No reservations yet. <a href="?page=search">Find a car</a>.</p>';foreach($rows as $r){echo '<article class="booking"><div><span class="badge '.h($r['status']).'">'.h(str_replace('_',' ',$r['status'])).'</span><h2>'.h($r['brand'].' '.$r['model']).'</h2><p>Plate '.h($r['plate_id']).' · '.h($r['start_date']).' to '.h($r['end_date']).'</p><p>Pick up: '.h($r['pickup_name']).' · Return: '.h($r['return_name']).'</p></div><div class="booking-total"><strong>'.number_format((float)$r['total_amount'],2).' EGP</strong><small>Paid: '.number_format((float)$r['paid'],2).' EGP</small>';if($r['status']==='confirmed'){echo '<form method="post" action="?page=cancel">';csrf_input();echo '<input type="hidden" name="reservation_id" value="'.$r['reservation_id'].'"><button class="button danger small">Cancel reservation</button></form>'; } echo '</div></article>';}
    break;
case 'admin':
    require_role('admin');$stats=['cars'=>$pdo->query('SELECT COUNT(*) FROM cars')->fetchColumn(),'customers'=>$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn(),'reservations'=>$pdo->query("SELECT COUNT(*) FROM reservations WHERE status IN ('confirmed','active')")->fetchColumn(),'revenue'=>$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_status='paid'")->fetchColumn()];echo '<p class="eyebrow">OPERATIONS OVERVIEW</p><h1>Admin dashboard</h1><div class="metric-grid">';foreach(['cars'=>'Fleet cars','customers'=>'Customers','reservations'=>'Open reservations','revenue'=>'Payments received (EGP)'] as $k=>$label)echo '<div class="metric"><span>'.h($label).'</span><strong>'.($k==='revenue'?number_format((float)$stats[$k],2):number_format((int)$stats[$k])).'</strong></div>';echo '</div><div class="quick-links"><a href="?page=cars">Manage the fleet →</a><a href="?page=reservations">Manage reservations →</a><a href="?page=reports">Run reports →</a></div>';
    break;
case 'cars':
    require_role('admin');$branches=$pdo->query('SELECT * FROM branches ORDER BY city')->fetchAll();$cars=$pdo->query("SELECT c.*,b.city,CASE WHEN c.status<>'active' THEN c.status WHEN EXISTS(SELECT 1 FROM reservations r WHERE r.car_id=c.car_id AND r.status IN ('confirmed','active') AND r.start_date<=CURDATE() AND r.end_date>CURDATE()) THEN 'rented' ELSE 'active' END AS status_today FROM cars c JOIN branches b ON b.branch_id=c.branch_id ORDER BY c.car_id DESC")->fetchAll();$edit=null;if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM cars WHERE car_id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch();}echo '<p class="eyebrow">FLEET MANAGEMENT</p><h1>Manage cars</h1><section class="form-card"><h2>'.($edit?'Edit car':'Add a car').'</h2><form class="filter-grid" method="post" action="?page=car-save">';csrf_input();if($edit)echo '<input type="hidden" name="car_id" value="'.$edit['car_id'].'">';field('Brand','brand','text',$edit['brand']??'','required');field('Model','model','text',$edit['model']??'','required');field('Year','model_year','number',$edit['model_year']??date('Y'),'required min="1990" max="'.date('Y').'"');field('Plate ID','plate_id','text',$edit['plate_id']??'','required');field('Color','color','text',$edit['color']??'','required');field('Daily rate (EGP)','daily_price','number',$edit['daily_price']??'','required min="1" step="0.01"');field('Seats','seats','number',$edit['seats']??5,'required min="1" max="12"');echo '<label>Transmission<select name="transmission"><option value="automatic">Automatic</option><option value="manual" '.(($edit['transmission']??'')==='manual'?'selected':'').'>Manual</option></select></label><label>Office<select name="branch_id">';foreach($branches as $b)echo '<option value="'.$b['branch_id'].'" '.((int)($edit['branch_id']??0)===(int)$b['branch_id']?'selected':'').'>'.h($b['branch_name'].' · '.$b['city']).'</option>';echo '</select></label><label>Fleet status<select name="status">';foreach(['active'=>'Active','out_of_service'=>'Out of service','inactive'=>'Inactive'] as $v=>$label)echo '<option value="'.$v.'" '.(($edit['status']??'active')===$v?'selected':'').'>'.$label.'</option>';echo '</select></label><button class="button">Save car</button></form></section><h2 class="subhead">Fleet ('.count($cars).')</h2><div class="table-scroll"><table><thead><tr><th>Plate</th><th>Car</th><th>Office</th><th>Rate / day</th><th>Status today</th><th></th></tr></thead><tbody>';foreach($cars as $c)echo '<tr><td>'.h($c['plate_id']).'</td><td>'.h($c['brand'].' '.$c['model'].' '.$c['model_year']).'</td><td>'.h($c['city']).'</td><td>'.number_format((float)$c['daily_price'],2).' EGP</td><td><span class="badge">'.h(str_replace('_',' ',$c['status_today'])).'</span></td><td><a href="?page=cars&edit='.$c['car_id'].'">Edit</a></td></tr>';echo '</tbody></table></div>';
    break;
case 'reservations':
    require_role('admin');$rows=$pdo->query("SELECT r.*,u.full_name,u.email,c.brand,c.model,c.plate_id,b.branch_name AS pickup_name,br.branch_name AS return_name,COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.reservation_id=r.reservation_id AND p.payment_status='paid'),0) AS paid FROM reservations r JOIN users u ON u.user_id=r.user_id JOIN cars c ON c.car_id=r.car_id JOIN branches b ON b.branch_id=r.pickup_branch JOIN branches br ON br.branch_id=r.return_branch ORDER BY r.created_at DESC")->fetchAll();echo '<p class="eyebrow">RENTAL WORKFLOW</p><h1>Reservations</h1><div class="table-scroll"><table><thead><tr><th>Customer</th><th>Car</th><th>Dates</th><th>Offices</th><th>Total / paid</th><th>Status & action</th></tr></thead><tbody>';foreach($rows as $r){echo '<tr><td>'.h($r['full_name']).'<small>'.h($r['email']).'</small></td><td>'.h($r['brand'].' '.$r['model']).'<small>'.h($r['plate_id']).'</small></td><td>'.h($r['start_date']).'<small>to '.h($r['end_date']).'</small></td><td>'.h($r['pickup_name']).'<small>→ '.h($r['return_name']).'</small></td><td>'.number_format((float)$r['total_amount'],2).'<small>Paid '.number_format((float)$r['paid'],2).' EGP</small></td><td><span class="badge '.h($r['status']).'">'.h($r['status']).'</span>';if(in_array($r['status'],['confirmed','active'],true)){echo '<form method="post" action="?page=rental-action" class="inline-form">';csrf_input();echo '<input type="hidden" name="reservation_id" value="'.$r['reservation_id'].'">';if($r['status']==='confirmed')echo '<button name="action" value="pickup" class="button small">Record pick-up</button><button name="action" value="cancel" class="button danger small">Cancel</button>';else echo '<select name="payment_method"><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option></select><button name="action" value="return" class="button small">Return & pay balance</button>';echo '</form>'; }echo '</td></tr>'; }echo '</tbody></table></div>';
    break;
case 'reports':
    require_role('admin');
    $report=is_string($_GET['report']??null)?$_GET['report']:'';
    $from=is_string($_GET['from']??null)?$_GET['from']:'';
    $to=is_string($_GET['to']??null)?$_GET['to']:'';
    $day=is_string($_GET['day']??null)?$_GET['day']:'';
    $userId=filter_var($_GET['user_id']??null,FILTER_VALIDATE_INT);
    $rows=null; $title=''; $reportError='';
    if (in_array($report,['reservations','payments'],true) && (!valid_date($from) || !valid_date($to) || $from>$to)) {
        $reportError='Select a valid date range.';
    } elseif ($report==='cars' && !valid_date($day)) {
        $reportError='Select a valid date.';
    } elseif ($report==='customer' && ($userId===false || $userId<1)) {
        $reportError='Enter a valid customer ID.';
    }
    if ($report==='reservations' && $reportError==='') {
        $title='Reservations in period';
        $s=$pdo->prepare('SELECT r.reservation_id,r.start_date,r.end_date,r.status,r.total_amount,u.user_id,u.full_name,u.email,u.phone,c.car_id,c.brand,c.model,c.plate_id,c.model_year,c.color,c.transmission,c.seats,c.daily_price,c.status AS car_status,b.branch_name AS car_home_branch,b.city AS car_home_city,b.address AS car_home_address FROM reservations r JOIN cars c ON c.car_id=r.car_id JOIN users u ON u.user_id=r.user_id JOIN branches b ON b.branch_id=c.branch_id WHERE r.start_date<=? AND r.end_date>? ORDER BY r.start_date');
        $s->execute([$to,$from]); $rows=$s->fetchAll();
    }
    if ($report==='cars' && $reportError==='') {
        $title='Car status on '.$day;
        $s=$pdo->prepare("SELECT fleet.car_id,fleet.plate_id,fleet.brand,fleet.model,fleet.model_year,CASE WHEN fleet.operational_status<>'active' THEN fleet.operational_status WHEN EXISTS(SELECT 1 FROM reservations r WHERE r.car_id=fleet.car_id AND r.status<>'cancelled' AND r.start_date<=? AND r.end_date>?) THEN 'rented' ELSE 'available' END AS status,fleet.city FROM (SELECT c.car_id,c.plate_id,c.brand,c.model,c.model_year,b.city,COALESCE((SELECT h.status FROM car_status_history h WHERE h.car_id=c.car_id AND h.from_date<CONCAT(?, ' 23:59:59') AND (h.to_date IS NULL OR h.to_date>CONCAT(?, ' 00:00:00')) ORDER BY h.from_date DESC LIMIT 1),c.status) AS operational_status FROM cars c JOIN branches b ON b.branch_id=c.branch_id) fleet ORDER BY fleet.car_id");
        $s->execute([$day,$day,$day,$day]); $rows=$s->fetchAll();
    }
    if ($report==='customer' && $reportError==='') {
        $title='Reservations of customer #'.$userId;
        $s=$pdo->prepare('SELECT u.user_id,u.full_name,u.email,u.phone,c.model,c.brand,c.plate_id,r.start_date,r.end_date,r.status,r.total_amount FROM reservations r JOIN users u ON u.user_id=r.user_id JOIN cars c ON c.car_id=r.car_id WHERE u.user_id=? ORDER BY r.start_date DESC');
        $s->execute([$userId]); $rows=$s->fetchAll();
    }
    if ($report==='payments' && $reportError==='') {
        $title='Daily payments';
        $s=$pdo->prepare("SELECT DATE(p.payment_date) AS payment_day,COUNT(*) AS payment_count,SUM(p.amount) AS total_paid FROM payments p WHERE p.payment_status='paid' AND p.payment_date>=? AND p.payment_date<? GROUP BY DATE(p.payment_date) ORDER BY payment_day");
        $s->execute([$from.' 00:00:00',date('Y-m-d',strtotime($to.' +1 day')).' 00:00:00']); $rows=$s->fetchAll();
    }
    echo '<p class="eyebrow">BUSINESS REPORTS</p><h1>Reports</h1><div class="report-grid">';foreach([['reservations','Reservations in a period','fromto'],['cars','Car status on a date','day'],['customer','A customer’s reservations','user'],['payments','Daily payments','fromto']] as [$key,$label,$type]){echo '<form class="report-card" method="get"><input type="hidden" name="page" value="reports"><input type="hidden" name="report" value="'.$key.'"><h2>'.h($label).'</h2>';if($type==='fromto'){field('From','from','date','','required');field('To','to','date','','required');}elseif($type==='day')field('Date','day','date','','required');else field('Customer ID','user_id','number','','required min="1"');echo '<button class="button small">Run report</button></form>'; }echo '</div>';
    if ($reportError!=='') echo '<div class="notice error">'.h($reportError).'</div>';
    if($rows!==null){echo '<h2 class="subhead">'.h($title).' · '.count($rows).' rows</h2><div class="table-scroll"><table><thead><tr>';if($rows){foreach(array_keys($rows[0]) as $k)echo '<th>'.h(str_replace('_',' ',$k)).'</th>';echo '</tr></thead><tbody>';foreach($rows as $r){echo '<tr>';foreach($r as $v)echo '<td>'.h($v).'</td>';echo '</tr>';}}else echo '<th>Result</th></tr></thead><tbody><tr><td>No records found.</td></tr>';echo '</tbody></table></div>';}
    break;
default: http_response_code(404);echo '<h1>Page not found</h1><a href="?">Go home</a>';
}
page_end();
