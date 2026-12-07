<?php
/** Fast behavior fixture for generic software readiness on the installed dashboard. */
declare(strict_types=1);

define('CWP_BOOT',true);
define('CWP_ROOT',__DIR__.'/dashboard-no-installer');
$GLOBALS['dashboard_graph']=['groups'=>[],'policies'=>[],'group_loads'=>[],'policy_loads'=>0,'candidate_queries'=>0,'studio_ready'=>false,'invite_cutoffs'=>[]];

function staff_can(string $permission,array $user):bool{return true;}
function studio_ready():bool{return $GLOBALS['dashboard_graph']['studio_ready'];}
function software_commerce_ready():bool{return true;}
function software_product_model_ready():bool{return true;}
function software_product_model_group_record(int $id):array{
    $GLOBALS['dashboard_graph']['group_loads'][]=$id;
    $group=$GLOBALS['dashboard_graph']['groups'][$id]??null;
    if(!is_array($group))throw new RuntimeException('Synthetic group is unavailable.');
    return $group;
}
function software_product_policy(int $id):array{
    $GLOBALS['dashboard_graph']['policy_loads']++;
    $policy=$GLOBALS['dashboard_graph']['policies'][$id]??null;
    if(!is_array($policy))throw new RuntimeException('Synthetic policy is unavailable.');
    return $policy;
}
function table(string $name):string{return 'ci_'.$name;}
function config():array{return ['db'=>['prefix'=>'ci_']];}
function setting(string $name,string $default=''):string{return match($name){
    'contact_email'=>'owner@example.invalid','phone'=>'555-0100','site_published'=>'1','email_mode'=>'disabled',default=>$default,
};}
function one(string $sql,array $params=[]):?array{
    if(str_contains($sql,'information_schema.tables'))return null;
    if(str_contains($sql,"ci_leads WHERE status='new'"))return ['n'=>0];
    if(str_contains($sql,'ci_projects')&&str_contains($sql,"status='published' AND is_demo=0"))return ['n'=>1];
    if(str_contains($sql,'ci_projects'))return ['n'=>1];
    if(str_contains($sql,'ci_services')||str_contains($sql,'ci_testimonials'))return ['n'=>0];
    if(str_contains($sql,"action='email.test'"))return null;
    if(str_contains($sql,'ci_studio_clients')&&str_contains($sql,'invite_expires')){
        $GLOBALS['dashboard_graph']['invite_cutoffs'][]=$params[0]??null;return ['n'=>0];
    }
    if(str_contains($sql,'ci_studio_clients')||str_contains($sql,'ci_studio_jobs')
        ||str_contains($sql,'ci_studio_invoices')||str_contains($sql,'ci_studio_versions'))return ['n'=>0];
    throw new RuntimeException('Unexpected dashboard query: '.$sql);
}
function all(string $sql,array $params=[]):array{
    if(str_contains($sql,'ci_software_product_groups')){
        $GLOBALS['dashboard_graph']['candidate_queries']++;
        $ids=array_map('intval',array_keys($GLOBALS['dashboard_graph']['groups']));
        rsort($ids,SORT_NUMERIC);$ids=array_slice($ids,0,26);
        return array_map(static fn(int $id):array=>['id'=>$id],$ids);
    }
    if(str_contains($sql,'ci_leads')||str_contains($sql,'ci_projects'))return [];
    throw new RuntimeException('Unexpected dashboard list: '.$sql);
}
function payments_ready():bool{return false;}
function payments_gateway(string $environment):array{return [];}
function backups_ready():bool{return false;}
function provider_settings_ready():bool{return false;}
function esc(string|int $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function asset(string $path):string{return '/assets/'.$path;}
function admin_url(string $view='dashboard',array $params=[]):string{return '/admin/?'.http_build_query(['view'=>$view]+$params);}
function page_url(string $view):string{return '/'.$view;}
function icon(string $name,string $class=''):string{return '<i></i>';}
function badge(string $label):string{return '<span>'.esc($label).'</span>';}
function format_date(string $value):string{return $value;}
function image_url(array $project):string{return '/project.jpg';}
function https_request():bool{return true;}

function dashboard_graph_render():string{
    $user=['name'=>'Synthetic Owner'];
    ob_start();require __DIR__.'/../site/admin/views/dashboard.php';return (string)ob_get_clean();
}
function dashboard_graph_complete(string $html):bool{
    $label='Software licensing catalog created';$position=strpos($html,$label);
    if($position===false)return false;
    $start=strrpos(substr($html,0,$position),'<a class="readiness-row"');
    $end=strpos($html,'</a>',$position);
    return $start!==false&&$end!==false&&str_contains(substr($html,$start,$end+4-$start),'<i class="done"');
}
function dashboard_graph_ok(string $name,bool $passed):void{
    if(!$passed)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;
}

dashboard_graph_ok('No normalized product graph remains incomplete',!dashboard_graph_complete(dashboard_graph_render()));
$GLOBALS['dashboard_graph']['studio_ready']=true;
dashboard_graph_render();
dashboard_graph_ok('Pending and expired invitations use one captured cutoff',count($GLOBALS['dashboard_graph']['invite_cutoffs'])===2
    &&is_int($GLOBALS['dashboard_graph']['invite_cutoffs'][0])
    &&$GLOBALS['dashboard_graph']['invite_cutoffs'][0]===$GLOBALS['dashboard_graph']['invite_cutoffs'][1]);
$GLOBALS['dashboard_graph']['studio_ready']=false;$GLOBALS['dashboard_graph']['invite_cutoffs']=[];
$GLOBALS['dashboard_graph']['groups'][40]=[
    'id'=>40,'status'=>'draft',
    'editions'=>[[
        'id'=>41,'status'=>'active','rules'=>['max_installations'=>2,'update_months'=>12],
        'offers'=>[
            ['product_id'=>51,'billing_term'=>'once','enabled'=>true],
            ['product_id'=>52,'billing_term'=>'month','enabled'=>true],
        ],
    ]],
    'packages'=>[['asset_id'=>61,'package_kind'=>'full']],
    'releases'=>[['id'=>71,'full_asset_id'=>61,'status'=>'draft']],
];
foreach([51,52,53] as $id)$GLOBALS['dashboard_graph']['policies'][$id]=[
    'product_id'=>$id,'revision'=>1,'max_installations'=>2,'update_months'=>12,
];
dashboard_graph_ok('One-time and monthly without annual remain incomplete',!dashboard_graph_complete(dashboard_graph_render()));
$GLOBALS['dashboard_graph']['groups'][40]['editions'][0]['offers'][]=['product_id'=>53,'billing_term'=>'year','enabled'=>true];
dashboard_graph_ok('One complete three-term edition and shared release establish readiness',dashboard_graph_complete(dashboard_graph_render()));
for($id=41;$id<=70;$id++)$GLOBALS['dashboard_graph']['groups'][$id]=[
    'id'=>$id,'status'=>'draft','editions'=>[],'packages'=>[],'releases'=>[],
];
$GLOBALS['dashboard_graph']['group_loads']=[];$GLOBALS['dashboard_graph']['policy_loads']=0;$GLOBALS['dashboard_graph']['candidate_queries']=0;
$capped=dashboard_graph_render();
dashboard_graph_ok('More than twenty-five newer incomplete groups stop before older graph and policy loads',!dashboard_graph_complete($capped)
    &&str_contains($capped,'bounded dashboard review reached its 25-group')
    &&$GLOBALS['dashboard_graph']['candidate_queries']===1
    &&count($GLOBALS['dashboard_graph']['group_loads'])===25
    &&!in_array(40,$GLOBALS['dashboard_graph']['group_loads'],true)
    &&$GLOBALS['dashboard_graph']['policy_loads']===0);
foreach(range(41,70) as $id)unset($GLOBALS['dashboard_graph']['groups'][$id]);

$GLOBALS['dashboard_graph']['groups'][100]=[
    'id'=>100,'status'=>'draft','editions'=>[],
    'packages'=>array_fill(0,1001,['asset_id'=>61,'package_kind'=>'full']),
    'releases'=>[],
];
$GLOBALS['dashboard_graph']['group_loads']=[];$GLOBALS['dashboard_graph']['policy_loads']=0;
$graphCapped=dashboard_graph_render();
dashboard_graph_ok('The global graph-item cap stops before policy or later group loads',!dashboard_graph_complete($graphCapped)
    &&str_contains($graphCapped,'1,000 graph-item')
    &&$GLOBALS['dashboard_graph']['group_loads']===[100]
    &&$GLOBALS['dashboard_graph']['policy_loads']===0);
unset($GLOBALS['dashboard_graph']['groups'][100]);

$disabledEditions=[];
for($edition=1;$edition<=50;$edition++){
    $offers=[];
    foreach(['once','month','year'] as $offset=>$term){
        $productId=1000+$edition*3+$offset;$offers[]=['product_id'=>$productId,'billing_term'=>$term,'enabled'=>false];
        $GLOBALS['dashboard_graph']['policies'][$productId]=['product_id'=>$productId,'revision'=>1,'max_installations'=>2,'update_months'=>12];
    }
    $disabledEditions[]=['id'=>$edition,'status'=>'active','rules'=>['max_installations'=>2,'update_months'=>12],'offers'=>$offers];
}
foreach([99,100] as $id)$GLOBALS['dashboard_graph']['groups'][$id]=[
    'id'=>$id,'status'=>'draft','editions'=>$disabledEditions,
    'packages'=>[['asset_id'=>61,'package_kind'=>'full']],
    'releases'=>[['id'=>71,'full_asset_id'=>61,'status'=>'draft']],
];
$GLOBALS['dashboard_graph']['group_loads']=[];$GLOBALS['dashboard_graph']['policy_loads']=0;
$policyCapped=dashboard_graph_render();
dashboard_graph_ok('The global policy-read cap stops before loading a third graph',!dashboard_graph_complete($policyCapped)
    &&str_contains($policyCapped,'150 policy-read limit')
    &&$GLOBALS['dashboard_graph']['group_loads']===[100,99]
    &&$GLOBALS['dashboard_graph']['policy_loads']===150);
unset($GLOBALS['dashboard_graph']['groups'][99],$GLOBALS['dashboard_graph']['groups'][100]);
$GLOBALS['dashboard_graph']['policies'][53]['max_installations']=1;
dashboard_graph_ok('A policy mismatch removes readiness',!dashboard_graph_complete(dashboard_graph_render()));
$GLOBALS['dashboard_graph']['policies'][53]['max_installations']=2;
foreach($GLOBALS['dashboard_graph']['groups'][40]['editions'][0]['offers'] as &$offer)$offer['enabled']=false;
unset($offer);
dashboard_graph_ok('A catalog with every offer disabled remains incomplete',!dashboard_graph_complete(dashboard_graph_render()));
$GLOBALS['dashboard_graph']['groups'][40]['editions'][0]['offers'][0]['enabled']=true;
$GLOBALS['dashboard_graph']['groups'][40]['editions'][]=['id'=>42,'status'=>'retired','rules'=>[],'offers'=>[]];
dashboard_graph_ok('Retired editions do not block a complete active catalog',dashboard_graph_complete(dashboard_graph_render()));
$GLOBALS['dashboard_graph']['groups'][40]['releases'][0]['status']='retired';
dashboard_graph_ok('A retired release cannot establish readiness',!dashboard_graph_complete(dashboard_graph_render()));

echo json_encode(['passed'=>true,'count'=>11],JSON_PRETTY_PRINT).PHP_EOL;
