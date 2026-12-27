<?php
declare(strict_types=1);
require is_file(__DIR__.'/config.php')?__DIR__.'/config.php':__DIR__.'/config.sample.php';
date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors','0'); ini_set('log_errors','1');
const DATA = __DIR__.'/data';
const CAUSES = ['School fees','Books and stationery','Uniforms','Scholarships','Skills training','Where it is needed most'];
const DEFAULTS = ['rzp_id'=>'','rzp_secret'=>'','rzp_hook'=>'','upi'=>'','bank'=>'','account'=>'','ifsc'=>'','branch'=>'','goal'=>'0','goal_title'=>'','show_totals'=>'1','notify'=>'edumauli@yashinfotechpune.in','mail_from'=>'edumauli@yashinfotechpune.in','smtp_user'=>'','smtp_pass'=>'','smtp_host'=>'','tax_ok'=>'0','tax_until'=>'2027-03-31','tax_no'=>'AAHCE9864GF20241'];
const OFFICE = 'Royal Rahadki Green, Kalewadi Phata, Pune 411017';
const SECRETS = ['rzp_secret','rzp_hook','smtp_pass'];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function rupees(int $paise): string {
  $n = intdiv($paise,100); $p = $paise%100; $s=(string)$n; $last=substr($s,-3); $rest=substr($s,0,-3);
  if ($rest!=='') $last = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last;
  return '₹'.$last.($p?sprintf('.%02d',$p):'');
}
function words(int $n): string {
  $a=['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
  $b=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
  if ($n<20) return $a[$n]; if ($n<100) return trim($b[intdiv($n,10)].' '.$a[$n%10]);
  foreach ([10000000=>'Crore',100000=>'Lakh',1000=>'Thousand',100=>'Hundred'] as $v=>$w) if ($n>=$v) return trim(words(intdiv($n,$v)).' '.$w.' '.words($n%$v));
  return '';
}
function fy(string $date): string { $t=strtotime($date); $y=(int)date('Y',$t); if ((int)date('n',$t)<4) $y--; return $y.'-'.substr((string)($y+1),2); }

function db(): PDO {
  static $d; if ($d) return $d;
  $my = DB_NAME!=='';
  $o=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
  $d = $my ? new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,$o) : new PDO('sqlite:'.DATA.'/edumauli.sqlite',null,null,$o);
  if (!$my) $d->exec('PRAGMA busy_timeout=5000');
  $mark=DATA.'/schema2-'.($my?'mysql-'.substr(sha1(DB_HOST.DB_NAME),0,8):'sqlite');
  if (!is_file($mark)) {
    $id = $my?'INT AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT'; $e=$my?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    foreach ([
      "donations(id $id,ref VARCHAR(16) NOT NULL UNIQUE,token VARCHAR(40) NOT NULL,status VARCHAR(12) NOT NULL,method VARCHAR(12) NOT NULL,amount BIGINT NOT NULL,refunded BIGINT NOT NULL DEFAULT 0,purpose VARCHAR(255),name VARCHAR(100),email VARCHAR(150),phone VARCHAR(20),address VARCHAR(400),pan VARCHAR(200),note VARCHAR(600),wall INT NOT NULL DEFAULT 0,order_id VARCHAR(60) UNIQUE,payment_id VARCHAR(60) UNIQUE,utr VARCHAR(60),receipt VARCHAR(40) UNIQUE,created_at VARCHAR(19),paid_at VARCHAR(19))",
      "enquiries(id $id,ref VARCHAR(16) NOT NULL UNIQUE,kind VARCHAR(12),status VARCHAR(12) NOT NULL,purpose VARCHAR(255),name VARCHAR(100),email VARCHAR(150),phone VARCHAR(20),note VARCHAR(600),created_at VARCHAR(19))",
      "spending(id $id,day VARCHAR(10),amount BIGINT NOT NULL,purpose VARCHAR(100),details VARCHAR(300),created_at VARCHAR(19))",
      "admins(id $id,name VARCHAR(100),email VARCHAR(150) NOT NULL UNIQUE,pass VARCHAR(255) NOT NULL,created_at VARCHAR(19))",
      "news(id $id,day VARCHAR(10),title VARCHAR(120),body VARCHAR(400),created_at VARCHAR(19))",
      "settings(k VARCHAR(30) PRIMARY KEY,v VARCHAR(600))","counters(k VARCHAR(30) PRIMARY KEY,n INT NOT NULL)",
      "visits(day VARCHAR(10),page VARCHAR(20),n INT NOT NULL,PRIMARY KEY(day,page))",
      "log(id $id,at VARCHAR(19),who VARCHAR(150),what VARCHAR(400))","rate(id $id,k VARCHAR(80),at INT)"] as $t) $d->exec("CREATE TABLE IF NOT EXISTS $t$e");
    @file_put_contents($mark,now());
  }
  return $d;
}
function q(string $sql, array $a=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($a); return $s; }
function one(string $sql, array $a=[]) { return q($sql,$a)->fetch() ?: null; }
function val(string $sql, array $a=[]) { return q($sql,$a)->fetchColumn(); }
function ignore(): string { return DB_NAME!==''?'INSERT IGNORE':'INSERT OR IGNORE'; }
function logit(string $who,string $what): void { q('INSERT INTO log(at,who,what) VALUES(?,?,?)',[now(),$who,mb_substr($what,0,400)]); }

/* PAN numbers and gateway secrets are encrypted before they are stored */
function key32(): string { static $k; if ($k) return $k; $f=DATA.'/key.php';
  if (!is_file($f)) { $h=@fopen($f,'x'); if ($h) { fwrite($h,"<?php return '".bin2hex(random_bytes(32))."';\n"); fclose($h); @chmod($f,0600); } }
  $v=is_file($f)?include $f:''; if (!is_string($v)||strlen($v)!==64) throw new RuntimeException('app/data is not writable'); return $k=hex2bin($v); }
function seal(string $s): string { if ($s==='') return ''; $iv=random_bytes(12); $c=openssl_encrypt($s,'aes-256-gcm',key32(),OPENSSL_RAW_DATA,$iv,$t); return base64_encode($iv.$t.$c); }
function unseal(?string $s): string { if (!$s) return ''; $b=base64_decode($s); $r=openssl_decrypt(substr($b,28),'aes-256-gcm',key32(),OPENSSL_RAW_DATA,substr($b,0,12),substr($b,12,16)); return $r===false?'':$r; }

function setting(string $k): string { static $a; if ($a===null) { $a=DEFAULTS; foreach (q('SELECT k,v FROM settings') as $r) $a[$r['k']]=in_array($r['k'],SECRETS,true)?unseal($r['v']):(string)$r['v']; } $x=$a[$k]??''; return $k==='notify'&&$x==='contact@'.'edumaulifoundation.com'?DEFAULTS['notify']:$x; } // the first alert address was on a domain that does not exist
function save_setting(string $k,string $v): void { q('DELETE FROM settings WHERE k=?',[$k]); q('INSERT INTO settings(k,v) VALUES(?,?)',[$k,in_array($k,SECRETS,true)?seal($v):$v]); }

/* 80G is offered to donors only after an admin confirms with the CA that the approval is in force */
function tax_on(string $day): bool { return setting('tax_ok')==='1'&&$day<=setting('tax_until'); }
/* donations never completed: remove identity details after 30 days */
function tidy(): void { q("UPDATE donations SET pan='',address='',phone='',email='',name='Not completed' WHERE status IN('created','failed') AND created_at<? AND name<>'Not completed'",[date('Y-m-d H:i:s',time()-30*86400)]); }
/* true when under the limit */
function allowed(string $act,int $max,int $secs,?string $by=null): bool { $k=$act.':'.substr(hash_hmac('sha256',$by??($_SERVER['REMOTE_ADDR']??''),key32()),0,32);
  q('DELETE FROM rate WHERE at<?',[time()-86400]); if ((int)val('SELECT COUNT(*) FROM rate WHERE k=? AND at>?',[$k,time()-$secs])>=$max) return false;
  q('INSERT INTO rate(k,at) VALUES(?,?)',[$k,time()]); return true; }
function newref(string $p): string { $a='23456789ABCDEFGHJKMNPQRSTUVWXYZ'; $r=$p; for($i=0;$i<8;$i++) $r.=$a[random_int(0,30)]; return $r; }

function rzp(string $method,string $path,?array $body=null): array {
  $c=curl_init((defined('RZP_BASE')?constant('RZP_BASE'):'https://api.razorpay.com/v1').$path);
  curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_USERPWD=>setting('rzp_id').':'.setting('rzp_secret'),CURLOPT_HTTPHEADER=>['Content-Type: application/json']]);
  if ($body!==null) curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));
  $r=curl_exec($c); $code=curl_getinfo($c,CURLINFO_RESPONSE_CODE); $j=json_decode((string)$r,true);
  if ($code!==200||!is_array($j)) { error_log("Razorpay $method $path: $code ".substr((string)$r,0,300)); throw new RuntimeException('The payment service did not answer. No money was taken. Please try again.'); }
  return $j; }

/* Marks a donation paid exactly once and gives it the next receipt number of its financial year */
function mark_paid(int $id,?string $paymentId,string $who,?string $when=null): bool {
  $d=db(); $when=$when?:now(); $k='receipt-'.fy($when); $d->beginTransaction();
  try {
    q(ignore().' INTO counters(k,n) VALUES(?,0)',[$k]);
    $u=q("UPDATE donations SET status='paid',paid_at=?,payment_id=COALESCE(?,payment_id) WHERE id=? AND status NOT IN('paid','refunded')",[$when,$paymentId,$id]);
    if (!$u->rowCount()) { $d->rollBack(); return false; }
    q('UPDATE counters SET n=n+1 WHERE k=?',[$k]); $n=(int)val('SELECT n FROM counters WHERE k=?',[$k]);
    q('UPDATE donations SET receipt=? WHERE id=?',[sprintf('EMF/%s/%04d',fy($when),$n),$id]); $d->commit();
  } catch (Throwable $e) { $d->rollBack(); throw $e; }
  $r=one('SELECT * FROM donations WHERE id=?',[$id]); logit($who,"Payment confirmed: {$r['ref']}, ".rupees((int)$r['amount']).", receipt {$r['receipt']}");
  if ($r['email']) $GLOBALS['receipt_sent']=send_receipt($r,$who);
  if (setting('notify')) mailit(setting('notify'),'Donation received: '.rupees((int)$r['amount']),"{$r['name']} gave ".rupees((int)$r['amount'])." for: {$r['purpose']}.\nReference: {$r['ref']}\nOpen the admin panel: ".SITE_URL.'/admin/');
  return true; }
function receipt_url(array $r): string { return SITE_URL.'/receipt.php?ref='.$r['ref'].'&t='.$r['token']; }
/* Emails the donor a full copy of the receipt, with a link to print it. Used on confirmation and by "Email again". */
function send_receipt(array $r,string $who): bool {
  $amt=(int)$r['amount']; $mode=['razorpay'=>'Online payment','direct'=>'UPI or bank transfer','upi'=>'UPI','bank'=>'Bank transfer','cash'=>'Cash','cheque'=>'Cheque'][$r['method']]??$r['method'];
  $f=array_filter(['Receipt number'=>$r['receipt'],'Date'=>date('j F Y',strtotime($r['paid_at'])),'Received from'=>$r['name'],'Address'=>$r['address'],'For'=>$r['purpose'],'Paid by'=>$mode,'Transaction'=>$r['payment_id']?:$r['utr'],'Reference'=>$r['ref']]);
  $w='Rupees '.words(intdiv($amt,100)).' only'; $u=receipt_url($r); $t=''; $rows='';
  foreach ($f as $k=>$v) { $t.="$k: $v\n"; $rows.='<tr><td style="padding:9px 12px 9px 0;border-bottom:1px solid #e6dbea;color:#5d4569;width:36%;vertical-align:top">'.h($k).'</td><td style="padding:9px 0;border-bottom:1px solid #e6dbea;font-weight:600">'.h($v).'</td></tr>'; }
  $html='<!DOCTYPE html><html lang="en"><body style="margin:0;background:#f8f5fb;padding:20px 10px;font:16px/1.5 Arial,sans-serif;color:#2d0b3d"><div style="max-width:600px;margin:auto;background:#fff;border-radius:16px;padding:28px 24px">'
    .'<p style="margin:0;font-size:22px;font-weight:700">EduMauli Foundation</p><p style="margin:4px 0 0;color:#5d4569;font-size:14px">'.h(OFFICE).'<br>Phone +91 90223 58855<br>CIN U88900PN2024NPL227544. PAN AAHCE9864G</p>'
    .'<p style="margin:24px 0 0">Dear '.h($r['name']).',</p><p style="margin:8px 0 20px">Thank you for your donation. This is your receipt.</p>'
    .'<p style="margin:0;font-size:36px;line-height:1.2;font-weight:700;color:#067a73">'.h(rupees($amt)).'</p><p style="margin:2px 0 16px">'.h($w).'</p>'
    .'<table role="presentation" style="width:100%;border-collapse:collapse;border-top:2px solid #e6dbea;font-size:15px">'.$rows.'</table>'
    .'<p style="margin:24px 0"><a href="'.h($u).'" style="display:inline-block;background:#46125e;color:#fff;text-decoration:none;font-weight:700;padding:13px 24px;border-radius:99px">Print or save as PDF</a></p>'
    .'<p style="margin:0;color:#5d4569;font-size:14px">This receipt was made by computer and needs no signature.</p></div></body></html>';
  $ok=mailit($r['email'],'Donation receipt '.$r['receipt'].' from EduMauli Foundation',"Dear {$r['name']},\n\nThank you for your donation. This is your receipt.\n\n".rupees($amt)."\n$w\n\n$t\nPrint or save as PDF: $u\n\nEduMauli Foundation\n+91 90223 58855",$html);
  logit($who,($ok?'Receipt emailed: ':'RECEIPT EMAIL NOT SENT: ').$r['receipt']); return $ok; }
function mailit(string $to,string $sub,string $body,string $html=''): bool {
  if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return false; $smtp=setting('smtp_user')!==''&&setting('smtp_pass')!=='';
  $host=preg_replace('/^www\./','',(string)parse_url(SITE_URL,PHP_URL_HOST)); $from=setting('mail_from')?:($smtp?setting('smtp_user'):'contact@'.$host); $sub='=?UTF-8?B?'.base64_encode(preg_replace('/[\r\n]+/',' ',$sub)).'?=';
  $b64=fn($s)=>chunk_split(base64_encode($s)); $head="From: EduMauli Foundation <$from>\r\nReply-To: <$from>\r\nMIME-Version: 1.0\r\n";
  if ($html==='') { $head.="Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64"; $data=$b64($body); }
  else { $m='b'.bin2hex(random_bytes(12)); $head.="Content-Type: multipart/alternative; boundary=\"$m\""; $p=fn($t,$s)=>"--$m\r\nContent-Type: text/$t; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".$b64($s); $data=$p('plain',$body).$p('html',$html)."--$m--\r\n"; }
  try { $ok=$smtp?smtp($from,$to,"To: <$to>\r\nSubject: $sub\r\nDate: ".date('r')."\r\nMessage-ID: <".bin2hex(random_bytes(12))."@$host>\r\n$head\r\n\r\n$data"):@mail($to,$sub,$data,$head); }
  catch (Throwable $e) { error_log('Email: '.$e->getMessage()); $ok=false; }
  if (!$ok) error_log('Email not sent'); return $ok; }
/* sends through the foundation's own mailbox, over an encrypted connection */
function smtp(string $from,string $to,string $msg): bool {
  $h=setting('smtp_host')?:'smtp.hostinger.com'; $c=@stream_socket_client((defined('SMTP_TEST')?constant('SMTP_TEST'):"ssl://$h:465"),$n,$e,10); if (!$c) throw new RuntimeException("Could not reach $h"); stream_set_timeout($c,10);
  $say=function(?string $l,string $want) use($c) { if ($l!==null) fwrite($c,$l."\r\n"); do { $r=(string)fgets($c,1000); } while (isset($r[3])&&$r[3]==='-'); if (!str_starts_with($r,$want)) throw new RuntimeException('Mail server said: '.trim(substr($r,0,150))); };
  try { $say(null,'220'); $say('EHLO '.(parse_url(SITE_URL,PHP_URL_HOST)?:'localhost'),'250'); $say('AUTH LOGIN','334'); $say(base64_encode(setting('smtp_user')),'334'); $say(base64_encode(setting('smtp_pass')),'235');
    $say("MAIL FROM:<$from>",'250'); $say("RCPT TO:<$to>",'250'); $say('DATA','354'); $say(preg_replace('/^\./m','..',$msg)."\r\n.",'250'); @fwrite($c,"QUIT\r\n"); } finally { fclose($c); }
  return true; }
/* checks an online payment with Razorpay itself; captures it if it is only authorised */
function settle(array $d,string $pid,string $who): string {
  if (in_array($d['status'],['paid','refunded'],true)) return $d['status'];
  $p=rzp('GET','/payments/'.rawurlencode($pid));
  if (($p['order_id']??'')!==$d['order_id']||(int)($p['amount']??0)!==(int)$d['amount']||($p['currency']??'')!=='INR') throw new RuntimeException('This payment does not match the donation.');
  if ($p['status']==='authorized') $p=rzp('POST','/payments/'.rawurlencode($pid).'/capture',['amount'=>(int)$d['amount'],'currency'=>'INR']);
  if ($p['status']==='captured') { mark_paid((int)$d['id'],$pid,$who); return 'paid'; }
  return $d['status']; }
