<?php

namespace App\Services;

use App\Models\Nexus\Area;
use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\Incident;
use App\Models\Nexus\Payroll;
use App\Models\Nexus\PayrollConcept;
use App\Models\Nexus\PayrollDetail;
use App\Models\Nexus\PayrollFrequency;
use App\Models\Nexus\PayrollPeriod;
use App\Models\Nexus\Position;
use App\Models\Nexus\User as NexusUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class PreNominaService
{
    public const DEFAULT_DAILY_SALARY = 500.0;

    public const DEFAULT_OVERTIME_RATE = 150.0;

    public const DELAY_PENALTY = 50.0;

    public const IMSS_RATE = 0.02725;

    /** @var list<string> */
    private const WORKED_STATUSES = [
        Attendance::STATUS_ON_TIME,
        Attendance::STATUS_LATE,
        Attendance::STATUS_EARLY_LEAVE,
        'presente',
        'retardo',
    ];

    /** @var list<string> */
    private const LATE_STATUSES = [
        Attendance::STATUS_LATE,
        'retardo',
    ];

    /** @var list<string> */
    private const ABSENT_STATUSES = [
        Attendance::STATUS_ABSENT,
        'falta',
    ];

    /** @var list<string> */
    private const CLOSED_PERIOD_STATUSES = [
        'cerrado',
        'exportado',
    ];

    /**
     * Obtiene los períodos y el desglose de pre-nómina EXCLUSIVAMENTE desde la base de datos.
     *
     * @return array<string, mixed>
     */
    public function getPayrollData(int $companyId, ?string $periodId = null, ?string $frequency = null): array
    {
        try {
            $dbFrequencies = PayrollFrequency::query()
                ->whereNull(PayrollFrequency::DELETED_AT)
                ->orderBy(PayrollFrequency::DAYS)
                ->orderBy(PayrollFrequency::ID)
                ->get();

            $employeeCountsByFreq = Employee::query()
                ->whereHas('user', fn ($q) => $q->where('company_id', $companyId))
                ->where(function ($q) {
                    $q->where(Employee::STATUS, 'activo')
                        ->orWhere(Employee::STATUS, '1')
                        ->orWhereNull(Employee::STATUS);
                })
                ->whereNull(Employee::DELETED_AT)
                ->selectRaw('payroll_frequency_id, count(*) as total')
                ->groupBy(Employee::PAYROLL_FREQUENCY_ID)
                ->pluck('total', Employee::PAYROLL_FREQUENCY_ID)
                ->all();

            $totalActiveEmployees = array_sum(array_map('intval', $employeeCountsByFreq));

            $frequencies = [
                [
                    'id' => 'todas',
                    'code' => 'todas',
                    'name' => 'Todas las frecuencias',
                    'days' => 0,
                    'employeeCount' => $totalActiveEmployees,
                ],
            ];

            /** @var array<int, PayrollFrequency> $frequencyModels */
            $frequencyModels = [];
            /** @var array<int, string> $frequencyMap */
            $frequencyMap = [];
            foreach ($dbFrequencies as $freq) {
                $id = (int) $freq->getAttribute(PayrollFrequency::ID);
                $code = (string) $freq->getAttribute(PayrollFrequency::CODE);
                $name = (string) $freq->getAttribute(PayrollFrequency::NAME);
                $days = (int) $freq->getAttribute(PayrollFrequency::DAYS);

                $frequencyModels[$id] = $freq;
                $frequencyMap[$id] = $name;
                $frequencies[] = [
                    'id' => (string) $id,
                    'code' => $code,
                    'name' => $name,
                    'days' => $days > 0 ? $days : 15,
                    'employeeCount' => (int) ($employeeCountsByFreq[$id] ?? 0),
                ];
            }

            $selectedFrequencyValue = 'todas';
            $filterFreqId = null;
            if ($frequency !== null && $frequency !== '' && strtolower($frequency) !== 'todas' && strtolower($frequency) !== 'todas las frecuencias') {
                $resolvedFilter = $this->resolveFrequency($frequency, null, $dbFrequencies);
                if ($resolvedFilter !== null) {
                    $filterFreqId = (int) $resolvedFilter->getAttribute(PayrollFrequency::ID);
                    $selectedFrequencyValue = (string) $filterFreqId;
                }
            }

            $periodQuery = PayrollPeriod::query()
                ->where(PayrollPeriod::COMPANY_ID, $companyId)
                ->whereNull(PayrollPeriod::DELETED_AT)
                ->orderByDesc(PayrollPeriod::START_DATE)
                ->orderByDesc(PayrollPeriod::ID);

            if ($filterFreqId !== null) {
                $periodQuery->where(PayrollPeriod::PAYROLL_FREQUENCY_ID, $filterFreqId);
            }

            $periodModels = $periodQuery->get();

            if ($periodModels->isEmpty()) {
                return [
                    'selectedPeriodId' => '',
                    'selectedFrequency' => $selectedFrequencyValue,
                    'frequencies' => $frequencies,
                    'periods' => [],
                    'currentPeriod' => null,
                ];
            }

            $periods = [];
            /** @var array<string, PayrollPeriod> $periodModelById */
            $periodModelById = [];
            foreach ($periodModels as $model) {
                $id = (string) $model->getAttribute(PayrollPeriod::ID);
                $freqId = (int) $model->getAttribute(PayrollPeriod::PAYROLL_FREQUENCY_ID);
                $freqModel = $frequencyModels[$freqId] ?? null;
                $freqName = $frequencyMap[$freqId] ?? 'Ordinaria';
                $startDate = $this->normalizeDateString($model->getAttribute(PayrollPeriod::START_DATE));
                $endDate = $this->normalizeDateString($model->getAttribute(PayrollPeriod::END_DATE));
                $paymentDate = $this->normalizeDateString($model->getAttribute(PayrollPeriod::PAYMENT_DATE)) ?: $endDate;
                $rawStatus = (string) $model->getAttribute(PayrollPeriod::STATUS);
                $expectedDays = $this->expectedPeriodDays($startDate, $endDate, $freqModel);

                $code = 'NOM-'.str_pad($id, 3, '0', STR_PAD_LEFT);
                $statusLabel = $this->normalizePeriodStatus($rawStatus);

                $periodModelById[$id] = $model;
                $periods[] = [
                    'id' => $id,
                    'code' => $code,
                    'label' => $this->formatPeriodLabel($startDate, $endDate),
                    'frequency' => $freqName,
                    'frequencyId' => (string) $freqId,
                    'expectedDays' => $expectedDays,
                    'type' => 'Nómina ordinaria',
                    'status' => $statusLabel,
                    'tone' => strtolower($statusLabel) === 'cerrado' || strtolower($statusLabel) === 'aprobado rh' ? 'green' : 'amber',
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'paymentDate' => $paymentDate,
                ];
            }

            $selectedMeta = $periods[0];
            if ($periodId !== null && $periodId !== '') {
                foreach ($periods as $candidate) {
                    if ($candidate['id'] === $periodId) {
                        $selectedMeta = $candidate;
                        break;
                    }
                }
            }

            $selectedModel = $periodModelById[$selectedMeta['id']];
            $rows = $this->buildPayrollRows(
                $companyId,
                $selectedModel,
                (int) $selectedMeta['expectedDays'],
                $frequencyMap,
            );
            $summary = $this->summarizeRows($rows);

            return [
                'selectedPeriodId' => $selectedMeta['id'],
                'selectedFrequency' => $selectedFrequencyValue,
                'frequencies' => $frequencies,
                'periods' => $periods,
                'currentPeriod' => [
                    'id' => $selectedMeta['id'],
                    'code' => $selectedMeta['code'],
                    'label' => $selectedMeta['label'],
                    'frequency' => $selectedMeta['frequency'],
                    'frequencyId' => $selectedMeta['frequencyId'],
                    'expectedDays' => $selectedMeta['expectedDays'],
                    'type' => $selectedMeta['type'],
                    'status' => $selectedMeta['status'],
                    'tone' => $selectedMeta['tone'],
                    'startDate' => $selectedMeta['startDate'],
                    'endDate' => $selectedMeta['endDate'],
                    'paymentDate' => $selectedMeta['paymentDate'],
                    'summary' => $summary,
                    'rows' => $rows,
                ],
            ];
        } catch (Throwable) {
            return [
                'selectedPeriodId' => '',
                'selectedFrequency' => 'todas',
                'frequencies' => [['id' => 'todas', 'code' => 'todas', 'name' => 'Todas las frecuencias', 'days' => 0, 'employeeCount' => 0]],
                'periods' => [],
                'currentPeriod' => null,
            ];
        }
    }

    public function ownsPeriod(int $companyId, int $periodId): bool
    {
        return PayrollPeriod::query()->whereKey($periodId)->where(PayrollPeriod::COMPANY_ID, $companyId)->exists();
    }

    public function ownsPayroll(int $companyId, int $payrollId): bool
    {
        $periodId = Payroll::query()->whereKey($payrollId)->value(Payroll::PAYROLL_PERIOD_ID);

        return $periodId !== null && $this->ownsPeriod($companyId, (int) $periodId);
    }

    public function isPeriodClosed(int $periodId): bool
    {
        $status = PayrollPeriod::query()->whereKey($periodId)->value(PayrollPeriod::STATUS);

        return is_string($status) && in_array(mb_strtolower(trim($status)), self::CLOSED_PERIOD_STATUSES, true);
    }

    /**
     * Guarda un ajuste manual por concepto persistiendo en la tabla payrolls y payroll_details.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveAdjustment(int $companyId, int $payrollId, array $data): bool
    {
        try {
            DB::beginTransaction();

            $payroll = Payroll::query()->find($payrollId);
            if (! $payroll || $this->isPeriodClosed((int) $payroll->getAttribute(Payroll::PAYROLL_PERIOD_ID))) {
                DB::rollBack();

                return false;
            }

            if (isset($data['days'])) {
                $payroll->setAttribute(Payroll::DAYS_WORKED, max(0, (int) $data['days']));
            }
            if (isset($data['delays'])) {
                $payroll->setAttribute(Payroll::LATE_COUNT, max(0, (int) $data['delays']));
            }
            if (isset($data['absences'])) {
                $payroll->setAttribute(Payroll::ABSENCE_COUNT, max(0, (int) $data['absences']));
            }
            if (isset($data['extra'])) {
                $payroll->setAttribute(Payroll::OVERTIME_HOURS, max(0.0, (float) $data['extra']));
            }
            if (isset($data['perceptions'])) {
                $payroll->setAttribute(Payroll::TOTAL_PERCEPTIONS, max(0.0, (float) $data['perceptions']));
            }
            if (isset($data['deductions'])) {
                $payroll->setAttribute(Payroll::TOTAL_DEDUCTIONS, max(0.0, (float) $data['deductions']));
            }
            if (isset($data['net'])) {
                $payroll->setAttribute(Payroll::NET_AMOUNT, max(0.0, (float) $data['net']));
            }
            if (isset($data['status']) && in_array($data['status'], ['Correcto', 'Revisar', 'Pendiente'], true)) {
                $payroll->setAttribute(Payroll::STATUS, (string) $data['status']);
            }

            $payroll->save();

            // Si hay notas de ajuste, bonos o deducciones personalizadas, registrar detalle usando forceFill
            $hasDetail = ! empty($data['adjustmentReason'])
                || (isset($data['customDeductions']) && (float) $data['customDeductions'] > 0)
                || (isset($data['bonus']) && (float) $data['bonus'] > 0);

            if ($hasDetail) {
                $firstConcept = PayrollConcept::query()
                    ->where(PayrollConcept::COMPANY_ID, $companyId)
                    ->whereNull(PayrollConcept::DELETED_AT)
                    ->first()
                    ?? PayrollConcept::query()->whereNull(PayrollConcept::DELETED_AT)->first();

                if ($firstConcept !== null) {
                    $detail = new PayrollDetail;
                    $detail->forceFill([
                        PayrollDetail::PAYROLL_ID => $payrollId,
                        PayrollDetail::PAYROLL_CONCEPT_ID => (int) $firstConcept->getAttribute(PayrollConcept::ID),
                        PayrollDetail::AMOUNT => (float) ($data['customDeductions'] ?? $data['bonus'] ?? 0),
                        PayrollDetail::IS_MANUAL_ADJUSTMENT => 1,
                        PayrollDetail::NOTES => mb_substr((string) ($data['adjustmentReason'] ?? 'Ajuste manual aplicado desde pre-nómina'), 0, 255),
                    ]);
                    $detail->save();
                }
            }

            DB::commit();

            return true;
        } catch (Throwable) {
            DB::rollBack();

            return false;
        }
    }

    /**
     * Aprueba masivamente los registros de nómina seleccionados que pertenezcan a la empresa.
     *
     * @param  list<int>  $payrollIds
     */
    public function bulkApprove(int $companyId, array $payrollIds): int
    {
        $updated = 0;
        foreach ($payrollIds as $payrollId) {
            if (! $this->ownsPayroll($companyId, $payrollId)) {
                continue;
            }
            $payroll = Payroll::query()->find($payrollId);
            if ($payroll === null || $this->isPeriodClosed((int) $payroll->getAttribute(Payroll::PAYROLL_PERIOD_ID))) {
                continue;
            }
            $payroll->setAttribute(Payroll::STATUS, 'Correcto');
            $payroll->save();
            $updated++;
        }

        return $updated;
    }

    /**
     * Aplica un bono masivo a los registros seleccionados y recalcula impuestos y neto en la BD,
     * preservando descuentos reales del checador (como salidas anticipadas).
     *
     * @param  list<int>  $payrollIds
     */
    public function bulkBonus(int $companyId, array $payrollIds, float $bonusAmount): int
    {
        if ($bonusAmount <= 0) {
            return 0;
        }

        $updated = 0;
        /** @var array<int, PayrollPeriod|null> $periodCache */
        $periodCache = [];

        foreach ($payrollIds as $payrollId) {
            if (! $this->ownsPayroll($companyId, $payrollId)) {
                continue;
            }
            $payroll = Payroll::query()->find($payrollId);
            if ($payroll === null) {
                continue;
            }

            $periodId = (int) $payroll->getAttribute(Payroll::PAYROLL_PERIOD_ID);
            if ($this->isPeriodClosed($periodId)) {
                continue;
            }

            if (! array_key_exists($periodId, $periodCache)) {
                $periodCache[$periodId] = PayrollPeriod::query()->find($periodId);
            }
            $period = $periodCache[$periodId];

            $empId = (int) $payroll->getAttribute(Payroll::EMPLOYEE_ID);
            $employee = Employee::query()->find($empId);
            $dailySalary = $employee !== null ? $employee->effectiveDailySalary(self::DEFAULT_DAILY_SALARY) : self::DEFAULT_DAILY_SALARY;
            $overtimeRate = $employee !== null ? $employee->effectiveOvertimeRate() : self::DEFAULT_OVERTIME_RATE;
            $earlyLeaveMinutes = 0;
            if ($period !== null) {
                $startDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::START_DATE));
                $endDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::END_DATE));
                $metricsMap = $this->collectAttendanceMetrics([$empId], $startDate, $endDate);
                $earlyLeaveMinutes = (int) ($metricsMap[$empId]['earlyLeaveMinutes'] ?? 0);
            }

            $daysWorked = (int) $payroll->getAttribute(Payroll::DAYS_WORKED);
            $delays = (int) $payroll->getAttribute(Payroll::LATE_COUNT);
            $absences = (int) $payroll->getAttribute(Payroll::ABSENCE_COUNT);
            $extra = (float) $payroll->getAttribute(Payroll::OVERTIME_HOURS);
            $currentPerceptions = (float) $payroll->getAttribute(Payroll::TOTAL_PERCEPTIONS);

            $basePerceptions = round(($daysWorked * $dailySalary) + ($extra * $overtimeRate), 2);
            $existingBonus = max(0.0, round($currentPerceptions - $basePerceptions, 2));
            $newBonus = round($existingBonus + $bonusAmount, 2);

            $totals = $this->calculateMonetaryTotals(
                daysWorked: $daysWorked,
                delays: $delays,
                absences: $absences,
                extraHours: $extra,
                earlyLeaveMinutes: $earlyLeaveMinutes,
                dailySalary: $dailySalary,
                overtimeRate: $overtimeRate,
                bonus: $newBonus,
            );

            $payroll->setAttribute(Payroll::TOTAL_PERCEPTIONS, $totals['perceptions']);
            $payroll->setAttribute(Payroll::TOTAL_DEDUCTIONS, $totals['deductions']);
            $payroll->setAttribute(Payroll::NET_AMOUNT, $totals['net']);
            $payroll->save();
            $updated++;
        }

        return $updated;
    }

    /**
     * Recalcula los períodos en borrador / revisión de una empresa cuando cambia la plantilla
     * de empleados (alta, baja o cambio de frecuencia de pago).
     */
    public function syncCompanyOpenPeriods(int $companyId): void
    {
        try {
            $periods = PayrollPeriod::query()
                ->where(PayrollPeriod::COMPANY_ID, $companyId)
                ->whereNull(PayrollPeriod::DELETED_AT)
                ->get();

            foreach ($periods as $period) {
                $status = mb_strtolower(trim((string) $period->getAttribute(PayrollPeriod::STATUS)));
                if (in_array($status, ['borrador', 'en revisión', 'en revision', 'calculado', ''], true)) {
                    $this->recalculatePeriod((int) $period->getAttribute(PayrollPeriod::ID));
                }
            }
        } catch (Throwable) {
            // No interrumpir alta/edición de empleados si falla el refresco de borradores.
        }
    }

    /**
     * Elimina un período de pre-nómina únicamente si pertenece a la empresa y sigue en estado Borrador.
     *
     * @return array{deleted: bool, message: string}
     */
    public function deleteDraftPeriod(int $companyId, int $periodId): array
    {
        try {
            $period = PayrollPeriod::query()
                ->whereKey($periodId)
                ->where(PayrollPeriod::COMPANY_ID, $companyId)
                ->whereNull(PayrollPeriod::DELETED_AT)
                ->first();

            if ($period === null) {
                return ['deleted' => false, 'message' => 'El período no existe o no pertenece a tu empresa.'];
            }

            $status = mb_strtolower(trim((string) $period->getAttribute(PayrollPeriod::STATUS)));
            if ($status !== 'borrador' && $status !== '') {
                return ['deleted' => false, 'message' => 'Solo se pueden eliminar períodos que estén en estado Borrador.'];
            }

            DB::transaction(function () use ($periodId, $period): void {
                $payrollIds = Payroll::query()
                    ->where(Payroll::PAYROLL_PERIOD_ID, $periodId)
                    ->pluck(Payroll::ID)
                    ->all();

                if ($payrollIds !== []) {
                    PayrollDetail::query()->whereIn(PayrollDetail::PAYROLL_ID, $payrollIds)->delete();
                    Payroll::query()->whereIn(Payroll::ID, $payrollIds)->delete();
                }

                $period->delete();
            });

            return ['deleted' => true, 'message' => 'Período en borrador eliminado correctamente.'];
        } catch (Throwable) {
            return ['deleted' => false, 'message' => 'No se pudo eliminar el período en borrador.'];
        }
    }

    /**
     * Sincroniza automáticamente cualquier período de pre-nómina abierto que cubra la fecha dada
     * cuando un empleado registra una checada (entrada/salida) o se corrige su asistencia.
     */
    public function syncEmployeeDate(int $employeeId, string $date): void
    {
        try {
            $employee = Employee::query()
                ->with('user')
                ->whereKey($employeeId)
                ->whereNull(Employee::DELETED_AT)
                ->first();

            if ($employee === null) {
                return;
            }

            /** @var NexusUser|null $erpUser */
            $erpUser = $employee->getRelationValue('user');
            if ($erpUser === null) {
                return;
            }

            $companyId = (int) $erpUser->getAttribute(NexusUser::COMPANY_ID);
            $freqId = (int) $employee->getAttribute(Employee::PAYROLL_FREQUENCY_ID);
            $cleanDate = $this->normalizeDateString($date);
            if ($companyId <= 0 || $cleanDate === '') {
                return;
            }

            $openPeriods = PayrollPeriod::query()
                ->where(PayrollPeriod::COMPANY_ID, $companyId)
                ->where(PayrollPeriod::PAYROLL_FREQUENCY_ID, $freqId)
                ->whereNull(PayrollPeriod::DELETED_AT)
                ->whereDate(PayrollPeriod::START_DATE, '<=', $cleanDate)
                ->whereDate(PayrollPeriod::END_DATE, '>=', $cleanDate)
                ->get();

            if ($openPeriods->isEmpty()) {
                return;
            }

            $freqModel = PayrollFrequency::query()->find($freqId);

            foreach ($openPeriods as $period) {
                $status = strtolower((string) $period->getAttribute(PayrollPeriod::STATUS));
                if (in_array($status, self::CLOSED_PERIOD_STATUSES, true)) {
                    continue;
                }

                $periodId = (int) $period->getAttribute(PayrollPeriod::ID);
                $startDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::START_DATE));
                $endDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::END_DATE));
                $expectedDays = $this->expectedPeriodDays($startDate, $endDate, $freqModel);

                $metricsMap = $this->collectAttendanceMetrics([$employeeId], $startDate, $endDate);
                $metrics = $metricsMap[$employeeId] ?? $this->emptyMetrics();

                $this->upsertPayrollFromMetrics($periodId, $employeeId, $expectedDays, $metrics);
            }
        } catch (Throwable) {
            // No bloquear el flujo de checadas si falla la sincronización de pre-nómina.
        }
    }

    /**
     * Recalcula automáticamente la pre-nómina de un período a partir de las asistencias reales del checador
     * y sincroniza todos los empleados activos de la frecuencia correspondiente al período.
     */
    public function recalculatePeriod(int $periodId): bool
    {
        try {
            $period = PayrollPeriod::query()->find($periodId);
            if (! $period) {
                return false;
            }

            $status = strtolower((string) $period->getAttribute(PayrollPeriod::STATUS));
            if (in_array($status, self::CLOSED_PERIOD_STATUSES, true)) {
                return false;
            }

            $companyId = (int) $period->getAttribute(PayrollPeriod::COMPANY_ID);
            $freqId = (int) $period->getAttribute(PayrollPeriod::PAYROLL_FREQUENCY_ID);
            $freqModel = PayrollFrequency::query()->find($freqId);

            $startDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::START_DATE));
            $endDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::END_DATE));
            $expectedDays = $this->expectedPeriodDays($startDate, $endDate, $freqModel);

            // Solo empleados activos de esta empresa y frecuencia pertenecen a este período
            $activeFrequencyEmployees = $this->activeEmployeesForFrequency($companyId, $freqId);
            $allEmployeeIds = array_values(array_map(
                static fn ($id): int => (int) $id,
                $activeFrequencyEmployees->pluck(Employee::ID)->all(),
            ));

            $metricsMap = $this->collectAttendanceMetrics($allEmployeeIds, $startDate, $endDate);

            DB::transaction(function () use ($periodId, $allEmployeeIds, $expectedDays, $metricsMap): void {
                // Remover filas huérfanas de empleados que cambiaron de frecuencia o fueron dados de baja
                $orphanIds = Payroll::query()
                    ->where(Payroll::PAYROLL_PERIOD_ID, $periodId)
                    ->when($allEmployeeIds !== [], fn ($q) => $q->whereNotIn(Payroll::EMPLOYEE_ID, $allEmployeeIds))
                    ->pluck(Payroll::ID)
                    ->all();
                if ($orphanIds !== []) {
                    PayrollDetail::query()->whereIn(PayrollDetail::PAYROLL_ID, $orphanIds)->delete();
                    Payroll::query()->whereIn(Payroll::ID, $orphanIds)->delete();
                }

                foreach ($allEmployeeIds as $empId) {
                    $metrics = $metricsMap[$empId] ?? $this->emptyMetrics();
                    $this->upsertPayrollFromMetrics($periodId, $empId, $expectedDays, $metrics);
                }
            });

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Crea un nuevo período de pre-nómina (o actualiza uno existente abierto con misma frecuencia y fecha inicio)
     * y devuelve el resultado detallado (creado, actualizado, cerrado o error).
     *
     * @param  array<string, mixed>  $data
     * @return array{periodId: ?int, status: 'created'|'updated'|'closed'|'error', employeeCount: int, frequencyName: string}
     */
    public function createPeriodDetailed(int $companyId, array $data): array
    {
        try {
            $freqIdInput = isset($data['frequencyId']) && is_numeric($data['frequencyId'])
                ? (int) $data['frequencyId']
                : null;
            $freqRaw = isset($data['frequency']) ? (string) $data['frequency'] : null;

            $freqModel = $this->resolveFrequency($freqRaw, $freqIdInput);
            if ($freqModel === null) {
                return ['periodId' => null, 'status' => 'error', 'employeeCount' => 0, 'frequencyName' => ''];
            }

            $frequencyId = (int) $freqModel->getAttribute(PayrollFrequency::ID);
            $frequencyName = (string) $freqModel->getAttribute(PayrollFrequency::NAME);
            $startDate = $this->normalizeDateString($data['startDate'] ?? '');
            $endDate = $this->normalizeDateString($data['endDate'] ?? '');
            $paymentDate = $this->normalizeDateString($data['paymentDate'] ?? '') ?: $endDate;

            if ($startDate === '' || $endDate === '' || $endDate < $startDate) {
                return ['periodId' => null, 'status' => 'error', 'employeeCount' => 0, 'frequencyName' => $frequencyName];
            }

            $expectedDays = $this->expectedPeriodDays($startDate, $endDate, $freqModel);

            DB::beginTransaction();

            // Respetar llave única uq_payroll_periods (company_id, payroll_frequency_id, start_date)
            $existingPeriod = PayrollPeriod::query()
                ->where(PayrollPeriod::COMPANY_ID, $companyId)
                ->where(PayrollPeriod::PAYROLL_FREQUENCY_ID, $frequencyId)
                ->whereDate(PayrollPeriod::START_DATE, $startDate)
                ->whereNull(PayrollPeriod::DELETED_AT)
                ->first();

            $resultStatus = 'created';
            if ($existingPeriod !== null) {
                $existingStatus = mb_strtolower(trim((string) $existingPeriod->getAttribute(PayrollPeriod::STATUS)));
                if (in_array($existingStatus, self::CLOSED_PERIOD_STATUSES, true)) {
                    DB::rollBack();

                    return [
                        'periodId' => (int) $existingPeriod->getAttribute(PayrollPeriod::ID),
                        'status' => 'closed',
                        'employeeCount' => Payroll::query()->where(Payroll::PAYROLL_PERIOD_ID, $existingPeriod->getAttribute(PayrollPeriod::ID))->count(),
                        'frequencyName' => $frequencyName,
                    ];
                }

                $existingPeriod->forceFill([
                    PayrollPeriod::END_DATE => $endDate,
                    PayrollPeriod::PAYMENT_DATE => $paymentDate,
                ]);
                $existingPeriod->save();
                $period = $existingPeriod;
                $resultStatus = 'updated';
            } else {
                $period = new PayrollPeriod;
                $period->forceFill([
                    PayrollPeriod::COMPANY_ID => $companyId,
                    PayrollPeriod::PAYROLL_FREQUENCY_ID => $frequencyId,
                    PayrollPeriod::START_DATE => $startDate,
                    PayrollPeriod::END_DATE => $endDate,
                    PayrollPeriod::PAYMENT_DATE => $paymentDate,
                    PayrollPeriod::STATUS => 'Borrador',
                ]);
                $period->save();
            }

            $periodId = (int) $period->getAttribute(PayrollPeriod::ID);

            // Solo empleados activos de la empresa que pertenezcan a esta periodicidad (Semanal, Quincenal, Mensual, 12 días, etc.)
            $activeEmployees = $this->activeEmployeesForFrequency($companyId, $frequencyId);
            $employeeIds = array_values(array_map(
                static fn ($id): int => (int) $id,
                $activeEmployees->pluck(Employee::ID)->all(),
            ));

            // Si era un período existente abierto, limpiar filas de empleados que ya no pertenecen a esta frecuencia
            $orphanIds = Payroll::query()
                ->where(Payroll::PAYROLL_PERIOD_ID, $periodId)
                ->when($employeeIds !== [], fn ($q) => $q->whereNotIn(Payroll::EMPLOYEE_ID, $employeeIds))
                ->pluck(Payroll::ID)
                ->all();
            if ($orphanIds !== []) {
                PayrollDetail::query()->whereIn(PayrollDetail::PAYROLL_ID, $orphanIds)->delete();
                Payroll::query()->whereIn(Payroll::ID, $orphanIds)->delete();
            }

            if ($employeeIds !== []) {
                $metricsMap = $this->collectAttendanceMetrics($employeeIds, $startDate, $endDate);
                foreach ($employeeIds as $empId) {
                    $metrics = $metricsMap[$empId] ?? $this->emptyMetrics();
                    $this->upsertPayrollFromMetrics($periodId, $empId, $expectedDays, $metrics);
                }
            }

            DB::commit();

            return [
                'periodId' => $periodId,
                'status' => $resultStatus,
                'employeeCount' => count($employeeIds),
                'frequencyName' => $frequencyName,
            ];
        } catch (Throwable) {
            DB::rollBack();

            return ['periodId' => null, 'status' => 'error', 'employeeCount' => 0, 'frequencyName' => ''];
        }
    }

    /**
     * Crea un nuevo período de pre-nómina en la base de datos y devuelve su ID.
     *
     * @param  array<string, mixed>  $data
     */
    public function createPeriod(int $companyId, array $data): ?int
    {
        return $this->createPeriodDetailed($companyId, $data)['periodId'];
    }

    /**
     * Cambia el estado del período en la base de datos (Borrador, En Revisión, Aprobado RH, Cerrado).
     */
    public function updatePeriodStatus(int $periodId, string $status): bool
    {
        try {
            $period = PayrollPeriod::query()->find($periodId);
            if ($period) {
                $period->setAttribute(PayrollPeriod::STATUS, $status);

                return $period->save();
            }

            return false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Construye las filas de pre-nómina para un período específico consultando la BD
     * y enriqueciendo cada colaborador con las métricas reales del checador.
     *
     * @param  array<int, string>  $frequencyMap
     * @return list<array<string, mixed>>
     */
    private function buildPayrollRows(int $companyId, PayrollPeriod $period, int $expectedDays, array $frequencyMap): array
    {
        $periodId = (int) $period->getAttribute(PayrollPeriod::ID);
        $startDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::START_DATE));
        $endDate = $this->normalizeDateString($period->getAttribute(PayrollPeriod::END_DATE));

        $employees = Employee::query()
            ->with('user')
            ->whereHas('user', fn ($q) => $q->where('company_id', $companyId))
            ->whereNull(Employee::DELETED_AT)
            ->get()
            ->keyBy(Employee::ID);

        $areaMap = Area::query()
            ->where('company_id', $companyId)
            ->whereNull(Area::DELETED_AT)
            ->pluck(Area::NAME, Area::ID)
            ->all();

        $payrolls = Payroll::query()
            ->where(Payroll::PAYROLL_PERIOD_ID, $periodId)
            ->whereNull(Payroll::DELETED_AT)
            ->get();

        if ($payrolls->isEmpty()) {
            return [];
        }

        $empIds = array_values(array_unique(array_map(
            static fn ($id): int => (int) $id,
            $payrolls->pluck(Payroll::EMPLOYEE_ID)->all(),
        )));
        $payrollIds = array_values(array_map(
            static fn ($id): int => (int) $id,
            $payrolls->pluck(Payroll::ID)->all(),
        ));
        $metricsMap = $this->collectAttendanceMetrics($empIds, $startDate, $endDate);

        // Última nota de ajuste manual guardada en payroll_details por cada registro de nómina
        $latestNotesByPayroll = PayrollDetail::query()
            ->whereIn(PayrollDetail::PAYROLL_ID, $payrollIds)
            ->where(PayrollDetail::IS_MANUAL_ADJUSTMENT, 1)
            ->whereNull(PayrollDetail::DELETED_AT)
            ->orderByDesc(PayrollDetail::ID)
            ->get([PayrollDetail::PAYROLL_ID, PayrollDetail::NOTES])
            ->unique(PayrollDetail::PAYROLL_ID)
            ->pluck(PayrollDetail::NOTES, PayrollDetail::PAYROLL_ID)
            ->all();

        $rows = [];
        foreach ($payrolls as $payroll) {
            $payrollId = (int) $payroll->getAttribute(Payroll::ID);
            $empId = (int) $payroll->getAttribute(Payroll::EMPLOYEE_ID);
            /** @var Employee|null $emp */
            $emp = $employees->get($empId);
            if ($emp === null) {
                continue;
            }

            $userName = trim(($emp->user->name ?? '').' '.($emp->user->last_name ?? ''));
            $fullName = $userName !== '' ? $userName : 'Empleado #'.$empId;

            $areaId = (int) $emp->getAttribute(Employee::AREA_ID);
            $areaName = (string) ($areaMap[$areaId] ?? 'General');
            $empFreqId = (int) $emp->getAttribute(Employee::PAYROLL_FREQUENCY_ID);
            $empFreqName = (string) ($frequencyMap[$empFreqId] ?? 'Ordinaria');

            $dailySalary = $emp->effectiveDailySalary(self::DEFAULT_DAILY_SALARY);
            $overtimeRate = $emp->effectiveOvertimeRate();

            $delays = (int) $payroll->getAttribute(Payroll::LATE_COUNT);
            $absences = (int) $payroll->getAttribute(Payroll::ABSENCE_COUNT);
            $extra = (float) $payroll->getAttribute(Payroll::OVERTIME_HOURS);
            $daysWorked = (int) $payroll->getAttribute(Payroll::DAYS_WORKED);

            $perceptions = (float) $payroll->getAttribute(Payroll::TOTAL_PERCEPTIONS);
            $deductions = (float) $payroll->getAttribute(Payroll::TOTAL_DEDUCTIONS);
            $net = (float) $payroll->getAttribute(Payroll::NET_AMOUNT);

            $metrics = $metricsMap[$empId] ?? $this->emptyMetrics();
            $earlyLeaveMinutes = (int) $metrics['earlyLeaveMinutes'];
            $earlyLeaves = (int) $metrics['earlyLeaves'];

            $salaryPart = round($dailySalary * $daysWorked, 2);
            $overtimePart = round($extra * $overtimeRate, 2);
            $bonusPart = max(0.0, round($perceptions - $salaryPart - $overtimePart, 2));

            $delaysPenalty = round($delays * self::DELAY_PENALTY, 2);
            $absencesPenalty = round($absences * $dailySalary, 2);
            $earlyLeavePenalty = round(($earlyLeaveMinutes / 60.0) * ($dailySalary / 8.0), 2);
            $imss = round($salaryPart * self::IMSS_RATE, 2);
            $isrRate = $perceptions > 10000 ? 0.088 : 0.055;
            $calculatedIsr = round(max(0.0, $perceptions - $imss) * $isrRate, 2);
            $nonTaxDeductions = $delaysPenalty + $absencesPenalty + $earlyLeavePenalty;
            $customDeductions = max(0.0, round($deductions - $imss - $calculatedIsr - $nonTaxDeductions, 2));
            $isr = min($calculatedIsr, max(0.0, round($deductions - $imss, 2)));

            $savedStatus = (string) $payroll->getAttribute(Payroll::STATUS);
            $hasIssues = $delays > 0 || $absences > 0 || $earlyLeaves > 0;
            if ($savedStatus === 'Correcto') {
                $rowStatus = 'Correcto';
            } elseif ($savedStatus === 'Revisar') {
                $rowStatus = 'Revisar';
            } else {
                $rowStatus = $hasIssues ? 'Revisar' : 'Correcto';
            }

            $rows[] = [
                'id' => $payrollId,
                'employeeId' => $empId,
                'initials' => $this->initials($fullName),
                'name' => $fullName,
                'area' => $areaName,
                'frequency' => $empFreqName,
                'periodDays' => $expectedDays,
                'hasAttendances' => (bool) $metrics['hasAttendances'],
                'workedHours' => (float) $metrics['workedHours'],
                'lateMinutes' => (int) $metrics['lateMinutes'],
                'earlyLeaves' => $earlyLeaves,
                'earlyLeaveMinutes' => $earlyLeaveMinutes,
                'justifiedAbsences' => (int) $metrics['justifiedAbsences'],
                'dailyRate' => round($dailySalary, 2),
                'hourlyOvertimeRate' => round($overtimeRate, 2),
                'days' => $daysWorked,
                'delays' => $delays,
                'absences' => $absences,
                'extra' => $extra,
                'concepts' => [
                    'salary' => $salaryPart,
                    'overtime' => $overtimePart,
                    'bonus' => $bonusPart,
                    'delaysPenalty' => $delaysPenalty,
                    'absencesPenalty' => $absencesPenalty,
                    'earlyLeavePenalty' => $earlyLeavePenalty,
                    'customDeductions' => $customDeductions,
                    'adjustmentReason' => (string) ($latestNotesByPayroll[$payrollId] ?? ''),
                    'imss' => $imss,
                    'isr' => $isr,
                ],
                'perceptions' => $perceptions,
                'deductions' => $deductions,
                'isr' => $isr,
                'imss' => $imss,
                'net' => $net,
                'status' => $rowStatus,
                'tone' => $rowStatus === 'Revisar' ? 'amber' : 'green',
            ];
        }

        return $rows;
    }

    /**
     * Inserta o actualiza el registro `payrolls` de un empleado en un período a partir de sus métricas de asistencia.
     *
     * @param  array{hasAttendances: bool, workedDays: int, delays: int, lateMinutes: int, earlyLeaves: int, earlyLeaveMinutes: int, workedSeconds: int, workedHours: float, extraHours: float, absences: int, justifiedAbsences: int}  $metrics
     */
    private function upsertPayrollFromMetrics(int $periodId, int $employeeId, int $expectedDays, array $metrics): void
    {
        $employee = Employee::query()->find($employeeId);
        $dailySalary = $employee !== null ? $employee->effectiveDailySalary(self::DEFAULT_DAILY_SALARY) : self::DEFAULT_DAILY_SALARY;
        $overtimeRate = $employee !== null ? $employee->effectiveOvertimeRate() : self::DEFAULT_OVERTIME_RATE;

        $hasAttendances = $metrics['hasAttendances'];
        $daysWorked = $hasAttendances ? $metrics['workedDays'] : $expectedDays;
        $delays = $hasAttendances ? $metrics['delays'] : 0;
        $absences = $hasAttendances ? $metrics['absences'] : 0;
        $extraHours = $hasAttendances ? $metrics['extraHours'] : 0.0;
        $earlyLeaveMinutes = $hasAttendances ? $metrics['earlyLeaveMinutes'] : 0;
        $earlyLeaves = $hasAttendances ? $metrics['earlyLeaves'] : 0;

        $totals = $this->calculateMonetaryTotals(
            daysWorked: $daysWorked,
            delays: $delays,
            absences: $absences,
            extraHours: $extraHours,
            earlyLeaveMinutes: $earlyLeaveMinutes,
            dailySalary: $dailySalary,
            overtimeRate: $overtimeRate,
        );

        $hasIssues = $delays > 0 || $absences > 0 || $earlyLeaves > 0;
        $status = $hasIssues ? 'Revisar' : ($hasAttendances ? 'Correcto' : 'Pendiente');

        $payroll = Payroll::query()
            ->where(Payroll::PAYROLL_PERIOD_ID, $periodId)
            ->where(Payroll::EMPLOYEE_ID, $employeeId)
            ->first();

        if ($payroll === null) {
            $payroll = new Payroll;
            $payroll->forceFill([
                Payroll::PAYROLL_PERIOD_ID => $periodId,
                Payroll::EMPLOYEE_ID => $employeeId,
            ]);
        }

        $payroll->forceFill([
            Payroll::DAYS_WORKED => $daysWorked,
            Payroll::LATE_COUNT => $delays,
            Payroll::ABSENCE_COUNT => $absences,
            Payroll::OVERTIME_HOURS => $extraHours,
            Payroll::TOTAL_PERCEPTIONS => $totals['perceptions'],
            Payroll::TOTAL_DEDUCTIONS => $totals['deductions'],
            Payroll::NET_AMOUNT => $totals['net'],
            Payroll::STATUS => $status,
        ]);
        $payroll->save();
    }

    /**
     * Calcula métricas reales desde `attendances` (soportando múltiples entradas/salidas por día)
     * e `incidents` (faltas justificadas) para un conjunto de empleados en un rango de fechas.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{hasAttendances: bool, workedDays: int, delays: int, lateMinutes: int, earlyLeaves: int, earlyLeaveMinutes: int, workedSeconds: int, workedHours: float, extraHours: float, absences: int, justifiedAbsences: int}>
     */
    private function collectAttendanceMetrics(array $employeeIds, string $startDate, string $endDate): array
    {
        if ($employeeIds === [] || $startDate === '' || $endDate === '') {
            return [];
        }

        $attendances = Attendance::query()
            ->whereIn(Attendance::EMPLOYEE_ID, $employeeIds)
            ->whereDate(Attendance::ATTENDANCE_DATE, '>=', $startDate)
            ->whereDate(Attendance::ATTENDANCE_DATE, '<=', $endDate)
            ->whereNull(Attendance::DELETED_AT)
            ->get()
            ->groupBy(Attendance::EMPLOYEE_ID);

        $justifiedIncidents = Incident::query()
            ->whereIn(Incident::EMPLOYEE_ID, $employeeIds)
            ->where(Incident::STATUS, 'justificada')
            ->whereNull(Incident::DELETED_AT)
            ->whereDate(Incident::START_DATE, '<=', $endDate)
            ->whereRaw('coalesce(end_date, start_date) >= ?', [$startDate])
            ->get()
            ->groupBy(Incident::EMPLOYEE_ID);

        $result = [];
        foreach ($employeeIds as $empId) {
            /** @var Collection<int, Attendance> $empRows */
            $empRows = $attendances->get($empId, collect());
            if ($empRows->isEmpty()) {
                $result[$empId] = $this->emptyMetrics();

                continue;
            }

            /** @var Collection<int, Incident> $empIncidents */
            $empIncidents = $justifiedIncidents->get($empId, collect());

            $workedDates = [];
            $lateDates = [];
            $earlyLeaveDates = [];
            $absentDates = [];
            $lateMinutes = 0;
            $earlyLeaveMinutes = 0;
            $workedSeconds = 0;
            $extraHours = 0.0;

            foreach ($empRows as $record) {
                $dateKey = $this->normalizeDateString($record->getAttribute(Attendance::ATTENDANCE_DATE));
                $rawStatus = strtolower((string) $record->getAttribute(Attendance::STATUS));
                $rowLate = (int) $record->getAttribute(Attendance::LATE_MINUTES);
                $rowEarly = (int) ($record->getAttribute(Attendance::EARLY_LEAVE_MINUTES) ?? 0);
                $rowOt = (float) $record->getAttribute(Attendance::OVERTIME_HOURS);
                $rowWorkedSec = (int) ($record->getAttribute(Attendance::WORKED_SECONDS) ?? 0);

                if ($rowWorkedSec === 0) {
                    $rowWorkedSec = $this->computeFallbackWorkedSeconds(
                        $record->getAttribute(Attendance::CHECK_IN),
                        $record->getAttribute(Attendance::CHECK_OUT),
                    );
                }

                // Registros fuera de horario (ej. checadas accidentales de madrugada) no suman día trabajado ni horas extra
                if ($rawStatus === Attendance::STATUS_OUT_OF_SHIFT) {
                    continue;
                }

                if (in_array($rawStatus, self::WORKED_STATUSES, true)) {
                    $workedDates[$dateKey] = true;
                    $workedSeconds += $rowWorkedSec;
                    $extraHours += max(0.0, $rowOt);
                }

                if ($rowLate > 0 || in_array($rawStatus, self::LATE_STATUSES, true)) {
                    $lateDates[$dateKey] = true;
                    $lateMinutes += max(0, $rowLate);
                }

                if ($rowEarly > 0 || $rawStatus === Attendance::STATUS_EARLY_LEAVE) {
                    $earlyLeaveDates[$dateKey] = true;
                    $earlyLeaveMinutes += max(0, $rowEarly);
                }

                if (in_array($rawStatus, self::ABSENT_STATUSES, true)) {
                    $absentDates[$dateKey] = true;
                }
            }

            $unjustifiedAbsences = 0;
            $justifiedAbsences = 0;
            foreach (array_keys($absentDates) as $absentDate) {
                // Si el empleado sí trabajó ese día en otro registro, no cuenta como falta
                if (isset($workedDates[$absentDate])) {
                    continue;
                }

                $covered = $empIncidents->contains(function (Incident $inc) use ($absentDate): bool {
                    $incStart = $this->normalizeDateString($inc->getAttribute(Incident::START_DATE));
                    $incEnd = $this->normalizeDateString($inc->getAttribute(Incident::END_DATE)) ?: $incStart;

                    return $incStart !== '' && $incStart <= $absentDate && $absentDate <= $incEnd;
                });

                if ($covered) {
                    $justifiedAbsences++;
                } else {
                    $unjustifiedAbsences++;
                }
            }

            $result[$empId] = [
                'hasAttendances' => true,
                'workedDays' => count($workedDates),
                'delays' => count($lateDates),
                'lateMinutes' => $lateMinutes,
                'earlyLeaves' => count($earlyLeaveDates),
                'earlyLeaveMinutes' => $earlyLeaveMinutes,
                'workedSeconds' => $workedSeconds,
                'workedHours' => round($workedSeconds / 3600, 2),
                'extraHours' => round($extraHours, 2),
                'absences' => $unjustifiedAbsences,
                'justifiedAbsences' => $justifiedAbsences,
            ];
        }

        return $result;
    }

    /**
     * @return array{hasAttendances: bool, workedDays: int, delays: int, lateMinutes: int, earlyLeaves: int, earlyLeaveMinutes: int, workedSeconds: int, workedHours: float, extraHours: float, absences: int, justifiedAbsences: int}
     */
    private function emptyMetrics(): array
    {
        return [
            'hasAttendances' => false,
            'workedDays' => 0,
            'delays' => 0,
            'lateMinutes' => 0,
            'earlyLeaves' => 0,
            'earlyLeaveMinutes' => 0,
            'workedSeconds' => 0,
            'workedHours' => 0.0,
            'extraHours' => 0.0,
            'absences' => 0,
            'justifiedAbsences' => 0,
        ];
    }

    /**
     * @return array{salary: float, overtime: float, perceptions: float, delaysPenalty: float, absencesPenalty: float, earlyLeavePenalty: float, imss: float, isr: float, deductions: float, net: float}
     */
    public function calculateMonetaryTotals(
        int $daysWorked,
        int $delays,
        int $absences,
        float $extraHours,
        int $earlyLeaveMinutes,
        float $dailySalary,
        float $overtimeRate,
        float $bonus = 0.0,
        float $customDeductions = 0.0,
    ): array {
        $salary = round($daysWorked * $dailySalary, 2);
        $overtime = round($extraHours * $overtimeRate, 2);
        $perceptions = round($salary + $overtime + max(0.0, $bonus), 2);

        $delaysPenalty = round($delays * self::DELAY_PENALTY, 2);
        $absencesPenalty = round($absences * $dailySalary, 2);
        $earlyLeavePenalty = round(($earlyLeaveMinutes / 60.0) * ($dailySalary / 8.0), 2);

        $imss = round($salary * self::IMSS_RATE, 2);
        $isrRate = $perceptions > 10000 ? 0.088 : 0.055;
        $isr = round(max(0.0, $perceptions - $imss) * $isrRate, 2);

        $deductions = round(
            $delaysPenalty + $absencesPenalty + $earlyLeavePenalty + $imss + $isr + max(0.0, $customDeductions),
            2,
        );
        $net = max(0.0, round($perceptions - $deductions, 2));

        return [
            'salary' => $salary,
            'overtime' => $overtime,
            'perceptions' => $perceptions,
            'delaysPenalty' => $delaysPenalty,
            'absencesPenalty' => $absencesPenalty,
            'earlyLeavePenalty' => $earlyLeavePenalty,
            'imss' => $imss,
            'isr' => $isr,
            'deductions' => $deductions,
            'net' => $net,
        ];
    }

    /**
     * @return Collection<int, Employee>
     */
    private function activeEmployeesForFrequency(int $companyId, int $frequencyId): Collection
    {
        return Employee::query()
            ->whereHas('user', fn ($q) => $q->where('company_id', $companyId))
            ->where(Employee::PAYROLL_FREQUENCY_ID, $frequencyId)
            ->where(function ($q) {
                $q->where(Employee::STATUS, 'activo')
                    ->orWhere(Employee::STATUS, '1')
                    ->orWhereNull(Employee::STATUS);
            })
            ->whereNull(Employee::DELETED_AT)
            ->get();
    }

    /**
     * Resuelve el registro de `payroll_frequencies` por ID, código o nombre.
     *
     * @param  Collection<int, PayrollFrequency>|null  $preloaded
     */
    private function resolveFrequency(?string $frequency, ?int $frequencyId = null, ?Collection $preloaded = null): ?PayrollFrequency
    {
        $list = $preloaded ?? PayrollFrequency::query()
            ->whereNull(PayrollFrequency::DELETED_AT)
            ->orderBy(PayrollFrequency::ID)
            ->get();

        if ($list->isEmpty()) {
            return null;
        }

        if ($frequencyId !== null && $frequencyId > 0) {
            $byId = $list->first(fn (PayrollFrequency $f): bool => (int) $f->getAttribute(PayrollFrequency::ID) === $frequencyId);
            if ($byId !== null) {
                return $byId;
            }
        }

        if ($frequency !== null && trim($frequency) !== '') {
            $trimmed = trim($frequency);
            if (ctype_digit($trimmed)) {
                $byNumeric = $list->first(fn (PayrollFrequency $f): bool => (int) $f->getAttribute(PayrollFrequency::ID) === (int) $trimmed);
                if ($byNumeric !== null) {
                    return $byNumeric;
                }
            }

            $needle = mb_strtolower($trimmed);
            $exact = $list->first(fn (PayrollFrequency $f): bool => mb_strtolower((string) $f->getAttribute(PayrollFrequency::CODE)) === $needle
                || mb_strtolower((string) $f->getAttribute(PayrollFrequency::NAME)) === $needle);
            if ($exact !== null) {
                return $exact;
            }

            $partial = $list->first(fn (PayrollFrequency $f): bool => str_contains(mb_strtolower((string) $f->getAttribute(PayrollFrequency::NAME)), $needle)
                || str_contains($needle, mb_strtolower((string) $f->getAttribute(PayrollFrequency::CODE))));
            if ($partial !== null) {
                return $partial;
            }
        }

        // Fallback: Quincenal si existe, o la primera disponible
        return $list->first(fn (PayrollFrequency $f): bool => str_contains(mb_strtolower((string) $f->getAttribute(PayrollFrequency::NAME)), 'quinc'))
            ?? $list->first();
    }

    /**
     * Calcula los días esperados del período respetando frecuencias estándar (Semanal, Quincenal, Mensual)
     * y cualquier frecuencia personalizada del catálogo (ej. 10, 12, 14, 45 días, hasta 365).
     */
    public function expectedPeriodDays(string $startDate, string $endDate, ?PayrollFrequency $frequency = null): int
    {
        $freqDays = $frequency !== null ? (int) $frequency->getAttribute(PayrollFrequency::DAYS) : 0;

        $calendarDays = 0;
        if ($startDate !== '' && $endDate !== '') {
            try {
                $from = CarbonImmutable::parse($startDate);
                $to = CarbonImmutable::parse($endDate);
                if ($to->gte($from)) {
                    $calendarDays = (int) $from->diffInDays($to) + 1;
                    if ($freqDays > 0) {
                        // Quincena natural de fin de mes (del 16 al último día: 28/29/30/31) cuenta como 15 días estándar
                        if ($freqDays === 15 && $from->day === 16 && $to->isSameDay($from->endOfMonth())) {
                            return $freqDays;
                        }

                        // Mes calendario completo (del 1 al último día: 28/29/30/31) cuenta como 30 días estándar
                        if ($freqDays === 30 && $from->day === 1 && $to->isSameDay($from->endOfMonth())) {
                            return $freqDays;
                        }

                        // Para cualquier frecuencia personalizada (ej. 12 días, 14 días, 45 días) o rango manual, usar los días exactos
                        return min(365, $calendarDays);
                    }
                }
            } catch (Throwable) {
                $calendarDays = 0;
            }
        }

        if ($freqDays > 0) {
            return min(365, $freqDays);
        }

        return $calendarDays > 0 ? min(365, $calendarDays) : 15;
    }

    public function computeFallbackWorkedSeconds(mixed $checkIn, mixed $checkOut): int
    {
        if (! is_string($checkIn) || ! is_string($checkOut) || $checkIn === '' || $checkOut === '') {
            return 0;
        }

        [$inH, $inM, $inS] = array_map('intval', array_pad(explode(':', $checkIn), 3, '0'));
        [$outH, $outM, $outS] = array_map('intval', array_pad(explode(':', $checkOut), 3, '0'));

        $inSec = $inH * 3600 + $inM * 60 + $inS;
        $outSec = $outH * 3600 + $outM * 60 + $outS;

        return $outSec < $inSec ? $outSec + 86400 - $inSec : $outSec - $inSec;
    }

    private function normalizeDateString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $str = trim((string) $value);
        if ($str === '') {
            return '';
        }

        return substr($str, 0, 10);
    }

    public function normalizePeriodStatus(string $raw): string
    {
        return match (mb_strtolower(trim($raw))) {
            'borrador', '' => 'Borrador',
            'en revisión', 'en revision', 'calculado' => 'En Revisión',
            'aprobado rh', 'aprobado' => 'Aprobado RH',
            'cerrado', 'exportado' => 'Cerrado',
            default => ucfirst(trim($raw)),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{employees: int, perceptions: float, deductions: float, isr: float, imss: float, net: float}
     */
    private function summarizeRows(array $rows): array
    {
        $perceptions = 0.0;
        $deductions = 0.0;
        $isr = 0.0;
        $imss = 0.0;

        foreach ($rows as $row) {
            $perceptions += (float) ($row['perceptions'] ?? 0);
            $deductions += (float) ($row['deductions'] ?? 0);
            $isr += (float) ($row['isr'] ?? 0);
            $imss += (float) ($row['imss'] ?? 0);
        }

        return [
            'employees' => count($rows),
            'perceptions' => round($perceptions, 2),
            'deductions' => round($deductions, 2),
            'isr' => round($isr, 2),
            'imss' => round($imss, 2),
            'net' => max(0.0, round($perceptions - $deductions, 2)),
        ];
    }

    /**
     * @return array{areas: list<string>, employees: list<array<string, mixed>>}
     */
    public function getEmployeesData(): array
    {
        try {
            $areaMap = Area::query()->whereNull(Area::DELETED_AT)->pluck(Area::NAME, Area::ID)->all();
            $positionMap = Position::query()->whereNull(Position::DELETED_AT)->pluck(Position::NAME, Position::ID)->all();
            $employees = Employee::query()->with('user')->whereNull(Employee::DELETED_AT)->get();

            $list = [];
            foreach ($employees as $emp) {
                $firstName = (string) ($emp->user->getAttribute(NexusUser::NAME) ?? '');
                $lastName = (string) ($emp->user->getAttribute(NexusUser::LAST_NAME) ?? '');
                $fullName = trim($firstName.' '.$lastName);
                $areaId = (int) $emp->getAttribute(Employee::AREA_ID);
                $positionId = (int) $emp->getAttribute(Employee::POSITION_ID);
                $isActive = (string) $emp->getAttribute(Employee::STATUS) === 'activo';

                $list[] = [
                    'id' => (int) $emp->getAttribute(Employee::ID),
                    'initials' => $this->initials($fullName),
                    'name' => $fullName,
                    'area' => (string) ($areaMap[$areaId] ?? 'General'),
                    'role' => (string) ($positionMap[$positionId] ?? 'Colaborador'),
                    'contact' => (string) ($emp->user->getAttribute(NexusUser::PHONE) ?? '—'),
                    'date' => $emp->hire_date?->toDateString() ?? '—',
                    'status' => $isActive ? 'Activo' : 'Inactivo',
                    'dailySalary' => $emp->effectiveDailySalary(self::DEFAULT_DAILY_SALARY),
                    'schedule' => '09:00–18:00',
                ];
            }

            return ['areas' => array_values(array_map('strval', $areaMap)), 'employees' => $list];
        } catch (Throwable) {
            return ['areas' => [], 'employees' => []];
        }
    }

    /**
     * @return array{attendances: list<array<string, mixed>>}
     */
    public function getAttendancesData(): array
    {
        try {
            $employees = Employee::query()->with('user')->whereNull(Employee::DELETED_AT)->get()->keyBy(Employee::ID);
            $areaMap = Area::query()->whereNull(Area::DELETED_AT)->pluck(Area::NAME, Area::ID)->all();
            $records = Attendance::query()->whereNull(Attendance::DELETED_AT)->orderByDesc(Attendance::ATTENDANCE_DATE)->limit(50)->get();

            $rows = [];
            foreach ($records as $record) {
                $empId = (int) $record->getAttribute(Attendance::EMPLOYEE_ID);
                $emp = $employees->get($empId);
                $userName = $emp?->user ? trim(($emp->user->name ?? '').' '.($emp->user->last_name ?? '')) : '';
                $fullName = $userName !== '' ? $userName : 'Empleado #'.$empId;
                $areaId = $emp !== null ? (int) $emp->getAttribute(Employee::AREA_ID) : 0;
                $lateMinutes = (int) $record->getAttribute(Attendance::LATE_MINUTES);
                $overtime = (float) $record->getAttribute(Attendance::OVERTIME_HOURS);
                $rawStatus = (string) $record->getAttribute(Attendance::STATUS);

                $rows[] = [
                    'id' => (int) $record->getAttribute(Attendance::ID),
                    'initials' => $this->initials($fullName),
                    'name' => $fullName,
                    'area' => (string) ($areaMap[$areaId] ?? 'General'),
                    'entry' => (string) ($record->getAttribute(Attendance::CHECK_IN) ?? '—'),
                    'exit' => (string) ($record->getAttribute(Attendance::CHECK_OUT) ?? '—'),
                    'delay' => $lateMinutes > 0 ? $lateMinutes.' min' : '—',
                    'extra' => $overtime > 0 ? $overtime.' h' : '—',
                    'status' => ucfirst($rawStatus !== '' ? $rawStatus : 'Presente'),
                    'tone' => $lateMinutes > 0 ? 'amber' : 'green',
                ];
            }

            return ['attendances' => $rows];
        } catch (Throwable) {
            return ['attendances' => []];
        }
    }

    private function formatPeriodLabel(string $start, string $end): string
    {
        if ($start === '' || $end === '') {
            return 'Período actual';
        }

        return $start.' — '.$end;
    }

    private function initials(string $name): string
    {
        $parts = array_values(array_filter(explode(' ', trim($name))));
        $first = isset($parts[0]) ? mb_substr($parts[0], 0, 1) : 'U';
        $second = isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '';

        return mb_strtoupper($first.$second);
    }
}
