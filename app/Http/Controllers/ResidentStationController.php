<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\ResidentStationFollowUp;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryTreatment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ResidentStationController extends Controller
{
    public function index(Request $request)
    {
        // قائمة الطوابق المتوفرة لفرز المرضى
        $availableFloors = Room::whereNotNull('floor')->distinct()->pluck('floor')->filter()->values();

        // فلترة المرضى حسب الطابق إن طُلبت
        $selectedFloor = $request->query('floor');
        if ($selectedFloor === 'all') {
            $selectedFloor = null;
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

        // 1. جلب العمليات التي تحتاج مرحلة pre_op (التهيئة قبل الصالة)
        $preOpQuery = Surgery::with(['patient.user', 'doctor.user', 'room', 'residentStations', 'preOpResidentStation', 'postOpResidentStation', 'operationTheaterStation'])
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
            ->whereDoesntHave('operationTheaterStation', function ($otq) {
                $otq->where('status', 'completed');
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

        // 2. جلب العمليات التي تحتاج مرحلة post_op (المتابعة بعد خروج المريض من الصالة)
        $postOpQuery = Surgery::with(['patient.user', 'doctor.user', 'room', 'residentStations', 'preOpResidentStation', 'postOpResidentStation', 'operationTheaterStation', 'anesthesiaStation'])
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
                $query->whereDoesntHave('residentStations', function ($sq) {
                    $sq->where('phase', 'post_op');
                })
                    ->orWhereHas('residentStations', function ($sq) {
                        $sq->where('phase', 'post_op')
                            ->where('status', '!=', 'completed');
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

        // 3. جلب العمليات المكتملة في الأرشيف (أتمت مرحلة ما بعد العملية أو تم تخريج المريض نهائياً)
        $completedQuery = Surgery::with(['patient.user', 'doctor.user', 'room', 'residentStations', 'preOpResidentStation', 'postOpResidentStation'])
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->whereHas('residentStations', function ($sq) {
                    $sq->where('phase', 'post_op')->where('status', 'completed');
                })
                    ->orWhereNotNull('discharged_at');
            });

        if ($selectedFloor) {
            $completedQuery->whereHas('room', fn ($rq) => $rq->where('floor', $selectedFloor));
        }
        $applySearch($completedQuery);

        $completedSurgeries = $completedQuery->orderBy('updated_at', 'desc')
            ->get();

        // 4. دمج وترتيب الحالات النشطة في قائمة موحدة واحدة (قبل الصالة، داخل الصالة، بعد الصالة)
        $activeSurgeries = $preOpSurgeries->merge($postOpSurgeries)->unique('id')->values();

        $phasePriority = function ($surgery) {
            $isPostOp = ($surgery->operationTheaterStation && $surgery->operationTheaterStation->status === 'completed')
                || ($surgery->anesthesiaStation && $surgery->anesthesiaStation->status === 'completed')
                || $surgery->status === 'completed'
                || ($surgery->residentStations && $surgery->residentStations->where('phase', 'post_op')->count() > 0);

            if ($isPostOp) {
                return 1; // بعد الصالة
            }
            if ($surgery->status === 'in_progress' || ($surgery->operationTheaterStation && $surgery->operationTheaterStation->status === 'in_progress')) {
                return 2; // داخل الصالة
            }
            if ($surgery->status === 'waiting') {
                return 3; // بانتظار الصالة
            }

            return 4; // مجدولة
        };

        $activeSurgeries = $activeSurgeries->sortBy([
            fn ($a, $b) => $phasePriority($a) <=> $phasePriority($b),
            ['scheduled_date', 'asc'],
            ['scheduled_time', 'asc'],
        ])->values();

        $roomCalendar = app(\App\Services\RoomCalendarService::class)->build($search);

        return view('surgery-stations.resident.index', compact('activeSurgeries', 'preOpSurgeries', 'postOpSurgeries', 'completedSurgeries', 'availableFloors', 'selectedFloor', 'search', 'roomCalendar'));
    }

    public function show(Surgery $surgery, Request $request)
    {
        if ($surgery->room_id && ! $surgery->room_checkin_at) {
            $surgery->update([
                'room_checkin_at' => $surgery->created_at ?? now(),
                'room_checkin_by' => auth()->id(),
            ]);
        }

        return redirect()->route('clinical-station.show', array_merge(['surgery' => $surgery->id, 'from' => 'resident'], $request->query()));
    }

    public function storeFollowUp(Request $request, Surgery $surgery)
    {
        $station = $surgery->postOpResidentStation;
        if (! $station) {
            $station = $surgery->residentStations()->where('phase', 'post_op')->first();
            if (! $station) {
                $station = $surgery->residentStations()->create([
                    'phase' => 'post_op',
                    'status' => 'in_progress',
                ]);
            }
        }

        $validated = $request->validate([
            'follow_up_date' => 'required|date',
            'session' => 'required|in:morning,evening',
            'clinical_signs' => 'nullable|array',
            'clinical_signs.*' => 'string|in:oriented,clear_chest,soft_abdomen,urine_output,yellowish_discolouration',
            'other_notes' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ]);

        $selectedSigns = $validated['clinical_signs'] ?? [];
        $otherNotes = trim($validated['other_notes'] ?? ($validated['notes'] ?? ''));

        if (empty($selectedSigns) && $otherNotes === '') {
            return redirect()->back()->with('error', 'يرجى اختيار علامة سريرية واحدة على الأقل أو كتابة ملاحظات المتابعة.');
        }

        // Build compiled notes string with Positive and Negative clinical signs
        $definitions = ResidentStationFollowUp::availableClinicalSigns();
        $allKeys = array_keys($definitions);

        $positiveSigns = array_values(array_intersect($allKeys, $selectedSigns));
        $negativeSigns = array_values(array_diff($allKeys, $selectedSigns));

        $positiveLabels = [];
        foreach ($positiveSigns as $key) {
            $positiveLabels[] = $definitions[$key]['en'].' ('.$definitions[$key]['ar'].')';
        }

        $negativeLabels = [];
        foreach ($negativeSigns as $key) {
            $negativeLabels[] = $definitions[$key]['en'].' ('.$definitions[$key]['ar'].')';
        }

        $notesSections = [];
        if (! empty($positiveLabels)) {
            $notesSections[] = '✓ Positive: '.implode(', ', $positiveLabels);
        }
        if (! empty($selectedSigns) && ! empty($negativeLabels)) {
            $notesSections[] = '✗ Negative: '.implode(', ', $negativeLabels);
        }
        if ($otherNotes !== '') {
            $notesSections[] = 'أخرى: '.$otherNotes;
        }

        $compiledNotes = implode("\n", $notesSections);

        $user = Auth::user();
        $residentId = null;
        $residentName = null;

        if ($user) {
            $residentId = $user->doctor?->id;
            $residentName = $user->full_name ?? $user->name;

            if (! $residentId) {
                $resident = Doctor::where('user_id', $user->id)->first();
                $residentId = $resident?->id;
            }
        }

        if (! $residentId && $station->resident_id) {
            $residentId = $station->resident_id;
        }

        if (! $residentName && $station->resident?->user?->full_name) {
            $residentName = $station->resident->user->full_name;
        }

        $station->followUps()->create([
            'surgery_id' => $surgery->id,
            'resident_station_id' => $station->id,
            'resident_id' => $residentId,
            'resident_name' => $residentName,
            'follow_up_date' => $validated['follow_up_date'],
            'session' => $validated['session'],
            'clinical_signs' => $selectedSigns,
            'other_notes' => $otherNotes ?: null,
            'notes' => $compiledNotes,
        ]);

        return redirect()->back()
            ->with('success', 'تم تسجيل متابعة جديدة بنجاح.');
    }

    public function update(Request $request, Surgery $surgery)
    {
        $validated = $request->validate([
            'resident_id' => 'nullable|exists:doctors,id',
            'phase' => 'required|in:pre_op,post_op',
            'chief_complaint' => 'nullable|string|max:2000',
            'history_present_illness' => 'nullable|string|max:2000',
            'past_medical_hx' => 'nullable|string|max:2000',
            'past_surgical_hx' => 'nullable|string|max:2000',
            'drug_hx' => 'nullable|string|max:2000',
            'drug_allergy' => 'nullable|string|max:2000',
            'clinical_examination' => 'nullable|string|max:2000',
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
            'review_of_other_systems' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
            'post_op_notes' => 'nullable|string|max:2000',
            'treatment_plan' => 'nullable|string|max:2000',
            'follow_up_date' => 'nullable|date',
        ]);

        $intake = ($validated['intake_iv_fluids'] ?? 0) + ($validated['intake_oral'] ?? 0) + ($validated['intake_blood'] ?? 0);
        $output = ($validated['output_urine'] ?? 0) + ($validated['output_drain'] ?? 0) + ($validated['output_gtube_ng'] ?? 0) + ($validated['output_vomiting'] ?? 0) + ($validated['output_stool'] ?? 0);

        $anyFluids = isset($validated['intake_iv_fluids']) || isset($validated['intake_oral']) || isset($validated['intake_blood']) ||
                     isset($validated['output_urine']) || isset($validated['output_drain']) || isset($validated['output_gtube_ng']) ||
                     isset($validated['output_vomiting']) || isset($validated['output_stool']);

        $validated['fluid_balance'] = $anyFluids ? ($intake - $output) : null;

        $user = Auth::user();
        $residentId = null;
        if ($user) {
            $residentId = $user->doctor?->id;
            if (! $residentId) {
                $resident = \App\Models\Doctor::where('user_id', $user->id)->first();
                $residentId = $resident?->id;
            }
        }

        if ($residentId) {
            $validated['resident_id'] = $residentId;
        }

        $station = $surgery->residentStations()->where('phase', $validated['phase'])->first();

        if (! $station) {
            $station = $surgery->residentStations()->create([
                'phase' => $validated['phase'],
                'status' => 'in_progress',
                'started_at' => now(),
            ]);
        }

        if ($station->status === 'pending') {
            $station->markAsStarted();
        }

        // التحقق من وجود قراءة جديدة للعلامات الحيوية أو الفحص السريري لحفظها في السجل الدوري
        $hasVitalsOrExam = ! empty($validated['bp']) ||
                           ! empty($validated['temp']) ||
                           ! empty($validated['pr']) ||
                           ! empty($validated['rr']) ||
                           ! empty($validated['spo2']) ||
                           ! empty($validated['clinical_examination']);

        if ($hasVitalsOrExam) {
            $isDifferent = $station->bp !== ($validated['bp'] ?? null) ||
                           $station->temp !== ($validated['temp'] ?? null) ||
                           $station->pr !== ($validated['pr'] ?? null) ||
                           $station->rr !== ($validated['rr'] ?? null) ||
                           $station->spo2 !== ($validated['spo2'] ?? null) ||
                           $station->clinical_examination !== ($validated['clinical_examination'] ?? null);

            if ($isDifferent) {
                $station->readings()->create([
                    'resident_id' => $validated['resident_id'] ?? $station->resident_id,
                    'bp' => $validated['bp'] ?? null,
                    'temp' => $validated['temp'] ?? null,
                    'pr' => $validated['pr'] ?? null,
                    'rr' => $validated['rr'] ?? null,
                    'spo2' => $validated['spo2'] ?? null,
                    'clinical_examination' => $validated['clinical_examination'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);
            }
        }

        $station->update($validated);

        return redirect()->route('resident-station.show', $surgery)
            ->with('success', 'تم حفظ بيانات محطة المقيم بنجاح');
    }

    public function complete(Surgery $surgery, Request $request)
    {
        $phase = $request->input('phase', 'pre_op');
        $station = $surgery->residentStations()->where('phase', $phase)->first();

        if (! $station) {
            return redirect()->back()->with('error', 'المحطة غير موجودة');
        }

        $station->markAsCompleted();

        // إنشاء المحطة التالية
        if ($phase === 'pre_op') {
            // بعد pre_op ننتقل لصالة العمليات
            if (! $surgery->operationTheaterStation) {
                $surgery->operationTheaterStation()->create([
                    'status' => 'pending',
                ]);
            }
            $message = 'تم إتمام مرحلة التحضير والانتقال لصالة العمليات';
        } else {
            // بعد post_op ننتقل للتمريض
            if (! $surgery->nursingStation) {
                $surgery->nursingStation()->create([
                    'status' => 'pending',
                ]);
            }
            $message = 'تم إتمام مرحلة المتابعة والانتقال لمحطة التمريض';
        }

        return redirect()->route('resident-station.index')
            ->with('success', $message);
    }

    public function administerTreatment(Request $request, SurgeryTreatment $treatment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view resident station') && ! $user->can('view nursing station')))) {
            abort(403, 'غير مصرح لك بإعطاء العلاجات السريرية');
        }

        $validated = $request->validate([
            'status' => 'required|in:administered,cancelled',
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        if ($validated['status'] === 'administered') {
            $user = Auth::user();
            $userName = $user?->full_name ?? $user?->name ?? 'ممرض';
            $treatment->logAdministration(Auth::id(), $userName, $validated['admin_notes'] ?? null);
            $actionText = 'إعطاء جرعة من';
        } else {
            $treatment->update([
                'status' => 'cancelled',
                'admin_notes' => $validated['admin_notes'] ?? null,
            ]);
            $actionText = 'إيقاف/إلغاء';
        }

        return redirect()->back()->with('success', "تم {$actionText} العلاج بنجاح.");
    }

    /**
     * إذن الخروج الطبي وتفريغ السرير بواسطة الطبيب المقيم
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
