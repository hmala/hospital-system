<?php

namespace App\Http\Controllers;

use App\Events\SurgeryLabTestUpdated;
use App\Models\LabResult;
use App\Models\LabTest;
use App\Models\RadiologyType;
use App\Models\Request as MedicalRequest;
use App\Models\Surgery;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class StaffRequestController extends Controller
{
    /**
     * تحديد حالة نتيجة التحليل (طبيعي، مرتفع، منخفض)
     */
    private function determineResultStatus($value, $testName): string
    {
        if (! $value) {
            return 'normal';
        }

        $testName = strtolower($testName);
        $value = floatval($value);

        if (strpos($testName, 'سكر') !== false || strpos($testName, 'glucose') !== false) {
            if ($value < 70) {
                return 'low';
            }
            if ($value > 140) {
                return 'high';
            }
        } elseif (strpos($testName, 'ضغط') !== false || strpos($testName, 'pressure') !== false) {
            if ($value > 140) {
                return 'high';
            }
        } elseif (strpos($testName, 'كوليسترول') !== false || strpos($testName, 'cholesterol') !== false) {
            if ($value > 200) {
                return 'high';
            }
        }

        return 'normal';
    }

    public function index($type = null)
    {
        $user = Auth::user();

        // إعادة التوجيه للصفحات الجديدة المخصصة
        if ($user->hasRole('lab_staff') && ! $user->hasRole('admin')) {
            return redirect()->route('lab.index');
        }
        if ($user->hasAnyRole(['radiology_staff', 'radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general']) && ! $user->hasRole('admin')) {
            return redirect()->route('radiology-staff.index');
        }

        // تحديد نوع الطلبات حسب دور المستخدم
        $allowedTypes = [];
        if ($user->hasRole('lab_staff')) {
            $allowedTypes[] = 'lab';
            $allowedTypes[] = 'blood_bank';
        }
        if ($user->hasRole('radiology_staff') || $user->hasAnyRole(['radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general'])) {
            $allowedTypes[] = 'radiology';
        }
        if ($user->hasRole('pharmacy_staff')) {
            $allowedTypes[] = 'pharmacy';
        }
        if ($user->hasRole('emergency_staff')) {
            $allowedTypes[] = 'nursing';
        }

        // السماح للموظفين الآخرين والإداريين برؤية جميع الأنواع بما في ذلك مصرف الدم والتمريض
        if ($user->hasRole('admin') || $user->can('view medical requests') || $user->hasRole(['receptionist', 'doctor', 'inquiry_staff', 'staff'])) {
            $allowedTypes = ['lab', 'radiology', 'pharmacy', 'blood_bank', 'nursing'];
        }

        if (empty($allowedTypes)) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة');
        }

        // فلترة الطلبات حسب النوع المسموح (تشمل مصرف الدم القديم في حالة lab.details.blood_bank)
        $query = MedicalRequest::with(['visit.patient.user', 'visit.doctor.user'])
            ->where(function ($q) use ($allowedTypes) {
                $q->whereIn('type', $allowedTypes);

                if (in_array('lab', $allowedTypes)) {
                    $q->orWhere(function ($inner) {
                        $inner->where('type', 'lab')
                            ->whereJsonContains('details->blood_bank', true);
                    });
                }
            })
            ->whereIn('status', ['pending_service_selection', 'pending', 'in_progress', 'completed']);

        // فلترة حسب النوع المحدد في URL
        if ($type && in_array($type, $allowedTypes)) {
            if ($type === 'lab') {
                // لعرض تحاليل + طلبات مصرف الدم ضمن نفس تبويب المختبر عند اختيار lab
                $query->where(function ($q) {
                    $q->whereIn('type', ['lab', 'blood_bank'])
                        ->orWhere(function ($inner) {
                            $inner->where('type', 'lab')
                                ->whereJsonContains('details->blood_bank', true);
                        });
                });
            } elseif ($type === 'blood_bank') {
                // عرض طلبات مصرف الدم المخصصة
                $query->where('type', 'blood_bank');
            } else {
                $query->where('type', $type);
            }
        }

        $requests = $query->orderBy('created_at', 'desc')->paginate(15);

        // إضافة طلبات الطوارئ إذا كان المستخدم مختبراً أو موظف أشعة أو أدمن
        $emergencyLabRequests = collect();
        $emergencyRadiologyRequests = collect();

        if ($user->hasRole('lab_staff') || $user->hasAnyRole(['admin'])) {
            // show pending, in progress, and completed so that rows remain after completion
            $emergencyLabRequests = \App\Models\EmergencyLabRequest::with(['emergency', 'patient.user', 'labTests.references'])
                ->whereIn('status', ['pending', 'in_progress', 'completed'])
                ->orderByRaw("CASE WHEN priority = 'critical' THEN 1 WHEN priority = 'urgent' THEN 2 ELSE 3 END")
                ->orderBy('requested_at', 'asc')
                ->get();
        }

        if ($user->hasRole('radiology_staff') || $user->hasAnyRole(['radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general', 'admin'])) {
            $emergencyRadiologyRequests = \App\Models\EmergencyRadiologyRequest::with(['emergency', 'patient.user', 'radiologyTypes'])
                ->whereIn('status', ['pending', 'in_progress', 'completed'])
                ->orderByRaw("CASE WHEN priority = 'critical' THEN 1 WHEN priority = 'urgent' THEN 2 ELSE 3 END")
                ->orderBy('requested_at', 'asc')
                ->get();
        }

        return view('staff.requests.index', compact('requests', 'allowedTypes', 'type', 'emergencyLabRequests', 'emergencyRadiologyRequests'));
    }

    /**
     * طباعة نتائج طلب تحاليل من الطوارئ
     */
    public function printEmergencyLab(\App\Models\EmergencyLabRequest $emergencyLab)
    {
        $user = Auth::user();
        if (! $user->hasAnyRole(['lab_staff', 'admin', 'doctor', 'nurse', 'emergency_staff']) && ! $user->can('view emergencies') && ! $user->can('view lab tests')) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }
        $emergencyLab->load([
            'emergency.doctor.user',
            'emergency.patient.user',
            'patient.user',
            'labTests.references',
            'labTests.subTests',
            'requestTests.labTest.references',
            'requestTests.labTest.subTests',
            'performedByUser',
            'verifiedByUser',
        ]);

        return view('staff.requests.emergency-lab-print', compact('emergencyLab'));
    }

    public function show(MedicalRequest $request)
    {
        $user = auth()->user();

        // التحقق من صلاحية المستخدم لعرض هذا النوع من الطلبات
        $allowedTypes = [];
        if ($user->hasRole('lab_staff')) {
            $allowedTypes[] = 'lab';
            $allowedTypes[] = 'blood_bank';
        }
        if ($user->hasRole('radiology_staff') || $user->hasAnyRole(['radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general'])) {
            $allowedTypes[] = 'radiology';
        }
        if ($user->hasRole('pharmacy_staff')) {
            $allowedTypes[] = 'pharmacy';
        }
        if ($user->hasRole('emergency_staff')) {
            $allowedTypes[] = 'nursing';
        }

        // admin يستطيع رؤية كل شيء
        if ($user->hasRole(['admin', 'receptionist', 'doctor'])) {
            $allowedTypes = ['lab', 'radiology', 'pharmacy', 'blood_bank', 'nursing'];
        }

        if (! in_array($request->type, $allowedTypes)) {
            abort(403, 'غير مصرح لك بعرض هذا الطلب');
        }

        $request->load(['visit.patient.user', 'visit.doctor.user']);

        $bloodBankRequest = null;
        // شرط واضح: فقط عندما type= blood_bank نعتبر الطلب مصارف دم
        $isBloodBankRequest = $request->type === 'blood_bank';

        if ($isBloodBankRequest) {
            $bloodBankRequest = \App\Models\BloodBankRequest::where('request_id', $request->id)->first();
        }

        // استخراج النتائج المحفوظة سابقاً
        $savedTestResults = [];
        $savedNotes = '';
        if ($request->result) {
            $resultData = is_string($request->result) ? json_decode($request->result, true) : $request->result;
            if (is_array($resultData)) {
                $savedTestResults = $resultData['test_results'] ?? [];
                $savedNotes = $resultData['notes'] ?? '';
            }
        }

        if (in_array($request->type, ['lab', 'blood_bank'])) {
            return view('staff.requests.show-lab', compact('request', 'savedTestResults', 'savedNotes', 'bloodBankRequest'));
        }

        if ($request->type === 'radiology') {
            return view('staff.requests.show-radiology', compact('request', 'savedTestResults', 'savedNotes', 'bloodBankRequest'));
        }

        return view('staff.requests.show', compact('request', 'savedTestResults', 'savedNotes', 'bloodBankRequest'));
    }

    public function update(HttpRequest $httpRequest, MedicalRequest $request)
    {
        Log::info('دخول دالة update', [
            'request_id' => $request->id,
            'request_type' => $request->type,
            'visit_id' => $request->visit_id,
            'has_tests' => $httpRequest->has('tests'),
            'has_test_results' => $httpRequest->has('test_results'),
        ]);

        // تحميل النموذج مع العلاقات
        $request->load(['visit']);

        // 1. حفظ اختيار الخدمات (للطلبات pending_service_selection)
        if ($request->status === 'pending_service_selection' && ($httpRequest->has('lab_test_ids') || $httpRequest->has('package_id'))) {
            $details = $request->details ?? [];
            if (is_string($details)) {
                $details = json_decode($details, true) ?? [];
            }
            if (! is_array($details)) {
                $details = [];
            }
            // دعم اختيار باقة: إذا استلمنا package_id نترجمها إلى lab_test_ids ونحفظ بيانات الباقة وسعرها
            if ($httpRequest->has('package_id') && $httpRequest->package_id) {
                $packageId = $httpRequest->package_id;
                $details['package_id'] = $packageId;
                try {
                    $package = \App\Models\Package::find($packageId);
                    $packageTests = $package ? $package->labTests()->pluck('lab_tests.id')->toArray() : [];
                    if ($package) {
                        $details['package_name'] = $package->name;
                        $details['package_price'] = (float) $package->price;
                        $details['package_test_ids'] = $packageTests;
                        $request->total_amount = (float) $package->price;
                    }
                } catch (\Exception $e) {
                    $packageTests = [];
                }
                $details['lab_test_ids'] = $packageTests;
                $details['package_expanded_at'] = now()->toDateTimeString();
            } else {
                $details['lab_test_ids'] = $httpRequest->lab_test_ids;
            }
            $details['services_selected'] = true;
            $details['services_selected_at'] = now()->toDateTimeString();
            $details['services_selected_by'] = auth()->id();
            $details['service_selection_type'] = $httpRequest->service_selection_type ?? ($httpRequest->package_id ? 'package' : 'general');

            $request->details = $details;
            $request->status = 'pending';
            $request->payment_status = 'pending';
            $request->save();

            // تحديث حالة الزيارة
            $request->visit->status = 'pending_payment';
            $request->visit->save();

            // تسجيل استخدام التحاليل المختارة
            if (! empty($details['lab_test_ids'])) {
                foreach ($details['lab_test_ids'] as $labTestId) {
                    \App\Models\UserLabTestStat::recordUsage(auth()->id(), (int) $labTestId);
                }
            }

            Log::info('تم تحديد الخدمات المطلوبة (مختبر)', [
                'request_id' => $request->id,
                'lab_test_ids' => $httpRequest->lab_test_ids,
                'selected_by' => auth()->user()->name,
            ]);

            return redirect()
                ->route('staff.requests.index', ['type' => $request->type])
                ->with('success', 'تم تحديد التحاليل المطلوبة بنجاح. الطلب الآن بانتظار الدفع عند الكاشير.');
        }

        // حفظ بيانات مصرف الدم
        $isBloodBankRequest = $request->type === 'blood_bank';
        if (! $isBloodBankRequest) {
            $details = $request->details;
            if (is_string($details)) {
                $details = json_decode($details, true) ?: [];
            }
            $isBloodBankRequest = data_get($details, 'blood_bank', false) === true;
        }

        if ($isBloodBankRequest) {
            $httpRequest->validate([
                'room_no' => 'nullable|string|max:100',
                'donor_group' => 'nullable|string|max:50',
                'patient_group' => 'nullable|string|max:50',
                'donor_weight' => 'nullable|numeric|min:0',
                'recipient_weight' => 'nullable|numeric|min:0',
                'at_room_temp' => 'nullable|string|max:50',
                'bovine_albumin' => 'nullable|string|max:50',
                'anti_human_globulin' => 'nullable|string|max:50',
                'compatibility' => 'nullable|string|max:50',
                'bottle_no' => 'nullable|string|max:50',
                'operative_date' => 'nullable|date',
                'exp_date' => 'nullable|date',
                'doctor_in_charge' => 'nullable|string|max:100',
                'total_amount' => 'nullable|numeric|min:0',
            ]);

            $bloodBankDetails = [
                'room_no' => $httpRequest->room_no,
                'donor_group' => $httpRequest->donor_group,
                'patient_group' => $httpRequest->patient_group,
                'donor_weight' => $httpRequest->donor_weight,
                'recipient_weight' => $httpRequest->recipient_weight,
                'at_room_temp' => $httpRequest->at_room_temp,
                'bovine_albumin' => $httpRequest->bovine_albumin,
                'anti_human_globulin' => $httpRequest->anti_human_globulin,
                'compatibility' => $httpRequest->compatibility,
                'bottle_no' => $httpRequest->bottle_no,
                'operative_date' => $httpRequest->operative_date,
                'exp_date' => $httpRequest->exp_date,
                'doctor_in_charge' => $httpRequest->doctor_in_charge,
                'total_amount' => $httpRequest->total_amount ?? 0,
                'notes' => $httpRequest->notes ?? null,
            ];

            $visit = $request->visit;
            $bloodBankRequest = \App\Models\BloodBankRequest::updateOrCreate(
                ['request_id' => $request->id],
                array_merge($bloodBankDetails, [
                    'visit_id' => $request->visit_id ?? ($visit?->id),
                    'patient_id' => $request->patient_id ?? ($visit?->patient_id),
                    'department_id' => $request->department_id ?? ($visit?->department_id),
                    'doctor_id' => $request->doctor_id ?? ($visit?->doctor_id),
                    'status' => $httpRequest->status ?? ($request->status === 'pending' ? 'in_progress' : $request->status),
                ])
            );

            if ($request->status === 'pending' || $request->status === 'pending_service_selection') {
                $request->status = 'in_progress';
            } else {
                $request->status = $httpRequest->status ?? $request->status;
            }

            $request->payment_status = 'pending';
            $request->save();

            return redirect()->route('staff.requests.show', $request)
                ->with('success', 'تم حفظ بيانات مصرف الدم بنجاح');
        }

        // حفظ اختيار خدمات الأشعة (للطلبات pending_service_selection)
        if ($request->status === 'pending_service_selection' && $httpRequest->has('radiology_type_ids')) {
            $details = $request->details ?? [];
            if (is_string($details)) {
                $details = json_decode($details, true) ?? [];
            }
            if (! is_array($details)) {
                $details = [];
            }

            $details['radiology_type_ids'] = $httpRequest->radiology_type_ids;
            $details['services_selected'] = true;
            $details['services_selected_at'] = now()->toDateTimeString();
            $details['services_selected_by'] = auth()->id();

            $request->details = $details;
            $request->status = 'pending';
            $request->payment_status = 'pending';
            $request->save();

            // تحديث حالة الزيارة
            $request->visit->status = 'pending_payment';
            $request->visit->save();

            Log::info('تم تحديد الخدمات المطلوبة (أشعة)', [
                'request_id' => $request->id,
                'radiology_type_ids' => $httpRequest->radiology_type_ids,
                'selected_by' => auth()->user()->name,
            ]);

            return redirect()
                ->route('staff.requests.index', ['type' => $request->type])
                ->with('success', 'تم تحديد أنواع الأشعة المطلوبة بنجاح. الطلب الآن بانتظار الدفع عند الكاشير.');
        }

        // 2. حفظ التحاليل المختارة (من المودال - للطلبات القديمة)
        if ($httpRequest->has('tests') && is_array($httpRequest->tests)) {
            // تحويل details إلى array إذا كان string
            $details = $request->details ?? [];
            if (is_string($details)) {
                $details = json_decode($details, true) ?? [];
            }
            if (! is_array($details)) {
                $details = [];
            }

            $details['tests'] = $httpRequest->tests;
            $request->details = $details;
            $request->status = 'in_progress';
            $request->save();

            Log::info('تم حفظ التحاليل المختارة', [
                'request_id' => $request->id,
                'tests_count' => count($httpRequest->tests),
                'tests' => $httpRequest->tests,
            ]);

            return redirect()
                ->route('staff.requests.show', $request)
                ->with('success', 'تم حفظ التحاليل المختارة بنجاح. يمكنك الآن إدخال النتائج.');
        }

        // 2. حفظ نتائج التحاليل (في جدول lab_results)
        if ($httpRequest->has('test_results') && is_array($httpRequest->test_results)) {
            $savedResults = 0;
            $errors = [];

            Log::info('بدء حفظ نتائج التحاليل', [
                'request_id' => $request->id,
                'test_results_count' => count($httpRequest->test_results),
                'visit_id' => $request->visit_id,
            ]);

            // حذف النتائج السابقة لهذا الطلب
            LabResult::where('request_id', $request->id)->delete();

            $details = $request->details ?? [];
            if (is_string($details)) {
                $details = json_decode($details, true) ?? [];
            }
            if (! is_array($details)) {
                $details = [];
            }

            $sourceType = 'general';
            $packageId = null;
            if (! empty($details['package_id'])) {
                $sourceType = 'package';
                $packageId = $details['package_id'];
            }

            foreach ($httpRequest->test_results as $key => $data) {
                if (! empty($data['value'])) {
                    try {
                        $testName = $data['test_name'] ?? $key;
                        $parentTestName = $data['parent_test_name'] ?? null;
                        $subTestId = $data['sub_test_id'] ?? null;
                        $labTestId = $data['lab_test_id'] ?? null;
                        $unit = $data['unit'] ?? '';
                        $refRange = $data['reference_range'] ?? ((new LabResult)->getReferenceRange($testName));
                        $status = (new LabResult)->determineStatus($data['value'], $testName, $refRange);
                        if (! empty($data['status']) && in_array($data['status'], ['high', 'low', 'abnormal', 'positive'])) {
                            $status = $data['status'];
                        }

                        if (! $labTestId && $parentTestName) {
                            $parentTest = \App\Models\LabTest::where('name', $parentTestName)->first();
                            $labTestId = $parentTest?->id;
                        } elseif (! $labTestId) {
                            if (isset($details['lab_test_ids'][$testName])) {
                                $labTestId = $details['lab_test_ids'][$testName];
                            } else {
                                $directTest = \App\Models\LabTest::where('name', $testName)->first();
                                $labTestId = $directTest?->id;
                            }
                        }

                        $labResult = LabResult::create([
                            'visit_id' => $request->visit_id,
                            'request_id' => $request->id,
                            'test_name' => $testName,
                            'parent_test_name' => $parentTestName,
                            'value' => $data['value'],
                            'unit' => $unit,
                            'status' => $status,
                            'reference_range' => $refRange,
                            'notes' => $data['notes'] ?? null,
                            'source_type' => $sourceType,
                            'package_id' => $packageId,
                            'lab_test_id' => $labTestId,
                            'sub_test_id' => $subTestId,
                        ]);

                        Log::info("تم حفظ نتيجة التحليل: {$testName}", [
                            'lab_result_id' => $labResult->id,
                        ]);

                        $savedResults++;
                    } catch (\Exception $e) {
                        Log::error("خطأ في حفظ نتيجة التحليل: {$testName}", [
                            'error' => $e->getMessage(),
                        ]);
                        $errors[] = "خطأ في حفظ {$testName}: ".$e->getMessage();
                    }
                }
            }

            // تحديث حالة الطلب
            $request->status = 'completed';
            $request->result = json_encode([
                'test_results' => $httpRequest->test_results,
                'notes' => $httpRequest->result_notes ?? '',
            ]);
            $request->save();

            // إعادة تحميل العلاقة للحصول على آخر البيانات
            $request->refresh();
            $request->load('visit');

            // تحديث حالة الزيارة إلى completed فقط للزيارات المباشرة للمختبر التي ليس لها طبيب استشاري
            $isDoctorVisit = $request->visit && (! empty($request->visit->doctor_id) || ! empty($request->visit->appointment_id) || $request->visit->visit_type === 'checkup');
            if ($request->visit && ! $isDoctorVisit) {
                $allRequestsCompleted = $request->visit->requests()
                    ->where('id', '!=', $request->id)
                    ->where('status', '!=', 'completed')
                    ->count() === 0;

                if ($allRequestsCompleted) {
                    $request->visit->status = 'completed';
                    $request->visit->save();
                    Log::info('تم تحديث حالة الزيارة المباشرة إلى completed', [
                        'visit_id' => $request->visit->id,
                    ]);
                } else {
                    Log::info('لا تزال هناك طلبات غير مكتملة', [
                        'visit_id' => $request->visit->id,
                        'pending_requests' => $request->visit->requests()->where('status', '!=', 'completed')->pluck('id')->toArray(),
                    ]);
                }
            }

            $message = "تم حفظ {$savedResults} نتيجة تحليل بنجاح في قاعدة البيانات";
            if (! empty($errors)) {
                $message .= ' مع بعض الأخطاء';
            }

            return redirect()
                ->route('staff.requests.show', $request)
                ->with('success', $message)
                ->with('lab_results_errors', $errors);
        }

        // 3. تحديث حالة الطلب فقط
        $updateData = [
            'status' => $httpRequest->status ?? 'completed',
        ];

        Log::info('بيانات التحديث المعدة', [
            'update_data' => $updateData,
            'http_request_status' => $httpRequest->status ?? 'null',
            'current_request_status' => $request->status ?? 'null',
        ]);

        // التحقق من البيانات المرسلة بشكل مفصل

        // ...existing code...

        $request->update($updateData);

        // إضافة لوج للتحقق من تحديث الطلب
        Log::info('بعد تحديث الطلب', [
            'updated_request_id' => $request->id,
            'updated_status' => $request->status ?? 'null',
            'updated_type' => $request->type ?? 'null',
            'updated_result' => $request->result ?? 'null',
            'update_data_used' => $updateData,
            'update_result' => $request->wasChanged() ? 'changed' : 'not changed',
            'changed_fields' => $request->getChanges(),
        ]);

        return redirect()->back()->with('success', 'تم تحديث حالة الطلب بنجاح');
    }

    // إنشاء زيارة مختبرية مباشرة
    public function createLabVisit()
    {
        $user = Auth::user();

        // تسجيل دور المستخدم للتشخيص
        \Log::info('محاولة الوصول لإنشاء زيارة مختبرية', [
            'user_id' => $user->id,
            'user_role' => $user->role,
            'user_name' => $user->name,
        ]);

        // التحقق من الصلاحية (موظف استقبال أو أدمن أو موظف مختبر أو أي موظف)
        if (! $user->hasRole(['admin', 'receptionist', 'lab_staff', 'radiology_staff', 'pharmacy_staff', 'doctor'])) {
            \Log::warning('تم رفض الوصول لإنشاء زيارة مختبرية', [
                'user_id' => $user->id,
                'roles' => $user->roles->pluck('name')->toArray(),
            ]);
            abort(403, 'غير مصرح لك بإنشاء زيارات مختبرية');
        }

        $patients = \App\Models\Patient::with('user')->whereHas('user')->get();
        $departments = \App\Models\Department::orderBy('name')->get();

        return view('staff.lab-visits.create', compact('patients', 'departments'));
    }

    public function storeLabVisit(HttpRequest $request)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'receptionist', 'lab_staff', 'radiology_staff', 'pharmacy_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بإنشاء زيارات مختبرية');
        }

        $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'department_id' => 'required|exists:departments,id',
            'visit_date' => 'required|date|after_or_equal:today',
            'visit_time' => 'required|date_format:H:i',
            'chief_complaint' => 'required|string|max:500',
        ]);

        // إنشاء الزيارة المخبرية
        $visit = \App\Models\Visit::create([
            'patient_id' => $request->patient_id,
            'department_id' => $request->department_id,
            'visit_date' => $request->visit_date,
            'visit_time' => $request->visit_time,
            'visit_type' => 'lab',
            'chief_complaint' => $request->chief_complaint,
            'status' => 'in_progress',
            'notes' => 'زيارة مختبرية مباشرة - '.now()->format('Y-m-d H:i:s'),
        ]);

        // إنشاء طلب مختبر فارغ (سيتم تحديد التحاليل في المختبر)
        $labRequest = \App\Models\Request::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'طلب تحاليل مختبرية - سيتم تحديد التحاليل في المختبر',
            'status' => 'pending',
            'details' => [
                'direct_lab_visit' => true,
                'tests_to_be_selected' => true,
                'priority' => 'normal',
            ],
        ]);

        return redirect()->route('doctor.visits.index')
            ->with('success', 'تم إنشاء الزيارة المخبرية بنجاح. سيتم تحديد التحاليل في المختبر.');
    }

    /**
     * إضافة تحاليل إضافية — ينشئ طلب مختبر جديد على نفس الزيارة
     */
    public function appendLabTests(HttpRequest $httpRequest, MedicalRequest $request)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['admin', 'receptionist', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بإضافة تحاليل');
        }

        $httpRequest->validate([
            'extra_lab_test_ids' => 'nullable|array',
            'extra_lab_test_ids.*' => 'integer|exists:lab_tests,id',
            'package_id' => 'nullable|integer|exists:packages,id',
        ]);

        $extraTestIds = array_map('intval', $httpRequest->extra_lab_test_ids ?? []);

        $package = null;
        if ($httpRequest->filled('package_id')) {
            $package = \App\Models\Package::find($httpRequest->package_id);
            if ($package) {
                $pkgTestIds = $package->labTests()->pluck('lab_tests.id')->toArray();
                $extraTestIds = array_values(array_unique(array_merge($extraTestIds, $pkgTestIds)));
            }
        }

        if (empty($extraTestIds)) {
            return redirect()->back()->with('error', 'يرجى اختيار تحليل واحد على الأقل أو باقة طبية.');
        }

        $details = $request->details;
        if (is_string($details)) {
            $details = json_decode($details, true) ?? [];
        }
        if (! is_array($details)) {
            $details = [];
        }

        if ($package) {
            $details['package_id'] = $package->id;
            $details['package_name'] = $package->name;
            $details['package_price'] = $package->price;
            $details['service_selection_type'] = 'package';
        }

        // إذا الطلب الحالي لم يدفع بعد، أضف التحاليل داخل نفس الطلب
        if ($request->payment_status !== 'paid') {
            $existingIds = array_map('intval', $details['lab_test_ids'] ?? []);
            $details['lab_test_ids'] = array_values(array_unique(array_merge($existingIds, $extraTestIds)));

            $extraTestNames = \App\Models\LabTest::whereIn('id', $extraTestIds)->pluck('name')->toArray();
            $existingTests = (array) ($details['tests'] ?? []);
            $details['tests'] = array_values(array_unique(array_merge($existingTests, $extraTestNames)));

            $details['services_selected'] = true;
            $details['services_selected_at'] = now()->toDateTimeString();
            $details['services_selected_by'] = $user->id;

            $request->details = $details;
            $request->status = 'pending';
            $request->payment_status = 'pending';
            $request->save();

            if ($request->visit) {
                $request->visit->status = 'pending_payment';
                $request->visit->save();
            }

            Log::info('تم إضافة تحاليل إضافية إلى الطلب الحالي', [
                'request_id' => $request->id,
                'added_tests' => $extraTestIds,
                'by_user' => $user->id,
            ]);

            return redirect()->route('lab.show', $request)
                ->with('success', 'تمت إضافة التحاليل إلى الطلب الحالي بنجاح.');
        }

        $newRequest = \App\Models\Request::create([
            'visit_id' => $request->visit_id,
            'type' => 'lab',
            'description' => 'تحاليل إضافية - مضافة من طلب #'.$request->id,
            'status' => 'pending',
            'payment_status' => 'pending',
            'details' => array_merge([
                'lab_test_ids' => $extraTestIds,
                'tests' => \App\Models\LabTest::whereIn('id', $extraTestIds)->pluck('name')->toArray(),
                'services_selected' => true,
                'added_from_request' => $request->id,
                'added_by' => $user->id,
                'added_at' => now()->toDateTimeString(),
            ], $package ? [
                'package_id' => $package->id,
                'package_name' => $package->name,
                'package_price' => $package->price,
                'service_selection_type' => 'package',
            ] : []),
        ]);

        if ($request->visit) {
            $request->visit->status = 'pending_payment';
            $request->visit->save();
        }

        Log::info('تم إنشاء طلب تحاليل إضافية', [
            'original_request_id' => $request->id,
            'new_request_id' => $newRequest->id,
            'added_tests' => $extraTestIds,
            'by_user' => $user->id,
        ]);

        return redirect()->route('lab.show', $newRequest)
            ->with('success', 'تم إنشاء طلب تحاليل جديد بنجاح. يجب الدفع عند الكاشير أولاً.');
    }

    /**
     * حذف تحليل من الطلب (قبل الدفع فقط)
     */
    public function removeLabTest(MedicalRequest $request, LabTest $labTest)
    {
        $user = Auth::user();

        // التحقق من الصلاحيات
        if (! $user->hasAnyRole(['admin', 'receptionist', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بحذف التحاليل');
        }

        // التحقق من أن الطلب لم يتم الدفع بعد
        if ($request->payment_status == 'paid') {
            return redirect()->back()->with('error', 'لا يمكن حذف تحليل من طلب مدفوع');
        }

        // التحقق من أن الطلب من نوع lab
        if ($request->type != 'lab') {
            return redirect()->back()->with('error', 'هذا الطلب ليس طلب تحاليل');
        }

        // الحصول على التفاصيل
        $details = $request->details;
        if (is_string($details)) {
            $details = json_decode($details, true) ?? [];
        }
        if (! is_array($details)) {
            $details = [];
        }

        $modified = false;

        // حذف التحليل من lab_test_ids
        if (isset($details['lab_test_ids']) && is_array($details['lab_test_ids'])) {
            $prevCount = count($details['lab_test_ids']);
            $details['lab_test_ids'] = array_values(
                array_filter($details['lab_test_ids'], fn ($id) => (int) $id !== (int) $labTest->id)
            );
            if (count($details['lab_test_ids']) !== $prevCount) {
                $modified = true;
            }
        }

        // حذف التحليل من tests (بالاسم والكود)
        if (isset($details['tests']) && is_array($details['tests'])) {
            $prevCount = count($details['tests']);
            $details['tests'] = array_values(
                array_filter($details['tests'], function ($t) use ($labTest) {
                    $tName = trim(strtolower((string) $t));
                    $isMatch = $tName === trim(strtolower($labTest->name))
                        || ($labTest->code && $tName === trim(strtolower($labTest->code)));

                    return ! $isMatch;
                })
            );
            if (count($details['tests']) !== $prevCount) {
                $modified = true;
            }
        }

        if (! $modified) {
            return redirect()->back()->with('error', 'لم يتم العثور على التحليل في الطلب');
        }

        $remainingCount = count($details['lab_test_ids'] ?? []) + count($details['tests'] ?? []);
        if ($remainingCount === 0) {
            $request->details = $details;
            $request->status = 'pending_service_selection';
            $request->payment_status = 'pending';
            if ($request->visit) {
                $request->visit->status = 'scheduled';
                $request->visit->save();
            }
            $request->save();

            Log::info('تم حذف آخر تحليل من الطلب وأعيد إلى اختيار التحاليل', [
                'request_id' => $request->id,
                'lab_test_id' => $labTest->id,
                'lab_test_name' => $labTest->name,
                'by_user' => $user->id,
            ]);

            return redirect()->back()->with('success', "تم حذف التحليل الأخير ({$labTest->name})، الطلب الآن بانتظار اختيار التحاليل.");
        }

        $request->details = $details;
        $request->save();

        Log::info('تم حذف تحليل من الطلب', [
            'request_id' => $request->id,
            'lab_test_id' => $labTest->id,
            'lab_test_name' => $labTest->name,
            'by_user' => $user->id,
        ]);

        return redirect()->back()->with('success', "تم حذف التحليل ({$labTest->name}) بنجاح وتحديث الفاتورة تلقائياً");
    }

    /**
     * إضافة فحوصات أشعة للطلب (قبل الدفع)
     */
    public function appendRadiologyTypes(HttpRequest $httpRequest, MedicalRequest $request)
    {
        $user = Auth::user();
        if (! $user->hasAnyRole(['admin', 'receptionist', 'radiology_staff', 'radiology_general', 'radiology_ultrasound', 'radiology_mri', 'radiology_echo', 'doctor'])) {
            abort(403, 'غير مصرح لك بإضافة فحوصات أشعة');
        }

        $httpRequest->validate([
            'extra_radiology_type_ids' => 'nullable|array',
            'extra_radiology_type_ids.*' => 'integer|exists:radiology_types,id',
            'radiology_type_ids' => 'nullable|array',
            'radiology_type_ids.*' => 'integer|exists:radiology_types,id',
        ]);

        $inputIds = $httpRequest->extra_radiology_type_ids ?? $httpRequest->radiology_type_ids ?? [];
        $extraTypeIds = array_map('intval', (array) $inputIds);
        if (empty($extraTypeIds)) {
            return redirect()->back()->with('error', 'يرجى اختيار فحص أشعة واحد على الأقل.');
        }

        $details = is_string($request->details) ? (json_decode($request->details, true) ?? []) : ($request->details ?? []);
        if (! is_array($details)) {
            $details = [];
        }

        if ($request->payment_status !== 'paid') {
            $prevIds = array_map('intval', (array) ($details['radiology_type_ids'] ?? $details['radiology_types'] ?? []));
            $mergedIds = array_values(array_unique(array_merge($prevIds, $extraTypeIds)));

            $details['radiology_type_ids'] = $mergedIds;
            $details['radiology_types'] = $mergedIds;
            $details['services_selected'] = true;
            $details['services_selected_at'] = now()->toDateTimeString();
            $details['services_selected_by'] = $user->id;

            // تحديث الأسماء والوصف
            $names = [];
            foreach ($mergedIds as $tId) {
                $rt = RadiologyType::find($tId);
                if ($rt) {
                    $target = $details['radiology_targets'][$tId] ?? null;
                    $names[] = $target ? "{$rt->name} [العضو: {$target}]" : $rt->name;
                }
            }
            $details['description'] = ! empty($names) ? ('طلب أشعة: '.implode(', ', $names)) : $request->description;
            $request->description = $details['description'];

            $request->details = $details;
            $request->status = 'pending';
            $request->payment_status = 'pending';
            $request->save();

            if ($request->visit) {
                $request->visit->status = 'pending_payment';
                $request->visit->save();
            }

            Log::info('تمت إضافة فحوصات أشعة إلى الطلب الحالي بنجاح', [
                'request_id' => $request->id,
                'added_types' => $extraTypeIds,
                'by_user' => $user->id,
            ]);

            return redirect()->back()->with('success', 'تمت إضافة فحوصات الأشعة إلى الطلب الحالي بنجاح وتحديث الفاتورة.');
        }

        return redirect()->back()->with('error', 'لا يمكن تعديل طلب أشعة تم سداده مسبقاً.');
    }

    /**
     * حذف فحص أشعة من الطلب (قبل الدفع فقط)
     */
    public function removeRadiologyType(MedicalRequest $request, RadiologyType $radiologyType)
    {
        $user = Auth::user();
        if (! $user->hasAnyRole(['admin', 'receptionist', 'radiology_staff', 'radiology_general', 'radiology_ultrasound', 'radiology_mri', 'radiology_echo', 'doctor'])) {
            abort(403, 'غير مصرح لك بحذف فحوصات الأشعة');
        }

        if ($request->payment_status === 'paid') {
            return redirect()->back()->with('error', 'لا يمكن حذف فحص من طلب أشعة تم سداده مسبقاً لحماية السجل المالي.');
        }

        if ($request->type !== 'radiology') {
            return redirect()->back()->with('error', 'هذا الطلب ليس طلب أشعة');
        }

        $details = is_string($request->details) ? (json_decode($request->details, true) ?? []) : ($request->details ?? []);
        if (! is_array($details)) {
            $details = [];
        }

        $typeIds = array_map('intval', (array) ($details['radiology_type_ids'] ?? $details['radiology_types'] ?? []));
        $filteredIds = array_values(array_filter($typeIds, fn ($id) => (int) $id !== (int) $radiologyType->id));

        $details['radiology_type_ids'] = $filteredIds;
        $details['radiology_types'] = $filteredIds;

        if (isset($details['radiology_targets'][(string) $radiologyType->id])) {
            unset($details['radiology_targets'][(string) $radiologyType->id]);
        }
        if (isset($details['radiology_targets'][$radiologyType->id])) {
            unset($details['radiology_targets'][$radiologyType->id]);
        }

        if (empty($filteredIds)) {
            $details['description'] = 'طلب أشعة - بانتظار تحديد الفحوصات';
            $request->description = $details['description'];
            $request->status = 'pending_service_selection';
            if ($request->visit) {
                $request->visit->status = 'scheduled';
                $request->visit->save();
            }
        } else {
            $names = [];
            foreach ($filteredIds as $tId) {
                $rt = RadiologyType::find($tId);
                if ($rt) {
                    $target = $details['radiology_targets'][$tId] ?? null;
                    $names[] = $target ? "{$rt->name} [العضو: {$target}]" : $rt->name;
                }
            }
            $details['description'] = ! empty($names) ? ('طلب أشعة: '.implode(', ', $names)) : 'طلب أشعة';
            $request->description = $details['description'];
        }

        $request->details = $details;
        $request->save();

        Log::info('تم حذف فحص أشعة من الطلب بنجاح', [
            'request_id' => $request->id,
            'radiology_type_id' => $radiologyType->id,
            'radiology_type_name' => $radiologyType->name,
            'by_user' => $user->id,
        ]);

        return redirect()->back()->with('success', "تم حذف فحص الأشعة ({$radiologyType->name}) بنجاح وتحديث الفاتورة فورياً.");
    }

    /**
     * طباعة نتائج التحاليل
     */
    public function print(MedicalRequest $request)
    {
        // تحميل العلاقات
        $request->load(['visit.patient.user', 'visit.doctor.user']);

        $requestDetails = $request->details;
        if (is_string($requestDetails)) {
            $decoded = json_decode($requestDetails, true);
            $requestDetails = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($requestDetails)) {
            $requestDetails = [];
        }

        $isBloodBankRequest = $request->type === 'blood_bank' || data_get($requestDetails, 'blood_bank', false) === true;
        $bloodBankRequest = null;

        if ($isBloodBankRequest) {
            $bloodBankRequest = \App\Models\BloodBankRequest::where('request_id', $request->id)->first();
        }

        return view('staff.requests.print', compact('request', 'isBloodBankRequest', 'bloodBankRequest'));
    }

    /**
     * عرض طلبات المختبر للعمليات
     */
    public function surgeryLabTests(HttpRequest $request)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasAnyRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بالوصول إلى طلبات المختبر للعمليات');
        }

        // منع الأطباء الاستشاريين من الوصول إلا إذا كانوا موظفي مختبر أيضاً
        if (! $user->hasRole('lab_staff') && $user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بالوصول إلى تحاليل العمليات الجراحية');
        }

        // الاستعلام الموحد لكافة العمليات الجراحية (جدول واحد موحد بدون تشتت)
        $query = Surgery::with(['patient.user', 'doctor.user', 'room', 'labTests.labTest', 'department'])
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed']);

        // البحث
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($pq) use ($search) {
                    $pq->where('name', 'like', '%'.$search.'%');
                })
                    ->orWhere('id', $search)
                    ->orWhere('surgery_type', 'like', '%'.$search.'%')
                    ->orWhereHas('labTests.labTest', function ($ltq) use ($search) {
                        $ltq->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        // فلترة التاريخ
        $dateFilter = $request->query('date', 'all');
        if ($dateFilter === 'today') {
            $query->where(function ($q) {
                $q->whereDate('scheduled_date', now()->toDateString())
                    ->orWhereHas('labTests', fn ($tq) => $tq->whereDate('created_at', now()->toDateString()));
            });
        } elseif ($request->filled('date_from') || $request->filled('date_to')) {
            if ($request->filled('date_from')) {
                $query->where(function ($q) use ($request) {
                    $q->whereDate('scheduled_date', '>=', $request->date_from)
                        ->orWhereHas('labTests', fn ($tq) => $tq->whereDate('created_at', '>=', $request->date_from));
                });
            }
            if ($request->filled('date_to')) {
                $query->where(function ($q) use ($request) {
                    $q->whereDate('scheduled_date', '<=', $request->date_to)
                        ->orWhereHas('labTests', fn ($tq) => $tq->whereDate('created_at', '<=', $request->date_to));
                });
            }
        }

        // إحصائيات الفلترة السريعة (مطابقة لشاشة المختبر العامة)
        $baseCountQuery = clone $query;
        $counts = [
            'all' => (clone $baseCountQuery)->count(),
            'pending_selection' => (clone $baseCountQuery)->whereDoesntHave('labTests', function ($q) {
                $q->whereNotNull('lab_test_id');
            })->count(),
            'pending' => (clone $baseCountQuery)->whereHas('labTests', function ($q) {
                $q->whereNotNull('lab_test_id')->where('status', 'pending');
            })->count(),
            'completed' => (clone $baseCountQuery)->whereHas('labTests', function ($q) {
                $q->whereNotNull('lab_test_id')->where('status', 'completed');
            })->whereDoesntHave('labTests', function ($q) {
                $q->whereNotNull('lab_test_id')->where('status', 'pending');
            })->count(),
        ];

        // فلترة الحالة
        $statusFilter = $request->query('status', 'all');
        if ($statusFilter === 'pending_selection') {
            $query->whereDoesntHave('labTests', function ($q) {
                $q->whereNotNull('lab_test_id');
            });
        } elseif ($statusFilter === 'pending') {
            $query->whereHas('labTests', function ($q) {
                $q->whereNotNull('lab_test_id')->where('status', 'pending');
            });
        } elseif ($statusFilter === 'completed') {
            $query->whereHas('labTests', function ($q) {
                $q->whereNotNull('lab_test_id')->where('status', 'completed');
            })->whereDoesntHave('labTests', function ($q) {
                $q->whereNotNull('lab_test_id')->where('status', 'pending');
            });
        }

        $surgeries = $query->orderBy('scheduled_date', 'desc')
            ->orderBy('scheduled_time', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('staff.surgery-lab-tests.index', compact(
            'surgeries',
            'counts',
            'statusFilter',
            'dateFilter'
        ));
    }

    /**
     * عرض قائمة العمليات التي تحتاج اختيار تحاليل
     */
    public function surgeryLabTestsSelection(HttpRequest $request)
    {
        $user = Auth::user();
        if (! $user->hasRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بعرض ذلك');
        }

        if (! $user->hasRole('lab_staff') && $user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بعرض هذه القائمة');
        }

        $query = Surgery::with(['patient.user', 'doctor.user'])
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress'])
            ->whereDoesntHave('labTests', function ($q) {
                $q->whereNotNull('lab_test_id');
            });

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($patientQuery) use ($search) {
                    $patientQuery->where('name', 'like', '%'.$search.'%');
                })
                    ->orWhere('surgery_type', 'like', '%'.$search.'%');
            });
        }

        $surgeries = $query->orderBy('scheduled_date', 'desc')->paginate(20)->appends($request->query());

        return view('staff.surgery-lab-tests.selection', compact('surgeries'));
    }

    /**
     * إنشاء طلب عام لاختيار تحاليل لعملية
     */
    public function createSurgeryLabTestSelection(Surgery $surgery)
    {
        $user = Auth::user();
        if (! $user->hasRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بهذه العملية');
        }

        if (! $user->hasRole('lab_staff') && $user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بهذه العملية');
        }

        $test = $surgery->labTests()->whereNull('lab_test_id')->first();
        if (! $test) {
            $test = $surgery->labTests()->create([
                'lab_test_id' => null,
                'status' => 'pending',
                'payment_status' => 'pending',
            ]);
        }

        return redirect()->route('staff.surgery-lab-tests.show', $test);
    }

    /**
     * عرض قائمة العمليات التي تحتاج اختيار أشعة
     */
    public function surgeryRadiologyTestsSelection(HttpRequest $request)
    {
        $user = Auth::user();
        if (! $user->hasRole(['admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بعرض ذلك');
        }

        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بعرض هذه القائمة');
        }

        $query = Surgery::with(['patient.user', 'doctor.user'])
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress'])
            ->where('radiology_not_required', false)
            ->whereDoesntHave('radiologyTests', function ($q) {
                $q->whereNotNull('radiology_type_id');
            });

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($patientQuery) use ($search) {
                    $patientQuery->where('name', 'like', '%'.$search.'%');
                })
                    ->orWhere('surgery_type', 'like', '%'.$search.'%');
            });
        }

        $surgeries = $query->orderBy('scheduled_date', 'desc')->paginate(20)->appends($request->query());

        return view('staff.surgery-radiology-tests.selection', compact('surgeries'));
    }

    /**
     * إنشاء طلب عام لاختيار نوع أشعة لعملية
     */
    public function createSurgeryRadiologyTestSelection(Surgery $surgery)
    {
        $user = Auth::user();
        if (! $user->hasRole(['admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بهذه العملية');
        }

        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بهذه العملية');
        }

        $test = $surgery->radiologyTests()->whereNull('radiology_type_id')->first();
        if (! $test) {
            // إعادة ضبط علامة عدم الحاجة للأشعة في حال تم اختيار أشعة للعملية
            if ($surgery->radiology_not_required) {
                $surgery->update(['radiology_not_required' => false]);
            }

            $test = $surgery->radiologyTests()->create([
                'radiology_type_id' => null,
                'status' => 'pending',
                'payment_status' => 'pending',
            ]);
        } elseif ($surgery->radiology_not_required) {
            $surgery->update(['radiology_not_required' => false]);
        }

        return redirect()->route('staff.surgery-radiology-tests.show', $test);
    }

    /**
     * عرض تفاصيل طلب مختبر لعملية
     */
    public function showSurgeryLabTest(\App\Models\SurgeryLabTest $test)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بعرض هذا الطلب');
        }

        // منع الأطباء الاستشاريين من العرض
        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بعرض تحاليل العمليات الجراحية');
        }

        $test->load([
            'surgery.patient.user',
            'surgery.doctor.user',
            'surgery.room',
            'surgery.department',
            'surgery.labTests.labTest',
            'labTest',
        ]);

        $packages = \App\Models\Package::where('is_active', true)->with('labTests')->orderBy('name')->get();
        $userGroups = \App\Models\UserLabTestGroup::where('user_id', $user->id)->with('labTests')->orderBy('name')->get();

        return view('staff.surgery-lab-tests.show', compact('test', 'packages', 'userGroups'));
    }

    /**
     * تحديث طلب مختبر لعملية
     */
    public function updateSurgeryLabTest(HttpRequest $request, \App\Models\SurgeryLabTest $test)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بتحديث هذا الطلب');
        }

        // منع الأطباء الاستشاريين من التحديث
        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بتحديث تحاليل العمليات الجراحية');
        }

        // سياسة المستشفى: الطلبات المخبرية للمريض الراقد تمر مباشرة وتُحاسب في الكاشير قبل التخريج
        $test->load('surgery');

        $validated = $request->validate([
            'status' => 'required|in:pending,completed,cancelled',
            'result' => 'nullable|string',
            'result_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        // حفظ الملف إذا تم رفعه
        if ($request->hasFile('result_file')) {
            $fileName = time().'_'.$request->file('result_file')->getClientOriginalName();
            $filePath = $request->file('result_file')->storeAs('surgery_lab_results', $fileName, 'public');
            $validated['result_file'] = $filePath;
        }

        // تحديث تاريخ الإكمال إذا تم إكمال الطلب
        if ($validated['status'] === 'completed') {
            $validated['completed_at'] = now();
        }

        $test->update($validated);

        // إرسال حدث التحديث في الوقت الفعلي
        broadcast(new SurgeryLabTestUpdated($test))->toOthers();

        return redirect()->back()->with('success', 'تم تحديث الطلب بنجاح');
    }

    /**
     * تحديد التحاليل للطلب العام
     */
    public function selectTestsForSurgeryLabTest(HttpRequest $request, \App\Models\SurgeryLabTest $test)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بتحديث هذا الطلب');
        }

        // التحقق من أن هذا طلب عام (lab_test_id = null)
        if ($test->lab_test_id !== null) {
            return redirect()->back()->with('error', 'هذا الطلب محدد مسبقاً ولا يمكن تغيير تحاليله');
        }

        $request->validate([
            'lab_test_ids' => 'nullable|array',
            'lab_test_ids.*' => 'exists:lab_tests,id',
            'package_id' => 'nullable|exists:packages,id',
        ]);

        $labTestIds = array_map('intval', $request->lab_test_ids ?? []);
        if ($request->filled('package_id')) {
            $package = \App\Models\Package::find($request->package_id);
            if ($package) {
                $pkgTestIds = $package->labTests()->pluck('lab_tests.id')->toArray();
                $labTestIds = array_values(array_unique(array_merge($labTestIds, $pkgTestIds)));
            }
        }

        if (empty($labTestIds)) {
            return redirect()->back()->with('error', 'يرجى اختيار تحليل واحد على الأقل أو باقة طبية.');
        }

        // حذف الطلب العام
        $surgery = $test->surgery;
        $test->delete();

        $firstTest = null;
        // إنشاء طلبات جديدة لكل تحليل
        foreach ($labTestIds as $labTestId) {
            $newTest = $surgery->labTests()->create([
                'lab_test_id' => $labTestId,
                'status' => 'pending',
                'payment_status' => 'pending',
            ]);
            if (! $firstTest) {
                $firstTest = $newTest;
            }
        }

        $surgery?->syncPaymentStatus();

        if ($firstTest) {
            return redirect()->route('staff.surgery-lab-tests.show', $firstTest)
                ->with('success', 'تم اختيار التحاليل بنجاح. يمكنك الآن إدخال النتائج.');
        }

        return redirect()->route('staff.surgery-lab-tests.index')
            ->with('success', 'تم اختيار التحاليل بنجاح. عدد التحاليل: '.count($labTestIds));
    }

    /**
     * إلحاق تحاليل إضافية لعملية جراحية
     */
    public function appendSurgeryLabTests(HttpRequest $request, Surgery $surgery)
    {
        $user = Auth::user();
        if (! $user->hasAnyRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بإضافة تحاليل');
        }

        $request->validate([
            'extra_lab_test_ids' => 'nullable|array',
            'extra_lab_test_ids.*' => 'integer|exists:lab_tests,id',
            'package_id' => 'nullable|integer|exists:packages,id',
        ]);

        $extraTestIds = array_map('intval', $request->extra_lab_test_ids ?? []);
        if ($request->filled('package_id')) {
            $package = \App\Models\Package::find($request->package_id);
            if ($package) {
                $pkgTestIds = $package->labTests()->pluck('lab_tests.id')->toArray();
                $extraTestIds = array_values(array_unique(array_merge($extraTestIds, $pkgTestIds)));
            }
        }

        if (empty($extraTestIds)) {
            return redirect()->back()->with('error', 'يرجى اختيار تحليل واحد على الأقل أو باقة طبية.');
        }

        $existingTestIds = $surgery->labTests()->whereNotNull('lab_test_id')->pluck('lab_test_id')->toArray();
        $added = 0;
        foreach ($extraTestIds as $testId) {
            if (! in_array($testId, $existingTestIds)) {
                $surgery->labTests()->create([
                    'lab_test_id' => $testId,
                    'status' => 'pending',
                    'payment_status' => 'pending',
                ]);
                $added++;
            }
        }

        if ($added > 0) {
            $surgery->syncPaymentStatus();
        }

        $firstTest = $surgery->labTests()->whereNotNull('lab_test_id')->first();
        if ($firstTest) {
            return redirect()->route('staff.surgery-lab-tests.show', $firstTest)
                ->with('success', "تمت إضافة {$added} تحليل جديد بنجاح إلى العملية.");
        }

        return redirect()->back()->with('success', "تمت إضافة {$added} تحليل جديد بنجاح إلى العملية.");
    }

    /**
     * تحديث جميع نتائج تحاليل العملية
     */
    public function updateAllSurgeryLabTests(HttpRequest $request, \App\Models\Surgery $surgery)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'lab_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بتحديث هذه التحاليل');
        }

        $action = $request->input('action', 'complete');
        $isDraft = ($action === 'draft') || ($request->input('status') === 'in_progress');

        $validated = $request->validate([
            'status' => 'nullable|in:pending,in_progress,completed',
            'action' => 'nullable|in:draft,complete',
            'test_results' => 'nullable|array',
            'test_results.*.value' => 'nullable|string',
            'test_results.*.unit' => 'nullable|string',
            'test_results.*.test_id' => 'required|exists:surgery_lab_tests,id',
            'test_files' => 'nullable|array',
            'test_files.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,tiff,bmp|max:10240',
            'remove_test_file' => 'nullable|array',
            'notes' => 'nullable|string',
        ]);

        $testResults = $validated['test_results'] ?? [];
        $uploadedFiles = $request->file('test_files', []);
        $removeFiles = $request->input('remove_test_file', []);
        $completedCount = 0;

        // تحديث كل تحليل
        foreach ($testResults as $testId => $resultData) {
            $surgeryTest = \App\Models\SurgeryLabTest::with('labTest')->find($resultData['test_id']);
            if ($surgeryTest && $surgeryTest->surgery_id === $surgery->id) {
                $isAttachmentOnly = $surgeryTest->labTest && $surgeryTest->labTest->isAttachmentOnly();
                $filePath = $surgeryTest->result_file;

                // معالجة حذف المرفق
                if (! empty($removeFiles[$surgeryTest->id])) {
                    if ($filePath && \Illuminate\Support\Facades\Storage::disk('public')->exists($filePath)) {
                        \Illuminate\Support\Facades\Storage::disk('public')->delete($filePath);
                    }
                    $filePath = null;
                }

                // معالجة رفع ملف جديد لهذا التحليل
                if (isset($uploadedFiles[$surgeryTest->id]) && $uploadedFiles[$surgeryTest->id]->isValid()) {
                    $file = $uploadedFiles[$surgeryTest->id];
                    $fileName = time().'_'.$surgeryTest->id.'_'.$file->getClientOriginalName();
                    $filePath = $file->storeAs('surgery_lab_results', $fileName, 'public');
                }

                $enteredVal = trim((string) ($resultData['value'] ?? ''));
                if ($enteredVal === '' && ! empty($filePath)) {
                    $enteredVal = 'تقرير الجهاز مرفق';
                }

                $hasValue = ($enteredVal !== '') || (! empty($filePath));
                $testStatus = $isDraft
                    ? ($hasValue ? 'in_progress' : 'pending')
                    : ($hasValue ? 'completed' : 'pending');

                $surgeryTest->update([
                    'result' => $hasValue ? $enteredVal : null,
                    'result_file' => $filePath,
                    'status' => $testStatus,
                    'completed_at' => (! $isDraft && $hasValue) ? now() : null,
                    'notes' => $validated['notes'] ?? $surgeryTest->notes,
                ]);

                if (! $isDraft && $hasValue) {
                    $completedCount++;
                }
            }
        }

        $msg = $isDraft
            ? 'تم حفظ نتائج التحاليل كمسودة مؤقتة بنجاح.'
            : "تم اعتماد نتائج التحاليل نهائياً بنجاح. عدد التحاليل المكتملة: {$completedCount} من {$surgery->labTests()->whereNotNull('lab_test_id')->count()}";

        $firstTest = $surgery->labTests()->whereNotNull('lab_test_id')->first() ?: $surgery->labTests()->first();
        if ($firstTest) {
            return redirect()->route('staff.surgery-lab-tests.show', $firstTest)->with('success', $msg);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * طباعة تقرير نتائج تحاليل العملية الجراحية
     */
    public function printSurgeryLabTest(\App\Models\SurgeryLabTest $test)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'lab_staff', 'doctor', 'surgeon', 'resident', 'nurse', 'surgery_staff', 'receptionist'])
            && ! $user->can('view clinical surgery station')
            && ! $user->can('view surgery stations')
            && ! $user->can('view surgeries')) {
            abort(403, 'غير مصرح لك بطباعة هذا الطلب');
        }

        $test->loadMissing([
            'surgery.patient.user',
            'surgery.doctor.user',
            'surgery.room',
            'surgery.department',
            'labTest.references',
            'labTest.subTests',
        ]);

        $surgery = $test->surgery;

        // جلب جميع التحاليل المخصصة للعملية
        $surgeryLabTests = \App\Models\SurgeryLabTest::with([
            'surgery.patient.user',
            'surgery.doctor.user',
            'surgery.room',
            'surgery.department',
            'labTest.references',
            'labTest.subTests',
        ])
            ->where('surgery_id', $test->surgery_id)
            ->whereNotNull('lab_test_id')
            ->orderBy('id')
            ->get();

        if ($surgeryLabTests->isEmpty()) {
            $surgeryLabTests = collect([$test]);
        }

        return view('staff.surgery-lab-tests.print', compact('surgeryLabTests', 'test', 'surgery'));
    }

    /**
     * إلغاء تحليل عملية مفرد (قبل الدفع أو بعده مع فتح استرجاع جزئي لحصة المريض والضمان)
     */
    public function cancelSurgeryLabTest(HttpRequest $request, \App\Models\SurgeryLabTest $test)
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'lab_staff'])) {
            abort(403, 'غير مصرح لك بإلغاء تحاليل العمليات.');
        }

        if ($test->status === 'cancelled') {
            return redirect()->back()->with('info', 'هذا التحليل ملغي بالفعل.');
        }

        if (! empty(trim((string) $test->result)) || ! empty($test->result_file)) {
            return redirect()->back()->with('error', 'لا يمكن إلغاء هذا التحليل لأن نتيجته تم إدخالها بالفعل.');
        }

        $cancelReason = trim((string) $request->input('cancel_reason', 'إلغاء تحليل العملية من قسم المختبر'));
        $testName = $test->labTest?->name ?? 'تحليل مخبري';
        $wasPaid = ($test->payment_status === 'paid');

        $test->update([
            'status' => 'cancelled',
            'payment_status' => $wasPaid ? 'pending_refund' : 'cancelled',
            'notes' => trim(($test->notes ? $test->notes.' | ' : '').($wasPaid ? 'ملغي بعد الدفع: ' : 'ملغي: ').$cancelReason),
        ]);

        $test->surgery?->syncPaymentStatus();

        if ($wasPaid) {
            return redirect()->back()->with('warning', "تم إلغاء تحليل ({$testName}) بنجاح. ⚠️ يرجى توجيه المريض إلى كاشير العمليات لإرجاع المبلغ وتسوية حصة الضمان.");
        }

        return redirect()->back()->with('success', "تم إلغاء تحليل ({$testName}) من العملية بنجاح.");
    }

    /**
     * عرض طلبات الأشعة للعمليات
     */
    public function surgeryRadiologyTests(HttpRequest $request)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بالوصول إلى طلبات الأشعة للعمليات');
        }

        // منع الأطباء الاستشاريين من الوصول
        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بالوصول إلى أشعة العمليات الجراحية');
        }

        $query = \App\Models\SurgeryRadiologyTest::with(['surgery.patient.user', 'surgery.doctor.user', 'radiologyType', 'doctor.user'])
            ->whereHas('surgery'); // التأكد من وجود عملية صالحة

        // البحث
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('surgery.patient.user', function ($patientQuery) use ($search) {
                    $patientQuery->where('name', 'like', '%'.$search.'%');
                })
                    ->orWhereHas('surgery', function ($surgeryQuery) use ($search) {
                        $surgeryQuery->where('surgery_type', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('radiologyType', function ($radiologyTypeQuery) use ($search) {
                        $radiologyTypeQuery->where('name', 'like', '%'.$search.'%')
                            ->orWhere('category', 'like', '%'.$search.'%');
                    });
            });
        }

        // فلترة حسب الحالة
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // فلترة حسب التاريخ
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $radiologyTests = $query->orderBy('created_at', 'desc')->paginate(20)->appends($request->query());

        return view('staff.surgery-radiology-tests.index', compact('radiologyTests'));
    }

    /**
     * عرض تفاصيل طلب أشعة لعملية
     */
    public function showSurgeryRadiologyTest(\App\Models\SurgeryRadiologyTest $test)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بعرض هذا الطلب');
        }

        // منع الأطباء الاستشاريين من الوصول
        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بعرض أشعة العمليات الجراحية');
        }

        $test->load(['surgery.patient.user', 'surgery.doctor.user', 'radiologyType', 'doctor.user']);

        $doctors = \App\Models\Doctor::with('user')->where('is_active', true)->get();

        return view('staff.surgery-radiology-tests.show', compact('test', 'doctors'));
    }

    /**
     * طباعة طلب أشعة لعملية
     */
    public function printSurgeryRadiologyTest(\Illuminate\Http\Request $request, \App\Models\SurgeryRadiologyTest $test)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'radiology_staff', 'doctor', 'resident', 'nurse', 'surgery_staff', 'receptionist'])
            && ! $user->can('view clinical surgery station')
            && ! $user->can('view surgery stations')) {
            abort(403, 'غير مصرح لك بطباعة هذا الطلب');
        }

        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بطباعة أشعة العمليات الجراحية');
        }

        if ($test->status !== 'completed') {
            abort(403, 'لا يمكن طباعة طلب غير مكتمل');
        }

        $test->load(['surgery.patient.user', 'surgery.doctor.user', 'radiologyType', 'doctor.user']);

        return view('staff.surgery-radiology-tests.print', compact('test'));
    }

    /**
     * تحديث طلب أشعة لعملية
     */
    public function updateSurgeryRadiologyTest(HttpRequest $request, \App\Models\SurgeryRadiologyTest $test)
    {
        $user = Auth::user();

        // التحقق من الصلاحية
        if (! $user->hasRole(['admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بتحديث هذا الطلب');
        }

        // منع الأطباء الاستشاريين من التحديث
        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بتحديث أشعة العمليات الجراحية');
        }

        // التحقق من البيانات
        $validated = $request->validate([
            'status' => 'required|in:pending,completed,cancelled',
            'radiology_type_id' => 'nullable|exists:radiology_types,id',
            'doctor_id' => 'nullable|exists:doctors,id',
            'result' => 'nullable|string',
            'result_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,dcm,dicom|max:10240',
        ]);

        // حفظ الملف إذا تم رفعه
        if ($request->hasFile('result_file')) {
            $fileName = time().'_'.$request->file('result_file')->getClientOriginalName();
            $filePath = $request->file('result_file')->storeAs('surgery_radiology_results', $fileName, 'public');
            $validated['result_file'] = $filePath;
        }

        // تحديث تاريخ الإكمال إذا تم إكمال الطلب
        if ($validated['status'] === 'completed') {
            $validated['completed_at'] = now();
        }

        $test->update($validated);

        // رسالة نجاح مخصصة بناءً على نوع العملية
        $successMessage = 'تم تحديث الطلب بنجاح';
        if ($request->filled('radiology_type_id') && ! $test->wasChanged('result')) {
            $successMessage = 'تم اختيار نوع الأشعة بنجاح';
        } elseif ($request->filled('result') || $request->hasFile('result_file')) {
            $successMessage = 'تم حفظ نتائج التصوير بنجاح';
        }

        return redirect()->back()->with('success', $successMessage);
    }

    /**
     * حذف أو إلغاء طلب أشعة للعملية الجراحية (نقل لسلة المحذوفات)
     */
    public function destroySurgeryRadiologyTest(HttpRequest $request, \App\Models\SurgeryRadiologyTest $test)
    {
        $user = Auth::user();

        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بحذف هذا الطلب.');
        }

        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بهذه العملية.');
        }

        if ($test->payment_status === 'paid') {
            return redirect()->back()->with('error', 'لا يمكن حذف طلب أشعة تم سداده مسبقاً في الكاشير.');
        }

        $surgery = $test->surgery;
        $radName = $test->radiologyType?->name ?? 'طلب الأشعة';

        $test->delete(); // Soft delete

        if ($surgery) {
            $surgery->syncPaymentStatus();
        }

        return redirect()->back()->with('success', "تم نقل {$radName} للعملية إلى سلة المحذوفات بنجاح.");
    }

    /**
     * إلغاء أو تفريغ حاجة العملية للأشعة من شاشة الاختيار
     */
    public function cancelSurgeryRadiologySelection(HttpRequest $request, Surgery $surgery)
    {
        $user = Auth::user();

        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء.');
        }

        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بهذه العملية.');
        }

        // حذف أي طلبات أشعة معلقة لم تسدد بعد
        $surgery->radiologyTests()
            ->where('payment_status', '!=', 'paid')
            ->delete();

        // وسم العملية بأنها لا تحتاج أشعة لتختفي فوراً وبشكل قاطع من جدول الاختيار
        $surgery->update(['radiology_not_required' => true]);
        $surgery->syncPaymentStatus();

        $patientName = optional($surgery->patient?->user)->name ?? 'المريض';

        return redirect()->route('staff.surgery-radiology-tests.selection')
            ->with('success', "تم إلغاء واستبعاد طلب الأشعة لعملية ({$patientName}) من قائمة الاختيار بنجاح.");
    }

    /**
     * عرض سلة محذوفات طلبات الأشعة للعمليات الجراحية (تشمل الفحوصات المحذوفة والعمليات المستبعدة من شاشة الاختيار)
     */
    public function surgeryRadiologyTestsTrash(HttpRequest $request)
    {
        $user = Auth::user();

        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'radiology_staff', 'doctor'])) {
            abort(403, 'غير مصرح لك بعرض سلة المحذوفات.');
        }

        if ($user->hasRole('doctor') && $user->doctor && $user->doctor->type === 'consultant') {
            abort(403, 'الأطباء الاستشاريين غير مصرح لهم بعرض سلة المحذوفات.');
        }

        $tab = $request->input('tab', 'tests');

        // 1. الفحوصات الإشعاعية المحذوفة (Soft Deleted Tests)
        $testsQuery = \App\Models\SurgeryRadiologyTest::onlyTrashed()
            ->with(['surgery.patient.user', 'surgery.doctor.user', 'radiologyType', 'doctor.user']);

        if ($request->filled('search')) {
            $search = $request->search;
            $testsQuery->where(function ($q) use ($search) {
                $q->whereHas('surgery.patient.user', function ($patientQuery) use ($search) {
                    $patientQuery->where('name', 'like', '%'.$search.'%');
                })
                    ->orWhereHas('surgery', function ($surgeryQuery) use ($search) {
                        $surgeryQuery->where('surgery_type', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('radiologyType', function ($radiologyTypeQuery) use ($search) {
                        $radiologyTypeQuery->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        $trashedTests = $testsQuery->orderBy('deleted_at', 'desc')->paginate(20, ['*'], 'tests_page')->appends($request->query());

        // 2. العمليات المستبعدة من طلبات الأشعة (Excluded Surgeries)
        $surgeriesQuery = Surgery::with(['patient.user', 'doctor.user'])
            ->where('radiology_not_required', true);

        if ($request->filled('search')) {
            $search = $request->search;
            $surgeriesQuery->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($patientQuery) use ($search) {
                    $patientQuery->where('name', 'like', '%'.$search.'%');
                })
                    ->orWhere('surgery_type', 'like', '%'.$search.'%');
            });
        }

        $excludedSurgeries = $surgeriesQuery->orderBy('updated_at', 'desc')->paginate(20, ['*'], 'surgeries_page')->appends($request->query());

        return view('staff.surgery-radiology-tests.trash', compact('trashedTests', 'excludedSurgeries', 'tab'));
    }

    /**
     * استعادة عملية تم استبعادها من شاشة اختيار الأشعة
     */
    public function restoreExcludedSurgeryRadiology(Surgery $surgery)
    {
        $user = Auth::user();

        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'radiology_staff'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء.');
        }

        $surgery->update(['radiology_not_required' => false]);

        $patientName = optional($surgery->patient?->user)->name ?? 'المريض';

        return redirect()->back()->with('success', "تم استعادة عملية ({$patientName}) إلى قائمة اختيار الأشعة بنجاح.");
    }

    /**
     * استعادة طلب أشعة من سلة المحذوفات
     */
    public function restoreSurgeryRadiologyTest(int $id)
    {
        $user = Auth::user();

        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'radiology_staff'])) {
            abort(403, 'غير مصرح لك باستعادة هذا الطلب.');
        }

        $test = \App\Models\SurgeryRadiologyTest::onlyTrashed()->findOrFail($id);
        $test->restore();

        if ($test->surgery) {
            if ($test->surgery->radiology_not_required) {
                $test->surgery->update(['radiology_not_required' => false]);
            }
            $test->surgery->syncPaymentStatus();
        }

        $radName = $test->radiologyType?->name ?? 'طلب الأشعة';

        return redirect()->back()->with('success', "تم استعادة {$radName} بنجاح.");
    }

    /**
     * حذف نهائي لطلب أشعة من سلة المحذوفات
     */
    public function forceDeleteSurgeryRadiologyTest(int $id)
    {
        $user = Auth::user();

        if (! $user->hasRole(['admin', 'super_admin'])) {
            abort(403, 'الحذف النهائي مقتصر على مدير النظام فقط.');
        }

        $test = \App\Models\SurgeryRadiologyTest::onlyTrashed()->findOrFail($id);

        if ($test->result_file && \Illuminate\Support\Facades\Storage::disk('public')->exists($test->result_file)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($test->result_file);
        }

        $radName = $test->radiologyType?->name ?? 'طلب الأشعة';
        $test->forceDelete();

        return redirect()->back()->with('success', "تم حذف {$radName} نهائياً من النظام.");
    }

    /**
     * عرض تفاصيل طلب أشعة الطوارئ (نفس تدفق طلب الأشعة العادي)
     */
    public function showEmergencyRadiology(
        \App\Models\EmergencyRadiologyRequest $emergencyRadiology
    ) {
        $user = Auth::user();

        if (! $user->hasAnyRole(['radiology_staff', 'radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general', 'admin', 'doctor', 'nurse', 'emergency_staff']) && ! $user->can('view emergencies') && ! $user->can('view radiology')) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $emergencyRadiology->load([
            'emergency.doctor.user',
            'emergency.doctor.department',
            'patient.user',
            'radiologyTypes',
            'requestTypes.radiologyType',
        ]);

        $resultData = is_array($emergencyRadiology->results_data) ? $emergencyRadiology->results_data : (json_decode($emergencyRadiology->results_data ?? '[]', true) ?: []);
        if (empty($resultData['findings'])) {
            $types = $emergencyRadiology->radiologyTypes;
            $resultData['findings'] = $types->map(function ($type) use ($types) {
                $res = trim((string) ($type->pivot->result ?? ''));
                if ($res === '') {
                    return null;
                }

                return $types->count() > 1 ? $type->name.': '.$res : $res;
            })->filter()->implode("\n\n");
        }
        if (! isset($resultData['impression'])) {
            $resultData['impression'] = '';
        }
        if (! isset($resultData['recommendations'])) {
            $resultData['recommendations'] = $emergencyRadiology->notes ?? '';
        }
        if (empty($resultData['images'])) {
            $resultData['images'] = $emergencyRadiology->radiologyTypes
                ->map(fn ($t) => $t->pivot->image_path ?? null)
                ->filter()
                ->values()
                ->toArray();
        }

        return view('staff.requests.emergency-radiology-show', compact('emergencyRadiology', 'resultData'));
    }

    /**
     * طباعة طلب أشعة الطوارئ
     */
    public function printEmergencyRadiology(
        \App\Models\EmergencyRadiologyRequest $emergencyRadiology
    ) {
        $user = Auth::user();

        if (! $user->hasAnyRole(['radiology_staff', 'radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general', 'admin', 'doctor', 'nurse', 'emergency_staff']) && ! $user->can('view emergencies') && ! $user->can('view radiology')) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $emergencyRadiology->load([
            'emergency.doctor.user',
            'emergency.doctor.department',
            'emergency.emergencyPatient',
            'patient.user',
            'radiologyTypes',
            'requestTypes.radiologyType',
        ]);

        return view('staff.requests.emergency-radiology-print', compact('emergencyRadiology'));
    }

    /**
     * عرض وتحميل ملف / صورة أشعة الطوارئ المرفقة
     */
    public function emergencyRadiologyAttachment(
        HttpRequest $request,
        \App\Models\EmergencyRadiologyRequest $emergencyRadiology,
        $typeId
    ) {
        $user = Auth::user();

        if (! $user->hasAnyRole(['radiology_staff', 'radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general', 'admin', 'doctor', 'nurse', 'emergency_staff']) && ! $user->can('view emergencies') && ! $user->can('view radiology')) {
            abort(403, 'غير مصرح لك بعرض هذا المرفق');
        }

        $reqType = $emergencyRadiology->requestTypes()->where('radiology_type_id', $typeId)->first();
        if (! $reqType || empty($reqType->image_path)) {
            // التحقق من pivot مباشرة
            $pivotType = $emergencyRadiology->radiologyTypes()->where('radiology_type_id', $typeId)->first();
            $path = $pivotType?->pivot?->image_path;
        } else {
            $path = $reqType->image_path;
        }

        if (! $path) {
            abort(404, 'لا توجد صورة أو ملف مرفق لهذا الفحص');
        }

        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->response($path);
        }

        $fullPath = storage_path('app/public/'.$path);
        if (file_exists($fullPath)) {
            return response()->file($fullPath);
        }

        abort(404, 'الملف المرفق غير موجود في وحدة التخزين');
    }

    /**
     * بدء العمل على طلب أشعة من الطوارئ
     */
    public function startEmergencyRadiology(\App\Models\EmergencyRadiologyRequest $emergencyRadiology)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['radiology_staff', 'radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general', 'admin'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $emergencyRadiology->update([
            'status' => 'in_progress',
        ]);

        return redirect()->back()->with('success', 'تم بدء العمل على طلب الأشعة');
    }

    /**
     * إكمال وحفظ تقرير أشعة من الطوارئ
     */
    public function completeEmergencyRadiology(HttpRequest $request, \App\Models\EmergencyRadiologyRequest $emergencyRadiology)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['radiology_staff', 'radiology_echo', 'radiology_ultrasound', 'radiology_mri', 'radiology_general', 'admin'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $request->validate([
            'findings' => 'nullable|string',
            'impression' => 'nullable|string',
            'recommendations' => 'nullable|string',
            'notes' => 'nullable|string|max:1000',
            'status' => 'nullable|string|in:pending,in_progress,completed',
            'results' => 'nullable|array',
            'images' => 'nullable|array',
            'images.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf,dcm,dicom,tiff|max:10240',
            'remove_images' => 'nullable|array',
        ]);

        $resultsData = is_array($emergencyRadiology->results_data) ? $emergencyRadiology->results_data : (json_decode($emergencyRadiology->results_data ?? '[]', true) ?: []);
        $currentImages = (array) ($resultsData['images'] ?? []);
        if (empty($currentImages)) {
            $currentImages = $emergencyRadiology->radiologyTypes
                ->map(fn ($t) => $t->pivot->image_path ?? null)
                ->filter()
                ->values()
                ->toArray();
        }

        if ($request->has('remove_images')) {
            $toRemove = (array) $request->remove_images;
            $currentImages = array_values(array_filter($currentImages, fn ($img) => ! in_array($img, $toRemove, true)));
        }

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                if ($file && $file->isValid()) {
                    $fileName = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
                    $path = $file->storeAs('emergency_radiology_results', $fileName, 'public');
                    $currentImages[] = $path;
                }
            }
        }

        // دعم الرفع القديم المفرد حسب الفحص
        if ($request->has('results')) {
            foreach ($request->results as $typeId => $result) {
                if ($request->hasFile("images.$typeId")) {
                    $file = $request->file("images.$typeId");
                    $fileName = time().'_'.$typeId.'_'.$file->getClientOriginalName();
                    $path = $file->storeAs('emergency_radiology_results', $fileName, 'public');
                    $currentImages[] = $path;
                }
            }
        }

        $findings = $request->findings;
        if ($findings === null && $request->has('results')) {
            $findings = collect($request->results)->filter()->implode("\n\n");
        }

        $impression = $request->impression ?? ($resultsData['impression'] ?? '');
        $recommendations = $request->recommendations ?? ($resultsData['recommendations'] ?? '');

        $resultsData = [
            'findings' => $findings,
            'impression' => $impression,
            'recommendations' => $recommendations,
            'images' => array_values(array_unique($currentImages)),
            'radiologist' => $user->name,
            'reported_at' => now()->toDateTimeString(),
        ];

        $newStatus = $request->status ?: 'completed';
        $emergencyRadiology->results_data = $resultsData;
        $emergencyRadiology->status = $newStatus;
        if ($newStatus === 'completed' && ! $emergencyRadiology->completed_at) {
            $emergencyRadiology->completed_at = now();
        }
        if ($request->filled('notes')) {
            $emergencyRadiology->notes = $request->notes;
        } elseif (! empty($recommendations) && empty($emergencyRadiology->notes)) {
            $emergencyRadiology->notes = $recommendations;
        }
        $emergencyRadiology->save();

        // مزامنة مع جدول emergency_radiology_request_types للتوافق العكسي
        $firstImage = ! empty($currentImages) ? $currentImages[0] : null;
        foreach ($emergencyRadiology->radiologyTypes as $type) {
            $typeResult = $request->input("results.{$type->id}") ?: $findings;
            $emergencyRadiology->requestTypes()
                ->where('radiology_type_id', $type->id)
                ->update([
                    'result' => $typeResult,
                    'image_path' => $firstImage,
                ]);
        }

        \App\Services\UserActivityLogger::log(
            action: 'save_emergency_radiology_results',
            category: 'radiology',
            description: 'تم حفظ واعتماد تقرير أشعة الطوارئ للمريض: '.($emergencyRadiology->patient?->user?->name ?? 'مريض')." - طلب #{$emergencyRadiology->id}",
            subject: $emergencyRadiology,
            isSensitive: false,
            properties: ['status' => $newStatus, 'emergency_id' => $emergencyRadiology->emergency_id]
        );

        return redirect()->back()->with('success', 'تم حفظ واعتماد تقرير فحص الأشعة بنجاح');
    }

    /**
     * عرض تفاصيل طلب تحاليل الطوارئ في محطة المختبر السريرية الموحدة
     */
    public function showEmergencyLab(\App\Models\EmergencyLabRequest $emergencyLab)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['lab_staff', 'admin', 'doctor', 'nurse', 'emergency_staff']) && ! $user->can('view emergencies') && ! $user->can('view lab tests')) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $emergencyLab->load([
            'emergency.doctor.user',
            'emergency.patient.user',
            'patient.user',
            'labTests.references',
            'labTests.subTests',
            'requestTests.labTest.references',
            'requestTests.labTest.subTests',
            'performedByUser',
            'verifiedByUser',
        ]);

        $savedResults = [];
        foreach ($emergencyLab->requestTests as $rt) {
            $raw = $rt->result;
            $data = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($data)) {
                $savedResults[$rt->lab_test_id] = $data;
            } elseif (! empty($raw)) {
                $savedResults[$rt->lab_test_id] = ['value' => (string) $raw];
            }
        }

        $packages = \App\Models\Package::where('is_active', true)->with('labTests')->orderBy('name')->get();
        $userGroups = \App\Models\UserLabTestGroup::where('user_id', $user->id)->with('labTests')->orderBy('name')->get();

        return view('staff.requests.emergency-lab-show', compact('emergencyLab', 'savedResults', 'packages', 'userGroups'));
    }

    /**
     * بدء العمل على طلب تحاليل من الطوارئ
     */
    public function startEmergencyLab(\App\Models\EmergencyLabRequest $emergencyLab)
    {
        $user = Auth::user();

        if (! $user->hasRole(['lab_staff', 'admin'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $emergencyLab->update([
            'status' => 'in_progress',
            'performed_by' => $emergencyLab->performed_by ?: $user->id,
        ]);

        return redirect()->back()->with('success', 'تم بدء العمل على طلب التحاليل');
    }

    /**
     * إكمال أو حفظ مسودة طلب تحاليل من الطوارئ مع المرفقات وحساب معادلات الدهون
     */
    public function completeEmergencyLab(HttpRequest $request, \App\Models\EmergencyLabRequest $emergencyLab)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['lab_staff', 'admin'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        $request->validate([
            'results' => 'nullable|array',
            'test_results' => 'nullable|array',
            'images' => 'nullable|array',
            'images.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'test_attachments' => 'nullable|array',
            'test_attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'remove_test_attachment' => 'nullable|array',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'notes' => 'nullable|string|max:2000',
            'result' => 'nullable|string|max:2000',
            'action' => 'nullable|in:draft,complete',
            'status' => 'nullable|string',
        ]);

        $details = is_string($emergencyLab->details) ? (json_decode($emergencyLab->details, true) ?? []) : ($emergencyLab->details ?? []);
        if (! is_array($details)) {
            $details = [];
        }

        // معالجة المرفق العام
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filename = time().'_em_lab_'.uniqid().'.'.$file->getClientOriginalExtension();
            $path = $file->storeAs('emergency_lab_results', $filename, 'public');

            $details['attachment'] = $path;
            $details['attachment_name'] = $file->getClientOriginalName();
            $details['attached_at'] = now()->toDateTimeString();
        } elseif ($request->has('remove_attachment') && $request->remove_attachment == '1') {
            if (! empty($details['attachment'])) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($details['attachment']);
            }
            unset($details['attachment'], $details['attachment_name'], $details['attached_at']);
        }

        // معالجة نتائج التحاليل من نمط test_results الموحد
        if ($request->has('test_results') && is_array($request->test_results)) {
            $incomingTestResults = $request->test_results;
            $this->autoCalculateLipidOnTestResults($incomingTestResults);
            $details['test_results'] = $incomingTestResults;

            // تجميع النتائج وتحديث جدول emergency_lab_request_tests
            foreach ($incomingTestResults as $key => $data) {
                $testName = $data['test_name'] ?? $key;
                $subTestId = $data['sub_test_id'] ?? null;
                $labTestId = $data['lab_test_id'] ?? null;
                $parentTestName = $data['parent_test_name'] ?? null;

                if (! $labTestId && $parentTestName) {
                    $parentTest = \App\Models\LabTest::where('name', $parentTestName)->first();
                    $labTestId = $parentTest?->id;
                } elseif (! $labTestId) {
                    $directTest = \App\Models\LabTest::where('name', $testName)->orWhere('code', $testName)->first();
                    $labTestId = $directTest?->id;
                }

                if ($labTestId) {
                    $rt = $emergencyLab->requestTests()->firstOrCreate([
                        'lab_test_id' => $labTestId,
                    ]);

                    $currentVal = $rt->result ? (is_string($rt->result) ? json_decode($rt->result, true) : $rt->result) : [];
                    if (! is_array($currentVal)) {
                        $currentVal = ! empty($currentVal) ? ['value' => (string) $currentVal] : [];
                    }

                    if ($subTestId) {
                        $currentVal[$key] = $data;
                    } else {
                        $currentVal = array_merge($currentVal, $data);
                    }

                    $rt->update([
                        'result' => json_encode($currentVal, JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        }

        // معالجة المرفقات الفردية test_attachments
        if ($request->hasFile('test_attachments')) {
            $detailsTestAttachments = $details['test_attachments'] ?? [];
            foreach ($request->file('test_attachments') as $testName => $file) {
                if ($file && $file->isValid()) {
                    $labTest = \App\Models\LabTest::where('name', $testName)->orWhere('code', $testName)->first();
                    $fileName = time().'_test_'.uniqid().'_'.$file->getClientOriginalName();
                    $filePath = $file->storeAs('emergency_lab_results', $fileName, 'public');

                    if ($labTest) {
                        $rt = $emergencyLab->requestTests()->firstOrCreate([
                            'lab_test_id' => $labTest->id,
                        ]);
                        $rt->update(['image_path' => $filePath]);
                    }
                    $detailsTestAttachments[$testName] = $filePath;
                }
            }
            $details['test_attachments'] = $detailsTestAttachments;
        }

        if ($request->has('remove_test_attachment') && is_array($request->remove_test_attachment)) {
            $detailsTestAttachments = $details['test_attachments'] ?? [];
            foreach ($request->remove_test_attachment as $testName => $val) {
                if ($val == '1') {
                    $labTest = \App\Models\LabTest::where('name', $testName)->orWhere('code', $testName)->first();
                    if ($labTest) {
                        $rt = $emergencyLab->requestTests()->where('lab_test_id', $labTest->id)->first();
                        if ($rt && ! empty($rt->image_path)) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($rt->image_path);
                            $rt->update(['image_path' => null]);
                        }
                    }
                    unset($detailsTestAttachments[$testName]);
                }
            }
            $details['test_attachments'] = $detailsTestAttachments;
        }

        // معالجة النتائج والمرفقات الفردية لكل فحص (النمط الكلاسيكي)
        if ($request->has('results') && is_array($request->results)) {
            $incomingResults = $request->results;
            $this->autoCalculateEmergencyLipid($incomingResults, $emergencyLab);

            foreach ($incomingResults as $testId => $resultData) {
                $rt = $emergencyLab->requestTests()->where('lab_test_id', $testId)->first();
                $currentVal = $rt ? (is_string($rt->result) ? json_decode($rt->result, true) : $rt->result) : [];
                if (! is_array($currentVal)) {
                    $currentVal = ! empty($currentVal) ? ['value' => (string) $currentVal] : [];
                }

                if (is_array($resultData)) {
                    $merged = array_merge($currentVal, $resultData);
                } else {
                    $merged = array_merge($currentVal, ['value' => (string) $resultData]);
                }

                $updateData = [
                    'result' => json_encode($merged, JSON_UNESCAPED_UNICODE),
                ];

                // رفع مرفق فحص محدد إن وجد
                if ($request->hasFile("images.{$testId}")) {
                    $file = $request->file("images.{$testId}");
                    $fileName = time().'_test_'.$testId.'_'.$file->getClientOriginalName();
                    $filePath = $file->storeAs('emergency_lab_results', $fileName, 'public');
                    $updateData['image_path'] = $filePath;
                } elseif ($request->has("remove_image_{$testId}") && $request->input("remove_image_{$testId}") == '1') {
                    if ($rt && ! empty($rt->image_path)) {
                        \Illuminate\Support\Facades\Storage::disk('public')->delete($rt->image_path);
                    }
                    $updateData['image_path'] = null;
                }

                if ($rt) {
                    $rt->update($updateData);
                }
            }
        }

        // تحديد الحالة (مسودة قيد التنفيذ أو اعتماد نهائي)
        $action = $request->input('action', 'complete');
        $isDraft = ($action === 'draft') || ($request->input('status') === 'in_progress');
        $notes = $request->input('result') ?: ($request->input('notes') ?: $emergencyLab->notes);

        $emergencyLab->update([
            'status' => $isDraft ? 'in_progress' : 'completed',
            'completed_at' => $isDraft ? null : ($emergencyLab->completed_at ?? now()),
            'performed_by' => $emergencyLab->performed_by ?? $user->id,
            'verified_by' => $isDraft ? null : $user->id,
            'notes' => $notes,
            'details' => $details,
        ]);

        $msg = $isDraft
            ? 'تم حفظ مسودة نتائج التحاليل بنجاح (الطلب قيد التنفيذ).'
            : 'تم اعتماد نتائج تحاليل الطوارئ الطبية وإكمال الطلب بنجاح.';

        if ($request->filled('from_station') || $request->header('referer')) {
            return redirect()->route('staff.emergency-lab.show', $emergencyLab)->with('success', $msg);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * إلحاق تحاليل أو باقات إضافية لطلب الطوارئ وتحديث رسوم الكاشير
     */
    public function appendEmergencyLabTests(HttpRequest $request, \App\Models\EmergencyLabRequest $emergencyLab)
    {
        $user = Auth::user();

        if (! $user->hasAnyRole(['admin', 'receptionist', 'lab_staff', 'doctor', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بإضافة تحاليل');
        }

        $request->validate([
            'extra_lab_test_ids' => 'nullable|array',
            'extra_lab_test_ids.*' => 'integer|exists:lab_tests,id',
            'package_id' => 'nullable|integer|exists:packages,id',
        ]);

        $extraTestIds = array_map('intval', $request->extra_lab_test_ids ?? []);

        if ($request->filled('package_id')) {
            $package = \App\Models\Package::find($request->package_id);
            if ($package) {
                $pkgTestIds = $package->labTests()->pluck('lab_tests.id')->toArray();
                $extraTestIds = array_values(array_unique(array_merge($extraTestIds, $pkgTestIds)));
            }
        }

        if (empty($extraTestIds)) {
            return redirect()->back()->with('error', 'يرجى اختيار تحليل واحد على الأقل أو باقة طبية.');
        }

        // إلحاق التحاليل دون حذف التحاليل السابقة
        $emergencyLab->labTests()->syncWithoutDetaching($extraTestIds);

        // تحديث رسوم الطوارئ الموحدة في الكاشير
        if ($emergencyLab->emergency) {
            $emergencyCtrl = app(\App\Http\Controllers\EmergencyController::class);
            if (method_exists($emergencyCtrl, 'upsertUnifiedEmergencyPayment')) {
                $emergencyCtrl->upsertUnifiedEmergencyPayment($emergencyLab->emergency);
            }
        }

        return redirect()->route('staff.emergency-lab.show', $emergencyLab)
            ->with('success', 'تم إلحاق التحاليل الإضافية بنجاح وتحديث حساب الكاشير.');
    }

    /**
     * معاينة أو تحميل المرفق الطبي لتحاليل الطوارئ
     */
    public function emergencyLabAttachment(\App\Models\EmergencyLabRequest $emergencyLab, $testId = null)
    {
        $user = Auth::user();
        if (! $user->hasAnyRole(['lab_staff', 'admin', 'doctor', 'nurse', 'emergency_staff']) && ! $user->can('view emergencies') && ! $user->can('view lab tests')) {
            abort(403, 'غير مصرح لك بعرض هذا المرفق');
        }

        $path = null;
        $details = is_string($emergencyLab->details) ? json_decode($emergencyLab->details, true) : ($emergencyLab->details ?? []);
        $testAtts = $details['test_attachments'] ?? [];

        if ($testId) {
            $rt = $emergencyLab->requestTests()->where('lab_test_id', $testId)->first();
            $path = $rt?->image_path;

            if (! $path && is_array($testAtts)) {
                $tModel = \App\Models\LabTest::find($testId);
                $lookupKeys = array_filter([
                    $testId,
                    $tModel?->name,
                    'CBC (5-Part Diff)',
                    'CBC & Blood Film',
                    'Complete blood count & Differential',
                ]);
                foreach ($lookupKeys as $k) {
                    if (! empty($testAtts[$k])) {
                        $path = $testAtts[$k];
                        break;
                    }
                }
            }
        }

        if (! $path) {
            $path = $details['attachment'] ?? null;
        }

        if (! $path) {
            abort(404, 'لا يوجد ملف مرفق لهذا التحليل');
        }

        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->response($path);
        }

        $fullPath = storage_path('app/public/'.$path);
        if (file_exists($fullPath)) {
            return response()->file($fullPath);
        }

        abort(404, 'الملف المرفق غير موجود في وحدة التخزين');
    }

    /**
     * الحساب الآلي لمعادلات باقة الدهون (Friedewald) لطوارئ المختبر
     */
    protected function autoCalculateEmergencyLipid(array &$results, \App\Models\EmergencyLabRequest $emergencyLab): void
    {
        $tests = $emergencyLab->labTests->keyBy('id');
        $tg = null;
        $tc = null;
        $hdl = null;
        $vldlId = null;
        $ldlId = null;

        foreach ($results as $id => $item) {
            $test = $tests->get($id);
            $name = mb_strtolower(trim(($test?->name ?? '').' '.($item['test_name'] ?? '')));
            $val = isset($item['value']) && $item['value'] !== '' ? (float) str_replace(',', '', (string) $item['value']) : null;

            if (str_contains($name, 'triglyceride') || $name === 'tg' || str_contains($name, 'دهون ثلاثية')) {
                if ($val !== null && is_numeric($val)) {
                    $tg = $val;
                }
            } elseif ((str_contains($name, 'cholesterol') || $name === 'tc' || str_contains($name, 'كوليسترول'))
                    && ! str_contains($name, 'hdl') && ! str_contains($name, 'ldl') && ! str_contains($name, 'vldl')) {
                if ($val !== null && is_numeric($val)) {
                    $tc = $val;
                }
            } elseif (str_contains($name, 'hdl') || str_contains($name, 'نافع')) {
                if ($val !== null && is_numeric($val)) {
                    $hdl = $val;
                }
            } elseif (str_contains($name, 'vldl') || (str_contains($name, 'very') && str_contains($name, 'low'))) {
                $vldlId = $id;
            } elseif (str_contains($name, 'ldl') && ! str_contains($name, 'vldl')) {
                $ldlId = $id;
            }
        }

        if ($vldlId !== null && $tg !== null && $tg >= 0) {
            if (! isset($results[$vldlId]['value']) || trim((string) $results[$vldlId]['value']) === '') {
                $results[$vldlId]['value'] = (string) round($tg / 5, 1);
                $results[$vldlId]['notes'] = trim(($results[$vldlId]['notes'] ?? '').' [محسوب آلياً: TG / 5]');
            }
        }

        if ($ldlId !== null && $tc !== null && $hdl !== null && $tg !== null && $tc > 0 && $hdl > 0 && $tg >= 0) {
            if (! isset($results[$ldlId]['value']) || trim((string) $results[$ldlId]['value']) === '') {
                if ($tg < 400) {
                    $results[$ldlId]['value'] = (string) round($tc - $hdl - ($tg / 5), 1);
                    $results[$ldlId]['notes'] = trim(($results[$ldlId]['notes'] ?? '').' [محسوب آلياً: Friedewald Eq]');
                } else {
                    $results[$ldlId]['notes'] = trim(($results[$ldlId]['notes'] ?? '').' [⚠️ تنبيه سريري: TG >= 400 mg/dL - معادلة فريدوالد غير دقيقة]');
                }
            }
        }
    }

    /**
     * الحساب الآلي لمعادلات باقة الدهون لمصفوفة test_results
     */
    protected function autoCalculateLipidOnTestResults(array &$testResults): void
    {
        $tg = null;
        $tc = null;
        $hdl = null;
        $vldlKey = null;
        $ldlKey = null;

        foreach ($testResults as $key => $item) {
            $name = mb_strtolower(trim(($item['test_name'] ?? $key)));
            $val = isset($item['value']) && $item['value'] !== '' ? (float) str_replace(',', '', (string) $item['value']) : null;

            if (str_contains($name, 'triglyceride') || $name === 'tg' || str_contains($name, 'دهون ثلاثية')) {
                if ($val !== null && is_numeric($val)) {
                    $tg = $val;
                }
            } elseif ((str_contains($name, 'cholesterol') || $name === 'tc' || str_contains($name, 'كوليسترول'))
                    && ! str_contains($name, 'hdl') && ! str_contains($name, 'ldl') && ! str_contains($name, 'vldl')) {
                if ($val !== null && is_numeric($val)) {
                    $tc = $val;
                }
            } elseif (str_contains($name, 'hdl') || str_contains($name, 'نافع')) {
                if ($val !== null && is_numeric($val)) {
                    $hdl = $val;
                }
            } elseif (str_contains($name, 'vldl') || (str_contains($name, 'very') && str_contains($name, 'low'))) {
                $vldlKey = $key;
            } elseif (str_contains($name, 'ldl') && ! str_contains($name, 'vldl')) {
                $ldlKey = $key;
            }
        }

        if ($vldlKey !== null && $tg !== null && $tg >= 0) {
            if (! isset($testResults[$vldlKey]['value']) || trim((string) $testResults[$vldlKey]['value']) === '') {
                $testResults[$vldlKey]['value'] = (string) round($tg / 5, 1);
                $testResults[$vldlKey]['notes'] = trim(($testResults[$vldlKey]['notes'] ?? '').' [محسوب آلياً: TG / 5]');
            }
        }

        if ($ldlKey !== null && $tc !== null && $hdl !== null && $tg !== null && $tc > 0 && $hdl > 0 && $tg >= 0) {
            if (! isset($testResults[$ldlKey]['value']) || trim((string) $testResults[$ldlKey]['value']) === '') {
                if ($tg < 400) {
                    $testResults[$ldlKey]['value'] = (string) round($tc - $hdl - ($tg / 5), 1);
                    $testResults[$ldlKey]['notes'] = trim(($testResults[$ldlKey]['notes'] ?? '').' [محسوب آلياً: Friedewald Eq]');
                } else {
                    $testResults[$ldlKey]['notes'] = trim(($testResults[$ldlKey]['notes'] ?? '').' [⚠️ تنبيه سريري: TG >= 400 mg/dL - معادلة فريدوالد غير دقيقة]');
                }
            }
        }
    }
}
