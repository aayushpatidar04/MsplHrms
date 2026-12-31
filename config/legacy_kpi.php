<?php

// How the old KPI software's free-text branches, departments and roles map to HRMS masters.
// Edit before running `php artisan kpi:import` if your structure differs.
return [
    'company_code' => 'MSPL',
    'employee_code_prefix' => 'KPI',
    'branches' => ['Mumbai' => 'MUM', 'Navi Mumbai' => 'MAH', 'Ahmedabad' => 'AMD', 'Bengaluru' => 'BLR', 'Faridabad' => 'FBD', 'Core-Division' => 'MUM'],
    // old department name => parent HRMS department code
    'departments' => [
        'Sales' => 'SAL', 'Marketing' => 'SAL', 'Production' => 'BOP', 'Ahmedabad' => 'BOP', 'Mumbai Operations' => 'BOP', 'Power Secrets' => 'BOP', 'AHD Accounts' => 'FIN',
        'GGN Service Sales' => 'SVS', 'Mahape Sales' => 'SAL', 'AHD Service' => 'SRV', 'ELV Projects' => 'PRJ', 'Electrical Projects' => 'PRJ', 'AHD Sales' => 'SAL', 'AHD Operations' => 'BOP',
        'AHD channel sales & logistics' => 'LOG', 'Blr Sales' => 'SAL', 'Blr Service' => 'SRV', 'HO Accounts' => 'FIN', 'Sales Faridabad' => 'SAL', 'Service Faridabad' => 'SRV', 'GGN Service' => 'SRV', 'MSPL MAHAPE' => 'SAL',
    ],
    'default_department' => 'BOP',
    // old role => [HRMS role, hierarchy level]
    'roles' => ['Admin' => ['management', 1], 'Branch Manager' => ['department_head', 2], 'Service Manager' => ['functional_manager', 3], 'Manager' => ['functional_manager', 3], 'Employee' => ['executive', 4], 'Co-ordinator' => ['executive', 4]],
    // The old code gave Branch Managers of these departments the managers of their whole branch.
    'branch_wide_departments' => ['AHD Sales'],
    // Months this recent stay open when they still hold unapproved entries, so managers can finish approving in HRMS.
    'open_months' => 3,
];
