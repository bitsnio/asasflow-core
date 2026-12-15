<?php

namespace Modules\Core\Http\Controllers\Access\Users;

use Bitsnio\AsasFlow\Facades\Menu;
use Bitsnio\AsasFlow\Facades\Permission;
use Bitsnio\AsasFlow\Features\Tenancy\Services\EntityScopeRegistry;
use Bitsnio\AsasFlow\Foundation\Http\Traits\JsonResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Modules\Core\Http\Requests\Access\Users\UsersRequest;
use Modules\Core\Http\Resources\Access\Users\UsersResource;
use Modules\Core\Models\Users;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Throwable;

class UsersController extends Controller
{
    use JsonResponseTrait;

    public function index()
    {
        $items = $this->paginateQuery(
            Users::with(['site', 'entityScopes', 'roles'])
                ->withoutSiteScope()
                ->forActiveEntityScopes(),
            15
        );

        app(EntityScopeRegistry::class)->hydrateUserScopes($items);

        return $this->paginatedResponse(
            UsersResource::collection($items),
            'Users retrieved successfully.'
        );
    }

    public function store(UsersRequest $request): JsonResponse
    {
        $item = Users::create(
            $request->validated()
        )->load(['site', 'entityScopes']);

        app(EntityScopeRegistry::class)->hydrateUserScopes($item);

        return $this->createdResponse(
            new UsersResource($item),
            'User created successfully.'
        );
    }

    public function show(int|string $user): JsonResponse
    {
        $record = Users::withoutSiteScope()
            ->forActiveEntityScopes()
            ->with(['roles', 'site', 'entityScopes'])
            ->findOrFail($user);

        app(EntityScopeRegistry::class)->hydrateUserScopes($record);

        return $this->successResponse(
            new UsersResource($record),
            'User retrieved successfully.'
        );
    }

    public function update(
        UsersRequest $request,
        int|string $user
    ): JsonResponse {
        $record = Users::withoutSiteScope()
            ->forActiveEntityScopes()
            ->findOrFail($user);

        $data = $request->validated();

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $record->update($data);
        $record->load(['site', 'entityScopes']);
        app(EntityScopeRegistry::class)->hydrateUserScopes($record);

        return $this->successResponse(
            new UsersResource($record),
            'User updated successfully.'
        );
    }

    public function destroy(int|string $user): JsonResponse
    {
        $record = Users::withoutSiteScope()->findOrFail($user);
        $record->delete();

        return $this->successResponse(
            null,
            'User deleted successfully.'
        );
    }

    public function login(Request $request): JsonResponse
    {
        try {
            $input = $request->only('email', 'password');

            $validator = Validator::make($input, [
                'email' => ['required', 'email'],
                'password' => ['required', 'string'],
            ]);

            if ($validator->fails()) {
                return $this->validationErrorResponse($validator->errors());
            }

            if (!JWTAuth::attempt($input)) {
                return $this->unauthorizedResponse('Invalid login credentials.');
            }

            $user = Users::with(['site', 'tenant', 'roles'])
                ->where('email', $request->input('email'))
                ->first();

            if (!$user) {
                return $this->notFoundResponse('User not found.');
            }

            if (isset($user->is_active) && (int) $user->is_active === 0) {
                return $this->forbiddenResponse('Your account is inactive/blocked. Please contact support.');
            }

            if ($user->tenant) {
                $inactiveReason = app(\Bitsnio\AsasFlow\Features\Tenancy\Services\TenantEntitlementService::class)
                    ->getInactiveReason($user->tenant);

                if ($inactiveReason !== null) {
                    return $this->forbiddenResponse($inactiveReason);
                }
            }

            $fullName = trim(($user->firstName ?? '') . ' ' . ($user->lastName ?? ''));

            $customClaims = [
                'user_id' => $user->id,
                'user_name' => $fullName !== '' ? $fullName : ($user->name ?? $user->email),
                'email' => $user->email,
                'tenant_id' => $user->tenant_id,
                'site_id' => $user->site_id,
                'role_id' => $user->roles->first()?->name,
                'roles' => $user->roles->pluck('name')->values()->toArray(),
                'scopes' => $user->getEntityScopes(),
            ];

            $token = JWTAuth::claims($customClaims)->attempt($input);

            $menu = Menu::getFormattedMenu(
                moduleName: null,
                filterByUserPermissions: true,
                onlyVisible: true,
                user: $user
            );

            $response = $this->successResponse(
                [
                    'token' => $token,
                    'user_info' => $customClaims,
                    'meta' => $menu,
                ],
                'User logged in successfully.'
            );

            // Preserve top-level `token` alongside `data.token` for REST clients like access.http
            $payload = $response->getData(true);
            // $payload['token'] = $token;
            $response->setData($payload);

            return $response;
        } catch (JWTException $e) {
            return $this->errorResponse('Could not create token: ' . $e->getMessage(), 500);
        } catch (Throwable $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'tenant_id' => ['required', 'integer'],
            'site_id' => ['nullable', 'integer'],
            'role_id' => ['sometimes', 'nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $data = $validator->validated();
        $requestedRole = $data['role_id'] ?? null;
        unset($data['role_id']);

        $data['password'] = Hash::make($data['password']);

        $user = Users::create($data);

        if (is_string($requestedRole) && trim($requestedRole) !== '') {
            Permission::assignRoleToUsers($requestedRole, $user->id, true);
        }

        return $this->createdResponse(
            new UsersResource($user),
            'User registered successfully.'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
            Menu::clearCache($user);
            JWTAuth::invalidate(JWTAuth::getToken());

            return $this->successResponse(
                null,
                'Successfully logged out.'
            );
        } catch (Throwable $e) {
            return $this->errorResponse('Failed to logout: ' . $e->getMessage(), 400);
        }
    }

    // public function assignRoles(Request $request): JsonResponse
    // {
    //     $validator = Validator::make($request->all(), [
    //         'roles' => ['required'],
    //         'user_ids' => ['required_without:user_id'],
    //         'user_id' => ['required_without:user_ids'],
    //         'replace_existing' => ['sometimes', 'boolean'],
    //     ]);

    //     if ($validator->fails()) {
    //         return $this->validationErrorResponse($validator->errors());
    //     }

    //     try {
    //         $userIds = $request->input('user_ids', $request->input('user_id'));
    //         $roles = $request->input('roles');
    //         $replaceExisting = (bool) $request->input('replace_existing', true);

    //         $result = Permission::assignRoleToUsers($roles, $userIds, $replaceExisting);

    //         return $this->successResponse(
    //             $result,
    //             'Roles assigned successfully.'
    //         );
    //     } catch (Throwable $e) {
    //         return $this->errorResponse($e->getMessage(), 400);
    //     }
    // }

    public function assignRoles(Request $request): JsonResponse
    {
        // Optional: keep the old single-user key working for direct API callers.
        $request->merge([
            'user_ids' => $request->input('user_ids', $request->input('user_id')),
        ]);

        $validator = Validator::make($request->all(), [
            'user_ids'   => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],

            'roles'      => ['required', 'array', 'min:1'],
            'roles.*'    => ['required', 'integer', 'distinct', 'exists:roles,id'],

            'replace_existing' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        try {
            $userIds = array_values(array_unique(array_map(
                'intval',
                (array) $request->input('user_ids')
            )));
            $roles = array_values(array_unique((array) $request->input('roles')));
            $replaceExisting = (bool) $request->input('replace_existing', true);

            $result = Permission::assignRoleToUsers($roles, $userIds, $replaceExisting);

            return $this->successResponse($result, 'Roles assigned successfully.');
        } catch (Throwable $e) {
            return $this->errorResponse($e->getMessage(), 400);
        }
    }
    public function activate(Request $request): JsonResponse
    {
        $user = Users::withoutSiteScope()->findOrFail($request->input('id'));
        $user->update(['email_verified_at' => $user->email_verified_at ?? now()]);

        return $this->successResponse(
            new UsersResource($user),
            'User activated successfully.'
        );
    }

    public function deactivate(Request $request): JsonResponse
    {
        $user = Users::withoutSiteScope()->findOrFail($request->input('id'));

        return $this->successResponse(
            new UsersResource($user),
            'User deactivated successfully.'
        );
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        return $this->successResponse(
            null,
            'Password reset instructions processed.'
        );
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id'                    => ['required', 'integer', 'exists:users,id'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $user = Users::withoutSiteScope()->findOrFail($request->integer('id'));
        $user->forceFill([
            'password' => Hash::make((string) $request->input('password')),
        ])->save();

        return $this->successResponse(
            null,
            'Password reset successfully.'
        );
    }

    public function editRoles(Request $request): JsonResponse
    {
        $userId = $request->input('id', $request->input('user_id'));

        $validator = Validator::make(
            array_merge($request->all(), ['id' => $userId]),
            [
                'id' => ['required', 'integer', 'exists:users,id'],
                'roles' => ['present', 'array'],
            ]
        );

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        try {
            $normalizedRoles = array_values(array_unique(array_filter(
                array_map(static function ($role) {
                    if (is_array($role) && array_key_exists('value', $role)) {
                        return $role['value'];
                    }

                    return $role;
                }, (array) $request->input('roles', [])),
                static fn ($value): bool => $value !== null && $value !== ''
            )));

            if ($normalizedRoles === []) {
                $user = Users::withoutSiteScope()->findOrFail((int) $userId);
                $user->syncRoles([]);
                Menu::clearUserMenuCache($user->id);

                return $this->successResponse(
                    ['user_id' => $user->id, 'roles' => []],
                    'User roles updated successfully.'
                );
            }

            $result = Permission::assignRoleToUsers($normalizedRoles, [(int) $userId], true);

            return $this->successResponse(
                $result,
                'User roles updated successfully.'
            );
        } catch (Throwable $e) {
            return $this->errorResponse($e->getMessage(), 400);
        }
    }

    /**
     * Resolve custom schema model data for the [editRoles] action.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function resolveEditRolesSchema(int|string|null $id, array $context = []): array
    {
        $user = Users::withoutSiteScope()->with('roles')->findOrFail($id);

        return [
            'roles' => $user->roles
                ->map(fn ($role): array => [
                    'label' => (string) $role->name,
                    'value' => $role->id,
                ])
                ->values()
                ->all(),
        ];
    }

    public function assignScope(Request $request): JsonResponse
    {
        $userId = $request->input('id', $request->input('user_id'));

        $validator = Validator::make(
            array_merge($request->all(), ['id' => $userId]),
            [
                'id' => ['required', 'integer', 'exists:users,id'],
                'scope_type' => ['nullable', 'string'],
                'scope_ids' => ['nullable', 'array'],
            ]
        );

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $user = Users::withoutSiteScope()->findOrFail((int) $userId);
        $scopeType = $request->input('scope_type');

        if (is_array($scopeType) && array_key_exists('value', $scopeType)) {
            $scopeType = $scopeType['value'];
        }

        if (!is_string($scopeType) || trim($scopeType) === '') {
            $user->clearEntityScopes();

            return $this->successResponse(
                ['user_id' => $user->id, 'scopes' => []],
                'User entity scopes cleared successfully.'
            );
        }

        $registry = app(EntityScopeRegistry::class);
        $scope = $registry->get($scopeType);

        if ($scope === null) {
            return $this->errorResponse("Entity scope [{$scopeType}] is not registered.", 422);
        }

        $scopeIds = array_values(array_unique(array_filter(
            array_map(static function ($item): int {
                if (is_array($item) && array_key_exists('value', $item)) {
                    return (int) $item['value'];
                }

                return (int) $item;
            }, (array) $request->input('scope_ids', [])),
            static fn (int $id): bool => $id > 0
        )));

        $user->assignEntityScopes($scope['type'], $scopeIds, true);

        return $this->successResponse(
            [
                'user_id' => $user->id,
                'scopes' => $user->getEntityScopes(true),
            ],
            'User entity scope updated successfully.'
        );
    }

    /**
     * Resolve custom schema model data for the [assignScope] action.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function resolveAssignScopeSchema(int|string|null $id, array $context = []): array
    {
        $user = Users::withoutSiteScope()->findOrFail($id);
        $scopes = $user->getEntityScopes(true);

        if ($scopes === []) {
            return [
                'scope_type' => null,
                'scope_ids' => [],
            ];
        }

        $firstType = (string) array_key_first($scopes);
        $assignedIds = $scopes[$firstType];
        $scopeDef = app(EntityScopeRegistry::class)->get($firstType);

        if ($scopeDef === null) {
            return [
                'scope_type' => $firstType,
                'scope_ids' => [],
            ];
        }

        $rows = DB::table($scopeDef['table'])
            ->whereIn('id', $assignedIds)
            ->get(['id', $scopeDef['label_column']]);

        $formatted = $rows->map(fn ($row): array => [
            'label' => (string) ($row->{$scopeDef['label_column']} ?? $row->id),
            'value' => (int) $row->id,
        ])->values()->all();

        return [
            'scope_type' => $firstType,
            'scope_ids' => $formatted,
        ];
    }
}
