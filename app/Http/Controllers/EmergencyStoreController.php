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
            'subtitle' => 'المواد المستلمة من المخزن الرئيسي (استلام القسم يُعتبر تخريجاً نهائياً)، طلبيات التزويد والإرجاع، وأمين العهدة.',
            'badge_fallback' => 'EMERGENCY',
            'icon' => 'fa-ambulance',
            'accent_class' => 'danger',
        ];
    }

    protected function resolveStoreForUser(User $user, bool $createIfMissing = true): ?Location
    {
        return Location::resolveEmergencyStoreForUser($user, $createIfMissing);
    }
}
