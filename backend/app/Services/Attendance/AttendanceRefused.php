<?php

namespace App\Services\Attendance;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Transition refusée par les règles du cahier des charges (§4.4) : rien n'est enregistré. */
class AttendanceRefused extends RuntimeException
{
    /** @param array<string, mixed> $context */
    public function __construct(public readonly string $reason, string $message, public readonly array $context = [], public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->reason] + $this->context, $this->status);
    }
}
