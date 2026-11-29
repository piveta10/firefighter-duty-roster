<?php
$u = exigir_login();
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post();
    $atual = (string)($_POST['atual'] ?? '');
    $nova = (string)($_POST['nova'] ?? '');
    $conf = (string)($_POST['conf'] ?? '');
    if (!senha_confere($u, $atual)) { $erro = 'A senha atual está incorreta.'; auditar($u['fibra'], 'senha_falhou'); }
    elseif (mb_strlen($nova) < 4) $erro = 'A nova senha precisa ter pelo menos 4 caracteres.';
    elseif (mb_strlen($nova) > 200) $erro = 'A senha é longa demais.';
    elseif (str_contains($nova, $u['fibra'])) $erro = 'A nova senha não pode conter o número da Fibra.';
    elseif (preg_match('/^(.)\1+$/u', $nova) || in_array(mb_strtolower($nova), ['1234', '4321', '12345', '54321', '123456', '654321', '1234567', '12345678', '87654321', '0123', 'senha', 'senha123', 'bombeiro', 'bvj1892'], true))
        $erro = 'Essa senha é fácil demais de adivinhar. Escolha outra.';
    elseif ($nova !== $conf) $erro = 'A confirmação não confere com a nova senha.';
    else {
        $hash = password_hash($nova, PASSWORD_DEFAULT);
        q('UPDATE fibras SET senha_hash = ?, trocar_senha = 0 WHERE fibra = ?', [$hash, $u['fibra']]);
        session_regenerate_id(true);
        $_SESSION['marca'] = marca_sessao(['senha_hash' => $hash, 'fibra' => $u['fibra']]);
        auditar($u['fibra'], 'senha_alterada');
        flash('Senha alterada. Bem-vindo(a) à escala.');
        redirect('escala');
    }
}
topo('Alterar senha', 'perfil', $u);
?>
<div class="card narrow">
  <h3><?= ic('key') ?> <?= $u['trocar_senha'] ? 'Crie sua senha' : 'Alterar senha' ?></h3>
  <?php if ($u['trocar_senha']): ?><p class="muted">Este é seu primeiro acesso (ou sua senha foi redefinida). Para continuar, troque a senha provisória por uma senha só sua.</p><?php endif; ?>
  <?php if ($erro): ?><div class="flash erro" role="alert"><?= ic('alert', 16) ?><span><?= e($erro) ?></span></div><?php endif; ?>
  <form method="post" action="<?= url('senha') ?>" class="form">
    <?= csrf_campo() ?>
    <label for="atual">Senha atual</label>
    <input id="atual" name="atual" type="password" autocomplete="current-password" required>
    <label for="nova">Nova senha</label>
    <input id="nova" name="nova" type="password" autocomplete="new-password" minlength="4" maxlength="200" required>
    <p class="help">Mínimo de 4 caracteres (pode ser só números). Não use o número da Fibra nem sequências como 1234 ou 0000.</p>
    <label for="conf">Confirme a nova senha</label>
    <input id="conf" name="conf" type="password" autocomplete="new-password" minlength="4" maxlength="200" required>
    <button class="btn full" type="submit">Salvar senha</button>
  </form>
</div>
<?php rodape('perfil', $u);
