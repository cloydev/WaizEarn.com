<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * A cash-out the server refused on purpose (PaldEarn payout repair, 2026-12-16). It is still a DomainException, so the
 * API answers 409 with the player-safe message exactly as before; `reason` adds a stable code the screen, support and
 * the browser client can act on (BELOW_MINIMUM, WEEKLY_LIMIT, QUOTE_STALE …) without parsing sentences.
 * Nothing is written when one is thrown: every caller throws it inside the request's transaction, before any hold.
 */
final class PayoutRefusal extends \DomainException
{
    public function __construct(public readonly string $reason, string $message, public readonly array $detail = [])
    {
        parent::__construct($message);
    }
}
