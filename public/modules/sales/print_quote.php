<?php

/**
 * ============================================================
 *  Print Quotation (PDF)
 * ------------------------------------------------------------
 *  Uses the unified ClinicalPdfRenderer via stream_document_pdf()
 *  for high-density A4 output, zero SKU clutter, strict SSRF
 *  protection (isRemoteEnabled = false), and consistent branding.
 * ============================================================
 */

require_once __DIR__ . '/../bootstrap.php';
\MyHealth\Core\Auth\AccessControl::requireCapability(\MyHealth\Core\Auth\AccessControl::CAP_CORPORATE_SALES);
require_once __DIR__ . '/../../../includes/document_pdf.php';

use MyHealth\Core\Documents\ClinicalPdfRenderer;

$quote_id = input_int($_GET, 'quote_id') ?? input_int($_GET, 'id');
if ($quote_id === null || $quote_id <= 0) {
    flash('error', 'No quotation specified.');
    redirect('modules/sales/manage_quotes.php');
}

$quote = db_one(
    "SELECT q.*,
            " . customer_name_sql('c') . " AS customer_name,
            c.company_name, c.first_name, c.last_name, c.location AS customer_location,
            c.email AS customer_email, c.phone AS customer_phone, c.tax_pin,
            cur.code AS currency_code, cur.symbol AS currency_symbol,
            TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS preparer_name
       FROM quotes q
       LEFT JOIN customers c   ON q.customer_id = c.customer_id
       LEFT JOIN currencies cur ON q.currency_id = cur.currency_id
       LEFT JOIN users u       ON q.prepared_by = u.user_id
      WHERE q.quote_id = :quote_id",
    [':quote_id' => $quote_id]
);

if (!$quote) {
    flash('error', 'Quotation not found.');
    redirect('modules/sales/manage_quotes.php');
}

$pSql  = ClinicalPdfRenderer::productColumnsSql('p', 'uom');
$items = db_all(
    "SELECT qi.*, p.name AS product_name{$pSql['select']}
       FROM quote_items qi
       LEFT JOIN products p ON qi.product_id = p.product_id
       {$pSql['join']}
      WHERE qi.quote_id = :quote_id
      ORDER BY qi.quote_item_id ASC",
    [':quote_id' => $quote_id]
);

$symbol       = $quote['currency_symbol'] ?: ($quote['currency_code'] ?: 'KES');
$customerName = customer_display_name($quote);

$custLines = [];
if ($contact = customer_contact_name($quote)) {
    $custLines[] = 'Attn: ' . $contact;
}
if (!empty($quote['customer_location'])) {
    $custLines[] = $quote['customer_location'];
}
if (!empty($quote['customer_phone'])) {
    $custLines[] = 'Phone: ' . $quote['customer_phone'];
}
if (!empty($quote['customer_email'])) {
    $custLines[] = $quote['customer_email'];
}
if (!empty($quote['tax_pin'])) {
    $custLines[] = 'PIN: ' . $quote['tax_pin'];
}

$meta = [
    ['Quote Ref', $quote['quote_number']],
    ['Issue Date', fmt_date($quote['issue_date'])],
];
if (!empty($quote['expiry_date'])) {
    $meta[] = ['Valid Until', fmt_date($quote['expiry_date']), '#dc2626'];
}
if (!empty($quote['status'])) {
    $meta[] = ['Status', ucfirst((string) $quote['status'])];
}

$rows = [];
foreach ($items as $item) {
    $disc = (float) ($item['discount'] ?? 0);
    $rows[] = [
        'name'       => ClinicalPdfRenderer::formatProductLabel($item),
        'qty'        => ClinicalPdfRenderer::formatQty((float) $item['quantity'], $item['uom_abbr'] ?? null),
        'unit_price' => money($item['unit_price'], $symbol),
        'discount'   => $disc > 0.005 ? '- ' . money($disc, $symbol) : '—',
        'subtotal'   => money($item['subtotal'], $symbol),
        'note'       => $item['note'] ?? null,
    ];
}

$totals = [
    ['Subtotal', money($quote['subtotal'], $symbol)],
    ['Discount', '- ' . money($quote['discount_amount'], $symbol), (float) ($quote['discount_amount'] ?? 0) > 0.005],
    ['Tax', money($quote['tax_amount'], $symbol), (float) ($quote['tax_amount'] ?? 0) > 0.005],
];

$preparer = trim((string) ($quote['preparer_name'] ?? ''));

stream_document_pdf([
    'title'           => 'QUOTATION',
    'filename'        => pdf_document_filename('Quote', $quote['quote_number']),
    'download'        => !empty($_GET['dl']),
    'cancelled'       => ($quote['status'] ?? '') === 'cancelled',
    'meta'            => $meta,
    'customer_label'  => 'Quote For',
    'customer_name'   => $customerName,
    'customer_lines'  => $custLines,
    'secondary_label' => 'Prepared By',
    'secondary_lines' => [$preparer !== '' ? $preparer : 'Sales Representative'],
    'items'           => $rows,
    'totals'          => $totals,
    'grand'           => ['Total', money($quote['total_amount'], $symbol)],
    'pay_to'          => company_payment_details($quote['quote_number'] ?? null),
    'notes'           => $quote['notes'] ?? null,
    'terms'           => $quote['terms'] ?? null,
    'tax_note'        => $quote['tax_note'] ?? null,
    'terms_label'     => 'Terms & Conditions',
    'footer'          => 'Thank you for choosing ' . APP_NAME . ' · Questions? Please contact our pharmacy & billing desk.',
]);
