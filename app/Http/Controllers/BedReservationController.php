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
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        $isWaitingMode = $request->boolean('room_waiting_mode');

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

        if ($insType === 'hi') {
            $copayPercentage = (float) ($patient->getCopayPercentageFor('stay') ?? 10.0);
            $patientShare = round($dailyFee * ($copayPercentage / 100.0), 2);
            $insuranceShare = max(0.0, $dailyFee - $patientShare);
        } elseif ($insType === 'moi') {
            $copayPercentage = $request->filled('copay_percentage') ? (float) $request->copay_percentage : 15.0;
            $patientShare = round($dailyFee * ($copayPercentage / 100.0), 2);
            $insuranceShare = max(0.0, $dailyFee - $patientShare);
        } else {
            $copayPercentage = 100.0;
            $patientShare = $dailyFee;
            $insuranceShare = 0.0;
        }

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
            'notes' => 'nullable|string|max:2000',
            'admission_reason' => 'nullable|string|max:2000',
        ]);

        $doctor = Doctor::findOrFail($request->doctor_id);
        $oldRoomId = $bed_reservation->room_id;
        $newRoomId = $request->room_id;

        // تحديث الحجز
        $bed_reservation->doctor_id = $doctor->id;
        $bed_reservation->department_id = $request->department_id ?: $doctor->department_id;
        $bed_reservation->scheduled_date = $request->scheduled_date;
        $bed_reservation->scheduled_time = $request->scheduled_time;
        $bed_reservation->room_id = $newRoomId;
        $bed_reservation->referring_doctor_name = $request->referring_doctor_name;
        $bed_reservation->admission_reason = $request->admission_reason;
        $bed_reservation->notes = $request->notes;

        if ($newRoomId) {
            $newRoom = Room::find($newRoomId);
            $bed_reservation->daily_fee = $newRoom ? $newRoom->daily_fee : 0;
            $bed_reservation->total_fee = $bed_reservation->daily_fee * max(1, (int) $bed_reservation->expected_days);
        }
        $bed_reservation->save();

        // تحديث العملية المرتبطة إن وجدت
        if ($bed_reservation->surgery_id && $bed_reservation->surgery) {
            $surgery = $bed_reservation->surgery;
            $surgery->doctor_id = $doctor->id;
            $surgery->scheduled_date = $request->scheduled_date;
            $surgery->scheduled_time = $request->scheduled_time;
            $surgery->room_id = $newRoomId;
            $surgery->notes = $request->notes;
            if ($request->filled('admission_reason')) {
                $surgery->admission_reason = $request->admission_reason;
            }
            $surgery->save();
        }

        // تحرير الغرفة السابقة إذا تم النقل لغرفة جديدة
        if ($oldRoomId && $oldRoomId != $newRoomId) {
            $oldRoomStillOccupied = Surgery::where('room_id', $oldRoomId)
                ->whereNull('discharged_at')
                ->whereNull('medical_discharged_at')
                ->where('status', '!=', 'cancelled')
                ->exists();

            if (! $oldRoomStillOccupied) {
                Room::where('id', $oldRoomId)->update(['status' => 'available']);
            }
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

        // إذا كان هناك مدفوعات مسددة مرتبطة بالرقود
        if ($bed_reservation->surgery_id && $bed_reservation->surgery) {
            $surgery = $bed_reservation->surgery;
            $hasPayments = $surgery->payments()->where('status', 'paid')->exists();
            if ($hasPayments) {
                return redirect()->route('bed-reservations.index')
                    ->with('error', 'لا يمكن حذف الحجز لوجود مبالغ أو أمانات مسددة في الكاشير. يمكنك إلغاء الحجز من شاشة العمليات أو تسوية حسابه.');
            }

            // تحرير الغرفة
            if ($surgery->room_id) {
                Room::where('id', $surgery->room_id)->update(['status' => 'available']);
            }

            // حذف أو إلغاء الرقود/العملية
            $surgery->delete();
        } elseif ($bed_reservation->room_id) {
            Room::where('id', $bed_reservation->room_id)->update(['status' => 'available']);
        }

        $bed_reservation->delete();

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
