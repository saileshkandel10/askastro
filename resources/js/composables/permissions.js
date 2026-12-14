import { usePage } from '@inertiajs/vue3';

/**
 * Frontend permission mirror for nav/buttons only — every route is also
 * enforced server-side by permission middleware. Super admin bypasses.
 */
export function usePermissions() {
    const page = usePage();
    const user = () => page.props.auth?.user ?? null;
    const can = (permission) => {
        const u = user();
        if (!u) return false;
        if ((u.roles ?? []).includes('super_admin')) return true;
        return (u.permissions ?? []).includes(permission);
    };
    const hasRole = (role) => (user()?.roles ?? []).includes(role);
    return { can, hasRole, user };
}
