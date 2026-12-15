import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import {
  centreA,
  createStructure,
  createStudent,
  enroll,
  ensureActiveYear,
  tag,
  ulid,
} from './fixtures/alumReal'

/**
 * `REQ-ACAD-003` (1.13-a2, `docs/modulos/REQ-ACAD/asistencia.md` §6 y §13): pase de lista por HTTP real (cookie de sesión y CSRF reales,
 * sin navegador; no hay pantalla hasta `1.13-b`). Cubre `CA-ACAD-162` (alta con una falta y un retraso, solo se guardan las excepciones),
 * `CA-ACAD-163` (misma `Idempotency-Key` reproduce lo original; otra clave, `409 roll_exists`), `CA-ACAD-164` (corrección con `version` y
 * `409` de versión caducada), `CA-ACAD-167` (anulación), `CA-ACAD-168` (`422` de validación de negocio en servidor), `CA-ACAD-169` (un
 * docente sin asignación en el grupo recibe `404` idéntico al de un grupo inexistente) y `CA-ACAD-179` (hoja del día).
 *
 * Datos: estructura y alumnado sintéticos (`REQ-SEED-005`) que el propio test crea; el pase es diario de la primera fecha del curso.
 * **ORDEN**: el nombre lo ordena DESPUÉS de `alum-enrollments-real.spec.ts` (que crea con fechas fijas el curso activo y falla si ya hay
 * uno); Playwright ordena por nombre. Accesos: 2 (administrador y un docente, que ya existen en el modo `alum`, con `asistencia`
 * contratado por `apps/api/tests/Support/e2e-real-tenant.php`).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-ACAD-162..169 y 179 (REQ-ACAD-003): pase de lista por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  test('CA-ACAD-162..169: alta, idempotencia, conflicto, corrección con versión, validación, ámbito y anulación', async () => {
    test.setTimeout(180_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    let docente: RealSession | null = null

    try {
      docente = await RealSession.login(centreA.slug, centreA.docenteEmail, centreA.staffPassword)

      const year = await ensureActiveYear(admin)
      const structure = await createStructure(admin, year.id, label)
      const one = await createStudent(admin, `Uno${label}`, 'Ficticio')
      const two = await createStudent(admin, `Dos${label}`, 'Ficticio')
      const enrolmentOne = await enroll(admin, one.id, year, structure, structure.groupFrom)
      const enrolmentTwo = await enroll(admin, two.id, year, structure, structure.groupFrom)
      const date = year.startsOn
      const base = { group: structure.groupFrom, date }

      // CA-ACAD-162: una falta y un retraso; la lista queda guardada con los dos alumnos.
      const key = ulid()
      const body = {
        ...base,
        marks: [
          { enrollment: enrolmentOne, type: 'falta' },
          { enrollment: enrolmentTwo, type: 'retraso' },
        ],
      }
      const created = await admin.send('POST', 'attendance-rolls', body, { 'Idempotency-Key': key })

      expect(created.status(), await created.text()).toBe(201)

      const roll = await created.json()

      expect(roll.kind).toBe('diaria')
      expect(roll.version).toBe(1)
      expect(roll.marks.map((m: { type: string }) => m.type)).toEqual(['falta', 'retraso'])
      expect(roll.roster).toHaveLength(2)
      expect(created.headers().location).toContain(`/attendance-rolls/${roll.public_id}`)

      // CA-ACAD-163: misma clave, mismo pase; otra clave, 409 roll_exists con el pase vivo; sin clave, 400.
      const replay = await admin.send('POST', 'attendance-rolls', body, { 'Idempotency-Key': key })

      expect(replay.status()).toBe(201)
      expect((await replay.json()).public_id).toBe(roll.public_id)
      expect(replay.headers()['idempotency-replayed']).toBe('true')

      const dup = await admin.send('POST', 'attendance-rolls', body, { 'Idempotency-Key': ulid() })

      expect(dup.status()).toBe(409)
      expect(JSON.stringify(await dup.json())).toContain('roll_exists')
      expect((await admin.send('POST', 'attendance-rolls', body)).status()).toBe(400)

      // CA-ACAD-168: validación de negocio en servidor (alumno ajeno a la lista guardada, tipo desconocido).
      const unknownType = await admin.send('PUT', `attendance-rolls/${roll.public_id}`, {
        version: 1,
        marks: [{ enrollment: enrolmentOne, type: 'inexistente' }],
      })

      expect(unknownType.status()).toBe(422)

      // CA-ACAD-164: corrección con la versión vigente; sube la versión; la caducada recibe 409.
      const updated = await admin.json('PUT', `attendance-rolls/${roll.public_id}`, 200, {
        version: 1,
        marks: [{ enrollment: enrolmentOne, type: 'falta' }],
      })

      expect(updated.version).toBe(2)
      expect(updated.marks).toHaveLength(1)

      const stale = await admin.send('PUT', `attendance-rolls/${roll.public_id}`, {
        version: 1,
        marks: [],
      })

      expect(stale.status()).toBe(409)
      expect(JSON.stringify(await stale.json())).toContain('"version":2')

      // Listado y lectura (CA-ACAD-171): el pase aparece con su versión.
      const listed = await admin.json(
        'GET',
        `attendance-rolls?academic_year=${year.id}&group=${structure.groupFrom}`,
        200,
      )

      expect(JSON.stringify(listed)).toContain(roll.public_id)
      expect((await admin.json('GET', `attendance-rolls/${roll.public_id}`, 200)).version).toBe(2)

      // CA-ACAD-179: hoja del día del grupo.
      const sheet = await admin.json(
        'GET',
        `attendance/day-sheet?date=${date}&group=${structure.groupFrom}`,
        200,
      )

      expect(JSON.stringify(sheet)).toContain(roll.public_id)

      // CA-ACAD-169: un docente sin asignación en el grupo no puede ni leer ni crear (404 idéntico al de un grupo inexistente).
      const outOfScope = await docente.send(
        'POST',
        'attendance-rolls',
        { ...base, marks: [] },
        { 'Idempotency-Key': ulid() },
      )
      const missing = await docente.send(
        'POST',
        'attendance-rolls',
        { group: '01ARZ3NDEKTSV4RRFFQ69G5FAV', date, marks: [] },
        { 'Idempotency-Key': ulid() },
      )

      expect(outOfScope.status()).toBe(404)
      expect(missing.status()).toBe(404)
      expect((await docente.send('GET', `attendance-rolls/${roll.public_id}`)).status()).toBe(404)

      // CA-ACAD-167: anulación; el pase deja de existir para la lectura.
      expect((await admin.send('DELETE', `attendance-rolls/${roll.public_id}`)).status()).toBe(204)
      expect((await admin.send('GET', `attendance-rolls/${roll.public_id}`)).status()).toBe(404)
    } finally {
      await Promise.all([admin.dispose(), docente?.dispose()])
    }
  })
})
