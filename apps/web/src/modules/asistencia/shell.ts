/**
 * `docs/adr/ADR-053-registro-de-navegacion-y-bloques-del-panel.md` §1-§2 y `docs/modulos/REQ-ACAD/asistencia.md §9.1`
 * (`REQ-ACAD-003`, paso `1.13-a2` T3). Superficie pública de `asistencia` en la SPA, junto a `api/index.ts`, `types/index.ts`
 * y `locales/`.
 *
 * Dos rutas, ambas con `meta.permissions` **exactamente** `asistencia.leer` (el permiso del *endpoint* que pinta su contenido,
 * `ADR-053 §3`), nunca un rol; «Guardar» se gobierna dentro de la vista por `asistencia.crear`/`.actualizar` y por el curso
 * (`RN-CORE-61`). Ninguna usa `permissions: []`. Sin `academicYearScoped`: la hoja del día usa el curso que contiene la fecha.
 * `attendance-roll` no tiene entrada de menú (destino de un enlace de la hoja del día; la clave va en la URL).
 * Informes, alertas y ajustes son de `1.13-b`; el modo sin conexión, de `1.13-c`.
 */
import { ClipboardCheck } from '@lucide/vue'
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
  ],
  dashboardBlocks: [],
}
