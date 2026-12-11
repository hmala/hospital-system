<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\ConsultantAvailabilityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\DoctorVisitController;
use App\Http\Controllers\HospitalTreasuryController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientVisitController;
use App\Http\Controllers\RadiologyController;
use App\Http\Controllers\RadiologyTypeController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\StaffRequestController;
use App\Http\Controllers\SurgeryController;
use App\Http\Controllers\UserActivityController;
use App\Http\Controllers\UserLabTestGroupController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\UserMedicineGroupController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Ensure numeric IDs for {radiology} so '/radiology/types' isn't captured
Route::pattern('radiology', '[0-9]+');

// تبديل لغة النظام (عربي / إنجليزي)
// تم اعتماد مسار /locale/{locale} لتجنب تعارض /lang مع مجلد النظام الفعلي lang/ على سيرفرات هوستنجر LiteSpeed (حل خطأ 403 Forbidden)
Route::get('/locale/{locale}', function (string $locale, \Illuminate\Http\Request $request) {
    if (in_array($locale, ['ar', 'en'])) {
        session(['locale' => $locale]);
    }

    $referer = $request->header('referer');
    if ($referer && ! str_contains($referer, '/locale/') && ! str_contains($referer, '/lang/')) {
        return redirect()->to($referer);
    }

    return redirect()->back(fallback: '/');
})->name('lang.switch');

// مسارات بديلة متوافقة
Route::get('/lang/{locale}', function (string $locale) {
    if (in_array($locale, ['ar', 'en'])) {
        session(['locale' => $locale]);
    }

    return redirect()->back(fallback: '/');
});
Route::get('/set-locale/{locale}', function (string $locale) {
    if (in_array($locale, ['ar', 'en'])) {
        session(['locale' => $locale]);
    }

    return redirect()->back(fallback: '/');
});

Route::get('/', function () {
    if (Auth::check()) {
        $user = Auth::user();
        if ($user->hasRole('thaman')) {
            return redirect()->route('patients.index');
        }

        if ($user->hasRole(['nurse', 'تمريض']) || $user->user_type === 'nurse') {
            return redirect()->route('nursing-station.index');
        }

        if ($user->hasRole(['surgery_staff', 'موظف عمليات']) || $user->user_type === 'surgery_staff') {
            return redirect()->route('surgeries.index');
        }

        if ($user->hasRole(['الجراح', 'surgeon']) || ($user->doctor && $user->doctor->type === 'surgeon') || $user->name === 'حساب الجراحين') {
            return redirect()->route('surgeon-station.index');
        }

        if ($user->hasRole(['التخدير', 'anesthesiologist']) || ($user->doctor && ($user->doctor->type === 'anesthesiologist' || $user->doctor->type === 'anesthesia')) || in_array($user->name, ['حساب أطباء التخدير', 'حساب اطباء التخدير', 'جساب اطباء التخدير', 'حساب التخدير']) || $user->email === 'anth@hospital.com') {
            return redirect()->route('anesthesia-station.index');
        }

        if ($user->hasRole('doctor')) {
            return redirect()->route('doctor.visits.index');
        }

        if ($user->isInquiryStaff()) {
            return redirect()->route('inquiry.create');
        }

        return redirect('/dashboard');
    }

    return redirect('/login');
});

// Test route
Route::get('/test-cashier-data', function () {
    $pendingRequests = \App\Models\Request::with(['visit.patient.user', 'visit.doctor.user'])
        ->where('payment_status', 'pending')
        ->whereHas('visit', function ($q) {
            $q->where('status', '!=', 'cancelled');
        })
        ->orderBy('created_at', 'desc')
        ->paginate(15, ['*'], 'requests_page');

    return view('test-cashier-view', compact('pendingRequests'));
})->middleware('auth');

// (Removed) Temporary local-only admin reset route

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth'])
    ->name('dashboard');

require __DIR__.'/auth.php';

// Routes متاحة للجميع
Route::get('/departments', [DepartmentController::class, 'publicIndex'])
    ->name('departments.public');

// شاشة بث كاميرا الحاضنة للأب والأم (متاحة بالتوكن المؤقت)
Route::get('/baby-cam/{token}', [\App\Http\Controllers\NicuController::class, 'babyCamView'])
    ->name('nicu.baby-cam');

// التحقق العام من صحة التقرير الطبي لحالات الطوارئ عبر الـ QR Code
Route::get('/emergency/{emergency}/verify-report', [\App\Http\Controllers\EmergencyController::class, 'verifyReport'])
    ->name('emergency.verify-report');

// التحقق الإلكتروني الموقّع لتقارير قسم الإحصاء عبر الـ QR Code
Route::get('/statistics/verify/medical-certificate', [\App\Http\Controllers\Statistics\MedicalCertificateController::class, 'verify'])
    ->middleware('signed')
    ->name('statistics.medical-certificate.verify');
Route::get('/statistics/verify/patient-account', [\App\Http\Controllers\Statistics\PatientAccountStatementController::class, 'verify'])
    ->middleware('signed')
    ->name('statistics.patient-account.verify');
Route::get('/statistics/verify/outpatient-report', [\App\Http\Controllers\Statistics\OutpatientEmergencyReportController::class, 'verify'])
    ->middleware('signed')
    ->name('statistics.outpatient-report.verify');

// التقرير الطبي العام المعتمد لنتائج المختبر (متاح للمريض عبر الواتساب برابط مشفر وآمن)
Route::get('/lab/results/view/{request}', [\App\Http\Controllers\LabPublicReportController::class, 'view'])
    ->name('lab.public-report');

// مسار فتح وتحميل مرفقات التحاليل الطبية (متاح لكافة الكوادر الطبية والمريض الحامل للرمز المشفر)
Route::get('/lab/requests/{request}/attachment', [\App\Http\Controllers\LabStaffController::class, 'attachment'])
    ->name('lab.attachment');

// شاشة عرض قائمة انتظار وتدفق العمليات العامة لشاشات العرض والـ TV (Public OR Flight Board Display Screen)
Route::get('/surgeries/waiting', [\App\Http\Controllers\SurgeryController::class, 'waitingList'])
    ->name('surgeries.waiting');

// مسارات شاشات الطابور والاستدعاء (Queue & Calling Display Screens)
Route::prefix('queue')->name('queue.')->group(function () {
    Route::get('/live', [\App\Http\Controllers\DoctorQueueController::class, 'liveDisplay'])->name('live');
    Route::get('/doctor', [\App\Http\Controllers\DoctorQueueController::class, 'liveDisplay']);
    Route::get('/room/{roomNumber}', [\App\Http\Controllers\DoctorQueueController::class, 'roomDisplay'])->name('room.display');
    Route::get('/room/{roomNumber}/data', [\App\Http\Controllers\DoctorQueueController::class, 'roomQueueData'])->name('room.data');
    Route::post('/assign-room', [\App\Http\Controllers\DoctorQueueController::class, 'assignDoctorRoom'])->name('assign-room');
    Route::get('/available-doctors', [\App\Http\Controllers\DoctorQueueController::class, 'availableDoctorsList'])->name('available-doctors');
    Route::get('/doctor/{doctor}', [\App\Http\Controllers\DoctorQueueController::class, 'display'])->name('doctor.display');
    Route::get('/doctor/{doctor}/data', [\App\Http\Controllers\DoctorQueueController::class, 'queueData'])->name('doctor.data');
    Route::get('/all', [\App\Http\Controllers\DoctorQueueController::class, 'allClinicsDisplay'])->name('all.display');
    Route::get('/all/data', [\App\Http\Controllers\DoctorQueueController::class, 'allClinicsData'])->name('all.data');
    Route::get('/tts', [\App\Http\Controllers\DoctorQueueController::class, 'tts'])->name('tts');

    // إجراءات التحكم بالطابور (للأطباء وموظفي الاستقبال)
    Route::middleware(['auth'])->group(function () {
        Route::post('/doctor/{doctor}/call-next', [\App\Http\Controllers\DoctorQueueController::class, 'callNext'])->name('call-next');
        Route::post('/appointment/{appointment}/call-specific', [\App\Http\Controllers\DoctorQueueController::class, 'callSpecific'])->name('call-specific');
        Route::post('/appointment/{appointment}/recall', [\App\Http\Controllers\DoctorQueueController::class, 'recall'])->name('recall');
        Route::post('/appointment/{appointment}/start-consultation', [\App\Http\Controllers\DoctorQueueController::class, 'startConsultation'])->name('start-consultation');
        Route::post('/appointment/{appointment}/skip', [\App\Http\Controllers\DoctorQueueController::class, 'skip'])->name('skip');
    });
});

// API routes بدون أي middleware
Route::withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Auth\Middleware\Authenticate::class])->group(function () {
    Route::post('/api/consultant-availability/bulk-update', [ConsultantAvailabilityController::class, 'bulkUpdate'])->name('api.consultant-availability.bulk-update');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // إدارة العيادات والأقسام وصالات العمليات (استثناء index لأنه متاح للجميع)
    Route::get('/departments/admin', [DepartmentController::class, 'index'])
        ->name('departments.admin');
    Route::get('/departments/list', [DepartmentController::class, 'index'])
        ->name('departments.index');
    Route::get('/departments/managers/search', [DepartmentController::class, 'searchManagers'])
        ->name('departments.managers.search');
    Route::post('/departments/or-locations', [DepartmentController::class, 'storeOrLocation'])
        ->name('departments.or-locations.store');
    Route::patch('/departments/or-locations/{location}', [DepartmentController::class, 'updateOrLocation'])
        ->name('departments.or-locations.update');
    Route::delete('/departments/or-locations/{location}', [DepartmentController::class, 'destroyOrLocation'])
        ->name('departments.or-locations.destroy');
    Route::post('/departments/theaters', [DepartmentController::class, 'storeTheater'])
        ->name('departments.theaters.store');
    Route::patch('/departments/theaters/{theater}', [DepartmentController::class, 'updateTheater'])
        ->name('departments.theaters.update');
    Route::delete('/departments/theaters/{theater}', [DepartmentController::class, 'destroyTheater'])
        ->name('departments.theaters.destroy');
    Route::resource('departments', DepartmentController::class)->except(['index']);

    // إدارة الأطباء
    Route::resource('doctors', DoctorController::class);
    Route::patch('/doctors/{doctor}/availability', [DoctorController::class, 'updateAvailability'])->name('doctors.update-availability');
    Route::post('/doctors/{doctor}/upload-signature', [DoctorController::class, 'uploadSignature'])->name('doctors.upload-signature');
    Route::get('/doctors/{doctor}/signature', [DoctorController::class, 'signature'])->name('doctors.signature');

    // إدارة توفر الأطباء الاستشاريين (لموظف الاستقبال)
    Route::get('/consultant-availability', [ConsultantAvailabilityController::class, 'index'])
        ->name('consultant-availability.index');
    Route::get('/consultant-availability/live-status', [ConsultantAvailabilityController::class, 'liveStatus'])
        ->name('consultant-availability.live-status');
    Route::get('/consultant-availability/search-follow-ups', [ConsultantAvailabilityController::class, 'searchFollowUps'])
        ->name('consultant-availability.search-follow-ups');
    Route::get('/consultant-availability/financial-movements', [ConsultantAvailabilityController::class, 'financialMovements'])
        ->name('consultant-availability.financial-movements');
    Route::get('/consultant-availability/financial-movements/print', [ConsultantAvailabilityController::class, 'printFinancialMovements'])
        ->name('consultant-availability.financial-movements.print');
    Route::post('/consultant-availability/financial-movements/{revenue}/update-shares', [ConsultantAvailabilityController::class, 'updateRevenueShares'])
        ->name('consultant-availability.financial-movements.update-shares');
    Route::get('/consultant-availability/financial-movements/export', [ConsultantAvailabilityController::class, 'exportFinancialMovements'])
        ->name('consultant-availability.financial-movements.export');
    Route::get('/consultant-availability/doctor-accounts', [ConsultantAvailabilityController::class, 'doctorAccounts'])
        ->name('consultant-availability.doctor-accounts');
    Route::get('/consultant-availability/doctor-accounts/{doctor}', [ConsultantAvailabilityController::class, 'doctorAccount'])
        ->name('consultant-availability.doctor-account');
    Route::get('/consultant-availability/doctor-accounts/{doctor}/export', [ConsultantAvailabilityController::class, 'exportDoctorAccount'])
        ->name('consultant-availability.doctor-account.export');
    Route::post('/consultant-availability/doctor-accounts/{doctor}/payout', [ConsultantAvailabilityController::class, 'doctorPayout'])
        ->name('consultant-availability.doctor-payout');
    Route::get('/consultant-availability/doctor-payouts/{id}/print', [ConsultantAvailabilityController::class, 'printDoctorPayout'])
        ->name('consultant-availability.doctor-payout.print');
    Route::post('/consultant-availability/doctor-payouts/{id}/reverse', [ConsultantAvailabilityController::class, 'reverseDoctorPayout'])
        ->name('consultant-availability.doctor-payout.reverse');

    // خزينة المستشفى المركزية وحركة النقدية والمصروفات
    Route::prefix('treasury')->name('treasury.')->group(function () {
        Route::get('/', [HospitalTreasuryController::class, 'index'])->name('index');
        Route::post('/expense', [HospitalTreasuryController::class, 'storeExpense'])->name('expense.store');
        Route::post('/income', [HospitalTreasuryController::class, 'storeIncome'])->name('income.store');
        Route::get('/export', [HospitalTreasuryController::class, 'export'])->name('export');
        Route::delete('/{transaction}', [HospitalTreasuryController::class, 'destroy'])->name('destroy');
    });

    // سجل حركات ونشاط الموظفين والرقابة الإدارية
    Route::prefix('activity-logs')->name('activity-logs.')->group(function () {
        Route::get('/', [UserActivityController::class, 'index'])->name('index');
        Route::get('/feed-ajax', [UserActivityController::class, 'feedAjax'])->name('feed-ajax');
        Route::get('/export', [UserActivityController::class, 'export'])->name('export');
        Route::post('/purge', [UserActivityController::class, 'purgeOld'])->name('purge');
    });

    // مركز مزامنة وسحب قاعدة البيانات من هوستنجر (محلي فقط - حظر تام على الإنتاج لحماية قاعدة البيانات)
    if (app()->environment(['local', 'testing'])) {
        Route::prefix('system/database-sync')->name('system.database-sync.')->group(function () {
            Route::get('/', [\App\Http\Controllers\DatabaseSyncController::class, 'index'])->name('index');
            Route::post('/test', [\App\Http\Controllers\DatabaseSyncController::class, 'test'])->name('test');
            Route::post('/pull', [\App\Http\Controllers\DatabaseSyncController::class, 'pull'])->name('pull');
        });
    }

    Route::get('/debug-user', function () {
        return \App\Models\User::with(['roles', 'permissions'])->limit(10)->get();
    });
    Route::get('/consultant-availability/test', [ConsultantAvailabilityController::class, 'test'])->name('consultant-availability.test');
    Route::get('/consultant-availability/simple', [ConsultantAvailabilityController::class, 'simple'])->name('consultant-availability.simple');
    Route::get('/test-link', function () {
        return view('test_link');
    })->name('test-link');
    Route::get('/test-consultant-login', function () {
        $user = \App\Models\User::where('email', 'reception@hospital.com')->first();
        if ($user) {
            \Illuminate\Support\Facades\Auth::login($user);

            return redirect('/consultant-availability')->with('success', 'تم تسجيل الدخول بنجاح');
        }

        return 'User not found';
    })->name('test-consultant-login');
    Route::post('/test-login', function (\Illuminate\Http\Request $request) {
        $credentials = $request->only('email', 'password');
        if (\Illuminate\Support\Facades\Auth::attempt($credentials)) {
            return redirect('/dashboard');
        }

        return back()->withErrors(['email' => 'Invalid credentials']);
    })->name('test-login');
    Route::patch('/consultant-availability/{doctor}', [ConsultantAvailabilityController::class, 'updateAvailability'])->name('consultant-availability.update');
    Route::post('/consultant-availability/bulk-update', [ConsultantAvailabilityController::class, 'bulkUpdate'])->name('consultant-availability.bulk-update');

    // إدارة جدول توفر ودوام التمريض وتوزيع الطوابق
    Route::get('/nurse-availability', [\App\Http\Controllers\NurseAvailabilityController::class, 'index'])->name('nurse-availability.index');
    Route::post('/nurse-availability/{nurse}/update-availability', [\App\Http\Controllers\NurseAvailabilityController::class, 'updateAvailability'])->name('nurse-availability.update-availability');
    Route::post('/nurse-availability/{nurse}/update-floor', [\App\Http\Controllers\NurseAvailabilityController::class, 'updateFloor'])->name('nurse-availability.update-floor');
    Route::post('/nurse-availability/{nurse}/update-shift', [\App\Http\Controllers\NurseAvailabilityController::class, 'updateShift'])->name('nurse-availability.update-shift');
    Route::post('/nurse-availability/bulk-update', [\App\Http\Controllers\NurseAvailabilityController::class, 'bulkUpdate'])->name('nurse-availability.bulk-update');
    Route::get('/nurse/off-duty', [\App\Http\Controllers\NurseAvailabilityController::class, 'offDuty'])->name('nurse.off-duty');
    Route::get('/nurse/check-access', [\App\Http\Controllers\NurseAvailabilityController::class, 'checkAccess'])->name('nurse.check-access');

    // رقابة المخازن الفرعية والعهد التمريضية لمشرف التمريض والإدارة
    Route::prefix('nursing-sub-stores')->name('nursing-sub-stores.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NursingSubStoreController::class, 'index'])->name('index');
        Route::post('/{location}/assign-custodian', [\App\Http\Controllers\NursingSubStoreController::class, 'assignCustodian'])->name('assign-custodian');
        Route::get('/{location}', [\App\Http\Controllers\NursingSubStoreController::class, 'show'])->name('show');
    });

    // إدارة ورقابة مخزن وعُهد صالات العمليات لكادر العمليات والإدارة
    Route::prefix('surgery-store')->name('surgery-store.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SurgeryStoreController::class, 'index'])->name('index');
        Route::post('/{location}/assign-custodian', [\App\Http\Controllers\SurgeryStoreController::class, 'assignCustodian'])->name('assign-custodian');
        Route::get('/{location}', [\App\Http\Controllers\SurgeryStoreController::class, 'show'])->name('show');
    });

    // إدارة ورقابة مخزن وعُهد قسم الخدج والحاضنات المربوط بالمخزن الرئيسي (دخول مباشر ديناميكي)
    Route::prefix('nicu-store')->name('nicu-store.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NicuStoreController::class, 'index'])->name('index');
        Route::post('/store-location', [\App\Http\Controllers\NicuStoreController::class, 'updateStoreLocation'])->name('update-location');
        Route::post('/{location}/assign-custodian', [\App\Http\Controllers\NicuStoreController::class, 'assignCustodian'])->name('assign-custodian');
        Route::post('/{location}/dispense', [\App\Http\Controllers\NicuStoreController::class, 'dispenseDepartmentItem'])->name('dispense');
        Route::get('/{location}', [\App\Http\Controllers\NicuStoreController::class, 'show'])->name('show');
    });

    // إدارة ورقابة مخزن وعُهد قسم الطوارئ المربوط بالمخزن الرئيسي
    Route::prefix('emergency-store')->name('emergency-store.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EmergencyStoreController::class, 'index'])->name('index');
        Route::get('/{location}', [\App\Http\Controllers\EmergencyStoreController::class, 'show'])->name('show');
    });

    // إدارة ورقابة مخزن وعُهد قسم المختبر المربوط بالمخزن الرئيسي
    Route::prefix('lab-store')->name('lab-store.')->group(function () {
        Route::get('/', [\App\Http\Controllers\LabStoreController::class, 'index'])->name('index');
        Route::get('/{location}', [\App\Http\Controllers\LabStoreController::class, 'show'])->name('show');
    });

    // إدارة المرضى
    Route::get('/patients/insurance-alerts-poll', [PatientController::class, 'insuranceAlertsPoll'])->name('patients.insurance-alerts-poll');
    Route::patch('/patients/{patient}/quick-update', [PatientController::class, 'quickUpdate'])->name('patients.quick-update');
    Route::resource('patients', PatientController::class);
    Route::get('/patients/search', [PatientController::class, 'search'])->name('patients.search');

    // إدارة المستخدمين (للمشرف فقط)
    Route::resource('users', UserManagementController::class);
    Route::patch('/users/{user}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('users.toggle-status');

    // روابط القائمة الجانبية يمكن لمسؤولي النظام تعديل رؤية كل رابط
    Route::resource('sidebar-links', \App\Http\Controllers\SidebarLinkController::class);

    // إدارة الأجهزة الطبية
    Route::resource('medical-devices', \App\Http\Controllers\MedicalDeviceController::class);

    // إدارة الأدوار والصلاحيات (للمشرف فقط)
    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleManagementController::class, 'rolesIndex'])->name('index');
        Route::get('/create', [RoleManagementController::class, 'rolesCreate'])->name('create');
        Route::post('/', [RoleManagementController::class, 'rolesStore'])->name('store');
        Route::get('/{role}/edit', [RoleManagementController::class, 'rolesEdit'])->name('edit');
        Route::put('/{role}', [RoleManagementController::class, 'rolesUpdate'])->name('update');
        Route::delete('/{role}', [RoleManagementController::class, 'rolesDestroy'])->name('destroy');
        Route::post('/{role}/toggle-permission', [RoleManagementController::class, 'togglePermission'])->name('toggle-permission');
        Route::get('/{role}/users', [RoleManagementController::class, 'roleUsers'])->name('users');
    });

    Route::prefix('permissions')->name('permissions.')->group(function () {
        Route::get('/', [RoleManagementController::class, 'permissionsIndex'])->name('index');
        Route::get('/create', [RoleManagementController::class, 'permissionsCreate'])->name('create');
        Route::post('/', [RoleManagementController::class, 'permissionsStore'])->name('store');
        Route::delete('/{permission}', [RoleManagementController::class, 'permissionsDestroy'])->name('destroy');
    });

    // إدارة المواعيد
    Route::resource('appointments', AppointmentController::class);

    // حجز رقود مبدئي مستقل (عرض، إنشاء، حفظ، تعديل، تحديث، حذف)
    Route::resource('bed-reservations', \App\Http\Controllers\BedReservationController::class)->except(['show']);
    // علامة دخول المريض للغرفة
    Route::post('bed-reservations/{reservation}/confirm', [\App\Http\Controllers\BedReservationController::class, 'confirm'])
        ->name('bed-reservations.confirm');
    Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->name('appointments.confirm');
    Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'complete'])->name('appointments.complete');
    Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');
    Route::get('/appointments/{appointment}/print', [AppointmentController::class, 'printSlip'])->name('appointments.print');
    Route::get('/appointments/available-slots', [AppointmentController::class, 'getAvailableSlots'])->name('appointments.available-slots');

    // مسارات الاستعلامات - يجب أن تأتي قبل resource
    Route::get('/inquiry/search', [InquiryController::class, 'search'])->name('inquiry.search');
    Route::get('/inquiry/search/patients', [InquiryController::class, 'searchPatients'])->name('inquiry.search.patients');
    Route::get('/inquiry/occupancy', [InquiryController::class, 'occupancy'])->name('inquiry.occupancy');
    Route::get('/inquiry/patients/history/{patient?}', [InquiryController::class, 'patientHistory'])->name('inquiry.patients.history');
    Route::get('/inquiry/patients/{patient}/dossier/print', [InquiryController::class, 'printPatientDossier'])->name('inquiry.patients.dossier.print');
    Route::post('/inquiry/patients/{patient}/documents', [InquiryController::class, 'uploadPatientDocument'])->name('inquiry.patients.documents.upload');
    Route::get('/inquiry/documents/{document}/file', [InquiryController::class, 'serveDocumentFile'])->name('inquiry.documents.file');
    Route::delete('/inquiry/documents/{document}', [InquiryController::class, 'deletePatientDocument'])->name('inquiry.documents.delete');
    Route::get('/inquiry/check-active-booking', [InquiryController::class, 'checkActiveBooking'])->name('inquiry.check-active-booking');
    Route::post('/inquiry/notify-insurance-incomplete', [InquiryController::class, 'notifyInsuranceIncomplete'])->name('inquiry.notify-insurance-incomplete');
    Route::resource('inquiry', InquiryController::class);

    // إدارة المشتريات والمستودع
    Route::prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SupplierController::class, 'index'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view suppliers'])
            ->name('index');
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|create suppliers'])->group(function () {
            Route::get('/create', [\App\Http\Controllers\SupplierController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\SupplierController::class, 'store'])->name('store');
        });
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|edit suppliers|create suppliers'])->group(function () {
            Route::get('/{supplier}/edit', [\App\Http\Controllers\SupplierController::class, 'edit'])->name('edit');
            Route::put('/{supplier}', [\App\Http\Controllers\SupplierController::class, 'update'])->name('update');
            Route::post('/{id}/restore', [\App\Http\Controllers\SupplierController::class, 'restore'])->name('restore');
        });
        Route::delete('/{supplier}', [\App\Http\Controllers\SupplierController::class, 'destroy'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|delete suppliers|create suppliers'])
            ->name('destroy');
    });

    Route::prefix('supplier-returns')->name('supplier-returns.')
        ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view purchases|create purchases|view suppliers'])
        ->group(function () {
            Route::get('/', [\App\Http\Controllers\SupplierReturnController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\SupplierReturnController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\SupplierReturnController::class, 'store'])->name('store');
            Route::get('/{supplierReturn}', [\App\Http\Controllers\SupplierReturnController::class, 'show'])->name('show');
            Route::get('/{supplierReturn}/print', [\App\Http\Controllers\SupplierReturnController::class, 'print'])->name('print');
        });

    Route::prefix('products')->name('products.')->group(function () {
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view products'])->group(function () {
            Route::get('/', [\App\Http\Controllers\ProductController::class, 'index'])->name('index');
            Route::get('/print-all', [\App\Http\Controllers\ProductController::class, 'printAllBarcodes'])->name('print-all');
            Route::get('/{product}/barcode', [\App\Http\Controllers\ProductController::class, 'showBarcode'])->name('barcode');
        });
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|create products'])->group(function () {
            Route::get('/create', [\App\Http\Controllers\ProductController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\ProductController::class, 'store'])->name('store');
        });
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|edit products'])->group(function () {
            Route::get('/{product}/edit', [\App\Http\Controllers\ProductController::class, 'edit'])->name('edit');
            Route::put('/{product}', [\App\Http\Controllers\ProductController::class, 'update'])->name('update');
        });
        Route::delete('/{product}', [\App\Http\Controllers\ProductController::class, 'destroy'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|delete products'])
            ->name('destroy');
    });

    Route::prefix('purchases')->name('purchases.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PurchaseController::class, 'index'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view purchases'])
            ->name('index');
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|create purchases'])->group(function () {
            Route::get('/create', [\App\Http\Controllers\PurchaseController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\PurchaseController::class, 'store'])->name('store');
        });
        Route::get('/{purchase}', [\App\Http\Controllers\PurchaseController::class, 'show'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view purchases'])
            ->name('show');
        Route::middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|edit purchases'])->group(function () {
            Route::get('/{purchase}/edit', [\App\Http\Controllers\PurchaseController::class, 'edit'])->name('edit');
            Route::put('/{purchase}', [\App\Http\Controllers\PurchaseController::class, 'update'])->name('update');
            Route::post('/{purchase}/receive', [\App\Http\Controllers\PurchaseController::class, 'receive'])->name('receive');
        });
        Route::delete('/{purchase}', [\App\Http\Controllers\PurchaseController::class, 'destroy'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|delete purchases'])
            ->name('destroy');
    });

    Route::prefix('barcodes')->name('barcodes.')->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view products|view stock_batches|view purchases'])->group(function () {
        Route::get('/', [\App\Http\Controllers\BarcodeController::class, 'index'])->name('index');
        Route::get('/batch/{batch}', [\App\Http\Controllers\BarcodeController::class, 'show'])->name('show');
        Route::get('/all', [\App\Http\Controllers\BarcodeController::class, 'printAll'])->name('all');
        Route::get('/purchase/{purchase}', [\App\Http\Controllers\BarcodeController::class, 'showPurchaseBarcodes'])->name('purchase');
        Route::post('/print-multiple', [\App\Http\Controllers\BarcodeController::class, 'printMultiple'])->name('print_multiple');
    });

    Route::middleware(['auth', 'role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view inventory|view stock_batches|view purchases|create purchases'])->group(function () {
        Route::get('/inventory', [\App\Http\Controllers\InventoryController::class, 'index'])
            ->name('inventory.index');
        Route::get('/inventory/print', [\App\Http\Controllers\InventoryController::class, 'printReport'])
            ->name('inventory.print');
        Route::get('/inventory/reports', [\App\Http\Controllers\InventoryReportsController::class, 'index'])
            ->name('inventory.reports.index');
        Route::get('/inventory/reports/issued', [\App\Http\Controllers\InventoryReportsController::class, 'issued'])
            ->name('inventory.reports.issued');
        Route::get('/inventory/reports/issued/print', [\App\Http\Controllers\InventoryReportsController::class, 'issuedPrint'])
            ->name('inventory.reports.issued.print');
        Route::get('/inventory/reports/received', [\App\Http\Controllers\InventoryReportsController::class, 'received'])
            ->name('inventory.reports.received');
        Route::get('/inventory/reports/received/print', [\App\Http\Controllers\InventoryReportsController::class, 'receivedPrint'])
            ->name('inventory.reports.received.print');

        Route::get('/inventory/low-stock', [\App\Http\Controllers\InventoryController::class, 'lowStock'])
            ->name('inventory.low_stock');

        Route::get('/inventory/expiring', [\App\Http\Controllers\InventoryController::class, 'expiring'])
            ->name('inventory.expiring');

        Route::prefix('inventory/opening-balance')->name('inventory.opening-balance.')->group(function () {
            Route::get('/', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'store'])->name('store');
            Route::get('/{batch}/edit', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'edit'])->name('edit');
            Route::put('/{batch}', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'update'])->name('update');
            Route::delete('/{batch}', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'destroy'])->name('destroy');
            Route::post('/migrate/{purchase}', [\App\Http\Controllers\InventoryOpeningBalanceController::class, 'migrateLegacyPurchase'])->name('migrate');
        });
    });

    Route::prefix('stock-transfers')->name('stock-transfers.')->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|manage nicu store|view stock transfers|view stock transfer requests|create stock transfer requests|nurse|head_nurse|nicu_nurse|nicu_doctor|nicu_staff|icu_nurse|surgery_staff|surgery_nurse|anesthesia|surgeon'])->group(function () {
        Route::get('/create', [\App\Http\Controllers\StockTransferController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\StockTransferController::class, 'store'])
            ->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|view stock transfers'])
            ->name('store');
        Route::post('/requests', [\App\Http\Controllers\StockTransferController::class, 'storeRequest'])->name('requests.store');
        Route::get('/requests', [\App\Http\Controllers\StockTransferController::class, 'indexRequests'])->name('requests.index');
        Route::get('/requests/{stockTransferRequest}', [\App\Http\Controllers\StockTransferController::class, 'showRequest'])->name('requests.show');
        Route::get('/requests/{stockTransferRequest}/print', [\App\Http\Controllers\StockTransferController::class, 'printRequest'])->name('requests.print');
        Route::get('/requests/{stockTransferRequest}/edit', [\App\Http\Controllers\StockTransferController::class, 'editRequest'])->name('requests.edit');
        Route::put('/requests/{stockTransferRequest}', [\App\Http\Controllers\StockTransferController::class, 'updateRequest'])->name('requests.update');
        Route::delete('/requests/{stockTransferRequest}', [\App\Http\Controllers\StockTransferController::class, 'destroyRequest'])->name('requests.destroy');
        Route::post('/requests/{stockTransferRequest}/approve', [\App\Http\Controllers\StockTransferController::class, 'approveRequest'])->name('requests.approve');
        Route::post('/requests/{stockTransferRequest}/reject', [\App\Http\Controllers\StockTransferController::class, 'rejectRequest'])->name('requests.reject');
        Route::post('/requests/{stockTransferRequest}/receive', [\App\Http\Controllers\StockTransferController::class, 'receiveRequest'])->name('requests.receive');
        Route::get('/returns/create', [\App\Http\Controllers\StockTransferController::class, 'createReturn'])->name('returns.create');
        Route::post('/returns', [\App\Http\Controllers\StockTransferController::class, 'storeReturn'])->name('returns.store');
    });

    Route::prefix('locations')->name('locations.')->middleware(['role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage inventory|manage locations'])->group(function () {
        Route::get('/', [\App\Http\Controllers\LocationController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\LocationController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\LocationController::class, 'store'])->name('store');
        Route::get('/{location}', [\App\Http\Controllers\LocationController::class, 'show'])->name('show');
        Route::get('/{location}/edit', [\App\Http\Controllers\LocationController::class, 'edit'])->name('edit');
        Route::put('/{location}', [\App\Http\Controllers\LocationController::class, 'update'])->name('update');
        Route::delete('/{location}', [\App\Http\Controllers\LocationController::class, 'destroy'])->name('destroy');
    });

    // مسارات فئات ونسب الضمان الصحي الوطني
    Route::prefix('health-insurance-categories')->name('health-insurance-categories.')->group(function () {
        Route::get('/', [\App\Http\Controllers\HealthInsuranceCategoryController::class, 'index'])->name('index');
        Route::put('/stay-tiers/{tier}', [\App\Http\Controllers\HealthInsuranceCategoryController::class, 'updateStayTier'])->name('stay-tiers.update');
        Route::post('/stay-tiers/standard-price', [\App\Http\Controllers\HealthInsuranceCategoryController::class, 'updateStandardPrice'])->name('stay-tiers.standard-price');
        Route::put('/{category}', [\App\Http\Controllers\HealthInsuranceCategoryController::class, 'update'])->name('update');
        Route::get('/api/all', [\App\Http\Controllers\HealthInsuranceCategoryController::class, 'getCategoriesJson'])->name('api.all');
    });

    // مسارات مطالبات وسجلات الضمان الصحي
    Route::prefix('insurance-claims')->name('insurance.claims.')->group(function () {
        Route::get('/', [\App\Http\Controllers\HealthInsuranceClaimController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\HealthInsuranceClaimController::class, 'export'])->name('export');
        Route::post('/batches/{batch}/submit', [\App\Http\Controllers\HealthInsuranceClaimController::class, 'submitBatch'])->name('batches.submit');
        Route::post('/batches/{batch}/collect', [\App\Http\Controllers\HealthInsuranceClaimController::class, 'collectBatch'])->name('batches.collect');
    });

    // مسارات الكاشير (Cashier Routes)
    Route::prefix('cashier')->name('cashier.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CashierController::class, 'index'])->name('index');
        Route::get('/payment/{appointment}', [\App\Http\Controllers\CashierController::class, 'showPaymentForm'])->name('payment.form');
        Route::post('/payment/{appointment}', [\App\Http\Controllers\CashierController::class, 'processPayment'])->name('payment.process');
        Route::get('/request-payment/{request}', [\App\Http\Controllers\CashierController::class, 'showRequestPaymentForm'])->name('request.payment.form');
        Route::post('/request-payment/{request}', [\App\Http\Controllers\CashierController::class, 'processRequestPayment'])->name('request.payment.process');
        Route::post('/request/{request}/cancel', [\App\Http\Controllers\CashierController::class, 'cancelRequest'])->name('request.cancel');
        Route::post('/request-payment/{request}/extra-services', [\App\Http\Controllers\CashierController::class, 'addRequestExtraService'])->name('request.extra-services.add');
        Route::delete('/request-payment/{request}/extra-services/{extraService}', [\App\Http\Controllers\CashierController::class, 'removeRequestExtraService'])->name('request.extra-services.remove');
        Route::post('/request-refund/{request}', [\App\Http\Controllers\CashierController::class, 'processRequestRefund'])->name('request.refund.process');
        Route::post('/request-refund/{request}/partial/{cancelId}', [\App\Http\Controllers\CashierController::class, 'processPartialLabRefund'])->name('request.partial-refund.process');
        Route::post('/emergency-refund/{emergency}', [\App\Http\Controllers\CashierController::class, 'processEmergencyRefund'])->name('emergency.refund.process');
        Route::post('/emergency-request-refund/{type}/{id}', [\App\Http\Controllers\CashierController::class, 'processEmergencyRequestRefund'])->name('emergency.request.refund.process');
        Route::get('/emergency-payment/{payment}', [\App\Http\Controllers\CashierController::class, 'showEmergencyPaymentForm'])->name('emergency.payment.form');
        Route::post('/emergency-payment/{payment}', [\App\Http\Controllers\CashierController::class, 'processEmergencyPayment'])->name('emergency.payment.process');
        Route::get('/patients/search', [\App\Http\Controllers\CashierController::class, 'searchPatients'])->name('patients.search');
        Route::post('/other-payment/quick-report', [\App\Http\Controllers\CashierController::class, 'storeQuickReportPayment'])->name('other.payment.quick-store');
        Route::get('/other-payment/{payment}', [\App\Http\Controllers\CashierController::class, 'showOtherPaymentForm'])->name('other.payment.form');
        Route::post('/other-payment/{payment}', [\App\Http\Controllers\CashierController::class, 'processOtherPayment'])->name('other.payment.process');
        Route::post('/other-payment/{payment}/cancel', [\App\Http\Controllers\CashierController::class, 'cancelOtherPayment'])->name('other.payment.cancel');
        Route::get('/emergency/payment-status', [\App\Http\Controllers\EmergencyController::class, 'paymentStatus'])->name('emergency.payment.status');
        Route::get('/surgeries', [\App\Http\Controllers\SurgeryCashierController::class, 'surgeriesIndex'])->name('surgeries.index');
        Route::get('/surgeries/paid', [\App\Http\Controllers\SurgeryCashierController::class, 'surgeriesPaid'])->name('surgeries.paid');
        Route::get('/surgeries/hospitality-report', [\App\Http\Controllers\SurgeryCashierController::class, 'hospitalityMealsReport'])->name('surgeries.hospitality-report');
        Route::get('/surgeries/reports-report', [\App\Http\Controllers\SurgeryCashierController::class, 'paidReportsReport'])->name('surgeries.reports-report');
        Route::get('/surgeries/voided-report', [\App\Http\Controllers\SurgeryCashierController::class, 'voidedReceiptsReport'])->name('surgeries.voided-report');
        Route::get('/surgeries/doctor-accounts', [\App\Http\Controllers\SurgeryCashierController::class, 'surgeryDoctorAccounts'])->name('surgeries.doctor-accounts');
        Route::get('/surgeries/doctor-accounts/{doctor}', [\App\Http\Controllers\SurgeryCashierController::class, 'surgeryDoctorAccount'])->name('surgeries.doctor-account');
        Route::post('/surgeries/doctor-accounts/{doctor}/payout', [\App\Http\Controllers\SurgeryCashierController::class, 'surgeryDoctorPayout'])->name('surgeries.doctor-payout');
        Route::post('/surgeries/doctor-accounts/{doctor}/settle-surgery/{surgery}', [\App\Http\Controllers\SurgeryCashierController::class, 'settleSingleSurgeryDoctorDue'])->name('surgeries.settle-single-surgery');
        Route::get('/surgeries/{surgery}/payment', [\App\Http\Controllers\SurgeryCashierController::class, 'showSurgeryPaymentForm'])->name('surgeries.payment.form');
        Route::post('/surgeries/{surgery}/payment', [\App\Http\Controllers\SurgeryCashierController::class, 'processSurgeryPayment'])->name('surgeries.payment.process');
        Route::post('/surgeries/{surgery}/copay', [\App\Http\Controllers\SurgeryCashierController::class, 'updateSurgeryCopay'])->name('surgeries.copay.update');
        Route::post('/surgeries/{surgery}/final-discharge', [\App\Http\Controllers\SurgeryCashierController::class, 'finalDischarge'])->name('surgeries.final-discharge');
        Route::post('/surgeries/{surgery}/refund', [\App\Http\Controllers\SurgeryCashierController::class, 'processSurgeryRefund'])->name('surgeries.payment.refund');
        Route::post('/surgeries/{surgery}/extra-services', [\App\Http\Controllers\SurgeryCashierController::class, 'addSurgeryExtraService'])->name('surgeries.extra-services.add');
        Route::patch('/surgeries/{surgery}/extra-services/{extraService}', [\App\Http\Controllers\SurgeryCashierController::class, 'updateSurgeryExtraService'])->name('surgeries.extra-services.update');
        Route::delete('/surgeries/{surgery}/extra-services/{extraService}', [\App\Http\Controllers\SurgeryCashierController::class, 'removeSurgeryExtraService'])->name('surgeries.extra-services.remove');
        Route::delete('/surgeries/{surgery}/lab-tests/{labTest}', [\App\Http\Controllers\SurgeryCashierController::class, 'removeSurgeryLabTest'])->name('surgeries.lab-tests.remove');
        Route::post('/surgeries/{surgery}/lab-tests/{labTest}/refund', [\App\Http\Controllers\SurgeryCashierController::class, 'processSingleLabTestRefund'])->name('surgeries.lab-tests.refund');
        Route::delete('/surgeries/{surgery}/radiology-tests/{radiologyTest}', [\App\Http\Controllers\SurgeryCashierController::class, 'removeSurgeryRadiologyTest'])->name('surgeries.radiology-tests.remove');
        Route::delete('/surgeries/{surgery}/consultations/{consultation}', [\App\Http\Controllers\SurgeryCashierController::class, 'cancelSurgeryConsultation'])->name('surgeries.consultations.cancel');
        Route::get('/pharmacy/{sale}/payment', [\App\Http\Controllers\CashierController::class, 'showPharmacyPaymentForm'])->name('pharmacy.payment.form');
        Route::post('/pharmacy/{sale}/payment', [\App\Http\Controllers\CashierController::class, 'processPharmacyPayment'])->name('pharmacy.payment.process');
        Route::get('/receipt/{payment}', [\App\Http\Controllers\CashierController::class, 'showReceipt'])->name('receipt');
        Route::get('/receipt/{payment}/print', [\App\Http\Controllers\CashierController::class, 'printReceipt'])->name('receipt.print');
        Route::get('/payments/void-logs', [\App\Http\Controllers\PaymentVoidController::class, 'logs'])->name('payments.void.logs');
        Route::get('/payments/{payment}/void', [\App\Http\Controllers\PaymentVoidController::class, 'showVoidForm'])->name('payments.void.form');
        Route::post('/payments/{payment}/void', [\App\Http\Controllers\PaymentVoidController::class, 'void'])->name('payments.void');
        Route::get('/report', [\App\Http\Controllers\CashierController::class, 'paymentsReport'])->name('report');
        Route::get('/emergency/financial-movements', [\App\Http\Controllers\CashierController::class, 'emergencyFinancialMovements'])->name('emergency.financial-movements');
        Route::get('/emergency/statements', [\App\Http\Controllers\CashierController::class, 'emergencyStatements'])->name('emergency.statements');
        Route::get('/emergency/statements/print', [\App\Http\Controllers\CashierController::class, 'printEmergencyStatements'])->name('emergency.statements.print');
        Route::get('/emergency/statements/export', [\App\Http\Controllers\CashierController::class, 'exportEmergencyStatementsExcel'])->name('emergency.statements.export');
        Route::get('/emergency/statements/referrals', [\App\Http\Controllers\CashierController::class, 'emergencyReferrals'])->name('emergency.statements.referrals');
        Route::get('/emergency/doctor-accounts', [\App\Http\Controllers\CashierController::class, 'emergencyDoctorAccounts'])->name('emergency.doctor-accounts');
        Route::get('/emergency/doctor-accounts/{doctor}', [\App\Http\Controllers\CashierController::class, 'emergencyDoctorAccount'])->name('emergency.doctor-account');
        Route::post('/emergency/doctor-accounts/{doctor}/payout', [\App\Http\Controllers\CashierController::class, 'emergencyDoctorPayout'])->name('emergency.doctor-payout');
        Route::get('/statements/export', [\App\Http\Controllers\CashierController::class, 'exportStatements'])->name('statements.export');
        Route::get('/statements', [\App\Http\Controllers\CashierController::class, 'statements'])->name('statements');
        Route::get('/nicu/{reservation}/payment', [\App\Http\Controllers\CashierController::class, 'showNicuPaymentForm'])->name('nicu.payment.form');
        Route::post('/nicu/{reservation}/payment', [\App\Http\Controllers\CashierController::class, 'processNicuPayment'])->name('nicu.payment');
        Route::post('/nicu/{reservation}/extra-services', [\App\Http\Controllers\CashierController::class, 'addNicuExtraService'])->name('nicu.extra-services.add');
        Route::patch('/nicu/{reservation}/extra-services/{extraService}', [\App\Http\Controllers\CashierController::class, 'updateNicuExtraService'])->name('nicu.extra-services.update');
        Route::delete('/nicu/{reservation}/extra-services/{extraService}', [\App\Http\Controllers\CashierController::class, 'removeNicuExtraService'])->name('nicu.extra-services.remove');
        Route::get('/nicu/receipt/{nicuPayment}', [\App\Http\Controllers\CashierController::class, 'showNicuReceipt'])->name('nicu.receipt');
        Route::get('/nicu/receipt/{nicuPayment}/print', [\App\Http\Controllers\CashierController::class, 'printNicuReceipt'])->name('nicu.receipt.print');
        Route::get('/nicu/{reservation}/itemized-receipt/print', [\App\Http\Controllers\CashierController::class, 'printNicuItemizedReceipt'])->name('nicu.itemized-receipt.print');
        Route::post('/nicu/{reservation}/final-discharge', [\App\Http\Controllers\CashierController::class, 'finalNicuDischarge'])->name('nicu.final-discharge');
        Route::get('/nicu/financial-movements', [\App\Http\Controllers\CashierController::class, 'nicuFinancialMovements'])->name('nicu.financial-movements');
        Route::get('/nicu/statements', [\App\Http\Controllers\CashierController::class, 'nicuStatements'])->name('nicu.statements');
        Route::get('/nicu/doctor-accounts', [\App\Http\Controllers\CashierController::class, 'nicuDoctorAccounts'])->name('nicu.doctor-accounts');
        Route::get('/nicu/doctor-accounts/{doctor}', [\App\Http\Controllers\CashierController::class, 'nicuDoctorAccount'])->name('nicu.doctor-account');
        Route::post('/nicu/doctor-accounts/{doctor}/payout', [\App\Http\Controllers\CashierController::class, 'nicuDoctorPayout'])->name('nicu.doctor-payout');

        // حسابات وكاشير العناية المركزة للكبار (CCU Cashier & Claims)
        Route::get('/ccu/financial-movements', [\App\Http\Controllers\CcuCashierController::class, 'financialMovements'])->name('ccu.financial-movements');
        Route::get('/ccu/statements', [\App\Http\Controllers\CcuCashierController::class, 'statements'])->name('ccu.statements');
        Route::get('/ccu/receipt/{ccuPayment}', [\App\Http\Controllers\CcuCashierController::class, 'showReceipt'])->name('ccu.receipt');
        Route::get('/ccu/receipt/{ccuPayment}/print', [\App\Http\Controllers\CcuCashierController::class, 'printReceipt'])->name('ccu.receipt.print');
        Route::post('/ccu/orders/{order}/toggle-billing', [\App\Http\Controllers\CcuCashierController::class, 'toggleOrderBilling'])->name('ccu.orders.toggle-billing');
        Route::post('/ccu/consultations/{consultation}/toggle-billing', [\App\Http\Controllers\CcuCashierController::class, 'toggleConsultationBilling'])->name('ccu.consultations.toggle-billing');
        Route::get('/ccu/{admission}/payment', [\App\Http\Controllers\CcuCashierController::class, 'showPaymentForm'])->name('ccu.payment.form');
        Route::post('/ccu/{admission}/payment', [\App\Http\Controllers\CcuCashierController::class, 'processPayment'])->name('ccu.payment');
        Route::get('/ccu/{admission}/itemized-receipt/print', [\App\Http\Controllers\CcuCashierController::class, 'printItemizedReceipt'])->name('ccu.itemized-receipt.print');
        Route::post('/ccu/{admission}/hia-collection', [\App\Http\Controllers\CcuCashierController::class, 'updateHiaCollection'])->name('ccu.hia-collection');
    });

    // مسارات مراجعة أسعار العمليات للمحاسب
    Route::prefix('accountant')->name('accountant.')->group(function () {
        Route::get('/surgeries/review', [\App\Http\Controllers\AccountantController::class, 'pendingReviews'])->name('surgeries.index');
        Route::get('/surgeries/{surgery}/review', [\App\Http\Controllers\AccountantController::class, 'reviewForm'])->name('surgeries.review');
        Route::post('/surgeries/{surgery}/confirm', [\App\Http\Controllers\AccountantController::class, 'confirmPrices'])->name('surgeries.confirm');
        Route::post('/surgeries/{surgery}/settle', [\App\Http\Controllers\AccountantController::class, 'settleSurgery'])->name('surgeries.settle');
        Route::get('/surgeries/{surgery}/print-sheet', [\App\Http\Controllers\AccountantController::class, 'printSheet'])->name('surgeries.print_sheet');
        Route::get('/surgeries/{surgery}/posting', [\App\Http\Controllers\AccountantController::class, 'postingStage'])->name('surgeries.posting');
        Route::post('/surgeries/{surgery}/post-journal', [\App\Http\Controllers\AccountantController::class, 'postJournal'])->name('surgeries.post_journal');
        Route::post('/surgeries/{surgery}/reopen', [\App\Http\Controllers\AccountantController::class, 'reopenSettlement'])->name('surgeries.reopen');
    });

    // مسارات الإشعارات (Notifications Routes)
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NotificationController::class, 'index'])->name('index');
        Route::post('/{notification}/mark-as-read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('mark-as-read');
        Route::post('/mark-all-as-read', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('mark-all-as-read');
        Route::delete('/{notification}', [\App\Http\Controllers\NotificationController::class, 'destroy'])->name('destroy');
        Route::get('/unread-count', [\App\Http\Controllers\NotificationController::class, 'getUnreadCount'])->name('unread-count');
    });

    // مسارات الزيارات
    Route::get('/visits/export', [VisitController::class, 'export'])->name('visits.export');
    Route::resource('visits', VisitController::class);
    Route::get('/visits/create/{patient_id}/{appointment_id}', [VisitController::class, 'create'])
        ->name('visits.create.from_appointment');
    Route::get('/visits/create/{patient_id}', [VisitController::class, 'create'])
        ->name('visits.create.for_patient');
    Route::post('/appointments/{appointment}/convert-to-visit', [VisitController::class, 'createFromAppointment'])
        ->name('visits.create-from-appointment');
    Route::put('/appointments/{appointment}/convert', [DoctorVisitController::class, 'convertAppointmentToVisit'])
        ->name('appointments.convert');
    Route::post('/visits/{visit}/request-surgery', [VisitController::class, 'requestSurgery'])
        ->name('visits.request-surgery');

    // مسارات الطبيب للزيارات
    Route::prefix('doctor')->name('doctor.')->group(function () {
        Route::get('/visits', [DoctorVisitController::class, 'index'])->name('visits.index');
        Route::get('/visits/{visit}', [DoctorVisitController::class, 'show'])->name('visits.show');
        Route::get('/visits/{visit}/surgery-form', [DoctorVisitController::class, 'showSurgeryForm'])->name('visits.show-surgery-form');
        Route::put('/visits/{visit}', [DoctorVisitController::class, 'update'])->name('visits.update');
        Route::put('/visits/{visit}/mark-needs-surgery', [DoctorVisitController::class, 'markNeedsSurgery'])->name('visits.mark-needs-surgery');
        Route::delete('/visits/{visit}', [DoctorVisitController::class, 'cancel'])->name('visits.cancel');
        Route::put('/visits/{visit}/refer', [DoctorVisitController::class, 'referToDoctor'])->name('visits.refer');
        Route::post('/requests', [DoctorVisitController::class, 'storeRequest'])->name('requests.store');
        Route::match(['post', 'put'], '/requests/{request}', [DoctorVisitController::class, 'updateRequestStatus'])->name('requests.update');
        Route::delete('/requests/{request}/remove-item', [DoctorVisitController::class, 'removeRequestItem'])->name('requests.remove-item');
        Route::put('/appointments/{appointment}/convert', [DoctorVisitController::class, 'convertAppointmentToVisit'])->name('appointments.convert');
        Route::post('/consultation/{appointment}/respond', [DoctorVisitController::class, 'respondToEmergencyConsultation'])->name('consultation.respond');

        // Patient Medical History Timeline
        Route::get('/patient/{patient}/history', [DoctorVisitController::class, 'showPatientHistory'])->name('patient.history');
        Route::get('/visits/{visit}/prescription/print', [DoctorVisitController::class, 'printPrescription'])->name('visits.prescription.print');
        Route::get('/visits/{visit}/appointment/print', [DoctorVisitController::class, 'printAppointment'])->name('visits.appointment.print');
        Route::get('/visits/{visit}/substitution-requests', [DoctorVisitController::class, 'getSubstitutionRequests'])->name('visits.substitution-requests');
        Route::post('/prescriptions/items/{item}/respond-substitution', [DoctorVisitController::class, 'respondToSubstitution'])->name('prescriptions.items.respond-substitution');
        Route::get('/icd10/search', [DoctorVisitController::class, 'searchIcd10'])->name('icd10.search');
    });

    // مسارات المريض للزيارات
    Route::prefix('patient')->name('patient.')->group(function () {
        Route::get('/visits', [PatientVisitController::class, 'index'])->name('visits.index');
        Route::get('/visits/{visit}', [PatientVisitController::class, 'show'])->name('visits.show');
    });

    // مسارات الموظفين الطبيين
    Route::prefix('staff')->name('staff.')->group(function () {
        // الطلبات (مشتركة - للروابط القديمة وللأدمن)
        Route::get('/requests/{type?}', [StaffRequestController::class, 'index'])->name('requests.index');
        Route::get('/requests/{request}/show', [StaffRequestController::class, 'show'])->name('requests.show');
        Route::put('/requests/{request}', [StaffRequestController::class, 'update'])->name('requests.update');
        Route::get('/requests/{request}/print', [StaffRequestController::class, 'print'])->name('requests.print');

        // زيارات المختبر
        Route::get('/lab-visits/create', [StaffRequestController::class, 'createLabVisit'])->name('lab-visits.create');
        Route::post('/lab-visits', [StaffRequestController::class, 'storeLabVisit'])->name('lab-visits.store');
        Route::post('/lab-requests/{request}/append-tests', [StaffRequestController::class, 'appendLabTests'])->name('lab-requests.append-tests');
        Route::delete('/lab-requests/{request}/tests/{labTest}', [StaffRequestController::class, 'removeLabTest'])->name('lab-requests.remove-test');
        Route::post('/radiology-requests/{request}/append-types', [StaffRequestController::class, 'appendRadiologyTypes'])->name('radiology-requests.append-types');
        Route::delete('/radiology-requests/{request}/types/{radiologyType}', [StaffRequestController::class, 'removeRadiologyType'])->name('radiology-requests.remove-type');

        // طلبات المختبر للعمليات
        Route::get('/surgery-lab-tests', [StaffRequestController::class, 'surgeryLabTests'])->name('surgery-lab-tests.index');
        Route::get('/surgery-lab-tests/selection', [StaffRequestController::class, 'surgeryLabTestsSelection'])->name('surgery-lab-tests.selection');
        Route::post('/surgery-lab-tests/{surgery}/create-selection', [StaffRequestController::class, 'createSurgeryLabTestSelection'])->name('surgery-lab-tests.create-selection');
        Route::get('/surgery-lab-tests/{test}', [StaffRequestController::class, 'showSurgeryLabTest'])->name('surgery-lab-tests.show');
        Route::put('/surgery-lab-tests/{test}', [StaffRequestController::class, 'updateSurgeryLabTest'])->name('surgery-lab-tests.update');
        Route::put('/surgery-lab-tests/{test}/select-tests', [StaffRequestController::class, 'selectTestsForSurgeryLabTest'])->name('surgery-lab-tests.select-tests');
        Route::post('/surgery/{surgery}/lab-tests/append', [StaffRequestController::class, 'appendSurgeryLabTests'])->name('surgery-lab-tests.append');
        Route::put('/surgery/{surgery}/lab-tests/update-all', [StaffRequestController::class, 'updateAllSurgeryLabTests'])->name('surgery-lab-tests.update-all');
        Route::get('/surgery-lab-tests/{test}/print', [StaffRequestController::class, 'printSurgeryLabTest'])->name('surgery-lab-tests.print');
        Route::post('/surgery-lab-tests/{test}/cancel', [StaffRequestController::class, 'cancelSurgeryLabTest'])->name('surgery-lab-tests.cancel');

        // طلبات الأشعة للعمليات
        Route::get('/surgery-radiology-tests', [StaffRequestController::class, 'surgeryRadiologyTests'])->name('surgery-radiology-tests.index');
        Route::get('/surgery-radiology-tests/selection', [StaffRequestController::class, 'surgeryRadiologyTestsSelection'])->name('surgery-radiology-tests.selection');
        Route::get('/surgery-radiology-tests/trash', [StaffRequestController::class, 'surgeryRadiologyTestsTrash'])->name('surgery-radiology-tests.trash');
        Route::post('/surgery-radiology-tests/{surgery}/create-selection', [StaffRequestController::class, 'createSurgeryRadiologyTestSelection'])->name('surgery-radiology-tests.create-selection');
        Route::delete('/surgery-radiology-tests/{surgery}/cancel-selection', [StaffRequestController::class, 'cancelSurgeryRadiologySelection'])->name('surgery-radiology-tests.cancel-selection');
        Route::post('/surgery-radiology-tests/{id}/restore', [StaffRequestController::class, 'restoreSurgeryRadiologyTest'])->name('surgery-radiology-tests.restore');
        Route::post('/surgery-radiology-tests/surgeries/{surgery}/restore', [StaffRequestController::class, 'restoreExcludedSurgeryRadiology'])->name('surgery-radiology-tests.restore-surgery');
        Route::delete('/surgery-radiology-tests/{id}/force-delete', [StaffRequestController::class, 'forceDeleteSurgeryRadiologyTest'])->name('surgery-radiology-tests.force-delete');
        Route::get('/surgery-radiology-tests/{test}', [StaffRequestController::class, 'showSurgeryRadiologyTest'])->name('surgery-radiology-tests.show');
        Route::get('/surgery-radiology-tests/{test}/print', [StaffRequestController::class, 'printSurgeryRadiologyTest'])->name('surgery-radiology-tests.print');
        Route::put('/surgery-radiology-tests/{test}', [StaffRequestController::class, 'updateSurgeryRadiologyTest'])->name('surgery-radiology-tests.update');
        Route::delete('/surgery-radiology-tests/{test}', [StaffRequestController::class, 'destroySurgeryRadiologyTest'])->name('surgery-radiology-tests.destroy');

        // طلبات الطوارئ - الأشعة
        Route::get('/emergency-radiology/{emergencyRadiology}', [StaffRequestController::class, 'showEmergencyRadiology'])->name('emergency-radiology.show');
        Route::get('/emergency-radiology/{emergencyRadiology}/print', [StaffRequestController::class, 'printEmergencyRadiology'])->name('emergency-radiology.print');
        Route::get('/emergency-radiology/{emergencyRadiology}/attachment/{typeId}', [StaffRequestController::class, 'emergencyRadiologyAttachment'])->name('emergency-radiology.attachment');
        Route::post('/emergency-radiology/{emergencyRadiology}/start', [StaffRequestController::class, 'startEmergencyRadiology'])->name('emergency-radiology.start');
        Route::put('/emergency-radiology/{emergencyRadiology}/complete', [StaffRequestController::class, 'completeEmergencyRadiology'])->name('emergency-radiology.complete');

        // طلبات الطوارئ - التحاليل
        Route::get('/emergency-lab/{emergencyLab}', [StaffRequestController::class, 'showEmergencyLab'])->name('emergency-lab.show');
        Route::post('/emergency-lab/{emergencyLab}/start', [StaffRequestController::class, 'startEmergencyLab'])->name('emergency-lab.start');
        Route::match(['post', 'put'], '/emergency-lab/{emergencyLab}/complete', [StaffRequestController::class, 'completeEmergencyLab'])->name('emergency-lab.complete');
        Route::get('/emergency-lab/{emergencyLab}/print', [StaffRequestController::class, 'printEmergencyLab'])->name('emergency-lab.print');
        Route::get('/emergency-lab/{emergencyLab}/attachment/{testId?}', [StaffRequestController::class, 'emergencyLabAttachment'])->name('emergency-lab.attachment');
        Route::post('/emergency-lab/{emergencyLab}/append-tests', [StaffRequestController::class, 'appendEmergencyLabTests'])->name('emergency-lab.append-tests');
    });

    // ======= مسارات قسم المختبر =======
    Route::prefix('lab')->name('lab.')->middleware('can:view lab tests')->group(function () {
        Route::get('/requests', [\App\Http\Controllers\LabStaffController::class, 'index'])->name('index');
        Route::get('/requests/{request}/show', [\App\Http\Controllers\LabStaffController::class, 'show'])->name('show');
        Route::put('/requests/{request}', [\App\Http\Controllers\LabStaffController::class, 'update'])->name('update');
        Route::get('/requests/{request}/print', [\App\Http\Controllers\LabStaffController::class, 'print'])->name('print');
        Route::post('/requests/{request}/cancel', [\App\Http\Controllers\LabStaffController::class, 'cancel'])->name('cancel');
        Route::post('/requests/{request}/cancel-test', [\App\Http\Controllers\LabStaffController::class, 'cancelSingleTest'])->name('cancel-test');
        Route::post('/nicu-orders/{order}/start', [\App\Http\Controllers\LabStaffController::class, 'startNicuOrder'])->name('nicu-orders.start');
        Route::match(['POST', 'PUT'], '/nicu-orders/{order}/complete', [\App\Http\Controllers\LabStaffController::class, 'completeNicuOrder'])->name('nicu-orders.complete');
        Route::get('/nicu-orders/{order}/print', [\App\Http\Controllers\LabStaffController::class, 'printNicuOrder'])->name('nicu-orders.print');
    });

    // ======= مسارات قسم الأشعة والتصوير الطبي =======
    Route::prefix('radiology-staff')->name('radiology-staff.')->middleware('can:view radiology')->group(function () {
        Route::get('/requests', [\App\Http\Controllers\RadiologyStaffController::class, 'index'])->name('index');
        Route::get('/queue-status', [\App\Http\Controllers\RadiologyStaffController::class, 'queueStatus'])->name('queue-status');
        Route::match(['GET', 'POST'], '/call-next', [\App\Http\Controllers\RadiologyStaffController::class, 'callNext'])->name('call-next');
        Route::match(['GET', 'POST'], '/recall', [\App\Http\Controllers\RadiologyStaffController::class, 'recall'])->name('recall');
        Route::match(['GET', 'POST'], '/skip', [\App\Http\Controllers\RadiologyStaffController::class, 'skip'])->name('skip');
        Route::get('/requests/{request}/show', [\App\Http\Controllers\RadiologyStaffController::class, 'show'])->name('show');
        Route::get('/requests/{request}/print', [\App\Http\Controllers\RadiologyStaffController::class, 'print'])->name('print');
        Route::match(['GET', 'POST'], '/requests/{request}/call', [\App\Http\Controllers\RadiologyStaffController::class, 'call'])->name('call');
        Route::post('/requests/{request}/start', [\App\Http\Controllers\RadiologyStaffController::class, 'start'])->name('start');
        Route::put('/requests/{request}', [\App\Http\Controllers\RadiologyStaffController::class, 'update'])->name('update');
        Route::post('/requests/{request}/cancel', [\App\Http\Controllers\RadiologyStaffController::class, 'cancel'])->name('cancel');
        Route::post('/requests/{request}/append-types', [\App\Http\Controllers\StaffRequestController::class, 'appendRadiologyTypes'])->name('append-types');
        Route::delete('/requests/{request}/types/{radiologyType}', [\App\Http\Controllers\StaffRequestController::class, 'removeRadiologyType'])->name('remove-type');
        Route::post('/nicu-orders/{order}/start', [\App\Http\Controllers\RadiologyStaffController::class, 'startNicuOrder'])->name('nicu-orders.start');
        Route::match(['POST', 'PUT'], '/nicu-orders/{order}/complete', [\App\Http\Controllers\RadiologyStaffController::class, 'completeNicuOrder'])->name('nicu-orders.complete');
        Route::get('/nicu-orders/{order}/print', [\App\Http\Controllers\RadiologyStaffController::class, 'printNicuOrder'])->name('nicu-orders.print');
    });

    // إدارة رموز ICD10
    Route::resource('icd10', \App\Http\Controllers\ICD10Controller::class);

    // إدارة الإشعة (المحطة الموحدة)
    Route::prefix('radiology')->name('radiology.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RadiologyStaffController::class, 'index'])->name('index');
        Route::get('/queue-status', [\App\Http\Controllers\RadiologyStaffController::class, 'queueStatus'])->name('queue-status');
        Route::match(['GET', 'POST'], '/call-next', [\App\Http\Controllers\RadiologyStaffController::class, 'callNext'])->name('call-next');
        Route::match(['GET', 'POST'], '/recall', [\App\Http\Controllers\RadiologyStaffController::class, 'recall'])->name('recall');
        Route::match(['GET', 'POST'], '/skip', [\App\Http\Controllers\RadiologyStaffController::class, 'skip'])->name('skip');
        Route::get('/create', [RadiologyController::class, 'create'])->name('create');
        Route::post('/', [RadiologyController::class, 'store'])->name('store');
        Route::get('/{radiology}', [RadiologyController::class, 'show'])->name('show');
        Route::get('/{radiology}/print', [RadiologyController::class, 'print'])->name('print');
        Route::get('/{radiology}/edit', [RadiologyController::class, 'edit'])->name('edit');
        Route::put('/{radiology}', [RadiologyController::class, 'update'])->name('update');
        Route::delete('/{radiology}', [RadiologyController::class, 'destroy'])->name('destroy');

        // إجراءات إضافية
        Route::post('/{radiology}/schedule', [RadiologyController::class, 'schedule'])->name('schedule');
        Route::post('/{radiology}/start', [RadiologyController::class, 'startProcedure'])->name('start');
        Route::post('/{radiology}/complete', [RadiologyController::class, 'complete'])->name('complete');
        Route::post('/{radiology}/cancel', [RadiologyController::class, 'cancel'])->name('cancel');
        Route::post('/{radiology}/results', [RadiologyController::class, 'saveResults'])->name('saveResults');

        // إدارة أنواع الإشعة (للإداريين فقط)
        Route::prefix('types')->name('types.')->group(function () {
            Route::get('/export', [RadiologyTypeController::class, 'export'])->name('export');
            Route::post('/import', [RadiologyTypeController::class, 'import'])->name('import');
            Route::get('/', [RadiologyTypeController::class, 'index'])->name('index');
            Route::get('/create', [RadiologyTypeController::class, 'create'])->name('create');
            Route::post('/', [RadiologyTypeController::class, 'store'])->name('store');
            Route::post('/bulk-action', [RadiologyTypeController::class, 'bulkAction'])->name('bulk-action');
            Route::post('/global-toggle', [RadiologyTypeController::class, 'globalToggle'])->name('global-toggle');
            Route::post('/bulk-delete', [RadiologyTypeController::class, 'bulkDelete'])->name('bulk-delete');
            Route::post('/bulk-toggle-status', [RadiologyTypeController::class, 'bulkToggleStatus'])->name('bulk-toggle-status');
            Route::post('/{type}/quick-toggle', [RadiologyTypeController::class, 'quickToggle'])->name('quick-toggle');
            Route::post('/{type}/quick-price', [RadiologyTypeController::class, 'quickPriceUpdate'])->name('quick-price');
            Route::get('/{type}', [RadiologyTypeController::class, 'show'])->name('show');
            Route::get('/{type}/edit', [RadiologyTypeController::class, 'edit'])->name('edit');
            Route::put('/{type}', [RadiologyTypeController::class, 'update'])->name('update');
            Route::delete('/{type}', [RadiologyTypeController::class, 'destroy'])->name('destroy');
            Route::post('/{type}/toggle', [RadiologyTypeController::class, 'toggleStatus'])->name('toggle');
        });
    });

    // إدارة أنواع التحاليل المختبرية (للإداريين وموظفي المختبر)
    Route::prefix('lab-tests')->name('lab-tests.')->group(function () {
        Route::get('/export', [\App\Http\Controllers\LabTestController::class, 'export'])->name('export');
        Route::post('/import', [\App\Http\Controllers\LabTestController::class, 'import'])->name('import');
        Route::get('/', [\App\Http\Controllers\LabTestController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\LabTestController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\LabTestController::class, 'store'])->name('store');
        // إدارة مجموعات المفضلات الشخصية
        Route::middleware('can:view lab test groups')->group(function () {
            Route::get('/groups', [UserLabTestGroupController::class, 'index'])->name('groups.index');
            Route::post('/groups', [UserLabTestGroupController::class, 'store'])->name('groups.store')->middleware('can:create lab test groups');
            Route::get('/groups/{group}/edit', [UserLabTestGroupController::class, 'edit'])->name('groups.edit')->middleware('can:edit lab test groups');
            Route::put('/groups/{group}', [UserLabTestGroupController::class, 'update'])->name('groups.update')->middleware('can:edit lab test groups');
            Route::delete('/groups/{group}', [UserLabTestGroupController::class, 'destroy'])->name('groups.destroy')->middleware('can:delete lab test groups');
        });
    });

    // إدارة مجموعات الأدوية المفضلة الشخصية والعامة للأطباء (الاستشارية والخدج)
    Route::prefix('medicine-groups')->name('medicine-groups.')->middleware('role_or_permission:view medicine groups|nicu_doctor|nicu_staff|doctor|resident|admin|admin-hsop|hospital_admin|super_admin')->group(function () {
        Route::get('/', [UserMedicineGroupController::class, 'index'])->name('index');
        Route::post('/', [UserMedicineGroupController::class, 'store'])->name('store');
        Route::post('/save-from-visit', [UserMedicineGroupController::class, 'saveFromVisit'])->name('save-from-visit');
        Route::post('/reorder', [UserMedicineGroupController::class, 'reorder'])->name('reorder');
        Route::post('/reset-usage', [UserMedicineGroupController::class, 'resetUsageCounts'])->name('reset-usage');
        Route::post('/{group}/toggle-star', [UserMedicineGroupController::class, 'toggleStar'])->name('toggle-star');
        Route::post('/{group}/increment-usage', [UserMedicineGroupController::class, 'incrementUsage'])->name('increment-usage');
        Route::post('/{group}/decrement-usage', [UserMedicineGroupController::class, 'decrementUsage'])->name('decrement-usage');
        Route::post('/{group}/reset-usage', [UserMedicineGroupController::class, 'resetSingleUsage'])->name('reset-single-usage');
        Route::get('/search-medicines', [UserMedicineGroupController::class, 'searchMedicines'])->name('search-medicines');
        Route::get('/{group}/edit', [UserMedicineGroupController::class, 'edit'])->name('edit');
        Route::put('/{group}', [UserMedicineGroupController::class, 'update'])->name('update');
        Route::delete('/{group}', [UserMedicineGroupController::class, 'destroy'])->name('destroy');
    });

    // إدارة أنواع التحاليل المختبرية - تابع (تسعير، تفاصيل، مرجعيات)
    Route::prefix('lab-tests')->name('lab-tests.')->group(function () {
        // جدول تسعير وتصنيف الفحوصات المختبرية السريع
        Route::get('/pricing-settings', [\App\Http\Controllers\LabTestPricingController::class, 'index'])->name('pricing-settings.index');
        Route::post('/pricing-settings/save', [\App\Http\Controllers\LabTestPricingController::class, 'save'])->name('pricing-settings.save');
        Route::post('/pricing-settings/rename-category', [\App\Http\Controllers\LabTestPricingController::class, 'renameCategory'])->name('pricing-settings.rename-category');

        // إعدادات أنماط إدخال نتائج الفحوصات المختبرية (قيمة مباشرة / قيم فرعية / مرفق جهاز / مرن)
        Route::get('/entry-settings', [\App\Http\Controllers\LabTestController::class, 'entrySettings'])->name('entry-settings');
        Route::post('/entry-settings/update', [\App\Http\Controllers\LabTestController::class, 'updateEntryType'])->name('entry-settings.update');
        Route::post('/entry-settings/bulk-update', [\App\Http\Controllers\LabTestController::class, 'bulkUpdateEntryType'])->name('entry-settings.bulk-update');

        Route::get('/{labTest}', [\App\Http\Controllers\LabTestController::class, 'show'])->name('show');
        Route::get('/{labTest}/edit', [\App\Http\Controllers\LabTestController::class, 'edit'])->name('edit');
        Route::put('/{labTest}', [\App\Http\Controllers\LabTestController::class, 'update'])->name('update');
        Route::delete('/{labTest}', [\App\Http\Controllers\LabTestController::class, 'destroy'])->name('destroy');
        Route::post('/bulk-toggle-status', [\App\Http\Controllers\LabTestController::class, 'bulkToggleStatus'])->name('bulk-toggle-status');
        Route::post('/bulk-disable-non-insurance', [\App\Http\Controllers\LabTestController::class, 'bulkDisableNonInsurance'])->name('bulk-disable-non-insurance');
        Route::post('/{labTest}/quick-toggle', [\App\Http\Controllers\LabTestController::class, 'quickToggle'])->name('quick-toggle');
        Route::post('/{labTest}/toggle-status', [\App\Http\Controllers\LabTestController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('/{labTest}/toggle-favorite', [\App\Http\Controllers\LabTestController::class, 'toggleFavorite'])->name('toggle-favorite');

        // إدارة القيم المرجعية
        Route::get('/{labTest}/references', [\App\Http\Controllers\LabTestReferenceController::class, 'index'])->name('references.index');
        Route::post('/{labTest}/references', [\App\Http\Controllers\LabTestReferenceController::class, 'store'])->name('references.store');
        Route::put('/{labTest}/references/{reference}', [\App\Http\Controllers\LabTestReferenceController::class, 'update'])->name('references.update');
        Route::delete('/{labTest}/references/{reference}', [\App\Http\Controllers\LabTestReferenceController::class, 'destroy'])->name('references.destroy');

        // إدارة الفحوصات والمعايير الفرعية (Sub-Tests)
        Route::get('/{labTest}/sub-tests', [\App\Http\Controllers\LabTestSubTestController::class, 'index'])->name('sub-tests.index');
        Route::post('/{labTest}/sub-tests', [\App\Http\Controllers\LabTestSubTestController::class, 'store'])->name('sub-tests.store');
        Route::put('/{labTest}/sub-tests/{subTest}', [\App\Http\Controllers\LabTestSubTestController::class, 'update'])->name('sub-tests.update');
        Route::delete('/{labTest}/sub-tests/{subTest}', [\App\Http\Controllers\LabTestSubTestController::class, 'destroy'])->name('sub-tests.destroy');
    });

    // إدارة باقات المختبر (Admin)
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('doctor-commission-settings', \App\Http\Controllers\Admin\DoctorCommissionSettingController::class)->except(['show']);
        Route::post('doctor-commission-settings/save', [\App\Http\Controllers\Admin\DoctorCommissionSettingController::class, 'save'])
            ->name('doctor-commission-settings.save');
        Route::post('doctor-commission-settings/recalculate-today', [\App\Http\Controllers\Admin\DoctorCommissionSettingController::class, 'recalculateToday'])
            ->name('doctor-commission-settings.recalculate-today');
        Route::resource('packages', \App\Http\Controllers\Admin\PackageController::class)->except(['show']);

        // الخدمات المتفرقة للمستشفى (إدارة أسعار وتصنيفات الخدمات الإضافية والفندقية)
        Route::get('extra-services', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'index'])->name('extra-services.index');
        Route::post('extra-services', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'store'])->name('extra-services.store');
        Route::put('extra-services/{extraService}', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'update'])->name('extra-services.update');
        Route::patch('extra-services/{extraService}/quick-price', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'updateQuickPrice'])->name('extra-services.quick-price');
        Route::post('extra-services/{extraService}/toggle', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'toggle'])->name('extra-services.toggle');
        Route::post('extra-services/{extraService}/toggle-surgery', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'toggleSurgery'])->name('extra-services.toggle-surgery');
        Route::post('extra-services/{extraService}/toggle-settlement-split', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'toggleSettlementSplit'])->name('extra-services.toggle-settlement-split');
        Route::delete('extra-services/{extraService}', [\App\Http\Controllers\Admin\HospitalExtraServiceController::class, 'destroy'])->name('extra-services.destroy');
    });

    // إدارة العمليات
    Route::get('/surgeries/daily-staff-report', [SurgeryController::class, 'dailyStaffReport'])->name('surgeries.daily-staff-report');
    Route::post('/surgeries/{surgery}/check-in', [SurgeryController::class, 'checkIn'])->name('surgeries.check-in');
    Route::get('/surgeries/{surgery}/print', [SurgeryController::class, 'print'])->name('surgeries.print');
    Route::get('/surgeries/{surgery}/archived-documents/{kind}/{id?}', [SurgeryController::class, 'serveArchivedDocument'])->name('surgeries.archived-document');
    Route::resource('surgeries', SurgeryController::class);
    Route::patch('/surgeries/{surgery}/update-details', [SurgeryController::class, 'updateDetails'])->name('surgeries.updateDetails');
    Route::patch('/surgeries/{surgery}/update-surgery-type', [SurgeryController::class, 'updateSurgeryType'])->name('surgeries.updateSurgeryType');
    Route::post('/surgeries/{surgery}/add-operation', [SurgeryController::class, 'addOperation'])->name('surgeries.addOperation');
    Route::delete('/surgeries/{surgery}/remove-operation/{additionalOp}', [SurgeryController::class, 'removeOperation'])->name('surgeries.removeOperation');
    Route::post('/surgeries/{surgery}/add-device', [SurgeryController::class, 'addDevice'])->name('surgeries.addDevice');
    Route::delete('/surgeries/{surgery}/remove-device/{device}', [SurgeryController::class, 'removeDevice'])->name('surgeries.removeDevice');
    Route::post('/surgeries/{surgery}/extra-services', [SurgeryController::class, 'addExtraService'])->name('surgeries.extra-services.add');
    Route::delete('/surgeries/{surgery}/extra-services/{extraService}', [SurgeryController::class, 'removeExtraService'])->name('surgeries.extra-services.remove');
    Route::post('/surgeries/{surgery}/supplies/dispense', [SurgeryController::class, 'dispenseOperationItem'])->name('surgeries.supplies.dispense');
    Route::delete('/surgeries/{surgery}/supplies/dispense/{treatment}', [SurgeryController::class, 'reverseOperationItem'])->name('surgeries.supplies.reverse');
    Route::post('/surgeries/{surgery}/start', [SurgeryController::class, 'start'])->name('surgeries.start');
    Route::post('/surgeries/{surgery}/complete', [SurgeryController::class, 'complete'])->name('surgeries.complete');
    Route::post('/surgeries/{surgery}/medical-discharge', [SurgeryController::class, 'medicalDischarge'])->name('surgeries.medical-discharge');
    Route::post('/surgeries/{surgery}/undo-medical-discharge', [SurgeryController::class, 'undoMedicalDischarge'])->name('surgeries.undo-medical-discharge');
    Route::post('/surgeries/{surgery}/discharge', [SurgeryController::class, 'discharge'])->name('surgeries.discharge');
    Route::post('/surgeries/{surgery}/undo-discharge', [SurgeryController::class, 'undoDischarge'])->name('surgeries.undo-discharge');
    Route::post('/surgeries/{surgery}/assign-room', [SurgeryController::class, 'assignRoom'])->name('surgeries.assign-room');
    Route::post('/surgeries/{surgery}/swap-room', [SurgeryController::class, 'swapRoom'])->name('surgeries.swap-room');
    Route::post('/surgeries/{surgery}/move-to-waiting-zone', [SurgeryController::class, 'moveToWaitingZone'])->name('surgeries.move-to-waiting-zone');
    Route::post('/surgeries/{surgery}/cancel', [SurgeryController::class, 'cancel'])->name('surgeries.cancel');
    Route::post('/surgeries/{surgery}/reactivate', [SurgeryController::class, 'reactivate'])->name('surgeries.reactivate');
    Route::post('/surgeries/{surgery}/return-to-waiting', [SurgeryController::class, 'returnToWaiting'])->name('surgeries.return-to-waiting');
    Route::post('/surgeries/{surgery}/return-to-in-progress', [SurgeryController::class, 'returnToInProgress'])->name('surgeries.return-to-in-progress');
    Route::post('/surgeries/theaters/quick-store', [SurgeryController::class, 'quickStoreTheater'])->name('surgeries.theaters.quick-store');
    Route::post('/surgeries/{surgery}/quick-update-schedule', [SurgeryController::class, 'quickUpdateSchedule'])->name('surgeries.quick-update-schedule');

    // مستندات ومرفقات العمليات الجراحية
    Route::get('/surgeries/{surgery}/documents/{document}', [SurgeryController::class, 'viewDocument'])->name('surgeries.documents.view');
    Route::delete('/surgeries/{surgery}/documents/{document}', [SurgeryController::class, 'deleteDocument'])->name('surgeries.documents.delete');

    // إدارة أنواع مستندات العمليات الجراحية
    Route::get('/surgery-document-types', [\App\Http\Controllers\SurgeryDocumentTypeController::class, 'index'])->name('surgery-document-types.index');
    Route::post('/surgery-document-types', [\App\Http\Controllers\SurgeryDocumentTypeController::class, 'store'])->name('surgery-document-types.store');
    Route::delete('/surgery-document-types/{type}', [\App\Http\Controllers\SurgeryDocumentTypeController::class, 'destroy'])->name('surgery-document-types.destroy');

    // مسارات مباشرة لتوثيق وإلغاء الاستشارات السريرية من لوحة تحكم الطبيب أو الرابط المباشر
    Route::post('/clinical/{surgery}/consultations/{consultation}/respond', [\App\Http\Controllers\ClinicalStationController::class, 'respondConsultation']);
    Route::delete('/clinical/{surgery}/consultations/{consultation}', [\App\Http\Controllers\ClinicalStationController::class, 'cancelConsultation']);

    // محطات العمليات
    Route::prefix('surgery-stations')->group(function () {
        // محطة الجراح
        Route::middleware('can:view surgeon station')->group(function () {
            Route::get('/surgeon', [\App\Http\Controllers\SurgeonStationController::class, 'index'])->name('surgeon-station.index');
            Route::get('/surgeon/{surgery}', [\App\Http\Controllers\SurgeonStationController::class, 'show'])->name('surgeon-station.show');
            Route::get('/surgeon/{surgery}/resident-follow-ups', [\App\Http\Controllers\SurgeonStationController::class, 'residentFollowUps'])->name('surgeon-station.resident-follow-ups');
            Route::patch('/surgeon/{surgery}', [\App\Http\Controllers\SurgeonStationController::class, 'update'])->name('surgeon-station.update');
            Route::post('/surgeon/{surgery}/complete', [\App\Http\Controllers\SurgeonStationController::class, 'complete'])->name('surgeon-station.complete');
        });

        // محطة التخدير
        Route::middleware('can:view anesthesia station')->group(function () {
            Route::get('/anesthesia', [\App\Http\Controllers\AnesthesiaStationController::class, 'index'])->name('anesthesia-station.index');
            Route::get('/anesthesia/{surgery}', [\App\Http\Controllers\AnesthesiaStationController::class, 'show'])->name('anesthesia-station.show');
            Route::patch('/anesthesia/{surgery}', [\App\Http\Controllers\AnesthesiaStationController::class, 'update'])->name('anesthesia-station.update');
            Route::post('/anesthesia/{surgery}/complete', [\App\Http\Controllers\AnesthesiaStationController::class, 'complete'])->name('anesthesia-station.complete');
        });

        // محطة المقيم
        Route::middleware('can:view resident station')->group(function () {
            Route::get('/resident', [\App\Http\Controllers\ResidentStationController::class, 'index'])->name('resident-station.index');
            Route::get('/resident/{surgery}', [\App\Http\Controllers\ResidentStationController::class, 'show'])->name('resident-station.show');
            Route::patch('/resident/{surgery}', [\App\Http\Controllers\ResidentStationController::class, 'update'])->name('resident-station.update');
            Route::post('/resident/{surgery}/complete', [\App\Http\Controllers\ResidentStationController::class, 'complete'])->name('resident-station.complete');
            Route::post('/resident/{surgery}/follow-ups', [\App\Http\Controllers\ResidentStationController::class, 'storeFollowUp'])->name('resident-station.follow-ups.store');
            Route::post('/resident/{surgery}/room-checkout', [\App\Http\Controllers\ResidentStationController::class, 'roomCheckout'])->name('resident-station.room-checkout');
        });

        // محطة صالة العمليات
        Route::middleware('can:view operation theater station')->group(function () {
            Route::get('/operation-theater', [\App\Http\Controllers\OperationTheaterStationController::class, 'index'])->name('operation-theater-station.index');
            Route::get('/operation-theater/{surgery}', [\App\Http\Controllers\OperationTheaterStationController::class, 'show'])->name('operation-theater-station.show');
            Route::patch('/operation-theater/{surgery}', [\App\Http\Controllers\OperationTheaterStationController::class, 'update'])->name('operation-theater-station.update');
            Route::post('/operation-theater/{surgery}/complete', [\App\Http\Controllers\OperationTheaterStationController::class, 'complete'])->name('operation-theater-station.complete');
        });

        // محطة التمريض
        Route::middleware('can:view nursing station')->group(function () {
            Route::get('/nursing', [\App\Http\Controllers\NursingStationController::class, 'index'])->name('nursing-station.index');
            Route::get('/nursing/{surgery}', [\App\Http\Controllers\NursingStationController::class, 'show'])->name('nursing-station.show');
            Route::patch('/nursing/{surgery}', [\App\Http\Controllers\NursingStationController::class, 'update'])->name('nursing-station.update');
            Route::post('/nursing/{surgery}/complete', [\App\Http\Controllers\NursingStationController::class, 'complete'])->name('nursing-station.complete');
            Route::post('/nursing/{surgery}/follow-ups', [\App\Http\Controllers\NursingStationController::class, 'storeFollowUp'])->name('nursing-station.follow-ups.store');
            Route::post('/nursing/{surgery}/room-checkin', [\App\Http\Controllers\NursingStationController::class, 'roomCheckin'])->name('nursing-station.room-checkin');
        });
        Route::post('/nursing/{surgery}/room-checkout', [\App\Http\Controllers\NursingStationController::class, 'roomCheckout'])
            ->middleware('role_or_permission:view nursing station|view resident station|admin|admin-hsop|hospital_admin|super_admin|resident|doctor')
            ->name('nursing-station.room-checkout');

        // إعدادات مصفوفة صلاحيات التبويبات السريرية (Tab Permissions Matrix)
        Route::middleware('can:manage surgery tab permissions')->group(function () {
            Route::get('/settings/tabs', [\App\Http\Controllers\SurgeryTabPermissionController::class, 'index'])->name('surgery-stations.tab-settings.index');
            Route::post('/settings/tabs', [\App\Http\Controllers\SurgeryTabPermissionController::class, 'update'])->name('surgery-stations.tab-settings.update');
            Route::post('/settings/tabs/roles', [\App\Http\Controllers\SurgeryTabPermissionController::class, 'addRole'])->name('surgery-stations.tab-settings.roles.add');
            Route::delete('/settings/tabs/roles', [\App\Http\Controllers\SurgeryTabPermissionController::class, 'removeRole'])->name('surgery-stations.tab-settings.roles.remove');
            Route::post('/settings/tabs/reset', [\App\Http\Controllers\SurgeryTabPermissionController::class, 'resetDefaults'])->name('surgery-stations.tab-settings.reset');
        });

        // المحطة السريرية الموحدة (Unified Clinical Station)
        Route::get('/clinical/medicines/search', [\App\Http\Controllers\ClinicalStationController::class, 'searchMedicines'])->name('clinical-station.medicines.search');
        Route::get('/clinical/{surgery}', [\App\Http\Controllers\ClinicalStationController::class, 'show'])->name('clinical-station.show');
        Route::patch('/clinical/{surgery}', [\App\Http\Controllers\ClinicalStationController::class, 'update'])->name('clinical-station.update');
        Route::post('/clinical/{surgery}/follow-ups', [\App\Http\Controllers\ClinicalStationController::class, 'storeFollowUp'])->name('clinical-station.follow-ups.store');
        Route::post('/clinical/{surgery}/treatments', [\App\Http\Controllers\ClinicalStationController::class, 'storeTreatment'])->name('clinical-station.treatments.store');
        Route::post('/clinical/{surgery}/treatments/dispatch-pharmacy', [\App\Http\Controllers\ClinicalStationController::class, 'dispatchTreatmentsToPharmacy'])->name('clinical-station.treatments.dispatch-pharmacy');
        Route::post('/clinical/{surgery}/treatments/apply-package', [\App\Http\Controllers\ClinicalStationController::class, 'applyMedicinePackage'])->name('clinical-station.treatments.apply-package');
        Route::post('/clinical/{surgery}/treatments/save-package', [\App\Http\Controllers\ClinicalStationController::class, 'saveMedicinePackage'])->name('clinical-station.treatments.save-package');
        Route::post('/clinical/treatments/{treatment}/administer', [\App\Http\Controllers\ClinicalStationController::class, 'administerTreatment'])->name('clinical-station.treatments.administer');
        Route::post('/clinical/treatments/{treatment}/toggle-dose', [\App\Http\Controllers\ClinicalStationController::class, 'toggleTreatmentDose'])->name('clinical-station.treatments.toggle-dose');
        Route::delete('/clinical/treatments/{treatment}', [\App\Http\Controllers\ClinicalStationController::class, 'deleteTreatment'])->name('clinical-station.treatments.delete');
        Route::post('/clinical/{surgery}/supplies/dispense', [\App\Http\Controllers\ClinicalStationController::class, 'dispenseFloorItem'])->name('clinical-station.supplies.dispense');
        Route::post('/clinical/{surgery}/lab-tests', [\App\Http\Controllers\ClinicalStationController::class, 'storeLabTest'])->name('clinical-station.lab-tests.store');
        Route::delete('/clinical/{surgery}/lab-tests/{labTest}', [\App\Http\Controllers\ClinicalStationController::class, 'deleteLabTest'])->name('clinical-station.lab-tests.delete');
        Route::post('/clinical/{surgery}/radiology-tests', [\App\Http\Controllers\ClinicalStationController::class, 'storeRadiologyTest'])->name('clinical-station.radiology-tests.store');
        Route::delete('/clinical/{surgery}/radiology-tests/{radiologyTest}', [\App\Http\Controllers\ClinicalStationController::class, 'deleteRadiologyTest'])->name('clinical-station.radiology-tests.delete');
        Route::get('/clinical/radiology-tests/{radiologyTest}/attachment', [\App\Http\Controllers\ClinicalStationController::class, 'radiologyAttachment'])->name('clinical-station.radiology-tests.attachment');
        Route::post('/clinical/{surgery}/consultations', [\App\Http\Controllers\ClinicalStationController::class, 'storeConsultation'])->name('clinical-station.consultations.store');
        Route::post('/clinical/{surgery}/consultations/{consultation}/respond', [\App\Http\Controllers\ClinicalStationController::class, 'respondConsultation'])->name('clinical-station.consultations.respond');
        Route::delete('/clinical/{surgery}/consultations/{consultation}', [\App\Http\Controllers\ClinicalStationController::class, 'cancelConsultation'])->name('clinical-station.consultations.cancel');
        Route::post('/clinical/{surgery}/physiotherapy', [\App\Http\Controllers\ClinicalStationController::class, 'storePhysiotherapy'])->name('clinical-station.physiotherapy.store');
        Route::delete('/clinical/{surgery}/physiotherapy/{extraService}', [\App\Http\Controllers\ClinicalStationController::class, 'cancelPhysiotherapy'])->name('clinical-station.physiotherapy.cancel');
        Route::post('/clinical/{surgery}/complete', [\App\Http\Controllers\ClinicalStationController::class, 'complete'])->name('clinical-station.complete');
        Route::patch('/clinical/readings/{reading}', [\App\Http\Controllers\ClinicalStationController::class, 'updateReading'])->name('clinical-station.readings.update');
        Route::delete('/clinical/readings/{reading}', [\App\Http\Controllers\ClinicalStationController::class, 'deleteReading'])->name('clinical-station.readings.delete');

        // استبيان تقييم غرفة الرقود (Inpatient Room Quality Survey)
        Route::post('/clinical/{surgery}/inpatient-survey', [\App\Http\Controllers\InpatientSurveyController::class, 'storeManual'])->name('inpatient-surveys.manual.store');
        Route::get('/clinical/{surgery}/inpatient-survey/print-qr', [\App\Http\Controllers\InpatientSurveyController::class, 'printQr'])->name('inpatient-surveys.print-qr');
        Route::get('/clinical/{surgery}/inpatient-survey/print-a4', [\App\Http\Controllers\InpatientSurveyController::class, 'printA4'])->name('inpatient-surveys.print-a4');
        Route::get('/surveys/inpatient/print-blank', [\App\Http\Controllers\InpatientSurveyController::class, 'printBlankA4'])->name('inpatient-surveys.print-blank');
        Route::post('/clinical/{surgery}/inpatient-survey/reset', [\App\Http\Controllers\InpatientSurveyController::class, 'reset'])->name('inpatient-surveys.reset');

        // إعطاء العلاج (مشترك للمقيم والتمريض)
        Route::post('/treatments/{treatment}/administer', [\App\Http\Controllers\ResidentStationController::class, 'administerTreatment'])->name('surgery-treatments.administer');
    });

    // إضافة طبيب مرسل جديد
    Route::post('/doctors/store-referring', [\App\Http\Controllers\DoctorController::class, 'storeReferringDoctor'])->name('doctors.store-referring');

    // إدارة الغرف
    Route::resource('rooms', \App\Http\Controllers\RoomController::class);
    Route::post('/rooms/sync-occupancy', [\App\Http\Controllers\RoomController::class, 'syncOccupancy'])->name('rooms.sync-occupancy');
    Route::post('/rooms/{room}/change-status', [\App\Http\Controllers\RoomController::class, 'changeStatus'])->name('rooms.change-status');
    Route::get('/api/rooms/available', [\App\Http\Controllers\RoomController::class, 'getAvailable'])->name('api.rooms.available');

    // إدارة حاضنات الخدج
    Route::resource('incubators', \App\Http\Controllers\IncubatorController::class);
    Route::match(['post', 'patch'], '/incubators/{incubator}/toggle-maintenance', [\App\Http\Controllers\IncubatorController::class, 'toggleMaintenance'])
        ->name('incubators.toggle-maintenance');

    // إدارة حجوزات الحاضنات
    Route::prefix('incubator-reservations')->name('incubator-reservations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\IncubatorReservationController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\IncubatorReservationController::class, 'create'])->name('create');
        Route::get('/search-patients', [\App\Http\Controllers\IncubatorReservationController::class, 'searchPatients'])->name('search-patients');
        Route::post('/', [\App\Http\Controllers\IncubatorReservationController::class, 'store'])->name('store');
        Route::get('/occupied', [\App\Http\Controllers\IncubatorReservationController::class, 'occupied'])->name('occupied');
        Route::get('/{incubatorReservation}', [\App\Http\Controllers\IncubatorReservationController::class, 'show'])->name('show');
        Route::patch('/{incubatorReservation}/admit', [\App\Http\Controllers\IncubatorReservationController::class, 'admit'])->name('admit');
        Route::patch('/{incubatorReservation}/discharge', [\App\Http\Controllers\IncubatorReservationController::class, 'discharge'])->name('discharge');
        Route::patch('/{incubatorReservation}/cancel', [\App\Http\Controllers\IncubatorReservationController::class, 'cancel'])->name('cancel');
        Route::post('/{incubatorReservation}/transfer', [\App\Http\Controllers\IncubatorReservationController::class, 'transfer'])->name('transfer');
    });

    // قسم الخدج والحاضنات المتقدم (NICU Module)
    Route::prefix('nicu')->name('nicu.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NicuController::class, 'index'])->name('index');
        Route::get('/reservations', [\App\Http\Controllers\NicuController::class, 'reservationsIndex'])->name('reservations.index');
        Route::get('/reservations/{reservation}', [\App\Http\Controllers\NicuController::class, 'show'])->name('show');
        Route::post('/reservations/{reservation}/clinical-profile', [\App\Http\Controllers\NicuController::class, 'updateClinicalProfile'])->name('clinical-profile.update');
        Route::post('/reservations/{reservation}/admission-history', [\App\Http\Controllers\NicuController::class, 'updateAdmissionHistory'])->name('admission-history.update');
        Route::post('/reservations/{reservation}/convert-insurance', [\App\Http\Controllers\NicuController::class, 'convertInsurance'])->name('reservations.convert-insurance');
        Route::post('/reservations/{reservation}/switch-service', [\App\Http\Controllers\NicuController::class, 'switchService'])->name('switch-service');
        Route::put('/reservations/{reservation}/service-logs/{serviceLog}', [\App\Http\Controllers\NicuController::class, 'updateServiceLog'])->name('service-logs.update');
        Route::delete('/reservations/{reservation}/service-logs/{serviceLog}', [\App\Http\Controllers\NicuController::class, 'destroyServiceLog'])->name('service-logs.destroy');
        Route::post('/reservations/{reservation}/vitals', [\App\Http\Controllers\NicuController::class, 'storeVitals'])->name('vitals.store');
        Route::post('/reservations/{reservation}/consultations', [\App\Http\Controllers\NicuController::class, 'storeConsultation'])->name('consultations.store');
        Route::patch('/consultations/{consultation}/complete', [\App\Http\Controllers\NicuController::class, 'completeConsultation'])->name('consultations.complete');
        Route::post('/reservations/{reservation}/orders', [\App\Http\Controllers\NicuController::class, 'storeMedicalOrder'])->name('orders.store');
        Route::post('/reservations/{reservation}/lab-orders', [\App\Http\Controllers\NicuController::class, 'storeLabOrder'])->name('lab-orders.store');
        Route::post('/reservations/{reservation}/radiology-orders', [\App\Http\Controllers\NicuController::class, 'storeRadiologyOrder'])->name('radiology-orders.store');
        Route::post('/reservations/{reservation}/requests/{request}/cancel', [\App\Http\Controllers\NicuController::class, 'cancelRequest'])->name('requests.cancel');
        Route::post('/reservations/{reservation}/prescriptions', [\App\Http\Controllers\NicuController::class, 'storePrescription'])->name('prescriptions.store');
        Route::post('/orders/{order}/stop', [\App\Http\Controllers\NicuController::class, 'stopMedicalOrder'])->name('orders.stop');
        Route::post('/reservations/{reservation}/store-dispense', [\App\Http\Controllers\NicuController::class, 'dispenseStoreItem'])->name('store-dispense.store');
        Route::post('/reservations/{reservation}/medications-admin', [\App\Http\Controllers\NicuController::class, 'storeMedicationAdministration'])->name('medications-admin.store');
        Route::get('/reservations/{reservation}/print-prescription', [\App\Http\Controllers\NicuController::class, 'printPrescription'])->name('print.prescription');
        Route::patch('/orders/{order}/complete', [\App\Http\Controllers\NicuController::class, 'completeMedicalOrder'])->name('orders.complete');

        // جداول الرعاية والتوصيات السريرية (رضاعة / علاج)
        Route::post('/reservations/{reservation}/care-schedules', [\App\Http\Controllers\NicuController::class, 'storeCareSchedule'])->name('care-schedules.store');
        Route::post('/reservations/{reservation}/care-schedules/batch', [\App\Http\Controllers\NicuController::class, 'storeCareSchedulesBatch'])->name('care-schedules.batch');
        Route::post('/care-schedules/{schedule}/toggle', [\App\Http\Controllers\NicuController::class, 'toggleCareSchedule'])->name('care-schedules.toggle');
        Route::delete('/care-schedules/{schedule}', [\App\Http\Controllers\NicuController::class, 'destroyCareSchedule'])->name('care-schedules.destroy');
        Route::post('/care-schedules/{schedule}/administer-quick', [\App\Http\Controllers\NicuController::class, 'administerCareScheduleQuick'])->name('care-schedules.administer-quick');

        // ملاحظات وتوجيهات الطبيب الاختصاص السريرية
        Route::post('/reservations/{reservation}/doctor-notes', [\App\Http\Controllers\NicuController::class, 'storeDoctorNote'])->name('doctor-notes.store');
        Route::post('/doctor-notes/{note}/toggle-pin', [\App\Http\Controllers\NicuController::class, 'togglePinDoctorNote'])->name('doctor-notes.toggle-pin');
        Route::delete('/doctor-notes/{note}', [\App\Http\Controllers\NicuController::class, 'destroyDoctorNote'])->name('doctor-notes.destroy');

        // مرفقات وأرشيف الطفل الخديج
        Route::post('/reservations/{reservation}/attachments', [\App\Http\Controllers\NicuController::class, 'storeAttachment'])->name('attachments.store');
        Route::post('/reservations/{reservation}/admission-consent', [\App\Http\Controllers\NicuController::class, 'uploadAdmissionConsent'])->name('admission-consent.upload');
        Route::get('/attachments/{attachment}/download', [\App\Http\Controllers\NicuController::class, 'downloadAttachment'])->name('attachments.download');
        Route::delete('/attachments/{attachment}', [\App\Http\Controllers\NicuController::class, 'destroyAttachment'])->name('attachments.destroy');

        Route::post('/reservations/{reservation}/medical-discharge', [\App\Http\Controllers\NicuController::class, 'medicalDischarge'])->name('medical-discharge');
        Route::post('/reservations/{reservation}/undo-medical-discharge', [\App\Http\Controllers\NicuController::class, 'undoMedicalDischarge'])->name('undo-medical-discharge');
        Route::post('/reservations/{reservation}/discharge', [\App\Http\Controllers\NicuController::class, 'discharge'])->name('discharge');
        Route::post('/incubators/{incubator}/sterilized', [\App\Http\Controllers\NicuController::class, 'markSterilized'])->name('incubators.sterilized');
        Route::post('/reservations/{reservation}/cam-token', [\App\Http\Controllers\NicuController::class, 'generateBabyCamToken'])->name('cam-token');
        Route::get('/reservations/{reservation}/statement', [\App\Http\Controllers\NicuController::class, 'statement'])->name('statement');
        Route::get('/reservations/{reservation}/print-wristband', [\App\Http\Controllers\NicuController::class, 'wristbandPrint'])->name('print.wristband');
        Route::get('/reservations/{reservation}/print-crib-card', [\App\Http\Controllers\NicuController::class, 'cribCardPrint'])->name('print.crib-card');
        Route::get('/reservations/{reservation}/print-admission-consent', [\App\Http\Controllers\NicuController::class, 'admissionConsentPrint'])->name('print.admission-consent');

        // إدارة وتسعير خدمات وباقات الخدج
        Route::get('/services', [\App\Http\Controllers\NicuServiceController::class, 'index'])->name('services.index');
        Route::post('/services', [\App\Http\Controllers\NicuServiceController::class, 'store'])->name('services.store');
        Route::put('/services/{service}', [\App\Http\Controllers\NicuServiceController::class, 'update'])->name('services.update');
        Route::post('/services/{service}/toggle', [\App\Http\Controllers\NicuServiceController::class, 'toggle'])->name('services.toggle');

        // إدارة وتصنيفات أنواع حليب وتغذية الخدج
        Route::get('/milk-types', [\App\Http\Controllers\NicuMilkTypeController::class, 'index'])->name('milk-types.index');
        Route::get('/milk-types/active-list', [\App\Http\Controllers\NicuMilkTypeController::class, 'getActiveList'])->name('milk-types.active-list');
        Route::post('/milk-types', [\App\Http\Controllers\NicuMilkTypeController::class, 'store'])->name('milk-types.store');
        Route::put('/milk-types/{milkType}', [\App\Http\Controllers\NicuMilkTypeController::class, 'update'])->name('milk-types.update');
        Route::delete('/milk-types/{milkType}', [\App\Http\Controllers\NicuMilkTypeController::class, 'destroy'])->name('milk-types.destroy');
        Route::post('/milk-types/{milkType}/toggle', [\App\Http\Controllers\NicuMilkTypeController::class, 'toggle'])->name('milk-types.toggle');

        // دليل الأدوية المضافة والمعتمدة في قسم الخدج (معزول عن الصيدلية)
        Route::get('/custom-medicines', [\App\Http\Controllers\NicuCustomMedicineController::class, 'index'])->name('custom-medicines.index');
        Route::post('/custom-medicines', [\App\Http\Controllers\NicuCustomMedicineController::class, 'store'])->name('custom-medicines.store');
        Route::put('/custom-medicines/{customMedicine}', [\App\Http\Controllers\NicuCustomMedicineController::class, 'update'])->name('custom-medicines.update');
        Route::post('/custom-medicines/{customMedicine}/toggle', [\App\Http\Controllers\NicuCustomMedicineController::class, 'toggle'])->name('custom-medicines.toggle');
        Route::delete('/custom-medicines/{customMedicine}', [\App\Http\Controllers\NicuCustomMedicineController::class, 'destroy'])->name('custom-medicines.destroy');

        // رادار صالات العمليات والولادة لحضانة الخدج (NICU Delivery & C-Section Operations Radar)
        Route::get('/delivery-radar', [\App\Http\Controllers\NicuDeliveryRadarController::class, 'index'])->name('delivery-radar.index');
        Route::get('/delivery-radar/settings', [\App\Http\Controllers\NicuDeliveryRadarController::class, 'settings'])->name('delivery-radar.settings');
        Route::post('/delivery-radar/settings/observation', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'updateSettings'])->name('delivery-radar.observation-settings.update');
        Route::post('/delivery-radar/toggle/{surgicalOperation}', [\App\Http\Controllers\NicuDeliveryRadarController::class, 'toggleOperation'])->name('delivery-radar.toggle');

        // معاينة المواليد بعد الولادة (ساعتان) واستمارة Obstetric Case Sheet
        Route::get('/observations', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'index'])->name('observations.index');
        Route::post('/observations/from-surgery/{surgery}', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'startFromSurgery'])->name('observations.from-surgery');
        Route::post('/observations/manual', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'storeManual'])->name('observations.store-manual');
        Route::get('/observations/{observation}', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'show'])->name('observations.show');
        Route::put('/observations/{observation}', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'update'])->name('observations.update');
        Route::post('/observations/{observation}/handover', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'handover'])->name('observations.handover');
        Route::post('/observations/{observation}/signed-form', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'uploadSignedForm'])->name('observations.signed-form.upload');
        Route::get('/observations/{observation}/signed-form', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'downloadSignedForm'])->name('observations.signed-form.download');
        Route::get('/observations/{observation}/print', [\App\Http\Controllers\NicuDeliveryObservationController::class, 'print'])->name('observations.print');
    });

    // وحدة العناية المركزة (ICU Module)
    Route::prefix('icu')->name('icu.')->group(function () {
        Route::get('/', [\App\Http\Controllers\IcuController::class, 'index'])->name('index');
        Route::get('/search-patients', [\App\Http\Controllers\IcuAdmissionController::class, 'searchPatients'])->name('search-patients');
        Route::get('/admissions/create', [\App\Http\Controllers\IcuAdmissionController::class, 'create'])->name('admissions.create');
        Route::post('/admissions', [\App\Http\Controllers\IcuAdmissionController::class, 'store'])->name('admissions.store');
        Route::get('/admissions/{admission}', [\App\Http\Controllers\IcuController::class, 'show'])->name('show');
        Route::post('/admissions/{admission}/discharge', [\App\Http\Controllers\IcuAdmissionController::class, 'discharge'])->name('admissions.discharge');
        Route::post('/admissions/{admission}/transfer-bed', [\App\Http\Controllers\IcuAdmissionController::class, 'transferBed'])->name('admissions.transfer-bed');

        // تسجيل العلامات الحيوية ومعايير العناية
        Route::post('/admissions/{admission}/vitals', [\App\Http\Controllers\IcuController::class, 'storeVitals'])->name('vitals.store');

        // تسجيل ميزان السوائل
        Route::post('/admissions/{admission}/fluid-balance', [\App\Http\Controllers\IcuController::class, 'storeFluidBalance'])->name('fluid-balance.store');

        // أوامر الطبيب
        Route::post('/admissions/{admission}/orders', [\App\Http\Controllers\IcuController::class, 'storeMedicalOrder'])->name('orders.store');
        Route::patch('/orders/{order}/complete', [\App\Http\Controllers\IcuController::class, 'completeMedicalOrder'])->name('orders.complete');

        // طلب تحاليل وفحوصات المختبر
        Route::post('/admissions/{admission}/lab-orders', [\App\Http\Controllers\IcuController::class, 'storeLabOrder'])->name('lab-orders.store');

        // طلب فحوصات الأشعة والتصوير
        Route::post('/admissions/{admission}/radiology-orders', [\App\Http\Controllers\IcuController::class, 'storeRadiologyOrder'])->name('radiology-orders.store');

        // جدول رعاية التمريض
        Route::post('/admissions/{admission}/care-schedules', [\App\Http\Controllers\IcuController::class, 'storeCareSchedule'])->name('care-schedules.store');
        Route::patch('/care-schedules/{schedule}/toggle', [\App\Http\Controllers\IcuController::class, 'toggleCareSchedule'])->name('care-schedules.toggle');

        // إدارة أسرة العناية
        Route::get('/beds', [\App\Http\Controllers\IcuBedController::class, 'index'])->name('beds.index');
        Route::post('/beds', [\App\Http\Controllers\IcuBedController::class, 'store'])->name('beds.store');
        Route::post('/beds/{bed}/sterilized', [\App\Http\Controllers\IcuBedController::class, 'markSterilized'])->name('beds.sterilized');
        Route::patch('/beds/{bed}/status', [\App\Http\Controllers\IcuBedController::class, 'toggleStatus'])->name('beds.status');
    });

    // ======= مسارات العناية المركزة والحرجة السريرية (CCU Clinical Suite) =======
    Route::prefix('ccu')->name('ccu.')->group(function () {
        // توجيهات أطباء الاختصاص وتثبيت التوجيه الفعال في رأس الملف
        Route::post('/admissions/{admission}/doctor-notes', [\App\Http\Controllers\CcuCareController::class, 'storeDoctorNote'])->name('doctor-notes.store');
        Route::post('/doctor-notes/{note}/toggle-pin', [\App\Http\Controllers\CcuCareController::class, 'toggleDoctorNotePin'])->name('doctor-notes.toggle-pin');
        Route::delete('/doctor-notes/{note}', [\App\Http\Controllers\CcuCareController::class, 'destroyDoctorNote'])->name('doctor-notes.destroy');

        // جدول إعطاء وجرعات الأدوية ومضخات التسريب المستمر (MAR)
        Route::post('/admissions/{admission}/medication-schedules', [\App\Http\Controllers\CcuCareController::class, 'storeMedicationSchedule'])->name('medication-schedules.store');
        Route::post('/medication-schedules/{schedule}/administer-quick', [\App\Http\Controllers\CcuCareController::class, 'administerMedicationQuick'])->name('medication-schedules.administer-quick');
        Route::post('/medication-schedules/{schedule}/toggle', [\App\Http\Controllers\CcuCareController::class, 'toggleMedicationSchedule'])->name('medication-schedules.toggle');
        Route::delete('/medication-schedules/{schedule}', [\App\Http\Controllers\CcuCareController::class, 'destroyMedicationSchedule'])->name('medication-schedules.destroy');

        // استشارات الأطباء التخصصية
        Route::post('/admissions/{admission}/consultations', [\App\Http\Controllers\CcuCareController::class, 'storeConsultation'])->name('consultations.store');
        Route::post('/consultations/{consultation}/respond', [\App\Http\Controllers\CcuCareController::class, 'respondConsultation'])->name('consultations.respond');

        // المرفقات والتقارير الطبية وتخطيط القلب
        Route::post('/admissions/{admission}/attachments', [\App\Http\Controllers\CcuCareController::class, 'storeAttachment'])->name('attachments.store');
        Route::delete('/attachments/{attachment}', [\App\Http\Controllers\CcuCareController::class, 'destroyAttachment'])->name('attachments.destroy');

        // التشخيص الأولي وتبديل الباقات والخدمات الإضافية داخل طبلة الطبيب
        Route::post('/admissions/{admission}/initial-diagnosis', [\App\Http\Controllers\CcuCareController::class, 'updateInitialDiagnosis'])->name('admissions.initial-diagnosis.update');
        Route::post('/admissions/{admission}/switch-service', [\App\Http\Controllers\CcuCareController::class, 'switchService'])->name('admissions.switch-service');
        Route::post('/admissions/{admission}/addon-service', [\App\Http\Controllers\CcuCareController::class, 'addCustomService'])->name('admissions.addon-service');

        // لوحة التحكم الداينمك بالأسعار والشرائح والضوابط (CCU Tariffs, Brackets & Settings)
        Route::get('/services', [\App\Http\Controllers\CcuServiceController::class, 'index'])->name('services.index');
        Route::post('/services', [\App\Http\Controllers\CcuServiceController::class, 'store'])->name('services.store');
        Route::put('/services/{service}', [\App\Http\Controllers\CcuServiceController::class, 'update'])->name('services.update');
        Route::post('/services/{service}/toggle', [\App\Http\Controllers\CcuServiceController::class, 'toggle'])->name('services.toggle');
        Route::post('/brackets', [\App\Http\Controllers\CcuServiceController::class, 'storeBracket'])->name('brackets.store');
        Route::put('/brackets/{bracket}', [\App\Http\Controllers\CcuServiceController::class, 'updateBracket'])->name('brackets.update');
        Route::delete('/brackets/{bracket}', [\App\Http\Controllers\CcuServiceController::class, 'destroyBracket'])->name('brackets.destroy');
        Route::post('/settings', [\App\Http\Controllers\CcuServiceController::class, 'updateSettings'])->name('settings.update');
    });

    // إدارة أجور العمليات الجراحية
    Route::prefix('surgical-operations')->name('surgical-operations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SurgicalOperationController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\SurgicalOperationController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\SurgicalOperationController::class, 'store'])->name('store');
        Route::get('/{surgicalOperation}/edit', [\App\Http\Controllers\SurgicalOperationController::class, 'edit'])->name('edit');
        Route::put('/{surgicalOperation}', [\App\Http\Controllers\SurgicalOperationController::class, 'update'])->name('update');
        Route::post('/rename-category', [\App\Http\Controllers\SurgicalOperationController::class, 'renameCategory'])->name('rename-category');
        Route::get('/trashed', [\App\Http\Controllers\SurgicalOperationController::class, 'trashed'])->name('trashed');
        Route::patch('/{surgicalOperation}/restore', [\App\Http\Controllers\SurgicalOperationController::class, 'restore'])->name('restore');
        Route::delete('/{surgicalOperation}', [\App\Http\Controllers\SurgicalOperationController::class, 'destroy'])->name('destroy');
    });

    // إدارة قوالب التشخيص والتقارير الجراحية
    Route::prefix('operative-report-templates')->name('operative-report-templates.')->group(function () {
        Route::get('/', [\App\Http\Controllers\OperativeReportTemplateController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\OperativeReportTemplateController::class, 'store'])->name('store');
        Route::put('/{operativeReportTemplate}', [\App\Http\Controllers\OperativeReportTemplateController::class, 'update'])->name('update');
        Route::patch('/{operativeReportTemplate}/toggle', [\App\Http\Controllers\OperativeReportTemplateController::class, 'toggleStatus'])->name('toggle');
        Route::delete('/{operativeReportTemplate}', [\App\Http\Controllers\OperativeReportTemplateController::class, 'destroy'])->name('destroy');
    });

    // إدارة مساعدي الجراحين
    Route::prefix('surgical-assistants')->name('surgical-assistants.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SurgicalAssistantController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\SurgicalAssistantController::class, 'store'])->name('store');
        Route::put('/{surgicalAssistant}', [\App\Http\Controllers\SurgicalAssistantController::class, 'update'])->name('update');
        Route::patch('/{surgicalAssistant}/toggle-status', [\App\Http\Controllers\SurgicalAssistantController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{surgicalAssistant}', [\App\Http\Controllers\SurgicalAssistantController::class, 'destroy'])->name('destroy');
    });

    // إدارة الطوارئ
    Route::prefix('emergency')->name('emergency.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EmergencyController::class, 'index'])->name('index');
        Route::get('/dashboard', [\App\Http\Controllers\EmergencyController::class, 'dashboard'])->name('dashboard');
        Route::get('/create', [\App\Http\Controllers\EmergencyController::class, 'create'])->name('create');
        Route::get('/search-patients', [\App\Http\Controllers\EmergencyController::class, 'searchPatients'])->name('search-patients');
        Route::post('/', [\App\Http\Controllers\EmergencyController::class, 'store'])->name('store');
        Route::get('/{emergency}', [\App\Http\Controllers\EmergencyController::class, 'show'])->name('show');
        Route::get('/{emergency}/edit', [\App\Http\Controllers\EmergencyController::class, 'edit'])->name('edit');
        Route::put('/{emergency}', [\App\Http\Controllers\EmergencyController::class, 'update'])->name('update');
        Route::delete('/{emergency}', [\App\Http\Controllers\EmergencyController::class, 'destroy'])->name('destroy');
        Route::post('/{emergency}/vitals', [\App\Http\Controllers\EmergencyController::class, 'updateVitals'])->name('update-vitals');
        Route::post('/{emergency}/start-treatment', [\App\Http\Controllers\EmergencyController::class, 'startTreatment'])->name('start-treatment');
        Route::post('/{emergency}/complete', [\App\Http\Controllers\EmergencyController::class, 'complete'])->name('complete');
        Route::post('/{emergency}/update-medical', [\App\Http\Controllers\EmergencyController::class, 'updateMedical'])->name('update-medical');
        Route::post('/{emergency}/treatments', [\App\Http\Controllers\EmergencyController::class, 'storeTreatment'])->name('treatments.store');
        Route::delete('/{emergency}/treatments/{treatment}', [\App\Http\Controllers\EmergencyController::class, 'destroyTreatment'])->name('treatments.destroy');
        Route::get('/{emergency}/substitution-requests', [\App\Http\Controllers\EmergencyController::class, 'getSubstitutionRequests'])->name('substitution-requests');
        Route::post('/{emergency}/respond-substitution', [\App\Http\Controllers\EmergencyController::class, 'respondToEmergencySubstitution'])->name('respond-substitution');
        Route::post('/{emergency}/create-consultation', [\App\Http\Controllers\EmergencyController::class, 'createConsultation'])->name('create-consultation');
        Route::post('/{emergency}/request-lab', [\App\Http\Controllers\EmergencyController::class, 'requestLab'])->name('request-lab');
        Route::post('/{emergency}/request-radiology', [\App\Http\Controllers\EmergencyController::class, 'requestRadiology'])->name('request-radiology');
        Route::delete('/{emergency}/remove-request-item', [\App\Http\Controllers\EmergencyController::class, 'removeRequestItem'])->name('remove-request-item');
        Route::post('/{emergency}/cancel-request', [\App\Http\Controllers\EmergencyController::class, 'cancelEmergencyRequest'])->name('cancel-request');
        Route::post('/{emergency}/transfer-to-surgery', [\App\Http\Controllers\EmergencyController::class, 'transferToSurgery'])->name('transfer-to-surgery');
        Route::post('/{emergency}/transfer-to-admission', [\App\Http\Controllers\EmergencyController::class, 'transferToAdmission'])->name('transfer-to-admission');
        Route::post('/{emergency}/discharge', [\App\Http\Controllers\EmergencyController::class, 'discharge'])->name('discharge');
        Route::post('/{emergency}/cancel', [\App\Http\Controllers\EmergencyController::class, 'cancel'])->name('cancel');
        Route::get('/{emergency}/medical-report', [\App\Http\Controllers\EmergencyController::class, 'medicalReport'])->name('medical-report');

        // تحديث حالة طلبات الخدمات التمريضية
        Route::put('/nursing-request/{request}', [\App\Http\Controllers\EmergencyController::class, 'updateNursingRequest'])->name('nursing-request.update');

        // emergency patient records
        Route::get('/patients', [\App\Http\Controllers\EmergencyPatientController::class, 'index'])->name('patients.index');
        Route::get('/patients/{patient}', [\App\Http\Controllers\EmergencyPatientController::class, 'show'])->name('patients.show');
        Route::post('/patients/{patient}/migrate', [\App\Http\Controllers\EmergencyPatientController::class, 'migrate'])->name('patients.migrate');
    });

    // إدارة خدمات الطوارئ
    Route::get('emergency-services/export', [\App\Http\Controllers\EmergencyServiceController::class, 'export'])->name('emergency-services.export');
    Route::post('emergency-services/import', [\App\Http\Controllers\EmergencyServiceController::class, 'import'])->name('emergency-services.import');
    Route::post('emergency-services/global-toggle', [\App\Http\Controllers\EmergencyServiceController::class, 'globalToggle'])->name('emergency-services.global-toggle');
    Route::post('emergency-services/bulk-action', [\App\Http\Controllers\EmergencyServiceController::class, 'bulkAction'])->name('emergency-services.bulk-action');
    Route::post('emergency-services/{emergencyService}/quick-toggle', [\App\Http\Controllers\EmergencyServiceController::class, 'quickToggle'])->name('emergency-services.quick-toggle');
    Route::resource('emergency-services', \App\Http\Controllers\EmergencyServiceController::class)->except(['create', 'show', 'edit']);
    Route::post('emergency-services/{emergencyService}/toggle', [\App\Http\Controllers\EmergencyServiceController::class, 'toggleStatus'])->name('emergency-services.toggle');

    // تحليلات الطوارئ للمحاسب
    Route::get('/accountant/emergency-analytics', [\App\Http\Controllers\AccountantController::class, 'emergencyAnalytics'])->name('accountant.emergency.analytics');
    Route::get('/accountant/emergency-referrals-stats', [\App\Http\Controllers\AccountantController::class, 'emergencyReferralsStats'])->name('accountant.emergency.referrals-stats');
    Route::get('/accountant/diagnostic-analytics', [\App\Http\Controllers\AccountantController::class, 'diagnosticAnalytics'])->name('accountant.diagnostics.analytics');
    Route::get('/accountant/nicu-analytics', [\App\Http\Controllers\AccountantController::class, 'nicuAnalytics'])->name('accountant.nicu.analytics');
    Route::get('/accountant/ccu-analytics', [\App\Http\Controllers\AccountantController::class, 'ccuAnalytics'])->name('accountant.ccu.analytics');

    // إدارة الموارد البشرية (HR Management)
    Route::prefix('hr')->name('hr.')->middleware(['permission:view hr'])->group(function () {
        // إدارة المستمسكات
        Route::post('employees/{employee}/documents', [\App\Http\Controllers\HR\HrEmployeeController::class, 'uploadDocument'])->name('employees.documents.upload');
        Route::get('employees/documents/{document}/download', [\App\Http\Controllers\HR\HrEmployeeController::class, 'downloadDocument'])->name('employees.documents.download');
        Route::delete('employees/documents/{document}', [\App\Http\Controllers\HR\HrEmployeeController::class, 'destroyDocument'])->name('employees.documents.destroy');

        // سجل العقوبات والمكافآت للموظف
        Route::post('employees/{employee}/actions', [\App\Http\Controllers\HR\HrEmployeeController::class, 'storeAction'])->name('employees.actions.store');
        Route::post('employees/actions/{action}/cancel', [\App\Http\Controllers\HR\HrEmployeeController::class, 'cancelAction'])->name('employees.actions.cancel');
        Route::post('employees/actions/{action}/request-cancel', [\App\Http\Controllers\HR\HrEmployeeController::class, 'requestCancelAction'])->name('employees.actions.request-cancel');
        Route::post('employees/actions/{action}/approve-cancel', [\App\Http\Controllers\HR\HrEmployeeController::class, 'approveCancelAction'])->name('employees.actions.approve-cancel');
        Route::post('employees/actions/{action}/reject-cancel', [\App\Http\Controllers\HR\HrEmployeeController::class, 'rejectCancelAction'])->name('employees.actions.reject-cancel');
        Route::post('employees/actions/{action}/restore', [\App\Http\Controllers\HR\HrEmployeeController::class, 'restoreAction'])->name('employees.actions.restore');
        Route::delete('employees/actions/{action}', [\App\Http\Controllers\HR\HrEmployeeController::class, 'destroyAction'])->name('employees.actions.destroy');

        // العقوبات والمكافآت الجماعية وحوكمة الـ 48 ساعة
        Route::get('bulk-actions', [\App\Http\Controllers\HR\HrBulkActionController::class, 'index'])->name('bulk-actions.index');
        Route::post('bulk-actions', [\App\Http\Controllers\HR\HrBulkActionController::class, 'store'])->name('bulk-actions.store');
        Route::get('bulk-actions/{batch}', [\App\Http\Controllers\HR\HrBulkActionController::class, 'show'])->name('bulk-actions.show');
        Route::post('bulk-actions/{batch}/cancel', [\App\Http\Controllers\HR\HrBulkActionController::class, 'cancelBatch'])->name('bulk-actions.cancel');
        Route::post('bulk-actions/{batch}/request-cancel', [\App\Http\Controllers\HR\HrBulkActionController::class, 'requestCancelBatch'])->name('bulk-actions.request-cancel');
        Route::post('bulk-actions/{batch}/approve-cancel', [\App\Http\Controllers\HR\HrBulkActionController::class, 'approveCancelBatch'])->name('bulk-actions.approve-cancel');
        Route::post('bulk-actions/{batch}/reject-cancel', [\App\Http\Controllers\HR\HrBulkActionController::class, 'rejectCancelBatch'])->name('bulk-actions.reject-cancel');

        // طلبات الإجازات (لوحة الإدارة ومديري الأقسام)
        Route::get('leaves', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'index'])->name('leaves.index');
        Route::post('leaves', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'store'])->name('leaves.store');
        Route::post('leaves/{leaveRequest}/dept-approve', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'deptApprove'])->name('leaves.dept-approve');
        Route::post('leaves/{leaveRequest}/dept-reject', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'deptReject'])->name('leaves.dept-reject');
        Route::post('leaves/{leaveRequest}/admin-approve', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'adminApprove'])->name('leaves.admin-approve');
        Route::post('leaves/{leaveRequest}/admin-reject', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'adminReject'])->name('leaves.admin-reject');

        // ربط حساب دخول الموظف
        Route::post('employees/{employee}/link-user', [\App\Http\Controllers\HR\HrEmployeeController::class, 'linkUser'])->name('employees.link-user');

        // طباعة باجة وهوية الموظف (ID Badge)
        Route::get('employees/{employee}/badge', [\App\Http\Controllers\HR\HrEmployeeController::class, 'badge'])->name('employees.badge');

        // إدارة الموظفين
        Route::get('employees/{employee}/roster', [\App\Http\Controllers\HR\HrEmployeeController::class, 'roster'])->name('employees.roster');
        Route::resource('employees', \App\Http\Controllers\HR\HrEmployeeController::class);

        // إعدادات العقوبات والمكافآت
        Route::resource('action_settings', \App\Http\Controllers\HR\HrActionSettingController::class)->except(['create', 'show', 'edit']);

        // نظام الرواتب
        Route::get('payrolls/slip/{slip}/print', [\App\Http\Controllers\HR\HrPayrollController::class, 'printSlip'])->name('payrolls.slip.print');
        Route::resource('payrolls', \App\Http\Controllers\HR\HrPayrollController::class)->except(['edit', 'update']);
        Route::post('payrolls/{payroll}/approve', [\App\Http\Controllers\HR\HrPayrollController::class, 'approve'])->name('payrolls.approve');
        Route::post('payrolls/slip/{slip}', [\App\Http\Controllers\HR\HrPayrollController::class, 'updateSlip'])->name('payrolls.slip.update');

        // الدوام والخفارات
        Route::resource('shifts', \App\Http\Controllers\HR\HrShiftController::class)->except(['show']);
        Route::post('schedules/swap', [\App\Http\Controllers\HR\HrScheduleController::class, 'swap'])->name('schedules.swap');
        Route::get('schedules/emergency-cover-search', [\App\Http\Controllers\HR\HrScheduleController::class, 'emergencyCoverSearch'])->name('schedules.emergency-cover-search');
        Route::post('schedules/copy-last-week', [\App\Http\Controllers\HR\HrScheduleController::class, 'copyLastWeek'])->name('schedules.copy-last-week');
        Route::post('schedules/auto-fill-defaults', [\App\Http\Controllers\HR\HrScheduleController::class, 'autoFillDefaults'])->name('schedules.auto-fill-defaults');
        Route::post('schedules/clear-range', [\App\Http\Controllers\HR\HrScheduleController::class, 'clearRange'])->name('schedules.clear-range');
        Route::post('schedules/update-cell', [\App\Http\Controllers\HR\HrScheduleController::class, 'updateCell'])->name('schedules.update-cell');
        Route::post('schedules/toggle-attendance', [\App\Http\Controllers\HR\HrScheduleController::class, 'toggleAttendance'])->name('schedules.toggle-attendance');
        Route::post('schedules/submit-approval', [\App\Http\Controllers\HR\HrScheduleController::class, 'submitApproval'])->name('schedules.submit-approval');
        Route::post('schedules/approvals/{approval}/final-approve', [\App\Http\Controllers\HR\HrScheduleController::class, 'finalApprove'])->name('schedules.final-approve');
        Route::post('schedules/approvals/{approval}/reopen', [\App\Http\Controllers\HR\HrScheduleController::class, 'reopenApproval'])->name('schedules.reopen-approval');
        Route::resource('schedules', \App\Http\Controllers\HR\HrScheduleController::class);

        // المخصصات الثابتة
        Route::post('employees/{employee}/allowances', [\App\Http\Controllers\HR\HrAllowanceController::class, 'store'])->name('employees.allowances.store');
        Route::put('employees/allowances/{allowance}', [\App\Http\Controllers\HR\HrAllowanceController::class, 'update'])->name('employees.allowances.update');
        Route::delete('employees/allowances/{allowance}', [\App\Http\Controllers\HR\HrAllowanceController::class, 'destroy'])->name('employees.allowances.destroy');

        // السلف
        Route::post('employees/{employee}/loans', [\App\Http\Controllers\HR\HrLoanController::class, 'store'])->name('employees.loans.store');
        Route::post('employees/loans/{loan}/cancel', [\App\Http\Controllers\HR\HrLoanController::class, 'cancel'])->name('employees.loans.cancel');

        // الغيابات
        Route::post('employees/{employee}/absences', [\App\Http\Controllers\HR\HrAbsenceController::class, 'store'])->name('employees.absences.store');
        Route::delete('employees/absences/{absence}', [\App\Http\Controllers\HR\HrAbsenceController::class, 'destroy'])->name('employees.absences.destroy');

        // العمل الإضافي
        Route::post('employees/{employee}/overtimes', [\App\Http\Controllers\HR\HrOvertimeController::class, 'store'])->name('employees.overtimes.store');
        Route::delete('employees/overtimes/{overtime}', [\App\Http\Controllers\HR\HrOvertimeController::class, 'destroy'])->name('employees.overtimes.destroy');

        // إعدادات وقوائم الموارد البشرية والحقول
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [\App\Http\Controllers\HR\HrSettingsController::class, 'index'])->name('index');
            Route::post('/fields', [\App\Http\Controllers\HR\HrSettingsController::class, 'updateFieldRequirements'])->name('update-fields');
            Route::put('/fields/{field}', [\App\Http\Controllers\HR\HrSettingsController::class, 'updateField'])->name('update-field');
            Route::post('/options', [\App\Http\Controllers\HR\HrSettingsController::class, 'storeLookupOption'])->name('store-option');
            Route::put('/options/{option}', [\App\Http\Controllers\HR\HrSettingsController::class, 'updateLookupOption'])->name('update-option');
            Route::patch('/options/{option}/toggle', [\App\Http\Controllers\HR\HrSettingsController::class, 'toggleLookupOption'])->name('toggle-option');
            Route::delete('/options/{option}', [\App\Http\Controllers\HR\HrSettingsController::class, 'destroyLookupOption'])->name('destroy-option');
        });
    });

    // بوابة الموظف الشخصية (إجازاتي وجدولي - متاحة لأي موظف مربوط بحساب دخول)
    Route::get('my-leaves', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'myLeaves'])->name('my.leaves.index');
    Route::post('my-leaves', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'submitMyLeave'])->name('my.leaves.store');
    Route::post('my-leaves/{leaveRequest}/cancel', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'cancelMyLeave'])->name('my.leaves.cancel');
    Route::get('my-roster', [\App\Http\Controllers\HR\HrLeaveRequestController::class, 'myRoster'])->name('my.roster');

    // إدارة الصيدلية (Pharmacy Management)
    Route::prefix('pharmacy')->name('pharmacy.')->middleware(['permission:view pharmacy'])->group(function () {
        // إدارة الخدمات الصيدلانية غير المخزنية
        Route::resource('services', \App\Http\Controllers\Pharmacy\PharmacyServiceController::class)->except(['create', 'show', 'edit']);
        Route::post('services/{service}/toggle', [\App\Http\Controllers\Pharmacy\PharmacyServiceController::class, 'toggleStatus'])->name('services.toggle');

        // استيراد الأدوية ونموذج الإكسل
        Route::get('medicines/import', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'showImport'])->name('medicines.import');
        Route::post('medicines/import', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'import'])->name('medicines.import.process');
        Route::get('medicines/template', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'downloadTemplate'])->name('medicines.template');

        // ربط وإلغاء ربط البدائل الدوائية
        Route::post('medicines/{medicine}/alternatives', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'addAlternative'])->name('medicines.alternatives.add');
        Route::delete('medicines/{medicine}/alternatives/{alternative}', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'removeAlternative'])->name('medicines.alternatives.remove');

        // البحث السريع عبر الباركود والاسم
        Route::get('medicines/search', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'searchApi'])->name('medicines.search');

        // التعديل اللحظي المباشر لأسعار البيع النقدي (العلبة والشريط)
        Route::patch('medicines/{medicine}/quick-price', [\App\Http\Controllers\Pharmacy\MedicineController::class, 'updateQuickPrice'])
            ->name('medicines.quick-price')
            ->middleware('role_or_permission:admin|admin-hsop|hospital_admin|super_admin|manage medicines|edit medicines|pharmacy_staff');

        // إدارة الأدوية والمستلزمات
        Route::resource('medicines', \App\Http\Controllers\Pharmacy\MedicineController::class);

        // إدارة الشحنات وتنبيهات الصلاحية (FEFO Dashboard)
        Route::post('batches/{batch}/status', [\App\Http\Controllers\Pharmacy\MedicineBatchController::class, 'changeStatus'])->name('batches.status');
        Route::resource('batches', \App\Http\Controllers\Pharmacy\MedicineBatchController::class);

        // نقطة البيع السريعة والصرف (POS)
        Route::get('pos', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'index'])->name('pos.index');
        Route::get('pos/search', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'search'])->name('pos.search');
        Route::get('pos/pending-prescriptions', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'pendingPrescriptions'])->name('pos.pending-prescriptions');
        Route::get('pos/prescriptions/{prescription}', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'getPrescriptionDetails'])->name('pos.prescriptions.show');
        Route::post('pos/prescriptions/{prescription}/dispense', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'dispensePrescription'])->name('pos.prescriptions.dispense');
        Route::post('pos/prescription-items/{item}/suggest-alternative', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'suggestAlternative'])->name('pos.items.suggest-alternative');
        Route::post('pos/store', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'store'])->name('pos.store');
        Route::get('pos/held', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'heldBills'])->name('pos.held');
        Route::get('pos/held/{sale}/resume', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'resumeHeldBill'])->name('pos.held.resume');
        Route::delete('pos/held/{sale}', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'deleteHeldBill'])->name('pos.held.delete');
        Route::get('pos/sales/{sale}/print', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'printReceipt'])->name('pos.sales.print');
        Route::get('pos/sales', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'history'])->name('pos.sales.history');
        Route::get('pos/sales/{sale}', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'showSale'])->name('pos.sales.show');
        Route::post('pos/sales/{sale}/handoff', [\App\Http\Controllers\Pharmacy\PharmacyPosController::class, 'completeHandoff'])->name('pos.sales.handoff');
    });

    // مسارات التحكم بالطابور والاستدعاء (تحتاج تسجيل دخول)
    Route::prefix('queue')->name('queue.')->group(function () {
        Route::post('/assign-room', [\App\Http\Controllers\DoctorQueueController::class, 'assignDoctorRoom'])->name('assign-room');
        Route::post('/doctor/{doctor}/call-next', [\App\Http\Controllers\DoctorQueueController::class, 'callNext'])->name('doctor.call-next');
        Route::post('/appointment/{appointment}/call-specific', [\App\Http\Controllers\DoctorQueueController::class, 'callSpecific'])->name('appointment.call-specific');
        Route::post('/appointment/{appointment}/recall', [\App\Http\Controllers\DoctorQueueController::class, 'recall'])->name('appointment.recall');
        Route::post('/appointment/{appointment}/start-consultation', [\App\Http\Controllers\DoctorQueueController::class, 'startConsultation'])->name('appointment.start-consultation');
        Route::post('/appointment/{appointment}/skip', [\App\Http\Controllers\DoctorQueueController::class, 'skip'])->name('appointment.skip');
        Route::post('/visit/{visit}/call-results', [\App\Http\Controllers\DoctorQueueController::class, 'callForResults'])->name('visit.call-results');
    });
});

// مسارات شاشات الطابور العامة والصوت (يمكن فتحها على التلفاز دون جلسة كاشير)
Route::prefix('queue')->name('queue.')->group(function () {
    Route::get('/live', [\App\Http\Controllers\DoctorQueueController::class, 'liveDisplay'])->name('live');
    Route::get('/doctor', [\App\Http\Controllers\DoctorQueueController::class, 'liveDisplay']);
    Route::get('/room/{roomNumber}', [\App\Http\Controllers\DoctorQueueController::class, 'roomDisplay'])->name('room');
    Route::get('/room/{roomNumber}/data', [\App\Http\Controllers\DoctorQueueController::class, 'roomQueueData'])->name('room.data');
    Route::get('/doctor/{doctor}', [\App\Http\Controllers\DoctorQueueController::class, 'display'])->name('doctor.display');
    Route::get('/doctor/{doctor}/data', [\App\Http\Controllers\DoctorQueueController::class, 'queueData'])->name('doctor.data');
    Route::get('/available-doctors', [\App\Http\Controllers\DoctorQueueController::class, 'availableDoctorsList'])->name('available-doctors');
    Route::get('/all-clinics', [\App\Http\Controllers\DoctorQueueController::class, 'allClinicsDisplay'])->name('all-clinics.display');
    Route::get('/all-clinics/data', [\App\Http\Controllers\DoctorQueueController::class, 'allClinicsData'])->name('all-clinics.data');
    Route::get('/tts', [\App\Http\Controllers\DoctorQueueController::class, 'tts'])->name('tts');
    Route::get('/track/{appointment}', [\App\Http\Controllers\DoctorQueueController::class, 'patientLiveTracker'])->name('patient.track');
});

// تضمين مسارات مركز العيون
require base_path('routes/eye.php');
// مسار بوت التيليجرام لاستقبال التحديثات
Route::match(['get', 'post'], '/api/telegram/webhook', [\App\Http\Controllers\TelegramBotController::class, 'handleWebhook'])->name('telegram.webhook');
Route::match(['get', 'post'], '/telegram/webhook', [\App\Http\Controllers\TelegramBotController::class, 'handleWebhook']);

// فحص تشخيصي مباشر للنداء
Route::get('/api/telegram/test-call', function () {
    $lastWithChat = \App\Models\Appointment::with(['patient.user', 'doctor.user'])
        ->whereNotNull('telegram_chat_id')
        ->latest('id')
        ->first();

    $latestAppt = \App\Models\Appointment::with(['patient.user', 'doctor.user'])->latest('id')->first();

    $target = $lastWithChat ?: $latestAppt;

    if (! $target) {
        return response()->json(['error' => 'No appointments found in database']);
    }

    $chatId = $target->telegram_chat_id
        ?? optional($target->patient)->telegram_chat_id
        ?? 677648429;

    $target->telegram_chat_id = $chatId;

    $sent = app(\App\Services\TelegramService::class)->sendTurnAlert($target);

    return response()->json([
        'success' => $sent,
        'target_appointment_id' => $target->id,
        'patient_name' => optional(optional($target->patient)->user)->name,
        'doctor_name' => optional(optional($target->doctor)->user)->name,
        'chat_id_used' => $chatId,
        'latest_appointment_in_db' => $latestAppt ? [
            'id' => $latestAppt->id,
            'status' => $latestAppt->status,
            'telegram_chat_id' => $latestAppt->telegram_chat_id,
            'patient_chat_id' => optional($latestAppt->patient)->telegram_chat_id,
        ] : null,
    ]);
});

// استبيان تقييم غرفة الرقود العام لهاتف المريض (Public Inpatient Room Survey by UUID)
Route::get('/rate/{uuid}', [\App\Http\Controllers\InpatientSurveyController::class, 'showByUuid'])->name('inpatient-surveys.public.show');
Route::post('/rate/{uuid}', [\App\Http\Controllers\InpatientSurveyController::class, 'submitByUuid'])->name('inpatient-surveys.public.submit');
Route::get('/rate/{uuid}/thank-you', [\App\Http\Controllers\InpatientSurveyController::class, 'thankYou'])->name('inpatient-surveys.public.thank-you');

// خدمة وتقديم ملفات التخزين العام (Fallback Storage File Server)
// يضمن فتح صور ومرفقات الأشعة والمختبر والتقارير دون أخطاء 403 في السيرفرات المشتركة
Route::get('/storage/{path}', function (string $path) {
    if (str_contains($path, '..')) {
        abort(404);
    }

    $fullPath = storage_path('app/public/'.$path);

    if (! file_exists($fullPath) || is_dir($fullPath)) {
        abort(404, 'الملف المطلوب غير موجود في وحدة التخزين');
    }

    $mime = @mime_content_type($fullPath) ?: 'application/octet-stream';

    return response()->file($fullPath, [
        'Content-Type' => $mime,
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*')->name('storage.file.serve');

// ==========================================
// النظام المحاسبي الموحد العراقي (Accounting Module)
// ==========================================
Route::prefix('accounting')->name('accounting.')->middleware(['auth'])->group(function () {
    // شجرة الحسابات
    Route::get('/chart-of-accounts', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'index'])->name('chart.index');
    Route::get('/chart-of-accounts/export', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'exportCsv'])->name('chart.export');
    Route::get('/chart-of-accounts/details/{account}', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'getDetails'])->name('chart.details');
    Route::get('/chart-of-accounts/{account}/statement', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'printStatement'])->name('chart.statement');
    Route::get('/chart-of-accounts/{account}/export-ledger', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'exportLedger'])->name('chart.export-ledger');
    Route::get('/chart-of-accounts/suggest-code', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'suggestCode'])->name('chart.suggest-code');
    Route::post('/chart-of-accounts', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'store'])->name('chart.store');
    Route::put('/chart-of-accounts/{account}', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'update'])->name('chart.update');
    Route::patch('/chart-of-accounts/{account}/toggle', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'toggleActive'])->name('chart.toggle');
    Route::post('/chart-of-accounts/{account}/split', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'splitWithEntries'])->name('chart.split');
    Route::post('/chart-of-accounts/lines/{line}/reclassify', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'reclassifyLine'])->name('chart.reclassify-line');
    Route::delete('/chart-of-accounts/{account}', [\App\Http\Controllers\Accounting\ChartOfAccountsController::class, 'destroy'])->name('chart.destroy');

    // ربط الخدمات والأقسام بشجرة الحسابات
    Route::get('/revenue-mappings', [\App\Http\Controllers\Accounting\RevenueMappingController::class, 'index'])->name('revenue-mappings.index');
    Route::post('/revenue-mappings/upsert', [\App\Http\Controllers\Accounting\RevenueMappingController::class, 'upsert'])->name('revenue-mappings.upsert');
    Route::get('/revenue-mappings/retroactive-preview', [\App\Http\Controllers\Accounting\RevenueMappingController::class, 'previewRetroactiveClear'])->name('revenue-mappings.retroactive-preview');
    Route::post('/revenue-mappings/retroactive-execute', [\App\Http\Controllers\Accounting\RevenueMappingController::class, 'executeRetroactiveClear'])->name('revenue-mappings.retroactive-execute');
    Route::get('/revenue-mappings/migrate-preview', [\App\Http\Controllers\Accounting\RevenueMappingController::class, 'previewAccountMigration'])->name('revenue-mappings.migrate-preview');
    Route::post('/revenue-mappings/migrate-execute', [\App\Http\Controllers\Accounting\RevenueMappingController::class, 'executeAccountMigration'])->name('revenue-mappings.migrate-execute');

    // مراكز التكلفة
    Route::get('/cost-centers', [\App\Http\Controllers\Accounting\CostCenterController::class, 'index'])->name('cost-centers.index');
    Route::post('/cost-centers', [\App\Http\Controllers\Accounting\CostCenterController::class, 'store'])->name('cost-centers.store');

    // السندات والقيود
    Route::get('/vouchers', [\App\Http\Controllers\Accounting\VoucherController::class, 'index'])->name('vouchers.index');
    Route::get('/vouchers/create/{type?}', [\App\Http\Controllers\Accounting\VoucherController::class, 'create'])->name('vouchers.create');
    Route::post('/vouchers', [\App\Http\Controllers\Accounting\VoucherController::class, 'store'])->name('vouchers.store');
    Route::get('/vouchers/{entry}/print', [\App\Http\Controllers\Accounting\VoucherController::class, 'print'])->name('vouchers.print');
    Route::post('/vouchers/{entry}/reverse', [\App\Http\Controllers\Accounting\VoucherController::class, 'reverse'])->name('vouchers.reverse');
    Route::get('/vouchers/tafqeet/words', [\App\Http\Controllers\Accounting\VoucherController::class, 'tafqeet'])->name('vouchers.tafqeet');

    // تسوية وكشوفات حسابات الكوادر الطبية
    Route::get('/staff-settlements', [\App\Http\Controllers\Accounting\StaffSettlementController::class, 'index'])->name('staff-settlements.index');
    Route::post('/staff-settlements/payout', [\App\Http\Controllers\Accounting\StaffSettlementController::class, 'storePayout'])->name('staff-settlements.payout');
    Route::get('/staff-settlements/print-statement', [\App\Http\Controllers\Accounting\StaffSettlementController::class, 'printStatement'])->name('staff-settlements.print-statement');
    Route::get('/staff-settlements/{settlement}/print-voucher', [\App\Http\Controllers\Accounting\StaffSettlementController::class, 'printSettlementVoucher'])->name('staff-settlements.print-voucher');

    // واجهة الشركات الدائنة والمجهزين (232142)
    Route::get('/companies', [\App\Http\Controllers\Accounting\CompanyCreditorController::class, 'index'])->name('companies.index');
    Route::post('/companies', [\App\Http\Controllers\Accounting\CompanyCreditorController::class, 'store'])->name('companies.store');
    Route::put('/companies/{company}', [\App\Http\Controllers\Accounting\CompanyCreditorController::class, 'update'])->name('companies.update');
    Route::patch('/companies/{company}/toggle', [\App\Http\Controllers\Accounting\CompanyCreditorController::class, 'toggle'])->name('companies.toggle');
    Route::delete('/companies/{company}', [\App\Http\Controllers\Accounting\CompanyCreditorController::class, 'destroy'])->name('companies.destroy');
    Route::get('/companies/{company}', [\App\Http\Controllers\Accounting\CompanyCreditorController::class, 'show'])->name('companies.show');

    // إعدادات المنظومة المالية والعملات وفروق الصرف
    Route::get('/settings', [\App\Http\Controllers\Accounting\AccountingSettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/currencies', [\App\Http\Controllers\Accounting\AccountingSettingsController::class, 'storeCurrency'])->name('settings.currencies.store');
    Route::put('/settings/currencies/{currency}', [\App\Http\Controllers\Accounting\AccountingSettingsController::class, 'updateCurrency'])->name('settings.currencies.update');
    Route::post('/settings/currencies/{currency}/revalue', [\App\Http\Controllers\Accounting\AccountingSettingsController::class, 'revalueCurrency'])->name('settings.currencies.revalue');
});

// قسم الإحصاء والتقارير الرسمية (معزول 100% — قراءة فقط)
Route::prefix('statistics')
    ->name('statistics.')
    ->middleware(['auth', 'permission:view statistics|view statistics reports|view statistics daily surgeries|view statistics births|view statistics icd10|view statistics emergency form'])
    ->group(function () {
        // الواجهة 1: التقارير الطبية (التقرير الطبي + تقارير الاستشارية والطوارئ + كشف حساب المريض + طلب الكاشير)
        Route::middleware('permission:view statistics reports')->group(function () {
            Route::get('/', [\App\Http\Controllers\Statistics\StatisticsDashboardController::class, 'index'])->name('index');
            Route::get('/patients/search', [\App\Http\Controllers\Statistics\StatisticsDashboardController::class, 'searchPatients'])->name('patients.search');

            // التقرير 1: التقرير الطبي (شهادة دخول وخروج)
            Route::get('/medical-certificate', [\App\Http\Controllers\Statistics\MedicalCertificateController::class, 'index'])->name('medical-certificate.index');
            Route::get('/medical-certificate/episode/{sourceType}/{sourceId}', [\App\Http\Controllers\Statistics\MedicalCertificateController::class, 'episode'])->name('medical-certificate.episode');
            Route::get('/medical-certificate/print', [\App\Http\Controllers\Statistics\MedicalCertificateController::class, 'print'])->name('medical-certificate.print');

            // التقرير 1ب: تقارير الاستشارية والطوارئ
            Route::get('/outpatient-report', [\App\Http\Controllers\Statistics\OutpatientEmergencyReportController::class, 'index'])->name('outpatient-report.index');
            Route::get('/outpatient-report/episode/{sourceType}/{sourceId}', [\App\Http\Controllers\Statistics\OutpatientEmergencyReportController::class, 'episode'])->name('outpatient-report.episode');
            Route::get('/outpatient-report/print', [\App\Http\Controllers\Statistics\OutpatientEmergencyReportController::class, 'print'])->name('outpatient-report.print');

            // التقرير 2: قائمة حساب المرضى
            Route::get('/patient-account', [\App\Http\Controllers\Statistics\PatientAccountStatementController::class, 'index'])->name('patient-account.index');
            Route::get('/patient-account/print', [\App\Http\Controllers\Statistics\PatientAccountStatementController::class, 'print'])->name('patient-account.print');
            Route::get('/patient-account/export', [\App\Http\Controllers\Statistics\PatientAccountStatementController::class, 'export'])
                ->middleware('permission:export statistics')
                ->name('patient-account.export');

            // إرسال طلب وصل للكاشير (رسوم إصدار التقارير من الخدمات الإضافية)
            Route::get('/cashier-requests', [\App\Http\Controllers\Statistics\StatisticsCashierRequestController::class, 'index'])
                ->name('cashier-request.index');
            Route::post('/cashier-request', [\App\Http\Controllers\Statistics\StatisticsCashierRequestController::class, 'store'])
                ->name('cashier-request.store');
            Route::delete('/cashier-request/{payment}', [\App\Http\Controllers\Statistics\StatisticsCashierRequestController::class, 'destroy'])
                ->name('cashier-request.cancel');
        });

        // الواجهة 2: قائمة العمليات اليومية
        Route::middleware('permission:view statistics daily surgeries')->group(function () {
            Route::get('/daily-surgeries', [\App\Http\Controllers\Statistics\DailySurgeriesReportController::class, 'index'])
                ->name('daily-surgeries.index');
            Route::get('/daily-surgeries/print', [\App\Http\Controllers\Statistics\DailySurgeriesReportController::class, 'print'])
                ->name('daily-surgeries.print');
            Route::get('/daily-surgeries/export', [\App\Http\Controllers\Statistics\DailySurgeriesReportController::class, 'export'])
                ->middleware('permission:export statistics')
                ->name('daily-surgeries.export');
        });

        // الواجهة 2ب: سجل وإحصائيات الولادات والتواصل مع الأهل
        Route::middleware('permission:view statistics births|view statistics reports')->group(function () {
            Route::get('/births', [\App\Http\Controllers\Statistics\BirthsReportController::class, 'index'])
                ->name('births.index');
            Route::post('/births/followup', [\App\Http\Controllers\Statistics\BirthsReportController::class, 'updateFollowup'])
                ->name('births.followup');
            Route::get('/births/print', [\App\Http\Controllers\Statistics\BirthsReportController::class, 'print'])
                ->name('births.print');
            Route::get('/births/export', [\App\Http\Controllers\Statistics\BirthsReportController::class, 'export'])
                ->middleware('permission:export statistics')
                ->name('births.export');
        });

        // الواجهة 3: دليل التصنيف الدولي للأمراض (ICD-10) للإحصاء — قراءة فقط
        Route::get('/icd10', [\App\Http\Controllers\Statistics\StatisticsIcd10Controller::class, 'index'])
            ->middleware('permission:view statistics icd10')
            ->name('icd10.index');

        // الواجهة 4: استمارة الطوارئ الرسمية — وزارة الصحة (2026)
        Route::middleware('permission:view statistics emergency form')->group(function () {
            Route::get('/emergency-form', [\App\Http\Controllers\Statistics\EmergencyFormController::class, 'index'])
                ->name('emergency-form.index');
            Route::get('/emergency-form/export', [\App\Http\Controllers\Statistics\EmergencyFormController::class, 'export'])
                ->middleware('permission:export statistics')
                ->name('emergency-form.export');
        });
    });
