<?php
$u = exigir_login();

if ($p === 'cancelar') {
    exigir_post();
    $pl = q("SELECT * FROM plantoes WHERE id = ? AND fibra = ? AND status = 'ativo'", [(int)($_POST['id'] ?? 0), $u['fibra']])->fetch();
    $motivo = trim((string)($_POST['motivo'] ?? ''));
    if (!$pl) flash('Plantão não encontrado.', 'erro');
    elseif ($pl['inicio'] <= agora()) flash('Esse plantão já começou. Fale com o administrador.', 'erro');
    elseif (mb_strlen($motivo) < 3) flash('Informe o motivo do cancelamento.', 'erro');
    elseif (q("SELECT 1 FROM cancelamentos WHERE plantao_id = ? AND status = 'pendente'", [$pl['id']])->fetch()) flash('Já existe um pedido aguardando aprovação para esse plantão.', 'erro');
    else {
        q('INSERT INTO cancelamentos (plantao_id, fibra, motivo, status, criado_em) VALUES (?,?,?,?,?)', [$pl['id'], $u['fibra'], mb_substr($motivo, 0, 500), 'pendente', agora()]);
        auditar($u['fibra'], 'cancelamento_pedido', "Plantão #{$pl['id']}");
        flash('Pedido enviado. O plantão continua na escala até o administrador aprovar.');
    }
    redirect('meus');
}

$futuros = q("SELECT p.*, c.status AS pedido, c.motivo FROM plantoes p
              LEFT JOIN cancelamentos c ON c.plantao_id = p.id AND c.id = (SELECT MAX(id) FROM cancelamentos WHERE plantao_id = p.id)
              WHERE p.fibra = ? AND p.fim > ? AND p.status = 'ativo' ORDER BY p.inicio", [$u['fibra'], agora()])->fetchAll();
$recusados = q("SELECT c.*, p.inicio, p.fim FROM cancelamentos c JOIN plantoes p ON p.id = c.plantao_id
                WHERE c.fibra = ? AND c.status IN ('aprovado','recusado') ORDER BY c.decidido_em DESC LIMIT 5", [$u['fibra']])->fetchAll();

topo('Meus plantões', 'meus', $u);
?>
<div class="grid-2">
  <section class="card">
    <h3><?= ic('clock') ?> Próximos plantões</h3>
    <?php if (!$futuros): ?>
      <div class="empty-state"><b>Nenhum plantão marcado</b><p class="muted">Escolha um dia no calendário e marque seu horário.</p>
        <a class="btn" href="<?= url('escala') ?>"><?= ic('cal') ?> Abrir a escala</a></div>
    <?php endif; ?>
    <?php foreach ($futuros as $pl):
        $ts = strtotime($pl['inicio']); $comecou = $pl['inicio'] <= agora(); ?>
      <div class="shift">
        <div class="shift-d"><b><?= date('d', $ts) ?></b><span><?= mb_substr(MESES[(int)date('n', $ts)], 0, 3) ?></span></div>
        <div class="shift-i">
          <b><?= e(FUNCOES[$pl['funcao']]) ?> <span class="tag"><?= e(nome_unidade((int)$pl['unidade'])) ?></span></b>
          <span class="muted"><?= DIAS_SEMANA[(int)date('w', $ts)] ?> · <?= fmt_hora($pl['inicio']) ?> – <?= fmt_hora($pl['fim']) ?> · <?= fmt_h(horas($pl['inicio'], $pl['fim'])) ?></span>
          <?php if ($pl['pedido'] === 'pendente'): ?><span class="tag amber"><?= ic('clock', 12) ?> Cancelamento aguardando aprovação</span>
          <?php elseif ($pl['pedido'] === 'recusado'): ?><span class="tag red">Cancelamento recusado</span><?php endif; ?>
        </div>
        <?php if ($comecou): ?><span class="tag green">Em andamento</span>
        <?php elseif ($pl['pedido'] !== 'pendente'): ?>
          <button type="button" class="btn ghost sm" data-cancelar="<?= (int)$pl['id'] ?>" data-desc="<?= e(fmt_data($pl['inicio']) . ' · ' . fmt_hora($pl['inicio']) . '–' . fmt_hora($pl['fim'])) ?>">Cancelar</button>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h3><?= ic('check') ?> Pedidos de cancelamento</h3>
    <p class="muted">Todo cancelamento precisa da autorização do administrador. Até lá, o plantão continua valendo.</p>
    <?php if (!$recusados): ?><p class="muted mt">Nenhum pedido respondido ainda.</p><?php endif; ?>
    <?php foreach ($recusados as $c): ?>
      <div class="row-l"><span><?= fmt_data($c['inicio']) ?> · <?= fmt_hora($c['inicio']) ?>–<?= fmt_hora($c['fim']) ?></span>
        <span class="tag <?= $c['status'] === 'aprovado' ? 'green' : 'red' ?>"><?= $c['status'] === 'aprovado' ? 'Aprovado' : 'Recusado' ?></span></div>
    <?php endforeach; ?>
  </section>
</div>

<dialog id="dlg-cancelar" class="dlg">
  <form method="post" action="<?= url('cancelar') ?>" class="form">
    <?= csrf_campo() ?><input type="hidden" name="id" id="cx-id">
    <div class="dlg-h"><b>Cancelar plantão?</b><button type="button" class="ar" data-fechar-dlg aria-label="Fechar"><?= ic('x', 16) ?></button></div>
    <p>Seu plantão de <b id="cx-desc"></b> só sai da escala depois que o administrador aprovar.</p>
    <label for="cx-motivo">Motivo</label>
    <textarea id="cx-motivo" name="motivo" rows="3" required minlength="3" placeholder="Compromisso de trabalho"></textarea>
    <button class="btn full" type="submit">Enviar pedido</button>
  </form>
</dialog>
<?php rodape('meus', $u);
