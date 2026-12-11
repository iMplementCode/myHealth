<?php

/**
 * ============================================================
 *  Double entry — the chart of accounts and the journal
 * ------------------------------------------------------------
 *  Everything financial in this application was single entry.
 *  That is not a criticism of it: a shop can run for years on
 *  documents and a cash book, and this one does. What single
 *  entry cannot do is prove itself. Nothing has to reconcile,
 *  no figure can be traced through an account, and anything
 *  that is not an invoice, a payment or an expense — a
 *  depreciation charge, an accrual, an owner's drawing, the
 *  opening balances on the first day — has nowhere to go.
 *
 *  The documents stay authoritative. The journal records what
 *  they mean in accounting terms, carrying the document it came
 *  from, and a unique index means one document posts exactly
 *  once however often the posting routine runs. The profit and
 *  loss keeps reading documents; the trial balance reads the
 *  journal; and where the two disagree the screen says so.
 *
 *  Two sets of books that disagree silently is the worst
 *  outcome available here, and it is the one thing this file is
 *  arranged to prevent.
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/documents.php';

/**
 * Which side of an account increases it.
 *
 * Assets and expenses are debit-normal; liabilities, equity and
 * income are credit-normal. Every balance and every report in
 * this file is a signed sum, and this function is the sign.
 */
function account_is_debit_normal(string $type): bool
{
    return in_array($type, ['asset', 'expense'], true);
}

/** SQL for an account's movement, signed the way the account runs. */
function account_movement_sql(string $lines = 'jl', string $acc = 'a'): string
{
    return "CASE WHEN {$acc}.type IN ('asset', 'expense')
                 THEN COALESCE(SUM({$lines}.debit), 0) - COALESCE(SUM({$lines}.credit), 0)
                 ELSE COALESCE(SUM({$lines}.credit), 0) - COALESCE(SUM({$lines}.debit), 0)
            END";
}

/** The whole chart, ordered the way it is read. */
function accounts_all(bool $activeOnly = false): array
{
    return db_all(
        'SELECT a.*, p.name AS parent_name
           FROM accounts a
      LEFT JOIN accounts p ON p.account_id = a.parent_id'
        . ($activeOnly ? ' WHERE a.is_active' : '') .
        ' ORDER BY a.code'
    );
}

/** The accounts somebody may actually post to. */
function accounts_postable(): array
{
    return db_all(
        'SELECT account_id, code, name, type, subtype
           FROM accounts
          WHERE is_active AND NOT is_header
          ORDER BY code'
    );
}

/**
 * One account by its code.
 *
 * The posting routines name accounts by code rather than id,
 * because a code is stable, readable in a diff, and survives a
 * database rebuilt from the migrations in a different order.
 */
function account_by_code(string $code): ?array
{
    static $cache = [];
    if (!array_key_exists($code, $cache)) {
        $cache[$code] = db_one(
            'SELECT * FROM accounts WHERE code = :c',
            [':c' => $code]
        );
    }
    return $cache[$code];
}

/**
 * Write one balanced entry.
 *
 *   $entry  date, memo, source_table, source_id
 *   $lines  [ ['account' => '1110', 'debit' => 250.00, 'memo' => …], … ]
 *           'account' takes a code or an account_id.
 *
 * Returns ['ok' => bool, 'message' => string, 'entry_id' => ?int,
 *          'number' => ?string, 'existing' => bool].
 *
 * Idempotent where a source is given: posting the same document
 * twice returns the first entry rather than a second one, so the
 * posting routine can be re-run over history without doubling
 * the books. That is also why it checks before writing rather
 * than relying on the unique index to throw — a caught exception
 * would already have burned a document number.
 */
function journal_post(array $entry, array $lines): array
{
    $sourceTable = $entry['source_table'] ?? null;
    $sourceId    = isset($entry['source_id']) ? (int) $entry['source_id'] : null;

    if ($sourceTable && $sourceId) {
        $already = db_one(
            'SELECT entry_id, entry_number FROM journal_entries
              WHERE source_table = :t AND source_id = :i',
            [':t' => $sourceTable, ':i' => $sourceId]
        );
        if ($already) {
            return [
                'ok'       => true,
                'existing' => true,
                'entry_id' => (int) $already['entry_id'],
                'number'   => $already['entry_number'],
                'message'  => 'Already posted as ' . $already['entry_number'] . '.',
            ];
        }
    }

    //  Resolve codes to ids and total both sides before opening a
    //  transaction. A refusal that never started one cannot leave
    //  anything half-written.
    $resolved = [];
    $debits   = 0.0;
    $credits  = 0.0;

    foreach ($lines as $i => $line) {
        /*  Read the amounts first, because whether this row is a
            line at all is decided by them. The form renders six
            rows and most entries use two; the four blank ones
            have no account and no amount, and demanding an
            account before noticing they are blank refused every
            entry anybody typed. Found by filling the real form
            in a browser rather than by reading this.

            A row with an amount and no account is a different
            thing — somebody meant something by it — so that is
            refused and says which line.                        */
        $debit  = round((float) ($line['debit']  ?? 0), 2);
        $credit = round((float) ($line['credit'] ?? 0), 2);

        $ref = '';
        if (isset($line['account_id']) && $line['account_id'] !== '' && $line['account_id'] !== null) {
            $ref = (string) $line['account_id'];
        } elseif (isset($line['account']) && $line['account'] !== '' && $line['account'] !== null) {
            $ref = (string) $line['account'];
        }

        if ($ref === '' && $debit === 0.0 && $credit === 0.0) {
            continue; // a blank row on the form
        }
        if ($ref === '') {
            return journal_refusal(
                'Line ' . ($i + 1) . ' has an amount but no account.'
            );
        }
        if ($debit === 0.0 && $credit === 0.0) {
            continue; // an account chosen and nothing entered against it
        }

        /*  'account' is a code, 'account_id' is an id, and neither
            is guessed from the other. Sniffing with ctype_digit()
            was the first attempt and cannot work here: every code
            in the chart is digits, so '1110' read as an id found
            nothing and every posting was refused.               */
        $account = isset($line['account_id']) && $line['account_id'] !== '' && $line['account_id'] !== null
            ? db_one('SELECT * FROM accounts WHERE account_id = :id', [':id' => (int) $line['account_id']])
            : account_by_code($ref);

        if (!$account) {
            return journal_refusal('Line ' . ($i + 1) . ' names an account that does not exist: ' . $ref);
        }
        if ($account['is_header']) {
            return journal_refusal(
                $account['name'] . ' is a heading and totals its children; post to one of those instead.'
            );
        }
        if ($debit < 0 || $credit < 0) {
            return journal_refusal('A line cannot be negative. Put it on the other side instead.');
        }
        if ($debit > 0 && $credit > 0) {
            return journal_refusal('Line ' . ($i + 1) . ' has both a debit and a credit.');
        }

        $debits  += $debit;
        $credits += $credit;
        $resolved[] = [
            'account_id' => (int) $account['account_id'],
            'debit'      => $debit,
            'credit'     => $credit,
            'memo'       => $line['memo'] ?? null,
        ];
    }

    if (count($resolved) < 2) {
        return journal_refusal('An entry needs at least two lines — something given and something taken.');
    }

    /*  Compared at two decimals, which is the precision the
        column holds. Comparing floats exactly would reject an
        entry that is correct to the cent because a third of a
        shilling does not divide evenly.                        */
    if (abs($debits - $credits) > 0.005) {
        return journal_refusal(sprintf(
            'That does not balance: debits %s, credits %s, out by %s.',
            number_format($debits, 2),
            number_format($credits, 2),
            number_format(abs($debits - $credits), 2)
        ));
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $number = next_document_number('journal_entries', 'entry_number', 'JE');

        $ins = $pdo->prepare(
            'INSERT INTO journal_entries
                (entry_number, entry_date, memo, source_table, source_id, reverses_id, created_by)
             VALUES (:n, :d, :m, :st, :si, :rev, :by)
             RETURNING entry_id'
        );
        $ins->execute([
            ':n'   => $number,
            ':d'   => $entry['date'] ?? date('Y-m-d'),
            ':m'   => ($entry['memo'] ?? '') !== '' ? $entry['memo'] : null,
            ':st'  => $sourceTable,
            ':si'  => $sourceTable ? $sourceId : null,
            ':rev' => $entry['reverses_id'] ?? null,
            ':by'  => current_user()['id'] ?? null,
        ]);
        $entryId = (int) $ins->fetchColumn();

        $lineIns = $pdo->prepare(
            'INSERT INTO journal_lines (entry_id, account_id, debit, credit, memo, line_no)
             VALUES (:e, :a, :d, :c, :m, :n)'
        );
        foreach ($resolved as $n => $line) {
            $lineIns->execute([
                ':e' => $entryId,
                ':a' => $line['account_id'],
                ':d' => $line['debit'],
                ':c' => $line['credit'],
                ':m' => $line['memo'],
                ':n' => $n + 1,
            ]);
        }

        /*  The deferred constraint trigger fires here, not above.
            If the arithmetic disagrees with the database's own
            view of it, this is where it is caught — and nothing
            is written.                                          */
        $pdo->commit();

        return [
            'ok'       => true,
            'existing' => false,
            'entry_id' => $entryId,
            'number'   => $number,
            'message'  => 'Posted as ' . $number . '.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[JOURNAL] ' . $e->getMessage());

        //  The balance trigger's own words are worth passing on;
        //  anything else is not something a user can act on.
        $message = str_contains($e->getMessage(), 'does not balance')
            ? 'That entry does not balance.'
            : 'That entry could not be posted. Nothing was written.';

        return ['ok' => false, 'existing' => false, 'entry_id' => null, 'number' => null, 'message' => $message];
    }
}

/** Shorthand for the refusals above. */
function journal_refusal(string $message): array
{
    return ['ok' => false, 'existing' => false, 'entry_id' => null, 'number' => null, 'message' => $message];
}

/**
 * The trial balance.
 *
 * Every account with its debits, its credits, and the balance in
 * the column the account runs in. If the two totals differ, the
 * books do not balance — which the constraint trigger should make
 * impossible, so the screen treats it as an alarm rather than a
 * figure.
 */
function trial_balance(string $from, string $to): array
{
    $rows = db_all(
        'SELECT a.account_id, a.code, a.name, a.type, a.subtype,
                COALESCE(SUM(jl.debit), 0)  AS debits,
                COALESCE(SUM(jl.credit), 0) AS credits
           FROM accounts a
      LEFT JOIN journal_lines   jl ON jl.account_id = a.account_id
      LEFT JOIN journal_entries je ON je.entry_id = jl.entry_id
                                  AND je.entry_date BETWEEN :from AND :to
          WHERE NOT a.is_header
            AND je.entry_id IS NOT NULL
          GROUP BY a.account_id, a.code, a.name, a.type, a.subtype
          ORDER BY a.code',
        [':from' => $from, ':to' => $to]
    );

    $totalDebit = $totalCredit = 0.0;
    foreach ($rows as &$row) {
        $row['debits']  = (float) $row['debits'];
        $row['credits'] = (float) $row['credits'];
        $row['balance'] = account_is_debit_normal((string) $row['type'])
            ? $row['debits'] - $row['credits']
            : $row['credits'] - $row['debits'];
        $totalDebit  += $row['debits'];
        $totalCredit += $row['credits'];
    }
    unset($row);

    return [
        'rows'      => $rows,
        'debits'    => $totalDebit,
        'credits'   => $totalCredit,
        'balanced'  => abs($totalDebit - $totalCredit) < 0.005,
        'out_by'    => $totalDebit - $totalCredit,
    ];
}

/**
 * What an account held before the period opened.
 *
 * The date filter is a WHERE over an inner join, and that is the
 * whole point of this function rather than a detail of it. It was
 * written as
 *
 *     LEFT JOIN journal_entries je
 *            ON je.entry_id = jl.entry_id AND je.entry_date < :from
 *
 * which reads as a filter and is not one: a condition in a LEFT
 * JOIN's ON clause does not remove rows, it only leaves the right
 * side NULL. Every line the account had ever carried stayed in
 * the SUM, so the opening balance was the all-time total — on
 * every ledger, in every period, silently, because with a few
 * entries in one month it looks plausible.
 *
 * A load test is what found it: ten thousand entries made the
 * opening balance twenty-five million against a first movement of
 * four thousand, which is not a number anybody can misread.
 */
function account_opening_balance(int $accountId, string $from): float
{
    $type = db_value('SELECT type FROM accounts WHERE account_id = :id', [':id' => $accountId]);
    if ($type === null || $type === false) {
        return 0.0;
    }

    $row = db_one(
        'SELECT COALESCE(SUM(jl.debit), 0)  AS debits,
                COALESCE(SUM(jl.credit), 0) AS credits
           FROM journal_lines jl
           JOIN journal_entries je ON je.entry_id = jl.entry_id
          WHERE jl.account_id = :id
            AND je.entry_date < :from',
        [':id' => $accountId, ':from' => $from]
    );

    $debits  = (float) ($row['debits']  ?? 0);
    $credits = (float) ($row['credits'] ?? 0);

    return account_is_debit_normal((string) $type) ? $debits - $credits : $credits - $debits;
}

/**
 * One account's movements, with a running balance, one page at
 * a time.
 *
 * Paginated because it was not, and a load test said so: ten
 * thousand entries against Cash in hand rendered a seven
 * megabyte page. A pharmacy taking a hundred payments a day puts
 * thirty-six thousand lines a year through that one account, so
 * the page was going to reach twenty-five megabytes inside a
 * year of ordinary trading and then keep going.
 *
 * The running balance is computed by Postgres over the whole
 * period and only then cut to a page, because a balance carried
 * down has to count every row before it — doing the sum in PHP
 * would mean fetching everything again, which is the thing being
 * fixed.
 */
function account_ledger(int $accountId, string $from, string $to, int $perPage = 50, int $offset = 0): array
{
    $account = db_one('SELECT * FROM accounts WHERE account_id = :id', [':id' => $accountId]);
    if (!$account) {
        return ['account' => null, 'rows' => [], 'opening' => 0.0, 'closing' => 0.0, 'total' => 0];
    }

    $debitNormal = account_is_debit_normal((string) $account['type']);
    $movement    = $debitNormal ? '(jl.debit - jl.credit)' : '(jl.credit - jl.debit)';
    $opening     = account_opening_balance($accountId, $from);

    $total = (int) db_value(
        'SELECT COUNT(*)
           FROM journal_lines jl
           JOIN journal_entries je ON je.entry_id = jl.entry_id
          WHERE jl.account_id = :id AND je.entry_date BETWEEN :from AND :to',
        [':id' => $accountId, ':from' => $from, ':to' => $to]
    );

    $rows = db_all(
        'SELECT * FROM (
             SELECT je.entry_id, je.entry_number, je.entry_date, je.memo AS entry_memo,
                    je.source_table, je.source_id,
                    jl.debit, jl.credit, jl.memo AS line_memo,
                    SUM(' . $movement . ') OVER (
                        ORDER BY je.entry_date, je.entry_id, jl.line_no, jl.line_id
                        ROWS UNBOUNDED PRECEDING
                    ) AS running
               FROM journal_lines jl
               JOIN journal_entries je ON je.entry_id = jl.entry_id
              WHERE jl.account_id = :id
                AND je.entry_date BETWEEN :from AND :to
         ) t
         ORDER BY t.entry_date, t.entry_id
         LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset,
        [':id' => $accountId, ':from' => $from, ':to' => $to]
    );

    foreach ($rows as &$row) {
        $row['balance'] = $opening + (float) $row['running'];
    }
    unset($row);

    //  The closing balance is the whole period's, not the page's:
    //  somebody looking at page one still needs to know where the
    //  account ends up.
    $closing = $opening + (float) db_value(
        'SELECT COALESCE(SUM(' . $movement . '), 0)
           FROM journal_lines jl
           JOIN journal_entries je ON je.entry_id = jl.entry_id
          WHERE jl.account_id = :id AND je.entry_date BETWEEN :from AND :to',
        [':id' => $accountId, ':from' => $from, ':to' => $to]
    );

    return [
        'account' => $account,
        'rows'    => $rows,
        'opening' => $opening,
        'closing' => $closing,
        'total'   => $total,
    ];
}

/**
 * What the journal says the period made, by the same shape the
 * profit and loss uses.
 *
 * This exists to be compared against report_profit_and_loss(),
 * which reads documents instead. The two are built from different
 * sources on purpose: agreeing is evidence, and disagreeing is a
 * finding rather than a rounding difference to be hidden.
 */
function journal_profit_and_loss(string $from, string $to): array
{
    $rows = db_all(
        'SELECT a.type, a.subtype,
                COALESCE(SUM(jl.credit), 0) - COALESCE(SUM(jl.debit), 0) AS credit_net
           FROM accounts a
           JOIN journal_lines   jl ON jl.account_id = a.account_id
           JOIN journal_entries je ON je.entry_id = jl.entry_id
          WHERE je.entry_date BETWEEN :from AND :to
            AND a.type IN (\'income\', \'expense\')
          GROUP BY a.type, a.subtype',
        [':from' => $from, ':to' => $to]
    );

    $income = $costOfSales = $operating = 0.0;
    foreach ($rows as $row) {
        $net = (float) $row['credit_net'];
        if ($row['type'] === 'income') {
            $income += $net;
        } elseif ($row['subtype'] === 'cost_of_sales') {
            $costOfSales += -$net;
        } else {
            $operating += -$net;
        }
    }

    return [
        'income'        => $income,
        'cost_of_sales' => $costOfSales,
        'gross_profit'  => $income - $costOfSales,
        'expenses'      => $operating,
        'net_profit'    => $income - $costOfSales - $operating,
    ];
}

/**
 * IFRS Statement of Financial Position (Balance Sheet) from the
 * double-entry journal, as of a given date.
 *
 * Includes cumulative undistributed net profit/loss (Income − Expenses
 * through $asOf) inside Equity so Assets = Liabilities + Equity always
 * balances cleanly without requiring manual year-end closing entries.
 */
function balance_sheet_ledger(string $asOf): array
{
    $rows = db_all(
        "SELECT a.account_id, a.code, a.name, a.type, a.subtype,
                COALESCE(SUM(jl.debit), 0)  AS debits,
                COALESCE(SUM(jl.credit), 0) AS credits
           FROM accounts a
           JOIN journal_lines   jl ON jl.account_id = a.account_id
           JOIN journal_entries je ON je.entry_id = jl.entry_id
                                  AND je.entry_date <= :asof
          WHERE NOT a.is_header
          GROUP BY a.account_id, a.code, a.name, a.type, a.subtype
          ORDER BY a.code",
        [':asof' => $asOf]
    );

    $nonCurrentAssets      = [];
    $currentAssets         = [];
    $nonCurrentLiabilities = [];
    $currentLiabilities    = [];
    $equity                = [];
    $incomeTotal           = 0.0;
    $expenseTotal          = 0.0;

    foreach ($rows as $r) {
        $debits  = (float) $r['debits'];
        $credits = (float) $r['credits'];
        $type    = (string) $r['type'];
        $sub     = (string) ($r['subtype'] ?? '');

        if ($type === 'income') {
            $incomeTotal += ($credits - $debits);
            continue;
        }
        if ($type === 'expense') {
            $expenseTotal += ($debits - $credits);
            continue;
        }

        $bal = account_is_debit_normal($type) ? ($debits - $credits) : ($credits - $debits);
        if (abs($bal) < 0.005) {
            continue;
        }

        $item = [
            'account_id' => (int) $r['account_id'],
            'code'       => (string) $r['code'],
            'name'       => (string) $r['name'],
            'subtype'    => $sub,
            'balance'    => $bal,
        ];

        if ($type === 'asset') {
            if (in_array($sub, ['fixed', 'fixed_contra', 'non_current'], true) || str_starts_with($item['code'], '18') || str_starts_with($item['code'], '19')) {
                $nonCurrentAssets[] = $item;
            } else {
                $currentAssets[] = $item;
            }
        } elseif ($type === 'liability') {
            if ($sub === 'loan' || str_starts_with($item['code'], '25') || str_starts_with($item['code'], '26')) {
                $nonCurrentLiabilities[] = $item;
            } else {
                $currentLiabilities[] = $item;
            }
        } elseif ($type === 'equity') {
            $equity[] = $item;
        }
    }

    $currentNetProfit = round($incomeTotal - $expenseTotal, 2);
    if (abs($currentNetProfit) >= 0.005) {
        $equity[] = [
            'account_id' => null,
            'code'       => '3999',
            'name'       => 'Current & Accumulated Net Profit / (Loss)',
            'subtype'    => 'retained',
            'balance'    => $currentNetProfit,
        ];
    }

    $sum = static fn(array $list): float => array_reduce($list, static fn(float $c, array $x): float => $c + $x['balance'], 0.0);

    $totNonCurrentAssets = round($sum($nonCurrentAssets), 2);
    $totCurrentAssets    = round($sum($currentAssets), 2);
    $totAssets           = round($totNonCurrentAssets + $totCurrentAssets, 2);

    $totNonCurrentLiab   = round($sum($nonCurrentLiabilities), 2);
    $totCurrentLiab      = round($sum($currentLiabilities), 2);
    $totLiabilities      = round($totNonCurrentLiab + $totCurrentLiab, 2);
    $totEquity           = round($sum($equity), 2);
    $totLiabAndEquity    = round($totLiabilities + $totEquity, 2);

    $diff = round($totAssets - $totLiabAndEquity, 2);

    return [
        'as_of'                   => $asOf,
        'non_current_assets'      => $nonCurrentAssets,
        'current_assets'          => $currentAssets,
        'non_current_liabilities' => $nonCurrentLiabilities,
        'current_liabilities'     => $currentLiabilities,
        'equity'                  => $equity,
        'net_profit'              => $currentNetProfit,
        'total_non_current_assets'=> $totNonCurrentAssets,
        'total_current_assets'    => $totCurrentAssets,
        'total_assets'            => $totAssets,
        'total_non_current_liab'  => $totNonCurrentLiab,
        'total_current_liab'      => $totCurrentLiab,
        'total_liabilities'       => $totLiabilities,
        'total_equity'            => $totEquity,
        'total_liab_and_equity'   => $totLiabAndEquity,
        'balanced'                => abs($diff) < 0.01,
        'difference'              => $diff,
        'has_entries'             => count($rows) > 0,
    ];
}

/**
 * Operational Balance Sheet computed directly from live source ledgers
 * (Cash Book, Inventory Valuation, Aged Receivables, Pending Insurance
 * Claims, Fixed Assets NBV, Aged Payables, Customer Advances, Loans,
 * and Invested Capital) plus standard IFRS liquidity & solvency ratios.
 */
function balance_sheet_operational(string $asOf): array
{
    require_once __DIR__ . '/cashbook.php';
    $pos = cash_position($asOf);

    $pendingClaims = table_exists('insurance_claims')
        ? (float) db_value(
            "SELECT COALESCE(SUM(COALESCE(approved_amount, claimed_amount)), 0)
               FROM insurance_claims
              WHERE service_date <= :d
                AND invoice_id IS NULL
                AND status IN ('submitted', 'approved', 'partially_approved')",
            [':d' => $asOf]
        )
        : 0.0;

    $currentAssets = [
        ['name' => 'Cash & Bank Balances',          'amount' => (float) $pos['cash_and_bank']],
        ['name' => 'Medicine & Clinical Inventory', 'amount' => (float) $pos['inventory']],
        ['name' => 'Patient & Trade Receivables',   'amount' => (float) $pos['trade_receivables']],
    ];
    if ($pendingClaims > 0.005) {
        $currentAssets[] = ['name' => 'Uninvoiced Insurance / SHA Claims', 'amount' => $pendingClaims];
    }
    if ((float) $pos['staff_loans'] > 0.005) {
        $currentAssets[] = ['name' => 'Staff Loans Receivable', 'amount' => (float) $pos['staff_loans']];
    }
    if ((float) $pos['supplier_prepayments'] > 0.005) {
        $currentAssets[] = ['name' => 'Supplier Prepayments', 'amount' => (float) $pos['supplier_prepayments']];
    }
    if ((float) $pos['informal_credit'] > 0.005) {
        $currentAssets[] = ['name' => 'Other Receivables & Float', 'amount' => (float) $pos['informal_credit']];
    }

    $nonCurrentAssets = [
        ['name' => 'Medical Equipment & Fixed Assets (Net Book Value)', 'amount' => (float) $pos['fixed_assets']],
    ];

    $currentLiab = [
        ['name' => 'Supplier Accounts Payable',       'amount' => (float) ($pos['trade_payables'] ?? 0)],
        ['name' => 'Patient / Customer Deposits',     'amount' => (float) ($pos['customer_advances'] ?? 0)],
        ['name' => 'Customer Refunds Payable',        'amount' => (float) ($pos['customer_refunds_due'] ?? 0)],
    ];
    $nonCurrentLiab = [
        ['name' => 'Loans & Debt Facilities',         'amount' => (float) ($pos['investor_loans'] ?? 0)],
    ];

    $totCurAssets  = round(array_sum(array_column($currentAssets, 'amount')), 2);
    $totNonCur     = round(array_sum(array_column($nonCurrentAssets, 'amount')), 2);
    $totAssets     = round($totCurAssets + $totNonCur, 2);
    $totCurLiab    = round(array_sum(array_column($currentLiab, 'amount')), 2);
    $totNonCurLiab = round(array_sum(array_column($nonCurrentLiab, 'amount')), 2);
    $totLiab       = round($totCurLiab + $totNonCurLiab, 2);

    $investedCapital = round((float) ($pos['invested_capital'] ?? 0), 2);
    $totalEquity     = round($totAssets - $totLiab, 2);
    $retainedSurplus = round($totalEquity - $investedCapital, 2);

    $equity = [
        ['name' => 'Capital Introduced / Share Capital', 'amount' => $investedCapital],
        ['name' => 'Retained Earnings & Accumulated Surplus', 'amount' => $retainedSurplus],
    ];

    $inventory   = (float) $pos['inventory'];
    $currentRatio = $totCurLiab > 0.005 ? round($totCurAssets / $totCurLiab, 2) : null;
    $quickRatio   = $totCurLiab > 0.005 ? round(($totCurAssets - $inventory) / $totCurLiab, 2) : null;
    $debtToEquity = abs($totalEquity) > 0.005 ? round($totLiab / $totalEquity, 2) : null;
    $workingCap   = round($totCurAssets - $totCurLiab, 2);

    return [
        'as_of'                    => $asOf,
        'current_assets'           => $currentAssets,
        'non_current_assets'       => $nonCurrentAssets,
        'current_liabilities'      => $currentLiab,
        'non_current_liabilities'  => $nonCurrentLiab,
        'equity'                   => $equity,
        'total_current_assets'     => $totCurAssets,
        'total_non_current_assets' => $totNonCur,
        'total_assets'             => $totAssets,
        'total_current_liab'       => $totCurLiab,
        'total_non_current_liab'   => $totNonCurLiab,
        'total_liabilities'        => $totLiab,
        'total_equity'             => $totalEquity,
        'total_liab_and_equity'    => round($totLiab + $totalEquity, 2),
        'ratios' => [
            'current_ratio'   => $currentRatio,
            'quick_ratio'     => $quickRatio,
            'debt_to_equity'  => $debtToEquity,
            'working_capital' => $workingCap,
        ],
    ];
}

/**
 * IFRS Direct Cash Flow Statement for a date range, reconciling
 * Opening Liquid Cash + Net Cash Change = Closing Liquid Cash.
 */
function cash_flow_statement(string $from, string $to): array
{
    require_once __DIR__ . '/cashbook.php';

    $prevDate    = date('Y-m-d', strtotime($from . ' -1 day'));
    $openMap     = cash_balances_asof($prevDate);
    $closeMap    = cash_balances_asof($to);
    $accounts    = cash_accounts(false);

    $openingCash = 0.0;
    $closingCash = 0.0;
    foreach ($accounts as $a) {
        if (!cash_type_is_liquid($a['account_type'])) continue;
        $id = (int) $a['cash_account_id'];
        $openingCash += (float) ($openMap[$id]  ?? $a['opening_balance']);
        $closingCash += (float) ($closeMap[$id] ?? $a['opening_balance']);
    }

    // Pull cash movements directly from cash_transactions on liquid accounts
    $rows = db_all(
        "SELECT ct.category, ct.direction, COALESCE(SUM(ct.amount), 0) AS total
           FROM cash_transactions ct
           JOIN cash_accounts ca ON ca.cash_account_id = ct.cash_account_id
          WHERE ct.txn_date BETWEEN :from AND :to
            AND ca.account_type IN ('cash', 'bank', 'mobile_money', 'mpesa', 'till', 'card')
            AND ct.category <> 'transfer'
          GROUP BY ct.category, ct.direction",
        [':from' => $from, ':to' => $to]
    );

    $operating = [];
    $investing = [];
    $financing = [];

    $catLabels = [
        'sale'             => 'Cash sales & dispensing receipts',
        'invoice_payment'  => 'Patient & payer invoice collections',
        'customer_advance' => 'Patient deposits & advances received',
        'customer_refund'  => 'Patient & customer refunds paid',
        'purchase'         => 'Payments to medicine & medical suppliers',
        'supplier_payment' => 'Supplier account settlements',
        'expense'          => 'Operating & facility expenses paid',
        'asset_purchase'   => 'Purchase of medical equipment & fixed assets',
        'asset_disposal'   => 'Proceeds from fixed asset disposal',
        'investment'       => 'Capital introduced & investor funding',
        'investment_repay' => 'Loan & investor repayments',
        'loan'             => 'Loans & staff advances movement',
        'owner_draw'       => 'Owner drawings / dividends',
        'other'            => 'Other operating cash flows',
    ];

    foreach ($rows as $r) {
        $cat   = (string) ($r['category'] ?: 'other');
        $dir   = (string) $r['direction'];
        $amt   = (float) $r['total'];
        if ($amt < 0.005) continue;
        $signed = $dir === 'in' ? $amt : -$amt;
        $label  = $catLabels[$cat] ?? (ucfirst(str_replace('_', ' ', $cat)) . ($dir === 'in' ? ' (inflow)' : ' (outflow)'));

        if (in_array($cat, ['asset_purchase', 'asset_disposal'], true)) {
            $investing[] = ['label' => $label, 'amount' => $signed];
        } elseif (in_array($cat, ['investment', 'investment_repay', 'loan', 'owner_draw'], true)) {
            $financing[] = ['label' => $label, 'amount' => $signed];
        } else {
            $operating[] = ['label' => $label, 'amount' => $signed];
        }
    }

    // Also inspect fixed_assets bought in period if not tagged as asset_purchase in cashbook
    $assetAcquisitions = table_exists('fixed_assets')
        ? (float) db_value(
            "SELECT COALESCE(SUM(cost), 0) FROM fixed_assets WHERE purchase_date BETWEEN :f AND :t",
            [':f' => $from, ':t' => $to]
        )
        : 0.0;

    $sum = static fn(array $list): float => round(array_reduce($list, static fn(float $c, array $x): float => $c + $x['amount'], 0.0), 2);
    $netOp  = $sum($operating);
    $netInv = $sum($investing);
    $netFin = $sum($financing);
    $netChg = round($netOp + $netInv + $netFin, 2);

    return [
        'from'               => $from,
        'to'                 => $to,
        'operating'          => $operating,
        'investing'          => $investing,
        'financing'          => $financing,
        'net_operating'      => $netOp,
        'net_investing'      => $netInv,
        'net_financing'      => $netFin,
        'net_change'         => $netChg,
        'opening_cash'       => round($openingCash, 2),
        'closing_cash'       => round($closingCash, 2),
        'computed_closing'   => round($openingCash + $netChg, 2),
        'asset_acquisitions' => round($assetAcquisitions, 2),
    ];
}

/** Map a payment method to its Chart of Accounts liquid asset code. */
function accounting_cash_code_for_method(?string $method): string
{
    return match (strtolower((string) $method)) {
        'mobile_money', 'mpesa' => '1130',
        'bank', 'bank_transfer', 'card', 'cheque', 'eft' => '1120',
        default => '1110',
    };
}

/** Map an expense category name to the best matching GL operating expense code. */
function accounting_expense_code(string $categoryName): string
{
    $c = mb_strtolower($categoryName);
    if (str_contains($c, 'salar') || str_contains($c, 'wage') || str_contains($c, 'payroll')) return '6100';
    if (str_contains($c, 'locum') || str_contains($c, 'doctor') || str_contains($c, 'specialist')) return account_by_code('6150') ? '6150' : '6800';
    if (str_contains($c, 'rent') || str_contains($c, 'lease')) return '6200';
    if (str_contains($c, 'electr') || str_contains($c, 'water') || str_contains($c, 'util')) return '6300';
    if (str_contains($c, 'waste') || str_contains($c, 'biohazard')) return account_by_code('6350') ? '6350' : '6400';
    if (str_contains($c, 'licen') || str_contains($c, 'permit') || str_contains($c, 'ppb')) return '6400';
    if (str_contains($c, 'transp') || str_contains($c, 'fuel') || str_contains($c, 'deliver')) return '6500';
    if (str_contains($c, 'repair') || str_contains($c, 'maint')) return '6600';
    if (str_contains($c, 'bank') || str_contains($c, 'mpesa') || str_contains($c, 'charge')) return '6700';
    if (str_contains($c, 'audit') || str_contains($c, 'legal') || str_contains($c, 'prof')) return '6800';
    return '6950';
}

/**
 * Idempotently sync unposted operational documents (invoices, payments,
 * expenses, supplier payments, stock disposals) into double-entry
 * journal entries so the Balance Sheet and Trial Balance stay current.
 *
 * @return array{posted: int, skipped: int, errors: int}
 */
function journal_sync_documents(?string $from = null, ?string $to = null): array
{
    $posted = $skipped = $errors = 0;
    $dateCond = static function (string $col) use ($from, $to, &$params): string {
        $sql = '';
        if ($from) { $sql .= " AND $col >= :from"; $params[':from'] = $from; }
        if ($to)   { $sql .= " AND $col <= :to";   $params[':to']   = $to; }
        return $sql;
    };

    // 1. Invoices (Revenue + Output VAT + COGS)
    $params = [];
    $w = $dateCond('i.issue_date');
    $invoices = db_all(
        "SELECT i.invoice_id, i.invoice_number, i.issue_date, i.subtotal, i.discount_amount,
                i.tax_amount, i.total_amount,
                (SELECT COALESCE(SUM(ii.quantity * COALESCE(ii.unit_cost, p.cost_price, 0)), 0)
                   FROM invoice_items ii JOIN products p ON p.product_id = ii.product_id
                  WHERE ii.invoice_id = i.invoice_id) AS cogs
           FROM invoices i
          WHERE i.status NOT IN ('cancelled', 'draft')
            AND i.total_amount > 0
            AND NOT EXISTS (
                SELECT 1 FROM journal_entries je
                 WHERE je.source_table = 'invoices' AND je.source_id = i.invoice_id
            ) $w
          ORDER BY i.issue_date, i.invoice_id",
        $params
    );
    foreach ($invoices as $inv) {
        $total = round((float) $inv['total_amount'], 2);
        $tax   = round((float) $inv['tax_amount'], 2);
        $net   = round($total - $tax, 2);
        $cogs  = round((float) $inv['cogs'], 2);

        $lines = [
            ['account' => '1200', 'debit' => $total, 'memo' => 'Receivable ' . $inv['invoice_number']],
            ['account' => '4100', 'credit' => $net,  'memo' => 'Sales revenue ' . $inv['invoice_number']],
        ];
        if ($tax > 0.005) {
            $lines[] = ['account' => '2200', 'credit' => $tax, 'memo' => 'Output VAT ' . $inv['invoice_number']];
        }
        if ($cogs > 0.005) {
            $lines[] = ['account' => '5100', 'debit' => $cogs, 'memo' => 'COGS ' . $inv['invoice_number']];
            $lines[] = ['account' => '1300', 'credit' => $cogs, 'memo' => 'Inventory release ' . $inv['invoice_number']];
        }
        $r = journal_post([
            'date'         => $inv['issue_date'],
            'memo'         => 'Invoice ' . $inv['invoice_number'],
            'source_table' => 'invoices',
            'source_id'    => (int) $inv['invoice_id'],
        ], $lines);
        if ($r['ok']) { $r['existing'] ? $skipped++ : $posted++; } else { $errors++; }
    }

    // 2. Invoice payments (Dr Cash/Bank/M-Pesa, Cr Accounts Receivable)
    if (table_exists('invoice_payments')) {
        $params = [];
        $w = $dateCond('ip.payment_date');
        $pays = db_all(
            "SELECT ip.payment_id, ip.payment_date, ip.amount, ip.method, i.invoice_number
               FROM invoice_payments ip
               JOIN invoices i ON i.invoice_id = ip.invoice_id
              WHERE ip.amount > 0
                AND NOT EXISTS (
                    SELECT 1 FROM journal_entries je
                     WHERE je.source_table = 'invoice_payments' AND je.source_id = ip.payment_id
                ) $w
              ORDER BY ip.payment_date, ip.payment_id",
            $params
        );
        foreach ($pays as $p) {
            $amt  = round((float) $p['amount'], 2);
            $code = accounting_cash_code_for_method($p['method']);
            $r = journal_post([
                'date'         => $p['payment_date'],
                'memo'         => 'Payment received · ' . $p['invoice_number'],
                'source_table' => 'invoice_payments',
                'source_id'    => (int) $p['payment_id'],
            ], [
                ['account' => $code,  'debit' => $amt,  'memo' => 'Receipt ' . $p['invoice_number']],
                ['account' => '1200', 'credit' => $amt, 'memo' => 'Settle AR ' . $p['invoice_number']],
            ]);
            if ($r['ok']) { $r['existing'] ? $skipped++ : $posted++; } else { $errors++; }
        }
    }

    // 3. Operating expenses
    if (table_exists('expenses')) {
        $params = [];
        $w = $dateCond('e.expense_date');
        $exps = db_all(
            "SELECT e.expense_id, e.expense_date, e.amount, e.description, e.payment_method,
                    COALESCE(ec.name, 'Operating expense') AS category_name
               FROM expenses e
               LEFT JOIN expense_categories ec ON ec.category_id = e.category_id
              WHERE e.status <> 'rejected' AND e.amount > 0
                AND NOT EXISTS (
                    SELECT 1 FROM journal_entries je
                     WHERE je.source_table = 'expenses' AND je.source_id = e.expense_id
                ) $w
              ORDER BY e.expense_date, e.expense_id",
            $params
        );
        foreach ($exps as $e) {
            $amt      = round((float) $e['amount'], 2);
            $expCode  = accounting_expense_code((string) $e['category_name']);
            $cashCode = accounting_cash_code_for_method($e['payment_method'] ?? 'cash');
            $r = journal_post([
                'date'         => $e['expense_date'],
                'memo'         => trim($e['category_name'] . ($e['description'] ? ' — ' . $e['description'] : '')),
                'source_table' => 'expenses',
                'source_id'    => (int) $e['expense_id'],
            ], [
                ['account' => $expCode,  'debit' => $amt,  'memo' => $e['category_name']],
                ['account' => $cashCode, 'credit' => $amt, 'memo' => 'Expense payout'],
            ]);
            if ($r['ok']) { $r['existing'] ? $skipped++ : $posted++; } else { $errors++; }
        }
    }

    // 4. Supplier payments
    if (table_exists('purchase_payments')) {
        $params = [];
        $w = $dateCond('pp.payment_date');
        $spays = db_all(
            "SELECT pp.payment_id, pp.payment_date, pp.amount, pp.method, s.name AS supplier_name
               FROM purchase_payments pp
               LEFT JOIN purchase_orders po ON po.po_id = pp.po_id
               LEFT JOIN suppliers s ON s.supplier_id = po.supplier_id
              WHERE pp.amount > 0
                AND NOT EXISTS (
                    SELECT 1 FROM journal_entries je
                     WHERE je.source_table = 'purchase_payments' AND je.source_id = pp.payment_id
                ) $w
              ORDER BY pp.payment_date, pp.payment_id",
            $params
        );
        foreach ($spays as $sp) {
            $amt      = round((float) $sp['amount'], 2);
            $cashCode = accounting_cash_code_for_method($sp['method'] ?? 'bank');
            $r = journal_post([
                'date'         => $sp['payment_date'],
                'memo'         => 'Supplier payment · ' . ($sp['supplier_name'] ?: 'Supplier'),
                'source_table' => 'purchase_payments',
                'source_id'    => (int) $sp['payment_id'],
            ], [
                ['account' => '2100',    'debit' => $amt,  'memo' => 'Settle AP'],
                ['account' => $cashCode, 'credit' => $amt, 'memo' => 'Paid supplier'],
            ]);
            if ($r['ok']) { $r['existing'] ? $skipped++ : $posted++; } else { $errors++; }
        }
    }

    // 5. Expired / damaged stock disposals
    if (table_exists('stock_disposals')) {
        $params = [];
        $w = $dateCond('sd.disposed_at::date');
        $disps = db_all(
            "SELECT sd.disposal_id, sd.disposed_at::date AS disp_date, sd.quantity, sd.reason,
                    COALESCE(pb.unit_cost, p.cost_price, 0) AS unit_cost, p.name AS product_name
               FROM stock_disposals sd
               JOIN product_batches pb ON pb.batch_id = sd.batch_id
               JOIN products p ON p.product_id = sd.product_id
              WHERE sd.quantity > 0
                AND NOT EXISTS (
                    SELECT 1 FROM journal_entries je
                     WHERE je.source_table = 'stock_disposals' AND je.source_id = sd.disposal_id
                ) $w
              ORDER BY sd.disposal_id",
            $params
        );
        foreach ($disps as $d) {
            $val = round((float) $d['quantity'] * (float) $d['unit_cost'], 2);
            if ($val < 0.01) { $skipped++; continue; }
            $r = journal_post([
                'date'         => $d['disp_date'],
                'memo'         => 'Stock write-off (' . $d['reason'] . ') · ' . $d['product_name'],
                'source_table' => 'stock_disposals',
                'source_id'    => (int) $d['disposal_id'],
            ], [
                ['account' => '5200', 'debit' => $val,  'memo' => 'Expired/damaged stock loss'],
                ['account' => '1300', 'credit' => $val, 'memo' => 'Remove written-off stock'],
            ]);
            if ($r['ok']) { $r['existing'] ? $skipped++ : $posted++; } else { $errors++; }
        }
    }

    return ['posted' => $posted, 'skipped' => $skipped, 'errors' => $errors];
}
