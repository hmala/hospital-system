<?php

namespace App\Services\Statistics;

use App\Models\Emergency;
use Carbon\Carbon;

class MinistryEmergencyFormService
{
    public const AGE_BRACKETS = [
        'lt_1' => ['label' => 'اقل من سنة', 'min' => 0, 'max' => 0],
        '1_4' => ['label' => '4-1', 'min' => 1, 'max' => 4],
        '5_9' => ['label' => '9-5', 'min' => 5, 'max' => 9],
        '10_14' => ['label' => '14-10', 'min' => 10, 'max' => 14],
        '15_19' => ['label' => '19-15', 'min' => 15, 'max' => 19],
        '20_44' => ['label' => '44-20', 'min' => 20, 'max' => 44],
        '45_59' => ['label' => '59-45', 'min' => 45, 'max' => 59],
        '60_64' => ['label' => '64-60', 'min' => 60, 'max' => 64],
        '65_plus' => ['label' => '65 فاكثر', 'min' => 65, 'max' => 999],
    ];

    public const ARABIC_MONTHS = [
        1 => 'كانون الثاني',
        2 => 'شباط',
        3 => 'آذار',
        4 => 'نيسان',
        5 => 'أيار',
        6 => 'حزيران',
        7 => 'تموز',
        8 => 'آب',
        9 => 'أيلول',
        10 => 'تشرين الأول',
        11 => 'تشرين الثاني',
        12 => 'كانون الأول',
    ];

    public function buildReport(int $year, ?int $month = null): array
    {
        $from = $month
            ? Carbon::create($year, $month, 1)->startOfMonth()
            : Carbon::create($year, 1, 1)->startOfYear();

        $to = $month
            ? Carbon::create($year, $month, 1)->endOfMonth()
            : Carbon::create($year, 12, 31)->endOfYear();

        $emergencies = Emergency::query()
            ->with([
                'patient.user:id,name,date_of_birth,gender',
                'emergencyPatient:id,name,date_of_birth,gender',
            ])
            ->where('status', '!=', 'cancelled')
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString())
            ->orderBy('created_at')
            ->get();

        $diseaseRows = $this->initDiseaseRows();
        $deathRows = $this->initDeathRows();

        $coverIndicators = [
            'total_visits' => $this->emptyBracketMatrix(),
            'in_table' => $this->emptyBracketMatrix(),
            'police_cases' => $this->emptyBracketMatrix(),
            'minor_surgeries' => $this->emptyBracketMatrix(),
            'deaths' => $this->emptyBracketMatrix(),
        ];

        $unclassifiedCount = 0;
        $unknownDemographicsCount = 0;

        foreach ($emergencies as $emergency) {
            [$ageYears, $genderKey] = $this->resolveDemographics($emergency);
            if ($ageYears === null) {
                $unknownDemographicsCount++;
                // الافتراضي لفئة 20-44 عند غياب تاريخ الميلاد لضمان شمولية المراجعة
                $bracketKey = '20_44';
            } else {
                $bracketKey = $this->resolveAgeBracket($ageYears);
            }

            $coverIndicators['total_visits'][$bracketKey][$genderKey]++;

            if (! empty(trim((string) $emergency->medico_legal_notes))) {
                $coverIndicators['police_cases'][$bracketKey][$genderKey]++;
            }

            $icd = strtoupper(trim((string) $emergency->icd10_code));
            if ($icd === '') {
                $unclassifiedCount++;
            } else {
                $matchedRowNumber = $this->matchDiseaseRow($icd);
                if ($matchedRowNumber !== null && isset($diseaseRows[$matchedRowNumber])) {
                    $diseaseRows[$matchedRowNumber]['counts'][$bracketKey][$genderKey]++;
                    $coverIndicators['in_table'][$bracketKey][$genderKey]++;
                } else {
                    $unclassifiedCount++;
                }
            }

            if ($emergency->discharge_type === 'deceased') {
                $coverIndicators['deaths'][$bracketKey][$genderKey]++;
                if ($icd !== '') {
                    $deathRowNumber = $this->matchDeathRow($icd);
                    if ($deathRowNumber !== null && isset($deathRows[$deathRowNumber])) {
                        $deathRows[$deathRowNumber]['counts'][$bracketKey][$genderKey]++;
                    }
                }
            }
        }

        $hospitalName = app(StatisticsContextService::class)->getHospitalInfo()['name_ar'] ?? 'مستشفى الكفاءات الأهلي';

        return [
            'year' => $year,
            'month' => $month,
            'month_name' => $month ? (self::ARABIC_MONTHS[$month] ?? (string) $month) : 'كافة الأشهر (سنوي)',
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'directorate' => 'دائرة صحة ذي قار',
            'hospital_name' => $hospitalName,
            'total_records' => $emergencies->count(),
            'unclassified_count' => $unclassifiedCount,
            'unknown_demographics_count' => $unknownDemographicsCount,
            'cover_indicators' => $coverIndicators,
            'disease_rows' => $diseaseRows,
            'death_rows' => $deathRows,
        ];
    }

    public function resolveDemographics(Emergency $emergency): array
    {
        $dob = $emergency->patient?->user?->date_of_birth
            ?? $emergency->patient?->date_of_birth
            ?? $emergency->emergencyPatient?->date_of_birth;

        $ageYears = null;
        if ($dob) {
            try {
                $refDate = $emergency->created_at ? Carbon::parse($emergency->created_at) : now();
                $ageYears = (int) Carbon::parse($dob)->diffInYears($refDate);
            } catch (\Throwable) {
                $ageYears = null;
            }
        }

        $rawGender = strtolower(trim((string) (
            $emergency->patient?->gender
            ?? $emergency->patient?->user?->gender
            ?? $emergency->emergencyPatient?->gender
            ?? 'male'
        )));

        $genderKey = in_array($rawGender, ['female', 'f', 'أنثى', 'انثى'], true) ? 'female' : 'male';

        return [$ageYears, $genderKey];
    }

    public function resolveAgeBracket(int $ageYears): string
    {
        if ($ageYears < 1) {
            return 'lt_1';
        }
        foreach (self::AGE_BRACKETS as $key => $range) {
            if ($ageYears >= $range['min'] && $ageYears <= $range['max']) {
                return $key;
            }
        }

        return '65_plus';
    }

    public function matchDiseaseRow(string $icd): ?int
    {
        $code = strtoupper(trim($icd));
        if ($code === '') {
            return null;
        }

        // مطابقة الرموز الدقيقة أولاً لمنع التداخل مع الفئات العامة
        if ($this->codeStartsWith($code, 'U07.1')) {
            return 33;
        }
        if ($this->codeStartsWith($code, 'U07.2')) {
            return 34;
        }
        if ($this->codeStartsWith($code, 'S02.2')) {
            return 41;
        }
        if ($this->codeStartsWith($code, 'K92.0')) {
            return 22;
        }
        if ($this->codeStartsWith($code, 'K92')) {
            return 23;
        }
        if ($this->codeStartsWith($code, 'R04')) {
            return 18;
        }
        if ($this->codeStartsWith($code, 'R10')) {
            return 25;
        }
        if ($this->codeStartsWith($code, 'R50')) {
            return 57;
        }

        // خريطة الـ 77 صفاً في جدول الطوارئ (مع تجنب تكرار السبق)
        $rules = [
            1 => ['E10-E14'],
            2 => ['D55'],
            3 => ['F30', 'F44'],
            4 => ['F10'],
            5 => ['X60-X84'],
            6 => ['G40-G41'],
            7 => ['G43'],
            8 => ['I10'],
            9 => ['I95'],
            10 => ['I50'],
            11 => ['I49'],
            12 => ['I21-I22'],
            13 => ['I64'],
            14 => ['I20'],
            15 => ['J20', 'J40-J42'],
            16 => ['J12-J18'],
            17 => ['J45-J46'],
            19 => ['K25-K27'],
            20 => ['K50-K52'],
            21 => ['K35-K38'],
            24 => ['K81-K82'],
            26 => ['N23'],
            27 => ['N17-N19'],
            28 => ['N13'],
            29 => ['N39'],
            30 => ['O20', 'O22', 'O72'],
            31 => ['O02-O08'],
            32 => ['N92', 'N94'],
            35 => ['S02'],
            36 => ['S22'],
            37 => ['T10', 'S12', 'S53', 'S62'],
            38 => ['S42', 'S82', 'S92', 'S32', 'T12'],
            39 => ['T02'],
            40 => ['T08'],
            42 => ['T20'],
            43 => ['T21'],
            44 => ['T22'],
            45 => ['T24-T25'],
            46 => ['T29-T32'],
            47 => ['S01-S11'],
            48 => ['S21', 'S31'],
            49 => ['S41', 'S51', 'S61'],
            50 => ['S71', 'S81', 'S91'],
            51 => ['T01'],
            52 => ['A05', 'T62'],
            53 => ['T52'],
            54 => ['T60'],
            55 => ['T36-T50'],
            56 => ['T65'],
            58 => ['W44'],
            59 => ['M54'],
            61 => ['V40-V89'],
            62 => ['V30-V39'],
            63 => ['V10-V29'],
            64 => ['V01-V09'],
            65 => ['W00-W19'],
            66 => ['X93-X95'],
            67 => ['X99'],
            68 => ['Y05'],
            69 => ['V90-V99'],
            70 => ['W20-W49'],
            71 => ['Y35-Y36', 'W36'],
            72 => ['W85-W87'],
            73 => ['W53-W59'],
            74 => ['X20-X29'],
            75 => ['X30-X39'],
            76 => ['W65-W74'],
            77 => ['Y20', 'X91'],
            60 => ['R00-R99'], // الفئة العامة للأعراض والعلامات أخيراً
        ];

        foreach ($rules as $rowNum => $patterns) {
            if ($this->matchesAnyPattern($code, $patterns)) {
                return $rowNum;
            }
        }

        return null;
    }

    public function matchDeathRow(string $icd): ?int
    {
        $code = strtoupper(trim($icd));
        if ($code === '') {
            return null;
        }

        if ($this->codeStartsWith($code, 'U07.1')) {
            return 24;
        }
        if ($this->codeStartsWith($code, 'U07.2')) {
            return 25;
        }

        $rules = [
            1 => ['A00-B99'],
            2 => ['C00-D48'],
            3 => ['E00-E92'],
            4 => ['D50-D89'],
            5 => ['F00-F99'],
            6 => ['G00-G99'],
            7 => ['I00-I99'],
            8 => ['J00-J99'],
            9 => ['K00-K92'],
            10 => ['N00-N98'],
            11 => ['O00-O99'],
            12 => ['L00-L98'],
            13 => ['M00-M99'],
            14 => ['Q00-Q99'],
            15 => ['P00-P26'],
            16 => ['R00-R99'],
            17 => ['V01-V99'],
            18 => ['W00-W19'],
            19 => ['X93-X95'],
            20 => ['X85', 'Y09'],
            21 => ['Y36'],
            22 => ['X00-X90'],
            23 => ['T36-T65', 'X40-X49'],
        ];

        foreach ($rules as $rowNum => $patterns) {
            if ($this->matchesAnyPattern($code, $patterns)) {
                return $rowNum;
            }
        }

        return null;
    }

    private function matchesAnyPattern(string $code, array $patterns): bool
    {
        $prefix3 = substr($code, 0, 3);
        foreach ($patterns as $pattern) {
            if (str_contains($pattern, '-')) {
                [$start, $end] = explode('-', $pattern, 2);
                if (strlen($prefix3) === 3 && $prefix3 >= $start && $prefix3 <= $end) {
                    return true;
                }
            } elseif ($this->codeStartsWith($code, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function codeStartsWith(string $code, string $prefix): bool
    {
        return str_starts_with($code, strtoupper($prefix));
    }

    private function emptyBracketMatrix(): array
    {
        $matrix = [];
        foreach (array_keys(self::AGE_BRACKETS) as $key) {
            $matrix[$key] = ['male' => 0, 'female' => 0];
        }

        return $matrix;
    }

    private function initDiseaseRows(): array
    {
        $definitions = [
            1 => ['أمراض الغدد الصماء', 'داء السكــــر', 'E14-E10'],
            2 => ['أمـراض الــدم', 'التسمم بالفول (البقول)', 'A05+T62'],
            3 => ['الاضطرابات العقلية', 'هستـــريــا', 'F30'],
            4 => ['الاضطرابات العقلية', 'تعاطي الكحــول', 'F10'],
            5 => ['الاضطرابات العقلية', 'محاولة انتحار', 'X84-X60'],
            6 => ['أمراض الجهاز العصبي', 'الصــــــرع', 'G41-G40'],
            7 => ['أمراض الجهاز العصبي', 'الشقيقــــــة', 'G43'],
            8 => ['أمراض جهاز الدورة الدموية', 'ارتفاع ضغط الـدم', 'I10'],
            9 => ['أمراض جهاز الدورة الدموية', 'انخفاض ضغط الـدم', 'I95'],
            10 => ['أمراض جهاز الدورة الدموية', 'عجــز القــلب', 'I50'],
            11 => ['أمراض جهاز الدورة الدموية', 'اضطرابات ضربات القلب', 'I49'],
            12 => ['أمراض جهاز الدورة الدموية', 'احتشاء العضلة القلبية', 'I22-I21'],
            13 => ['أمراض جهاز الدورة الدموية', 'جلطــة دماغيـة', 'I64'],
            14 => ['أمراض جهاز الدورة الدموية', 'ذبحــة صدريــة', 'I20'],
            15 => ['أمراض الجهاز التنفسي', 'التهـاب القصبـات', 'J42-J40+J20'],
            16 => ['أمراض الجهاز التنفسي', 'ذات الرئــــة', 'J18-J12'],
            17 => ['أمراض الجهاز التنفسي', 'ربو قصــــبي', 'J46-J45'],
            18 => ['أمراض الجهاز التنفسي', 'نزف من المسالك التنفسية (رعاف/ نفث دموي)', 'R04'],
            19 => ['أمراض الجهاز الهضمي', 'قرحة المعدة أو الاثني عشر', 'K27-K25'],
            20 => ['أمراض الجهاز الهضمي', 'التهاب الأمعاء الحــاد', 'K52-K50'],
            21 => ['أمراض الجهاز الهضمي', 'التهاب الزائدة الدودية الحاد', 'K38-K35'],
            22 => ['أمراض الجهاز الهضمي', 'التقــيء الدمــوي', 'K92'],
            23 => ['أمراض الجهاز الهضمي', 'التغــوط الدمــوي', 'K92'],
            24 => ['أمراض الجهاز الهضمي', 'مغــص الـــمرارة', 'K82-K81'],
            25 => ['أمراض الجهاز الهضمي', 'مغص معـوي أو دمـوي', 'R10'],
            26 => ['أمراض الجهاز البولي', 'مغــص كلـــوي', 'N23'],
            27 => ['أمراض الجهاز البولي', 'عجز كلــوي', 'N19-N17'],
            28 => ['أمراض الجهاز البولي', 'احتبـــاس البــول', 'N13'],
            29 => ['أمراض الجهاز البولي', 'البــــول الدمـوي', 'N39'],
            30 => ['الأمـراض النسائية', 'نزف أثناء الحمل والولادة', 'O20+O22,O72'],
            31 => ['الأمـراض النسائية', 'إسقـــــــاط', 'O02-O08'],
            32 => ['الأمـراض النسائية', 'عســر الطمــث', 'N92+N94'],
            33 => ['فايروس كورونا المستجد', 'فايروس كورونا (حالة مؤكدة)', 'U07.1'],
            34 => ['فايروس كورونا المستجد', 'فايروس كورونا (حالة مشتبهة أو محتملة)', 'U07.2'],
            35 => ['الكســور', 'عظــام الـجمجمة', 'S02'],
            36 => ['الكســور', 'عظــام الصـــدر', 'S22'],
            37 => ['الكســور', 'عظام الطرف العلــوي', 'T10+S12+S42+S53+S62'],
            38 => ['الكســور', 'عظام الطرف السفــلي', 'S42+S82+S92+S32+T12'],
            39 => ['الكســور', 'العظام متعددة في الجسـم', 'T02'],
            40 => ['الكســور', 'عظام العمود الفقري والحوض', 'T08'],
            41 => ['الكســور', 'عظـــم الآنــــف', 'S02'],
            42 => ['الحــروق', 'الـرأس أو الــرقبة', 'T20'],
            43 => ['الحــروق', 'الجذع (الصدر والظهر والبطن)', 'T21'],
            44 => ['الحــروق', 'الطرف العـلــوي', 'T22'],
            45 => ['الحــروق', 'الطرف السفلـــي', 'T25-T24'],
            46 => ['الحــروق', 'بمناطق متعددة في الجسم', 'T32-T29'],
            47 => ['الجــروح', 'الـرأس أو الـرقبـة', 'S11-S01'],
            48 => ['الجــروح', 'الجذع (الصدر والظهر والبطن والحوض)', 'S31+S21'],
            49 => ['الجــروح', 'الطرف العـــلوي', 'S61+S51+S41'],
            50 => ['الجــروح', 'الـطرف السفلــي', 'S91+S81+S71'],
            51 => ['الجــروح', 'بمناطق متعددة في الجسم', 'T01'],
            52 => ['التســمم', 'الغـذائـــــي', 'A05+T62'],
            53 => ['التســمم', 'بالكيروسين (النفط)', 'T52'],
            54 => ['التســمم', 'بمبيدات الحشرات', 'T60'],
            55 => ['التســمم', 'بالعقـاقـير الطبية', 'T50-T36'],
            56 => ['التســمم', 'بمــواد أخـرى', 'T65'],
            57 => ['أمراض وحالات أخرى', 'اختــلاج حـراري', 'R50'],
            58 => ['أمراض وحالات أخرى', 'دخول أجسام غريبة في الفتحات الطبيعية', 'W44'],
            59 => ['أمراض وحالات أخرى', 'عــرق النسـا', 'M54'],
            60 => ['أمراض وحالات أخرى', 'حالات أخرى', 'R00-R99'],
            61 => ['حوادث المرور', 'أربع عجلات', 'V01-V89'],
            62 => ['حوادث المرور', 'ثلاث عجلات', 'V30-V39'],
            63 => ['حوادث المرور', 'عجلتين', 'V10-V29'],
            64 => ['حوادث المرور', 'راجل (دهس)', 'V01-V09'],
            65 => ['حوادث أخرى', 'إصابات السقوط من مكان عالي', 'W19-W00'],
            66 => ['حوادث أخرى', 'طــلق نـــاري', 'X95-X93'],
            67 => ['حوادث أخرى', 'الاعتداء بآلة حـادة', 'X99'],
            68 => ['حوادث أخرى', 'الاعتداء الجنســي', 'Y05'],
            69 => ['حوادث أخرى', 'إصابات النقل المائي وغير المائي', 'V99-V90'],
            70 => ['حوادث أخرى', 'إصابات آلات العمل', 'W49-W20'],
            71 => ['حوادث أخرى', 'العمليات الحربية والتمرد المدني', 'Y35-Y36+W36'],
            72 => ['حوادث أخرى', 'التعرض للكهرباء أو الإشعاع', 'W87-W85'],
            73 => ['حوادث أخرى', 'عضة حيوان', 'W59-W53'],
            74 => ['حوادث أخرى', 'لدغة سامة', 'X29-X20'],
            75 => ['حوادث أخرى', 'إصابات الكوارث الطبيعية', 'X39-X30'],
            76 => ['حوادث أخرى', 'غرق', 'W74-W65'],
            77 => ['حوادث أخرى', 'الاختناق', 'Y20+X91'],
        ];

        $rows = [];
        foreach ($definitions as $num => [$cat, $name, $icdLabel]) {
            $rows[$num] = [
                'number' => $num,
                'category' => $cat,
                'name' => $name,
                'icd_label' => $icdLabel,
                'counts' => $this->emptyBracketMatrix(),
            ];
        }

        return $rows;
    }

    private function initDeathRows(): array
    {
        $definitions = [
            1 => ['الأمراض المعدية والطفيلية', 'B99-A00'],
            2 => ['الأورام', 'D48-C00'],
            3 => ['أمراض الغدد الصماء والتغذية والتمثيل الغذائي', 'E92-E00'],
            4 => ['أمراض الدم وأعضاء تكوين الدم', 'D89-D50'],
            5 => ['الاضطرابات العقلية', 'F99-F00'],
            6 => ['أمراض الجهاز العصبي وأعضاء الحس', 'G99-G00'],
            7 => ['أمراض جهاز الدوران', 'I99-I00'],
            8 => ['أمراض الجهاز التنفسي', 'J99-J00'],
            9 => ['أمراض الجهاز الهضمي', 'K92-K00'],
            10 => ['أمراض الجهاز البولي التناسلي', 'N98-N00'],
            11 => ['أمراض (اختلاطات الحمل والولادة)', 'O99-O00'],
            12 => ['أمراض الجلد والنسيج تحت الجلد', 'L98-L00'],
            13 => ['أمراض الهيكل العضلي والنسيج الضام', 'M99-M00'],
            14 => ['العيوب (التشوهات الخلقية)', 'Q99-Q00'],
            15 => ['حالات معينة تنشأ في فترة حوالي الولادة', 'P26-P00'],
            16 => ['أعراض وعلامات مرضية والحالات غير المحددة', 'R99-R00'],
            17 => ['حوادث المرور', 'V99-V01'],
            18 => ['سقوط من مكان عالي', 'W19-W00'],
            19 => ['طلق ناري', 'X95-X93'],
            20 => ['اعتداء بآلة حادة', 'X85+Y09'],
            21 => ['أعمال حربية', 'Y36'],
            22 => ['الحروق', 'X90-X00'],
            23 => ['تسمم', 'T36-T65, X49-X40'],
            24 => ['فايروس كورونا (حالة مؤكدة)', 'U07.1'],
            25 => ['فايروس كورونا (حالة مشتبهة أو محتملة)', 'U07.2'],
        ];

        $rows = [];
        foreach ($definitions as $num => [$name, $icdLabel]) {
            $rows[$num] = [
                'number' => $num,
                'name' => $name,
                'icd_label' => $icdLabel,
                'counts' => $this->emptyBracketMatrix(),
            ];
        }

        return $rows;
    }
}
