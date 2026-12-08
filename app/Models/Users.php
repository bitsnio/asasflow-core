<?php

namespace Modules\Core\Models;

use Bitsnio\AsasFlow\Features\Tenancy\Models\Tenant;
use Bitsnio\AsasFlow\Features\Tenancy\Traits\BelongsToTenant;
use Bitsnio\AsasFlow\Features\Tenancy\Traits\HasEntityScopes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use Spatie\Permission\Traits\HasRoles;

class Users extends Authenticatable implements JWTSubject
{
    use SoftDeletes, Notifiable, HasRoles, BelongsToTenant, HasEntityScopes;

    protected string $guard_name = 'api';

    /**
     * Users are managed at the tenant level (admins can view/edit users across all sites in their tenant).
     */
    public bool $disableSiteScope = true;

    protected $fillable = [
        // @asasflow:generated-fillable:start
        'tenant_id',
        'site_id',
        'firstName',
        'lastName',
        'email',
        'password',
        // @asasflow:generated-fillable:end
    ];

    protected $casts = [
        // @asasflow:generated-casts:start
        'site_id' => 'integer',
        'password' => 'hashed',
        // @asasflow:generated-casts:end
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Sites::class, 'site_id');
    }

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }
}
