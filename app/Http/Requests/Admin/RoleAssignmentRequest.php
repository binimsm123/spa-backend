<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleAssignmentRequest extends FormRequest
{
    public const PLATFORM_ROLE_PREFIX = 'platform-';

    public function authorize(): bool
    {
        return $this->user()->hasRole('superadmin') && $this->user()->can('admin.roles.manage');
    }

    public static function roleNameRules(): array
    {
        return [
            'required', 'string', 'distinct', 'starts_with:'.self::PLATFORM_ROLE_PREFIX,
            Rule::exists(config('permission.table_names.roles'), 'name')
                ->where('guard_name', User::PERMISSION_GUARD),
        ];
    }

    public function rules(): array
    {
        return [
            'roles' => ['present', 'array', 'list', 'max:25'],
            'roles.*' => self::roleNameRules(),
        ];
    }
}
