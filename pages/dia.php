<?php
/* Painel lateral do dia. Também responde ao carregamento rápido (fetch) quando o usuário toca em um dia. */

function painel_dia(string $dia, array $u): string {
    $ini = "$dia 00:00:00";
    $fim = date('Y-m-d', strtotime("$dia +1 day")) . ' 00:00:00';
    $ps = plantoes_periodo($ini, $fim, $u['un']);
    $cob = cobertura_dia($dia, $ps);
    $ts = strtotime($dia);
    $passado = $fim <= agora();
    $porFuncao = array_fill_keys(array_keys(FUNCOES), []);
    foreach ($ps as $pl) $porFuncao[$pl['funcao']][] = $pl;
    $minhas = funcoes_de($u);

    ob_start(); ?>
  <div class="pan-h">
    <div class="ic-box"><?= ic('cal', 22) ?></div>
    <div><div class="pan-t"><?= date('d', $ts) ?> de <?= MESES[(int)date('n', $ts)] ?> de <?= date('Y', $ts) ?></div>
      <div class="muted"><?= DIAS_SEMANA[(int)date('w', $ts)] ?></div></div>
    <button type="button" class="ar sheet-x" data-fechar-painel aria-label="Fechar"><?= ic('x', 16) ?></button>
  </div>

  <?php
  $msgs = [];
  if ($cob['buracos_mot']) $msgs[] = 'Sem motorista ' . texto_buracos($cob['buracos_mot']);
  if ($cob['buracos_bom']) $msgs[] = 'Sem bombeiro/socorrista ' . texto_buracos($cob['buracos_bom']);
  if ($msgs): ?>
    <div class="alert"><?= ic('alert', 18) ?><span><b><?= e(implode(' · ', $msgs)) ?></b></span></div>
  <?php elseif ($cob['status'] === 'verde'): ?>
    <div class="alert ok"><?= ic('check', 18) ?><span><b>Escala completa</b> nas 24 horas</span></div>
  <?php else: ?>
    <div class="alert warn"><?= ic('check', 18) ?><span><b>Escala mínima garantida</b> · faltam bombeiros/socorristas para completar (<?= COMPLETA_BOMBEIRO ?>)</span></div>
  <?php endif; ?>

  <div class="tl" aria-hidden="true">
    <?php
    $base = strtotime($ini);
    $linha = function (array $lista, string $cor) use ($base) {
        $h = '';
        foreach ($lista as $pl) {
            $a = max(0, (strtotime($pl['inicio']) - $base) / 864);
            $b = min(100, (strtotime($pl['fim']) - $base) / 864);
            $h .= '<i class="b-' . $cor . '" data-l="' . round($a, 2) . '" data-w="' . round($b - $a, 2) . '"></i>';
        }
        return $h;
    };
    $falhas = intervalos($cob['falha'], $dia);
    ?>
    <div class="tlr"><span>Motorista</span><div class="t"><?= $linha($porFuncao['motorista'], 'blue') ?></div></div>
    <div class="tlr"><span>Bombeiros</span><div class="t"><?= $linha($porFuncao['bombeiro'], 'green') ?></div></div>
    <div class="tlr"><span>Socorrista</span><div class="t"><?= $linha($porFuncao['socorrista'], 'teal') ?></div></div>
    <div class="tlr"><span>Estagiário</span><div class="t"><?= $linha($porFuncao['estagiario'], 'violet') ?></div></div>
    <div class="tlr"><span class="red">Falha</span><div class="t"><?php foreach ($falhas as $r) echo '<i class="b-red" data-l="' . round($r[2], 2) . '" data-w="' . round($r[3], 2) . '"></i>'; ?></div></div>
    <div class="hrs"><span>00h</span><span>06h</span><span>12h</span><span>18h</span><span>24h</span></div>
  </div>

  <?php
  // Equipe que conta como bombeiro (bombeiros + socorristas), pessoas diferentes no dia
  $equipe = count(array_unique(array_merge(array_column($porFuncao['bombeiro'], 'fibra'), array_column($porFuncao['socorrista'], 'fibra'))));
  $tagEquipe = (!$cob['buracos_bom'] && $equipe >= COMPLETA_BOMBEIRO) ? 'green' : ($equipe ? 'amber' : 'red');
  $grupos = [
      'motorista' => ['Motorista', 'blue', count($porFuncao['motorista']) ? ($cob['buracos_mot'] ? 'parcial' : 'coberto') : 'vazio',
                      !$porFuncao['motorista'] ? 'red' : ($cob['buracos_mot'] ? 'amber' : 'green')],
      'bombeiro' => ['Bombeiros', 'green', $equipe . ' de ' . COMPLETA_BOMBEIRO . ' (com socorristas)', $tagEquipe],
      'socorrista' => ['Socorrista', 'teal', 'conta como bombeiro', 'teal'],
      'estagiario' => ['Estagiário', 'violet', 'não conta no mínimo', 'violet'],
  ];
  foreach ($grupos as $fn => [$titulo, $cor, $tag, $tagCls]):
      // Vagas abertas: motorista na linha dele; falta de bombeiro/socorrista aparece na linha Bombeiros
      $buracos = $fn === 'motorista' ? $cob['buracos_mot'] : ($fn === 'bombeiro' ? $cob['buracos_bom'] : []);
      if ($fn === 'socorrista' && !$porFuncao['socorrista']) continue; // sem socorrista no dia: não ocupa espaço
  ?>
  <div class="role">
    <div class="rl"><span><?= e(mb_strtoupper($titulo)) ?></span><span class="tag <?= $tagCls ?>"><?= e($tag) ?></span></div>
    <?php foreach ($porFuncao[$fn] as $pl):
        $vira = date('Y-m-d', strtotime($pl['inicio'])) !== date('Y-m-d', strtotime($pl['fim']) - 1);
        $eu = $pl['fibra'] === $u['fibra']; ?>
      <div class="pp<?= $eu ? ' me' : '' ?>">
        <span class="av <?= $cor ?>"><?= e(iniciais($pl['nome'])) ?></span>
        <span class="nm"><?= e(nome_curto($pl['nome'])) ?><?= $eu ? ' <em>você</em>' : '' ?><small><?= e($pl['fibra']) ?></small></span>
        <span class="h"><?= fmt_hora($pl['inicio']) ?> – <?= fmt_hora($pl['fim']) ?><?= $vira ? ' <sup>' . (date('Y-m-d', strtotime($pl['inicio'])) < $dia ? '-1' : '+1') . '</sup>' : '' ?></span>
        <?php if ($u['admin']): ?>
          <form method="post" action="<?= url('remover') ?>" data-confirmar="Remover <?= e(nome_curto($pl['nome'])) ?> deste plantão?">
            <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$pl['id'] ?>"><input type="hidden" name="voltar" value="<?= e($dia) ?>">
            <button class="ib" type="submit" aria-label="Remover da escala"><?= ic('trash', 16) ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$passado) foreach ($buracos as $b):
        // Vaga de bombeiro pode ser coberta por bombeiro ou socorrista
        $fnVaga = $fn;
        if ($fn === 'bombeiro' && !isset($minhas['bombeiro']) && isset($minhas['socorrista'])) $fnVaga = 'socorrista';
        $pode = $u['admin'] || (isset($minhas[$fnVaga]) && isset($u['unidades'][$u['un']]));
        $ent = str_replace('h', ':', $b[0]); $sai = $b[1] === '24h00' ? '00:00' : str_replace('h', ':', $b[1]); ?>
      <<?= $pode ? 'button type="button"' : 'div' ?> class="pp empty"<?= $pode ? ' data-marcar data-dia="' . e($dia) . '" data-funcao="' . $fnVaga . '" data-entrada="' . $ent . '" data-saida="' . $sai . '"' : '' ?>>
        <?= ic('plus', 16) ?><span class="nm">Vaga aberta</span><span class="h"><?= $b[0] ?> – <?= $b[1] ?></span>
      </<?= $pode ? 'button' : 'div' ?>>
    <?php endforeach; ?>
    <?php if (!$porFuncao[$fn] && ($passado || !$buracos)): ?><div class="pp vazio muted">Ninguém escalado</div><?php endif; ?>
  </div>
  <?php endforeach; ?>

  <?php if ($u['admin'] || (!$passado && isset($u['unidades'][$u['un']]))): ?>
    <button type="button" class="btn full mt" data-marcar data-dia="<?= e($dia) ?>"><?= ic('plus', 18) ?> <?= $u['admin'] ? 'Adicionar à escala' : 'Marcar meu plantão' ?></button>
  <?php endif; ?>
<?php
    return ob_get_clean();
}

if ($p === 'dia') {
    $u = exigir_login();
    $d = $_GET['d'] ?? date('Y-m-d');
    if (!data_valida($d)) $d = date('Y-m-d');
    header('Content-Type: text/html; charset=utf-8');
    echo painel_dia($d, $u);
}
