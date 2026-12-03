#!/usr/bin/env python3
"""Genera los manuales PDF de la distribución a partir de fuentes Markdown (subconjunto simple).
Uso: python3 generar_pdf.py <carpeta fuentes> <carpeta salida> [navegador]
Navegador: Chromium/Chrome/Brave en modo headless; se imprime por el protocolo DevTools (Page.printToPDF). Sin dependencias de Python externas.
Sintaxis admitida: # ## ### títulos, párrafos, listas (- y 1.), tablas |a|b|, ``` bloques ```, > notas,
**negrita**, *cursiva*, `código`, [texto](url), ![pie](imagen.jpg) (se incrusta), --- salto de página."""
import base64, html, json, os, re, socket, struct, subprocess, sys, tempfile, shutil, datetime, time, urllib.request

CSS = """
@page { size: A4; margin: 18mm 16mm 18mm 16mm; }
body { font-family: 'Open Sans', 'DejaVu Sans', Arial, sans-serif; font-size: 10.5pt; line-height: 1.45; color: #1a1c1e; }
h1 { font-family: 'Montserrat', Arial, sans-serif; color: #002d5b; font-size: 22pt; margin: 0 0 4mm; }
h2 { font-family: 'Montserrat', Arial, sans-serif; color: #002d5b; font-size: 14.5pt; margin: 7mm 0 2mm; border-bottom: 1.5px solid #c9d6e6; padding-bottom: 1mm; break-after: avoid; }
h3 { font-size: 11.5pt; color: #1e3a5f; margin: 5mm 0 1.5mm; break-after: avoid; }
p { margin: 0 0 2.4mm; } ul, ol { margin: 0 0 2.6mm 5mm; padding-left: 4mm; } li { margin-bottom: 1mm; }
table { border-collapse: collapse; width: 100%; margin: 1mm 0 3.5mm; font-size: 9.2pt; break-inside: auto; }
th, td { border: 1px solid #c4c6cf; padding: 1.6mm 2mm; vertical-align: top; text-align: left; }
th { background: #e8eef6; color: #002d5b; } tr { break-inside: avoid; }
code { font-family: 'DejaVu Sans Mono', Consolas, monospace; font-size: 8.8pt; background: #eef1f5; padding: 0 1mm; border-radius: 2px; }
pre { background: #f3f5f8; border: 1px solid #dde2e8; border-radius: 4px; padding: 2.5mm 3mm; white-space: pre-wrap; word-break: break-word; break-inside: avoid; }
pre code { background: none; padding: 0; }
blockquote { margin: 2mm 0 3mm; padding: 2mm 3mm; background: #fff4d6; border-left: 3px solid #d9a400; border-radius: 3px; }
blockquote p:last-child { margin: 0; }
figure { margin: 2mm 0 4mm; text-align: center; break-inside: avoid; } figure img { max-width: 100%; max-height: 105mm; border: 1px solid #dde2e8; } figcaption { font-size: 8.8pt; color: #44474e; }
.portada { border-bottom: 3px solid #002d5b; margin-bottom: 6mm; padding-bottom: 3mm; } .portada p { color: #44474e; margin: 0; }
.salto { break-after: page; }
a { color: #1e5aa0; text-decoration: none; }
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

def convertir(md, base):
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
            out.append(f'<figure><img src="data:image/{tipo};base64,{datos}"><figcaption>{inline(m.group(1), base)}</figcaption></figure>'); i += 1; continue
        if l.startswith('|'):
            parrafo(buf); buf = []; filas = []
            while i < len(lineas) and lineas[i].startswith('|'): filas.append(lineas[i]); i += 1
            celdas = lambda f: [c.strip() for c in f.strip().strip('|').split('|')]
            t = ['<table><thead><tr>' + ''.join('<th>' + inline(c, base) + '</th>' for c in celdas(filas[0])) + '</tr></thead><tbody>']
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

def main():
    fuentes, salida = sys.argv[1], sys.argv[2]
    nav = sys.argv[3] if len(sys.argv) > 3 else next((n for n in ('chromium', 'google-chrome', 'brave-browser', '/opt/brave.com/brave/brave') if shutil.which(n) or os.path.exists(n)), None)
    if not nav: sys.exit('No se encontró Chromium/Chrome/Brave para imprimir a PDF.')
    os.makedirs(salida, exist_ok=True)
    fuentes_css = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'assets', 'fuentes')
    caras = ''
    for fam, arch in (('Open Sans', 'OpenSans-latin.woff2'), ('Montserrat', 'Montserrat-latin.woff2')):
        p = os.path.join(fuentes_css, arch)
        if os.path.exists(p): caras += "@font-face{font-family:'%s';src:url(data:font/woff2;base64,%s) format('woff2');font-weight:100 900;}" % (fam, base64.b64encode(open(p, 'rb').read()).decode())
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
        for nombre in sorted(os.listdir(fuentes)):
            if not nombre.endswith('.md') or not nombre.startswith('MANUAL_'): continue
            md = open(os.path.join(fuentes, nombre), encoding='utf-8').read()
            titulo = re.search(r'^# (.+)$', md, re.M).group(1)
            cuerpo = convertir(md, fuentes)
            cuerpo = cuerpo.replace('<h1>', '<div class="portada"><h1>', 1).replace('</h1>', '</h1><p>S.I.G.S.M. · Sparrows Devs · Distribución portátil · ' + datetime.date.today().strftime('%d/%m/%Y') + '</p></div>', 1)
            doc = f'<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{html.escape(titulo)}</title><style>{caras}{CSS}</style></head><body>{cuerpo}</body></html>'
            tmp = os.path.join(perfil, nombre[:-3] + '.html'); open(tmp, 'w', encoding='utf-8').write(doc)
            c.ir('file://' + tmp, 0.3)
            r = c.cmd('Page.printToPDF', printBackground=True, preferCSSPageSize=True, displayHeaderFooter=True,
                      headerTemplate='<span></span>',
                      footerTemplate='<div style="font-size:7.5pt;color:#777;width:100%;text-align:center;font-family:Arial">' + html.escape(titulo) + ' · página <span class="pageNumber"></span> de <span class="totalPages"></span></div>')
            pdf = os.path.join(salida, nombre[:-3] + '.pdf')
            open(pdf, 'wb').write(base64.b64decode(r['data']))
            print('✔', os.path.basename(pdf))
    finally:
        nav_proc.terminate()
        try: nav_proc.wait(10)
        except Exception: nav_proc.kill()
        shutil.rmtree(perfil, ignore_errors=True)

if __name__ == '__main__':
    main()
