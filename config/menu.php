<?php

declare(strict_types=1);

return [
    'module' => [
        'name' => 'Core',
        'title' => 'System Administration',
        'icon' => 'settings-2-outline',

        'middleware' => [
            'auth:api',
        ],

        'children' => [

            /*
            |--------------------------------------------------------------------------
            | Tenant Management
            |--------------------------------------------------------------------------
            */
            [
                'name' => 'tenancy',
                'title' => 'Tenant Management',
                'icon' => 'layers-outline',

                'children' => [
                    [
                        'name' => 'tenants',
                        'title' => 'Tenants',
                        'type' => 'resource',
                        'icon' => 'briefcase-outline',
                        'model' => true,
                        'resolver' => true,

                        'permissions' => [
                            'view' => 'View tenants',
                            'create' => 'Register tenants',
                            'update' => 'Update tenants',
                            'delete' => 'Delete tenants',
                        ],

                        'actions' => [
                            'activate' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Activate tenants',
                                'icon' => 'pi pi-check-circle',
                                'scope' => 'bulk',
                                'confirm' => true,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'suspend' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Suspend tenants',
                                'icon' => 'pi pi-ban',
                                'scope' => 'bulk',
                                'confirm' => true,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                        ],
                    ],

                    [
                        'name' => 'tenant-domains',
                        'title' => 'Tenant Domains',
                        'type' => 'resource',
                        'icon' => 'globe-2-outline',
                        'model' => false,

                        'permissions' => [
                            'view' => 'View tenant domains',
                            'create' => 'Add tenant domain',
                            'update' => 'Update tenant domain',
                            'delete' => 'Delete tenant domain',
                        ],

                        'actions' => [
                            'verify' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Verify domain ownership',
                                'icon' => 'pi pi-verified',
                                'scope' => 'row',
                                'confirm' => true,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                        ],
                    ],

                    [
                        'name' => 'sites',
                        'title' => 'Sites & Branches',
                        'type' => 'resource',
                        'icon' => 'pin-outline',
                        'model' => true,

                        'permissions' => [
                            'view' => 'View sites',
                            'create' => 'Create sites',
                            'update' => 'Update sites',
                            'delete' => 'Delete sites',
                        ],
                    ],
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | Access Management
            |--------------------------------------------------------------------------
            */
            [
                'name' => 'access',
                'title' => 'Access Management',
                'icon' => 'shield-outline',

                'children' => [
                    [
                        'name' => 'users',
                        'title' => 'Users',
                        'type' => 'resource',
                        'icon' => 'people-outline',
                        'model' => true, // Receives tenant_id & site_id automatically

                        'permissions' => [
                            'view' => 'View users',
                            'create' => 'Create users',
                            'update' => 'Update users',
                            'delete' => 'Delete users',
                        ],

                        'actions' => [
                            'activate' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Activate users',
                                'icon' => 'pi pi-check-circle',
                                'scope' => 'bulk',
                                'confirm' => true,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'deactivate' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Deactivate users',
                                'icon' => 'pi pi-ban',
                                'scope' => 'bulk',
                                'confirm' => true,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'assignRoles' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Assign Roles to User',
                                'icon' => 'pi pi-user-edit',
                                'scope' => 'page',
                                'confirm' => false,
                                'schema' => true,
                                'presentation' => 'dialog',
                            ],
                            'editRoles' => [
                                'method' => 'POST',
                                'permissionLabel' => 'View and Edit User Roles',
                                'icon' => 'pi pi-user-edit',
                                'scope' => 'row',
                                'confirm' => false,
                                'schema' => true,
                                'resolver' => true,
                                'presentation' => 'dialog',
                            ],
                            'assignScope' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Assign Entity Scope to User',
                                'icon' => 'pi pi-link',
                                'scope' => 'row',
                                'confirm' => false,
                                'schema' => true,
                                'resolver' => true,
                                'presentation' => 'dialog',
                            ],
                            'login' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Login as user',
                                'icon' => 'pi pi-sign-in',
                                'hidden' => true,
                                'scope' => 'page',
                                'confirm' => false,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'logout' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Logout user',
                                'icon' => 'pi pi-sign-out',
                                'hidden' => true,
                                'scope' => 'page',
                                'confirm' => false,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'register' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Register user',
                                'icon' => 'pi pi-user-plus',
                                'hidden' => true,
                                'scope' => 'page',
                                'confirm' => false,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'forgotPassword' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Forgot password',
                                'icon' => 'pi pi-question-circle',
                                'hidden' => true,
                                'scope' => 'page',
                                'confirm' => false,
                                'schema' => false,
                                'presentation' => 'dialog',
                            ],
                            'resetPassword' => [
                                'method' => 'POST',
                                'permissionLabel' => 'Reset user passwords',
                                'icon' => 'pi pi-key',
                                'scope' => 'row',
                                'confirm' => true,
                                'schema' => true,
                                'presentation' => 'dialog',
                            ],
                        ],
                    ],

                    [
                        'name' => 'roles',
                        'title' => 'Roles Management',
                        'type' => 'resource',
                        'icon' => 'award-outline',
                        'model' => true,
                        'tenancy' => true, // Tenant-scoped: each tenant has their own roles
                        'site' => false,    // Roles apply across all sites of a tenant

                        'permissions' => [
                            'view' => 'View roles',
                            'create' => 'Create roles',
                            'update' => 'Update roles',
                            'delete' => 'Delete roles',
                        ],

                        // 'actions' => [
                        //     'assignPermissions' => [
                        //         'method' => 'POST',
                        //         'permissionLabel' => 'Assign permissions to role',
                        //         'icon' => 'pi pi-shield',
                        //         'scope' => 'row',
                        //         'confirm' => false,
                        //         'schema' => true,
                        //         'presentation' => 'dialog',
                        //     ],
                        // ],
                    ],

                    [
                        'name' => 'permissions',
                        'title' => 'Permissions Management',
                        'type' => 'resource',
                        'icon' => 'lock-outline',
                        'model' => false,
                        'tenancy' => false, // Global system permissions (no tenant_id)
                        'site' => false,
                        'hidden' => true, // Permissions are managed via roles, not directly

                        'permissions' => [
                            'view' => 'View permissions',
                        ],
                    ],
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | System Configuration
            |--------------------------------------------------------------------------
            */
            [
                'name' => 'configuration',
                'title' => 'Configuration',
                'icon' => 'options-2-outline',

                'children' => [
                    [
                        'name' => 'settings',
                        'title' => 'Settings',
                        'type' => 'resource',
                        'icon' => 'options-outline',
                        'model' => false,

                        'permissions' => [
                            'view' => 'View system settings',
                            'update' => 'Update system settings',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
