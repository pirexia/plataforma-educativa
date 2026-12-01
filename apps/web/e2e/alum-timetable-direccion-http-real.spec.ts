import { test, expect } from '@playwright/test'
import { RealSession } from './fixtures/realSession'
import { centreA, ensureActiveYear, tag } from './fixtures/alumReal'

/**
 * `docs/proceso/e2e-real-ci.md §9.4`, `CA-E2ECI-37` (E2E-CI-d4, tramo 3, fila D-03 de `e2e-real-ci-matriz.md §4.2`;
 * `REQ-ACAD/permisos.md §10.3`, `OPEN-ACAD-42` = X): el rol `direccion` escribe horarios (`horarios.crear`, `.actualizar`,
 * `.eliminar`) pero solo lee espacios. Solo HTTP real (cookie de sesión y CSRF reales, sin navegador): la escritura por pantalla del
 * administrador ya la cubre `acad-timetable.spec.ts` (`CA-ACAD-135`, con el `422 timetable_conflict`). Un error de validación del
 * servidor (`422 frame_type_invalid`) hace de la cláusula de formulario de `CA-E2ECI-37`, que aquí no aplica por pantalla.
 *
 * Datos: una etapa y un marco horario sintéticos que el propio test crea (el marco lo borra `direccion`); no usa al tutor. **ORDEN**: el nombre
 * lo ordena DESPUÉS de `alum-enrollments-real.spec.ts`, que crea con fechas fijas el curso activo y falla si ya hay uno (`ensureActiveYear`
 * de este spec lo crearía antes); Playwright ordena por nombre. Accesos: 2 (administrador y `direccion`, que ya existe en el modo `alum`).
 *
 * Solo con `E2E_REAL_API=1`: `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).
 */
test.describe('CA-E2ECI-37 (REQ-ACAD): dirección escribe horarios por HTTP real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real:alum` (apps/web/scripts/e2e-real-alum.sh).',
  )

  test('CA-E2ECI-37 (D-03): dirección crea, edita y borra un marco horario, rechazo 422 y 403 al escribir espacios', async () => {
    test.setTimeout(120_000)
    const label = tag()
    const admin = await RealSession.login(centreA.slug, centreA.adminEmail, centreA.adminPassword)
    let direccion: RealSession | null = null
    let frameId = ''

    try {
      direccion = await RealSession.login(
        centreA.slug,
        centreA.direccionEmail,
        centreA.staffPassword,
      )

      const year = await ensureActiveYear(admin)
      const level = (
        await admin.json('POST', 'education-levels', 201, {
          academic_year: year.id,
          code: `D${label}`,
          name_translations: { 'es-ES': `Etapa dirección ${label}` },
          stage: 'eso',
          regime: 'concertado',
        })
      ).public_id as string

      // Error de validación del servidor: un tipo de marco inexistente.
      const invalid = await direccion.send('POST', 'timetable-frames', {
        education_level: level,
        frame_type: 'inexistente',
        name_translations: { 'es-ES': `Marco dirección ${label}` },
      })

      expect(invalid.status()).toBe(422)
      expect(JSON.stringify(await invalid.json())).toContain('frame_type')

      // Alta por dirección: el administrador lo ve.
      const frame = await direccion.json('POST', 'timetable-frames', 201, {
        education_level: level,
        frame_type: 'ordinaria',
        name_translations: { 'es-ES': `Marco dirección ${label}` },
      })

      frameId = frame.public_id as string
      expect(
        (await admin.json('GET', `timetable-frames/${frameId}`, 200)).name_translations['es-ES'],
      ).toBe(`Marco dirección ${label}`)

      // Edición por dirección.
      await direccion.json('PATCH', `timetable-frames/${frameId}`, 200, {
        name_translations: { 'es-ES': `Marco dirección editado ${label}` },
      })
      expect(
        (await admin.json('GET', `timetable-frames/${frameId}`, 200)).name_translations['es-ES'],
      ).toBe(`Marco dirección editado ${label}`)

      // Contraste (OPEN-ACAD-42 = X): dirección solo lee espacios.
      await direccion.json('GET', 'facilities', 200)
      const denied = await direccion.send('POST', 'facilities', {
        facility_type: 'aula',
        code: `D${label}`,
        name: `Aula dirección ${label}`,
      })

      expect(denied.status()).toBe(403)

      // Baja por dirección.
      expect((await direccion.send('DELETE', `timetable-frames/${frameId}`)).status()).toBe(204)
      frameId = ''
      const gone = await admin.send('GET', `timetable-frames/${frame.public_id}`)

      expect(gone.status()).toBe(404)
    } finally {
      // Si el test falló antes de la baja, el administrador la hace para no dejar el marco.
      if (frameId !== '') {
        await admin.send('DELETE', `timetable-frames/${frameId}`)
      }

      await Promise.all([admin.dispose(), direccion?.dispose()])
    }
  })
})
