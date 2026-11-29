<?php
$u = exigir_login();
exigir_post();

if ($p === 'remover') {
    // Admin tira alguém da escala diretamente
    $pl = q('SELECT p.*, f.nome FROM plantoes p JOIN fibras f ON f.fibra = p.fibra WHERE p.id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
    if ($pl && !eh_admin_un($u, (int)$pl['unidade'])) { http_response_code(403); exit('Acesso restrito ao administrador da unidade.'); }
    if ($pl) {
        q("UPDATE plantoes SET status = 'cancelado' WHERE id = ?", [$pl['id']]);
        q("UPDATE cancelamentos SET status = 'aprovado', decidido_por = ?, decidido_em = ? WHERE plantao_id = ? AND status = 'pendente'", [$u['fibra'], agora(), $pl['id']]);
        auditar($u['fibra'], 'plantao_removido', "Plantão #{$pl['id']} de {$pl['fibra']} ({$pl['inicio']} → {$pl['fim']})");
        flash(nome_curto($pl['nome']) . ' foi removido(a) do plantão.');
    }
    $dia = (string)($_POST['voltar'] ?? '');
    if (!data_valida($dia)) $dia = date('Y-m-d');
    redirect('escala', ['m' => substr($dia, 0, 7), 'd' => $dia]);
}

$unidade = (int)($_POST['unidade'] ?? 0);
$admUn = $unidade && eh_admin_un($u, $unidade);
$quem = $u;
if ($admUn && !empty($_POST['fibra'])) {
    $quem = q('SELECT * FROM fibras WHERE fibra = ? AND ativo = 1', [$_POST['fibra']])->fetch();
    if (!$quem) { flash('Fibra não encontrada.', 'erro'); redirect('escala'); }
}
$data = (string)($_POST['data'] ?? '');
$erro = salvar_plantao($quem, $unidade, (string)($_POST['funcao'] ?? ''), $data, (string)($_POST['entrada'] ?? ''), (string)($_POST['saida'] ?? ''), $u, $admUn);
if ($erro) flash($erro, 'erro');
else flash($quem['fibra'] === $u['fibra'] ? 'Plantão marcado.' : 'Plantão de ' . nome_curto($quem['nome']) . ' adicionado à escala.');
$d = data_valida($data) ? $data : date('Y-m-d');
redirect('escala', ['m' => substr($d, 0, 7), 'd' => $d]);
