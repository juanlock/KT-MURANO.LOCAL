import { defineStore } from 'pinia';
import { MENU, resolveTarget } from '../config/menu';
import { isEntryEnabled, ALL_MODULES_ON } from '../config/modules';

/** A menu `to` ('/app/hospital/reports') -> its SPA path ('/hospital/reports'), or null. */
export const spaPathOf = to => {
    const r = resolveTarget(to);
    return r && r.type === 'next' ? r.path : null;
};
import { applyMenuOrder } from '../lib/menuOrder';
import { buildTopLevelMenu, hasNestedPositions } from '../lib/menuTree';
import { markSuperAdminOnly } from '../lib/superAdminMenu';
import { useAuthStore } from './auth';
import { NOT_IN_CLINIC } from '../pages/hospital/hospitalNav';
import http from '../lib/http';
import { i18n, looseTranslation, t } from '../i18n';

/**
 * The navigation actually rendered by the sidebars: the default MENU arranged
 * per the admin-saved order (Settings → Sidebar Menu). The saved order arrives
 * with get_user_auth (auth.user.sidebar_menu_order), so this recomputes both at
 * boot and live when the manager saves a new arrangement.
 */
export const useMenuStore = defineStore('menu', {
    state: () => ({
        // Admin-saved TOP-LEVEL layout from `menu_positions` (Billing-style
        // "Manage Menus", ported backend-only so far -- no editor screen
        // exists in Murano yet). Null until loadPositions() resolves; stays
        // an empty array if nothing has ever been saved there, in which case
        // the `menu` getter below behaves exactly as before this was added.
        positions: null,
    }),
    actions: {
        async loadPositions() {
            try {
                this.positions = await http.get('menu-positions');
            } catch (e) {
                this.positions = null; // fall back to the default+per-user layout
            }
        },
    },
    getters: {
        menu(state) {
            const auth = useAuthStore();
            const order = auth.user && auth.user.sidebar_menu_order;

            // Only the top level is DB-driven (see menuTree.js) -- each
            // entry's own `children` are whatever menu.js/applyMenuOrder
            // below decide, untouched by menu_positions.
            let arranged = Array.isArray(state.positions) && state.positions.length
                ? buildTopLevelMenu(state.positions)
                : MENU;

            // Once menu_positions covers anything below the top level (the
            // first full-tree save from the nested Manage Menus editor), it
            // alone decides structure/order at every level -- applyMenuOrder
            // only knows about static config/menu.js entries and would
            // silently drop any custom sub-item it doesn't recognize.
            if (!hasNestedPositions(state.positions) && Array.isArray(order) && order.length) {
                try {
                    arranged = applyMenuOrder(order, arranged);
                } catch (e) {
                    // A malformed saved order must never take the navigation down.
                }
            }
            // Drop entries whose module the admin switched off (Settings →
            // Modules). Applied at every level: connector entries (WooCommerce,
            // Shopify, Salla…) live nested under the Ecommerce Platforms /
            // Integrations sections but keep a `key` matching config/modules.js.
            // Entries without a key are never toggleable and always pass.
            // `requiresSetting` names an auth-store boolean getter (e.g.
            // customerLoyaltyEnabled) -- the entry is dropped while it's off.
            // Also by the page an item opens (Hospital Reports under Reports,
            // or an item moved into another group): isEntryEnabled.
            // The SuperAdmin with a company picked: that company's modules, as its admin
            // sees them (2026-11-02); with AdminSystem / nothing picked, every module.
            const flags = auth.user && (auth.superSeesAllModules ? ALL_MODULES_ON : auth.user.module_flags);
            // Sector lock (transport/b2b): '*' lets the SuperAdmin at AdminSystem see all;
            // otherwise the acting company's business type decides.
            const bt = auth.superSeesAllModules ? '*' : (auth.user && auth.user.business_type);
            // A company whose type has its own dashboard (hospital, school, real
            // estate -- 2026-10-20): no general Dashboard item.
            const ownDashboard = !!(auth.user && auth.user.own_dashboard);
            // A specialist clinic (2026-10-26): no hospital-only screens (wards, ER, surgery...).
            const clinic = auth.user?.business_type === 'health_specialist';
            const dropDisabled = entries => entries
                .filter(entry => !(ownDashboard && (entry.key === 'dashboard' || entry.to === '/app/dashboard')))
                .filter(entry => !(clinic && entry.to && NOT_IN_CLINIC.includes(spaPathOf(entry.to))))
                .filter(entry => isEntryEnabled(flags, entry, spaPathOf, bt))
                .filter(entry => !entry.requiresSetting || auth[entry.requiresSetting] !== false)
                .map(entry => (entry.children
                    ? { ...entry, children: dropDisabled(entry.children) }
                    : entry));
            // Items marked "Solo SuperAdmin" in Manage Menu (2026-11-23): superAdminOnly, so only the SuperAdmin sees them.
            // The SuperAdmin group in alphabetical order, by the label shown in the user's language (user, 2026-12-11);
            // whatever order a company's saved menu has. i18n.global.locale is read so a language switch re-sorts.
            void i18n.global.locale.value;
            const shown = e => String((e.raw ? looseTranslation(String(e.label ?? '')) : null) ?? t(e.label, e.label) ?? e.label ?? '');
            const sortSuper = entries => entries.map(e => (e.key === 'superadmin' && e.children
                ? { ...e, children: [...e.children].sort((a, b) => shown(a).localeCompare(shown(b), undefined, { sensitivity: 'base' })) }
                : e));
            return markSuperAdminOnly(sortSuper(dropDisabled(arranged)), auth.user?.superadmin_only_menu);
        },
    },
});
