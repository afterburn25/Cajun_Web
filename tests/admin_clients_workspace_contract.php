<?php
/** Page-local rendering contract for the Studio client workspace. */
declare(strict_types=1);

define('CWP_BOOT', true);
define('CWP_CODE_ROOT', dirname(__DIR__).'/site');

$clientFixture = [];
$jobFixture = [];
$contactFixture = [];
$contactsReadyFixture = true;
$projectProgressFixture = false;
$clientWorkspaceQueries = [];
$checks = 0;

function client_workspace_ok(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function esc(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function table(string $name): string { return 'test_'.$name; }
function all(string $sql, array $params = []): array {
    global $clientFixture, $jobFixture, $contactFixture, $clientWorkspaceQueries;
    $clientWorkspaceQueries[]=$sql;
    if (str_contains($sql, 'FROM test_studio_jobs')) return array_slice($jobFixture[(int)($params[0] ?? 0)] ?? [],0,101);
    if (str_contains($sql, 'FROM test_studio_contacts')) return array_map(
        static fn(array $contact):array=>[
            'id'=>$contact['id'],'client_id'=>$contact['client_id']??(int)($params[0]??0),'name'=>$contact['name'],
            'email'=>$contact['email'],'permissions'=>$contact['permissions'],'enabled'=>$contact['enabled'],
            'auth_version'=>$contact['auth_version'],'invitation_pending'=>isset($contact['invite_hash'])?1:0,
        ],
        array_slice($contactFixture[(int)($params[0] ?? 0)] ?? [],0,101)
    );
    if (str_contains($sql, 'FROM test_studio_clients') && str_contains($sql, 'LIMIT 100')) {
        $clients=$clientFixture;
        if(str_contains($sql,'active=1'))$clients=array_filter($clients,static fn(array $client):bool=>(int)$client['active']===1);
        if(str_contains($sql,'active=0'))$clients=array_filter($clients,static fn(array $client):bool=>(int)$client['active']===0);
        if(str_contains($sql,'name LIKE ?')){
            $pattern=(string)($params[array_key_last($params)]??'');
            $encoded=strlen($pattern)>=2?substr($pattern,1,-1):$pattern;
            $needle=strtr($encoded,['=='=>'=','=%'=>'%','=_'=>'_']);
            $clients=array_filter($clients,static fn(array $client):bool=>stripos($client['name'],$needle)!==false||stripos($client['email'],$needle)!==false);
        }
        usort($clients,static fn(array $a,array $b):int=>(int)$b['id']<=>(int)$a['id']);
        $clients=array_slice($clients,0,100);
        return array_values(array_map(static fn(array $client):array=>[
            'id'=>$client['id'],'name'=>$client['name'],'email'=>$client['email'],'active'=>$client['active'],
            'auth_version'=>$client['auth_version'],'invitation_pending'=>isset($client['invite_hash'])?1:0,
        ],$clients));
    }
    if (str_contains($sql, 'FROM test_studio_clients') && str_contains($sql, 'LIMIT 101')) {
        $clients=$clientFixture;
        if(str_contains($sql,'active=1'))$clients=array_filter($clients,static fn(array $client):bool=>(int)$client['active']===1);
        if(str_contains($sql,'name LIKE ?')){
            $pattern=(string)($params[array_key_last($params)]??'');
            $encoded=strlen($pattern)>=2?substr($pattern,1,-1):$pattern;
            $needle=strtr($encoded,['=='=>'=','=%'=>'%','=_'=>'_']);
            $clients=array_filter($clients,static fn(array $client):bool=>stripos($client['name'],$needle)!==false||stripos($client['email'],$needle)!==false);
        }
        usort($clients,static fn(array $a,array $b):int=>[$a['name'],(int)$a['id']]<=>[$b['name'],(int)$b['id']]);
        return array_values(array_map(
            static fn(array $client): array => ['id' => $client['id'], 'name' => $client['name']],
            array_slice($clients,0,101)
        ));
    }
    throw new RuntimeException('Unexpected query: '.$sql);
}
function one(string $sql, array $params = []): ?array {
    global $clientFixture, $jobFixture, $contactFixture;
    if(str_contains($sql,'FROM test_studio_clients')){
        $clients=str_contains($sql,'active=1')?array_filter($clientFixture,static fn(array $client):bool=>(int)$client['active']===1):$clientFixture;
        return ['n'=>count($clients)];
    }
    if(str_contains($sql,'FROM test_studio_jobs'))return ['n'=>array_sum(array_map('count',$jobFixture))];
    if(str_contains($sql,'FROM test_studio_contacts'))return ['n'=>array_sum(array_map('count',$contactFixture))];
    throw new RuntimeException('Unexpected scalar query: '.$sql);
}
function contacts_ready(): bool { global $contactsReadyFixture; return $contactsReadyFixture; }
function project_progress_mode(): bool { global $projectProgressFixture; return $projectProgressFixture; }
function project_progress_editor(mixed $project, array $clients): void {
    echo '<div data-project-progress data-client-count="'.count($clients).'" data-client-ids="'.esc(implode(',',array_keys($clients))).'"></div>';
}
function admin_action(string $action): void {
    echo '<input type="hidden" name="csrf" value="fixture-csrf"><input type="hidden" name="action" value="'.esc($action).'">';
}
function studio_hidden(string $name, mixed $value): void { echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">'; }
function admin_input(string $name, string $label, mixed $value = '', string $type = 'text', string $extra = ''): void {
    echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';
}
function admin_textarea(string $name, string $label, mixed $value = '', int $rows = 5, int $max = 6000): void {
    echo '<label>'.esc($label).'<textarea name="'.esc($name).'">'.esc($value).'</textarea></label>';
}
function admin_check(string $name, string $label, mixed $checked, string $value = '1'): void {
    echo '<label><input type="checkbox" name="'.esc($name).'" value="'.esc($value).'"'.($checked ? ' checked' : '').'>'.esc($label).'</label>';
}
function admin_select(string $name, string $label, array $options, mixed $selected): void {
    echo '<label>'.esc($label).'<select name="'.esc($name).'">';
    foreach ($options as $value => $text) echo '<option value="'.esc($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.esc($text).'</option>';
    echo '</select></label>';
}
function studio_stages(): array { return ['discovery' => 'Discovery', 'build' => 'Build']; }
function support_open_form(int $clientId): void {
    echo '<form method="post">';
    admin_action('support_start');
    studio_hidden('client_id', $clientId);
    echo '<button>Open client portal</button></form>';
}
function contact_permissions(): array { return ['projects' => 'Projects', 'billing' => 'Billing']; }
function contact_perms_decode(string $permissions): array {
    $decoded = json_decode($permissions, true);
    return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
}
function admin_url(string $view, array $params = []): string { return '/admin?'.http_build_query(['view' => $view] + $params); }
function badge(string $label): string {
    return '<span class="status-badge '.esc((string)preg_replace('/[^a-z_]/', '', $label)).'">'.esc(str_replace('_', ' ', $label)).'</span>';
}
function report_error(Throwable $error): string { return 'fixture-reference'; }

function render_client_workspace(array $clients, array $jobs = [], array $contacts = [], bool $contactsReady = true, ?array $attempt = null, ?string $invite = null, array $query = [], bool $projectProgress = false): string {
    global $clientFixture, $jobFixture, $contactFixture, $contactsReadyFixture, $projectProgressFixture;
    $clientFixture = $clients;
    $jobFixture = $jobs;
    $contactFixture = $contacts;
    $contactsReadyFixture = $contactsReady;
    $projectProgressFixture = $projectProgress;
    $_SESSION = [];
    $_GET=$query;
    unset($GLOBALS['cwp_client_attempt']);
    if ($attempt !== null) $GLOBALS['cwp_client_attempt'] = $attempt;
    if ($invite !== null) $_SESSION['studio_invite_link'] = $invite;
    ob_start();
    try {
        require CWP_CODE_ROOT.'/admin/views/studio/clients.php';
        return (string)ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
}

$clients = [
    ['id' => 9, 'name' => 'North <script>alert(1)</script>', 'email' => 'north@example.invalid', 'active' => 1, 'auth_version' => 'client-v9', 'password_hash'=>'CLIENT_PASSWORD_MUST_NOT_ENTER_VIEW', 'invite_hash'=>'CLIENT_INVITE_MUST_NOT_ENTER_VIEW', 'invite_expires'=>'CLIENT_EXPIRY_MUST_NOT_ENTER_VIEW'],
    ['id' => 4, 'name' => 'Archived Client', 'email' => 'archived@example.invalid', 'active' => 0, 'auth_version' => 'client-v4', 'password_hash'=>'ARCHIVED_PASSWORD_MUST_NOT_ENTER_VIEW', 'invite_hash'=>null, 'invite_expires'=>'ARCHIVED_EXPIRY_MUST_NOT_ENTER_VIEW'],
];
$html = render_client_workspace(
    $clients,
    [9 => [['id' => 21, 'title' => 'Launch <script>bad()</script>', 'stage' => 'build']], 4 => []],
    [9 => [[
        'id' => 31,
        'name' => 'Project Contact',
        'email' => 'contact@example.invalid',
        'permissions' => '["projects"]',
        'enabled' => 1,
        'password_hash' => 'CONTACT_PASSWORD_MUST_NOT_ENTER_VIEW',
        'invite_hash' => 'CONTACT_INVITE_MUST_NOT_ENTER_VIEW',
        'invite_expires' => 'CONTACT_EXPIRY_MUST_NOT_ENTER_VIEW',
        'auth_version' => 'contact-v31',
    ]], 4 => []],
    true,
    ['name' => 'Unsaved <owner>', 'email' => 'draft@example.invalid', 'active' => false],
    '/portal/invite#token=ONE_TIME_PRIVATE'
);

client_workspace_ok(str_contains($html, 'at most the latest 100 matching clients') && str_contains($html, 'newest first'), 'The page states its bounded newest-first record scope without inventing completeness.');
client_workspace_ok(str_contains($html, '<span>Clients</span></div><strong>2</strong>')
    &&str_contains($html, '<span>Active</span></div><strong>1</strong>')
    &&str_contains($html, '<span>Projects</span></div><strong>1</strong>')
    &&str_contains($html, '<span>Contacts</span></div><strong>1</strong>'), 'Summary totals come from the retained client, project, and contact fixtures.');
client_workspace_ok(str_contains($html, 'this page does not send customer email') && str_contains($html, 'Private invitation displayed once.'), 'Invitation guidance states the existing direct-share and no-email behavior.');
client_workspace_ok(str_contains($html,'<caption class="sr-only">Filtered client accounts</caption>')
    &&substr_count($html,'<th scope="col">')===5
    &&str_contains($html,'<span class="sr-only">Actions</span>')
    &&str_contains($html,'aria-label="Manage client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"'), 'The client table and repeated manage links retain explicit assistive context and a stable record identity.');
client_workspace_ok(str_contains($html, 'aria-label="Edit client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"'), 'Client edit forms have descriptive stable accessible labels.');
client_workspace_ok(str_contains($html, 'aria-label="Save client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9 and revoke old sessions"')
    &&str_contains($html, 'aria-label="Create a private invitation for client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9 (no email)"')
    &&str_contains($html, 'aria-label="Open client portal for North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"'), 'Repeated client buttons expose unique escaped accessible names tied to stable record identities.');
client_workspace_ok(!str_contains($html, '<script>') && str_contains($html, 'North &lt;script&gt;alert(1)&lt;/script&gt;') && str_contains($html, 'Launch &lt;script&gt;bad()</script>')===false && str_contains($html, 'Launch &lt;script&gt;bad()&lt;/script&gt;'), 'Client, attempt, and project values remain escaped.');
client_workspace_ok(str_contains($html, 'aria-label="Open project Launch &lt;script&gt;bad()&lt;/script&gt;, record #21 for client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"')
    &&str_contains($html, 'Open project →')
    &&str_contains($html, 'No projects are assigned to this client yet.'), 'Every project action names its project and client for assistive technology while retaining the visible action and no-project state.');
client_workspace_ok(str_contains($html, '>active</span>') && str_contains($html, '>inactive</span>') && str_contains($html, 'Invitation pending'), 'Real client and contact states remain visible.');
client_workspace_ok(substr_count($html, 'name="action" value="support_start"') === 1, 'Support access is rendered only for the active client.');
client_workspace_ok(substr_count($html, 'name="action" value="studio_invite"') === 2 && substr_count($html, 'name="action" value="studio_contact_invite"') === 1, 'Existing client and contact invitation actions remain available.');
client_workspace_ok(str_contains($html, 'value="client-v9"') && str_contains($html, 'value="contact-v31"'), 'Optimistic authorization versions remain bound to edit and invitation forms.');
client_workspace_ok(!str_contains($html, 'CLIENT_PASSWORD_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'CLIENT_INVITE_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'CLIENT_EXPIRY_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'ARCHIVED_PASSWORD_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'ARCHIVED_EXPIRY_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'CONTACT_PASSWORD_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'CONTACT_INVITE_MUST_NOT_ENTER_VIEW')
    &&!str_contains($html, 'CONTACT_EXPIRY_MUST_NOT_ENTER_VIEW')
    &&str_contains($html, 'Project Contact')&&str_contains($html, 'projects'), 'Client and contact presentation excludes stored password and invitation secrets while showing derived invitation state and real permissions.');
client_workspace_ok(str_contains($html,'aria-label="Edit contact Project Contact, record #31 for client record #9"')&&str_contains($html,'aria-label="Create a private invitation for contact Project Contact, record #31 for client record #9"'), 'Contact actions use the non-sensitive retained record identities.');
client_workspace_ok(str_contains($html,'aria-label="Save contact Project Contact, record #31 for client record #9 and revoke old sessions"')
    &&str_contains($html,'aria-label="Create a private invitation for contact Project Contact, record #31 for client record #9 (no email)"')
    &&str_contains($html,'aria-label="Create a contact for client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"'), 'Repeated contact buttons and creation controls name their retained client and contact records.');
client_workspace_ok(str_contains($html, 'Unsaved &lt;owner&gt;') && str_contains($html, 'Requested access</dt><dd>Inactive') && str_contains($html, 'id="add-client" open'), 'An unsaved client attempt remains visible and reopens the create form.');
client_workspace_ok(str_contains($html, 'ONE_TIME_PRIVATE') && !isset($_SESSION['studio_invite_link']), 'The private invitation is displayed once and removed from the session.');
$ordinary=render_client_workspace($clients,[9=>[],4=>[]],[9=>[],4=>[]]);
client_workspace_ok(str_contains($ordinary,'id="add-client">')&&!str_contains($ordinary,'id="add-client" open'), 'The ordinary page intentionally starts with the add-client disclosure closed.');
preg_match_all('~<form\b.*?</form>~s', $html, $forms);
foreach ($forms[0] as $form) {
    if (str_contains($form, 'name="action"')) client_workspace_ok(str_contains($form, 'name="csrf"'), 'Every rendered mutation form retains CSRF output.');
}

$filtered=render_client_workspace($clients,[9=>[['id'=>21,'title'=>'Launch','stage'=>'build']],4=>[]],[9=>[],4=>[]],true,null,null,['q'=>'archived','status'=>'inactive','client'=>'4']);
client_workspace_ok(str_contains($filtered,'Archived Client')&&substr_count($filtered,'data-client-card')===1
    &&str_contains($filtered,'name="q" type="search" value="archived"')
    &&str_contains($filtered,'value="inactive" selected')
    &&str_contains($filtered,'id="client-4" data-client-card open'), 'Parameterized search, account state, and focused deep links select the matching saved client.');
client_workspace_ok(str_contains($filtered, '<span>Clients</span></div><strong>2</strong>')
    &&str_contains($filtered, '<span>Active</span></div><strong>1</strong>'), 'Filtering does not repaint all-account totals as filtered totals.');

$overlong=render_client_workspace($clients,[],[],true,null,null,['q'=>str_repeat('x',121),'status'=>'owner','client'=>'-1']);
client_workspace_ok(str_contains($overlong,'No matching clients')
    &&str_contains($overlong,'name="q" type="search" value="'.str_repeat('x',120).'"')
    &&!str_contains($overlong,'data-client-card'), 'Overlong ASCII search is truncated to 120 characters while unknown state and non-digit focus values remain inert.');

$twoByteNeedle=str_repeat('é',150);$twoByteValue=str_repeat('é',120);
$twoByte=render_client_workspace([
    ['id'=>62,'name'=>$twoByteValue.' customer','email'=>'two-byte@example.invalid','active'=>1,'auth_version'=>'client-v62'],
],[],[],true,null,null,['q'=>$twoByteNeedle]);
preg_match('/name="q" type="search" value="([^"]*)"/u',$twoByte,$twoByteMatch);
client_workspace_ok(($twoByteMatch[1]??'')===$twoByteValue
    &&preg_match('//u',$twoByteMatch[1]??'')===1
    &&str_contains($twoByte,'id="client-62"'), 'Two-byte client search truncates at 120 complete UTF-8 characters and still selects the matching account.');

$threeByteNeedle=str_repeat('€',150);$threeByteValue=str_repeat('€',120);
$threeByte=render_client_workspace([
    ['id'=>63,'name'=>$threeByteValue.' customer','email'=>'three-byte@example.invalid','active'=>1,'auth_version'=>'client-v63'],
],[],[],true,null,null,['q'=>$threeByteNeedle]);
preg_match('/name="q" type="search" value="([^"]*)"/u',$threeByte,$threeByteMatch);
client_workspace_ok(($threeByteMatch[1]??'')===$threeByteValue
    &&preg_match('//u',$threeByteMatch[1]??'')===1
    &&str_contains($threeByte,'id="client-63"'), 'Three-byte client search truncates at 120 complete UTF-8 characters and still selects the matching account.');

$invalidUtf8=render_client_workspace($clients,[],[],true,null,null,['q'=>"broken\xffsearch"]);
client_workspace_ok(str_contains($invalidUtf8,'North &lt;script&gt;')&&str_contains($invalidUtf8,'Archived Client')
    &&str_contains($invalidUtf8,'name="q" type="search" value=""'), 'Invalid UTF-8 search fails closed to the bounded default list.');

foreach(["\0archived"=>'leading',"archived\0"=>'trailing',"arch\0ived"=>'embedded'] as $nulSearch=>$position){
    $nulResult=render_client_workspace($clients,[],[],true,null,null,['q'=>$nulSearch]);
    client_workspace_ok(str_contains($nulResult,'North &lt;script&gt;')&&str_contains($nulResult,'Archived Client')
        &&str_contains($nulResult,'name="q" type="search" value=""'), ucfirst($position).' NUL search is rejected before trimming or filtering.');
}

$literalClients=[
    ['id'=>12,'name'=>'Literal 50%_= customer','email'=>'literal@example.invalid','active'=>1,'auth_version'=>'client-v12'],
    ['id'=>11,'name'=>'Wildcard 50expandedZ= decoy','email'=>'wildcard@example.invalid','active'=>1,'auth_version'=>'client-v11'],
];
$literal=render_client_workspace($literalClients,[],[],true,null,null,['q'=>'50%_=']);
client_workspace_ok(str_contains($literal,'Literal 50%_= customer')&&substr_count($literal,'data-client-card')===1
    &&!str_contains($literal,'id="client-11" data-client-card'), 'Percent, underscore, and escape characters are treated as literal search text rather than matching the active wildcard-expansion decoy.');

$duplicateClients=[
    ['id'=>50,'name'=>'Same <Client>','email'=>'same-50@example.invalid','active'=>1,'auth_version'=>'client-v50'],
    ['id'=>51,'name'=>'Same <Client>','email'=>'same-51@example.invalid','active'=>1,'auth_version'=>'client-v51'],
];
$duplicateWorkspace=render_client_workspace(
    $duplicateClients,
    [50=>[['id'=>60,'title'=>'Shared <Project>','stage'=>'build']],51=>[['id'=>61,'title'=>'Shared <Project>','stage'=>'build']]],
    [50=>[['id'=>70,'name'=>'Same <Contact>','email'=>'contact-70@example.invalid','permissions'=>'[]','enabled'=>1,'invite_hash'=>null,'auth_version'=>'contact-v70']],51=>[['id'=>71,'name'=>'Same <Contact>','email'=>'contact-71@example.invalid','permissions'=>'[]','enabled'=>1,'invite_hash'=>null,'auth_version'=>'contact-v71']]]
);
client_workspace_ok(str_contains($duplicateWorkspace,'aria-label="Manage client Same &lt;Client&gt;, record #50"')&&str_contains($duplicateWorkspace,'aria-label="Manage client Same &lt;Client&gt;, record #51"')&&str_contains($duplicateWorkspace,'aria-label="Edit client Same &lt;Client&gt;, record #50"')&&str_contains($duplicateWorkspace,'aria-label="Edit client Same &lt;Client&gt;, record #51"'), 'Duplicate HTML-sensitive client names retain distinct safe manage and edit labels.');
client_workspace_ok(str_contains($duplicateWorkspace,'aria-label="Create a private invitation for client Same &lt;Client&gt;, record #50"')&&str_contains($duplicateWorkspace,'aria-label="Create a private invitation for client Same &lt;Client&gt;, record #51"'), 'Duplicate client invitation actions retain distinct safe record identities.');
client_workspace_ok(str_contains($duplicateWorkspace,'aria-label="Save client Same &lt;Client&gt;, record #50 and revoke old sessions"')
    &&str_contains($duplicateWorkspace,'aria-label="Save client Same &lt;Client&gt;, record #51 and revoke old sessions"')
    &&str_contains($duplicateWorkspace,'aria-label="Open client portal for Same &lt;Client&gt;, record #50"')
    &&str_contains($duplicateWorkspace,'aria-label="Open client portal for Same &lt;Client&gt;, record #51"'), 'Duplicate HTML-sensitive client names retain distinct accessible save and portal actions.');
client_workspace_ok(str_contains($duplicateWorkspace,'aria-label="Open project Shared &lt;Project&gt;, record #60 for client Same &lt;Client&gt;, record #50"')&&str_contains($duplicateWorkspace,'aria-label="Open project Shared &lt;Project&gt;, record #61 for client Same &lt;Client&gt;, record #51"'), 'Duplicate project titles remain distinguishable across duplicate client names.');
client_workspace_ok(str_contains($duplicateWorkspace,'aria-label="Edit contact Same &lt;Contact&gt;, record #70 for client record #50"')&&str_contains($duplicateWorkspace,'aria-label="Edit contact Same &lt;Contact&gt;, record #71 for client record #51"')&&str_contains($duplicateWorkspace,'aria-label="Create a private invitation for contact Same &lt;Contact&gt;, record #70 for client record #50"')&&str_contains($duplicateWorkspace,'aria-label="Create a private invitation for contact Same &lt;Contact&gt;, record #71 for client record #51"')&&!str_contains($duplicateWorkspace,'aria-label="Edit contact Same <Contact>'), 'Duplicate HTML-sensitive contact names retain distinct safe edit and invitation labels.');
client_workspace_ok(str_contains($duplicateWorkspace,'aria-label="Save contact Same &lt;Contact&gt;, record #70 for client record #50 and revoke old sessions"')
    &&str_contains($duplicateWorkspace,'aria-label="Save contact Same &lt;Contact&gt;, record #71 for client record #51 and revoke old sessions"')
    &&str_contains($duplicateWorkspace,'aria-label="Create a contact for client Same &lt;Client&gt;, record #50"')
    &&str_contains($duplicateWorkspace,'aria-label="Create a contact for client Same &lt;Client&gt;, record #51"'), 'Duplicate HTML-sensitive contact and client names retain distinct accessible contact mutation actions.');

$manyJobs=[];$manyContacts=[];
for($index=1;$index<=102;$index++){
    $manyJobs[]=['id'=>$index,'title'=>'Bounded project '.$index,'stage'=>'build'];
    $manyContacts[]=['id'=>$index,'name'=>'Bounded contact '.$index,'email'=>'contact-'.$index.'@example.invalid','permissions'=>'[]','enabled'=>1,'invite_hash'=>null,'auth_version'=>'contact-'.$index];
}
$bounded=render_client_workspace([$clients[0]],[9=>$manyJobs],[9=>$manyContacts]);
client_workspace_ok(substr_count($bounded,'Open project →')===100
    &&substr_count($bounded,'aria-label="Open project Bounded project ')===100
    &&str_contains($bounded,'aria-label="Open project Bounded project 1, record #1 for client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"')
    &&str_contains($bounded,'aria-label="Open project Bounded project 100, record #100 for client North &lt;script&gt;alert(1)&lt;/script&gt;, record #9"')
    &&substr_count($bounded,'name="action" value="studio_contact_invite"')===100
    &&str_contains($bounded,'100+ projects')
    &&str_contains($bounded,'Showing the newest 100 projects for this client.')
    &&str_contains($bounded,'Showing the first 100 saved contacts for this client.'), 'Per-client project and contact rendering reads one sentinel row and caps output at 100 records.');

$empty = render_client_workspace([]);
client_workspace_ok(str_contains($empty, 'No matching clients') && str_contains($empty, 'Add the first client'), 'No clients has a distinct empty state that returns to the existing create path.');
client_workspace_ok(!str_contains($empty, 'No projects are assigned') && !str_contains($empty, 'No additional contacts are saved'), 'Client-level empty states are not shown when no client exists.');

$contactsUnavailable = render_client_workspace([$clients[0]], [9 => []], [], false);
client_workspace_ok(str_contains($contactsUnavailable, 'Additional contact management is unavailable until its storage is ready.')
    &&str_contains($contactsUnavailable, '<span>Contacts</span></div><strong>—</strong>')
    &&!str_contains($contactsUnavailable, 'name="action" value="studio_contact"'), 'Unavailable contact storage is explicit without inventing a zero or exposing nonfunctional contact mutations.');

$selectorClients=[];
for($index=1;$index<=102;$index++)$selectorClients[]=[
    'id'=>$index,'name'=>'Selector client '.str_pad((string)$index,3,'0',STR_PAD_LEFT),
    'email'=>'selector-'.$index.'@example.invalid','active'=>1,'auth_version'=>'selector-v'.$index,
    'password_hash'=>'SELECTOR_PASSWORD_'.$index,'invite_hash'=>null,'invite_expires'=>null,
];
$boundedSelector=render_client_workspace($selectorClients,[],[],false);
preg_match('~<select name="client_id">(.*?)</select>~s',$boundedSelector,$selectorMatch);
$selectorOptions=$selectorMatch[1]??'';
client_workspace_ok(substr_count($selectorOptions,'<option ')===100
    &&str_contains($selectorOptions,'Selector client 001')
    &&str_contains($selectorOptions,'Selector client 100')
    &&!str_contains($selectorOptions,'Selector client 101')
    &&str_contains($boundedSelector,'More than 100 clients')
    &&str_contains($boundedSelector,'use Search clients below to narrow the choices.'), 'The standard project selector exposes only the first 100 alphabetic choices and truthfully directs administrators to the existing search filter.');
$progressSelector=render_client_workspace($selectorClients,[],[],false,null,null,[],true);
preg_match('~data-project-progress data-client-count="100" data-client-ids="([^"]*)"~',$progressSelector,$progressMatch);
$progressIds=isset($progressMatch[1])?explode(',',$progressMatch[1]):[];
client_workspace_ok(count($progressIds)===100
    &&$progressIds[0]==='1'&&$progressIds[99]==='100'
    &&!in_array('101',$progressIds,true)
    &&str_contains($progressSelector,'More than 100 active clients'), 'The progress-mode selector uses the same 100-choice sentinel bound for active clients.');

$source = file_get_contents(CWP_CODE_ROOT.'/admin/views/studio/clients.php');
client_workspace_ok(is_string($source) && str_contains($source, "ORDER BY id DESC LIMIT 100"), 'The client read model remains bounded to the latest 100 records.');
client_workspace_ok(str_contains((string)$source,"is_string(\$_GET['q']??null)")
    &&str_contains((string)$source,'!str_contains($requestedSearch,"\\0")')
    &&str_contains((string)$source,'?trim($requestedSearch)')
    &&str_contains((string)$source,"preg_match('/^.{0,120}/us',\$clientSearch,\$match)")
    &&!str_contains((string)$source,'strlen($requestedSearch)')
    &&str_contains((string)$source,"in_array(\$requestedStatus,['active','inactive'],true)")
    &&str_contains((string)$source,"strtr(\$clientSearch,['='=>'==','%'=>'=%','_'=>'=_'])")
    &&str_contains((string)$source,"(name LIKE ? ESCAPE '=' OR email LIKE ? ESCAPE '=')")
    &&str_contains((string)$source,"' WHERE '.implode(' AND ',\$clientWhere)"), 'Search and state filtering remain bounded, allowlisted, and parameterized.');
client_workspace_ok(str_contains((string)$source,"SELECT id,client_id,title,stage FROM '.table('studio_jobs').' WHERE client_id=? ORDER BY id DESC LIMIT 101")
    &&str_contains((string)$source,"SELECT id,client_id,name,email,permissions,enabled,auth_version,CASE WHEN invite_hash IS NULL THEN 0 ELSE 1 END AS invitation_pending FROM '.table('studio_contacts').' WHERE client_id=? ORDER BY id LIMIT 101")
    &&str_contains((string)$source,'array_slice($clientJobs,0,100)')
    &&str_contains((string)$source,'array_slice($clientContacts,0,100)')
    &&str_contains((string)$source,'count($clientJobs)>100')
    &&str_contains((string)$source,'count($clientContacts)>100'), 'Child reads retain explicit 100-row display bounds plus one truncation sentinel.');
client_workspace_ok(str_contains((string)$source,"SELECT COUNT(*) AS n FROM '.table('studio_clients')")
    &&str_contains((string)$source,"SELECT COUNT(*) AS n FROM '.table('studio_jobs')")
    &&str_contains((string)$source,"SELECT COUNT(*) AS n FROM '.table('studio_contacts')"), 'Workspace totals remain derived from retained records rather than placeholders.');
client_workspace_ok(!str_contains((string)$source,"SELECT * FROM '.table('studio_clients')")
    &&!str_contains((string)$source,"SELECT * FROM '.table('studio_contacts')")
    &&substr_count((string)$source,'CASE WHEN invite_hash IS NULL THEN 0 ELSE 1 END AS invitation_pending')===2
    &&!str_contains((string)$source,"['invite_hash']")
    &&!str_contains((string)$source,"['invite_expires']")
    &&!str_contains((string)$source,"['password_hash']"), 'Client and contact view models select only rendered safe columns and reduce invitation state to a boolean.');
$selectorQueries=array_values(array_filter($clientWorkspaceQueries,static fn(string $sql):bool=>str_contains($sql,'SELECT id,name FROM test_studio_clients')));
client_workspace_ok($selectorQueries!==[]
    &&array_reduce($selectorQueries,static fn(bool $bounded,string $sql):bool=>$bounded&&str_contains($sql,'ORDER BY name,id LIMIT 101'),true)
    &&substr_count((string)$source,"'SELECT id,name FROM '.table('studio_clients')")===1
    &&!str_contains((string)$source,"ORDER BY name'),'name','id')"), 'Both project-creation modes share the searched 101-row sentinel query and no unbounded selector read remains.');
client_workspace_ok(str_contains((string)$source, "admin_action('studio_client')") && str_contains((string)$source, "admin_action('studio_invite')") && str_contains((string)$source, "admin_action('studio_contact')") && str_contains((string)$source, "admin_action('studio_contact_invite')"), 'The page retains all established protected client and contact actions.');

client_workspace_ok(str_contains((string)$source, 'data-client-table role="region" aria-label="Filtered client accounts" tabindex="0"'),
    'The wide client table has a named keyboard-scroll region.');
echo json_encode(['passed' => true, 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
