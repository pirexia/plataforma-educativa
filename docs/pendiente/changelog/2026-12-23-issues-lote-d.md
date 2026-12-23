## 2026-12-23 · `fix`: lote de issues (#950, #960, #817, #305, #304, #945, #758, #818)

- El acceso espera a la cookie CSRF antes de enviar: se acaba el `419` al pulsar «Entrar» muy pronto (#817).
- Un `403` de `GET /me` ya no encadena recargas de `/me` (#305); perder la sesión al reintentar o desde un muro lleva a `/entrar` sin pasar por «Sin acceso» (#304).
- Al agotar el límite de exportaciones, la pantalla muestra el motivo y la espera que envía la API (#945).
- `infra/garage/init.sh` ya no vuelve a aplicar un *layout* existente, causa del fallo intermitente «Invalid new layout version» (#758, #818).
- El E2E del backoffice `CA-BOUI-007` deja de ser intermitente (#950, #960).
