<?php
$u = exigir_login();
topo('Meu perfil', 'perfil', $u);
?>
<div class="card narrow">
  <div class="perfil">
    <span class="av big"><?= e(iniciais($u['nome'])) ?></span>
    <div><b><?= e($u['nome']) ?></b><span class="muted">Fibra <?= e($u['fibra']) ?></span></div>
  </div>
  <div class="row-l"><span>Funções habilitadas</span><span><?php foreach (funcoes_de($u) as $n): ?><span class="tag"><?= e($n) ?></span> <?php endforeach; ?></span></div>
  <div class="row-l"><span>Unidades</span><span><?php foreach ($u['unidades'] as $n => $adm): ?><span class="tag <?= $adm ? 'red' : '' ?>"><?= e(nome_unidade($n)) ?><?= $adm ? ' · admin' : '' ?></span> <?php endforeach; ?><?= $u['unidades'] ? '' : '<span class="muted">nenhuma</span>' ?></span></div>
  <div class="row-l"><span>Perfil</span><span class="tag <?= $u['algum_admin'] ? 'red' : '' ?>"><?= $u['mestre'] ? 'Admin mestre' : ($u['algum_admin'] ? 'Administrador de unidade' : 'Bombeiro') ?></span></div>
  <p class="help mt">Funções erradas? Peça ao administrador para ajustar seu cadastro.</p>
  <a class="btn ghost full mt" href="<?= url('senha') ?>"><?= ic('key') ?> Alterar senha</a>
  <a class="btn full mt" href="<?= url('sair') ?>"><?= ic('out') ?> Sair</a>
</div>
<?php rodape('perfil', $u);
