<?php

use App\Models\User;

return [
    /*
    |--------------------------------------------------------------------------
    | Self-Registration Shell Policy
    |--------------------------------------------------------------------------
    |
    | Controls how the public Sign Up shell behaves. Business rules (such as
    | mandatory administrator approval, allowed signup roles, or disabling
    | self-registration) can be tightened here once policies are finalized.
    |
    */
    'registration' => [
        'enabled' => filter_var(env('CMS_REGISTRATION_ENABLED', true), FILTER_VALIDATE_BOOL),
        'default_role' => User::ROLE_DND,
        'allowed_roles' => [
            User::ROLE_DND,
        ],
        'require_approval' => filter_var(env('CMS_REGISTRATION_REQUIRE_APPROVAL', false), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Local Demo Account Picker
    |--------------------------------------------------------------------------
    |
    | Enables one-click credential fill on the login page in local environments
    | only. Never active in staging or production environments.
    |
    */
    'demo_accounts' => [
        'enabled' => filter_var(env('CMS_DEMO_ACCOUNTS_ENABLED', true), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Planned Compliance Feature Gates (Business Rules Pending)
    |--------------------------------------------------------------------------
    |
    | Each compliance module stays gated off until its domain specification,
    | schema, authorization policy, and approval workflow are approved.
    |
    */
    'features' => [
        'compliance_audits' => filter_var(env('CMS_COMPLIANCE_AUDITS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'dealer_checklists' => filter_var(env('CMS_DEALER_CHECKLISTS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'corrective_actions' => filter_var(env('CMS_CORRECTIVE_ACTIONS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'workflow_notifications' => filter_var(env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'document_exports' => filter_var(env('CMS_DOCUMENT_EXPORTS_ENABLED', false), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Operational & SLA Placeholders
    |--------------------------------------------------------------------------
    */
    'sla' => [
        'default_response_hours' => 24,
        'timezone' => 'Asia/Manila',
    ],

    /*
    |--------------------------------------------------------------------------
    | Role Registry Metadata
    |--------------------------------------------------------------------------
    |
    | Active roles are enforced across middleware, seeders, and admin forms.
    | Additional compliance roles can be added to User::ROLES without a schema
    | migration because users.system_role is stored as string(50).
    |
    */
    'roles' => [
        User::ROLE_SYSTEM_ADMIN => [
            'name' => 'System Administrator',
            'scope' => 'Full enterprise access across all areas, branches, user accounts, and system administration.',
            'permissions' => [
                'Manage user accounts, reset temporary passwords, and configure area/branch assignments',
                'Maintain organization master data (Areas, Brands, Branches, and Departments)',
                'Review role definitions, audit trails, and system configuration policies',
                'Clear designated compliance files while preserving audit history, master data, and accounts',
            ],
        ],
        User::ROLE_DND => [
            'name' => 'DND (Dealers Network Development)',
            'scope' => 'Dealers Network Development workspace for dealership network oversight and upcoming compliance workflows.',
            'permissions' => [
                'Access the DND Compliance Dashboard and Compliance Hub shell',
                'Browse the Gateway dealer network directory across areas, branches, and brands',
                'Receive compliance alerts and notifications once workflow rules are enabled',
                'Manage personal profile information and account password',
            ],
        ],
    ],
];
