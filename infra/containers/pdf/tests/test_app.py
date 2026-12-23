"""Pruebas del envoltorio (ADR-078 §6.2; CA-PDF-003, -004, -005, -009 de REQ-CORE/servicio-pdf.md).

Necesitan WeasyPrint instalado: se ejecutan dentro de la imagen del servicio.
  docker run --rm -v "$PWD/infra/containers/pdf/tests:/tests:ro,z" IMAGEN python -m unittest discover -s /tests
"""

import base64
import io
import json
import os
import shutil
import socket
import struct
import sys
import tempfile
import unittest
import zlib
from unittest import mock

sys.path.insert(0, os.environ.get('PDF_APP_DIR', '/app'))

import app as service  # noqa: E402

PNG = base64.b64decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'
)
SVG = b'<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>'
EPS = b'%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 0 0 10 10\nshowpage\n'
MARKER = 'MARCADORSECRETO7431'


def asset(content_type, content):
    return {'type': content_type, 'content': base64.b64encode(content).decode()}


def body(**overrides):
    payload = {
        'html': '<!doctype html><html lang="es-ES"><head><title>t</title></head><body><h1>Hola ñ ç ß œ € ·</h1></body></html>',
        'css': '@page { size: A4; margin: 15mm } body { font-family: "Noto Sans" }',
        'locale': 'es-ES',
        'profile': 'accessible',
        'title': 'Documento de prueba',
        'assets': {},
    }
    payload.update(overrides)

    return json.dumps(payload).encode()


def call(raw, method='POST', path='/render', content_length='auto', stream=None):
    environ = {'REQUEST_METHOD': method, 'PATH_INFO': path, 'wsgi.input': stream or io.BytesIO(raw)}
    if content_length == 'auto':
        environ['CONTENT_LENGTH'] = str(len(raw))
    elif content_length is not None:
        environ['CONTENT_LENGTH'] = content_length
    result = {}

    def start_response(status, headers):
        result['status'] = int(status.split()[0])
        result['headers'] = dict(headers)

    result['body'] = b''.join(service.app(environ, start_response))

    return result


class UnreadableStream:
    def read(self, *args):
        raise AssertionError('the body must not be read')


class NoNetwork(unittest.TestCase):
    """Ninguna prueba puede abrir una conexión: el motor no pide nada a la red."""

    def setUp(self):
        self.attempts = []

        def refuse(*args, **kwargs):
            self.attempts.append(args)
            raise OSError('network disabled in tests')

        for target in ('socket.socket.connect', 'socket.create_connection', 'socket.getaddrinfo'):
            patcher = mock.patch(target, refuse)
            patcher.start()
            self.addCleanup(patcher.stop)
        self.log = io.StringIO()
        patcher = mock.patch('sys.stdout', self.log)
        patcher.start()
        self.addCleanup(patcher.stop)

    def assertCode(self, response, status, code):
        self.assertEqual((response['status'], json.loads(response['body'])), (status, {'code': code}))
        self.assertEqual(self.attempts, [])


class RenderTest(NoNetwork):
    def test_both_profiles_and_four_languages_render(self):
        for profile in ('accessible', 'archival'):
            for locale in ('es-ES', 'en', 'de', 'fr'):
                response = call(body(profile=profile, locale=locale))
                self.assertEqual(response['status'], 200, (profile, locale, response['body']))
                self.assertTrue(response['body'].startswith(b'%PDF-'))
                self.assertEqual(response['headers']['X-Pdf-Pages'], '1')
                self.assertEqual(response['headers']['X-Pdf-Profile'], profile)

    def test_declared_assets_are_used_by_name(self):
        html = '<html lang="es-ES"><body><img src="logo.png" alt="a"><img src="mark.svg" alt="b">x</body></html>'
        assets = {'logo.png': asset('image/png', PNG), 'mark.svg': asset('image/svg+xml', SVG)}
        response = call(body(html=html, assets=assets, css='body { background: url(logo.png) }'))
        self.assertEqual(response['status'], 200, response['body'])

    def test_every_non_declared_resource_stops_the_render(self):
        # CA-PDF-003
        secret = tempfile.NamedTemporaryFile(suffix='.png', delete=False)
        secret.write(PNG)
        secret.close()
        self.addCleanup(os.unlink, secret.name)
        urls = [
            'http://example.com/a.png', 'https://example.com/a.png', 'ftp://example.com/a.png',
            f'file://{secret.name}', secret.name, 'file:///etc/passwd', 'http://169.254.169.254/latest',
            '//example.com/a.png', 'missing.png', './logo.png', '../logo.png', 'asset:///logo.png',
            'data:image/png;base64,' + base64.b64encode(PNG).decode(),
        ]
        assets = {'logo.png': asset('image/png', PNG)}
        templates = {
            'img': lambda url: (f'<img src="{url}" alt="a">', ''),
            'css url': lambda url: ('<p>x</p>', f'p {{ background: url("{url}") }}'),
            'import': lambda url: ('<p>x</p>', f'@import url("{url}");'),
            'link': lambda url: (f'<link rel="stylesheet" href="{url}"><p>x</p>', ''),
            'attachment': lambda url: (f'<link rel="attachment" href="{url}"><p>x</p>', ''),
            'base': lambda url: (f'<base href="http://example.com/"><img src="{url}" alt="a">', ''),
            'inline style': lambda url: (f'<p style="background-image: url(\'{url}\')">x</p>', ''),
        }
        for kind, template in templates.items():
            for url in urls:
                if kind == 'base' and url.startswith('data:'):
                    continue
                with self.subTest(kind=kind, url=url):
                    html, css = template(url)
                    self.assertCode(call(body(html=html, css=css, assets=assets)), 422, 'resource_missing')

    def test_resources_cited_from_inside_an_svg_asset_are_refused(self):
        for url in ('file:///etc/passwd', 'http://example.com/a.png'):
            with self.subTest(url=url):
                svg = (f'<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
                       f'<image href="{url}" width="10" height="10"/></svg>').encode()
                html = '<img src="m.svg" alt="a">'
                response = call(body(html=html, assets={'m.svg': asset('image/svg+xml', svg)}))
                self.assertCode(response, 422, 'resource_missing')

    def test_eps_and_disallowed_types_are_rejected(self):
        # CA-PDF-004
        svg_doctype = b'<!DOCTYPE svg [<!ENTITY a "b">]><svg xmlns="http://www.w3.org/2000/svg"/>'
        cases = {
            'eps': asset('application/postscript', EPS),
            'eps as png': asset('image/png', EPS),
            'eps as jpeg': asset('image/jpeg', EPS),
            'eps as svg': asset('image/svg+xml', EPS),
            'truncated png': asset('image/png', PNG[:20]),
            'gif': asset('image/gif', b'GIF89a'),
            'webp': asset('image/webp', b'RIFF0000WEBP'),
            'svg with doctype': asset('image/svg+xml', svg_doctype),
            'not an svg root': asset('image/svg+xml', b'<html/>'),
            'bad base64': {'type': 'image/png', 'content': '***'},
            'extra key': {'type': 'image/png', 'content': '', 'url': 'x'},
        }
        for name, spec in cases.items():
            with self.subTest(name):
                self.assertCode(call(body(assets={'a.png': spec})), 400, 'invalid_request')
        self.assertIsNone(shutil.which('gs'))

    def test_decoding_limits(self):
        # #990: un fichero pequeño no puede expandirse sin tope (píxeles por imagen, en total y tamaño del SVG).
        def huge_png(side):
            header = struct.pack('>IIBBBBB', side, side, 8, 2, 0, 0, 0)
            chunk = lambda kind, data: (struct.pack('>I', len(data)) + kind + data
                                        + struct.pack('>I', zlib.crc32(kind + data)))
            return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', header) + chunk(b'IDAT', zlib.compress(b'\x00'))
                    + chunk(b'IEND', b''))

        big_svg = SVG.replace(b'</svg>', b'<rect/>' * 80_000 + b'</svg>')
        cases = [
            {'a.png': asset('image/png', huge_png(9000))},
            {f'{n}.png': asset('image/png', huge_png(3000)) for n in range(3)},
            {'a.svg': asset('image/svg+xml', big_svg)},
        ]
        for assets in cases:
            self.assertCode(call(body(assets=assets)), 400, 'invalid_request')

    def test_svg_doctype_is_rejected_in_any_encoding(self):
        # #991: la DTD la detecta el analizador, no una búsqueda de bytes ASCII.
        doc = ('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "x">]>'
               '<svg xmlns="http://www.w3.org/2000/svg">&a;</svg>')
        for encoding in ('utf-8', 'utf-16', 'utf-16-le'):
            response = call(body(assets={'a.svg': asset('image/svg+xml', doc.encode(encoding))}))
            self.assertCode(response, 400, 'invalid_request')

    def test_asset_names_cannot_be_paths(self):
        for name in ('../a.png', '/a.png', 'a/b.png', 'http:a.png', '', '.hidden', 'a' * 101):
            with self.subTest(name):
                response = call(body(assets={name: asset('image/png', PNG)}))
                self.assertCode(response, 400, 'invalid_request')

    def test_invalid_payloads(self):
        cases = [
            b'', b'{', b'[]', b'"x"', b'\xff', b'[' * 100000,
            body(locale='it'), body(profile='pdf/x'), body(title=''), body(html=''), body(css=5),
            body(assets=[1]), body(extra='1'), body(html=None),
        ]
        for raw in cases:
            with self.subTest(raw[:40]):
                self.assertCode(call(raw), 400, 'invalid_request')

    def test_body_limit_is_checked_before_reading(self):
        # CA-PDF-005
        for declared in (None, '', 'abc', '-1', '²', str(service.MAX_BODY + 1)):
            with self.subTest(declared):
                response = call(b'', content_length=declared, stream=UnreadableStream())
                self.assertCode(response, 413, 'too_large')

    def test_short_body_is_invalid(self):
        self.assertCode(call(b'{}', content_length='10'), 400, 'invalid_request')

    def test_engine_failure_is_typed_and_silent(self):
        with mock.patch.object(service, 'render', side_effect=RuntimeError(MARKER)):
            response = call(body())
        self.assertCode(response, 422, 'render_failed')
        self.assertNotIn(MARKER, self.log.getvalue())

    def test_health_and_unknown_routes(self):
        self.assertEqual(call(b'', method='GET', path='/healthz')['status'], 200)
        self.assertEqual(call(b'', method='POST', path='/healthz')['status'], 405)
        self.assertEqual(call(b'', method='GET', path='/render')['status'], 405)
        self.assertEqual(call(b'', method='GET', path='/')['status'], 404)


class LogTest(unittest.TestCase):
    def test_nothing_of_the_document_reaches_the_logs(self):
        # CA-PDF-009: a nivel de descriptor, para cazar también lo que escriban las librerías en C.
        ok = body(html=f'<p>{MARKER}</p><img src="{MARKER}.png" alt="{MARKER}">', title=MARKER,
                  css=f'p {{ {MARKER}: 1; font-family: {MARKER} }}',
                  assets={f'{MARKER}.png': asset('image/png', PNG)})
        ko = body(html=f'<img src="http://example.com/{MARKER}" alt="a">', title=MARKER)
        with tempfile.TemporaryFile() as captured:
            sys.stdout.flush()
            sys.stderr.flush()
            saved = os.dup(1), os.dup(2)
            os.dup2(captured.fileno(), 1)
            os.dup2(captured.fileno(), 2)
            try:
                statuses = [call(ok)['status'], call(ko)['status']]
                sys.stdout.flush()
                sys.stderr.flush()
            finally:
                os.dup2(saved[0], 1)
                os.dup2(saved[1], 2)
                os.close(saved[0])
                os.close(saved[1])
            captured.seek(0)
            output = captured.read().decode(errors='replace')
        self.assertEqual(statuses, [200, 422])
        self.assertIn('"code": "ok"', output)
        self.assertIn('"code": "resource_missing"', output)
        self.assertNotIn(MARKER, output)


if __name__ == '__main__':
    unittest.main()
