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
            'subtitle' => 'المواد والكتّات المستلمة من المخزن الرئيسي (استلام القسم يُعتبر تخريجاً نهائياً)، طلبيات التزويد والإرجاع، وأمين العهدة.',
            'badge_fallback' => 'LAB',
            'icon' => 'fa-flask',
            'accent_class' => 'info',
        ];
    }

    protected function resolveStoreForUser(User $user, bool $createIfMissing = true): ?Location
    {
        return Location::resolveLabStoreForUser($user, $createIfMissing);
    }
}
