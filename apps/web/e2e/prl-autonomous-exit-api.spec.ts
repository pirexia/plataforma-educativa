/* eslint-disable @typescript-eslint/no-explicit-any -- cuerpos JSON de la API real, sin tipar a propósito: el test comprueba el contrato, no lo importa. */
import { test, expect } from '@playwright/test'
import { RealSession, skipUnlessLocalTarget } from './fixtures/realSession'

/**
 * `docs/modulos/REQ-PRL/funcional.md` «Paso `1.14c`» §10, `E2E-1c-1` (`REQ-FAM-UNIT-005`, `REQ-PRL-004`): la salida autónoma del
 * menor y el cierre de `OPEN-FAM-UNIT-52` **contra la API real** (HTTP con cookie de sesión y CSRF, sin navegador: la pantalla es
 * `E2E-1c-2`, de `1.14c-b`). Regla de edad, autorización, salida `201`, retirada y `422`, alumno por debajo de la edad y de Infantil,
 * persona que no es alumno y aislamiento entre dos centros.
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:prl` (apps/web/scripts/e2e-real-prl.sh), que siembra los centros con
 * `setup <slug> door academico`: alumnos de 11 y 9 años en primaria, de 5 en Infantil y una persona que no es alumno, todo
 * sintético (`REQ-SEED-005`).
 *
 * **Centros**: escribe en el centro **C**, propio, porque `prl-door-api.spec.ts` (que corre después) cuenta todos los movimientos
 * de A y de B; B solo se usa para comprobar el aislamiento (lecturas y escrituras que se rechazan, sin dejar filas).
 */
const SLUG_B = process.env.E2E_B_SLUG ?? ''
const SLUG_C = process.env.E2E_C_SLUG ?? ''
const NOT_AUTHORIZED = 'prl.movement.autonomous_exit_not_authorized'

const env = (name: string) => process.env[`E2E_${name}`] ?? ''

/** El cuerpo de un problema sin lo que cambia en cada petición. */
function stableProblem(problem: Record<string, any>): Record<string, unknown> {
  const rest = { ...problem }

  for (const volatile of ['request_id', 'instance', 'trace_id']) {
    delete rest[volatile]
  }

  return rest
}

test.describe('E2E-1c-1 (REQ-FAM-UNIT-005, REQ-PRL-004): salida autónoma contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y tres centros de pruebas: ejecútalo con `npm run test:e2e:real:prl` (apps/web/scripts/e2e-real-prl.sh).',
  )
  skipUnlessLocalTarget()

  test.describe.configure({ mode: 'serial' })

  const older = env('C_STUDENT_1')
  const younger = env('C_STUDENT_2')
  const infant = env('C_STUDENT_3')
  const visitor = env('C_NON_STUDENT')

  let admin: RealSession
  let secretaria: RealSession
  let conserje: RealSession
  let adminB: RealSession
  let conserjeB: RealSession
  let guardian = ''
  let guardianPerson = ''
  let text = ''
  let authorization = ''
  let olderLink = ''
  let movement = ''

  test.beforeAll(async () => {
    admin = await RealSession.login(SLUG_C, env('C_ADMIN_EMAIL'), env('C_ADMIN_PASSWORD'))
    secretaria = await RealSession.login(SLUG_C, env('C_SECRETARIA_EMAIL'), env('C_STAFF_PASSWORD'))
    conserje = await RealSession.login(SLUG_C, env('C_CONSERJE_EMAIL'), env('C_STAFF_PASSWORD'))
    adminB = await RealSession.login(SLUG_B, env('B_ADMIN_EMAIL'), env('B_ADMIN_PASSWORD'))
    conserjeB = await RealSession.login(SLUG_B, env('B_CONSERJE_EMAIL'), env('B_STAFF_PASSWORD'))
  })

  test.afterAll(async () => {
    await Promise.all(
      [admin, secretaria, conserje, adminB, conserjeB].map((session) => session?.dispose()),
    )
  })

  const doorList = (person: string) => `door/students/${person}/pickup-list`
  const autonomousExit = (student: string) => ({
    student_person: student,
    direction: 'salida',
    exit_mode: 'autonoma',
  })
  const authorize = (student: string) => ({
    student_person: student,
    authorized_by: guardian,
    terms_version: text,
    channel: 'presencial',
  })
  const allowed = async (student: string): Promise<boolean> =>
    (await conserje.json('GET', doorList(student), 200)).meta.autonomous_exit_allowed as boolean
  const movements = async (): Promise<Array<Record<string, any>>> =>
    (await conserje.json('GET', 'student-movements', 200)).data

  test('CA-PRL-045 RN-PRL-24 RN-PRL-25: regla de edad y autorización de secretaría; en Infantil no se concede', async () => {
    const unit = (await admin.json('POST', 'family-units', 201, {})).public_id as string

    for (const person of [older, younger, infant, visitor]) {
      await admin.json('POST', `family-units/${unit}/students`, 201, { student_person: person })
    }

    const user = await admin.json('POST', 'users', 201, {
      email: 'e2e-madre-autonoma@example.com',
      person: { given_name: 'Marta', family_name_1: 'Ficticia', contact_phone: '600111222' },
      send_invitation: false,
      role_ids: [],
    })
    guardianPerson = user.person.public_id as string
    guardian = (
      await admin.json('POST', 'guardians', 201, { user: user.public_id, family_unit: unit })
    ).public_id as string

    for (const student of [older, younger, infant]) {
      const link = await admin.json('POST', 'guardian-links', 201, {
        guardian,
        student_person: student,
        relationship: 'madre',
        is_legal_guardian: true,
      })

      if (student === older) {
        olderLink = link.public_id as string
      }
    }

    text = (
      await admin.json('POST', 'terms-versions', 201, {
        kind: 'autorizacion_salida_autonoma',
        title_translations: { 'es-ES': 'Salida autónoma' },
        body_translations: { 'es-ES': 'Texto ficticio de prueba.' },
      })
    ).public_id as string
    await admin.json('POST', `terms-versions/${text}/publish`, 200)
    await admin.json('PUT', 'autonomous-exit-age-rules', 200, {
      stage: 'primaria',
      min_age_years: 10,
    })

    // Sin autorización nadie sale solo.
    expect(await allowed(older)).toBe(false)

    const created = await secretaria.json(
      'POST',
      'autonomous-exit-authorizations',
      201,
      authorize(older),
    )
    authorization = created.public_id as string
    expect(created.status).toBe('vigente')

    // La edad no se exige al crear (`RN-PRL-25`); Infantil sí se rechaza, con motivo para secretaría.
    await secretaria.json('POST', 'autonomous-exit-authorizations', 201, authorize(younger))
    const refused = await secretaria.json(
      'POST',
      'autonomous-exit-authorizations',
      422,
      authorize(infant),
    )
    expect(refused.errors.student_person[0]).toMatchObject({
      code: 'fam_unit.autonomous_exit.student_not_eligible',
      params: { reason: 'first_cycle' },
    })
  })

  test('CA-PRL-039 CA-PRL-040 CA-PRL-048 RN-PRL-26 RN-PRL-27: el autorizado sale solo (201); por debajo de la edad y en Infantil, 422 sin escribir', async () => {
    expect(await allowed(older)).toBe(true)
    expect(await allowed(younger)).toBe(false)
    expect(await allowed(infant)).toBe(false)

    const key = { 'Idempotency-Key': `e2e-autonoma-${Date.now()}` }
    const send = () => conserje.send('POST', 'student-movements', autonomousExit(older), key)
    const response = await send()
    const exit = await response.json()

    expect(response.status(), JSON.stringify(exit)).toBe(201)
    expect(exit).toMatchObject({
      direction: 'salida',
      basis: 'autonoma',
      picked_up_by: null,
      verification_method: null,
      autonomous_exit_authorization: authorization,
    })
    movement = exit.public_id as string

    const replay = await send()
    expect(replay.status()).toBe(201)
    expect(replay.headers()['idempotency-replayed']).toBe('true')
    expect(await replay.json()).toMatchObject({
      public_id: movement,
      autonomous_exit_authorization: authorization,
    })

    const bodies = []

    for (const student of [younger, infant]) {
      const denied = await conserje.json('POST', 'student-movements', 422, autonomousExit(student))
      expect(denied.errors.exit_mode[0].code).toBe(NOT_AUTHORIZED)
      bodies.push(stableProblem(denied))
    }

    expect(bodies[1]).toEqual(bodies[0])
    expect((await movements()).map((row) => row.public_id)).toEqual([movement])
  })

  test('CA-PRL-047 RN-PRL-30 (OPEN-FAM-UNIT-52): quien no es alumno no aparece en la puerta, ni tiene lista, alerta ni movimiento', async () => {
    expect((await conserje.json('GET', 'door/students?q=Noel', 200)).data).toEqual([])

    for (const person of [visitor, guardianPerson]) {
      await conserje.json('GET', doorList(person), 404)
      await conserje.json('POST', 'pickup-alerts', 404, {
        student_person: person,
        presenter_description: 'Persona ficticia de prueba',
      })

      for (const body of [
        autonomousExit(person),
        { student_person: person, direction: 'entrada' },
      ]) {
        const denied = await conserje.json('POST', 'student-movements', 422, body)
        expect(denied.errors.student_person[0].code).toBe('prl.validation.student_not_found')
      }
    }

    expect(await movements()).toHaveLength(1)
  })

  test('CA-PRL-046 CA-PRL-040 RN-PRL-23: tras retirar la autorización la puerta deja de permitirlo (422) y la salida registrada conserva su referencia', async () => {
    const withdrawn = await secretaria.json(
      'POST',
      `autonomous-exit-authorizations/${authorization}/withdrawal`,
      200,
      {},
    )
    expect(withdrawn.withdrawn_at).toEqual(expect.any(String))

    expect(await allowed(older)).toBe(false)
    const denied = await conserje.json('POST', 'student-movements', 422, autonomousExit(older))
    expect(denied.errors.exit_mode[0].code).toBe(NOT_AUTHORIZED)

    expect(await movements()).toHaveLength(1)
    expect(await conserje.json('GET', `student-movements/${movement}`, 200)).toMatchObject({
      basis: 'autonoma',
      autonomous_exit_authorization: authorization,
    })
  })

  test('CA-PRL-060 RN-PRL-24 (1.14d-a): revocar al tutor retira la autorización y levantar la revocación NO la revive: la puerta rechaza hasta firmar una nueva', async () => {
    const created = await secretaria.json(
      'POST',
      'autonomous-exit-authorizations',
      201,
      authorize(older),
    )
    const previous = created.public_id as string
    expect(await allowed(older)).toBe(true)

    await admin.json('POST', `guardian-links/${olderLink}/revocation`, 200, {
      reason: 'resolucion_judicial',
    })
    const retired = await secretaria.json('GET', `autonomous-exit-authorizations/${previous}`, 200)
    expect(retired.status).toBe('retirada')
    expect(retired.withdrawn_at).toEqual(expect.any(String))
    expect(await allowed(older)).toBe(false)
    const refusedWhileRevoked = await conserje.json(
      'POST',
      'student-movements',
      422,
      autonomousExit(older),
    )

    // Restitución: el vínculo vuelve a estar activo, con representación legal, pero la autorización antigua no vuelve.
    const lifted = await admin.json('DELETE', `guardian-links/${olderLink}/revocation`, 200)
    expect(lifted.status).toBe('activo')
    expect(
      (await secretaria.json('GET', `autonomous-exit-authorizations/${previous}`, 200)).status,
    ).toBe('retirada')
    expect(await allowed(older)).toBe(false)
    const refusedAfterLift = await conserje.json(
      'POST',
      'student-movements',
      422,
      autonomousExit(older),
    )
    expect(refusedAfterLift.errors.exit_mode[0].code).toBe(NOT_AUTHORIZED)
    expect(stableProblem(refusedAfterLift)).toEqual(stableProblem(refusedWhileRevoked))

    // Una autorización nueva, firmada tras la restitución, sí vale.
    const renewed = await secretaria.json(
      'POST',
      'autonomous-exit-authorizations',
      201,
      authorize(older),
    )
    expect(renewed.public_id).not.toBe(previous)
    expect(await allowed(older)).toBe(true)
    const exit = await conserje.json('POST', 'student-movements', 201, autonomousExit(older))
    expect(exit.autonomous_exit_authorization).toBe(renewed.public_id)
  })

  test('CA-PRL-050 INV-001: otro centro no ve ni cambia las autorizaciones, las reglas, el alumnado ni las salidas de este', async () => {
    expect((await adminB.json('GET', 'autonomous-exit-authorizations', 200)).data).toEqual([])
    expect((await adminB.json('GET', 'autonomous-exit-age-rules', 200)).data).toEqual([])
    await adminB.json('GET', `autonomous-exit-authorizations/${authorization}`, 404)
    await adminB.json('POST', `autonomous-exit-authorizations/${authorization}/withdrawal`, 404, {})
    const rule = (await admin.json('GET', 'autonomous-exit-age-rules', 200)).data[0]
      .public_id as string
    await adminB.json('DELETE', `autonomous-exit-age-rules/${rule}`, 404)

    await conserjeB.json('GET', `student-movements/${movement}`, 404)
    await conserjeB.json('GET', doorList(older), 404)
    const foreign = await conserjeB.json('POST', 'student-movements', 422, autonomousExit(older))
    expect(foreign.errors.student_person[0].code).toBe('prl.validation.student_not_found')
    expect((await conserjeB.json('GET', 'student-movements', 200)).data).toEqual([])

    // La regla del centro sigue donde estaba.
    expect((await admin.json('GET', 'autonomous-exit-age-rules', 200)).data).toHaveLength(1)
  })
})
