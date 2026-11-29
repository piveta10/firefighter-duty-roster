<?php
$u = exigir_admin();
$un = $u['un'];
$meusAdm = unidades_admin($u);   // unidades que este admin pode mexer
$todas = $u['mestre'] && !empty($_GET['todas']);
$inativos = $u['mestre'] && !empty($_GET['inativos']);
$voltar = array_filter(['todas' => $todas ? 1 : null, 'inativos' => $inativos ? 1 : null]);

function mestres_ativos(): int { return (int)q('SELECT COUNT(*) FROM fibras WHERE mestre = 1 AND ativo = 1')->fetchColumn(); }
function pode_mexer(array $u, string $fibra): bool {
    if ($u['mestre']) return true;
    return (bool)array_intersect(array_keys(vinculos($fibra)), unidades_admin($u));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post();
    $acao = (string)($_POST['acao'] ?? '');
    $fibra = mb_substr(trim((string)($_POST['fibra'] ?? '')), 0, 20);
    $alvoAtual = $fibra !== '' ? q('SELECT * FROM fibras WHERE fibra = ?', [$fibra])->fetch() : false;

    if ($acao === 'salvar') {
        $nome = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['nome'] ?? ''))), 0, 150);
        $fx = [];
        foreach (array_keys(FUNCOES) as $k) $fx[$k] = isset($_POST[$k]) ? 1 : 0;
        $original = mb_substr(trim((string)($_POST['original'] ?? '')), 0, 20);
        // Unidades marcadas no formulário: [n => admin?]; só valem as que este admin controla
        $marcadas = [];
        $unPost = is_array($_POST['un'] ?? null) ? $_POST['un'] : [];
        $admPost = is_array($_POST['unadm'] ?? null) ? $_POST['unadm'] : [];
        foreach ($meusAdm as $n) if (isset($unPost[$n])) $marcadas[$n] = isset($admPost[$n]) ? 1 : 0;
        $mestre = $u['mestre'] ? (isset($_POST['mestre']) ? 1 : 0) : null;

        if (!preg_match('/^[A-Za-z]?-?\d{1,10}$/', $fibra)) flash('Fibra inválida. Use só números (ex.: 1234).', 'erro');
        elseif ($nome === '') flash('Informe o nome.', 'erro');
        elseif (!array_sum($fx)) flash('Marque pelo menos uma função.', 'erro');
        elseif ($original === '') {
            $existe = q('SELECT * FROM fibras WHERE fibra = ?', [$fibra])->fetch();
            if ($existe && !$u['mestre']) {
                // Já cadastrada em outra unidade: o admin da unidade só inclui na unidade dele
                foreach ($marcadas ?: [$un => 0] as $n => $adm) q('DELETE FROM fibra_unidades WHERE fibra = ? AND unidade = ?', [$fibra, $n]);
                foreach ($marcadas ?: [$un => 0] as $n => $adm) q('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,?)', [$fibra, $n, $adm]);
                if (!$existe['ativo']) q('UPDATE fibras SET ativo = 1 WHERE fibra = ?', [$fibra]);
                auditar($u['fibra'], 'fibra_vinculada', "$fibra → " . implode(',', array_keys($marcadas ?: [$un => 0])));
                flash("A Fibra $fibra (" . $existe['nome'] . ') já existia e foi incluída na sua unidade.');
            } elseif ($existe) flash("A Fibra $fibra já está cadastrada. Use o botão de editar.", 'erro');
            else {
                db()->beginTransaction();
                q('INSERT INTO fibras (fibra, nome, motorista, bombeiro, socorrista, estagiario, mestre, senha_hash, trocar_senha, criado_em) VALUES (?,?,?,?,?,?,?,?,1,?)',
                  [$fibra, $nome, $fx['motorista'], $fx['bombeiro'], $fx['socorrista'], $fx['estagiario'], (int)$mestre, '', agora()]);
                foreach ($marcadas ?: [$un => 0] as $n => $adm) q('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,?)', [$fibra, $n, $adm]);
                db()->commit();
                auditar($u['fibra'], 'fibra_incluida', "$fibra · $nome");
                flash("Fibra $fibra cadastrada. A senha inicial é o próprio número da Fibra.");
            }
        } else {
            $alvo = q('SELECT * FROM fibras WHERE fibra = ?', [$original])->fetch();
            $antes = vinculos($original);
            // Sem gestão total (pessoa também é de unidade que ele não administra): só mexe nas unidades dele
            $total = $alvo && pode_gerenciar($u, $alvo);
            if ($alvo && !$total) { $fibra = $original; $nome = $alvo['nome']; $fx = []; foreach (array_keys(FUNCOES) as $k) $fx[$k] = (int)$alvo[$k]; }
            if (!$alvo || !pode_mexer($u, $original)) flash('Fibra não encontrada.', 'erro');
            elseif ($fibra !== $original && q('SELECT 1 FROM fibras WHERE fibra = ?', [$fibra])->fetch()) flash("A Fibra $fibra já existe.", 'erro');
            elseif ($original === $u['fibra'] && $u['mestre'] && !$mestre) flash('Você não pode tirar o seu próprio acesso de admin mestre.', 'erro');
            elseif ($alvo['mestre'] && $mestre === 0 && mestres_ativos() <= 1) flash('O sistema precisa de pelo menos um admin mestre.', 'erro');
            elseif ($original === $u['fibra'] && !$u['mestre'] && array_diff(unidades_admin($u), array_keys(array_filter($marcadas)))) flash('Você não pode tirar o seu próprio acesso de administrador.', 'erro');
            else {
                db()->beginTransaction();
                q('UPDATE fibras SET fibra = ?, nome = ?, motorista = ?, bombeiro = ?, socorrista = ?, estagiario = ? WHERE fibra = ?',
                  [$fibra, $nome, $fx['motorista'], $fx['bombeiro'], $fx['socorrista'], $fx['estagiario'], $original]);
                if ($mestre !== null) q('UPDATE fibras SET mestre = ? WHERE fibra = ?', [$mestre, $fibra]);
                if ($fibra !== $original) {
                    foreach (['plantoes', 'cancelamentos', 'fibra_unidades'] as $t) q("UPDATE $t SET fibra = ? WHERE fibra = ?", [$fibra, $original]);
                }
                // Atualiza só as unidades que este admin controla; as demais ficam como estavam
                foreach ($meusAdm as $n) {
                    q('DELETE FROM fibra_unidades WHERE fibra = ? AND unidade = ?', [$fibra, $n]);
                    if (isset($marcadas[$n])) q('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,?)', [$fibra, $n, $marcadas[$n]]);
                    elseif (isset($antes[$n])) q("UPDATE plantoes SET status = 'cancelado' WHERE fibra = ? AND unidade = ? AND inicio > ? AND status = 'ativo'", [$fibra, $n, agora()]);
                }
                db()->commit();
                if ($original === $u['fibra']) $_SESSION['fibra'] = $fibra;
                auditar($u['fibra'], 'fibra_editada', "$original → $fibra · $nome · unidades " . json_encode($marcadas));
                flash('Cadastro de ' . nome_curto($nome) . ' atualizado.');
            }
        }
    } elseif ($acao === 'senha') {
        if (!$alvoAtual || !pode_gerenciar($u, $alvoAtual)) { flash('Você não pode redefinir a senha desta Fibra. Peça ao admin mestre.', 'erro'); redirect('fibras', $voltar); }
        q('UPDATE fibras SET senha_hash = ?, trocar_senha = 1 WHERE fibra = ?', ['', $fibra]);
        auditar($u['fibra'], 'senha_redefinida', $fibra);
        flash("Senha da Fibra $fibra redefinida para o número da Fibra. No próximo acesso será pedida uma nova senha.");
    } elseif ($acao === 'remover_un' && in_array($un, $meusAdm, true)) {
        // Tira a Fibra só desta unidade (continua nas outras)
        $vAlvo = $alvoAtual ? vinculos($fibra) : [];
        if ($fibra === $u['fibra'] && !$u['mestre']) flash('Você não pode se remover da unidade que administra.', 'erro');
        elseif (!$alvoAtual || !isset($vAlvo[$un])) flash('Fibra não encontrada nesta unidade.', 'erro');
        elseif (!$u['mestre'] && ($alvoAtual['mestre'] || !empty($vAlvo[$un]))) flash('Só o admin mestre pode tirar um administrador da unidade.', 'erro');
        else {
            q('DELETE FROM fibra_unidades WHERE fibra = ? AND unidade = ?', [$fibra, $un]);
            q("UPDATE plantoes SET status = 'cancelado' WHERE fibra = ? AND unidade = ? AND inicio > ? AND status = 'ativo'", [$fibra, $un, agora()]);
            auditar($u['fibra'], 'fibra_removida_unidade', "$fibra · " . nome_unidade($un));
            flash("Fibra $fibra removida da " . nome_unidade($un) . '. Os plantões futuros dela nesta unidade foram cancelados.');
        }
    } elseif ($acao === 'excluir' && $u['mestre']) {
        // Só o mestre exclui do sistema
        $alvo = q('SELECT * FROM fibras WHERE fibra = ?', [$fibra])->fetch();
        if ($fibra === $u['fibra']) flash('Você não pode excluir a sua própria Fibra.', 'erro');
        elseif ($alvo && $alvo['mestre'] && mestres_ativos() <= 1) flash('Não é possível excluir o único admin mestre.', 'erro');
        elseif ($alvo) {
            q("UPDATE plantoes SET status = 'cancelado' WHERE fibra = ? AND inicio > ? AND status = 'ativo'", [$fibra, agora()]);
            $temHist = q('SELECT 1 FROM plantoes WHERE fibra = ? LIMIT 1', [$fibra])->fetch();
            q('DELETE FROM fibra_unidades WHERE fibra = ?', [$fibra]);
            if ($temHist) q('UPDATE fibras SET ativo = 0, mestre = 0 WHERE fibra = ?', [$fibra]);
            else q('DELETE FROM fibras WHERE fibra = ?', [$fibra]);
            auditar($u['fibra'], 'fibra_excluida', "$fibra · {$alvo['nome']}");
            flash(nome_curto($alvo['nome']) . ' foi excluído(a) do sistema e de todas as escalas.' . ($temHist ? ' As horas já cumpridas continuam nos relatórios.' : ''));
        }
    } elseif ($acao === 'reativar' && $u['mestre']) {
        q('UPDATE fibras SET ativo = 1 WHERE fibra = ?', [$fibra]);
        if (!vinculos($fibra)) q('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,0)', [$fibra, $un]);
        auditar($u['fibra'], 'fibra_reativada', $fibra);
        flash("Fibra $fibra reativada na " . nome_unidade($un) . '.');
    } elseif ($acao === 'importar') {
        require_once __DIR__ . '/../inc/planilha.php';
        $arq = $_FILES['planilha'] ?? null;
        if (!$arq || !is_array($arq) || $arq['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arq['tmp_name'])) flash('Selecione a planilha (.xlsx ou .csv).', 'erro');
        elseif ($arq['size'] > 5 * 1024 * 1024) flash('Planilha muito grande (máximo 5 MB).', 'erro');
        elseif (!in_array(strtolower(pathinfo($arq['name'], PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) flash('Formato não aceito. Use .xlsx ou .csv.', 'erro');
        else {
            try {
                $linhas = ler_planilha($arq['tmp_name'], $arq['name']);
                $novos = $atual = $outras = 0;
                db()->beginTransaction();
                foreach ($linhas as $l) {
                    // Coluna "Unidade" opcional; sem ela (ou fora do alcance deste admin) vai para a unidade selecionada
                    $dest = ($l['unidade'] && in_array($l['unidade'], $meusAdm, true)) ? $l['unidade'] : $un;
                    $ex = q('SELECT * FROM fibras WHERE fibra = ?', [$l['fibra']])->fetch();
                    $fx = $l['funcoes'];
                    if ($fx !== null && !array_sum($fx)) $fx['bombeiro'] = 1;
                    if ($ex) {
                        if (pode_gerenciar($u, $ex)) {
                            q('UPDATE fibras SET nome = ?, ativo = 1 WHERE fibra = ?', [$l['nome'], $l['fibra']]);
                            if ($fx) q('UPDATE fibras SET motorista = ?, bombeiro = ?, socorrista = ?, estagiario = ? WHERE fibra = ?', [$fx['motorista'], $fx['bombeiro'], $fx['socorrista'], $fx['estagiario'], $l['fibra']]);
                        } else $outras++;
                        $atual++;
                    } else {
                        $fx = $fx ?? ['motorista' => 0, 'bombeiro' => 1, 'socorrista' => 0, 'estagiario' => 0];
                        q('INSERT INTO fibras (fibra, nome, motorista, bombeiro, socorrista, estagiario, mestre, senha_hash, trocar_senha, criado_em) VALUES (?,?,?,?,?,?,0,?,1,?)',
                          [$l['fibra'], $l['nome'], $fx['motorista'], $fx['bombeiro'], $fx['socorrista'], $fx['estagiario'], '', agora()]);
                        $novos++;
                    }
                    if (!q('SELECT 1 FROM fibra_unidades WHERE fibra = ? AND unidade = ?', [$l['fibra'], $dest])->fetch())
                        q('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,?)', [$l['fibra'], $dest, $l['admin'] ? 1 : 0]);
                    elseif ($l['admin']) q('UPDATE fibra_unidades SET admin = 1 WHERE fibra = ? AND unidade = ?', [$l['fibra'], $dest]);
                }
                db()->commit();
                auditar($u['fibra'], 'importacao', nome_unidade($un) . " · $novos novos, $atual existentes · {$arq['name']}");
                flash($linhas ? "Planilha importada na " . nome_unidade($un) . ": $novos Fibras novas e $atual que já existiam." . ($outras ? " $outras delas são de outras unidades e foram só incluídas nesta." : '') : 'Nenhuma linha com Fibra e nome foi encontrada na planilha.', $linhas ? 'ok' : 'erro');
            } catch (Throwable $ex) {
                if (db()->inTransaction()) db()->rollBack();
                flash($ex->getMessage(), 'erro');
            }
        }
    }
    redirect('fibras', $voltar);
}

/* ---------- Lista ---------- */
if ($inativos) {
    $lista = q('SELECT f.* FROM fibras f WHERE f.ativo = 0 ORDER BY f.nome')->fetchAll();
} elseif ($todas) {
    $lista = q('SELECT f.* FROM fibras f WHERE f.ativo = 1 ORDER BY f.nome')->fetchAll();
} else {
    $lista = q('SELECT f.* FROM fibras f JOIN fibra_unidades v ON v.fibra = f.fibra AND v.unidade = ? WHERE f.ativo = 1 ORDER BY f.nome', [$un])->fetchAll();
}
// Vínculos de todos de uma vez
$vinc = [];
foreach (q('SELECT fibra, unidade, admin FROM fibra_unidades ORDER BY unidade')->fetchAll() as $v) $vinc[$v['fibra']][(int)$v['unidade']] = (int)$v['admin'];
$futuros = [];
foreach (q("SELECT fibra, COUNT(*) n FROM plantoes WHERE status = 'ativo' AND inicio > ? AND unidade = ? GROUP BY fibra", [agora(), $un])->fetchAll() as $r) $futuros[$r['fibra']] = (int)$r['n'];

$totUn = (int)q('SELECT COUNT(*) FROM fibra_unidades v JOIN fibras f ON f.fibra = v.fibra WHERE v.unidade = ? AND f.ativo = 1', [$un])->fetchColumn();
$totMot = (int)q('SELECT COUNT(*) FROM fibra_unidades v JOIN fibras f ON f.fibra = v.fibra WHERE v.unidade = ? AND f.ativo = 1 AND f.motorista = 1', [$un])->fetchColumn();
$totAdm = (int)q('SELECT COUNT(*) FROM fibra_unidades v JOIN fibras f ON f.fibra = v.fibra WHERE v.unidade = ? AND f.ativo = 1 AND v.admin = 1', [$un])->fetchColumn();

topo('Gestão de Fibras', 'fibras', $u);
admin_tabs('fibras');
?>
<div class="kpis">
  <div class="kpi"><small>Fibras na <?= e(nome_unidade($un)) ?></small><b><?= $totUn ?></b></div>
  <div class="kpi"><small>Habilitados como motorista</small><b class="<?= $totMot ? '' : 'red' ?>"><?= $totMot ?></b></div>
  <div class="kpi"><small>Admins da unidade</small><b><?= $totAdm ?></b></div>
</div>
<?php if (!$totMot && $totUn): ?>
  <div class="flash erro"><?= ic('alert', 16) ?><span>Ninguém da <?= e(nome_unidade($un)) ?> está habilitado como <b>motorista</b>. Edite os cadastros e marque quem dirige.</span></div>
<?php endif; ?>
<section class="card">
  <div class="toolbar">
    <input type="search" placeholder="Buscar por nome ou Fibra" data-filtro="#tab-fibras tbody tr" aria-label="Buscar Fibra">
    <button type="button" class="btn" data-abrir="dlg-fibra" data-nova><?= ic('plus') ?> Incluir Fibra</button>
    <button type="button" class="btn ghost" data-abrir="dlg-import"><?= ic('upload') ?> Importar planilha</button>
    <?php if ($u['mestre']): ?>
      <a class="btn ghost" href="<?= url('fibras', $todas || $inativos ? [] : ['todas' => 1]) ?>"><?= $todas || $inativos ? 'Só ' . e(nome_unidade($un)) : 'Todas as unidades' ?></a>
      <?php if (!$inativos): ?><a class="btn ghost" href="<?= url('fibras', ['inativos' => 1]) ?>">Excluídos</a><?php endif; ?>
    <?php endif; ?>
  </div>
  <p class="help mostrando">Mostrando: <b><?= $inativos ? 'Fibras excluídas do sistema' : ($todas ? 'todas as Fibras, de todas as unidades' : 'Fibras da ' . e(nome_unidade($un))) ?></b> · <?= count($lista) ?></p>
  <div class="table-wrap">
  <table class="tbl" id="tab-fibras">
    <thead><tr><th>Fibra</th><th>Nome</th><th>Funções</th><th>Unidades</th><th class="r">Ações</th></tr></thead>
    <tbody>
    <?php foreach ($lista as $f):
        $vs = $vinc[$f['fibra']] ?? [];
        $editavel = $u['mestre'] || array_intersect(array_keys($vs), $meusAdm);
        $total = $u['mestre'] || (!$f['mestre'] && $vs && !array_diff(array_keys($vs), $meusAdm)); ?>
      <tr>
        <td class="mono"><?= e($f['fibra']) ?></td>
        <td><?= e($f['nome']) ?><?= $f['mestre'] ? ' <span class="tag red">Mestre</span>' : '' ?><?= $f['trocar_senha'] && !$inativos ? ' <small class="muted">· 1º acesso pendente</small>' : '' ?></td>
        <td><?php foreach (funcoes_de($f) as $k => $n): ?><span class="tag <?= ['motorista' => 'blue', 'bombeiro' => 'green', 'socorrista' => 'teal', 'estagiario' => 'violet'][$k] ?>"><?= e($n) ?></span> <?php endforeach; ?></td>
        <td><?php foreach ($vs as $n => $adm): ?><span class="tag <?= $adm ? 'red' : ($n === $un ? 'green' : '') ?>" title="<?= $adm ? 'Admin da unidade' : '' ?>"><?= $n ?><?= $adm ? ' · admin' : '' ?></span> <?php endforeach; ?><?= $vs ? '' : '<span class="muted">nenhuma</span>' ?></td>
        <td class="r acts-row">
          <?php if ($inativos): ?>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="fibra" value="<?= e($f['fibra']) ?>"><button class="btn sm ghost" name="acao" value="reativar">Reativar na <?= e(nome_unidade($un)) ?></button></form>
          <?php elseif ($editavel): ?>
            <button type="button" class="ib" title="Editar" aria-label="Editar <?= e($f['nome']) ?>" data-abrir="dlg-fibra"
              data-editar='<?= e(json_encode(['fibra' => $f['fibra'], 'nome' => $f['nome'], 'motorista' => (int)$f['motorista'], 'bombeiro' => (int)$f['bombeiro'], 'socorrista' => (int)$f['socorrista'], 'estagiario' => (int)$f['estagiario'], 'mestre' => (int)$f['mestre'], 'un' => (object)$vs, 'total' => $total])) ?>'><?= ic('edit', 16) ?></button>
            <?php if ($total): ?>
            <form method="post" data-confirmar="Redefinir a senha de <?= e($f['nome']) ?> para o número da Fibra?"><?= csrf_campo() ?><input type="hidden" name="fibra" value="<?= e($f['fibra']) ?>"><button class="ib" name="acao" value="senha" title="Redefinir senha" aria-label="Redefinir senha"><?= ic('key', 16) ?></button></form>
            <?php endif; ?>
            <?php if (isset($vs[$un]) && ($u['mestre'] || (!$f['mestre'] && empty($vs[$un])))): ?>
            <form method="post" data-confirmar="Tirar <?= e($f['nome']) ?> da <?= e(nome_unidade($un)) ?>?<?= !empty($futuros[$f['fibra']]) ? ' Os ' . $futuros[$f['fibra']] . ' plantões futuros nesta unidade serão cancelados.' : '' ?> Ele(a) continua nas outras unidades."><?= csrf_campo() ?><input type="hidden" name="fibra" value="<?= e($f['fibra']) ?>"><button class="ib danger" name="acao" value="remover_un" title="Remover da <?= e(nome_unidade($un)) ?>" aria-label="Remover da unidade"><?= ic('out', 16) ?></button></form>
            <?php endif; ?>
            <?php if ($u['mestre']): ?>
            <form method="post" data-confirmar="EXCLUIR <?= e($f['nome']) ?> do sistema e de todas as unidades? Os plantões futuros serão cancelados. As horas já cumpridas continuam nos relatórios."><?= csrf_campo() ?><input type="hidden" name="fibra" value="<?= e($f['fibra']) ?>"><button class="ib danger" name="acao" value="excluir" title="Excluir do sistema" aria-label="Excluir do sistema"><?= ic('trash', 16) ?></button></form>
            <?php endif; ?>
          <?php else: ?><span class="muted small">outra unidade</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$lista): ?><tr><td colspan="5" class="muted">Nenhuma Fibra aqui ainda. Use “Incluir Fibra” ou “Importar planilha”.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>

<dialog id="dlg-fibra" class="dlg">
  <form method="post" class="form" action="<?= url('fibras', $voltar) ?>">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar"><input type="hidden" name="original" id="fb-original">
    <div class="dlg-h"><b id="fb-titulo">Incluir Fibra</b><button type="button" class="ar" data-fechar-dlg aria-label="Fechar"><?= ic('x', 16) ?></button></div>
    <label for="fb-fibra">Fibra (registro)</label><input id="fb-fibra" name="fibra" required inputmode="numeric">
    <label for="fb-nome">Nome completo</label><input id="fb-nome" name="nome" required>
    <label>Funções</label>
    <div class="checks">
      <label><input type="checkbox" name="motorista" id="fb-motorista"> Motorista</label>
      <label><input type="checkbox" name="bombeiro" id="fb-bombeiro" checked> Bombeiro</label>
      <label><input type="checkbox" name="socorrista" id="fb-socorrista"> Socorrista</label>
      <label><input type="checkbox" name="estagiario" id="fb-estagiario"> Estagiário</label>
    </div>
    <label>Unidades <small class="muted">(onde pode marcar plantão · “admin” administra a unidade)</small></label>
    <div class="un-grid" id="fb-unidades" data-atual="<?= (int)$un ?>">
      <?php foreach (todas_unidades() as $n): $pode = in_array($n, $meusAdm, true); ?>
        <div class="un-it<?= $pode ? '' : ' off' ?>" data-un="<?= $n ?>">
          <label><input type="checkbox" name="un[<?= $n ?>]" class="fb-un" <?= $pode ? '' : 'disabled' ?>> <?= $n ?></label>
          <label class="adm"><input type="checkbox" name="unadm[<?= $n ?>]" class="fb-unadm" <?= $pode ? '' : 'disabled' ?>> admin</label>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (!$u['mestre']): ?><p class="help">Você só altera as unidades que administra. As outras aparecem só para consulta.</p><?php endif; ?>
    <?php if ($u['mestre']): ?>
      <label class="switch"><input type="checkbox" name="mestre" id="fb-mestre"> <span>Admin mestre <small class="muted">(pode tudo, em todas as unidades)</small></span></label>
    <?php endif; ?>
    <p class="help" id="fb-help">A senha inicial será o próprio número da Fibra. Se a Fibra já existir em outra unidade, ela só é incluída na sua.</p>
    <button class="btn full" type="submit">Salvar</button>
  </form>
</dialog>

<dialog id="dlg-import" class="dlg">
  <form method="post" enctype="multipart/form-data" class="form" action="<?= url('fibras', $voltar) ?>">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="importar">
    <div class="dlg-h"><b>Importar planilha · <?= e(nome_unidade($un)) ?></b><button type="button" class="ar" data-fechar-dlg aria-label="Fechar"><?= ic('x', 16) ?></button></div>
    <p class="muted">Arquivo .xlsx ou .csv com a <b>Fibra na 1ª coluna</b> e o <b>nome na 2ª</b>. Colunas “Função” (Motorista, Bombeiro, Socorrista, Estagiário), “Unidade” e “Perfil” são opcionais.</p>
    <ul class="muted small">
      <li>Sem a coluna “Unidade”, todos entram na <?= e(nome_unidade($un)) ?>.</li>
      <li>Fibras novas entram com senha igual ao número da Fibra.</li>
      <li>Ninguém é excluído pela importação.</li>
    </ul>
    <input type="file" name="planilha" accept=".xlsx,.csv" required>
    <button class="btn full" type="submit"><?= ic('upload') ?> Importar</button>
  </form>
</dialog>
<?php rodape('fibras', $u);
