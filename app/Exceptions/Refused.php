<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** The server says no, and tells the person at the desk what to do. */
class Refused extends RuntimeException
{
    /** @param array<string, mixed> $more */
    public function __construct(string $message, public readonly string $reason = 'REFUSED', public readonly array $more = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'reason' => $this->reason] + $this->more, $this->status);
    }

    public function report(): bool
    {
        return true; // Not an error of the software: nothing is logged.
    }
}
