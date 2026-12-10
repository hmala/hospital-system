<?php

namespace App\Http\Controllers;

use App\Events\SurgeryUpdated;
use App\Models\BedReservation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\HealthInsuranceStayTier;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\RadiologyType;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryDocumentType;
use App\Models\Visit;
use App\Observers\BedReservationObserver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BedReservationController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view bed reservations') && ! $user->can('view occupancy') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بالوصول لحجوزات الأسرّة');
        }

        $query = BedReservation::with(['patient.user', 'doctor.user', 'department', 'room', 'visit', 'surgery']);

        if (request('search')) {
            $search = request('search');
            $query->whereHas('patient.user', function ($q) use ($search) {
                $q->where('name', 'like', "%$search%");
            });
        }

        $reservations = $query->orderBy('scheduled_date', 'desc')
            ->orderBy('scheduled_time', 'desc')
            ->paginate(20);

        return view('bed_reservations.index', compact('reservations'));
    }

    /**
     * مزامنة حالة إشغال غرف الرقود مع العمليات النشطة وحجوزات الأسرة المستقلة (بنفس آلية RoomCalendarService)
     */
    private function syncBedRoomOccupancyStatuses(): void
    {
        $occupiedRoomIds = Surgery::whereNotNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at')
            ->pluck('room_id')
            ->merge(
                BedReservation::whereNotNull('room_id')
                    ->whereNull('surgery_id')
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->pluck('room_id')
            )
            ->filter()
            ->unique()
            ->values();

        if ($occupiedRoomIds->isNotEmpty()) {
            Room::whereIn('id', $occupiedRoomIds)
                ->where('status', 'available')
                ->update(['status' => 'occupied']);
        }

        // تحرير أي غرفة عالقة على occupied بدون مريض نشط فعلي (مع استثناء الصيانة)
        Room::where('room_purpose', 'beds')
            ->where('status', 'occupied')
            ->when($occupiedRoomIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $occupiedRoomIds))
            ->update(['status' => 'available']);
    }

    public function create()
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('create bed reservations') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بإنشاء حجز سرير');
        }

        $selectedPatient = null;
        $selectedPatientId = old('patient_id', request('patient_id'));
        if ($selectedPatientId) {
            $selectedPatient = Patient::with(['user', 'healthInsuranceCategory'])->find($selectedPatientId);
        }

        if ($selectedPatient) {
            $patients = collect([$selectedPatient]);
        } else {
            $patients = Patient::with(['user', 'healthInsuranceCategory'])->latest('id')->take(25)->get();
        }

        $doctors = Doctor::with(['user', 'department'])
            ->get()
            ->sortBy(fn ($d) => optional($d->user)->name);

        $departments = Department::where('is_active', true)->orderBy('name')->get();

        $this->syncBedRoomOccupancyStatuses();

        // جلب كافة غرف الإقامة الفندقية والأسرة مع تفاصيل المريض الشاغل للغرفة
        $rooms = Room::with([
            'surgeries' => function ($q) {
                $q->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                    ->whereNull('discharged_at')
                    ->whereNull('medical_discharged_at')
                    ->with('patient.user');
            },
            'bedReservations' => function ($q) {
                $q->whereIn('status', ['pending', 'confirmed'])
                    ->whereNull('surgery_id')
                    ->with('patient.user');
            },
        ])
            ->where('is_active', true)
            ->where('room_purpose', 'beds')
            ->orderBy('room_type')
            ->orderBy('room_number')
            ->get();

        $labTests = LabTest::active()->orderBy('name')->get();
        $radiologyTypes = RadiologyType::active()->orderBy('name')->get();
        $documentTypes = Schema::hasTable('surgery_document_types')
            ? SurgeryDocumentType::active()->get()
            : collect();

        return view('bed_reservations.create', compact(
            'patients',
            'doctors',
            'departments',
            'rooms',
            'labTests',
            'radiologyTypes',
            'documentTypes',
            'selectedPatient'
        ));
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('create bed reservations') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بحفظ حجز سرير');
        }

        $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'doctor_id' => 'required|exists:doctors,id',
            'referring_doctor_name' => 'nullable|string|max:255',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required',
            'department_id' => 'nullable|exists:departments,id',
            'room_id' => 'nullable|exists:rooms,id',
            'room_waiting_mode' => 'nullable|in:0,1',
            'apply_insurance' => 'nullable|in:0,1',
            'copay_percentage' => 'nullable|numeric|min:0|max:100',
            'deposit_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'admission_reason' => 'nullable|string|max:2000',
            'lab_tests' => 'nullable|array',
            'lab_tests.*' => 'exists:lab_tests,id',
            'radiology_tests' => 'nullable|array',
            'radiology_tests.*' => 'exists:radiology_types,id',
        ]);

        $patient = Patient::with('healthInsuranceCategory')->findOrFail($request->patient_id);
        $doctor = Doctor::findOrFail($request->doctor_id);
        $departmentId = $request->department_id ?: $doctor->department_id;
        $isWaitingMode = $request->boolean('room_waiting_mode') || ! $request->filled('room_id');

        $roomId = null;
        $room = null;
        $dailyFee = 0.0;

        if (! $isWaitingMode && $request->filled('room_id')) {
            $room = Room::findOrFail($request->room_id);

            $isOccupiedByActiveSurgery = Surgery::where('room_id', $room->id)
                ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                ->whereNull('discharged_at')
                ->whereNull('medical_discharged_at')
                ->exists();
            $isOccupiedByBedReservation = BedReservation::where('room_id', $room->id)
                ->whereNull('surgery_id')
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();

            if ($room->status === 'maintenance' || $isOccupiedByActiveSurgery || $isOccupiedByBedReservation) {
                return back()->withInput()->with('error', "عذراً، الغرفة ({$room->room_number}) محجوزة أو مشغولة حالياً. يرجى اختيار غرفة متاحة.");
            }

            $roomId = $room->id;
            $dailyFee = (float) $room->daily_fee;
        }

        // احتساب مسار التأمين والنسب
        $applyInsurance = $request->boolean('apply_insurance', true);
        $insType = $applyInsurance ? ($patient->insurance_type ?? 'none') : 'none';
        [$copayPercentage, $patientShare, $insuranceShare] = $this->calculateStayInitialShares(
            $patient,
            $insType,
            $dailyFee,
            $request->filled('copay_percentage') ? (float) $request->copay_percentage : null
        );

        $scheduledTimeStr = substr((string) $request->scheduled_time, 0, 5);
        $scheduledDateTime = Carbon::createFromFormat('Y-m-d H:i', $request->scheduled_date.' '.$scheduledTimeStr);

        // 1. إنشاء زيارة رسمية للمريض
        $visit = Visit::create([
            'patient_id' => $patient->id,
            'department_id' => $departmentId,
            'doctor_id' => $request->doctor_id,
            'visit_date' => $request->scheduled_date,
            'visit_time' => $scheduledTimeStr,
            'visit_type' => 'surgery',
            'chief_complaint' => $request->admission_reason ?: 'رقود سريري',
            'status' => 'pending_payment',
            'notes' => 'حجز رقود سريري'.($roomId ? " - غرفة #{$room->room_number}" : ' (وضع الانتظار)'),
        ]);

        // 2. إنشاء السجل الموحد في جدول surgeries مع وسم is_inpatient = true
        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $request->doctor_id,
            'referring_doctor_name' => $request->referring_doctor_name,
            'department_id' => $departmentId,
            'visit_id' => $visit->id,
            'room_id' => $roomId,
            'room_checkin_at' => $roomId ? now() : null,
            'room_checkin_by' => $roomId ? Auth::id() : null,
            'expected_stay_days' => 1,
            'room_fee' => $dailyFee,
            'deposit_amount' => (float) $request->input('deposit_amount', 0),
            'surgery_type' => 'رقود سريري',
            'is_inpatient' => true,
            'surgery_fee' => 0,
            'scheduled_date' => $request->scheduled_date,
            'scheduled_time' => $scheduledDateTime,
            'status' => $isWaitingMode ? 'waiting' : 'scheduled',
            'payment_status' => 'pending',
            'insurance_type' => $insType,
            'copay_percentage' => $copayPercentage,
            'admission_reason' => $request->admission_reason,
            'notes' => $request->notes,
        ]);

        // 3. معالجة المستندات والسكانر المرفوعة
        $this->processInpatientDocuments($request, $surgery);

        // 4. حفظ سجل الربط في bed_reservations
        $reservation = BedReservation::create([
            'visit_id' => $visit->id,
            'surgery_id' => $surgery->id,
            'patient_id' => $patient->id,
            'doctor_id' => $request->doctor_id,
            'referring_doctor_name' => $request->referring_doctor_name,
            'scheduled_date' => $request->scheduled_date,
            'scheduled_time' => $scheduledTimeStr,
            'expected_stay_days' => 1,
            'department_id' => $departmentId,
            'room_id' => $roomId,
            'daily_fee' => $dailyFee,
            'total_fee' => $dailyFee,
            'insurance_type' => $insType,
            'copay_percentage' => $copayPercentage,
            'patient_share' => $patientShare,
            'insurance_share' => $insuranceShare,
            'deposit_amount' => (float) $request->input('deposit_amount', 0),
            'room_waiting_mode' => $isWaitingMode,
            'notes' => $request->notes,
            'admission_reason' => $request->admission_reason,
            'status' => $isWaitingMode ? 'pending' : 'confirmed',
        ]);

        // 5. تحديث حالة الغرفة إلى مشغولة
        if ($roomId && $room) {
            $room->update(['status' => 'occupied']);
        }

        // 6. إنشاء طلبات المختبر الخاصة بالرقود في جداول المختبر (تظهر في محطة المختبر والكاشير)
        $labTestIds = (array) $request->input('lab_tests', []);
        foreach ($labTestIds as $labTestId) {
            if ($labTestId && ! $surgery->labTests()->where('lab_test_id', $labTestId)->exists()) {
                $surgery->labTests()->create([
                    'lab_test_id' => $labTestId,
                    'status' => 'pending',
                    'payment_status' => 'pending',
                ]);
            }
        }

        // 7. إنشاء طلبات الأشعة الخاصة بالرقود في جداول الأشعة (تظهر في محطة الأشعة والكاشير)
        $radiologyTypeIds = (array) $request->input('radiology_tests', []);
        foreach ($radiologyTypeIds as $radiologyTypeId) {
            if ($radiologyTypeId && ! $surgery->radiologyTests()->where('radiology_type_id', $radiologyTypeId)->exists()) {
                $surgery->radiologyTests()->create([
                    'radiology_type_id' => $radiologyTypeId,
                    'status' => 'pending',
                    'payment_status' => 'pending',
                ]);
            }
        }

        $surgery->syncPaymentStatus();

        try {
            broadcast(new SurgeryUpdated($surgery));
        } catch (\Throwable $e) {
            // لا توقف العملية في حال تعطل البث اللحظي
        }

        return redirect()->route('bed-reservations.index')
            ->with('success', "تم حجز الرقود السريري بنجاح للمريض ({$patient->user?->name}) وإدراجه في محطة التمريض والمقيم والكاشير والمختبر والأشعة.");
    }

    public function confirm(Request $request, BedReservation $reservation)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('create bed reservations') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بتأكيد حجز سرير');
        }

        $reservation->status = 'confirmed';
        $reservation->save();

        if ($reservation->room_id && $reservation->room) {
            $reservation->room->update(['status' => 'occupied']);
        }

        if ($reservation->surgery && ! $reservation->surgery->room_checkin_at) {
            $reservation->surgery->update([
                'room_checkin_at' => now(),
                'room_checkin_by' => Auth::id(),
                'status' => 'in_progress',
            ]);
        }

        return redirect()->route('bed-reservations.index')->with('success', 'تم تأكيد تسجيل دخول المريض للغرفة');
    }

    public function edit(BedReservation $bed_reservation)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('edit bed reservations') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بتعديل حجز السرير');
        }

        $reservation = $bed_reservation->load(['patient.user', 'patient.healthInsuranceCategory', 'doctor.user', 'room', 'surgery']);

        $doctors = Doctor::with(['user', 'department'])
            ->get()
            ->sortBy(fn ($d) => optional($d->user)->name);

        $departments = Department::where('is_active', true)->orderBy('name')->get();

        $this->syncBedRoomOccupancyStatuses();

        // الغرف المشغولة مع استثناء الغرفة الحالية لنفس الحجز
        $occupiedRoomIds = Surgery::whereNotNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at')
            ->when($reservation->room_id, fn ($q) => $q->where('room_id', '!=', $reservation->room_id))
            ->pluck('room_id')
            ->filter()
            ->unique()
            ->toArray();

        $activeReservationsRoomIds = BedReservation::whereNotNull('room_id')
            ->whereNull('surgery_id')
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('id', '!=', $reservation->id)
            ->pluck('room_id')
            ->filter()
            ->unique()
            ->toArray();

        $allOccupiedRoomIds = array_values(array_unique(array_merge($occupiedRoomIds, $activeReservationsRoomIds)));

        $rooms = Room::with([
            'surgeries' => function ($q) {
                $q->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                    ->whereNull('discharged_at')
                    ->whereNull('medical_discharged_at')
                    ->with('patient.user');
            },
            'bedReservations' => function ($q) use ($reservation) {
                $q->whereIn('status', ['pending', 'confirmed'])
                    ->whereNull('surgery_id')
                    ->where('id', '!=', $reservation->id)
                    ->with('patient.user');
            },
        ])
            ->where('is_active', true)
            ->orderBy('floor')
            ->orderBy('room_number')
            ->get()
            ->map(function ($room) use ($allOccupiedRoomIds, $reservation) {
                $isCurrent = ($reservation->room_id && $room->id == $reservation->room_id);
                $isBusy = ! $isCurrent && in_array($room->id, $allOccupiedRoomIds);
                $room->is_occupied_now = $isBusy;
                $room->is_current_for_reservation = $isCurrent;

                return $room;
            });

        $roomsByFloor = $rooms->groupBy(function ($item) {
            $f = $item->floor;
            if ($f === null || $f === '') {
                return 'أخرى';
            }

            return 'الطابق '.$f;
        })->sortKeys(SORT_NATURAL);

        $standardRoomPrice = HealthInsuranceStayTier::getStandardRoomPrice();

        return view('bed_reservations.edit', compact('reservation', 'doctors', 'departments', 'roomsByFloor', 'standardRoomPrice'));
    }

    /**
     * احتساب نسبة التحمل وحصة المريض والتأمين لليوم الأول للإقامة.
     */
    private function calculateStayInitialShares(Patient $patient, string $insType, float $dailyFee, ?float $overrideCopay = null): array
    {
        if ($insType === 'hi') {
            $copayPercentage = (float) ($patient->getCopayPercentageFor('stay') ?? 10.0);
            $patientShare = round($dailyFee * ($copayPercentage / 100.0), 2);
            $insuranceShare = max(0.0, $dailyFee - $patientShare);

            return [$copayPercentage, $patientShare, $insuranceShare];
        }

        if ($insType === 'moi') {
            $copayPercentage = $overrideCopay ?? 15.0;
            $patientShare = round($dailyFee * ($copayPercentage / 100.0), 2);
            $insuranceShare = max(0.0, $dailyFee - $patientShare);

            return [$copayPercentage, $patientShare, $insuranceShare];
        }

        return [100.0, $dailyFee, 0.0];
    }

    public function update(Request $request, BedReservation $bed_reservation)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('edit bed reservations') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بتعديل حجز السرير');
        }

        $request->validate([
            'doctor_id' => 'required|exists:doctors,id',
            'referring_doctor_name' => 'nullable|string|max:255',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required',
            'department_id' => 'nullable|exists:departments,id',
            'room_id' => 'nullable|exists:rooms,id',
            'room_waiting_mode' => 'nullable|in:0,1',
            'notes' => 'nullable|string|max:2000',
            'admission_reason' => 'nullable|string|max:2000',
        ]);

        $doctor = Doctor::findOrFail($request->doctor_id);
        $oldRoomId = $bed_reservation->room_id;
        $isWaitingMode = $request->boolean('room_waiting_mode') || ! $request->filled('room_id');
        $newRoomId = $isWaitingMode ? null : (int) $request->input('room_id');
        $newRoom = null;

        if ($newRoomId) {
            $newRoom = Room::findOrFail($newRoomId);
            if ((int) $oldRoomId !== $newRoomId) {
                $isOccupiedByActiveSurgery = Surgery::where('room_id', $newRoom->id)
                    ->when($bed_reservation->surgery_id, fn ($q) => $q->where('id', '!=', $bed_reservation->surgery_id))
                    ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                    ->whereNull('discharged_at')
                    ->whereNull('medical_discharged_at')
                    ->exists();
                $isOccupiedByBedReservation = BedReservation::where('room_id', $newRoom->id)
                    ->whereNull('surgery_id')
                    ->where('id', '!=', $bed_reservation->id)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->exists();

                if ($newRoom->status === 'maintenance' || $isOccupiedByActiveSurgery || $isOccupiedByBedReservation) {
                    return back()->withInput()->with('error', "عذراً، الغرفة ({$newRoom->room_number}) محجوزة أو مشغولة حالياً. يرجى اختيار غرفة متاحة.");
                }
            }
        }

        $dailyFee = $newRoom ? (float) $newRoom->daily_fee : 0.0;
        $patient = $bed_reservation->patient()->with('healthInsuranceCategory')->first();
        $insType = $bed_reservation->insurance_type ?: 'none';
        $existingCopay = $bed_reservation->copay_percentage !== null ? (float) $bed_reservation->copay_percentage : null;

        if ($patient) {
            [$copayPct, $patientShare, $insuranceShare] = $this->calculateStayInitialShares($patient, $insType, $dailyFee, $existingCopay);
        } else {
            $copayPct = $existingCopay ?? 100.0;
            $patientShare = $dailyFee;
            $insuranceShare = 0.0;
        }

        $scheduledTimeStr = substr((string) $request->scheduled_time, 0, 5);
        $scheduledDateTime = Carbon::createFromFormat('Y-m-d H:i', $request->scheduled_date.' '.$scheduledTimeStr);

        DB::transaction(function () use ($bed_reservation, $doctor, $request, $newRoomId, $isWaitingMode, $dailyFee, $copayPct, $patientShare, $insuranceShare, $scheduledTimeStr, $scheduledDateTime) {
            $bed_reservation->doctor_id = $doctor->id;
            $bed_reservation->department_id = $request->department_id ?: $doctor->department_id;
            $bed_reservation->scheduled_date = $request->scheduled_date;
            $bed_reservation->scheduled_time = $scheduledTimeStr;
            $bed_reservation->room_id = $newRoomId;
            $bed_reservation->room_waiting_mode = $isWaitingMode;
            $bed_reservation->referring_doctor_name = $request->referring_doctor_name;
            $bed_reservation->admission_reason = $request->admission_reason;
            $bed_reservation->notes = $request->notes;
            $bed_reservation->daily_fee = $dailyFee;
            $bed_reservation->total_fee = $dailyFee * max(1, (int) ($bed_reservation->expected_stay_days ?? 1));
            $bed_reservation->copay_percentage = $copayPct;
            $bed_reservation->patient_share = $patientShare;
            $bed_reservation->insurance_share = $insuranceShare;

            if (in_array($bed_reservation->status, ['pending', 'confirmed'], true)) {
                $bed_reservation->status = $newRoomId ? 'confirmed' : 'pending';
            }

            $bed_reservation->save();

            // تحديث العملية المرتبطة ومزامنة حالتها المالية والغرفة
            if ($bed_reservation->surgery_id && $bed_reservation->surgery) {
                $surgery = $bed_reservation->surgery;
                $surgery->doctor_id = $doctor->id;
                $surgery->department_id = $bed_reservation->department_id;
                $surgery->referring_doctor_name = $request->referring_doctor_name;
                $surgery->scheduled_date = $request->scheduled_date;
                $surgery->scheduled_time = $scheduledDateTime;
                $surgery->room_id = $newRoomId;
                $surgery->room_fee = $dailyFee;
                $surgery->notes = $request->notes;

                if ($request->filled('admission_reason')) {
                    $surgery->admission_reason = $request->admission_reason;
                }

                if ($newRoomId) {
                    $surgery->room_checkin_at = $surgery->room_checkin_at ?: now();
                    $surgery->room_checkin_by = $surgery->room_checkin_by ?: Auth::id();
                    if ($surgery->status === 'waiting') {
                        $surgery->status = 'scheduled';
                    }
                } else {
                    $surgery->room_checkin_at = null;
                    $surgery->room_checkin_by = null;
                    if ($surgery->status === 'scheduled') {
                        $surgery->status = 'waiting';
                    }
                }

                $surgery->save();
                $surgery->syncPaymentStatus();
            }
        });

        $this->syncBedRoomOccupancyStatuses();
        if ($oldRoomId) {
            BedReservationObserver::syncRoomStatus((int) $oldRoomId);
        }
        if ($newRoomId) {
            BedReservationObserver::syncRoomStatus((int) $newRoomId);
        }

        return redirect()->route('bed-reservations.index')->with('success', 'تم تحديث بيانات حجز الرقود السريري بنجاح');
    }

    public function destroy(BedReservation $bed_reservation)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('delete bed reservations') && ! $user->can('manage rooms')))) {
            abort(403, 'غير مصرح لك بحذف أو إلغاء حجز السرير');
        }

        // التحقق من وجود مدفوعات فعالة أو بنود مسددة مرتبطة بالرقود بدون الاعتماد على عمود غير موجود
        if ($bed_reservation->surgery_id && $bed_reservation->surgery) {
            $surgery = $bed_reservation->surgery;
            $hasPayments = $surgery->payments()
                ->whereNull('voided_at')
                ->where(function ($q) {
                    $q->where('amount', '>', 0)
                        ->orWhere(function ($insQ) {
                            $insQ->whereNotNull('paid_at')
                                ->where(function ($subQ) {
                                    $subQ->where('insurance_share', '>', 0)
                                        ->orWhere('total_amount', '>', 0);
                                });
                        });
                })
                ->exists()
                || (float) ($surgery->surgery_fee_paid_amount ?? 0) > 0
                || (float) ($surgery->room_fee_paid_amount ?? 0) > 0
                || $surgery->labTests()->where('payment_status', 'paid')->exists()
                || $surgery->radiologyTests()->where('payment_status', 'paid')->exists()
                || $surgery->extraServices()->where('payment_status', 'paid')->exists()
                || $surgery->consultations()->where('payment_status', 'paid')->exists();

            if ($hasPayments) {
                return redirect()->route('bed-reservations.index')
                    ->with('error', 'لا يمكن حذف الحجز لوجود مبالغ أو أمانات مسددة في الكاشير. يمكنك إلغاء الحجز من شاشة العمليات أو تسوية حسابه.');
            }
        }

        $roomIdToSync = $bed_reservation->surgery?->room_id ?: $bed_reservation->room_id;

        DB::transaction(function () use ($bed_reservation) {
            $surgery = $bed_reservation->surgery_id ? $bed_reservation->surgery : null;
            $visit = $surgery?->visit ?? $bed_reservation->visit;

            $bed_reservation->delete();

            if ($surgery) {
                $surgery->labTests()->delete();
                $surgery->radiologyTests()->delete();
                $surgery->consultations()->delete();
                $surgery->documents()->delete();
                $surgery->delete();
            }

            if ($visit
                && $visit->visit_type === 'surgery'
                && ! Surgery::where('visit_id', $visit->id)->exists()
                && ! BedReservation::where('visit_id', $visit->id)->exists()
                && ! $visit->requests()->exists()
                && ! $visit->extraServices()->exists()
            ) {
                $visit->delete();
            }
        });

        $this->syncBedRoomOccupancyStatuses();
        if ($roomIdToSync) {
            BedReservationObserver::syncRoomStatus((int) $roomIdToSync);
        }

        return redirect()->route('bed-reservations.index')->with('success', 'تم حذف حجز السرير وتحرير الغرفة بنجاح');
    }

    private function processInpatientDocuments(Request $request, Surgery $surgery): void
    {
        $documentsInput = $request->input('surgery_documents', []);
        $documentsFiles = $request->file('surgery_documents', []);

        if (! is_array($documentsInput)) {
            $documentsInput = [];
        }

        foreach ($documentsInput as $index => $docData) {
            $hasUploadedFile = isset($documentsFiles[$index]['file']) && $documentsFiles[$index]['file']->isValid();
            $scannedBase64 = $docData['scanned_data'] ?? null;

            if (! $hasUploadedFile && empty($scannedBase64)) {
                continue;
            }

            $typeId = ! empty($docData['document_type_id']) ? (int) $docData['document_type_id'] : null;
            $docType = $typeId ? SurgeryDocumentType::find($typeId) : null;
            $typeName = $docType?->name ?? ($docData['document_type_name'] ?? null);
            $title = ! empty($docData['title']) ? trim($docData['title']) : ($typeName ?: 'مستند رقود سريري');

            $path = null;
            $fileName = null;
            $fileType = null;
            $fileSize = null;

            if ($hasUploadedFile) {
                $file = $documentsFiles[$index]['file'];
                $path = $file->store('surgery_documents/'.$surgery->id, 'public');
                $fileName = $file->getClientOriginalName();
                $fileType = $file->getClientMimeType();
                $fileSize = $file->getSize();
            } elseif (! empty($scannedBase64)) {
                $base64Data = $scannedBase64;
                if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $typeMatches)) {
                    $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
                    $ext = strtolower($typeMatches[1]);
                } else {
                    $ext = 'jpg';
                }

                $decoded = base64_decode($base64Data);
                if ($decoded !== false) {
                    $storedName = 'inpatient_scan_'.time().'_'.uniqid().'.'.$ext;
                    $relativePath = 'surgery_documents/'.$surgery->id.'/'.$storedName;
                    Storage::disk('public')->put($relativePath, $decoded);
                    $path = $relativePath;
                    $fileName = $storedName;
                    $fileType = 'image/'.($ext === 'jpg' ? 'jpeg' : $ext);
                    $fileSize = strlen($decoded);
                }
            }

            if ($path) {
                $surgery->documents()->create([
                    'patient_id' => $surgery->patient_id,
                    'surgery_document_type_id' => $typeId,
                    'document_type_name' => $typeName,
                    'title' => $title,
                    'file_path' => $path,
                    'file_name' => $fileName,
                    'file_type' => $fileType,
                    'file_size' => $fileSize,
                    'notes' => $docData['notes'] ?? null,
                    'uploaded_by' => Auth::id(),
                ]);

                if ($surgery->patient_id) {
                    PatientDocument::create([
                        'patient_id' => $surgery->patient_id,
                        'title' => 'مستند رقود #'.$surgery->id.': '.$title,
                        'category' => 'surgery_consent',
                        'file_path' => $path,
                        'file_type' => $fileType,
                        'file_size' => $fileSize,
                        'notes' => 'مرفق من حجز الرقود السريري #'.$surgery->id.' ('.$title.')',
                        'uploaded_by' => Auth::id(),
                    ]);
                }
            }
        }
    }
}
