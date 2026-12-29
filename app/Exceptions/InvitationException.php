<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\Role;
use Exception;
use Illuminate\Http\JsonResponse;

final class InvitationException extends Exception
{
    private function __construct(string $message, private readonly int $status)
    {
        parent::__construct($message);
    }

    public static function roleNotAssignable(Role $role): self
    {
        return new self("You may not assign the {$role->label()} role.", 403);
    }

    public static function alreadyMember(string $email): self
    {
        return new self("{$email} is already a member of this tenant.", 409);
    }

    public static function invalid(): self
    {
        return new self('This invitation is invalid or has expired.', 410);
    }

    public static function emailMismatch(): self
    {
        return new self('This invitation was sent to a different email address.', 403);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
