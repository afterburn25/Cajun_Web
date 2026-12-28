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
     * @param array{license_id:int,product_id:int,sku:string,cadence:string,paid_through:?string,perpetual:bool,history_sha256?:string} $source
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
        // Preserve the exact legacy shape for replay and withdrawal. Installed
        // recurring quotes now require the retained history for consent and payment.
        $sourceKeys = ['license_id', 'product_id', 'sku', 'cadence', 'paid_through', 'perpetual'];
        if (array_key_exists('history_sha256', $source)) {
            if (!in_array($source['cadence'] ?? null, ['month', 'year'], true)
                || !is_string($source['history_sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $source['history_sha256'])) {
                throw new \InvalidArgumentException('Invalid recurring source history.');
            }
            $sourceKeys[] = 'history_sha256';
        }
        self::exactKeys($source, $sourceKeys, 'source');
        self::exactKeys($target, ['product_id', 'sku', 'cadence', 'policy_revision', 'amount_cents', 'currency'], 'target');
        $policyKeys = [
            'effective_at', 'overlap_until', 'proration', 'proration_charge_cents',
            'credit_cents', 'policy_hash', 'retain_source_access',
        ];
        // Older switch records retain their exact canonical representation.
        if (array_key_exists('recurring_sites', $policy)) {
            $sites = $policy['recurring_sites'];
            if ($target['cadence'] === 'once' || !is_array($sites) || !array_is_list($sites)
                || !$sites || count($sites) > 25) {
                throw new InvalidArgumentException('Invalid recurring site scope.');
            }
            $previous = '';
            foreach ($sites as $site) {
                if (!is_string($site) || !preg_match(self::HASH, $site) || strcmp($previous, $site) >= 0) {
                    throw new InvalidArgumentException('Invalid recurring site evidence.');
                }
                $previous = $site;
            }
            $policyKeys[] = 'recurring_sites';
        }
        self::exactKeys($policy, $policyKeys, 'policy');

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
        $source = self::ordered($source, $sourceKeys);
        $target = self::ordered($target, ['product_id', 'sku', 'cadence', 'policy_revision', 'amount_cents', 'currency']);
        $policy = self::ordered($policy, $policyKeys);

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

    /**
     * Reserve the first reviewed payment attempt. A reservation is not evidence
     * of a gateway call, payment or settlement. Legacy begin-payment events
     * remain replayable, but cannot be mistaken for a reviewed reservation.
     */
    public function reservePayment(string $reviewHash, string $actor, string $at): self
    {
        if ($this->state !== self::ACCEPTED || count($this->history) !== 2 || $this->consent === null
            || !hash_equals($this->quoteHash(), (string) $this->consent['quote_hash'])) {
            throw new LogicException('Only the first exactly accepted payment attempt can be reserved.');
        }
        if (!preg_match(self::HASH, $reviewHash) || !preg_match('/^owner:[1-9][0-9]*\z/', $actor)) {
            throw new InvalidArgumentException('Plan switch reservation requires an exact reviewed digest and owner actor.');
        }
        if (self::instant($at) >= self::instant((string) $this->policy['effective_at'])) {
            throw new InvalidArgumentException('Plan switch quote has expired; request a new quote.');
        }
        $this->transition(self::PAYMENT_PENDING, $actor, 'reserve-payment', $at, $reviewHash);
        return $this;
    }

    /** Historical reservation identity, including after a later outcome. */
    public function paymentReservation(): ?array
    {
        $event = $this->history[2] ?? null;
        if ($event === null || $event['action'] !== 'reserve-payment') {
            return null;
        }
        $reviewHash = $event['evidence'];
        return [
            'attempt_id' => hash('sha256', 'cwp-plan-switch-attempt-v1|' . $this->quoteHash() . '|' . $reviewHash),
            'review_hash' => $reviewHash,
            'actor' => $event['actor'],
            'reserved_at' => $event['at'],
        ];
    }

    /**
     * Claim the exact first reservation once. This event is an admission
     * fence, not evidence that any provider request was sent or accepted.
     * Every later caller must reconcile the retained attempt, not claim again.
     */
    public function claimPaymentDispatch(string $attemptId, string $actor, string $at): self
    {
        $reservation = $this->paymentReservation();
        if ($this->state !== self::PAYMENT_PENDING || count($this->history) !== 3 || $reservation === null) {
            throw new LogicException('Only an unclaimed reviewed payment reservation may be claimed.');
        }
        if (!preg_match(self::HASH, $attemptId) || !hash_equals($reservation['attempt_id'], $attemptId)
            || $reservation['actor'] !== $actor) {
            throw new InvalidArgumentException('Payment dispatch claim differs from the reviewed reservation.');
        }
        if (self::instant($at) >= self::instant((string) $this->policy['effective_at'])) {
            throw new InvalidArgumentException('Plan switch quote has expired; request a new quote.');
        }
        $this->transition(self::PAYMENT_PENDING, $actor, 'claim-payment-dispatch', $at, $attemptId);
        return $this;
    }

    /** Historical claim; never indicates settlement or permission to retry. */
    public function paymentDispatchClaim(): ?array
    {
        $event = $this->history[3] ?? null;
        if ($event === null || $event['action'] !== 'claim-payment-dispatch') {
            return null;
        }
        return ['attempt_id' => $event['evidence'], 'actor' => $event['actor'], 'claimed_at' => $event['at']];
    }

    /**
     * Freeze a dedicated, non-payable billing intent for the claimed attempt.
     * This is not an invoice, payment authorization, gateway result or grant.
     * Ordinary checkout must not fulfill this intent.
     */
    public function holdPaymentBilling(string $attemptId, string $actor, string $at): self
    {
        $claim = $this->paymentDispatchClaim();
        if ($this->state !== self::PAYMENT_PENDING || count($this->history) !== 4 || $claim === null) {
            throw new LogicException('Only a claimed, unbound payment attempt may hold billing.');
        }
        if (!preg_match(self::HASH, $attemptId) || !hash_equals($claim['attempt_id'], $attemptId)
            || $claim['actor'] !== $actor) {
            throw new InvalidArgumentException('Billing intent differs from the claimed payment attempt.');
        }
        if ($this->policy['proration'] !== 'none' || $this->policy['proration_charge_cents'] !== 0
            || $this->policy['credit_cents'] !== 0) {
            throw new InvalidArgumentException('Adjusted billing needs a separately approved charge and credit policy.');
        }
        if (self::instant($at) >= self::instant((string) $this->policy['effective_at'])) {
            throw new InvalidArgumentException('Plan switch quote has expired; request a new quote.');
        }
        $intent = $this->billingIntentDefinition();
        $this->transition(self::PAYMENT_PENDING, $actor, 'hold-payment-billing', $at,
            hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
        return $this;
    }

    /** Historical immutable billing intent, including after reconciliation. */
    public function paymentBillingIntent(): ?array
    {
        $event = $this->history[4] ?? null;
        if ($event === null || $event['action'] !== 'hold-payment-billing') {
            return null;
        }
        return $this->billingIntentDefinition() + [
            'held_at' => $event['at'], 'sha256' => $event['evidence'],
        ];
    }

    private function billingIntentDefinition(): array
    {
        $reservation = $this->paymentReservation();
        $claim = $this->paymentDispatchClaim();
        if ($reservation === null || $claim === null) {
            throw new LogicException('Billing intent requires the retained reservation and claim.');
        }
        return [
            'format' => 'cwp-plan-switch-held-billing-v1',
            'intent_id' => hash('sha256', 'cwp-plan-switch-held-billing-v1|' . $claim['attempt_id']),
            'attempt_id' => $claim['attempt_id'],
            'switch_id' => $this->id,
            'client_id' => $this->clientId,
            'quote_hash' => $this->quoteHash(),
            'review_hash' => $reservation['review_hash'],
            'owner_actor' => $claim['actor'],
            'claimed_at' => $claim['claimed_at'],
            'source_license_id' => $this->source['license_id'],
            'target_product_id' => $this->target['product_id'],
            'target_sku' => $this->target['sku'],
            'target_policy_revision' => $this->target['policy_revision'],
            'amount_cents' => $this->target['amount_cents'],
            'currency' => $this->target['currency'],
            'cadence' => $this->target['cadence'],
            'effective_at' => $this->policy['effective_at'],
            'purpose' => 'plan-switch',
            'payable' => false,
        ];
    }

    /**
     * Create a distinct held invoice document for this immutable intent.
     * Persistence and the history append must commit in one transaction.
     * A held invoice cannot be paid through ordinary studio checkout.
     */
    public function bindHeldInvoice(string $attemptId, string $actor, string $at): self
    {
        $intent = $this->paymentBillingIntent();
        if ($this->state !== self::PAYMENT_PENDING || count($this->history) !== 5 || $intent === null) {
            throw new LogicException('Only an unbound held billing intent may create an invoice.');
        }
        if (!preg_match(self::HASH, $attemptId) || !hash_equals($intent['attempt_id'], $attemptId)
            || $intent['owner_actor'] !== $actor) {
            throw new InvalidArgumentException('Held invoice differs from the reviewed billing intent.');
        }
        if (self::instant($at) >= self::instant((string) $this->policy['effective_at'])) {
            throw new InvalidArgumentException('Plan switch quote has expired; request a new quote.');
        }
        $document = $this->heldInvoiceDefinition($at);
        $this->transition(self::PAYMENT_PENDING, $actor, 'bind-held-invoice', $at,
            hash('sha256', json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
        return $this;
    }

    /** The exact historical document; the store must verify its separate row. */
    public function paymentHeldInvoice(): ?array
    {
        $event = $this->history[5] ?? null;
        if ($event === null || $event['action'] !== 'bind-held-invoice') {
            return null;
        }
        return $this->heldInvoiceDefinition($event['at']) + ['sha256' => $event['evidence']];
    }

    private function heldInvoiceDefinition(string $at): array
    {
        $intent = $this->paymentBillingIntent();
        if ($intent === null) {
            throw new LogicException('Held invoice requires a retained billing intent.');
        }
        return [
            'format' => 'cwp-plan-switch-held-invoice-v1',
            'invoice_id' => hash('sha256', 'cwp-plan-switch-held-invoice-v1|' . $intent['intent_id']),
            'switch_id' => $this->id,
            'client_id' => $this->clientId,
            'attempt_id' => $intent['attempt_id'],
            'intent_id' => $intent['intent_id'],
            'intent_sha256' => $intent['sha256'],
            'quote_hash' => $this->quoteHash(),
            'review_hash' => $intent['review_hash'],
            'source_license_id' => $intent['source_license_id'],
            'target_product_id' => $intent['target_product_id'],
            'target_sku' => $intent['target_sku'],
            'target_policy_revision' => $intent['target_policy_revision'],
            'units' => 1,
            'amount_cents' => $intent['amount_cents'],
            'currency' => $intent['currency'],
            'cadence' => $intent['cadence'],
            'effective_at' => $intent['effective_at'],
            'created_at' => $at,
            'purpose' => 'plan-switch',
            'status' => 'held',
            'payable' => false,
        ];
    }

    /**
     * Pin a sandbox reporting account and short merchant reference before
     * any future transport. This binding cannot authorize production payment.
     * Its canonical non-secret facts are replayable with the journal.
     */
    public function bindSandboxReadback(string $attemptId, string $accountHash, int $gatewayRevision,
        string $actor, string $at): self
    {
        $invoice = $this->paymentHeldInvoice();
        $intent = $this->paymentBillingIntent();
        if ($this->state !== self::PAYMENT_PENDING || count($this->history) !== 6 || $invoice === null || $intent === null) {
            throw new LogicException('Only an unbound held invoice may prepare sandbox readback.');
        }
        if (!preg_match(self::HASH, $attemptId) || !hash_equals($invoice['attempt_id'], $attemptId)
            || $intent['owner_actor'] !== $actor || !preg_match(self::HASH, $accountHash)
            || $gatewayRevision < 1 || $invoice['currency'] !== 'USD') {
            throw new InvalidArgumentException('Sandbox readback differs from the reviewed held invoice.');
        }
        if (self::instant($at) >= self::instant((string) $this->policy['effective_at'])) {
            throw new InvalidArgumentException('Plan switch quote has expired; request a new quote.');
        }
        $binding = [
            'format' => 'cwp-plan-switch-sandbox-readback-v1',
            'environment' => 'sandbox',
            'account_sha256' => $accountHash,
            'gateway_revision' => $gatewayRevision,
            'switch_id' => $this->id,
            'client_id' => $this->clientId,
            'attempt_id' => $attemptId,
            'invoice_id' => $invoice['invoice_id'],
            'invoice_sha256' => $invoice['sha256'],
            'merchant_reference' => 'PS'.substr($invoice['invoice_id'],0,18),
            'customer_reference' => 'CWP'.$this->clientId,
            'amount_cents' => $invoice['amount_cents'],
            'currency' => 'USD',
            'actor' => $actor,
            'bound_at' => $at,
        ];
        $this->transition(self::PAYMENT_PENDING,$actor,'bind-sandbox-readback',$at,
            json_encode($binding, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return $this;
    }

    public function paymentSandboxBinding(): ?array
    {
        $event = $this->history[6] ?? null;
        if ($event === null || $event['action'] !== 'bind-sandbox-readback') {
            return null;
        }
        $binding = json_decode($event['evidence'],true,16,JSON_THROW_ON_ERROR);
        return $binding + ['sha256' => hash('sha256',$event['evidence'])];
    }

    /** Replay reconstructs, then compares the exact canonical event. */
    public function replaySandboxBinding(string $evidence,string $actor,string $at): self
    {
        $binding = json_decode($evidence,true,16);
        if (!is_array($binding) || !is_string($binding['attempt_id']??null)
            || !is_string($binding['account_sha256']??null) || !is_int($binding['gateway_revision']??null)) {
            throw new InvalidArgumentException('Invalid sandbox readback binding evidence.');
        }
        return $this->bindSandboxReadback($binding['attempt_id'],$binding['account_sha256'],
            $binding['gateway_revision'],$actor,$at);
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
        if ($outcome === 'paid' && $this->paymentSandboxBinding() !== null) {
            throw new LogicException('Sandbox readback cannot settle a real plan switch.');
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
        if ($paid && $this->paymentSandboxBinding() !== null) {
            throw new LogicException('Sandbox readback cannot settle a real plan switch.');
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
        return gmmktime(
            (int) $parts[4], (int) $parts[5], (int) $parts[6],
            (int) $parts[2], (int) $parts[3], (int) $parts[1]
        );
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
