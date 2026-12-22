/** Enlaza el cliente HTTP con el *router*: caducidad de sesión (`RN-BO-09`) y reautenticación (`RN-BO-08`). */
import type { Router } from 'vue-router'

import { setReauthenticationHandler, setUnauthorizedHandler } from '@/api/client'
import { finishReauthentication, requestReauthentication } from './reauthentication'
import { clearSession } from './session'

export function installSessionHandlers(router: Router): void {
  setReauthenticationHandler(requestReauthentication)
  setUnauthorizedHandler(() => {
    finishReauthentication(false)
    clearSession()

    const redirect = router.currentRoute.value.fullPath

    void router.push({ name: 'login', query: { expired: '1', redirect } })
  })
}
