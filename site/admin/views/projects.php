<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

function admin_projects_filters(array $query): array {
    $raw=is_string($query['q']??null)?trim($query['q']):'';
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

function admin_projects_where(array $filters): array {
    $clauses=[];$params=[];
    if($filters['status']!=='all'){$clauses[]='status=?';$params[]=$filters['status'];}
    if($filters['type']==='concept')$clauses[]='COALESCE(is_demo,0)=1';
    if($filters['type']==='client')$clauses[]='COALESCE(is_demo,0)=0';
    if($filters['q']!==''){
        $clauses[]="CONCAT_WS(' ',COALESCE(title,''),COALESCE(category,''),COALESCE(summary,'')) LIKE ? ESCAPE '='";
        $params[]='%'.str_replace(['=','%','_'],['==','=%','=_'],$filters['q']).'%';
    }
    return [$clauses?' WHERE '.implode(' AND ',$clauses):'',$params];
}

function admin_projects_summary(): array {
    $row=one(
        'SELECT COUNT(*) AS total,'.
        "SUM(CASE WHEN status='published' THEN 1 ELSE 0 END) AS published,".
        "SUM(CASE WHEN status='draft' THEN 1 ELSE 0 END) AS draft,".
        'SUM(CASE WHEN COALESCE(featured,0)=1 THEN 1 ELSE 0 END) AS featured,'.
        'SUM(CASE WHEN COALESCE(is_demo,0)=1 THEN 1 ELSE 0 END) AS concepts '.
        'FROM '.table('projects')
    )?:[];
    return [
        'total'=>(int)($row['total']??0),
        'published'=>(int)($row['published']??0),
        'draft'=>(int)($row['draft']??0),
        'featured'=>(int)($row['featured']??0),
        'concepts'=>(int)($row['concepts']??0),
    ];
}

function admin_projects_page(array $filters,int $perPage=25): array {
    [$where,$params]=admin_projects_where($filters);
    $countRow=one('SELECT COUNT(*) AS n FROM '.table('projects').$where,$params)?:[];
    $filteredTotal=(int)($countRow['n']??0);
    $pages=max(1,(int)ceil($filteredTotal/$perPage));
    $page=min($filters['page'],$pages);
    $offset=($page-1)*$perPage;
    $rows=all(
        'SELECT id,title,category,status,is_demo,featured,sort_order,updated_at,media_id,cover FROM '.table('projects').$where.
        ' ORDER BY sort_order,id LIMIT '.($perPage+1).' OFFSET '.$offset,
        $params
    );
    $hasNext=count($rows)>$perPage;
    if($hasNext)$rows=array_slice($rows,0,$perPage);
    return [
        'rows'=>$rows,
        'filtered_total'=>$filteredTotal,
        'page'=>$page,
        'pages'=>$pages,
        'has_previous'=>$page>1,
        'has_next'=>$hasNext&&$page<$pages,
    ];
}

function admin_projects_url(array $filters,int $page=1): string {
    $params=[];
    if($filters['q']!=='')$params['q']=$filters['q'];
    if($filters['status']!=='all')$params['status']=$filters['status'];
    if($filters['type']!=='all')$params['type']=$filters['type'];
    if($page>1)$params['page']=$page;
    return admin_url('projects',$params);
}

function admin_projects_render(array $summary,array $result,array $filters): void {
    $total=(int)$summary['total'];$filteredTotal=(int)$result['filtered_total'];$visible=$result['rows'];$page=(int)$result['page'];$pages=(int)$result['pages'];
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
            <div><dt>Published</dt><dd><?=esc((string)$summary['published'])?></dd></div>
            <div><dt>Draft</dt><dd><?=esc((string)$summary['draft'])?></dd></div>
            <div><dt>Featured</dt><dd><?=esc((string)$summary['featured'])?></dd></div>
            <div><dt>Concepts</dt><dd><?=esc((string)$summary['concepts'])?></dd></div>
        </dl>
    </section>
    <?php if($total===0):
        admin_component_empty_state('Your portfolio starts here.','Add a project, choose genuine imagery and describe the work without inventing customer claims.',admin_url('project'),'Add a project');
        return;
    endif; ?>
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
                $id=(int)($project['id']??0);$title=trim((string)($project['title']??''));$category=trim((string)($project['category']??''));$updated=trim((string)($project['updated_at']??'')); ?>
                <tr data-project-id="<?=$id?>"><td><a class="table-project" href="<?=esc(admin_url('project',['id'=>$id]))?>" aria-label="<?=esc('Open project '.$title.', record #'.$id)?>"><img src="<?=esc(image_url($project))?>" alt="" width="70" height="44" loading="lazy"><strong><?=esc($title)?></strong></a></td><td><?=$category!==''?esc($category):'<span class="hint">Not set</span>'?></td><td><?=badge((string)($project['status']??''))?></td><td><?=!empty($project['is_demo'])?'Concept':'Client work'?><?=!empty($project['featured'])?' · Featured':''?></td><td><?=esc((string)(int)($project['sort_order']??0))?></td><td><?php if($updated!==''): ?><time datetime="<?=esc(str_replace(' ','T',$updated).'Z')?>"><?=esc($updated)?></time><?php else: ?><span class="hint">Not recorded</span><?php endif; ?></td><td><a class="row-link" href="<?=esc(admin_url('project',['id'=>$id]))?>" aria-label="<?=esc('Edit project '.$title.', record #'.$id)?>">Edit <span aria-hidden="true">↗</span></a></td></tr>
            <?php endforeach; ?></tbody></table></div>
            <?php if($pages>1): ?><nav class="pagination" aria-label="Project list pages"><span>Page <?=esc((string)$page)?> of <?=esc((string)$pages)?></span><?php if($result['has_previous']): ?><a href="<?=esc(admin_projects_url($filters,$page-1))?>">← Previous page</a><?php endif; ?><?php if($result['has_next']): ?><a href="<?=esc(admin_projects_url($filters,$page+1))?>">Next page →</a><?php endif; ?></nav><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}

$filters=admin_projects_filters($_GET);
admin_projects_render(admin_projects_summary(),admin_projects_page($filters),$filters);
