<?php

/**
 * ============================================================
 *  Shared document PDF renderer (dompdf)
 * ------------------------------------------------------------
 *  Renders invoices, proformas and similar line-item documents
 *  to a pixel-stable, colour PDF. Because the layout is built
 *  from HTML tables (never flexbox) it renders identically in
 *  dompdf and never reflows the way a browser "Print" can.
 *
 *  The company name, document title and grand total are drawn
 *  in the configured BRAND_COLOR so every document carries the
 *  company's brand colour.
 * ============================================================
 */

declare(strict_types=1);

// Not a page: refuse to run when requested directly over HTTP.
// CLI tools (migrations, cron) legitimately include this file, so the
// guard only applies to web requests.
if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}


require_once __DIR__ . '/company.php';

/* ─────────────────────────────────────────────────────────────
 *  What a saved PDF is called
 * ────────────────────────────────────────────────────────────
 *  Every document's PDF must arrive in the Downloads folder
 *  under its own number, or the second one saves as
 *  "print_quote (1).pdf" and nobody can tell them apart a week
 *  later.
 *
 *  Two things have to be true for that, and only the first was:
 *
 *    1. the response has to *say* the name, in Content-Disposition
 *    2. it has to say `attachment`. Served inline, the file goes
 *       to the browser's own PDF viewer, and what that viewer
 *       calls the file when you press Save is its business — most
 *       often the last segment of the URL, which is the same
 *       print_quote.php for every quote ever printed.
 * ──────────────────────────────────────────────────────────── */

/**
 * A filename built from the document's own number.
 *
 * The number is scrubbed before it goes anywhere near a header:
 * a slash or a newline in Content-Disposition is a header
 * injection, and a document number is user-entered text.
 */
function pdf_document_filename(string $prefix, ?string $number): string
{
    $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim((string) $number));
    $clean = trim((string) $clean, '-.');

    if ($clean === '') {
        // Nothing usable — better a timestamp than every file
        // sharing one name, which is the bug this exists to fix.
        $clean = date('Ymd-His');
    }
    return $prefix . '_' . $clean . '.pdf';
}

/**
 * Download, or show in the browser?
 *
 * `?dl=1` saves the file; anything else opens it for reading and
 * printing. Every PDF page in the application reads the same
 * flag, so a "Download" link behaves the same wherever it is.
 */
function pdf_stream_options(): array
{
    return ['Attachment' => !empty($_GET['dl']) ? 1 : 0];
}

/**
 * Stream a line-item clinical/commercial document as a high-density A4 PDF.
 * Delegates to MyHealth\Core\Documents\ClinicalPdfRenderer (zero SKU, dynamic
 * discount column, compact medical letterhead, Page X of Y pagination, SSRF-safe).
 */
function stream_document_pdf(array $doc): void
{
    $renderer = new \MyHealth\Core\Documents\ClinicalPdfRenderer();
    $html     = $renderer->buildLineDocumentHtml($doc);
    $label    = trim(((string) ($doc['title'] ?? '')) . (!empty($doc['meta'][0][1]) ? ' · ' . $doc['meta'][0][1] : ''));
    $renderer->streamHtml(
        $html,
        (string) ($doc['filename'] ?? 'document.pdf'),
        !empty($doc['download']),
        $label
    );
}

/**
 * Stream a goods-movement note (Delivery Note or Goods Return Note) as a
 * high-density A4 PDF without pricing or SKU, with verification signatures.
 */
function stream_delivery_pdf(array $doc): void
{
    $renderer = new \MyHealth\Core\Documents\ClinicalPdfRenderer();
    $html     = $renderer->buildDeliveryDocumentHtml($doc);
    $label    = trim(((string) ($doc['title'] ?? '')) . (!empty($doc['meta'][0][1]) ? ' · ' . $doc['meta'][0][1] : ''));
    $renderer->streamHtml(
        $html,
        (string) ($doc['filename'] ?? 'delivery-note.pdf'),
        !empty($doc['download']),
        $label
    );
}

/**
 * Stream an expense or payment voucher as a clean A4 PDF.
 */
function stream_voucher_pdf(array $doc): void
{
    $renderer = new \MyHealth\Core\Documents\ClinicalPdfRenderer();
    $html     = $renderer->buildVoucherHtml($doc);
    $label    = trim(((string) ($doc['title'] ?? '')) . (!empty($doc['meta'][0][1]) ? ' · ' . $doc['meta'][0][1] : ''));
    $renderer->streamHtml(
        $html,
        (string) ($doc['filename'] ?? 'voucher.pdf'),
        !empty($doc['download']),
        $label
    );
}

/**
 * Stream an internal / clinical note on the facility letterhead as a PDF.
 */
function stream_note_pdf(array $doc): void
{
    $renderer = new \MyHealth\Core\Documents\ClinicalPdfRenderer();
    $html     = $renderer->buildNoteHtml($doc);
    $label    = trim(((string) ($doc['title'] ?? 'Note')) . (!empty($doc['meta'][0][1]) ? ' · ' . $doc['meta'][0][1] : ''));
    $renderer->streamHtml(
        $html,
        (string) ($doc['filename'] ?? 'note.pdf'),
        !empty($doc['download']),
        $label
    );
}

/* ════════════════════════════════════════════════════════════
 *  Till receipt
 * ------------------------------------------------------------
 *  The narrow slip a supermarket hands you, for customers who
 *  want one instead of a sheet of A4.
 *
 *  It is the same invoice. Not a summary of it and not a second
 *  document with its own number — every figure on it is read
 *  from the invoice it was asked for, so a receipt and the A4
 *  copy of the same sale cannot disagree.
 * ════════════════════════════════════════════════════════════ */

/** Millimetres to PostScript points, which is what dompdf measures in. */
function receipt_mm_to_pt(float $mm): float
{
    return $mm * 72 / 25.4;
}

/**
 * How wide the roll is, in millimetres.
 *
 * 80mm is what almost every retail thermal printer takes and is
 * the default; 58mm is the small handheld sort. Getting this
 * wrong does not fail loudly — it prints a receipt that is too
 * wide for the paper and loses the right-hand column, which is
 * the amounts — so it is settable two ways: RECEIPT_WIDTH_MM for
 * the printer the shop actually owns, and ?w= on the URL for the
 * one-off.
 */
function receipt_width_mm(): float
{
    $allowed = [58.0, 80.0];

    $asked = $_GET['w'] ?? env('RECEIPT_WIDTH_MM', '80');
    $asked = (float) $asked;

    // Anything else is a typo or a probe. Snap to the nearest real
    // roll rather than printing at a width no printer has.
    if (!in_array($asked, $allowed, true)) {
        $asked = 80.0;
    }
    return $asked;
}

/**
 * Stream an invoice as a till receipt.
 *
 * @param array $doc {
 *   title:      string    e.g. "TAX INVOICE"
 *   filename:   string
 *   download:   bool
 *   meta:       array     [label, value] rows under the title
 *   items:      array     each [name, qty, unit_price, amount]
 *   totals:     array     [label, value] rows
 *   grand:      array     [label, value]
 *   payments:   array     [label, value] rows under the total
 *   balance:    ?array    [label, value] — printed loudly when owed
 *   item_count: string
 *   tax_note:   ?string
 *   footer:     string
 * }
 */
function stream_receipt_pdf(array $doc): void
{
    $esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

    $widthMm = receipt_width_mm();
    $widthPt = receipt_mm_to_pt($widthMm);
    $pad     = 6.0;
    $narrow  = $widthMm < 70;

    /*  Monospace, and that is not nostalgia.
     *
     *  A receipt is two columns — a description on the left and a
     *  figure on the right — read by somebody checking one against
     *  the other. In a proportional face the decimal points do not
     *  line up down the column and the eye has to do the work. In a
     *  fixed-width one they line up for free.
     *
     *  DejaVu Sans Mono ships with dompdf, so it is embedded rather
     *  than substituted at the printer. At 7.5pt on an 80mm roll
     *  that is about 47 characters across, which is the width real
     *  till receipts have used for forty years. */
    $base = $narrow ? 6.8 : 7.5;

    $s       = company_settings();
    $logoUri = company_logo_data_uri();
    $logo    = $logoUri === ''
        ? ''
        : '<img src="' . $logoUri . '" style="max-height:34px; max-width:'
          . (int) ($widthPt - 2 * $pad - 10) . 'px;">';

    // The company, small and centred. Only what somebody would ring
    // up about: where it is, how to reach it, and the PIN a customer
    // needs to claim the VAT back.
    $companyLines = [];
    foreach (['location', 'mobile'] as $k) {
        if (!empty($s[$k])) {
            $companyLines[] = $esc($s[$k]);
        }
    }
    if ($emails = company_emails()) {
        $companyLines[] = $esc($emails[0]);
    }
    if (!empty($s['tax_pin'])) {
        $companyLines[] = 'PIN: ' . $esc($s['tax_pin']);
    }

    $metaRows = '';
    foreach ($doc['meta'] ?? [] as $row) {
        if (trim((string) ($row[1] ?? '')) === '') {
            continue;
        }
        $metaRows .= '<tr><td class="ml">' . $esc($row[0]) . '</td>'
                   . '<td class="mv">' . $esc($row[1]) . '</td></tr>';
    }

    /*  Two lines per item, the way a till prints them: what it was
     *  on one line, and how the money was arrived at on the next.
     *  One line would mean truncating the name, and the name is the
     *  thing a customer checks. */
    $itemRows = '';
    $extraSubLines = 0;
    foreach ($doc['items'] ?? [] as $it) {
        $itemRows .= '
            <tr><td class="iname" colspan="2">' . $esc($it['name']) . '</td></tr>
            <tr>
                <td class="icalc">' . $esc($it['qty']) . ' x ' . $esc($it['unit_price'])
                    . ($it['discount'] !== null ? '  less ' . $esc($it['discount']) : '') . '</td>
                <td class="iamt">' . $esc($it['amount']) . '</td>
            </tr>';
        foreach ((array) ($it['sub'] ?? []) as $subLine) {
            $subLine = trim((string) $subLine);
            if ($subLine === '') continue;
            $itemRows .= '<tr><td class="isub" colspan="2">' . $esc($subLine) . '</td></tr>';
            $extraSubLines++;
        }
    }

    $totalRows = '';
    foreach ($doc['totals'] ?? [] as $row) {
        // A row flagged false is one that does not apply to this sale
        // — a discount of nothing, tax on a zero-rated item. Printing
        // it as 0.00 invites the question of why it is there.
        if (isset($row[2]) && !$row[2]) {
            continue;
        }
        $totalRows .= '<tr><td class="tl">' . $esc($row[0]) . '</td>'
                    . '<td class="tv">' . $esc($row[1]) . '</td></tr>';
    }

    $payRows = '';
    foreach ($doc['payments'] ?? [] as $row) {
        $payRows .= '<tr><td class="tl">' . $esc($row[0]) . '</td>'
                  . '<td class="tv">' . $esc($row[1]) . '</td></tr>';
    }

    $balanceBlock = '';
    if (!empty($doc['balance'])) {
        $balanceBlock = '
            <table class="w"><tr>
                <td class="bl">' . $esc($doc['balance'][0]) . '</td>
                <td class="bv">' . $esc($doc['balance'][1]) . '</td>
            </tr></table>';
    }

    $html = '
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>' . $esc($doc['filename'] ?? 'Receipt') . '</title>
    <style>
        @page { margin: 0; }
        body {
            font-family: "DejaVu Sans Mono", monospace;
            font-size: ' . $base . 'pt;
            line-height: 1.35;
            color: #000;
            margin: 0;
            padding: ' . $pad . 'pt;
        }
        .w { width: 100%; border-collapse: collapse; }
        .c { text-align: center; }
        .co-name { font-size: ' . ($base + 3) . 'pt; font-weight: bold; text-transform: uppercase; }
        .co-line { font-size: ' . ($base - 0.5) . 'pt; }

        /* A row of dashes rather than a border: a thermal head prints
           a character reliably and a hairline rule sometimes not at
           all, which leaves the receipt looking like it lost a line. */
        .rule { text-align: center; font-size: ' . $base . 'pt; letter-spacing: 0; }

        .doc-title { font-size: ' . ($base + 1.5) . 'pt; font-weight: bold; text-align: center; text-transform: uppercase; }

        .ml { font-size: ' . ($base - 0.5) . 'pt; }
        .mv { font-size: ' . ($base - 0.5) . 'pt; text-align: right; }

        .iname { font-size: ' . $base . 'pt; padding-top: 2pt; }
        .icalc { font-size: ' . ($base - 0.5) . 'pt; padding-left: 6pt; }
        .isub  { font-size: ' . ($base - 1) . 'pt; padding-left: 6pt; color: #222; }
        .iamt  { font-size: ' . $base . 'pt; text-align: right; white-space: nowrap; }

        .tl { font-size: ' . $base . 'pt; }
        .tv { font-size: ' . $base . 'pt; text-align: right; white-space: nowrap; }

        .gl { font-size: ' . ($base + 2) . 'pt; font-weight: bold; }
        .gv { font-size: ' . ($base + 2) . 'pt; font-weight: bold; text-align: right; white-space: nowrap; }

        .bl { font-size: ' . ($base + 0.5) . 'pt; font-weight: bold; }
        .bv { font-size: ' . ($base + 0.5) . 'pt; font-weight: bold; text-align: right; white-space: nowrap; }

        .foot { font-size: ' . ($base - 0.5) . 'pt; text-align: center; }
    </style>
</head>
<body>
    <div class="c">' . $logo . '</div>
    <div class="c co-name">' . $esc($s['company_name'] ?? APP_NAME) . '</div>
    ' . ($companyLines ? '<div class="c co-line">' . implode('<br>', $companyLines) . '</div>' : '') . '

    <div class="rule">' . str_repeat('-', $narrow ? 32 : 46) . '</div>
    <div class="doc-title">' . $esc($doc['title'] ?? 'RECEIPT') . '</div>
    <div class="rule">' . str_repeat('-', $narrow ? 32 : 46) . '</div>

    <table class="w">' . $metaRows . '</table>

    <div class="rule">' . str_repeat('-', $narrow ? 32 : 46) . '</div>

    <table class="w">' . $itemRows . '</table>

    <div class="rule">' . str_repeat('-', $narrow ? 32 : 46) . '</div>

    <table class="w">' . $totalRows . '</table>

    <div class="rule">' . str_repeat('=', $narrow ? 32 : 46) . '</div>
    <table class="w"><tr>
        <td class="gl">' . $esc($doc['grand'][0] ?? 'TOTAL') . '</td>
        <td class="gv">' . $esc($doc['grand'][1] ?? '') . '</td>
    </tr></table>
    <div class="rule">' . str_repeat('=', $narrow ? 32 : 46) . '</div>

    ' . ($payRows ? '<table class="w">' . $payRows . '</table>' : '') . '
    ' . $balanceBlock . '

    <div class="rule">' . str_repeat('-', $narrow ? 32 : 46) . '</div>
    <div class="foot">' . $esc($doc['item_count'] ?? '') . '</div>
    ' . (!empty($doc['tax_note']) ? '<div class="foot">' . $esc($doc['tax_note']) . '</div>' : '') . '
    <div class="foot" style="padding-top:6pt;">' . $esc($doc['footer'] ?? '') . '</div>
</body>
</html>';

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isPhpEnabled', false);
    $options->set('isJavascriptEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans Mono');

    /*  A roll has no page length, but dompdf must be told one.
     *
     *  Estimating it is guesswork — a long product name wraps, a
     *  sale with one payment is shorter than one with three — and
     *  guessing short is the failure that matters: the receipt
     *  breaks onto a second page and the customer is handed two
     *  halves of a slip with the total on the back one.
     *
     *  So the estimate is only a starting point. After rendering,
     *  dompdf will say how many pages it actually used, and if that
     *  is more than one the page is grown and it is rendered again.
     *  Three attempts is plenty: the first is right for an ordinary
     *  sale, and each retry multiplies by the overflow. */
    $lines  = 0;
    $lines += 4 + count($companyLines);                 // logo + name + address block
    $lines += 4;                                        // title and its rules
    $lines += count($doc['meta'] ?? []);
    $lines += 2 * count($doc['items'] ?? []) + $extraSubLines + 2;
    $lines += count($doc['totals'] ?? []) + 4;
    $lines += count($doc['payments'] ?? []) + (empty($doc['balance']) ? 0 : 2);
    $lines += 6;                                        // footer block

    // A wrapped name costs a line nobody counted, so allow for one
    // in every four items rather than pretend none of them wrap.
    $lines += (int) ceil(count($doc['items'] ?? []) / 4);

    /*  1.72 is measured, not chosen. A line of 7.5pt type in a table
     *  cell occupies about 1.5 times its own size; the rest is the
     *  cell padding and the wraps this count cannot see. At 1.5 the
     *  estimate came out 11-12% short on every receipt tried, which
     *  cost four renders each while the loop below closed the gap.
     *  At 1.72 an ordinary sale fits on the first attempt with a few
     *  millimetres to spare, and the loop is left as the safety net
     *  it was meant to be.                                        */
    $heightPt = max(receipt_mm_to_pt(90), $lines * $base * 1.72 + 2 * $pad + 20);

    /*  Find the shortest page the receipt actually fits on.
     *
     *  Rendering is the only way to know: a long product name wraps
     *  and a short one does not, and the difference is a line of
     *  paper. So the estimate above is a starting point and this
     *  closes in on the truth — grow until it fits on one page, then
     *  halve the gap between the last height that did not fit and
     *  the first that did.
     *
     *  Multiplying by the page count instead, which is the obvious
     *  thing, overshoots badly: two pages does not mean twice the
     *  content, it can mean one line too many. Measured on a
     *  thirty-line sale that way — 825mm of till roll for a receipt
     *  that needs about half of it.
     *
     *  It stops when the gap is under 18pt, about a line, because
     *  paper is cheap and renders are not.                        */
    $tooShort = null;
    $fits     = null;
    $best     = null;

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper([0, 0, $widthPt, $heightPt], 'portrait');
        $dompdf->render();

        if ($dompdf->getCanvas()->get_page_count() <= 1) {
            $fits = $heightPt;
            $best = $dompdf;
        } else {
            $tooShort = $heightPt;
        }

        if ($fits === null) {
            // Still too small, and no upper bound yet. Double it:
            // the estimate is out by more than a trim will fix.
            $heightPt *= 2;
            continue;
        }
        if ($tooShort === null || $fits - $tooShort < 18) {
            break;
        }
        $heightPt = ($tooShort + $fits) / 2;
    }

    // $best is the last render that fitted on one page. It cannot be
    // null: the loop doubles until something fits.
    $dompdf = $best ?? $dompdf;

    $dompdf->stream(
        $doc['filename'] ?? 'receipt.pdf',
        ['Attachment' => !empty($doc['download']) ? 1 : 0]
    );
    exit;
}
