<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionTableSeeder extends Seeder
{
    public function run()
    {
        $permissions = [
            //organisation starts
            'role-view',
            'role-create',
            'role-edit',
            'role-delete',
            'user-view',
            'user-create',
            'user-edit',
            'user-delete',
            'user-salary-view',
            'user-salary-create',
            'user-salary-edit',
            'user-org-tree-view',
            'user-import',
            'department-view',
            'department-create',
            'department-edit',
            'department-delete',
            'designation-view',
            'designation-create',
            'designation-edit',
            'designation-delete',
            'location-view',
            'location-create',
            'location-edit',
            'location-delete',
            'business_unit-view',
            'business_unit-create',
            'business_unit-edit',
            'business_unit-delete',
            //Channel Partner starts
            'developer-view',
            'developer-create',
            'developer-edit',
            'developer-delete',
            'company-bank-view',
            'company-bank-create',
            'company-bank-edit',
            'company-bank-delete',
            // 'developer_ladder-view',
            // 'developer_ladder-create',
            // 'developer_ladder-edit',
            // 'developer_ladder-delete',
            'project-view',
            'project-create',
            'project-edit',
            'project-delete',
            // 'project_ladder-view',
            // 'project_ladder-create',
            // 'project_ladder-edit',
            // 'project_ladder-delete',
            'booking-view',
            'booking-edit',
            'booking-create',
            'booking-delete',
            'booking-status-update',
            'booking-send-mail',
            'payment-view',
            'payment-create',
            'payment-edit',
            'payment-delete',
            'incentive-slab-view',
            'incentive-slab-create',
            'incentive-slab-edit',
            'incentive-slab-delete',
            'incentive-calculation-view',
            'incentive-calculation-create',
            'incentive-breakdown-view',
            'incentive-hierarchy-view',
            'incentive-ledger-view',
            'team-costing-view',
            // 'expense-view',
            // 'expense-create',
            // 'expense-edit',
            // 'expense-delete',
            // 'vendor-view',
            // 'vendor-create',
            // 'vendor-edit',
            // 'vendor-delete',
            // 'payment_method-view',
            // 'payment_method-create',
            // 'payment_method-edit',
            // 'payment_method-delete',
            // 'configuration-view',
            // 'configuration-create',
            // 'configuration-edit',
            // 'configuration-delete',
            //on hold now
            'indent-view-all',
            'indent-view-own',
            'indent-create',
            'indent-edit',
            'indent-delete',

            // 'indent-payment-conclude',
            // 'reimbursement-view-all',
            // 'reimbursement-view-own',
            // 'reimbursement-create',
            // 'reimbursement-edit',
            // 'reimbursement-delete',
            // 'reimbursement-settlement',
            // 'referral-template-view',
            // 'referral-template-create',
            // 'referral-template-edit',
            // 'referral-template-delete',
            // 'referral-client-view',
            // 'referral-client-create',
            // 'referral-client-edit',
            // 'referral-client-delete',
            // 'referral-client-send-email',
            // 'response-view',
            // 'response-edit',
            // 'project-offer-view',
            // 'project-offer-create',
            // 'project-offer-edit',
            // 'project-offer-send-image-email',
            // 'project-offer-send-pdf-email',
            //Mandate Starts
            'mandate_project-view',
            'mandate_project-create',
            'mandate_project-edit',
            'mandate_project-delete',

            'channel-partner-view',
            'channel-partner-create',
            'channel-partner-edit',
            'channel-partner-delete',

            'client-enquiry-view',
            'client-enquiry-create',
            'client-enquiry-edit',
            'client-enquiry-delete',

            'mandate-booking-view',
            'mandate-booking-create',
            'mandate-booking-edit',
            'mandate-booking-approve',
            'brokerage-ledgers-pay',
            'brokerage-ledgers-view',

            // Mandate ledger
            'mandate-booking-ledger-view',
            'mandate-booking-ledger-create',
            'mandate-booking-ledger-delete',

            
            
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web']
            );
        }
    }
}
