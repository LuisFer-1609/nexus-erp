export type GeneratedCredentials = {
    company_name: string;
    company_rfc: string;
    employee_name: string;
    employee_code: string;
    position: string;
    role: string;
    email: string;
    password: string;
    daily_salary: number | null;
    generated_at: string;
    filename: string;
    txt_content: string;
};

const stripAccents = (value: string): string =>
    value.normalize('NFD').replace(/[\u0300-\u036f]/g, '');

const alphaNumSlug = (value: string): string =>
    stripAccents(value.trim().toLowerCase()).replace(/[^a-z0-9]+/g, '');

const hyphenSlug = (value: string): string =>
    stripAccents(value.trim().toLowerCase())
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

/**
 * Genera una vista previa del correo corporativo `primernombre.puesto@empresa.com`
 * usando la misma normalización que `UserProvisioningService` en el backend.
 */
export function buildAutoCompanyEmail(
    firstName: string,
    positionName: string,
    companyName: string,
): string {
    const firstToken = firstName.trim().split(/\s+/)[0] ?? '';
    const firstSlug = alphaNumSlug(firstToken) || 'usuario';
    const positionSlug = hyphenSlug(positionName) || 'colaborador';

    const cleanedCompany = companyName
        .trim()
        .replace(/\.(com|mx|net|org|io|co)(\.mx)?$/i, '');
    const companySlug = alphaNumSlug(cleanedCompany) || 'empresa';

    const localPart = `${firstSlug}.${positionSlug}`
        .slice(0, 60)
        .replace(/^[.-]+|[.-]+$/g, '');

    return `${localPart || 'usuario.colaborador'}@${companySlug}.com`;
}

/**
 * Descarga un archivo `.txt` UTF-8 con las credenciales generadas (empresa, RFC, correo y contraseña).
 */
export function downloadCredentialsTxt(credentials: GeneratedCredentials): void {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    const blob = new Blob([credentials.txt_content], {
        type: 'text/plain;charset=utf-8',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = credentials.filename || 'credenciales-nexuserp.txt';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
