#!/usr/bin/env python3
"""Genera los manuales PDF de la distribución a partir de fuentes Markdown (subconjunto simple).
Uso: python3 generar_pdf.py <carpeta fuentes> <carpeta salida> [navegador]
Navegador: Chromium/Chrome/Brave en modo headless; se imprime por el protocolo DevTools (Page.printToPDF). Sin dependencias de Python externas.
Sintaxis admitida: # ## ### títulos, párrafos, listas (- y 1.), tablas |a|b|, ``` bloques ```, > notas,
**negrita**, *cursiva*, `código`, [texto](url), ![pie](imagen.jpg) (se incrusta), --- salto de página."""
import base64, html, json, os, re, socket, struct, subprocess, sys, tempfile, shutil, datetime, time, urllib.request

AZUL = '#205CEE'; AZUL_OSC = '#1A3D8F'; GRIS = '#555B66'
CSS = """
@page { size: A4; margin: 24mm 17mm 18mm 17mm; }
body { font-family: Arial, 'Liberation Sans', Helvetica, sans-serif; font-size: 10.2pt; line-height: 1.5; color: #1f2329; }
h1 { display: none; }
h2 { color: #205CEE; font-size: 14pt; text-align: center; margin: 8mm 0 3.5mm; break-after: avoid; }
h3 { color: #1A3D8F; font-size: 11pt; margin: 5mm 0 1.5mm; break-after: avoid; }
p { margin: 0 0 2.6mm; text-align: justify; }
body > p { text-indent: 1.1em; }
ul, ol { margin: 0 0 3mm 4mm; padding-left: 5mm; } li { margin-bottom: 1.1mm; text-align: left; }
table { border-collapse: collapse; width: 100%; margin: 2mm 0 4mm; font-size: 8.9pt; }
th, td { border: 1px solid #C9D3E6; padding: 1.7mm 2.2mm; vertical-align: top; text-align: left; }
th { background: #205CEE; color: #fff; font-weight: bold; }
td:first-child { color: #205CEE; font-weight: bold; }
tr { break-inside: avoid; }
table.ancha { table-layout: fixed; font-size: 7.4pt; } table.ancha th, table.ancha td { padding: 1.2mm 1.3mm; overflow-wrap: anywhere; hyphens: auto; }
code { font-family: 'DejaVu Sans Mono', Consolas, monospace; font-size: 8.5pt; background: #EEF2FA; padding: 0 1mm; border-radius: 2px; }
td:first-child code { color: #1A3D8F; }
pre { background: #F4F6FA; border: 1px solid #DDE3EE; border-radius: 3px; padding: 2.6mm 3mm; white-space: pre-wrap; word-break: break-word; break-inside: avoid; margin: 1mm 0 3.5mm; }
pre code { background: none; padding: 0; }
blockquote { margin: 2mm 0 4mm; padding: 2.4mm 3.2mm; background: #F2F6FE; border-left: 4px solid #205CEE; break-inside: avoid; }
blockquote p { margin: 0; text-indent: 0; }
figure { margin: 3mm 0 5mm; break-inside: avoid; }
figure .rotulo { font-size: 9pt; margin-bottom: 1.5mm; } figure .rotulo b { display: block; }
figure img { display: block; margin: 0 auto; max-width: 100%; max-height: 110mm; width: auto; height: auto; border: 1px solid #DDE3EE; }
.salto { break-after: page; }
a { color: #205CEE; text-decoration: none; }
/* Portada */
.portada { height: 250mm; position: relative; }
.banda { background: #205CEE; color: #fff; display: flex; justify-content: space-between; align-items: center; padding: 6mm 7mm; }
.banda .tipo { font-size: 16pt; font-weight: bold; letter-spacing: .3px; line-height: 1.25; }
.banda .doc { font-size: 8.5pt; margin-top: 2mm; }
.banda img { width: 202px; height: 60px; } /* 1010×300 px: proporción exacta, en píxeles enteros para evitar redondeos */
.marca { text-align: center; color: #205CEE; font-size: 38pt; font-weight: bold; margin: 30mm 0 2mm; }
.nombre { text-align: center; font-weight: bold; font-size: 12.5pt; margin: 0 0 3mm; }
.titulo { text-align: center; font-style: italic; color: #555B66; font-size: 11pt; padding-bottom: 4mm; border-bottom: 1.5px solid #205CEE; margin: 0 0 9mm; }
.ident th { text-align: center; font-size: 8.5pt; letter-spacing: .5px; }
.ident td { font-size: 9pt; } .ident td:first-child { width: 32%; }
.pie-portada { position: absolute; bottom: 0; left: 0; right: 0; }
.pie-portada .franja { background: #205CEE; color: #fff; text-align: center; font-weight: bold; font-size: 8.5pt; padding: 2mm; }
.pie-portada p { text-align: center; font-style: italic; color: #555B66; font-size: 8.3pt; margin-top: 2mm; }
"""

# Cliente mínimo del protocolo DevTools (sin dependencias)
class CDP:
    def __init__(self, puerto):
        lista = json.load(urllib.request.urlopen(f'http://127.0.0.1:{puerto}/json/list'))
        ws = next(t['webSocketDebuggerUrl'] for t in lista if t['type'] == 'page')
        ruta = ws.split(f':{puerto}', 1)[1]
        self.s = socket.create_connection(('127.0.0.1', puerto), timeout=60)
        clave = base64.b64encode(os.urandom(16)).decode()
        self.s.sendall((f'GET {ruta} HTTP/1.1\r\nHost: 127.0.0.1:{puerto}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n'
                        f'Sec-WebSocket-Key: {clave}\r\nSec-WebSocket-Version: 13\r\n\r\n').encode())
        resp = b''
        while b'\r\n\r\n' not in resp:
            resp += self.s.recv(1)
        assert b' 101 ' in resp.split(b'\r\n')[0], resp
        self.n = 0
        self.eventos = []

    def _leer(self, k):
        b = b''
        while len(b) < k:
            x = self.s.recv(k - len(b))
            if not x:
                raise ConnectionError('cerrado')
            b += x
        return b

    def _recibir(self):
        datos = b''
        while True:
            h = self._leer(2)
            fin, op, lon = h[0] & 0x80, h[0] & 0x0F, h[1] & 0x7F
            if lon == 126:
                lon = struct.unpack('>H', self._leer(2))[0]
            elif lon == 127:
                lon = struct.unpack('>Q', self._leer(8))[0]
            p = self._leer(lon)
            if op == 9:  # ping
                self._enviar(p, 10)
                continue
            datos += p
            if fin:
                return json.loads(datos)

    def _enviar(self, carga, op=1):
        m = os.urandom(4)
        n = len(carga)
        h = bytes([0x80 | op])
        h += bytes([0x80 | n]) if n < 126 else (bytes([0x80 | 126]) + struct.pack('>H', n) if n < 65536 else bytes([0x80 | 127]) + struct.pack('>Q', n))
        self.s.sendall(h + m + bytes(b ^ m[i % 4] for i, b in enumerate(carga)))

    def cmd(self, metodo, **params):
        self.n += 1
        self._enviar(json.dumps({'id': self.n, 'method': metodo, 'params': params}).encode())
        while True:
            r = self._recibir()
            if r.get('id') == self.n:
                if 'error' in r:
                    raise RuntimeError(f'{metodo}: {r["error"]}')
                return r.get('result', {})
            self.eventos.append(r)

    def js(self, codigo):
        r = self.cmd('Runtime.evaluate', expression=f'(async () => {{ {codigo} }})()', awaitPromise=True, returnByValue=True)
        if 'exceptionDetails' in r:
            raise RuntimeError(r['exceptionDetails'].get('exception', {}).get('description', 'error JS'))
        return r.get('result', {}).get('value')

    def ir(self, url, espera=0.6):
        self.cmd('Page.navigate', url=url)
        for _ in range(100):
            time.sleep(0.15)
            if self.js("return document.readyState") == 'complete':
                break
        self.js("await document.fonts.ready; return 1")
        time.sleep(espera)



def inline(t, base):
    t = html.escape(t, quote=False)
    t = re.sub(r'`([^`]+)`', lambda m: '<code>' + m.group(1) + '</code>', t)
    t = re.sub(r'\*\*([^*]+)\*\*', r'<strong>\1</strong>', t)
    t = re.sub(r'(?<![\w*])\*([^*\n]+)\*(?![\w*])', r'<em>\1</em>', t)
    t = re.sub(r'\[([^\]]+)\]\(([^)]+)\)', r'<a href="\2">\1</a>', t)
    return t

FIG = [0]

def convertir(md, base):
    FIG[0] = 0
    md = re.sub(r'^\s*<!--.*?-->\s*', '', md, flags=re.S)
    lineas = md.split('\n'); out = []; i = 0
    def parrafo(buf):
        if buf: out.append('<p>' + inline(' '.join(buf), base) + '</p>')
    buf = []
    while i < len(lineas):
        l = lineas[i]
        if l.startswith('```'):
            parrafo(buf); buf = []; j = i + 1; cod = []
            while j < len(lineas) and not lineas[j].startswith('```'): cod.append(lineas[j]); j += 1
            out.append('<pre><code>' + html.escape('\n'.join(cod)) + '</code></pre>'); i = j + 1; continue
        m = re.match(r'^(#{1,3}) (.+)$', l)
        if m:
            parrafo(buf); buf = []; n = len(m.group(1)); out.append(f'<h{n}>' + inline(m.group(2), base) + f'</h{n}>'); i += 1; continue
        if l.strip() == '---':
            parrafo(buf); buf = []; out.append('<div class="salto"></div>'); i += 1; continue
        m = re.match(r'^!\[([^\]]*)\]\(([^)]+)\)$', l.strip())
        if m:
            parrafo(buf); buf = []; ruta = os.path.join(base, m.group(2))
            tipo = 'png' if ruta.endswith('.png') else 'jpeg'
            datos = base64.b64encode(open(ruta, 'rb').read()).decode()
            FIG[0] += 1
            out.append(f'<figure><div class="rotulo"><b>Figura {FIG[0]}</b><i>{inline(m.group(1), base)}</i></div><img src="data:image/{tipo};base64,{datos}"></figure>'); i += 1; continue
        if l.startswith('|'):
            parrafo(buf); buf = []; filas = []
            while i < len(lineas) and lineas[i].startswith('|'): filas.append(lineas[i]); i += 1
            celdas = lambda f: [c.strip() for c in f.strip().strip('|').split('|')]
            ancha = len(celdas(filas[0])) >= 7
            t = ['<table class="ancha"><thead><tr>' if ancha else '<table><thead><tr>' + ''.join('<th>' + inline(c, base) + '</th>' for c in celdas(filas[0])) + '</tr></thead><tbody>']
            for f in filas[2:]: t.append('<tr>' + ''.join('<td>' + inline(c, base) + '</td>' for c in celdas(f)) + '</tr>')
            out.append(''.join(t) + '</tbody></table>'); continue
        if l.startswith('> '):
            parrafo(buf); buf = []; nota = []
            while i < len(lineas) and lineas[i].startswith('>'): nota.append(lineas[i][1:].strip()); i += 1
            out.append('<blockquote><p>' + inline(' '.join(nota), base) + '</p></blockquote>'); continue
        m = re.match(r'^(\s*)([-*]|\d+\.) (.+)$', l)
        if m:
            parrafo(buf); buf = []; ordenada = m.group(2)[0].isdigit(); items = []
            while i < len(lineas):
                mm = re.match(r'^(\s*)([-*]|\d+\.) (.+)$', lineas[i])
                if mm: items.append([len(mm.group(1)), mm.group(3)]); i += 1
                elif lineas[i].startswith('   ') and items and lineas[i].strip(): items[-1][1] += ' ' + lineas[i].strip(); i += 1
                else: break
            html_l = []; pila = []
            for niv, txt in items:
                while pila and niv < pila[-1]: html_l.append('</li></ul>' if not ordenada or len(pila) > 1 else '</li></ol>'); pila.pop()
                if not pila or niv > pila[-1]:
                    html_l.append('<ol>' if ordenada and not pila else '<ul>'); pila.append(niv)
                else: html_l.append('</li>')
                html_l.append('<li>' + inline(txt, base))
            while pila: html_l.append('</li></ol>' if ordenada and len(pila) == 1 else '</li></ul>'); pila.pop()
            out.append(''.join(html_l)); continue
        if not l.strip():
            parrafo(buf); buf = []; i += 1; continue
        buf.append(l.strip()); i += 1
    parrafo(buf)
    return '\n'.join(out)

def metadatos(md):
    """Primera línea: <!-- tipo: … | titulo_corto: … | alcance: … | destinatario: … -->"""
    m = re.match(r'<!--(.*?)-->', md.strip(), re.S)
    datos = {}
    if m:
        for par in m.group(1).split('|'):
            if ':' in par:
                k, v = par.split(':', 1); datos[k.strip()] = v.strip()
    return datos

def logo(nombre, fuentes):
    return 'data:image/png;base64,' + base64.b64encode(open(os.path.join(fuentes, 'identidad', nombre), 'rb').read()).decode()

def portada(titulo, meta, fuentes):
    filas = [('Desarrollado por', 'Sparrows Devs'),
             ('Destinatario', meta.get('destinatario', 'Autoridades y personal técnico autorizado del Hospital de Clínicas')),
             ('Versión', 'S.I.G.S.M. 2.0.8 — distribución portátil'),
             ('Instalación', meta.get('alcance', 'Demo e Institucional')),
             ('Fecha', '3 de diciembre de 2026')]
    ident = ''.join(f'<tr><td>{html.escape(k)}</td><td>{html.escape(v)}</td></tr>' for k, v in filas)
    return f"""<div class="portada">
<div class="banda"><div><div class="tipo">{html.escape(meta.get('tipo', 'DOCUMENTO'))}<br>S.I.G.S.M. 2.0.8</div><div class="doc">Documentación institucional</div></div>
<img src="{logo('sparrows-devs-blanco.png', fuentes)}" alt="Sparrows Devs"></div>
<div class="marca">S.I.G.S.M.</div>
<p class="nombre">Sistema Informático de Gestión de Servicios Médicos</p>
<p class="titulo">{html.escape(titulo)}</p>
<table class="ident"><thead><tr><th colspan="2">IDENTIFICACIÓN</th></tr></thead><tbody>{ident}</tbody></table>
<div class="pie-portada"><div class="franja">Hospital de Clínicas · Uso institucional · Distribución portátil S.I.G.S.M. 2.0.8</div>
<p>Este documento no contiene contraseñas ni datos de pacientes.</p></div></div>"""

def main():
    fuentes, salida = sys.argv[1], sys.argv[2]
    nav = sys.argv[3] if len(sys.argv) > 3 else next((n for n in ('chromium', 'google-chrome', 'brave-browser', '/opt/brave.com/brave/brave') if shutil.which(n) or os.path.exists(n)), None)
    solo = set(sys.argv[4].split(',')) if len(sys.argv) > 4 else None
    if not nav: sys.exit('No se encontró Chromium/Chrome/Brave para imprimir a PDF.')
    if not shutil.which('pdfunite'): sys.exit('Falta pdfunite (poppler-utils) para unir portada y cuerpo.')
    os.makedirs(salida, exist_ok=True)
    perfil = tempfile.mkdtemp()
    puerto = 9400 + os.getpid() % 500
    nav_proc = subprocess.Popen([nav, '--headless=new', '--disable-gpu', f'--remote-debugging-port={puerto}', f'--user-data-dir={perfil}/p',
                                 '--no-first-run', 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(60):
            try:
                urllib.request.urlopen(f'http://127.0.0.1:{puerto}/json/version', timeout=1); break
            except Exception: time.sleep(0.5)
        c = CDP(puerto); c.cmd('Page.enable')
        def imprimir(doc, destino, con_marco, corto):
            tmp = os.path.join(perfil, 'pagina.html'); open(tmp, 'w', encoding='utf-8').write(doc)
            c.ir('file://' + tmp, 0.3)
            enc = (f'<div style="width:100%;margin:0 17mm;display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #C9D3E6;padding-bottom:1.5mm;font-family:Arial;font-size:7.5pt;color:#555B66">'
                   f'<img src="{logo("sparrows-devs-color.png", fuentes)}" style="width:112px;height:20px">'
                   f'<span>{html.escape(corto)} — S.I.G.S.M. 2.0.8 · <span class="pageNumber"></span></span></div>')
            pie = ('<div style="width:100%;text-align:center;font-family:Arial;font-size:7.5pt;color:#555B66">'
                   'Sparrows Devs · Documentación institucional · S.I.G.S.M. 2.0.8 · Distribución portátil</div>')
            r = c.cmd('Page.printToPDF', printBackground=True, preferCSSPageSize=True, displayHeaderFooter=con_marco,
                      headerTemplate=enc if con_marco else '<span></span>', footerTemplate=pie if con_marco else '<span></span>')
            open(destino, 'wb').write(base64.b64decode(r['data']))
        for nombre in sorted(os.listdir(fuentes)):
            if not nombre.endswith('.md') or not (nombre.startswith('MANUAL_') or nombre.startswith('INFORME_')): continue
            if solo and nombre[:-3] not in solo: continue
            md = open(os.path.join(fuentes, nombre), encoding='utf-8').read()
            meta = metadatos(md)
            titulo = re.search(r'^# (.+)$', md, re.M).group(1)
            cuerpo = convertir(md, fuentes)
            css = f'<style>{CSS}</style>'
            doc_portada = f'<!doctype html><html lang="es"><head><meta charset="utf-8">{css}<style>@page{{margin:14mm 17mm}}</style></head><body>{portada(titulo, meta, fuentes)}</body></html>'
            doc_cuerpo = f'<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{html.escape(titulo)}</title>{css}</head><body>{cuerpo}</body></html>'
            a, b = os.path.join(perfil, 'a.pdf'), os.path.join(perfil, 'b.pdf')
            imprimir(doc_portada, a, False, '')
            imprimir(doc_cuerpo, b, True, meta.get('titulo_corto', titulo))
            pdf = os.path.join(salida, nombre[:-3] + '.pdf')
            subprocess.run(['pdfunite', a, b, pdf], check=True)
            print('✔', os.path.basename(pdf))
    finally:
        nav_proc.terminate()
        try: nav_proc.wait(10)
        except Exception: nav_proc.kill()
        shutil.rmtree(perfil, ignore_errors=True)

if __name__ == '__main__':
    main()
