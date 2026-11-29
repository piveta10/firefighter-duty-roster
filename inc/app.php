<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';

/* ---------- Proteções gerais ---------- */
ini_set('display_errors', '0');          // nunca mostrar detalhes de erro ao usuário
ini_set('log_errors', '1');
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '43200');
session_name('escala_bvj');
// Cookie só vale dentro da pasta do sistema (ex.: /escala/), sem misturar com o resto do site
$pastaApp = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
session_set_cookie_params(['lifetime' => 0, 'path' => $pastaApp, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");
    header('Cache-Control: no-store, private');
    if ($https) header('Strict-Transport-Security: max-age=31536000');
}
// Sessão expira após 12 horas sem uso
if (!empty($_SESSION['fibra']) && time() - ($_SESSION['visto'] ?? time()) > 43200) { $_SESSION = []; session_regenerate_id(true); }
$_SESSION['visto'] = time();

const FUNCOES = ['motorista' => 'Motorista', 'bombeiro' => 'Bombeiro', 'socorrista' => 'Socorrista', 'estagiario' => 'Estagiário'];
// Funções que contam como "bombeiro" na escala mínima e completa
const CONTA_COMO_BOMBEIRO = ['bombeiro', 'socorrista'];
const MESES = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const DIAS_SEMANA = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];

/* Endereço de CSS/JS com a data do arquivo: o navegador sempre baixa a versão nova */
function asset(string $caminho): string {
    $t = @filemtime(__DIR__ . '/../' . $caminho);
    return $caminho . '?v=' . ($t ?: '1');
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* Data AAAA-MM-DD válida de verdade (rejeita 2026-13-45) */
function data_valida($d): bool {
    return is_string($d) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && $m[1] >= 2000 && $m[1] <= 2100;
}
function mes_valido($m): bool { return is_string($m) && preg_match('/^(\d{4})-(\d{2})$/', $m, $x) && $x[2] >= 1 && $x[2] <= 12 && $x[1] >= 2000 && $x[1] <= 2100; }

/* ---------- Senhas ----------
 * senha_hash vazio = senha inicial (o próprio número da Fibra), que obriga a troca no 1º acesso. */
function senha_confere(array $f, string $senha): bool {
    if ($f['senha_hash'] === '') return hash_equals((string)$f['fibra'], $senha);
    return password_verify($senha, $f['senha_hash']);
}
/* Marca na sessão qual senha estava valendo; se mudar (reset pelo admin), a sessão cai. */
function marca_sessao(array $f): string { return substr(hash('sha256', $f['senha_hash'] . '|' . $f['fibra']), 0, 16); }

/* Endereço de uma tela. Com URL_AMIGAVEL: "aprovacoes" ou "escala?m=2026-11".
   Os links são relativos à pasta do sistema (tag <base> no topo de cada página). */
function url(string $p, array $extra = []): string {
    $extra = array_filter($extra, fn($v) => $v !== null && $v !== '');
    if (!defined('URL_AMIGAVEL') || URL_AMIGAVEL) return ($p === 'escala' ? './' : $p) . ($extra ? '?' . http_build_query($extra) : '');
    return '?' . http_build_query(['p' => $p] + $extra);
}
function base_app(): string { return $GLOBALS['pastaApp'] ?? '/'; }
/* Para formulários GET: com endereço limpo vai no action; sem ele, num campo escondido */
function form_get(string $p): string {
    return (!defined('URL_AMIGAVEL') || URL_AMIGAVEL) ? 'action="' . e($p) . '"' : 'action="./"><input type="hidden" name="p" value="' . e($p) . '"';
}

function redirect(string $p, array $extra = []): void {
    header('Location: ' . base_app() . url($p, $extra));
    exit;
}

function flash(?string $msg = null, string $tipo = 'ok') {
    if ($msg !== null) { $_SESSION['flash'][] = [$tipo, $msg]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Segurança ---------- */
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function exigir_post(): void {
    $t = $_POST['csrf'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($t) || !hash_equals(csrf(), $t)) {
        http_response_code(400);
        exit('Requisição inválida. Volte e tente de novo.');
    }
}

/* ---------- Usuário logado e unidades ----------
 * mestre = admin mestre (pode tudo, todas as unidades)
 * $u['unidades'] = [numero => 1 se é admin daquela unidade, 0 se só bombeiro]
 * $u['un'] = unidade que está sendo vista agora; $u['admin'] = é admin dela
 */
function nome_unidade(int $n): string { return 'Unidade ' . $n; }
function todas_unidades(): array { return range(1, TOTAL_UNIDADES); }

function vinculos(string $fibra): array {
    $r = [];
    foreach (q('SELECT unidade, admin FROM fibra_unidades WHERE fibra = ? ORDER BY unidade', [$fibra])->fetchAll() as $v) $r[(int)$v['unidade']] = (int)$v['admin'];
    return $r;
}
function unidades_acesso(array $u): array {
    return $u['mestre'] ? todas_unidades() : array_keys($u['unidades']);
}
function unidades_admin(array $u): array {
    return $u['mestre'] ? todas_unidades() : array_keys(array_filter($u['unidades']));
}
function eh_admin_un(array $u, int $n): bool { return $u['mestre'] || !empty($u['unidades'][$n]); }

/* Pode alterar dados e senha de outra Fibra?
 * Mestre: sim. Admin de unidade: só se a pessoa não for mestre e TODAS as unidades dela
 * forem unidades que ele administra (evita um admin assumir a conta de alguém de outra unidade). */
function pode_gerenciar(array $u, array $alvo): bool {
    if ($u['mestre']) return true;
    if (!empty($alvo['mestre'])) return false;
    $dele = vinculos($alvo['fibra']);
    if (!$dele) return false;
    return !array_diff(array_keys($dele), unidades_admin($u));
}

function usuario(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['fibra'])) {
        $u = q('SELECT * FROM fibras WHERE fibra = ? AND ativo = 1', [$_SESSION['fibra']])->fetch() ?: null;
        if (!$u || !hash_equals($_SESSION['marca'] ?? '', marca_sessao($u))) { $_SESSION = []; session_regenerate_id(true); $u = null; return null; }
        $u['mestre'] = (int)$u['mestre'];
        $u['unidades'] = vinculos($u['fibra']);
        $acesso = unidades_acesso($u);
        $sel = (int)($_SESSION['unidade'] ?? 0);
        if (!in_array($sel, $acesso, true)) $sel = $u['unidades'] ? array_key_first($u['unidades']) : ($acesso[0] ?? 0);
        $_SESSION['unidade'] = $sel;
        $u['un'] = $sel;
        $u['admin'] = $sel && eh_admin_un($u, $sel);
        $u['algum_admin'] = (bool)unidades_admin($u);
    }
    return $u;
}
function exigir_login(): array {
    $u = usuario();
    if (!$u) redirect('login');
    if ($u['trocar_senha'] && ($_GET['p'] ?? '') !== 'senha') redirect('senha');
    return $u;
}
/* Telas de administração: trabalham sempre na unidade selecionada.
   Se o usuário não é admin dela, troca para a primeira unidade em que é admin. */
function exigir_admin(): array {
    $u = exigir_login();
    if (!$u['algum_admin']) { http_response_code(403); exit('Acesso restrito ao administrador.'); }
    if (!$u['admin']) {
        $_SESSION['unidade'] = unidades_admin($u)[0];
        redirect($_GET['p'] ?? 'aprovacoes', array_diff_key($_GET, ['p' => 1]));
    }
    return $u;
}
function funcoes_de(array $f): array {
    return array_filter(FUNCOES, fn($k) => !empty($f[$k]), ARRAY_FILTER_USE_KEY);
}
function iniciais(string $nome): string {
    $p = preg_split('/\s+/', trim($nome));
    $i = mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : '');
    return mb_strtoupper($i);
}
function nome_curto(string $nome): string {
    $p = preg_split('/\s+/', trim($nome));
    return count($p) > 2 ? $p[0] . ' ' . end($p) : $nome;
}

/* ---------- Horas ---------- */
function horas(string $inicio, string $fim): float {
    return (strtotime($fim) - strtotime($inicio)) / 3600;
}
function fmt_h(float $h): string {
    $min = (int)round($h * 60);
    $hh = intdiv($min, 60); $mm = $min % 60;
    return $mm ? sprintf('%dh%02d', $hh, $mm) : $hh . 'h';
}
function fmt_hora(string $dt): string { return date('H\hi', strtotime($dt)); }
function fmt_data(string $dt): string { return date('d/m/Y', strtotime($dt)); }

/* ---------- Cobertura do dia ----------
 * O dia é dividido em faixas de 15 minutos. Em cada faixa contamos quantos
 * motoristas e bombeiros estão escalados. Socorrista conta junto com os bombeiros.
 * Estagiário NÃO conta no mínimo.
 *  vermelho = alguma faixa com menos de 1 motorista ou 1 bombeiro/socorrista
 *  verde    = todas as faixas com 1+ motorista e 3+ bombeiros/socorristas
 *  amarelo  = mínima garantida o dia todo, mas não completa
 */
const FAIXA_MIN = 15;

function plantoes_periodo(string $de, string $ate, int $unidade): array {
    return q("SELECT p.*, f.nome FROM plantoes p JOIN fibras f ON f.fibra = p.fibra
              WHERE p.status = 'ativo' AND p.unidade = ? AND p.inicio < ? AND p.fim > ? ORDER BY p.inicio", [$unidade, $ate, $de])->fetchAll();
}

function cobertura_dia(string $dia, array $plantoes): array {
    $n = intdiv(24 * 60, FAIXA_MIN);
    $base = strtotime($dia . ' 00:00:00');
    $mot = array_fill(0, $n, 0); $bom = array_fill(0, $n, 0);
    foreach ($plantoes as $p) {
        if ($p['funcao'] !== 'motorista' && !in_array($p['funcao'], CONTA_COMO_BOMBEIRO, true)) continue;
        $a = max(0, (int)floor((strtotime($p['inicio']) - $base) / 60 / FAIXA_MIN));
        $b = min($n, (int)ceil((strtotime($p['fim']) - $base) / 60 / FAIXA_MIN));
        for ($i = $a; $i < $b; $i++) {
            if ($p['funcao'] === 'motorista') $mot[$i]++; else $bom[$i]++;
        }
    }
    $falha = []; $completa = true;
    for ($i = 0; $i < $n; $i++) {
        $falha[$i] = $mot[$i] < MIN_MOTORISTA || $bom[$i] < MIN_BOMBEIRO;
        if ($mot[$i] < MIN_MOTORISTA || $bom[$i] < COMPLETA_BOMBEIRO) $completa = false;
    }
    $status = in_array(true, $falha, true) ? 'vermelho' : ($completa ? 'verde' : 'amarelo');
    return ['status' => $status, 'mot' => $mot, 'bom' => $bom, 'falha' => $falha,
            'buracos_mot' => intervalos(array_map(fn($x) => $x < MIN_MOTORISTA, $mot), $dia),
            'buracos_bom' => intervalos(array_map(fn($x) => $x < MIN_BOMBEIRO, $bom), $dia)];
}

/* Converte faixas marcadas como true em intervalos legíveis [['07h00','19h00'], ...] */
function intervalos(array $marcas, string $dia): array {
    $out = []; $ini = null; $n = count($marcas);
    for ($i = 0; $i <= $n; $i++) {
        $on = $i < $n && $marcas[$i];
        if ($on && $ini === null) $ini = $i;
        if (!$on && $ini !== null) { $out[] = [$ini, $i]; $ini = null; }
    }
    return array_map(fn($r) => [sprintf('%02dh%02d', intdiv($r[0] * FAIXA_MIN, 60), $r[0] * FAIXA_MIN % 60),
                                 $r[1] * FAIXA_MIN >= 1440 ? '24h00' : sprintf('%02dh%02d', intdiv($r[1] * FAIXA_MIN, 60), $r[1] * FAIXA_MIN % 60),
                                 $r[0] / $n * 100, ($r[1] - $r[0]) / $n * 100], $out);
}

function texto_buracos(array $b): string {
    return implode(', ', array_map(fn($r) => ($r[0] === '00h00' && $r[1] === '24h00') ? 'o dia todo' : 'das ' . $r[0] . ' às ' . $r[1], $b));
}

/* Valida e grava um plantão. Retorna mensagem de erro ou null. */
function salvar_plantao(array $quem, int $unidade, string $funcao, string $data, string $entrada, string $saida, array $por, bool $admin): ?string {
    if (!isset(FUNCOES[$funcao])) return 'Escolha a função.';
    if (!q('SELECT 1 FROM fibra_unidades WHERE fibra = ? AND unidade = ?', [$quem['fibra'], $unidade])->fetch())
        return $quem['nome'] . ' não pertence à ' . nome_unidade($unidade) . '. Ajuste as unidades no cadastro da Fibra.';
    if (empty($quem[$funcao])) return $quem['nome'] . ' não está habilitado(a) como ' . FUNCOES[$funcao] . '.';
    $hora = '/^([01]\d|2[0-3]):[0-5]\d$/';
    if (!data_valida($data) || !preg_match($hora, $entrada) || !preg_match($hora, $saida))
        return 'Preencha data, entrada e saída.';
    $ini = strtotime("$data $entrada:00");
    $fim = strtotime("$data $saida:00");
    if ($ini === false || $fim === false) return 'Data ou horário inválido.';
    if ($fim <= $ini) $fim = strtotime('+1 day', $fim); // virou a noite
    if (!$admin && $ini < time()) return 'Não é possível marcar plantão no passado.';
    $i = date('Y-m-d H:i:s', $ini); $f = date('Y-m-d H:i:s', $fim);
    // A mesma pessoa não pode estar em dois plantões ao mesmo tempo, em nenhuma unidade
    $conflito = q("SELECT inicio, fim, unidade FROM plantoes WHERE fibra = ? AND status = 'ativo' AND inicio < ? AND fim > ?", [$quem['fibra'], $f, $i])->fetch();
    if ($conflito) return 'Já existe um plantão desta Fibra nesse horário (' . nome_unidade((int)$conflito['unidade']) . ', ' . fmt_data($conflito['inicio']) . ' ' . fmt_hora($conflito['inicio']) . '–' . fmt_hora($conflito['fim']) . ').';
    q('INSERT INTO plantoes (fibra, unidade, funcao, inicio, fim, status, criado_por, criado_em) VALUES (?,?,?,?,?,?,?,?)',
      [$quem['fibra'], $unidade, $funcao, $i, $f, 'ativo', $por['fibra'], agora()]);
    auditar($por['fibra'], 'plantao_marcado', nome_unidade($unidade) . " · Fibra {$quem['fibra']} · $funcao · $i → $f");
    return null;
}

/* Pedidos de cancelamento pendentes nas unidades que o usuário administra */
function pendencias_admin(array $u): int {
    $uns = unidades_admin($u);
    if (!$uns) return 0;
    return (int)q("SELECT COUNT(*) FROM cancelamentos c JOIN plantoes p ON p.id = c.plantao_id
                   WHERE c.status = 'pendente' AND p.unidade IN (" . implode(',', array_map('intval', $uns)) . ")")->fetchColumn();
}

/* Ícones SVG (traço), sem depender de internet */
function ic(string $n, int $s = 18): string {
    $p = [
        'cal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'check' => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/>',
        'file' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'left' => '<path d="M15 18l-6-6 6-6"/>', 'right' => '<path d="M9 18l6-6-6-6"/>',
        'alert' => '<path d="M12 3L2 20h20z"/><path d="M12 10v4M12 17v.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>', 'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'wheel' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2"/><path d="M12 14v7M10 12H3M14 12h7"/>',
        'fire' => '<path d="M12 3s5 4 5 9a5 5 0 0 1-10 0c0-2 1-3 1-3s0 2 2 2c0-4 2-8 2-8z"/>',
        'student' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'id' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2.5"/><path d="M14 10h4M14 14h3"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'download' => '<path d="M12 4v12M7 11l5 5 5-5M4 20h16"/>', 'upload' => '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z"/>', 'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3"/>',
        'admin' => '<path d="M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'home' => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>', 'down' => '<path d="M6 9l6 6 6-6"/>',
    ][$n] ?? '';
    return '<svg class="ic" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
