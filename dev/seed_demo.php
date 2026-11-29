<?php
/*
 * Fills the database with FICTIONAL demo data: spreads the demo roster across the
 * 10 units, assigns roles and creates shifts for the current month (with some gaps,
 * so red / amber / green days all show up).
 *
 *   php dev/seed_demo.php
 *
 * Only for local demos. Do not run it against a production database.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$raiz = dirname(__DIR__);
require $raiz . '/config.php';
require $raiz . '/inc/db.php';
mt_srand(42);

$fibras = array_column(q('SELECT fibra FROM fibras WHERE fibra <> ? ORDER BY fibra', [ADMIN_INICIAL])->fetchAll(), 'fibra');
db()->beginTransaction();
q('DELETE FROM plantoes'); q('DELETE FROM cancelamentos');
q('DELETE FROM fibra_unidades WHERE fibra <> ?', [ADMIN_INICIAL]);
q('UPDATE fibras SET motorista = 1 WHERE fibra = ?', [ADMIN_INICIAL]);

// 10 people per unit; roles inside each unit
$porUnidade = [];
foreach ($fibras as $i => $f) {
    $un = $i % TOTAL_UNIDADES + 1;
    $pos = intdiv($i, TOTAL_UNIDADES);
    $porUnidade[$un][] = $f;
    $mot = $pos < 3 ? 1 : 0;
    $soc = $pos === 3 || $pos === 4 ? 1 : 0;
    $est = $pos === 9 ? 1 : 0;
    q('UPDATE fibras SET motorista = ?, bombeiro = ?, socorrista = ?, estagiario = ? WHERE fibra = ?', [$mot, $est ? 0 : 1, $soc, $est, $f]);
    q('INSERT INTO fibra_unidades (fibra, unidade, admin) VALUES (?,?,?)', [$f, $un, $pos === 0 ? 1 : 0]);
}

$mes = date('Y-m');
$dias = (int)date('t');
$ins = db()->prepare("INSERT INTO plantoes (fibra, unidade, funcao, inicio, fim, status, criado_por, criado_em) VALUES (?,?,?,?,?,'ativo',?,?)");
$add = function ($f, $un, $fn, $ini, $fim) use ($ins) { $ins->execute([$f, $un, $fn, $ini, $fim, ADMIN_INICIAL, date('Y-m-d H:i:s')]); };
foreach ($porUnidade as $un => $gente) {
    $mot = array_slice($gente, 0, 3); $bom = array_slice($gente, 3, 6); $est = $gente[9] ?? null;
    for ($d = 1; $d <= $dias; $d++) {
        $dia = sprintf('%s-%02d', $mes, $d);
        $amanha = date('Y-m-d', strtotime("$dia +1 day"));
        $sorte = mt_rand(1, 100);
        // Motorista: dia e noite (às vezes falta a noite)
        $add($mot[$d % 3], $un, 'motorista', "$dia 00:00:00", "$dia 07:00:00");
        $add($mot[($d + 1) % 3], $un, 'motorista', "$dia 07:00:00", "$dia 19:00:00");
        if ($sorte > 12) $add($mot[($d + 2) % 3], $un, 'motorista', "$dia 19:00:00", "$amanha 00:00:00");
        // Equipe: 1 a 3 bombeiros/socorristas nas 24h
        $n = $sorte > 45 ? 3 : ($sorte > 8 ? 1 : 0);
        for ($k = 0; $k < $n; $k++) {
            $f = $bom[($d + $k) % count($bom)];
            $fn = q('SELECT socorrista, bombeiro FROM fibras WHERE fibra = ?', [$f])->fetch();
            $add($f, $un, $fn['socorrista'] && !$fn['bombeiro'] ? 'socorrista' : ($fn['socorrista'] && $k === 2 ? 'socorrista' : 'bombeiro'), "$dia 00:00:00", "$amanha 00:00:00");
        }
        if ($n === 0) $add($bom[$d % count($bom)], $un, 'bombeiro', "$dia 07:00:00", "$dia 19:00:00");
        if ($est && $d % 3 === 0) $add($est, $un, 'estagiario', "$dia 08:00:00", "$dia 18:00:00");
    }
}
db()->commit();
$n = q('SELECT COUNT(*) FROM plantoes')->fetchColumn();
echo "Demo data ready: $n shifts in $mes across " . TOTAL_UNIDADES . " units.\nLogin with Fibra " . ADMIN_INICIAL . " / password " . ADMIN_INICIAL . " (you will be asked to change it).\n";
