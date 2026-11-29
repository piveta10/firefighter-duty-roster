"""Security tests (SQL injection, XSS, CSRF, privilege escalation, brute force, sessions, uploads).
Run after test_units.py against a fresh install: python tests/test_security.py"""
import re, requests, json, io, zipfile

import os
BASE = os.environ.get("ESCALA_URL", "http://127.0.0.1:8000/")
B = BASE + "index.php"
erros = []
def ok(c, m):
    print(("OK   " if c else "FALHA ") + m)
    if not c: erros.append(m)

def sessao(fibra=None, senha=None):
    s = requests.Session()
    if fibra:
        r = s.get(B + "?p=login"); t = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text).group(1)
        s.post(B + "?p=login", data={"csrf": t, "fibra": fibra, "senha": senha})
    return s
def token(s, pagina="escala"):
    r = s.get(B + "?p=" + pagina)
    m = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text)
    return m.group(1) if m else ""

mestre = sessao("1000", "Brigada#2026")
adm3 = sessao("1105", "Plantao#U10x")
bomb = sessao("1106", "Plantao#U10x")
ok("Escala de Plantão" in mestre.get(B + "?p=escala").text, "sessões de teste abertas")

# ---------- 1. SQL injection ----------
anon = sessao()
r = anon.get(B + "?p=login"); t = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text).group(1)
for payload in ["' OR '1'='1", "1000' --", "1000'/*", "\" OR \"\"=\"", "1 OR 1=1"]:
    r = anon.post(B + "?p=login", data={"csrf": t, "fibra": payload, "senha": "x' OR '1'='1"}, allow_redirects=False)
    if r.status_code == 302: ok(False, "SQLi no login entrou com " + payload)
ok(True, "SQLi no login: nenhum payload entrou")
for url in ["?p=relatorios&fibra=x'%20OR%201=1--&de=2026-11-01&ate=2026-11-30",
            "?p=escala&m=2026-11'%20OR%201=1--&d=2026-11-28%27",
            "?p=dia&d=2026-11-28'%20UNION%20SELECT%20senha_hash%20FROM%20fibras--",
            "?p=fibras&todas=1'", "?p=relatorios&de=1'&ate=2'"]:
    r = mestre.get(B + url)
    ok(r.status_code == 200 and "$2y$" not in r.text and "SQLSTATE" not in r.text and "Algo deu errado" not in r.text, "SQLi via GET sem efeito: " + url[:45])
tk = token(mestre)
r = mestre.post(B + "?p=marcar", data={"csrf": tk, "unidade": "10 OR 1=1", "fibra": "1106' OR '1'='1", "funcao": "bombeiro'; DROP TABLE fibras;--", "data": "2026-12-01", "entrada": "07:00", "saida": "19:00"})
ok("Fibras" in mestre.get(B + "?p=fibras").text and mestre.get(B + "?p=fibras").status_code == 200, "SQLi no POST de marcar não apagou nada")

# ---------- 2. XSS ----------
tk = token(mestre, "fibras")
xss = '<script>alert(1)</script><img src=x onerror=alert(2)>"\''
mestre.post(B + "?p=fibras", data={"csrf": tk, "acao": "salvar", "original": "", "fibra": "77777", "nome": "Teste " + xss, "bombeiro": "on", "un[10]": "on"})
pag = mestre.get(B + "?p=fibras").text
ok("<script>alert(1)" not in pag and "onerror=alert" not in pag.replace("onerror=alert(2)&gt;", ""), "XSS no nome da Fibra é neutralizado na lista")
ok("&lt;script&gt;" in pag, "nome aparece escapado (&lt;script&gt;)")
tk = token(mestre, "fibras")
r = mestre.post(B + "?p=fibras", data={"csrf": tk, "acao": "senha", "fibra": "<svg onload=alert(3)>"})
ok("<svg onload" not in r.text, "XSS refletido na mensagem do admin bloqueado")
tk = token(mestre)
mestre.post(B + "?p=marcar", data={"csrf": tk, "unidade": "10", "fibra": "77777", "funcao": "bombeiro", "data": "2026-12-02", "entrada": "07:00", "saida": "19:00"})
dia = mestre.get(B + "?p=dia&d=2026-12-02").text
ok("<script>alert(1)" not in dia, "XSS bloqueado no painel do dia")
csp = mestre.get(B + "?p=escala").headers.get("Content-Security-Policy", "")
ok("script-src 'self'" in csp and "unsafe-inline" not in csp.split("script-src")[1].split(";")[0], "CSP bloqueia scripts injetados: " + csp[:60])

# ---------- 3. CSRF ----------
r = mestre.post(B + "?p=fibras", data={"acao": "excluir", "fibra": "1106"})
ok(r.status_code == 400, "POST sem token CSRF é recusado")
r = mestre.post(B + "?p=fibras", data={"csrf": "0" * 32, "acao": "excluir", "fibra": "1106"})
ok(r.status_code == 400, "POST com token CSRF falso é recusado")
r = mestre.post(B + "?p=fibras", data={"csrf[]": "x", "acao": "excluir", "fibra": "1106"})
ok(r.status_code == 400, "token CSRF em formato de lista é recusado sem erro 500")
ok("1106" in mestre.get(B + "?p=fibras").text, "ninguém foi excluído pelos ataques CSRF")

# ---------- 4. Escalada de privilégio ----------
r = bomb.get(B + "?p=fibras"); ok(r.status_code == 403, "bombeiro não abre Gestão de Fibras")
r = bomb.get(B + "?p=relatorios"); ok(r.status_code == 403, "bombeiro não abre relatórios")
r = bomb.get(B + "?p=pdf"); ok(r.status_code == 403 and not r.content.startswith(b"%PDF"), "bombeiro não baixa PDF")
tkb = token(bomb)
r = bomb.post(B + "?p=aprovacoes", data={"csrf": tkb, "id": "1", "acao": "aprovar"}); ok(r.status_code == 403, "bombeiro não aprova cancelamento")
r = bomb.post(B + "?p=fibras", data={"csrf": tkb, "acao": "senha", "fibra": "1000"}); ok(r.status_code == 403, "bombeiro não redefine senha")
r = bomb.post(B + "?p=marcar", data={"csrf": tkb, "unidade": "10", "fibra": "1113", "funcao": "bombeiro", "data": "2026-12-03", "entrada": "07:00", "saida": "19:00"})
meus1113 = mestre.get(B + "?p=dia&d=2026-12-03").text
ok("Alexsandro" not in meus1113, "bombeiro não marca plantão em nome de outra Fibra")
# id de plantão de outra pessoa
ids = re.findall(r'name="id" value="(\d+)"', mestre.get(B + "?p=dia&d=2026-11-29").text)
r = bomb.post(B + "?p=cancelar", data={"csrf": tkb, "id": ids[0] if ids else "1", "motivo": "hack"})
ok("não encontrado" in bomb.get(B + "?p=meus").text or "Pedido enviado" not in r.text, "bombeiro não pede cancelamento do plantão dos outros")
r = bomb.post(B + "?p=remover", data={"csrf": tkb, "id": ids[0] if ids else "1", "voltar": "2026-11-29"}); ok(r.status_code == 403, "bombeiro não remove ninguém da escala")

tka = token(adm3, "fibras")
r = adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "senha", "fibra": "1000"})
ok("não pode redefinir" in r.text, "admin de unidade NÃO redefine a senha do admin mestre")
r = adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "senha", "fibra": "1106"})
ok("não pode redefinir" in r.text, "admin da U3 não redefine senha de bombeiro só da U10")
# Truque: incluir alguém da U10 na U3 e depois tentar assumir a conta
adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "salvar", "original": "", "fibra": "1106", "nome": "x", "bombeiro": "on", "un[3]": "on"})
r = adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "senha", "fibra": "1106"})
ok("não pode redefinir" in r.text, "admin da U3 não assume conta de alguém da U10 incluindo-o na U3")
r = adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "salvar", "original": "1106", "fibra": "66666", "nome": "Renomeado", "motorista": "on", "un[3]": "on", "unadm[3]": "on"})
lista = mestre.get(B + "?p=fibras&todas=1").text
ok("Renomeado" not in lista and "66666" not in lista, "admin da U3 não altera nome/Fibra de quem é de outra unidade")
r = adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "salvar", "original": "1105", "fibra": "1105", "nome": "Emerson Prado", "bombeiro": "on", "un[3]": "on", "unadm[3]": "on", "mestre": "on"})
ok("Mestre" not in mestre.get(B + "?p=fibras&todas=1").text.split("1105")[1][:300], "admin de unidade não se promove a mestre")
r = adm3.post(B + "?p=fibras", data={"csrf": tka, "acao": "excluir", "fibra": "1106"})
ok("1106" in mestre.get(B + "?p=fibras&todas=1").text, "admin de unidade não exclui do sistema")
r = adm3.get(B + "?p=relatorios&un=todas"); ok("Todas as unidades" not in r.text.split("<h3")[-1][:200], "admin de unidade não vê relatório de todas as unidades")
ids10 = re.findall(r'name="id" value="(\d+)"', mestre.get(B + "?p=unidade&n=10&volta=escala").text and mestre.get(B + "?p=dia&d=2026-11-30").text)
r = adm3.post(B + "?p=remover", data={"csrf": tka, "id": ids10[0] if ids10 else "1", "voltar": "2026-11-30"}); ok(r.status_code == 403, "admin da U3 não remove plantão da U10")

# ---------- 5. Força bruta ----------
a = sessao()
for i in range(6):
    r = a.get(B + "?p=login"); t = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text).group(1)
    r = a.post(B + "?p=login", data={"csrf": t, "fibra": "1117", "senha": f"errada{i}"}, allow_redirects=False)
r = a.get(B + "?p=login"); t = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text).group(1)
r = a.post(B + "?p=login", data={"csrf": t, "fibra": "1117", "senha": "1117"}, allow_redirects=False)
ok(r.status_code == 200 and "Muitas tentativas" in r.text, "depois de 5 erros a Fibra fica bloqueada por 15 min (mesmo com a senha certa)")

# ---------- 6. Sessão ----------
c = requests.get(B + "?p=login").headers.get("Set-Cookie", "")
ok("HttpOnly" in c and "SameSite=Lax" in c, "cookie de sessão com HttpOnly e SameSite: " + c[:80])
vit = sessao("1116", "1116")  # primeiro acesso
ok(vit.get(B + "?p=escala").url.rstrip("/").endswith(("senha","p=senha")), "primeiro acesso força troca de senha")
tkv = token(vit, "senha")
r = vit.post(B + "?p=senha", data={"csrf": tkv, "atual": "1116", "nova": "11111111", "conf": "11111111"}); ok("fácil demais" in r.text, "senha fraca recusada")
r = vit.post(B + "?p=senha", data={"csrf": tkv, "atual": "1116", "nova": "Andrison#2026", "conf": "Andrison#2026"}, allow_redirects=True)
ok("Escala de Plantão" in vit.get(B + "?p=escala").text, "troca de senha ok")
tkm = token(mestre, "fibras")
mestre.post(B + "?p=fibras", data={"csrf": tkm, "acao": "senha", "fibra": "1116"})
ok(vit.get(B + "?p=escala").url.endswith(("login","p=login")), "senha redefinida pelo admin derruba a sessão aberta")
hijack = requests.Session(); hijack.cookies.set("escala_bvj", "sessaoinventada123")
ok(hijack.get(B + "?p=escala").url.endswith(("login","p=login")), "sessão inventada não é aceita")

# ---------- 7. Entradas estranhas ----------
tk = token(mestre)
for dados in [{"fibra[]": "1"}, {"funcao[]": "x"}, {"data": "2026-02-31"}, {"entrada": "25:99"}, {"unidade": "-1"}, {"unidade": "99999999999999999999"}]:
    base = {"csrf": tk, "unidade": "10", "fibra": "1000", "funcao": "motorista", "data": "2026-12-05", "entrada": "07:00", "saida": "19:00"}
    base.update(dados)
    r = mestre.post(B + "?p=marcar", data=base)
    ok(r.status_code == 200 and "Algo deu errado" not in r.text, "entrada inválida tratada sem erro: %s" % list(dados))
r = mestre.get(B + "?p[]=escala"); ok(r.status_code == 200, "parâmetro p em lista não quebra")
r = mestre.get(B + "?p=../../config"); ok(r.status_code == 200 and "DB_PASS" not in r.text, "não abre arquivos fora da lista de telas")
r = mestre.get(B + "?p=escala&m=9999-99&d=2026-02-30"); ok(r.status_code == 200 and "Algo deu errado" not in r.text, "datas impossíveis tratadas")

# ---------- 8. Upload malicioso ----------
tk = token(mestre, "fibras")
r = mestre.post(B + "?p=fibras", data={"csrf": tk, "acao": "importar"}, files={"planilha": ("x.php", b"<?php system('id');", "text/plain")})
ok("Formato não aceito" in r.text, "upload .php recusado")
r = mestre.post(B + "?p=fibras", data={"csrf": tk, "acao": "importar"}, files={"planilha": ("falsa.xlsx", b"nao sou zip", "application/octet-stream")})
ok("Não foi possível abrir" in r.text, "xlsx falso tratado com mensagem")
buf = io.BytesIO(); z = zipfile.ZipFile(buf, "w", zipfile.ZIP_DEFLATED)
z.writestr("xl/worksheets/sheet1.xml", '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1"><v>55555</v></c><c r="B1" t="inlineStr"><is><t>&e;</t></is></c></row></sheetData></worksheet>'); z.close()
r = mestre.post(B + "?p=fibras", data={"csrf": tk, "acao": "importar"}, files={"planilha": ("xxe.xlsx", buf.getvalue(), "application/octet-stream")})
ok("root:" not in mestre.get(B + "?p=fibras&todas=1").text, "ataque XXE (ler arquivo do servidor) não funciona")
buf = io.BytesIO(); z = zipfile.ZipFile(buf, "w", zipfile.ZIP_DEFLATED)
z.writestr("xl/worksheets/sheet1.xml", "<a>" + "A" * (40 * 1024 * 1024) + "</a>"); z.close()
r = mestre.post(B + "?p=fibras", data={"csrf": tk, "acao": "importar"}, files={"planilha": ("bomba.xlsx", buf.getvalue(), "application/octet-stream")})
ok("grande demais" in r.text, "planilha-bomba (%d KB que viram 40 MB) recusada" % (len(buf.getvalue()) // 1024))

# ---------- 9. Senhas guardadas ----------
import sqlite3
db = sqlite3.connect(os.path.join(os.path.dirname(__file__), "..", "data", "escala.sqlite"))
hs = [h for (h,) in db.execute("SELECT senha_hash FROM fibras WHERE senha_hash <> ''")]
ok(hs and all(h.startswith("$2y$") for h in hs), "senhas guardadas com bcrypt (%d trocadas), nenhuma em texto" % len(hs))
ok(db.execute("SELECT COUNT(*) FROM auditoria WHERE acao='login_falhou'").fetchone()[0] > 0, "tentativas de login ficam registradas na auditoria (com IP)")

print("\nERROS:", json.dumps(erros, ensure_ascii=False, indent=1) if erros else "nenhum")
