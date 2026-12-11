import { expect, test, type Page } from '@playwright/test'
import { RealSession } from './fixtures/realSession'

/**
 * `docs/modulos/REQ-ACAD/funcional.md §13.16` (1.11d-b, parte web),
 * `CA-ACAD-101` (parte de escalas de calificación): flujo contra la **API
 * real**, solo con `E2E_REAL_API=1` (patrón de `e2e/acad-periods.spec.ts`): el
 * script `scripts/e2e-real-api.sh` prepara el centro de pruebas sintético y lo
 * retira al terminar. La parte de períodos lectivos de `CA-ACAD-101` está en
 * `e2e/acad-periods.spec.ts`.
 *
 * Recorrido: crear una escala cualitativa de cinco valores (con un código
 * repetido que el servidor rechaza en la fila, `RN-ACAD-83`), reordenarla con
 * «Subir» y guardar; crear una mixta 0-10 con tramos contiguos (`RN-ACAD-85`);
 * y comprobar a 320 px que el formulario de escala no tiene desplazamiento
 * horizontal de página (WCAG 1.4.10).
 */

async function login(page: Page): Promise<void> {
  // La pantalla pinta el formulario antes de que acabe `GET /auth/csrf-cookie` (`usePublicAuthScreen`): si se pulsa «Entrar»
  // antes, el POST sale sin la cookie nueva y la API da 419 (run 46827983440). Se espera a esa respuesta antes de enviar.
  const csrf = page.waitForResponse((r) => r.url().includes('/auth/csrf-cookie'))
  await page.goto('/entrar')
  await csrf
  await page.getByLabel(/correo/i).fill(process.env.E2E_ADMIN_EMAIL ?? '')
  await page.getByLabel(/contraseña/i).fill(process.env.E2E_ADMIN_PASSWORD ?? '')
  await page.getByRole('button', { name: /entrar|acceder/i }).click()
  await expect(page).not.toHaveURL(/\/entrar/)
}

test.describe('CA-ACAD-101 (REQ-ACAD-001): escalas de calificación contra la API real', () => {
  test.skip(
    process.env.E2E_REAL_API !== '1',
    'Necesita la API real y un centro de pruebas: ejecútalo con `npm run test:e2e:real` (apps/web/scripts/e2e-real-api.sh), que lo prepara y define E2E_REAL_API=1, E2E_ADMIN_EMAIL y E2E_ADMIN_PASSWORD.',
  )

  test.use({ baseURL: process.env.E2E_BASE_URL ?? 'http://demo.plataforma.test:5173' })

  // Los tests 2 a 4 usan el curso activo que crea el primero.
  test.describe.configure({ mode: 'serial' })

  test('cualitativa de cinco valores reordenada, mixta 0-10 y 320 px sin desbordar', async ({
    page,
  }) => {
    await login(page)

    // 0. Un curso académico activo.
    await page.goto('/administracion/cursos/nuevo')
    await page.getByLabel(/^Código/).fill('2026-2027')
    await page.getByLabel(/^Fecha de inicio/).fill('2026-09-01')
    await page.getByLabel(/^Fecha de fin/).fill('2027-06-30')
    await page.getByRole('button', { name: 'Guardar' }).click()
    await page.getByRole('button', { name: 'Activar curso' }).click()
    await page.getByRole('button', { name: 'Activar el curso 2026-2027' }).click()
    await expect(page.getByRole('status').filter({ hasText: 'activado' })).toBeVisible()

    // 1. Listado vacío y alta de una cualitativa.
    await page.goto('/academico/escalas')
    await expect(page.getByText('Este curso académico no tiene escalas')).toBeVisible()
    await page.getByRole('link', { name: 'Nueva escala' }).first().click()
    await page
      .getByLabel(/^Código/)
      .first()
      .fill('CUAL')
    await page.getByLabel(/^Nombre \(Español\)/).fill('Insuficiente a Sobresaliente')
    await page.getByRole('radio', { name: 'Cualitativa' }).click()

    const values: [string, string, boolean][] = [
      ['IN', 'Insuficiente', false],
      ['SU', 'Suficiente', true],
      ['BI', 'Bien', true],
      ['NT', 'Notable', true],
      ['SU', 'Sobresaliente', true], // código repetido a propósito (RN-ACAD-83)
    ]

    for (const [index, [code, label, passing]] of values.entries()) {
      await page.getByRole('button', { name: 'Añadir valor' }).click()

      const row = page.getByRole('group', { name: `Valor ${index + 1}` })

      await row.getByLabel(/^Código/).fill(code)
      await row.getByLabel(/^Etiqueta \(Español\)/).fill(label)

      if (passing) {
        await row.getByLabel('Es aprobado').check()
      }
    }

    // 2. El servidor rechaza el código repetido en la fila 5, no sobre el formulario entero.
    await page.getByRole('button', { name: 'Crear', exact: true }).click()

    const fifth = page.getByRole('group', { name: 'Valor 5' })

    await expect(fifth.getByLabel(/^Código/)).toHaveAttribute('aria-invalid', 'true')
    await expect(fifth.getByRole('alert')).toBeVisible()

    // 3. Se corrige el código y se reordena con «Subir» (sin arrastrar): el 5.º pasa al 4.º puesto.
    await fifth.getByLabel(/^Código/).fill('SB')
    await fifth.getByRole('button', { name: 'Subir' }).click()
    await expect(page.getByRole('status').filter({ hasText: 'ahora en la posición 4' })).toHaveText(
      /Sobresaliente ahora en la posición 4/,
    )
    await expect(page.getByRole('group', { name: 'Valor 4' }).getByLabel(/^Código/)).toHaveValue(
      'SB',
    )

    await page.getByRole('button', { name: 'Crear', exact: true }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Escala creada' })).toBeVisible()

    const items = page.locator('[data-slot="acad-scale-values"] li')

    await expect(items).toHaveCount(5)
    await expect(items.nth(3)).toContainText('Sobresaliente')
    await expect(items.nth(3)).toContainText('Aprobado')
    await expect(items.nth(0)).toContainText('Suspenso')

    // 4. Una mixta 0-10 con dos tramos contiguos.
    await page.goto('/academico/escalas/nueva')
    await page
      .getByLabel(/^Código/)
      .first()
      .fill('MIX10')
    await page.getByLabel(/^Nombre \(Español\)/).fill('De 0 a 10 con calificación')
    await page.getByRole('radio', { name: 'Mixta' }).click()
    await page.getByLabel(/^Mínimo/).fill('0')
    await page.getByLabel(/^Máximo/).fill('10')
    await page.getByLabel(/^Decimales/).click()
    await page.getByRole('option', { name: '1', exact: true }).click()
    await page.getByLabel(/^Nota mínima de aprobado/).fill('5')

    const bands: [string, string, string, string][] = [
      ['IN', 'Insuficiente', '0', '4.9'],
      ['SU', 'Suficiente', '5', '10'],
    ]

    for (const [index, [code, label, from, to]] of bands.entries()) {
      await page.getByRole('button', { name: 'Añadir tramo' }).click()

      const row = page.getByRole('group', { name: `Valor ${index + 1}` })

      await row.getByLabel(/^Código/).fill(code)
      await row.getByLabel(/^Etiqueta \(Español\)/).fill(label)
      await row.getByLabel(/^Desde/).fill(from)
      await row.getByLabel(/^Hasta/).fill(to)
    }

    await expect(
      page.getByRole('group', { name: 'Valor 2' }).locator('[data-slot="acad-scale-band-passing"]'),
    ).toContainText('Aprobado')
    await page.getByRole('button', { name: 'Crear', exact: true }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Escala creada' })).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Tramos' })).toBeVisible()

    // 5. A 320 px el formulario de escala no tiene desplazamiento horizontal de página (WCAG 1.4.10).
    await page.setViewportSize({ width: 320, height: 800 })
    await page.goto('/academico/escalas/nueva')
    await page.getByRole('radio', { name: 'Mixta' }).click()
    await page.getByRole('button', { name: 'Añadir tramo' }).click()
    await expect(page.getByRole('group', { name: 'Valor 1' })).toBeVisible()

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )

    expect(overflow).toBeLessThanOrEqual(0)
  })

  test('rechazos del servidor en la mixta (RN-ACAD-85 hueco, RN-ACAD-86 umbral) y, ya creada, edición (PATCH) y borrado (DELETE) con confirmación', async ({
    page,
  }) => {
    await login(page)

    // 1. Una mixta con un hueco entre tramos (4.9 → 5.1): el servidor responde 422 bands_not_contiguous sobre la lista.
    await page.goto('/academico/escalas/nueva')
    await page
      .getByLabel(/^Código/)
      .first()
      .fill('MIXERR')
    await page.getByLabel(/^Nombre \(Español\)/).fill('Mixta con errores')
    await page.getByRole('radio', { name: 'Mixta' }).click()
    await page.getByLabel(/^Mínimo/).fill('0')
    await page.getByLabel(/^Máximo/).fill('10')
    await page.getByLabel(/^Decimales/).click()
    await page.getByRole('option', { name: '1', exact: true }).click()
    await page.getByLabel(/^Nota mínima de aprobado/).fill('5')

    const bands: [string, string, string, string][] = [
      ['IN', 'Insuficiente', '0', '4.9'],
      ['SU', 'Suficiente', '5.1', '10'],
    ]

    for (const [index, [code, label, from, to]] of bands.entries()) {
      await page.getByRole('button', { name: 'Añadir tramo' }).click()

      const row = page.getByRole('group', { name: `Valor ${index + 1}` })

      await row.getByLabel(/^Código/).fill(code)
      await row.getByLabel(/^Etiqueta \(Español\)/).fill(label)
      await row.getByLabel(/^Desde/).fill(from)
      await row.getByLabel(/^Hasta/).fill(to)
    }

    await page.getByRole('button', { name: 'Crear', exact: true }).click()
    await expect(page.locator('#acad-scale-values-errors')).toContainText('sin huecos ni solapes')

    // 2. Se corrige el hueco, pero el umbral (6) cae dentro de un tramo: 422 passing_threshold_inside_band.
    await page
      .getByRole('group', { name: 'Valor 2' })
      .getByLabel(/^Desde/)
      .fill('5')
    await page.getByLabel(/^Nota mínima de aprobado/).fill('6')
    await page.getByRole('button', { name: 'Crear', exact: true }).click()
    await expect(page.locator('#acad-scale-values-errors')).toContainText(
      'debe coincidir con el inicio de un tramo',
    )

    // 3. Con el umbral en una frontera, se crea.
    await page.getByLabel(/^Nota mínima de aprobado/).fill('5')
    await page.getByRole('button', { name: 'Crear', exact: true }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Escala creada' })).toBeVisible()

    // 4. PATCH: se edita el nombre y se guarda; después, un umbral dentro de un tramo es 422 y no se guarda.
    await page.getByRole('link', { name: 'Editar', exact: true }).click()
    await page.getByLabel(/^Nombre \(Español\)/).fill('Mixta editada')
    await page.getByRole('button', { name: 'Guardar', exact: true }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Escala actualizada' })).toBeVisible()
    await expect(page.getByText('Mixta editada').first()).toBeVisible()

    await page.getByRole('link', { name: 'Editar', exact: true }).click()
    await page.getByLabel(/^Nota mínima de aprobado/).fill('6')
    await page.getByRole('button', { name: 'Guardar', exact: true }).click()
    await expect(page.locator('#acad-scale-values-errors')).toContainText(
      'debe coincidir con el inicio de un tramo',
    )
    await page.getByRole('link', { name: 'Cancelar' }).click()
    await expect(page.getByText('Mixta editada').first()).toBeVisible()

    // 5. DELETE con confirmación: la escala desaparece del listado.
    await page.getByRole('button', { name: 'Borrar', exact: true }).click()
    await page.getByRole('button', { name: 'Borrar MIXERR' }).click()
    await expect(page.getByRole('status').filter({ hasText: 'Escala borrada' })).toBeVisible()
    await page.goto('/academico/escalas')
    await expect(page.getByRole('link', { name: /MIXERR/ })).toHaveCount(0)
    await expect(page.getByRole('link', { name: /MIX10/ }).first()).toBeVisible()
  })

  test('HTTP real con cookie y CSRF: RN-ACAD-88 value_not_in_scale, RN-ACAD-85/86 por values en PATCH, y DELETE de un public_id inexistente', async () => {
    const admin = await RealSession.login(
      process.env.E2E_TENANT_SLUG ?? 'demo',
      process.env.E2E_ADMIN_EMAIL ?? '',
      process.env.E2E_ADMIN_PASSWORD ?? '',
    )

    try {
      const years = (await admin.json('GET', 'academic-years', 200)) as {
        data: { public_id: string; code: string }[]
      }
      const year = years.data.find((y) => y.code === '2026-2027')

      expect(year, 'el curso 2026-2027 lo crea el primer test').toBeDefined()

      const band = (code: string, from: string, to: string) => ({
        code,
        label_translations: { 'es-ES': code },
        range_min: from,
        range_max: to,
      })
      const mixed = (await admin.json('POST', 'grading-scales', 201, {
        academic_year: year!.public_id,
        code: 'HTTP88',
        name_translations: { 'es-ES': 'Mixta HTTP' },
        scale_type: 'mixta',
        min_value: '0',
        max_value: '10',
        decimals: 1,
        passing_min_value: '5',
        values: [band('IN', '0', '4.9'), band('SU', '5', '10')],
      })) as { public_id: string; values: { public_id: string }[] }
      const [inId, suId] = mixed.values.map((v) => v.public_id)
      const snapshot = () => admin.json('GET', `grading-scales/${mixed.public_id}`, 200)
      const before = await snapshot()

      // RN-ACAD-88: un public_id de valor que no es de esta escala (el de otra escala del centro) es 422 y no cambia nada.
      const other = (await admin.json('POST', 'grading-scales', 201, {
        academic_year: year!.public_id,
        code: 'HTTP88B',
        name_translations: { 'es-ES': 'Otra' },
        scale_type: 'cualitativa',
        values: [{ code: 'A', label_translations: { 'es-ES': 'A' }, is_passing: true }],
      })) as { public_id: string; values: { public_id: string }[] }
      const foreign = await admin.send('PATCH', `grading-scales/${mixed.public_id}`, {
        values: [{ public_id: inId }, { public_id: other.values[0]!.public_id }],
      })

      expect(foreign.status()).toBe(422)
      expect(await snapshot()).toEqual(before)
      expect(JSON.stringify(await foreign.json())).toContain('acad.validation.value_not_in_scale')

      // RN-ACAD-85: quitar el último tramo no cubre el máximo.
      const gap = await admin.send('PATCH', `grading-scales/${mixed.public_id}`, {
        values: [{ public_id: inId }],
      })

      expect(gap.status()).toBe(422)
      expect(await snapshot()).toEqual(before)
      expect(JSON.stringify(await gap.json())).toContain('acad.validation.bands_not_contiguous')

      // RN-ACAD-86: un tramo único que absorbe el umbral.
      const inside = await admin.send('PATCH', `grading-scales/${mixed.public_id}`, {
        values: [{ public_id: inId, range_max: '10' }],
      })

      expect(inside.status()).toBe(422)
      expect(await snapshot()).toEqual(before)
      expect(JSON.stringify(await inside.json())).toContain(
        'acad.validation.passing_threshold_inside_band',
      )

      // Nada cambió: el recurso completo es idéntico al de antes de los tres rechazos.
      expect(await snapshot()).toEqual(before)
      expect(
        (before as { values: { public_id: string }[] }).values.map((v) => v.public_id),
      ).toEqual([inId, suId])

      // DELETE de un public_id que nunca existió: 404; de la escala real: 204 y luego 404.
      expect(
        (await admin.send('DELETE', 'grading-scales/01JA0000000000000000000099')).status(),
      ).toBe(404)
      expect((await admin.send('DELETE', `grading-scales/${mixed.public_id}`)).status()).toBe(204)
      expect((await admin.send('GET', `grading-scales/${mixed.public_id}`)).status()).toBe(404)
      expect((await admin.send('DELETE', `grading-scales/${other.public_id}`)).status()).toBe(204)
    } finally {
      await admin.dispose()
    }
  })
})
