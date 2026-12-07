<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$settings=appointments_settings();
$submitted=($_POST['action']??'')==='appointments_configure';
$values=$submitted?$_POST:array_map(static fn($value)=>(string)$value,$settings);
$recoveredValue=static function(array $source,string $key,string $default,int $maxBytes):string{
    $value=$source[$key]??null;
    if(!is_string($value)||strlen($value)>$maxBytes||!preg_match('//u',$value)||preg_match('/[\x00-\x1F\x7F]/',$value))return $default;
    return $value;
};
$revision=$submitted?$recoveredValue($values,'revision',(string)$settings['revision'],12):(string)$settings['revision'];
$days=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
$hours=[];
foreach(json_decode($settings['rules'],true,16,JSON_THROW_ON_ERROR) as $rule){
    if(!is_array($rule)||!isset($rule['day'],$rule['start'],$rule['end']))continue;
    $day=(int)$rule['day'];
    if(!isset($days[$day]))continue;
    $hours[$day]=[
        'enabled'=>'1',
        'start'=>sprintf('%02d:%02d',intdiv((int)$rule['start'],60),(int)$rule['start']%60),
        'end'=>sprintf('%02d:%02d',intdiv((int)$rule['end'],60),(int)$rule['end']%60),
    ];
}
if($submitted)$hours=is_array($_POST['hours']??null)?$_POST['hours']:[];
$storedRules=json_decode($settings['rules'],true,16,JSON_THROW_ON_ERROR);
$storedDayCount=count(array_filter($storedRules,static fn($rule):bool=>is_array($rule)&&isset($rule['day'],$rule['start'],$rule['end'])));
$timezoneChoices=array_combine(DateTimeZone::listIdentifiers(),DateTimeZone::listIdentifiers());
$timezoneValue=$recoveredValue($values,'timezone',(string)$settings['timezone'],80);
if($submitted&&!array_key_exists($timezoneValue,$timezoneChoices))$timezoneChoices=[$timezoneValue=>'Submitted value: '.$timezoneValue.' — choose a valid studio time zone']+$timezoneChoices;
$slotChoices=[15=>'15 minutes',30=>'30 minutes',45=>'45 minutes',60=>'60 minutes',90=>'90 minutes',120=>'120 minutes'];
$slotValue=$recoveredValue($values,'slot_minutes',(string)$settings['slot_minutes'],12);
if($submitted&&!array_key_exists($slotValue,$slotChoices))$slotChoices=[$slotValue=>'Submitted value: '.$slotValue.' — choose an offered consultation length']+$slotChoices;
?>
<div class="admin-toolbar">
    <div>
        <p class="admin-intro">Choose when consultation requests may be submitted. Requests remain pending until a staff member reviews and confirms them.</p>
        <?php admin_help('Consultation availability','Availability controls the request times offered on the public consultation form. It does not confirm an appointment, send a message or connect to an outside calendar.'); ?>
    </div>
    <a class="btn outline small" href="<?=esc(admin_url('consultations'))?>">View consultations</a>
</div>

<?php admin_component_notice(
    'info',
    'Requests stay under staff control',
    'Saving availability changes the future times shown on the public request form. Existing inquiries and appointments are retained, and no invitation, confirmation or cancellation message is sent.'
); ?>
<?php if($submitted): ?>
<p class="notice warning" id="availability-recovery-status" role="status">Your submitted availability was not saved. Review the reported problem and the retained safe values below. If availability changed, reload before resubmitting.</p>
<?php endif; ?>

<section class="metric-grid" aria-label="Current consultation availability summary">
    <article class="metric"><div><span aria-hidden="true">01</span></div><strong><?=(int)$settings['enabled']===1?'Enabled':'Disabled'?></strong><p>Public appointment requests</p></article>
    <article class="metric"><div><span aria-hidden="true">02</span></div><strong><?=esc((string)$settings['timezone'])?></strong><p>Studio time zone</p></article>
    <article class="metric"><div><span aria-hidden="true">03</span></div><strong><?=(int)$settings['slot_minutes']?> min</strong><p>Consultation length</p></article>
    <article class="metric"><div><span aria-hidden="true">04</span></div><strong><?=$storedDayCount?></strong><p>Weekdays configured</p></article>
</section>

<form method="post" data-appointment-settings data-admin-unsaved-warning<?=$submitted?' data-admin-recovered-state aria-describedby="availability-recovery-status"':''?>>
    <?php admin_action('appointments_configure'); ?>
    <input type="hidden" name="revision" value="<?=esc($revision)?>">

    <section class="admin-form-section" aria-labelledby="consultation-timing-heading">
        <header>
            <div class="admin-heading-row">
                <h2 id="consultation-timing-heading">Studio availability</h2>
                <?php admin_component_help('Consultation timing','These settings determine the length and spacing of offered consultation times.',[
                    'why'=>'The public request form calculates its available times from this schedule.',
                    'effect'=>'Saving creates a new availability version while retaining existing appointments and history.',
                ]); ?>
            </div>
            <p>Saved version <?=(int)$settings['revision']?>. Submitted changes are checked against this version so another administrator cannot be overwritten silently.</p>
        </header>
        <div class="field-grid">
            <?php admin_component_select(
                'appointment-settings',
                'timezone',
                'Studio time zone',
                $timezoneChoices,
                $timezoneValue,
                ['required'=>true],
                'Public request times and availability history use this time zone.',
                '',
                ['summary'=>'Choose the time zone used to build and display the studio schedule. Existing appointment timestamps are retained.']
            ); ?>
            <?php admin_component_select(
                'appointment-settings',
                'slot_minutes',
                'Consultation length',
                $slotChoices,
                $slotValue,
                ['required'=>true],
                'Every newly offered time uses this length.',
                '',
                ['summary'=>'The duration reserved for each consultation request. Changing it does not rewrite existing appointments.']
            ); ?>
            <?php admin_component_input(
                'appointment-settings',
                'buffer_minutes',
                'Minutes between appointments',
                $recoveredValue($values,'buffer_minutes',(string)$settings['buffer_minutes'],12),
                'number',
                ['required'=>true,'min'=>'0','max'=>'120','step'=>'1','inputmode'=>'numeric'],
                'Use 0 for back-to-back appointments or up to 120 minutes for preparation and follow-up.',
                '',
                ['summary'=>'Adds protected time after each appointment before another request may begin.','details'=>['consequence'=>'A larger buffer is rejected if it would conflict with appointments that are already scheduled.']]
            ); ?>
            <?php admin_component_input(
                'appointment-settings',
                'notice_minutes',
                'Minimum notice for new requests',
                $recoveredValue($values,'notice_minutes',(string)$settings['notice_minutes'],12),
                'number',
                ['required'=>true,'min'=>'0','max'=>'10080','step'=>'1','inputmode'=>'numeric'],
                'Enter minutes from 0 to 10,080 (seven days).',
                '',
                ['summary'=>'Prevents the public form from offering times that begin too soon.','details'=>['effect'=>'Only future offered times change; existing requests remain available to staff.']]
            ); ?>
        </div>
    </section>

    <section class="admin-form-section" aria-labelledby="weekly-hours-heading">
        <header>
            <div class="admin-heading-row">
                <h2 id="weekly-hours-heading">Weekly hours</h2>
                <?php admin_component_help('Weekly hours','Turn on each weekday you want to offer, then enter its opening and closing times in the studio time zone.'); ?>
            </div>
            <p>Offered times cover the next 30 days. Use 24-hour times such as 09:00 and 17:00; 24:00 is valid only as the end of a day.</p>
        </header>
        <div class="settings-grid">
            <?php foreach($days as $day=>$label): $hour=is_array($hours[$day]??null)?$hours[$day]:[]; ?>
                <fieldset class="admin-card">
                    <legend><?=$label?></legend>
                    <?php admin_component_checkbox(
                        'appointment-settings',
                        'hours['.$day.'][enabled]',
                        'Offer times on '.$label,
                        $recoveredValue($hour,'enabled','0',12)==='1',
                        '1',
                        'Leave this off to keep '.$label.' unavailable.'
                    ); ?>
                    <div class="field-grid">
                        <?php admin_component_input(
                            'appointment-settings',
                            'hours['.$day.'][start]',
                            'Start time',
                            $recoveredValue($hour,'start','',5),
                            'text',
                            ['maxlength'=>'5','placeholder'=>'09:00'],
                            '24-hour time in the studio time zone.'
                        ); ?>
                        <?php admin_component_input(
                            'appointment-settings',
                            'hours['.$day.'][end]',
                            'End time',
                            $recoveredValue($hour,'end','',5),
                            'text',
                            ['maxlength'=>'5','placeholder'=>'17:00'],
                            'Use 24:00 only to finish at the end of this day.'
                        ); ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="admin-form-section" aria-labelledby="public-requests-heading">
        <header>
            <div class="admin-heading-row">
                <h2 id="public-requests-heading">Public request availability</h2>
                <?php admin_component_help('Public appointment requests','Enable this only after reviewing the time zone, consultation length and at least one offered weekday.'); ?>
            </div>
            <p>Disabling public requests stops new scheduled submissions. It does not delete or cancel appointments already on the consultation queue.</p>
        </header>
        <?php admin_component_checkbox(
            'appointment-settings',
            'enabled',
            'Enable public appointment requests',
            $recoveredValue($values,'enabled','0',12)==='1',
            '1',
            'When enabled, available times appear on the public consultation request form.',
            ['summary'=>'Makes calculated consultation times available for new public requests.','details'=>['consequence'=>'Requests remain pending until staff review them; enabling this does not send messages or connect a calendar.']]
        ); ?>
        <div class="admin-context-panel admin-context-panel--warning" aria-labelledby="consultation-save-boundary-heading">
            <h2 id="consultation-save-boundary-heading">Before you save</h2>
            <p>Your current authenticated owner session is rechecked. A stale settings version or a schedule that conflicts with existing appointments is rejected without replacing the saved configuration.</p>
        </div>
    </section>

    <div class="sticky-save">
        <span>Saving creates a retained availability-history entry. No customer or provider message is sent.</span>
        <button class="btn gold" type="submit">Save Availability →</button>
    </div>
</form>

<?php
$page=max(1,min((int)($_GET['history_page']??1),100000));
$history=all('SELECT h.*,u.name AS actor_name FROM '.table('appointment_settings_revisions').' h LEFT JOIN '.table('users').' u ON u.id=h.actor_id ORDER BY h.revision DESC LIMIT 21 OFFSET '.(($page-1)*20));
?>
<section class="admin-summary-panel spaced" aria-labelledby="availability-history-heading">
    <div class="card-header">
        <div>
            <h2 id="availability-history-heading">Availability history</h2>
            <p class="hint">Review retained versions of the studio schedule. History is read-only from this page.</p>
        </div>
        <span class="chip">SAVED VERSIONS</span>
    </div>
    <?php if(!$history): ?>
        <?php admin_component_empty_state('No availability history yet','The first saved schedule version will appear here.'); ?>
    <?php else: ?>
        <?php foreach(array_slice($history,0,20) as $item):
            $saved=json_decode($item['snapshot'],true,16,JSON_THROW_ON_ERROR);
            $actor=$item['actor_name']??((int)$item['actor_id']===0?'Initial setup':'Former administrator');
        ?>
            <details class="workspace-card">
                <summary>Version <?=(int)$item['revision']?> · <?=esc($item['recorded_at'])?> UTC · <?=esc($actor)?></summary>
                <dl class="health-list">
                    <div><dt>Status</dt><dd><?=(int)$saved['enabled']===1?'Enabled':'Disabled'?></dd></div>
                    <div><dt>Studio time zone</dt><dd><?=esc($saved['timezone'])?></dd></div>
                    <div><dt>Consultation length</dt><dd><?=(int)$saved['slot_minutes']?> minutes</dd></div>
                    <div><dt>Between appointments</dt><dd><?=(int)$saved['buffer_minutes']?> minutes</dd></div>
                    <div><dt>Minimum notice</dt><dd><?=(int)$saved['notice_minutes']?> minutes</dd></div>
                </dl>
                <?php $savedRules=json_decode($saved['rules'],true,16,JSON_THROW_ON_ERROR); ?>
                <?php if($savedRules): ?><ul><?php foreach($savedRules as $rule):
                    $savedDay=is_array($rule)&&isset($rule['day'])?(int)$rule['day']:-1;
                    if(!isset($days[$savedDay])||!isset($rule['start'],$rule['end']))continue;
                ?><li><?=esc($days[$savedDay])?> · <?=esc(sprintf('%02d:%02d – %02d:%02d',intdiv((int)$rule['start'],60),(int)$rule['start']%60,intdiv((int)$rule['end'],60),(int)$rule['end']%60))?></li><?php endforeach; ?></ul>
                <?php else: ?><p class="hint">No weekdays were offered in this version.</p><?php endif; ?>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
    <nav class="pagination" aria-label="Availability history pages">
        <span>Page <?=$page?></span>
        <?php if($page>1): ?><a class="btn outline small" href="<?=esc(admin_url('consultation-settings',['history_page'=>$page-1]))?>">Newer history</a><?php endif; ?>
        <?php if(count($history)>20): ?><a class="btn outline small" href="<?=esc(admin_url('consultation-settings',['history_page'=>$page+1]))?>">Older history</a><?php endif; ?>
    </nav>
</section>
