# OPEN-090-15 (ADR-090, anexo §6.2): se descarta SOLO el paquete linux-libc-dev. Son las cabeceras del núcleo,
# que quedan en la imagen de la API porque install-php-extensions deja los paquetes -dev; no se ejecutan en el
# contenedor (el núcleo es el del host). .trivyignore no sirve: es global por CVE y no filtra por paquete.
# Solo lo usa el paso que decide el fallo; el SARIF se genera sin esta política. Retirar con la entrega E6.
package trivy

import rego.v1

default ignore := false

ignore if {
	input.PkgName == "linux-libc-dev"
}
