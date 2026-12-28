/**
 * #677 (CLAUDE.md §8, RSEC-OWASP-006): los mismos E2E simulados, contra el bundle de producción servido con la CSP de
 * `infra/containers/web/nginx.conf`. `design-system.spec.ts` y `radius.spec.ts` comprueban el propio CSS en desarrollo y no
 * cambian nada aquí; `data-table.spec.ts` usa una ruta que solo existe en desarrollo, `*-real` necesitan la API y `landing-shots` la landing.
 */
import { readFileSync } from 'node:fs'

import { defineConfig } from '@playwright/test'

import base from './playwright.config'

// #1120: el mismo `VITE_API_URL` con el que se construye la imagen de producción, para que un prefijo erróneo se vea aquí.
const containerfile = readFileSync(
  new URL('../../infra/containers/web/Containerfile', import.meta.url),
  'utf8',
)
const apiUrl = /^ENV VITE_API_URL=(\S+)$/m.exec(containerfile)?.[1]
if (!apiUrl) throw new Error('No se encuentra VITE_API_URL en infra/containers/web/Containerfile')

export default defineConfig({
  ...base,
  testIgnore: ['**/*-real.spec.ts', '**/landing-shots.spec.ts', '**/data-table.spec.ts'],
  globalTeardown: './e2e/fixtures/csp-teardown.ts',
  webServer: {
    command: `VITE_API_URL=${apiUrl} npm run build && node scripts/csp-preview.mjs`,
    url: 'http://127.0.0.1:5173',
    reuseExistingServer: false,
    timeout: 180_000,
  },
})
