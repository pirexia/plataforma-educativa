"""Envoltorio WSGI del servicio de PDF (ADR-078 §3.2 y §3.2.1; docs/modulos/REQ-CORE/servicio-pdf.md §3.1).

POST /render  JSON {html, css, locale, profile, title, assets} -> application/pdf
GET  /healthz

Reglas: el motor no pide nada a la red ni al disco (solo sirve los recursos que viajan en la petición); no hay estado
entre peticiones; ni las respuestas de error ni los registros llevan contenido, títulos, nombres de recursos o trazas.
Gunicorn pone el puerto, el tiempo máximo y el reciclado: aquí no se reimplementa nada de eso.
"""

import base64
import binascii
import io
import json
import logging
import re
import sys
import time
import uuid
import warnings
from xml.etree import ElementTree
from xml.parsers import expat

from PIL import Image
from weasyprint import CSS, HTML
from weasyprint.urls import FatalURLFetchingError, URLFetcher, URLFetcherResponse

MAX_BODY = 8 * 1024 * 1024
# Topes de decodificación (issue #990): un recurso pequeño puede expandirse hasta agotar los 512 MB.
MAX_IMAGE_PIXELS = 12_000_000
MAX_TOTAL_PIXELS = 24_000_000
MAX_SVG_BYTES = 512 * 1024
LOCALES = frozenset({'es-ES', 'en', 'de', 'fr'})
# Perfil propio -> variante del motor (ADR-078 §7.2). El nivel «a» exige etiquetado.
PROFILES = {'accessible': 'pdf/ua-1', 'archival': 'pdf/a-3a'}
FIELDS = frozenset({'html', 'css', 'locale', 'profile', 'title', 'assets'})
ASSET_NAME = re.compile(r'[A-Za-z0-9][A-Za-z0-9._-]{0,99}')
RASTER = {'image/png': (b'\x89PNG\r\n\x1a\n', 'PNG'), 'image/jpeg': (b'\xff\xd8\xff', 'JPEG')}
SVG_TYPE = 'image/svg+xml'
# Base que no es «relativa» para urljoin: una referencia relativa llega al recuperador tal cual, sin esquema.
BASE_URL = 'asset:///'

# El motor y sus librerías registran URL, nombres de recurso y fragmentos de CSS: se silencian (ADR-078 §6.2, nº 7).
for _name in ('weasyprint', 'fontTools', 'PIL'):
    _logger = logging.getLogger(_name)
    _logger.disabled = True
    _logger.propagate = False
    _logger.setLevel(logging.CRITICAL + 1)
warnings.simplefilter('ignore')


class InvalidRequest(Exception):
    pass


class DeclaredAssetsFetcher(URLFetcher):
    """Sirve solo los recursos declarados en la petición. Todo lo demás (http, file, data, rutas) detiene el render."""

    def __init__(self, assets):
        super().__init__(allowed_protocols=(), allow_redirects=False, fail_on_errors=True)
        self._assets = assets
        self.rejected = False

    def fetch(self, url, headers=None):
        asset = self._assets.get(url)
        if asset is None:
            # Se anota además de lanzar: el motor captura BaseException al dibujar un SVG y la excepción se perdería.
            self.rejected = True
            raise FatalURLFetchingError('resource not declared')
        content_type, content = asset
        return URLFetcherResponse(url, content, {'Content-Type': content_type})


def _forbid_doctype(*_):
    raise InvalidRequest


def _check_svg(content):
    """Sin DTD (issue #991): lo detecta el propio analizador, sea cual sea la codificación del fichero."""
    if len(content) > MAX_SVG_BYTES:
        raise InvalidRequest
    parser = expat.ParserCreate()
    parser.StartDoctypeDeclHandler = _forbid_doctype
    try:
        parser.Parse(content, True)
        root = ElementTree.fromstring(content)
    except (expat.ExpatError, ElementTree.ParseError, ValueError, LookupError):
        raise InvalidRequest from None
    if root.tag != '{http://www.w3.org/2000/svg}svg':
        raise InvalidRequest


def _decode_asset(spec):
    """Devuelve (tipo, contenido, píxeles)."""
    if not isinstance(spec, dict) or set(spec) != {'type', 'content'}:
        raise InvalidRequest
    content_type, encoded = spec['type'], spec['content']
    if not isinstance(content_type, str) or not isinstance(encoded, str):
        raise InvalidRequest
    try:
        content = base64.b64decode(encoded, validate=True)
    except (binascii.Error, ValueError):
        raise InvalidRequest from None

    # Tipo real y no el declarado: Pillow abriría un EPS etiquetado como PNG.
    pixels = 0
    if content_type in RASTER:
        magic, pillow_format = RASTER[content_type]
        if not content.startswith(magic):
            raise InvalidRequest
        try:
            with Image.open(io.BytesIO(content), formats=[pillow_format]) as image:
                pixels = image.width * image.height
                if pixels > MAX_IMAGE_PIXELS:
                    raise InvalidRequest
                image.verify()
        except Exception:
            raise InvalidRequest from None
    elif content_type == SVG_TYPE:
        _check_svg(content)
    else:
        raise InvalidRequest

    return content_type, content, pixels


def parse_payload(raw):
    try:
        payload = json.loads(raw.decode('utf-8'))
    except (UnicodeDecodeError, ValueError, RecursionError):
        raise InvalidRequest from None
    if not isinstance(payload, dict) or not set(payload) <= FIELDS:
        raise InvalidRequest

    for field in ('html', 'locale', 'profile', 'title'):
        if not isinstance(payload.get(field), str) or not payload[field]:
            raise InvalidRequest
    if not isinstance(payload.get('css', ''), str):
        raise InvalidRequest
    if payload['locale'] not in LOCALES or payload['profile'] not in PROFILES:
        raise InvalidRequest

    assets = payload.get('assets') or {}
    if not isinstance(assets, dict):
        raise InvalidRequest
    decoded = {}
    total_pixels = 0
    for name, spec in assets.items():
        if not ASSET_NAME.fullmatch(name):
            raise InvalidRequest
        content_type, content, pixels = _decode_asset(spec)
        total_pixels += pixels
        if total_pixels > MAX_TOTAL_PIXELS:
            raise InvalidRequest
        decoded[name] = content_type, content
    payload['assets'] = decoded

    return payload


def render(payload, fetcher):
    """Devuelve (bytes del PDF, número de páginas)."""
    options = {'pdf_variant': PROFILES[payload['profile']], 'pdf_tags': True}
    stylesheets = []
    if payload.get('css'):
        stylesheets.append(CSS(string=payload['css'], base_url=BASE_URL, url_fetcher=fetcher))
    html = HTML(string=payload['html'], base_url=BASE_URL, url_fetcher=fetcher)
    document = html.render(stylesheets=stylesheets, **options)
    document.metadata.title = payload['title']
    document.metadata.lang = payload['locale']

    return document.write_pdf(**options), len(document.pages)


def _log(request_id, status, code, started, bytes_in, bytes_out=0, pages=0):
    line = {
        'request': request_id,
        'status': status,
        'code': code,
        'ms': int((time.monotonic() - started) * 1000),
        'bytes_in': bytes_in,
        'bytes_out': bytes_out,
        'pages': pages,
    }
    sys.stdout.write(json.dumps(line) + '\n')
    sys.stdout.flush()


def _respond(start_response, status, body, content_type, extra=()):
    reasons = {
        200: 'OK', 400: 'Bad Request', 404: 'Not Found', 405: 'Method Not Allowed',
        413: 'Payload Too Large', 422: 'Unprocessable Entity',
    }
    headers = [('Content-Type', content_type), ('Content-Length', str(len(body))), *extra]
    start_response(f'{status} {reasons[status]}', headers)

    return [body]


def _error(start_response, status, code):
    return _respond(start_response, status, json.dumps({'code': code}).encode(), 'application/json')


def app(environ, start_response):
    path = environ.get('PATH_INFO', '')
    method = environ.get('REQUEST_METHOD', '')

    if path == '/healthz':
        if method != 'GET':
            return _error(start_response, 405, 'invalid_request')
        return _respond(start_response, 200, b'{"status":"ok"}', 'application/json')
    if path != '/render':
        return _error(start_response, 404, 'invalid_request')
    if method != 'POST':
        return _error(start_response, 405, 'invalid_request')

    started = time.monotonic()
    request_id = uuid.uuid4().hex[:12]

    def fail(status, code, bytes_in=0):
        _log(request_id, status, code, started, bytes_in)
        return _error(start_response, status, code)

    # Gunicorn no limita el cuerpo: se rechaza por Content-Length antes de leer un solo byte (ADR-078 §3.2.1).
    declared = environ.get('CONTENT_LENGTH') or ''
    if not declared.isascii() or not declared.isdigit() or int(declared) > MAX_BODY:
        return fail(413, 'too_large')
    length = int(declared)

    raw = environ['wsgi.input'].read(length)
    if len(raw) != length:
        return fail(400, 'invalid_request', len(raw))

    fetcher = None
    try:
        payload = parse_payload(raw)
        fetcher = DeclaredAssetsFetcher(payload['assets'])
        pdf, pages = render(payload, fetcher)
    except InvalidRequest:
        return fail(400, 'invalid_request', length)
    except FatalURLFetchingError:
        return fail(422, 'resource_missing', length)
    except Exception:
        return fail(422, 'resource_missing' if fetcher and fetcher.rejected else 'render_failed', length)

    if fetcher.rejected:
        return fail(422, 'resource_missing', length)

    _log(request_id, 200, 'ok', started, length, len(pdf), pages)

    return _respond(start_response, 200, pdf, 'application/pdf', (
        ('X-Pdf-Pages', str(pages)),
        ('X-Pdf-Profile', payload['profile']),
    ))
