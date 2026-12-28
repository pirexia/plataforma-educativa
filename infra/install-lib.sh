#!/usr/bin/env bash
# Funciones de install.sh (ADR-080 §3.5), en fichero aparte para poder
# probarlas sin systemctl ni copiar unidades (infra/test-install-env.sh).
# Se carga con `source`; no ejecuta nada por sí mismo. Cada función
# escribe el error en stderr y devuelve 1, sin imprimir valores sensibles.

ACME_CA_STAGING="https://acme-staging-v02.api.letsencrypt.org/directory"
ACME_CA_PRODUCTION="https://acme-v02.api.letsencrypt.org/directory"
# Imagen de Traefik definida en UN solo sitio (Image= y ExecStartPre de
# traefik.container).
TRAEFIK_IMAGE="docker.io/library/traefik:v3.7.19@sha256:a6c0194dda77bcb804824580f36fa7edc56e315b1acfe933366c8b52844a78a4"

# Lectura simple de valores del env file, sin exportarlo entero. Una clave
# ausente devuelve cadena vacía (no aborta con pipefail).
env_value() {
    { grep -E "^${1}=" "$ENV_FILE" || true; } | tail -n1 | cut -d= -f2-
}

# IPv4 de cuatro octetos 0-255 (sin ceros a la izquierda de más de 3 dígitos).
ipv4_valid() {
    local a="$1" o
    [[ "$a" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] || return 1
    local IFS=.
    for o in $a; do
        [[ "$((10#$o))" -le 255 ]] || return 1
    done
    return 0
}

# IPv6: solo [0-9A-Fa-f:], grupos de 1-4 hex, a lo sumo un `::`, 8 grupos
# (como mucho 7 con `::`); admite un cuarteto final IPv4 (cuenta como 2 grupos).
ipv6_valid() {
    local a="$1" left right g n=0 dbl=0
    [[ "$a" == *:* ]] || return 1
    if [[ "$a" == *.* ]]; then
        ipv4_valid "${a##*:}" || return 1
        a="${a%:*}:0:0"
    fi
    [[ "$a" =~ ^[0-9A-Fa-f:]+$ ]] || return 1
    [[ "$a" != *:::* ]] || return 1
    if [[ "$a" == *::* ]]; then
        dbl=1
        left="${a%%::*}"; right="${a#*::}"
        [[ "$right" != *::* ]] || return 1
    else
        left="$a"; right=""
    fi
    local IFS=:
    for g in $left $right; do
        [[ "$g" =~ ^[0-9A-Fa-f]{1,4}$ ]] || return 1
        n=$((n + 1))
    done
    # `for` sobre cadena vacía no itera; los grupos vacíos intermedios se detectan abajo.
    if [[ "$dbl" -eq 1 ]]; then
        [[ "$n" -le 7 ]] || return 1
    else
        [[ "$n" -eq 8 ]] || return 1
    fi
    # Sin `::`, un `:` inicial o final o un grupo vacío (`a::b` ya excluido) no cuentan 8 grupos.
    [[ "$dbl" -eq 1 || ( "$a" != :* && "$a" != *: ) ]] || return 1
    return 0
}

# Una entrada: IP o IP/prefijo (IPv4 prefijo 0-32, IPv6 prefijo 0-128).
ip_entry_valid() {
    local entry="$1" addr prefix=""
    addr="${entry%%/*}"
    if [[ "$entry" == */* ]]; then
        prefix="${entry#*/}"
        [[ "$prefix" =~ ^[0-9]{1,3}$ ]] || return 1
    fi
    if [[ "$addr" == *:* ]]; then
        ipv6_valid "$addr" || return 1
        [[ -z "$prefix" || "$((10#$prefix))" -le 128 ]] || return 1
    else
        ipv4_valid "$addr" || return 1
        [[ -z "$prefix" || "$((10#$prefix))" -le 32 ]] || return 1
    fi
    return 0
}

# validate_ip_list <nombre> <valor>: lista de IP o CIDR (IPv4/IPv6) separadas por
# comas, sin elementos vacíos (ni coma inicial, final o doble).
validate_ip_list() {
    local name="$1" list="$2" entry
    local -a entries
    if [[ "$list" == ,* || "$list" == *, || "$list" == *,,* ]]; then
        echo "$name de $ENV_FILE tiene una entrada que no es IP ni CIDR (separadas por comas, sin espacios)." >&2
        return 1
    fi
    IFS=',' read -r -a entries <<<"$list"
    for entry in "${entries[@]}"; do
        if ! ip_entry_valid "$entry"; then
            echo "$name de $ENV_FILE tiene una entrada que no es IP ni CIDR (separadas por comas, sin espacios)." >&2
            return 1
        fi
    done
}

# Lee y valida TENANCY_BASE_DOMAIN, BACKOFFICE_HOST, BACKOFFICE_ALLOWED_IPS,
# TENANT_ALLOWED_IPS (obligatoria),
# ACME_EMAIL y ACME_CA_SERVER (con valor por defecto: entorno de pruebas).
load_and_validate_config() {
    local host_re='^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$'
    local email_re='^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$'

    TENANCY_BASE_DOMAIN="$(env_value TENANCY_BASE_DOMAIN)"
    BACKOFFICE_HOST="$(env_value BACKOFFICE_HOST)"
    BACKOFFICE_ALLOWED_IPS="$(env_value BACKOFFICE_ALLOWED_IPS)"
    TENANT_ALLOWED_IPS="$(env_value TENANT_ALLOWED_IPS)"
    ACME_EMAIL="$(env_value ACME_EMAIL)"
    ACME_CA_SERVER="$(env_value ACME_CA_SERVER)"
    ACME_CA_SERVER="${ACME_CA_SERVER:-$ACME_CA_STAGING}"
    WEB_CSP_IMG_ORIGINS="$(env_value WEB_CSP_IMG_ORIGINS)"
    WEB_CSP_IMG_ORIGINS="${WEB_CSP_IMG_ORIGINS:-https:}"
    # #677: va dentro de una cabecera de nginx y de un sed: solo `https:` u orígenes https separados por un espacio.
    local origin_re='(https:|https://[A-Za-z0-9.-]+(:[0-9]{1,5})?)'
    if [[ ! "$WEB_CSP_IMG_ORIGINS" =~ ^$origin_re( $origin_re)*$ ]]; then
        echo "WEB_CSP_IMG_ORIGINS de $ENV_FILE solo admite 'https:' u orígenes https://host[:puerto] separados por un espacio." >&2
        return 1
    fi

    if [[ -z "$TENANCY_BASE_DOMAIN" || -z "$BACKOFFICE_HOST" ]]; then
        echo "TENANCY_BASE_DOMAIN y BACKOFFICE_HOST tienen que estar fijados en $ENV_FILE" >&2
        echo "(operacion.md §0.4, RN-BO-49: BACKOFFICE_HOST nunca puede ser subdominio de TENANCY_BASE_DOMAIN)." >&2
        return 1
    fi
    if [[ ! "$TENANCY_BASE_DOMAIN" =~ $host_re ]]; then
        echo "TENANCY_BASE_DOMAIN de $ENV_FILE no es un nombre de dominio válido (minúsculas, dígitos, puntos y guiones)." >&2
        return 1
    fi
    if [[ ! "$BACKOFFICE_HOST" =~ $host_re ]]; then
        echo "BACKOFFICE_HOST de $ENV_FILE no es un nombre de dominio válido (minúsculas, dígitos, puntos y guiones)." >&2
        return 1
    fi
    if [[ -n "$BACKOFFICE_ALLOWED_IPS" ]]; then
        validate_ip_list BACKOFFICE_ALLOWED_IPS "$BACKOFFICE_ALLOWED_IPS" || return 1
    fi
    # #693, INV-002: cerrada por defecto. Sin valor no se instala (a diferencia
    # de la del backoffice, no se admite vacío): producción pone 0.0.0.0/0,::/0
    # de forma explícita, nunca por omisión.
    if [[ -z "$TENANT_ALLOWED_IPS" ]]; then
        echo "TENANT_ALLOWED_IPS tiene que estar fijado en $ENV_FILE (lista blanca de IP de las rutas de los centros; en producción, 0.0.0.0/0,::/0 de forma explícita)." >&2
        return 1
    fi
    validate_ip_list TENANT_ALLOWED_IPS "$TENANT_ALLOWED_IPS" || return 1
    if [[ -z "$ACME_EMAIL" ]]; then
        echo "ACME_EMAIL tiene que estar fijado en $ENV_FILE (email de la cuenta ACME, ADR-080 §3.5)." >&2
        return 1
    fi
    if [[ ! "$ACME_EMAIL" =~ $email_re ]]; then
        echo "ACME_EMAIL de $ENV_FILE no tiene formato de correo válido." >&2
        return 1
    fi
    if [[ "$ACME_CA_SERVER" != "$ACME_CA_STAGING" && "$ACME_CA_SERVER" != "$ACME_CA_PRODUCTION" ]]; then
        echo "ACME_CA_SERVER de $ENV_FILE no está permitido: solo $ACME_CA_STAGING o $ACME_CA_PRODUCTION." >&2
        return 1
    fi
    return 0
}

# Fichero del token de Cloudflare: existe, permisos exactos 600 y propietario
# el usuario que ejecuta el script. Nunca se lee ni se imprime su contenido.
# La comprobación ocurre en el instalador y el uso en el arranque de la unidad
# (hay una ventana entre ambos): se asume un host de un solo operador.
check_token_file() {
    local info mode owner
    if [[ ! -f "$TRAEFIK_ENV_FILE" ]]; then
        echo "No existe $TRAEFIK_ENV_FILE (plantilla: infra/quadlet/plataforma-traefik.env.example); Traefik no podría emitir el certificado." >&2
        return 1
    fi
    info="$(stat -L -c '%a %U' "$TRAEFIK_ENV_FILE")"
    mode="${info%% *}"
    owner="${info#* }"
    if [[ "$mode" != "600" ]]; then
        echo "$TRAEFIK_ENV_FILE debe tener permisos 600 (contiene un token): chmod 600 $TRAEFIK_ENV_FILE" >&2
        return 1
    fi
    if [[ "$owner" != "$(id -un)" ]]; then
        echo "$TRAEFIK_ENV_FILE debe pertenecer a $(id -un) (el usuario que ejecuta el instalador), no a $owner." >&2
        return 1
    fi
    return 0
}

# Aviso (no error) si se instala una versión de producción (X.Y.Z) con el
# servidor ACME de pruebas.
warn_acme_staging_in_production() {
    if [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ && "$ACME_CA_SERVER" == "$ACME_CA_STAGING" ]]; then
        echo "AVISO: tag de producción ($1) con el servidor ACME de PRUEBAS: los certificados no serán de confianza. Fija ACME_CA_SERVER en $ENV_FILE." >&2
    fi
    return 0
}

# Prepara el directorio de init de PostgreSQL con los scripts del repositorio
# (sin secretos: las contraseñas llegan al contenedor por las variables
# TENANCY_*_PASSWORD de plataforma-postgres.env). Idempotente; solo se
# ejecutan en la inicialización de un volumen nuevo.
prepare_postgres_init() {
    local src="$1" dest="$2" info mode owner f name keep
    if [[ -L "$dest" ]]; then
        echo "$dest es un enlace simbólico: no se sigue (ADR-080 §3.4). Retíralo y vuelve a instalar." >&2
        return 1
    fi
    mkdir -p "$dest"
    [[ ! -L "$dest" ]] || { echo "$dest es un enlace simbólico: no se sigue." >&2; return 1; }
    info="$(stat -c '%a %U' "$dest")"
    mode="${info%% *}"
    owner="${info#* }"
    if [[ "$owner" != "$(id -un)" ]]; then
        echo "$dest debe pertenecer a $(id -un) (root en modo sistema), no a $owner." >&2
        return 1
    fi
    if (( (8#$mode & 8#022) != 0 )); then
        echo "$dest es escribible por grupo u otros (modo $mode): como mucho 0755." >&2
        return 1
    fi
    # Elimina lo que no sea del repositorio (solo ficheros o enlaces de primer nivel).
    for f in "$dest"/* "$dest"/.[!.]*; do
        [[ -e "$f" || -L "$f" ]] || continue
        name="$(basename "$f")"
        keep=""
        [[ -e "$src/$name" ]] && keep=1
        [[ -n "$keep" ]] || rm -f -- "$f"
    done
    for f in "$src"/*; do
        name="$(basename "$f")"
        rm -f -- "$dest/$name"
        if [[ "$name" == *.sh ]]; then install -m 0755 "$f" "$dest/$name"; else install -m 0644 "$f" "$dest/$name"; fi
    done
}

# Renderiza las unidades Quadlet de $1 en $2 sustituyendo los tokens con los
# valores ya cargados (TENANCY_*, ACME_*, BACKOFFICE_*, TRAEFIK_*, ENV_DIR,
# POSTGRES_INIT_DIR) y la versión $3. Único sitio con el `sed`.
render_units() {
    local src="$1" dest="$2" tag="$3" unit name escaped
    # Punto como [.] y no \. : Quadlet descarta en silencio un Label= con barra invertida (#701).
    escaped="${TENANCY_BASE_DOMAIN//./[.]}"
    mkdir -p "$dest"
    for unit in "$src"/*.container "$src"/*.network "$src"/*.volume; do
        name="$(basename "$unit")"
        # Mailpit es opt-in (--with-mailpit): sin la opción no se renderiza.
        # Una unidad ya instalada en $dest no se toca.
        [[ "$name" != "mailpit.container" || "${WITH_MAILPIT:-0}" == "1" ]] || continue
        # __TAG__ es el punto de variación original (ADR-037 §6.1); el resto
        # son su misma forma, no un sistema de plantillado nuevo.
        sed \
            -e "s/__TAG__/$tag/g" \
            -e "s/__TENANCY_BASE_DOMAIN_ESCAPED__/$escaped/g" \
            -e "s/__TENANCY_BASE_DOMAIN__/$TENANCY_BASE_DOMAIN/g" \
            -e "s|__TRAEFIK_IMAGE__|$TRAEFIK_IMAGE|g" \
            -e "s|__ACME_EMAIL__|$ACME_EMAIL|g" \
            -e "s|__ACME_CA_SERVER__|$ACME_CA_SERVER|g" \
            -e "s|__TRAEFIK_ENV_FILE__|$TRAEFIK_ENV_FILE|g" \
            -e "s|__ENV_DIR__|$ENV_DIR|g" \
            -e "s|__POSTGRES_INIT_DIR__|$POSTGRES_INIT_DIR|g" \
            -e "s/__BACKOFFICE_HOST__/$BACKOFFICE_HOST/g" \
            -e "s|__BACKOFFICE_ALLOWED_IPS__|$BACKOFFICE_ALLOWED_IPS|g" \
            -e "s|__TENANT_ALLOWED_IPS__|$TENANT_ALLOWED_IPS|g" \
            -e "s|__WEB_CSP_IMG_ORIGINS__|$WEB_CSP_IMG_ORIGINS|g" \
            "$unit" > "$dest/$name"
    done
}
