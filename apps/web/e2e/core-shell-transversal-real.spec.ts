import { registerShellTransversalTests, type ShellScreen } from './fixtures/shellTransversal'

/**
 * `CA-E2ECI-39`, `-40` y `-41` (`E2E-CI-d5`) para `core`, `curso` y `acad` con el administrador del centro de la suite `core`
 * (`npm run test:e2e:real`, `scripts/e2e-real-api.sh`). `acad` ya tiene 320 px en `acad-scales` (`CA-ACAD-101`): solo idioma y tema.
 */
const core: ShellScreen = {
  module: 'core',
  path: '/administracion/usuarios',
  names: { 'es-ES': 'Usuarios', en: 'Users', de: 'Benutzer', fr: 'Utilisateurs' },
}
const curso: ShellScreen = {
  module: 'curso',
  path: '/administracion/cursos',
  names: {
    'es-ES': 'Cursos académicos',
    en: 'Academic years',
    de: 'Schuljahre',
    fr: 'Années scolaires',
  },
}
const acad: ShellScreen = {
  module: 'acad',
  // Escalas y estructura piden su lista y, sin curso académico en el centro de `core`, la API responde 404 (error de consola): `acad` queda
  // fuera de `CA-E2ECI-40` (hallazgo del informe de `-d5`), no de `-39`.
  path: '/academico/escalas',
  names: {
    'es-ES': 'Escalas de calificación',
    en: 'Grading scales',
    de: 'Bewertungsskalen',
    fr: 'Échelles de notation',
  },
}

registerShellTransversalTests(
  'core, curso y acad',
  [core, curso, acad],
  () => ({
    email: process.env.E2E_ADMIN_EMAIL ?? '',
    password: process.env.E2E_ADMIN_PASSWORD ?? '',
  }),
  { narrow: [core, curso], noConsole: [acad] },
)
