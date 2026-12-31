<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** A rule of the business was broken: shown to the user, never reported as a system error. */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'BUSINESS_RULE', public readonly string $field = 'form')
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): JsonResponse
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            throw ValidationException::withMessages([$this->field => $this->getMessage()]);
        }

        return response()->json(['success' => false, 'error' => ['code' => $this->errorCode, 'message' => $this->getMessage()]], 422);
    }
}
