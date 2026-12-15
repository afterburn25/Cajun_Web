<?php
declare(strict_types=1);

namespace CajunWebPro\Foundation\Software;

if (PHP_SAPI !== 'cli' && !defined('CWP_BOOT')) { http_response_code(404); exit; }

use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;

require_once __DIR__.'/PlanSwitch.php';
require_once __DIR__.'/PlanSwitchReplay.php';

/**
 * Unrouted storage primitive. The caller must independently authenticate the
 * owner/customer and bind the real predecessor, target, consent and evidence.
 * No payment, entitlement, setup, or other external action is executed here.
 */
final class PlanSwitchStore
{
    private const MAX_EVENTS = 256;
    private string $table;

    public function __construct(private readonly PDO $db, string $prefix)
    {
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,19}$/D', $prefix)
            || $db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Plan switch storage needs a valid prefix and exception-mode MySQL connection.');
        }
        $this->table = chr(96).$prefix.'software_plan_switches'.chr(96);
    }

    /** Explicit additive DDL; only an independently authorized setup may execute it. */
    public function schema(): string
    {
        return 'CREATE TABLE '.$this->table.' ('
            .'switch_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,'
            .'client_id INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL,'
            .'quote_json LONGTEXT NOT NULL, history_json LONGTEXT NOT NULL,'
            .'quote_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'history_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'state VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'INDEX client_lookup(client_id,switch_id)'
            .') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    }

    public function create(PlanSwitch $switch): int
    {
        $snapshot = $this->verifiedSnapshot($switch);
        if (count($snapshot['history']) !== 1 || $switch->state() !== PlanSwitch::QUOTED) {
            throw new LogicException('Only an initial quoted switch can be created.');
        }
        $stmt = $this->db->prepare('INSERT INTO '.$this->table
            .' (switch_id,client_id,revision,quote_json,history_json,quote_hash,history_hash,state)'
            .' VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$switch->id,$switch->clientId,1,self::json($snapshot['quote']),
            self::json($snapshot['history']),$snapshot['checkpoint']['quote_hash'],
            $snapshot['checkpoint']['history_hash'],$snapshot['checkpoint']['state']]);
        return 1;
    }

    /** A caller-supplied client scope is not authentication. */
    public function load(string $id, int $clientId): ?PlanSwitch
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}\z/', $id) || $clientId < 1) {
            throw new InvalidArgumentException('Invalid plan switch storage identity.');
        }
        $stmt = $this->db->prepare('SELECT * FROM '.$this->table.' WHERE switch_id=? AND client_id=?');
        $stmt->execute([$id,$clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) { return null; }
        $quote = json_decode($row['quote_json'],true,32,JSON_THROW_ON_ERROR);
        $history = json_decode($row['history_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($quote) || !is_array($history) || count($history) < 1
            || count($history) > self::MAX_EVENTS || count($history) !== (int)$row['revision']
            || ($quote['id'] ?? null) !== $id || ($quote['client_id'] ?? null) !== $clientId) {
            throw new RuntimeException('Plan switch stored identity or revision is inconsistent.');
        }
        return PlanSwitchReplay::restore($quote,$history,[
            'quote_hash'=>$row['quote_hash'],'history_hash'=>$row['history_hash'],'state'=>$row['state'],
        ]);
    }

    /**
     * Atomically append exactly one valid transition. The revision and old
     * checkpoint form the optimistic concurrency fence; a stale writer cannot
     * replace any accepted history. No retry is implicit.
     */
    public function append(int $expectedRevision, PlanSwitch $next): int
    {
        if ($expectedRevision < 1 || $expectedRevision >= self::MAX_EVENTS) {
            throw new InvalidArgumentException('Invalid plan switch expected revision.');
        }
        $candidate = $this->verifiedSnapshot($next);
        if (count($candidate['history']) !== $expectedRevision+1) {
            throw new LogicException('Exactly one plan switch transition must be appended.');
        }
        $current = $this->load($next->id,$next->clientId);
        if ($current === null) { throw new RuntimeException('Plan switch is unavailable.'); }
        $prior = PlanSwitchReplay::snapshot($current);
        if (count($prior['history']) !== $expectedRevision
            || $prior['quote'] !== $candidate['quote']
            || $prior['history'] !== array_slice($candidate['history'],0,$expectedRevision)) {
            throw new RuntimeException('Plan switch history changed; reload and review.');
        }
        $stmt = $this->db->prepare('UPDATE '.$this->table
            .' SET revision=?,history_json=?,history_hash=?,state=?'
            .' WHERE switch_id=? AND client_id=? AND revision=? AND quote_hash=? AND history_hash=? AND state=?');
        $stmt->execute([$expectedRevision+1,self::json($candidate['history']),
            $candidate['checkpoint']['history_hash'],$candidate['checkpoint']['state'],
            $next->id,$next->clientId,$expectedRevision,$prior['checkpoint']['quote_hash'],
            $prior['checkpoint']['history_hash'],$prior['checkpoint']['state']]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Plan switch history changed; reload and review.');
        }
        return $expectedRevision+1;
    }

    private function verifiedSnapshot(PlanSwitch $switch): array
    {
        $snapshot = PlanSwitchReplay::snapshot($switch);
        if (count($snapshot['history']) > self::MAX_EVENTS || strlen(self::json($snapshot)) > 1048576) {
            throw new InvalidArgumentException('Plan switch history exceeds the storage limit.');
        }
        PlanSwitchReplay::restore($snapshot['quote'],$snapshot['history'],$snapshot['checkpoint']);
        return $snapshot;
    }

    private static function json(array $value): string
    {
        return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }
}
