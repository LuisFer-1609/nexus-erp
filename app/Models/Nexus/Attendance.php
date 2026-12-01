<?php

namespace App\Models\Nexus;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo de la tabla `attendances`.
 *
 * @property int $id
 * @property int $employee_id
 * @property Carbon $attendance_date
 * @property string|null $check_in
 * @property string|null $check_out
 * @property int $late_minutes
 * @property string $overtime_hours
 * @property int $worked_seconds
 * @property int $early_leave_minutes
 * @property string $status
 * @property-read Employee $employee
 */
class Attendance extends Model
{
    /** Nombre de la tabla. */
    public const TABLE = 'attendances';

    public const ID = 'id';

    public const EMPLOYEE_ID = 'employee_id';

    public const ATTENDANCE_DATE = 'attendance_date';

    public const EXPECTED_CHECK_IN = 'expected_check_in';

    public const EXPECTED_CHECK_OUT = 'expected_check_out';

    public const CHECK_IN = 'check_in';

    public const CHECK_OUT = 'check_out';

    public const LATE_MINUTES = 'late_minutes';

    public const OVERTIME_HOURS = 'overtime_hours';

    public const WORKED_SECONDS = 'worked_seconds';

    public const EARLY_LEAVE_MINUTES = 'early_leave_minutes';

    public const STATUS = 'status';

    public const STATUS_ON_TIME = 'on_time';

    public const STATUS_LATE = 'late';

    public const STATUS_EARLY_LEAVE = 'early_leave';

    public const STATUS_OUT_OF_SHIFT = 'out_of_shift';

    public const STATUS_ABSENT = 'absent';

    public const STATUS_DAY_OFF = 'day_off';

    public const CREATED_AT = 'created_at';

    public const CREATED_USER_ID = 'created_user_id';

    public const UPDATED_AT = 'updated_at';

    public const UPDATED_USER_ID = 'updated_user_id';

    public const DELETED_AT = 'deleted_at';

    public const DELETED_USER_ID = 'deleted_user_id';

    protected $table = self::TABLE;

    protected $primaryKey = self::ID;

    protected $fillable = ['employee_id', 'attendance_date', 'expected_check_in', 'expected_check_out', 'check_in', 'check_out', 'late_minutes', 'overtime_hours', 'worked_seconds', 'early_leave_minutes', 'status', 'created_user_id', 'updated_user_id'];

    protected function casts(): array
    {
        return ['attendance_date' => 'date', 'late_minutes' => 'integer', 'overtime_hours' => 'decimal:2', 'worked_seconds' => 'integer', 'early_leave_minutes' => 'integer'];
    }

    public $timestamps = true;

    /** Estado en español. Los datos de demostración lo guardan ya en español. */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_LATE, 'retardo' => 'Retardo',
            self::STATUS_EARLY_LEAVE => 'Salida anticipada',
            self::STATUS_OUT_OF_SHIFT => 'Fuera de horario',
            self::STATUS_ABSENT, 'falta' => 'Falta',
            self::STATUS_DAY_OFF => 'Descanso',
            default => 'A tiempo',
        };
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, self::EMPLOYEE_ID);
    }
}
