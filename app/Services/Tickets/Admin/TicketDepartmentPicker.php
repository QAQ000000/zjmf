<?php

namespace App\Services\Tickets\Admin;

use app\admin\model\TicketDepartmentAdminModel;
use App\Support\AdminAccess;
use App\Support\ThinkDbBridge;

final class TicketDepartmentPicker
{
    /** @return array|null Null indicates that the admin may not use the picker. */
    public function visibleDepartments(int $adminId): ?array
    {
        if (!AdminAccess::allows($adminId, 'app\\admin\\controller\\PublicController::getTicketDepartment')) {
            return null;
        }

        $ids = (new TicketDepartmentAdminModel())->getAllow($adminId);

        return ThinkDbBridge::name('ticket_department')->field('id,name')->whereIn('id', $ids)->select()->toArray();
    }
}
