<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/clients/master_portal.php';
require_once CWP_CODE_ROOT.'/includes/layout/admin_components.php';
/** Shared administration information architecture. Keep labels tied to real routes. */
function admin_navigation_groups(): array {
    return [
        'overview'=>['label'=>'Overview','icon'=>'dashboard','items'=>['dashboard'=>['dashboard','Overview'],'notifications'=>['mail','Notifications']]],
        'clients'=>['label'=>'Clients & Projects','icon'=>'user','items'=>['studio-clients'=>['user','Client workspace'],'support'=>['shield','Client support'],'tickets'=>['shield','Support tickets'],'deliveries'=>['layers','Website deliveries'],'proposals'=>['quote','Client proposals'],'activity'=>['mail','Workspace activity'],'studio-pipeline'=>['mail','Sales pipeline'],'leads'=>['mail','Inquiries'],'consultations'=>['mail','Consultations']]],
        'website'=>['label'=>'Website Content','icon'=>'layers','items'=>['projects'=>['layers','Portfolio'],'services'=>['code','Website services'],'testimonials'=>['quote','Testimonials'],'studio-content'=>['layers','Sales content'],'studio-portfolio'=>['monitor','Portfolio previews'],'studio-history'=>['layers','Content history']]],
        'hosting'=>['label'=>'Hosting & Domains','icon'=>'monitor','items'=>['hosting-offers'=>['bag','Hosting offers'],'hosting-purchases'=>['bag','Hosting purchases'],'provider-settings'=>['gear','20i workspace'],'provider-operations'=>['shield','20i operations'],'registration-drafts'=>['layers','Registration drafts']]],
        'catalog'=>['label'=>'Catalog & Licensing','icon'=>'bag','items'=>['catalog'=>['bag','Service catalog'],'studio-licenses'=>['shield','Licenses & software']]],
        'billing'=>['label'=>'Billing','icon'=>'bag','items'=>['service-plans'=>['bag','Service agreements'],'recurring-billing'=>['bag','Recurring billing'],'payments'=>['bag','Payment requests'],'invoice-payments'=>['bag','Invoice payments'],'studio-prices'=>['bag','Estimator prices']]],
        'email'=>['label'=>'Email','icon'=>'mail','items'=>['mailboxes'=>['mail','My email accounts'],'mail-notices'=>['mail','Email notices'],'mail-templates'=>['mail','Email templates'],'mail-accounts'=>['gear','Email accounts'],'email'=>['mail','Email delivery']]],
        'settings'=>['label'=>'Settings','icon'=>'gear','items'=>['settings'=>['gear','Website settings'],'staff'=>['user','Administrators'],'security'=>['user','Your account'],'backups'=>['shield','Backups & restore'],'health'=>['shield','System health'],'studio-upgrade'=>['shield','Version & database'],'payment-settings'=>['gear','Authorize.net settings']]],
        'payment-testing'=>['label'=>'Payment Testing','icon'=>'shield','items'=>['payment-trials'=>['shield','Sandbox trials'],'payment-notifications'=>['mail','Sandbox notifications']]],
    ];
}
function admin_navigation_selected(string $view): string {
    $aliases=[
        'project'=>'projects','service'=>'services','testimonial'=>'testimonials','lead'=>'leads','website-review'=>'leads',
        'consultation'=>'consultations','consultation-settings'=>'consultations','studio-job'=>'studio-clients',
        'ticket'=>'tickets','ticket-new'=>'tickets','proposal'=>'proposals','catalog-invoice'=>'catalog',
        'service-plan'=>'service-plans','service-agreements'=>'service-plans','service-agreement'=>'service-plans',
        'mail-account'=>'mail-accounts','mail-template'=>'mail-templates','mail-inbox'=>'mailboxes','mail-message'=>'mailboxes',
        'mail-drafts'=>'mailboxes','mail-draft'=>'mailboxes','mail-submissions'=>'mailboxes','mail-submission'=>'mailboxes','mail-send'=>'mailboxes',
        'domain-renewal-agreements'=>'provider-settings','domain-renewal-dispatch'=>'provider-settings',
    ];
    return $aliases[$view]??$view;
}
function admin_navigation_context(string $view): array {
    $selected=admin_navigation_selected($view);
    foreach(admin_navigation_groups() as $group=>$definition){
        if(isset($definition['items'][$selected]))return ['group'=>$group,'group_label'=>$definition['label'],'view'=>$selected,'label'=>$definition['items'][$selected][1]];
    }
    return ['group'=>'overview','group_label'=>'Overview','view'=>$selected,'label'=>'Studio'];
}
/** Navigation only: every destination retains its existing current-access check. */
function admin_navigation(string $view,array $user,int $new): void {
    $groups=admin_navigation_groups();$selected=admin_navigation_selected($view);
    ?><div class="admin-nav-search" role="search" hidden><label for="admin-navigation-search">Search administration pages</label><input id="admin-navigation-search" type="search" inputmode="search" autocomplete="off" placeholder="Search administration" data-admin-nav-search><span aria-hidden="true">⌕</span><p role="status" aria-live="polite" data-admin-nav-search-status></p></div><nav aria-label="Administration" data-admin-navigation data-nav-account="<?=(int)$user['id']?>"><?php
    foreach($groups as $group=>$definition){
        $items=[];
        foreach($definition['items'] as $key=>[$ic,$label]){
            if($key==='mailboxes'&&!mail_accounts_access($user))continue;
            if($key==='mail-notices'&&!mail_notices_access($user))continue;
            if(($permission=staff_view_permission($key))!==null&&!staff_can($permission,$user))continue;
            $items[$key]=[$ic,$label];
        }
        if(!$items)continue;
        $active=isset($items[$selected]);
        if($group!=='overview'){
            ?><details class="admin-nav-group" data-nav-group="<?=esc($group)?>" data-nav-label="<?=esc(strtolower($definition['label']))?>" <?=$active?'open data-active="true"':''?>>
            <summary><?=icon($definition['icon'])?><span><?=esc($definition['label'])?></span><?php if(isset($items['leads'])&&$new):?><b class="nav-count" aria-label="<?=$new?> new inquiries"><?=$new?></b><?php endif;?><span class="nav-chevron" aria-hidden="true">⌄</span></summary>
            <div class="admin-nav-links"><?php
        }
        foreach($items as $key=>[$ic,$label]){
            $current=$selected===$key;
            ?><a href="<?=esc(admin_url($key))?>" class="<?=$current?'active':''?>" data-nav-item data-nav-label="<?=esc(strtolower($label))?>" <?=$current?'aria-current="page"':''?>><?=icon($ic)?><span><?=esc($label)?></span><?php if($key==='leads'&&$new):?><b class="nav-count"><?=$new?></b><?php endif;?></a><?php
        }
        if($group!=='overview'){?></div></details><?php }
    }
    ?></nav><p class="admin-nav-empty" data-admin-nav-empty hidden>No administration pages match that search.</p><?php
}
function admin_breadcrumbs(string $title,string $view): void {
    $context=admin_navigation_context($view);?><nav class="admin-breadcrumbs" aria-label="Breadcrumb"><a href="<?=esc(admin_url())?>">Studio</a><span aria-hidden="true">/</span><?php if($context['group']!=='overview'):?><span><?=esc($context['group_label'])?></span><span aria-hidden="true">/</span><?php endif;?><strong aria-current="page"><?=esc($title)?></strong></nav><?php
}
function admin_view_description(string $view): string {
    return [
        'dashboard'=>'Review portfolio content, services, testimonials, inquiries, and launch-readiness checks from one workspace.',
        'notifications'=>'Review customer and system activity that may need attention.',
        'catalog'=>'Manage the services and software offered through CajunWebPro.',
        'studio-licenses'=>'Manage software products, releases, subscriptions, and customer licenses.',
        'studio-clients'=>'Manage customer workspaces, projects, billing access, and support context.',
        'hosting-offers'=>'Review and publish configured hosting offers without changing provider services.',
        'hosting-purchases'=>'Review hosting orders, payment state, and fulfillment readiness.',
        'provider-settings'=>'Configure and verify the 20i workspace through its existing authorization boundaries.',
        'service-plans'=>'Manage service agreements and their customer-authorized recurring terms.',
        'recurring-billing'=>'Review recurring billing agreements, renewal state, and actions requiring attention.',
        'mailboxes'=>'Work with the email accounts currently assigned to you.',
        'staff'=>'Manage administrator accounts and their least-privilege access.',
        'studio-upgrade'=>'Review application version, database readiness, and available migrations.',
        'health'=>'Review installation, database, storage, and maintenance readiness.',
    ][admin_navigation_selected($view)]??'';
}
function admin_help(string $label,string $text): void { ?><details class="admin-help"><summary aria-label="Help: <?=esc($label)?>"><span aria-hidden="true">?</span><span class="sr-only"><?=esc($label)?></span></summary><div role="note"><strong><?=esc($label)?></strong><p><?=esc($text)?></p></div></details><?php }
function admin_head(string $title,string $view,array $user): void { header('X-Robots-Tag: noindex, nofollow');$new=staff_can('website.manage',$user)?(int)(one('SELECT COUNT(*) AS n FROM '.table('leads').' WHERE status=\'new\'')['n']??0):0;?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=esc($title)?> · CajunWebPro Studio</title><link rel="icon" type="image/png" sizes="32x32" href="<?=esc(asset('favicon.png'))?>"><link rel="stylesheet" href="<?=esc(asset('site.css'))?>"><link rel="stylesheet" href="<?=esc(asset('admin.css'))?>"><link rel="stylesheet" href="<?=esc(asset('admin-components.css'))?>"><script src="<?=esc(asset('site.js'))?>" defer></script><script src="<?=esc(asset('admin.js'))?>" defer></script><script src="<?=esc(asset('admin-components.js'))?>" defer></script><script src="<?=esc(asset('activity.js'))?>" defer></script><link rel="stylesheet" href="<?=esc(asset('mail-notices.css'))?>"><script defer src="<?=esc(asset('mail-notices.js'))?>"></script><link rel="stylesheet" href="<?=esc(asset('growth.css'))?>"><?php if($view==='tickets'):?><link rel="stylesheet" href="<?=esc(asset('tickets.css'))?>"><?php endif;?></head><body class="admin-body"><a class="skip-link" href="#admin-main">Skip to dashboard content</a><aside class="admin-sidebar" id="admin-sidebar"><a class="brand" href="<?=esc(admin_url())?>"><img src="<?=esc(asset('logo.png'))?>" alt="CajunWebPro Studio" width="1077" height="300"></a><button class="sidebar-close" type="button" aria-label="Close administration navigation" data-admin-nav-close>×</button><div class="sidebar-kicker">YOUR WEBSITE WORKSPACE</div><?php admin_navigation($view,$user,$new);?><div class="sidebar-bottom"><a href="<?=esc(master_portal_url())?>">Client portal</a><span class="chip">STUDIO RELEASE <?=CWP_VERSION?></span><a href="<?=esc(page_url())?>" target="_blank" rel="noopener">Open your website ↗</a><form method="post" action="<?=esc(admin_url())?>"><?=csrf_field()?><input type="hidden" name="action" value="logout"><button class="signout" type="submit">Sign out</button></form></div></aside><div class="admin-workspace"><header class="admin-topbar"><div><button class="sidebar-toggle" type="button" aria-label="Toggle administration navigation" aria-controls="admin-sidebar" aria-expanded="false">☰</button><?php admin_breadcrumbs($title,$view);?></div><div class="admin-profile"><span hidden data-mail-notice-bell data-mail-notice-endpoint="<?=esc(site_url('api/mail-notices.php'))?>"></span><span hidden data-activity-bell data-activity-endpoint="<?=esc(site_url('api/activity.php').'?audience=admin')?>"></span><i><?=esc(strtoupper(substr($user['name'],0,1)))?></i><span><?=esc($user['name'])?></span></div></header><main id="admin-main" class="admin-main"><div class="admin-title"><div><span class="eyebrow">CAJUNWEBPRO / STUDIO</span><?php $description=admin_view_description($view);?><div class="admin-heading-row"><h1><?=esc($title)?></h1><?php if($description):?><?php admin_help($title.' help',$description);?><?php endif;?></div><?php if($description):?><p><?=esc($description)?></p><?php endif;?></div><a class="btn outline small" href="<?=esc(page_url())?>" target="_blank" rel="noopener">View Website ↗</a></div><?php show_flash();if(is_file(CWP_ROOT.'/install.php')):?><div class="notice warning">The installer is blocked but still exists on the server. Open <a href="<?=esc(admin_url('health'))?>">System health</a> to retry physical removal.</div><?php endif; }
function admin_foot(): void { ?></main><footer class="admin-footer"><span>CAJUNWEBPRO STUDIO · <?=CWP_VERSION?></span><span>YOUR WEBSITE. YOUR CONTROL.</span></footer></div></body></html><?php }
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''): void { if($type==='password' && in_array($name,['current_password','owner_password'],true)) return; ?><label><?=esc($label)?><input name="<?=esc($name)?>" type="<?=esc($type)?>" value="<?=esc($value)?>" <?=$extra?>></label><?php }
function admin_textarea(string $name,string $label,mixed $value='',int $rows=5,int $max=6000): void { ?><label><?=esc($label)?><textarea name="<?=esc($name)?>" rows="<?=$rows?>" maxlength="<?=$max?>"><?=esc($value)?></textarea></label><?php }
function admin_check(string $name,string $label,mixed $checked,string $value='1'): void { ?><label class="check"><input type="checkbox" name="<?=esc($name)?>" value="<?=esc($value)?>" <?=$checked?'checked':''?>><?=esc($label)?></label><?php }
function admin_select(string $name,string $label,array $options,mixed $selected): void { ?><label><?=esc($label)?><select name="<?=esc($name)?>"><?php foreach($options as $value=>$text):?><option value="<?=esc($value)?>" <?=(string)$selected===(string)$value?'selected':''?>><?=esc($text)?></option><?php endforeach;?></select></label><?php }
function admin_action(string $action): void {echo csrf_field().'<input type="hidden" name="action" value="'.esc($action).'">';}
function badge(string $label): string { return '<span class="status-badge '.esc(preg_replace('/[^a-z_]/','',$label)).'">'.esc(str_replace('_',' ',$label)).'</span>'; }
function empty_admin(string $title,string $text,string $link='',string $button='Add your first item'): void { ?><div class="admin-empty"><?=icon('layers')?><h2><?=esc($title)?></h2><p><?=esc($text)?></p><?php if($link):?><a class="btn gold" href="<?=esc($link)?>"><?=esc($button)?> →</a><?php endif;?></div><?php }
function login_head(string $title): void {header('X-Robots-Tag: noindex, nofollow');?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=esc($title)?> · CajunWebPro</title><link rel="icon" type="image/png" sizes="32x32" href="<?=esc(asset('favicon.png'))?>"><link rel="stylesheet" href="<?=esc(asset('site.css'))?>"><link rel="stylesheet" href="<?=esc(asset('admin.css'))?>"></head><body class="login-body"><main class="login-shell"><div class="login-art"><a class="brand" href="<?=esc(page_url())?>"><img src="<?=esc(asset('logo.png'))?>" alt="CajunWebPro"></a><div><span class="eyebrow">YOUR WEBSITE. YOUR CONTROL.</span><h1>Behind every<br>great <span class="gold-text">experience.</span></h1><p>Your content. Your projects. Your next chapter.</p></div><img class="login-emblem" src="<?=esc(asset('emblem.png'))?>" alt="" width="250" height="300"><small>CAJUNWEBPRO STUDIO · <?=CWP_VERSION?></small></div><section class="login-form"><span class="eyebrow">WELCOME TO THE STUDIO</span><h2><?=esc($title)?></h2><?php show_flash(); }
function login_foot(): void { ?><a class="back-link" href="<?=esc(page_url())?>">← Back to your website</a><div class="login-assurance"><?=icon('shield')?><span>Private access. Built around your business.</span></div></section></main></body></html><?php }
