<?php
/* Painel geral: todas as unidades lado a lado (só admin mestre) */
$u = exigir_login();
if (!$u['mestre']) { http_response_code(403); exit('Acesso restrito ao admin mestre.'); }

$hoje = date('Y-m-d');
$dia = $_GET['d'] ?? $hoje;
if (!data_valida($dia)) $dia = $hoje;
$ehHoje = $dia === $hoje;
$modo = ($_GET['modo'] ?? '') === 'dia' || !$ehHoje ? 'dia' : 'agora';   // "agora" só faz sentido no dia de hoje
$ini = "$dia 00:00:00";
$fim = date('Y-m-d', strtotime("$dia +1 day")) . ' 00:00:00';
$agoraTs = time();
$agoraStr = agora();

// Um único acesso ao banco para todas as unidades
$todos = q("SELECT p.*, f.nome FROM plantoes p JOIN fibras f ON f.fibra = p.fibra
            WHERE p.status = 'ativo' AND p.inicio < ? AND p.fim > ? ORDER BY p.inicio", [$fim, $ini])->fetchAll();
$porUn = array_fill_keys(todas_unidades(), []);
foreach ($todos as $pl) if (isset($porUn[(int)$pl['unidade']])) $porUn[(int)$pl['unidade']][] = $pl;

$cont = ['verde' => 0, 'amarelo' => 0, 'vermelho' => 0];
$emServico = 0;
$cards = [];
foreach ($porUn as $n => $lista) {
    $cob = cobertura_dia($dia, $lista);
    $cont[$cob['status']]++;
    $grupo = array_fill_keys(array_keys(FUNCOES), []);
    foreach ($lista as $pl) {
        $agoraNele = $ehHoje && $pl['inicio'] <= $agoraStr && $pl['fim'] > $agoraStr;
        if ($agoraNele) $emServico++;
        if ($modo === 'agora' && !$agoraNele) continue;
        $pl['agora'] = $agoraNele;
        $grupo[$pl['funcao']][] = $pl;
    }
    $cards[$n] = ['cob' => $cob, 'grupo' => $grupo,
                  'equipe' => count(array_unique(array_merge(array_column(array_filter($lista, fn($p) => in_array($p['funcao'], CONTA_COMO_BOMBEIRO, true)), 'fibra'))))];
}
$posAgora = $ehHoje ? round(($agoraTs - strtotime($ini)) / 864, 2) : null;
$ts = strtotime($dia);

function linha_pessoa(array $pl, string $dia): string {
    $vira = substr($pl['inicio'], 0, 10) !== $dia || $pl['fim'] > date('Y-m-d', strtotime("$dia +1 day")) . ' 00:00:00';
    return '<div class="gp' . ($pl['agora'] ? ' on' : '') . '" title="' . e($pl['nome'] . ' · Fibra ' . $pl['fibra']) . '">'
         . '<span class="gav">' . e(iniciais($pl['nome'])) . '</span><span class="gn">' . e(nome_curto($pl['nome'])) . '</span>'
         . '<span class="gh">' . date('H', strtotime($pl['inicio'])) . '–' . (substr($pl['fim'], 11, 5) === '00:00' ? '24' : date('H', strtotime($pl['fim']))) . ($vira ? '<sup>*</sup>' : '') . '</span></div>';
}

topo('Painel geral · todas as unidades', 'painel', $u, false);
admin_tabs('painel');
?>
<div id="painel-vivo" data-auto="60">
<div class="gtools">
  <div class="gdate">
    <a class="ar" href="<?= url('painel', ['d' => date('Y-m-d', strtotime("$dia -1 day")), 'modo' => 'dia']) ?>" aria-label="Dia anterior"><?= ic('left', 16) ?></a>
    <b><?= DIAS_SEMANA[(int)date('w', $ts)] ?>, <?= date('d/m/Y', $ts) ?></b>
    <a class="ar" href="<?= url('painel', ['d' => date('Y-m-d', strtotime("$dia +1 day")), 'modo' => 'dia']) ?>" aria-label="Próximo dia"><?= ic('right', 16) ?></a>
  </div>
  <div class="seg2">
    <a class="<?= $modo === 'agora' ? 'on' : '' ?>" href="<?= url('painel') ?>">Agora (<?= date('H\hi') ?>)</a>
    <a class="<?= $modo === 'dia' ? 'on' : '' ?>" href="<?= url('painel', ['d' => $dia, 'modo' => 'dia']) ?>">Dia inteiro</a>
  </div>
  <div class="gsum">
    <div><i class="dot g"></i><b><?= $cont['verde'] ?></b> completas</div>
    <div><i class="dot a"></i><b><?= $cont['amarelo'] ?></b> mínimas</div>
    <div class="<?= $cont['vermelho'] ? 'alerta' : '' ?>"><i class="dot r"></i><b><?= $cont['vermelho'] ?></b> com falta</div>
    <?php if ($ehHoje): ?><div><b><?= $emServico ?></b> em serviço agora</div><?php endif; ?>
  </div>
</div>
<div class="gauto" aria-live="polite"><i class="pulso"></i><span>Atualiza sozinho a cada minuto · última às <b data-hora><?= date('H\hi') ?></b></span></div>

<div class="ggrid">
<?php foreach ($cards as $n => $c):
    $st = $c['cob']['status'];
    $faltas = [];
    if ($c['cob']['buracos_mot']) $faltas[] = 'motorista';
    if ($c['cob']['buracos_bom']) $faltas[] = 'bombeiro';
    $tag = $st === 'verde' ? '<span class="tag green">Completa</span>' : ($st === 'amarelo' ? '<span class="tag amber">Mínima</span>'
         : '<span class="tag red">' . ic('alert', 12) . ' Falta ' . e(implode(' e ', $faltas)) . '</span>');
    $falhas = intervalos($c['cob']['falha'], $dia);
?>
  <section class="gcard <?= $st ?>">
    <div class="gh1"><b><?= e(nome_unidade($n)) ?></b><?= $tag ?></div>
    <div class="gtl" aria-hidden="true"><div class="t">
      <?php foreach ($falhas as $r): ?><i class="b-red" data-l="<?= round($r[2], 2) ?>" data-w="<?= round($r[3], 2) ?>"></i><?php endforeach; ?>
      <?php if ($posAgora !== null): ?><span class="now" data-l="<?= $posAgora ?>" data-w="0.4"></span><?php endif; ?>
    </div></div>
    <?php foreach (FUNCOES as $fn => $nomeFn):
        $lista = $c['grupo'][$fn];
        $buracos = $fn === 'motorista' ? $c['cob']['buracos_mot'] : ($fn === 'bombeiro' ? $c['cob']['buracos_bom'] : []);
        if (!$lista && !$buracos && in_array($fn, ['socorrista', 'estagiario'], true)) continue; ?>
      <div class="grl"><span><?= e($fn === 'bombeiro' ? 'Bombeiros' : $nomeFn) ?></span><?php if ($fn === 'bombeiro'): ?><small><?= $c['equipe'] ?> de <?= COMPLETA_BOMBEIRO ?></small><?php endif; ?></div>
      <?php foreach ($buracos as $b): ?><a class="gp vaga" href="<?= url('unidade', ['n' => $n, 'volta' => 'escala', 'd' => $dia]) ?>">+ Vaga <?= substr($b[0], 0, 2) ?>h–<?= substr($b[1], 0, 2) ?>h</a><?php endforeach; ?>
      <?php foreach ($lista as $pl) echo linha_pessoa($pl, $dia); ?>
      <?php if (!$lista && !$buracos): ?><div class="gp vazio"><?= $modo === 'agora' ? 'ninguém agora' : '—' ?></div><?php endif; ?>
    <?php endforeach; ?>
    <a class="gver" href="<?= url('unidade', ['n' => $n, 'volta' => 'escala', 'd' => $dia]) ?>">Abrir escala <?= ic('right', 14) ?></a>
  </section>
<?php endforeach; ?>
</div>
<div class="gleg">
  <?php if ($ehHoje): ?><span><i class="dot g"></i>em serviço agora</span><span><i class="now-ex"></i>hora atual</span><?php endif; ?>
  <span class="red"><i class="falha-ex"></i>horário sem cobertura</span>
  <span>* plantão que começa ou termina em outro dia</span>
</div>
</div>
<?php rodape('painel', $u);
