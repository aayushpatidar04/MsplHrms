export type Column = { name: string; label: string; type: string; options?: string[]; table?: string; required?: boolean; default?: string; max?: number };
export type Meta = { key: string; label: string; module: string; workflow: string | null; columns: Column[]; filters: Column[]; can: { create: boolean; export: boolean; import: boolean } };
export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number; from: number | null; to: number | null; links: { url: string | null; label: string; active: boolean }[] };
export type Row = Record<string, any> & { id: number };
export type Proof = { name: string; url: string };
export type KpiEntry = { id: number; value: string; status: string; note: string | null; seen: boolean; proof: Proof[] };
export type KpiLine = { id: number; parameter: string; unit: string | null; target: string | null; weightage: string; achieved_value: string; achieved_text: string | null; achievement_percent: string; score: string; entries: Record<string, KpiEntry> };
export type KpiSheet = { id: number; month: string; total_score: string; rating: string; legacy_rating: string | null; status: string; source: string; employee: { id: number; name: string }; template: string; lines: KpiLine[] };
export type Shared = {
    auth: { id: number; name: string; email: string; employee_id: number | null; permissions: string[]; roles: string[] };
    counts: { notifications: number; approvals: number };
    nav: { key: string; label: string; module: string }[];
    units: null | { companies: Unit[]; branches: Unit[]; departments: Unit[]; selected: { company_id?: number; branch_id?: number; department_id?: number } };
    flash: { success?: string; error?: string };
    errors: Record<string, string>;
    [key: string]: unknown;
};
export type Unit = { id: number; name: string };
