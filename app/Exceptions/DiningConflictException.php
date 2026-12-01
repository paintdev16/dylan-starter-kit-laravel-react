<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

class DiningConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorKey = 'dining',
    ) {
        parent::__construct($message, 409);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 409);
        }

        Inertia::flash('toast', [
            'type' => 'error',
            'message' => $this->getMessage(),
        ]);

        return back()->withErrors([$this->errorKey => $this->getMessage()]);
    }
}
