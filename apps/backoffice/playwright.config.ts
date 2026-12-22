import { defineConfig, devices } from '@playwright/test'

/**
 * E2E real del backoffice (REQ-BO-007, interfaz.md §5): contra la API real y la imagen de producción del contenedor de estáticos,
 * unidas por `scripts/e2e-edge.mjs` como las une Traefik. Se lanza con `npm run test:e2e:real` (scripts/e2e-real-backoffice.sh),
 * que construye la imagen y siembra la plataforma. En serie y sin reintentos (un reintento esconde intermitentes, #749).
 */
const chromiumPath = process.env.E2E_CHROMIUM_PATH

export default defineConfig({
  testDir: './e2e-real',
  fullyParallel: false,
  workers: 1,
  timeout: 120_000,
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: 'list',
  use: {
    baseURL: 'http://panel.plataforma-bo.test:5174',
    trace: 'retain-on-failure',
    locale: 'es-ES',
  },
  projects: [
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        // Solo para entornos con un Chromium ya instalado de otra revisión; en el CI no se define.
        launchOptions: chromiumPath ? { executablePath: chromiumPath } : {},
      },
    },
  ],
  webServer: {
    command: 'node scripts/e2e-edge.mjs',
    url: 'http://127.0.0.1:5174/',
    reuseExistingServer: false,
  },
})
