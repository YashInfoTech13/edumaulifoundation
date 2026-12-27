<?php
declare(strict_types=1);
require __DIR__.'/../app/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
class Bad extends Exception {}
function out(array $a,int $code=200): never { http_response_code($code); echo json_encode($a,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function clean($v,int $max): string { return mb_substr(trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u','',is_string($v)?$v:'')??''),0,$max); }
function person(array $b): array {
  $n=clean($b['name']??'',100); $e=clean($b['email']??'',150); $p=preg_replace('/\D/','',clean($b['phone']??'',30));
  if (strlen($p)===12&&str_starts_with($p,'91')) $p=substr($p,2); elseif (strlen($p)===11&&$p[0]==='0') $p=substr($p,1);
  if (mb_strlen($n)<2) throw new Bad('Please enter your name.');
  if (!preg_match('/^[6-9]\d{9}$/',$p)) throw new Bad('Please enter a 10-digit mobile number.');
  if (!filter_var($e,FILTER_VALIDATE_EMAIL)) throw new Bad('Please enter a valid email address, so we can send your receipt.');
  return [$n,$e,$p]; }
function agreed(array $b): void { if (($b['agree']??false)!==true) throw new Bad('Please agree to our policies so that we can keep these details.'); }
function purpose($c): string { $c=is_array($c)?array_values(array_intersect(CAUSES,$c)):[]; return implode(', ',$c?:['Where it is needed most']); }
function mine(array $b): array { $d=one('SELECT * FROM donations WHERE ref=?',[clean($b['ref']??'',16)]); if (!$d||!hash_equals($d['token'],clean($b['token']??'',40))) throw new Bad('We could not find that donation.'); return $d; }

try {
  $a=$_GET['a']??''; $post=$_SERVER['REQUEST_METHOD']==='POST'; $raw=$post?(string)file_get_contents('php://input',false,null,0,200000):'';

  if ($a==='webhook') {
    if (!$post||setting('rzp_hook')===''||!hash_equals(hash_hmac('sha256',$raw,setting('rzp_hook')),$_SERVER['HTTP_X_RAZORPAY_SIGNATURE']??'')) out(['error'=>'signature'],400);
    $j=json_decode($raw,true); $ev=$j['event']??''; $p=$j['payload']['payment']['entity']??[]; $d=!empty($p['order_id'])?one('SELECT * FROM donations WHERE order_id=?',[$p['order_id']]):null;
    if ($d) {
      if (in_array($ev,['payment.captured','order.paid'],true)&&($p['status']??'')==='captured'&&(int)$p['amount']===(int)$d['amount']&&($p['currency']??'')==='INR') mark_paid((int)$d['id'],$p['id'],'Razorpay');
      elseif ($ev==='payment.failed') q("UPDATE donations SET status='failed' WHERE id=? AND status='created'",[$d['id']]);
      elseif ($ev==='refund.processed'&&$d['payment_id']===$p['id']) { $r=min((int)$d['amount'],(int)($p['amount_refunded']??0)); q('UPDATE donations SET refunded=?,status=? WHERE id=? AND refunded<?',[$r,$r>=(int)$d['amount']?'refunded':$d['status'],$d['id'],$r]); logit('Razorpay',"Refund on {$d['ref']}: ".rupees($r)); }
    }
    out(['ok'=>true]);
  }

  if ($a==='public') {
    $s=['live'=>true,'online'=>setting('rzp_id')!==''&&setting('rzp_secret')!=='','upi'=>setting('upi'),'bank'=>setting('account')!==''?['Bank'=>setting('bank'),'Account'=>setting('account'),'IFSC'=>setting('ifsc'),'Branch'=>setting('branch')]:null,'tax'=>tax_on(date('Y-m-d')),'tax_until'=>setting('tax_until'),'news'=>q('SELECT day,title,body FROM news ORDER BY day DESC,id DESC LIMIT 8')->fetchAll()];
    if (setting('show_totals')==='1') $s['sun']=['goal'=>(int)setting('goal')*100,'title'=>setting('goal_title'),'raised'=>(int)val("SELECT COALESCE(SUM(amount-refunded),0) FROM donations WHERE status='paid'"),'gifts'=>(int)val("SELECT COUNT(*) FROM donations WHERE status='paid'"),'used'=>(int)val('SELECT COALESCE(SUM(amount),0) FROM spending'),
      'wall'=>array_map(fn($r)=>['name'=>$r['wall']?$r['name']:'A well-wisher','for'=>$r['purpose']],q("SELECT name,wall,purpose FROM donations WHERE status='paid' ORDER BY paid_at DESC,id DESC LIMIT 12")->fetchAll())];
    out($s);
  }

  if (!$post||!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json')) out(['error'=>'Not found'],404);
  $b=json_decode($raw,true); if (!is_array($b)) throw new Bad('Please try again.');

  if ($a==='visit') { $pg=clean($b['page']??'',20); if (in_array($pg,['home','about','work','team','support','documents','contact','track','policies'],true)&&allowed('visit',600,3600)) { q(ignore().' INTO visits(day,page,n) VALUES(?,?,0)',[date('Y-m-d'),$pg]); q('UPDATE visits SET n=n+1 WHERE day=? AND page=?',[date('Y-m-d'),$pg]); } out(['ok'=>true]); }

  if ($a==='donate') {
    if (!allowed('donate',60,600)) throw new Bad('Too many tries. Please wait ten minutes, or call us.');
    $n=$b['amount']??0; if (!is_int($n)||$n<10||$n>500000) throw new Bad('Please choose an amount between ₹10 and ₹5,00,000. For a larger gift, please call us.');
    [$name,$email,$phone]=person($b); if (($b['indian']??false)!==true) throw new Bad('Please confirm that you are 18 or older and an Indian citizen giving your own money.'); agreed($b);
    $pan=''; $addr=clean($b['address']??'',400); if (mb_strlen($addr)<10) throw new Bad('Please enter your full address. The law asks us to keep the name and address of every donor.');
    if (!empty($b['tax'])) { $pan=strtoupper(clean($b['pan']??'',12)); if (!preg_match('/^[A-Z]{5}\d{4}[A-Z]$/',$pan)) throw new Bad('Please check the PAN. It looks like ABCDE1234F.'); }
    $online=setting('rzp_id')!==''&&setting('rzp_secret')!==''; $direct=setting('upi')!==''||setting('account')!=='';
    $m=($b['method']??'')==='direct'&&$direct?'direct':($online?'razorpay':($direct?'direct':'')); if ($m==='') throw new Bad('Online payment is not open yet. Please call us.');
    /* the donor changed the amount or details before paying: keep the same reference */
    if (!empty($b['ref'])&&$m==='direct') { $d=mine($b); if ($d['method']==='direct'&&$d['status']==='created') {
      q("UPDATE donations SET amount=?,purpose=?,name=?,email=?,phone=?,address=?,pan=?,note=?,wall=? WHERE id=? AND status='created'",[$n*100,purpose($b['causes']??[]),$name,$email,$phone,$addr,seal($pan),clean($b['note']??'',500),empty($b['wall'])?0:1,$d['id']]);
      out(['ref'=>$d['ref'],'token'=>$d['token'],'method'=>'direct','amount'=>$n*100]); } }
    $ref=newref('EM'); $tok=bin2hex(random_bytes(16));
    q('INSERT INTO donations(ref,token,status,method,amount,purpose,name,email,phone,address,pan,note,wall,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$ref,$tok,'created',$m,$n*100,purpose($b['causes']??[]),$name,$email,$phone,$addr,seal($pan),clean($b['note']??'',500),empty($b['wall'])?0:1,now()]);
    $r=['ref'=>$ref,'token'=>$tok,'method'=>$m,'amount'=>$n*100];
    if ($m==='razorpay') { $o=rzp('POST','/orders',['amount'=>$n*100,'currency'=>'INR','receipt'=>$ref,'notes'=>['ref'=>$ref]]); q('UPDATE donations SET order_id=? WHERE ref=?',[$o['id'],$ref]); $r+=['order'=>$o['id'],'key'=>setting('rzp_id')]; }
    out($r);
  }
  if ($a==='verify') {
    $d=mine($b); $pid=clean($b['payment_id']??'',60);
    if (!$d['order_id']||!hash_equals(hash_hmac('sha256',$d['order_id'].'|'.$pid,setting('rzp_secret')),clean($b['signature']??'',128))) throw new Bad('We could not confirm this payment. If money left your account, please call us with your reference number.');
    try { $st=settle($d,$pid,'Donor'); } catch (Throwable $e) { error_log($e->getMessage()); $st=$d['status']; }
    if ($st==='created') { q("UPDATE donations SET status='pending',payment_id=? WHERE id=? AND status='created'",[$pid,$d['id']]); $st='pending'; }
    out(['status'=>$st]);
  }
  if ($a==='utr') {
    $d=mine($b); $u=strtoupper(preg_replace('/[^A-Za-z0-9]/','',clean($b['utr']??'',60))); if (strlen($u)<6) throw new Bad('Please enter the transaction number from your bank or UPI app.');
    if ($d['method']!=='direct'||!in_array($d['status'],['created','pending'],true)) throw new Bad('This donation is already recorded.');
    if (val('SELECT COUNT(*) FROM donations WHERE utr=? AND id<>?',[$u,$d['id']])) throw new Bad('This transaction number was already used for another donation. Please check it, or call us.');
    q("UPDATE donations SET utr=?,status='pending' WHERE id=?",[$u,$d['id']]); if (setting('notify')) mailit(setting('notify'),'Please check a payment: '.rupees((int)$d['amount']),"{$d['name']} says they paid ".rupees((int)$d['amount']).".\nTransaction number: $u\nReference: {$d['ref']}\nCheck your bank account, then confirm it in the admin panel: ".SITE_URL.'/admin/');
    out(['status'=>'pending']);
  }
  if ($a==='pledge') {
    if (!allowed('pledge',30,600)) throw new Bad('Too many tries. Please wait ten minutes, or call us.');
    [$name,$email,$phone]=person($b); agreed($b); $k=clean($b['kind']??'',12); if (!in_array($k,['money','goods','time','partner'],true)) $k='goods'; $ref=newref('EQ'); $pp=purpose($b['causes']??[]); $note=clean($b['note']??'',500);
    q('INSERT INTO enquiries(ref,kind,status,purpose,name,email,phone,note,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[$ref,$k,'new',$pp,$name,$email,$phone,$note,now()]);
    if (setting('notify')) mailit(setting('notify'),"New offer of help: $k","$name offers: $k\nFor: $pp\nPhone: $phone\nEmail: $email\nNote: $note\nReference: $ref");
    out(['ref'=>$ref]);
  }
  if ($a==='track') {
    if (!allowed('track',40,600)) throw new Bad('Too many tries. Please wait ten minutes.');
    $ref=strtoupper(clean($b['ref']??'',16)); $c=strtolower(clean($b['contact']??'',150)); $ph=substr(preg_replace('/\D/','',$c),-10); $t=str_starts_with($ref,'EQ')?'enquiries':'donations';
    $d=one("SELECT * FROM $t WHERE ref=?",[$ref]); if (!$d||!((strlen($ph)===10&&$ph===$d['phone'])||($c!==''&&$c===strtolower($d['email'])))) throw new Bad('No match. Check the reference number, and use the same phone or email you gave us.');
    $r=['ref'=>$d['ref'],'status'=>$d['status'],'purpose'=>$d['purpose'],'date'=>$d['created_at'],'type'=>$t];
    if ($t==='donations') $r+=['amount'=>(int)$d['amount'],'paid_at'=>$d['paid_at'],'receipt'=>$d['receipt'],'token'=>$d['receipt']?$d['token']:null];
    out($r);
  }
  out(['error'=>'Not found'],404);
} catch (Bad $e) { out(['error'=>$e->getMessage()],422);
} catch (Throwable $e) { error_log((string)$e); out(['error'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Something went wrong. Please try again, or call us.'],500); }
