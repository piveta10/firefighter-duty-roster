<?php
/*
 * Escala de Plantão — configuration file.
 * Copy this file to config.php and adjust it. config.php is ignored by git
 * (it holds your database password). For a quick local demo the defaults work as-is.
 *
 * Copie este arquivo para config.php e ajuste. O config.php não vai para o git.
 */

// 'sqlite' = demonstração local (arquivo em data/escala.sqlite, sem instalar banco)
// 'mysql'  = hospedagem com cPanel / produção
define('DB_DRIVER', 'sqlite');

// Dados do MySQL (só usados quando DB_DRIVER = 'mysql')
define('DB_HOST', 'localhost');
define('DB_NAME', 'usuario_escala');   // no cPanel o nome vem com prefixo: usuario_escala
define('DB_USER', 'usuario_escala');
define('DB_PASS', 'troque-esta-senha');

// Endereços limpos (ex.: /escala/aprovacoes em vez de /escala/?p=aprovacoes).
// Se as telas derem "página não encontrada" no servidor, troque para false.
define('URL_AMIGAVEL', true);

// Identificação
define('APP_NOME', 'Escala de Plantão');
define('APP_ORG', 'Bombeiros Voluntários de Joinville');

// Unidades (numeradas de 1 até este número)
define('TOTAL_UNIDADES', 10);
// Unidade das Fibras da lista inicial (seed_fibras.php)
define('UNIDADE_INICIAL', 10);

// Fibra que vira ADMIN MESTRE na primeira instalação (pode tudo, em todas as unidades)
define('ADMIN_INICIAL', '1000');

// Regras da escala
define('MIN_MOTORISTA', 1);    // abaixo disso: alerta vermelho
define('MIN_BOMBEIRO', 1);     // abaixo disso: alerta vermelho
define('COMPLETA_BOMBEIRO', 3); // com 1 motorista + 3 bombeiros: escala completa

date_default_timezone_set('America/Sao_Paulo');
