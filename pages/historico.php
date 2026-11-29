<?php
$u = exigir_login();
// Só contam horas de plantões já encerrados e não cancelados
$lista = q("SELECT * FROM plantoes WHERE fibra = ? AND status = 'ativo' AND fim <= ? ORDER BY inicio DESC", [$u['fibra'], agora()])->fetchAll();
$total = 0; $mes = 0; $ano = 0; $porMes = [];
$mAtual = date('Y-m'); $aAtual = date('Y');
foreach ($lista as $pl) {
    $h = horas($pl['inicio'], $pl['fim']);
    $total += $h;
    $k = substr($pl['inicio'], 0, 7);
    $porMes[$k] = ($porMes[$k] ?? 0) + $h;
    if ($k === $mAtual) $mes += $h;
    if (substr($k, 0, 4) === $aAtual) $ano += $h;
}
krsort($porMes);
$max = $porMes ? max($porMes) : 1;
topo('Histórico de horas', 'historico', $u);
?>
<div class="kpis">
  <div class="kpi"><small>Este mês</small><b><?= fmt_h($mes) ?></b></div>
  <div class="kpi"><small>Em <?= $aAtual ?></small><b><?= fmt_h($ano) ?></b></div>
  <div class="kpi"><small>Total acumulado</small><b class="red"><?= fmt_h($total) ?></b></div>
  <div class="kpi"><small>Plantões cumpridos</small><b><?= count($lista) ?></b></div>
</div>
<div class="grid-2">
  <section class="card">
    <h3><?= ic('chart') ?> Horas por mês</h3>
    <?php if (!$porMes): ?><p class="muted">Suas horas aparecem aqui depois do primeiro plantão cumprido.</p><?php endif; ?>
    <?php foreach (array_slice($porMes, 0, 12, true) as $k => $h): ?>
      <div class="hbar"><span><?= mb_substr(MESES[(int)substr($k, 5, 2)], 0, 3) ?>/<?= substr($k, 2, 2) ?></span>
        <div><i data-l="0" data-w="<?= round($h / $max * 100, 1) ?>"></i></div><b><?= fmt_h($h) ?></b></div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h3><?= ic('clock') ?> Plantões cumpridos</h3>
    <?php if (!$lista): ?><p class="muted">Nenhum plantão encerrado ainda.</p><?php endif; ?>
    <?php foreach (array_slice($lista, 0, 40) as $pl): ?>
      <div class="row-l"><span><?= fmt_data($pl['inicio']) ?> · <?= e(FUNCOES[$pl['funcao']]) ?> · U<?= (int)$pl['unidade'] ?> <small class="muted"><?= fmt_hora($pl['inicio']) ?>–<?= fmt_hora($pl['fim']) ?></small></span><b><?= fmt_h(horas($pl['inicio'], $pl['fim'])) ?></b></div>
    <?php endforeach; ?>
  </section>
</div>
<?php rodape('historico', $u);
