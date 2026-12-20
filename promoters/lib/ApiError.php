<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

use RuntimeException;

/**
 * A failure the caller is allowed to see: a stable machine code, a readable
 * message, whether retrying can help, and per-field validation errors.
 *
 * Stable codes (API contract): AUTH_REQUIRED, AUTH_EXPIRED, AUTH_REVOKED,
 * SCOPE_REQUIRED, TIKTOK_UNAVAILABLE, TIKTOK_NOT_READY, VIDEO_NOT_OWNED,
 * BELOW_THRESHOLD, DUPLICATE_VIDEO, RULE_VERSION_CHANGED, BUDGET_FULL,
 * MEDIA_NOT_READY, VERSION_CONFLICT, INSUFFICIENT_BALANCE,
 * PAYOUT_METHOD_UNAVAILABLE, PAYOUT_UNCERTAIN, IDEMPOTENCY_CONFLICT,
 * RATE_LIMITED, VALIDATION_FAILED, NOT_FOUND, FORBIDDEN, CAMPAIGN_CLOSED,
 * SUBMISSIONS_PAUSED, OPEN_LIMIT_REACHED, RECENT_AUTH_REQUIRED,
 * ACCOUNT_RESTRICTED, SERVICE_UNAVAILABLE, SERVICE_NOT_CONFIGURED.
 */
final class ApiError extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly bool $retryable = false,
        public readonly array $fieldErrors = [],
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $what = 'That item'): self
    {
        return new self('NOT_FOUND', $what . ' was not found.', 404);
    }

    public static function forbidden(string $message = 'You do not have permission for this action.'): self
    {
        return new self('FORBIDDEN', $message, 403);
    }

    public static function validation(array $fieldErrors, string $message = 'Please check the highlighted fields.'): self
    {
        return new self('VALIDATION_FAILED', $message, 422, false, $fieldErrors);
    }

    public static function conflict(string $message = 'This item changed since you opened it. Refresh and try again.'): self
    {
        return new self('VERSION_CONFLICT', $message, 409);
    }

    public function toArray(): array
    {
        $out = ['code' => $this->errorCode, 'message' => $this->getMessage(), 'retryable' => $this->retryable, 'field_errors' => (object) $this->fieldErrors];
        if ($this->details) $out['details'] = $this->details;
        return $out;
    }
}
