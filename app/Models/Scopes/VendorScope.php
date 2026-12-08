<?php

namespace App\Models\Scopes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * @implements Scope<Model>
 */
class VendorScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();
        if ($user instanceof User && $user->isVendor()) {
            if ($user->vendor_id) {
                $builder->where($model->getTable().'.vendor_id', $user->vendor_id);
            } else {
                // Fail-closed: vendor user without assigned vendor_id must not see any records
                $builder->whereRaw('1 = 0');
            }
        }
    }
}
