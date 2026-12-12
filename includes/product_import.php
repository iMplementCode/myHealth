<?php

/**
 * ============================================================
 *  Bulk Medicine & Stock CSV Importer
 * ------------------------------------------------------------
 *  Imports pharmacy & hospital inventory from either:
 *    1. myHealth Standard CSV template, OR
 *    2. Raw QuickBooks POS "Item Detail" CSV exports (including
 *       banner rows, double-comma spacers, Excel-corrupted sizes
 *       like 2000-03-01 -> 3-0, and bottom summary totals).
 *
 *  Automatically classifies dosage form, administration route,
 *  unit of measurement, pharmacy category, Rx & controlled
 *  substance flags, generates deterministic unique SKUs, and
 *  optionally creates opening batches in product_batches so
 *  batch_drift() remains at zero and FEFO works immediately.
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/pharmacy.php';

/** Canonical myHealth CSV export/import columns. */
const PRODUCT_IMPORT_COLUMNS = [
    'sku',
    'name',
    'strength',
    'generic_name',
    'dosage_form',
    'route',
    'category',
    'uom',
    'cost_price',
    'selling_price',
    'stock_quantity',
    'low_quantity_threshold',
    'requires_rx',
    'controlled_schedule',
    'storage',
    'barcode',
    'description',
];

/** Clean downloadable CSV template with example pharmacy lines. */
function product_import_template_csv(): string
{
    $sample = [
        [
            'sku' => 'MED-AMOX-500MG', 'name' => 'Amoxicillin Caps', 'strength' => '500mg',
            'generic_name' => 'Amoxicillin', 'dosage_form' => 'capsule', 'route' => 'oral',
            'category' => 'Antibiotics', 'uom' => 'capsule', 'cost_price' => '2.80',
            'selling_price' => '10.00', 'stock_quantity' => '250', 'low_quantity_threshold' => '30',
            'requires_rx' => 'yes', 'controlled_schedule' => '', 'storage' => 'room',
            'barcode' => '', 'description' => 'Oral broad-spectrum penicillin antibiotic',
        ],
        [
            'sku' => 'MED-PARA-500MG', 'name' => 'Paracetamol Tabs', 'strength' => '500mg',
            'generic_name' => 'Paracetamol', 'dosage_form' => 'tablet', 'route' => 'oral',
            'category' => 'Analgesics & Antipyretics', 'uom' => 'tablet', 'cost_price' => '0.95',
            'selling_price' => '2.00', 'stock_quantity' => '800', 'low_quantity_threshold' => '100',
            'requires_rx' => 'no', 'controlled_schedule' => '', 'storage' => 'room',
            'barcode' => '', 'description' => 'OTC analgesic and antipyretic',
        ],
        [
            'sku' => 'MED-CURA-60MLS', 'name' => 'Curamol Syr', 'strength' => '60mls',
            'generic_name' => 'Paracetamol', 'dosage_form' => 'syrup', 'route' => 'oral',
            'category' => 'Analgesics & Antipyretics', 'uom' => 'bottle', 'cost_price' => '27.16',
            'selling_price' => '50.00', 'stock_quantity' => '50', 'low_quantity_threshold' => '10',
            'requires_rx' => 'no', 'controlled_schedule' => '', 'storage' => 'room',
            'barcode' => '', 'description' => 'Paediatric oral suspension',
        ],
    ];
    return product_import_to_clean_csv($sample);
}

/** Serialize normalized product rows to an Excel-safe UTF-8 CSV string. */
function product_import_to_clean_csv(array $rows): string
{
    $fh = fopen('php://temp', 'r+');
    // UTF-8 BOM so Microsoft Excel opens accents/symbols cleanly.
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, PRODUCT_IMPORT_COLUMNS);
    foreach ($rows as $r) {
        $line = [];
        foreach (PRODUCT_IMPORT_COLUMNS as $col) {
            $val = $r[$col] ?? '';
            if (is_bool($val)) {
                $val = $val ? 'yes' : 'no';
            }
            $line[] = \MyHealth\Core\Security\SecurityGuard::neutralizeSpreadsheetCell((string) $val);
        }
        fputcsv($fh, $line);
    }
    rewind($fh);
    $csv = (string) stream_get_contents($fh);
    fclose($fh);
    return $csv;
}

/** Parse a number string safely (strips commas, currency prefixes, spaces). */
function product_import_num(mixed $v): float
{
    $s = trim((string) $v);
    if ($s === '') return 0.0;
    $s = str_replace([',', 'KES', 'Ksh', 'USD', '$', ' '], '', $s);
    return is_numeric($s) ? (float) $s : 0.0;
}

/** Normalize Excel-corrupted or messy Size/Strength values. */
function product_import_clean_size(string $itemName, string $rawSize): string
{
    $s = trim($rawSize);
    if ($s === '') return '';

    $lowerName = strtolower($itemName);

    // Excel auto-converts suture gauges "3-0" -> "2000-03-01", "2-0" -> "2000-02-01"
    if (preg_match('/^2000-0?(\d{1,2})-01$/', $s, $m)) {
        return $m[1] . '-0';
    }
    // Excel auto-converts percentages like "10%" -> "0.1", "95%" -> "0.95", "40%" -> "0.4"
    if (preg_match('/^0\.\d+$/', $s) && (str_contains($lowerName, 'iodine') || str_contains($lowerName, 'caustic') || str_contains($lowerName, 'spirit'))) {
        $pct = round(((float) $s) * 100, 1);
        return (floor($pct) == $pct ? (string) (int) $pct : (string) $pct) . '%';
    }

    // Fix common pharmacy typos in volume units
    $s = preg_replace('/\b(\d+)\s*lrt\b/i', '$1L', $s) ?? $s;
    $s = preg_replace('/\b(\d+)\s*ltrs?\b/i', '$1L', $s) ?? $s;
    $s = preg_replace('/\b(\d+)\s*ms\b/i', '$1mls', $s) ?? $s;
    $s = preg_replace('/\b(\d+)\s*mgs\b/i', '$1mg', $s) ?? $s;

    return trim($s);
}

/** Infer dosage_form, route, and uom from item name + size. */
function product_import_infer_clinical(string $name, string $size): array
{
    $hay = strtolower($name . ' ' . $size);
    $n   = strtolower($name);

    $form  = 'other';
    $route = 'other';
    $uom   = 'piece';

    if (preg_match('/\b(tabs?|tablets?|softlets?)\b/', $n)) {
        $form = 'tablet'; $route = 'oral'; $uom = 'tablet';
    } elseif (preg_match('/\b(caps?|capsules?|vapocaps?)\b/', $n) && !str_contains($n, 'corn cap')) {
        $form = 'capsule'; $route = 'oral'; $uom = 'capsule';
    } elseif (preg_match('/\b(syr|syrup|elixir|linctus|exp|expectorant)\b/', $n)) {
        $form = 'syrup'; $route = 'oral'; $uom = 'bottle';
    } elseif (preg_match('/\b(susp|suspension)\b/', $n)) {
        $form = 'suspension'; $route = 'oral'; $uom = 'bottle';
    } elseif (preg_match('/\b(supp|suppository)\b/', $n)) {
        $form = 'suppository'; $route = 'rectal'; $uom = 'piece';
    } elseif (preg_match('/\b(pess|pessary)\b/', $n) || preg_match('/\bv[136]\b/', strtolower($size))) {
        $form = 'pessary'; $route = 'vaginal'; $uom = 'pack';
    } elseif (preg_match('/\b(inj|injection)\b/', $n)) {
        $form = 'injection'; $route = 'im'; $uom = 'vial';
    } elseif (preg_match('/\b(dextrose|ringer|normal saline)\b/', $n)) {
        $form = 'infusion'; $route = 'iv'; $uom = 'bottle';
    } elseif (preg_match('/\b(cream|lotion|sunscreen)\b/', $n)) {
        $form = 'cream'; $route = 'topical'; $uom = 'tube';
        if (str_contains($n, 'lotion') || str_contains($n, 'sunscreen')) $uom = 'bottle';
    } elseif (preg_match('/\b(oint|ointment|balm|rub)\b/', $n)) {
        $form = 'ointment'; $route = 'topical'; $uom = 'tube';
    } elseif (preg_match('/\b(gel|jelly|liniment)\b/', $n)) {
        $form = 'gel'; $route = 'topical'; $uom = 'tube';
        if (str_contains($n, 'gastro') || str_contains($n, 'peptica') || str_contains($n, 'relcer') || str_contains($n, 'sucrafil') || str_contains($n, 'viscid') || str_contains($n, 'alugel')) {
            $route = 'oral'; $uom = 'bottle';
        }
    } elseif (preg_match('/\b(drop|drops|tears)\b/', $n)) {
        $form = 'drops'; $uom = 'bottle';
        if (str_contains($n, 'eye') || str_contains($n, 'occulast') || str_contains($n, 'tears') || str_contains($n, 'patanol') || str_contains($n, 'ceprolen') || str_contains($n, 'dextracin') || str_contains($n, 'probeta') || str_contains($n, 'xbeta') || str_contains($n, 'xsone') || str_contains($n, 'orbidex') || str_contains($n, 'p-solon')) {
            $route = 'ophthalmic';
        } elseif (str_contains($n, 'otorex')) {
            $route = 'otic';
        } elseif (str_contains($n, 'saline') || str_contains($n, 'ephedrine')) {
            $route = 'nasal';
        } else {
            $route = 'oral';
        }
    } elseif (preg_match('/\b(inhaler)\b/', $n)) {
        $form = 'inhaler'; $route = 'inhaled'; $uom = 'piece';
    } elseif (preg_match('/\b(spray)\b/', $n)) {
        $form = 'spray'; $uom = 'bottle';
        $route = str_contains($n, 'nasal') || str_contains($n, 'saline') || str_contains($n, 'momate') || str_contains($n, 'fricks')
            ? 'nasal' : 'topical';
    } elseif (preg_match('/\b(loz|lozenge|lozanges)\b/', $n)) {
        $form = 'lozenge'; $route = 'oral'; $uom = 'pack';
    } elseif (preg_match('/\b(sachet|satchet|ors|eno|fizz)\b/', $n)) {
        $form = 'sachet'; $route = 'oral'; $uom = 'sachet';
    } elseif (preg_match('/\b(powder)\b/', $n)) {
        $form = 'powder'; $route = 'topical'; $uom = 'bottle';
    } elseif (preg_match('/\b(m\/w|mouth|soln|liquid|spirit|peroxide|iodine|savlon|dettol|antiseptic|sanitizer|shampoo|paraffin|gripe water|hypochlorite|water guard|wash|microenema)\b/', $n)) {
        $form = 'solution'; $uom = 'bottle';
        if (str_contains($n, 'microenema')) $route = 'rectal';
        elseif (str_contains($n, 'gripe') || str_contains($n, 'astymin') || str_contains($n, 'astyfer') || str_contains($n, 'cital') || str_contains($n, 'zyrtec')) $route = 'oral';
        else $route = 'topical';
    } elseif (preg_match('/\b(syringe)\b/', $n)) {
        $form = 'device'; $route = 'other'; $uom = 'syringe';
    } elseif (preg_match('/\b(bp machine|thermometer|test kit|self kit|test strips|needle|lancet|blade|bandage|gauze|cotton|gloves|mask|plaster|elastoplast|primapore|pop|zop|cutgu|knee support|hot water|tongue|floss|corn cap|envelopes)\b/', $n)) {
        $form = 'device'; $route = 'other'; $uom = 'piece';
        if (preg_match('/\b(kit|strips|wipes|pads|tampon|liners|gloves|mask|envelopes)\b/', $n)) {
            $uom = 'pack';
        }
    } elseif (preg_match('/\b(kit|pads|tampon|liners|wipes|kiss|trust|cdee|kamasutra|leo studded)\b/', $n)) {
        $form = 'other'; $route = 'other'; $uom = 'pack';
    } elseif (preg_match('/\b\d+\s*mls?\b/', strtolower($size))) {
        $form = 'solution'; $route = 'oral'; $uom = 'bottle';
    } elseif (preg_match('/\b\d+\s*mg\b/', strtolower($size))) {
        $form = 'tablet'; $route = 'oral'; $uom = 'tablet';
    }

    // Kits & small multi-packs (e.g., 2's, 3's, 4's, 7's, 21's, 28's) sold as complete packs
    if (str_contains($n, 'kit') || in_array(strtolower($size), ["2's", "3's", "4's", "7's", "21's", "28's"], true)) {
        if ($uom === 'tablet' || $uom === 'capsule' || $uom === 'piece') {
            $uom = 'pack';
        }
    }

    return ['dosage_form' => $form, 'route' => $route, 'uom' => $uom];
}

/** Infer pharmacy category, Rx flag, and controlled schedule from drug name. */
function product_import_infer_taxonomy(string $name, string $attribute = ''): array
{
    $n = strtolower($name . ' ' . $attribute);

    $controlled = '';
    $rx = false;
    $category = 'General & Specialty Pharmacy';

    // Controlled / Psychotropic / Narcotic medicines (PPB Kenya schedules)
    if (preg_match('/\b(domadol|tramadol|ketamin|morphine|pethidine|codeine)\b/', $n)) {
        $controlled = 'narcotic';
        $rx = true;
        $category = 'Controlled Substances';
    } elseif (preg_match('/\b(phenobarbitone|haloperidol|chlorpromazine|metphen|pergalin|epibalin|pregabalin|gabix|pronerve|amitriptyline|mirtaz|zosert|deprex|aripitas|benzhexol|perkinil|epilim|neurotrol|baclofen)\b/', $n)) {
        $controlled = 'psychotropic';
        $rx = true;
        $category = 'Controlled Substances';
    } elseif (preg_match('/\b(amox|augmentin|clamoxin|acinet|ampiclox|fluclox|cefixime|cefpodoxime|cefuroxime|zinnat|azithro|agycin|zithro|cipro|levoflox|l-vixn|erythro|clarithro|metronid|septrin|co-trim|cosatrim|doxycycline|nitrofurantoin|fosfomax|secnidazole|tinisky|tagera|senidol|drox|actidrox|vedrox|rivaclox|rivamox|moxaclav|amoklavin|dabboral|unibrol|flamox|diracip|chloramphenicol|gentamycin|fusigen|grabacin|zupricin|entamaxin|evorox|diazole|combizole|azifine|her kit|vdm kit|dazel kit|atm tabs|atm syr)\b/', $n)) {
        $category = 'Antibiotics';
        $rx = true;
    } elseif (preg_match('/\b(lonart|fanlar|p-alaxin|hcqs|ivermectin|zentel|alben|albasol|nilworm|abz|vermox|natoa|fluconazole|fc-zole|ketoconazole|terbinafine|fungiter|griseofulvin|nystatin|acyclovir)\b/', $n)) {
        $category = 'Antibiotics';
        $rx = true;
    } elseif (preg_match('/\b(glucophage|glucomet|nogluc|diagluc|empiget|vildamet|dapefy|tilyptin|insulin)\b/', $n)) {
        $category = 'Antidiabetics';
        $rx = true;
    } elseif (preg_match('/\b(vasopril|enaril|methyldopa|atenol|cardinol|presartan|carditan|losartas|angizaar|amlozaar|ontel|vacutro|calcigard|nifelong|nefin|atorvastatin|atorid|furosemide|lasix|hctz|spironolactone|carvedilol|ascard|explat|varinil|nilol|sylate|hemsamic)\b/', $n)) {
        $category = 'Cardiovascular';
        $rx = true;
    } elseif (preg_match('/\b(ventolin|salbut|foralin|montana|montecor|monterllerg|montiget|l montus|molezt|ascoril|delased|flugone|dacof|tuspel|tuspress|kofed|upacof|trimex|tridex|trihistamine|tricohist|nasithiol|rhinathiol|mucosolvan|brox|brozelin|zefcolin|zedex|bro-zedex|solvin|cadistin|cadiphen|apdyl|apflu|bronkof|chestcof|coldcap|good morning|febrex|cofta|dr toux|glykof|htc syr|zecuf|bromosal|coscof|flemnil|hydrallin|respira|imacoff|surdex|isodex|ezycof|flucoldex|menthoking|ezythroat|strepsils|sinarest|karvol|fricks|momate|piriton|galcet|zyncet|zycet|zyrtec|triz|piricet|rinacet|cetrizine|levocetrizine|loratidine|erostin|desostar|tidilor|alatrol|alerid|atrizin|histy|atarax|dawa cpm|rhizin|steramine|ephedrine|bennetts|saline drops|coldflu|franol|p-solon|pdl|pdn|osolone|predsol|prednisolone|prednicure|kidpred|yescort|dexamethasone)\b/', $n)) {
        $category = 'Respiratory';
        if (preg_match('/\b(ventolin|foralin|mont|pred|dexamethasone|pdl|pdn|p-solon|osolone|yescort|momate|franol)\b/', $n)) {
            $rx = true;
        }
    } elseif (preg_match('/\b(omeprazole|ocid|esomac|esogalax|esose|protas|rabeflux|degastrol|aprazole|cemet|esofag|esclam|pylotrip|gaviscon|antacid|allucid|alugel|gastro gel|peptica|relcer|flatameal|nilacid|magnacid|ulgicid|viscid|catoxymag|sucrafil|sucra|eno|soda mint|neosanmag|buscopan|cyclopam|nosic|domperidone|motilium|emitino|promethazine|metcos|immodium|loperamide|diastop|ors|enterogemina|bioflor|dulcolax|glycerine|lactitoss|microenema|gripe water|bonnisan|neopeptine|activated charcoal|anusol|anustat|cital)\b/', $n)) {
        $category = 'Gastrointestinal';
        if (preg_match('/\b(omeprazole|ocid|esomac|esogalax|esose|protas|rabeflux|degastrol|aprazole|esofag|esclam|pylotrip|emitino|domperidone|motilium)\b/', $n)) {
            $rx = true;
        }
    } elseif (preg_match('/\b(paracetamol|panadol|curamol|cetamol|calpol|babymol|parol|cipladon|pharmadol|finmol|dawanol|totomol|ibuprofen|ibumex|ibugesic|ibucap|ibuflam|brustan|diclofenac|diclomol|cataflam|rufenac|vonac|dolor|melcam|muvera|etorix|piroxicum|indocid|ponstan|mefgal|zerodol|lobak|myospaz|betapyn|action|hedex|maramoja|apc|spedicum|subsyde|takol|zyrtal|rilif|zulu|lysodol|aclosara|doloact|flamchek|airtal|beecox|acp-sp|mecliz|contus|tamepyn|newcox|gacet|adol|deep heat|deep freez|volini|fastil|kaluma|mentho|salimia|axe liquid|colchicine)\b/', $n)) {
        $category = 'Analgesics & Antipyretics';
        if (preg_match('/\b(diclofenac inj|etorix|melcam|muvera|piroxicum|indocid|colchicine|newcox|beecox|subsyde)\b/', $n)) {
            $rx = true;
        }
    } elseif (preg_match('/\b(cream|oint|lotion|shampoo|soap|clob|betason|elycort|elyvate|leovate|cosvate|bulkot|mediven|xtraderm|funbact|dermazine|dermaclean|derma calm|demelan|acnesol|pernex|podosal|sertakind|terbibact|mycomin|quadrajel|norash|nadimix|pharmasal|calamine|candid|clotrine|c-zole|clozole|heel cream|zytee|dentogel|kly jelly|scabion|opele|touch and go|futsil|corn cap|futcare|dove|tetmosol|aqua soft|mosquito|drez|vagid|vagiduo|m\/w|mouth paint|sensodyne|dental floss|betadine|peardine|sonatec|fresha|posnide|galaxidine|remidin|bi-?spanol|g-florax|paraffin|ashton)\b/', $n)) {
        $category = 'Dermatology & Topicals';
    } elseif (preg_match('/\b(vitamin|multivitamin|astymin|astyfer|ranferon|byofer|femsmart|fedate|ifas|folic|pyrodoxine|zinc|zincat|dts-z|omega|seven seas|scotts|osteocare|pregnacare|wellkid|pediasure|purecal|flexcal|zedcal|neurocare|neuro-forte|neurorubine|neurosanbe|neurosafe|becoactin|cypro|appevite|nutrivita|protoken|sanbe|x-tone|hovite|pharmvit|ginsomin|evit|cartil|freeflex|bg glutamin|glucose pure|celabet|normen|jusdee|immune|haematinic)\b/', $n)) {
        $category = 'Vitamins & Supplements';
    } elseif (preg_match('/\b(bandage|gauze|cotton|syringe|needle|glove|mask|lancet|blade|spirit|peroxide|iodine|dettol|savlon|cetrimide|sanitizer|hypochlorite|elastoplast|primapore|zop|pop|cutgu|thermometer|bp machine|pregnancy test|hiv self|test strips|hot water|knee support|tongue|envelopes|water guard|aquatabs|caustic|bic lazer|kotex|always|confidence|softcare|sunny girl|wipes|kiss|trust|cdee|kamasutra|leo studded|fay sensitive)\b/', $n)) {
        $category = 'Medical Consumables';
    } elseif (preg_match('/\b(depo|postinor|ecee2|safe 72|emcon|femiplan|microgynon|yasmin|duphaston|primolut|steron|clomid|susten|cytotec|gynaecosid|bromocriptin|naygra|kamagra|evoke|mtm|tamiton|manix|levor|pregniloc|atropine|lignocaine|dextrose|ringer|normal saline|probeta|xbeta|xsone|ceprolen|dextracin|orbidex|patanol|occulast|otorex|refresh tears|relax lemon|hifaz|mgr-10|chlorpar)\b/', $n)) {
        $category = 'General & Specialty Pharmacy';
        if (preg_match('/\b(depo|duphaston|primolut|steron|clomid|susten|cytotec|bromocriptin|tamiton|atropine|lignocaine|naygra|kamagra|evoke|mtm)\b/', $n)) {
            $rx = true;
        }
    }

    return [
        'category'            => $category,
        'requires_rx'         => $rx,
        'controlled_schedule' => $controlled,
    ];
}

/** Generate a clean, deterministic, unique SKU for an imported medicine. */
function product_import_make_sku(string $name, string $size, array &$usedSkus): string
{
    $cleanName = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $name) ?? 'ITEM');
    $cleanSize = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $size) ?? '');
    $base = 'MED-' . substr($cleanName, 0, 8) . ($cleanSize !== '' ? '-' . substr($cleanSize, 0, 6) : '');
    $base = rtrim($base, '-');
    $sku = $base;
    $i = 2;
    while (isset($usedSkus[$sku])) {
        $sku = $base . '-' . $i;
        $i++;
    }
    $usedSkus[$sku] = true;
    return $sku;
}

/**
 * Parse raw CSV content (either QuickBooks POS Item Detail or myHealth Standard CSV).
 *
 * @return array{
 *   ok: bool,
 *   message: string,
 *   format: string,
 *   rows: array<int, array<string, mixed>>,
 *   warnings: array<int, string>,
 *   stats: array<string, mixed>
 * }
 */
function product_import_parse_csv(string $rawCsv): array
{
    // Strip UTF-8 BOM if present
    $rawCsv = preg_replace('/^\xEF\xBB\xBF/', '', $rawCsv) ?? $rawCsv;
    if (trim($rawCsv) === '') {
        return ['ok' => false, 'message' => 'The CSV input is empty.', 'format' => '', 'rows' => [], 'warnings' => [], 'stats' => []];
    }

    // Parse CSV lines safely via php://temp stream
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $rawCsv);
    rewind($fh);
    $allRows = [];
    while (($cols = fgetcsv($fh)) !== false) {
        $allRows[] = $cols;
    }
    fclose($fh);

    // Locate the header row (auto-detects QB POS or Standard myHealth CSV)
    $headerIdx = null;
    $format    = 'standard';
    $colMap    = [];

    foreach ($allRows as $idx => $cols) {
        $norm = [];
        foreach ($cols as $cIdx => $val) {
            $k = strtolower(trim((string) $val));
            if ($k !== '') {
                $norm[$k] = $cIdx;
            }
        }
        if (isset($norm['item name']) && (isset($norm['active price']) || isset($norm['on-hand qty']) || isset($norm['cost']))) {
            $headerIdx = $idx;
            $format    = 'quickbooks_pos';
            $colMap    = $norm;
            break;
        }
        if ((isset($norm['name']) || isset($norm['product_name']) || isset($norm['medicine']))
            && (isset($norm['selling_price']) || isset($norm['price']) || isset($norm['cost_price']) || isset($norm['cost']))) {
            $headerIdx = $idx;
            $format    = 'standard';
            $colMap    = $norm;
            break;
        }
    }

    if ($headerIdx === null) {
        return [
            'ok'       => false,
            'message'  => 'Could not recognize the CSV header row. Expected either myHealth columns (name, cost_price, selling_price, stock_quantity) or a QuickBooks POS Item Detail export (Item Name, Size, On-hand Qty, Cost, Active Price).',
            'format'   => '',
            'rows'     => [],
            'warnings' => [],
            'stats'    => [],
        ];
    }

    $rows     = [];
    $warnings = [];
    $usedSkus = [];
    $skipped  = 0;

    $get = static function (array $cols, array $map, array $keys, string $default = ''): string {
        foreach ($keys as $k) {
            if (isset($map[$k]) && array_key_exists($map[$k], $cols)) {
                return trim((string) $cols[$map[$k]]);
            }
        }
        return $default;
    };

    for ($i = $headerIdx + 1; $i < count($allRows); $i++) {
        $cols = $allRows[$i];
        $lineNo = $i + 1;

        if ($format === 'quickbooks_pos') {
            $rawName = $get($cols, $colMap, ['item name']);
            if ($rawName === '') {
                // Blank spacer or bottom summary/total row
                $skipped++;
                continue;
            }
            $dept      = $get($cols, $colMap, ['department']);
            $attr      = $get($cols, $colMap, ['attribute']);
            $rawSize   = $get($cols, $colMap, ['size']);
            $size      = product_import_clean_size($rawName, $rawSize);
            $qty       = max(0.0, round(product_import_num($get($cols, $colMap, ['on-hand qty', 'qty', 'quantity'])), 3));
            $cost      = max(0.0, round(product_import_num($get($cols, $colMap, ['cost'])), 2));
            $price     = max(0.0, round(product_import_num($get($cols, $colMap, ['active price', 'price'])), 2));

            $clin = product_import_infer_clinical($rawName, $size);
            $tax  = product_import_infer_taxonomy($rawName, $attr);

            // Use real department if it isn't QB's generic "System"
            $category = ($dept !== '' && strcasecmp($dept, 'System') !== 0) ? $dept : $tax['category'];
            $sku      = product_import_make_sku($rawName, $size, $usedSkus);

            $descParts = [];
            if ($attr !== '') $descParts[] = $attr;
            if ($rawSize !== '' && $rawSize !== $size) {
                $descParts[] = "Normalized from '$rawSize'";
            }

            $row = [
                'sku'                    => $sku,
                'name'                   => mb_substr($rawName, 0, 200),
                'strength'               => mb_substr($size, 0, 80),
                'generic_name'           => '',
                'dosage_form'            => $clin['dosage_form'],
                'route'                  => $clin['route'],
                'category'               => $category,
                'uom'                    => $clin['uom'],
                'cost_price'             => $cost,
                'selling_price'          => $price,
                'stock_quantity'         => $qty,
                'low_quantity_threshold' => $clin['uom'] === 'tablet' || $clin['uom'] === 'capsule' ? 20 : 5,
                'requires_rx'            => $tax['requires_rx'],
                'controlled_schedule'    => $tax['controlled_schedule'],
                'storage'                => 'room',
                'barcode'                => '',
                'description'            => implode(' · ', $descParts),
                '_line'                  => $lineNo,
                '_flags'                 => [],
            ];
        } else {
            $rawName = $get($cols, $colMap, ['name', 'product_name', 'medicine', 'item name']);
            if ($rawName === '') {
                $skipped++;
                continue;
            }
            $size   = product_import_clean_size($rawName, $get($cols, $colMap, ['strength', 'size']));
            $clin   = product_import_infer_clinical($rawName, $size);
            $tax    = product_import_infer_taxonomy($rawName, $get($cols, $colMap, ['description', 'generic_name']));
            $cost   = max(0.0, round(product_import_num($get($cols, $colMap, ['cost_price', 'cost'])), 2));
            $price  = max(0.0, round(product_import_num($get($cols, $colMap, ['selling_price', 'price', 'active price'])), 2));
            $qty    = max(0.0, round(product_import_num($get($cols, $colMap, ['stock_quantity', 'quantity', 'qty', 'on-hand qty'])), 3));
            $low    = max(0.0, round(product_import_num($get($cols, $colMap, ['low_quantity_threshold', 'reorder_level'], '5')), 3));

            $formIn  = strtolower($get($cols, $colMap, ['dosage_form', 'form']));
            $routeIn = strtolower($get($cols, $colMap, ['route']));
            $storIn  = strtolower($get($cols, $colMap, ['storage']));
            $ctrlIn  = strtolower($get($cols, $colMap, ['controlled_schedule', 'controlled']));
            $rxIn    = strtolower($get($cols, $colMap, ['requires_rx', 'rx']));
            $skuIn   = $get($cols, $colMap, ['sku', 'code']);

            $sku = $skuIn !== '' ? mb_substr($skuIn, 0, 80) : product_import_make_sku($rawName, $size, $usedSkus);
            $usedSkus[$sku] = true;

            $row = [
                'sku'                    => $sku,
                'name'                   => mb_substr($rawName, 0, 200),
                'strength'               => mb_substr($size, 0, 80),
                'generic_name'           => mb_substr($get($cols, $colMap, ['generic_name', 'generic']), 0, 200),
                'dosage_form'            => pharmacy_valid(DOSAGE_FORMS, $formIn) ?? $clin['dosage_form'],
                'route'                  => pharmacy_valid(ADMIN_ROUTES, $routeIn) ?? $clin['route'],
                'category'               => $get($cols, $colMap, ['category', 'department']) ?: $tax['category'],
                'uom'                    => strtolower($get($cols, $colMap, ['uom', 'unit'])) ?: $clin['uom'],
                'cost_price'             => $cost,
                'selling_price'          => $price,
                'stock_quantity'         => $qty,
                'low_quantity_threshold' => $low > 0 ? $low : 5,
                'requires_rx'            => $rxIn !== '' ? in_array($rxIn, ['1', 'true', 't', 'yes', 'y', 'rx'], true) : $tax['requires_rx'],
                'controlled_schedule'    => pharmacy_valid(CONTROLLED_SCHEDULES, $ctrlIn) ?? ($ctrlIn === '' ? $tax['controlled_schedule'] : ''),
                'storage'                => pharmacy_valid(STORAGE_CONDITIONS, $storIn) ?? 'room',
                'barcode'                => mb_substr($get($cols, $colMap, ['barcode', 'ean']), 0, 80),
                'description'            => $get($cols, $colMap, ['description', 'notes']),
                '_line'                  => $lineNo,
                '_flags'                 => [],
            ];
        }

        // Data-quality flags so pharmacy owners spot pricing mistakes immediately
        if ($row['selling_price'] <= 0) {
            $row['_flags'][] = 'zero_price';
            $warnings[] = "Line {$lineNo} ({$row['name']} {$row['strength']}): selling price is 0.00.";
        } elseif ($row['cost_price'] > $row['selling_price']) {
            $row['_flags'][] = 'negative_margin';
            $warnings[] = "Line {$lineNo} ({$row['name']} {$row['strength']}): cost ({$row['cost_price']}) exceeds selling price ({$row['selling_price']}).";
        } elseif ($row['cost_price'] <= 0 && $row['stock_quantity'] > 0) {
            $row['_flags'][] = 'zero_cost';
            $warnings[] = "Line {$lineNo} ({$row['name']} {$row['strength']}): on-hand stock ({$row['stock_quantity']}) has 0.00 cost price.";
        }

        $rows[] = $row;
    }

    if (!$rows) {
        return ['ok' => false, 'message' => 'No product rows were found beneath the header.', 'format' => $format, 'rows' => [], 'warnings' => [], 'stats' => []];
    }

    $inStock      = 0;
    $zeroStock    = 0;
    $totalUnits   = 0.0;
    $totalCostVal = 0.0;
    $totalRetVal  = 0.0;
    $rxCount      = 0;
    $ctrlCount    = 0;
    $categories   = [];

    foreach ($rows as $r) {
        if ($r['stock_quantity'] > 0) $inStock++;
        else $zeroStock++;
        $totalUnits   += $r['stock_quantity'];
        $totalCostVal += $r['stock_quantity'] * $r['cost_price'];
        $totalRetVal  += $r['stock_quantity'] * $r['selling_price'];
        if ($r['requires_rx']) $rxCount++;
        if ($r['controlled_schedule'] !== '') $ctrlCount++;
        $categories[$r['category']] = ($categories[$r['category']] ?? 0) + 1;
    }
    arsort($categories);

    return [
        'ok'       => true,
        'message'  => sprintf('Parsed %d items (%s format).', count($rows), $format === 'quickbooks_pos' ? 'QuickBooks POS Item Detail' : 'myHealth Standard CSV'),
        'format'   => $format,
        'rows'     => $rows,
        'warnings' => $warnings,
        'stats'    => [
            'total_items'    => count($rows),
            'in_stock'       => $inStock,
            'zero_stock'     => $zeroStock,
            'total_units'    => round($totalUnits, 2),
            'value_at_cost'  => round($totalCostVal, 2),
            'value_at_price' => round($totalRetVal, 2),
            'rx_count'       => $rxCount,
            'ctrl_count'     => $ctrlCount,
            'skipped_rows'   => $skipped,
            'categories'     => $categories,
        ],
    ];
}

/**
 * Commit parsed rows into `products` (and opening `product_batches`) inside one transaction.
 *
 * Options:
 *   - duplicate_mode: 'update_keep_stock' | 'update_all' | 'skip'
 *   - create_batches: bool (creates OPENING-YYYYMMDD batch for items with qty > 0)
 *   - skip_zero_qty:  bool (skip rows with 0 on-hand qty)
 *   - batch_label:    string (default 'OPENING-' . date('Ymd'))
 *
 * @return array{ok: bool, message: string, inserted: int, updated: int, skipped: int, batches: int}
 */
function product_import_commit(array $rows, array $options = []): array
{
    $dupMode       = (string) ($options['duplicate_mode'] ?? 'update_keep_stock');
    $createBatches = !array_key_exists('create_batches', $options) || !empty($options['create_batches']);
    $skipZeroQty   = !empty($options['skip_zero_qty']);
    $batchLabel    = preg_replace('/[^A-Za-z0-9._-]/', '-', trim((string) ($options['batch_label'] ?? ('OPENING-' . date('Ymd'))))) ?: ('OPENING-' . date('Ymd'));
    $uid           = current_user()['id'] ?? null;

    if (!in_array($dupMode, ['update_keep_stock', 'update_all', 'skip'], true)) {
        $dupMode = 'update_keep_stock';
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        // Preload categories map (lowercase name -> category_id)
        $catMap = [];
        foreach (db_all('SELECT category_id, name FROM categories') as $c) {
            $catMap[strtolower(trim((string) $c['name']))] = (int) $c['category_id'];
        }

        // Preload UoM map (lowercase name/abbreviation -> uom_id)
        $uomMap = [];
        foreach (db_all('SELECT uom_id, name, abbreviation FROM units_of_measurement') as $u) {
            $uomMap[strtolower(trim((string) $u['name']))] = (int) $u['uom_id'];
            $uomMap[strtolower(trim((string) $u['abbreviation']))] = (int) $u['uom_id'];
        }
        $defaultUomId = $uomMap['piece'] ?? $uomMap['pc'] ?? (int) (array_values($uomMap)[0] ?? 0) ?: null;

        // Preload existing products by SKU and by lowercase (name|strength)
        $bySku  = [];
        $byPair = [];
        foreach (db_all('SELECT product_id, sku, name, strength, stock_quantity FROM products') as $p) {
            if (!empty($p['sku'])) {
                $bySku[strtoupper((string) $p['sku'])] = $p;
            }
            $pairKey = strtolower(trim((string) $p['name'])) . '|' . strtolower(trim((string) ($p['strength'] ?? '')));
            $byPair[$pairKey] = $p;
        }

        $ensureCategory = static function (string $catName) use (&$catMap): ?int {
            $clean = trim($catName);
            if ($clean === '') return null;
            $key = strtolower($clean);
            if (isset($catMap[$key])) return $catMap[$key];
            $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $clean) ?? 'cat', '-'));
            if ($slug === '') $slug = 'cat-' . substr(md5($clean), 0, 6);
            $id = (int) db_value(
                "INSERT INTO categories (name, slug, description, sort_order)
                 VALUES (:n, :s, :d, 120)
                 ON CONFLICT (slug) DO UPDATE SET name = EXCLUDED.name
                 RETURNING category_id",
                [':n' => mb_substr($clean, 0, 120), ':s' => $slug, ':d' => 'Imported pharmacy category']
            );
            $catMap[$key] = $id;
            return $id;
        };

        $hasBatches = table_exists('product_batches');
        $hasTypes   = column_exists('products', 'product_type');

        $inserted = 0;
        $updated  = 0;
        $skipped  = 0;
        $batches  = 0;

        foreach ($rows as $r) {
            $qty = max(0.0, round((float) ($r['stock_quantity'] ?? 0), 3));
            if ($skipZeroQty && $qty <= 0) {
                $skipped++;
                continue;
            }

            $sku      = trim((string) ($r['sku'] ?? ''));
            $name     = trim((string) ($r['name'] ?? ''));
            $strength = trim((string) ($r['strength'] ?? ''));
            if ($name === '') {
                $skipped++;
                continue;
            }

            $catId  = $ensureCategory((string) ($r['category'] ?? ''));
            $uomKey = strtolower(trim((string) ($r['uom'] ?? 'piece')));
            $uomId  = $uomMap[$uomKey] ?? $defaultUomId;

            $form    = pharmacy_valid(DOSAGE_FORMS, $r['dosage_form'] ?? null);
            $route   = pharmacy_valid(ADMIN_ROUTES, $r['route'] ?? null);
            $storage = pharmacy_valid(STORAGE_CONDITIONS, $r['storage'] ?? null) ?? 'room';
            $sched   = pharmacy_valid(CONTROLLED_SCHEDULES, $r['controlled_schedule'] ?? null);
            $rx      = !empty($r['requires_rx']) || $sched !== null;
            $cost    = max(0.0, round((float) ($r['cost_price'] ?? 0), 2));
            $sell    = max(0.0, round((float) ($r['selling_price'] ?? 0), 2));
            $low     = max(0.0, round((float) ($r['low_quantity_threshold'] ?? 5), 3));
            $barcode = trim((string) ($r['barcode'] ?? '')) ?: null;
            $generic = trim((string) ($r['generic_name'] ?? '')) ?: null;
            $desc    = trim((string) ($r['description'] ?? '')) ?: null;

            $pairKey  = strtolower($name) . '|' . strtolower($strength);
            $existing = ($sku !== '' && isset($bySku[strtoupper($sku)]))
                ? $bySku[strtoupper($sku)]
                : ($byPair[$pairKey] ?? null);

            if ($existing) {
                if ($dupMode === 'skip') {
                    $skipped++;
                    continue;
                }
                $pid = (int) $existing['product_id'];
                if ($dupMode === 'update_all') {
                    db_run(
                        "UPDATE products
                            SET cost_price = :cost, selling_price = :sell,
                                stock_quantity = :qty, low_quantity_threshold = :low,
                                category_id = COALESCE(:cat, category_id),
                                uom_id = COALESCE(:uom, uom_id),
                                generic_name = COALESCE(:gen, generic_name),
                                strength = COALESCE(:str, strength),
                                dosage_form = COALESCE(:form, dosage_form),
                                route = COALESCE(:route, route),
                                storage = :stor,
                                requires_rx = :rx,
                                controlled_schedule = COALESCE(:sched, controlled_schedule),
                                description = COALESCE(:desc, description),
                                updated_by = :u, updated_at = NOW()
                          WHERE product_id = :id",
                        [
                            ':cost' => $cost, ':sell' => $sell, ':qty' => $qty, ':low' => $low,
                            ':cat' => $catId, ':uom' => $uomId, ':gen' => $generic,
                            ':str' => $strength ?: null, ':form' => $form, ':route' => $route,
                            ':stor' => $storage, ':rx' => $rx ? 't' : 'f', ':sched' => $sched,
                            ':desc' => $desc, ':u' => $uid, ':id' => $pid,
                        ]
                    );
                    if ($createBatches && $hasBatches && $qty > 0) {
                        $hasBatch = (int) db_value('SELECT COUNT(*) FROM product_batches WHERE product_id = :p AND batch_number = :b', [':p' => $pid, ':b' => $batchLabel]);
                        if ($hasBatch === 0) {
                            db_run(
                                "INSERT INTO product_batches (product_id, batch_number, quantity_received, quantity_remaining, unit_cost, received_by)
                                 VALUES (:p, :b, :q, :q2, :c, :u)",
                                [':p' => $pid, ':b' => $batchLabel, ':q' => $qty, ':q2' => $qty, ':c' => $cost, ':u' => $uid]
                            );
                            $batches++;
                        }
                    }
                } else {
                    db_run(
                        "UPDATE products
                            SET cost_price = :cost, selling_price = :sell,
                                category_id = COALESCE(:cat, category_id),
                                uom_id = COALESCE(:uom, uom_id),
                                generic_name = COALESCE(:gen, generic_name),
                                strength = COALESCE(:str, strength),
                                dosage_form = COALESCE(:form, dosage_form),
                                route = COALESCE(:route, route),
                                storage = :stor,
                                requires_rx = :rx,
                                controlled_schedule = COALESCE(:sched, controlled_schedule),
                                description = COALESCE(:desc, description),
                                updated_by = :u, updated_at = NOW()
                          WHERE product_id = :id",
                        [
                            ':cost' => $cost, ':sell' => $sell,
                            ':cat' => $catId, ':uom' => $uomId, ':gen' => $generic,
                            ':str' => $strength ?: null, ':form' => $form, ':route' => $route,
                            ':stor' => $storage, ':rx' => $rx ? 't' : 'f', ':sched' => $sched,
                            ':desc' => $desc, ':u' => $uid, ':id' => $pid,
                        ]
                    );
                }
                $updated++;
                continue;
            }

            // Insert new medicine
            $typeCol = $hasTypes ? 'product_type, ' : '';
            $typeVal = $hasTypes ? "'goods', " : '';

            $pid = (int) db_value(
                "INSERT INTO products
                    (name, sku, barcode, cost_price, selling_price,
                     stock_quantity, low_quantity_threshold, {$typeCol}is_active,
                     generic_name, strength, dosage_form, route, storage,
                     controlled_schedule, requires_rx, category_id, uom_id,
                     description, created_by)
                 VALUES
                    (:name, :sku, :bar, :cost, :sell,
                     :qty, :low, {$typeVal}TRUE,
                     :gen, :str, :form, :route, :stor,
                     :sched, :rx, :cat, :uom,
                     :desc, :u)
                 RETURNING product_id",
                [
                    ':name'  => mb_substr($name, 0, 200),
                    ':sku'   => $sku ?: null,
                    ':bar'   => $barcode,
                    ':cost'  => $cost,
                    ':sell'  => $sell,
                    ':qty'   => $qty,
                    ':low'   => $low,
                    ':gen'   => $generic,
                    ':str'   => $strength ?: null,
                    ':form'  => $form,
                    ':route' => $route,
                    ':stor'  => $storage,
                    ':sched' => $sched,
                    ':rx'    => $rx ? 't' : 'f',
                    ':cat'   => $catId,
                    ':uom'   => $uomId,
                    ':desc'  => $desc,
                    ':u'     => $uid,
                ]
            );

            $byPair[$pairKey] = ['product_id' => $pid, 'sku' => $sku, 'name' => $name, 'strength' => $strength];
            if ($sku !== '') {
                $bySku[strtoupper($sku)] = $byPair[$pairKey];
            }

            // Create opening batch matching stock_quantity so batch_drift() stays 0 and FEFO works immediately
            if ($createBatches && $hasBatches && $qty > 0) {
                db_run(
                    "INSERT INTO product_batches (product_id, batch_number, quantity_received, quantity_remaining, unit_cost, received_by)
                     VALUES (:p, :b, :q, :q2, :c, :u)",
                    [':p' => $pid, ':b' => $batchLabel, ':q' => $qty, ':q2' => $qty, ':c' => $cost, ':u' => $uid]
                );
                $batches++;
            }

            $inserted++;
        }

        $pdo->commit();

        if (function_exists('cache_flush')) {
            cache_flush();
        }
        if (function_exists('audit_log')) {
            audit_log('products.bulk_import', 'products', null, [
                'inserted' => $inserted,
                'updated'  => $updated,
                'skipped'  => $skipped,
                'batches'  => $batches,
            ]);
        }

        return [
            'ok'       => true,
            'message'  => sprintf(
                'Import complete: %d added, %d updated, %d skipped, %d opening stock batch%s created.',
                $inserted, $updated, $skipped, $batches, $batches === 1 ? '' : 'es'
            ),
            'inserted' => $inserted,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'batches'  => $batches,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[PRODUCT_IMPORT] commit failed: ' . $e->getMessage());
        return [
            'ok'       => false,
            'message'  => (defined('APP_DEBUG') && APP_DEBUG)
                ? 'Import failed and was rolled back: ' . $e->getMessage()
                : 'Import failed and was rolled back. Please check your CSV values and try again.',
            'inserted' => 0,
            'updated'  => 0,
            'skipped'  => 0,
            'batches'  => 0,
        ];
    }
}
