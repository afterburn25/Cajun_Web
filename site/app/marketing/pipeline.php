<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/app/staff/accounts.php';
require_once CWP_CODE_ROOT.'/includes/foundation/pipeline/PipelineStage.php';
require_once CWP_CODE_ROOT.'/includes/foundation/pipeline/PipelineBoard.php';
require_once CWP_CODE_ROOT.'/database/schema/pipeline_schema.php';
require_once CWP_CODE_ROOT.'/database/migrations/pipeline_migrate.php';

use CajunWebPro\Foundation\Pipeline\PipelineBoard;
use CajunWebPro\Foundation\Pipeline\PipelineStage;

function pipeline_stage_labels(): array {
    return ['new'=>'New inquiry','contacted'=>'Consultation','qualified'=>'Qualified','proposal'=>'Proposal sent','won'=>'Won','closed'=>'Not proceeding','spam'=>'Spam'];
}

function pipeline_board(): PipelineBoard {
    static $board=null;
    if ($board===null) {
        $rules=['new'=>['contacted','spam','closed'],'contacted'=>['qualified','closed','spam'],'qualified'=>['proposal','closed'],'proposal'=>['won','closed'],'won'=>[],'closed'=>['new'],'spam'=>['new']];
        $stages=[];$position=0;
        foreach (pipeline_stage_labels() as $id=>$label) $stages[]=new PipelineStage($id,$label,$position++,$rules[$id]??[],$id==='won',in_array($id,['closed','spam'],true));
        $board=new PipelineBoard($stages,'new');
    }
    return $board;
}

function pipeline_ready(): bool { return setting('pipeline_schema_version')==='1'; }

function pipeline_setup_message(): string {
    return staff_can('staff.manage')
        ? 'Enable pipeline history under Version & database before changing an inquiry stage.'
        : 'Ask an owner to enable pipeline history before changing an inquiry stage.';
}

function pipeline_choices(string $current): array {
    $board=pipeline_board();$stage=$board->stage($current);
    $choices=[$current=>$stage?->label??$current];
    foreach ($board->allowedMoves($current) as $next) $choices[$next->id]=$next->label;
    return $choices;
}

function pipeline_history(int $leadId): array {
    if ($leadId<1 || !pipeline_ready()) return [];
    return all('SELECT h.id,h.from_stage,h.to_stage,h.actor_id,h.created_at,u.name AS actor_name FROM '.table('lead_stage_history').' h JOIN '.table('users').' u ON u.id=h.actor_id WHERE h.lead_id=? ORDER BY h.id DESC LIMIT 100',[$leadId]);
}

function pipeline_transition(int $leadId,string $to,string $notes,string $follow): void {
    if ($leadId<1 || !isset(pipeline_stage_labels()[$to])) throw new InvalidArgumentException('Choose a valid inquiry and stage.');
    if (strlen($notes)>12000) throw new InvalidArgumentException('Keep private notes within 12000 bytes.');
    if ($follow!=='' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$follow) || date('Y-m-d',strtotime($follow))!==$follow)) throw new InvalidArgumentException('Use a valid follow-up date.');
    staff_locked(fn()=>staff_transaction(function() use ($leadId,$to,$notes,$follow): void {
        if ((function_exists('support_current') && support_current()) || array_key_exists('support',$_GET)) throw new RuntimeException('Leave support before changing an inquiry.');
        $actor=admin_user();
        if (!$actor || !staff_can('website.manage',$actor)) throw new AdminCorrectiveException('Current website and inquiry permission is required.');
        if (!admin_session_matches($actor)) throw new RuntimeException('Your administrator session is no longer valid. Sign in again.');
        $lead=one('SELECT id,status FROM '.table('leads').' WHERE id=? FOR UPDATE',[$leadId]);
        if (!$lead) throw new InvalidArgumentException('Inquiry unavailable.');
        $from=(string)$lead['status'];$moved=!hash_equals($from,$to);
        if ($moved && !pipeline_board()->canTransition($from,$to)) throw new InvalidArgumentException('That inquiry cannot move from its current stage to the selected stage.');
        if ($moved && !pipeline_ready()) throw new AdminCorrectiveException(pipeline_setup_message());
        query('UPDATE '.table('leads').' SET status=?,notes=? WHERE id=?',[$to,$notes,$leadId]);
        save_setting('growth_follow_'.$leadId,$follow);
        if ($moved) query('INSERT INTO '.table('lead_stage_history').' (lead_id,from_stage,to_stage,actor_id,created_at) VALUES (?,?,?,?,?)',[$leadId,$from,$to,(int)$actor['id'],gmdate('Y-m-d H:i:s')]);
        log_event($moved?'pipeline.move':'pipeline.update','Inquiry '.$leadId.($moved?' '.$from.' -> '.$to:''));
    }));
}
