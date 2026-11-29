<?php
/* Ponto de entrada único. Todas as telas passam por aqui: index.php?p=escala */

// Verifica se o PHP tem o que o sistema precisa (mensagem clara em vez de tela branca)
if (!is_file(__DIR__ . '/config.php')) {
    echo '<!DOCTYPE html><meta charset="utf-8"><div style="font-family:sans-serif;max-width:640px;margin:3rem auto">'
       . '<h2>Missing config.php</h2><p>Copy <code>config.example.php</code> to <code>config.php</code> and reload. '
       . 'The defaults run a local demo with SQLite.</p></div>';
    exit;
}
require_once __DIR__ . '/config.php';
$faltando = [];
if (PHP_VERSION_ID < 80000) $faltando[] = 'PHP 8.0 ou mais novo (este servidor tem ' . PHP_VERSION . ')';
foreach (['pdo', DB_DRIVER === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite', 'mbstring', 'zlib'] as $ext) if (!extension_loaded($ext)) $faltando[] = "extensão $ext";
if ($faltando) {
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Configuração</title><div style="font-family:sans-serif;max-width:640px;margin:3rem auto;padding:0 1rem">'
       . '<h2>Falta configurar o PHP</h2><p>O sistema precisa de: <b>' . htmlspecialchars(implode(', ', $faltando)) . '</b>.</p>'
       . '<p>No XAMPP: painel do XAMPP → botão <b>Config</b> do Apache → <b>PHP (php.ini)</b>. Procure a linha <code>;extension=' . (DB_DRIVER === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite') . '</code>, apague o ponto e vírgula do começo, salve e reinicie o Apache (Stop e Start).</p>'
       . '<p>Em hospedagem com cPanel: → <b>Selecionar versão do PHP</b> → marque a extensão e salve.</p></div>';
    exit;
}

require __DIR__ . '/inc/app.php';

$paginas = [
    'login' => 'login', 'sair' => 'login', 'senha' => 'senha',
    'escala' => 'escala', 'dia' => 'dia', 'marcar' => 'marcar', 'remover' => 'marcar',
    'meus' => 'meus', 'cancelar' => 'meus',
    'historico' => 'historico', 'perfil' => 'perfil', 'unidade' => 'unidade', 'painel' => 'painel',
    'aprovacoes' => 'admin_aprovacoes', 'fibras' => 'admin_fibras',
    'relatorios' => 'admin_relatorios', 'pdf' => 'admin_relatorios',
];

try {
    $p = isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : (usuario() ? 'escala' : 'login');
    if (!isset($paginas[$p])) $p = 'escala';
    require __DIR__ . '/pages/' . $paginas[$p] . '.php';
} catch (Throwable $ex) {
    error_log('[escala] ' . get_class($ex) . ': ' . $ex->getMessage() . ' em ' . $ex->getFile() . ':' . $ex->getLine());
    $banco = $ex instanceof PDOException;
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Erro</title><div style="font-family:sans-serif;max-width:640px;margin:3rem auto;padding:0 1rem">'
       . '<h2>' . ($banco ? 'Não foi possível acessar o banco de dados' : 'Algo deu errado') . '</h2>'
       . '<p>' . ($banco ? 'Confira os dados do banco no arquivo config.php (DB_DRIVER, DB_NAME, DB_USER e DB_PASS) e se o usuário foi ligado ao banco com todos os privilégios.' : 'Tente de novo. Se continuar, avise o administrador.') . '</p>'
       . ($banco ? '<p style="color:#888;font-size:13px">Detalhe técnico: ' . htmlspecialchars(preg_replace('/(password|senha)[^,)]*/i', '***', mb_substr($ex->getMessage(), 0, 160))) . '</p>' : '')
       . '<p style="color:#888;font-size:13px">Código: ' . date('YmdHis') . '</p><p><a href="./">Voltar ao início</a></p></div>';
}
