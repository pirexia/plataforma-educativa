/** Nombre traducido de un módulo (`modules.<code>`, el `name_key` de la API). Un código sin traducción se muestra tal cual. */
import { useI18n } from 'vue-i18n'

export function useModuleNames() {
  const { t, te, locale } = useI18n()

  const name = (code: string): string =>
    te(`modules.${code}`, locale.value) ? t(`modules.${code}`) : code

  const names = (codes: readonly string[]): string => codes.map(name).join(', ')

  return { name, names }
}
