# خطة إنشاء مخزني الطوارئ والمختبر (Emergency & Lab Sub-Stores)

> **الحالة:** بانتظار الاعتماد والتنفيذ (محفوظة للتنفيذ اللاحق).

## الهدف (Goal)
إنشاء مخزنين فرعيين مستقلين لقسم **الطوارئ** و**المختبر** بنفس معمارية وحوكمة مخزن الخدج (`NicuStoreController`) ومخازن التمريض (`NursingSubStoreController`)، مع ربطهما بالمخزن الرئيسي (`locations.type = 'main'`) عبر طلبات التحويل (`StockTransferRequest`)، وتتبع الوجبات (`StockBatch`)، وحركات الصرف (`StockMovement`)، وسجل أمناء العهدة (`LocationCustodianHistory`).

---

## أسئلة تحتاج تأكيد قبل التنفيذ
1. **نوع الصرف المطلوب:** هل الصرف من مخزن الطوارئ والمختبر يكون **صرفاً داخلياً للقسم فقط** (`dispense` لتوثيق استهلاك المستلزمات/الكتّات بدون أثر مالي على المريض، مثل مخزن الخدج)، أم نحتاج أيضاً **صرفاً مرتبطاً بمريض الطوارئ/المختبر** (`issue_to_patient`)؟
2. **البيانات الحالية:** هل يوجد موقعان مسجلان مسبقاً في جدول `locations` باسم قريب من «الطوارئ» و«المختبر» يجب وسمهما بالكود الثابت (`emergency`, `lab`)، أم نعتمد الاكتشاف التلقائي بالاسم + الإنشاء التلقائي عند عدم الوجود (نفس آلية `Location::resolveNicuStore`)؟

---

## التغييرات المقترحة (Proposed Changes)

### 1. قاعدة البيانات والصلاحيات
- **Migration جديد:** `database/migrations/2026_12_06_120000_create_emergency_and_lab_stores_governance.php`
  - إنشاء صلاحيتين في Spatie (`web` guard):
    - `manage emergency store` (تُمنح لـ `emergency_staff`, `nurse`, `head_nurse`, `admin`, `admin-hsop`, `hospital_admin`, `super_admin`)
    - `manage lab store` (تُمنح لـ `lab_staff`, `lab_technician`, `admin`, `admin-hsop`, `hospital_admin`, `super_admin`)
  - وسم أو إنشاء موقعين في `locations` (`type = 'sub'`):
    - `code = 'emergency'` (`مخزن وعُهدة قسم الطوارئ`)
    - `code = 'lab'` (`مخزن وعُهدة قسم المختبر`)
  - تعيين أمين عهدة أولي إن وجد وتوثيقه في `location_custodian_histories`، وتصفير كاش الصلاحيات.
- **تعديل:** `app/Http/Controllers/RoleManagementController.php` و`database/seeders/RolesAndPermissionsSeeder.php`
  - تسجيل الصلاحيتين `manage emergency store` و`manage lab store` في قائمة الصلاحيات ومصفوفة الأدوار مع تسمياتها العربية.

### 2. الموديل وحلّ المواقع (`app/Models/Location.php`)
- إضافة الثوابت `CODE_EMERGENCY_STORE = 'emergency'` و`CODE_LAB_STORE = 'lab'`.
- إضافة دوال الحلّ الديناميكي بدون الاعتماد على `ID` ثابت (مع احترام `$user->location_id`):
  - `resolveEmergencyStoreForUser(?User $user = null, bool $createIfMissing = true): ?self`
  - `resolveLabStoreForUser(?User $user = null, bool $createIfMissing = true): ?self`
  - `resolveDepartmentStore(string $code, string $defaultName, array $keywords, bool $createIfMissing = true): ?self`

### 3. المتحكمات والمسارات والواجهات
- استخراج المنطق المشترك لصفحة مخزن القسم (عرض الأرصدة، فلاتر التاريخ، الإحصائيات، الصرف الداخلي `dispenseDepartmentItem`، تعيين أمين العهدة `assignCustodian`) في كلاس أساسي أو Trait مشترك لمنع تكرار الكود.
- **جديد:** `app/Http/Controllers/EmergencyStoreController.php`
- **جديد:** `app/Http/Controllers/LabStoreController.php`
- **جديد:** `resources/views/department-store/show.blade.php` (واجهة موحدة للمخزنين بنفس تصميم `nicu-store/show.blade.php`: إحصائيات، طلب تزويد من المخزن الرئيسي، صرف مستهلك قسم، تعيين أمين العهدة، جدول الوجبات وسجل الحركات وطلبات النقل).
- **تعديل:** `routes/web.php` (إضافة مجموعتي `emergency-store.*` و`lab-store.*`).
- **تعديل:** `resources/views/layouts/app.blade.php`:
  - رابط «مخزن وعُهدة الطوارئ» داخل `#emergencySection` تحت `@canany(['manage emergency store', 'manage inventory'])`.
  - رابط «مخزن وعُهدة المختبر» داخل `#labSection` تحت `@canany(['manage lab store', 'manage inventory'])`.

---

## خطة التحقق (Verification Plan)
- **جديد:** `tests/Feature/DepartmentStoresGovernanceTest.php`
  - فحص صلاحيات الوصول (`403` لغير المخولين، `200` للمخولين والمدراء).
  - فحص الصرف الداخلي وخصم الكمية من `stock_batches` وتوثيقها في `stock_movements`.
  - فحص تعيين أمين العهدة وتوثيق `location_custodian_histories`.
  - فحص ظهور الروابط في القائمة الجانبية حسب الصلاحيات.
- تشغيل `php artisan test --filter=DepartmentStoresGovernanceTest`، و`vendor/bin/pint --dirty --test`، و`php artisan view:cache; php artisan view:clear`.
