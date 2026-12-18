<?php
declare(strict_types=1);

namespace CajunWebPro\Foundation\Software;

if (PHP_SAPI !== 'cli' && !defined('CWP_BOOT')) { http_response_code(404); exit; }

use InvalidArgumentException;
use LogicException;

/**
 * Portable replay of recorded transitions. No persistence or external effects.
 *
 * The checkpoint must come from a trusted, independently retained store.
 * Its hashes detect inconsistency, not authenticity of an untrusted store.
 * A database adapter must enforce authorization, atomic append and concurrency.
 */
final class PlanSwitchReplay
{
    public static function snapshot(PlanSwitch $switch): array
    {
        return [
            'quote' => [
                'id' => $switch->id, 'client_id' => $switch->clientId,
                'source' => $switch->source, 'target' => $switch->target,
                'policy' => $switch->policy, 'created_at' => $switch->createdAt,
            ],
            'history' => $switch->history(),
            'checkpoint' => [
                'quote_hash' => $switch->quoteHash(),
                'history_hash' => self::historyHash($switch->history()),
                'state' => $switch->state(),
            ],
        ];
    }

    public static function restore(array $quote, array $history, array $checkpoint): PlanSwitch
    {
        if (array_keys($quote) !== ['id','client_id','source','target','policy','created_at']
            || !is_string($quote['id']) || !is_int($quote['client_id'])
            || !is_array($quote['source']) || !is_array($quote['target'])
            || !is_array($quote['policy']) || !is_string($quote['created_at'])
            || array_keys($checkpoint) !== ['quote_hash','history_hash','state']
            || !is_string($checkpoint['quote_hash']) || !is_string($checkpoint['history_hash'])
            || !is_string($checkpoint['state'])
            || !array_is_list($history) || $history === []) {
            throw new InvalidArgumentException('Invalid plan switch replay envelope.');
        }
        if (!hash_equals($checkpoint['history_hash'], self::historyHash($history))) {
            throw new InvalidArgumentException('Plan switch history differs from checkpoint.');
        }
        foreach ($history as $event) {
            if (!is_array($event) || array_keys($event) !== ['at','actor','action','state','evidence']
                || !is_string($event['at']) || !is_string($event['actor'])
                || !is_string($event['action']) || !is_string($event['state'])
                || ($event['evidence'] !== null && !is_string($event['evidence']))) {
                throw new InvalidArgumentException('Invalid plan switch history event.');
            }
        }
        $switch = PlanSwitch::quote($quote['id'], $quote['client_id'], $quote['source'],
            $quote['target'], $quote['policy'], $history[0]['actor'], $quote['created_at']);
        if (!hash_equals($checkpoint['quote_hash'], $switch->quoteHash())
            || $switch->history()[0] !== $history[0]) {
            throw new InvalidArgumentException('Plan switch quote differs from recorded history.');
        }
        for ($i = 1, $n = count($history); $i < $n; $i++) {
            $event = $history[$i];
            $at = $event['at'];
            $actor = $event['actor'];
            $evidence = $event['evidence'] ?? '';
            match ($event['action']) {
                'accept' => $switch->accept($quote['client_id'], $evidence, $at),
                'decline' => $switch->decline($quote['client_id'], $evidence, $at),
                'cancel' => $switch->cancel($actor, $at),
                'begin-payment' => $switch->beginPayment($actor, $at),
                'reserve-payment' => $switch->reservePayment($evidence, $actor, $at),
                'claim-payment-dispatch' => $switch->claimPaymentDispatch($evidence, $actor, $at),
                'hold-payment-billing' => $switch->holdPaymentBilling($switch->paymentDispatchClaim()['attempt_id'] ?? '', $actor, $at),
                'bind-held-invoice' => $switch->bindHeldInvoice($switch->paymentBillingIntent()['attempt_id'] ?? '', $actor, $at),
                'bind-sandbox-readback' => $switch->replaySandboxBinding($evidence,$actor,$at),
                'payment-paid' => $switch->recordPayment('paid', $evidence, $actor, $at),
                'payment-refused' => $switch->recordPayment('refused', $evidence, $actor, $at),
                'payment-unknown' => $switch->recordPayment('unknown', $evidence, $actor, $at),
                'resolve-paid' => $switch->resolvePayment(true, $evidence, $actor, $at),
                'resolve-not-paid' => $switch->resolvePayment(false, $evidence, $actor, $at),
                'apply' => $switch->apply($evidence, $actor, $at),
                default => throw new InvalidArgumentException('Unknown plan switch history action.'),
            };
            if ($switch->history()[$i] !== $event) {
                throw new LogicException('Plan switch replay event differs from recorded transition.');
            }
        }
        if ($switch->state() !== $checkpoint['state']) {
            throw new LogicException('Plan switch replay state differs from checkpoint.');
        }
        return $switch;
    }

    private static function historyHash(array $history): string
    {
        return hash('sha256', json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
