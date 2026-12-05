<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

function admin_projects_filters(array $query): array {
    $raw=is_string($query['q']??null)?trim($query['q']):'';
    if(strlen($raw)>400)$raw=substr($raw,0,400);
    if($raw!==''&&preg_match('//u',$raw)!==1)$raw='';
    if($raw!==''&&preg_match('/^.{0,100}/us',$raw,$match)===1)$raw=$match[0];
    $status=is_string($query['status']??null)?$query['status']:'all';
    if(!in_array($status,['all','draft','published'],true))$status='all';
    $type=is_string($query['type']??null)?$query['type']:'all';
    if(!in_array($type,['all','client','concept'],true))$type='all';
    $pageRaw=is_string($query['page']??null)?$query['page']:'';
    $page=$pageRaw!==''&&ctype_digit($pageRaw)?(int)$pageRaw:1;
    return ['q'=>$raw,'status'=>$status,'type'=>$type,'page'=>max(1,min(100000,$page))];
}

function admin_projects_filtered(array $projects,array $filters): array {
    return array_values(array_filter($projects,static function(array $project)use($filters):bool{
        if($filters['status']!=='all'&&(string)($project['status']??'')!==$filters['status'])return false;
        $concept=!empty($project['is_demo']);
        if($filters['type']==='concept'&&!$concept)return false;
        if($filters['type']==='client'&&$concept)return false;
        if($filters['q']!==''){
            $haystack=implode(' ',[(string)($project['title']??''),(string)($project['category']??''),(string)($project['summary']??'')]);
            if(stripos($haystack,$filters['q'])===false)return false;
        }
        return true;
    }));
}

function admin_projects_url(array $filters,int $page=1): string {
    $params=[];
    if($filters['q']!=='')$params['q']=$filters['q'];
    if($filters['status']!=='all')$params['status']=$filters['status'];
    if($filters['type']!=='all')$params['type']=$filters['type'];
    if($page>1)$params['page']=$page;
    return admin_url('projects',$params);
}

function admin_projects_render(array $projects,array $filters): void {
    $total=count($projects);
    $published=count(array_filter($projects,static fn(array $project):bool=>(string)($project['status']??'')==='published'));
    $draft=count(array_filter($projects,static fn(array $project):bool=>(string)($project['status']??'')==='draft'));
    $featured=count(array_filter($projects,static fn(array $project):bool=>!empty($project['featured'])));
    ?>
    <div class="admin-toolbar">
        <div>
            <p class="admin-intro">Organize the public portfolio, review publication state, and open a project to edit its story, imagery and homepage placement.</p>
            <?php admin_component_help('Portfolio publication','Only published projects appear in the public portfolio. Featured placement and ordering are saved on each project; this page does not publish, delete or message anyone.',['effect'=>'Filters change only this administration list. Open a project to make and review an actual content change.','consequence'=>'Concept projects must remain clearly identified and must not be presented as customer work.']); ?>
        </div>
        <a class="btn gold small" href="<?=esc(admin_url('project'))?>">Add project <span aria-hidden="true">+</span></a>
    </div>
    <section class="admin-summary-panel" aria-labelledby="portfolio-summary-title">
        <div class="card-header"><div><h2 id="portfolio-summary-title">Portfolio summary</h2><p class="hint">Counts reflect the complete retained portfolio before list filters are applied.</p></div><span class="chip"><?=esc((string)$total)?> TOTAL</span></div>
        <dl class="lead-facts">
            <div><dt>Published</dt><dd><?=esc((string)$published)?></dd></div>
            <div><dt>Draft</dt><dd><?=esc((string)$draft)?></dd></div>
            <div><dt>Featured</dt><dd><?=esc((string)$featured)?></dd></div>
            <div><dt>Concepts</dt><dd><?=esc((string)count(array_filter($projects,static fn(array $project):bool=>!empty($project['is_demo']))))?></dd></div>
        </dl>
    </section>
    <?php if(!$projects):
        admin_component_empty_state('Your portfolio starts here.','Add a project, choose genuine imagery and describe the work without inventing customer claims.',admin_url('project'),'Add a project');
        return;
    endif;
    $filtered=admin_projects_filtered($projects,$filters);
    $filteredTotal=count($filtered);$perPage=25;$pages=max(1,(int)ceil($filteredTotal/$perPage));$page=min($filters['page'],$pages);
    $visible=array_slice($filtered,($page-1)*$perPage,$perPage);
    ?>
    <section class="admin-card" aria-labelledby="portfolio-library-title">
        <div class="card-header"><div><h2 id="portfolio-library-title">Project library</h2><p class="hint"><?=esc((string)$filteredTotal)?> of <?=esc((string)$total)?> projects match this view.</p></div><?php admin_component_help('Project list filters','Searches the retained title, category and summary. Status and type filters do not change project records or public visibility.'); ?></div>
        <form class="filter-form" method="get" action="<?=esc(admin_url('projects'))?>">
            <input type="hidden" name="view" value="projects">
            <label>Search projects<input type="search" name="q" maxlength="100" value="<?=esc($filters['q'])?>" placeholder="Title, category or summary"></label>
            <label>Status<select name="status"><option value="all"<?=$filters['status']==='all'?' selected':''?>>All statuses</option><option value="published"<?=$filters['status']==='published'?' selected':''?>>Published</option><option value="draft"<?=$filters['status']==='draft'?' selected':''?>>Draft</option></select></label>
            <label>Type<select name="type"><option value="all"<?=$filters['type']==='all'?' selected':''?>>All types</option><option value="client"<?=$filters['type']==='client'?' selected':''?>>Client work</option><option value="concept"<?=$filters['type']==='concept'?' selected':''?>>Concept</option></select></label>
            <button class="btn outline small" type="submit">Apply filters</button>
        </form>
        <?php if(!$visible):
            admin_component_empty_state('No projects match these filters.','Clear the current search and filters to return to the complete portfolio list.',admin_url('projects'),'Clear filters');
        else: ?>
            <div class="table-wrap"><table><caption class="sr-only">Website portfolio projects</caption><thead><tr><th scope="col">Project</th><th scope="col">Category</th><th scope="col">Status</th><th scope="col">Type</th><th scope="col">Order</th><th scope="col">Updated (UTC)</th><th scope="col">Action</th></tr></thead><tbody><?php foreach($visible as $project):
                $id=(int)($project['id']??0);$category=trim((string)($project['category']??''));$updated=trim((string)($project['updated_at']??'')); ?>
                <tr data-project-id="<?=$id?>"><td><a class="table-project" href="<?=esc(admin_url('project',['id'=>$id]))?>"><img src="<?=esc(image_url($project))?>" alt="" width="70" height="44" loading="lazy"><strong><?=esc((string)($project['title']??''))?></strong></a></td><td><?=$category!==''?esc($category):'<span class="hint">Not set</span>'?></td><td><?=badge((string)($project['status']??''))?></td><td><?=!empty($project['is_demo'])?'Concept':'Client work'?><?=!empty($project['featured'])?' · Featured':''?></td><td><?=esc((string)(int)($project['sort_order']??0))?></td><td><?php if($updated!==''): ?><time datetime="<?=esc(str_replace(' ','T',$updated).'Z')?>"><?=esc($updated)?></time><?php else: ?><span class="hint">Not recorded</span><?php endif; ?></td><td><a class="row-link" href="<?=esc(admin_url('project',['id'=>$id]))?>">Edit <span aria-hidden="true">↗</span></a></td></tr>
            <?php endforeach; ?></tbody></table></div>
            <?php if($pages>1): ?><nav class="pagination" aria-label="Project list pages"><span>Page <?=esc((string)$page)?> of <?=esc((string)$pages)?></span><?php if($page>1): ?><a href="<?=esc(admin_projects_url($filters,$page-1))?>">← Previous page</a><?php endif; ?><?php if($page<$pages): ?><a href="<?=esc(admin_projects_url($filters,$page+1))?>">Next page →</a><?php endif; ?></nav><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}

$projects=all('SELECT * FROM '.table('projects').' ORDER BY sort_order,id');
admin_projects_render($projects,admin_projects_filters($_GET));
