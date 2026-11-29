<?php
/* Troca a unidade que está sendo vista */
$u = exigir_login();
$n = (int)($_GET['n'] ?? 0);
if (in_array($n, unidades_acesso($u), true)) $_SESSION['unidade'] = $n;
$volta = preg_replace('/[^a-z_]/', '', $_GET['volta'] ?? 'escala');
// Nas telas de admin, se não for admin da unidade escolhida, volta para a escala
if (in_array($volta, ['aprovacoes', 'fibras', 'relatorios'], true) && !eh_admin_un($u, $n)) $volta = 'escala';
$d = (string)($_GET['d'] ?? '');
if ($volta === 'escala' && data_valida($d)) redirect('escala', ['m' => substr($d, 0, 7), 'd' => $d]);
redirect($volta ?: 'escala');
