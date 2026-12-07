<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesDepartmentSubStore;
use App\Models\Location;
use App\Models\User;

class EmergencyStoreController extends Controller
{
    use HandlesDepartmentSubStore;

    protected function storeConfig(): array
    {
        return [
            'permission' => 'manage emergency store',
            'forbidden_message' => 'غير مصرح لك بالوصول لمخزن وعُهدة قسم الطوارئ. تتطلب هذه الشاشة صلاحية «إدارة وصرف عهدة ومخزن قسم الطوارئ».',
            'department_label' => 'مخزن الطوارئ',
            'title' => 'مخزن وعُهدة قسم الطوارئ',
            'subtitle' => 'الأرصدة المتوفرة في مخزن الطوارئ، الصرف الداخلي لمستهلكات القسم (بدون أثر مالي)، طلبيات المخزن الرئيسي، وأمين العهدة.',
            'badge_fallback' => 'EMERGENCY',
            'icon' => 'fa-ambulance',
            'accent_class' => 'danger',
            'dispense_route_name' => 'emergency-store.dispense',
            'assign_custodian_route_name' => 'emergency-store.assign-custodian',
            'dispense_placeholder' => 'مثلاً: مستهلكات شفت مسائي أو ترياج الطوارئ...',
            'dispense_note_prefix' => 'صرف مستهلك داخلي لقسم الطوارئ - توثيق عهدة بدون أثر مالي',
            'dispense_success_message' => 'تم تسجيل صرف المستهلك الداخلي لقسم الطوارئ وخصمه من العهدة بنجاح.',
            'staff_roles' => ['emergency_staff', 'nurse', 'head_nurse', 'admin', 'hospital_admin'],
        ];
    }

    protected function resolveStoreForUser(User $user, bool $createIfMissing = true): ?Location
    {
        return Location::resolveEmergencyStoreForUser($user, $createIfMissing);
    }
}
