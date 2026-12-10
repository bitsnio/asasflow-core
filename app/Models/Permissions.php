<?php

namespace Modules\Core\Models;

use Bitsnio\AsasFlow\Features\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Permissions extends Model
{
    use SoftDeletes, BelongsToTenant;

    protected $fillable = [
        // @asasflow:generated-fillable:start
        // @asasflow:generated-fillable:end
    ];

    protected $casts = [
        // @asasflow:generated-casts:start
        // @asasflow:generated-casts:end
    ];
}