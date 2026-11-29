import json, os
from playwright.sync_api import sync_playwright

import os
BASE = os.environ.get("ESCALA_URL", "http://127.0.0.1:8000/")
B = BASE + "index.php"
OUT = os.environ.get("ESCALA_SHOTS", "/tmp/")
erros = []
def ok(c, m):
    print(("OK   " if c else "FALHA ") + m)
    if not c: erros.append(m)
def flash(pg): return " | ".join(pg.locator(".flash").all_inner_texts())

with sync_playwright() as p:
    br = p.chromium.launch(executable_path=os.environ.get("CHROME_PATH") or None, args=["--no-sandbox"])
    def nova(w=1440, h=960, mob=False):
        c = br.new_context(viewport={"width": w, "height": h}, device_scale_factor=1.5 if not mob else 2, is_mobile=mob, has_touch=mob)
        pg = c.new_page(); pg.on("pageerror", lambda e: erros.append("JS: " + str(e))); pg.on("dialog", lambda d: d.accept())
        return pg
    def entrar(pg, fibra, senha, nova_senha=None):
        pg.goto(B + "?p=sair"); pg.fill("#fibra", fibra); pg.fill("#senha", senha); pg.click("button[type=submit]")
        if nova_senha:
            pg.fill("#atual", senha); pg.fill("#nova", nova_senha); pg.fill("#conf", nova_senha); pg.click("form.form button[type=submit]")
    def unidade(pg, n, volta="escala"):
        pg.goto(B + f"?p=unidade&n={n}&volta={volta}")
    def editar(pg, fibra, **k):
        pg.locator(f'button[data-editar*=\'"fibra":"{fibra}"\']').click()
        for key, v in k.items():
            if key.startswith("un"):  # un3=True / unadm3=True
                cls = "fb-unadm" if key.startswith("unadm") else "fb-un"
                n = key.replace("unadm", "").replace("un", "")
                pg.locator(f'#fb-unidades .un-it[data-un="{n}"] .{cls}').set_checked(v)
            else:
                pg.locator(f"#fb-{key}").set_checked(v)
        pg.click("#dlg-fibra button[type=submit]")
        return flash(pg)
    def marcar(pg, dia, fibra, funcao, ent, sai):
        pg.goto(B + f"?p=escala&m={dia[:7]}&d={dia}")
        pg.locator("#painel [data-marcar].btn").click()
        if fibra: pg.select_option("#mk-fibra", fibra)
        pg.select_option("#mk-funcao", funcao); pg.fill("#mk-data", dia); pg.fill("#mk-ent", ent); pg.fill("#mk-sai", sai)
        pg.click("#dlg-marcar button[type=submit]")
        return flash(pg)

    pg = nova()
    entrar(pg, "1000", "1000", "Brigada#2026")
    ok("Unidade 10" in pg.locator(".hero h2").inner_text(), "mestre começa na Unidade 10")
    ok(pg.locator(".side .un-sel option").count() == 10, "mestre vê as 10 unidades no seletor")

    pg.goto(B + "?p=fibras")
    ok(pg.locator("#tab-fibras tbody tr").count() == 103, "Unidade 10 tem as 103 Fibras")
    for f in ["1000", "1101", "1102"]: editar(pg, f, motorista=True)
    # Nova Fibra em duas unidades
    pg.click("[data-nova]"); pg.fill("#fb-fibra", "99901"); pg.fill("#fb-nome", "Bombeiro Duas Unidades")
    pg.locator('#fb-unidades .un-it[data-un="3"] .fb-un').check(); pg.locator("#fb-motorista").check()
    pg.click("#dlg-fibra button[type=submit]")
    ok("99901 cadastrada" in flash(pg), "Fibra nova criada nas Unidades 10 e 3")
    ok("10" in pg.locator("#tab-fibras tr", has_text="99901").inner_text() and "3" in pg.locator("#tab-fibras tr", has_text="99901").inner_text(), "lista mostra as duas unidades")
    # 1105 vira admin da Unidade 3
    r = editar(pg, "1105", un3=True, unadm3=True)
    ok("atualizado" in r, "1105 promovido a admin da Unidade 3")
    # Mestre não pode tirar o próprio mestre
    ok("próprio acesso de admin mestre" in editar(pg, "1000", mestre=False), "mestre não remove o próprio acesso")

    # Escala na Unidade 3
    unidade(pg, 3)
    ok("Unidade 3" in pg.locator(".hero h2").inner_text(), "troca para a Unidade 3")
    r = marcar(pg, "2026-11-29", "99901", "motorista", "07:00", "19:00"); ok("adicionado" in r, "plantão na Unidade 3: " + r)
    ok(pg.locator("#mk-fibra option").count() == 2, "admin só escala Fibras da unidade (99901 e 1105): %d" % pg.locator("#mk-fibra option").count())
    r = marcar(pg, "2026-11-29", "1105", "bombeiro", "07:00", "19:00"); ok("adicionado" in r, "1105 escalado na Unidade 3")
    # Conflito entre unidades
    unidade(pg, 10)
    r = marcar(pg, "2026-11-29", "99901", "bombeiro", "10:00", "12:00")
    ok("Já existe" in r and "Unidade 3" in r, "conflito entre unidades bloqueado: " + r)
    r = marcar(pg, "2026-11-29", "1101", "motorista", "07:00", "19:00"); ok("adicionado" in r, "plantão na Unidade 10")
    r = marcar(pg, "2026-11-30", "1105", "bombeiro", "08:00", "20:00"); ok("adicionado" in r, "1105 também na Unidade 10 (é membro)")
    # Escalas separadas
    pg.goto(B + "?p=escala&m=2026-11&d=2026-11-29")
    t10 = pg.locator("#painel").inner_text()
    ok("Bruno" in t10 and "Duas Unidades" not in t10, "Unidade 10 não mostra plantão da Unidade 3")
    unidade(pg, 3); pg.goto(B + "?p=escala&m=2026-11&d=2026-11-29")
    t3 = pg.locator("#painel").inner_text()
    ok("Bombeiro Unidades" in t3 and "Bruno" not in t3, "Unidade 3 mostra só os dela")
    pg.screenshot(path=OUT + "u1_escala_unidade3.png")

    # Admin de unidade (1105)
    entrar(pg, "1105", "1105", "Plantao#U10x")
    opts = pg.locator(".side .un-sel option").all_inner_texts()
    ok(len(opts) == 2 and any("3" in o and "admin" in o for o in opts), "admin da U3 vê só suas 2 unidades: %s" % opts)
    pg.goto(B + "?p=fibras")
    ok("Unidade 3" in pg.locator(".hero h2").inner_text(), "Gestão de Fibras abre na unidade que ele administra")
    ok(pg.locator("#tab-fibras tbody tr").count() == 2, "admin da U3 vê só as Fibras da U3")
    ok(pg.locator("text=Todas as unidades").count() == 0, "admin de unidade não vê 'todas as unidades'")
    ok(pg.locator("button[value=excluir]").count() == 0, "admin de unidade não exclui do sistema")
    pg.screenshot(path=OUT + "u2_fibras_admin_u3.png")
    # Inclui alguém da U10 na U3 (Fibra já existe)
    pg.click("[data-nova]"); pg.fill("#fb-fibra", "1113"); pg.fill("#fb-nome", "x"); pg.click("#dlg-fibra button[type=submit]")
    ok("já existia" in flash(pg), "admin da U3 inclui Fibra existente na sua unidade")
    ok(pg.locator("#tab-fibras tbody tr").count() == 3, "agora a U3 tem 3 Fibras")
    # Não consegue administrar a U10 por URL
    unidade(pg, 10, "fibras")
    ok("Unidade 10" not in pg.locator(".hero h2").inner_text() or "Escala" in pg.locator(".hero h2").inner_text(), "não entra no admin da U10")
    pg.goto(B + "?p=unidade&n=10&volta=escala")
    pg.goto(B + "?p=escala&m=2026-11&d=2026-11-29")
    ok(pg.locator("#painel button[aria-label='Remover da escala']").count() == 0, "na U10 ele é só bombeiro (sem remover)")
    pg.goto(B + "?p=relatorios")
    ok("Unidade 3" in pg.locator(".hero h2").inner_text(), "relatório do admin da U3 fica na U3")
    ok(pg.locator("select[name=un]").count() == 0, "admin de unidade não escolhe 'todas' no relatório")

    # Bombeiro só da U10
    entrar(pg, "1106", "1106", "Plantao#U10x")
    ok(pg.locator(".side .un-sel").count() == 0 and "Unidade 10" in pg.locator(".side .un-fixa").inner_text(), "bombeiro de 1 unidade não vê seletor")
    pg.goto(B + "?p=unidade&n=3&volta=escala")
    ok("Unidade 10" in pg.locator(".hero h2").inner_text(), "bombeiro não acessa a U3 por URL")
    pg.goto(B + "?p=escala&m=2026-11&d=2026-11-30")
    pg.locator("#painel [data-marcar].btn").click()
    pg.evaluate("document.querySelector('#dlg-marcar input[name=unidade]').value='3'")
    pg.fill("#mk-ent", "08:00"); pg.fill("#mk-sai", "10:00"); pg.click("#dlg-marcar button[type=submit]")
    ok("não pertence" in flash(pg), "bombeiro não marca em unidade que não é dele")
    ok(pg.locator(".tabbar a", has_text="Admin").count() == 0, "bombeiro não tem aba Admin")

    # Bombeiro de duas unidades marca na U3
    entrar(pg, "99901", "99901", "Plantao#U10x")
    pg.goto(B + "?p=unidade&n=3&volta=escala")
    pg.goto(B + "?p=escala&m=2026-11&d=2026-11-30")
    pg.locator("#painel [data-marcar].btn").click(); pg.select_option("#mk-funcao", "bombeiro")
    pg.fill("#mk-ent", "07:00"); pg.fill("#mk-sai", "19:00"); pg.click("#dlg-marcar button[type=submit]")
    ok("marcado" in flash(pg), "bombeiro de 2 unidades marca na U3")
    pg.goto(B + "?p=meus"); ok(pg.locator(".shift .tag", has_text="Unidade 3").count() >= 1, "Meus plantões mostra a unidade")
    pg.locator(".shift", has_text="30").locator("[data-cancelar]").click()
    pg.fill("#cx-motivo", "Imprevisto"); pg.click("#dlg-cancelar button[type=submit]")

    # Admin U3 aprova; mestre vê também
    entrar(pg, "1105", "Plantao#U10x")
    pg.goto(B + "?p=aprovacoes"); ok(pg.locator(".req").count() == 1, "admin da U3 vê o pedido da U3")
    entrar(pg, "1000", "Brigada#2026")
    pg.goto(B + "?p=aprovacoes"); ok(pg.locator(".req").count() == 1 and "Unidade 3" in pg.locator(".req").inner_text(), "mestre vê pedidos de todas as unidades com a etiqueta")
    pg.click("button[value=aprovar]"); ok("aprovado" in flash(pg), "mestre aprova")
    pg.goto(B + "?p=relatorios&de=2026-11-01&ate=2026-11-30&un=todas")
    ok("Todas as unidades" in pg.locator("h3", has_text="Horas por Fibra").inner_text(), "mestre gera relatório de todas as unidades")
    r = pg.request.get(B + "?p=pdf&de=2026-11-01&ate=2026-11-30&un=todas"); ok(r.body()[:4] == b"%PDF", "PDF de todas as unidades")
    pg.goto(B + "?p=fibras&todas=1"); ok(pg.locator("#tab-fibras tbody tr").count() == 104, "mestre vê todas as 104 Fibras")
    # Tirar da unidade
    unidade(pg, 3, "fibras")
    pg.locator("#tab-fibras tr", has_text="1113").locator("button[value=remover_un]").click()
    ok("removida da Unidade 3" in flash(pg), "remover Fibra só de uma unidade")
    pg.goto(B + "?p=fibras&todas=1"); ok("10" in pg.locator("#tab-fibras tr", has_text="1113").inner_text(), "continua na Unidade 10")

    m = nova(390, 844, True)
    entrar(m, "1000", "Brigada#2026")
    m.goto(B + "?p=escala&m=2026-11"); m.screenshot(path=OUT + "u3_celular.png")
    unidade(pg, 3, "fibras"); pg.locator("button[data-editar*='99901']").click(); pg.wait_for_timeout(200)
    pg.locator("#dlg-fibra").screenshot(path=OUT + "u4_editar.png")
    br.close()
print("\nERROS:", json.dumps(erros, ensure_ascii=False, indent=1) if erros else "nenhum")
