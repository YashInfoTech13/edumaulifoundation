<?php
declare(strict_types=1);
require __DIR__.'/app/lib.php';
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header('Referrer-Policy: no-referrer'); header("Content-Security-Policy: default-src 'none'; img-src 'self'; font-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
$d=one('SELECT * FROM donations WHERE ref=?',[(string)($_GET['ref']??'')]);
if (!$d||!$d['receipt']||!hash_equals($d['token'],(string)($_GET['t']??''))) { http_response_code(404); exit('Receipt not found.'); }
$pan=unseal($d['pan']); $day=substr($d['paid_at'],0,10); $amt=(int)$d['amount'];
$mode=['razorpay'=>'Online payment','direct'=>'UPI or bank transfer','upi'=>'UPI','bank'=>'Bank transfer','cash'=>'Cash','cheque'=>'Cheque'][$d['method']]??$d['method'];
$tax=tax_on($day)&&!($d['method']==='cash'&&$amt>200000);
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Donation receipt</title><link rel="stylesheet" href="fonts/fonts.css">
<style>body{margin:0;background:#f8f5fb;font:16px/1.55 Mukta,system-ui,sans-serif;color:#2d0b3d}main{background:#fff;max-width:720px;margin:32px auto;padding:36px;border-radius:24px}header{display:flex;gap:16px;align-items:center}header img{width:84px}h1{margin:0;font-size:26px;line-height:1.15}h2{margin:28px 0 6px;font-size:22px}.a{font-size:44px;font-weight:800;line-height:1.1;color:#067a73}dl{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);margin:20px 0;border-top:2px solid #e6dbea}dt,dd{margin:0;padding:9px 0;border-bottom:1px solid #e6dbea;overflow-wrap:anywhere}dd{font-weight:600}button{font:700 17px inherit;min-height:48px;padding:0 24px;border:0;border-radius:99px;background:#46125e;color:#fff}p{margin:.5em 0}@media(max-width:760px){main{margin:0;border-radius:0;padding:24px 18px}}@page{size:A4;margin:16mm}@media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}body{background:#fff}main{margin:0;padding:0;max-width:none}button{display:none}}</style></head><body><main>
<header><img src="img/logo.png" alt=""><div><h1>EduMauli Foundation</h1><?=h(OFFICE)?><br>Phone +91 90223 58855. Email contact@edumaulifoundation.com<br>CIN U88900PN2024NPL227544. PAN AAHCE9864G</div></header>
<h2>Donation receipt</h2><?php if ((int)$d['refunded']>0) echo '<p><b>Refunded: '.h(rupees((int)$d['refunded'])).'</b></p>'; ?>
<div class="a"><?=h(rupees($amt))?></div><p>Rupees <?=h(words(intdiv($amt,100)))?> only</p>
<dl><dt>Receipt number</dt><dd><?=h($d['receipt'])?></dd><dt>Date</dt><dd><?=h(date('j F Y',strtotime($d['paid_at'])))?></dd><dt>Received from</dt><dd><?=h($d['name'])?></dd>
<?php if ($d['address']) echo '<dt>Address</dt><dd>'.h($d['address']).'</dd>'; if ($pan) echo '<dt>PAN</dt><dd>'.h('XXXXXX'.substr($pan,-4)).'</dd>'; ?>
<dt>For</dt><dd><?=h($d['purpose'])?></dd><dt>Paid by</dt><dd><?=h($mode)?></dd><?php if ($d['payment_id']||$d['utr']) echo '<dt>Transaction</dt><dd>'.h($d['payment_id']?:$d['utr']).'</dd>'; ?><dt>Reference</dt><dd><?=h($d['ref'])?></dd></dl>
<?php if ($tax) echo '<p>80G provisional approval number '.h(setting('tax_no')).'. This receipt is not the tax certificate. The certificate (Form 114) is issued after the tax year ends, by 31 May, to donors who have given their PAN.</p>'; ?>
<p>Thank you for helping a child stay in school.</p><p style="color:#5d4569">This receipt was made by computer and needs no signature.</p><p style="margin-top:22px"><button onclick="print()">Print or save as PDF</button></p></main></body></html>
