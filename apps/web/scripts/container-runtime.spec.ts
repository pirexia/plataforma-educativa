import { describe, it, expect } from 'vitest'
import { resolveContainerRuntime } from './container-runtime'

// ADR-080 §5, CS-03: lista cerrada de runtimes y CONTAINER_RUNTIME, por defecto podman.
describe('resolveContainerRuntime (ADR-080 §5, CS-03)', () => {
  it('sin variables usa podman', () => {
    expect(resolveContainerRuntime({})).toBe('podman')
  })
  it('CONTAINER_RUNTIME=docker usa docker', () => {
    expect(resolveContainerRuntime({ CONTAINER_RUNTIME: 'docker' })).toBe('docker')
  })
  it('el alias retirado CONTAINER_CLI ya no se lee (#755)', () => {
    expect(resolveContainerRuntime({ CONTAINER_CLI: 'docker' })).toBe('podman')
  })
  it.each(['rm', 'podman; ls', '  ', 'Docker', 'nerdctl'])(
    'valor no admitido «%s» aborta nombrando la variable',
    (value) => {
      expect(() => resolveContainerRuntime({ CONTAINER_RUNTIME: value })).toThrow(
        /CONTAINER_RUNTIME/,
      )
    },
  )
})
