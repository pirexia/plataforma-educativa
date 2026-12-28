/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito. */
import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { centreA, tag, ulid } from './fixtures/alumReal'
import { downloadExportCsv } from './fixtures/dataExport'

/**
 * Issue #855 (`REQ-CORE-003`, `INV-003`, `INV-012`): trabajos de **dos centros** en el mismo `worker`. Es la secuencia del #853:
 * una importación de usuarios en un centro dejaba a quien la pidió autenticado en el proceso, y el siguiente trabajo de otro
 * centro (una exportación) fallaba por la clave foránea compuesta `(tenant_id, updated_by)`. El E2E usa el `worker` único de la
 * pila: primero importa en el centro B y después exporta en el centro A, que debe terminar.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
const IMPORT_HEADER =
  'email;given_name;family_name_1;family_name_2;document_type;document_number;birth_date;contact_email;contact_phone;locale;roles'

test.describe('Issue #855 (REQ-CORE-003, INV-012): un worker atiende dos centros seguidos', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  let adminA: RealSession
  let adminB: RealSession

  test.beforeAll(async () => {
    adminA = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    adminB = await RealSession.login(
      process.env.E2E_B_SLUG ?? '',
      process.env.E2E_B_ADMIN_EMAIL ?? '',
      process.env.E2E_B_ADMIN_PASSWORD ?? '',
    )
  })

  test.afterAll(async () => {
    await adminA?.dispose()
    await adminB?.dispose()
  })

  const status = async (session: RealSession, path: string): Promise<string> =>
    (await session.json('GET', path, 200)).status as string

  test('REQ-CORE-003 INV-012: tras importar usuarios en un centro, la exportación de otro centro termina', async () => {
    test.setTimeout(150_000)

    const email = `e2e-worker-${tag()}@example.com`
    const csv = [IMPORT_HEADER, [email, 'Ficticia', 'WorkerE2E', ...Array(8).fill('')].join(';')]

    const uploaded = await adminB.upload('POST', 'user-imports', 202, {
      file: { name: 'worker-e2e.csv', mimeType: 'text/csv', buffer: Buffer.from(csv.join('\n')) },
      send_invitations: '0',
    })
    const importPath = `user-imports/${uploaded.public_id as string}`

    await expect.poll(() => status(adminB, importPath), { timeout: 60_000 }).toBe('validado')
    await adminB.json('POST', `${importPath}/execute`, 202, undefined, {
      'Idempotency-Key': ulid(),
    })
    await expect.poll(() => status(adminB, importPath), { timeout: 60_000 }).toBe('completado')

    const exported = await adminA.json('POST', 'users/exports', 202, { format: 'csv' })
    // Espera a que termine, exige `completada` y descarga el CSV firmado de Garage.
    const rows = await downloadExportCsv(adminA, exported.public_id as string)

    expect(rows).toContain(centreA.adminEmail)
  })
})
