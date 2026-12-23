<?php

/**
 * ============================================================
 *  Navigation Map — myHealth Pharmacy & Hospital
 * ------------------------------------------------------------
 *  Single source of truth for the clinical sidebar and Ctrl+K
 *  quick-jump palette. Clinical workflows sit at the top;
 *  pharmacy inventory and compliance come next; corporate
 *  billing, finance, HR and system administration sit cleanly
 *  underneath so clinical staff stay focused on patients.
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/** Return the navigation tree, filtered to the current user's roles. */
function nav_items(): array
{
    $clinicalRoles   = [ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE, ROLE_LAB, ROLE_RECEPTIONIST, ROLE_SALES];
    $ipdRoles        = [ROLE_ADMIN, ROLE_MANAGER, ROLE_CLINICIAN, ROLE_NURSE, ROLE_PHARMACIST, ROLE_RECEPTIONIST];
    $labRoles        = [ROLE_ADMIN, ROLE_MANAGER, ROLE_LAB, ROLE_CLINICIAN, ROLE_NURSE, ROLE_PHARMACIST];
    $dispensingRoles = [ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_RECEPTIONIST, ROLE_SALES];
    $rxRoles         = [ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE];
    $stockMgrRoles   = [ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST];

    $all = [
        // ── CLINICAL & HOSPITAL ──────────────────────────────
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Dashboard',
            'icon'    => 'grid',
            'accent'  => 'clinical',
            'href'    => 'dashboard/index.php',
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Dispensing Counter',
            'icon'    => 'pill',
            'accent'  => 'clinical',
            'href'    => 'counter/index.php',
            'roles'   => $dispensingRoles,
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Visits & Triage',
            'icon'    => 'stethoscope',
            'accent'  => 'clinical',
            'href'    => 'visits/index.php',
            'roles'   => $clinicalRoles,
            'match'   => ['visits/view.php'],
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Prescriptions',
            'icon'    => 'rx',
            'accent'  => 'clinical',
            'href'    => 'prescriptions/index.php',
            'roles'   => $rxRoles,
            'match'   => ['prescriptions/view.php'],
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Wards & Beds (IPD)',
            'icon'    => 'bed',
            'accent'  => 'clinical',
            'href'    => 'wards/index.php',
            'roles'   => $ipdRoles,
            'match'   => ['wards/admission.php'],
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Laboratory',
            'icon'    => 'flask',
            'accent'  => 'clinical',
            'href'    => 'lab/index.php',
            'roles'   => $labRoles,
            'match'   => ['lab/order.php', 'lab/catalog.php'],
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Patients',
            'icon'    => 'users',
            'accent'  => 'clinical',
            'href'    => 'patients/index.php',
            'roles'   => $clinicalRoles,
            'match'   => ['patients/view.php'],
        ],
        [
            'section' => 'Clinical & Hospital',
            'label'   => 'Appointments',
            'icon'    => 'calendar',
            'accent'  => 'clinical',
            'href'    => 'appointments/index.php',
            'roles'   => $clinicalRoles,
        ],

        // ── PHARMACY & STOCK ─────────────────────────────────
        [
            'section'  => 'Pharmacy & Stock',
            'label'    => 'Medicines & Stock',
            'icon'     => 'box',
            'accent'   => 'pharmacy',
            'children' => [
                ['label' => 'Medicines & Catalog',    'icon' => 'pill',      'href' => 'modules/inventory/view_products.php'],
                ['label' => 'Add Medicine',           'icon' => 'plus',      'href' => 'modules/inventory/view_products.php?new=1'],
                ['label' => 'Import CSV',             'icon' => 'in',        'href' => 'modules/inventory/import_products.php',
                 'roles' => $stockMgrRoles],
                ['label' => 'Batches & Expiry',       'icon' => 'clock',     'href' => 'modules/inventory/batches.php'],
                ['label' => 'Stock Take',             'icon' => 'clipboard', 'href' => 'modules/inventory/stock_take.php',
                 'roles' => $stockMgrRoles],
                ['label' => 'Categories',             'icon' => 'layers',    'href' => 'modules/inventory/view_categories.php'],
                ['label' => 'Manufacturers / Brands', 'icon' => 'tag',       'href' => 'modules/inventory/view_brands.php'],
                ['label' => 'Units (UoM)',            'icon' => 'ruler',     'href' => 'modules/inventory/view_uom.php'],
            ],
        ],
        [
            'section'  => 'Pharmacy & Stock',
            'label'    => 'Purchasing',
            'icon'     => 'truck',
            'accent'   => 'pharmacy',
            'roles'    => $stockMgrRoles,
            'children' => [
                ['label' => 'Suppliers',          'icon' => 'building', 'href' => 'modules/purchasing/view_suppliers.php'],
                ['label' => 'Purchase Orders',    'icon' => 'cart',     'href' => 'modules/purchasing/manage_pos.php'],
                ['label' => 'Goods Received',     'icon' => 'in',       'href' => 'modules/purchasing/manage_grns.php'],
                ['label' => 'Reconcile Receipts', 'icon' => 'compare',  'href' => 'modules/purchasing/reconcile_grns.php',
                 'roles' => [ROLE_ADMIN]],
                ['label' => 'Supplier Payments',  'icon' => 'money',    'href' => 'modules/purchasing/payments.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Debit Notes',        'icon' => 'undo',     'href' => 'modules/purchasing/list_debit_notes.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
            ],
        ],

        // ── FINANCE & ACCOUNTING ─────────────────────────────
        [
            'section' => 'Finance & Accounting',
            'label'   => 'Insurance & SHA Claims',
            'icon'    => 'shield',
            'accent'  => 'finance',
            'href'    => 'claims/index.php',
            'roles'   => [ROLE_ADMIN, ROLE_MANAGER, ROLE_RECEPTIONIST, ROLE_PHARMACIST],
        ],
        [
            'section'  => 'Finance & Accounting',
            'label'    => 'Finance & Ledger',
            'icon'     => 'money',
            'accent'   => 'finance',
            'roles'    => [ROLE_ADMIN, ROLE_MANAGER],
            'children' => [
                ['label' => 'Daily Position',       'icon' => 'calendar', 'href' => 'finance/position.php'],
                ['label' => 'Cash Book',            'icon' => 'book',     'href' => 'finance/cashbook.php'],
                ['label' => 'Cash Count',           'icon' => 'calc',     'href' => 'finance/cash_count.php'],
                ['label' => 'Cash & Bank Accounts', 'icon' => 'wallet',   'href' => 'finance/accounts.php'],
                ['label' => 'Chart of Accounts',    'icon' => 'layers',   'href' => 'finance/chart_of_accounts.php'],
                ['label' => 'Journal Entries',      'icon' => 'file',     'href' => 'finance/journal.php'],
                ['label' => 'Invoice Payments',     'icon' => 'money',    'href' => 'invoices/payments.php'],
                ['label' => 'Payer Advances',       'icon' => 'in',       'href' => 'finance/advances.php'],
                ['label' => 'Staff Loans',          'icon' => 'user',     'href' => 'finance/loans.php'],
                ['label' => 'Investor Capital',     'icon' => 'trend',    'href' => 'finance/investors.php'],
                ['label' => 'Facility Assets',      'icon' => 'building', 'href' => 'finance/assets.php'],
                ['label' => 'Expenses',             'icon' => 'out',      'href' => 'expenses/index.php'],
            ],
        ],
        [
            'section'  => 'Finance & Accounting',
            'label'    => 'Reports & Statements',
            'icon'     => 'trend',
            'accent'   => 'finance',
            'roles'    => $stockMgrRoles,
            'children' => [
                ['label' => 'Balance Sheet',        'icon' => 'scale',   'href' => 'reports/balance_sheet.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Profit & Loss',        'icon' => 'trend',   'href' => 'reports/profit_loss.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Cash Flow Statement',  'icon' => 'wallet',  'href' => 'reports/cash_flow.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Trial Balance',        'icon' => 'layers',  'href' => 'reports/trial_balance.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'General Ledger',       'icon' => 'book',    'href' => 'reports/general_ledger.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Hospital Analytics',   'icon' => 'heart-pulse', 'href' => 'reports/hospital_analytics.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Controlled Drugs',     'icon' => 'shield',  'href' => 'reports/controlled_register.php',
                 'roles' => $stockMgrRoles],
                ['label' => 'Stock and Reorder',    'icon' => 'box',     'href' => 'reports/stock.php'],
                ['label' => 'Stock Value',          'icon' => 'wallet',  'href' => 'reports/stock_value.php'],
                ['label' => 'Sales & Dispensing',   'icon' => 'chart',   'href' => 'reports/sales.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Aged Receivables',     'icon' => 'clock',   'href' => 'reports/receivables.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Payer Statement',      'icon' => 'file',    'href' => 'reports/statement.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Aged Payables',        'icon' => 'clock',   'href' => 'reports/payables.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Supplier Statement',   'icon' => 'file',    'href' => 'reports/supplier_statement.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'VAT Summary',          'icon' => 'percent', 'href' => 'reports/vat.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'All Reports Hub',      'icon' => 'grid',    'href' => 'reports/index.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
            ],
        ],
        [
            'section'  => 'Finance & Accounting',
            'label'    => 'Billing & Corporate',
            'icon'     => 'invoice',
            'accent'   => 'finance',
            'roles'    => $dispensingRoles,
            'children' => [
                ['label' => 'Invoices & Receipts', 'icon' => 'invoice', 'href' => 'invoices/index.php'],
                ['label' => 'Payers / Customers',  'icon' => 'users',   'href' => 'modules/sales/list_customers.php'],
                ['label' => 'Proformas',           'icon' => 'report',  'href' => 'proformas/index.php'],
                ['label' => 'Credit Notes',        'icon' => 'undo',    'href' => 'credit_notes/index.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Goods Returns',       'icon' => 'in',      'href' => 'returns/index.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER]],
                ['label' => 'Corporate Quotes',    'icon' => 'file',    'href' => 'modules/sales/manage_quotes.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER, ROLE_SALES]],
                ['label' => 'Sales Orders',        'icon' => 'cart',    'href' => 'modules/sales/list_sales_orders.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER, ROLE_SALES]],
                ['label' => 'Delivery Notes',      'icon' => 'truck',   'href' => 'delivery_notes/index.php',
                 'roles' => [ROLE_ADMIN, ROLE_MANAGER, ROLE_SALES]],
            ],
        ],

        // ── ORGANIZATION ─────────────────────────────────────
        [
            'section' => 'Organization',
            'label'   => 'Notifications',
            'icon'    => 'bell',
            'accent'  => 'org',
            'href'    => 'notifications/index.php',
        ],
        [
            'section' => 'Organization',
            'label'   => 'Clinical Notes',
            'icon'    => 'edit',
            'accent'  => 'org',
            'href'    => 'notes/index.php',
        ],
        [
            'section'  => 'Organization',
            'label'    => 'Staff & HR',
            'icon'     => 'users',
            'accent'   => 'org',
            'roles'    => [ROLE_ADMIN, ROLE_MANAGER],
            'children' => [
                ['label' => 'Employees',      'icon' => 'users',    'href' => 'hr/employees.php'],
                ['label' => 'Departments',    'icon' => 'hospital', 'href' => 'hr/departments.php'],
                ['label' => 'Leave',          'icon' => 'calendar', 'href' => 'hr/leave.php'],
                ['label' => 'Leave Settings', 'icon' => 'cog',      'href' => 'hr/leave_settings.php',
                 'roles' => [ROLE_ADMIN]],
            ],
        ],
        [
            'section' => 'Organization',
            'label'   => 'My Leave',
            'icon'    => 'calendar',
            'accent'  => 'org',
            'href'    => 'hr/my_leave.php',
        ],
        [
            'section'  => 'Organization',
            'label'    => 'Users & Access',
            'icon'     => 'shield',
            'accent'   => 'org',
            'roles'    => [ROLE_ADMIN],
            'children' => [
                ['label' => 'Manage Users', 'icon' => 'users',     'href' => 'users/index.php'],
                ['label' => 'Add User',     'icon' => 'user-plus', 'href' => 'users/index.php?new=1'],
                ['label' => 'Permissions',  'icon' => 'key',       'href' => 'modules/users/view_permissions.php'],
                ['label' => 'Audit Trail',  'icon' => 'book',      'href' => 'users/audit.php'],
            ],
        ],
        [
            'section'  => 'Organization',
            'label'    => 'Settings',
            'icon'     => 'cog',
            'accent'   => 'org',
            'roles'    => [ROLE_ADMIN, ROLE_MANAGER],
            'children' => [
                ['label' => 'Facility Details', 'icon' => 'hospital', 'href' => 'modules/settings/company_detail.php'],
                ['label' => 'Currencies',       'icon' => 'money',    'href' => 'modules/settings/manage_currency.php'],
                ['label' => 'Start Again',      'icon' => 'trash',    'href' => 'modules/settings/reset_shop.php',
                 'roles' => [ROLE_ADMIN]],
            ],
        ],
    ];

    $visible = [];
    foreach (array_filter($all, 'nav_can_see') as $item) {
        if (isset($item['children'])) {
            $item['children'] = array_values(array_filter($item['children'], 'nav_can_see'));
            if (!$item['children'] && empty($item['href'])) {
                continue;
            }
        }
        $visible[] = $item;
    }
    return $visible;
}

/** True when the current user may see a nav item. */
function nav_can_see(array $item): bool
{
    if (current_role() === ROLE_STAFF) {
        if (empty($item['href'])) {
            return true;
        }
        return in_array($item['href'], staff_allowed_pages(), true);
    }

    if (empty($item['roles']) || is_admin()) {
        return true;
    }
    return user_has_role(...$item['roles']);
}

/** Detect whether a nav href matches the current request path. */
function nav_is_active(string $href): bool
{
    return $href !== '' && $href === nav_active_href();
}

/**
 * Which single nav item is the page you are on.
 * Matches exact paths + query params, plus declared detail sub-pages
 * (e.g. patients/view.php highlights Patients).
 */
function nav_active_href(): ?string
{
    static $answer = false;
    if ($answer !== false) {
        return $answer;
    }

    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $reqPath = rtrim(urldecode($reqPath), '/');
    parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $reqQuery);

    $best      = null;
    $bestScore = -1;

    foreach (nav_all_entries() as $entry) {
        $href = $entry['href'];
        $candidates = array_merge([$href], $entry['match'] ?? []);
        foreach ($candidates as $cand) {
            $path = rtrim((string) parse_url(url($cand), PHP_URL_PATH), '/');
            if ($path !== $reqPath) {
                continue;
            }
            parse_str((string) parse_url($cand, PHP_URL_QUERY), $navQuery);
            $matched = 0;
            foreach ($navQuery as $k => $v) {
                if (!array_key_exists($k, $reqQuery) || (string) $reqQuery[$k] !== (string) $v) {
                    continue 2;
                }
                $matched++;
            }
            // Exact href match beats a sibling `match` fallback by +0.5
            $score = ($cand === $href ? 1 : 0) + ($matched * 2);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best      = $href;
            }
        }
    }

    return $answer = $best;
}

/** Every nav entry with href + optional sibling match list. */
function nav_all_entries(): array
{
    static $flat = null;
    if ($flat !== null) {
        return $flat;
    }
    $flat = [];
    foreach (nav_items() as $item) {
        if (!empty($item['href'])) {
            $flat[] = ['href' => $item['href'], 'match' => $item['match'] ?? []];
        }
        foreach ($item['children'] ?? [] as $child) {
            if (!empty($child['href'])) {
                $flat[] = ['href' => $child['href'], 'match' => $child['match'] ?? []];
            }
        }
    }
    return $flat;
}

/** Every href in the menu, parents and children alike. */
function nav_all_hrefs(): array
{
    return array_map(static fn(array $e): string => $e['href'], nav_all_entries());
}

/** True when any child of a parent item is the active page. */
function nav_group_active(array $item): bool
{
    foreach ($item['children'] ?? [] as $child) {
        if (nav_is_active($child['href'])) {
            return true;
        }
    }
    return false;
}

/** Flattened navigation for the Ctrl-K quick-jump palette. */
function nav_flat(): array
{
    $out = [];
    foreach (nav_items() as $item) {
        $section = (string) ($item['section'] ?? 'General');
        $accent  = (string) ($item['accent']  ?? 'clinical');

        if (!empty($item['href'])) {
            $out[] = [
                'label'   => $item['label'],
                'group'   => $section,
                'section' => $section,
                'accent'  => $accent,
                'icon'    => $item['icon'] ?? 'grid',
                'href'    => url($item['href']),
            ];
        }
        foreach ($item['children'] ?? [] as $child) {
            if (empty($child['href'])) {
                continue;
            }
            $out[] = [
                'label'   => $child['label'],
                'group'   => $item['label'],
                'section' => $section,
                'accent'  => $accent,
                'icon'    => $child['icon'] ?? ($item['icon'] ?? 'box'),
                'href'    => url($child['href']),
            ];
        }
    }
    return $out;
}
