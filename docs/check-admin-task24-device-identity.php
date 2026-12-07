<?php
declare(strict_types=1);
use App\Services\Admin\DeviceIdentityValidationService as S;
require __DIR__.'/../app/Services/Admin/DeviceIdentityValidationService.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$n=0;
function check(bool $condition,string $label): void { global $n; if (!$condition) throw new RuntimeException('FAIL: '.$label); ++$n; echo '[OK] '.$label.PHP_EOL; }
function reject(callable $call,string $label): void { try { $call(); } catch (InvalidArgumentException) { check(true,$label); return; } check(false,$label); }
function bad(mixed $value,string $label): void { $r=S::inspect($value); check(!$r['ok'] && $r['devices']===[] && $r['errors']!==[] && $r['device_count']===0 && $r['imei_count']===0,$label); }
function synthetic(int $i): string { $s=str_pad((string)$i,14,'0',STR_PAD_LEFT); for ($j=0;$j<10;$j++) { try { return S::imei($s.$j); } catch (InvalidArgumentException) {} } throw new RuntimeException('fixture error'); }
try {
    $a='490154203237518'; $b='356938035643809'; $c='000000000000018';
    check(S::imei($a)===$a,'known Luhn example');
    check(S::imei($b)===$b,'second Luhn example');
    check(S::imei($c)===$c,'leading zero preserved');
    check(S::imei(" \t$a ")===$a,'outer whitespace');
    foreach (['490154203237519','123','1234567890123456','000000000000000','49015420323751A','490154203 237518','４９０１５４２０３２３７５１８',490154203237518,[],null,"$a\n",'1e14'] as $i=>$v) reject(fn()=>S::imei($v),'invalid IMEI '.($i+1));
    check(S::serial(' Abc-001_x.2 ')==='Abc-001_x.2','serial case preserved');
    check(strlen(S::serial(str_repeat('X',100)))===100,'serial max length');
    foreach (['',' ',str_repeat('A',101),'A B','<script>','_abc','ABC/DEF',"A\0B",'Điện thoại',123,[],null] as $i=>$v) reject(fn()=>S::serial($v),'invalid serial '.($i+1));
    $r=S::inspect("DEMO-A,$a\r\n\r\nDEMO-B,$b,$c");
    check($r['ok'] && $r['device_count']===2 && $r['imei_count']===3,'mixed single and dual devices');
    check($r['devices'][1]['line']===3,'physical line numbers');
    check($r['devices'][1]['imeis'][1]===['slot_number'=>2,'imei'=>$c],'second slot and leading zeros');
    check(S::inspect("DEMO-A,$a,")['ok'],'optional second slot');
    check(S::inspect("DEMO-A,$a\rDEMO-B,$b")['ok'],'CR line endings');
    bad("DEMO-A,$a,$a",'duplicate within one device');
    bad("DEMO-A,$a\nDEMO-B,$b,$a",'duplicate across devices and slots');
    bad("Demo-A,$a\nDEMO-A,$b",'case insensitive duplicate serial');
    bad("DEMO-A,,$b",'slot one required');
    bad("DEMO-A,$a,$b,$c",'third slot rejected');
    bad("DEMO-A,$a\nDEMO-B,invalid",'no partial accepted data');
    bad('','empty batch'); bad(" \n\t",'blank batch'); bad([], 'non-string batch');
    bad(str_repeat('A',128001),'byte limit');
    $lines=[]; for ($i=1;$i<=501;$i++) $lines[]='DEMO-'.$i.','.synthetic($i);
    $valid=S::inspect(implode("\n",array_slice($lines,0,500)));
    check($valid['ok'] && $valid['device_count']===500,'500-device boundary');
    bad(implode("\n",$lines),'501-device limit');
    $r=S::inspect("A,$a\n\nB,wrong"); check($r['errors'][0]['line']===3,'error line number');
    check(S::inspect("A,$a\nB,$b")===S::inspect("A,$a\nB,$b"),'deterministic result');
    echo "PASS $n TASK 24 DEVICE IDENTITY CHECKS (offline only)\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
