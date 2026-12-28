/**
 * `ADR-053` §1-§2 y `docs/modulos/REQ-INF/funcional.md §10`, `§13.6.2` punto 1 (`REQ-INF-001`, `1.18-e1a`). Superficie pública de `inf`
 * en la SPA, junto a `api/`, `types/` y `locales/`. El registro de navegación es plano: no hay entrada con hijas, así que la entrada
 * de ciclo (en `administracion`) nombra «Infantil 0-3». La agenda y la adaptación llegan en `1.18-e1b`. `meta.permissions` es el del
 * *endpoint* que pinta el contenido. Sin bloque del panel: la portada no pinta los `dashboardBlocks` de ningún módulo (#261).
 */
import { Baby } from '@lucide/vue'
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
  ],
  navigation: [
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
