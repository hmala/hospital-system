<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Room;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Surgery;
use App\Models\User;
use App\Notifications\NursingUpdateNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NursingStationController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        // 1. جلب كافة المخازن الفرعية (مخازن الأجنحة والطوابق)
        $floorLocations = Location::where('type', 'sub')->orderBy('name')->get();

        // 2. تحديد المخزن/الطابق النشط
        $selectedLocationId = $request->query('location_id');
        if ($selectedLocationId) {
            $currentLocation = $floorLocations->firstWhere('id', $selectedLocationId) ?? Location::find($selectedLocationId);
        } elseif ($user && $user->location_id) {
            $currentLocation = $floorLocations->firstWhere('id', $user->location_id) ?? Location::find($user->location_id);
        } else {
            $currentLocation = $floorLocations->first();
        }

        // 3. التحقق من صلاحية أمين عهدة الطابق (المخول برفع الطلبيات)
        $isFloorCustodian = false;
        if ($user) {
            $isFloorCustodian = ($user->location_id && $currentLocation && $user->location_id == $currentLocation->id)
                || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
                || $user->can('create stock transfer requests')
                || $user->can('manage inventory');
        }

        // 4. جلب رصيد الوجبات المتوفرة حالياً في عهدة مخزن هذا الطابق
        $stockBatches = collect();
        if ($currentLocation) {
            $stockBatches = StockBatch::with('product')
                ->where('location_id', $currentLocation->id)
                ->where('current_qty', '>', 0)
                ->orderBy('expiry_date')
                ->get();
        }

        // 5. جلب سجل سحوبات واستهلاك التمريض في هذا الطابق
        $recentMovements = collect();
        if ($currentLocation) {
            $recentMovements = StockMovement::with(['batch.product', 'user'])
                ->where('from_location_id', $currentLocation->id)
                ->orderBy('created_at', 'desc')
                ->take(30)
                ->get();
        }

        // قائمة الطوابق المتوفرة لفرز المرضى
        $availableFloors = Room::whereNotNull('floor')->distinct()->pluck('floor')->filter()->values();

        // فلترة المرضى حسب الطابق إن طُلبت أو استنتاج طابق عهدة الممرض تلقائياً
        $selectedFloor = $request->query('floor');
        if ($selectedFloor === 'all') {
            $selectedFloor = null;
        } elseif (! $selectedFloor && $currentLocation) {
            foreach ($availableFloors as $floorName) {
                if (str_contains($currentLocation->name, $floorName) || str_contains($floorName, $currentLocation->name)) {
                    $selectedFloor = $floorName;
                    break;
                }
            }
        }

        // معيار البحث عن مريض
        $search = trim((string) $request->query('search', ''));
        $applySearch = function ($query) use ($search) {
            if ($search === '') {
                return;
            }
            $query->where(function ($q) use ($search) {
                $q->where('surgery_name', 'like', "%{$search}%")
                    ->orWhere('id', $search)
                    ->orWhereHas('patient', function ($pq) use ($search) {
                        $pq->where('national_id', 'like', "%{$search}%")
                            ->orWhere('id', $search)
                            ->orWhereHas('user', function ($uq) use ($search) {
                                $uq->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                            });
                    })
                    ->orWhereHas('room', function ($rq) use ($search) {
                        $rq->where('room_number', 'like', "%{$search}%");
                    });
            });
        };

        // 6. جلب العمليات التي تحتاج مرحلة pre_op (التهيئة قبل الصالة)
        // تشمل: العمليات المجدولة، أو في قائمة الانتظار (دخول)، أو قيد التجهيز طالما لم تكتمل صالة العمليات بعد
        $preOpQuery = Surgery::with(['patient.user', 'doctor.user', 'nursingStation.nurse', 'preOpResidentStation', 'room', 'operationTheaterStation'])
            ->where('status', '!=', 'cancelled')
            ->whereNull('discharged_at')
            ->where(function ($query) {
                $query->whereIn('status', ['scheduled', 'waiting', 'checked_in'])
                    ->orWhere(function ($q) {
                        $q->where('status', 'in_progress')
                            ->whereDoesntHave('operationTheaterStation', function ($otq) {
                                $otq->where('status', 'completed');
                            });
                    })
                    ->orWhereHas('residentStations', function ($sq) {
                        $sq->where('phase', 'pre_op')
                            ->where('status', '!=', 'completed');
                    });
            })
            ->where(function ($query) {
                // استبعاد الحالات التي أتمت صالة العمليات أو أتمت التمريض
                $query->whereDoesntHave('operationTheaterStation', function ($otq) {
                    $otq->where('status', 'completed');
                })->whereDoesntHave('anesthesiaStation', function ($asq) {
                    $asq->where('status', 'completed');
                })->whereDoesntHave('nursingStation', function ($nq) {
                    $nq->where('status', 'completed');
                });
            });

        if ($selectedFloor) {
            $preOpQuery->where(function ($fq) use ($selectedFloor) {
                $fq->whereHas('room', fn ($rq) => $rq->where('floor', $selectedFloor))
                    ->orWhereNull('room_id');
            });
        }
        $applySearch($preOpQuery);

        $preOpSurgeries = $preOpQuery->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->get();

        // 7. جلب العمليات التي تحتاج مرحلة post_op (المتابعة بعد الصالة)
        // تشمل: العمليات التي اكتملت صالتها أو تخديرها أو حالتها مكتملة أو بعد الصالة، ولم تكتمل محطة تمريضها بعد
        $postOpQuery = Surgery::with(['patient.user', 'doctor.user', 'nursingStation.nurse', 'postOpResidentStation', 'room', 'operationTheaterStation', 'anesthesiaStation'])
            ->where('status', '!=', 'cancelled')
            ->whereNull('discharged_at')
            ->where(function ($query) {
                $query->whereHas('operationTheaterStation', function ($sq) {
                    $sq->where('status', 'completed');
                })
                    ->orWhereHas('anesthesiaStation', function ($sq) {
                        $sq->where('status', 'completed');
                    })
                    ->orWhere('status', 'completed')
                    ->orWhereHas('residentStations', function ($sq) {
                        $sq->where('phase', 'post_op');
                    });
            })
            ->where(function ($query) {
                $query->whereDoesntHave('nursingStation')
                    ->orWhereHas('nursingStation', function ($q) {
                        $q->where('status', '!=', 'completed');
                    });
            });

        if ($selectedFloor) {
            $postOpQuery->where(function ($fq) use ($selectedFloor) {
                $fq->whereHas('room', fn ($rq) => $rq->where('floor', $selectedFloor))
                    ->orWhereNull('room_id');
            });
        }
        $applySearch($postOpQuery);

        $postOpSurgeries = $postOpQuery->orderBy('scheduled_date', 'desc')
            ->orderBy('scheduled_time', 'desc')
            ->get();

        // 8. جلب العمليات التي أتمت مرحلة التمريض (الأرشيف)
        $completedQuery = Surgery::with(['patient.user', 'doctor.user', 'nursingStation.nurse', 'room'])
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) {
                $query->whereHas('nursingStation', function ($q) {
                    $q->where('status', 'completed');
                })
                    ->orWhereNotNull('discharged_at');
            });

        if ($selectedFloor) {
            $completedQuery->whereHas('room', fn ($rq) => $rq->where('floor', $selectedFloor));
        }
        $applySearch($completedQuery);

        $completedSurgeries = $completedQuery->orderBy('updated_at', 'desc')
            ->get();

        // 9. دمج وترتيب الحالات النشطة في قائمة موحدة واحدة (قبل الصالة، داخل الصالة، بعد الصالة)
        $activeSurgeries = $preOpSurgeries->merge($postOpSurgeries)->unique('id')->values();

        $phasePriority = function ($surgery) {
            $isPostOp = ($surgery->operationTheaterStation && $surgery->operationTheaterStation->status === 'completed')
                || ($surgery->anesthesiaStation && $surgery->anesthesiaStation->status === 'completed')
                || $surgery->status === 'completed'
                || ($surgery->residentStations && $surgery->residentStations->where('phase', 'post_op')->count() > 0);

            if ($isPostOp) {
                return 1; // خرج من الصالة وبحاجة متابعة فورية ورعاية بعد العملية
            }
            if ($surgery->status === 'in_progress' || ($surgery->operationTheaterStation && $surgery->operationTheaterStation->status === 'in_progress')) {
                return 2; // داخل صالة العمليات
            }
            if ($surgery->status === 'waiting') {
                return 3; // بانتظار الصالة (مسجل دخول)
            }

            return 4; // مجدولة (قبل الصالة)
        };

        $activeSurgeries = $activeSurgeries->sortBy([
            fn ($a, $b) => $phasePriority($a) <=> $phasePriority($b),
            ['scheduled_date', 'asc'],
            ['scheduled_time', 'asc'],
        ])->values();

        $availableRooms = Room::availableBeds()
            ->orderBy('room_type')
            ->orderBy('room_number')
            ->get();

        $roomCalendar = app(\App\Services\RoomCalendarService::class)->build($search);

        return view('surgery-stations.nursing.index', compact(
            'activeSurgeries',
            'preOpSurgeries',
            'postOpSurgeries',
            'completedSurgeries',
            'floorLocations',
            'currentLocation',
            'isFloorCustodian',
            'stockBatches',
            'recentMovements',
            'availableFloors',
            'selectedFloor',
            'search',
            'availableRooms',
            'roomCalendar'
        ));
    }

    public function show(Surgery $surgery, Request $request)
    {
        if ($surgery->room_id && ! $surgery->room_checkin_at) {
            $surgery->update([
                'room_checkin_at' => $surgery->created_at ?? now(),
                'room_checkin_by' => auth()->id(),
            ]);
        }

        $params = array_merge(['surgery' => $surgery->id], $request->query());
        if ($request->has('from')) {
            $params['from'] = $request->input('from');
        }

        return redirect()->route('clinical-station.show', $params);
    }

    public function update(Request $request, Surgery $surgery)
    {
        $validated = $request->validate([
            'nurse_id' => 'nullable|exists:users,id',
            'nursing_notes' => 'nullable|string|max:2000',
            'discharge_notes' => 'nullable|string|max:2000',
            'vital_signs' => 'nullable|string|max:1000',
            'bp' => 'nullable|string|max:100',
            'temp' => 'nullable|string|max:100',
            'pr' => 'nullable|string|max:100',
            'rr' => 'nullable|string|max:100',
            'spo2' => 'nullable|string|max:100',
            'pain_score' => 'nullable|string|max:100',
            'rbs' => 'nullable|string|max:100',
            'gcs' => 'nullable|string|max:100',
            'crt' => 'nullable|string|max:100',
            'intake_iv_fluids' => 'nullable|numeric|min:0',
            'intake_oral' => 'nullable|numeric|min:0',
            'intake_blood' => 'nullable|numeric|min:0',
            'output_urine' => 'nullable|numeric|min:0',
            'output_drain' => 'nullable|numeric|min:0',
            'output_gtube_ng' => 'nullable|numeric|min:0',
            'output_vomiting' => 'nullable|numeric|min:0',
            'output_stool' => 'nullable|numeric|min:0',
            'clinical_examination' => 'nullable|string|max:2000',
        ]);

        $intake = ($validated['intake_iv_fluids'] ?? 0) + ($validated['intake_oral'] ?? 0) + ($validated['intake_blood'] ?? 0);
        $output = ($validated['output_urine'] ?? 0) + ($validated['output_drain'] ?? 0) + ($validated['output_gtube_ng'] ?? 0) + ($validated['output_vomiting'] ?? 0) + ($validated['output_stool'] ?? 0);

        $anyFluids = isset($validated['intake_iv_fluids']) || isset($validated['intake_oral']) || isset($validated['intake_blood']) ||
                     isset($validated['output_urine']) || isset($validated['output_drain']) || isset($validated['output_gtube_ng']) ||
                     isset($validated['output_vomiting']) || isset($validated['output_stool']);

        $validated['fluid_balance'] = $anyFluids ? ($intake - $output) : null;

        $user = Auth::user();
        if ($user) {
            $validated['nurse_id'] = $user->id;
        }

        $station = $surgery->nursingStation;
        if (! $station) {
            $station = $surgery->nursingStation()->create([
                'status' => 'in_progress',
                'started_at' => now(),
            ]);
        }

        // حفظ القيم القديمة قبل التحديث
        $oldAttrs = $station->exists ? $station->getOriginal() : [];

        $station->update([
            'nurse_id' => $validated['nurse_id'] ?? null,
            'nursing_notes' => $validated['nursing_notes'] ?? null,
            'discharge_notes' => $validated['discharge_notes'] ?? null,
            'vital_signs' => $validated['vital_signs'] ?? (
                (($validated['bp'] ?? null) || ($validated['temp'] ?? null) || ($validated['pr'] ?? null) || ($validated['rr'] ?? null) || ($validated['spo2'] ?? null))
                ? implode(' | ', array_filter([
                    ($validated['bp'] ?? null) ? 'ضغط الدم: '.$validated['bp'] : null,
                    ($validated['temp'] ?? null) ? 'الحرارة: '.$validated['temp'] : null,
                    ($validated['pr'] ?? null) ? 'النبض: '.$validated['pr'] : null,
                    ($validated['rr'] ?? null) ? 'التنفس: '.$validated['rr'] : null,
                    ($validated['spo2'] ?? null) ? 'الأكسجين: '.$validated['spo2'] : null,
                ]))
                : null
            ),
        ]);

        // ── بناء قائمة التغييرات ────────────────────────────────────────────
        $changes = [];

        $fieldLabels = [
            'nursing_notes' => 'ملاحظات تمريض',
            'discharge_notes' => 'ملاحظات الخروج',
            'vital_signs' => 'العلامات الحيوية',
            'bp' => 'ضغط الدم',
            'temp' => 'الحرارة',
            'pr' => 'النبض',
            'rr' => 'التنفس',
            'spo2' => 'الأكسجين',
            'pain_score' => 'مقياس الألم',
            'rbs' => 'سكر الدم',
            'gcs' => 'GCS',
            'crt' => 'CRT',
            'clinical_examination' => 'الفحص السريري',
            'intake_iv_fluids' => 'محاليل وريدية',
            'intake_oral' => 'محاليل فموية',
            'intake_blood' => 'دم',
            'output_urine' => 'بول',
            'output_drain' => 'تصريف',
            'output_gtube_ng' => 'أنبوب معدي',
            'output_vomiting' => 'تقيؤ',
            'output_stool' => 'براز',
            'fluid_balance' => 'توازن السوائل',
        ];

        foreach ($fieldLabels as $field => $label) {
            $oldVal = $oldAttrs[$field] ?? null;
            $newVal = $validated[$field] ?? null;
            if ((string) $oldVal !== (string) $newVal && ($newVal !== null && $newVal !== '')) {
                $changes[$label] = $newVal;
            }
        }
        if (isset($changes['ملاحظات تمريض'])) {
            $v = $changes['ملاحظات تمريض'];
            $changes['ملاحظات تمريض'] = mb_strlen($v) > 100 ? mb_substr($v, 0, 100).'...' : $v;
        }
        if (isset($changes['ملاحظات الخروج'])) {
            $v = $changes['ملاحظات الخروج'];
            $changes['ملاحظات الخروج'] = mb_strlen($v) > 100 ? mb_substr($v, 0, 100).'...' : $v;
        }
        // ──────────────────────────────────────────────────────────────────────

        // تحديث العلامات الحيوية في محطة المقيم (ما قبل أو ما بعد العملية حسب المرحلة الحالية)
        $currentStationName = $surgery->getCurrentStation();
        $activeResidentStation = ($currentStationName === 'resident_pre_op' || ! $surgery->postOpResidentStation)
            ? $surgery->preOpResidentStation
            : $surgery->postOpResidentStation;

        if ($activeResidentStation) {
            $isDifferent = $activeResidentStation->bp !== ($validated['bp'] ?? null) ||
                           $activeResidentStation->temp !== ($validated['temp'] ?? null) ||
                           $activeResidentStation->pr !== ($validated['pr'] ?? null) ||
                           $activeResidentStation->rr !== ($validated['rr'] ?? null) ||
                           $activeResidentStation->spo2 !== ($validated['spo2'] ?? null) ||
                           $activeResidentStation->pain_score !== ($validated['pain_score'] ?? null) ||
                           $activeResidentStation->rbs !== ($validated['rbs'] ?? null) ||
                           $activeResidentStation->gcs !== ($validated['gcs'] ?? null) ||
                           $activeResidentStation->crt !== ($validated['crt'] ?? null) ||
                           $activeResidentStation->intake_iv_fluids !== ($validated['intake_iv_fluids'] ?? null) ||
                           $activeResidentStation->intake_oral !== ($validated['intake_oral'] ?? null) ||
                           $activeResidentStation->intake_blood !== ($validated['intake_blood'] ?? null) ||
                           $activeResidentStation->output_urine !== ($validated['output_urine'] ?? null) ||
                           $activeResidentStation->output_drain !== ($validated['output_drain'] ?? null) ||
                           $activeResidentStation->output_gtube_ng !== ($validated['output_gtube_ng'] ?? null) ||
                           $activeResidentStation->output_vomiting !== ($validated['output_vomiting'] ?? null) ||
                           $activeResidentStation->output_stool !== ($validated['output_stool'] ?? null) ||
                           $activeResidentStation->clinical_examination !== ($validated['clinical_examination'] ?? null);

            if ($isDifferent) {
                // استخدام معرف الطبيب المقيم المرتبط بالمحطة أو null
                $activeResidentStation->readings()->create([
                    'resident_id' => $activeResidentStation->resident_id,
                    'bp' => $validated['bp'] ?? null,
                    'temp' => $validated['temp'] ?? null,
                    'pr' => $validated['pr'] ?? null,
                    'rr' => $validated['rr'] ?? null,
                    'spo2' => $validated['spo2'] ?? null,
                    'pain_score' => $validated['pain_score'] ?? null,
                    'rbs' => $validated['rbs'] ?? null,
                    'gcs' => $validated['gcs'] ?? null,
                    'crt' => $validated['crt'] ?? null,
                    'intake_iv_fluids' => $validated['intake_iv_fluids'] ?? null,
                    'intake_oral' => $validated['intake_oral'] ?? null,
                    'intake_blood' => $validated['intake_blood'] ?? null,
                    'output_urine' => $validated['output_urine'] ?? null,
                    'output_drain' => $validated['output_drain'] ?? null,
                    'output_gtube_ng' => $validated['output_gtube_ng'] ?? null,
                    'output_vomiting' => $validated['output_vomiting'] ?? null,
                    'output_stool' => $validated['output_stool'] ?? null,
                    'fluid_balance' => $validated['fluid_balance'] ?? null,
                    'clinical_examination' => $validated['clinical_examination'] ?? null,
                    'notes' => 'تم تسجيل القراءة بواسطة التمريض',
                ]);

                $activeResidentStation->update([
                    'bp' => $validated['bp'] ?? null,
                    'temp' => $validated['temp'] ?? null,
                    'pr' => $validated['pr'] ?? null,
                    'rr' => $validated['rr'] ?? null,
                    'spo2' => $validated['spo2'] ?? null,
                    'pain_score' => $validated['pain_score'] ?? null,
                    'rbs' => $validated['rbs'] ?? null,
                    'gcs' => $validated['gcs'] ?? null,
                    'crt' => $validated['crt'] ?? null,
                    'intake_iv_fluids' => $validated['intake_iv_fluids'] ?? null,
                    'intake_oral' => $validated['intake_oral'] ?? null,
                    'intake_blood' => $validated['intake_blood'] ?? null,
                    'output_urine' => $validated['output_urine'] ?? null,
                    'output_drain' => $validated['output_drain'] ?? null,
                    'output_gtube_ng' => $validated['output_gtube_ng'] ?? null,
                    'output_vomiting' => $validated['output_vomiting'] ?? null,
                    'output_stool' => $validated['output_stool'] ?? null,
                    'fluid_balance' => $validated['fluid_balance'] ?? null,
                    'clinical_examination' => $validated['clinical_examination'] ?? null,
                ]);
            }
        }

        // ── إرسال إشعار للمقيم والجراح ──────────────────────────────────────
        $nurseName = $user?->full_name ?? $user?->name ?? 'ممرض';
        $recipients = collect();

        // 1) المقيم المرتبط بالمحطة الفعّالة
        if ($activeResidentStation && $activeResidentStation->resident?->user) {
            $recipients->push($activeResidentStation->resident->user);
        }

        // 2) إذا لم نجد مقيماً في المحطة النشطة، نبحث في محطات المقيم الأخرى
        if ($recipients->isEmpty() || ! $recipients->first()) {
            $allResidentStations = collect([$surgery->preOpResidentStation, $surgery->postOpResidentStation])
                ->filter()
                ->unique('id');
            foreach ($allResidentStations as $rs) {
                if ($rs->resident?->user) {
                    $recipients->push($rs->resident->user);
                }
            }
        }

        // 3) إذا لم نجد مقيماً في أي محطة، نرسل لجميع المستخدمين بدور مقيم
        if ($recipients->isEmpty() || ! $recipients->first()) {
            $residentUsers = \App\Models\User::role('resident')->get();
            foreach ($residentUsers as $ru) {
                $recipients->push($ru);
            }
        }

        // 3.5) إذا لم نجد، نبحث عن أطباء من نوع resident (مقيم) ونجلب حساباتهم
        if ($recipients->isEmpty() || ! $recipients->first()) {
            $residentDoctors = \App\Models\Doctor::where('type', 'resident')
                ->where('is_active', true)
                ->with('user')
                ->get();
            foreach ($residentDoctors as $doctor) {
                if ($doctor->user) {
                    $recipients->push($doctor->user);
                }
            }
        }

        // 4) الجراح / الاختصاص المسؤول عن العملية
        if ($surgery->doctor?->user) {
            $recipients->push($surgery->doctor->user);
        }

        // إرسال الإشعار لكل مستلم فريد (لا تكرار إن كان نفس الشخص)
        $recipients
            ->unique('id')
            ->each(function (User $recipient) use ($surgery, $nurseName, $changes) {
                $recipient->notify(new NursingUpdateNotification($surgery, $nurseName, $changes));
            });
        // ──────────────────────────────────────────────────────────────────────

        return redirect()->route('nursing-station.show', $surgery)
            ->with('success', 'تم حفظ بيانات محطة التمريض بنجاح');
    }

    public function complete(Surgery $surgery)
    {
        $station = $surgery->nursingStation;
        if (! $station) {
            return redirect()->back()->with('error', 'المحطة غير موجودة');
        }

        $station->markAsCompleted();

        // تحديث حالة العملية لمكتملة
        $surgery->update(['status' => 'completed']);

        return redirect()->route('nursing-station.index')
            ->with('success', 'تم إتمام محطة التمريض والعملية مكتملة');
    }

    public function storeFollowUp(Request $request, Surgery $surgery)
    {
        $currentStationName = $surgery->getCurrentStation();
        $station = ($currentStationName === 'resident_pre_op' || ! $surgery->postOpResidentStation)
            ? $surgery->preOpResidentStation
            : $surgery->postOpResidentStation;

        if (! $station) {
            return redirect()->back()->with('error', 'لا توجد محطة مقيم لتسجيل المتابعة.');
        }

        $validated = $request->validate([
            'follow_up_date' => 'required|date',
            'session' => 'required|in:morning,evening',
            'notes' => 'required|string|max:2000',
        ]);

        $user = Auth::user();
        $nurseName = $user?->full_name ?? $user?->name ?? 'ممرض';

        $station->followUps()->create([
            'surgery_id' => $surgery->id,
            'resident_station_id' => $station->id,
            'resident_id' => null,
            'resident_name' => $nurseName.' (كادر التمريض)',
            'follow_up_date' => $validated['follow_up_date'],
            'session' => $validated['session'],
            'notes' => $validated['notes'],
        ]);

        return redirect()->back()->with('success', 'تم تسجيل متابعة جديدة بنجاح بواسطة التمريض.');
    }

    /**
     * تسجيل دخول المريض الفعلي للغرفة في الطابق
     */
    public function roomCheckin(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view nursing station'))) {
            abort(403, 'غير مصرح لك بتسجيل دخول الغرفة.');
        }

        if ($surgery->room_checkin_at) {
            return redirect()->back()->with('info', 'تم تسجيل دخول المريض للغرفة مسبقاً بتاريخ '.$surgery->room_checkin_at->format('Y-m-d h:i A'));
        }

        $surgery->update([
            'room_checkin_at' => now(),
            'room_checkin_by' => $user->id,
        ]);

        if ($surgery->room) {
            $surgery->room->update(['status' => 'occupied']);
        }

        \App\Services\UserActivityLogger::log(
            action: 'surgery_room_checkin',
            category: 'nursing',
            description: "تسجيل دخول المريض {$surgery->patient?->name} للغرفة رقم {$surgery->room?->room_number} (الطابق: {$surgery->room?->floor})",
            subject: $surgery,
            isSensitive: false
        );

        $roomNum = $surgery->room?->room_number ?? 'غير محددة';

        return redirect()->back()->with('success', "تم تسجيل دخول المريض للغرفة ({$roomNum}) بنجاح وبدء احتساب الإقامة الفندقية.");
    }

    /**
     * إذن الخروج الطبي وتفريغ السرير (صلاحية الطبيب المقيم / المشرف)
     */
    public function roomCheckout(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        $isResident = $user && ($user->can('view resident station') || $user->hasRole(['resident', 'doctor', 'surgeon']));
        if (! $isAdmin && ! $isResident) {
            abort(403, 'غير مصرح لك بإصدار إذن الخروج الطبي وتفريغ الغرفة. هذا الإجراء الطبي من صلاحية الطبيب المقيم المشرف.');
        }

        if ($surgery->discharged_at) {
            return redirect()->back()->with('warning', 'المريض مخرّج نهائياً بالفعل من المستشفى.');
        }

        if ($surgery->medical_discharged_at) {
            return redirect()->back()->with('warning', 'تم منح إذن الخروج الطبي وتفريغ السرير لهذا المريض مسبقاً.');
        }

        $surgery->update([
            'medical_discharged_at' => now(),
            'medical_discharge_by' => auth()->id(),
            'medical_discharge_notes' => $request->input('discharge_notes') ?: $surgery->medical_discharge_notes,
        ]);

        if ($surgery->room) {
            $surgery->room->update(['status' => 'available']);
        }

        \App\Services\UserActivityLogger::log(
            action: 'surgery_medical_discharge',
            category: 'resident',
            description: "منح إذن الخروج الطبي للمريض {$surgery->patient?->name} من الغرفة رقم {$surgery->room?->room_number} وتفريغ السرير بواسطة الطبيب المقيم",
            subject: $surgery,
            isSensitive: false
        );

        $roomNum = $surgery->room?->room_number ?? 'غير محددة';

        return redirect()->back()->with('success', "تم منح إذن الخروج الطبي وتفريغ الغرفة ({$roomNum}) بنجاح. المريض الآن بانتظار تصفية الحساب وبراءة الذمة لدى الكاشير.");
    }
}
