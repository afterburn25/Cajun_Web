<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);

$fixtureRoot=dirname(__DIR__).'/test-runtime/admin-backup-history-list';
@mkdir($fixtureRoot.'/app/backups',0700,true);
file_put_contents($fixtureRoot.'/app/backups/archive.php',"<?php\n");
define('CWP_BOOT',true);define('CWP_CODE_ROOT',$fixtureRoot);

$checks=[];$rows=[];$drills=[];$actions=[];$database=[];$queries=[];
function backup_list_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'fixture_'.$name;}
function backups_ready():bool{return true;}
function staff_can(string $permission,array $user):bool{return $permission==='staff.manage'&&($user['role']??'')==='owner';}
function admin_url(string $view='dashboard',array $query=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$query);}
function admin_action(string $action):void{global $actions;$actions[]=$action;echo '<input type="hidden" name="action" value="'.esc($action).'">';}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<input name="'.esc($name).'">';}
function admin_textarea(string $name,string $label,string $value='',int $rows=4,int $max=5000):void{echo '<textarea name="'.esc($name).'">'.esc($value).'</textarea>';}
function admin_check(string $name,string $label,bool $checked=false):void{echo '<input type="checkbox" name="'.esc($name).'">';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section data-empty><h2>'.esc($title).'</h2><p>'.esc($text).'</p></section>';}
function all(string $sql,array $params=[]):array{global $rows,$drills,$queries;$queries[]=['sql'=>$sql,'params'=>$params];return str_contains($sql,'fixture_backup_drills')?$drills:$rows;}
function backups_database(array $row):?array{global $database;return $database[$row['id']]??null;}
function backup_list_render(array $saved,array $savedDrills,array $db,array $user=['role'=>'owner']):array{global $rows,$drills,$database,$actions,$queries;$rows=$saved;$drills=$savedDrills;$database=$db;$actions=[];$queries=[];$_GET=[];ob_start();backups_page($user);return [(string)ob_get_clean(),$actions,$queries];}

require dirname(__DIR__).'/site/includes/layout/backups.php';

try{
    [$empty,,$emptyQueries]=backup_list_render([],[],[]);
    backup_list_ok('Empty saved history uses an inert truthful state',str_contains($empty,'No backups have been recorded')&&str_contains($empty,'data-empty')&&!str_contains($empty,'data-backup-history-row'));
    backup_list_ok('Empty history performs only the bounded backup read',count($emptyQueries)===1&&!str_contains($emptyQueries[0]['sql'],'backup_drills'));

    $saved=[
        ['id'=>'aaaaaaaa111111111111111111111111','created_at'=>'2026-12-04 10:00:00','retain_until'=>'2099-12-31','items'=>12,'bytes'=>1572864,'manifest'=>json_encode(['notes'=>'Known <good> checkpoint']),'status'=>'applied','restored_at'=>'2026-12-05 11:00:00'],
        ['id'=>'aaaaaaaa222222222222222222222222','created_at'=>'2026-12-03 09:00:00','retain_until'=>'2000-01-01','items'=>8,'bytes'=>524288,'manifest'=>'"not an object"','status'=>'failed','restored_at'=>null],
    ];
    $savedDrills=[
        ['backup_id'=>$saved[0]['id'],'result'=>'verified','verified'=>12,'missing'=>0,'mismatched'=>0,'finished_at'=>'2026-12-05 12:00:00'],
        ['backup_id'=>$saved[1]['id'],'result'=>'failed','verified'=>6,'missing'=>1,'mismatched'=>1,'finished_at'=>'2026-12-05 12:30:00'],
    ];
    [$html,$ownerActions,$ownerQueries]=backup_list_render($saved,$savedDrills,[$saved[0]['id']=>['tables'=>7,'rows'=>42]]);
    backup_list_ok('History is a named keyboard-focusable five-column region',str_contains($html,'role="region"')&&str_contains($html,'aria-labelledby="stored-backups-caption"')&&str_contains($html,'tabindex="0"')&&substr_count($html,'scope="col"')===5);
    backup_list_ok('Bounded heading and caption describe shown records without total-count claim',str_contains($html,'newest 100 records')&&str_contains($html,'Newest 2 recorded backup archives'));
    backup_list_ok('Rows retain escaped notes IDs and explicit UTC timestamps',substr_count($html,'data-backup-history-row')===2&&str_contains($html,'Backup aaaaaaaa')&&str_contains($html,'Known &lt;good&gt; checkpoint')&&!str_contains($html,'Known <good> checkpoint')&&str_contains($html,'2026-12-04 10:00:00 UTC'));
    backup_list_ok('Contents remain derived from saved item byte and database-export facts',str_contains($html,'12 deployable items')&&str_contains($html,'7 tables / 42 rows exported')&&str_contains($html,'1.5 MiB')&&str_contains($html,'8 deployable items')&&str_contains($html,'0.5 MiB'));
    backup_list_ok('Retention and restore states remain distinct',str_contains($html,'status-badge active">Retained')&&str_contains($html,'status-badge failed">Past retention')&&str_contains($html,'status-badge active">Restored')&&str_contains($html,'status-badge failed">Last restore failed'));
    backup_list_ok('Latest drill evidence remains truthful and bounded',str_contains($html,'verified</strong> — all 12 items extracted and matched')&&str_contains($html,'6 verified, 1 missing, 1 mismatched'));
    backup_list_ok('Existing download preview drill and prune actions remain available',substr_count($html,'>Download archive</a>')===2&&substr_count($html,'>Preview restore</a>')===2&&count(array_filter($ownerActions,static fn(string $action):bool=>$action==='backups_drill'))===2&&in_array('backups_prune',$ownerActions,true));
    backup_list_ok('Duplicate short IDs retain distinct escaped row-action names',str_contains($html,'aria-label="Download archive for backup aaaaaaaa111111111111111111111111"')&&str_contains($html,'aria-label="Download archive for backup aaaaaaaa222222222222222222222222"')&&str_contains($html,'aria-label="Preview restore for backup aaaaaaaa111111111111111111111111"')&&str_contains($html,'aria-label="Run restore drill for backup aaaaaaaa222222222222222222222222"'));
    backup_list_ok('Owner history performs exactly two bounded reads',count($ownerQueries)===2&&$ownerQueries[0]['params']===[]&&$ownerQueries[1]['params']===array_column($saved,'id'));
    backup_list_ok('Backup selection is deterministic for equal timestamps',str_contains($ownerQueries[0]['sql'],'ORDER BY created_at DESC,id DESC LIMIT 100'));
    backup_list_ok('Drill selection is limited to displayed backup IDs',str_contains($ownerQueries[1]['sql'],'WHERE d.backup_id IN (?,?)')&&$ownerQueries[1]['params']===array_column($saved,'id'));
    backup_list_ok('Latest drill selection resolves timestamp ties deterministically',str_contains($ownerQueries[1]['sql'],'newer.finished_at>d.finished_at')&&str_contains($ownerQueries[1]['sql'],'newer.finished_at=d.finished_at AND newer.id>d.id')&&str_contains($ownerQueries[1]['sql'],'newer.id IS NULL'));

    [$staffHtml,$staffActions,$staffQueries]=backup_list_render($saved,$savedDrills,[],['role'=>'staff']);
    backup_list_ok('Non-owner rendering refuses history before private reads or controls',str_contains($staffHtml,'Backup history unavailable')&&!str_contains($staffHtml,'data-backup-history-row')&&!str_contains($staffHtml,'Download archive')&&!$staffActions&&!$staffQueries);

    $source=(string)file_get_contents(dirname(__DIR__).'/site/includes/layout/backups.php');
    foreach(['backups_setup','backups_create','backups_restore','backups_drill','backups_prune'] as $action)backup_list_ok('Existing '.$action.' action remains exact',substr_count($source,"admin_action('".$action."')")===1);
    backup_list_ok('Saved-history queries retain exact newest-100 and displayed-ID bounds',str_contains($source,"ORDER BY created_at DESC,id DESC LIMIT 100")&&str_contains($source,'array_fill(0,count($backupIds),\'?\')'));
    backup_list_ok('Saved-history query excludes archive paths secrets and unused authority fields',str_contains($source,"SELECT id,created_at,retain_until,items,bytes,manifest,status,restored_at FROM '.table('backups')")&&!str_contains($source,"SELECT * FROM '.table('backups')"));
    backup_list_ok('Retention comparison captures one UTC date without reparsing each row',substr_count($source,"gmdate('Y-m-d')")===1&&str_contains($source,'strcmp((string)$row[\'retain_until\'],$today)<0'));
    backup_list_ok('Presentation adds no archive restore prune download file network or message execution',!preg_match('/\b(?:backups_create|backups_restore|backups_prune|backups_download|unlink|rename|copy|curl_exec|mail|send_message)\s*\(/',$source));
}catch(Throwable $e){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected exception: '.$e->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." backup-history list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." backup-history list checks; saved-data, authority and no-execution boundaries verified.\n";
