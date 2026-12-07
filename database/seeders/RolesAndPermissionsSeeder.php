<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // إعادة تعيين الصلاحيات المخزنة مؤقتاً
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // إنشاء الصلاحيات
        $permissions = [
            // صلاحيات المرضى
            'view patients',
            'create patients',
            'edit patients',
            'delete patients',

            // صلاحيات الأطباء
            'view doctors',
            'create doctors',
            'edit doctors',
            'delete doctors',
            'manage own visits',

            // صلاحيات العيادات
            'view departments',
            'create departments',
            'edit departments',
            'delete departments',

            // صلاحيات المواعيد
            'view appointments',
            'create appointments',
            'edit appointments',
            'delete appointments',
            'cancel appointments',
            'change appointment status',

            // صلاحيات الكاشير - منفصلة لكل قسم
            'view cashier',
            'view cashier appointments',      // عرض مواعيد الاستشارية
            'process consultation payments',   // معالجة دفع الاستشارية
            'view cashier medical requests',  // عرض الطلبات الطبية
            'process medical requests payments', // معالجة دفع الطلبات الطبية
            'view cashier emergency',         // عرض طوارئ الكاشير
            'process emergency payments',     // معالجة دفع الطوارئ
            'view cashier pharmacy',          // عرض صيدلية الكاشير
            'process pharmacy payments',      // معالجة دفع الصيدلية
            'view cashier surgeries',         // عرض عمليات الكاشير
            'process surgery payments',       // معالجة دفع العمليات
            'process refunds',                // معالجة الاسترجاع المالي
            'process payments',               // معالجة المدفوعات العامة
            'void payment receipt',           // إبطال وإلغاء وصل دفع مالي وإعادة فتحه للتصحيح
            'view cashier reports',           // عرض تقارير المدفوعات
            'view doctor profits',            // عرض أرباح وحسابات الأطباء
            'review surgery prices',          // مراجعة أسعار العمليات الجراحية
            'reopen surgery settlement',      // إعادة فتح وتعديل تقسيم وشيت تصفية العملية الجراحية
            'manage health insurance',        // إدارة فئات ونسب استقطاع الضمان الصحي الوطني
            'view insurance claims',          // عرض ومتابعة مطالبات وسجلات الضمان الصحي وتصديرها
            'manage doctor commissions',      // إعدادات وتخصيص عمولات ونسب الأطباء
            'view treasury',                  // عرض خزينة المستشفى المركزية وحركة الصناديق
            'manage treasury',                // تسجيل إيرادات ومصروفات وسندات الخزينة
            'view consultant financial movements', // عرض الحركات والقيود المالية للاستشارية
            'view account statements',        // عرض كشوفات الحسابات العامة
            'view doctor accounts',           // عرض حسابات ومستحقات أرباح الأطباء الاستشاريين
            'view emergency analytics',       // عرض تحليلات وإحصاءات الطوارئ
            'view emergency financial movements', // عرض الحركات والقيود المالية للطوارئ
            'view emergency statements',      // عرض كشوفات حسابات الطوارئ
            'view emergency doctor accounts', // عرض وصرف حسابات أطباء الطوارئ
            'view diagnostic analytics',      // عرض تحليلات وإحصاءات المختبر والأشعة والمفراس
            'view nicu analytics',            // عرض تحليلات وإحصاءات الخدج
            'view nicu financial movements',  // عرض الحركات والقيود المالية للخدج
            'view nicu statements',           // عرض كشوفات حسابات الخدج
            'view nicu doctor accounts',      // عرض وصرف حسابات أطباء الخدج
            'view ccu analytics',             // عرض تحليلات وإحصاءات العناية المركزة CCU
            'view ccu financial movements',   // عرض الحركات والقيود المالية للعناية المركزة CCU
            'view ccu statements',            // عرض كشوفات حسابات ومطالبات العناية المركزة CCU
            'manage ccu services',            // إدارة أسعار وباقات وشرائح العناية المركزة الداينمك
            'switch ccu services',            // تبديل باقة الرعاية والخدمة أثناء الرقود في CCU
            'edit ccu diagnosis',             // تحديد وتعديل التشخيص الأولي والوعي GCS بالطبلة
            'view staff settlements',         // عرض ومراجعة تسويات وكشوفات حسابات الكوادر الطبية
            'process staff settlements',      // اعتماد وصرف تسويات الكوادر الطبية وإصدار السندات

            // صلاحيات الزيارات
            'view visits',
            'create visits',
            'edit visits',
            'delete visits',
            'view own visits',

            // صلاحيات العمليات
            'view surgeries',
            'create surgeries',
            'edit surgeries',
            'delete surgeries',
            'cancel surgeries',
            'manage surgeries',
            'manage surgery waiting list',
            'manage surgery tab permissions',
            'view surgical assistants',
            'manage surgical assistants',
            'control surgeries',
            'manage rooms',
            'assign surgery room',
            'view bed reservations',
            'create bed reservations',
            'edit bed reservations',
            'delete bed reservations',
            // صلاحيات قسم الخدج والحاضنات (NICU)
            'view incubator reservations',
            'create incubator reservations',
            'manage incubator reservations',
            'manage nicu services',
            'manage nicu incubators',
            'order nicu lab tests',
            'order nicu radiology',
            'manage nicu prescriptions',
            'manage nicu consultations',
            'switch nicu services',
            'convert nicu insurance',
            'edit nicu clinical profile',
            'record nicu vitals',
            'administer nicu medications',
            'manage nicu care plans',
            'manage nicu doctor notes',
            'manage nicu attachments',
            'view nicu archive',
            'discharge incubator reservations',
            'manage nicu baby cam',
            'print nicu cards',
            'view nicu delivery radar',
            'manage nicu delivery radar settings',
            'manage nicu clinical',
            'manage nicu nursing',

            // صلاحيات وحدة العناية المركزة (ICU)
            'view icu radar',
            'manage icu beds',
            'admit icu patients',
            'record icu vitals',
            'record icu fluid balance',
            'manage icu medical orders',
            'manage icu care plans',
            'discharge icu patients',
            'view resident station',
            'view operation theater station',
            'view surgeon station',
            'view anesthesia station',
            'view nursing station',
            'manage nurse availability',
            'manage nursing sub stores',
            'manage medical devices',
            'view medical devices',

            // صلاحيات الإشعة
            'view radiology',
            'create radiology',
            'edit radiology',
            'delete radiology',
            'manage radiology types',
            'create radiology types',
            'edit radiology types',
            'delete radiology types',
            'process radiology requests',

            // صلاحيات المختبر
            'view lab tests',
            'create lab tests',
            'edit lab tests',
            'delete lab tests',
            'toggle lab tests',
            'process lab requests',
            'manage surgery lab tests',
            'send lab whatsapp',

            // صلاحيات الطلبات الطبية العامة
            'view medical requests',
            'create medical requests',
            'edit medical requests',
            'delete medical requests',
            // صلاحيات مجموعات المفضلات للتحاليل
            'view lab test groups',
            'create lab test groups',
            'edit lab test groups',
            'delete lab test groups',
            // صلاحيات مجموعات المفضلات للأدوية
            'view medicine groups',
            'create medicine groups',
            'edit medicine groups',
            'delete medicine groups',
            // صلاحيات الباقات (Packages)
            'view packages',
            'create packages',
            'edit packages',
            'delete packages',

            // صلاحيات المخزن والمشتريات
            'view suppliers',
            'create suppliers',
            'edit suppliers',
            'delete suppliers',
            'view purchases',
            'create purchases',
            'edit purchases',
            'delete purchases',
            'view inventory',
            'manage inventory',
            'view products',
            'create products',
            'edit products',
            'delete products',
            'view stock_batches',
            'view stock_movements',
            'view stock transfers',
            'view stock transfer requests',
            'manage locations',

            // صلاحيات الصيدلية
            'view pharmacy',
            'manage medicines',
            'create medicines',
            'edit medicines',
            'delete medicines',
            'manage pharmacy services',
            'import medicines',
            'dispense medications',
            'process pharmacy requests',

            // صلاحيات الاستعلامات
            'view inquiries',
            'create inquiries',
            'manage inquiries',
            'view patient history',
            'inquiry.create.lab',
            'inquiry.create.radiology',
            'inquiry.create.radiology.general',
            'inquiry.create.radiology.ultrasound',
            'inquiry.create.radiology.mri',
            'inquiry.create.radiology.echo',
            'inquiry.create.pharmacy',
            'inquiry.create.checkup',
            'inquiry.create.blood_bank',

            // صلاحيات توفر الأطباء الاستشاريين
            'manage consultant availability',

            // صلاحيات إدارة النظام والرقابة الإدارية
            'manage users',
            'manage roles',
            'manage permissions',
            'view activity logs',
            'delete activity logs',
            'manage database sync',

            // صلاحيات الطوارئ
            'view emergencies',
            'create emergencies',
            'edit emergencies',
            'delete emergencies',
            'manage emergencies',
            'manage emergency vitals',
            'manage emergency services',

            // صلاحيات عرض المرضى المقيمين
            'view occupancy',

            // صلاحيات الموارد البشرية والرواتب (HR & Payroll)
            'view hr',
            'view employees',
            'create employees',
            'edit employees',
            'delete employees',
            'print employee badges',
            'manage hr documents',
            'manage hr actions',
            'view hr payroll',
            'create hr payroll',
            'approve hr payroll',
            'delete hr payroll',
            'print hr payslips',
            'manage hr loans',
            'manage hr absences',
            'manage hr overtime',
            'manage hr shifts',
            'manage hr schedules',
            'manage hr settings',
            'manage hr bulk actions',
            'approve hr action cancellation',
            'manage hr allowances',
            'link employee user',
            'manage hr leaves',
            'approve department leaves',
            'approve admin leaves',
            'manage department schedules',
            'final approve hr schedules',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // إنشاء الأدوار وتعيين الصلاحيات

        // دور المدير (Admin)
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo(Permission::all());

        // دور الطبيب (Doctor)
        $doctorRole = Role::firstOrCreate(['name' => 'doctor']);
        $doctorRole->givePermissionTo([
            'view patients',
            'view own visits',
            'manage own visits',
            'view visits',
            'view surgeries',
            'create surgeries',
            'edit surgeries',
            'view resident station',
            'view surgeon station',
            'view anesthesia station',
            'view radiology',
            'create radiology',
            'view lab tests',
            'create lab tests',
            'manage surgery lab tests',
            'view lab test groups',
            'create lab test groups',
            'edit lab test groups',
            'delete lab test groups',
            'view medicine groups',
            'create medicine groups',
            'edit medicine groups',
            'delete medicine groups',
        ]);

        // دور المريض (Patient)
        $patientRole = Role::firstOrCreate(['name' => 'patient']);
        $patientRole->givePermissionTo([
            'view own visits',
            'cancel appointments',
            'view departments',
            'view doctors',
        ]);

        // دور موظف الاستقبال (Receptionist)
        $receptionistRole = Role::firstOrCreate(['name' => 'receptionist']);
        $receptionistRole->givePermissionTo([
            'view patients',
            'create patients',
            'edit patients',
            'view doctors',
            'view departments',
            'cancel appointments',
            'view visits',
            'view surgeries',
            'create surgeries',
            'edit surgeries',
            'manage surgery waiting list',
            'control surgeries',
            'manage rooms',
            'assign surgery room',
            'assign surgery room',
            'view bed reservations',
            'create bed reservations',
            'edit bed reservations',
            'delete bed reservations',
            // صلاحيات حجز واستقبال الخدج (الاستعلامات)
            'view incubator reservations',
            'create incubator reservations',
            'manage incubator reservations',
            'convert nicu insurance',
            'print nicu cards',
            'manage nicu baby cam',
            // صلاحيات استعلامات وحجز العناية المركزة (ICU)
            'view icu radar',
            'admit icu patients',
            'view resident station',
            'view operation theater station',
            'view surgeon station',
            'view anesthesia station',
            'view nursing station',
            'view radiology',
            'create radiology',
            'view lab tests',
            'create lab tests',
            'view inquiries',
            'create inquiries',
            'manage inquiries',
            'view patient history',
            'inquiry.create.lab',
            'inquiry.create.radiology',
            'inquiry.create.pharmacy',
            'inquiry.create.checkup',
            'inquiry.create.blood_bank',
            'view cashier',
            'view occupancy',
            'view emergencies',
            'create emergencies',
            'edit emergencies',
            'manage emergency vitals',
            'view lab test groups',
            'create lab test groups',
            'edit lab test groups',
            'delete lab test groups',
        ]);

        // دور الكاشير (Cashier) - صلاحيات كاملة للكاشير
        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->givePermissionTo([
            'view cashier',
            'process consultation payments',
            'process medical requests payments',
            'process emergency payments',
            'view cashier pharmacy',
            'process pharmacy payments',
            'view cashier surgeries',
            'process surgery payments',
            'process refunds',
            'view patients',
        ]);

        // دور المحاسب (Accountant)
        $accountantRole = Role::firstOrCreate(['name' => 'accountant']);
        $accountantRole->givePermissionTo([
            'void payment receipt',
            'view cashier reports',
            'view consultant financial movements',
            'view account statements',
            'view doctor accounts',
            'view emergency analytics',
            'view emergency financial movements',
            'view emergency statements',
            'view emergency doctor accounts',
            'view diagnostic analytics',
            'view nicu analytics',
            'view nicu financial movements',
            'view nicu statements',
            'view nicu doctor accounts',
            'convert nicu insurance',
            'view ccu analytics',
            'view ccu financial movements',
            'view ccu statements',
            'manage ccu services',
            'manage doctor commissions',
            'view patients',
            'review surgery prices',
            'reopen surgery settlement',
            'view staff settlements',
            'process staff settlements',
            'manage health insurance',
            'view insurance claims',
        ]);

        // دور موظف استعلامات الاستشارية (Consultation Receptionist)
        $consultationReceptionistRole = Role::firstOrCreate(['name' => 'consultation_receptionist']);
        $consultationReceptionistRole->givePermissionTo([
            'view patients',
            'create patients',
            'view inquiries',
            'create inquiries',
            'manage consultant availability',
            'view doctors',
            'view occupancy',
            'view cashier',
            'process consultation payments',
            'process medical requests payments',
            'inquiry.create.checkup',
            // يمكن إضافة صلاحيات الأشعة حسب الحاجة:
            // 'inquiry.create.radiology.ultrasound',
            // 'inquiry.create.radiology.general',
            // إلخ...
        ]);

        // دور موظف المختبر (Lab Staff)
        $labStaffRole = Role::firstOrCreate(['name' => 'lab_staff']);
        $labStaffRole->givePermissionTo([
            'view patients',
            'view lab tests',
            'process lab requests',
            'manage surgery lab tests',
            'manage lab store',
            'send lab whatsapp',
            // أضفنا صلاحيات إدارة الباقات لموظفي المختبر
            'view packages',
            'create packages',
            'edit packages',
            'delete packages',
            'view lab test groups',
            'create lab test groups',
            'edit lab test groups',
            'delete lab test groups',
        ]);

        // دور موظف الإشعة (Radiology Staff)
        $radiologyStaffRole = Role::firstOrCreate(['name' => 'radiology_staff']);
        $radiologyStaffRole->givePermissionTo([
            'view patients',
            'view radiology',
            'process radiology requests',
        ]);

        // دور موظف أشعة عامة (General Radiology)
        $radiologyGeneralRole = Role::firstOrCreate(['name' => 'radiology_general']);
        $radiologyGeneralRole->givePermissionTo([
            'view patients',
            'view radiology',
            'process radiology requests',
        ]);

        // دور موظف سونار (Ultrasound Radiology)
        $radiologyUltrasoundRole = Role::firstOrCreate(['name' => 'radiology_ultrasound']);
        $radiologyUltrasoundRole->givePermissionTo([
            'view patients',
            'view radiology',
            'process radiology requests',
        ]);

        // دور موظف الرنين المغناطيسي (MRI Radiology)
        $radiologyMriRole = Role::firstOrCreate(['name' => 'radiology_mri']);
        $radiologyMriRole->givePermissionTo([
            'view patients',
            'view radiology',
            'process radiology requests',
        ]);

        // دور موظف إيكو (Echo Radiology) - جاهز للمستقبل
        $radiologyEchoRole = Role::firstOrCreate(['name' => 'radiology_echo']);
        $radiologyEchoRole->givePermissionTo([
            'view patients',
            'view radiology',
            'process radiology requests',
        ]);

        // دور موظف الصيدلية (Pharmacy Staff)
        $pharmacyStaffRole = Role::firstOrCreate(['name' => 'pharmacy_staff']);
        $pharmacyStaffRole->givePermissionTo([
            'view patients',
            'view pharmacy',
            'manage medicines',
            'create medicines',
            'edit medicines',
            'delete medicines',
            'manage pharmacy services',
            'import medicines',
            'dispense medications',
            'process pharmacy requests',
        ]);

        // دور موظف المخزن (Inventory Manager)
        $inventoryManagerRole = Role::firstOrCreate(['name' => 'inventory_manager']);
        $inventoryManagerRole->givePermissionTo([
            'view suppliers',
            'create suppliers',
            'edit suppliers',
            'delete suppliers',
            'view purchases',
            'create purchases',
            'edit purchases',
            'delete purchases',
            'view inventory',
            'manage inventory',
            'view products',
            'create products',
            'edit products',
            'delete products',
            'view stock_batches',
            'view stock_movements',
            'view stock transfers',
            'view stock transfer requests',
            'manage locations',
        ]);

        // دور الممرض (Nurse)
        $nurseRole = Role::firstOrCreate(['name' => 'nurse']);
        $nurseRole->givePermissionTo([
            'view patients',
            'view visits',
            'view emergencies',
            'create emergencies',
            'edit emergencies',
            'manage emergency vitals',
            'manage emergency store',
            'view lab tests',
            'create lab tests',
            'view radiology',
            'create radiology',
            // السماح للممرضين برؤية الباقات
            'view packages',
            'view nursing station',
        ]);

        // دور مدير قسم التمريض (Head Nurse)
        $headNurseRole = Role::firstOrCreate(['name' => 'head_nurse']);
        $headNurseRole->givePermissionTo([
            'view patients',
            'view visits',
            'view emergencies',
            'create emergencies',
            'edit emergencies',
            'manage emergency vitals',
            'manage emergency store',
            'view lab tests',
            'create lab tests',
            'view radiology',
            'create radiology',
            'view packages',
            'view nursing station',
            'manage nurse availability',
            'manage nursing sub stores',
            'view resident station',
        ]);

        // دور الطبيب المقيم (Resident)
        $residentRole = Role::firstOrCreate(['name' => 'resident']);
        $residentRole->givePermissionTo([
            'view patients',
            'view visits',
            'view surgeries',
            'view resident station', // محطة المقيم فقط
            'view lab tests',
            'create lab tests',
            'view radiology',
            'create radiology',
            'view packages',
            'view emergencies',
            'create emergencies',
            'edit emergencies',
            'manage emergency vitals',
            'view lab test groups',
        ]);

        // دور موظف الطوارئ (Emergency Staff)
        $emergencyStaffRole = Role::firstOrCreate(['name' => 'emergency_staff']);
        $emergencyStaffRole->givePermissionTo([
            'view patients',
            'view emergencies',
            'create emergencies',
            'edit emergencies',
            'manage emergency vitals',
            'manage emergency store',
            'view lab tests',
            'create lab tests',
            'view radiology',
            'create radiology',
            // السماح بعرض الباقات لطواقم الطوارئ
            'view packages',
        ]);

        // دور موظف العمليات (Surgery Staff)
        $surgeryStaffRole = Role::firstOrCreate(['name' => 'surgery_staff']);
        $surgeryStaffRole->givePermissionTo([
            'view patients',
            'view surgeries',
            'edit surgeries',
            'manage surgery waiting list',
            'control surgeries',
            'manage rooms',
            'assign surgery room',
            'view resident station',
            'view operation theater station',
            'view surgeon station',
            'view anesthesia station',
            'view nursing station',
            'view cashier',
            'view cashier surgeries',
            'process surgery payments',
            'manage medical devices',
            'view medical devices',
            'view surgical assistants',
            'manage surgical assistants',
        ]);

        // دور موظف الاستعلامات (Inquiry Staff)
        $inquiryStaffRole = Role::firstOrCreate(['name' => 'inquiry_staff']);
        $inquiryStaffRole->givePermissionTo([
            'view patients',
            'view inquiries',
            'create inquiries',
            'manage inquiries',
            'view occupancy',
            'view visits',
            'view appointments',
            'view departments',
            'view doctors',
            'view icu radar',
            'admit icu patients',
        ]);

        // دور موظف عام (Staff)
        $staffRole = Role::firstOrCreate(['name' => 'staff']);
        $staffRole->givePermissionTo([
            'view patients',
            'view inquiries',
            'create inquiries',
            'manage inquiries',
            'view visits',
            'view appointments',
            'view departments',
            'view doctors',
            'view occupancy',
            'view surgeries',
            'view radiology',
            'view lab tests',
            // السماح للطاقم بعرض الباقات
            'view packages',
        ]);

        // دور طبيب الخدج (NICU Doctor)
        $nicuDoctorRole = Role::firstOrCreate(['name' => 'nicu_doctor']);
        $nicuDoctorRole->givePermissionTo([
            'view incubator reservations',
            'order nicu lab tests',
            'order nicu radiology',
            'view lab tests',
            'view radiology',
            'manage nicu prescriptions',
            'manage nicu consultations',
            'switch nicu services',
            'convert nicu insurance',
            'edit nicu clinical profile',
            'manage nicu doctor notes',
            'manage nicu care plans',
            'discharge incubator reservations',
            'view nicu delivery radar',
            'view nicu archive',
            'manage nicu attachments',
            'print nicu cards',
            'manage nicu baby cam',
            'view patients',
            'view lab test groups',
            'create lab test groups',
            'edit lab test groups',
            'delete lab test groups',
            'manage nicu clinical',
        ]);

        // دور تمريض الخدج (NICU Nurse)
        $nicuNurseRole = Role::firstOrCreate(['name' => 'nicu_nurse']);
        $nicuNurseRole->givePermissionTo([
            'view incubator reservations',
            'record nicu vitals',
            'administer nicu medications',
            'manage nicu care plans',
            'view lab tests',
            'view radiology',
            'view nicu delivery radar',
            'view nicu archive',
            'manage nicu attachments',
            'print nicu cards',
            'manage nicu baby cam',
            'view patients',
            'manage nicu nursing',
        ]);

        // دور طبيب العناية المركزة (ICU Doctor)
        $icuDoctorRole = Role::firstOrCreate(['name' => 'icu_doctor']);
        $icuDoctorRole->givePermissionTo([
            'view icu radar',
            'manage icu beds',
            'admit icu patients',
            'record icu vitals',
            'record icu fluid balance',
            'manage icu medical orders',
            'manage icu care plans',
            'discharge icu patients',
            'switch ccu services',
            'edit ccu diagnosis',
            'view patients',
        ]);

        // دور تمريض العناية المركزة (ICU Nurse)
        $icuNurseRole = Role::firstOrCreate(['name' => 'icu_nurse']);
        $icuNurseRole->givePermissionTo([
            'view icu radar',
            'record icu vitals',
            'record icu fluid balance',
            'manage icu care plans',
            'view patients',
        ]);

        // دور مدير الموارد البشرية (HR Manager)
        $hrManagerRole = Role::firstOrCreate(['name' => 'hr_manager']);
        $hrManagerRole->syncPermissions([
            'view hr',
            'view employees',
            'create employees',
            'edit employees',
            'delete employees',
            'print employee badges',
            'manage hr documents',
            'manage hr actions',
            'view hr payroll',
            'create hr payroll',
            'approve hr payroll',
            'delete hr payroll',
            'print hr payslips',
            'manage hr loans',
            'manage hr absences',
            'manage hr overtime',
            'manage hr shifts',
            'manage hr schedules',
            'manage hr settings',
            'manage hr bulk actions',
            'manage hr allowances',
            'link employee user',
            'manage hr leaves',
            'final approve hr schedules',
            'view departments',
        ]);

        // دور مدير القسم (Department Manager)
        $deptManagerRole = Role::firstOrCreate(['name' => 'department_manager']);
        $deptManagerRole->syncPermissions([
            'view hr',
            'view employees',
            'manage department schedules',
            'approve department leaves',
        ]);

        // دور طبيب / مقيم التخدير (Anesthesiologist)
        $anesthesiaPermissions = [
            'view patients',
            'view surgeries',
            'edit surgeries',
            'control surgeries',
            'view anesthesia station',
            'view resident station',
            'view lab tests',
            'view radiology',
            'view medical devices',
        ];
        $anesthesiaRole = Role::firstOrCreate(['name' => 'التخدير']);
        $anesthesiaRole->givePermissionTo($anesthesiaPermissions);
        $anesthesiaEnRole = Role::firstOrCreate(['name' => 'anesthesia']);
        $anesthesiaEnRole->givePermissionTo($anesthesiaPermissions);

        // تعيين الأدوار للمستخدمين الحاليين بناءً على حقل role
        $users = User::all();
        foreach ($users as $user) {
            if ($user->role) {
                try {
                    $user->assignRole($user->role);
                    echo "✓ تم تعيين دور '{$user->role}' للمستخدم: {$user->name}\n";
                } catch (\Exception $e) {
                    echo "✗ فشل تعيين الدور للمستخدم: {$user->name} - {$e->getMessage()}\n";
                }
            }
        }

        echo "\n✓ تم إنشاء جميع الأدوار والصلاحيات بنجاح!\n";
    }
}
