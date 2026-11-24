<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentMasterSeeder extends Seeder
{
    public const DEPARTMENTS = [
        [
            'code' => 'DND',
            'name' => 'Dealers Network Development',
            'description' => 'Dealership network compliance oversight, standards alignment, and dealer development.',
        ],
        [
            'code' => 'VEHICLE_SALES',
            'name' => 'Vehicle Sales Department',
            'description' => 'Vehicle sales operations, allocations, quotations, and vehicle invoicing.',
        ],
        [
            'code' => 'TREASURY',
            'name' => 'Treasury Department',
            'description' => 'Disbursements, fund transfers, banking operations, and cash management.',
        ],
        [
            'code' => 'STOCKYARD',
            'name' => 'Stockyard Management',
            'description' => 'Vehicle stockyard operations, yard storage, inspections, and dispatch.',
        ],
        [
            'code' => 'SERVICE',
            'name' => 'Service Division',
            'description' => 'Workshop service operations, warranty repairs, and customer servicing.',
        ],
        [
            'code' => 'SECURITY',
            'name' => 'Security Department',
            'description' => 'Branch physical security, guard posts, access control, and safety incidents.',
        ],
        [
            'code' => 'SALES_OPERATIONS',
            'name' => 'Sales Operations Department',
            'description' => 'Dealer sales operational policies, order management, and performance reporting.',
        ],
        [
            'code' => 'PURCHASING',
            'name' => 'Purchasing',
            'description' => 'Procurement of goods, equipment, office assets, and vendor management.',
        ],
        [
            'code' => 'PROPERTY_MANAGEMENT',
            'name' => 'Property Management Department',
            'description' => 'Dealership facility maintenance, lease administration, and infrastructure.',
        ],
        [
            'code' => 'PERMITS_LICENSES',
            'name' => 'Permits And Licenses',
            'description' => 'Government compliance, mayor\'s permits, DTI clearances, and regulatory filings.',
        ],
        [
            'code' => 'PARTS',
            'name' => 'Parts Department',
            'description' => 'Spare parts inventory, OEM parts ordering, warehouse, and dispatch.',
        ],
        [
            'code' => 'MARKETING',
            'name' => 'Marketing Division',
            'description' => 'Brand campaigns, marketing materials, promotions, digital assets, and events.',
        ],
        [
            'code' => 'MARKANE',
            'name' => 'Markane Manufacturing',
            'description' => 'Custom fabrication, utility truck body building, and manufacturing operations.',
        ],
        [
            'code' => 'LTO_REGISTRATION',
            'name' => 'LTO And Registration Department',
            'description' => 'LTO vehicle registration, CSR issuance, plate numbers, and OR/CR processing.',
        ],
        [
            'code' => 'INVENTORY',
            'name' => 'Inventory Division',
            'description' => 'Vehicle and asset inventory auditing, count reconciliation, and stock movement.',
        ],
        [
            'code' => 'INSURANCE',
            'name' => 'Insurance Department',
            'description' => 'Comprehensive automotive insurance policies, renewals, and claims coordination.',
        ],
        [
            'code' => 'IT',
            'name' => 'Information Technology Department',
            'description' => 'Information technology systems, hardware, networks, emails, and IT support.',
        ],
        [
            'code' => 'HR',
            'name' => 'Human Resources Division',
            'description' => 'Manpower recruitment, payroll, employee relations, training, and benefits.',
        ],
        [
            'code' => 'FINANCIAL_REPORTING_BIR',
            'name' => 'Financial Reporting And Bir Compliance Department',
            'description' => 'Financial statements, tax filings, BIR compliance, and government tax audits.',
        ],
        [
            'code' => 'EXECUTIVE_OFFICE',
            'name' => 'Executive Office',
            'description' => 'Executive directives, management endorsements, and corporate governance.',
        ],
        [
            'code' => 'CUSTOMER_EXPERIENCE',
            'name' => 'Customer Experience Division',
            'description' => 'Customer satisfaction, CSI scores, customer feedback, and dispute resolution.',
        ],
        [
            'code' => 'CREDIT_COLLECTION',
            'name' => 'Credit And Collection Department',
            'description' => 'Credit background checks, bank financing approvals, and credit collection.',
        ],
        [
            'code' => 'BPM',
            'name' => 'Business Process Management Department',
            'description' => 'Standard operating procedures, process workflows, forms, and quality management.',
        ],
        [
            'code' => 'BUSINESS_DEVELOPMENT',
            'name' => 'Business Development Division',
            'description' => 'Dealership network expansion, OEM brand partnerships, and strategic initiatives.',
        ],
        [
            'code' => 'AREA_OPERATIONS',
            'name' => 'Area Operation Department',
            'description' => 'Regional operational oversight, branch supervision, and regional coordination.',
        ],
        [
            'code' => 'AFTERSALES',
            'name' => 'Aftersales Division',
            'description' => 'Total aftersales operations, parts & service integration, and customer retention.',
        ],
        [
            'code' => 'ACCOUNTS_RECEIVABLE',
            'name' => 'Accounts Receivable Department',
            'description' => 'Customer billing, sales invoicing, collection verification, and receivables ledger.',
        ],
        [
            'code' => 'ACCOUNTS_PAYABLE',
            'name' => 'Accounts Payable Department',
            'description' => 'Vendor billing, check vouchers, disbursements, and supplier payment processing.',
        ],
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $department) {
            Department::updateOrCreate(
                ['name' => $department['name']],
                [
                    'code' => $department['code'],
                    'description' => $department['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
