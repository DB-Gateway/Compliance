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
        'permits_licenses' => filter_var(env('CMS_PERMITS_LICENSES_ENABLED', true), FILTER_VALIDATE_BOOL),
        'sales_support' => filter_var(env('CMS_SALES_SUPPORT_ENABLED', true), FILTER_VALIDATE_BOOL),
        'compliance_audits' => filter_var(env('CMS_COMPLIANCE_AUDITS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'dealer_checklists' => filter_var(env('CMS_DEALER_CHECKLISTS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'corrective_actions' => filter_var(env('CMS_CORRECTIVE_ACTIONS_ENABLED', false), FILTER_VALIDATE_BOOL),
        'workflow_notifications' => filter_var(env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', true), FILTER_VALIDATE_BOOL),
        'dnd_lease_reminders' => filter_var(env('CMS_DND_LEASE_REMINDERS_ENABLED', env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', true)), FILTER_VALIDATE_BOOL),
        'dnd_document_notifications' => filter_var(env('CMS_DND_DOCUMENT_NOTIFICATIONS_ENABLED', env('CMS_WORKFLOW_NOTIFICATIONS_ENABLED', true)), FILTER_VALIDATE_BOOL),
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
            'name' => 'System Administrator',
            'scope' => 'Full enterprise access across all areas, branches, user accounts, compliance modules, and system administration.',
            'permissions' => [
                'Manage user accounts, reset temporary passwords, and configure area/branch assignments',
                'Maintain organization master data (Areas, Brands, Branches, and Departments)',
                'Review role definitions, audit trails, system configuration policies, and Permits & Licenses records',
                'Clear designated compliance files while preserving audit history, master data, and accounts',
            ],
        ],
        User::ROLE_DND => [
            'name' => 'DND (Dealers Network Development)',
            'scope' => 'Dealers Network Development workspace for dealership network oversight and distributor application workflows.',
            'permissions' => [
                'Access the DND Compliance Dashboard, Dealer Development workspace, and Compliance Hub',
                'Browse the Gateway dealer network directory across areas, branches, and brands',
                'Read and download corporate VAT Form 2303, SEC Registration, and GIS files for distributor submissions',
                'Receive compliance alerts and manage personal profile information and account password',
            ],
        ],
        User::ROLE_PERMITS_LICENSES => [
            'name' => 'Permits & Licenses',
            'scope' => 'Network-wide legal company document repository, dealership site permits, green prerequisite gate, and business permit applications.',
            'permissions' => [
                'Maintain versioned legal company VAT Registration (Form 2303), SEC Registration, and GIS files',
                'Manage dealership site permits, address verification reviews, applicability decisions, DTI/CGLI/Bond, and Site BIR OCN/TIN',
                'Start, submit, resubmit, and record issued Business Permits with separate Receipt and CTC tracking',
                'Receive automated permit expiry notifications (2-month prompts and 6-month/2-month PCO renewal reminders)',
            ],
        ],
        User::ROLE_BIR => [
            'name' => 'BIR Team',
            'scope' => 'Network-wide Financial Reporting & BIR Compliance workspace synced with DND dealer applications.',
            'permissions' => [
                'Access the BIR Compliance Dashboard mirroring DND activity, lacking documents, and renewal tracking',
                'Browse the Supporting Documents directory synced live with dealers created in DND',
                'Inspect synced DND dealer records and download shared supporting files',
                'Receive compliance alerts and manage personal profile information and account password',
            ],
        ],
        User::ROLE_SALES_SUPPORT => [
            'name' => 'Sales Support',
            'scope' => 'Sales Support workspace for LTO dealership accreditation.',
            'permissions' => [
                'Access the Sales Support Dashboard and LTO application and renewal pages',
                'Review the preparation requirements for each LTO workflow',
                'View personal notifications and manage profile information and account password',
            ],
        ],
    ],
];
