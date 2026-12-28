/**
 * Runtime de contenedores de los E2E (ADR-080 §5.3, paso 0.10e-b). Espejo TypeScript de `infra/lib/container-runtime.sh`:
 * misma resolución (CONTAINER_RUNTIME, por defecto podman) y misma lista cerrada (`podman`, `docker`).
 */
export type ContainerRuntime = 'podman' | 'docker'

export function resolveContainerRuntime(
  env: Record<string, string | undefined> = process.env,
): ContainerRuntime {
  const value = env.CONTAINER_RUNTIME || 'podman'
  if (value !== 'podman' && value !== 'docker') {
    throw new Error(
      `CONTAINER_RUNTIME no válido: «${value}». Valores admitidos: podman, docker (por defecto podman).`,
    )
  }
  return value
}
