<?php

namespace App\Http\Controllers\Admin\Game\Concerns;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The second permission check, inside the action.
 *
 * Every Games route already carries a permission middleware. This asks the same
 * question again where the work is done, so an action stays guarded if its route
 * is ever moved, copied or registered a second time without the middleware.
 *
 * Throws what the middleware throws, so the refusal looks the same to the person
 * refused and lands in the Security Log through the same hook.
 */
trait ChecksGamePermission
{
    protected function need(Request $request, string $permission): void
    {
        if (! $request->user()?->hasPermission($permission)) {
            throw new AccessDeniedHttpException(sprintf('Missing the "%s" permission.', $permission));
        }
    }
}
