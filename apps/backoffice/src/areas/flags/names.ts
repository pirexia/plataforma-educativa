/** Textos de un *flag*: la API manda claves (`name_key`, `description_key`); sin traducción en la SPA se muestra la clave. */
import { useI18n } from 'vue-i18n'

export function useFlagTexts() {
  const { t, te, locale } = useI18n()

  const text = (key: string): string => (te(key, locale.value) ? t(key) : key)

  const moduleName = (code: string | null): string => {
    if (code === null) {
      return t('modules.core')
    }

    return te(`modules.${code}`, locale.value) ? t(`modules.${code}`) : code
  }

  return { text, moduleName }
}
