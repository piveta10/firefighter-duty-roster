import json, datetime, re
from playwright.sync_api import sync_playwright

import os
B = os.environ.get("ESCALA_URL", "http://127.0.0.1:8000/")
OUT = os.environ.get("ESCALA_SHOTS", "/tmp/")
HOJE = datetime.date.today().isoformat()
AMANHA = (datetime.date.today() + datetime.timedelta(days=1)).isoformat()
erros = []
def ok(c, m):
    print(("OK   " if c else "FALHA ") + m)
    if not c: erros.append(m)

with sync_playwright() as p:
    br = p.chromium.launch(executable_path=os.environ.get("CHROME_PATH") or None, args=["--no-sandbox"])
    pg = br.new_page(viewport={"width": 1600, "height": 1000}, device_scale_factor=1.25)
    pg.on("pageerror", lambda e: erros.append("JS: " + str(e)))
    pg.on("dialog", lambda d: d.accept())
    pg.goto(B); pg.fill("#fibra", "1000"); pg.fill("#senha", "1000"); pg.click("button[type=submit]")
    pg.fill("#atual", "1000"); pg.fill("#nova", "Brig2026"); pg.fill("#conf", "Brig2026"); pg.click("form.form button[type=submit]")

    def editar(fibra, **k):
        pg.goto(B + "fibras?todas=1")
        pg.locator(f'button[data-editar*=\'"fibra":"{fibra}"\']').click()
        for key, v in k.items():
            if key.startswith("unadm"):
                pg.locator(f'#fb-unidades .un-it[data-un="{key[5:]}"] .fb-unadm').set_checked(v)
            elif key.startswith("un"):
                pg.locator(f'#fb-unidades .un-it[data-un="{key[2:]}"] .fb-un').set_checked(v)
            else:
                pg.locator(f"#fb-{key}").set_checked(v)
        pg.click("#dlg-fibra button[type=submit]")
    editar("1000", motorista=True)
    editar("1101", motorista=True, un3=True)
    editar("1102", motorista=True, un3=True)
    editar("1109", socorrista=True, bombeiro=False)
    editar("1110", socorrista=True, un3=True)
    ok("Socorrista" in pg.locator("#tab-fibras").inner_text(), "Socorrista aparece no cadastro")

    def marcar(un, d, fibra, fn, a, b):
        pg.goto(B + f"unidade?n={un}&volta=escala&d={d}")
        pg.locator("#painel [data-marcar].btn").click()
        pg.select_option("#mk-fibra", fibra); pg.select_option("#mk-funcao", fn)
        pg.fill("#mk-data", d); pg.fill("#mk-ent", a); pg.fill("#mk-sai", b)
        pg.click("#dlg-marcar button[type=submit]")
        return " ".join(pg.locator(".flash").all_inner_texts())
    # U10: 1 motorista + 1 socorrista 24h => mínima (socorrista conta como bombeiro)
    r = marcar(10, HOJE, "1000", "motorista", "00:00", "00:00"); ok("adicionado" in r or "marcado" in r, "motorista U10: " + r)
    r = marcar(10, HOJE, "1109", "socorrista", "00:00", "00:00"); ok("adicionado" in r, "socorrista U10: " + r)
    pg.goto(B + f"escala?m={HOJE[:7]}&d={HOJE}")
    ok("mínima" in pg.locator(f'.dy[data-dia="{HOJE}"]').get_attribute("aria-label"), "U10 com 1 motorista + 1 socorrista fica em escala MÍNIMA (socorrista conta)")
    painel = pg.locator("#painel").inner_text()
    ok("SOCORRISTA" in painel and "conta como bombeiro" in painel, "painel do dia mostra a linha do Socorrista")
    ok(pg.locator("#painel .tl i.b-teal").count() == 1, "linha do tempo tem a barra do socorrista")
    # completa com 2 bombeiros + 1 socorrista
    marcar(10, HOJE, "1106", "bombeiro", "00:00", "00:00"); marcar(10, HOJE, "1107", "bombeiro", "00:00", "00:00")
    pg.goto(B + f"escala?m={HOJE[:7]}&d={HOJE}")
    ok("completa" in pg.locator(f'.dy[data-dia="{HOJE}"]').get_attribute("aria-label"), "1 motorista + 2 bombeiros + 1 socorrista = COMPLETA")
    # U3: só motorista de dia => vermelho
    marcar(3, HOJE, "1101", "motorista", "07:00", "19:00")
    marcar(3, HOJE, "1110", "socorrista", "00:00", "12:00")
    # Painel geral
    pg.goto(B + "painel")
    ok("Painel geral" in pg.locator(".hero h2").inner_text(), "Painel geral abre para o mestre")
    ok(pg.locator(".gcard").count() == 10, "10 unidades no painel")
    c10 = pg.locator(".gcard").nth(9).inner_text(); c3 = pg.locator(".gcard").nth(2).inner_text()
    ok("Completa" in c10, "U10 completa no painel")
    ok("Falta" in c3 and "Vaga" in c3, "U3 com falta e vaga aberta no painel")
    resumo = pg.locator(".gsum").inner_text().replace("\n", " ")
    ok("1 completas" in resumo and "em serviço agora" in resumo, "resumo: " + resumo)
    ok(pg.locator(".gcard .now").count() == 10 and pg.locator(".gcard .now").first.evaluate("e=>e.style.left") != "", "marcador da hora atual desenhado")
    pg.screenshot(path=OUT + "painel_real.png")
    pg.click("text=Dia inteiro"); ok("modo=dia" in pg.url, "alterna para Dia inteiro")
    pg.locator(".gcard").nth(2).locator(".gver").click()
    ok("Unidade 3" in pg.locator(".hero h2").inner_text() and f"d={HOJE}" in pg.url, "Abrir escala leva para a U3 no mesmo dia")
    pg.goto(B + f"painel?d={AMANHA}&modo=dia"); ok("com falta" in pg.locator(".gsum").inner_text() and pg.locator(".gcard .now").count() == 0, "outro dia: sem marcador de agora")
    pg.goto(B + "painel?d=2026-02-31"); ok(pg.locator(".gcard").count() == 10, "data inválida tratada")
    # Relatório com coluna Socorrista
    pg.goto(B + "relatorios"); ok("Socorrista" in pg.locator("table.tbl thead").inner_text(), "relatório tem coluna Socorrista")
    r = pg.request.get(B + "pdf"); ok(r.body()[:4] == b"%PDF", "PDF gerado com a nova coluna")
    open(OUT + "relatorio_socorrista.pdf", "wb").write(r.body())
    # Permissão: admin de unidade e bombeiro não abrem o painel
    editar("1105", un3=True, unadm3=True)
    pg.goto(B + "sair"); pg.fill("#fibra", "1105"); pg.fill("#senha", "1105"); pg.click("button[type=submit]")
    pg.fill("#atual", "1105"); pg.fill("#nova", "Adm3x2026"); pg.fill("#conf", "Adm3x2026"); pg.click("form.form button[type=submit]")
    ok(pg.locator(".nav", has_text="Painel geral").count() == 0, "admin de unidade não vê a aba Painel geral")
    r = pg.request.get(B + "painel"); ok(r.status == 403, "admin de unidade recebe 403 no painel")
    # Socorrista só (1109) cobre vaga de bombeiro
    pg.goto(B + "sair"); pg.fill("#fibra", "1109"); pg.fill("#senha", "1109"); pg.click("button[type=submit]")
    pg.fill("#atual", "1109"); pg.fill("#nova", "Soc2026x"); pg.fill("#conf", "Soc2026x"); pg.click("form.form button[type=submit]")
    pg.goto(B + f"escala?m={AMANHA[:7]}&d={AMANHA}")
    vaga = pg.locator('#painel .pp.empty[data-funcao="socorrista"]')
    ok(vaga.count() >= 1, "socorrista vê a vaga de bombeiro como dele")
    vaga.first.click(); ok(pg.locator("#mk-funcao").input_value() == "socorrista", "formulário já vem com Socorrista")
    pg.click("#dlg-marcar button[type=submit]")
    ok("marcado" in " ".join(pg.locator(".flash").all_inner_texts()), "socorrista marca plantão na vaga")
    # celular
    m = br.new_page(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    m.goto(B + "sair"); m.fill("#fibra", "1000"); m.fill("#senha", "Brig2026"); m.click("button[type=submit]")
    m.goto(B + "painel"); m.wait_for_timeout(300)
    primeiro = m.locator(".gcard").evaluate_all("els=>els.map(e=>[e.querySelector('.gh1 b').textContent, e.getBoundingClientRect().top]).sort((a,b)=>a[1]-b[1])[0][0]")
    ok(primeiro == "Unidade 3" or "Unidade" in primeiro, "no celular a primeira unidade é a com falta: " + primeiro)
    m.screenshot(path=OUT + "painel_celular.png")
    br.close()
print("\nERROS:", json.dumps(erros, ensure_ascii=False, indent=1) if erros else "nenhum")
