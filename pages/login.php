<?php
if ($p === 'sair') {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . url('login'));
    exit;
}
if (usuario()) redirect('escala');

$erro = '';
$fibraDigitada = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post();
    $fibraDigitada = mb_substr(trim((string)($_POST['fibra'] ?? '')), 0, 20);
    $senha = mb_substr((string)($_POST['senha'] ?? ''), 0, 200);
    // Proteção contra força bruta: 5 erros por Fibra ou 20 erros por IP a cada 15 minutos
    $desde = date('Y-m-d H:i:s', time() - 900);
    $porFibra = (int)q("SELECT COUNT(*) FROM auditoria WHERE acao = 'login_falhou' AND fibra = ? AND criado_em > ?", [$fibraDigitada, $desde])->fetchColumn();
    $porIp = (int)q("SELECT COUNT(*) FROM auditoria WHERE acao = 'login_falhou' AND ip = ? AND criado_em > ?", [ip_cliente(), $desde])->fetchColumn();
    if ($porFibra >= 5 || $porIp >= 20) {
        $erro = 'Muitas tentativas. Aguarde 15 minutos ou fale com o administrador.';
        auditar($fibraDigitada, 'login_bloqueado');
    } else {
        $f = q('SELECT * FROM fibras WHERE fibra = ? AND ativo = 1', [$fibraDigitada])->fetch();
        $ok = $f ? senha_confere($f, $senha) : password_verify($senha, '$2y$10$28fvxt6wyvOTws3KzQc2J.YFt/TghtR.gr.JoXEv0jjyBZBcJRrHu'); // tempo igual com ou sem Fibra
        if ($f && $ok) {
            session_regenerate_id(true);
            $_SESSION = ['fibra' => $f['fibra'], 'marca' => marca_sessao($f), 'visto' => time()];
            auditar($f['fibra'], 'login');
            redirect($f['trocar_senha'] ? 'senha' : 'escala');
        }
        auditar($fibraDigitada, 'login_falhou');
        $erro = 'Fibra ou senha incorretas.';
    }
}
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<base href="<?= e(base_app()) ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0c0e12">
<title>Entrar · <?= e(APP_NOME) ?></title>
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/icon-192.png">
<link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="login">
<div class="login-bg" aria-hidden="true"></div>
<div class="login-ov" aria-hidden="true"></div>
<div class="login-tag"><span class="dot g"></span>Joinville/SC · <?= TOTAL_UNIDADES ?> unidades</div>
<section class="login-hero">
  <h1><?= e(APP_NOME) ?><br>Bombeiros Voluntários</h1>
  <div class="bar"></div>
  <p>Organize seus plantões, acompanhe a cobertura da unidade e registre suas horas em um só lugar.</p>
</section>
<form class="login-box" method="post" action="<?= url('login') ?>" autocomplete="on">
  <?= csrf_campo() ?>
  <div class="login-logo">
    <img src="assets/img/brasao.png" alt="Emblema da Escala de Plantão">
    <b><?= e(APP_ORG) ?></b><span><?= e(APP_NOME) ?></span>
  </div>
  <?php if ($erro): ?><div class="flash erro" role="alert"><?= ic('alert', 16) ?><span><?= e($erro) ?></span></div><?php endif; ?>
  <label for="fibra">Fibra</label>
  <div class="in"><?= ic('id') ?><input id="fibra" name="fibra" inputmode="numeric" autocomplete="username" required value="<?= e($fibraDigitada) ?>" autofocus></div>
  <p class="help">Seu número de registro de bombeiro</p>
  <label for="senha">Senha</label>
  <div class="in"><?= ic('lock') ?><input id="senha" name="senha" type="password" autocomplete="current-password" required>
    <button type="button" class="eye" data-toggle-senha="senha" aria-label="Mostrar senha"><?= ic('eye') ?></button></div>
  <button class="btn full" type="submit">Entrar</button>
  <p class="login-foot">Primeiro acesso: a senha é o número da sua Fibra.<br>Esqueceu a senha? Fale com o administrador.</p>
</form>
<script src="<?= asset('assets/js/app.js') ?>"></script>
</body>
</html>
