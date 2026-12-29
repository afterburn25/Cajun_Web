<?php
/** Portable rendering and source contract for the sandbox notification inbox. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);

if(($argv[1]??'')==='fixture'){
    define('CWP_BOOT',true);
    $queries=[];$_GET=['status'=>'queued'];
    function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function staff_require(string $permission):void{echo '<!--permission:'.esc($permission).'-->';}
    function admin_head(string $title,string $view,array $user):void{echo '<main><h1>'.esc($title).'</h1>';}
    function admin_foot():void{echo '</main>';}
    function support_current():mixed{return null;}
    function attempts_ready():bool{return true;}
    function notifications_ready():bool{return true;}
    function notifications_config():array{return ['enabled'=>true,'gateway_revision'=>7,'revision'=>3,'webhook_id'=>'10000000-0000-0000-0000-000000000002'];}
    function payments_gateway(string $environment):array{return ['revision'=>7,'validation'=>'authenticated'];}
    function site_url(string $path):string{return 'https://example.invalid/'.ltrim($path,'/');}
    function table(string $name):string{return 'cwp_'.$name;}
    function one(string $sql,array $parameters=[]):?array{global $queries;$queries[]=['sql'=>$sql,'parameters'=>$parameters];return ['total'=>51,'queued'=>51,'verified'=>0,'ignored'=>0];}
    function all(string $sql,array $parameters=[]):array{global $queries;$queries[]=['sql'=>$sql,'parameters'=>$parameters];$rows=[];for($id=151;$id>=101;$id--)$rows[]=['id'=>$id,'status'=>'queued','event_type'=>$id===151?'net.authorize.<script>alert(1)</script>':'net.authorize.payment.authcapture.created','notification_id'=>sprintf('10000000-0000-0000-0000-%012d',$id),'transaction_id'=>$id===151?'9" autofocus="autofocus':(string)(910000+$id),'received_at'=>'2026-12-05 12:00:00','attempt_id'=>$id===150?12:null,'body_hash'=>'PRIVATE_BODY_HASH','account_hash'=>'PRIVATE_ACCOUNT_HASH','reference'=>'PRIVATE_REFERENCE','actor_id'=>999];return $rows;}
    function admin_url(string $view='',array $parameters=[]):string{$query=['view'=>$view]+$parameters;return '/admin/index.php?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);}
    function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="synthetic-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
    function studio_hidden(string $name,mixed $value):void{echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">';}
    function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';}
    function admin_check(string $name,string $label,mixed $checked,string $value='1'):void{echo '<label><input type="checkbox" name="'.esc($name).'" value="'.esc($value).'" '.($checked?'checked':'').'>'.esc($label).'</label>';}
    function admin_help(string $label,string $text):void{echo '<details class="admin-context-help"><summary aria-label="Help: '.esc($label).'"><span aria-hidden="true">?</span><span class="sr-only">'.esc($label).'</span></summary><div class="admin-context-help__popover" role="note"><strong>'.esc($label).'</strong><p>'.esc($text).'</p></div></details>';}
    register_shutdown_function(static function():void{global $queries;echo '<!--queries:'.base64_encode(json_encode($queries,JSON_THROW_ON_ERROR)).'-->';});
    require dirname(__DIR__).'/site/admin/views/payment-notifications.php';
    notifications_admin_render(['id'=>1,'name'=>'Owner'],'');
}

$checks=[];
function apn_ok(string $label,bool $passed):void{global $checks;$checks[]=['name'=>$label,'passed'=>$passed];if(!$passed)throw new RuntimeException($label);}

try{
    $path=dirname(__DIR__).'/site/admin/views/payment-notifications.php';$source=file_get_contents($path);
    if($source===false)throw new RuntimeException('Payment notification view source unavailable.');
    $prefix=explode('function notifications_admin_render',$source,2)[0];
    apn_ok('Existing action handler bytes remain exact',hash('sha256',$prefix)==='03b489a4be50b236c218b9e6a2657b1c2bcae21e1f85a1c2e1fa1a70cdf753fc');
    $command=escapeshellarg(PHP_BINARY).' -n '.escapeshellarg(__FILE__).' fixture';$lines=[];$exit=0;exec($command,$lines,$exit);$html=implode("\n",$lines);
    apn_ok('Fixture renders successfully in minimal PHP',$exit===0&&str_contains($html,'Sandbox notifications'));
    apn_ok('Existing staff permission remains required',str_contains($html,'<!--permission:staff.manage-->'));
    apn_ok('Safety copy keeps receipt separate from payment evidence',str_contains($html,'Receipt is not payment evidence')&&str_contains($html,'Production checkout, live charges, customer messages and provisioning remain disabled'));
    apn_ok('Owner inbox explicitly states the checkout restriction',
        str_contains($html,'Notification inbox')&&str_contains($html,'Production and client checkout remain disabled'));
    apn_ok('Real persisted totals drive all four summary links',str_contains($html,'<strong>51</strong><p>All events</p>')&&str_contains($html,'<strong>51</strong><p>Queued</p>')&&str_contains($html,'<strong>0</strong><p>Verified</p>')&&str_contains($html,'<strong>0</strong><p>Ignored</p>'));
    apn_ok('Selected summary exposes the active status filter',substr_count($html,'aria-current="page"')===1&&preg_match('/<a class="metric" aria-current="page" href="[^"]*status=queued"/',$html)===1);
    apn_ok('Receiver readiness truthfully requires authenticated matching revision',str_contains($html,'Ready for signed sandbox events')&&str_contains($html,'>READY<'));
    apn_ok('External webhook setup is explicitly not performed by the page',str_contains($html,'does not create, register or activate a webhook in Authorize.net'));
    apn_ok('Existing receiver action and CSRF boundary remain singular',substr_count($html,'name="action" value="payments_notification_configure"')===1&&substr_count($html,'name="webhook_id"')===1&&substr_count($html,'name="enabled"')===1);
    apn_ok('Status filtering is accessible and preserves the exact allowlisted selection',str_contains($html,'role="search" aria-label="Filter sandbox notifications"')&&str_contains($html,'option value="queued" selected')&&str_contains($html,'Clear filter'));
    apn_ok('Bounded lookahead renders fifty records and one older-page link',substr_count($html,'<h3>Notification ')===50&&substr_count($html,'Older notifications')===1&&str_contains($html,'status%5B0%5D')===false&&str_contains($html,'status=queued'));
    apn_ok('Every queued record retains deliberate owner verification',substr_count($html,'name="action" value="payments_notification_verify"')===50&&substr_count($html,'name="owner_password"')===51);
    apn_ok('Attempt relationship remains available without exposing payment internals',str_contains($html,'Review sandbox attempt 12'));
    apn_ok('Stored notification text and transaction identifiers are escaped',str_contains($html,'net.authorize.&lt;script&gt;alert(1)&lt;/script&gt;')&&str_contains($html,'9&quot; autofocus=&quot;autofocus')&&!str_contains($html,'<script>alert(1)</script>'));
    apn_ok('Unprojected private notification fields never render',!str_contains($html,'PRIVATE_BODY_HASH')&&!str_contains($html,'PRIVATE_ACCOUNT_HASH')&&!str_contains($html,'PRIVATE_REFERENCE')&&!str_contains($html,'>999<'));
    apn_ok('Help controls expose current accessible contextual notes',substr_count($html,'class="admin-context-help"')===2&&substr_count($html,'class="admin-context-help__popover" role="note"')===2&&substr_count($html,'class="sr-only"')===2);
    preg_match('/<!--queries:([A-Za-z0-9+\/=]+)-->/',$html,$match);$queries=isset($match[1])?json_decode(base64_decode($match[1]),true,512,JSON_THROW_ON_ERROR):[];
    apn_ok('Summary query reads aggregate status counts only',isset($queries[0]['sql'])&&str_contains($queries[0]['sql'],'COUNT(*) AS total')&&str_contains($queries[0]['sql'],"SUM(status='queued')"));
    $page=$queries[1]??[];
    apn_ok('Inbox query projects only displayed relationship fields',isset($page['sql'])&&str_contains($page['sql'],'SELECT id,status,event_type,notification_id,transaction_id,received_at,attempt_id')&&!str_contains($page['sql'],'SELECT *'));
    apn_ok('Inbox query excludes hashes, webhook identifiers and private audit fields',isset($page['sql'])&&!preg_match('/body_hash|account_hash|webhook_id|reference|actor_id|verified_at/',$page['sql']));
    apn_ok('Filter and cursor are parameterized with a fixed 51-row lookahead',isset($page['sql'],$page['parameters'])&&str_contains($page['sql'],'id<? AND status=?')&&str_ends_with($page['sql'],'ORDER BY id DESC LIMIT 51')&&$page['parameters']===[PHP_INT_MAX,'queued']);
    apn_ok('View contains no gateway, provider or message dispatch implementation',!preg_match('/\b(?:curl_exec|stream_socket_client|fsockopen|notifications_receive|payments_capture|mail\s*\()\s*/',$source));
}catch(Throwable $error){$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}

$passed=!array_filter($checks,static fn(array $check):bool=>!$check['passed']);
echo json_encode(['passed'=>$passed,'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($passed?0:1);
