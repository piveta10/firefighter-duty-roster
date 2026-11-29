<?php
$u = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post();
    $c = q("SELECT c.*, p.unidade FROM cancelamentos c JOIN plantoes p ON p.id = c.plantao_id WHERE c.id = ? AND c.status = 'pendente'", [(int)($_POST['id'] ?? 0)])->fetch();
    $acao = (string)($_POST['acao'] ?? '');
    if ($c && !eh_admin_un($u, (int)$c['unidade'])) { http_response_code(403); exit('Acesso restrito ao administrador da unidade.'); }
    if ($c && in_array($acao, ['aprovar', 'recusar'], true)) {
        $novo = $acao === 'aprovar' ? 'aprovado' : 'recusado';
        q('UPDATE cancelamentos SET status = ?, decidido_por = ?, decidido_em = ? WHERE id = ?', [$novo, $u['fibra'], agora(), $c['id']]);
        if ($novo === 'aprovado') q("UPDATE plantoes SET status = 'cancelado' WHERE id = ?", [$c['plantao_id']]);
        auditar($u['fibra'], 'cancelamento_' . $novo, "Pedido #{$c['id']} · plantão #{$c['plantao_id']} · Fibra {$c['fibra']}");
        flash($novo === 'aprovado' ? 'Cancelamento aprovado. O plantão saiu da escala.' : 'Cancelamento recusado. O plantão continua na escala.');
    }
    redirect('aprovacoes');
}

// Pedidos de todas as unidades que este usuário administra (mestre: todas)
$uns = implode(',', array_map('intval', unidades_admin($u)));
$pend = q("SELECT c.*, p.inicio, p.fim, p.funcao, p.unidade, f.nome FROM cancelamentos c
           JOIN plantoes p ON p.id = c.plantao_id JOIN fibras f ON f.fibra = c.fibra
           WHERE c.status = 'pendente' AND p.unidade IN ($uns) ORDER BY p.inicio")->fetchAll();
$hist = q("SELECT c.*, p.inicio, p.fim, p.unidade, f.nome FROM cancelamentos c
           JOIN plantoes p ON p.id = c.plantao_id JOIN fibras f ON f.fibra = c.fibra
           WHERE c.status <> 'pendente' AND p.unidade IN ($uns) ORDER BY c.decidido_em DESC LIMIT 15")->fetchAll();
$varias = count(unidades_admin($u)) > 1;

topo('Aprovações', 'aprovacoes', $u);
admin_tabs('aprovacoes');
?>
<div class="grid-2">
  <section class="card">
    <h3><?= ic('check') ?> Cancelamentos aguardando <span class="tag <?= $pend ? 'red' : 'green' ?>"><?= count($pend) ?></span></h3>
    <?php if (!$pend): ?><p class="muted">Nenhum pedido pendente.</p><?php endif; ?>
    <?php foreach ($pend as $c): ?>
      <div class="req">
        <div><b><?= e($c['nome']) ?></b> <span class="muted">· <?= e($c['fibra']) ?></span><?= $varias ? ' <span class="tag">' . e(nome_unidade((int)$c['unidade'])) . '</span>' : '' ?></div>
        <div class="muted"><?= e(FUNCOES[$c['funcao']]) ?> · <?= DIAS_SEMANA[(int)date('w', strtotime($c['inicio']))] ?>, <?= fmt_data($c['inicio']) ?> · <?= fmt_hora($c['inicio']) ?>–<?= fmt_hora($c['fim']) ?></div>
        <div class="motivo">“<?= e($c['motivo']) ?>”</div>
        <form method="post" class="acts"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <button class="btn sm ok" name="acao" value="aprovar">Aprovar cancelamento</button>
          <button class="btn sm ghost" name="acao" value="recusar">Recusar</button>
          <a class="btn sm ghost" href="<?= url('unidade', ['n' => $c['unidade'], 'volta' => 'escala']) ?>">Ver a escala</a>
        </form>
      </div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h3><?= ic('clock') ?> Decisões recentes</h3>
    <?php if (!$hist): ?><p class="muted">Nenhuma decisão ainda.</p><?php endif; ?>
    <?php foreach ($hist as $c): ?>
      <div class="row-l"><span><?= e(nome_curto($c['nome'])) ?> <small class="muted"><?= fmt_data($c['inicio']) ?><?= $varias ? ' · U' . (int)$c['unidade'] : '' ?></small></span>
        <span class="tag <?= $c['status'] === 'aprovado' ? 'green' : 'red' ?>"><?= $c['status'] === 'aprovado' ? 'Aprovado' : 'Recusado' ?></span></div>
    <?php endforeach; ?>
  </section>
</div>
<?php rodape('aprovacoes', $u);
