<?php

namespace App\Services\Accounting;

use App\Models\Accounting\RevenueMapping;
use App\Models\CcuService;
use App\Models\ConsultationRevenue;
use App\Models\Department;
use App\Models\DoctorDue;
use App\Models\EmergencyService;
use App\Models\HospitalExtraService;
use App\Models\LabTest;
use App\Models\NicuService;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PharmacyService;
use App\Models\RadiologyType;
use App\Models\Request as MedicalRequest;
use App\Models\SurgeryExtraService;
use App\Models\SurgeryLabTest;
use App\Models\SurgeryRadiologyTest;
use App\Models\VisitExtraService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HospitalRevenueCatalogService
{
    public const MODULES = [
        'lab' => [
            'label' => 'المختبر والتحاليل',
            'icon' => 'fa-vial',
            'color' => 'purple',
            'description' => 'ربط فئات التحاليل (871+ تحليل) أو أي تحليل مفرد بحسابات إيرادات المختبر.',
        ],
        'radiology' => [
            'label' => 'الأشعة والسونار والإيكو',
            'icon' => 'fa-x-ray',
            'color' => 'info',
            'description' => 'ربط أنواع التصوير (أشعة، سونار، رنين، مفراس، إيكو) أو خدمة مفردة مثل تخطيط القلب.',
        ],
        'extra_service' => [
            'label' => 'المتفرقات والخدمات الإدارية',
            'icon' => 'fa-receipt',
            'color' => 'warning',
            'description' => 'ربط خدمات المتفرقات (فتح طبلة، دخول/خروج، تقارير، بيان ولادة، علاج طبيعي...).',
        ],
        'department' => [
            'label' => 'العيادات الاستشارية',
            'icon' => 'fa-stethoscope',
            'color' => 'primary',
            'description' => 'ربط إيراد المستشفى من الكشفيات حسب كل عيادة/قسم أو افتراضي عام للاستشارية.',
        ],
        'emergency' => [
            'label' => 'الطوارئ والإسعاف',
            'icon' => 'fa-ambulance',
            'color' => 'danger',
            'description' => 'ربط خدمات الطوارئ والإسعاف ورسوم المتابعة بالحسابات المعتمدة.',
        ],
        'ccu' => [
            'label' => 'العناية المركزة (ICU / CCU)',
            'icon' => 'fa-heartbeat',
            'color' => 'dark',
            'description' => 'ربط خدمات وباقات العناية المركزة بالشجرة المحاسبية.',
        ],
        'nicu' => [
            'label' => 'الخدج وحاضنات الأطفال (NICU)',
            'icon' => 'fa-baby',
            'color' => 'success',
            'description' => 'ربط خدمات الحاضنات والتنفس الاصطناعي بالشجرة المحاسبية.',
        ],
        'pharmacy' => [
            'label' => 'الصيدلية والمستلزمات',
            'icon' => 'fa-pills',
            'color' => 'secondary',
            'description' => 'ربط مبيعات الصيدلية والخدمات الصيدلانية بحساب الإيراد المخصص.',
        ],
    ];

    public function getModulesMeta(): array
    {
        return self::MODULES;
    }

    public static function effectiveLabCategory(?string $mainCategory, ?string $subcategory): string
    {
        $sub = trim((string) $subcategory);
        if ($sub !== '' && mb_strtolower($sub) !== '(manual)') {
            return $sub;
        }

        $main = trim((string) $mainCategory);

        return $main !== '' ? $main : 'تحاليل عامة';
    }

    /**
     * جلب بيانات التبويب المحدد (الافتراضي + التصنيفات + الخدمات المفردة مع حالة التوريث)
     */
    public function getModuleCatalogData(string $module, int $companyId = 1): array
    {
        if (! array_key_exists($module, self::MODULES)) {
            $module = 'lab';
        }

        $mappings = RevenueMapping::with(['account', 'costCenter'])
            ->where('company_id', $companyId)
            ->where('module', $module)
            ->get();

        $defaultMapping = $mappings->first(fn ($m) => $m->scope_type === RevenueMapping::SCOPE_MODULE_DEFAULT && $m->scope_key === 'default');
        $categoryMappings = $mappings->where('scope_type', RevenueMapping::SCOPE_CATEGORY)->keyBy('scope_key');
        $itemMappings = $mappings->where('scope_type', RevenueMapping::SCOPE_SERVICE_ITEM)->keyBy('scope_key');

        $categories = collect();
        $items = collect();

        switch ($module) {
            case 'lab':
                $tests = LabTest::orderBy('main_category')->orderBy('subcategory')->orderBy('name')->get();
                $catGroups = $tests->groupBy(fn ($t) => self::effectiveLabCategory($t->main_category, $t->subcategory));
                $categories = $catGroups->map(function ($group, $catKey) use ($categoryMappings, $defaultMapping) {
                    $own = $categoryMappings->get($catKey);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'key' => $catKey,
                        'label' => $catKey,
                        'count' => $group->count(),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص مباشر للفئة' : ($defaultMapping ? 'افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->sortBy('label')->values();

                $items = $tests->map(function ($t) use ($itemMappings, $categoryMappings, $defaultMapping) {
                    $catKey = self::effectiveLabCategory($t->main_category, $t->subcategory);
                    $own = $itemMappings->get((string) $t->id);
                    $catMap = $categoryMappings->get($catKey);
                    $eff = $own ?: ($catMap ?: $defaultMapping);

                    return [
                        'id' => (string) $t->id,
                        'code' => $t->code,
                        'name' => $t->name,
                        'category_key' => $catKey,
                        'category_label' => $catKey,
                        'price' => (float) $t->price,
                        'hi_price' => (float) ($t->hi_price ?? 0),
                        'moi_price' => (float) ($t->moi_price ?? 0),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص للخدمة' : ($catMap ? "موروث من فئة ({$catKey})" : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)')),
                    ];
                })->values();
                break;

            case 'radiology':
                $rads = RadiologyType::orderBy('main_category')->orderBy('name')->get();
                $catGroups = $rads->groupBy(fn ($r) => trim((string) ($r->main_category ?: 'أشعة وتصوير عام')));
                $categories = $catGroups->map(function ($group, $catKey) use ($categoryMappings, $defaultMapping) {
                    $own = $categoryMappings->get($catKey);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'key' => $catKey,
                        'label' => $catKey,
                        'count' => $group->count(),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص مباشر للفئة' : ($defaultMapping ? 'افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->sortBy('label')->values();

                $items = $rads->map(function ($r) use ($itemMappings, $categoryMappings, $defaultMapping) {
                    $catKey = trim((string) ($r->main_category ?: 'أشعة وتصوير عام'));
                    $own = $itemMappings->get((string) $r->id);
                    $catMap = $categoryMappings->get($catKey);
                    $eff = $own ?: ($catMap ?: $defaultMapping);

                    return [
                        'id' => (string) $r->id,
                        'code' => $r->code,
                        'name' => $r->name,
                        'category_key' => $catKey,
                        'category_label' => $catKey.($r->subcategory && $r->subcategory !== $r->main_category ? ' / '.$r->subcategory : ''),
                        'price' => (float) $r->base_price,
                        'hi_price' => (float) ($r->hi_price ?? 0),
                        'moi_price' => (float) ($r->moi_price ?? 0),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص للخدمة' : ($catMap ? "موروث من فئة ({$catKey})" : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)')),
                    ];
                })->values();
                break;

            case 'extra_service':
                $extras = HospitalExtraService::orderBy('category')->orderBy('name')->get();
                $catGroups = $extras->groupBy(fn ($e) => trim((string) ($e->category ?: 'general')));
                $catLabels = [
                    'medical' => 'خدمات طبية',
                    'accommodation' => 'إقامة وفندقة',
                    'administrative' => 'خدمات إدارية (طبلة / دخول / تقارير / بيان ولادة)',
                    'decorating' => 'تزيين غرف',
                    'fine' => 'غرامات وتعويضات',
                    'clinical' => 'خدمات سريرية',
                    'care' => 'رعاية وعناية',
                    'general' => 'خدمات عامة',
                ];
                $categories = $catGroups->map(function ($group, $catKey) use ($categoryMappings, $defaultMapping, $catLabels) {
                    $own = $categoryMappings->get($catKey);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'key' => $catKey,
                        'label' => $catLabels[$catKey] ?? $catKey,
                        'count' => $group->count(),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص مباشر للفئة' : ($defaultMapping ? 'افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->values();

                $items = $extras->map(function ($e) use ($itemMappings, $categoryMappings, $defaultMapping, $catLabels) {
                    $catKey = trim((string) ($e->category ?: 'general'));
                    $own = $itemMappings->get((string) $e->id);
                    $catMap = $categoryMappings->get($catKey);
                    $eff = $own ?: ($catMap ?: $defaultMapping);

                    return [
                        'id' => (string) $e->id,
                        'code' => $e->code,
                        'name' => $e->name,
                        'category_key' => $catKey,
                        'category_label' => ($catLabels[$catKey] ?? $catKey).' ('.$e->department.')'.($e->requires_settlement_split ? ' — [شيت تقسيم مستقل]' : ''),
                        'price' => (float) $e->default_price,
                        'hi_price' => 0.0,
                        'moi_price' => 0.0,
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص للخدمة' : ($catMap ? "موروث من فئة ({$catKey})" : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)')),
                    ];
                })->values();
                break;

            case 'department':
                $depts = Department::with(['revenueAccount', 'costCenter'])->orderBy('name')->get();
                $items = $depts->map(function ($d) use ($itemMappings, $defaultMapping) {
                    $own = $itemMappings->get((string) $d->id);
                    $deptLinked = (! $own && $d->revenueAccount && $d->revenueAccount->canReceiveEntries())
                        ? (object) ['account' => $d->revenueAccount, 'costCenter' => $d->costCenter, 'account_id' => $d->revenue_account_id, 'cost_center_id' => $d->cost_center_id]
                        : null;
                    $eff = $own ?: ($deptLinked ?: $defaultMapping);

                    return [
                        'id' => (string) $d->id,
                        'code' => $d->room_number ?: 'DEPT-'.$d->id,
                        'name' => $d->name,
                        'category_key' => $d->type,
                        'category_label' => $d->getTypeText(),
                        'price' => (float) $d->consultation_fee,
                        'hi_price' => (float) ($d->hi_price ?? 0),
                        'moi_price' => (float) ($d->moi_price ?? 0),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص للعيادة' : ($deptLinked ? 'مربوط من إعدادات القسم' : ($defaultMapping ? 'موروث من افتراضي الاستشارية' : 'غير مربوط (وسيط 2326111)')),
                    ];
                })->values();
                break;

            case 'emergency':
                $emServices = EmergencyService::orderBy('category')->orderBy('name')->get();
                $catGroups = $emServices->groupBy(fn ($s) => trim((string) ($s->category ?: 'طوارئ عامة')));
                $categories = $catGroups->map(function ($group, $catKey) use ($categoryMappings, $defaultMapping) {
                    $own = $categoryMappings->get($catKey);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'key' => $catKey,
                        'label' => $catKey,
                        'count' => $group->count(),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص مباشر للفئة' : ($defaultMapping ? 'افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->values();

                $items = $emServices->map(function ($s) use ($itemMappings, $categoryMappings, $defaultMapping) {
                    $catKey = trim((string) ($s->category ?: 'طوارئ عامة'));
                    $own = $itemMappings->get((string) $s->id);
                    $catMap = $categoryMappings->get($catKey);
                    $eff = $own ?: ($catMap ?: $defaultMapping);

                    return [
                        'id' => (string) $s->id,
                        'code' => 'EMG-'.$s->id,
                        'name' => $s->name,
                        'category_key' => $catKey,
                        'category_label' => $catKey,
                        'price' => (float) $s->price,
                        'hi_price' => (float) ($s->hi_price ?? 0),
                        'moi_price' => (float) ($s->moi_price ?? 0),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص للخدمة' : ($catMap ? "موروث من فئة ({$catKey})" : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)')),
                    ];
                });

                $followUpOwn = $itemMappings->get('doctor_follow_up');
                $items->prepend([
                    'id' => 'doctor_follow_up',
                    'code' => 'EMG-FOLLOWUP',
                    'name' => 'رسوم متابعة طبيب الطوارئ',
                    'category_key' => 'طوارئ عامة',
                    'category_label' => 'بند متابعة خاص',
                    'price' => 0.0,
                    'hi_price' => 0.0,
                    'moi_price' => 0.0,
                    'own_mapping' => $followUpOwn,
                    'effective_mapping' => $followUpOwn ?: $defaultMapping,
                    'inherited_from' => $followUpOwn ? 'تخصيص خاص' : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                ]);
                $items = $items->values();
                break;

            case 'ccu':
                $ccus = CcuService::orderBy('name')->get();
                $items = $ccus->map(function ($c) use ($itemMappings, $defaultMapping) {
                    $own = $itemMappings->get((string) $c->id);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'id' => (string) $c->id,
                        'code' => $c->code ?: 'CCU-'.$c->id,
                        'name' => $c->name,
                        'category_key' => $c->service_type ?: 'عناية مركزة',
                        'category_label' => $c->service_type ?: 'عناية مركزة',
                        'price' => (float) $c->daily_fee,
                        'hi_price' => (float) ($c->hi_price ?? 0),
                        'moi_price' => 0.0,
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص' : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->values();
                break;

            case 'nicu':
                $nicus = NicuService::orderBy('name')->get();
                $items = $nicus->map(function ($n) use ($itemMappings, $defaultMapping) {
                    $own = $itemMappings->get((string) $n->id);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'id' => (string) $n->id,
                        'code' => $n->code ?: 'NICU-'.$n->id,
                        'name' => $n->name,
                        'category_key' => 'حاضنات الخدج',
                        'category_label' => 'حاضنات الخدج',
                        'price' => (float) $n->daily_fee,
                        'hi_price' => (float) ($n->hi_price ?? 0),
                        'moi_price' => (float) ($n->moi_price ?? 0),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص' : ($defaultMapping ? 'موروث من افتراضي القسم' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->values();
                break;

            case 'pharmacy':
                $pharms = Schema::hasTable('pharmacy_services') ? PharmacyService::orderBy('name')->get() : collect();
                $items = $pharms->map(function ($p) use ($itemMappings, $defaultMapping) {
                    $own = $itemMappings->get((string) $p->id);
                    $eff = $own ?: $defaultMapping;

                    return [
                        'id' => (string) $p->id,
                        'code' => 'PHARM-'.$p->id,
                        'name' => $p->name,
                        'category_key' => 'صيدلية',
                        'category_label' => 'خدمات الصيدلية',
                        'price' => (float) $p->price,
                        'hi_price' => (float) ($p->hi_price ?? 0),
                        'moi_price' => (float) ($p->moi_price ?? 0),
                        'own_mapping' => $own,
                        'effective_mapping' => $eff,
                        'inherited_from' => $own ? 'تخصيص خاص' : ($defaultMapping ? 'موروث من افتراضي الصيدلية' : 'غير مربوط (وسيط 2326111)'),
                    ];
                })->values();
                break;
        }

        return [
            'default_mapping' => $defaultMapping,
            'categories' => $categories,
            'items' => $items,
            'mapped_items_count' => $items->filter(fn ($i) => ! empty($i['effective_mapping']))->count(),
            'unmapped_items_count' => $items->filter(fn ($i) => empty($i['effective_mapping']))->count(),
        ];
    }

    /**
     * فحص قواعد الربط المعطّلة (تشير لحساب أُوقف أو تفرّع وأصبح غير قابل للتقييد)
     */
    public function getBrokenMappings(int $companyId = 1): Collection
    {
        return RevenueMapping::with(['account' => fn ($q) => $q->withCount('children')])
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->get()
            ->filter(function (RevenueMapping $m) {
                $acc = $m->account;
                if (! $acc) {
                    return true;
                }

                return ! $acc->is_active || ! $acc->is_postable || $acc->children_count > 0;
            })
            ->values();
    }

    /**
     * تفكيك أي وصل كاشير إلى بنود دائن متوازنة (إيرادات 4312* + أمانات الأطباء 232141).
     * عند تمرير $scopeFilter يُحتسب توزيع Pro-Rata لكامل الوصل ثم تُصفى المخرجات على النطاق المطلوب فقط.
     *
     * @return array<int, array{account_id: int, cost_center_id: ?int, doctor_id: ?int, amount: float, description: string}>
     */
    public function decomposePaymentToCreditLines(Payment $payment, float $targetTotal, int $companyId = 1, ?array $scopeFilter = null): array
    {
        if ($targetTotal <= 0) {
            return [];
        }

        $allMappings = RevenueMapping::with(['account' => fn ($q) => $q->withCount('children'), 'costCenter'])
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->get();

        if ($allMappings->isEmpty() && ! $this->paymentHasDirectDepartmentAccount($payment)) {
            return [];
        }

        $byModule = $allMappings->groupBy('module');
        $resolve = function (string $module, ?string $catKey = null, ?string $itemId = null) use ($byModule, $companyId): ?RevenueMapping {
            return RevenueMapping::resolveFor($module, $catKey, $itemId, $companyId, $byModule->get($module, collect()));
        };

        // للعمليات الجراحية: نستخرج فقط البنود غير المشمولة بالباقة (خدمات إضافية، تحاليل، أشعة) ونترك رسوم العملية والغرفة بالوسيط 2326111 لشيت التسوية
        if ($payment->surgery_id || $payment->payment_type === 'surgery') {
            return $this->decomposeSurgeryNonPackageAncillaries($payment, $targetTotal, $resolve, $scopeFilter);
        }

        $doctorPayableAcc = app(FinancialRoutingService::class)->resolveDoctorPayableAccount();
        $clearingAcc = app(FinancialRoutingService::class)->resolveClearingAccount();

        $fixedDoctorLines = [];
        $variableItems = []; // ['account_id' => ?int, 'cost_center_id' => ?int, 'nominal' => float, 'label' => string]
        $hasAnyMappedRevenue = false;

        // 1. حصة الطبيب من ConsultationRevenue أو DoctorDue (العيادات / السونار المباشر / استشارة الطوارئ)
        $consultationRev = ConsultationRevenue::where('payment_id', $payment->id)->first();
        $doctorDue = DoctorDue::where('payment_id', $payment->id)->first();
        $doctorShare = max(0.0, (float) ($consultationRev?->doctor_share ?? $doctorDue?->amount ?? 0));
        $doctorId = $consultationRev?->doctor_id ?? $doctorDue?->doctor_id ?? $payment->appointment?->doctor_id;

        if ($doctorShare > 0 && $doctorId && $doctorPayableAcc) {
            $cappedDocShare = min($targetTotal, round($doctorShare, 2));
            $deptCcId = $payment->appointment?->department?->cost_center_id ?? null;
            $fixedDoctorLines[] = [
                'account_id' => $doctorPayableAcc->id,
                'cost_center_id' => $deptCcId,
                'doctor_id' => (int) $doctorId,
                'amount' => $cappedDocShare,
                'description' => 'أمانات ومستحقات الطبيب عن الوصل ('.($payment->receipt_number ?? "#{$payment->id}").')',
            ];
            $hasAnyMappedRevenue = true;
        }

        // 2. كشفية العيادات الاستشارية
        if ($payment->appointment_id && $payment->payment_type === 'appointment') {
            $appt = $payment->appointment()->with('department.revenueAccount')->first();
            $dept = $appt?->department;
            $mapping = $resolve('department', $dept?->type, $dept ? (string) $dept->id : null);

            $accId = $mapping?->account_id;
            $ccId = $mapping?->cost_center_id ?? $dept?->cost_center_id;

            if (! $accId && $dept?->revenueAccount && $dept->revenueAccount->canReceiveEntries()) {
                $accId = $dept->revenueAccount->id;
            }

            if ($accId) {
                $hasAnyMappedRevenue = true;
            }

            $nominalHosp = max(0.0, $targetTotal - array_sum(array_column($fixedDoctorLines, 'amount')));
            if ($nominalHosp > 0) {
                $variableItems[] = [
                    'account_id' => $accId,
                    'cost_center_id' => $ccId,
                    'nominal' => $nominalHosp,
                    'label' => 'إيراد استشارية / كشفية ('.($dept?->name ?? 'عيادات').')',
                    'source_module' => 'department',
                    'source_category' => (string) ($dept?->type ?? ''),
                    'source_item_id' => $dept ? (string) $dept->id : '',
                ];
            }
        }

        // 3. الطلبات الطبية المرتبطة (مختبر، أشعة، سونار، إيكو، تمريض)
        $requests = $this->collectPaymentMedicalRequests($payment);
        foreach ($requests as $req) {
            if ($req->type === 'lab') {
                $labTests = $this->extractLabTestsFromRequest($req);
                if ($labTests->isNotEmpty()) {
                    foreach ($labTests as $test) {
                        $catKey = self::effectiveLabCategory($test->main_category, $test->subcategory);
                        $map = $resolve('lab', $catKey, (string) $test->id);
                        if ($map) {
                            $hasAnyMappedRevenue = true;
                        }
                        $price = $this->pickPriceForInsurance($test->price, $test->hi_price, $test->moi_price, $payment->insurance_type);
                        $variableItems[] = [
                            'account_id' => $map?->account_id,
                            'cost_center_id' => $map?->cost_center_id,
                            'nominal' => max(0.01, $price),
                            'label' => "إيراد مختبر ({$test->name})",
                            'source_module' => 'lab',
                            'source_category' => $catKey,
                            'source_item_id' => (string) $test->id,
                        ];
                    }
                } else {
                    $map = $resolve('lab', null, null);
                    if ($map) {
                        $hasAnyMappedRevenue = true;
                    }
                    $variableItems[] = [
                        'account_id' => $map?->account_id,
                        'cost_center_id' => $map?->cost_center_id,
                        'nominal' => max(0.01, (float) ($req->total_amount ?? $targetTotal)),
                        'label' => 'إيراد تحاليل مختبرية',
                        'source_module' => 'lab',
                        'source_category' => '',
                        'source_item_id' => '',
                    ];
                }
            } elseif ($req->type === 'radiology') {
                $radTypes = $this->extractRadiologyTypesFromRequest($req);
                if ($radTypes->isNotEmpty()) {
                    foreach ($radTypes as $rad) {
                        $catKey = trim((string) ($rad->main_category ?: 'أشعة وتصوير عام'));
                        $map = $resolve('radiology', $catKey, (string) $rad->id);
                        if ($map) {
                            $hasAnyMappedRevenue = true;
                        }
                        $price = $this->pickPriceForInsurance($rad->base_price, $rad->hi_price, $rad->moi_price, $payment->insurance_type);
                        $variableItems[] = [
                            'account_id' => $map?->account_id,
                            'cost_center_id' => $map?->cost_center_id,
                            'nominal' => max(0.01, $price),
                            'label' => "إيراد تصوير طبي ({$rad->name})",
                            'source_module' => 'radiology',
                            'source_category' => $catKey,
                            'source_item_id' => (string) $rad->id,
                        ];
                    }
                } else {
                    $map = $resolve('radiology', null, null);
                    if ($map) {
                        $hasAnyMappedRevenue = true;
                    }
                    $variableItems[] = [
                        'account_id' => $map?->account_id,
                        'cost_center_id' => $map?->cost_center_id,
                        'nominal' => max(0.01, (float) ($req->total_amount ?? $targetTotal)),
                        'label' => 'إيراد أشعة وسونار',
                        'source_module' => 'radiology',
                        'source_category' => '',
                        'source_item_id' => '',
                    ];
                }
            } elseif ($req->type === 'nursing') {
                $desc = (string) ($req->description ?? '');
                $map = null;
                $srcMod = 'extra_service';
                $srcCat = 'medical';
                $srcId = '';
                if (str_contains($desc, 'تخطيط') || str_contains($desc, 'تحطيط')) {
                    $ecg = RadiologyType::where('name', 'like', '%تخطيط%')->first();
                    $srcMod = 'radiology';
                    $srcCat = trim((string) ($ecg?->main_category ?: 'إيكو'));
                    $srcId = $ecg ? (string) $ecg->id : '';
                    $map = $ecg
                        ? $resolve('radiology', $srcCat, $srcId)
                        : $resolve('radiology', 'إيكو', null);
                }
                $map ??= $resolve('extra_service', 'medical', null);
                if ($map) {
                    $hasAnyMappedRevenue = true;
                }
                $variableItems[] = [
                    'account_id' => $map?->account_id,
                    'cost_center_id' => $map?->cost_center_id,
                    'nominal' => max(0.01, (float) ($req->total_amount ?? $targetTotal)),
                    'label' => $desc ?: 'خدمات تمريضية وسريرية',
                    'source_module' => $srcMod,
                    'source_category' => $srcCat,
                    'source_item_id' => $srcId,
                ];
            }
        }

        // 4. الخدمات الإضافية للزيارة (المتفرقات)
        $extraServices = VisitExtraService::with('service')->where('payment_id', $payment->id)->get();
        foreach ($extraServices as $ves) {
            $hes = $ves->service;
            $catKey = $hes ? trim((string) ($hes->category ?: 'general')) : 'general';
            $map = $resolve('extra_service', $catKey, $ves->service_id ? (string) $ves->service_id : null);
            if ($map) {
                $hasAnyMappedRevenue = true;
            }
            $variableItems[] = [
                'account_id' => $map?->account_id,
                'cost_center_id' => $map?->cost_center_id,
                'nominal' => max(0.01, (float) $ves->total_amount),
                'label' => 'إيراد خدمة: '.($ves->name ?: ($hes?->name ?? 'متفرقات')),
                'source_module' => 'extra_service',
                'source_category' => $catKey,
                'source_item_id' => $ves->service_id ? (string) $ves->service_id : '',
            ];
        }

        // 5. حالات الطوارئ الموحدة (خدمات طوارئ + مختبر طوارئ + أشعة طوارئ + متابعة)
        if ($payment->emergency_id || $payment->payment_type === 'emergency') {
            $this->collectEmergencyItems($payment, $resolve, $variableItems, $hasAnyMappedRevenue);
        }

        // 6. الصيدلية
        if ($payment->pharmacy_sale_id || $payment->payment_type === 'pharmacy') {
            $map = $resolve('pharmacy', null, null);
            if ($map) {
                $hasAnyMappedRevenue = true;
            }
            $variableItems[] = [
                'account_id' => $map?->account_id,
                'cost_center_id' => $map?->cost_center_id,
                'nominal' => $targetTotal,
                'label' => 'إيراد مبيعات الصيدلية',
                'source_module' => 'pharmacy',
                'source_category' => 'صيدلية',
                'source_item_id' => '',
            ];
        }

        // إذا لم تكن هناك أي قاعدة ربط مطبّقة بعد، نترك القيد للوسيط 2326111 دون تغيير
        if (! $hasAnyMappedRevenue) {
            return [];
        }

        $fixedTotal = round(array_sum(array_column($fixedDoctorLines, 'amount')), 2);
        $remainingTarget = round(max(0.0, $targetTotal - $fixedTotal), 2);

        if (empty($variableItems) && $remainingTarget > 0) {
            $mod = $this->mapPaymentTypeToModule($payment->payment_type);
            $fallbackMap = $resolve($mod, null, null);
            if (! $fallbackMap) {
                if (empty($fixedDoctorLines)) {
                    return [];
                }
            }
            $variableItems[] = [
                'account_id' => $fallbackMap?->account_id,
                'cost_center_id' => $fallbackMap?->cost_center_id,
                'nominal' => $remainingTarget,
                'label' => 'إيرادات خدمات طبية ('.($payment->receipt_number ?? "#{$payment->id}").')',
                'source_module' => $mod,
                'source_category' => '',
                'source_item_id' => '',
            ];
        }

        // احتساب الحصة التناسبية لكل بند على حدة أولاً، ثم التصفية حسب $scopeFilter (إن وجد) والدمج في المحافظ النهائية
        $buckets = [];
        if ($remainingTarget > 0 && ! empty($variableItems)) {
            $nominalSum = array_sum(array_column($variableItems, 'nominal'));
            $allocatedSum = 0.0;
            $largestIdx = null;
            $largestAmt = -1.0;

            foreach ($variableItems as $idx => $item) {
                $share = $nominalSum > 0
                    ? round($remainingTarget * ((float) $item['nominal'] / $nominalSum), 2)
                    : round($remainingTarget / count($variableItems), 2);
                $variableItems[$idx]['allocated_amount'] = $share;
                $allocatedSum = round($allocatedSum + $share, 2);
                if ($share > $largestAmt) {
                    $largestAmt = $share;
                    $largestIdx = $idx;
                }
            }

            $diff = round($remainingTarget - $allocatedSum, 2);
            if ($diff != 0.0 && $largestIdx !== null) {
                $variableItems[$largestIdx]['allocated_amount'] = round($variableItems[$largestIdx]['allocated_amount'] + $diff, 2);
            }

            foreach ($variableItems as $item) {
                if (! $this->itemMatchesScopeFilter($item, $scopeFilter)) {
                    continue;
                }
                $accId = $item['account_id'] ?: $clearingAcc->id;
                $ccId = $item['cost_center_id'] ?? null;
                $amt = (float) ($item['allocated_amount'] ?? 0);
                if ($amt <= 0 || (int) $accId === (int) $clearingAcc->id) {
                    continue;
                }

                $key = $accId.':'.($ccId ?? '0');
                if (! isset($buckets[$key])) {
                    $buckets[$key] = [
                        'account_id' => (int) $accId,
                        'cost_center_id' => $ccId ? (int) $ccId : null,
                        'doctor_id' => null,
                        'amount' => 0.0,
                        'labels' => [],
                    ];
                }
                $buckets[$key]['amount'] = round($buckets[$key]['amount'] + $amt, 2);
                if (count($buckets[$key]['labels']) < 3 && ! in_array($item['label'], $buckets[$key]['labels'], true)) {
                    $buckets[$key]['labels'][] = $item['label'];
                }
            }
        }

        $includeDoctors = ! $scopeFilter || ($scopeFilter['module'] ?? '') === 'department';
        $resultLines = $includeDoctors ? $fixedDoctorLines : [];

        foreach ($buckets as $bucket) {
            if (($bucket['amount'] ?? 0) <= 0) {
                continue;
            }
            $resultLines[] = [
                'account_id' => $bucket['account_id'],
                'cost_center_id' => $bucket['cost_center_id'],
                'doctor_id' => null,
                'amount' => $bucket['amount'],
                'description' => implode('، ', $bucket['labels']).' - وصل: '.($payment->receipt_number ?? "#{$payment->id}"),
            ];
        }

        return $resultLines;
    }

    protected function itemMatchesScopeFilter(array $item, ?array $scopeFilter): bool
    {
        if (! $scopeFilter || empty($scopeFilter['module'])) {
            return true;
        }
        if (($item['source_module'] ?? null) !== $scopeFilter['module']) {
            return false;
        }
        $scopeType = $scopeFilter['scope_type'] ?? 'module_default';
        $scopeKey = (string) ($scopeFilter['scope_key'] ?? '');

        if ($scopeType === 'module_default') {
            return true;
        }
        if ($scopeType === 'category') {
            return (string) ($item['source_category'] ?? '') === $scopeKey;
        }
        if ($scopeType === 'service_item') {
            return (string) ($item['source_item_id'] ?? '') === $scopeKey;
        }

        return false;
    }

    /**
     * استخراج الخدمات الإضافية والتحاليل والأشعة غير المشمولة بالباقة من وصل العملية الجراحية
     * لتُحوّل من الوسيط 2326111 إلى حساباتها المربوطة دون المساس بأصل رسوم العملية والغرفة
     *
     * @return array<int, array{account_id: int, cost_center_id: ?int, doctor_id: ?int, amount: float, description: string}>
     */
    protected function decomposeSurgeryNonPackageAncillaries(Payment $payment, float $targetTotal, callable $resolve, ?array $scopeFilter = null): array
    {
        $discountRatio = ((float) $payment->total_amount > 0 && (float) $payment->discount_amount > 0)
            ? max(0.0, min(1.0, $targetTotal / (float) $payment->total_amount))
            : 1.0;

        $rawItems = [];

        // 1. الخدمات الإضافية غير المشمولة بالباقة (مثل أجور فتح طبلة 75,000)
        $extraRows = SurgeryExtraService::with('service')
            ->where('payment_id', $payment->id)
            ->where(fn ($q) => $q->whereNull('is_package_included')->orWhere('is_package_included', false))
            ->get();

        foreach ($extraRows as $ses) {
            $hes = $ses->service;
            // الخدمات المعلّمة بـ "شيت تقسيم مستقل" (مثل PCA / إنعاش طفل) تبقى في حساب التسوية المؤقت 2326111
            // ليتم تفكيكها وترحيلها لاحقاً من شيت تقسيم العملية الخاصة بها بدون تكرار خصم من 2326111.
            if ($hes && $hes->requires_settlement_split) {
                continue;
            }
            $catKey = $hes ? trim((string) ($hes->category ?: 'general')) : 'general';
            $itemId = $ses->service_id ? (string) $ses->service_id : '';
            $map = $resolve('extra_service', $catKey, $itemId !== '' ? $itemId : null);
            if ($map && (float) $ses->total_amount > 0) {
                $rawItems[] = [
                    'account_id' => $map->account_id,
                    'cost_center_id' => $map->cost_center_id,
                    'amount' => round((float) $ses->total_amount * $discountRatio, 2),
                    'label' => 'خدمة عملية: '.($ses->name ?: ($hes?->name ?? 'إضافية')),
                    'source_module' => 'extra_service',
                    'source_category' => $catKey,
                    'source_item_id' => $itemId,
                ];
            }
        }

        // 2. تحاليل المختبر غير المشمولة بالباقة
        $labRows = SurgeryLabTest::with('labTest')
            ->where('payment_id', $payment->id)
            ->where(fn ($q) => $q->whereNull('is_package_included')->orWhere('is_package_included', false))
            ->get();

        foreach ($labRows as $slt) {
            $test = $slt->labTest;
            if (! $test) {
                continue;
            }
            $catKey = self::effectiveLabCategory($test->main_category, $test->subcategory);
            $map = $resolve('lab', $catKey, (string) $test->id);
            $price = $this->pickPriceForInsurance($test->price, $test->hi_price, $test->moi_price, $payment->insurance_type);
            if ($map && $price > 0) {
                $rawItems[] = [
                    'account_id' => $map->account_id,
                    'cost_center_id' => $map->cost_center_id,
                    'amount' => round($price * $discountRatio, 2),
                    'label' => "تحليل عملية: {$test->name}",
                    'source_module' => 'lab',
                    'source_category' => $catKey,
                    'source_item_id' => (string) $test->id,
                ];
            }
        }

        // 3. أشعة وسونار غير مشمولة بالباقة
        $radRows = SurgeryRadiologyTest::with('radiologyType')
            ->where('payment_id', $payment->id)
            ->where(fn ($q) => $q->whereNull('is_package_included')->orWhere('is_package_included', false))
            ->get();

        foreach ($radRows as $srt) {
            $rad = $srt->radiologyType;
            if (! $rad) {
                continue;
            }
            $catKey = trim((string) ($rad->main_category ?: 'أشعة وتصوير عام'));
            $map = $resolve('radiology', $catKey, (string) $rad->id);
            $price = $this->pickPriceForInsurance($rad->base_price, $rad->hi_price, $rad->moi_price, $payment->insurance_type);
            if ($map && $price > 0) {
                $rawItems[] = [
                    'account_id' => $map->account_id,
                    'cost_center_id' => $map->cost_center_id,
                    'amount' => round($price * $discountRatio, 2),
                    'label' => "أشعة عملية: {$rad->name}",
                    'source_module' => 'radiology',
                    'source_category' => $catKey,
                    'source_item_id' => (string) $rad->id,
                ];
            }
        }

        if (empty($rawItems)) {
            return [];
        }

        // سقف حماية حتمي على كامل البنود قبل التصفية حسب النطاق
        $sumAmt = array_sum(array_column($rawItems, 'amount'));
        if ($sumAmt > $targetTotal && $sumAmt > 0) {
            $scale = $targetTotal / $sumAmt;
            $allocated = 0.0;
            $largestIdx = null;
            $largestVal = -1.0;
            foreach ($rawItems as $idx => $ri) {
                $val = round($ri['amount'] * $scale, 2);
                $rawItems[$idx]['amount'] = $val;
                $allocated = round($allocated + $val, 2);
                if ($val > $largestVal) {
                    $largestVal = $val;
                    $largestIdx = $idx;
                }
            }
            $diff = round($targetTotal - $allocated, 2);
            if ($diff != 0.0 && $largestIdx !== null) {
                $rawItems[$largestIdx]['amount'] = round($rawItems[$largestIdx]['amount'] + $diff, 2);
            }
        }

        $buckets = [];
        foreach ($rawItems as $ri) {
            if (! $this->itemMatchesScopeFilter($ri, $scopeFilter)) {
                continue;
            }
            if ($ri['amount'] <= 0) {
                continue;
            }
            $key = $ri['account_id'].':'.($ri['cost_center_id'] ?? '0');
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'account_id' => (int) $ri['account_id'],
                    'cost_center_id' => $ri['cost_center_id'] ? (int) $ri['cost_center_id'] : null,
                    'doctor_id' => null,
                    'amount' => 0.0,
                    'labels' => [],
                ];
            }
            $buckets[$key]['amount'] = round($buckets[$key]['amount'] + $ri['amount'], 2);
            if (count($buckets[$key]['labels']) < 3 && ! in_array($ri['label'], $buckets[$key]['labels'], true)) {
                $buckets[$key]['labels'][] = $ri['label'];
            }
        }

        $result = [];
        $receiptNum = $payment->receipt_number ?? "#{$payment->id}";
        foreach ($buckets as $b) {
            if ($b['amount'] <= 0) {
                continue;
            }
            $result[] = [
                'account_id' => $b['account_id'],
                'cost_center_id' => $b['cost_center_id'],
                'doctor_id' => null,
                'amount' => $b['amount'],
                'description' => implode('، ', $b['labels'])." - وصل عملية: {$receiptNum}",
            ];
        }

        return $result;
    }

    protected function paymentHasDirectDepartmentAccount(Payment $payment): bool
    {
        if (! $payment->appointment_id || $payment->payment_type !== 'appointment') {
            return false;
        }
        $dept = $payment->appointment?->department;

        return (bool) ($dept?->revenueAccount && $dept->revenueAccount->canReceiveEntries());
    }

    protected function mapPaymentTypeToModule(?string $paymentType): string
    {
        return match ($paymentType) {
            'lab' => 'lab',
            'radiology' => 'radiology',
            'emergency' => 'emergency',
            'appointment', 'consultation' => 'department',
            'pharmacy' => 'pharmacy',
            'incubator' => 'nicu',
            default => 'extra_service',
        };
    }

    protected function pickPriceForInsurance($regular, $hi, $moi, ?string $insuranceType): float
    {
        $ins = strtolower((string) $insuranceType);
        if (in_array($ins, ['hi', 'health_insurance'], true) && (float) $hi > 0) {
            return (float) $hi;
        }
        if (in_array($ins, ['moi', 'police', 'interior_ministry'], true) && (float) $moi > 0) {
            return (float) $moi;
        }

        return (float) ($regular ?? 0);
    }

    protected function collectPaymentMedicalRequests(Payment $payment): Collection
    {
        $reqIds = collect();
        if ($payment->request_id) {
            $reqIds->push((int) $payment->request_id);
        }

        foreach (['lab_request_ids', 'radiology_request_ids'] as $jsonCol) {
            $raw = $payment->{$jsonCol};
            $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
            if (is_array($decoded)) {
                foreach ($decoded as $id) {
                    if ($id) {
                        $reqIds->push((int) $id);
                    }
                }
            }
        }

        $linked = MedicalRequest::where('payment_id', $payment->id)->pluck('id');
        $reqIds = $reqIds->merge($linked)->unique()->filter()->values();

        if ($reqIds->isEmpty()) {
            return collect();
        }

        return MedicalRequest::whereIn('id', $reqIds)->get();
    }

    protected function extractLabTestsFromRequest(MedicalRequest $req): Collection
    {
        $details = is_string($req->details) ? (json_decode($req->details, true) ?: []) : ($req->details ?? []);
        if (! is_array($details)) {
            return collect();
        }

        if (! empty($details['lab_test_ids']) && is_array($details['lab_test_ids'])) {
            return LabTest::whereIn('id', $details['lab_test_ids'])->get();
        }

        if (! empty($details['tests']) && is_array($details['tests'])) {
            return LabTest::whereIn('name', $details['tests'])->orWhereIn('code', $details['tests'])->get();
        }

        if (! empty($details['package_id'])) {
            $pkg = Package::with('labTests')->find($details['package_id']);
            if ($pkg && $pkg->labTests) {
                return $pkg->labTests;
            }
        }

        return collect();
    }

    protected function extractRadiologyTypesFromRequest(MedicalRequest $req): Collection
    {
        $details = is_string($req->details) ? (json_decode($req->details, true) ?: []) : ($req->details ?? []);
        if (! is_array($details)) {
            return collect();
        }

        $radIds = [];
        foreach (['radiology_type_ids', 'radiology_types', 'radiology_type_id', 'ultrasound_type_id'] as $key) {
            if (! empty($details[$key])) {
                $radIds = array_merge($radIds, (array) $details[$key]);
            }
        }

        $radIds = array_values(array_unique(array_filter($radIds)));
        if (empty($radIds)) {
            return collect();
        }

        return RadiologyType::whereIn('id', $radIds)->get();
    }

    protected function collectEmergencyItems(Payment $payment, callable $resolve, array &$variableItems, bool &$hasAnyMappedRevenue): void
    {
        if (Schema::hasTable('emergency_emergency_service')) {
            $pivots = DB::table('emergency_emergency_service')
                ->where('payment_id', $payment->id)
                ->get();

            foreach ($pivots as $pivot) {
                $svc = EmergencyService::find($pivot->emergency_service_id);
                if (! $svc) {
                    continue;
                }
                $catKey = trim((string) ($svc->category ?: 'طوارئ عامة'));
                $map = $resolve('emergency', $catKey, (string) $svc->id);
                if ($map) {
                    $hasAnyMappedRevenue = true;
                }
                $qty = max(1, (int) ($pivot->quantity ?? 1));
                $price = $this->pickPriceForInsurance($svc->price, $svc->hi_price, $svc->moi_price, $payment->insurance_type);
                $variableItems[] = [
                    'account_id' => $map?->account_id,
                    'cost_center_id' => $map?->cost_center_id,
                    'nominal' => max(0.01, $price * $qty),
                    'label' => "طوارئ: {$svc->name}",
                    'source_module' => 'emergency',
                    'source_category' => $catKey,
                    'source_item_id' => (string) $svc->id,
                ];
            }
        }

        if (Schema::hasTable('emergency_lab_requests') && Schema::hasTable('emergency_lab_request_test')) {
            $labReqIds = DB::table('emergency_lab_requests')->where('payment_id', $payment->id)->pluck('id');
            if ($labReqIds->isNotEmpty()) {
                $testIds = DB::table('emergency_lab_request_test')->whereIn('emergency_lab_request_id', $labReqIds)->pluck('lab_test_id');
                foreach (LabTest::whereIn('id', $testIds)->get() as $test) {
                    $catKey = self::effectiveLabCategory($test->main_category, $test->subcategory);
                    $map = $resolve('lab', $catKey, (string) $test->id);
                    if ($map) {
                        $hasAnyMappedRevenue = true;
                    }
                    $price = $this->pickPriceForInsurance($test->price, $test->hi_price, $test->moi_price, $payment->insurance_type);
                    $variableItems[] = [
                        'account_id' => $map?->account_id,
                        'cost_center_id' => $map?->cost_center_id,
                        'nominal' => max(0.01, $price),
                        'label' => "مختبر طوارئ: {$test->name}",
                        'source_module' => 'lab',
                        'source_category' => $catKey,
                        'source_item_id' => (string) $test->id,
                    ];
                }
            }
        }

        if (Schema::hasTable('emergency_radiology_requests') && Schema::hasTable('emergency_radiology_request_type')) {
            $radReqIds = DB::table('emergency_radiology_requests')->where('payment_id', $payment->id)->pluck('id');
            if ($radReqIds->isNotEmpty()) {
                $radTypeIds = DB::table('emergency_radiology_request_type')->whereIn('emergency_radiology_request_id', $radReqIds)->pluck('radiology_type_id');
                foreach (RadiologyType::whereIn('id', $radTypeIds)->get() as $rad) {
                    $catKey = trim((string) ($rad->main_category ?: 'أشعة وتصوير عام'));
                    $map = $resolve('radiology', $catKey, (string) $rad->id);
                    if ($map) {
                        $hasAnyMappedRevenue = true;
                    }
                    $price = $this->pickPriceForInsurance($rad->base_price, $rad->hi_price, $rad->moi_price, $payment->insurance_type);
                    $variableItems[] = [
                        'account_id' => $map?->account_id,
                        'cost_center_id' => $map?->cost_center_id,
                        'nominal' => max(0.01, $price),
                        'label' => "أشعة طوارئ: {$rad->name}",
                        'source_module' => 'radiology',
                        'source_category' => $catKey,
                        'source_item_id' => (string) $rad->id,
                    ];
                }
            }
        }

        if ($payment->emergency && $payment->emergency->follow_up_payment_id === $payment->id && (float) $payment->emergency->doctor_follow_up_fee > 0) {
            $map = $resolve('emergency', null, 'doctor_follow_up');
            if ($map) {
                $hasAnyMappedRevenue = true;
            }
            $variableItems[] = [
                'account_id' => $map?->account_id,
                'cost_center_id' => $map?->cost_center_id,
                'nominal' => (float) $payment->emergency->doctor_follow_up_fee,
                'label' => 'رسوم متابعة طبيب الطوارئ',
                'source_module' => 'emergency',
                'source_category' => 'طوارئ عامة',
                'source_item_id' => 'doctor_follow_up',
            ];
        }

        if ($payment->emergency) {
            $emAppts = $payment->emergency->appointments()
                ->with('department.revenueAccount')
                ->where('payment_id', $payment->id)
                ->get();

            $hasConsultationRev = ConsultationRevenue::where('payment_id', $payment->id)->exists();

            foreach ($emAppts as $ap) {
                if ($hasConsultationRev && $ap->doctor_id) {
                    continue;
                }
                $dept = $ap->department;
                $map = $resolve('department', $dept?->type, $dept ? (string) $dept->id : null);
                $accId = $map?->account_id ?: ($dept?->revenueAccount?->canReceiveEntries() ? $dept->revenue_account_id : null);
                if ($accId) {
                    $hasAnyMappedRevenue = true;
                }
                $variableItems[] = [
                    'account_id' => $accId,
                    'cost_center_id' => $map?->cost_center_id ?? $dept?->cost_center_id,
                    'nominal' => max(0.01, (float) ($ap->consultation_fee ?? 0)),
                    'label' => 'استشارة طوارئ: '.($dept?->name ?? 'عيادة'),
                    'source_module' => 'department',
                    'source_category' => (string) ($dept?->type ?? ''),
                    'source_item_id' => $dept ? (string) $dept->id : '',
                ];
            }
        }
    }
}
