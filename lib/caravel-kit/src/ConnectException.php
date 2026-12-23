<?php

declare(strict_types=1);

namespace CaravelPay\Kit;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Connecting to Caravel Pay failed. getMessage() is safe to show to the store admin.
 */
final class ConnectException extends \RuntimeException
{
    /** @var string */
    private $errorCode;
    /** @var bool */
    private $refusedByApi;

    public function __construct(string $errorCode, string $message, bool $refusedByApi = false)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->refusedByApi = $refusedByApi;
    }

    /** invalid_wallet, invalid_url, limit_exceeded, rate_limited, unavailable or error. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** True when Caravel Pay itself gave this answer, false for a check made before it was asked. */
    public function isRefusedByApi(): bool
    {
        return $this->refusedByApi;
    }
}
