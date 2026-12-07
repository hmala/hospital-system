<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesDepartmentSubStore;
use App\Models\Location;
use App\Models\User;

class LabStoreController extends Controller
{
    use HandlesDepartmentSubStore;

    protected function storeConfig(): array
    {
        return [
            'permission' => 'manage lab store',
            'forbidden_message' => 'غير مصرح لك بالوصول لمخزن وعُهدة قسم المختبر. تتطلب هذه الشاشة صلاحية «إدارة وصرف عهدة ومخزن قسم المختبر».',
            'department_label' => 'مخزن المختبر',
            'title' => 'مخزن وعُهدة قسم المختبر',
            'subtitle' => 'الأرصدة المتوفرة في مخزن المختبر، الصرف الداخلي للكتّات والمستلزمات (بدون أثر مالي)، طلبيات المخزن الرئيسي، وأمين العهدة.',
            'badge_fallback' => 'LAB',
            'icon' => 'fa-flask',
            'accent_class' => 'info',
            'dispense_route_name' => 'lab-store.dispense',
            'assign_custodian_route_name' => 'lab-store.assign-custodian',
            'dispense_placeholder' => 'مثلاً: كتّات CBC أو تيوبات سحب عينات للوحدة...',
            'dispense_note_prefix' => 'صرف مستهلك داخلي لقسم المختبر - توثيق عهدة بدون أثر مالي',
            'dispense_success_message' => 'تم تسجيل صرف المستهلك الداخلي لقسم المختبر وخصمه من العهدة بنجاح.',
            'staff_roles' => ['lab_staff', 'lab_technician', 'admin', 'hospital_admin'],
        ];
    }

    protected function resolveStoreForUser(User $user, bool $createIfMissing = true): ?Location
    {
        return Location::resolveLabStoreForUser($user, $createIfMissing);
    }
}
