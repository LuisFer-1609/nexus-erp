<?php

namespace App\Http\Controllers\preNomina;

use App\Http\Controllers\Controller;
use App\Models\Nexus\Attendance;
use App\Models\Nexus\Employee;
use App\Models\Nexus\WorkSchedule;
use App\Models\User;
use App\Services\AttendanceCalculator;
use App\Services\AttendanceDay;
use App\Services\EmployeeService;
use App\Services\PreNominaService;
use App\Support\ActiveCompany;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class PreNominaController extends Controller
{
    public function __construct(
        private readonly PreNominaService $preNominaService,
        private readonly EmployeeService $employeeService,
    ) {}

    public function empleados(Request $request): Response
    {
        [$companyId] = $this->actor($request);

        return Inertia::render(
            'preNomina/Empleados',
            $this->employeeService->listPageData($companyId),
        );
    }

    public function storeEmpleado(Request $request): RedirectResponse
    {
        [$companyId, $actorId] = $this->actor($request);
        $result = $this->employeeService->createWithOptionalAccount($companyId, $actorId, $request->all());
        $this->preNominaService->syncCompanyOpenPeriods($companyId);

        if ($result['credentials'] !== null) {
            Inertia::flash('generatedCredentials', $result['credentials']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result['credentials'] !== null
                ? 'Empleado registrado y cuenta de acceso creada. Se generó el archivo .txt con sus credenciales.'
                : 'Empleado registrado correctamente.',
        ]);

        return back();
    }

    public function updateEmpleado(Request $request, Employee $employee): RedirectResponse
    {
        [$companyId, $actorId] = $this->actor($request);
        $result = $this->employeeService->updateWithOptionalAccount($companyId, $actorId, $employee, $request->all());
        $this->preNominaService->syncCompanyOpenPeriods($companyId);

        if ($result['credentials'] !== null) {
            Inertia::flash('generatedCredentials', $result['credentials']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result['credentials'] !== null
                ? 'Datos del empleado actualizados y cuenta de acceso generada.'
                : 'Datos del empleado actualizados.',
        ]);

        return back();
    }

    public function destroyEmpleado(Request $request, Employee $employee): RedirectResponse
    {
        [$companyId, $actorId] = $this->actor($request);
        $this->employeeService->delete($companyId, $actorId, $employee);
        $this->preNominaService->syncCompanyOpenPeriods($companyId);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Empleado dado de baja correctamente.',
        ]);

        return back();
    }

    public function descargarPlantillaCsv(): HttpResponse
    {
        return response($this->employeeService->csvTemplate(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_empleados_nexuserp.csv"',
        ]);
    }

    public function previewEmpleadosCsv(Request $request): JsonResponse
    {
        [$companyId] = $this->actor($request);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [
            'file.required' => 'Selecciona un archivo CSV.',
            'file.mimes' => 'El archivo debe ser formato CSV (.csv o .txt).',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        return response()->json($this->employeeService->previewCsv($companyId, $file));
    }

    public function confirmarEmpleadosCsv(Request $request): RedirectResponse
    {
        [$companyId, $actorId] = $this->actor($request);

        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*' => ['required', 'array'],
        ], [
            'rows.required' => 'No hay filas válidas para importar.',
            'rows.min' => 'Debe haber al menos un registro válido para importar.',
        ]);

        /** @var list<array<string, mixed>> $rows */
        $rows = $validated['rows'];
        $result = $this->employeeService->importConfirmedRows($companyId, $actorId, $rows);
        if ($result['imported'] > 0) {
            $this->preNominaService->syncCompanyOpenPeriods($companyId);
        }

        $message = $result['skipped'] > 0
            ? "Se importaron {$result['imported']} empleado(s); {$result['skipped']} se omitieron por error."
            : "Se importaron {$result['imported']} empleado(s) correctamente.";

        Inertia::flash('toast', [
            'type' => $result['imported'] > 0 ? 'success' : 'warning',
            'message' => $message,
        ]);

        return back();
    }

    public function asistencias(Request $request): Response
    {
        [$companyId] = $this->actor($request);
        $ofCompany = fn ($query) => $query->where('company_id', $companyId);
        $date = $request->string('date')->toString()
            ?: (Attendance::query()->whereHas('employee.user', $ofCompany)->max('attendance_date')
                ?? now((string) config('nexus_ai.report_timezone'))->toDateString());
        $day = Carbon::parse($date)->dayOfWeekIso;
        $employeeId = $request->integer('employee_id') ?: null;
        $employees = Employee::query()->with(['user', 'workSchedules'])->whereHas('user', $ofCompany)->where('status', 'activo')->orderBy('code')->get();
        $attendances = Attendance::query()->with(['employee.user', 'employee.workSchedules'])->whereHas('employee.user', $ofCompany)->whereDate('attendance_date', $date)->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))->get()
            // Lo más reciente primero: el empleado que acaba de checar y, dentro de él, su último registro.
            ->groupBy('employee_id')->sortByDesc(fn ($records) => $records->max('id'))
            ->flatMap(fn ($records) => $records->sortByDesc(fn (Attendance $record) => [$record->check_in, $record->id])->values())
            ->map(fn (Attendance $record) => $this->attendanceRow($record, $day))->values();

        return Inertia::render('preNomina/Asistencias', ['employees' => $employees->map(fn (Employee $employee) => $this->employeeRow($employee))->values(), 'attendances' => $attendances, 'filters' => ['date' => $date, 'employee_id' => $employeeId]]);
    }

    public function updateSchedule(Request $request, Employee $employee, WorkSchedule $workSchedule): RedirectResponse
    {
        $this->ensureOwnEmployee($request, $employee);
        abort_unless($workSchedule->employee_id === $employee->id, 404);
        $validated = $request->validate(['day_of_week' => ['required', 'integer', 'between:1,7'], 'start_time' => ['nullable', 'date_format:H:i'], 'end_time' => ['nullable', 'date_format:H:i'], 'is_day_off' => ['required', 'boolean']]);
        if (! $validated['is_day_off']) {
            Validator::make($validated, ['start_time' => ['required'], 'end_time' => ['required', 'after:start_time']])->validate();
        }
        $workSchedule->update(['weekday' => $validated['day_of_week'], 'check_in_time' => $validated['is_day_off'] ? null : $validated['start_time'], 'check_out_time' => $validated['is_day_off'] ? null : $validated['end_time'], 'is_rest_day' => $validated['is_day_off']]);

        return to_route('pre-nomina.asistencias')->with('success', 'Horario actualizado correctamente.');
    }

    public function attendanceDetail(Request $request, Attendance $attendance): Response
    {
        $this->ensureOwnEmployee($request, $attendance->employee);
        $attendance->load(['employee.user', 'employee.workSchedules']);

        return Inertia::render('preNomina/AsistenciaDetalle', ['attendance' => $this->attendanceDetailRow($attendance)]);
    }

    public function updateAttendance(Request $request, Attendance $attendance, AttendanceCalculator $calculator, AttendanceDay $day): RedirectResponse
    {
        $this->ensureOwnEmployee($request, $attendance->employee);
        $validated = $request->validate(['check_in' => ['nullable', 'date_format:H:i'], 'check_out' => ['nullable', 'date_format:H:i']]);
        Validator::make($validated, ['check_out' => ['nullable', 'different:check_in']])->validate();
        $attendance->load(['employee.workSchedules']);
        $schedule = $attendance->employee->workSchedules->firstWhere('weekday', $attendance->attendance_date->dayOfWeekIso);
        abort_unless($schedule !== null, 422, 'No existe un horario para este día.');
        $checkIn = $validated['check_in'] ?? null;
        $checkOut = $validated['check_out'] ?? null;
        $attendance->update([
            ...$calculator->calculate($schedule, $checkIn, $checkOut),
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'expected_check_in' => $schedule->check_in_time,
            'expected_check_out' => $schedule->check_out_time,
        ]);
        // Corregir un registro puede cambiar cuál es el primero o el último del día.
        $date = $attendance->attendance_date->toDateString();
        $day->recalculate($attendance->employee_id, $date, $schedule);
        $this->preNominaService->syncEmployeeDate($attendance->employee_id, $date);

        return to_route('pre-nomina.asistencias.show', $attendance)->with('success', 'Corrección guardada correctamente.');
    }

    public function index(Request $request): Response
    {
        $rawPeriod = $request->query('period');
        $periodId = is_string($rawPeriod) && $rawPeriod !== '' ? $rawPeriod : null;

        $rawFreq = $request->query('frequency');
        $frequency = is_string($rawFreq) && $rawFreq !== '' ? $rawFreq : null;

        return Inertia::render(
            'preNomina/PreNomina',
            $this->preNominaService->getPayrollData($this->actor($request)[0], $periodId, $frequency),
        );
    }

    public function guardarAjuste(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payrollId' => 'required|integer',
            'days' => 'nullable|integer|min:0|max:365',
            'delays' => 'nullable|integer|min:0',
            'absences' => 'nullable|integer|min:0',
            'extra' => 'nullable|numeric|min:0',
            'perceptions' => 'nullable|numeric|min:0',
            'deductions' => 'nullable|numeric|min:0',
            'net' => 'nullable|numeric|min:0',
            'bonus' => 'nullable|numeric|min:0',
            'customDeductions' => 'nullable|numeric|min:0',
            'adjustmentReason' => 'nullable|string|max:255',
            'status' => 'nullable|string|in:Correcto,Revisar,Pendiente',
        ]);

        [$companyId] = $this->actor($request);
        abort_unless($this->preNominaService->ownsPayroll($companyId, (int) $validated['payrollId']), 404);
        $saved = $this->preNominaService->saveAdjustment($companyId, (int) $validated['payrollId'], $validated);

        Inertia::flash('toast', [
            'type' => $saved ? 'success' : 'warning',
            'message' => $saved
                ? 'Ajuste manual guardado en la base de datos.'
                : 'No se pudo guardar el ajuste manual (verifica que el período no esté Cerrado).',
        ]);

        return back();
    }

    public function recalcular(Request $request): RedirectResponse
    {
        $periodId = (int) $request->input('periodId');
        $ok = false;
        if ($periodId > 0) {
            abort_unless($this->preNominaService->ownsPeriod($this->actor($request)[0], $periodId), 404);
            $ok = $this->preNominaService->recalculatePeriod($periodId);
        }

        Inertia::flash('toast', [
            'type' => $ok ? 'success' : 'warning',
            'message' => $ok
                ? 'Pre-nómina recalculada con asistencias y checadas registradas.'
                : 'No se pudo recalcular el período (verifica que no esté cerrado).',
        ]);

        return back();
    }

    public function crearPeriodo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string',
            'frequency' => 'required|string',
            'frequencyId' => 'nullable|integer',
            'startDate' => 'required|date',
            'endDate' => 'required|date|after_or_equal:startDate',
            'paymentDate' => 'nullable|date',
            'type' => 'nullable|string',
        ]);

        [$companyId] = $this->actor($request);
        $result = $this->preNominaService->createPeriodDetailed($companyId, $validated);

        if ($result['periodId'] === null || $result['status'] === 'error') {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No se pudo crear el período de pre-nómina. Verifica las fechas y la periodicidad.',
            ]);

            return back();
        }

        $freqLabel = $result['frequencyName'] !== '' ? $result['frequencyName'] : $validated['frequency'];
        $count = $result['employeeCount'];

        if ($result['status'] === 'closed') {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => "El período {$freqLabel} con esa fecha de inicio ya existe y está Cerrado; no se puede modificar.",
            ]);
        } elseif ($count === 0) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => "Período {$freqLabel} guardado, pero no hay empleados activos asignados a esta periodicidad. Asigna empleados y presiona Recalcular.",
            ]);
        } elseif ($result['status'] === 'updated') {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => "Período {$freqLabel} existente actualizado y recalculado ({$count} colaborador(es)).",
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => "Período {$freqLabel} creado y calculado con {$count} colaborador(es).",
            ]);
        }

        return redirect()->route('pre-nomina.index', [
            'period' => $result['periodId'],
            'frequency' => $validated['frequencyId'] ?? 'todas',
        ]);
    }

    public function eliminarPeriodo(Request $request, int $period): RedirectResponse
    {
        [$companyId] = $this->actor($request);
        abort_unless($this->preNominaService->ownsPeriod($companyId, $period), 404);

        $result = $this->preNominaService->deleteDraftPeriod($companyId, $period);

        Inertia::flash('toast', [
            'type' => $result['deleted'] ? 'success' : 'warning',
            'message' => $result['message'],
        ]);

        return redirect()->route('pre-nomina.index');
    }

    public function cambiarEstado(Request $request): RedirectResponse
    {
        $periodId = (int) $request->input('periodId');
        $status = (string) $request->input('status', 'Borrador');

        abort_unless($this->preNominaService->ownsPeriod($this->actor($request)[0], $periodId), 404);
        $saved = $this->preNominaService->updatePeriodStatus($periodId, $status);

        Inertia::flash('toast', [
            'type' => $saved ? 'success' : 'error',
            'message' => $saved
                ? "Estado del período actualizado a {$status}."
                : 'No se pudo actualizar el estado del período.',
        ]);

        return back();
    }

    public function aprobarMasivo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payrollIds' => 'required|array|min:1',
            'payrollIds.*' => 'integer',
            'action' => 'nullable|string|in:approve,bonus',
            'bonusAmount' => 'nullable|numeric|min:1',
        ]);

        [$companyId] = $this->actor($request);
        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', $validated['payrollIds']));
        $action = (string) ($validated['action'] ?? 'approve');

        if ($action === 'bonus') {
            $bonus = (float) ($validated['bonusAmount'] ?? 500);
            $count = $this->preNominaService->bulkBonus($companyId, $ids, $bonus);
            $message = $count > 0
                ? 'Se aplicó bono de $'.number_format($bonus, 0)." MXN a {$count} colaborador(es) en la base de datos."
                : 'No se pudo aplicar el bono (verifica que el período no esté Cerrado).';
        } else {
            $count = $this->preNominaService->bulkApprove($companyId, $ids);
            $message = $count > 0
                ? "{$count} colaborador(es) aprobado(s) en la base de datos."
                : 'No se pudo aprobar (verifica que el período no esté Cerrado).';
        }

        Inertia::flash('toast', [
            'type' => $count > 0 ? 'success' : 'warning',
            'message' => $message,
        ]);

        return back();
    }

    /** @return array<string, mixed> */
    private function employeeRow(Employee $employee): array
    {
        return ['id' => $employee->id, 'employee_number' => $employee->code, 'first_name' => $employee->user->name, 'last_name' => $employee->user->last_name ?? '', 'work_schedules' => $employee->workSchedules->map(fn (WorkSchedule $schedule) => ['id' => $schedule->id, 'day_of_week' => $schedule->weekday, 'start_time' => $schedule->check_in_time, 'end_time' => $schedule->check_out_time, 'is_day_off' => (bool) $schedule->is_rest_day])->values()];
    }

    /** @return array<string, mixed> */
    private function attendanceRow(Attendance $record, int $day): array
    {
        $schedule = $record->employee->workSchedules->firstWhere('weekday', $day);

        return ['id' => $record->id, 'employee_id' => $record->employee_id, 'employee' => trim($record->employee->user->name.' '.($record->employee->user->last_name ?? '')), 'date' => $record->attendance_date->toDateString(), 'checkIn' => $record->check_in ? $record->check_in : null, 'checkOut' => $record->check_out ? $record->check_out : null, 'scheduleStart' => $schedule?->check_in_time ? substr($schedule->check_in_time, 0, 5) : null, 'scheduleEnd' => $schedule?->check_out_time ? substr($schedule->check_out_time, 0, 5) : null, 'delayMinutes' => (int) $record->late_minutes, 'overtimeMinutes' => (int) round(((float) $record->overtime_hours) * 60), 'earlyLeaveMinutes' => $record->early_leave_minutes, 'workedSeconds' => $record->worked_seconds, 'status' => Attendance::statusLabel($record->status)];
    }

    /** @return array<string, mixed> */
    private function attendanceDetailRow(Attendance $record): array
    {
        $schedule = $record->employee->workSchedules->firstWhere('weekday', $record->attendance_date->dayOfWeekIso);

        return ['id' => $record->id, 'date' => $record->attendance_date->toDateString(), 'employee' => trim($record->employee->user->name.' '.($record->employee->user->last_name ?? '')), 'employeeNumber' => $record->employee->code, 'checkIn' => $record->check_in ? substr($record->check_in, 0, 5) : null, 'checkOut' => $record->check_out ? substr($record->check_out, 0, 5) : null, 'delayMinutes' => (int) $record->late_minutes, 'overtimeMinutes' => (int) round(((float) $record->overtime_hours) * 60), 'earlyLeaveMinutes' => $record->early_leave_minutes, 'workedSeconds' => $record->worked_seconds, 'status' => Attendance::statusLabel($record->status), 'isManual' => false, 'scheduleStart' => $schedule?->check_in_time ? substr($schedule->check_in_time, 0, 5) : null, 'scheduleEnd' => $schedule?->check_out_time ? substr($schedule->check_out_time, 0, 5) : null, 'isDayOff' => (bool) $schedule?->is_rest_day];
    }

    /** El empleado debe ser de la empresa del usuario; si no, se responde como si no existiera. */
    private function ensureOwnEmployee(Request $request, Employee $employee): void
    {
        abort_unless((int) $employee->user->company_id === $this->actor($request)[0], 404);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function actor(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && ActiveCompany::of($user) !== null, 403, 'Tu cuenta no tiene una empresa asignada.');

        return [(int) ActiveCompany::of($user), (int) $user->id];
    }
}
