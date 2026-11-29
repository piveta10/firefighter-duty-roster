<?php
function topo(string $titulo, string $ativo, array $u, bool $mostrarUn = true): void {
    $pend = pendencias_admin($u);
    $un = $u['un'];
    $acesso = unidades_acesso($u);
    $nav = [
        'escala' => ['Escala de plantão', 'cal', 'Escala'],
        'meus' => ['Meus plantões', 'clock', 'Plantões'],
        'historico' => ['Histórico de horas', 'chart', 'Histórico'],
    ];
    $adm = [
        'aprovacoes' => ['Aprovações', 'check'],
        'fibras' => ['Gestão de Fibras', 'users'],
        'relatorios' => ['Relatórios', 'file'],
    ];
    ?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<base href="<?= e(base_app()) ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0c0e12">
<title><?= e($titulo) ?> · <?= e(APP_NOME) ?></title>
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/icon-192.png">
<link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body>
<div class="app">
<aside class="side">
  <a class="brand" href="<?= url('escala') ?>">
    <img src="assets/img/brasao.png" alt="Emblema da Escala de Plantão">
    <b><?= e(APP_ORG) ?></b>
  </a>
  <?php seletor_unidade($u, $acesso, $ativo); ?>
  <nav>
    <?php if ($u['mestre']): ?><a class="nav<?= $ativo === 'painel' ? ' on' : '' ?>" href="<?= url('painel') ?>"><?= ic('grid') ?>Painel geral</a><?php endif; ?>
    <?php foreach ($nav as $k => [$t, $i]): ?>
      <a class="nav<?= $k === $ativo ? ' on' : '' ?>" href="<?= url($k) ?>"><?= ic($i) ?><?= e($t) ?></a>
    <?php endforeach; ?>
    <?php if ($u['algum_admin']): ?>
      <div class="sec">Administração<?= $u['mestre'] ? ' · mestre' : '' ?></div>
      <?php foreach ($adm as $k => [$t, $i]): ?>
        <a class="nav<?= $k === $ativo ? ' on' : '' ?>" href="<?= url($k) ?>"><?= ic($i) ?><?= e($t) ?>
          <?php if ($k === 'aprovacoes' && $pend): ?><span class="ct"><?= $pend ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endif; ?>
  </nav>
  <a class="me" href="<?= url('perfil') ?>">
    <span class="av"><?= e(iniciais($u['nome'])) ?></span>
    <span><b><?= e(nome_curto($u['nome'])) ?></b><small>Fibra <?= e($u['fibra']) ?><?= $u['mestre'] ? ' · Admin mestre' : ($u['admin'] ? ' · Admin' : '') ?></small></span>
  </a>
</aside>
<main class="main">
  <header class="hero">
    <div class="hero-img"></div>
    <div class="hero-tx">
      <div class="hero-mob"><img src="assets/img/brasao.png" alt=""><div><b>Bombeiros Voluntários</b>
        <?php if (count($acesso) > 1): seletor_unidade($u, $acesso, $ativo, true); else: ?><span>Joinville · <?= $un ? e(nome_unidade($un)) : 'sem unidade' ?></span><?php endif; ?></div></div>
      <h1><?= e(APP_ORG) ?></h1>
      <h2><?= $un && $mostrarUn ? e(nome_unidade($un)) . ' · ' : '' ?><?= e($titulo) ?></h2>
      <div class="bar"></div>
    </div>
    <div class="hero-tools">
      <?php if ($pend): ?><a class="chip" href="<?= url('aprovacoes') ?>" title="Cancelamentos aguardando"><?= ic('check', 16) ?><span class="ct"><?= $pend ?></span></a><?php endif; ?>
      <a class="chip" href="<?= url('sair') ?>" title="Sair"><?= ic('out', 16) ?><span class="hide-m">Sair</span></a>
    </div>
  </header>
  <?php foreach (flash() as [$tipo, $msg]): ?>
    <div class="flash <?= e($tipo) ?>" role="status"><?= ic($tipo === 'erro' ? 'alert' : 'check', 16) ?><span><?= e($msg) ?></span></div>
  <?php endforeach; ?>
  <div class="content">
<?php
}

function rodape(string $ativo, array $u): void {
    $tabs = ['escala' => ['Escala', 'cal'], 'meus' => ['Plantões', 'clock'], 'historico' => ['Histórico', 'chart']];
    if ($u['algum_admin']) $tabs['aprovacoes'] = ['Admin', 'admin'];
    $tabs['perfil'] = ['Perfil', 'user'];
    $admPages = ['aprovacoes', 'fibras', 'relatorios', 'painel'];
    ?>
  </div>
</main>
<nav class="tabbar">
  <?php foreach ($tabs as $k => [$t, $i]):
    $on = $k === $ativo || ($k === 'aprovacoes' && in_array($ativo, $admPages, true)); ?>
    <a class="<?= $on ? 'on' : '' ?>" href="<?= url($k) ?>"><?= ic($i, 22) ?><span><?= e($t) ?></span>
      <?php if ($k === 'aprovacoes' && pendencias_admin($u)): ?><i class="badge"></i><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
</div>
<script src="<?= asset('assets/js/app.js') ?>"></script>
</body>
</html>
<?php
}

/* Sub-navegação do admin (no celular, onde não há barra lateral) */
function admin_tabs(string $ativo): void {
    $t = ['aprovacoes' => 'Aprovações', 'fibras' => 'Fibras', 'relatorios' => 'Relatórios'];
    $u = usuario();
    if ($u && $u['mestre']) $t = ['painel' => 'Painel'] + $t;
    echo '<div class="seg">';
    foreach ($t as $k => $n) echo '<a class="' . ($k === $ativo ? 'on' : '') . '" href="' . url($k) . '">' . e($n) . '</a>';
    echo '</div>';
}

/* Escolha da unidade que está sendo vista (só aparece se a pessoa tem mais de uma) */
function seletor_unidade(array $u, array $acesso, string $ativo, bool $compacto = false): void {
    if (!$u['un']) return;
    if (count($acesso) < 2) {
        if (!$compacto) echo '<div class="un-fixa">' . ic('home', 16) . e(nome_unidade($u['un'])) . '</div>';
        return;
    } ?>
  <form class="un-sel<?= $compacto ? ' compacto' : '' ?>" method="get" <?= form_get('unidade') ?>>
    <input type="hidden" name="volta" value="<?= e($ativo) ?>">
    <?= ic('home', 16) ?>
    <select name="n" aria-label="Unidade" data-auto-submit>
      <?php foreach ($acesso as $n): ?>
        <option value="<?= $n ?>" <?= $n === $u['un'] ? 'selected' : '' ?>><?= e(nome_unidade($n)) ?><?= !$compacto && eh_admin_un($u, $n) && !$u['mestre'] ? ' · admin' : '' ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button class="btn sm" type="submit">Ir</button></noscript>
  </form>
<?php
}
