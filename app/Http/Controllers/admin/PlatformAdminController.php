<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PlatformAdminController extends Controller
{
    public function index(): Response
    {
        $employees = DB::table('employees as e')
            ->join('users as eu', 'eu.id', '=', 'e.id_user')
            ->leftJoin('positions as p', 'p.id', '=', 'e.position_id')
            ->leftJoin('auth_users as au', 'au.employee_id', '=', 'e.id')
            ->whereNull('e.deleted_at')
            ->where('e.status', 'activo')
            ->select(
                'e.id',
                'eu.company_id',
                'e.code',
                'eu.name as first_name',
                'eu.last_name',
                'p.name as position_name',
                'e.daily_salary',
                'au.id as linked_user_id',
            )
            ->orderBy('eu.name')
            ->orderBy('eu.last_name')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'company_id' => (int) $row->company_id,
                'code' => (string) ($row->code ?? ''),
                'first_name' => (string) ($row->first_name ?? ''),
                'last_name' => (string) ($row->last_name ?? ''),
                'name' => trim(((string) ($row->first_name ?? '')).' '.((string) ($row->last_name ?? ''))),
                'position_name' => (string) ($row->position_name ?? ''),
                'daily_salary' => is_numeric($row->daily_salary) ? round((float) $row->daily_salary, 2) : 500.0,
                'linked_user_id' => $row->linked_user_id !== null ? (int) $row->linked_user_id : null,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/Index', [
            'companies' => DB::table('companies')->select('id', 'name', 'rfc', 'is_active')->orderBy('name')->get(),
            'roles' => DB::table('roles')->select('id', 'name')->orderBy('name')->get(),
            'employees' => $employees,
            'users' => DB::table('auth_users as u')
                ->leftJoin('companies as c', 'c.id', '=', 'u.company_id')
                ->leftJoin('roles as r', 'r.id', '=', 'u.role_id')
                ->leftJoin('employees as e', 'e.id', '=', 'u.employee_id')
                ->leftJoin('users as eu', 'eu.id', '=', 'e.id_user')
                ->where('u.is_platform_admin', false)
                ->select(
                    'u.id',
                    'u.name',
                    'u.email',
                    'u.company_id',
                    'u.role_id',
                    'u.employee_id',
                    'u.password_set_at',
                    'c.name as company_name',
                    'r.name as role_name',
                    'e.code as employee_code',
                    'eu.name as employee_first_name',
                    'eu.last_name as employee_last_name',
                )
                ->orderBy('u.name')
                ->get()
                ->map(static fn (object $row): array => [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                    'email' => (string) $row->email,
                    'company_id' => (int) $row->company_id,
                    'role_id' => (int) $row->role_id,
                    'employee_id' => $row->employee_id !== null ? (int) $row->employee_id : null,
                    'employee_label' => $row->employee_id !== null
                        ? trim(((string) ($row->employee_code ? $row->employee_code.' — ' : '')).trim(((string) ($row->employee_first_name ?? '')).' '.((string) ($row->employee_last_name ?? ''))))
                        : null,
                    'company_name' => (string) ($row->company_name ?? ''),
                    'role_name' => (string) ($row->role_name ?? ''),
                    'password_set_at' => $row->password_set_at,
                ])
                ->values()
                ->all(),
        ]);
    }
}
