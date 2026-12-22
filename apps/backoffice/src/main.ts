import { createApp } from 'vue'

import './style.css'
import App from './App.vue'
import { initColorScheme } from './design-system/color-mode/useColorScheme'
import { i18n } from './i18n'
import router from './router'
import { installSessionHandlers } from './session/handlers'

// `design-system.md §8`: modo de color antes de montar. Sin marca de centro (`ADR-096` punto 6: neutros).
initColorScheme()
document.documentElement.lang = i18n.global.locale.value
installSessionHandlers(router)

createApp(App).use(router).use(i18n).mount('#app')
