<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/clients/workspace.php';
require_once CWP_CODE_ROOT.'/app/staff/accounts.php';
require_once CWP_CODE_ROOT.'/app/mail/templates.php';
require_once CWP_CODE_ROOT.'/app/mail/accounts.php';
require_once CWP_CODE_ROOT.'/app/mail/connections.php';
require_once CWP_CODE_ROOT.'/app/mail/inbox.php';
require_once CWP_CODE_ROOT.'/app/mail/messages.php';
require_once CWP_CODE_ROOT.'/app/mail/notices.php';
require_once CWP_CODE_ROOT.'/app/mail/flags.php';
require_once CWP_CODE_ROOT.'/app/mail/drafts.php';
require_once CWP_CODE_ROOT.'/app/mail/submissions.php';
require_once CWP_CODE_ROOT.'/database/schema/mail_copies_schema.php';
require_once CWP_CODE_ROOT.'/database/schema/mail_files_schema.php';
require_once CWP_CODE_ROOT.'/app/providers/settings.php';
require_once CWP_CODE_ROOT.'/database/schema/provider_operations_schema.php';
require_once CWP_CODE_ROOT.'/database/schema/provider_inventory_schema.php';
require_once CWP_CODE_ROOT.'/app/marketing/reviews.php';
require_once CWP_CODE_ROOT.'/app/marketing/appointments.php';
require_once CWP_CODE_ROOT.'/database/schema/license_schema.php';
require_once CWP_CODE_ROOT.'/database/schema/contacts_schema.php';
require_once CWP_CODE_ROOT.'/database/schema/pipeline_schema.php';
require_once CWP_CODE_ROOT.'/database/schema/client_identity_schema.php';
require_once CWP_CODE_ROOT.'/database/schema/project_private_notes_schema.php';
function schema_statements(string $prefix): array {
    if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,19}$/D',$prefix)) throw new InvalidArgumentException('Invalid database prefix.');
    $t=fn($n)=>'`'.$prefix.$n.'`';$engine=' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        'settings'=>'CREATE TABLE '.$t('settings').' (name VARCHAR(100) PRIMARY KEY,value LONGTEXT NOT NULL)'.$engine,
        'users'=>'CREATE TABLE '.$t('users').' (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,auth_version VARCHAR(64) NOT NULL,created_at DATETIME NOT NULL,last_login DATETIME NULL)'.$engine,
        'projects'=>'CREATE TABLE '.$t('projects').' (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,slug VARCHAR(160) NOT NULL UNIQUE,title VARCHAR(160) NOT NULL,category VARCHAR(80) NOT NULL,summary TEXT NOT NULL,description LONGTEXT NOT NULL,challenge TEXT NOT NULL,solution TEXT NOT NULL,deliverables TEXT NOT NULL,cover VARCHAR(100) NOT NULL DEFAULT \'\',media_id CHAR(32) NULL,website_url VARCHAR(500) NOT NULL DEFAULT \'\',status VARCHAR(20) NOT NULL DEFAULT \'draft\',is_demo TINYINT NOT NULL DEFAULT 0,featured TINYINT NOT NULL DEFAULT 0,sort_order INT NOT NULL DEFAULT 0,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,INDEX publication(status,sort_order))'.$engine,
        'services'=>'CREATE TABLE '.$t('services').' (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,slug VARCHAR(100) NOT NULL UNIQUE,title VARCHAR(120) NOT NULL,summary TEXT NOT NULL,body LONGTEXT NOT NULL,icon VARCHAR(30) NOT NULL,sort_order INT NOT NULL DEFAULT 0,active TINYINT NOT NULL DEFAULT 1)'.$engine,
        'testimonials'=>'CREATE TABLE '.$t('testimonials').' (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,role VARCHAR(160) NOT NULL,quote TEXT NOT NULL,rating INT NOT NULL DEFAULT 5,published TINYINT NOT NULL DEFAULT 0,consent TINYINT NOT NULL DEFAULT 0,sort_order INT NOT NULL DEFAULT 0)'.$engine,
        'leads'=>'CREATE TABLE '.$t('leads').' (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,reference VARCHAR(20) NOT NULL UNIQUE,request_key CHAR(64) NOT NULL UNIQUE,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL,company VARCHAR(160) NOT NULL DEFAULT \'\',phone VARCHAR(80) NOT NULL DEFAULT \'\',service VARCHAR(100) NOT NULL,budget VARCHAR(100) NOT NULL,timeline VARCHAR(100) NOT NULL,message TEXT NOT NULL,consent TINYINT NOT NULL,ip_hash CHAR(64) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT \'new\',notes TEXT NOT NULL,notification_status VARCHAR(30) NOT NULL DEFAULT \'not_configured\',created_at DATETIME NOT NULL,INDEX lead_status(status,created_at))'.$engine,
        'media'=>'CREATE TABLE '.$t('media').' (id CHAR(32) PRIMARY KEY,filename VARCHAR(80) NOT NULL,mime VARCHAR(60) NOT NULL,bytes INT UNSIGNED NOT NULL,width INT NOT NULL,height INT NOT NULL,original_name VARCHAR(190) NOT NULL,created_at DATETIME NOT NULL)'.$engine,
        'rate_limits'=>'CREATE TABLE '.$t('rate_limits').' (bucket CHAR(64) PRIMARY KEY,attempts INT UNSIGNED NOT NULL,expires BIGINT NOT NULL,INDEX expiry(expires))'.$engine,
        'resets'=>'CREATE TABLE '.$t('resets').' (token_hash CHAR(64) PRIMARY KEY,user_id INT UNSIGNED NOT NULL,expires BIGINT NOT NULL,INDEX reset_expiry(expires))'.$engine,
        'audit'=>'CREATE TABLE '.$t('audit').' (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL DEFAULT 0,action VARCHAR(80) COLLATE utf8mb4_bin NOT NULL,detail VARCHAR(400) COLLATE utf8mb4_bin NOT NULL,created_at DATETIME NOT NULL,INDEX audit_date(created_at),INDEX audit_action(action),INDEX audit_detail(detail(191)))'.$engine,
    ] + studio_schema($prefix) + staff_schema($prefix) + support_schema($prefix) + catalog_schema($prefix) + payments_schema($prefix) + attempts_schema($prefix) + notifications_schema($prefix) + ledger_schema($prefix) + delivery_schema($prefix) + activity_schema($prefix) + mail_templates_schema($prefix) + mail_accounts_schema($prefix) + reviews_schema($prefix) + appointments_schema($prefix) + pipeline_schema($prefix) + mail_connections_schema($prefix) + mail_inbox_schema($prefix) + mail_messages_schema($prefix) + mail_notices_schema($prefix) + mail_flags_schema($prefix) + provider_settings_schema($prefix) + provider_inventory_schema($prefix) + provider_operations_schema($prefix) + mail_drafts_schema($prefix) + mail_submissions_schema($prefix) + mail_copies_schema($prefix) + mail_files_schema($prefix) + license_schema($prefix) + contacts_schema($prefix) + client_identity_schema($prefix) + project_private_notes_schema($prefix);
}
function default_settings(): array { return [
    'brand_name'=>'CajunWebPro','hero_line1'=>'Websites Built','hero_line2'=>'to Dominate',
    'hero_text'=>'Custom websites that elevate your brand, engage your audience, and turn your next big idea into an exceptional digital experience.',
    'eyebrow'=>'LOUISIANA ROOTS. FORWARD-THINKING DESIGN.',
    'meta_description'=>'CajunWebPro creates custom websites, online stores and web applications. Explore our design portfolio and start your next project.',
    'about_title'=>'Local character. Limitless possibility.',
    'about_text'=>"Great websites should feel as distinctive as the businesses behind them. CajunWebPro brings Louisiana character to custom web design and development—pairing a considered visual identity with the functionality your business needs.\n\nFrom the first conversation to the final launch, we focus on clear communication, purposeful design and a website that is genuinely yours.",
    'contact_email'=>'','phone'=>'','location'=>'Louisiana · Working with businesses everywhere',
    'cta_title'=>'Your Next Chapter Starts Here','cta_text'=>'A stronger presence. A better experience. A website built around you.',
    'footer_text'=>'Louisiana roots. Digital ambition. Custom websites with a little more character.',
    'instagram_url'=>'','facebook_url'=>'','linkedin_url'=>'',
    'email_mode'=>'disabled','smtp_host'=>'','smtp_port'=>'587','smtp_security'=>'tls','smtp_user'=>'','smtp_password'=>'','mail_from'=>'','notification_email'=>'',
    'privacy_text'=>"When you submit a project inquiry, we collect the information you choose to provide, such as your name, email address, business details and project requirements. We use it to respond to your inquiry and discuss potential work.\n\nThe website uses essential session cookies for forms and administration. It does not include advertising trackers or third-party analytics by default. A keyed, one-way identifier derived from your IP address is used to limit abusive submissions; hosting providers may separately retain server access logs.\n\nInquiries are stored in our website database and may be sent to our configured email provider for notification. Access is limited to authorized administration. To ask about your information or request its deletion, contact us using this website.\n\nThis notice describes the default website configuration. It must be reviewed by the business owner before launch and updated when services, providers, tracking or data practices change.",
    'site_published'=>'0','studio_schema_version'=>'2','pipeline_schema_version'=>'1','client_identity_schema_version'=>'1','project_private_notes_schema_version'=>'1',
]; }
function default_services(): array { return [
 ['web-design','Web Design','Distinctive design. Unforgettable first impressions.','We design custom, responsive websites around your brand, your audience and your business goals.\n\nFrom thoughtful page structure to expressive typography and polished interactions, every element has a purpose.\n\nTypical deliverables: discovery, page planning, visual design, responsive layouts and launch-ready pages.','monitor'],
 ['development','Web Development','Powerful websites, engineered around your business.','We build the functionality behind your website: content management, forms, integrations and custom web applications.\n\nYour requirements guide the architecture. The result is an experience designed to be useful, maintainable and straightforward to manage.\n\nTypical deliverables: database architecture, administration tools, integrations and functional testing.','code'],
 ['ecommerce','E-Commerce','A better shopping experience, from browse to buy.','Showcase your products with a thoughtfully structured online store. We plan product discovery, detail pages and the purchase journey around your customers.\n\nPayment processing, shipping and inventory requirements are scoped for each project.\n\nTypical deliverables: storefront design, product catalog setup and payment-provider integration.','bag'],
 ['brand-identity','Brand & Identity','A cohesive identity with the confidence to stand out.','Bring your business into focus with a consistent visual language. We connect your logo, palette, typography and digital presentation into one recognizable identity.\n\nTypical deliverables: visual direction, digital brand guidelines and website-ready assets.','diamond'],
 ['maintenance','Ongoing Support','Keep your website moving forward after launch.','Launch is a milestone, not the end of the story. Ongoing support can cover updates, content changes, monitoring and improvements.\n\nSupport hours, backup arrangements and response expectations are agreed in your maintenance plan.','gear'],
]; }
function default_projects(): array { return [
 ['river-and-oak','River & Oak','Hospitality','A rich, atmospheric direction for a restaurant with a story to tell.','A concept exploring how warm editorial photography and confident typography can bring a hospitality brand to life. This is an illustrative portfolio concept, not a commissioned client project.','Create a digital atmosphere that feels as welcoming as the dining experience.','A warm palette, an image-led menu direction and a clear route to reservations.','Visual direction, responsive website concept, menu presentation','project-restaurant.webp'],
 ['magnolia-built','Magnolia Built','Construction','A strong digital presence for a brand that builds with purpose.','A construction-sector concept combining bold typography with a clear services structure. This is an illustrative portfolio concept, not a commissioned client project.','Present capability and craftsmanship without overwhelming visitors with detail.','A confident visual hierarchy, project-led storytelling and accessible inquiry paths.','Visual direction, responsive website concept, services architecture','project-construction.webp'],
 ['the-wellness-haus','The Wellness Haus','Wellness','A calmer, more considered approach to a wellness brand online.','A wellness-sector concept with light typography and a natural visual palette. This is an illustrative portfolio concept, not a commissioned client project.','Translate a restorative brand experience into a clear and approachable website.','An editorial layout, spacious presentation and a guided introduction to services.','Visual direction, responsive website concept, service discovery','project-wellness.webp'],
]; }
