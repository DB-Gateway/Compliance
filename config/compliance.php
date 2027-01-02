<?php

use App\Models\User;

return [
    /*
    |--------------------------------------------------------------------------
    | Account Provisioning Policy (SPEC-001 §2)
    |--------------------------------------------------------------------------
    |
    | Public self-registration is removed. System Administrators and bootstrap
    | code seeders are the sole account creators.
    |
    */
    'provisioning' => [
        'mode' => 'admin_only',
        'public_signup_enabled' => false,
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
    | Compliance Module Feature Gates
    |--------------------------------------------------------------------------
    |
    | Modules remain gated until their domain specification, schema,
    | authorization policy, and workflows are approved.
    |
    */
    'features' => [
        // Kept off until all cross-department closure protections are complete.
        'dealer_operational_status' => filter_var(env('CMS_DEALER_OPERATIONAL_STATUS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'permits_licenses' => filter_var(env('CMS_PERMITS_LICENSES_ENABLED', true), FILTER_VALIDATE_BOOL),
        'sales_support' => filter_var(env('CMS_SALES_SUPPORT_ENABLED', true), FILTER_VALIDATE_BOOL),
        'inventory' => filter_var(env('CMS_INVENTORY_ENABLED', true), FILTER_VALIDATE_BOOL),
        'compliance_audits' => filter_var(env('CMS_COMPLIANCE_AUDITS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'dealer_checklists' => filter_var(env('CMS_DEALER_CHECKLISTS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'corrective_actions' => filter_var(env('CMS_CORRECTIVE_ACTIONS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'workflow_notifications' => filter_var(env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', true), FILTER_VALIDATE_BOOL),
        'dnd_lease_reminders' => filter_var(env('CMS_DND_LEASE_REMINDERS_ENABLED', env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', true)), FILTER_VALIDATE_BOOL),
        'dnd_document_notifications' => filter_var(env('CMS_DND_DOCUMENT_NOTIFICATIONS_ENABLED', env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', true)), FILTER_VALIDATE_BOOL),
        'dnd_reports' => filter_var(env('CMS_DND_REPORTS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'dnd_reports_history_ui_for_dnd' => filter_var(env('CMS_DND_REPORTS_HISTORY_UI_FOR_DND', false), FILTER_VALIDATE_BOOL),
        'document_exports' => filter_var(env('CMS_DOCUMENT_EXPORTS_ENABLED', false), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Operational & SLA Configuration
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
            'workspaces' => ['Administration', 'Dealer Development', 'Supporting Documents'],
            'permissions' => [
                'Manage accounts, roles, passwords, and assignments',
                'Maintain organization master data, review audit logs, and reset designated compliance data',
                'Manage dealer development records and upload financial statements',
            ],
            'features' => [
                'permits_licenses' => [
                    'workspaces' => ['Permits & Licenses', 'Company Documents'],
                    'permissions' => ['Manage company documents, dealership permits, and renewals'],
                ],
            ],
        ],
        User::ROLE_DND => [
            'workspaces' => ['DND Compliance Dashboard', 'Dealer Development', 'Dealer Network', 'Compliance Hub'],
            'permissions' => [
                'Manage dealer applications, supporting files, lease decisions, and project records',
                'Browse the dealer network within the assigned area or across all areas when unassigned',
            ],
            'features' => [
                'permits_licenses' => [
                    'workspaces' => ['Company Documents'],
                    'permissions' => ['View company documents and download shared permit files'],
                ],
            ],
        ],
        User::ROLE_PERMITS_LICENSES => [
            'workspaces' => ['Dealer Network', 'Compliance Hub'],
            'permissions' => ['Browse the dealer network within the assigned area or across all areas when unassigned'],
            'features' => [
                'permits_licenses' => [
                    'workspaces' => ['Permits & Licenses', 'Company Documents', 'Renewals'],
                    'permissions' => [
                        'Maintain versioned company documents and browse completed dealer folders',
                        'Manage site permits, address reviews, and prerequisite decisions',
                        'Process Business Permits, track receipts and certified copies, and manage renewals',
                    ],
                ],
            ],
        ],
        User::ROLE_BIR => [
            'workspaces' => ['BIR Compliance Dashboard', 'Supporting Documents', 'Dealer Network', 'Compliance Hub'],
            'permissions' => [
                'Review DND dealer records, document gaps, and renewal activity',
                'Download shared DND supporting files and upload company financial statements',
            ],
            'features' => [
                'permits_licenses' => [
                    'permissions' => ['Download shared corporate documents from dealer records'],
                ],
            ],
        ],
        User::ROLE_SALES_SUPPORT => [
            'workspaces' => ['Sales Support Dashboard', 'Compliance Hub'],
            'permissions' => ['Review LTO activity categories on the dashboard'],
            'features' => [
                'sales_support' => [
                    'workspaces' => ['LTO Application', 'LTO Renewal'],
                    'permissions' => [
                        'Save draft application requirements and supporting files',
                        'Review the LTO renewal requirements',
                    ],
                ],
            ],
        ],
        User::ROLE_INVENTORY => [
            'workspaces' => ['Inventory Dashboard', 'Compliance Hub'],
            'permissions' => ['Review assigned LTO renewal unsold-unit tasks in the shared queue'],
            'features' => [
                'inventory' => [
                    'workspaces' => ['Renewal Tasks'],
                    'permissions' => [
                        'View site, applicant company, and renewal unsold-unit task status',
                        'Maintain unsold-unit lists and complete renewal tasks',
                    ],
                ],
            ],
        ],
    ],
];
