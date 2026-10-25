<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permission = DB::table('permissions')
            ->where('name', 'sch-join-wip.export')
            ->where('guard_name', "web\r\n")
            ->first();

        if ($permission === null) {
            return;
        }

        $canonical = DB::table('permissions')
            ->where('name', 'sch-join-wip.export')
            ->where('guard_name', 'web')
            ->first();

        if ($canonical === null) {
            DB::table('permissions')
                ->where('id', $permission->id)
                ->update(['guard_name' => 'web']);

            return;
        }

        $this->mergeAssignments('role_has_permissions', $permission->id, $canonical->id, ['role_id']);
        $this->mergeAssignments('model_has_permissions', $permission->id, $canonical->id, ['model_id', 'model_type']);

        DB::table('permissions')->where('id', $permission->id)->delete();
    }

    public function down(): void
    {
        // Normalized permission guard data is intentionally not reverted.
    }

    private function mergeAssignments(string $table, int $sourcePermissionId, int $targetPermissionId, array $identityColumns): void
    {
        $assignments = DB::table($table)
            ->where('permission_id', $sourcePermissionId)
            ->get();

        foreach ($assignments as $assignment) {
            $identity = [];
            foreach ($identityColumns as $column) {
                $identity[$column] = $assignment->{$column};
            }

            DB::table($table)->insertOrIgnore([
                ...$identity,
                'permission_id' => $targetPermissionId,
            ]);
        }

        DB::table($table)->where('permission_id', $sourcePermissionId)->delete();
    }
};
