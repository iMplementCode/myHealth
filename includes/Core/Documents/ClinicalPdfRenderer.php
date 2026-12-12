<?php

/**
 * ============================================================
 *  ClinicalPdfRenderer — High-Density Medical & Pharmacy PDFs
 * ------------------------------------------------------------
 *  Unified, reusable OOP PDF renderer (Dompdf) for all A4
 *  clinical and commercial documents:
 *    • Invoices, Proformas, Quotations, Sales Orders,
 *      Purchase Orders, Goods Received Notes, Credit Notes,
 *      Debit Notes
 *    • Delivery Notes & Goods Return Notes (quantity-only +
 *      verification signatures)
 *    • Payment / Expense Vouchers & Clinical/Internal Notes
 *
 *  Design goals:
 *    1. High density: 10mm A4 margins, compact clinical header,
 *       single-line zebra-striped item matrix, dynamic Discount
 *       column (hidden when unused), side-by-side Payment/Notes
 *       and Totals block → 28–34+ products fit cleanly on Page 1.
 *    2. Zero SKU clutter: never prints internal SKU codes on
 *       customer, patient, or supplier documents.
 *    3. Security & Performance: isRemoteEnabled=false (no SSRF),
 *       isPhpEnabled=false, isJavascriptEnabled=false, Helvetica
 *       built-in core font (fast rendering & small PDF size),
 *       strict HTML escaping, hex-validated brand colour,
 *       no-store & nosniff headers, and Page X of Y footers.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class ClinicalPdfRenderer
{
    private string $brandColor;

    public function __construct(?string $brandColor = null)
    {
        $raw = trim((string) ($brandColor ?? (defined('BRAND_COLOR') ? BRAND_COLOR : '#0f766e')));
        $this->brandColor = preg_match('/^#[0-9a-fA-F]{6}$/', $raw) ? $raw : '#0f766e';
    }

    /** Format a numeric quantity cleanly for clinical docs (e.g. 10 -> "10", 2.5 -> "2.5"). */
    public static function formatQty(float $qty, ?string $uom = null): string
    {
        if (abs($qty - round($qty)) < 0.0005) {
            $str = number_format($qty, 0, '.', ',');
        } elseif (abs($qty * 10 - round($qty * 10)) < 0.005) {
            $str = number_format($qty, 1, '.', ',');
        } else {
            $str = number_format($qty, 2, '.', ',');
        }
        $u = trim((string) ($uom ?? ''));
        return $u !== '' ? ($str . ' ' . $u) : $str;
    }

    /** Build a clean clinical product label (Name + Strength, never SKU). */
    public static function formatProductLabel(array $row, string $fallback = 'Item'): string
    {
        $name = trim((string) ($row['product_name'] ?? $row['name'] ?? ''));
        if ($name === '') {
            $name = $fallback;
        }
        $strength = trim((string) ($row['strength'] ?? ''));
        if ($strength !== '' && stripos($name, $strength) === false) {
            $name .= ' ' . $strength;
        }
        return $name;
    }

    /**
     * Build schema-safe SQL fragments to fetch clinical product attributes
     * (strength + unit of measurement abbreviation) without selecting SKU.
     *
     * @return array{select: string, join: string}
     */
    public static function productColumnsSql(string $productAlias = 'p', string $uomAlias = 'uom'): array
    {
        $p = preg_replace('/[^a-zA-Z0-9_]/', '', $productAlias) ?: 'p';
        $u = preg_replace('/[^a-zA-Z0-9_]/', '', $uomAlias) ?: 'uom';
        $selectParts = [];
        $join = '';

        if (function_exists('column_exists') && column_exists('products', 'strength')) {
            $selectParts[] = "{$p}.strength";
        }
        if (
            function_exists('table_exists') && function_exists('column_exists')
            && table_exists('units_of_measurement') && column_exists('products', 'uom_id')
        ) {
            $selectParts[] = "{$u}.abbreviation AS uom_abbr";
            $join = " LEFT JOIN units_of_measurement {$u} ON {$u}.uom_id = {$p}.uom_id ";
        }

        return [
            'select' => $selectParts ? (', ' . implode(', ', $selectParts)) : '',
            'join'   => $join,
        ];
    }

    /** Render HTML for a priced line-item document (Invoice, PO, Proforma, Quote, SO, GRN, CN, DN). */
    public function buildLineDocumentHtml(array $doc, ?array $letterhead = null): string
    {
        $head  = $letterhead ?? $this->resolveLetterhead();
        $brand = $this->brandColor;
        $title = (string) ($doc['title'] ?? 'DOCUMENT');

        // Detect whether any line carries a non-zero discount so we can
        // hide the Discount column when unused and give Description more width.
        $showDiscount = false;
        foreach ($doc['items'] ?? [] as $it) {
            if ($this->isNonZeroDisplay((string) ($it['discount'] ?? ''))) {
                $showDiscount = true;
                break;
            }
        }

        // Build item rows (ZERO SKU — single crisp line per item!)
        $rowsHtml = '';
        $counter  = 1;
        foreach ($doc['items'] ?? [] as $it) {
            $lineNote = trim((string) ($it['note'] ?? '')) !== ''
                ? '<div class="line-note">' . nl2br(self::e($it['note'])) . '</div>'
                : '';

            $subMeta = trim((string) ($it['sub'] ?? '')) !== ''
                ? ' <span class="item-sub">(' . self::e($it['sub']) . ')</span>'
                : '';

            $discCell = $showDiscount
                ? '<td class="num disc">' . self::e($this->cleanZeroDash((string) ($it['discount'] ?? ''))) . '</td>'
                : '';

            $rowsHtml .= '<tr>'
                . '<td class="idx">' . $counter++ . '</td>'
                . '<td class="desc"><span class="item-name">' . self::e($it['name'] ?? '') . '</span>' . $subMeta . $lineNote . '</td>'
                . '<td class="qty">' . self::e($it['qty'] ?? '') . '</td>'
                . '<td class="num">' . self::e($it['unit_price'] ?? '') . '</td>'
                . $discCell
                . '<td class="num amt">' . self::e($it['subtotal'] ?? '') . '</td>'
                . '</tr>';
        }

        if ($rowsHtml === '') {
            $cols = $showDiscount ? 6 : 5;
            $rowsHtml = '<tr><td colspan="' . $cols . '" class="empty-row">No line items recorded.</td></tr>';
        }

        $descWidth = $showDiscount ? '47%' : '55%';
        $tableHead = '<tr>'
            . '<th style="width:4%;" class="idx">#</th>'
            . '<th style="width:' . $descWidth . ';">Item / Description</th>'
            . '<th style="width:11%;" class="qty">Qty</th>'
            . '<th style="width:14%;" class="num">Unit Price</th>'
            . ($showDiscount ? '<th style="width:10%;" class="num">Disc.</th>' : '')
            . '<th style="width:14%;" class="num">Amount</th>'
            . '</tr>';

        // Totals block (pre-grand rows + grand total + optional post-grand rows e.g. Amount Paid / Balance Due)
        $totalRows = '';
        foreach ($doc['totals'] ?? [] as $row) {
            if (($row[2] ?? true) === false) {
                continue;
            }
            $totalRows .= '<tr>'
                . '<td class="tot-lbl">' . self::e($row[0] ?? '') . '</td>'
                . '<td class="tot-val">' . self::e($row[1] ?? '') . '</td>'
                . '</tr>';
        }
        $grand = $doc['grand'] ?? ['Total', ''];

        $postTotalRows = '';
        foreach ($doc['post_totals'] ?? [] as $row) {
            if (($row[2] ?? true) === false) {
                continue;
            }
            $isDue = !empty($row[3]);
            $postTotalRows .= '<tr' . ($isDue ? ' class="due-row"' : '') . '>'
                . '<td class="tot-lbl">' . self::e($row[0] ?? '') . '</td>'
                . '<td class="tot-val">' . self::e($row[1] ?? '') . '</td>'
                . '</tr>';
        }

        $taxNoteHtml = '';
        if (!empty($doc['tax_note'])) {
            $taxNoteHtml = '<div class="tax-note">' . nl2br(self::e($doc['tax_note'])) . '</div>';
        }

        // Left side of summary zone: Payment instructions + Notes + Terms
        $leftSummary = '';
        if (!empty($doc['pay_to'])) {
            $payRows = '';
            foreach ($doc['pay_to'] as $row) {
                $payRows .= '<tr><td class="pay-lbl">' . self::e($row[0] ?? '') . ':</td>'
                          . '<td class="pay-val">' . nl2br(self::e($row[1] ?? '')) . '</td></tr>';
            }
            $leftSummary .= '<div class="pay-card">'
                . '<div class="sec-kicker">Payment Details</div>'
                . '<table class="pay-tbl">' . $payRows . '</table>'
                . '</div>';
        }
        if (!empty($doc['notes'])) {
            $leftSummary .= '<div class="note-card">'
                . '<div class="sec-kicker">Notes</div>'
                . '<div class="note-txt">' . nl2br(self::e($doc['notes'])) . '</div>'
                . '</div>';
        }
        if (!empty($doc['terms'])) {
            $leftSummary .= '<div class="note-card">'
                . '<div class="sec-kicker">' . self::e($doc['terms_label'] ?? 'Terms & Conditions') . '</div>'
                . '<div class="note-txt">' . nl2br(self::e($doc['terms'])) . '</div>'
                . '</div>';
        }

        // Optional authorization / verification signatures (e.g. Purchase Orders, GRNs)
        $sigHtml = '';
        if (!empty($doc['signatures']) && is_array($doc['signatures'])) {
            $sigCells = '';
            $w = (int) floor(100 / max(1, count($doc['signatures'])));
            foreach ($doc['signatures'] as $cap) {
                $sigCells .= '<td style="width:' . $w . '%;"><div class="sig-line">' . self::e($cap) . '</div></td>';
            }
            $sigHtml = '<table class="sig-tbl"><tr>' . $sigCells . '</tr></table>';
        }

        $cancelledBanner = !empty($doc['cancelled'])
            ? '<div class="cancelled-banner">CANCELLED &mdash; THIS DOCUMENT IS NO LONGER VALID</div>'
            : '';
        $watermark = !empty($doc['cancelled'])
            ? '<div class="watermark">CANCELLED</div>'
            : '';

        $itemCount = count($doc['items'] ?? []);
        $footerTxt = trim((string) ($doc['footer'] ?? ''));
        $countLine = $itemCount . ' item' . ($itemCount === 1 ? '' : 's');
        $footHtml  = '<div class="doc-footer">'
            . '<span>' . self::e($countLine . ($footerTxt !== '' ? ' · ' . $footerTxt : '')) . '</span>'
            . '</div>';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<title>' . self::e($title . ' - ' . ($doc['filename'] ?? '')) . '</title>'
            . '<style>' . $this->baseCss($brand) . '</style>'
            . '</head><body>'
            . $watermark
            . '<div class="accent-bar"></div>'
            . $cancelledBanner
            . $this->buildHeaderHtml($head, $title, $doc['meta'] ?? [])
            . $this->buildPartyStripHtml($doc)
            . '<table class="items-tbl"><thead>' . $tableHead . '</thead><tbody>' . $rowsHtml . '</tbody></table>'
            . '<table class="summary-grid"><tr>'
            . '<td class="summary-left">' . $leftSummary . '</td>'
            . '<td class="summary-right">'
            . '<table class="totals-card">' . $totalRows
            . '<tr class="grand-row"><td class="tot-lbl">' . self::e($grand[0] ?? 'Total') . '</td>'
            . '<td class="tot-val">' . self::e($grand[1] ?? '') . '</td></tr>'
            . $postTotalRows
            . '</table>' . $taxNoteHtml
            . '</td></tr></table>'
            . $sigHtml
            . $footHtml
            . '</body></html>';
    }

    /** Render HTML for a quantity-only goods movement note (Delivery Note / Goods Return Note). */
    public function buildDeliveryDocumentHtml(array $doc, ?array $letterhead = null): string
    {
        $head  = $letterhead ?? $this->resolveLetterhead();
        $brand = $this->brandColor;
        $title = (string) ($doc['title'] ?? 'DELIVERY NOTE');

        $hasExpected = false;
        foreach ($doc['items'] ?? [] as $it) {
            if (isset($it['expected'])) {
                $hasExpected = true;
                break;
            }
        }

        $rowsHtml = '';
        $counter  = 1;
        foreach ($doc['items'] ?? [] as $it) {
            $rowsHtml .= '<tr>'
                . '<td class="idx">' . $counter++ . '</td>'
                . '<td class="desc"><span class="item-name">' . self::e($it['name'] ?? '') . '</span></td>'
                . ($hasExpected ? '<td class="qty">' . self::e($it['expected'] ?? '') . '</td>' : '')
                . '<td class="qty"><strong>' . self::e($it['quantity'] ?? '') . '</strong></td>'
                . '<td class="rem">' . self::e($it['note'] ?? '') . '</td>'
                . '</tr>';
        }

        if ($rowsHtml === '') {
            $rowsHtml = '<tr><td colspan="' . ($hasExpected ? 5 : 4) . '" class="empty-row">No items recorded.</td></tr>';
        }

        $tableHead = '<tr>'
            . '<th style="width:5%;" class="idx">#</th>'
            . '<th style="width:' . ($hasExpected ? '48%' : '56%') . ';">Item / Description</th>'
            . ($hasExpected ? '<th style="width:12%;" class="qty">Expected</th>' : '')
            . '<th style="width:13%;" class="qty">' . self::e($doc['qty_label'] ?? 'Quantity') . '</th>'
            . '<th style="width:' . ($hasExpected ? '22%' : '26%') . ';">Remarks</th>'
            . '</tr>';

        $notesHtml = !empty($doc['notes'])
            ? '<div class="note-card" style="margin-top:8px;"><div class="sec-kicker">Notes</div><div class="note-txt">'
              . nl2br(self::e($doc['notes'])) . '</div></div>'
            : '';

        $signLeft  = (string) ($doc['sign_left'] ?? 'Dispatched / Delivered by');
        $signRight = (string) ($doc['sign_right'] ?? 'Received by');

        $sigHtml = '<table class="sig-tbl"><tr>'
            . '<td style="width:50%;"><div class="sig-line">' . self::e($signLeft) . ' (Name, Signature &amp; Date)</div></td>'
            . '<td style="width:50%;"><div class="sig-line">' . self::e($signRight) . ' (Name, Signature &amp; Date)</div></td>'
            . '</tr></table>';

        $footerNote = (string) ($doc['footer_note'] ?? 'Goods received in good clinical/physical order and condition unless noted above.');
        $footerTxt  = trim((string) ($doc['footer'] ?? ''));

        return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<title>' . self::e($title) . '</title>'
            . '<style>' . $this->baseCss($brand) . '</style>'
            . '</head><body>'
            . '<div class="accent-bar"></div>'
            . $this->buildHeaderHtml($head, $title, $doc['meta'] ?? [])
            . $this->buildPartyStripHtml($doc)
            . '<table class="items-tbl"><thead>' . $tableHead . '</thead><tbody>' . $rowsHtml . '</tbody></table>'
            . $notesHtml
            . $sigHtml
            . '<div class="doc-footer">' . self::e($footerNote)
            . ($footerTxt !== '' ? ' &middot; ' . self::e($footerTxt) : '') . '</div>'
            . '</body></html>';
    }

    /** Render HTML for a Voucher (Expense / Payment Voucher). */
    public function buildVoucherHtml(array $doc, ?array $letterhead = null): string
    {
        $head  = $letterhead ?? $this->resolveLetterhead();
        $brand = $this->brandColor;
        $title = (string) ($doc['title'] ?? 'VOUCHER');

        $factRows = '';
        foreach ($doc['facts'] ?? [] as $row) {
            if (trim((string) ($row[1] ?? '')) === '') {
                continue;
            }
            $factRows .= '<tr>'
                . '<td class="fact-lbl">' . self::e($row[0] ?? '') . '</td>'
                . '<td class="fact-val">' . nl2br(self::e($row[1] ?? '')) . '</td>'
                . '</tr>';
        }

        $sigCells = '';
        $sigs = $doc['signatures'] ?? [];
        if ($sigs) {
            $w = (int) floor(100 / max(1, count($sigs)));
            foreach ($sigs as $cap) {
                $sigCells .= '<td style="width:' . $w . '%;"><div class="sig-line">' . self::e($cap) . '</div></td>';
            }
        }

        $wordsHtml = !empty($doc['words'])
            ? '<div class="amt-words">' . self::e($doc['words']) . '</div>'
            : '';

        $noteHtml = !empty($doc['note'])
            ? '<div class="note-card" style="margin-top:8px;"><div class="note-txt">' . nl2br(self::e($doc['note'])) . '</div></div>'
            : '';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<title>' . self::e($title . ' - ' . ($doc['filename'] ?? '')) . '</title>'
            . '<style>' . $this->baseCss($brand) . '</style>'
            . '</head><body>'
            . '<div class="accent-bar"></div>'
            . $this->buildHeaderHtml($head, $title, $doc['meta'] ?? [])
            . '<div class="sec-kicker" style="margin-bottom:4px;">Voucher Details</div>'
            . '<table class="facts-tbl">' . $factRows . '</table>'
            . '<table class="voucher-amt"><tr>'
            . '<td class="v-lbl">' . self::e($doc['amount_label'] ?? 'Amount') . $wordsHtml . '</td>'
            . '<td class="v-val">' . self::e($doc['amount'] ?? '') . '</td>'
            . '</tr></table>'
            . $noteHtml
            . ($sigCells !== '' ? '<table class="sig-tbl"><tr>' . $sigCells . '</tr></table>' : '')
            . '<div class="doc-footer">' . self::e($doc['footer'] ?? '') . '</div>'
            . '</body></html>';
    }

    /** Render HTML for an internal / clinical Note PDF. */
    public function buildNoteHtml(array $doc, ?array $letterhead = null): string
    {
        $head  = $letterhead ?? $this->resolveLetterhead();
        $brand = $this->brandColor;
        $title = (string) ($doc['title'] ?? 'NOTE');

        $factRows = '';
        foreach ($doc['facts'] ?? [] as $row) {
            if (trim((string) ($row[1] ?? '')) === '') {
                continue;
            }
            $factRows .= '<tr>'
                . '<td class="fact-lbl">' . self::e($row[0] ?? '') . '</td>'
                . '<td class="fact-val">' . nl2br(self::e($row[1] ?? '')) . '</td>'
                . '</tr>';
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<title>' . self::e($title . ' - ' . ($doc['filename'] ?? '')) . '</title>'
            . '<style>' . $this->baseCss($brand) . '</style>'
            . '</head><body>'
            . '<div class="accent-bar"></div>'
            . $this->buildHeaderHtml($head, $title, $doc['meta'] ?? [])
            . ($factRows !== '' ? '<table class="facts-tbl">' . $factRows . '</table>' : '')
            . '<div class="note-heading">' . self::e($doc['heading'] ?? '') . '</div>'
            . '<div class="note-prose">' . nl2br(self::e($doc['body'] ?? '')) . '</div>'
            . '<div class="doc-footer">' . self::e($doc['footer'] ?? '') . '</div>'
            . '</body></html>';
    }

    /**
     * Render HTML to A4 PDF bytes (returns binary + page count for testing/reuse).
     *
     * @return array{pdf: string, pages: int}
     */
    public function renderPdfBytes(string $html, string $docLabel = ''): array
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        // Strictly disabled to prevent SSRF / internal network probing via Dompdf.
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isFontSubsettingEnabled', true);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $pages  = $canvas->get_page_count();
        $font   = $dompdf->getFontMetrics()->getFont('Helvetica', 'normal');

        // Stamp crisp running footer (Doc ref bottom-left, Page X of Y bottom-right)
        if ($docLabel !== '') {
            $canvas->page_text(28, 816, $docLabel, $font, 7.5, [0.42, 0.49, 0.54]);
        }
        $canvas->page_text(516, 816, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.42, 0.49, 0.54]);

        return [
            'pdf'   => (string) $dompdf->output(),
            'pages' => $pages,
        ];
    }

    /** Stream rendered PDF bytes directly to the HTTP client with security headers. */
    public function streamHtml(string $html, string $filename, bool $download = false, string $docLabel = ''): never
    {
        $rendered = $this->renderPdfBytes($html, $docLabel);
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($filename)) ?: 'document.pdf';
        if (!str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName .= '.pdf';
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $safeName . '"');
            header('Content-Length: ' . strlen($rendered['pdf']));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }

        echo $rendered['pdf'];
        exit;
    }

    /* ── Internal layout builders ────────────────────────────── */

    private function resolveLetterhead(): array
    {
        if (!function_exists('company_letterhead')) {
            return ['logo_uri' => '', 'name' => self::e(defined('APP_NAME') ? APP_NAME : 'myHealth'), 'details' => ''];
        }
        $head    = company_letterhead();
        $logoUri = function_exists('company_logo_data_uri') ? company_logo_data_uri() : '';
        return [
            'logo_uri' => $logoUri,
            'name'     => (string) ($head['name'] ?? ''),
            'details'  => (string) ($head['details'] ?? ''),
        ];
    }

    private function buildHeaderHtml(array $head, string $title, array $meta): string
    {
        $logoHtml = '';
        if (!empty($head['logo_uri'])) {
            $logoHtml = '<td class="logo-cell"><img src="' . $head['logo_uri'] . '" class="co-logo" alt=""></td>';
        }

        $metaRows = '';
        foreach ($meta as $row) {
            $val = self::e($row[1] ?? '');
            if (!empty($row[2])) {
                $color = preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) $row[2]) ? (string) $row[2] : '#dc2626';
                $val   = '<span style="color:' . $color . '; font-weight:bold;">' . $val . '</span>';
            }
            $metaRows .= '<tr>'
                . '<td class="m-lbl">' . self::e($row[0] ?? '') . ':</td>'
                . '<td class="m-val">' . $val . '</td>'
                . '</tr>';
        }

        return '<table class="hdr-tbl"><tr>'
            . '<td class="hdr-left">'
            . '<table class="brand-tbl"><tr>'
            . $logoHtml
            . '<td class="brand-info">'
            . '<div class="co-name">' . $head['name'] . '</div>'
            . '<div class="co-details">' . $head['details'] . '</div>'
            . '</td></tr></table>'
            . '</td>'
            . '<td class="hdr-right">'
            . '<div class="doc-badge">' . self::e($title) . '</div>'
            . ($metaRows !== '' ? '<table class="meta-tbl">' . $metaRows . '</table>' : '')
            . '</td>'
            . '</tr></table>';
    }

    private function buildPartyStripHtml(array $doc): string
    {
        $custName = trim((string) ($doc['customer_name'] ?? ''));
        $lines    = array_values(array_filter(
            array_map(static fn($l) => trim((string) $l), (array) ($doc['customer_lines'] ?? [])),
            static fn($l) => $l !== ''
        ));

        $rightLabel = trim((string) ($doc['secondary_label'] ?? ''));
        $rightLines = array_values(array_filter(
            array_map(static fn($l) => trim((string) $l), (array) ($doc['secondary_lines'] ?? [])),
            static fn($l) => $l !== ''
        ));

        if ($custName === '' && !$lines && !$rightLines) {
            return '';
        }

        // Compact 2-line join for address/contact details so vertical height stays minimal
        $custMeta = '';
        if ($lines) {
            $custMeta = '<div class="party-meta">' . implode(' &middot; ', array_map([self::class, 'e'], $lines)) . '</div>';
        }

        $leftCell = '<td class="party-cell" style="width:' . ($rightLines ? '62%' : '100%') . ';">'
            . '<div class="sec-kicker">' . self::e($doc['customer_label'] ?? 'Billed To') . '</div>'
            . '<div class="party-name">' . self::e($custName) . '</div>'
            . $custMeta
            . '</td>';

        $rightCell = '';
        if ($rightLines) {
            $rHtml = '';
            foreach ($rightLines as $rl) {
                $rHtml .= '<div>' . self::e($rl) . '</div>';
            }
            $rightCell = '<td class="party-cell party-cell--right" style="width:38%;">'
                . '<div class="sec-kicker">' . self::e($rightLabel !== '' ? $rightLabel : 'Reference') . '</div>'
                . '<div class="party-meta">' . $rHtml . '</div>'
                . '</td>';
        }

        return '<table class="party-strip"><tr>' . $leftCell . $rightCell . '</tr></table>';
    }

    private function isNonZeroDisplay(string $val): bool
    {
        $v = trim($val);
        if ($v === '' || $v === '-' || $v === '—' || $v === '–') {
            return false;
        }
        $num = preg_replace('/[^0-9.\-]/', '', $v) ?? '';
        return $num !== '' && abs((float) $num) > 0.004;
    }

    private function cleanZeroDash(string $val): string
    {
        return $this->isNonZeroDisplay($val) ? $val : '—';
    }

    private static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function baseCss(string $brand): string
    {
        return '
            @page { margin: 9mm 10mm 14mm 10mm; }
            body {
                font-family: Helvetica, Arial, sans-serif;
                font-size: 8.5pt;
                line-height: 1.3;
                color: #1e293b;
                margin: 0;
                padding: 0;
            }
            .accent-bar {
                height: 3pt;
                background: ' . $brand . ';
                margin-bottom: 8px;
            }
            .watermark {
                position: fixed;
                top: 38%;
                left: 15%;
                width: 70%;
                text-align: center;
                transform: rotate(-32deg);
                font-size: 64pt;
                font-weight: bold;
                color: rgba(220, 38, 38, 0.09);
                border: 5pt solid rgba(220, 38, 38, 0.09);
                padding: 10px 0;
                letter-spacing: 10px;
                z-index: -1;
            }
            .cancelled-banner {
                background: #fef2f2;
                border: 1pt solid #dc2626;
                color: #b91c1c;
                font-size: 8.5pt;
                font-weight: bold;
                text-align: center;
                padding: 5px 8px;
                margin-bottom: 8px;
                letter-spacing: 0.05em;
            }

            /* ── Compact Clinical Header ── */
            .hdr-tbl { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
            .hdr-tbl > tbody > tr > td { vertical-align: top; }
            .hdr-left { width: 58%; padding-right: 10px; }
            .hdr-right { width: 42%; text-align: right; }

            .brand-tbl { border-collapse: collapse; }
            .brand-tbl td { vertical-align: top; }
            .logo-cell { padding-right: 9px; }
            .co-logo { max-height: 44px; max-width: 135px; }
            .co-name { font-size: 13.5pt; font-weight: bold; color: ' . $brand . '; line-height: 1.15; margin-bottom: 2px; }
            .co-details { font-size: 7.5pt; color: #475569; line-height: 1.35; }

            .doc-badge {
                display: inline-block;
                font-size: 13pt;
                font-weight: bold;
                color: ' . $brand . ';
                text-transform: uppercase;
                letter-spacing: 0.06em;
                border-bottom: 1.5pt solid ' . $brand . ';
                padding-bottom: 2px;
                margin-bottom: 5px;
                white-space: nowrap;
            }
            .meta-tbl { width: auto; margin-left: auto; border-collapse: collapse; }
            .meta-tbl td { padding: 1px 0; font-size: 8pt; white-space: nowrap; }
            .m-lbl { text-align: right; color: #64748b; padding-right: 8px !important; font-weight: bold; }
            .m-val { text-align: right; color: #0f172a; }

            /* ── Party / Billing Strip ── */
            .party-strip {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 9px;
                background: #f5fafa;
                border: 0.6pt solid #d4e4e7;
                border-left: 3pt solid ' . $brand . ';
            }
            .party-cell { padding: 6px 9px; vertical-align: top; }
            .party-cell--right { border-left: 0.6pt solid #d4e4e7; }
            .sec-kicker {
                font-size: 6.8pt;
                font-weight: bold;
                text-transform: uppercase;
                letter-spacing: 0.07em;
                color: ' . $brand . ';
                margin-bottom: 2px;
            }
            .party-name { font-size: 9.5pt; font-weight: bold; color: #0f172a; margin-bottom: 1px; }
            .party-meta { font-size: 7.8pt; color: #475569; line-height: 1.35; }

            /* ── High-Density Clinical Line-Item Matrix ── */
            .items-tbl {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 10px;
            }
            .items-tbl thead { display: table-header-group; }
            .items-tbl th {
                background: #eaf4f4;
                color: #0f262c;
                border-top: 1.2pt solid ' . $brand . ';
                border-bottom: 1.2pt solid ' . $brand . ';
                padding: 4.5px 5px;
                text-align: left;
                font-size: 7.4pt;
                font-weight: bold;
                text-transform: uppercase;
                letter-spacing: 0.04em;
            }
            .items-tbl tbody tr { page-break-inside: avoid; }
            .items-tbl tbody tr:nth-child(even) { background: #f9fcfc; }
            .items-tbl td {
                padding: 3.8px 5px;
                border-bottom: 0.5pt solid #e2ecee;
                vertical-align: top;
                font-size: 8.3pt;
                line-height: 1.25;
            }
            .items-tbl .idx { text-align: center; color: #64748b; }
            .items-tbl .qty { text-align: center; white-space: nowrap; }
            .items-tbl .num { text-align: right; white-space: nowrap; }
            .items-tbl .amt { font-weight: bold; color: #0f172a; }
            .items-tbl .disc { color: #b91c1c; }
            .items-tbl .rem { color: #475569; font-size: 7.8pt; }
            .item-name { font-weight: bold; color: #0f172a; }
            .item-sub { font-weight: normal; color: #64748b; font-size: 7.6pt; }
            .line-note {
                margin-top: 2px;
                padding-left: 6px;
                border-left: 1.5pt solid #cbd5e1;
                font-size: 7.4pt;
                font-style: italic;
                color: #475569;
                line-height: 1.25;
            }
            .empty-row { text-align: center; color: #64748b; padding: 14px !important; font-style: italic; }

            /* ── Side-by-Side Summary + Totals Zone ── */
            .summary-grid {
                width: 100%;
                border-collapse: collapse;
                page-break-inside: avoid;
            }
            .summary-left { width: 55%; vertical-align: top; padding-right: 12px; }
            .summary-right { width: 45%; vertical-align: top; }

            .totals-card {
                width: 100%;
                border-collapse: collapse;
                border: 0.6pt solid #d4e4e7;
            }
            .totals-card td {
                padding: 4px 8px;
                font-size: 8.5pt;
                border-bottom: 0.5pt solid #e6eff1;
            }
            .tot-lbl { color: #475569; text-align: left; }
            .tot-val { text-align: right; white-space: nowrap; font-weight: bold; color: #0f172a; }
            .grand-row td {
                background: #eaf4f4;
                border-top: 1.3pt solid ' . $brand . ';
                border-bottom: 0;
                padding: 6px 8px;
                font-size: 10.5pt;
                font-weight: bold;
                color: ' . $brand . ';
            }
            .due-row td {
                background: #fffbeb;
                border-top: 0.7pt solid #d4e4e7;
                font-weight: bold;
                color: #b45309;
            }
            .due-row .tot-lbl, .due-row .tot-val { color: #b45309; }
            .tax-note {
                margin-top: 4px;
                font-size: 7.4pt;
                font-style: italic;
                color: #64748b;
                text-align: right;
            }

            .pay-card {
                border: 0.6pt solid #d4e4e7;
                background: #f8fbfb;
                padding: 6px 8px;
                margin-bottom: 6px;
            }
            .pay-tbl { border-collapse: collapse; width: 100%; }
            .pay-tbl td { padding: 1.5px 0; font-size: 7.8pt; vertical-align: top; }
            .pay-tbl td.pay-lbl { color: #64748b; padding-right: 10px; white-space: nowrap; width: 1%; }
            .pay-tbl td.pay-val { color: #0f172a; font-weight: bold; }

            .note-card { margin-bottom: 6px; }
            .note-txt { font-size: 7.8pt; color: #475569; line-height: 1.35; }

            /* ── Vouchers & Notes ── */
            .facts-tbl { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
            .facts-tbl td { padding: 5px 4px; border-bottom: 0.5pt solid #e2ecee; vertical-align: top; font-size: 8.5pt; }
            .fact-lbl { width: 135px; color: #64748b; font-size: 7.6pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.04em; }
            .fact-val { color: #0f172a; }

            .voucher-amt { width: 100%; border-collapse: collapse; margin-bottom: 10px; border: 1pt solid #d4e4e7; background: #f5fafa; }
            .voucher-amt td { padding: 10px 12px; }
            .v-lbl { font-size: 8pt; font-weight: bold; text-transform: uppercase; color: #475569; letter-spacing: 0.04em; }
            .v-val { font-size: 14pt; font-weight: bold; color: ' . $brand . '; text-align: right; white-space: nowrap; }
            .amt-words { font-size: 8pt; font-style: italic; font-weight: normal; text-transform: none; color: #475569; margin-top: 3px; }

            .note-heading { font-size: 11.5pt; font-weight: bold; color: #0f172a; border-bottom: 1.2pt solid ' . $brand . '; padding-bottom: 4px; margin-bottom: 10px; }
            .note-prose { font-size: 9pt; line-height: 1.55; color: #1e293b; }

            /* ── Signatures & Footer ── */
            .sig-tbl { width: 100%; border-collapse: collapse; margin-top: 22px; page-break-inside: avoid; }
            .sig-tbl td { padding: 24px 14px 0 0; vertical-align: bottom; }
            .sig-tbl td:last-child { padding-right: 0; }
            .sig-line { border-top: 0.7pt solid #64748b; padding-top: 4px; font-size: 7.6pt; color: #475569; }

            .doc-footer {
                margin-top: 14px;
                padding-top: 6px;
                border-top: 0.5pt solid #d4e4e7;
                font-size: 7.4pt;
                color: #64748b;
                text-align: center;
            }
        ';
    }
}
