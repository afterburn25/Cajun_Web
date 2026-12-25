<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$websiteSettingLimits=[
    'hero_line1'=>120,'hero_line2'=>120,'hero_text'=>1500,'eyebrow'=>180,'meta_description'=>350,
    'about_title'=>200,'about_text'=>16000,'contact_email'=>190,'phone'=>80,'location'=>200,
    'cta_title'=>160,'cta_text'=>1000,'footer_text'=>1000,'instagram_url'=>500,'facebook_url'=>500,
    'linkedin_url'=>500,'privacy_text'=>20000,
];
$websiteSettingKeys=array_keys($websiteSettingLimits);
$websiteValues=[];
foreach($websiteSettingKeys as $websiteSettingKey)$websiteValues[$websiteSettingKey]=setting($websiteSettingKey);
$websitePublished=setting('site_published')==='1';
$recoveringWebsiteSettings=$error!==''&&is_string($_POST['action']??null)&&$_POST['action']==='settings_save';
if($recoveringWebsiteSettings){
    foreach($websiteSettingLimits as $websiteSettingKey=>$websiteSettingLimit){
        $websiteSubmittedValue=$_POST[$websiteSettingKey]??null;
        if(is_string($websiteSubmittedValue)&&strlen($websiteSubmittedValue)<=$websiteSettingLimit){
            $websiteValues[$websiteSettingKey]=trim($websiteSubmittedValue);
        }
    }
    $websitePublished=isset($_POST['site_published']);
}
$requiredTextarea=static function(string $name,string $label,string $value,int $rows,int $max):void{ ?>
    <label><?=esc($label)?> <span aria-hidden="true">*</span><textarea name="<?=esc($name)?>" rows="<?=$rows?>" maxlength="<?=$max?>" required aria-required="true"><?=esc($value)?></textarea></label>
<?php };
?>
<div class="admin-toolbar">
    <div>
        <p class="admin-intro">Manage the public words, business details, search description and privacy notice for your website. Saving updates the website immediately.</p>
        <?php admin_help('Website settings','These fields control public website content only. Email delivery, payments, hosting and administrator security are configured in their own sections.'); ?>
    </div>
    <a class="btn outline small" href="<?=esc(site_url())?>" target="_blank" rel="noopener">Preview website ↗</a>
</div>
<form method="post" action="<?=esc(admin_url('settings'))?>" aria-labelledby="website-settings-heading">
    <?php admin_action('settings_save'); ?>
    <h2 class="sr-only" id="website-settings-heading">Website settings</h2>
    <div class="settings-grid">
        <section class="admin-card" aria-labelledby="homepage-content-heading">
            <div class="card-header"><div class="admin-heading-row"><h2 id="homepage-content-heading">Homepage introduction</h2><?php admin_help('Homepage introduction','Write the main promise and short introduction visitors see first. Keep the two headline lines concise and specific.'); ?></div></div>
            <?php
            admin_input('hero_line1','Headline — first line *',$websiteValues['hero_line1'],'text','required maxlength="120"');
            admin_input('hero_line2','Headline — gold line *',$websiteValues['hero_line2'],'text','required maxlength="120"');
            $requiredTextarea('hero_text','Hero introduction',$websiteValues['hero_text'],4,1500);
            admin_input('eyebrow','About-page eyebrow',$websiteValues['eyebrow'],'text','maxlength="180"');
            ?>
        </section>

        <section class="admin-card" aria-labelledby="business-details-heading">
            <div class="card-header"><div class="admin-heading-row"><h2 id="business-details-heading">Contact and business details</h2><?php admin_help('Public business details','Enter only contact details you want visitors to see. The public email is separate from administrator sign-in and notification addresses.'); ?></div></div>
            <div class="field-grid"><?php
                admin_input('contact_email','Public business email',$websiteValues['contact_email'],'email','maxlength="190" autocomplete="off"');
                admin_input('phone','Phone (optional)',$websiteValues['phone'],'text','maxlength="80" autocomplete="off"');
            ?></div>
            <?php
            admin_input('location','Location or service area',$websiteValues['location'],'text','maxlength="200"');
            admin_textarea('footer_text','Footer introduction',$websiteValues['footer_text'],3,1000);
            ?>
        </section>

        <section class="admin-card" aria-labelledby="studio-story-heading">
            <div class="card-header"><div class="admin-heading-row"><h2 id="studio-story-heading">About your studio</h2><?php admin_help('About your studio','Explain who you serve and how you work. Avoid promises, statistics or claims you cannot support.'); ?></div></div>
            <?php
            admin_input('about_title','Section heading',$websiteValues['about_title'],'text','maxlength="200"');
            admin_textarea('about_text','Your story',$websiteValues['about_text'],8,16000);
            ?>
        </section>

        <section class="admin-card" aria-labelledby="closing-action-heading">
            <div class="card-header"><div class="admin-heading-row"><h2 id="closing-action-heading">Closing call to action</h2><?php admin_help('Closing call to action','Give visitors a clear next step. Social links are optional and must use complete safe web addresses.'); ?></div></div>
            <?php
            admin_input('cta_title','Heading',$websiteValues['cta_title'],'text','maxlength="160"');
            admin_textarea('cta_text','Supporting text',$websiteValues['cta_text'],3,1000);
            admin_input('instagram_url','Instagram URL (optional)',$websiteValues['instagram_url'],'url','maxlength="500" placeholder="https://"');
            admin_input('facebook_url','Facebook URL (optional)',$websiteValues['facebook_url'],'url','maxlength="500" placeholder="https://"');
            admin_input('linkedin_url','LinkedIn URL (optional)',$websiteValues['linkedin_url'],'url','maxlength="500" placeholder="https://"');
            ?>
        </section>

        <section class="admin-card" aria-labelledby="publication-heading">
            <div class="card-header"><div class="admin-heading-row"><h2 id="publication-heading">Search and publication</h2><?php admin_help('Search indexing','Enable indexing only after reviewing the public website and privacy notice. This setting permits search engines to index pages; it does not make a staging site private.'); ?></div></div>
            <?php $requiredTextarea('meta_description','Default search description',$websiteValues['meta_description'],4,350); ?>
            <?php admin_check('site_published','Allow search-engine indexing',$websitePublished); ?>
            <p class="hint">Keep indexing disabled until your text, portfolio and privacy notice have been reviewed. The site uses noindex and robots directives while disabled.</p>
            <p class="hint">Current website address: <strong><?=esc(config()['site_url'])?></strong>. Ask your hosting administrator to update the protected site configuration before moving the site to another address or folder.</p>
            <a class="text-link" href="<?=esc(site_url('api/sitemap.php'))?>" target="_blank" rel="noopener">View XML sitemap ↗</a>
        </section>

        <section class="admin-card" aria-labelledby="privacy-notice-heading">
            <div class="card-header"><div class="admin-heading-row"><h2 id="privacy-notice-heading">Privacy notice</h2><?php admin_help('Privacy notice','Review this text for your actual business, hosting, analytics, payment and email providers. The application cannot certify legal compliance.'); ?></div></div>
            <?php $requiredTextarea('privacy_text','Privacy notice',$websiteValues['privacy_text'],10,20000); ?>
            <p class="hint">The initial text describes this application’s default behavior. Review it before launch and whenever your providers or data practices change.</p>
        </section>
    </div>
    <div class="sticky-save"><span>Saving publishes these content changes to the website immediately.</span><button class="btn gold" type="submit">Save Website Settings →</button></div>
</form>
