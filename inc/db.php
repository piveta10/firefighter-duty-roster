<?php
const VERSAO_BANCO = 4;

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,   // consultas preparadas de verdade no MySQL
    ];
    if (DB_DRIVER === 'mysql') {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
    } else {
        $dir = __DIR__ . '/../data';
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $pdo = new PDO('sqlite:' . $dir . '/escala.sqlite', null, null, $opts);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    instalar($pdo);
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute(array_values($p));
    return $st;
}

function agora(): string { return date('Y-m-d H:i:s'); }

function tem_tabela(PDO $pdo, string $t): bool {
    try { $pdo->query("SELECT 1 FROM $t LIMIT 1"); return true; } catch (PDOException $e) { return false; }
}
function tem_coluna(PDO $pdo, string $t, string $c): bool {
    try { $pdo->query("SELECT $c FROM $t LIMIT 1"); return true; } catch (PDOException $e) { return false; }
}

/*
 * Cria e atualiza o banco. Pode rodar várias vezes sem estragar nada:
 * se uma instalação for interrompida no meio, a próxima visita termina o serviço.
 */
function instalar(PDO $pdo): void {
    if (tem_tabela($pdo, 'meta')) {
        $v = (int)$pdo->query("SELECT valor FROM meta WHERE chave = 'versao'")->fetchColumn();
        if ($v >= VERSAO_BANCO) return;
    }
    $mysql = DB_DRIVER === 'mysql';
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $dt = $mysql ? 'DATETIME' : 'TEXT';
    $eng = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $idx = fn(string $mysqlIdx) => $mysql ? ",\n $mysqlIdx" : '';

    $antigo = tem_tabela($pdo, 'fibras') && !tem_tabela($pdo, 'fibra_unidades');

    $pdo->exec("CREATE TABLE IF NOT EXISTS meta (chave VARCHAR(30) PRIMARY KEY, valor VARCHAR(100) NOT NULL)$eng");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fibras (
        fibra VARCHAR(20) PRIMARY KEY,
        nome VARCHAR(150) NOT NULL,
        motorista TINYINT NOT NULL DEFAULT 0,
        bombeiro TINYINT NOT NULL DEFAULT 1,
        estagiario TINYINT NOT NULL DEFAULT 0,
        socorrista TINYINT NOT NULL DEFAULT 0,
        mestre TINYINT NOT NULL DEFAULT 0,
        ativo TINYINT NOT NULL DEFAULT 1,
        senha_hash VARCHAR(255) NOT NULL DEFAULT '',
        trocar_senha TINYINT NOT NULL DEFAULT 1,
        criado_em $dt NOT NULL
    )$eng");
    $pdo->exec("CREATE TABLE IF NOT EXISTS plantoes (
        id $id,
        fibra VARCHAR(20) NOT NULL,
        unidade INT NOT NULL,
        funcao VARCHAR(20) NOT NULL,
        inicio $dt NOT NULL,
        fim $dt NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'ativo',
        criado_por VARCHAR(20) NOT NULL,
        criado_em $dt NOT NULL" . $idx('INDEX idx_plantoes_un (unidade, inicio, fim)') . $idx('INDEX idx_plantoes_fibra (fibra, inicio)') . "
    )$eng");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cancelamentos (
        id $id,
        plantao_id INT NOT NULL,
        fibra VARCHAR(20) NOT NULL,
        motivo VARCHAR(500) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pendente',
        decidido_por VARCHAR(20) NULL,
        decidido_em $dt NULL,
        criado_em $dt NOT NULL" . $idx('INDEX idx_canc_plantao (plantao_id, status)') . "
    )$eng");
    $pdo->exec("CREATE TABLE IF NOT EXISTS auditoria (
        id $id,
        fibra VARCHAR(20) NULL,
        ip VARCHAR(45) NULL,
        acao VARCHAR(50) NOT NULL,
        detalhe VARCHAR(500) NULL,
        criado_em $dt NOT NULL" . $idx('INDEX idx_aud (acao, criado_em)') . "
    )$eng");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fibra_unidades (
        fibra VARCHAR(20) NOT NULL,
        unidade INT NOT NULL,
        admin TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (fibra, unidade)
    )$eng");

    // Colunas que não existiam em versões anteriores
    if (!tem_coluna($pdo, 'fibras', 'mestre')) $pdo->exec('ALTER TABLE fibras ADD COLUMN mestre TINYINT NOT NULL DEFAULT 0');
    if (!tem_coluna($pdo, 'plantoes', 'unidade')) $pdo->exec('ALTER TABLE plantoes ADD COLUMN unidade INT NOT NULL DEFAULT ' . (int)UNIDADE_INICIAL);
    if (!tem_coluna($pdo, 'fibras', 'socorrista')) $pdo->exec('ALTER TABLE fibras ADD COLUMN socorrista TINYINT NOT NULL DEFAULT 0');
    if (!tem_coluna($pdo, 'auditoria', 'ip')) $pdo->exec('ALTER TABLE auditoria ADD COLUMN ip VARCHAR(45) NULL');
    if (!$mysql) {
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_plantoes_un ON plantoes (unidade, inicio, fim)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_plantoes_fibra2 ON plantoes (fibra, inicio)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_canc_plantao ON cancelamentos (plantao_id, status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_aud ON auditoria (acao, criado_em)');
    }

    $pdo->beginTransaction();
    $agora = date('Y-m-d H:i:s');
    $nFibras = (int)$pdo->query('SELECT COUNT(*) FROM fibras')->fetchColumn();
    $nVinc = (int)$pdo->query('SELECT COUNT(*) FROM fibra_unidades')->fetchColumn();
    $vinc = $pdo->prepare('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,?)');
    if ($nFibras === 0) {
        // Primeira instalação: lista da planilha. senha_hash vazia = senha inicial é o número da Fibra
        $lista = require __DIR__ . '/seed_fibras.php';
        if (!in_array(ADMIN_INICIAL, array_column($lista, 0), true)) $lista[] = [ADMIN_INICIAL, 'Administrador'];
        $st = $pdo->prepare("INSERT INTO fibras (fibra, nome, motorista, bombeiro, estagiario, mestre, senha_hash, trocar_senha, criado_em) VALUES (?,?,0,1,0,?,'',1,?)");
        foreach ($lista as [$fibra, $nome]) {
            $m = $fibra === ADMIN_INICIAL ? 1 : 0;
            $st->execute([$fibra, $nome, $m, $agora]);
            $vinc->execute([$fibra, UNIDADE_INICIAL, $m]);
        }
    } elseif ($nVinc === 0) {
        // Atualização da versão de unidade única: todos vão para a unidade inicial
        $temAdmin = $antigo && tem_coluna($pdo, 'fibras', 'admin');
        foreach ($pdo->query('SELECT * FROM fibras')->fetchAll() as $f) {
            $vinc->execute([$f['fibra'], UNIDADE_INICIAL, $temAdmin ? (int)$f['admin'] : 0]);
        }
        $pdo->prepare('UPDATE fibras SET mestre = 1 WHERE fibra = ?')->execute([ADMIN_INICIAL]);
    }
    $pdo->prepare('DELETE FROM meta WHERE chave = ?')->execute(['versao']);
    $pdo->prepare('INSERT INTO meta (chave, valor) VALUES (?,?)')->execute(['versao', (string)VERSAO_BANCO]);
    $pdo->commit();
}

function ip_cliente(): string {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function auditar(?string $fibra, string $acao, string $detalhe = ''): void {
    q('INSERT INTO auditoria (fibra, ip, acao, detalhe, criado_em) VALUES (?,?,?,?,?)',
      [$fibra === null ? null : mb_substr($fibra, 0, 20), ip_cliente(), $acao, mb_substr($detalhe, 0, 500), agora()]);
}
