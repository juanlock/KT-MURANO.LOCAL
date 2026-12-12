<template>
  <a-layout style="min-height: 100vh">
    <!-- ================= Sider ================= -->
    <!-- trigger:null — the topbar hamburger is the only collapse control,
         as in the legacy layout; Ant's built-in bottom trigger would double up. -->
    <!-- Sidebar layout is chosen in the customizer. Only the "dark" layout is
         forced dark (with a right border); the rest follow the app theme. -->
    <!-- Backdrop behind the off-canvas sidebar on mobile. -->
    <div v-if="isMobile && mobileOpen" class="sidebar-backdrop" @click="mobileOpen = false"></div>

    <!-- Not mounted at all while the menu is in the top bar (2026-12-02): hidden but alive, its collapsed menu opened the
         current page's groups as dark popups at the bottom of the page. -->
    <a-layout-sider
      v-if="!topNav"
      v-show="!menuHidden && !bare"
      :collapsed="effectiveCollapsed"
      collapsible
      :trigger="null"
      :width="siderWidth"
      :collapsed-width="collapsedWidth"
      :theme="siderTheme"
      class="sider"
      :class="{
        'sider--dark': siderTheme === 'dark',
        'sidebar-right-border': ui.sidebarLayout === 'dark',
        'sider--mobile': isMobile,
        'sider--mobile-open': isMobile && mobileOpen,
      }"
    >
      <!-- Real branding from settings, like the legacy sidebar: uploaded logo
           or a company-initial placeholder, plus the company name (hidden when
           the admin set hide_site_name). Clicking returns to the dashboard. -->
      <div class="brand" :class="{ 'brand--collapsed': effectiveCollapsed }" @click="goHome">
        <template v-if="auth.showSidebarLogo">
          <img v-if="auth.logoUrl" :src="auth.logoUrl" alt="logo" class="brand-logo" :style="logoStyle" />
          <span v-else class="brand-initial">{{ auth.brandInitial }}</span>
        </template>
        <span v-if="!effectiveCollapsed && auth.companyName" class="brand-name">{{ auth.companyName }}</span>
      </div>
      <!-- The pin moved to the top bar, beside the hamburger (2026-11-21: here it sat on the logo and could not be seen). -->
      <!-- Filter the menu by typing -- hidden in the collapsed icon rail
           (no room for a text box there). Lives in the ui store so every
           sidebar variant can read it. -->
      <div v-if="!effectiveCollapsed" class="sidebar-search">
        <a-input
          v-model:value="ui.menuSearchQuery"
          :placeholder="tf('Search_Menu', 'Search menu')"
          allow-clear
          size="small"
        >
          <template #prefix><SearchOutlined /></template>
        </a-input>
      </div>
      <!-- Navigation style: two-pane rail + submenu panel (large), flat
           sectioned list with no submenus (flat), or the Ant inline accordion
           (default and dark, which differ only in theme). -->
      <SidebarLarge
        v-if="ui.sidebarLayout === 'large'"
        :theme="siderTheme" :collapsed="effectiveCollapsed"
      />
      <SidebarFlat
        v-else-if="ui.sidebarLayout === 'flat'"
        :theme="siderTheme" :collapsed="effectiveCollapsed"
      />
      <SidebarMenu v-else :theme="siderTheme" :collapsed="effectiveCollapsed" />
    </a-layout-sider>

    <a-layout>
      <!-- ================= Header ================= -->
      <!-- Menu in the bar: the bar takes the company's colour, so it reads as the menu now (user's rule, 2026-11-10). -->
      <a-layout-header v-if="!bare" class="topbar" :class="{ 'topbar--dark': ui.dark && !topNav, 'topbar--nav': topNav }" :style="topNav ? { background: ui.primaryColor } : null">
        <AppTopbar
          :collapsed="collapsed"
          :show-brand="menuHidden || effectiveCollapsed || (isMobile && !mobileOpen)"
          :top-nav="topNav"
          @toggle-sidebar="onToggleSidebar"
          @logout="logout"
        />
      </a-layout-header>

      <!-- ================= Content ================= -->
      <a-layout-content class="content" :class="{ 'content--bare': bare }">
        <!-- Loader over the content only (sidebar + header stay put) while a
             route's chunk/guard resolves. Opaque so the previous page is hidden
             — only the spinner shows — until the new one is ready. -->
        <div v-if="navLoading" class="content-loader" :style="{ background: ui.dark ? '#141414' : '#f5f5f5' }">
          <a-spin size="large" />
        </div>
        <!-- Keyed by path: pages resolve their endpoint/filters at setup, so
             sibling routes sharing a component (the payment reports) must
             remount rather than reuse the previous one's state. -->
        <!-- Hospital company: the role's forms as buttons on every hospital screen (2026-10-25). -->
        <HospitalQuickNav v-if="isHospital && ($route.path.startsWith('/hospital') || menuHidden)" />
        <router-view :key="$route.path" />
      </a-layout-content>

      <!-- Single-line footer: the admin's custom text (settings → General),
           falling back to the default copyright line. Version pinned top-right. -->
      <a-layout-footer v-if="!bare" class="footer">
        <!-- Only KcolTech's version (kt_logs); the original vendor's 5.8 is no longer shown (2026-11-10). -->
        <span v-if="auth.ktLogVersion" class="footer-version">Murano {{ auth.ktLogVersion }}</span>
        <template v-if="auth.footerText">{{ auth.footerText }}</template>
        <template v-else>© {{ year }} {{ auth.developedBy }}. {{ tf('All_rights_reserved', 'All rights reserved') }}.</template>
      </a-layout-footer>
    </a-layout>

    <!-- Theme customizer (left drawer + floating handle), like legacy. -->
    <Customizer v-if="!bare" />
    <!-- IT Admin's frame modal (2026-12-12): only in the top window. -->
    <FrameModal v-if="route.query.embed !== '1'" />
  </a-layout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SidebarMenu from '../components/SidebarMenu.vue';
import SidebarLarge from '../components/SidebarLarge.vue';
import SidebarFlat from '../components/SidebarFlat.vue';
import AppTopbar from '../components/AppTopbar.vue';
import { SearchOutlined, PushpinOutlined, PushpinFilled } from '@ant-design/icons-vue';
import Customizer from '../components/Customizer.vue';
import FrameModal from '../pages/itadmin/components/FrameModal.vue';
import HospitalQuickNav from '../pages/hospital/HospitalQuickNav.vue';
import { useUiStore } from '../stores/ui';
import { useAuthStore } from '../stores/auth';
import { t as tf } from '../i18n';
import { navLoading } from '../lib/progress';
import { startIdleLogout } from '../lib/idleLogout';
import { message } from 'ant-design-vue';
import http from '../lib/http';
import { markStartPageOpened } from '../lib/startPage';

const ui = useUiStore();
const auth = useAuthStore();
const route = useRoute();
// A screen alone, without the menu, top bar or footer (2026-12-01: Julio's phone board -- only the boards there).
// ?embed=1 (2026-12-12, IT Admin's frame modal as in HTD-IT): the page alone, inside the modal's iframe.
const bare = computed(() => !!route.meta?.bare || route.query.embed === '1');
const router = useRouter();

// Sidebar layout lives in the ui store so the customizer and the topbar
// hamburger drive the same state and it persists. Writable so Ant's own
// v-model:collapsed (e.g. keyboard) stays consistent.
const collapsed = computed({
  get: () => ui.sidebarCollapsed,
  set: v => ui.setSidebarCollapsed(v),
});

// ---- Responsive: below 992px the sidebar becomes an off-canvas overlay ----
const isMobile = ref(false);
const mobileOpen = ref(false);
let mq = null;
function syncMq(e) {
  isMobile.value = e.matches;
  if (!e.matches) mobileOpen.value = false; // leaving mobile: close the drawer
}

// On mobile the sidebar is always full-width (never the icon rail); the
// hamburger controls visibility (mobileOpen) instead of collapse.
// Pinned (ui.sidebarRail, 2026-11-20 Hordex): the side menu stays as an icon rail -- no texts, each group's submenu opens
// when its icon is hovered. "Collapse" (the hamburger) still hides it and moves the groups to the top bar.
const effectiveCollapsed = computed(() => (isMobile.value ? false : (collapsed.value || ui.sidebarRail)));
function togglePin() { ui.setSidebarRail(!ui.sidebarRail); }

// A company whose side menu starts as the icon rail (settings.sidebar_collapsed_default, 2026-11-20 Hordex: its earlier
// system's icon bar): applied once per browser session, so unpinning it is respected until the next sign-in.
const COLLAPSE_KEY = 'company_menu_collapsed_applied';
// Never for the SuperAdmin (user, 2026-12-09): picking HORDEX / Turismo in the top bar moved HIS menu; a company's look
// is for that company's own people, the SuperAdmin's menu stays as he left it in every company.
const isSuper = () => auth.user?.type === 'SuperAdmin';
watch(() => auth.user?.sidebar_collapsed_default, (on) => {
  if (!on || isSuper()) return;
  try {
    if (sessionStorage.getItem(COLLAPSE_KEY) === '1') return;
    sessionStorage.setItem(COLLAPSE_KEY, '1');
  } catch (e) { /* storage blocked: apply anyway */ }
  ui.setSidebarCollapsed(false);
  ui.setSidebarRail(true);
}, { immediate: true });

// The company's menu look by default (2026-12-01, Turismo: dark menu in its colour, on top): applied the first time this
// person opens this company in this browser; afterwards what they pick in Customize or with the hamburger stays.
watch(() => auth.user?.menu_defaults, (d) => {
  if (!d || (!d.layout && !d.top) || !auth.user?.id || isSuper()) return;
  const key = `menu_defaults_applied_${auth.user.id}_${d.company_id}`;
  try {
    if (localStorage.getItem(key) === '1') return;
    localStorage.setItem(key, '1');
  } catch (e) { return; }   // storage blocked: never force it on every page
  if (d.layout) ui.setSidebarLayout(d.layout);
  if (d.top) { ui.setSidebarRail(false); ui.setSidebarCollapsed(true); }
}, { immediate: true });

// Hospital company (user's analysis, 2026-10-25): the side menu starts HIDDEN --
// people work with the button bar (HospitalQuickNav). The hamburger shows /
// hides it; the choice is kept for this browser tab.
// A specialist clinic too (2026-10-26): same button bar, its own buttons (hospitalNav.js).
const isHospital = computed(() => ['hospital', 'health_specialist'].includes(auth.user?.business_type));
const HOSP_MENU_KEY = 'hospital_menu_shown';
const hospitalMenuShown = ref((() => { try { return sessionStorage.getItem(HOSP_MENU_KEY) === '1'; } catch (e) { return false; } })());
const menuHidden = computed(() => isHospital.value && !isMobile.value && !hospitalMenuShown.value);

// Collapsing the side menu means "I want room" (user's rule, 2026-11-10): it disappears and its
// groups become buttons in the top bar, each opening its items right there. Not on phones (the
// off-canvas menu) nor in a hospital (its own button bar, HospitalQuickNav).
const topNav = computed(() => !isMobile.value && !isHospital.value && collapsed.value);

function onToggleSidebar() {
  if (isMobile.value) mobileOpen.value = !mobileOpen.value;
  else if (isHospital.value) {
    hospitalMenuShown.value = !hospitalMenuShown.value;
    try { sessionStorage.setItem(HOSP_MENU_KEY, hospitalMenuShown.value ? '1' : '0'); } catch (e) { /* storage blocked */ }
  } else ui.toggleSidebar();
}
function goHome() {
  router.push('/dashboard');
  mobileOpen.value = false;
}
// Any navigation closes the mobile drawer.
watch(() => route.path, () => { mobileOpen.value = false; });

// All tabs share one session: when another tab switched it (Company logins ->
// Open / Back to admin), this tab reloads as the login really in use, so nobody
// keeps working as the wrong person.
let checkingSession = false;
async function checkSessionUser() {
  if (document.visibilityState !== 'visible' || checkingSession || !auth.user?.id) return;
  checkingSession = true;
  try {
    const res = await http.get('session-user');
    if (res?.id && res.id !== auth.user.id) {
      try { window.localStorage.removeItem('murano_auth_cache_v1'); } catch (e) { /* storage unavailable */ }
      window.location.reload();
    }
  } catch (e) { /* offline / signed out: the normal 401 handling applies */ } finally { checkingSession = false; }
}

onMounted(() => {
  mq = window.matchMedia('(max-width: 991px)');
  syncMq(mq);
  mq.addEventListener('change', syncMq);
  window.addEventListener('focus', checkSessionUser);
  document.addEventListener('visibilitychange', checkSessionUser);
});
onBeforeUnmount(() => {
  if (mq) mq.removeEventListener('change', syncMq);
  window.removeEventListener('focus', checkSessionUser);
  document.removeEventListener('visibilitychange', checkSessionUser);
});

// The large layout needs room for the rail + submenu panel; collapsed it drops
// to the rail only. The default layout keeps the familiar 240 / 72 icon rail.
const isLarge = computed(() => ui.sidebarLayout === 'large');
const siderWidth = computed(() => (isLarge.value ? 300 : 240));
const collapsedWidth = computed(() => (isLarge.value ? 88 : 72));
// The logo follows the sidebar: its configured size when open (never wider
// than the sidebar), shrunk to fit the icon rail when collapsed.
const logoStyle = computed(() => (effectiveCollapsed.value
  ? { width: 'auto', height: 'auto', maxWidth: `${collapsedWidth.value - 20}px`, maxHeight: '40px' }
  : { ...auth.sidebarLogoStyle, maxWidth: '100%' }));
// The "dark" layout is always dark; every other layout follows the app theme.
const siderTheme = computed(() =>
  ui.sidebarLayout === 'dark' || ui.dark ? 'dark' : 'light'
);
const year = computed(() => new Date().getFullYear());

// Defaults -> Users -> "Sign out after inactivity" (skipped while the user
// has a POS register open). Restarts when the setting changes (saved/reload).
let stopIdle = () => {};
watch(() => [auth.user?.idle_logout_minutes, auth.user?.id], ([minutes, userId]) => {
  stopIdle();
  stopIdle = minutes ? startIdleLogout({ minutes, userId, onLogout: logout }) : () => {};
}, { immediate: true });
onBeforeUnmount(() => stopIdle());

// A user with an open POS register can't sign out without closing it: they go
// to the POS, which shows the register's close-out in sign-out mode.
async function openRegisterOf() {
  if (!auth.user?.id) return null;
  try {
    const data = await http.get(`cash-registers/current/${auth.user.id}`);
    return data?.register?.status === 'open' ? data.register : null;
  } catch (e) {
    return null; // no POS access / offline
  }
}
function goCloseRegister(register) {
  try {
    // user_id: the POS only acts on its own user's note (another login in
    // this tab must never inherit it).
    window.sessionStorage.setItem('pos_logout_closeout', JSON.stringify({ warehouse_id: register.warehouse_id, user_id: auth.user?.id, at: Date.now() }));
  } catch (e) { /* storage unavailable */ }
  message.warning(String(document.documentElement.lang || '').startsWith('es') ? `Cierre la caja #${register.id} antes de salir.` : `Close register #${register.id} before signing out.`);
  router.push('/pos');
}

async function logout() {
  const register = await openRegisterOf();
  if (register) {
    goCloseRegister(register);
    return;
  }
  try { window.localStorage.removeItem('murano_auth_cache_v1'); } catch (e) {}
  markStartPageOpened(false);
  let res = null;
  try {
    res = await fetch('/logout', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json',
      },
    });
  } catch (e) { /* network error: still leave */ }
  // The server refuses too while a register is open (opened meanwhile elsewhere).
  if (res && res.status === 409) {
    const data = await res.json().catch(() => ({}));
    if (data.register) { goCloseRegister(data.register); return; }
  }
  window.location.href = '/login';
}
</script>

<style scoped>
/* 32 modules — far taller than any viewport, and Reports is the last one.
   The sider is pinned full-height and its inner container is a flex column so
   the menu itself scrolls (Ant renders the menu inside .ant-layout-sider-children,
   so overflow on the sider alone does not reliably scroll it). */
.sider {
  height: 100vh;
  position: sticky;
  top: 0;
}
/* Subtle divider between the dark rail and the light content. */
.sidebar-right-border {
  border-inline-end: 1px solid rgba(255, 255, 255, 0.08);
  box-shadow: 2px 0 8px rgba(0, 0, 0, 0.12);
}
.sider :deep(.ant-layout-sider-children) {
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

/* Show the scrollbar only while the pointer is over the sidebar. The gutter
   stays reserved (thin / fixed width) so nothing shifts when it appears — only
   the thumb's colour toggles.

   Scoped to the ACTUAL scroll containers (one per sidebar layout) instead of a
   universal `*`: a `:deep(*)` rule forces the browser to match + restyle every
   node in the sidebar (1000+ with 250+ menu items) on each layout change — the
   submenu open/close animation then recalculated styles across the whole tree
   every frame, which was the lag. Targeting the ~4 scroll wrappers removes it. */
.sider :deep(.sidebar-menu),
.sider :deep(.flat),
.sider :deep(.rail),
.sider :deep(.panel) {
  scrollbar-width: thin;
  scrollbar-color: transparent transparent;
}
.sider:hover :deep(.sidebar-menu),
.sider:hover :deep(.flat),
.sider:hover :deep(.rail),
.sider:hover :deep(.panel) {
  scrollbar-color: rgba(0, 0, 0, 0.22) transparent;
}
.sider--dark:hover :deep(.sidebar-menu),
.sider--dark:hover :deep(.flat),
.sider--dark:hover :deep(.rail),
.sider--dark:hover :deep(.panel) {
  scrollbar-color: rgba(255, 255, 255, 0.28) transparent;
}
.sider :deep(.sidebar-menu)::-webkit-scrollbar,
.sider :deep(.flat)::-webkit-scrollbar,
.sider :deep(.rail)::-webkit-scrollbar,
.sider :deep(.panel)::-webkit-scrollbar {
  width: 6px;
  height: 6px;
}
.sider :deep(.sidebar-menu)::-webkit-scrollbar-track,
.sider :deep(.flat)::-webkit-scrollbar-track,
.sider :deep(.rail)::-webkit-scrollbar-track,
.sider :deep(.panel)::-webkit-scrollbar-track {
  background: transparent;
}
.sider :deep(.sidebar-menu)::-webkit-scrollbar-thumb,
.sider :deep(.flat)::-webkit-scrollbar-thumb,
.sider :deep(.rail)::-webkit-scrollbar-thumb,
.sider :deep(.panel)::-webkit-scrollbar-thumb {
  background: transparent;
  border-radius: 3px;
}
.sider:hover :deep(.sidebar-menu)::-webkit-scrollbar-thumb,
.sider:hover :deep(.flat)::-webkit-scrollbar-thumb,
.sider:hover :deep(.rail)::-webkit-scrollbar-thumb,
.sider:hover :deep(.panel)::-webkit-scrollbar-thumb {
  background: rgba(0, 0, 0, 0.22);
}
.sider--dark:hover :deep(.sidebar-menu)::-webkit-scrollbar-thumb,
.sider--dark:hover :deep(.flat)::-webkit-scrollbar-thumb,
.sider--dark:hover :deep(.rail)::-webkit-scrollbar-thumb,
.sider--dark:hover :deep(.panel)::-webkit-scrollbar-thumb {
  background: rgba(255, 255, 255, 0.28);
}
.brand {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 16px 20px;
  cursor: pointer;
  border-right: 1px solid #ececee;
  border-bottom: 1px solid #ececee;
  min-width: 0;
  overflow: hidden;
  transition: padding 0.2s;
}
.sider-pin {
  display: flex;
  justify-content: flex-end;
  padding: 0 10px 2px;
  margin-top: -6px;
  opacity: 0.65;
}
.sider-pin:hover {
  opacity: 1;
}
.sider-pin--rail {
  justify-content: center;
  padding: 0 0 4px;
  margin-top: 0;
}
.brand--collapsed {
  justify-content: center;
  padding: 16px 10px;
}
/* Same tint as .topbar--dark's border; covers app dark mode AND the "dark
   sidebar in a light app" layout, both of which set sider--dark. */
.sider--dark .brand {
  border-right-color: rgba(253, 253, 253, 0.12);
  border-bottom-color: rgba(253, 253, 253, 0.12);
}
.sidebar-search {
  padding: 10px 12px;
  border-right: 1px solid #ececee;
  border-bottom: 1px solid #ececee;
}
.sider--dark .sidebar-search {
  border-right-color: rgba(253, 253, 253, 0.12);
  border-bottom-color: rgba(253, 253, 253, 0.12);
}
.brand-logo {
  width: 32px;
  height: 32px;
  object-fit: contain;
  border-radius: 6px;
  flex: none;
}
.brand-initial {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: #6d28d9;
  color: #fff;
  font-weight: 700;
  font-size: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex: none;
}
.brand-name {
  font-size: 16px;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
/* Light text only when the sider is dark; otherwise it inherits dark text. */
.sider--dark .brand-name {
  color: rgba(255, 255, 255, 0.92);
}
.topbar {
  background: #fff;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 16px;
  border-bottom: 1px solid #ececee;
}
.topbar--dark {
  background: #141414;
  border-bottom-color: rgba(253, 253, 253, 0.12);
}
/* Menu in the bar: the company's colour, its text colour picked for contrast (--sb-text, SidebarMenu). */
.topbar--nav {
  border-bottom-color: transparent;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
  color: var(--sb-text);
}
.content {
  position: relative;
  margin: 24px 16px;
}
.content.content--bare { margin: 8px 10px; }
/* Covers only the content area (not the sidebar/header) during navigation.
   Extends past the content margins so no stale page peeks around the edges. */
.content-loader {
  position: absolute;
  inset: -24px -16px;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding-top: 18vh;
  z-index: 50;
}
.footer {
  position: relative;
  text-align: center;
  color: #999;
  background: transparent;
  /* Override Ant's default 24px 50px — one line needs far less height. */
  padding: 10px 50px;
  font-size: 12px;
  line-height: 1.4;
}
.footer-version {
  position: absolute;
  top: 10px;
  right: 16px;
  font-size: 11px;
  opacity: 0.75;
}

/* ============================ Responsive ============================ */
/* Below 992px the sider slides in over the content instead of pushing it. */
.sidebar-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  z-index: 190;
}
.sider--mobile {
  position: fixed !important;
  left: 0;
  top: 0;
  z-index: 200;
  /* dvh, not vh: on mobile 100vh is the LARGE viewport (toolbars retracted),
     so while the URL/bottom bar is showing the sider's bottom — and with it
     the bottom of the scrolling menu — sits under the browser chrome and the
     last group (Reports) can't be scrolled into view. `bottom: 0` was no help:
     top + bottom + height is over-constrained, so height wins and bottom is
     ignored. vh first as the fallback for browsers without dvh. */
  height: 100vh;
  height: 100dvh;
  transform: translateX(-100%);
  transition: transform 0.25s ease, box-shadow 0.25s ease;
  /* No shadow while closed: off-screen, it still cast a gray strip down the
     left edge of every page on phones (looked like the page had no left margin). */
  box-shadow: none !important;
}
.sider--mobile-open {
  transform: translateX(0);
  box-shadow: 2px 0 16px rgba(0, 0, 0, 0.25) !important;
}

@media (max-width: 767px) {
  .content {
    margin: 16px 12px;
  }
  .footer {
    padding: 10px 16px;
  }
  .footer-version {
    position: static;
    display: block;
    margin-bottom: 2px;
  }
}
</style>
