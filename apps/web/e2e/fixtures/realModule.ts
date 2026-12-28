import { execFileSync } from 'node:child_process'
import { resolveContainerRuntime } from '../../scripts/container-runtime'

/** Activa o desactiva un módulo en el centro A (soporte de pruebas: en la API del centro no hay esa acción). */
export function setModule(code: string, state: 'on' | 'off'): void {
  execFileSync(
    resolveContainerRuntime(),
    [
      'exec',
      '-e',
      'E2E_ALLOW_DESTRUCTIVE=1',
      process.env.API_CONTAINER ?? 'plataforma-api',
      'php',
      'tests/Support/e2e-real-tenant.php',
      'module',
      process.env.E2E_A_SLUG ?? '',
      code,
      state,
    ],
    { timeout: 60_000 },
  )
}
