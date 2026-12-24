<?php

namespace App\Support;

use App\Models\Panel;
use App\Models\Test;
use App\Models\TestField;

/**
 * The tests a new organisation can pick from: names, codes, tubes, units and the fields of the result.
 * There are no reference ranges, critical limits or instructions with a medical number here. The laboratory sets those from its own kits,
 * and a qualified person approves them. Minutes are a start for the promised time and are changed in the settings.
 */
final class Catalogue
{
    public const DEPTS = ['hematology' => 'হেমাটোলজি', 'biochemistry' => 'বায়োকেমিস্ট্রি', 'immunology' => 'ইমিউনোলজি', 'serology' => 'সেরোলজি', 'clinical' => 'ক্লিনিক্যাল প্যাথলজি', 'microbiology' => 'মাইক্রোবায়োলজি', 'histology' => 'হিস্টো ও সাইটো',
        'usg' => 'আল্ট্রাসনোগ্রাম', 'xray' => 'এক্স-রে', 'ecg' => 'ইসিজি', 'echo' => 'ইকো', 'ct' => 'সিটি স্ক্যান', 'mri' => 'এমআরআই', 'endoscopy' => 'এন্ডোস্কোপি', 'pft' => 'ফুসফুসের পরীক্ষা'];

    public const TUBES = ['lavender' => ['EDTA', '#7B4FA3'], 'red' => ['Plain', '#B3261E'], 'yellow' => ['Gel / SST', '#D9A400'], 'blue' => ['Citrate', '#3B7DB8'], 'grey' => ['Fluoride', '#7C8086'], 'green' => ['Heparin', '#3E8A4B']];

    public const SPECIMENS = ['blood' => 'রক্ত', 'urine' => 'প্রস্রাব', 'stool' => 'মল', 'sputum' => 'কফ', 'swab' => 'সোয়াব', 'tissue' => 'টিস্যু', 'fluid' => 'তরল', 'semen' => 'বীর্য'];

    private const GRADES = ['Nil', 'Trace', '+', '++', '+++', '++++'];

    private const PN = ['Negative', 'Positive'];

    private const RN = ['Non-reactive', 'Reactive'];

    /** code => [name, dept, specimen, tube, minutes, fields, more]. A field: code => [name, unit, kind, decimals or choices, formula, heading] */
    public static function tests(): array
    {
        return self::built() + self::added();
    }

    /** Tests an administrator of the product added to the list for everybody. @return array<string, array<int, mixed>> */
    private static function added(): array
    {
        return collect(Platform::get('library')['tests'] ?? [])->mapWithKeys(fn ($t) => [$t['code'] => [$t['name'], $t['dept'], $t['specimen'] ?? null, $t['tube'] ?? null, (int) $t['minutes'],
            collect($t['fields'])->mapWithKeys(fn ($f) => [$f['code'] => [$f['name'], $f['unit'] ?? null, $f['kind'], $f['kind'] === 'number' ? (int) ($f['decimals'] ?? 0) : ($f['choices'] ?? null), null, null]])->all()]])->all();
    }

    /** @return array<string, array<int, mixed>> */
    public static function built(): array
    {
        $n = fn (string $name, ?string $unit, ?int $dec = null, ?string $formula = null, ?string $heading = null) => [$name, $unit, 'number', $dec, $formula, $heading];
        $c = fn (string $name, array $choices, ?string $heading = null) => [$name, null, 'choice', $choices, null, $heading];
        $t = fn (string $name, ?string $unit = null, ?string $heading = null) => [$name, $unit, 'text', null, null, $heading];
        $fast = ['prep' => 'খালি পেটে নমুনা দিতে হবে। শেষ খাওয়ার সময় কাউন্টারে বলুন।'];
        $lab = [
            'cbc' => ['Complete Blood Count', 'hematology', 'blood', 'lavender', 180, [
                'HGB' => $n('Haemoglobin', 'g/dL', 1), 'WBC' => $n('Total WBC Count', '×10³/µL', 2), 'RBC' => $n('RBC Count', 'million/µL', 2), 'HCT' => $n('HCT / PCV', '%', 1), 'MCV' => $n('MCV', 'fL', 1, 'fn:mcv', 'Red cell indices'), 'MCH' => $n('MCH', 'pg', 1, 'fn:mch', 'Red cell indices'),
                'MCHC' => $n('MCHC', 'g/dL', 1, 'fn:mchc', 'Red cell indices'), 'RDW' => $n('RDW-CV', '%', 1, null, 'Red cell indices'), 'PLT' => $n('Platelet Count', '×10³/µL', 0), 'NEU' => $n('Neutrophils', '%', 0, null, 'Differential count'), 'LYM' => $n('Lymphocytes', '%', 0, null, 'Differential count'),
                'MON' => $n('Monocytes', '%', 0, null, 'Differential count'), 'EOS' => $n('Eosinophils', '%', 0, null, 'Differential count'), 'BAS' => $n('Basophils', '%', 0, null, 'Differential count')]],
            'hb' => ['Haemoglobin', 'hematology', 'blood', 'lavender', 120, ['HGB' => $n('Haemoglobin', 'g/dL', 1)]],
            'esr' => ['ESR (Westergren)', 'hematology', 'blood', 'lavender', 180, ['ESR' => $n('ESR', 'mm/1st hr', 0)], ['method' => 'Westergren']],
            'plt' => ['Platelet Count', 'hematology', 'blood', 'lavender', 120, ['PLT' => $n('Platelet Count', '×10³/µL', 0)]],
            'pbf' => ['Peripheral Blood Film', 'hematology', 'blood', 'lavender', 480, ['RBCM' => $t('RBC'), 'WBCM' => $t('WBC'), 'PLTM' => $t('Platelets'), 'OPN' => $t('Comment')]],
            'btct' => ['Bleeding & Clotting Time', 'hematology', 'blood', 'red', 90, ['BT' => $t('Bleeding Time', 'min:sec'), 'CT' => $t('Clotting Time', 'min:sec')]],
            'pt' => ['Prothrombin Time with INR', 'hematology', 'blood', 'blue', 240, ['PTP' => $n('PT, patient', 'sec', 1), 'PTC' => $n('PT, control', 'sec', 1), 'INR' => $n('INR', null, 2)]],
            'aptt' => ['APTT', 'hematology', 'blood', 'blue', 240, ['APTT' => $n('APTT, patient', 'sec', 1), 'APTTC' => $n('APTT, control', 'sec', 1)]],
            'bg' => ['Blood Group & Rh Factor', 'hematology', 'blood', 'lavender', 60, ['ABO' => $c('ABO Group', ['A', 'B', 'AB', 'O']), 'RH' => $c('Rh (D) Factor', ['Positive', 'Negative'])], ['double_entry' => true]],
            'mp' => ['Malaria Parasite (ICT)', 'hematology', 'blood', 'lavender', 120, ['MPF' => $c('P. falciparum', self::PN), 'MPV' => $c('P. vivax', self::PN)]],
            'fbs' => ['Glucose, Fasting', 'biochemistry', 'blood', 'grey', 150, ['FBS' => $n('Glucose, Fasting', 'mmol/L', 1)], $fast],
            '2hpp' => ['Glucose, 2 hours after breakfast', 'biochemistry', 'blood', 'grey', 150, ['PPBS' => $n('Glucose, 2 hrs ABF', 'mmol/L', 1)]],
            'rbs' => ['Glucose, Random', 'biochemistry', 'blood', 'grey', 120, ['RBS' => $n('Glucose, Random', 'mmol/L', 1)]],
            'a1c' => ['HbA1c', 'biochemistry', 'blood', 'lavender', 240, ['A1C' => $n('HbA1c', '%', 1)]],
            'cre' => ['Creatinine', 'biochemistry', 'blood', 'yellow', 180, ['CREA' => $n('Creatinine', 'mg/dL', 2), 'EGFR' => $n('eGFR', 'mL/min/1.73m²', 0, 'fn:egfr')]],
            'urea' => ['Blood Urea', 'biochemistry', 'blood', 'yellow', 180, ['UREA' => $n('Urea', 'mg/dL', 0)]],
            'ua' => ['Uric Acid', 'biochemistry', 'blood', 'yellow', 180, ['UA' => $n('Uric Acid', 'mg/dL', 1)]],
            'elec' => ['Electrolytes', 'biochemistry', 'blood', 'yellow', 180, ['NA' => $n('Sodium', 'mmol/L', 0), 'K' => $n('Potassium', 'mmol/L', 1), 'CL' => $n('Chloride', 'mmol/L', 0), 'HCO3' => $n('Bicarbonate', 'mmol/L', 0)]],
            'chol' => ['Total Cholesterol', 'biochemistry', 'blood', 'yellow', 180, ['CHOL' => $n('Total Cholesterol', 'mg/dL', 0)]],
            'lip' => ['Lipid Profile', 'biochemistry', 'blood', 'yellow', 240, ['CHOL' => $n('Total Cholesterol', 'mg/dL', 0), 'HDL' => $n('HDL Cholesterol', 'mg/dL', 0), 'TG' => $n('Triglycerides', 'mg/dL', 0), 'LDL' => $n('LDL Cholesterol', 'mg/dL', 0, 'fn:ldl')], $fast],
            'bil' => ['Bilirubin, Total', 'biochemistry', 'blood', 'yellow', 180, ['BILT' => $n('Bilirubin, Total', 'mg/dL', 1)]],
            'alt' => ['ALT (SGPT)', 'biochemistry', 'blood', 'yellow', 180, ['ALT' => $n('ALT (SGPT)', 'U/L', 0)]],
            'ast' => ['AST (SGOT)', 'biochemistry', 'blood', 'yellow', 180, ['AST' => $n('AST (SGOT)', 'U/L', 0)]],
            'alp' => ['Alkaline Phosphatase', 'biochemistry', 'blood', 'yellow', 180, ['ALP' => $n('Alkaline Phosphatase', 'U/L', 0)]],
            'tp' => ['Protein, Albumin & A/G', 'biochemistry', 'blood', 'yellow', 180, ['TP' => $n('Total Protein', 'g/dL', 1), 'ALB' => $n('Albumin', 'g/dL', 1), 'AG' => $n('A/G Ratio', null, 1, 'fn:ag')]],
            'alb' => ['Albumin', 'biochemistry', 'blood', 'yellow', 180, ['ALB' => $n('Albumin', 'g/dL', 1)]],
            'ca' => ['Calcium', 'biochemistry', 'blood', 'yellow', 180, ['CA' => $n('Calcium', 'mg/dL', 1), 'CCA' => $n('Corrected Calcium', 'mg/dL', 1, 'fn:ca')]],
            'crp' => ['CRP', 'serology', 'blood', 'yellow', 180, ['CRP' => $n('CRP', 'mg/L', 1)]],
            'aso' => ['ASO Titre', 'serology', 'blood', 'yellow', 180, ['ASO' => $n('ASO', 'IU/mL', 0)]],
            'ra' => ['RA Test', 'serology', 'blood', 'yellow', 180, ['RA' => $n('RA Factor', 'IU/mL', 0)]],
            'ns1' => ['Dengue NS1 Antigen', 'serology', 'blood', 'yellow', 90, ['NS1' => $c('Dengue NS1 Antigen', self::PN)]],
            'dig' => ['Dengue IgG & IgM', 'serology', 'blood', 'yellow', 90, ['DIGG' => $c('Dengue IgG', self::PN), 'DIGM' => $c('Dengue IgM', self::PN)]],
            'widal' => ['Widal Test', 'serology', 'blood', 'yellow', 180, ['TO' => $t('S. typhi O'), 'TH' => $t('S. typhi H'), 'AH' => $t('S. paratyphi AH'), 'BH' => $t('S. paratyphi BH')]],
            'hbs' => ['HBsAg (ICT)', 'serology', 'blood', 'yellow', 90, ['HBS' => $c('HBsAg', self::PN)], ['secret' => true]],
            'hcv' => ['Anti-HCV (ICT)', 'serology', 'blood', 'yellow', 90, ['HCV' => $c('Anti-HCV', self::PN)], ['secret' => true]],
            'hiv' => ['HIV 1 & 2 (Screening)', 'serology', 'blood', 'yellow', 120, ['HIV' => $c('HIV 1 & 2', self::RN)], ['secret' => true]],
            'vdrl' => ['VDRL', 'serology', 'blood', 'yellow', 180, ['VDRL' => $c('VDRL', self::RN)], ['secret' => true]],
            'pregt' => ['Pregnancy Test', 'clinical', 'urine', null, 45, ['PREG' => $c('Pregnancy Test', self::PN)], ['secret' => true]],
            'tsh' => ['TSH', 'immunology', 'blood', 'yellow', 360, ['TSH' => $n('TSH', 'µIU/mL', 2)]],
            'ft4' => ['Free T4', 'immunology', 'blood', 'yellow', 360, ['FT4' => $n('Free T4', 'ng/dL', 2)]],
            'ft3' => ['Free T3', 'immunology', 'blood', 'yellow', 360, ['FT3' => $n('Free T3', 'pg/mL', 2)]],
            'vitd' => ['Vitamin D, 25-OH', 'immunology', 'blood', 'yellow', 1440, ['VITD' => $n('25-OH Vitamin D', 'ng/mL', 1)]],
            'psa' => ['PSA, Total', 'immunology', 'blood', 'yellow', 360, ['PSA' => $n('PSA, Total', 'ng/mL', 2)]],
            'trop' => ['Troponin I', 'immunology', 'blood', 'yellow', 60, ['TROP' => $n('Troponin I', 'ng/mL', 3)]],
            'urine' => ['Urine R/M/E', 'clinical', 'urine', null, 120, ['UCOL' => $t('Colour', null, 'Physical'), 'UAPP' => $t('Appearance', null, 'Physical'), 'UPH' => $n('pH', null, 1, null, 'Chemical'), 'UALB' => $c('Albumin', self::GRADES, 'Chemical'), 'USUG' => $c('Sugar', self::GRADES, 'Chemical'),
                'UPUS' => $t('Pus Cells', '/HPF', 'Microscopic'), 'UEPI' => $t('Epithelial Cells', '/HPF', 'Microscopic'), 'URBC' => $t('RBC', '/HPF', 'Microscopic'), 'UCAST' => $t('Casts', null, 'Microscopic'), 'UCRY' => $t('Crystals', null, 'Microscopic')]],
            'stool' => ['Stool R/M/E', 'clinical', 'stool', null, 120, ['SCOL' => $t('Colour', null, 'Physical'), 'SCON' => $t('Consistency', null, 'Physical'), 'SOCC' => $c('Occult Blood', self::PN, 'Chemical'), 'SOVA' => $t('Ova', null, 'Microscopic'), 'SCYST' => $t('Cysts', null, 'Microscopic'), 'SPUS' => $t('Pus Cells', '/HPF', 'Microscopic')]],
            'ucs' => ['Urine Culture & Sensitivity', 'microbiology', 'urine', null, 4320, ['GROWTH' => $t('Growth')], ['kind_of' => 'culture']],
            'bcs' => ['Blood Culture & Sensitivity', 'microbiology', 'blood', null, 7200, ['GROWTH' => $t('Growth')], ['kind_of' => 'culture']],
            'afb' => ['Sputum for AFB', 'microbiology', 'sputum', null, 1440, ['AFB' => $t('AFB')]],
            'histo' => ['Histopathology', 'histology', 'tissue', null, 7200, ['GROSS' => $t('Gross'), 'MICRO' => $t('Microscopy'), 'DIAG' => $t('Opinion')]],
            'fnac' => ['FNAC', 'histology', 'tissue', null, 2880, ['MICRO' => $t('Microscopy'), 'DIAG' => $t('Opinion')]],
        ];
        $image = [
            'usg-wa' => ['USG of Whole Abdomen', 'usg', 45], 'usg-la' => ['USG of Lower Abdomen', 'usg', 45], 'usg-preg' => ['USG of Pregnancy Profile', 'usg', 45], 'usg-kub' => ['USG of KUB', 'usg', 45], 'xr-chest' => ['X-ray Chest P/A View', 'xray', 60], 'xr-kub' => ['X-ray KUB', 'xray', 60],
            'xr-ls' => ['X-ray L/S Spine B/V', 'xray', 60], 'ecg' => ['ECG', 'ecg', 30], 'echo' => ['Echocardiogram 2D', 'echo', 90], 'ct-brain' => ['CT Scan of Brain', 'ct', 240], 'mri-brain' => ['MRI of Brain', 'mri', 1440], 'endo' => ['Endoscopy of Upper GIT', 'endoscopy', 120], 'pft' => ['Spirometry (PFT)', 'pft', 90],
        ];
        foreach ($image as $code => [$name, $dept, $minutes]) {
            $lab[$code] = [$name, $dept, null, null, $minutes, [], ['kind' => 'imaging']];
        }

        return $lab;
    }

    public static function panels(): array
    {
        return ['lft' => ['Liver Function Test', ['bil', 'alt', 'ast', 'alp', 'tp']], 'rft' => ['Renal Function Test', ['cre', 'urea', 'elec']], 'thy' => ['Thyroid Profile', ['tsh', 'ft4', 'ft3']], 'denp' => ['Dengue Profile', ['cbc', 'ns1', 'dig']], 'checkup' => ['Health Check-up, Basic', ['cbc', 'fbs', 'lip', 'cre', 'alt', 'urine', 'ecg']]];
    }

    /** Copies the chosen tests into the organisation. What is there already stays as it is. @param list<string>|null $codes null for all */
    public static function install(?array $codes = null): void
    {
        $sort = 0;
        foreach (self::tests() as $code => $row) {
            $sort++;
            if ($codes !== null && ! in_array($code, $codes, true)) {
                continue;
            }
            [$name, $dept, $specimen, $tube, $minutes, $fields] = $row;
            $more = $row[6] ?? [];
            $test = Test::firstOrCreate(['code' => $code], ['name' => $name, 'dept' => $dept, 'specimen' => $specimen, 'tube' => $tube, 'minutes' => $minutes, 'sort' => $sort, 'kind' => $more['kind'] ?? 'lab', 'prep' => $more['prep'] ?? null, 'secret' => $more['secret'] ?? false,
                'double_entry' => $more['double_entry'] ?? false, 'method' => $more['method'] ?? null, 'licence_category' => ($more['kind'] ?? 'lab') === 'lab' ? 'pathology' : $dept]);
            if (! $test->wasRecentlyCreated) {
                continue;
            }
            $i = 0;
            foreach ($fields as $field => [$label, $unit, $kind, $extra, $formula, $heading]) {
                TestField::create(['test_id' => $test->id, 'code' => $field, 'name' => $label, 'unit' => $unit, 'kind' => $kind, 'decimals' => $kind === 'number' ? $extra : null, 'choices' => $kind === 'choice' ? $extra : null, 'formula' => $formula, 'heading' => $heading, 'sort' => $i++]);
            }
        }
        $ids = Test::pluck('id', 'code');
        foreach (self::panels() as $code => [$name, $tests]) {
            if (count(array_intersect($tests, $ids->keys()->all())) === count($tests)) {
                Panel::firstOrCreate(['code' => $code], ['name' => $name, 'test_ids' => array_map(fn ($t) => $ids[$t], $tests)]);
            }
        }
    }
}
