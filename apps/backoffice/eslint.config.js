import pluginVue from 'eslint-plugin-vue'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import vueEslintConfigPrettier from '@vue/eslint-config-prettier'

export default defineConfigWithVueTs(
  {
    name: 'app/files-to-lint',
    files: ['**/*.{ts,mts,tsx,vue}'],
  },
  {
    name: 'app/files-to-ignore',
    ignores: ['**/dist/**', '**/dist-ssr/**', '**/coverage/**', '**/playwright-report/**'],
  },
  pluginVue.configs['flat/essential'],
  vueTsConfigs.recommended,
  vueEslintConfigPrettier,
  {
    // shadcn-vue nombra sus componentes en una palabra (Button, Input...).
    name: 'app/shadcn-vue-ui',
    files: ['src/components/ui/**/*.vue'],
    rules: {
      'vue/multi-word-component-names': 'off',
    },
  },
  {
    // CA-BOUI-002: nada se importa de apps/web. El test de arquitectura (src/architecture.spec.ts) lo comprueba además
    // resolviendo cada ruta relativa.
    name: 'app/no-web-imports',
    files: ['src/**/*.{ts,vue}'],
    rules: {
      'no-restricted-imports': ['error', { patterns: ['**/apps/web/**', '**/../web/**'] }],
    },
  },
)
