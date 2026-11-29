<?php
require_once __DIR__ . '/dia.php';
$u = exigir_login();
$un = $u['un'];
if (!$un) {
    topo('Escala de Plantão', 'escala', $u);
    echo '<div class="card narrow"><h3>' . ic('home') . ' Você ainda não está em nenhuma unidade</h3><p class="muted">Peça ao administrador para incluir sua Fibra na unidade em que você faz plantão.</p></div>';
    rodape('escala', $u);
    return;
}

$m = $_GET['m'] ?? date('Y-m');
if (!mes_valido($m)) $m = date('Y-m');
$primeiro = strtotime("$m-01");
$diasMes = (int)date('t', $primeiro);
$hoje = date('Y-m-d');
$sel = $_GET['d'] ?? (date('Y-m', strtotime($hoje)) === $m ? $hoje : "$m-01");
if (!data_valida($sel)) $sel = $hoje;

// Plantões do mês (com folga de 1 dia por causa dos plantões que viram a noite)
$todos = plantoes_periodo(date('Y-m-d', strtotime("$m-01 -1 day")) . ' 00:00:00', date('Y-m-d', strtotime("$m-01 +1 month +1 day")) . ' 00:00:00', $un);
$status = []; $alertas = 0; $meus = 0;
for ($d = 1; $d <= $diasMes; $d++) {
    $dia = sprintf('%s-%02d', $m, $d);
    $ini = "$dia 00:00:00"; $fim = date('Y-m-d', strtotime("$dia +1 day")) . ' 00:00:00';
    $doDia = array_filter($todos, fn($pl) => $pl['inicio'] < $fim && $pl['fim'] > $ini);
    $status[$d] = cobertura_dia($dia, $doDia)['status'];
    if ($status[$d] === 'vermelho' && $dia >= $hoje) $alertas++;
}
// Meus plantões e horas no mês (em todas as minhas unidades)
$horasMes = 0;
foreach (q("SELECT inicio, fim FROM plantoes WHERE fibra = ? AND status = 'ativo' AND inicio >= ? AND inicio < ?",
           [$u['fibra'], "$m-01 00:00:00", date('Y-m-d', strtotime("$m-01 +1 month")) . ' 00:00:00'])->fetchAll() as $pl) {
    $meus++;
    $horasMes += horas($pl['inicio'], $pl['fim']);
}
$ant = date('Y-m', strtotime("$m-01 -1 month"));
$prox = date('Y-m', strtotime("$m-01 +1 month"));
$offset = (int)date('w', $primeiro);

topo('Escala de Plantão', 'escala', $u);
?>
<div class="grid-escala">
  <section class="card cal">
    <div class="cal-h">
      <a class="ar" href="<?= url('escala', ['m' => $ant]) ?>" aria-label="Mês anterior"><?= ic('left', 16) ?></a>
      <div class="cal-t"><?= MESES[(int)date('n', $primeiro)] ?> de <?= date('Y', $primeiro) ?></div>
      <a class="ar" href="<?= url('escala', ['m' => $prox]) ?>" aria-label="Próximo mês"><?= ic('right', 16) ?></a>
    </div>
    <div class="wk"><span>DOM</span><span>SEG</span><span>TER</span><span>QUA</span><span>QUI</span><span>SEX</span><span>SÁB</span></div>
    <div class="days">
      <?php for ($i = 0; $i < $offset; $i++): ?><span class="dy o"></span><?php endfor; ?>
      <?php for ($d = 1; $d <= $diasMes; $d++):
          $dia = sprintf('%s-%02d', $m, $d);
          $st = $status[$d];
          $cls = 'dy' . ($st === 'vermelho' ? ' r' : '') . ($dia === $sel ? ' s' : '') . ($dia === $hoje ? ' hoje' : '') . ($dia < $hoje ? ' past' : '');
          $rot = ['vermelho' => 'falta motorista ou bombeiro/socorrista', 'amarelo' => 'escala mínima', 'verde' => 'escala completa'][$st]; ?>
        <a class="<?= $cls ?>" href="<?= url('escala', ['m' => $m, 'd' => $dia]) ?>" data-dia="<?= $dia ?>" aria-label="<?= $d ?>: <?= $rot ?>">
          <b><?= $d ?></b>
          <?= $st === 'vermelho' ? ic('alert', 15) : '<i class="dot ' . ($st === 'verde' ? 'g' : 'a') . '"></i>' ?>
        </a>
      <?php endfor; ?>
    </div>
    <div class="leg">
      <span><i class="dot g"></i>Escala completa</span>
      <span><i class="dot a"></i>Escala mínima</span>
      <span class="red"><?= ic('alert', 14) ?>Falta motorista ou bombeiro</span>
    </div>
    <div class="sum">
      <div><small>Dias em alerta</small><b class="<?= $alertas ? 'red' : '' ?>"><?= $alertas ?></b></div>
      <div><small>Meus plantões</small><b><?= $meus ?></b></div>
      <div><small>Minhas horas no mês</small><b><?= fmt_h($horasMes) ?></b></div>
    </div>
  </section>

  <section class="card pan" id="painel" aria-live="polite">
    <?= painel_dia($sel, $u) ?>
  </section>
</div>
<div class="sheet-dim" data-fechar-painel></div>

<?php
// Formulário de marcação (abre como janela)
$fibrasLista = $u['admin'] ? q('SELECT f.fibra, f.nome, f.motorista, f.bombeiro, f.socorrista, f.estagiario FROM fibras f JOIN fibra_unidades v ON v.fibra = f.fibra AND v.unidade = ? WHERE f.ativo = 1 ORDER BY f.nome', [$un])->fetchAll() : [];
$souDaUnidade = isset($u['unidades'][$un]);
?>
<dialog id="dlg-marcar" class="dlg">
  <form method="post" action="<?= url('marcar') ?>" class="form">
    <?= csrf_campo() ?>
    <input type="hidden" name="m" value="<?= e($m) ?>"><input type="hidden" name="unidade" value="<?= $un ?>">
    <div class="dlg-h"><b><?= $u['admin'] ? 'Adicionar à escala' : 'Marcar meu plantão' ?> · <?= e(nome_unidade($un)) ?></b>
      <button type="button" class="ar" data-fechar-dlg aria-label="Fechar"><?= ic('x', 16) ?></button></div>
    <?php if ($u['admin']): ?>
      <label for="mk-fibra">Fibra</label>
      <select id="mk-fibra" name="fibra" required>
        <?php foreach ($fibrasLista as $f): ?>
          <option value="<?= e($f['fibra']) ?>" data-funcoes="<?= e(implode(',', array_keys(funcoes_de($f)))) ?>" <?= $f['fibra'] === $u['fibra'] ? 'selected' : '' ?>><?= e($f['nome']) ?> · <?= e($f['fibra']) ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
    <label for="mk-funcao">Função</label>
    <select id="mk-funcao" name="funcao" required>
      <?php foreach (($u['admin'] ? FUNCOES : funcoes_de($u)) as $k => $n): ?><option value="<?= $k ?>"><?= e($n) ?></option><?php endforeach; ?>
    </select>
    <label for="mk-data">Data de entrada</label>
    <input id="mk-data" type="date" name="data" required <?= $u['admin'] ? '' : 'min="' . $hoje . '"' ?>>
    <div class="row2">
      <div><label for="mk-ent">Entrada</label><input id="mk-ent" type="time" name="entrada" step="900" required value="07:00"></div>
      <div><label for="mk-sai">Saída</label><input id="mk-sai" type="time" name="saida" step="900" required value="19:00"></div>
    </div>
    <p class="help" id="mk-total">Total: 12h</p>
    <button class="btn full" type="submit">Confirmar plantão</button>
  </form>
</dialog>
<?php rodape('escala', $u);
