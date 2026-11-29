<?php
$u = exigir_admin();

$de = $_GET['de'] ?? date('Y-m-01');
$ate = $_GET['ate'] ?? date('Y-m-t');
if (!data_valida($de)) $de = date('Y-m-01');
if (!data_valida($ate)) $ate = date('Y-m-t');
if ($ate < $de) [$de, $ate] = [$ate, $de];
$busca = mb_substr(trim((string)($_GET['fibra'] ?? '')), 0, 60);
// Admin de unidade: só a unidade selecionada. Admin mestre: pode escolher "todas".
$unPedida = is_string($_GET['un'] ?? null) ? $_GET['un'] : '';
$todasUn = $u['mestre'] && $unPedida === 'todas';
$unRel = ctype_digit($unPedida) && in_array((int)$unPedida, unidades_admin($u), true) ? (int)$unPedida : $u['un'];
$unTxt = $todasUn ? 'Todas as unidades' : nome_unidade($unRel);
// Escolher outra unidade no relatório também troca a unidade da tela (cabeçalho e menu ficam iguais)
if (!$todasUn && $unRel !== $u['un']) { $_SESSION['unidade'] = $unRel; $u['un'] = $unRel; }

/* Horas cumpridas (plantões encerrados e não cancelados), recortadas ao período */
$iniP = "$de 00:00:00";
$fimP = date('Y-m-d', strtotime("$ate +1 day")) . ' 00:00:00';
$rows = q("SELECT p.fibra, p.funcao, p.inicio, p.fim, p.unidade, f.nome FROM plantoes p JOIN fibras f ON f.fibra = p.fibra
           WHERE p.status = 'ativo' AND p.inicio < ? AND p.fim > ? AND p.fim <= ?" . ($todasUn ? '' : ' AND p.unidade = ' . (int)$unRel),
          [$fimP, $iniP, agora()])->fetchAll();
$tab = [];
foreach ($rows as $r) {
    $h = horas(max($r['inicio'], $iniP), min($r['fim'], $fimP));
    if ($h <= 0) continue;
    $t = &$tab[$r['fibra']];
    $t['fibra'] = $r['fibra']; $t['nome'] = $r['nome'];
    $t['plantoes'] = ($t['plantoes'] ?? 0) + 1;
    $t[$r['funcao']] = ($t[$r['funcao']] ?? 0) + $h;
    $t['total'] = ($t['total'] ?? 0) + $h;
    $t['uns'][(int)$r['unidade']] = true;
    unset($t);
}
if ($busca !== '') $tab = array_filter($tab, fn($t) => str_contains($t['fibra'], $busca) || str_contains(mb_strtolower($t['nome']), mb_strtolower($busca)));
uasort($tab, fn($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['nome'], $b['nome']));
$soma = ['plantoes' => 0, 'motorista' => 0, 'bombeiro' => 0, 'socorrista' => 0, 'estagiario' => 0, 'total' => 0];
$colsPdf = [124 => 'motorista', 143 => 'bombeiro', 163 => 'socorrista', 181 => 'estagiario'];
foreach ($tab as $t) foreach ($soma as $k => $_) $soma[$k] += $t[$k] ?? 0;
$periodoTxt = fmt_data($de) . ' a ' . fmt_data($ate);

/* ---------- PDF ---------- */
if ($p === 'pdf') {
    require_once __DIR__ . '/../inc/pdf.php';
    $pdf = new PdfSimples();
    $verm = [200, 16, 46]; $cinza = [110, 110, 115]; $esc = [25, 25, 30];
    $cols = [[14, 'Fibra', 'L'], [32, 'Nome', 'L'], [104, 'Plantões', 'R'], [124, 'Motorista', 'R'], [143, 'Bombeiro', 'R'], [163, 'Socorrista', 'R'], [181, 'Estagiário', 'R'], [198, 'Total', 'R']];
    $pag = 0; $y = 0;
    $cabecalho = function () use ($pdf, &$pag, &$y, $verm, $cinza, $esc, $cols, $periodoTxt, $unTxt) {
        $pdf->novaPagina(); $pag++;
        $pdf->retangulo(0, 0, 210, 4, $verm);
        $pdf->imagem(__DIR__ . '/../inc/brasao_pdf.jpg', 14, 10, 17);
        $pdf->texto(36, 17, APP_ORG, 15, true, $esc);
        $pdf->texto(36, 23, $unTxt . ' · Relatório de horas por Fibra', 11, false, $verm);
        $pdf->texto(36, 29, 'Período: ' . $periodoTxt, 9.5, false, $cinza);
        $pdf->texto(196, 17, 'Página ' . $pag, 8.5, false, $cinza, 'R');
        $y = 42;
        $pdf->retangulo(12, $y - 5, 186, 8, [245, 238, 239]);
        foreach ($cols as [$x, $t, $a]) $pdf->texto($x, $y, $t, 8.5, true, $esc, $a);
        $y += 8;
    };
    $cabecalho();
    $i = 0;
    foreach ($tab as $t) {
        if ($y > 272) $cabecalho();
        if ($i++ % 2) $pdf->retangulo(12, $y - 4.6, 186, 6.6, [248, 248, 250]);
        $pdf->texto(14, $y, $t['fibra'], 9, false, $esc);
        $pdf->texto(32, $y, $pdf->caber($t['nome'], 56, 9), 9, false, $esc);
        $pdf->texto(104, $y, (string)$t['plantoes'], 9, false, $esc, 'R');
        foreach ($colsPdf as $x => $k) $pdf->texto($x, $y, !empty($t[$k]) ? fmt_h($t[$k]) : '–', 9, false, !empty($t[$k]) ? $esc : $cinza, 'R');
        $pdf->texto(198, $y, fmt_h($t['total']), 9, true, $esc, 'R');
        $y += 6.6;
    }
    if (!$tab) { $pdf->texto(14, $y, 'Nenhuma hora cumprida no período.', 10, false, $cinza); $y += 8; }
    if ($y > 262) $cabecalho();
    $pdf->linha(12, $y - 2.5, 198, $y - 2.5, $verm, 0.5);
    $y += 4;
    $pdf->texto(14, $y, 'TOTAL · ' . count($tab) . ' Fibras', 9.5, true, $esc);
    $pdf->texto(104, $y, (string)$soma['plantoes'], 9.5, true, $esc, 'R');
    foreach ($colsPdf as $x => $k) $pdf->texto($x, $y, fmt_h($soma[$k]), 9.5, true, $esc, 'R');
    $pdf->texto(198, $y, fmt_h($soma['total']), 10, true, $verm, 'R');
    $y += 12;
    $pdf->texto(14, $y, 'Contam apenas plantões encerrados e não cancelados. Horas exibidas em horas e minutos (ex.: 12h30).', 8, false, $cinza);
    $pdf->texto(14, $y + 5, 'Gerado em ' . date('d/m/Y \à\s H:i') . ' por ' . $u['nome'] . ' (Fibra ' . $u['fibra'] . ').', 8, false, $cinza);
    $pdf->texto(105, 290, APP_ORG . ' · ' . $unTxt . ' · ' . APP_NOME, 7.5, false, $cinza, 'C');
    $nomeArq = 'relatorio-horas-' . ($todasUn ? 'todas-unidades' : 'unidade' . $unRel) . '-' . $de . '_a_' . $ate . '.pdf';
    auditar($u['fibra'], 'relatorio_pdf', "$unTxt · $periodoTxt");
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (isset($_GET['baixar']) ? 'attachment' : 'inline') . '; filename="' . $nomeArq . '"');
    echo $pdf->saida();
    exit;
}

/* ---------- Tela ---------- */
$atalhos = [
    'Este mês' => [date('Y-m-01'), date('Y-m-t')],
    'Mês passado' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Este ano' => [date('Y-01-01'), date('Y-12-31')],
];
topo($todasUn ? 'Relatórios · Todas as unidades' : 'Relatórios', 'relatorios', $u, !$todasUn);
admin_tabs('relatorios');
?>
<section class="card">
  <form class="toolbar" method="get" <?= form_get('relatorios') ?>>
    <label class="lbl-in">De <input type="date" name="de" value="<?= e($de) ?>"></label>
    <label class="lbl-in">Até <input type="date" name="ate" value="<?= e($ate) ?>"></label>
    <?php if (count(unidades_admin($u)) > 1): ?>
      <label class="lbl-in">Unidade
        <select name="un" class="sel-in" data-auto-submit>
          <?php if ($u['mestre']): ?><option value="todas" <?= $todasUn ? 'selected' : '' ?>>Todas as unidades</option><?php endif; ?>
          <?php foreach (unidades_admin($u) as $n): ?><option value="<?= $n ?>" <?= !$todasUn && $n === $unRel ? 'selected' : '' ?>><?= e(nome_unidade($n)) ?></option><?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <input type="search" name="fibra" value="<?= e($busca) ?>" <?= $busca === '' ? '' : '' ?>placeholder="Filtrar Fibra ou nome" aria-label="Filtrar Fibra ou nome">
    <button class="btn ghost" type="submit">Aplicar</button>
    <a class="btn" href="<?= url('pdf', array_filter(['de' => $de, 'ate' => $ate, 'fibra' => $busca, 'un' => $todasUn ? 'todas' : (string)$unRel])) ?>" target="_blank" rel="noopener"><?= ic('file') ?> Gerar PDF</a>
  </form>
  <div class="chips">
    <?php foreach ($atalhos as $n => [$a, $b]): ?><a class="chip-f<?= $a === $de && $b === $ate ? ' on' : '' ?>" href="<?= url('relatorios', array_filter(['de' => $a, 'ate' => $b, 'un' => $todasUn ? 'todas' : (string)$unRel])) ?>"><?= e($n) ?></a><?php endforeach; ?>
  </div>
</section>
<div class="kpis">
  <div class="kpi"><small>Total de horas</small><b class="red"><?= fmt_h($soma['total']) ?></b></div>
  <div class="kpi"><small>Plantões cumpridos</small><b><?= $soma['plantoes'] ?></b></div>
  <div class="kpi"><small>Fibras com horas</small><b><?= count($tab) ?></b></div>
  <div class="kpi"><small>Como motorista</small><b><?= fmt_h($soma['motorista']) ?></b></div>
</div>
<section class="card">
  <h3><?= ic('file') ?> Horas por Fibra · <?= e($unTxt) ?> · <?= e($periodoTxt) ?></h3>
  <div class="table-wrap">
  <table class="tbl">
    <thead><tr><th>Fibra</th><th>Nome</th><th class="r">Plantões</th><th class="r">Motorista</th><th class="r">Bombeiro</th><th class="r">Socorrista</th><th class="r">Estagiário</th><th class="r">Total</th></tr></thead>
    <tbody>
      <?php foreach ($tab as $t): ?>
        <tr><td class="mono"><?= e($t['fibra']) ?></td><td><?= e($t['nome']) ?><?= $todasUn ? ' <small class="muted">· U' . implode(', U', array_keys($t['uns'])) . '</small>' : '' ?></td><td class="r"><?= $t['plantoes'] ?></td>
          <td class="r"><?= !empty($t['motorista']) ? fmt_h($t['motorista']) : '<span class="muted">–</span>' ?></td>
          <td class="r"><?= !empty($t['bombeiro']) ? fmt_h($t['bombeiro']) : '<span class="muted">–</span>' ?></td>
          <td class="r"><?= !empty($t['socorrista']) ? fmt_h($t['socorrista']) : '<span class="muted">–</span>' ?></td>
          <td class="r"><?= !empty($t['estagiario']) ? fmt_h($t['estagiario']) : '<span class="muted">–</span>' ?></td>
          <td class="r"><b><?= fmt_h($t['total']) ?></b></td></tr>
      <?php endforeach; ?>
      <?php if (!$tab): ?><tr><td colspan="8" class="muted">Nenhuma hora cumprida neste período.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($tab): ?><tfoot><tr><td colspan="2">Total</td><td class="r"><?= $soma['plantoes'] ?></td><td class="r"><?= fmt_h($soma['motorista']) ?></td><td class="r"><?= fmt_h($soma['bombeiro']) ?></td><td class="r"><?= fmt_h($soma['socorrista']) ?></td><td class="r"><?= fmt_h($soma['estagiario']) ?></td><td class="r red"><?= fmt_h($soma['total']) ?></td></tr></tfoot><?php endif; ?>
  </table>
  </div>
  <p class="help mt">Contam apenas plantões encerrados e não cancelados. Plantões que atravessam o início ou o fim do período entram só com as horas dentro dele.</p>
</section>
<?php rodape('relatorios', $u);
