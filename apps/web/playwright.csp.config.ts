/**
 * #677 (CLAUDE.md §8, RSEC-OWASP-006): los mismos E2E simulados, contra el bundle de producción servido con la CSP de
 * `infra/containers/web/nginx.conf`. `design-system.spec.ts` y `radius.spec.ts` comprueban el propio CSS en desarrollo y no
 * cambian nada aquí; `data-table.spec.ts` usa una ruta que solo existe en desarrollo, `*-real` necesitan la API y `landing-shots` la landing.
 */
import { defineConfig } from '@playwright/test'

import base from './playwright.config'

export default defineConfig({
  ...base,
  testIgnore: ['**/*-real.spec.ts', '**/landing-shots.spec.ts', '**/data-table.spec.ts'],
  globalTeardown: './e2e/fixtures/csp-teardown.ts',
  webServer: {
    command: 'VITE_API_URL=/api/v1 npm run build && node scripts/csp-preview.mjs',
    url: 'http://127.0.0.1:5173',
    reuseExistingServer: false,
    timeout: 180_000,
  },
})
