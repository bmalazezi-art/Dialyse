<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes entries for the audit log ("Protokoll").
 */
class Audit
{
    private const IGNORED = ['created_at', 'updated_at', 'password', 'remember_token'];

    public static function created(Model $model, string $description): void
    {
        self::write('created', $model, null, self::clean($model->getAttributes()), $description);
    }

    /** Call after save(): records only the attributes that actually changed. */
    public static function updated(Model $model, string $description): void
    {
        $changes = self::clean($model->getChanges());
        if ($changes === []) {
            return;
        }

        $old = array_intersect_key(self::clean($model->getPrevious()), $changes);
        self::write('updated', $model, $old, $changes, $description);
    }

    public static function deleted(Model $model, string $description): void
    {
        self::write('deleted', $model, self::clean($model->getAttributes()), null, $description);
    }

    private static function write(string $action, Model $model, ?array $old, ?array $new, string $description): void
    {
        $employeeId = match (true) {
            $model instanceof Employee => $model->getKey(),
            $model instanceof User => $model->employee?->getKey(),
            default => null,
        };

        AuditLog::create([
            'user_id' => auth()->id(),
            'employee_id' => $employeeId,
            'action' => class_basename($model).'.'.$action,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'description' => $description,
        ]);
    }

    private static function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::IGNORED));
    }
}
