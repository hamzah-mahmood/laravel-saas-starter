<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMemberRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in([Role::Admin->value, Role::Member->value])],
        ];
    }
}
