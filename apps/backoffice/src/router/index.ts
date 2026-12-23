/**
 * `REQ-BO-007`, `interfaz.md §2.4`: guardas de sesión, segundo factor y capacidad. Son comodidad, no seguridad: el servidor
 * decide (`INV-002`). Se vuelve a pedir `GET /me` al cambiar de pantalla para que una sesión caducada lleve a P-02.
 */
import { createRouter, createWebHistory, type RouterHistory } from 'vue-router'

import AdminDetailView from '@/areas/admins/AdminDetailView.vue'
import AdminNewView from '@/areas/admins/AdminNewView.vue'
import AdminsListView from '@/areas/admins/AdminsListView.vue'
import ActionLogView from '@/areas/audit/ActionLogView.vue'
import ActivateView from '@/areas/auth/ActivateView.vue'
import EnrolView from '@/areas/auth/EnrolView.vue'
import LoginView from '@/areas/auth/LoginView.vue'
import DualAuthorizationDetailView from '@/areas/dual-authorizations/DualAuthorizationDetailView.vue'
import DualAuthorizationsListView from '@/areas/dual-authorizations/DualAuthorizationsListView.vue'
import FlagDetailView from '@/areas/flags/FlagDetailView.vue'
import FlagsListView from '@/areas/flags/FlagsListView.vue'
import TenantFlagsView from '@/areas/flags/TenantFlagsView.vue'
import TenantHealthView from '@/areas/health/TenantHealthView.vue'
import IpAllowlistView from '@/areas/ip-allowlist/IpAllowlistView.vue'
import MetricsView from '@/areas/metrics/MetricsView.vue'
import ModuleRolloutView from '@/areas/modules/ModuleRolloutView.vue'
import TenantModulesView from '@/areas/modules/TenantModulesView.vue'
import TenantDetailView from '@/areas/tenants/TenantDetailView.vue'
import TenantNewView from '@/areas/tenants/TenantNewView.vue'
import TenantsListView from '@/areas/tenants/TenantsListView.vue'
import { can, loadSession } from '@/session/session'
import NoAccessView from '@/views/NoAccessView.vue'
import NotFoundView from '@/views/NotFoundView.vue'
import UnavailableView from '@/views/UnavailableView.vue'

declare module 'vue-router' {
  interface RouteMeta {
    /** Clave del título (`document.title`). */
    title: string
    /** Sin sesión. */
    public?: boolean
    capability?: string
  }
}

export function createBackofficeRouter(history: RouterHistory = createWebHistory()) {
  const router = createRouter({
    history,
    routes: [
      { path: '/', redirect: { name: 'tenants' } },
      {
        path: '/activar/:token',
        name: 'activate',
        component: ActivateView,
        meta: { title: 'activate.title', public: true },
      },
      {
        path: '/entrar',
        name: 'login',
        component: LoginView,
        meta: { title: 'login.title', public: true },
      },
      {
        path: '/segundo-factor',
        name: 'enrol',
        component: EnrolView,
        meta: { title: 'enrol.title' },
      },
      {
        path: '/centros',
        name: 'tenants',
        component: TenantsListView,
        meta: { title: 'tenants.title', capability: 'tenant.leer' },
      },
      {
        path: '/centros/nuevo',
        name: 'tenant-new',
        component: TenantNewView,
        meta: { title: 'tenantNew.title', capability: 'tenant.crear' },
      },
      {
        path: '/centros/:id',
        name: 'tenant-detail',
        component: TenantDetailView,
        meta: { title: 'tenantDetail.title', capability: 'tenant.leer' },
      },
      {
        path: '/centros/:id/modulos',
        name: 'tenant-modules',
        component: TenantModulesView,
        meta: { title: 'tenantModules.title', capability: 'modulo.leer' },
      },
      {
        path: '/centros/:id/salud',
        name: 'tenant-health',
        component: TenantHealthView,
        meta: { title: 'tenantHealth.title', capability: 'salud.leer' },
      },
      {
        path: '/centros/:id/flags',
        name: 'tenant-flags',
        component: TenantFlagsView,
        meta: { title: 'flags.tenant.title', capability: 'flag.leer' },
      },
      {
        path: '/flags',
        name: 'flags',
        component: FlagsListView,
        meta: { title: 'flags.title', capability: 'flag.leer' },
      },
      {
        path: '/flags/:key',
        name: 'flag-detail',
        component: FlagDetailView,
        meta: { title: 'flags.detailTitle', capability: 'flag.leer' },
      },
      {
        path: '/metricas',
        name: 'metrics',
        component: MetricsView,
        meta: { title: 'metrics.title', capability: 'metrica.leer' },
      },
      {
        path: '/modulos/operacion-masiva',
        name: 'module-rollout',
        component: ModuleRolloutView,
        meta: { title: 'moduleRollout.title', capability: 'modulo.contratar_masivo' },
      },
      {
        path: '/autorizaciones',
        name: 'dual-authorizations',
        component: DualAuthorizationsListView,
        meta: { title: 'dualAuth.title', capability: 'autorizacion.leer' },
      },
      {
        path: '/autorizaciones/:id',
        name: 'dual-authorization',
        component: DualAuthorizationDetailView,
        meta: { title: 'dualAuth.detailTitle', capability: 'autorizacion.leer' },
      },
      {
        path: '/administradores',
        name: 'admins',
        component: AdminsListView,
        meta: { title: 'admins.title', capability: 'admin.leer' },
      },
      {
        path: '/administradores/nuevo',
        name: 'admin-new',
        component: AdminNewView,
        meta: { title: 'admins.new', capability: 'admin.crear' },
      },
      {
        path: '/administradores/:id',
        name: 'admin-detail',
        component: AdminDetailView,
        meta: { title: 'admins.detailTitle', capability: 'admin.leer' },
      },
      {
        path: '/lista-blanca',
        name: 'ip-allowlist',
        component: IpAllowlistView,
        meta: { title: 'ipAllowlist.title', capability: 'ip_allowlist.leer' },
      },
      {
        path: '/registro',
        name: 'action-log',
        component: ActionLogView,
        meta: { title: 'audit.title', capability: 'auditoria_plataforma.leer' },
      },
      {
        path: '/sin-acceso',
        name: 'no-access',
        component: NoAccessView,
        meta: { title: 'shell.states.error.forbidden.title' },
      },
      {
        path: '/no-disponible',
        name: 'unavailable',
        component: UnavailableView,
        meta: { title: 'shell.states.error.unexpected.title', public: true },
      },
      {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: NotFoundView,
        meta: { title: 'shell.states.error.notFound.title', public: true },
      },
    ],
  })

  router.beforeEach(async (to, from) => {
    // Cambios solo de consulta (estado de la tabla en la URL) no vuelven a pedir la sesión.
    if (to.meta.public || (from.name !== undefined && to.path === from.path)) {
      return true
    }

    const state = await loadSession()

    if (state === 'anonymous') {
      return { name: 'login', query: to.path === '/' ? {} : { redirect: to.fullPath } }
    }

    if (state === 'unavailable') {
      return { name: 'unavailable', query: { redirect: to.fullPath } }
    }

    if (state === 'enrolment') {
      return to.name === 'enrol' ? true : { name: 'enrol' }
    }

    if (to.name === 'enrol') {
      return { path: '/' }
    }

    return to.meta.capability && !can(to.meta.capability) ? { name: 'no-access' } : true
  })

  return router
}

export default createBackofficeRouter()
