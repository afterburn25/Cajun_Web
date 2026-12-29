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
    private string $invoiceTable;

    public function __construct(private readonly PDO $db, string $prefix)
    {
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,19}$/D', $prefix)
            || $db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Plan switch storage needs a valid prefix and exception-mode MySQL connection.');
        }
        $this->table = chr(96).$prefix.'software_plan_switches'.chr(96);
        $this->invoiceTable = chr(96).$prefix.'software_plan_switch_invoices'.chr(96);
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

    /** Separate, non-payable document store. No ordinary commerce table is altered. */
    public function invoiceSchema(): string
    {
        return 'CREATE TABLE '.$this->invoiceTable.' ('
            .'switch_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,'
            .'invoice_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'attempt_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'client_id INT UNSIGNED NOT NULL,'
            .'document_json LONGTEXT NOT NULL,'
            .'document_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'UNIQUE KEY invoice_identity(invoice_id), UNIQUE KEY attempt_identity(attempt_id)'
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
        return $this->restoreRow($row, $id, $clientId);
    }

    /** Reconstruct unresolved reservations from their retained quote and payment history. */
    public function recurringHolds(int $clientId, bool $lock): array
    {
        if ($clientId < 1 || ($lock && !$this->db->inTransaction())) {
            throw new LogicException('Invalid plan reservation read.');
        }
        $stmt = $this->db->prepare('SELECT * FROM '.$this->table
            .' WHERE client_id=? AND (state IN (?,?,?) OR (state=? AND revision>2))'
            .' ORDER BY switch_id LIMIT 201'.($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$clientId, PlanSwitch::PAYMENT_PENDING, PlanSwitch::PAYMENT_REVIEW,
            PlanSwitch::PAID, PlanSwitch::ACCEPTED]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 200) {
            throw new RuntimeException('Plan switch history requires separate owner review.');
        }
        $holds = [];
        foreach ($rows as $row) {
            $switch = $this->restoreRow($row, $row['switch_id'], $clientId);
            if ($switch->target['cadence'] !== 'once') {
                $holds[] = $switch;
            }
        }
        return $holds;
    }

    /**
     * Used during an owner-locked catalog identity edit. Include all terminal
     * states and both ends of each quote. Verify bounded pages against the
     * same checkpoints as an individual read, including held invoice records.
     */
    public function referencesProduct(int $productId, string $sku): bool
    {
        if (!$this->db->inTransaction() || $productId < 1 || $sku === '') {
            throw new LogicException('Product lookup requires a catalog transaction and identity.');
        }
        $cursor = null;
        do {
            $sql = 'SELECT * FROM '.$this->table.($cursor === null ? '' : ' WHERE switch_id>?')
                .' ORDER BY switch_id LIMIT 32';
            $stmt = $this->db->prepare($sql);
            $stmt->execute($cursor === null ? [] : [$cursor]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cursor = $row['switch_id'];
                $switch = $this->restoreRow($row, $cursor, (int)$row['client_id']);
                foreach ([$switch->source, $switch->target] as $item) {
                    if ($item['product_id'] === $productId || $item['sku'] === $sku) {
                        return true;
                    }
                }
            }
        } while (count($rows) === 32);
        return false;
    }

    private function restoreRow(array $row, string $id, int $clientId): PlanSwitch
    {
        $quote = json_decode($row['quote_json'],true,32,JSON_THROW_ON_ERROR);
        $history = json_decode($row['history_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($quote) || !is_array($history) || count($history) < 1
            || count($history) > self::MAX_EVENTS || count($history) !== (int)$row['revision']
            || ($quote['id'] ?? null) !== $id || ($quote['client_id'] ?? null) !== $clientId) {
            throw new RuntimeException('Plan switch stored identity or revision is inconsistent.');
        }
        $switch = PlanSwitchReplay::restore($quote,$history,[
            'quote_hash'=>$row['quote_hash'],'history_hash'=>$row['history_hash'],'state'=>$row['state'],
        ]);
        if ($switch->paymentHeldInvoice() !== null) {
            $this->verifyHeldInvoice($switch);
        }
        return $switch;
    }

    /** Cross-check exact journal document and persisted row, including recovery after later transitions. */
    public function verifyHeldInvoice(PlanSwitch $switch): ?array
    {
        $expected = $switch->paymentHeldInvoice();
        $stmt = $this->db->prepare('SELECT * FROM '.$this->invoiceTable.' WHERE switch_id=?'
            .($this->db->inTransaction()?' FOR UPDATE':''));
        $stmt->execute([$switch->id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($expected === null && $row === false) { return null; }
        if ($expected === null || $row === false
            || $row['switch_id'] !== $switch->id
            || (int)$row['client_id'] !== $switch->clientId
            || !hash_equals($expected['invoice_id'],(string)$row['invoice_id'])
            || !hash_equals($expected['attempt_id'],(string)$row['attempt_id'])
            || !hash_equals($expected['sha256'],(string)$row['document_hash'])
            || !hash_equals(self::json($expected),(string)$row['document_json'])) {
            throw new RuntimeException('Held plan switch invoice differs from the retained journal; preserve and review it.');
        }
        return $expected;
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
        $invoice = $next->paymentHeldInvoice();
        $newInvoice = $invoice !== null && $current->paymentHeldInvoice() === null;
        if ($newInvoice && !$this->db->inTransaction()) {
            throw new LogicException('Held invoice binding requires an active transaction.');
        }
        if ($newInvoice) {
            // A caller that catches an error must not be able to commit one
            // side of the invoice/journal pair. Keep its enclosing transaction.
            $this->db->exec('SAVEPOINT cwp_ps_invoice_bind');
        }
        try {
            if ($newInvoice) {
                if ($this->verifyHeldInvoice($current) !== null) {
                    throw new RuntimeException('Held invoice already exists.');
                }
                $insert = $this->db->prepare('INSERT INTO '.$this->invoiceTable
                    .' (switch_id,invoice_id,attempt_id,client_id,document_json,document_hash) VALUES (?,?,?,?,?,?)');
                $insert->execute([$next->id,$invoice['invoice_id'],$invoice['attempt_id'],$next->clientId,
                    self::json($invoice),$invoice['sha256']]);
                $this->verifyHeldInvoice($next);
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
        } catch (\Throwable $error) {
            if ($newInvoice) {
                $this->db->exec('ROLLBACK TO SAVEPOINT cwp_ps_invoice_bind');
                $this->db->exec('RELEASE SAVEPOINT cwp_ps_invoice_bind');
            }
            throw $error;
        }
        if ($newInvoice) {
            $this->db->exec('RELEASE SAVEPOINT cwp_ps_invoice_bind');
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
