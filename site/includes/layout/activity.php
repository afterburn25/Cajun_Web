<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/includes/layout/ticket_activity.php';
function activity_post(string $audience): never {
    check_csrf();$action=posted('action',40);
    if($action==='activity_setup'&&$audience==='admin')activity_migrate(posted('password',1000));
    elseif($action==='activity_mark'){
        $keys=json_decode(posted('keys',3000),true);$state=posted('state',10);
        if(!is_array($keys)||!in_array($state,['read','unread'],true))throw new InvalidArgumentException('Invalid activity request.');
        activity_mark($audience,$keys,$state==='read');
    }else throw new InvalidArgumentException('Unknown activity action.');
    flash($action==='activity_setup'?'Workspace activity is enabled. Existing updates start unread.':'Your activity read status was saved.');redirect(activity_url($audience));
}
function activity_form(string $audience,array $keys,string $state,string $label,string $accessibleName=''): void {
    echo '<form method="post" action="'.esc(activity_url($audience)).'">'.csrf_field().'<input type="hidden" name="action" value="activity_mark"><input type="hidden" name="keys" value="'.esc(json_encode($keys,JSON_THROW_ON_ERROR)).'"><input type="hidden" name="state" value="'.esc($state).'"><button class="btn outline small"'.($accessibleName!==''?' aria-label="'.esc($accessibleName).'"':'').'>'.esc($label).'</button></form>';
}
function activity_admin_history(array $feed,int $count,bool $unread): void {
    $rows=is_array($feed['rows']??null)?$feed['rows']:[];
    $next=is_string($feed['next']??null)?$feed['next']:'';
    $labels=['progress'=>'Project updated','message'=>'Client message','file'=>'Private file added','review'=>'Review published','invoice'=>'Invoice issued','payment'=>'Payment history updated','release'=>'Website release published','decision'=>'Client review decision'];
    echo '<section class="admin-card" aria-labelledby="project-updates-title"><div class="card-header"><div><h2 id="project-updates-title">Project updates</h2><p class="hint">Dated project changes, messages, reviews, files and client decisions. Opening an update keeps its personal read status until explicitly changed. All times are UTC.</p></div><span class="chip" aria-label="'.esc(($count>=100?'99 or more':(string)$count).' unread project updates').'">'.esc($count>=100?'99+':(string)$count).' UNREAD</span></div>';
    echo '<div class="admin-toolbar"><nav aria-label="Project activity filter"><a class="btn outline small" href="'.esc(activity_url('admin')).'"'.(!$unread?' aria-current="page"':'').'>All updates</a><a class="btn outline small" href="'.esc(activity_url('admin',['filter'=>'unread'])).'"'.($unread?' aria-current="page"':'').'>Unread only</a></nav>';
    if($rows)activity_form('admin',array_column($rows,'event_key'),'read','Mark visible project updates read');
    echo '</div>';
    if($rows){
        echo '<div class="table-wrap" role="region" aria-labelledby="project-updates-caption" tabindex="0"><table><caption id="project-updates-caption">Saved project updates in this authorized view</caption><thead><tr><th scope="col">Status</th><th scope="col">Project update</th><th scope="col">Recorded (UTC)</th><th scope="col">Read control</th></tr></thead><tbody>';
        foreach($rows as $row){$read=$row['read_at']!==null;$occurred=(string)$row['occurred_at'];$eventKey=(string)$row['event_key'];$kindLabel=$labels[$row['kind']];$eventName=$kindLabel.' for '.$row['project_title'].' recorded '.$occurred.' UTC ('.$eventKey.')';
            echo '<tr data-event-key="'.esc($eventKey).'"><td data-label="Status"><span class="workspace-status">'.($read?'Read':'Unread').'</span></td><td data-label="Project update"><span class="eyebrow">'.esc($kindLabel).'</span><a class="row-link" href="'.esc(activity_url('admin',['open'=>$eventKey])).'" aria-label="'.esc('Open '.$eventName).'">'.esc($row['project_title']).'</a>';
            if($row['item_title']!=='')echo '<small>'.esc($row['item_title']).'</small>';
            echo '</td><td data-label="Recorded (UTC)"><time datetime="'.esc(str_replace(' ','T',$occurred).'Z').'">'.esc($occurred).' UTC</time></td><td data-label="Read control">';activity_form('admin',[$eventKey],$read?'unread':'read',$read?'Mark unread':'Mark read',($read?'Mark unread: ':'Mark read: ').$eventName);echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }else admin_component_empty_state($unread?'No unread project updates in this view':'No project updates in this view',$unread?'This page contains no unread project updates. Newer or older authorized pages may contain other activity.':'This page contains no authorized project updates. Newer or older pages may contain other activity.');
    if($next!=='')echo '<div class="pagination"><span>Showing the newest authorized project updates in this view.</span><a href="'.esc(activity_url('admin',['filter'=>$unread?'unread':'all','before'=>$next])).'">Older updates →</a></div>';
    echo '</section>';
}
function activity_render(string $audience,string $error=''): never {
    header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');
    $ticketFeed=null;$ticketAccess=false;$projectAccess=false;
    try{support_tickets_locked(fn()=>support_tickets_notification_actor($audience));$ticketAccess=true;}catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException){report_error($e);fail_page('Workspace activity is temporarily unavailable.',503);}}
    try{activity_actor($audience);$projectAccess=true;}catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException){report_error($e);fail_page('Workspace activity is temporarily unavailable.',503);}}
    if($ticketAccess){
        try{$ticketFeed=support_tickets_notification_page($audience,is_string($_GET['tickets_before']??null)?$_GET['tickets_before']:'');}
        catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)report_error($e);fail_page('Ticket activity is unavailable. Return to the activity center and refresh.',403);}
        if(!$projectAccess){if(isset($_GET['open']))fail_page('Project activity is unavailable for this account.',403);support_tickets_activity_only($audience,$ticketFeed,$error);}
    }
    try{
        if(!activity_ready()&&$audience==='admin'){
            $user=staff_require('clients.manage');admin_head('Workspace activity','activity',$user);
            if($error)echo '<div class="notice error" role="alert">'.esc($error).'</div>';
            echo '<section class="admin-card"><h2>Enable workspace activity</h2><p>Project updates and a personal unread list for clients and staff. Retained updates initially appear unread. This does not send email.</p>';
            if(staff_can('staff.manage',$user)){echo '<p>Back up your database first. This adds read status without changing projects, messages, invoices or website files.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="activity_setup">';echo '<button class="btn gold">Enable workspace activity</button></form>';}
            else echo '<p>Ask an owner to enable workspace activity.</p>';
            echo '</section>';admin_foot();exit;
        }
        activity_actor($audience);
        if(isset($_GET['open']))redirect(activity_destination($audience,is_string($_GET['open'])?$_GET['open']:''));
        $unread=($_GET['filter']??'')==='unread';$before=is_string($_GET['before']??null)?$_GET['before']:'';
        $feed=activity_feed($audience,$unread,$before);$count=activity_count($audience);
    }catch(PDOException $e){report_error($e);fail_page('Workspace activity is temporarily unavailable. Your project records are unchanged.',503);}
    catch(InvalidArgumentException|RuntimeException){fail_page('Activity unavailable. Sign in with an authorized account or return to the activity center and refresh.',403);}
    if($audience==='admin')admin_head('Workspace activity','activity',staff_require('clients.manage'));
    else{site_head('Workspace activity','portal');echo '<section class="section"><div class="container"><span class="eyebrow">YOUR PROJECT UPDATES</span><h1>Workspace activity</h1><p><a href="'.esc(studio_url()).'">← All projects</a></p>';show_flash();}
    if($error)echo '<div class="notice error" role="alert">'.esc($error).'</div>';
    if($ticketFeed!==null)support_tickets_activity_section($audience,$ticketFeed);
    if($audience==='admin')activity_admin_history($feed,$count,$unread);
    else{
        echo '<h2>Project updates</h2><p>Dated project changes, messages, reviews, files'.($audience==='client'?', invoices, payments and website releases':' and client decisions').'. Opening an update keeps its read status until you change it. All times are UTC.</p><div class="activity-toolbar"><strong>'.($count>=100?'99+':$count).' unread</strong><nav aria-label="Activity filter"><a href="'.esc(activity_url($audience)).'"'.(!$unread?' aria-current="page"':'').'>All updates</a><a href="'.esc(activity_url($audience,['filter'=>'unread'])).'"'.($unread?' aria-current="page"':'').'>Unread</a></nav>';
        if($feed['rows'])activity_form($audience,array_column($feed['rows'],'event_key'),'read','Mark visible project updates read');echo '</div><div class="activity-list">';
        $labels=['progress'=>'Project updated','message'=>$audience==='client'?'Studio message':'Client message','file'=>'Private file added','review'=>'Review published','invoice'=>'Invoice issued','payment'=>'Payment history updated','release'=>'Website release published','decision'=>'Client review decision'];
        foreach($feed['rows'] as $r){$read=$r['read_at']!==null;
            echo '<article class="workspace-card activity-item" data-event-key="'.esc($r['event_key']).'"><div><span class="workspace-status">'.($read?'Read':'Unread').'</span><span class="eyebrow">'.esc($labels[$r['kind']]).'</span><h2><a href="'.esc(activity_url($audience,['open'=>$r['event_key']])).'">'.esc($r['project_title']).'</a></h2>';
            if($r['item_title']!=='')echo '<p>'.esc($r['item_title']).'</p>';
            echo '<time>'.esc($r['occurred_at']).' UTC</time></div>';activity_form($audience,[$r['event_key']],$read?'unread':'read',$read?'Mark unread':'Mark read');echo '</article>';
        }
        if(!$feed['rows'])echo '<section class="workspace-card"><h2>'.($unread?'You’re all caught up.':'No updates yet.').'</h2><p>New project activity will appear here.</p></section>';
        echo '</div>';if($feed['next']!=='')echo '<p><a class="btn outline" href="'.esc(activity_url($audience,['filter'=>$unread?'unread':'all','before'=>$feed['next']])).'">Older updates →</a></p>';
    }
    if($audience==='admin')admin_foot();else{echo '</div></section>';site_foot(false);}exit;
}
