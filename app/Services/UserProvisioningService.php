<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Generación de correos corporativos automáticos (`primernombre.puesto@empresa.com`),
 * contraseñas seguras y contenido descargable (.txt) con RFC y credenciales de acceso.
 */
class UserProvisioningService
{
    /**
     * Genera un correo corporativo único con formato `primernombre.puesto@empresa.com`.
     */
    public function generateUniqueEmail(string $firstName, string $positionName, string $companyName): string
    {
        [$localPart, $domain] = $this->buildEmailParts($firstName, $positionName, $companyName);
        $candidate = "{$localPart}@{$domain}";

        if (! User::query()->where('email', $candidate)->exists()) {
            return $candidate;
        }

        $counter = 2;
        while (User::query()->where('email', "{$localPart}{$counter}@{$domain}")->exists()) {
            $counter++;
        }

        return "{$localPart}{$counter}@{$domain}";
    }

    /**
     * Construye el correo base `primernombre.puesto@empresa.com` sin consultar la BD.
     */
    public function buildBaseEmail(string $firstName, string $positionName, string $companyName): string
    {
        [$localPart, $domain] = $this->buildEmailParts($firstName, $positionName, $companyName);

        return "{$localPart}@{$domain}";
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function buildEmailParts(string $firstName, string $positionName, string $companyName): array
    {
        $rawFirst = trim($firstName);
        $firstToken = preg_split('/\s+/', $rawFirst)[0] ?? '';
        $firstSlug = $this->alphaNumSlug($firstToken);
        if ($firstSlug === '') {
            $firstSlug = 'usuario';
        }

        $positionSlug = Str::slug(trim($positionName), '-');
        if ($positionSlug === '') {
            $positionSlug = 'colaborador';
        }

        $companyClean = trim($companyName);
        $companyClean = preg_replace('/\.(com|mx|net|org|io|co)(\.mx)?$/i', '', $companyClean) ?? $companyClean;
        $companySlug = $this->alphaNumSlug($companyClean);
        if ($companySlug === '') {
            $companySlug = 'empresa';
        }

        $localPart = Str::limit("{$firstSlug}.{$positionSlug}", 60, '');
        $localPart = trim($localPart, '.-');
        if ($localPart === '') {
            $localPart = 'usuario.colaborador';
        }

        return [$localPart, "{$companySlug}.com"];
    }

    /**
     * Genera una contraseña segura criptográficamente con mayúsculas, minúsculas, números y símbolos.
     */
    public function generateSecurePassword(int $length = 14): string
    {
        $length = max(12, min(32, $length));

        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%&*?';
        $all = $upper.$lower.$digits.$symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        // Fisher-Yates shuffle usando random_int
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Construye el payload y el texto listo para descargar en archivo `.txt`.
     *
     * @return array{
     *   company_name: string,
     *   company_rfc: string,
     *   employee_name: string,
     *   employee_code: string,
     *   position: string,
     *   role: string,
     *   email: string,
     *   password: string,
     *   daily_salary: float|null,
     *   generated_at: string,
     *   filename: string,
     *   txt_content: string
     * }
     */
    public function buildCredentialsPayload(
        string $companyName,
        string $companyRfc,
        string $employeeName,
        string $employeeCode,
        string $positionName,
        string $roleName,
        string $email,
        string $plainPassword,
        ?float $dailySalary = null,
    ): array {
        $tz = app()->bound('config')
            ? (string) config('nexus_ai.report_timezone', 'America/Mexico_City')
            : 'America/Mexico_City';
        $generatedAt = CarbonImmutable::now($tz)->format('Y-m-d H:i:s');
        $fileSlug = Str::slug(trim($employeeName.' '.$positionName), '-') ?: 'usuario';
        $filename = "credenciales-{$fileSlug}.txt";

        $lines = [
            '====================================================',
            '            NEXUS ERP - CREDENCIALES DE ACCESO      ',
            '====================================================',
            '',
            "Empresa:            {$companyName}",
            'RFC de la empresa:  '.strtoupper(trim($companyRfc)),
            "Usuario / Empleado: {$employeeName}",
        ];

        if ($employeeCode !== '') {
            $lines[] = "Clave de empleado:  {$employeeCode}";
        }
        if ($positionName !== '') {
            $lines[] = "Puesto:             {$positionName}";
        }
        if ($roleName !== '') {
            $lines[] = "Rol en sistema:     {$roleName}";
        }
        if ($dailySalary !== null && $dailySalary > 0) {
            $lines[] = 'Salario diario:     $'.number_format($dailySalary, 2).' MXN';
        }

        $lines = [
            ...$lines,
            '',
            '--- DATOS PARA INICIAR SESIÓN ---',
            'RFC Empresa:        '.strtoupper(trim($companyRfc)),
            "Correo electrónico: {$email}",
            "Contraseña segura:  {$plainPassword}",
            '',
            "Generado el:        {$generatedAt}",
            '====================================================',
            'Guarda este archivo en un lugar seguro y cambia tu',
            'contraseña al ingresar por primera vez si lo deseas.',
            '',
        ];

        return [
            'company_name' => $companyName,
            'company_rfc' => strtoupper(trim($companyRfc)),
            'employee_name' => $employeeName,
            'employee_code' => $employeeCode,
            'position' => $positionName,
            'role' => $roleName,
            'email' => $email,
            'password' => $plainPassword,
            'daily_salary' => $dailySalary,
            'generated_at' => $generatedAt,
            'filename' => $filename,
            'txt_content' => implode("\n", $lines),
        ];
    }

    private function alphaNumSlug(string $value): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($value)));

        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }
}
