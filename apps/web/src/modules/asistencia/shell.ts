/**
 * `docs/adr/ADR-053-registro-de-navegacion-y-bloques-del-panel.md` §1-§2 y `docs/modulos/REQ-ACAD/asistencia.md §9.1`
 * (`REQ-ACAD-003`, paso `1.13-a2` T3). Superficie pública de `asistencia` en la SPA, junto a `api/index.ts`, `types/index.ts`
 * y `locales/`.
 *
 * Rutas con `meta.permissions` **exactamente** `asistencia.leer` (el permiso del *endpoint* que pinta su contenido,
 * `ADR-053 §3`), nunca un rol; «Guardar» se gobierna dentro de la vista por `asistencia.crear`/`.actualizar` y por el curso
 * (`RN-CORE-61`). Ninguna usa `permissions: []`. Sin `academicYearScoped`: la hoja del día usa el curso que contiene la fecha.
 * `attendance-roll` no tiene entrada de menú (destino de un enlace de la hoja del día; la clave va en la URL).
 * `1.13-b` T3 añade informes, ficha del alumno, alertas (las tres con `asistencia.leer`; informes y alertas con `academicYearScoped`) y
 * ajustes (`configuracion_asistencia.leer`, sección `administracion`). La ficha del alumno no tiene menú. El modo sin conexión es de `1.13-c`;
 * la vista de familia (`unidad_familiar`) es de `1.22`.
 */
import { BellRing, ChartColumnBig, ClipboardCheck, SlidersHorizontal } from '@lucide/vue'
import type { ModuleShell } from '@/navigation/types'

export const shell: ModuleShell = {
  routes: [
    {
      path: '/asistencia',
      name: 'attendance-day',
      component: () => import('./views/DaySheetView.vue'),
      meta: { layout: 'app', permissions: ['asistencia.leer'], titleKey: 'asistencia.day.title' },
    },
    {
      path: '/asistencia/pase',
      name: 'attendance-roll',
      component: () => import('./views/RollView.vue'),
      meta: {
        layout: 'app',
        permissions: ['asistencia.leer'],
        titleKey: 'asistencia.roll.title',
        breadcrumbKey: 'asistencia.roll.title',
        breadcrumbParent: 'attendance-day',
      },
    },
    {
      path: '/asistencia/informes',
      name: 'attendance-group-report',
      component: () => import('./views/GroupReportView.vue'),
      meta: {
        layout: 'app',
        permissions: ['asistencia.leer'],
        titleKey: 'asistencia.report.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/asistencia/alumno/:enrollment',
      name: 'attendance-student',
      component: () => import('./views/StudentView.vue'),
      meta: {
        layout: 'app',
        permissions: ['asistencia.leer'],
        titleKey: 'asistencia.student.title',
        breadcrumbParent: 'attendance-group-report',
      },
    },
    {
      path: '/asistencia/alertas',
      name: 'attendance-alerts',
      component: () => import('./views/AlertsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['asistencia.leer'],
        titleKey: 'asistencia.alerts.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/asistencia/ajustes',
      name: 'attendance-settings',
      component: () => import('./views/SettingsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['configuracion_asistencia.leer'],
        titleKey: 'asistencia.settings.title',
      },
    },
  ],
  navigation: [
    {
      id: 'asistencia.day',
      route: 'attendance-day',
      labelKey: 'asistencia.nav.day',
      icon: ClipboardCheck,
      section: 'inicio',
      shortcut: true,
    },
    {
      id: 'asistencia.report',
      route: 'attendance-group-report',
      labelKey: 'asistencia.nav.report',
      icon: ChartColumnBig,
      section: 'inicio',
    },
    {
      id: 'asistencia.alerts',
      route: 'attendance-alerts',
      labelKey: 'asistencia.nav.alerts',
      icon: BellRing,
      section: 'inicio',
    },
    {
      id: 'asistencia.settings',
      route: 'attendance-settings',
      labelKey: 'asistencia.nav.settings',
      icon: SlidersHorizontal,
      section: 'administracion',
    },
  ],
  dashboardBlocks: [],
}
