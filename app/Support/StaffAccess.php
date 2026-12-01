<?php

namespace App\Support;

use App\Enums\BusinessUserRole;
use App\Models\Business;
use Illuminate\Http\Request;

final class StaffAccess
{
    public static function authorize(Request $request, Business $business, bool $write = false): void
    {
        $user = $request->user();

        if ($request->routeIs('admin.businesses.staff.*')) {
            abort_unless($user->can('admin.businesses.manage'), 403);

            return;
        }

        $membership = $user->membershipFor($business);
        abort_unless($membership !== null, 403, 'You do not manage this business.');

        if ($write) {
            abort_unless(
                in_array($membership->role, [BusinessUserRole::Owner->value, BusinessUserRole::Manager->value], true),
                403,
                'Your role cannot perform this action.',
            );
        }
    }
}
