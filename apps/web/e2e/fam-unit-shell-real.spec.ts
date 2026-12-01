import { registerShellTransversalTests, type ShellScreen } from './fixtures/shellTransversal'

/**
 * `CA-E2ECI-39`, `-40` y `-41` (`E2E-CI-d5`) para `fam-unit` y `prl` (las dos pantallas corren dentro de la suite `fam-unit`, no en la suite `prl`) con el administrador del centro del modo `door` (suite `fam-unit`
 * de `scripts/e2e-real-api.sh`: `fam_unit` y `prl` contratados; el centro de la suite `prl` es otro y no hace falta un tercero).
 */
const famUnit: ShellScreen = {
  module: 'fam-unit',
  path: '/familias',
  names: { 'es-ES': 'Familias', en: 'Families', de: 'Familien', fr: 'Familles' },
}
const prl: ShellScreen = {
  module: 'prl',
  path: '/conserjeria',
  names: { 'es-ES': 'Conserjería', en: 'Front desk', de: 'Empfang', fr: 'Accueil' },
}

registerShellTransversalTests(
  'fam-unit y prl',
  [famUnit, prl],
  () => ({
    email: process.env.E2E_ADMIN_EMAIL ?? '',
    password: process.env.E2E_ADMIN_PASSWORD ?? '',
  }),
  { narrow: [famUnit, prl] },
)
