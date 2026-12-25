<?php
/** Portable render/source contract for the public website settings administration view. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);
define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];
function awsv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view=''):string{return '/admin/index.php?view='.rawurlencode($view);}
function site_url(string $path=''):string{return 'https://studio.example.invalid/base/'.ltrim($path,'/');}
function config():array{return ['site_url'=>'https://studio.example.invalid/base/'];}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="synthetic-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';}
function admin_textarea(string $name,string $label,mixed $value='',int $rows=5,int $max=6000):void{echo '<label>'.esc($label).'<textarea name="'.esc($name).'" rows="'.$rows.'" maxlength="'.$max.'">'.esc($value).'</textarea></label>';}
function admin_check(string $name,string $label,mixed $checked,string $value='1'):void{echo '<label class="check"><input type="checkbox" name="'.esc($name).'" value="'.esc($value).'" '.($checked?'checked':'').'>'.esc($label).'</label>';}
function admin_help(string $label,string $text):void{echo '<details class="admin-context-help"><summary aria-label="Help: '.esc($label).'"><span aria-hidden="true">?</span><span class="sr-only">'.esc($label).'</span></summary><div class="admin-context-help__popover" role="note"><strong>'.esc($label).'</strong><p>'.esc($text).'</p></div></details>';}

$stored=[
    'hero_line1'=>'Stored first line','hero_line2'=>'Stored gold line','hero_text'=>'Stored hero introduction','eyebrow'=>'Stored eyebrow',
    'contact_email'=>'public@example.invalid','phone'=>'555-0100','location'=>'Stored service area','footer_text'=>'Stored footer',
    'about_title'=>'Stored about title','about_text'=>'Stored story','cta_title'=>'Stored call to action','cta_text'=>'Stored supporting text',
    'instagram_url'=>'https://instagram.example.invalid/studio','facebook_url'=>'','linkedin_url'=>'https://linkedin.example.invalid/studio',
    'meta_description'=>'Stored search description','privacy_text'=>'Stored privacy notice','site_published'=>'1',
];
function setting(string $key,string $default=''):string{global $stored;return is_string($stored[$key]??null)?$stored[$key]:$default;}

try{
    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/settings.php');
    $controller=file_get_contents(CWP_CODE_ROOT.'/admin/controllers/settings.php');
    if($source===false||$controller===false)throw new RuntimeException('Website settings sources unavailable.');
    $error='';$_POST=[];
    ob_start();require CWP_CODE_ROOT.'/admin/views/settings.php';$html=(string)ob_get_clean();

    awsv_ok('View retains its boot guard',str_contains($source,"if (!defined('CWP_BOOT'))"));
    awsv_ok('One form posts to the retained settings route',substr_count($html,'<form ')===1&&str_contains($html,'action="/admin/index.php?view=settings"'));
    awsv_ok('Existing CSRF-bound settings action is retained',substr_count($html,'name="csrf"')===1&&substr_count($html,'name="action" value="settings_save"')===1);
    $fields=['hero_line1','hero_line2','hero_text','eyebrow','contact_email','phone','location','footer_text','about_title','about_text','cta_title','cta_text','instagram_url','facebook_url','linkedin_url','meta_description','privacy_text','site_published'];
    foreach($fields as $field)awsv_ok('Existing website field renders once: '.$field,substr_count($html,'name="'.$field.'"')===1);
    awsv_ok('Controller and view retain the exact saved text field set',array_reduce(array_slice($fields,0,-1),static fn(bool $ok,string $field):bool=>$ok&&str_contains($controller,"'".$field."'=>")&&str_contains($source,"'".$field."'"),true));
    preg_match('/\$keys=\[(.*?)\];\$values=/s',$controller,$controllerLimitBlock);
    preg_match_all("/'([^']+)'=>([0-9]+)/",$controllerLimitBlock[1]??'',$controllerLimitPairs,PREG_SET_ORDER);
    $controllerLimits=[];
    foreach($controllerLimitPairs as $controllerLimitPair)$controllerLimits[$controllerLimitPair[1]]=(int)$controllerLimitPair[2];
    awsv_ok('Failed-save recovery uses the controller exact per-field byte limits',$controllerLimits!==[]&&$websiteSettingLimits===$controllerLimits&&str_contains($source,'strlen($websiteSubmittedValue)<=$websiteSettingLimit'));
    awsv_ok('Required public content has visible and native required semantics',str_contains($html,'Headline — first line *')&&str_contains($html,'Headline — gold line *')&&preg_match('/name="hero_line1"[^>]*required/',$html)===1&&preg_match('/name="hero_line2"[^>]*required/',$html)===1&&preg_match('/name="hero_text"[^>]*required[^>]*aria-required="true"/',$html)===1&&preg_match('/name="meta_description"[^>]*required[^>]*aria-required="true"/',$html)===1&&preg_match('/name="privacy_text"[^>]*required[^>]*aria-required="true"/',$html)===1);
    awsv_ok('Stored values and publication choice render without mutation',str_contains($html,'Stored first line')&&str_contains($html,'Stored privacy notice')&&preg_match('/name="site_published"[^>]*checked/',$html)===1);
    awsv_ok('Public business contact fields explicitly request no profile autofill',preg_match('/name="contact_email"[^>]*autocomplete="off"/',$html)===1&&preg_match('/name="phone"[^>]*autocomplete="off"/',$html)===1&&!str_contains($html,'autocomplete="email"')&&!str_contains($html,'autocomplete="tel"'));
    awsv_ok('Every content group has a stable accessible heading',substr_count($html,'<section class="admin-card" aria-labelledby=')===6&&str_contains($html,'id="homepage-content-heading"')&&str_contains($html,'id="privacy-notice-heading"'));
    awsv_ok('Context help uses the shared keyboard and screen-reader component',substr_count($html,'<details class="admin-context-help">')===7&&substr_count($html,'class="admin-context-help__popover" role="note"')===7&&substr_count($html,'<span class="sr-only">')===7);
    awsv_ok('Publication guidance does not claim privacy or legal certification',str_contains($html,'does not make a staging site private')&&str_contains($html,'cannot certify legal compliance'));
    awsv_ok('Canonical address and sitemap links remain escaped and isolated',str_contains($html,'https://studio.example.invalid/base/')&&str_contains($html,'api/sitemap.php')&&substr_count($html,'target="_blank" rel="noopener"')===2);
    awsv_ok('Save control is an explicit submit with immediate-publication notice',str_contains($html,'<button class="btn gold" type="submit">Save Website Settings')&&str_contains($html,'Saving publishes these content changes to the website immediately'));
    awsv_ok('View remains presentation-only with no storage or network mutations',!preg_match('/\b(?:query|save_setting|log_event|redirect|curl_exec|mail|stream_socket_client)\s*\(/',$source));

    $_POST=[
        'action'=>'settings_save','hero_line1'=>'Recovered <Headline>','hero_line2'=>'Recovered gold','hero_text'=>'Recovered hero',
        'contact_email'=>'changed@example.invalid" autofocus="autofocus','meta_description'=>'Recovered search','privacy_text'=>'Recovered privacy',
        'unrelated_secret'=>'must-never-render',
    ];
    $error='Validation failed';
    ob_start();require CWP_CODE_ROOT.'/admin/views/settings.php';$recovery=(string)ob_get_clean();
    awsv_ok('Failed save recovers and escapes safe submitted website content',str_contains($recovery,'Recovered &lt;Headline&gt;')&&str_contains($recovery,'changed@example.invalid&quot; autofocus=&quot;autofocus')&&str_contains($recovery,'>Recovered privacy</textarea>'));
    awsv_ok('Failed save retains stored values for absent safe fields',str_contains($recovery,'Stored about title')&&str_contains($recovery,'Stored call to action'));
    awsv_ok('Failed save preserves the submitted publication choice',preg_match('/name="site_published"[^>]*checked/',$recovery)!==1);
    awsv_ok('Unrelated submitted data is never rendered',!str_contains($recovery,'must-never-render'));

    $_POST=['action'=>'settings_save'];
    foreach($controllerLimits as $field=>$limit)$_POST[$field]='OVERSIZED-'.$field.'-'.str_repeat('x',$limit+1);
    $error='Please check the submitted field lengths';
    ob_start();require CWP_CODE_ROOT.'/admin/views/settings.php';$oversizedRecovery=(string)ob_get_clean();
    awsv_ok('Rejected oversized submitted bytes are never reflected by failed-save recovery',array_reduce(array_keys($controllerLimits),static fn(bool $ok,string $field):bool=>$ok&&!str_contains($oversizedRecovery,'OVERSIZED-'.$field.'-'),true));
    awsv_ok('Rejected oversized fields fall back to retained values without truncating attacker bytes',str_contains($oversizedRecovery,'Stored first line')&&str_contains($oversizedRecovery,'Stored story')&&str_contains($oversizedRecovery,'Stored privacy notice'));
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}

$passed=!array_filter($checks,static fn(array $check):bool=>!$check['passed']);
echo json_encode(['passed'=>$passed,'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($passed?0:1);
