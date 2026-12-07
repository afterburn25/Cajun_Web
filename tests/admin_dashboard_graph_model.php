<?php
/** Fast behavior fixture for generic software readiness on the installed dashboard. */
declare(strict_types=1);

define('CWP_BOOT',true);
define('CWP_ROOT',__DIR__.'/dashboard-no-installer');
$GLOBALS['dashboard_graph']=['groups'=>[],'policies'=>[]];

function staff_can(string $permission,array $user):bool{return true;}
function studio_ready():bool{return false;}
function software_commerce_ready():bool{return true;}
function software_product_model_ready():bool{return true;}
function software_product_model_group_record(int $id):array{
    $group=$GLOBALS['dashboard_graph']['groups'][$id]??null;
    if(!is_array($group))throw new RuntimeException('Synthetic group is unavailable.');
    return $group;
}
function software_product_policy(int $id):array{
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
    throw new RuntimeException('Unexpected dashboard query: '.$sql);
}
function all(string $sql,array $params=[]):array{
    if(str_contains($sql,'ci_software_product_groups')){
        $before=(int)($params[0]??PHP_INT_MAX);
        $ids=array_values(array_filter(array_map('intval',array_keys($GLOBALS['dashboard_graph']['groups'])),static fn(int $id):bool=>$id<$before));
        rsort($ids,SORT_NUMERIC);$ids=array_slice($ids,0,25);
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
dashboard_graph_ok('A valid product older than more than twenty-five incomplete groups still establishes readiness',dashboard_graph_complete(dashboard_graph_render()));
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

echo json_encode(['passed'=>true,'count'=>8],JSON_PRETTY_PRINT).PHP_EOL;
