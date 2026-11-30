<?php

namespace App\Models;

use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de checadas (entrada / salida) con geolocalización exacta del usuario.
 *
 * @property int $id
 * @property int|null $company_id
 * @property int $user_id
 * @property int|null $employee_id
 * @property int|null $attendance_id
 * @property bool $is_entry
 * @property CarbonImmutable $checked_at
 * @property float $latitude
 * @property float $longitude
 * @property float|null $accuracy_meters
 * @property bool $within_margin
 * @property-read User $user
 * @property-read Employee|null $employee
 * @property-read Attendance|null $attendance
 */
class TimeCheck extends Model
{
    public const TABLE = 'time_checks';

    public const MARGIN_METERS = 20.0;

    protected $table = self::TABLE;

    protected $fillable = [
        'company_id',
        'user_id',
        'employee_id',
        'attendance_id',
        'is_entry',
        'checked_at',
        'latitude',
        'longitude',
        'accuracy_meters',
        'within_margin',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_entry' => 'boolean',
            'checked_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_meters' => 'float',
            'within_margin' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }
}
