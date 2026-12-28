/**
 * `ADR-053` §1-§2 y `docs/modulos/REQ-INF/funcional.md §10`, `§13.6.2` punto 1 (`REQ-INF-001`, `1.18-e1a`). Superficie pública de `inf`
 * en la SPA, junto a `api/`, `types/` y `locales/`. El registro de navegación es plano: no hay entrada con hijas, así que la entrada
 * de ciclo (en `administracion`) nombra «Infantil 0-3». La agenda (con acceso directo), la adaptación y los informes van en `inicio`; los indicadores, en `administracion`, piden
 * `informe_desarrollo.actualizar` para no enseñarlos a las familias (`§13.7.2` punto 2). `meta.permissions` es el del
 * *endpoint* que pinta el contenido. Sin bloque del panel: la portada no pinta los `dashboardBlocks` de ningún módulo (#261).
 */
import { Baby, CalendarClock, FileText, ListChecks, NotebookPen } from '@lucide/vue'
import type { ModuleShell } from '@/navigation/types'

export const shell: ModuleShell = {
  routes: [
    {
      path: '/infantil/ciclo',
      name: 'infant-cycle',
      component: () => import('./views/CycleView.vue'),
      meta: {
        layout: 'app',
        permissions: ['ciclo_infantil.leer'],
        titleKey: 'inf.cycle.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/infantil/agenda',
      name: 'infant-daily',
      component: () => import('./views/DailyView.vue'),
      meta: {
        layout: 'app',
        permissions: ['agenda_infantil.leer'],
        titleKey: 'inf.daily.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/infantil/agenda/:id',
      name: 'infant-daily-log',
      component: () => import('./views/DailyLogView.vue'),
      meta: {
        layout: 'app',
        permissions: ['agenda_infantil.leer'],
        titleKey: 'inf.daily.logTitle',
        breadcrumbParent: 'infant-daily',
        academicYearScoped: true,
      },
    },
    {
      path: '/infantil/adaptacion',
      name: 'infant-adaptation',
      component: () => import('./views/AdaptationView.vue'),
      meta: {
        layout: 'app',
        permissions: ['adaptacion_infantil.leer'],
        titleKey: 'inf.adaptation.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/infantil/indicadores',
      name: 'infant-indicators',
      component: () => import('./views/IndicatorsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['informe_desarrollo.actualizar'],
        titleKey: 'inf.indicators.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/infantil/informes',
      name: 'infant-reports',
      component: () => import('./views/ReportsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['informe_desarrollo.leer'],
        titleKey: 'inf.reports.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/infantil/informes/:id',
      name: 'infant-report',
      component: () => import('./views/ReportView.vue'),
      meta: {
        layout: 'app',
        permissions: ['informe_desarrollo.leer'],
        titleKey: 'inf.report.title',
        breadcrumbParent: 'infant-reports',
        academicYearScoped: true,
      },
    },
  ],
  navigation: [
    {
      id: 'inf.daily',
      route: 'infant-daily',
      labelKey: 'inf.nav.daily',
      icon: NotebookPen,
      section: 'inicio',
      shortcut: true,
    },
    {
      id: 'inf.adaptation',
      route: 'infant-adaptation',
      labelKey: 'inf.nav.adaptation',
      icon: CalendarClock,
      section: 'inicio',
    },
    {
      id: 'inf.reports',
      route: 'infant-reports',
      labelKey: 'inf.nav.reports',
      icon: FileText,
      section: 'inicio',
    },
    {
      id: 'inf.indicators',
      route: 'infant-indicators',
      labelKey: 'inf.nav.indicators',
      icon: ListChecks,
      section: 'administracion',
    },
    {
      id: 'inf.cycle',
      route: 'infant-cycle',
      labelKey: 'inf.nav.cycle',
      icon: Baby,
      section: 'administracion',
    },
  ],
  dashboardBlocks: [],
}
