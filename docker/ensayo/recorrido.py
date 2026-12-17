"""Recorrido del ensayo: entra a Documenta y abre las pantallas principales (solo lee).

Uso: python3 recorrido.py <url-base> [--md salida.md]
Cuenta de demostracion: documento 1234567890, contrasena Cambiar2026.
Termina con codigo 1 si alguna pantalla no da lo esperado. Solo biblioteca estandar.
"""
import html as htmllib
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

PANTALLAS = [
    (None, 'documentos', 200), (None, 'admin/usuarios', 200),
    (None, 'auditoria', 200), (None, 'notificaciones', 200),
    ('DEMO · Calle', 'admin/turnos/colaboradores', 200),
    ('DEMO · Calle', 'admin/turnos/marcaciones', 200),
    ('DEMO · Calle', 'admin/turnos/en-turno', 200),
    ('DEMO · Calle', 'admin/turnos/derivaciones', 200),
    ('DEMO · Calle', 'admin/turnos/derivaciones/crear', 200),
    ('DEMO · Calle', 'admin/turnos/supervisiones', 200),
    ('DEMO · Calle', 'admin/turnos/cctv', 200),
    ('DEMO · Calle', 'admin/turnos/cctv/reporte', 200),
    ('DEMO · Básica', 'usuarios-hc', 200),
    ('DEMO · Básica', 'ingresos-egresos', 200),
    (None, 'documentos/abc', 404),
]


def main():
    args = sys.argv[1:]
    if not args:
        sys.exit(__doc__)
    base = args[0].rstrip('/')
    md = args[args.index('--md') + 1] if '--md' in args else None
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def pedir(ruta, datos=None):
        req = urllib.request.Request(
            base + ruta, headers={'Accept': 'text/html'},
            data=urllib.parse.urlencode(datos).encode() if datos else None)
        try:
            r = op.open(req, timeout=120)
            return r.status, r.geturl(), r.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            return e.code, base + ruta, e.read().decode('utf-8', 'replace')

    def token(html):
        m = re.search(r'name="_token" value="([^"]+)"', html) or re.search(r'name="csrf-token" content="([^"]+)"', html)
        return m.group(1) if m else ''

    _, _, h = pedir('/ingresar')
    estado, final, _ = pedir('/ingresar', {'_token': token(h), 'identificador': '1234567890', 'password': 'Cambiar2026'})
    print('Ingreso:', estado, final)
    if '/ingresar' in final:
        sys.exit('No se pudo ingresar con la cuenta de demostracion.')

    ids = {}

    def leer_ids():
        # El selector solo trae formulario para los componentes que no son el actual.
        _, _, h = pedir('/perfil')
        for cid, nombre in re.findall(r'action="[^"]*/componente/(\d+)".*?<span class="truncate">([^<]+)</span>', h, re.S):
            ids[htmllib.unescape(nombre).strip()] = cid
        return token(h)

    def cambiar(nombre):
        tok = leer_ids()
        if nombre not in ids:
            # Es el actual o hay que pasar por otro para verlo en la lista.
            for otro in list(ids.values()):
                pedir(f'/componente/{otro}', {'_token': tok, '_method': 'PUT'})
                tok = leer_ids()
                break
        if nombre not in ids:
            return False
        estado, _, _ = pedir(f'/componente/{ids[nombre]}', {'_token': tok, '_method': 'PUT'})
        return estado < 400

    filas, actual, fallos = [], None, 0
    for comp, ruta, esperado in PANTALLAS:
        if comp and comp != actual:
            if not cambiar(comp):
                print(f'No se encontro el componente {comp}')
                filas.append((comp, '/' + ruta, esperado, 'sin componente', False))
                fallos += 1
                continue
            actual = comp
        estado, _, h = pedir('/' + ruta)
        ok = estado == esperado
        detalle = ''
        if not ok and estado >= 500:
            m = re.search(r'SQLSTATE\[[^\]]+\][^<"\n]{0,160}', h)
            detalle = m.group(0) if m else ''
        filas.append((comp or 'todos', '/' + ruta, esperado, f'{estado} {detalle}'.strip(), ok))
        fallos += not ok
        print(f'{"OK " if ok else "MAL"} {estado} /{ruta} ({comp or "todos"})')

    if md:
        with open(md, 'w', encoding='utf-8') as f:
            f.write('| Pantalla | Componente | Se espera | Resultado |\n|---|---|---|---|\n')
            for comp, ruta, esp, res, ok in filas:
                f.write(f'| `{ruta}` | {comp} | {esp} | {"✅" if ok else "❌"} {res} |\n')
            f.write(f'\n**{len(filas) - fallos} de {len(filas)} pantallas respondieron como se esperaba.**\n')
    sys.exit(1 if fallos else 0)


main()
