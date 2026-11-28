<?php

namespace App\Support;

/**
 * Document evidence for the synthetic dealer entries in the DND list.
 * Dates represent the recorded term, including while a replacement is pending.
 */
final class DndDashboardExamples
{
    public const APPLICATIONS = [
        'dd-2026-006' => [
            'region' => 'NCR District 1',
            'done' => ['dealer-information'],
            'missing' => ['lease.tax_declaration_file', 'lease.site_plan_file', 'project_plan.occupancy_permit_file'],
        ],
        'dd-2026-005' => [
            'region' => 'North Luzon',
            'done' => ['dealer-information', 'lease-details'],
            'missing' => ['project_plan.final_architectural_plan_file', 'project_plan.building_permit_file'],
        ],
        'dd-2026-004' => [
            'region' => 'NCR District 4',
            'done' => ['dealer-information', 'documents', 'project-plan-billing'],
            'missing' => ['lease.rpt_file', 'lease.site_plan_file'],
        ],
        'dd-2026-003' => [
            'region' => 'Visayas',
            'done' => ['dealer-information', 'documents', 'lease-details', 'project-plan-billing'],
            'missing' => [],
        ],
        'dd-2026-002' => [
            'region' => 'South Mindanao',
            'done' => ['dealer-information', 'documents', 'lease-details'],
            'missing' => ['project_plan.certificate_of_completion_file'],
        ],
        'dd-2026-001' => [
            'region' => 'NCR District 4',
            'done' => [],
            'missing' => ['lease.lease_contract_file', 'lease.tax_declaration_file', 'lease.rpt_file', 'project_plan.building_permit_file', 'project_plan.occupancy_permit_file'],
        ],
    ];

    // Sample renewal activity belongs to the dealer identified by each key.
    public const RENEWALS = [
        'dd-2026-005' => [
            'document' => 'Lease Contract', 'lease' => true, 'validity' => '2027-02-28',
            'updated' => '2026-11-27 15:40', 'progress' => 'preparing',
            'prerequisites' => ['Signed renewal agreement' => false, 'New lease end date' => true],
        ],
        'dd-2026-006' => [
            'document' => 'Real Property Tax Document', 'lease' => false, 'validity' => '2026-10-31',
            'updated' => '2026-11-26 11:20', 'progress' => 'review', 'prerequisites' => [],
        ],
        'dd-2026-003' => [
            'document' => 'Lease Contract', 'lease' => true, 'validity' => '2028-10-31',
            'updated' => '2026-11-24 09:15', 'progress' => 'completed',
            'prerequisites' => ['Signed renewal agreement' => true, 'New lease end date' => true],
        ],
    ];
}
