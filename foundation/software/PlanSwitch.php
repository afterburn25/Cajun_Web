<?php
declare(strict_types=1);

namespace CajunWebPro\Foundation\Software;

if (PHP_SAPI !== 'cli' && !defined('CWP_BOOT')) { http_response_code(404); exit; }

use InvalidArgumentException;
use LogicException;

/**
 * One immutable, policy-explicit software plan-change quote.
 *
 * This model deliberately does not choose a commercial policy. The owner must
 * bind the effective instant, retained overlap, proration charge, credit and
 * policy digest before the customer can consent. Payment uncertainty remains
 * reviewable, and a perpetual predecessor can never be surrendered by this
 * workflow. Persistence, gateway calls and entitlement mutation belong to the
 * installed application coordinator; this class supplies the fail-closed
 * transition contract they must preserve.
 */
final class PlanSwitch
{
    public const QUOTED = 'quoted';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';
    public const CANCELLED = 'cancelled';
    public const PAYMENT_PENDING = 'payment-pending';
    public const PAYMENT_REVIEW = 'payment-review';
    public const PAYMENT_REFUSED = 'payment-refused';
    public const PAID = 'paid';
    public const APPLIED = 'applied';

    private const CADENCES = ['once', 'month', 'year'];
    private const PRORATION = ['none', 'charge', 'credit', 'charge-and-credit'];
    private const INSTANT = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})Z\z/';
    private const HASH = '/^[a-f0-9]{64}\z/';

    private string $state = self::QUOTED;
    private int $lastAt;
    private ?array $consent = null;
    private ?array $paymentEvidence = null;
    private ?array $executionEvidence = null;

    /** @var list<array{at:string,actor:string,action:string,state:string,evidence:?string}> */
    private array $history = [];

    private function __construct(
        public readonly string $id,
        public readonly int $clientId,
        public readonly array $source,
        public readonly array $target,
        public readonly array $policy,
        public readonly string $createdAt,
    ) {
    }

    /**
     * @param array{license_id:int,product_id:int,sku:string,cadence:string,paid_through:?string,perpetual:bool} $source
     * @param array{product_id:int,sku:string,cadence:string,policy_revision:int,amount_cents:int,currency:string} $target
     * @param array{effective_at:string,overlap_until:?string,proration:string,proration_charge_cents:int,credit_cents:int,policy_hash:string,retain_source_access:bool} $policy
     */
    public static function quote(
        string $id,
        int $clientId,
        array $source,
        array $target,
        array $policy,
        string $owner,
        string $createdAt,
    ): self {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}\z/', $id)) {
            throw new InvalidArgumentException('Plan switch identity is invalid.');
        }
        if ($clientId < 1 || trim($owner) === '') {
            throw new InvalidArgumentException('Plan switch needs an exact client and owner actor.');
        }
        self::exactKeys($source, ['license_id', 'product_id', 'sku', 'cadence', 'paid_through', 'perpetual'], 'source');
        self::exactKeys($target, ['product_id', 'sku', 'cadence', 'policy_revision', 'amount_cents', 'currency'], 'target');
        self::exactKeys($policy, [
            'effective_at', 'overlap_until', 'proration', 'proration_charge_cents',
            'credit_cents', 'policy_hash', 'retain_source_access',
        ], 'policy');

        foreach (['license_id', 'product_id'] as $field) {
            if (!is_int($source[$field]) || $source[$field] < 1) {
                throw new InvalidArgumentException('Plan switch source identity is invalid.');
            }
        }
        if (!is_int($target['product_id']) || $target['product_id'] < 1
            || !is_int($target['policy_revision']) || $target['policy_revision'] < 1
            || !is_int($target['amount_cents']) || $target['amount_cents'] < 1) {
            throw new InvalidArgumentException('Plan switch target identity, policy or price is invalid.');
        }
        foreach ([['source', $source['sku']], ['target', $target['sku']]] as [$label, $sku]) {
            if (!is_string($sku) || !preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}\z/', $sku)) {
                throw new InvalidArgumentException('Plan switch ' . $label . ' SKU is invalid.');
            }
        }
        if (!is_string($source['cadence']) || !in_array($source['cadence'], self::CADENCES, true)
            || !is_string($target['cadence']) || !in_array($target['cadence'], self::CADENCES, true)) {
            throw new InvalidArgumentException('Plan switch cadence is invalid.');
        }
        if ($source['product_id'] === $target['product_id'] || hash_equals($source['sku'], $target['sku'])) {
            throw new InvalidArgumentException('Plan switch target must be a distinct product variant.');
        }
        if (!is_string($target['currency']) || !preg_match('/^[A-Z]{3}\z/', $target['currency'])) {
            throw new InvalidArgumentException('Plan switch currency is invalid.');
        }
        if (!is_bool($source['perpetual']) || !is_bool($policy['retain_source_access'])
            || !is_int($policy['proration_charge_cents']) || $policy['proration_charge_cents'] < 0
            || !is_int($policy['credit_cents']) || $policy['credit_cents'] < 0
            || !is_string($policy['proration']) || !in_array($policy['proration'], self::PRORATION, true)
            || !is_string($policy['policy_hash']) || !preg_match(self::HASH, $policy['policy_hash'])) {
            throw new InvalidArgumentException('Plan switch commercial policy is invalid.');
        }

        $created = self::instant($createdAt);
        $effective = self::instant((string) $policy['effective_at']);
        if ($effective <= $created) {
            throw new InvalidArgumentException('Plan switch effective time must be after quote creation.');
        }
        $overlap = $policy['overlap_until'] === null ? null : self::instant((string) $policy['overlap_until']);
        $paidThrough = $source['paid_through'] === null ? null : self::instant((string) $source['paid_through']);

        if ($source['cadence'] === 'once') {
            if ($source['perpetual'] !== true || $source['paid_through'] !== null
                || $policy['retain_source_access'] !== true || $policy['overlap_until'] !== null) {
                throw new InvalidArgumentException('A perpetual predecessor must remain retained without a finite overlap cutoff.');
            }
        } else {
            if ($source['perpetual'] !== false || $paidThrough === null || $paidThrough <= $created
                || $overlap === null || $overlap < $paidThrough || $overlap < $effective) {
                throw new InvalidArgumentException('A recurring predecessor must retain all paid-through access and explicit overlap.');
            }
        }
        self::assertProration(
            $policy['proration'],
            $policy['proration_charge_cents'],
            $policy['credit_cents']
        );

        // Hash the contract's schema order, not caller-specific PHP array order.
        $source = self::ordered($source, ['license_id', 'product_id', 'sku', 'cadence', 'paid_through', 'perpetual']);
        $target = self::ordered($target, ['product_id', 'sku', 'cadence', 'policy_revision', 'amount_cents', 'currency']);
        $policy = self::ordered($policy, [
            'effective_at', 'overlap_until', 'proration', 'proration_charge_cents',
            'credit_cents', 'policy_hash', 'retain_source_access',
        ]);

        $switch = new self($id, $clientId, $source, $target, $policy, $createdAt);
        $switch->lastAt = $created;
        $switch->record($owner, 'quote', $createdAt, $switch->quoteHash());
        return $switch;
    }

    public function quoteHash(): string
    {
        return hash('sha256', json_encode([
            'schema' => 'cwp-software-plan-switch-quote-v1',
            'id' => $this->id,
            'client_id' => $this->clientId,
            'source' => $this->source,
            'target' => $this->target,
            'policy' => $this->policy,
            'created_at' => $this->createdAt,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public function accept(int $clientId, string $quoteHash, string $at): self
    {
        if ($this->state !== self::QUOTED || $this->consent !== null) {
            throw new LogicException('Only one decision may be recorded for a quoted plan switch.');
        }
        if ($clientId !== $this->clientId || !preg_match(self::HASH, $quoteHash)
            || !hash_equals($this->quoteHash(), $quoteHash)) {
            throw new InvalidArgumentException('Plan switch consent is not bound to this client and quote.');
        }
        $this->advance($at);
        $this->consent = ['client_id' => $clientId, 'quote_hash' => $quoteHash, 'at' => $at];
        $this->state = self::ACCEPTED;
        $this->record('client:' . $clientId, 'accept', $at, $quoteHash);
        return $this;
    }

    public function decline(int $clientId, string $quoteHash, string $at): self
    {
        if ($this->state !== self::QUOTED) {
            throw new LogicException('Only a quoted plan switch may be declined.');
        }
        if ($clientId !== $this->clientId || !preg_match(self::HASH, $quoteHash)
            || !hash_equals($this->quoteHash(), $quoteHash)) {
            throw new InvalidArgumentException('Plan switch decline is not bound to this client and quote.');
        }
        $this->transition(self::DECLINED, 'client:' . $clientId, 'decline', $at, $quoteHash);
        return $this;
    }

    public function cancel(string $owner, string $at): self
    {
        if (!in_array($this->state, [self::QUOTED, self::ACCEPTED], true)) {
            throw new LogicException('A plan switch cannot be cancelled after payment may have begun.');
        }
        $this->transition(self::CANCELLED, $owner, 'cancel', $at, null);
        return $this;
    }

    public function beginPayment(string $actor, string $at): self
    {
        if ($this->state !== self::ACCEPTED || $this->consent === null
            || !hash_equals($this->quoteHash(), (string) $this->consent['quote_hash'])) {
            throw new LogicException('Exact customer consent is required before target payment.');
        }
        $this->transition(self::PAYMENT_PENDING, $actor, 'begin-payment', $at, null);
        return $this;
    }

    public function recordPayment(string $outcome, string $evidenceHash, string $actor, string $at): self
    {
        if ($this->state !== self::PAYMENT_PENDING) {
            throw new LogicException('Only an in-flight plan-switch payment may record an outcome.');
        }
        if (!in_array($outcome, ['paid', 'refused', 'unknown'], true)
            || !preg_match(self::HASH, $evidenceHash)) {
            throw new InvalidArgumentException('Plan switch payment evidence is invalid.');
        }
        self::actor($actor);
        $target = match ($outcome) {
            'paid' => self::PAID,
            'refused' => self::PAYMENT_REFUSED,
            'unknown' => self::PAYMENT_REVIEW,
        };
        $this->advance($at);
        $this->paymentEvidence = ['outcome' => $outcome, 'sha256' => $evidenceHash, 'at' => $at];
        $this->state = $target;
        $this->record($actor, 'payment-' . $outcome, $at, $evidenceHash);
        return $this;
    }

    /** Resolve only after independent readback; false returns to accepted, never auto-retries. */
    public function resolvePayment(bool $paid, string $evidenceHash, string $actor, string $at): self
    {
        if ($this->state !== self::PAYMENT_REVIEW || !preg_match(self::HASH, $evidenceHash)) {
            throw new LogicException('Only an uncertain payment with exact readback evidence may be resolved.');
        }
        self::actor($actor);
        $this->advance($at);
        $this->paymentEvidence = [
            'outcome' => $paid ? 'paid-after-review' : 'not-paid-after-review',
            'sha256' => $evidenceHash,
            'at' => $at,
        ];
        $this->state = $paid ? self::PAID : self::ACCEPTED;
        $this->record($actor, $paid ? 'resolve-paid' : 'resolve-not-paid', $at, $evidenceHash);
        return $this;
    }

    /** Record completion only after the exact paid quote reaches its agreed effective instant. */
    public function apply(string $executionHash, string $actor, string $at): self
    {
        if ($this->state !== self::PAID || !preg_match(self::HASH, $executionHash)) {
            throw new LogicException('A plan switch requires verified target payment and execution evidence.');
        }
        self::actor($actor);
        $timestamp = self::instant($at);
        if ($timestamp < self::instant((string) $this->policy['effective_at'])) {
            throw new InvalidArgumentException('Plan switch cannot apply before the agreed effective instant.');
        }
        $this->advanceTimestamp($timestamp);
        $this->executionEvidence = ['sha256' => $executionHash, 'at' => $at];
        $this->state = self::APPLIED;
        $this->record($actor, 'apply', $at, $executionHash);
        return $this;
    }

    /**
     * Versioned persistence representation. Revision one is the quote event.
     * No gateway or entitlement effects are performed when exporting or restoring.
     */
    public function persistenceSnapshot(): array
    {
        return [
            'schema' => 'cwp-software-plan-switch-snapshot-v1',
            'id' => $this->id,
            'client_id' => $this->clientId,
            'source' => $this->source,
            'target' => $this->target,
            'policy' => $this->policy,
            'created_at' => $this->createdAt,
            'quote_hash' => $this->quoteHash(),
            'revision' => count($this->history),
            'state' => $this->state,
            'history' => $this->history,
        ];
    }

    /**
     * Reconstruct from a trusted storage record by replaying the transition contract.
     *
     * Expected identity, revision and hash must come from the authorized, locked
     * database row, not an untrusted request or from the snapshot being validated.
     * This is structural validation, not authentication of gateway evidence.
     * The storage coordinator must enforce atomic append, access and concurrency.
     */
    public static function restoreSnapshot(
        array $snapshot,
        string $expectedId,
        int $expectedClientId,
        int $expectedRevision,
        string $expectedQuoteHash,
    ): self {
        self::exactKeys($snapshot, [
            'schema', 'id', 'client_id', 'source', 'target', 'policy',
            'created_at', 'quote_hash', 'revision', 'state', 'history',
        ], 'snapshot');
        if ($snapshot['schema'] !== 'cwp-software-plan-switch-snapshot-v1'
            || $snapshot['id'] !== $expectedId || $snapshot['client_id'] !== $expectedClientId
            || $expectedRevision < 1 || $snapshot['revision'] !== $expectedRevision
            || !is_string($snapshot['quote_hash']) || !preg_match(self::HASH, $expectedQuoteHash)
            || !hash_equals($expectedQuoteHash, $snapshot['quote_hash'])
            || !is_array($snapshot['source']) || !is_array($snapshot['target'])
            || !is_array($snapshot['policy']) || !is_string($snapshot['created_at'])
            || !is_string($snapshot['state']) || !is_array($snapshot['history'])
            || !array_is_list($snapshot['history']) || count($snapshot['history']) !== $expectedRevision) {
            throw new InvalidArgumentException('Plan switch snapshot identity, revision or shape is invalid.');
        }

        $events = [];
        foreach ($snapshot['history'] as $event) {
            if (!is_array($event)) {
                throw new InvalidArgumentException('Plan switch snapshot event is invalid.');
            }
            $keys = ['at', 'actor', 'action', 'state', 'evidence'];
            self::exactKeys($event, $keys, 'snapshot event');
            foreach (['at', 'actor', 'action', 'state'] as $field) {
                if (!is_string($event[$field])) {
                    throw new InvalidArgumentException('Plan switch snapshot event field is invalid.');
                }
            }
            if ($event['evidence'] !== null && (!is_string($event['evidence'])
                || !preg_match(self::HASH, $event['evidence']))) {
                throw new InvalidArgumentException('Plan switch snapshot event evidence is invalid.');
            }
            $events[] = self::ordered($event, $keys);
        }

        $switch = self::quote(
            $expectedId, $expectedClientId, $snapshot['source'], $snapshot['target'],
            $snapshot['policy'], $events[0]['actor'], $snapshot['created_at']
        );
        if (!hash_equals($expectedQuoteHash, $switch->quoteHash()) || $switch->history[0] !== $events[0]) {
            throw new InvalidArgumentException('Plan switch snapshot quote does not match its stored identity.');
        }

        foreach ($events as $index => $event) {
            if ($index === 0) {
                continue;
            }
            $actor = $event['actor'];
            $at = $event['at'];
            $evidence = $event['evidence'];
            // Reuse the only valid transitions. Do not hydrate mutable state directly.
            match ($event['action']) {
                'accept' => $switch->accept($expectedClientId, $evidence ?? '', $at),
                'decline' => $switch->decline($expectedClientId, $evidence ?? '', $at),
                'cancel' => $switch->cancel($actor, $at),
                'begin-payment' => $switch->beginPayment($actor, $at),
                'payment-paid' => $switch->recordPayment('paid', $evidence ?? '', $actor, $at),
                'payment-refused' => $switch->recordPayment('refused', $evidence ?? '', $actor, $at),
                'payment-unknown' => $switch->recordPayment('unknown', $evidence ?? '', $actor, $at),
                'resolve-paid' => $switch->resolvePayment(true, $evidence ?? '', $actor, $at),
                'resolve-not-paid' => $switch->resolvePayment(false, $evidence ?? '', $actor, $at),
                'apply' => $switch->apply($evidence ?? '', $actor, $at),
                default => throw new InvalidArgumentException('Plan switch snapshot action is unknown.'),
            };
            if ($switch->history[$index] !== $event) {
                throw new InvalidArgumentException('Plan switch snapshot event does not match replay.');
            }
        }
        if ($switch->state !== $snapshot['state']) {
            throw new InvalidArgumentException('Plan switch snapshot state does not match replay.');
        }
        return $switch;
    }

    public function state(): string { return $this->state; }
    public function consent(): ?array { return $this->consent; }
    public function paymentEvidence(): ?array { return $this->paymentEvidence; }
    public function executionEvidence(): ?array { return $this->executionEvidence; }

    /** @return list<array{at:string,actor:string,action:string,state:string,evidence:?string}> */
    public function history(): array { return $this->history; }

    private static function exactKeys(array $value, array $keys, string $label): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($keys);
        if ($actual !== $keys) {
            throw new InvalidArgumentException('Plan switch ' . $label . ' fields are incomplete or unexpected.');
        }
    }

    private static function ordered(array $value, array $keys): array
    {
        $ordered = [];
        foreach ($keys as $key) {
            $ordered[$key] = $value[$key];
        }
        return $ordered;
    }

    private static function actor(string $actor): void
    {
        if (trim($actor) === '') {
            throw new InvalidArgumentException('Every plan switch transition needs an actor.');
        }
    }

    private static function assertProration(string $mode, int $charge, int $credit): void
    {
        $valid = match ($mode) {
            'none' => $charge === 0 && $credit === 0,
            'charge' => $charge > 0 && $credit === 0,
            'credit' => $charge === 0 && $credit > 0,
            'charge-and-credit' => $charge > 0 && $credit > 0,
            default => false,
        };
        if (!$valid) {
            throw new InvalidArgumentException('Plan switch proration label and monetary adjustments disagree.');
        }
    }

    private static function instant(string $at): int
    {
        if (!preg_match(self::INSTANT, $at, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || (int) $parts[4] > 23 || (int) $parts[5] > 59 || (int) $parts[6] > 59) {
            throw new InvalidArgumentException('Time must be an explicit UTC instant (YYYY-MM-DDTHH:MM:SSZ).');
        }
        // gmmktime() reinterprets integer years 1 through 100.
        // Keep the exact four-digit UTC instant that the quote binds.
        $format = 'Y-m-d\TH:i:s\Z';
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $at, new \DateTimeZone('UTC'));
        if ($date === false || $date->format($format) !== $at) {
            throw new InvalidArgumentException('Time must be an explicit UTC instant (YYYY-MM-DDTHH:MM:SSZ).');
        }
        return $date->getTimestamp();
    }

    private function transition(string $state, string $actor, string $action, string $at, ?string $evidence): void
    {
        self::actor($actor);
        $this->advance($at);
        $this->state = $state;
        $this->record($actor, $action, $at, $evidence);
    }

    private function advance(string $at): void
    {
        $this->advanceTimestamp(self::instant($at));
    }

    private function advanceTimestamp(int $timestamp): void
    {
        if ($timestamp < $this->lastAt) {
            throw new InvalidArgumentException('Plan switch history must be monotonic.');
        }
        $this->lastAt = $timestamp;
    }

    private function record(string $actor, string $action, string $at, ?string $evidence): void
    {
        $this->history[] = [
            'at' => $at,
            'actor' => $actor,
            'action' => $action,
            'state' => $this->state,
            'evidence' => $evidence,
        ];
    }
}


/**
 * Isolated MySQL/MariaDB storage adapter. Not registered in the application
 * schema, checkout, gateway, or entitlement routes. Authorization and evidence
 * authentication are the caller's responsibility; no external effects here.
 */
final class PlanSwitchStore
{
    private string $quotes;
    private string $events;

    public function __construct(private readonly \PDO $pdo, string $prefix)
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}_\z/', $prefix)
            || $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $pdo->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Plan switch store requires a validated prefix and MySQL exception-mode PDO.');
        }
        $this->quotes = "\x60" . $prefix . "software_switch_quotes\x60";
        $this->events = "\x60" . $prefix . "software_switch_events\x60";
    }

    /** Additive schema proposal only. Never executes DDL. Migration owner must qualify it. */
    public function schemaStatements(): array
    {
        return [
            "CREATE TABLE {$this->quotes} (
                switch_id VARBINARY(96) NOT NULL PRIMARY KEY,
                client_id BIGINT UNSIGNED NOT NULL,
                source_license_id BIGINT UNSIGNED NOT NULL,
                active_source_license_id BIGINT UNSIGNED NULL,
                quote_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                revision BIGINT UNSIGNED NOT NULL,
                state VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                snapshot_json LONGTEXT NOT NULL,
                UNIQUE KEY active_source (active_source_license_id),
                KEY client_switch (client_id, switch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE {$this->events} (
                switch_id VARBINARY(96) NOT NULL,
                revision BIGINT UNSIGNED NOT NULL,
                event_json LONGTEXT NOT NULL,
                PRIMARY KEY (switch_id, revision),
                FOREIGN KEY (switch_id) REFERENCES {$this->quotes} (switch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];
    }

    /** Only an authorized initial quote may be inserted. Duplicate IDs or active source IDs fail. */
    public function create(PlanSwitch $quote): void
    {
        $snapshot = $quote->persistenceSnapshot();
        if ($snapshot['revision'] !== 1 || $quote->state() !== PlanSwitch::QUOTED) {
            throw new InvalidArgumentException('Only an initial quote can be stored.');
        }
        $this->transaction(function () use ($quote, $snapshot): void {
            $this->execute("INSERT INTO {$this->quotes}
                (switch_id, client_id, source_license_id, active_source_license_id,
                 quote_hash, revision, state, snapshot_json) VALUES (?,?,?,?,?,?,?,?)", [
                $quote->id, $quote->clientId, $quote->source['license_id'], $quote->source['license_id'],
                $quote->quoteHash(), 1, $quote->state(), self::encode($snapshot),
            ]);
            $this->insertEvent($quote->id, 1, $snapshot['history'][0]);
        });
    }

    /** The caller must authorize the client before reading. A consistent row/event read uses a lock. */
    public function load(string $id, int $authorizedClientId): PlanSwitch
    {
        return $this->transaction(fn(): PlanSwitch => $this->loadLocked($id, $authorizedClientId));
    }

    /**
     * Atomically append exactly one transition. The caller supplies a proposed
     * transition computed from an authorized load and independently verified evidence.
     * Stale writers, altered quotes and rewritten event prefixes are rejected.
     */
    public function append(PlanSwitch $proposed, int $authorizedClientId, int $expectedRevision): void
    {
        if ($authorizedClientId < 1 || $proposed->clientId !== $authorizedClientId || $expectedRevision < 1) {
            throw new InvalidArgumentException('Plan switch write identity is invalid.');
        }
        $this->transaction(function () use ($proposed, $authorizedClientId, $expectedRevision): void {
            $current = $this->loadLocked($proposed->id, $authorizedClientId);
            $before = $current->persistenceSnapshot();
            $after = $proposed->persistenceSnapshot();
            if ($before['revision'] !== $expectedRevision
                || $after['revision'] !== $expectedRevision + 1
                || !hash_equals($before['quote_hash'], $after['quote_hash'])
                || array_slice($after['history'], 0, $expectedRevision) !== $before['history']) {
                throw new LogicException('Plan switch revision or append-only history conflict.');
            }
            // Replay the proposed record, including the exact new transition.
            PlanSwitch::restoreSnapshot($after, $current->id, $authorizedClientId,
                $expectedRevision + 1, $current->quoteHash());
            $this->insertEvent($current->id, $expectedRevision + 1, $after['history'][$expectedRevision]);
            $active = self::activeSource($proposed);
            $statement = $this->execute("UPDATE {$this->quotes} SET
                revision=?, state=?, snapshot_json=?, active_source_license_id=?
                WHERE switch_id=? AND client_id=? AND revision=?", [
                $after['revision'], $after['state'], self::encode($after), $active,
                $current->id, $authorizedClientId, $expectedRevision,
            ]);
            if ($statement->rowCount() !== 1) {
                throw new LogicException('Plan switch compare-and-swap failed.');
            }
        });
    }

    private function loadLocked(string $id, int $clientId): PlanSwitch
    {
        if ($clientId < 1 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}\z/', $id)) {
            throw new InvalidArgumentException('Plan switch read identity is invalid.');
        }
        $row = $this->execute("SELECT * FROM {$this->quotes} WHERE switch_id=? AND client_id=? FOR UPDATE",
            [$id, $clientId])->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new LogicException('Plan switch is not available.');
        }
        $snapshot = self::decode($row['snapshot_json']);
        $revision = (int) $row['revision'];
        $switch = PlanSwitch::restoreSnapshot($snapshot, $id, $clientId, $revision, $row['quote_hash']);
        $active = self::activeSource($switch);
        if ($row['state'] !== $switch->state()
            || (string) $row['source_license_id'] !== (string) $switch->source['license_id']
            || ($active === null ? $row['active_source_license_id'] !== null
                : (string) $row['active_source_license_id'] !== (string) $active)) {
            throw new LogicException('Plan switch storage metadata disagrees with replay.');
        }
        $events = $this->execute("SELECT revision,event_json FROM {$this->events}
            WHERE switch_id=? ORDER BY revision FOR UPDATE", [$id])->fetchAll(\PDO::FETCH_ASSOC);
        $history = $switch->history();
        if (count($events) !== $revision) {
            throw new LogicException('Plan switch event ledger is incomplete.');
        }
        foreach ($events as $i => $event) {
            if ((string) $event['revision'] !== (string) ($i + 1)
                || self::decode($event['event_json']) !== $history[$i]) {
                throw new LogicException('Plan switch event ledger disagrees with replay.');
            }
        }
        return $switch;
    }

    private static function activeSource(PlanSwitch $switch): ?int
    {
        return in_array($switch->state(), [
            PlanSwitch::DECLINED, PlanSwitch::CANCELLED, PlanSwitch::PAYMENT_REFUSED, PlanSwitch::APPLIED,
        ], true) ? null : $switch->source['license_id'];
    }

    private function insertEvent(string $id, int $revision, array $event): void
    {
        $this->execute("INSERT INTO {$this->events} (switch_id,revision,event_json) VALUES (?,?,?)",
            [$id, $revision, self::encode($event)]);
    }

    private function execute(string $sql, array $params): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $i => $value) {
            $statement->bindValue($i + 1, $value, $value === null ? \PDO::PARAM_NULL
                : (is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR));
        }
        $statement->execute();
        return $statement;
    }

    private function transaction(callable $operation): mixed
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Plan switch store must own its transaction.');
        }
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private static function decode(string $value): array
    {
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new LogicException('Plan switch storage JSON is invalid.');
        }
        return $decoded;
    }
}
