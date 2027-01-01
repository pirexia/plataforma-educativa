/**
 * `docs/adr/ADR-053-registro-de-navegacion-y-bloques-del-panel.md` §1-§2 y
 * `docs/modulos/REQ-CALIF/interfaz-1.16-d.md §1` (`REQ-CALIF-001`, `1.16-d1`). Superficie pública de `calif` en la SPA,
 * junto a `api/index.ts`, `types/index.ts` y `locales/`.
 *
 * Cada ruta declara **exactamente** el permiso del *endpoint* que pinta su contenido (`ADR-053 §3`), nunca un rol; las
 * acciones se gobiernan dentro por su permiso, por `can_approve` y por el curso. El catálogo de competencias (`1.16-e1`) tampoco
 * tiene menú. Todas van con `academicYearScoped`.
 * La rejilla de competencias (`calif-competency-results`, `1.16-e2`) exige también `evaluacion.leer`, no
 * `evaluacion_competencias.leer`, que tendrá `tutor_legal` (`CA-CALIF-154`); los datos se piden solo con ambos.
 * La rejilla (`calif-grading`) y el historial (`calif-academic-record`) no tienen entrada de menú: se llega desde el
 * listado y desde la ficha del alumno (`alum`, por nombre de ruta). Ambas exigen `evaluacion.leer` (`OPEN-CALIF-52` = A).
 * Los boletines (`calif-report-cards`, `1.17-b1`) exigen `evaluacion.leer`, **no** `boletin.leer`, que tienen las familias
 * (`boletines-1.17-b.md` P8); sin menú: se llega desde «Boletines» de cada evaluación. Sus ajustes, desde `calif-config`.
 * Sin `dashboardBlocks`.
 */
import { ClipboardList, Ruler } from '@lucide/vue'
import type { ModuleShell } from '@/navigation/types'

export const shell: ModuleShell = {
  routes: [
    {
      path: '/evaluacion/configuracion',
      name: 'calif-config',
      component: () => import('./views/ConfigView.vue'),
      meta: {
        layout: 'app',
        permissions: ['configuracion_evaluacion.leer'],
        titleKey: 'calif.config.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/configuracion/competencias/:id',
      name: 'calif-competency-catalog',
      component: () => import('./views/CompetencyCatalogView.vue'),
      meta: {
        layout: 'app',
        permissions: ['configuracion_evaluacion.leer'],
        titleKey: 'calif.competencies.catalog.title',
        breadcrumbParent: 'calif-config',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/grupos',
      name: 'calif-group-evaluations',
      component: () => import('./views/GroupEvaluationsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['evaluacion.leer'],
        titleKey: 'calif.evaluations.title',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/grupos/:id',
      name: 'calif-grading',
      component: () => import('./views/GradingView.vue'),
      meta: {
        layout: 'app',
        permissions: ['evaluacion.leer'],
        titleKey: 'calif.grading.title',
        breadcrumbParent: 'calif-group-evaluations',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/grupos/:id/competencias',
      name: 'calif-competency-results',
      component: () => import('./views/CompetencyResultsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['evaluacion.leer'],
        titleKey: 'calif.competencyResults.title',
        breadcrumbParent: 'calif-group-evaluations',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/boletines',
      name: 'calif-report-cards',
      component: () => import('./views/ReportCardsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['evaluacion.leer'],
        titleKey: 'calif.reportCards.title',
        breadcrumbParent: 'calif-group-evaluations',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/boletines/ajustes',
      name: 'calif-report-settings',
      component: () => import('./views/ReportSettingsView.vue'),
      meta: {
        layout: 'app',
        permissions: ['configuracion_evaluacion.leer'],
        titleKey: 'calif.reportSettings.title',
        breadcrumbParent: 'calif-config',
        academicYearScoped: true,
      },
    },
    {
      path: '/evaluacion/alumnos/:id',
      name: 'calif-academic-record',
      component: () => import('./views/AcademicRecordView.vue'),
      meta: {
        layout: 'app',
        permissions: ['evaluacion.leer'],
        titleKey: 'calif.record.title',
        academicYearScoped: true,
      },
    },
  ],
  navigation: [
    {
      id: 'calif.evaluations',
      route: 'calif-group-evaluations',
      labelKey: 'calif.nav.evaluations',
      icon: ClipboardList,
      section: 'inicio',
      shortcut: true,
    },
    {
      id: 'calif.config',
      route: 'calif-config',
      labelKey: 'calif.nav.config',
      icon: Ruler,
      section: 'administracion',
      shortcut: false,
    },
  ],
  dashboardBlocks: [],
}
